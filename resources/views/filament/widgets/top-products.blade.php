<x-filament-widgets::widget>
    <style>
        .shopify-top { display: grid; gap: 0.5rem; }
        .shopify-top-row {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 0.75rem 0.875rem;
            border-radius: 0.75rem;
            border: 1px solid color-mix(in oklab, currentColor 9%, transparent);
        }
        .shopify-top-rank {
            display: flex;
            flex: none;
            align-items: center;
            justify-content: center;
            width: 2rem;
            height: 2rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
            background: color-mix(in oklab, currentColor 10%, transparent);
        }
        .shopify-top-rank[data-leading] { background: var(--primary-700); color: #fff; }
        .shopify-top-main { flex: 1 1 0; min-width: 0; }
        .shopify-top-name {
            overflow: hidden;
            font-size: 0.875rem;
            font-weight: 500;
            line-height: 1.25rem;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .shopify-top-bar { display: flex; align-items: center; gap: 0.75rem; margin-top: 0.5rem; }
        .shopify-top-track {
            flex: 1 1 0;
            height: 0.375rem;
            overflow: hidden;
            border-radius: 9999px;
            background: color-mix(in oklab, currentColor 10%, transparent);
        }
        .shopify-top-fill { height: 100%; border-radius: 9999px; background: var(--primary-500); }
        .shopify-top-percent {
            flex: none;
            min-width: 2.5rem;
            font-size: 0.75rem;
            font-variant-numeric: tabular-nums;
            text-align: end;
            opacity: 0.6;
        }
        .shopify-top-side { flex: none; text-align: end; }
        .shopify-top-amount { font-size: 0.875rem; font-weight: 600; font-variant-numeric: tabular-nums; }
        .shopify-top-sold { margin-top: 0.125rem; font-size: 0.75rem; font-variant-numeric: tabular-nums; opacity: 0.65; }
        .shopify-top-empty { padding: 3rem 0; text-align: center; }
        .shopify-top-empty svg { width: 1.75rem; height: 1.75rem; margin: 0 auto 0.75rem; opacity: 0.5; }
        .shopify-top-empty-title { font-size: 0.875rem; opacity: 0.75; }
        .shopify-top-empty-hint { margin-top: 0.25rem; font-size: 0.75rem; opacity: 0.55; }

        @media (max-width: 640px) {
            .shopify-top-row { flex-wrap: wrap; row-gap: 0.5rem; }
            .shopify-top-main { flex-basis: calc(100% - 3rem); }
            .shopify-top-name { white-space: normal; }
            .shopify-top-side {
                display: flex;
                align-items: baseline;
                gap: 0.75rem;
                margin-inline-start: 3rem;
                text-align: start;
            }
            .shopify-top-sold { margin-top: 0; }
        }
    </style>

    <x-filament::section
        :heading="__('shopify::shopify.analytics.top_products.heading')"
        icon="heroicon-o-trophy"
    >
        @php
            $products = $this->getTopProducts();
            $currency = $this->getCurrency();
            $maxQuantity = collect($products)->max('total_quantity') ?: 1;
        @endphp

        @if (blank($products))
            <div class="shopify-top-empty">
                <x-filament::icon icon="heroicon-o-chart-bar" />
                <p class="shopify-top-empty-title">{{ __('shopify::shopify.analytics.top_products.empty') }}</p>
                <p class="shopify-top-empty-hint">{{ __('shopify::shopify.analytics.top_products.empty_hint') }}</p>
            </div>
        @else
            <div class="shopify-top">
                @foreach ($products as $index => $product)
                    @php
                        $percentage = (int) round(($product->total_quantity / $maxQuantity) * 100);
                    @endphp

                    <div class="shopify-top-row">
                        <span
                            class="shopify-top-rank"
                            @if ($index < 3) data-leading @endif
                            aria-label="{{ __('shopify::shopify.analytics.top_products.rank', ['rank' => $index + 1]) }}"
                        >{{ $index + 1 }}</span>

                        <div class="shopify-top-main">
                            <p class="shopify-top-name">{{ $product->title }}</p>
                            <div class="shopify-top-bar">
                                <div class="shopify-top-track">
                                    <div class="shopify-top-fill" style="width: {{ $percentage }}%"></div>
                                </div>
                                <span class="shopify-top-percent">{{ $percentage }}%</span>
                            </div>
                        </div>

                        <div class="shopify-top-side">
                            <p class="shopify-top-amount">
                                {{ \LaravelShopifySdk\Helpers\CurrencyHelper::format((float) $product->total_revenue, $currency) }}
                            </p>
                            <p class="shopify-top-sold">
                                {{ __('shopify::shopify.analytics.top_products.sold', ['count' => number_format((float) $product->total_quantity)]) }}
                            </p>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
