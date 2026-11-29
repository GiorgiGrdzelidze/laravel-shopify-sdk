<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use LaravelShopifySdk\Filament\Pages\Analytics;
use LaravelShopifySdk\Filament\Widgets\CustomerStatsWidget;
use LaravelShopifySdk\Filament\Widgets\OrdersChartWidget;
use LaravelShopifySdk\Filament\Widgets\OrderStatsWidget;
use LaravelShopifySdk\Filament\Widgets\ProductsChartWidget;
use LaravelShopifySdk\Filament\Widgets\ProductStatsWidget;
use LaravelShopifySdk\Filament\Widgets\TopProductsWidget;
use LaravelShopifySdk\Models\Core\Store;

function analyticsStore(string $domain, string $currency, string $status = 'active'): Store
{
    return Store::create([
        'shop_domain' => $domain,
        'access_token' => 'token',
        'mode' => 'token',
        'status' => $status,
        'currency' => $currency,
    ]);
}

function analyticsOrder(Store $store, string $shopifyId, float $total, string $lineTitle, int $quantity, float $price): void
{
    $orderId = DB::table('shopify_orders')->insertGetId([
        'store_id' => $store->id,
        'shopify_id' => $shopifyId,
        'total_price' => $total,
        'fulfillment_status' => 'unfulfilled',
        'processed_at' => now(),
        'payload' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('shopify_order_lines')->insert([
        'store_id' => $store->id,
        'order_id' => $orderId,
        'shopify_id' => 'line-' . $shopifyId,
        'title' => $lineTitle,
        'quantity' => $quantity,
        'price' => $price,
        'payload' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function analyticsCustomer(Store $store, string $shopifyId): void
{
    DB::table('shopify_customers')->insert([
        'store_id' => $store->id,
        'shopify_id' => $shopifyId,
        'payload' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function analyticsProduct(Store $store, string $shopifyId, string $status): void
{
    $productId = DB::table('shopify_products')->insertGetId([
        'store_id' => $store->id,
        'shopify_id' => $shopifyId,
        'status' => $status,
        'payload' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('shopify_variants')->insert([
        'store_id' => $store->id,
        'product_id' => $productId,
        'shopify_id' => 'variant-' . $shopifyId,
        'payload' => '{"inventoryQuantity":0}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * @return array<string, array{value: string, description: string, chart: array<int, int>|null}>
 */
function analyticsStats(string $widget, ?int $storeId): array
{
    $instance = new $widget();
    $instance->storeId = $storeId;

    $stats = (fn (): array => $this->getStats())->call($instance);

    return collect($stats)->mapWithKeys(fn ($stat): array => [
        (string) $stat->getLabel() => [
            'value' => (string) $stat->getValue(),
            'description' => (string) $stat->getDescription(),
            'chart' => $stat->getChart(),
        ],
    ])->all();
}

beforeEach(function () {
    $this->first = analyticsStore('first.myshopify.com', 'GEL');
    $this->second = analyticsStore('second.myshopify.com', 'USD');

    analyticsOrder($this->first, '1001', 100.0, 'Brush', 2, 50.0);
    analyticsOrder($this->first, '1002', 40.0, 'Brush', 1, 40.0);
    analyticsOrder($this->second, '1001', 7.0, 'Canvas', 9, 1.0);
    DB::table('shopify_orders')->where('store_id', $this->second->id)->update(['fulfillment_status' => 'fulfilled']);

    analyticsCustomer($this->first, 'c1');
    analyticsCustomer($this->first, 'c2');
    analyticsCustomer($this->second, 'c1');

    analyticsProduct($this->first, 'p1', 'ACTIVE');
    analyticsProduct($this->first, 'p2', 'DRAFT');
    analyticsProduct($this->second, 'p1', 'ACTIVE');
    analyticsProduct($this->second, 'p3', 'ACTIVE');
    analyticsProduct($this->second, 'p4', 'ARCHIVED');
});

it('counts one store\'s orders and revenue in that store\'s currency', function () {
    $first = analyticsStats(OrderStatsWidget::class, $this->first->id);

    expect($first['Total Orders']['value'])->toBe('2')
        ->and($first['Total Revenue']['value'])->toBe('140.00 ₾')
        ->and($first['Avg Order Value']['value'])->toBe('70.00 ₾')
        ->and($first['This Week']['value'])->toBe('2 orders')
        ->and($first['This Month']['value'])->toBe('2 orders')
        ->and($first['This Month']['description'])->toBe('140.00 ₾')
        ->and($first['Pending']['value'])->toBe('2')
        ->and($first['Pending']['description'])->toBe('0 fulfilled')
        ->and(array_sum($first['Total Orders']['chart']))->toBe(2);

    $second = analyticsStats(OrderStatsWidget::class, $this->second->id);

    expect($second['Total Orders']['value'])->toBe('1')
        ->and($second['Total Orders']['description'])->toBe('1 today')
        ->and($second['Total Revenue']['value'])->toBe('$7.00')
        ->and($second['Total Revenue']['description'])->toBe('$7.00 today')
        ->and($second['This Month']['value'])->toBe('1 orders')
        ->and($second['Pending']['value'])->toBe('0')
        ->and($first['This Week']['description'])->toBe('140.00 ₾')
        ->and($second['This Week']['description'])->toBe('$7.00')
        ->and($second['Pending']['description'])->toBe('1 fulfilled')
        ->and(array_sum($second['Total Orders']['chart']))->toBe(1);
});

it('still covers every store when no store is named', function () {
    $all = analyticsStats(OrderStatsWidget::class, null);

    expect($all['Total Orders']['value'])->toBe('3')
        ->and($all['Total Revenue']['value'])->toBe('147.00 ₾');
});

it('draws one store\'s orders on the chart', function () {
    $data = function (?int $storeId): array {
        $widget = new OrdersChartWidget();
        $widget->storeId = $storeId;

        return (fn (): array => $this->getData())->call($widget);
    };

    $first = $data($this->first->id);
    $second = $data($this->second->id);

    expect(array_sum($first['datasets'][0]['data']))->toBe(2)
        ->and(array_sum($first['datasets'][1]['data']))->toBe(140.0)
        ->and(array_sum($second['datasets'][0]['data']))->toBe(1)
        ->and(array_sum($second['datasets'][1]['data']))->toBe(7.0)
        ->and(array_sum($data(null)['datasets'][0]['data']))->toBe(3);
});

it('lists one store\'s top products with its currency', function () {
    $widget = new TopProductsWidget();
    $widget->storeId = $this->first->id;

    $products = $widget->getTopProducts();

    expect($products)->toHaveCount(1)
        ->and($products[0]->title)->toBe('Brush')
        ->and((int) $products[0]->total_quantity)->toBe(3)
        ->and((float) $products[0]->total_revenue)->toBe(140.0)
        ->and($widget->getCurrency())->toBe('GEL');

    $widget = new TopProductsWidget();
    $widget->storeId = $this->second->id;

    expect(array_column($widget->getTopProducts(), 'title'))->toBe(['Canvas'])
        ->and($widget->getCurrency())->toBe('USD');

    expect((new TopProductsWidget())->getTopProducts())->toHaveCount(2);
});

it('counts one store\'s customers and what they spent', function () {
    $first = analyticsStats(CustomerStatsWidget::class, $this->first->id);
    $second = analyticsStats(CustomerStatsWidget::class, $this->second->id);

    expect($first['Total Customers']['value'])->toBe('2')
        ->and($first['New This Month']['value'])->toBe('2')
        ->and($first['New This Month']['description'])->toBe('2 this week')
        ->and($first['Avg Spent']['value'])->toBe('70.00 ₾')
        ->and(array_sum($first['Total Customers']['chart']))->toBe(2)
        ->and($second['Total Customers']['value'])->toBe('1')
        ->and(array_sum($second['Total Customers']['chart']))->toBe(1)
        ->and($second['Avg Spent']['value'])->toBe('$7.00');
});

it('counts one store\'s products and variants', function () {
    $first = analyticsStats(ProductStatsWidget::class, $this->first->id);
    $second = analyticsStats(ProductStatsWidget::class, $this->second->id);

    expect($first['Total Products']['value'])->toBe('2')
        ->and($first['Active']['value'])->toBe('1')
        ->and($first['Draft']['value'])->toBe('1')
        ->and($first['Archived']['value'])->toBe('0')
        ->and($first['Variants']['value'])->toBe('2')
        ->and($first['Low Stock']['description'])->toBe('1 out of stock')
        ->and($second['Total Products']['value'])->toBe('3')
        ->and(array_sum($first['Total Products']['chart']))->toBe(2)
        ->and(array_sum($second['Total Products']['chart']))->toBe(3)
        ->and($second['Draft']['value'])->toBe('0')
        ->and($second['Active']['value'])->toBe('2')
        ->and($second['Archived']['value'])->toBe('1')
        ->and($second['Variants']['value'])->toBe('3')
        ->and($second['Low Stock']['description'])->toBe('2 out of stock');

    $chart = function (?int $storeId): array {
        $widget = new ProductsChartWidget();
        $widget->storeId = $storeId;

        return (fn (): array => $this->getData())->call($widget)['datasets'][0]['data'];
    };

    expect($chart($this->first->id))->toBe([1, 1, 0])
        ->and($chart($this->second->id))->toBe([2, 0, 1])
        ->and($chart(null))->toBe([3, 1, 1]);
});

it('opens on the configured store, then the first one, and never on a store it cannot show', function () {
    $closed = analyticsStore('closed.myshopify.com', 'GEL', 'inactive');

    $open = function (?int $asked): ?int {
        $page = new Analytics();
        $page->storeId = $asked;
        $page->mount();

        return $page->storeId;
    };

    expect($open(null))->toBe($this->first->id);

    config()->set('shopify.single_store.shop_domain', 'second.myshopify.com');

    expect($open(null))->toBe($this->second->id)
        ->and($open($this->first->id))->toBe($this->first->id)
        ->and($open($closed->id))->toBe($this->second->id)
        ->and($open(987654))->toBe($this->second->id);

    $page = new Analytics();
    $page->storeId = $closed->id;
    $page->updatedStoreId();

    expect($page->storeId)->toBe($this->second->id)
        ->and($page->stores()->pluck('id')->all())->toBe([$this->first->id, $this->second->id])
        ->and($page->getStoreWidgetData())->toBe(['storeId' => $this->second->id])
        ->and($page->widgetsOfStore($page->getOrderWidgets()))->toBe([
            'store-' . $this->second->id . '-0' => OrderStatsWidget::class,
            'store-' . $this->second->id . '-1' => OrdersChartWidget::class,
        ]);
});

it('names a store by its own domain when it has one, otherwise by its shop name', function () {
    $this->second->update(['custom_domain' => 'second.example']);

    expect((new Analytics())->storeTabs())->toBe([
        $this->first->id => 'first',
        $this->second->id => 'second.example',
    ]);
});

it('counts nothing when there is no store to show', function () {
    Store::query()->update(['status' => 'inactive']);

    $page = new Analytics();
    $page->mount();

    expect($page->storeId)->toBe(0)
        ->and($page->storeTabs())->toBe([]);

    $stats = analyticsStats(OrderStatsWidget::class, $page->storeId);

    expect($stats['Total Orders']['value'])->toBe('0')
        ->and($stats['Total Revenue']['value'])->toBe('$0.00');
});

it('leaves a store that was closed while the page is open', function () {
    $page = new Analytics();
    $page->storeId = $this->second->id;
    $page->mount();

    $this->second->update(['status' => 'inactive']);
    $page->hydrate();

    expect($page->storeId)->toBe($this->first->id);
});

it('does not let the browser move a widget to another store', function (string $widget) {
    $property = new ReflectionProperty($widget, 'storeId');

    expect($property->getAttributes(\Livewire\Attributes\Locked::class))->toHaveCount(1);
})->with([
    OrderStatsWidget::class,
    OrdersChartWidget::class,
    ProductStatsWidget::class,
    ProductsChartWidget::class,
    TopProductsWidget::class,
    CustomerStatsWidget::class,
    \LaravelShopifySdk\Filament\Widgets\InventoryAlertWidget::class,
]);

it('keeps a subclass\'s own title and menu label', function () {
    $page = new class extends Analytics
    {
        protected static ?string $title = 'Shop numbers';

        protected static ?string $navigationLabel = 'Numbers';
    };

    expect($page->getTitle())->toBe('Shop numbers')
        ->and($page::getNavigationLabel())->toBe('Numbers');
});

it('draws thirty days when the chart is asked for a range it does not offer', function () {
    $widget = new OrdersChartWidget();
    $widget->filter = '2000000';

    expect((fn (): array => $this->getData())->call($widget)['labels'])->toHaveCount(30);
});
