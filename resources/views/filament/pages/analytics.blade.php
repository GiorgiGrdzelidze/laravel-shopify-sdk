<x-filament-panels::page>
    <style>
        .shopify-analytics { display: grid; gap: 2.5rem; }
        .shopify-analytics-tabs { margin-bottom: -1rem; }
        .shopify-analytics-head {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1.25rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid color-mix(in oklab, currentColor 10%, transparent);
        }
        .shopify-analytics-chip {
            display: flex;
            flex: none;
            align-items: center;
            justify-content: center;
            width: 2.25rem;
            height: 2.25rem;
            border-radius: 0.75rem;
            background: color-mix(in oklab, var(--primary-500) 14%, transparent);
            color: var(--primary-500);
        }
        .shopify-analytics-chip svg { width: 1.25rem; height: 1.25rem; }
        .shopify-analytics-title { font-size: 1.125rem; font-weight: 600; line-height: 1.5; }
    </style>

    @php
        $sections = [
            ['key' => 'orders', 'icon' => 'heroicon-o-shopping-cart', 'widgets' => $this->getOrderWidgets(), 'columns' => 2],
            ['key' => 'products', 'icon' => 'heroicon-o-cube', 'widgets' => $this->getProductWidgets(), 'columns' => 2],
            ['key' => 'customers', 'icon' => 'heroicon-o-users', 'widgets' => $this->getCustomerWidgets(), 'columns' => 1],
            ['key' => 'inventory', 'icon' => 'heroicon-o-cube-transparent', 'widgets' => $this->getInventoryWidgets(), 'columns' => 1],
        ];
    @endphp

    <div class="shopify-analytics">
        @if (count($this->storeTabs) > 1)
            <div class="shopify-analytics-tabs">
                <x-filament::tabs>
                    @foreach ($this->storeTabs as $id => $label)
                        <x-filament::tabs.item
                            :active="$this->storeId === $id"
                            wire:click="$set('storeId', {{ $id }})"
                            wire:key="analytics-store-{{ $id }}"
                        >
                            {{ $label }}
                        </x-filament::tabs.item>
                    @endforeach
                </x-filament::tabs>
            </div>
        @endif

        @foreach ($sections as $section)
            @if ($section['widgets'])
                <section wire:key="analytics-section-{{ $section['key'] }}">
                    <div class="shopify-analytics-head">
                        <span class="shopify-analytics-chip">
                            <x-filament::icon :icon="$section['icon']" />
                        </span>
                        <h2 class="shopify-analytics-title">{{ __('shopify::shopify.analytics.sections.' . $section['key']) }}</h2>
                    </div>

                    <x-filament-widgets::widgets
                        :widgets="$this->widgetsOfStore($section['widgets'])"
                        :columns="$section['columns']"
                        :data="$this->getStoreWidgetData()"
                    />
                </section>
            @endif
        @endforeach
    </div>
</x-filament-panels::page>
