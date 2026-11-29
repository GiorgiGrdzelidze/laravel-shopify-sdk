<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Widgets;

use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Facades\DB;
use LaravelShopifySdk\Filament\Concerns\ScopesToStore;
use LaravelShopifySdk\Models\Core\Variant;

class InventoryAlertWidget extends BaseWidget
{
    use ScopesToStore;

    protected static ?int $sort = 5;

    protected static bool $isDiscovered = false;

    public function getHeading(): ?string
    {
        return __('shopify::shopify.analytics.inventory.heading');
    }

    public function table(Table $table): Table
    {
        $inventoryTable = config('shopify.tables.inventory_levels', 'shopify_inventory_levels');
        $variantsTable = config('shopify.tables.variants', 'shopify_variants');

        return $table
            ->heading(__('shopify::shopify.analytics.inventory.heading'))
            ->emptyStateHeading(__('shopify::shopify.analytics.inventory.empty'))
            ->query(
                $this->forStore(Variant::query(), "{$variantsTable}.store_id")
                    ->with(['product:id,title,status'])
                    ->whereHas('product', fn ($q) => $q->where('status', 'ACTIVE'))
                    ->whereNotNull('inventory_item_id')
                    ->select("{$variantsTable}.*")
                    ->selectSub(
                        DB::table($inventoryTable)
                            ->selectRaw('COALESCE(SUM(available), 0)')
                            ->whereColumn("{$inventoryTable}.inventory_item_id", "{$variantsTable}.inventory_item_id")
                            ->whereColumn("{$inventoryTable}.store_id", "{$variantsTable}.store_id"),
                        'total_stock'
                    )
                    ->having('total_stock', '>', 0)
                    ->orderBy('total_stock', 'desc')
            )
            ->columns([
                Tables\Columns\TextColumn::make('product.title')
                    ->label(__('shopify::shopify.analytics.inventory.product'))
                    ->limit(35)
                    ->wrap(),
                Tables\Columns\TextColumn::make('title')
                    ->label(__('shopify::shopify.analytics.inventory.variant'))
                    ->placeholder(__('shopify::shopify.analytics.inventory.variant_default'))
                    ->limit(20)
                    ->visibleFrom('md'),
                Tables\Columns\TextColumn::make('total_stock')
                    ->label(__('shopify::shopify.analytics.inventory.in_stock'))
                    ->formatStateUsing(fn ($state) => number_format((int) $state))
                    ->badge()
                    ->color(fn ($state) => match (true) {
                        (int) $state >= 50 => 'success',
                        (int) $state >= 20 => 'info',
                        (int) $state >= 10 => 'warning',
                        default => 'danger',
                    })
                    ->alignCenter(),
            ])
            ->paginated([5, 10])
            ->defaultPaginationPageOption(5);
    }
}
