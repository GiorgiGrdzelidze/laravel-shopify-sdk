<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;
use LaravelShopifySdk\Filament\Concerns\ScopesToStore;
use LaravelShopifySdk\Models\Core\Product;
use LaravelShopifySdk\Models\Core\Variant;

class ProductStatsWidget extends BaseWidget
{
    use ScopesToStore;

    protected static ?int $sort = 1;

    protected int | string | array $columnSpan = 'full';

    protected static bool $isDiscovered = false;

    protected function getStats(): array
    {
        $stats = Cache::remember($this->storeCacheKey('product_stats_widget'), 60, function () {
            $totalProducts = $this->forStore(Product::query())->count();
            $activeProducts = $this->forStore(Product::query())->where('status', 'ACTIVE')->count();
            $draftProducts = $this->forStore(Product::query())->where('status', 'DRAFT')->count();
            $archivedProducts = $this->forStore(Product::query())->where('status', 'ARCHIVED')->count();
            $totalVariants = $this->forStore(Variant::query())->count();

            $lowStockCount = 0;
            $outOfStockCount = 0;

            $this->forStore(Variant::query())->whereHas('product', fn ($q) => $q->where('status', 'ACTIVE'))
                ->chunk(500, function ($variants) use (&$lowStockCount, &$outOfStockCount) {
                    foreach ($variants as $variant) {
                        $qty = $variant->inventory_quantity;
                        if ($qty !== null) {
                            if ($qty <= 0) {
                                $outOfStockCount++;
                            } elseif ($qty <= 5) {
                                $lowStockCount++;
                            }
                        }
                    }
                });

            // Sparkline: single grouped query for last 7 days
            $sparklineCounts = $this->forStore(Product::query())->where('created_at', '>=', now()->subDays(6)->startOfDay())
                ->selectRaw('DATE(created_at) as date, COUNT(*) as cnt')
                ->groupBy('date')
                ->pluck('cnt', 'date')
                ->toArray();
            $sparkline = [];
            for ($i = 6; $i >= 0; $i--) {
                $sparkline[] = (int) ($sparklineCounts[now()->subDays($i)->format('Y-m-d')] ?? 0);
            }

            return [
                'total_products' => $totalProducts,
                'active_products' => $activeProducts,
                'draft_products' => $draftProducts,
                'archived_products' => $archivedProducts,
                'total_variants' => $totalVariants,
                'low_stock' => $lowStockCount,
                'out_of_stock' => $outOfStockCount,
                'sparkline' => $sparkline,
            ];
        });

        $activePercent = round(($stats['active_products'] / max($stats['total_products'], 1)) * 100);

        return [
            Stat::make(__('shopify::shopify.analytics.product_stats.total_products'), number_format($stats['total_products']))
                ->description(__('shopify::shopify.analytics.product_stats.total_products_hint'))
                ->descriptionIcon('heroicon-m-cube')
                ->chart($stats['sparkline'])
                ->color('primary'),

            Stat::make(__('shopify::shopify.analytics.product_stats.active'), number_format($stats['active_products']))
                ->description(__('shopify::shopify.analytics.product_stats.percent_of_total', ['percent' => $activePercent]))
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('success'),

            Stat::make(__('shopify::shopify.analytics.product_stats.draft'), number_format($stats['draft_products']))
                ->description(__('shopify::shopify.analytics.product_stats.draft_hint'))
                ->descriptionIcon('heroicon-m-pencil-square')
                ->color('warning'),

            Stat::make(__('shopify::shopify.analytics.product_stats.archived'), number_format($stats['archived_products']))
                ->description(__('shopify::shopify.analytics.product_stats.archived_hint'))
                ->descriptionIcon('heroicon-m-archive-box')
                ->color('gray'),

            Stat::make(__('shopify::shopify.analytics.product_stats.variants'), number_format($stats['total_variants']))
                ->description(__('shopify::shopify.analytics.product_stats.variants_hint'))
                ->descriptionIcon('heroicon-m-squares-2x2')
                ->color('info'),

            Stat::make(__('shopify::shopify.analytics.product_stats.low_stock'), number_format($stats['low_stock']))
                ->description(__('shopify::shopify.analytics.product_stats.out_of_stock', ['count' => $stats['out_of_stock']]))
                ->descriptionIcon('heroicon-m-exclamation-triangle')
                ->color($stats['out_of_stock'] > 0 ? 'danger' : ($stats['low_stock'] > 0 ? 'warning' : 'success')),
        ];
    }
}
