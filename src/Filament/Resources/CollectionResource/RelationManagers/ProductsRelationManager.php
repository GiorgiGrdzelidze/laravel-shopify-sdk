<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Resources\CollectionResource\RelationManagers;

use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Models\Core\Product;

class ProductsRelationManager extends RelationManager
{
    protected static string $relationship = 'products';

    protected static string|\BackedEnum|null $icon = 'heroicon-o-cube';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return Ui::t('Products');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(Ui::t('product'))
            ->pluralModelLabel(Ui::t('products'))
            ->recordTitleAttribute('title')
            ->columns([
                ImageColumn::make('featured_image_url')
                    ->label('')
                    ->circular()
                    ->size(40)
                    ->defaultImageUrl('https://placehold.co/40x40/e5e7eb/9ca3af?text=No'),

                TextColumn::make('title')
                    ->label(Ui::t('Product'))
                    ->searchable()
                    ->sortable()
                    ->limit(50),

                TextColumn::make('vendor')
                    ->label(Ui::t('Vendor'))
                    ->visibleFrom('md')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('status')
                    ->label(Ui::t('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'ACTIVE' => Ui::t('Active'),
                        'DRAFT' => Ui::t('Draft'),
                        'ARCHIVED' => Ui::t('Archived'),
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'ACTIVE' => 'success',
                        'DRAFT' => 'warning',
                        'ARCHIVED' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('pivot.position')
                    ->label(Ui::t('Position'))
                    ->visibleFrom('md')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([])
            ->headerActions([
                AttachAction::make()
                    ->label(Ui::t('Add Products'))
                    ->preloadRecordSelect()
                    ->recordSelectOptionsQuery(function () {
                        $collection = $this->getOwnerRecord();
                        return Product::where('store_id', $collection->store_id)
                            ->whereNotIn('id', $collection->products()->pluck('shopify_products.id'));
                    })
                    ->recordSelectSearchColumns(['title', 'vendor', 'handle'])
                    ->multiple()
                    ->after(function () {
                        $this->updateProductsCount();
                    }),
            ])
            ->actions([
                DetachAction::make()
                    ->label(Ui::t('Remove'))
                    ->after(function () {
                        $this->updateProductsCount();
                    }),
            ])
            ->bulkActions([
                DetachBulkAction::make()
                    ->label(Ui::t('Remove Selected'))
                    ->after(function () {
                        $this->updateProductsCount();
                    }),
            ])
            ->defaultSort('title');
    }

    protected function updateProductsCount(): void
    {
        $collection = $this->getOwnerRecord();
        $collection->update([
            'products_count' => $collection->products()->count(),
        ]);
    }
}
