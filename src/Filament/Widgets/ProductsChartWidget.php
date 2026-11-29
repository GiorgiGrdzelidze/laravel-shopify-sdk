<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Widgets;

use Filament\Widgets\ChartWidget;
use LaravelShopifySdk\Filament\Concerns\ScopesToStore;
use LaravelShopifySdk\Models\Core\Product;

class ProductsChartWidget extends ChartWidget
{
    use ScopesToStore;

    protected static ?int $sort = 3;

    protected static bool $isDiscovered = false;

    public function getHeading(): ?string
    {
        return __('shopify::shopify.analytics.products_chart.heading');
    }

    public function getMaxHeight(): ?string
    {
        return '250px';
    }

    protected function getData(): array
    {
        $active = $this->forStore(Product::query())->where('status', 'ACTIVE')->count();
        $draft = $this->forStore(Product::query())->where('status', 'DRAFT')->count();
        $archived = $this->forStore(Product::query())->where('status', 'ARCHIVED')->count();

        return [
            'datasets' => [
                [
                    'data' => [$active, $draft, $archived],
                    'backgroundColor' => ['#22c55e', '#f59e0b', '#ef4444'],
                    'borderWidth' => 0,
                ],
            ],
            'labels' => [
                __('shopify::shopify.analytics.products_chart.active'),
                __('shopify::shopify.analytics.products_chart.draft'),
                __('shopify::shopify.analytics.products_chart.archived'),
            ],
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => [
                'legend' => [
                    'display' => true,
                    'position' => 'bottom',
                ],
            ],
            'cutout' => '60%',
        ];
    }
}
