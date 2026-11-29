<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Resources\OrderResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Models\Orders\OrderLine;

class LineItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'lineItems';

    protected static ?string $recordTitleAttribute = 'title';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return Ui::t('Line items');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(Ui::t('order line'))
            ->pluralModelLabel(Ui::t('order lines'))
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label(Ui::t('Product'))
                    ->searchable()
                    ->weight('semibold')
                    ->description(fn (OrderLine $record) => $record->variant?->sku ? 'SKU: ' . $record->variant->sku : null),
                Tables\Columns\TextColumn::make('variant.sku')
                    ->label(Ui::t('SKU'))
                    ->visibleFrom('md')
                    ->searchable()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('quantity')
                    ->label(Ui::t('Qty'))
                    ->alignCenter()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('price')
                    ->label(Ui::t('Unit Price'))
                    ->visibleFrom('md')
                    ->formatStateUsing(fn ($state, OrderLine $record) => \LaravelShopifySdk\Helpers\CurrencyHelper::format($state ?? 0, $record->order?->currency ?: ($record->order?->store?->currency ?? 'USD')))
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('total')
                    ->label(Ui::t('Total'))
                    ->getStateUsing(fn (OrderLine $record) => $record->price * $record->quantity)
                    ->formatStateUsing(fn ($state, OrderLine $record) => \LaravelShopifySdk\Helpers\CurrencyHelper::format($state ?? 0, $record->order?->currency ?: ($record->order?->store?->currency ?? 'USD')))
                    ->weight('semibold')
                    ->alignEnd(),
            ])
            ->filters([
                // Filters can be added here if needed
            ])
            ->headerActions([
                // Header actions can be added here if needed
            ])
            ->actions([
                // Row actions can be added here if needed
            ])
            ->bulkActions([
                // Bulk actions can be added here if needed
            ])
            ->defaultSort('id', 'asc');
    }
}
