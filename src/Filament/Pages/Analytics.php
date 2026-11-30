<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Pages;

use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use LaravelShopifySdk\Auth\StoreRepository;
use LaravelShopifySdk\Filament\NavigationGroup;
use LaravelShopifySdk\Filament\NavigationIcon;
use LaravelShopifySdk\Filament\Traits\HasShopifyPermissions;
use LaravelShopifySdk\Filament\Widgets\CustomerStatsWidget;
use LaravelShopifySdk\Filament\Widgets\InventoryAlertWidget;
use LaravelShopifySdk\Filament\Widgets\OrdersChartWidget;
use LaravelShopifySdk\Filament\Widgets\OrderStatsWidget;
use LaravelShopifySdk\Filament\Widgets\ProductsChartWidget;
use LaravelShopifySdk\Filament\Widgets\ProductStatsWidget;
use LaravelShopifySdk\Filament\Widgets\TopProductsWidget;
use LaravelShopifySdk\Models\Core\Store;
use Livewire\Attributes\Computed;

class Analytics extends Page
{
    use HasShopifyPermissions;

    protected static string|\BackedEnum|null $navigationIcon = NavigationIcon::OutlinedChartBar;

    protected string $view = 'shopify::filament.pages.analytics';

    protected static ?int $navigationSort = 10;

    protected static \UnitEnum|string|null $navigationGroup = NavigationGroup::Shopify;

    public ?int $storeId = null;

    public function mount(): void
    {
        $this->storeId = $this->knownStoreId($this->storeId);
    }

    public function updatedStoreId(): void
    {
        $this->storeId = $this->knownStoreId($this->storeId);
    }

    public function hydrate(): void
    {
        $this->storeId = $this->knownStoreId($this->storeId);
    }

    /**
     * The stores the page can show, one at a time.
     *
     * @return Collection<int, Store>
     */
    #[Computed]
    public function stores(): Collection
    {
        return Store::query()
            ->where('status', Store::STATUS_ACTIVE)
            ->orderBy('id')
            ->get(['id', 'shop_domain', 'custom_domain']);
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function storeTabs(): array
    {
        return $this->stores()
            ->mapWithKeys(fn (Store $store): array => [
                (int) $store->id => filled($store->custom_domain)
                    ? (string) $store->custom_domain
                    : Str::before((string) $store->shop_domain, '.myshopify.com'),
            ])
            ->all();
    }

    /**
     * @return array{storeId: int|null}
     */
    public function getStoreWidgetData(): array
    {
        return ['storeId' => $this->storeId];
    }

    /**
     * Keys the widgets by the store, so choosing another store mounts them
     * again, the ones not loaded yet too.
     *
     * @param  array<int, class-string>  $widgets
     * @return array<string, class-string>
     */
    public function widgetsOfStore(array $widgets): array
    {
        $keyed = [];

        foreach (array_values($widgets) as $index => $widget) {
            $keyed['store-' . ($this->storeId ?? 'all') . '-' . $index] = $widget;
        }

        return $keyed;
    }

    /**
     * The asked store when the page can show it, otherwise the configured
     * single store, otherwise the first one. With no store to show the id is
     * one no row has, so nothing is counted.
     */
    protected function knownStoreId(?int $asked): int
    {
        $stores = $this->stores();

        if ($asked !== null && $stores->contains('id', $asked)) {
            return $asked;
        }

        $domain = StoreRepository::normalizeDomain((string) config('shopify.single_store.shop_domain'));
        $configured = $stores->first(fn (Store $store): bool => strtolower((string) $store->shop_domain) === $domain);

        return (int) (($configured ?? $stores->first())?->id ?? 0);
    }

    public function getTitle(): string
    {
        return static::$title ?? __('shopify::shopify.pages.analytics.title');
    }

    public static function getNavigationLabel(): string
    {
        return static::$navigationLabel ?? __('shopify::shopify.pages.analytics.nav');
    }

    protected static function getPermissionPrefix(): string
    {
        return 'analytics';
    }

    public static function canAccess(): bool
    {
        return static::checkPermission(static::getPermissionPrefix() . '.view');
    }

    protected function getHeaderWidgets(): array
    {
        return [];
    }

    public function getOrderWidgets(): array
    {
        return [
            OrderStatsWidget::class,
            OrdersChartWidget::class,
        ];
    }

    public function getProductWidgets(): array
    {
        return [
            ProductStatsWidget::class,
            TopProductsWidget::class,
        ];
    }

    public function getCustomerWidgets(): array
    {
        return [
            CustomerStatsWidget::class,
        ];
    }

    public function getInventoryWidgets(): array
    {
        return [
            InventoryAlertWidget::class,
        ];
    }
}
