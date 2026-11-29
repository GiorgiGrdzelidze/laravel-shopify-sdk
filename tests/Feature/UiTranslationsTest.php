<?php

declare(strict_types=1);

use Filament\Tables\Table;
use LaravelShopifySdk\Filament\Resources;
use LaravelShopifySdk\Filament\Resources\OrderResource;
use LaravelShopifySdk\Filament\Resources\ProductResource;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Filament\Widgets\SyncHealthWidget;
use LaravelShopifySdk\Models\Core\Store;
use LaravelShopifySdk\Models\Core\Customer;
use LaravelShopifySdk\Models\Sync\ShopifyLog;
use LaravelShopifySdk\Models\Sync\SyncRun;

/**
 * @return array<int, string>
 */
function uiSourceFiles(): array
{
    $files = [
        __DIR__ . '/../../resources/views/filament/components/order-summary-header.blade.php',
        __DIR__ . '/../../resources/views/filament/log-details.blade.php',
    ];

    $directory = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../../src/Filament'));
    foreach ($directory as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }

    sort($files);

    return $files;
}

/**
 * @return array<string, string>
 */
function uiLines(string $locale): array
{
    return require __DIR__ . '/../../resources/lang/' . $locale . '/ui.php';
}

/**
 * Every English text code passes to Ui::t().
 *
 * @return array<int, string>
 */
function uiTextsInCode(): array
{
    $texts = [];

    foreach (uiSourceFiles() as $file) {
        $source = (string) file_get_contents($file);

        preg_match_all('/Ui::t\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\$]|\\\\.)*)")/', $source, $found, PREG_SET_ORDER);

        expect(count($found))->toBe(substr_count($source, 'Ui::t('), basename($file) . ' calls Ui::t() with something else than a plain text');

        foreach ($found as $match) {
            $texts[] = ($match[2] ?? '') !== ''
                ? str_replace('\\"', '"', $match[2])
                : str_replace(["\\'", '\\\\'], ["'", '\\'], $match[1]);
        }
    }

    $texts = array_values(array_unique($texts));
    sort($texts);

    return $texts;
}

/**
 * The Latin words of a Georgian text that are not names, abbreviations or sample values.
 *
 * @return array<int, string>
 */
function uiLatinWords(string $line): array
{
    // Names and abbreviations that are written in Latin in Georgian too.
    $latin = ['Shopify', 'SKU', 'URL', 'API', 'OAuth', 'JSON', 'ID', 'SEO', 'GID', 'HTML', 'HTTP', 'ISBN', 'UPC', 'GTIN'];
    // A class and a role the reader has to find under exactly this name.
    $names = ['HasShopifyRoles', 'Super', 'Admin'];
    // Sample values of fields that take Latin identifiers.
    $samples = ['custom', 'color', 'size', 'material'];

    $plain = preg_replace('/:[a-z_]+/', ' ', $line);
    // addresses, paths and identifiers: your-store.myshopify.com, /products/{handle}, my_fields
    $plain = preg_replace('~/?[A-Za-z0-9{}-]+(?:[._/][A-Za-z0-9{}-]+)+~', ' ', (string) $plain);
    $plain = preg_replace('~/[A-Za-z{}]+~', ' ', (string) $plain);

    preg_match_all('/[A-Za-z]+/', (string) $plain, $words);

    return array_values(array_diff($words[0], $latin, $names, $samples));
}

/**
 * @return array<int, string>
 */
function uiPlaceholders(string $line): array
{
    preg_match_all('/:[a-z_]+/', $line, $found);
    sort($found[0]);

    return $found[0];
}

it('passes no English text straight to a label, a heading or a notification', function () {
    $calls = 'label|heading|subheading|description|placeholder|helperText|hint|tooltip|title|body|content|suffix'
        . '|modalHeading|modalDescription|modalSubmitActionLabel|modalCancelActionLabel'
        . '|emptyStateHeading|emptyStateDescription|addActionLabel|keyLabel|valueLabel|trueLabel|falseLabel';

    // Not texts: sample values a field shows before anything is typed.
    $allowed = [
        'your-store.myshopify.com',                             // the form of a Shopify domain
        'https://your-store.com',                               // the form of a shop address
        'https://example.com/image.jpg',                        // the form of an image address
        'read_products,write_products,read_orders,write_orders', // scope names as Shopify spells them
        'SKU-001',                                              // a sample code
        'UPC, ISBN...',                                         // names of barcode standards
    ];

    $offences = [];

    foreach (uiSourceFiles() as $file) {
        $inPhp = false;

        foreach (explode("\n", (string) file_get_contents($file)) as $number => $line) {
            $inPhp = str_contains($line, '@endphp') ? false : ($inPhp || str_contains($line, '@php'));
            $where = basename($file) . ':' . ($number + 1) . ' ' . trim($line);

            if (preg_match_all('/->(?:' . $calls . ')\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")/', $line, $found, PREG_SET_ORDER)) {
                foreach ($found as $match) {
                    $text = $match[1] !== '' ? $match[1] : ($match[2] ?? '');

                    if (preg_match('/[A-Za-z]{2}/', $text) === 1 && ! in_array($text, $allowed, true)) {
                        $offences[] = $where;
                    }
                }
            }

            // a value shown when the record has none: ->default('No customer'), not a code like 'USD' or 'custom'
            if (preg_match('/->default\(\s*[\'"][A-Z][a-z]/', $line) === 1) {
                $offences[] = $where;
            }

            if (preg_match('/\b(?:Section|Tab|Step|Stat|Fieldset)::make\(\s*[\'"][^\'"]*[A-Za-z]{2}/', $line) === 1) {
                $offences[] = $where;
            }

            // an option or a badge named in English: 'PAID' => 'Paid'
            if (preg_match('/=>\s*\'([A-Z][a-z][^\']*)\'/', $line, $option) === 1
                && preg_match('/^[A-Z]{3} - /', $option[1]) !== 1) { // currency names stay as ISO lists them
                $offences[] = $where;
            }

            if (str_ends_with($file, '.blade.php') && ! $inPhp && preg_match('/>\s*[^<>{}@\s][^<>{}]*[A-Za-z]{2}[^<>{}]*</', $line) === 1) {
                $offences[] = $where;
            }
        }
    }

    expect($offences)->toBe([]);
});

it('has every text of the panel in Georgian and in Russian, with the same placeholders', function (string $locale) {
    $texts = uiTextsInCode();
    $lines = uiLines($locale);

    expect(count($texts))->toBeGreaterThan(600);

    foreach ($texts as $text) {
        expect($lines)->toHaveKey($text);
        expect($lines[$text])->toBeString()->not->toBe('')
            ->and(uiPlaceholders($lines[$text]))->toBe(uiPlaceholders($text), $text);
    }
})->with(['ka', 'ru']);

it('keeps no text the panel no longer uses', function (string $locale) {
    expect(array_values(array_diff(array_keys(uiLines($locale)), uiTextsInCode())))->toBe([]);
})->with(['ka', 'ru']);

it('ships English as the source text itself', function () {
    expect(uiLines('en'))->toBe([]);
});

it('gives the text in the app language', function () {
    app()->setLocale('en');
    expect(Ui::t('Sync Orders'))->toBe('Sync Orders')
        ->and(Ui::t('Synced :count orders from Shopify.', ['count' => 7]))->toBe('Synced 7 orders from Shopify.');

    app()->setLocale('ka');
    expect(Ui::t('Sync Orders'))->toBe('შეკვეთების სინქრონიზაცია')
        ->and(Ui::t('Synced :count orders from Shopify.', ['count' => 7]))->toBe('Shopify-დან სინქრონიზებულია 7 შეკვეთა.')
        ->and(Ui::t('A text nobody translated'))->toBe('A text nobody translated');

    app()->setLocale('ru');
    expect(Ui::t('Sync Orders'))->toBe('Синхронизировать заказы')
        ->and(Ui::t('Synced :count orders from Shopify.', ['count' => 7]))->toBe('Синхронизировано заказов из Shopify: 7.');

    app()->setLocale('de');
    expect(Ui::t('Sync Orders'))->toBe('Sync Orders')
        ->and(Ui::t('Synced :count orders from Shopify.', ['count' => 7]))->toBe('Synced 7 orders from Shopify.');
});

it('reads English in English whatever the app falls back to', function () {
    Closure::bind(fn () => self::$lines = [], null, Ui::class)();
    app('translator')->setFallback('ka');
    $missing = [];
    app('translator')->handleMissingKeysUsing(function (string $key) use (&$missing) {
        $missing[] = $key;
    });

    app()->setLocale('en');
    expect(Ui::t('Sync Orders'))->toBe('Sync Orders')
        ->and(Ui::t('Synced :count orders from Shopify.', ['count' => 7]))->toBe('Synced 7 orders from Shopify.');

    app()->setLocale('de');
    expect(Ui::t('Sync Orders'))->toBe('Sync Orders');

    app()->setLocale('ka');
    expect(Ui::t('Sync Orders'))->toBe('შეკვეთების სინქრონიზაცია')
        ->and(Ui::t('A text nobody translated'))->toBe('A text nobody translated')
        ->and($missing)->toBe([]);
});

it('keeps every option under its code, never under its translated name', function () {
    $offences = [];

    foreach (uiSourceFiles() as $file) {
        foreach (explode("\n", (string) file_get_contents($file)) as $number => $line) {
            if (preg_match('/Ui::t\([^=]*\)\s*=>/', $line) === 1) {
                $offences[] = basename($file) . ':' . ($number + 1) . ' ' . trim($line);
            }
        }
    }

    expect($offences)->toBe([]);
});

it('counts letters, not bytes', function () {
    foreach (uiSourceFiles() as $file) {
        expect(preg_match('/(?<![a-z_])(?:strlen|substr)\(/', (string) file_get_contents($file)))->toBe(0, basename($file));
    }
});

it('shows what the last sync counted and how many errors it had', function () {
    app()->setLocale('ka');

    $widget = new SyncHealthWidget();
    $table = Table::make($widget);
    (fn () => $this->table = $table)->call($widget);
    $table = $widget->table($table);

    $run = new SyncRun(['entity' => 'draft_orders', 'counts' => ['total' => 3, 'created' => 1, 'updated' => 2], 'errors' => []]);
    $failed = new SyncRun(['entity' => 'orders', 'counts' => ['orders' => 1, 'line_items' => 4], 'errors' => ['Shopify throttled the request', 'timeout']]);
    $empty = new SyncRun(['entity' => 'orders', 'counts' => null, 'errors' => null]);
    [$run->id, $failed->id, $empty->id] = [1, 2, 3];

    expect($table->getColumn('counts')->record($run)->getState())->toBe('სულ: 3, შეიქმნა: 1, განახლდა: 2')
        ->and($table->getColumn('counts')->record($failed)->getState())->toBe('1 შეკვეთა, 4 პოზიცია')
        ->and($table->getColumn('counts')->record($empty)->getState())->toBe('—')
        ->and($table->getColumn('errors')->record($run)->getState())->toBe('✓')
        ->and($table->getColumn('errors')->record($empty)->getState())->toBe('✓')
        ->and($table->getColumn('errors')->record($failed)->getState())->toBe('2 შეცდომა')
        ->and($table->getColumn('errors')->record($failed)->getColor($failed))->toBe('danger')
        ->and($table->getColumn('entity')->record($run)->formatState('draft_orders'))->toBe('სამუშაო შეკვეთები');
});

it('finds a log by the word its badge shows and by its code', function () {
    app()->setLocale('ka');

    $store = Store::create(['shop_domain' => 'log-search.myshopify.com', 'access_token' => 'x', 'status' => 'active']);
    foreach (['inventory_update', 'sync', 'delete'] as $action) {
        ShopifyLog::create(['store_id' => $store->id, 'action' => $action, 'entity_type' => 'Order', 'status' => 'success', 'message' => 'm']);
    }

    $page = new Resources\ShopifyLogResource\Pages\ListShopifyLogs();
    $table = Table::make($page);
    (fn () => $this->table = $table)->call($page);
    $table = Resources\ShopifyLogResource::table($table);

    $found = function (string $column, string $text) use ($table): array {
        $query = ShopifyLog::query();
        $isFirst = true;
        $table->getColumn($column)->applySearchConstraint($query, $text, $isFirst);

        return $query->orderBy('id')->pluck('action')->all();
    };

    expect($found('action', Resources\ShopifyLogResource::actionLabels()['inventory_update']))->toBe(['inventory_update'])
        ->and($found('action', 'Inventory_UP'))->toBe(['inventory_update'])
        ->and($found('action', 'no such word'))->toBe([])
        ->and($found('entity_type', Resources\ShopifyLogResource::entityLabels()['Order']))->toHaveCount(3)
        ->and($found('entity_type', 'order'))->toHaveCount(3)
        ->and($found('entity_type', 'no such word'))->toBe([]);
});

it('names a customer without a name by the email or the phone', function () {
    $page = new Resources\CustomerResource\Pages\ListCustomers();
    $table = Table::make($page);
    (fn () => $this->table = $table)->call($page);
    $name = Resources\CustomerResource::table($table)->getColumn('full_name');

    $customer = function (array $attributes): Customer {
        static $id = 0;
        $customer = new Customer($attributes);
        $customer->id = ++$id;

        return $customer;
    };

    expect($name->record($customer(['first_name' => 'Nino', 'last_name' => 'B', 'email' => 'n@b.ge']))->getState())->toBe('Nino B')
        ->and($name->record($customer(['email' => 'n@b.ge', 'phone' => '+995']))->getState())->toBe('n@b.ge')
        ->and($name->record($customer(['phone' => '+995']))->getState())->toBe('+995');
});

it('puts each value where its placeholder stands and nowhere else', function () {
    app()->setLocale('ka');

    expect(Ui::t('Synced :products products, :variants variants.', ['products' => 3, 'variants' => 12]))
        ->toBe('სინქრონიზებულია 3 პროდუქტი და 12 ვარიანტი.')
        ->and(Ui::t(':count/70 characters', ['count' => 15]))->toBe('15/70 სიმბოლო')
        ->and(Ui::t('Error: :message', ['message' => 'no :count here']))->toBe('შეცდომა: no :count here')
        ->and(Ui::t('Connected to: :name (:email)', ['name' => ':email', 'email' => 'a@b.c']))->toBe('დაკავშირებულია: :email (a@b.c)');
});

it('leaves the app\'s own texts alone', function () {
    app()->setLocale('ka');

    expect(__('Status'))->toBe('Status')
        ->and(__('Sync Orders'))->toBe('Sync Orders');
});

it('names a known status in the app language and formats an unknown one as before', function () {
    app()->setLocale('ka');

    expect(OrderResource::financialStatusLabel('PARTIALLY_PAID'))->toBe('ნაწილობრივ გადახდილი')
        ->and(OrderResource::financialStatusLabel('paid'))->toBe('გადახდილი')
        ->and(OrderResource::financialStatusLabel('ON_HOLD'))->toBe('On hold')
        ->and(OrderResource::financialStatusLabel(null))->toBe('')
        ->and(OrderResource::fulfillmentStatusLabel('UNFULFILLED'))->toBe('შეუსრულებელი')
        ->and(OrderResource::fulfillmentStatusLabel('PARTIALLY_FULFILLED'))->toBe('ნაწილობრივ შესრულებული')
        ->and(OrderResource::fulfillmentStatusLabel('RESTOCKED'))->toBe('მარაგში დაბრუნებული')
        ->and(OrderResource::fulfillmentStatusLabel('SOMETHING_NEW'))->toBe('Something new')
        ->and(OrderResource::financialStatusLabel('EXPIRED'))->toBe('ვადაგასული')
        ->and(ProductResource::statusLabel('ACTIVE'))->toBe('აქტიური')
        ->and(ProductResource::statusLabel('UNLISTED'))->toBe('Unlisted');

    app()->setLocale('en');

    expect(OrderResource::financialStatusLabel('PARTIALLY_PAID'))->toBe('Partially paid')
        ->and(OrderResource::fulfillmentStatusLabel('UNFULFILLED'))->toBe('Unfulfilled')
        ->and(ProductResource::statusLabel('ACTIVE'))->toBe('Active');
});

it('writes Georgian in Georgian', function () {
    $offences = [];

    foreach (uiLines('ka') as $text => $line) {
        if (uiLatinWords($line) !== [] || preg_match('/[\x{0400}-\x{04FF}\x{1C90}-\x{1CBF}]/u', $line) === 1) {
            $offences[] = $text . ' => ' . $line;
        }
    }

    expect($offences)->toBe([]);
});

it('builds every list in Georgian and keeps a few columns on a phone', function (string $page) {
    app()->setLocale('ka');

    $table = $page::getResource()::table(Table::make(new $page()));

    $onPhone = 0;
    $searchableOnPhone = 0;

    foreach ($table->getColumns() as $name => $column) {
        if ($column->getVisibleFrom() === null && $column->isSearchable()) {
            $searchableOnPhone++;
        }

        expect(uiLatinWords((string) $column->getLabel()))->toBe([], $name);

        if ($column->getVisibleFrom() === null) {
            $onPhone++;
        } else {
            expect($column->getVisibleFrom())->toBe('md', $name);
        }
    }

    foreach ($table->getFilters() as $name => $filter) {
        expect(uiLatinWords((string) $filter->getLabel()))->toBe([], $name);
    }

    expect($onPhone)->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(4)
        ->and(count($table->getColumns()))->toBeGreaterThan($onPhone)
        ->and($searchableOnPhone)->toBeGreaterThanOrEqual(1);
})->with([
    Resources\CollectionResource\Pages\ListCollections::class,
    Resources\CustomerResource\Pages\ListCustomers::class,
    Resources\DiscountResource\Pages\ListDiscounts::class,
    Resources\DraftOrderResource\Pages\ListDraftOrders::class,
    Resources\FulfillmentResource\Pages\ListFulfillments::class,
    Resources\MetafieldResource\Pages\ListMetafields::class,
    Resources\OrderResource\Pages\ListOrders::class,
    Resources\PermissionResource\Pages\ListPermissions::class,
    Resources\ProductResource\Pages\ListProducts::class,
    Resources\ProductTagResource\Pages\ListProductTags::class,
    Resources\ProductTypeResource\Pages\ListProductTypes::class,
    Resources\RoleResource\Pages\ListRoles::class,
    Resources\ShopifyLogResource\Pages\ListShopifyLogs::class,
    Resources\StoreResource\Pages\ListStores::class,
    Resources\UserResource\Pages\ListUsers::class,
]);

it('writes Russian in Russian letters', function () {
    foreach (uiLines('ru') as $text => $line) {
        expect(preg_match('/[\x{10A0}-\x{10FF}]/u', $line))->toBe(0, $text);
    }
});

it('translates instead of repeating the English', function (string $locale) {
    // Written the same in every language.
    $same = ['ID', 'SKU', 'Shopify ID'];

    $repeated = [];

    foreach (uiLines($locale) as $text => $line) {
        if ($line === $text && ! in_array($text, $same, true)) {
            $repeated[] = $text;
        }
    }

    expect($repeated)->toBe([]);
})->with(['ka', 'ru']);
