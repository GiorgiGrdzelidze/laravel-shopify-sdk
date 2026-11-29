<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;
use LaravelShopifySdk\Filament\Concerns\ScopesToStore;
use LaravelShopifySdk\Helpers\CurrencyHelper;
use LaravelShopifySdk\Models\Orders\Order;

class OrderStatsWidget extends BaseWidget
{
    use ScopesToStore;

    protected static ?int $sort = 1;

    protected int | string | array $columnSpan = 'full';

    protected static bool $isDiscovered = false;

    protected function getStats(): array
    {
        $currency = $this->storeCurrency();

        $stats = Cache::remember($this->storeCacheKey('order_stats_widget'), 60, function () {
            $totalOrders = $this->forStore(Order::query())->count();
            $totalRevenue = $this->forStore(Order::query())->sum('total_price');

            $todayOrders = $this->forStore(Order::query())->whereDate('processed_at', today())->count();
            $todayRevenue = $this->forStore(Order::query())->whereDate('processed_at', today())->sum('total_price');

            $thisWeekOrders = $this->forStore(Order::query())->whereBetween('processed_at', [now()->startOfWeek(), now()->endOfWeek()])->count();
            $thisWeekRevenue = $this->forStore(Order::query())->whereBetween('processed_at', [now()->startOfWeek(), now()->endOfWeek()])->sum('total_price');

            $thisMonthOrders = $this->forStore(Order::query())->whereMonth('processed_at', now()->month)
                ->whereYear('processed_at', now()->year)
                ->count();
            $thisMonthRevenue = $this->forStore(Order::query())->whereMonth('processed_at', now()->month)
                ->whereYear('processed_at', now()->year)
                ->sum('total_price');

            $pendingOrders = $this->forStore(Order::query())->where('fulfillment_status', 'unfulfilled')->count();
            $fulfilledOrders = $this->forStore(Order::query())->where('fulfillment_status', 'fulfilled')->count();

            $avgOrderValue = $totalOrders > 0 ? $totalRevenue / $totalOrders : 0;

            // Sparkline: single grouped query for last 7 days
            $sparklineCounts = $this->forStore(Order::query())->where('processed_at', '>=', now()->subDays(6)->startOfDay())
                ->selectRaw('DATE(processed_at) as date, COUNT(*) as cnt')
                ->groupBy('date')
                ->pluck('cnt', 'date')
                ->toArray();
            $sparkline = [];
            for ($i = 6; $i >= 0; $i--) {
                $sparkline[] = (int) ($sparklineCounts[now()->subDays($i)->format('Y-m-d')] ?? 0);
            }

            return [
                'total_orders' => $totalOrders,
                'total_revenue' => $totalRevenue,
                'today_orders' => $todayOrders,
                'today_revenue' => $todayRevenue,
                'week_orders' => $thisWeekOrders,
                'week_revenue' => $thisWeekRevenue,
                'month_orders' => $thisMonthOrders,
                'month_revenue' => $thisMonthRevenue,
                'pending_orders' => $pendingOrders,
                'fulfilled_orders' => $fulfilledOrders,
                'avg_order_value' => $avgOrderValue,
                'sparkline' => $sparkline,
            ];
        });

        return [
            Stat::make(__('shopify::shopify.analytics.order_stats.total_orders'), number_format($stats['total_orders']))
                ->description(__('shopify::shopify.analytics.order_stats.orders_today', ['count' => $stats['today_orders']]))
                ->descriptionIcon('heroicon-m-shopping-cart')
                ->chart($stats['sparkline'])
                ->color('primary'),

            Stat::make(__('shopify::shopify.analytics.order_stats.total_revenue'), CurrencyHelper::format($stats['total_revenue'], $currency))
                ->description(__('shopify::shopify.analytics.order_stats.revenue_today', ['amount' => CurrencyHelper::format($stats['today_revenue'], $currency)]))
                ->descriptionIcon('heroicon-m-banknotes')
                ->chart($stats['sparkline'])
                ->color('success'),

            Stat::make(__('shopify::shopify.analytics.order_stats.this_week'), __('shopify::shopify.analytics.order_stats.orders_count', ['count' => number_format($stats['week_orders'])]))
                ->description(CurrencyHelper::format($stats['week_revenue'], $currency))
                ->descriptionIcon('heroicon-m-calendar')
                ->color('info'),

            Stat::make(__('shopify::shopify.analytics.order_stats.this_month'), __('shopify::shopify.analytics.order_stats.orders_count', ['count' => number_format($stats['month_orders'])]))
                ->description(CurrencyHelper::format($stats['month_revenue'], $currency))
                ->descriptionIcon('heroicon-m-calendar-days')
                ->color('warning'),

            Stat::make(__('shopify::shopify.analytics.order_stats.avg_order_value'), CurrencyHelper::format($stats['avg_order_value'], $currency))
                ->description(__('shopify::shopify.analytics.order_stats.avg_order_value_hint'))
                ->descriptionIcon('heroicon-m-calculator')
                ->color('gray'),

            Stat::make(__('shopify::shopify.analytics.order_stats.pending'), number_format($stats['pending_orders']))
                ->description(__('shopify::shopify.analytics.order_stats.fulfilled', ['count' => $stats['fulfilled_orders']]))
                ->descriptionIcon('heroicon-m-clock')
                ->color($stats['pending_orders'] > 0 ? 'warning' : 'success'),
        ];
    }
}
