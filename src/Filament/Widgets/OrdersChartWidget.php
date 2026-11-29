<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Widgets;

use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;
use LaravelShopifySdk\Filament\Concerns\ScopesToStore;
use LaravelShopifySdk\Models\Orders\Order;

class OrdersChartWidget extends ChartWidget
{
    use ScopesToStore;

    protected static ?int $sort = 2;

    protected int | string | array $columnSpan = 'full';

    protected static bool $isDiscovered = false;

    public ?string $filter = '30';

    public function getHeading(): ?string
    {
        return __('shopify::shopify.analytics.orders_chart.heading');
    }

    public function getDescription(): ?string
    {
        return __('shopify::shopify.analytics.orders_chart.description');
    }

    public function getMaxHeight(): ?string
    {
        return '320px';
    }

    protected function getFilters(): ?array
    {
        return [
            '7' => __('shopify::shopify.analytics.orders_chart.last_7_days'),
            '30' => __('shopify::shopify.analytics.orders_chart.last_30_days'),
            '90' => __('shopify::shopify.analytics.orders_chart.last_90_days'),
            '365' => __('shopify::shopify.analytics.orders_chart.last_year'),
        ];
    }

    protected function getData(): array
    {
        $days = array_key_exists((string) $this->filter, $this->getFilters() ?? []) ? (int) $this->filter : 30;
        $startDate = Carbon::now()->subDays($days - 1)->startOfDay();

        // Single grouped query instead of N individual queries
        $dailyStats = $this->forStore(Order::query())->where('processed_at', '>=', $startDate)
            ->selectRaw('DATE(processed_at) as date, COUNT(*) as order_count, COALESCE(SUM(total_price), 0) as revenue')
            ->groupBy('date')
            ->pluck('revenue', 'date')
            ->toArray();

        $dailyCounts = $this->forStore(Order::query())->where('processed_at', '>=', $startDate)
            ->selectRaw('DATE(processed_at) as date, COUNT(*) as order_count')
            ->groupBy('date')
            ->pluck('order_count', 'date')
            ->toArray();

        $labels = [];
        $ordersData = [];
        $revenueData = [];

        for ($i = $days - 1; $i >= 0; $i--) {
            $date = Carbon::now()->subDays($i);
            $dateKey = $date->format('Y-m-d');
            $labels[] = $date->translatedFormat($days > 30 ? 'M d' : 'D');
            $ordersData[] = (int) ($dailyCounts[$dateKey] ?? 0);
            $revenueData[] = (float) ($dailyStats[$dateKey] ?? 0);
        }

        return [
            'datasets' => [
                [
                    'label' => __('shopify::shopify.analytics.orders_chart.orders'),
                    'data' => $ordersData,
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => 'transparent',
                    'borderWidth' => 2,
                    'fill' => false,
                    'tension' => 0.4,
                    'pointRadius' => 0,
                    'pointHoverRadius' => 5,
                    'pointHoverBackgroundColor' => '#f59e0b',
                    'pointHoverBorderColor' => '#fff',
                    'pointHoverBorderWidth' => 2,
                    'yAxisID' => 'y',
                ],
                [
                    'label' => __('shopify::shopify.analytics.orders_chart.revenue'),
                    'data' => $revenueData,
                    'borderColor' => '#22c55e',
                    'backgroundColor' => 'transparent',
                    'borderWidth' => 2,
                    'fill' => false,
                    'tension' => 0.4,
                    'pointRadius' => 0,
                    'pointHoverRadius' => 5,
                    'pointHoverBackgroundColor' => '#22c55e',
                    'pointHoverBorderColor' => '#fff',
                    'pointHoverBorderWidth' => 2,
                    'yAxisID' => 'y1',
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'y' => [
                    'type' => 'linear',
                    'display' => true,
                    'position' => 'left',
                    'title' => [
                        'display' => true,
                        'text' => __('shopify::shopify.analytics.orders_chart.orders'),
                        'color' => '#9ca3af',
                    ],
                    'grid' => [
                        'color' => 'rgba(156, 163, 175, 0.08)',
                    ],
                    'ticks' => [
                        'color' => '#9ca3af',
                    ],
                    'border' => [
                        'display' => false,
                    ],
                ],
                'y1' => [
                    'type' => 'linear',
                    'display' => true,
                    'position' => 'right',
                    'title' => [
                        'display' => true,
                        'text' => __('shopify::shopify.analytics.orders_chart.revenue'),
                        'color' => '#9ca3af',
                    ],
                    'grid' => [
                        'drawOnChartArea' => false,
                    ],
                    'ticks' => [
                        'color' => '#9ca3af',
                    ],
                    'border' => [
                        'display' => false,
                    ],
                ],
                'x' => [
                    'grid' => [
                        'display' => false,
                    ],
                    'ticks' => [
                        'color' => '#9ca3af',
                        'maxTicksLimit' => 12,
                    ],
                    'border' => [
                        'display' => false,
                    ],
                ],
            ],
            'plugins' => [
                'legend' => [
                    'display' => true,
                    'position' => 'top',
                    'align' => 'end',
                    'labels' => [
                        'usePointStyle' => true,
                        'pointStyle' => 'circle',
                        'padding' => 20,
                        'color' => '#9ca3af',
                    ],
                ],
                'tooltip' => [
                    'backgroundColor' => '#1f2937',
                    'titleColor' => '#f9fafb',
                    'bodyColor' => '#d1d5db',
                    'borderColor' => 'rgba(255, 255, 255, 0.1)',
                    'borderWidth' => 1,
                    'cornerRadius' => 8,
                    'padding' => 12,
                    'displayColors' => true,
                    'usePointStyle' => true,
                    'mode' => 'index',
                    'intersect' => false,
                ],
            ],
            'interaction' => [
                'mode' => 'index',
                'intersect' => false,
            ],
        ];
    }
}
