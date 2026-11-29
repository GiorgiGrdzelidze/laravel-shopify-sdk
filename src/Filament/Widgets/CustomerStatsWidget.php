<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;
use LaravelShopifySdk\Filament\Concerns\ScopesToStore;
use LaravelShopifySdk\Helpers\CurrencyHelper;
use LaravelShopifySdk\Models\Core\Customer;
use LaravelShopifySdk\Models\Orders\Order;

class CustomerStatsWidget extends BaseWidget
{
    use ScopesToStore;

    protected static ?int $sort = 1;

    protected int | string | array $columnSpan = 'full';

    protected static bool $isDiscovered = false;

    protected function getStats(): array
    {
        $currency = $this->storeCurrency();

        $stats = Cache::remember($this->storeCacheKey('customer_stats_widget'), 60, function () {
            $totalCustomers = $this->forStore(Customer::query())->count();
            $newThisMonth = $this->forStore(Customer::query())->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->count();
            $newThisWeek = $this->forStore(Customer::query())->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])->count();

            $totalSpent = $this->forStore(Order::query())->sum('total_price');
            $avgSpentPerCustomer = $totalCustomers > 0 ? $totalSpent / $totalCustomers : 0;

            // Sparkline: single grouped query for last 7 days
            $sparklineCounts = $this->forStore(Customer::query())->where('created_at', '>=', now()->subDays(6)->startOfDay())
                ->selectRaw('DATE(created_at) as date, COUNT(*) as cnt')
                ->groupBy('date')
                ->pluck('cnt', 'date')
                ->toArray();
            $sparkline = [];
            for ($i = 6; $i >= 0; $i--) {
                $sparkline[] = (int) ($sparklineCounts[now()->subDays($i)->format('Y-m-d')] ?? 0);
            }

            return [
                'total_customers' => $totalCustomers,
                'new_this_month' => $newThisMonth,
                'new_this_week' => $newThisWeek,
                'avg_spent' => $avgSpentPerCustomer,
                'sparkline' => $sparkline,
            ];
        });

        return [
            Stat::make(__('shopify::shopify.analytics.customer_stats.total_customers'), number_format($stats['total_customers']))
                ->description(__('shopify::shopify.analytics.customer_stats.total_customers_hint'))
                ->descriptionIcon('heroicon-m-users')
                ->chart($stats['sparkline'])
                ->color('primary'),

            Stat::make(__('shopify::shopify.analytics.customer_stats.new_this_month'), number_format($stats['new_this_month']))
                ->description(__('shopify::shopify.analytics.customer_stats.new_this_week', ['count' => $stats['new_this_week']]))
                ->descriptionIcon('heroicon-m-user-plus')
                ->color('success'),

            Stat::make(__('shopify::shopify.analytics.customer_stats.avg_spent'), CurrencyHelper::format($stats['avg_spent'], $currency))
                ->description(__('shopify::shopify.analytics.customer_stats.avg_spent_hint'))
                ->descriptionIcon('heroicon-m-currency-dollar')
                ->color('warning'),
        ];
    }
}
