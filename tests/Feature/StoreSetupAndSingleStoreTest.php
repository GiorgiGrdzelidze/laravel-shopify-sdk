<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use LaravelShopifySdk\Auth\OAuthManager;
use LaravelShopifySdk\Exceptions\OAuthException;
use LaravelShopifySdk\Models\Core\Product;
use LaravelShopifySdk\Webhooks\WebhookHandlerInterface;
use LaravelShopifySdk\Auth\StoreRepository;
use LaravelShopifySdk\Database\Seeders\ShopifyRolesAndPermissionsSeeder;
use LaravelShopifySdk\Jobs\ProcessWebhookJob;
use LaravelShopifySdk\Models\Access\Permission;
use LaravelShopifySdk\Models\Access\Role;
use LaravelShopifySdk\Models\Core\Store;
use LaravelShopifySdk\Filament\Pages\Analytics;
use LaravelShopifySdk\Filament\Resources\ProductResource;
use LaravelShopifySdk\Filament\Support\StoreChoice;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Models\Sync\SyncRun;
use LaravelShopifySdk\Models\Sync\WebhookEvent;
use LaravelShopifySdk\Sync\DiscountSyncer;
use LaravelShopifySdk\Sync\DraftOrderSyncer;
use LaravelShopifySdk\Sync\FulfillmentSyncer;
use LaravelShopifySdk\Sync\MetafieldSyncer;

function singleStore(): void
{
    config()->set('shopify.single_store.enabled', true);
    config()->set('shopify.single_store.shop_domain', 'main-store.myshopify.com');
    config()->set('shopify.single_store.access_token', 'shpat_main');
}

/**
 * @param  array<string, mixed>  $payload
 * @param  array<string, string>  $headers
 */
function shopifyWebhook(array $payload, array $headers = []): \Illuminate\Testing\TestResponse
{
    $body = json_encode($payload);
    $hmac = base64_encode(hash_hmac('sha256', $body, 'test-webhook-secret', true));

    return test()->call('POST', '/shopify/webhooks', [], [], [], array_merge([
        'HTTP_X-Shopify-Hmac-SHA256' => $hmac,
        'HTTP_X-Shopify-Shop-Domain' => 'main-store.myshopify.com',
        'HTTP_X-Shopify-Topic' => 'orders/create',
        'HTTP_X-Shopify-Webhook-Id' => 'wh-1',
        'CONTENT_TYPE' => 'application/json',
    ], $headers), $body);
}

it('knows only its own store in single-store mode', function () {
    singleStore();

    $repository = app(StoreRepository::class);

    expect($repository->findByDomain('main-store.myshopify.com')?->shop_domain)->toBe('main-store.myshopify.com')
        ->and($repository->findByDomain('MAIN-store.myshopify.com')?->shop_domain)->toBe('main-store.myshopify.com')
        ->and($repository->findByDomain('other-store.myshopify.com'))->toBeNull();
});

it('refuses to sync another store under the single store\'s name', function (string $command) {
    singleStore();

    $this->artisan($command, ['--store' => 'other-store.myshopify.com', '--dry-run' => true])
        ->doesntExpectOutputToContain('main-store.myshopify.com')
        ->assertFailed();
})->with([
    'shopify:sync:products',
    'shopify:sync:orders',
    'shopify:sync:customers',
    'shopify:sync:inventory',
    'shopify:sync:collections',
    'shopify:sync:all',
]);

it('still syncs the single store by its own name', function () {
    singleStore();

    $this->artisan('shopify:sync:products', ['--store' => 'main-store.myshopify.com', '--dry-run' => true])
        ->expectsOutputToContain('main-store.myshopify.com')
        ->assertSuccessful();
});

it('does not book another shop\'s webhook to the single store', function () {
    singleStore();
    Queue::fake();

    shopifyWebhook(['id' => 1], ['HTTP_X-Shopify-Shop-Domain' => 'other-store.myshopify.com'])->assertStatus(404);

    expect(WebhookEvent::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('makes a store active again when it is set up again', function () {
    Store::create([
        'shop_domain' => 'back-again.myshopify.com',
        'access_token' => 'old',
        'status' => Store::STATUS_INACTIVE,
        'uninstalled_at' => now(),
    ]);

    $this->artisan('shopify:setup', ['--domain' => 'back-again.myshopify.com', '--token' => 'shpat_new'])
        ->assertSuccessful();

    $store = Store::where('shop_domain', 'back-again.myshopify.com')->sole();

    expect($store->status)->toBe(Store::STATUS_ACTIVE)
        ->and($store->uninstalled_at)->toBeNull()
        ->and($store->access_token)->toBe('shpat_new');
});

it('creates a store that is active', function () {
    $this->artisan('shopify:setup', ['--domain' => 'https://brand-new.myshopify.com/', '--token' => 'shpat_x', '--currency' => 'gel'])
        ->assertSuccessful();

    $store = Store::where('shop_domain', 'brand-new.myshopify.com')->sole();

    expect($store->status)->toBe(Store::STATUS_ACTIVE)
        ->and($store->currency)->toBe('GEL');
});

it('seeds the permission the Analytics page asks for', function () {
    $this->seed(ShopifyRolesAndPermissionsSeeder::class);

    expect(Permission::where('slug', 'analytics.view')->exists())->toBeTrue();

    foreach (['viewer', 'store-manager', 'marketing-manager'] as $slug) {
        $role = Role::where('slug', $slug)->sole();

        expect($role->permissions()->where('slug', 'analytics.view')->exists())->toBeTrue($slug);
    }
});

it('processes a webhook delivered twice once', function () {
    Store::create(['shop_domain' => 'main-store.myshopify.com', 'access_token' => 'x', 'status' => 'active']);
    Queue::fake();

    shopifyWebhook(['id' => 1])->assertOk();
    shopifyWebhook(['id' => 1])->assertOk();

    expect(WebhookEvent::count())->toBe(1);
    Queue::assertPushed(ProcessWebhookJob::class, 1);
});

it('answers 401 to a webhook without a signature', function () {
    Store::create(['shop_domain' => 'main-store.myshopify.com', 'access_token' => 'x', 'status' => 'active']);

    $this->postJson('/shopify/webhooks', ['id' => 1], [
        'X-Shopify-Shop-Domain' => 'main-store.myshopify.com',
        'X-Shopify-Topic' => 'orders/create',
    ])->assertStatus(401);
});

class CountingWebhookHandler implements WebhookHandlerInterface
{
    public static int $runs = 0;

    public static bool $fails = false;

    public static bool $breaks = false;

    public function handle(WebhookEvent $event): void
    {
        self::$runs++;

        if (self::$fails) {
            throw new RuntimeException('handler failed');
        }

        if (self::$breaks) {
            throw new TypeError('handler broke');
        }
    }
}

function countingHandler(): void
{
    CountingWebhookHandler::$runs = 0;
    CountingWebhookHandler::$fails = false;
    CountingWebhookHandler::$breaks = false;
    config()->set('shopify.webhooks.handlers', ['orders/create' => CountingWebhookHandler::class]);
    config()->set('queue.default', 'sync');
}

/**
 * @param  array<string, string>  $params
 * @return array<string, string>
 */
function signedCallback(array $params): array
{
    ksort($params);

    return $params + ['hmac' => hash_hmac('sha256', http_build_query($params), 'test-client-secret')];
}

it('writes what the single store syncs to its own row, whatever row comes first', function () {
    Store::create(['shop_domain' => 'unrelated.myshopify.com', 'access_token' => 'x', 'status' => 'active']);
    $own = Store::create(['shop_domain' => 'main-store.myshopify.com', 'access_token' => 'row-token', 'status' => 'active']);
    singleStore();
    Http::fake(['*/graphql.json' => Http::response(['data' => ['products' => [
        'edges' => [['node' => ['id' => 'gid://shopify/Product/7', 'legacyResourceId' => '7', 'title' => 'Brush', 'handle' => 'brush', 'status' => 'ACTIVE', 'variants' => ['edges' => []]]]],
        'pageInfo' => ['hasNextPage' => false, 'endCursor' => null],
    ]]])]);

    $this->artisan('shopify:sync:products')->assertSuccessful();

    expect($own->id)->not->toBe(1)
        ->and(Product::pluck('store_id')->all())->toBe([$own->id])
        ->and(DB::table('shopify_sync_runs')->pluck('store_id')->all())->toBe([$own->id])
        ->and($own->fresh()->access_token)->toBe('row-token');
    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'main-store.myshopify.com') && $request->hasHeader('X-Shopify-Access-Token', 'shpat_main'));
});

it('gives the single store a row when it has none, and one only', function () {
    singleStore();

    $first = app(StoreRepository::class)->findByDomain('main-store.myshopify.com');
    $again = app(StoreRepository::class)->getActiveStores()->sole();

    expect(Store::count())->toBe(1)
        ->and($first->id)->toBe($again->id)
        ->and($first->exists)->toBeTrue()
        ->and($again->access_token)->toBe('shpat_main');
});

it('books the single store\'s own webhook to its own row', function () {
    Store::create(['shop_domain' => 'unrelated.myshopify.com', 'access_token' => 'x', 'status' => 'active']);
    $own = Store::create(['shop_domain' => 'main-store.myshopify.com', 'access_token' => 'x', 'status' => 'active']);
    singleStore();
    Queue::fake();

    shopifyWebhook(['id' => 1])->assertOk();

    expect(WebhookEvent::sole()->store_id)->toBe($own->id);
});

it('refuses to add another store in single-store mode', function () {
    singleStore();

    expect(fn () => app(StoreRepository::class)->createOrUpdate('other-store.myshopify.com', 'shpat_other'))
        ->toThrow(InvalidArgumentException::class);

    expect(Store::where('shop_domain', 'other-store.myshopify.com')->exists())->toBeFalse();
});

it('does not ask Shopify for a token it would throw away', function () {
    singleStore();
    Http::fake();

    expect(fn () => app(OAuthManager::class)->handleCallback(signedCallback(['code' => 'abc', 'shop' => 'other-store.myshopify.com', 'timestamp' => '1'])))
        ->toThrow(OAuthException::class, 'not the configured store');

    Http::assertNothingSent();
});

it('lands on the configured address after an install, with no route named home', function (?string $configured, string $expected) {
    config()->set('shopify.oauth.after_install_url', $configured);
    Http::fake(['*/admin/oauth/access_token' => Http::response(['access_token' => 'shpat_installed'])]);
    session(['shopify_oauth_state' => 'state-1']);

    $query = http_build_query(signedCallback(['code' => 'abc', 'shop' => 'fresh-shop.myshopify.com', 'state' => 'state-1', 'timestamp' => '1']));

    $this->get('/shopify/callback?' . $query)->assertRedirect($expected)->assertSessionHas('success');

    expect(Store::where('shop_domain', 'fresh-shop.myshopify.com')->sole()->access_token)->toBe('shpat_installed')
        ->and(Route::has('home'))->toBeFalse();
})->with([
    'default' => ['/', '/'],
    'empty' => [null, '/'],
    'own' => ['/admin/shopify/stores', '/admin/shopify/stores'],
]);

it('lands on the configured address when the install is refused', function () {
    $this->get('/shopify/callback?shop=fresh-shop.myshopify.com&code=abc&hmac=xyz&timestamp=1')
        ->assertRedirect('/')
        ->assertSessionHas('error');
});

it('can load the seeder the README names, and every alias composer registers', function () {
    $composer = json_decode((string) file_get_contents(__DIR__ . '/../../composer.json'), true);

    expect(class_exists(ShopifyRolesAndPermissionsSeeder::class))->toBeTrue()
        ->and($composer['autoload']['psr-4'])->toHaveKey('LaravelShopifySdk\\Database\\Seeders\\');

    foreach ($composer['extra']['laravel']['aliases'] ?? [] as $alias => $class) {
        expect(class_exists($class))->toBeTrue($alias);
    }

    foreach ($composer['extra']['laravel']['providers'] as $provider) {
        expect(class_exists($provider))->toBeTrue($provider);
    }
});

it('runs a handler once for a webhook delivered twice', function () {
    Store::create(['shop_domain' => 'main-store.myshopify.com', 'access_token' => 'x', 'status' => 'active']);
    countingHandler();

    shopifyWebhook(['id' => 1])->assertOk();
    shopifyWebhook(['id' => 1])->assertOk();

    expect(CountingWebhookHandler::$runs)->toBe(1)
        ->and(WebhookEvent::sole()->status)->toBe('processed');
});

it('runs the handler when webhooks are processed in the request', function () {
    Store::create(['shop_domain' => 'main-store.myshopify.com', 'access_token' => 'x', 'status' => 'active']);
    countingHandler();
    config()->set('queue.default', 'null');
    config()->set('shopify.webhooks.process_async', false);

    shopifyWebhook(['id' => 1])->assertOk();

    expect(CountingWebhookHandler::$runs)->toBe(1)
        ->and(WebhookEvent::sole()->status)->toBe('processed');
});

it('processes a failed webhook again when Shopify sends it again', function () {
    $store = Store::create(['shop_domain' => 'main-store.myshopify.com', 'access_token' => 'x', 'status' => 'active']);
    WebhookEvent::create(['store_id' => $store->id, 'topic' => 'orders/create', 'webhook_id' => 'wh-1', 'shop_domain' => $store->shop_domain, 'payload' => ['id' => 1], 'status' => 'failed']);
    countingHandler();

    shopifyWebhook(['id' => 1])->assertOk();

    expect(CountingWebhookHandler::$runs)->toBe(1)
        ->and(WebhookEvent::sole()->status)->toBe('processed');
});

it('keeps two deliveries apart when Shopify names no id', function () {
    Store::create(['shop_domain' => 'main-store.myshopify.com', 'access_token' => 'x', 'status' => 'active']);
    countingHandler();

    foreach ([1, 2] as $id) {
        $body = json_encode(['id' => $id]);
        $this->call('POST', '/shopify/webhooks', [], [], [], [
            'HTTP_X-Shopify-Hmac-SHA256' => base64_encode(hash_hmac('sha256', $body, 'test-webhook-secret', true)),
            'HTTP_X-Shopify-Shop-Domain' => 'main-store.myshopify.com',
            'HTTP_X-Shopify-Topic' => 'orders/create',
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertOk();
    }

    expect(WebhookEvent::orderBy('id')->get()->map(fn (WebhookEvent $event) => $event->payload['id'])->all())->toBe([1, 2])
        ->and(CountingWebhookHandler::$runs)->toBe(2);
});

it('answers 400 to a signed webhook that names no shop or no topic', function (string $missing) {
    $body = json_encode(['id' => 1]);
    $headers = [
        'HTTP_X-Shopify-Hmac-SHA256' => base64_encode(hash_hmac('sha256', $body, 'test-webhook-secret', true)),
        'HTTP_X-Shopify-Shop-Domain' => 'main-store.myshopify.com',
        'HTTP_X-Shopify-Topic' => 'orders/create',
        'CONTENT_TYPE' => 'application/json',
    ];
    unset($headers[$missing]);

    $this->call('POST', '/shopify/webhooks', [], [], [], $headers, $body)->assertStatus(400);

    expect(WebhookEvent::count())->toBe(0);
})->with(['HTTP_X-Shopify-Shop-Domain', 'HTTP_X-Shopify-Topic']);

it('answers 401 to a webhook signed with another secret', function () {
    Store::create(['shop_domain' => 'main-store.myshopify.com', 'access_token' => 'x', 'status' => 'active']);

    shopifyWebhook(['id' => 1], ['HTTP_X-Shopify-Hmac-SHA256' => base64_encode(hash_hmac('sha256', '{"id":1}', 'another-secret', true))])
        ->assertStatus(401);

    expect(WebhookEvent::count())->toBe(0);
});

it('fails the command when a store\'s sync fails', function (string $command) {
    Store::create(['shop_domain' => 'main-store.myshopify.com', 'access_token' => 'x', 'status' => 'active']);
    Http::fake(['*' => Http::response(['errors' => 'Unauthorized'], 401)]);

    $this->artisan($command)->assertFailed();
})->with([
    'shopify:sync:products',
    'shopify:sync:orders',
    'shopify:sync:customers',
    'shopify:sync:inventory',
    'shopify:sync:collections',
    'shopify:sync:all',
]);

it('does not run a handler for an event that is already processed', function () {
    $store = Store::create(['shop_domain' => 'main-store.myshopify.com', 'access_token' => 'x', 'status' => 'active']);
    $event = WebhookEvent::create(['store_id' => $store->id, 'topic' => 'orders/create', 'webhook_id' => 'wh-9', 'shop_domain' => $store->shop_domain, 'payload' => ['id' => 9], 'status' => 'pending']);
    countingHandler();

    $stale = WebhookEvent::find($event->id);
    ProcessWebhookJob::dispatchSync($event);
    ProcessWebhookJob::dispatchSync($stale);

    expect(CountingWebhookHandler::$runs)->toBe(1);
});

/**
 * Shopify answers every query with an empty page, except those whose text
 * holds one of the given words: these are refused.
 *
 * @param  array<int, string>  $refused
 */
function shopifyAnswersEmpty(array $refused = []): void
{
    Http::fake(function ($request) use ($refused) {
        foreach ($refused as $word) {
            if (str_contains((string) ($request['query'] ?? ''), $word)) {
                return Http::response(['errors' => 'Unauthorized'], 401);
            }
        }

        return Http::response(['data' => []]);
    });
}

function activeStore(string $domain = 'main-store.myshopify.com'): Store
{
    return Store::create(['shop_domain' => $domain, 'access_token' => 'x', 'status' => 'active']);
}

it('reports a collections sync that worked as a success', function () {
    activeStore();
    shopifyAnswersEmpty();

    $this->artisan('shopify:sync:collections')
        ->expectsOutputToContain('Synced 0 collections')
        ->doesntExpectOutputToContain('Sync failed')
        ->assertSuccessful();
});

it('reports every sync that worked as a success', function (string $command) {
    activeStore();
    shopifyAnswersEmpty();

    $this->artisan($command)->assertSuccessful();
})->with([
    'shopify:sync:products',
    'shopify:sync:orders',
    'shopify:sync:customers',
    'shopify:sync:inventory',
    'shopify:sync:all',
]);

it('fails the whole sync when one of the last five syncs recorded an error, and still runs the rest', function (string $refused, string $entity) {
    $store = activeStore();
    shopifyAnswersEmpty([$refused]);

    $this->artisan('shopify:sync:all')
        ->doesntExpectOutputToContain('Completed sync')
        ->assertFailed();

    expect(SyncRun::where('entity', $entity)->whereNotNull('errors')->count())->toBe(1)
        ->and(SyncRun::where('store_id', $store->id)->where('entity', 'metafields')->count())->toBe(1);
})->with([
    ['collections(', 'collections'],
    ['discountNodes(', 'discounts'],
    ['draftOrders(', 'draft_orders'],
]);

it('marks an event failed when its handler breaks with an error, and processes it when Shopify sends it again', function () {
    activeStore();
    countingHandler();
    config()->set('shopify.webhooks.process_async', false);
    CountingWebhookHandler::$breaks = true;

    shopifyWebhook(['id' => 1])->assertStatus(500);

    expect(WebhookEvent::sole()->status)->toBe('failed');

    CountingWebhookHandler::$breaks = false;
    shopifyWebhook(['id' => 1])->assertOk();

    expect(CountingWebhookHandler::$runs)->toBe(2)
        ->and(WebhookEvent::sole()->status)->toBe('processed');
});

it('processes again an event that an attempt left pending and never finished', function () {
    $store = activeStore();
    countingHandler();
    $event = WebhookEvent::create(['store_id' => $store->id, 'topic' => 'orders/create', 'webhook_id' => 'wh-1', 'shop_domain' => $store->shop_domain, 'payload' => ['id' => 1], 'status' => 'pending']);

    $this->travel(4)->minutes();
    shopifyWebhook(['id' => 1])->assertOk();
    expect(CountingWebhookHandler::$runs)->toBe(0);

    $this->travel(2)->minutes();
    shopifyWebhook(['id' => 1])->assertOk();

    expect(CountingWebhookHandler::$runs)->toBe(1)
        ->and($event->fresh()->status)->toBe('processed')
        ->and(WebhookEvent::count())->toBe(1);
});

it('does not queue a pending event twice within the waiting time', function () {
    $store = activeStore();
    Queue::fake();
    WebhookEvent::create(['store_id' => $store->id, 'topic' => 'orders/create', 'webhook_id' => 'wh-1', 'shop_domain' => $store->shop_domain, 'payload' => ['id' => 1], 'status' => 'pending']);

    $this->travel(6)->minutes();
    shopifyWebhook(['id' => 1])->assertOk();
    shopifyWebhook(['id' => 1])->assertOk();

    Queue::assertPushed(ProcessWebhookJob::class, 1);
});

it('retries an event that never finished, and leaves one that is still waiting', function () {
    $store = activeStore();
    Queue::fake();
    $make = fn (string $id, string $status) => WebhookEvent::create(['store_id' => $store->id, 'topic' => 'orders/create', 'webhook_id' => $id, 'shop_domain' => $store->shop_domain, 'payload' => [], 'status' => $status]);

    $old = $make('old', 'pending');
    $done = $make('done', 'processed');
    $this->travel(6)->minutes();
    $fresh = $make('fresh', 'pending');
    $failed = $make('failed', 'failed');

    $this->artisan('shopify:webhooks:retry')->assertSuccessful();

    Queue::assertPushed(ProcessWebhookJob::class, 2);
    Queue::assertPushed(ProcessWebhookJob::class, fn ($job) => $job->event->is($old));
    Queue::assertPushed(ProcessWebhookJob::class, fn ($job) => $job->event->is($failed));
    Queue::assertNotPushed(ProcessWebhookJob::class, fn ($job) => $job->event->is($fresh) || $job->event->is($done));

    // Retried a moment ago: not retried again by the next run.
    $this->artisan('shopify:webhooks:retry')->expectsOutputToContain('No failed webhook events found')->assertSuccessful();
});

it('leaves the event failed when the queue gives the job up', function () {
    $store = activeStore();
    $event = WebhookEvent::create(['store_id' => $store->id, 'topic' => 'orders/create', 'webhook_id' => 'wh-1', 'shop_domain' => $store->shop_domain, 'payload' => [], 'status' => 'pending']);

    (new ProcessWebhookJob($event))->failed(new RuntimeException('timed out'));

    expect($event->fresh()->status)->toBe('failed')
        ->and($event->fresh()->error)->toBe('timed out');
});

it('marks a store uninstalled even when the app maps no handler for it', function (bool $async) {
    $store = activeStore();
    config()->set('shopify.webhooks.handlers', []);
    config()->set('shopify.webhooks.process_async', $async);
    config()->set('queue.default', 'sync');

    shopifyWebhook(['id' => 1], ['HTTP_X-Shopify-Topic' => 'app/uninstalled'])->assertOk();

    expect($store->fresh()->status)->toBe(Store::STATUS_INACTIVE);
})->with([true, false]);

it('keeps the app\'s own handler for an uninstall', function () {
    $store = activeStore();
    countingHandler();
    config()->set('shopify.webhooks.handlers', ['app/uninstalled' => CountingWebhookHandler::class]);

    shopifyWebhook(['id' => 1], ['HTTP_X-Shopify-Topic' => 'app/uninstalled'])->assertOk();

    expect(CountingWebhookHandler::$runs)->toBe(1)
        ->and($store->fresh()->status)->toBe(Store::STATUS_ACTIVE);
});

it('survives another process making the single store\'s row first', function () {
    singleStore();
    $raced = false;
    Store::creating(function () use (&$raced) {
        if (! $raced) {
            $raced = true;
            DB::table('shopify_stores')->insert(['shop_domain' => 'main-store.myshopify.com', 'access_token' => 'theirs', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        }
    });

    $store = app(StoreRepository::class)->findByDomain('main-store.myshopify.com');

    expect($store?->exists)->toBeTrue()
        ->and(Store::count())->toBe(1)
        ->and($store->id)->toBe(Store::sole()->id);
});

it('writes a domain one way wherever it comes from', function () {
    singleStore();
    config()->set('shopify.single_store.shop_domain', 'https://Main-Store.myshopify.com/');

    $this->artisan('shopify:setup', ['--custom-domain' => 'shop.example'])->assertSuccessful();
    $own = app(StoreRepository::class)->findByDomain('main-store.myshopify.com');
    Store::create(['shop_domain' => 'another.myshopify.com', 'access_token' => 'x', 'status' => 'active']);

    expect(Store::where('shop_domain', 'main-store.myshopify.com')->count())->toBe(1)
        ->and(Store::count())->toBe(2)
        ->and($own->custom_domain)->toBe('shop.example')
        ->and(StoreChoice::known(null))->toBe($own->id);
});

it('opens the panel on the configured store when another row comes first', function () {
    Store::create(['shop_domain' => 'another.myshopify.com', 'access_token' => 'x', 'status' => 'active']);
    $own = activeStore();
    config()->set('shopify.single_store.shop_domain', 'https://Main-Store.myshopify.com/');

    expect(StoreChoice::known(null))->toBe($own->id)
        ->and((fn () => $this->knownStoreId(null))->call(new Analytics))->toBe($own->id);
});

it('uses the row\'s own token when the config names none', function () {
    singleStore();
    config()->set('shopify.single_store.access_token', null);
    $repository = app(StoreRepository::class);

    expect($repository->findByDomain('main-store.myshopify.com'))->toBeNull()
        ->and($repository->getActiveStores())->toHaveCount(0)
        ->and(Store::count())->toBe(0);

    $row = Store::create(['shop_domain' => 'main-store.myshopify.com', 'access_token' => 'from-oauth', 'status' => 'active']);

    expect($repository->findByDomain('main-store.myshopify.com')?->access_token)->toBe('from-oauth')
        ->and($repository->getActiveStores()->sole()->id)->toBe($row->id);

    $row->markAsInactive();

    expect($repository->getActiveStores())->toHaveCount(0);
});

it('keeps the token an install brings for the single store', function () {
    singleStore();
    config()->set('shopify.single_store.access_token', null);

    $store = app(StoreRepository::class)->createOrUpdate('Main-Store.myshopify.com', 'from-install', 'read_products');

    expect($store->shop_domain)->toBe('main-store.myshopify.com')
        ->and(Store::sole()->access_token)->toBe('from-install')
        ->and(Store::sole()->scopes)->toBe('read_products');
});

it('uses the config\'s token for the single store and leaves the row\'s as it is', function () {
    singleStore();
    Store::create(['shop_domain' => 'main-store.myshopify.com', 'access_token' => 'older', 'status' => 'active']);

    $store = app(StoreRepository::class)->findByDomain('main-store.myshopify.com');
    $store->update(['custom_domain' => 'shop.example']);

    expect($store->access_token)->toBe('shpat_main')
        ->and(Store::sole()->access_token)->toBe('older')
        ->and(Store::sole()->custom_domain)->toBe('shop.example');
});

it('measures how long a sync took, whatever part of a second it started in', function (string $syncer) {
    $store = activeStore();
    shopifyAnswersEmpty();
    $this->travelTo(now()->startOfSecond()->addMilliseconds(900));

    $run = app($syncer)->sync($store);

    expect($run->fresh()->duration_ms)->toBeGreaterThanOrEqual(0)->toBeLessThan(500);
})->with([DiscountSyncer::class, DraftOrderSyncer::class, FulfillmentSyncer::class, MetafieldSyncer::class]);

it('marks the event failed inside the job itself when the handler breaks with an error', function () {
    $store = activeStore();
    countingHandler();
    CountingWebhookHandler::$breaks = true;
    $event = WebhookEvent::create(['store_id' => $store->id, 'topic' => 'orders/create', 'webhook_id' => 'wh-1', 'shop_domain' => $store->shop_domain, 'payload' => [], 'status' => 'pending']);

    expect(fn () => (new ProcessWebhookJob($event))->handle())->toThrow(TypeError::class);

    expect($event->fresh()->status)->toBe('failed')
        ->and($event->fresh()->error)->toBe('handler broke');
});

it('hands back the single store with the config\'s token after an install', function () {
    singleStore();

    $store = app(StoreRepository::class)->createOrUpdate('main-store.myshopify.com', 'from-install');

    expect($store->access_token)->toBe('shpat_main')
        ->and(Store::sole()->access_token)->toBe('from-install');
});

function webhookEvent(Store $store, string $id, string $status = 'pending', string $topic = 'orders/create'): WebhookEvent
{
    return WebhookEvent::create(['store_id' => $store->id, 'topic' => $topic, 'webhook_id' => $id, 'shop_domain' => $store->shop_domain, 'payload' => ['id' => 1], 'status' => $status]);
}

it('leaves old events to history unless it is told to take them', function (string $status) {
    $store = activeStore();
    config()->set('shopify.webhooks.handlers', ['app/uninstalled' => \LaravelShopifySdk\Webhooks\Handlers\AppUninstalledHandler::class]);
    config()->set('queue.default', 'sync');
    $event = webhookEvent($store, 'wh-old', $status, 'app/uninstalled');

    $this->travel(47)->hours();
    expect(WebhookEvent::query()->needingProcessingAgain(48)->count())->toBe(1);

    $this->travel(2)->hours();
    $this->artisan('shopify:webhooks:retry')
        ->expectsOutputToContain('No failed webhook events found')
        ->expectsOutputToContain('1 older event(s) left alone')
        ->assertSuccessful();

    expect($store->fresh()->status)->toBe(Store::STATUS_ACTIVE)
        ->and($event->fresh()->status)->toBe($status);

    $this->artisan('shopify:webhooks:retry', ['--hours' => 50])->assertSuccessful();

    expect($store->fresh()->status)->toBe(Store::STATUS_INACTIVE)
        ->and($event->fresh()->status)->toBe('processed');
})->with(['pending', 'failed', 'processing']);

it('takes events of any age when asked for all', function () {
    $store = activeStore();
    Queue::fake();
    webhookEvent($store, 'wh-1', 'failed');
    $this->travel(90)->days();

    $this->artisan('shopify:webhooks:retry', ['--all' => true])
        ->doesntExpectOutputToContain('older event(s)')
        ->assertSuccessful();

    Queue::assertPushed(ProcessWebhookJob::class, 1);
});

it('changes nothing in a dry run', function () {
    $store = activeStore();
    Queue::fake();
    $event = webhookEvent($store, 'wh-1', 'failed');
    $before = $event->fresh()->getAttributes();

    $this->artisan('shopify:webhooks:retry', ['--dry-run' => true])->assertSuccessful();

    Queue::assertNothingPushed();
    expect($event->fresh()->getAttributes())->toBe($before);
});

it('runs the events itself when webhooks are handled inside the request', function () {
    $store = activeStore();
    countingHandler();
    config()->set('shopify.webhooks.process_async', false);
    // A queue nobody works: a job sent there would never run.
    config()->set('queue.default', 'null');
    $good = webhookEvent($store, 'wh-good', 'failed');
    $lost = webhookEvent($store, 'wh-lost', 'processing');
    $this->travel(6)->minutes();

    $this->artisan('shopify:webhooks:retry')
        ->expectsOutputToContain('Processed 2 event(s), 0 failed again')
        ->assertSuccessful();

    expect(CountingWebhookHandler::$runs)->toBe(2)
        ->and($good->fresh()->status)->toBe('processed')
        ->and($lost->fresh()->status)->toBe('processed');

    $bad = webhookEvent($store, 'wh-bad', 'failed');
    CountingWebhookHandler::$breaks = true;

    $this->artisan('shopify:webhooks:retry')
        ->expectsOutputToContain('Processed 0 event(s), 1 failed again')
        ->assertFailed();

    expect($bad->fresh()->status)->toBe('failed')
        ->and($bad->fresh()->error)->toBe('handler broke');
});

it('takes the events tried longest ago first, so none waits behind the same ones', function () {
    $store = activeStore();
    Queue::fake();
    $first = webhookEvent($store, 'a', 'failed');
    $this->travel(1)->minutes();
    $second = webhookEvent($store, 'b', 'failed');
    $this->travel(1)->minutes();
    $third = webhookEvent($store, 'c', 'failed');
    $this->travel(10)->minutes();

    $this->artisan('shopify:webhooks:retry', ['--limit' => 2])->assertSuccessful();
    Queue::assertPushed(ProcessWebhookJob::class, fn ($job) => $job->event->is($first));
    Queue::assertPushed(ProcessWebhookJob::class, fn ($job) => $job->event->is($second));
    Queue::assertNotPushed(ProcessWebhookJob::class, fn ($job) => $job->event->is($third));

    // The two fail again; the third is still the one tried longest ago.
    $this->travel(1)->minutes();
    $first->markFailed('again');
    $second->markFailed('again');

    $this->artisan('shopify:webhooks:retry', ['--limit' => 2])->assertSuccessful();

    Queue::assertPushed(ProcessWebhookJob::class, fn ($job) => $job->event->is($third));
});

it('gives an event to one attempt at a time', function () {
    $store = activeStore();
    $event = webhookEvent($store, 'wh-1');
    $other = WebhookEvent::find($event->id);

    expect($event->claim())->toBeTrue()
        ->and($other->claim())->toBeFalse()
        ->and($other->status)->toBe('processing');

    $this->travel(4)->minutes();
    expect($other->claim())->toBeFalse();

    $this->travel(2)->minutes();
    expect($other->claim())->toBeTrue();

    // The first attempt lost the event: what it reports no longer counts.
    expect($event->markProcessed())->toBeFalse()
        ->and($event->markFailed('late'))->toBeFalse()
        ->and($other->fresh()->status)->toBe('processing')
        ->and($other->fresh()->error)->toBeNull();

    expect($other->markProcessed())->toBeTrue();
    $this->travel(1)->hours();

    expect($other->claim())->toBeFalse()
        ->and($other->release())->toBeFalse()
        ->and($event->fresh()->status)->toBe('processed')
        ->and($event->fresh()->claim_token)->toBeNull();
});

it('does not take an event back from an attempt that is working on it', function (string $status) {
    $store = activeStore();
    countingHandler();
    config()->set('shopify.webhooks.process_async', false);
    $event = webhookEvent($store, 'wh-1', $status);
    $before = $event->fresh()->getAttributes();

    expect($event->release())->toBeFalse();
    $this->artisan('shopify:webhooks:retry')->assertSuccessful();
    shopifyWebhook(['id' => 1])->assertOk();

    expect(CountingWebhookHandler::$runs)->toBe(0)
        ->and($event->fresh()->getAttributes())->toBe($before);

    $this->travel(6)->minutes();

    expect($event->release())->toBeTrue()
        ->and($event->status)->toBe('pending');
})->with(['processing', 'pending']);

it('skips an event another attempt took while the retry was working on the one before it', function () {
    $store = activeStore();
    config()->set('shopify.webhooks.process_async', false);
    config()->set('shopify.webhooks.handlers', ['orders/create' => ClaimingWebhookHandler::class]);
    $first = webhookEvent($store, 'a', 'failed');
    $this->travel(1)->minutes();
    $second = webhookEvent($store, 'b', 'failed');
    ClaimingWebhookHandler::$runs = [];
    ClaimingWebhookHandler::$takes = $second->id;

    $this->artisan('shopify:webhooks:retry')->assertSuccessful();

    expect(ClaimingWebhookHandler::$runs)->toBe([$first->id])
        ->and($second->fresh()->status)->toBe('processing');
});

class ClaimingWebhookHandler implements WebhookHandlerInterface
{
    /** @var array<int, int> */
    public static array $runs = [];

    public static ?int $takes = null;

    public function handle(WebhookEvent $event): void
    {
        self::$runs[] = $event->id;

        // Another attempt takes the next event while this one runs.
        if (self::$takes !== null) {
            WebhookEvent::find(self::$takes)->claim();
            self::$takes = null;
        }
    }
}

it('fails an event nobody is working on when the queue gives its job up, and leaves a live attempt alone', function () {
    $store = activeStore();
    $waiting = webhookEvent($store, 'waiting');
    $held = webhookEvent($store, 'held');
    $holder = WebhookEvent::find($held->id);
    $holder->claim();

    (new ProcessWebhookJob($waiting))->failed(new RuntimeException('gave up'));
    (new ProcessWebhookJob($held))->failed(new RuntimeException('gave up'));

    expect($waiting->fresh()->status)->toBe('failed')
        ->and($waiting->fresh()->error)->toBe('gave up')
        ->and($held->fresh()->status)->toBe('processing')
        ->and($holder->markProcessed())->toBeTrue();

    $lost = webhookEvent($store, 'lost', 'processing');
    $this->travel(6)->minutes();
    (new ProcessWebhookJob($lost))->failed(new RuntimeException('timed out'));

    expect($lost->fresh()->status)->toBe('failed');
});

it('waits five minutes and looks back two days when the config names neither', function () {
    config()->set('shopify.webhooks', ['handlers' => []]);

    expect(WebhookEvent::staleAfterMinutes())->toBe(5)
        ->and(WebhookEvent::retryWithinHours())->toBe(48);
});

it('draws the picture for a missing image itself instead of asking another site', function () {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../../src'));
    $outside = [];

    foreach ($files as $file) {
        if ($file->isFile() && preg_match('/placehold\.co|via\.placeholder\.com/', (string) file_get_contents($file->getPathname()))) {
            $outside[] = $file->getFilename();
        }
    }

    expect($outside)->toBe([])
        ->and(Ui::noImage())->toStartWith('data:image/svg+xml;base64,')
        ->and(base64_decode(substr(Ui::noImage(), 26)))->toContain('<svg');
});

it('fails the last four syncs like the others when Shopify refuses', function (string $command, string $refused) {
    activeStore();
    shopifyAnswersEmpty([$refused]);

    $this->artisan($command)->assertFailed();
})->with([
    ['shopify:sync:discounts', 'discountNodes('],
    ['shopify:sync:draft-orders', 'draftOrders('],
    ['shopify:sync:fulfillments', 'orders('],
    ['shopify:sync:metafields', 'products('],
]);

it('reports the last four syncs that worked as a success', function (string $command) {
    activeStore();
    shopifyAnswersEmpty();

    $this->artisan($command)->assertSuccessful();
})->with(['shopify:sync:discounts', 'shopify:sync:draft-orders', 'shopify:sync:fulfillments', 'shopify:sync:metafields']);

it('knows only the single store in the last four syncs too', function (string $command) {
    singleStore();
    Store::create(['shop_domain' => 'other-store.myshopify.com', 'access_token' => 'x', 'status' => 'active']);
    shopifyAnswersEmpty();

    $this->artisan($command, ['--store' => 'other-store.myshopify.com'])->assertFailed();
    Http::assertNothingSent();

    $this->artisan($command)->assertSuccessful();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'main-store.myshopify.com') && $request->hasHeader('X-Shopify-Access-Token', 'shpat_main'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'other-store'));
})->with(['shopify:sync:discounts', 'shopify:sync:draft-orders', 'shopify:sync:fulfillments', 'shopify:sync:metafields']);

it('does not run the handler while another attempt holds the event', function () {
    $store = activeStore();
    countingHandler();
    $event = webhookEvent($store, 'wh-1');
    WebhookEvent::find($event->id)->claim();

    ProcessWebhookJob::dispatchSync($event);
    shopifyWebhook(['id' => 1])->assertOk();

    expect(CountingWebhookHandler::$runs)->toBe(0)
        ->and($event->fresh()->status)->toBe('processing');

    $this->travel(6)->minutes();
    shopifyWebhook(['id' => 1])->assertOk();

    expect(CountingWebhookHandler::$runs)->toBe(1)
        ->and($event->fresh()->status)->toBe('processed');
});

it('waits as long as the config says before it counts an attempt as lost', function () {
    $store = activeStore();
    config()->set('shopify.webhooks.stale_after_minutes', 30);
    $event = webhookEvent($store, 'wh-1', 'processing');

    $this->travel(29)->minutes();
    expect($event->fresh()->needsProcessingAgain())->toBeFalse()
        ->and(WebhookEvent::query()->needingProcessingAgain()->count())->toBe(0)
        ->and($event->claim())->toBeFalse();

    $this->travel(2)->minutes();
    expect($event->fresh()->needsProcessingAgain())->toBeTrue()
        ->and(WebhookEvent::query()->needingProcessingAgain()->count())->toBe(1)
        ->and($event->claim())->toBeTrue();
});

it('processes a webhook when the config has no handlers at all', function () {
    activeStore();
    config()->set('shopify.webhooks.handlers', null);
    config()->set('queue.default', 'sync');

    shopifyWebhook(['id' => 1])->assertOk();

    expect(WebhookEvent::sole()->status)->toBe('processed');
});

it('does not put a finished event back in line', function () {
    $store = activeStore();
    Queue::fake();
    $event = webhookEvent($store, 'wh-1', 'failed');
    WebhookEvent::retrieved(function (WebhookEvent $listed) {
        WebhookEvent::query()->whereKey($listed->getKey())->update(['status' => 'processed']);
    });

    $this->artisan('shopify:webhooks:retry')->assertSuccessful();
    WebhookEvent::flushEventListeners();

    Queue::assertNothingPushed();
    expect($event->fresh()->status)->toBe('processed');
});

it('retries on the queue the webhooks use', function () {
    $store = activeStore();
    Queue::fake();
    config()->set('shopify.webhooks.queue', 'webhooks');
    WebhookEvent::create(['store_id' => $store->id, 'topic' => 'orders/create', 'webhook_id' => 'wh-1', 'shop_domain' => $store->shop_domain, 'payload' => [], 'status' => 'failed']);

    $this->artisan('shopify:webhooks:retry')->assertSuccessful();

    Queue::assertPushedOn('webhooks', ProcessWebhookJob::class);
});

it('queues a failed event once when Shopify repeats it twice, and clears its error', function () {
    $store = activeStore();
    Queue::fake();
    $event = WebhookEvent::create(['store_id' => $store->id, 'topic' => 'orders/create', 'webhook_id' => 'wh-1', 'shop_domain' => $store->shop_domain, 'payload' => ['id' => 1], 'status' => 'failed', 'error' => 'boom']);

    shopifyWebhook(['id' => 1])->assertOk();
    shopifyWebhook(['id' => 1])->assertOk();

    Queue::assertPushed(ProcessWebhookJob::class, 1);
    expect($event->fresh()->status)->toBe('pending')
        ->and($event->fresh()->error)->toBeNull();
});

it('never marks a finished event failed', function () {
    $store = activeStore();
    countingHandler();
    $event = WebhookEvent::create(['store_id' => $store->id, 'topic' => 'orders/create', 'webhook_id' => 'wh-1', 'shop_domain' => $store->shop_domain, 'payload' => [], 'status' => 'pending']);
    $slow = new ProcessWebhookJob(WebhookEvent::find($event->id));

    ProcessWebhookJob::dispatchSync($event);
    $slow->failed(new RuntimeException('too late'));

    expect($event->fresh()->status)->toBe('processed')
        ->and($event->fresh()->error)->toBeNull();
});

it('counts the waiting time of an event from the start of its job', function () {
    $store = activeStore();
    Queue::fake();
    $event = WebhookEvent::create(['store_id' => $store->id, 'topic' => 'orders/create', 'webhook_id' => 'wh-1', 'shop_domain' => $store->shop_domain, 'payload' => [], 'status' => 'pending']);
    $this->travel(10)->minutes();

    // The job starts and is still running when Shopify repeats the delivery.
    config()->set('shopify.webhooks.handlers', ['orders/create' => RepeatingWebhookHandler::class]);
    (new ProcessWebhookJob($event))->handle();

    Queue::assertNothingPushed();
    expect($event->fresh()->status)->toBe('processed');
});

class RepeatingWebhookHandler implements WebhookHandlerInterface
{
    public function handle(WebhookEvent $event): void
    {
        shopifyWebhook(['id' => 1])->assertOk();
    }
}

it('installs the configured shop when the config has no token and there is no row yet', function () {
    singleStore();
    config()->set('shopify.single_store.access_token', null);
    Http::fake(['*/admin/oauth/access_token' => Http::response(['access_token' => 'shpat_installed'])]);
    session(['shopify_oauth_state' => 'state-1']);
    $query = http_build_query(signedCallback(['code' => 'abc', 'shop' => 'main-store.myshopify.com', 'state' => 'state-1', 'timestamp' => '1']));

    $this->get('/shopify/callback?' . $query)->assertSessionHas('success');

    expect(Store::sole()->access_token)->toBe('shpat_installed')
        ->and(app(StoreRepository::class)->getActiveStores()->sole()->access_token)->toBe('shpat_installed');
});

it('finds a row an older version wrote with capitals instead of making a second one', function () {
    singleStore();
    Store::create(['shop_domain' => 'another.myshopify.com', 'access_token' => 'x', 'status' => 'active']);
    $old = Store::create(['shop_domain' => 'Main-Store.myshopify.com', 'access_token' => 'older', 'status' => 'active']);

    $this->artisan('shopify:setup', ['--domain' => 'Main-Store.myshopify.com', '--token' => 'newer'])->assertSuccessful();
    $found = app(StoreRepository::class)->findByDomain('main-store.myshopify.com');
    app(StoreRepository::class)->createOrUpdate('main-store.myshopify.com', 'installed');

    expect(Store::count())->toBe(2)
        ->and($found->id)->toBe($old->id)
        ->and($old->fresh()->access_token)->toBe('installed')
        ->and(StoreChoice::known(null))->toBe($old->id)
        ->and((fn () => $this->knownStoreId(null))->call(new Analytics))->toBe($old->id);
});

it('leaves an uninstall alone when the app maps the topic to nothing', function () {
    $store = activeStore();
    config()->set('shopify.webhooks.handlers', ['app/uninstalled' => null]);
    config()->set('queue.default', 'sync');

    shopifyWebhook(['id' => 1], ['HTTP_X-Shopify-Topic' => 'app/uninstalled'])->assertOk();

    expect($store->fresh()->status)->toBe(Store::STATUS_ACTIVE);
});

it('lets the queue try a failed job again', function () {
    $store = activeStore();
    countingHandler();
    CountingWebhookHandler::$breaks = true;
    $job = new ProcessWebhookJob(webhookEvent($store, 'wh-1'));

    expect(fn () => $job->handle())->toThrow(TypeError::class);

    CountingWebhookHandler::$breaks = false;
    $job->handle();

    expect(CountingWebhookHandler::$runs)->toBe(2)
        ->and(WebhookEvent::sole()->status)->toBe('processed')
        ->and(WebhookEvent::sole()->error)->toBeNull();
});

it('keeps one event for a delivery two requests bring at the same moment', function () {
    $store = activeStore();
    Queue::fake();
    $raced = false;
    WebhookEvent::creating(function () use (&$raced, $store) {
        if (! $raced) {
            $raced = true;
            DB::table('shopify_webhook_events')->insert(['store_id' => $store->id, 'shop_domain' => $store->shop_domain, 'topic' => 'orders/create', 'webhook_id' => 'wh-1', 'payload' => '{}', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        }
    });

    shopifyWebhook(['id' => 1])->assertOk();
    WebhookEvent::flushEventListeners();

    // The other request owns the event and queues it.
    expect(WebhookEvent::count())->toBe(1);
    Queue::assertNothingPushed();
});

it('still keeps deliveries without an id apart under the unique index', function () {
    activeStore();
    Queue::fake();

    shopifyWebhook(['id' => 1], ['HTTP_X-Shopify-Webhook-Id' => ''])->assertOk();
    shopifyWebhook(['id' => 2], ['HTTP_X-Shopify-Webhook-Id' => ''])->assertOk();

    expect(WebhookEvent::count())->toBe(2);
});

it('makes deliveries unique without losing the rows an older version stored twice', function () {
    $store = activeStore();
    $migration = require __DIR__ . '/../../database/migrations/2026_11_30_000001_make_webhook_deliveries_unique.php';
    $migration->down();

    $row = ['store_id' => $store->id, 'shop_domain' => $store->shop_domain, 'topic' => 'orders/create', 'payload' => '{}', 'status' => 'processed', 'created_at' => now(), 'updated_at' => now()];
    $first = DB::table('shopify_webhook_events')->insertGetId($row + ['webhook_id' => 'wh-1']);
    $second = DB::table('shopify_webhook_events')->insertGetId(['status' => 'failed', 'webhook_id' => 'wh-1'] + $row);
    $third = DB::table('shopify_webhook_events')->insertGetId($row + ['webhook_id' => 'wh-1']);
    $other = DB::table('shopify_webhook_events')->insertGetId(['topic' => 'orders/updated', 'webhook_id' => 'wh-1', 'status' => 'failed'] + $row);
    $noId = DB::table('shopify_webhook_events')->insertGetId($row + ['webhook_id' => null]);
    DB::table('shopify_webhook_events')->insert($row + ['webhook_id' => null]);

    $migration->up();

    $rows = DB::table('shopify_webhook_events')->orderBy('id')->get()->keyBy('id');

    expect($rows->map->webhook_id->all())->toBe([
        $first => 'wh-1',
        $second => 'wh-1#' . $second,
        $third => 'wh-1#' . $third,
        $other => 'wh-1',
        $noId => null,
        $noId + 1 => null,
    ]);

    // A copy is closed, so the retry does not run the delivery again.
    expect($rows[$second]->status)->toBe('processed')
        ->and($rows[$second]->error)->toBe("Duplicate of event {$first}")
        ->and($rows[$third]->error)->toBeNull()
        ->and($rows[$other]->status)->toBe('failed')
        ->and(WebhookEvent::query()->needingProcessingAgain()->pluck('id')->all())->toBe([$other]);

    expect(fn () => DB::table('shopify_webhook_events')->insert($row + ['webhook_id' => 'wh-1']))
        ->toThrow(Illuminate\Database\UniqueConstraintViolationException::class);
});

it('counts a delivery as processed when any of its stored copies was', function () {
    $store = activeStore();
    $migration = require __DIR__ . '/../../database/migrations/2026_11_30_000001_make_webhook_deliveries_unique.php';
    $migration->down();

    $row = ['store_id' => $store->id, 'shop_domain' => $store->shop_domain, 'topic' => 'orders/create', 'payload' => '{}', 'webhook_id' => 'wh-1', 'created_at' => now(), 'updated_at' => now()];
    $first = DB::table('shopify_webhook_events')->insertGetId($row + ['status' => 'failed', 'error' => 'boom']);
    $second = DB::table('shopify_webhook_events')->insertGetId($row + ['status' => 'pending']);
    $third = DB::table('shopify_webhook_events')->insertGetId($row + ['status' => 'processed']);
    $alone = DB::table('shopify_webhook_events')->insertGetId(['webhook_id' => 'wh-2', 'status' => 'failed'] + $row);
    DB::table('shopify_webhook_events')->insert(['webhook_id' => 'wh-2', 'status' => 'pending'] + $row);

    $migration->up();

    $rows = DB::table('shopify_webhook_events')->orderBy('id')->get()->keyBy('id');

    expect($rows[$first]->status)->toBe('processed')
        ->and($rows[$first]->error)->toBe("Processed as event {$third}")
        ->and($rows[$second]->status)->toBe('processed')
        ->and($rows[$third]->error)->toBeNull()
        // No copy of the other delivery was processed: its first row stays open.
        ->and($rows[$alone]->status)->toBe('failed')
        ->and($rows[$alone]->error)->toBeNull()
        ->and(WebhookEvent::query()->needingProcessingAgain()->pluck('id')->all())->toBe([$alone]);
});

it('runs the webhook migrations again without harm after a step that failed', function () {
    $store = activeStore();
    $unique = require __DIR__ . '/../../database/migrations/2026_11_30_000001_make_webhook_deliveries_unique.php';
    $token = require __DIR__ . '/../../database/migrations/2026_11_30_000002_add_claim_token_to_webhook_events.php';

    // Both are in place already: a second run changes nothing and does not stop.
    $unique->up();
    $token->up();

    expect(Schema::hasIndex('shopify_webhook_events', 'shopify_webhook_events_delivery_unique'))->toBeTrue()
        ->and(Schema::hasColumn('shopify_webhook_events', 'claim_token'))->toBeTrue();

    $token->down();
    $token->down();
    expect(Schema::hasColumn('shopify_webhook_events', 'claim_token'))->toBeFalse()
        ->and(Schema::hasIndex('shopify_webhook_events', 'shopify_webhook_events_delivery_unique'))->toBeTrue();

    $unique->down();
    expect(Schema::hasIndex('shopify_webhook_events', 'shopify_webhook_events_delivery_unique'))->toBeFalse();

    // The index step fails on a duplicate that arrives after the clean-up
    // would have run; the next run starts over and finishes.
    $unique->up();
    $token->up();
    $event = webhookEvent($store, 'wh-1');

    expect($event->claim())->toBeTrue()
        ->and($event->fresh()->claim_token)->not->toBeNull();
});

it('closes nothing through an instance that holds no attempt', function () {
    $event = webhookEvent(activeStore(), 'wh-1');

    expect($event->markProcessed())->toBeFalse()
        ->and($event->fresh()->status)->toBe('pending')
        ->and($event->fresh()->processed_at)->toBeNull();
});

it('prints what a product holds as text, not as markup', function () {
    app()->register(\Livewire\LivewireServiceProvider::class);
    app()->register(\Filament\Support\SupportServiceProvider::class);
    $store = activeStore();
    $attack = '"><img src=x onerror=alert(1)>';

    $product = Product::create([
        'store_id' => $store->id,
        'shopify_id' => 'local_' . $attack,
        'title' => 'Lamp',
        'handle' => $attack,
        'status' => 'ACTIVE',
        'payload' => [
            'featuredImage' => ['url' => 'https://cdn.example.com/a.jpg' . $attack],
            'media' => [['originalSource' => "https://cdn.example.com/b.jpg');alert(1);//" . $attack, 'alt' => $attack]],
        ],
    ]);

    $header = (string) ProductResource::headerHtml($product);
    $gallery = (string) ProductResource::galleryHtml($product);

    expect($header)->not->toContain('<img src=x')
        ->toContain(e($attack))
        ->and($gallery)->not->toContain('<img src=x')
        ->not->toContain("');alert")
        ->toContain("src=this.querySelector('img').src");
});

it('keeps the markup of a product description and drops what would run', function () {
    app()->register(\Livewire\LivewireServiceProvider::class);
    app()->register(\Filament\Support\SupportServiceProvider::class);

    $product = Product::create([
        'store_id' => activeStore()->id,
        'shopify_id' => 'gid://shopify/Product/1',
        'title' => 'Lamp',
        'payload' => ['descriptionHtml' => '<p>Warm <strong>light</strong></p><script>alert(1)</script><img src=x onerror=alert(1)>'],
    ]);

    expect((string) ProductResource::descriptionHtml($product))
        ->toContain('<strong>light</strong>')
        ->not->toContain('<script')
        ->not->toContain('onerror');
})->skip(
    class_exists(\Symfony\Component\HtmlSanitizer\Parser\NativeParser::class) && ! class_exists(\Dom\HTMLDocument::class),
    'the installed symfony/html-sanitizer needs PHP 8.4',
);

it('ignores the failure of an attempt that lost the event to another one', function () {
    $store = activeStore();
    $late = webhookEvent($store, 'wh-1');
    $late->claim();
    $this->travel(6)->minutes();
    $current = WebhookEvent::find($late->id);
    $current->claim();

    expect($late->markFailed('late'))->toBeFalse()
        ->and($current->fresh()->status)->toBe('processing')
        ->and($current->fresh()->error)->toBeNull()
        ->and($current->markFailed('real'))->toBeTrue()
        ->and($current->fresh()->error)->toBe('real');
});
