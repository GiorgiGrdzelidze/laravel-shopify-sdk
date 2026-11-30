<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use LaravelShopifySdk\Filament\Resources\OrderResource\Pages\ListOrders;
use LaravelShopifySdk\Filament\Support\StoreChoice;
use LaravelShopifySdk\Helpers\CurrencyHelper;
use LaravelShopifySdk\Models\Core\Store;
use LaravelShopifySdk\Sync\OrderSyncer;
use LaravelShopifySdk\Sync\ProductSyncer;

function currencyStore(string $domain, string $currency = 'USD', string $status = 'active'): Store
{
    return Store::create(['shop_domain' => $domain, 'access_token' => 'token', 'mode' => 'token', 'status' => $status, 'currency' => $currency]);
}

/**
 * @param  array<string, mixed>  $data  what Shopify answers beside an empty page of the asked entity
 */
function shopifyAnswers(string $entity, array $data): void
{
    Http::fake(['*/graphql.json' => Http::response(['data' => $data + [$entity => ['edges' => [], 'pageInfo' => ['hasNextPage' => false, 'endCursor' => null]]]])]);
}

it('takes the store currency from Shopify while it pulls orders or products, in the same request', function (string $syncer, string $entity) {
    $store = currencyStore('shop.myshopify.com');
    shopifyAnswers($entity, ['shop' => ['currencyCode' => 'GEL']]);

    app($syncer)->sync($store);

    expect($store->fresh()->currency)->toBe('GEL');
    Http::assertSentCount(1);
    Http::assertSent(fn ($request): bool => str_contains((string) $request['query'], 'shop { currencyCode }') && str_contains((string) $request['query'], $entity . '(first:'));
})->with([
    [OrderSyncer::class, 'orders'],
    [ProductSyncer::class, 'products'],
]);

it('keeps the stored currency when Shopify names none or names something that is no currency', function (array $shop) {
    $store = currencyStore('shop.myshopify.com', 'EUR');
    shopifyAnswers('orders', $shop);

    app(OrderSyncer::class)->sync($store);

    expect($store->fresh()->currency)->toBe('EUR');
})->with([
    'no shop in the answer' => [[]],
    'no code' => [['shop' => []]],
    'lower case' => [['shop' => ['currencyCode' => 'gel']]],
    'too long' => [['shop' => ['currencyCode' => 'GELS']]],
    'not text' => [['shop' => ['currencyCode' => ['GEL']]]],
]);

it('does not write the store when the currency is already the shop\'s', function () {
    $store = currencyStore('shop.myshopify.com', 'GEL');
    $stamp = now()->subDay()->startOfSecond();
    DB::table('shopify_stores')->where('id', $store->id)->update(['updated_at' => $stamp]);
    shopifyAnswers('orders', ['shop' => ['currencyCode' => 'GEL']]);

    app(OrderSyncer::class)->sync($store->fresh());

    expect($store->fresh()->updated_at->equalTo($stamp))->toBeTrue();
});

it('writes only the currency, to the shop\'s own row, when the store comes from the config', function (string $syncer, string $entity) {
    $other = currencyStore('other.myshopify.com', 'EUR');
    $row = Store::create(['shop_domain' => 'shop.myshopify.com', 'access_token' => 'db-token', 'mode' => 'token', 'status' => 'inactive', 'scopes' => 'own_scope', 'currency' => 'USD']);
    DB::table('shopify_stores')->where('id', $row->id)->update(['installed_at' => '2026-01-01 00:00:00']);
    $before = (array) DB::table('shopify_stores')->where('id', $row->id)->first();
    config(['shopify.single_store.enabled' => true, 'shopify.single_store.shop_domain' => 'shop.myshopify.com', 'shopify.single_store.access_token' => 'config-token']);
    shopifyAnswers($entity, ['shop' => ['currencyCode' => 'GEL']]);

    $standIn = app(\LaravelShopifySdk\Auth\StoreRepository::class)->findByDomain('shop.myshopify.com');
    expect($standIn->id)->toBe($row->id)->and($standIn->access_token)->toBe('config-token');
    app($syncer)->sync($standIn);

    $after = (array) DB::table('shopify_stores')->where('id', $row->id)->first();
    expect($after['currency'])->toBe('GEL')
        ->and($standIn->currency)->toBe('GEL')
        ->and(array_diff_key($after, ['currency' => 1, 'updated_at' => 1]))->toBe(array_diff_key($before, ['currency' => 1, 'updated_at' => 1]))
        ->and((array) DB::table('shopify_stores')->where('id', $other->id)->first())->toMatchArray(['shop_domain' => 'other.myshopify.com', 'currency' => 'EUR']);
})->with([
    [OrderSyncer::class, 'orders'],
    [ProductSyncer::class, 'products'],
]);

it('makes the configured shop a row of its own on first use', function () {
    currencyStore('other.myshopify.com', 'EUR');
    config(['shopify.single_store.enabled' => true, 'shopify.single_store.shop_domain' => 'shop.myshopify.com', 'shopify.single_store.access_token' => 'config-token']);
    shopifyAnswers('orders', ['shop' => ['currencyCode' => 'GEL']]);

    app(OrderSyncer::class)->sync(app(\LaravelShopifySdk\Auth\StoreRepository::class)->findByDomain('shop.myshopify.com'));

    $row = Store::where('shop_domain', 'shop.myshopify.com')->sole();

    expect($row->currency)->toBe('GEL')
        ->and($row->status)->toBe('active')
        ->and($row->access_token)->toBe('config-token')
        ->and(DB::table('shopify_stores')->count())->toBe(2);
});

it('reads every page when Shopify answers the shop before the orders', function () {
    $store = currencyStore('shop.myshopify.com');
    $page = fn (bool $more, ?string $cursor): array => ['data' => ['shop' => ['currencyCode' => 'GEL'], 'orders' => ['edges' => [], 'pageInfo' => ['hasNextPage' => $more, 'endCursor' => $cursor]]]];
    Http::fake(['*/graphql.json' => Http::sequence()->push($page(true, 'c1'))->push($page(false, null))]);

    app(OrderSyncer::class)->sync($store);

    Http::assertSentCount(2);
    Http::assertSent(fn ($request): bool => ($request['variables']['cursor'] ?? $request['variables']['after'] ?? null) === 'c1');
    expect($store->fresh()->currency)->toBe('GEL');
});

it('leaves a page with tabs of its own to those tabs', function () {
    $first = currencyStore('first.myshopify.com');
    currencyStore('second.myshopify.com');
    $page = new class extends ListOrders
    {
        public function getTabs(): array
        {
            return ['all' => \Filament\Schemas\Components\Tabs\Tab::make('All'), 'paid' => \Filament\Schemas\Components\Tabs\Tab::make('Paid')];
        }
    };

    expect($page->getDefaultActiveTab())->toBe('all');

    $page->activeTab = 'paid';
    expect($page->shownStoreId())->toBeNull()
        ->and($page->activeTab)->toBe('paid')
        ->and($page->getWidgetData())->toBe(['storeId' => null]);
});

it('offers every currency Shopify may name for a store', function () {
    $options = (fn () => self::getAllCurrencies())->bindTo(null, \LaravelShopifySdk\Filament\Resources\StoreResource::class)();

    expect($options)->toHaveKeys(['GEL', 'JEP', 'KID', 'SLE', 'VED']);
});

it('writes an amount the way its currency is written', function (string $currency, float|int|string $amount, string $shown) {
    expect(CurrencyHelper::format($amount, $currency))->toBe($shown);
})->with([
    ['USD', 1234.5, '$1,234.50'],
    ['GEL', 1234.5, '1,234.50 ₾'],
    ['gel', '7', '7.00 ₾'],
    ['EUR', 9.999, '€10.00'],
    ['JPY', 1234.5, '¥1,235'],
    ['KRW', 1000, '₩1,000'],
    ['KWD', 1.5, '1.500 KWD'],
    ['CHF', 10, '10.00 CHF'],
    ['XYZ', 5, '5.00 XYZ'],
    ['RUB', 100, '100.00 ₽'],
    ['AMD', 2500, '2,500.00 ֏'],
    ['', 3, '$3.00'],
    ['IQD', 1.5, '1.500 IQD'],
    ['LYD', 1.5, '1.500 LYD'],
    [' usd ', 2, '$2.00'],
]);

it('knows where a currency puts its sign and how many decimals it has', function () {
    expect(CurrencyHelper::getSymbol('GEL'))->toBe('₾')
        ->and(CurrencyHelper::getSymbol('XYZ'))->toBe('XYZ')
        ->and(CurrencyHelper::isSymbolSuffix('GEL'))->toBeTrue()
        ->and(CurrencyHelper::isSymbolSuffix('USD'))->toBeFalse()
        ->and(CurrencyHelper::isSymbolSuffix('XYZ'))->toBeTrue()
        ->and(CurrencyHelper::decimals('JPY'))->toBe(0)
        ->and(CurrencyHelper::decimals('KWD'))->toBe(3)
        ->and(CurrencyHelper::decimals('GEL'))->toBe(2);
});

it('names the stores a page shows and falls back to the configured one', function () {
    $first = currencyStore('first.myshopify.com');
    $second = currencyStore('second.myshopify.com');
    $second->update(['custom_domain' => 'second.ge']);
    $closed = currencyStore('closed.myshopify.com', 'USD', 'inactive');

    expect(StoreChoice::labels())->toBe([$first->id => 'first', $second->id => 'second.ge'])
        ->and(StoreChoice::known($second->id))->toBe($second->id)
        ->and(StoreChoice::known($closed->id))->toBe($first->id)
        ->and(StoreChoice::known(999))->toBe($first->id)
        ->and(StoreChoice::known(null))->toBe($first->id);

    config(['shopify.single_store.shop_domain' => 'second.myshopify.com']);
    expect(StoreChoice::known(null))->toBe($second->id);

    config(['shopify.single_store.shop_domain' => 'closed.myshopify.com']);
    expect(StoreChoice::known(null))->toBe($first->id);
});

it('has no store to show when none is active', function () {
    currencyStore('closed.myshopify.com', 'USD', 'inactive');

    expect(StoreChoice::labels())->toBe([])->and(StoreChoice::known(null))->toBe(0);
});

it('shows the orders of one store at a time once there is more than one', function () {
    $first = currencyStore('first.myshopify.com');
    $page = new ListOrders();

    expect($page->getTabs())->toBe([])
        ->and($page->getDefaultActiveTab())->toBeNull()
        ->and($page->shownStoreId())->toBeNull()
        ->and($page->getWidgetData())->toBe(['storeId' => null]);

    $second = currencyStore('second.myshopify.com');
    currencyStore('closed.myshopify.com', 'USD', 'inactive');
    config(['shopify.single_store.shop_domain' => 'second.myshopify.com']);
    $page = new ListOrders();

    expect(array_keys($page->getTabs()))->toBe(['store-' . $first->id, 'store-' . $second->id])
        ->and($page->getDefaultActiveTab())->toBe('store-' . $second->id);

    $page->activeTab = 'store-' . $first->id;
    expect($page->shownStoreId())->toBe($first->id)->and($page->getWidgetData())->toBe(['storeId' => $first->id]);

    // a tab the page does not offer shows the configured store, never every store at once
    foreach (['store-999', 'all', ''] as $asked) {
        $page->activeTab = $asked;
        expect($page->shownStoreId())->toBe($second->id)->and($page->activeTab)->toBe('store-' . $second->id);
    }
});

it('narrows the list to the store of the tab', function () {
    $first = currencyStore('first.myshopify.com');
    $second = currencyStore('second.myshopify.com');
    foreach ([[$first, 'a'], [$first, 'b'], [$second, 'c']] as [$store, $id]) {
        DB::table('shopify_orders')->insert(['store_id' => $store->id, 'shopify_id' => $id, 'total_price' => 1, 'payload' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    }
    $page = new ListOrders();
    $page->activeTab = 'store-' . $second->id;
    $narrow = fn () => (fn () => $this->modifyQueryWithActiveTab(\LaravelShopifySdk\Models\Orders\Order::query()))->call($page);

    expect($narrow()->pluck('shopify_id')->all())->toBe(['c']);

    $page->activeTab = 'nonsense';
    expect($narrow()->pluck('shopify_id')->all())->toBe(['a', 'b']);
});
