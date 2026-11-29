<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Resources\ProductResource\RelationManagers;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use LaravelShopifySdk\Clients\GraphQLClient;
use Illuminate\Database\Eloquent\Model;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Models\Core\Variant;
use LaravelShopifySdk\Services\VariantService;

class VariantsRelationManager extends RelationManager
{
    protected static string $relationship = 'variants';

    protected static ?string $recordTitleAttribute = 'sku';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return Ui::t('Variants');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(Ui::t('variant'))
            ->pluralModelLabel(Ui::t('variants'))
            ->columns([
                Tables\Columns\ImageColumn::make('image_url')
                    ->label('')
                    ->circular()
                    ->size(40)
                    ->defaultImageUrl(fn ($record) => $record->product?->image_url),
                Tables\Columns\TextColumn::make('title')
                    ->label(Ui::t('Variant'))
                    ->searchable()
                    ->weight('bold')
                    ->description(fn (Variant $record) => $record->sku ? "SKU: {$record->sku}" : null),
                Tables\Columns\TextColumn::make('price')
                    ->label(Ui::t('Price'))
                    ->formatStateUsing(fn ($state, $record) => \LaravelShopifySdk\Helpers\CurrencyHelper::format($state ?? 0, $record->product?->store?->currency ?? 'USD'))
                    ->sortable()
                    ->weight('semibold')
                    ->color('success'),
                Tables\Columns\TextColumn::make('compare_at_price')
                    ->label(Ui::t('Compare At'))
                    ->visibleFrom('md')
                    ->formatStateUsing(fn ($state, $record) => $state ? \LaravelShopifySdk\Helpers\CurrencyHelper::format($state, $record->product?->store?->currency ?? 'USD') : null)
                    ->sortable()
                    ->color('gray')
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('inventory_quantity')
                    ->label(Ui::t('Inventory'))
                    ->formatStateUsing(fn ($state) => $state ?? 0)
                    ->alignCenter()
                    ->badge()
                    ->color(fn ($state) => match (true) {
                        $state === null => 'gray',
                        $state <= 0 => 'danger',
                        $state <= 10 => 'warning',
                        default => 'success',
                    }),
                Tables\Columns\TextColumn::make('sku')
                    ->label(Ui::t('SKU'))
                    ->visibleFrom('md')
                    ->searchable()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('barcode')
                    ->label(Ui::t('Barcode'))
                    ->visibleFrom('md')
                    ->searchable()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('shopify_updated_at')
                    ->label(Ui::t('Updated'))
                    ->visibleFrom('md')
                    ->since()
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\Filter::make('low_stock')
                    ->label(Ui::t('Low Stock (≤10)'))
                    ->query(fn ($query) => $query->whereRaw("json_extract(payload, '$.inventoryQuantity') <= 10")),
                Tables\Filters\Filter::make('out_of_stock')
                    ->label(Ui::t('Out of Stock'))
                    ->query(fn ($query) => $query->whereRaw("json_extract(payload, '$.inventoryQuantity') <= 0")),
            ])
            ->headerActions([
                Action::make('sync_all_variants')
                    ->label(Ui::t('Sync All from Shopify'))
                    ->icon('heroicon-o-arrow-path')
                    ->color('info')
                    ->requiresConfirmation()
                    ->modalHeading(Ui::t('Sync Variants'))
                    ->modalDescription(Ui::t('This will sync all variants for this product from Shopify. Continue?'))
                    ->action(function () {
                        try {
                            $product = $this->getOwnerRecord();
                            $service = new \LaravelShopifySdk\Services\ProductService(new GraphQLClient());
                            $service->fetch($product);

                            Notification::make()
                                ->title(Ui::t('Variants Synced'))
                                ->body(Ui::t('All variants have been synced from Shopify.'))
                                ->success()
                                ->send();
                        } catch (\Exception $e) {
                            Notification::make()
                                ->title(Ui::t('Sync Failed'))
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()
                        ->modalHeading(fn (Variant $record) => $record->title ?: Ui::t('Variant Details')),
                    EditAction::make()
                        ->modalHeading(fn (Variant $record) => Ui::t('Edit: :name', ['name' => $record->title ?: $record->sku ?: Ui::t('Variant')]))
                        ->form(fn (Variant $record) => [
                            TextInput::make('sku')
                                ->label(Ui::t('SKU'))
                                ->maxLength(255),
                            TextInput::make('barcode')
                                ->label(Ui::t('Barcode'))
                                ->maxLength(255),
                            TextInput::make('price')
                                ->label(Ui::t('Price'))
                                ->numeric()
                                ->prefix($record->product?->store?->currency ?? 'USD')
                                ->required(),
                            TextInput::make('compare_at_price')
                                ->label(Ui::t('Compare At Price'))
                                ->numeric()
                                ->prefix($record->product?->store?->currency ?? 'USD')
                                ->helperText(Ui::t('Original price before discount')),
                        ]),
                    Action::make('update_inventory')
                        ->label(Ui::t('Update Inventory'))
                        ->icon('heroicon-o-archive-box')
                        ->color('warning')
                        ->modalHeading(Ui::t('Update Inventory'))
                        ->modalDescription(fn (Variant $record) => Ui::t('Update stock for: :name', ['name' => $record->title ?: $record->sku ?: Ui::t('Variant')]))
                        ->form(function (Variant $record) {
                            $service = new VariantService(new GraphQLClient());
                            $inventoryLevels = [];
                            $formFields = [];

                            try {
                                $inventoryLevels = $service->getInventoryLevels($record);
                            } catch (\Exception $e) {
                                // Fallback if API fails
                            }

                            if (empty($inventoryLevels)) {
                                $formFields[] = Placeholder::make('no_inventory')
                                    ->label(Ui::t('Inventory'))
                                    ->hiddenLabel()
                                    ->content(new \Illuminate\Support\HtmlString('<p style="color: #9ca3af;">' . e(Ui::t('No inventory data available')) . '</p>'));
                            } else {
                                foreach ($inventoryLevels as $index => $level) {
                                    $locationName = $level['location_name'];
                                    $locationId = $level['location_id'];
                                    $currentQty = $level['available'];

                                    $formFields[] = TextInput::make("quantities.{$index}.quantity")
                                        ->label($locationName)
                                        ->numeric()
                                        ->required()
                                        ->default($currentQty)
                                        ->suffix(Ui::t('units'))
                                        ->helperText(Ui::t('Current: :count', ['count' => $currentQty]));

                                    $formFields[] = \Filament\Forms\Components\Hidden::make("quantities.{$index}.location_id")
                                        ->default($locationId);
                                }
                            }

                            return $formFields;
                        })
                        ->action(function (Variant $record, array $data) {
                            try {
                                $service = new VariantService(new GraphQLClient());
                                $quantities = $data['quantities'] ?? [];

                                foreach ($quantities as $item) {
                                    if (isset($item['location_id']) && isset($item['quantity'])) {
                                        $service->updateInventory($record, (int) $item['quantity'], $item['location_id']);
                                    }
                                }

                                Notification::make()
                                    ->title(Ui::t('Inventory Updated'))
                                    ->body(Ui::t('Stock quantities have been updated on Shopify.'))
                                    ->success()
                                    ->send();
                            } catch (\Exception $e) {
                                Notification::make()
                                    ->title(Ui::t('Inventory Update Failed'))
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                    Action::make('sync_from_shopify')
                        ->label(Ui::t('Sync from Shopify'))
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('info')
                        ->requiresConfirmation()
                        ->modalHeading(Ui::t('Sync Variant'))
                        ->modalDescription(Ui::t('This will sync this variant from Shopify. Continue?'))
                        ->action(function (Variant $record) {
                            try {
                                $service = new VariantService(new GraphQLClient());
                                $service->fetch($record);
                                Notification::make()
                                    ->title(Ui::t('Variant Synced'))
                                    ->body(Ui::t('Variant data has been updated from Shopify.'))
                                    ->success()
                                    ->send();
                            } catch (\Exception $e) {
                                Notification::make()
                                    ->title(Ui::t('Sync Failed'))
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                    Action::make('push_to_shopify')
                        ->label(Ui::t('Push to Shopify'))
                        ->icon('heroicon-o-arrow-up-tray')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading(Ui::t('Push Variant to Shopify'))
                        ->modalDescription(Ui::t('This will update the variant on Shopify with the current local data.'))
                        ->action(function (Variant $record) {
                            try {
                                $service = new VariantService(new GraphQLClient());
                                $service->update($record, [
                                    'sku' => $record->sku,
                                    'barcode' => $record->barcode,
                                    'price' => $record->price,
                                    'compareAtPrice' => $record->compare_at_price,
                                ]);
                                Notification::make()
                                    ->title(Ui::t('Variant Updated'))
                                    ->body(Ui::t('Variant has been updated on Shopify.'))
                                    ->success()
                                    ->send();
                            } catch (\Exception $e) {
                                Notification::make()
                                    ->title(Ui::t('Update Failed'))
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                ]),
            ])
            ->defaultSort('id', 'asc')
            ->striped();
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make()
                    ->schema([
                        Grid::make(3)
                            ->schema([
                                ImageEntry::make('image_url')
                                    ->label(Ui::t('Variant'))
                                    ->hiddenLabel()
                                    ->height(150)
                                    ->defaultImageUrl(fn (Variant $record) => $record->product?->image_url)
                                    ->columnSpan(1),
                                Grid::make(1)
                                    ->schema([
                                        TextEntry::make('title')
                                            ->label(Ui::t('Variant Title'))
                                            ->size('lg')
                                            ->weight('bold'),
                                        TextEntry::make('shopify_id')
                                            ->label(Ui::t('Shopify ID'))
                                            ->copyable()
                                            ->color('gray'),
                                    ])
                                    ->columnSpan(2),
                            ]),
                    ])
                    ->columnSpanFull(),

                Section::make(Ui::t('Pricing & Inventory'))
                    ->icon('heroicon-o-currency-dollar')
                    ->schema([
                        TextEntry::make('price')
                            ->label(Ui::t('Price'))
                            ->formatStateUsing(fn ($state, Variant $record) => \LaravelShopifySdk\Helpers\CurrencyHelper::format($state ?? 0, $record->product?->store?->currency ?? 'USD'))
                            ->size('lg')
                            ->weight('bold')
                            ->color('success'),
                        TextEntry::make('compare_at_price')
                            ->label(Ui::t('Compare At Price'))
                            ->formatStateUsing(fn ($state, Variant $record) => $state ? \LaravelShopifySdk\Helpers\CurrencyHelper::format($state, $record->product?->store?->currency ?? 'USD') : null)
                            ->placeholder('—'),
                        TextEntry::make('inventory_quantity')
                            ->label(Ui::t('Stock Quantity'))
                            ->badge()
                            ->color(fn ($state) => match (true) {
                                $state === null => 'gray',
                                $state <= 0 => 'danger',
                                $state <= 10 => 'warning',
                                default => 'success',
                            }),
                    ])
                    ->columns(3),

                Section::make(Ui::t('Identifiers'))
                    ->icon('heroicon-o-identification')
                    ->schema([
                        TextEntry::make('sku')
                            ->label(Ui::t('SKU'))
                            ->copyable()
                            ->placeholder('—'),
                        TextEntry::make('barcode')
                            ->label(Ui::t('Barcode'))
                            ->copyable()
                            ->placeholder('—'),
                        TextEntry::make('inventory_item_id')
                            ->label(Ui::t('Inventory Item ID'))
                            ->copyable()
                            ->placeholder('—'),
                    ])
                    ->columns(3),

                Section::make(Ui::t('Shipping & Tax'))
                    ->icon('heroicon-o-truck')
                    ->schema([
                        TextEntry::make('weight')
                            ->label(Ui::t('Weight'))
                            ->formatStateUsing(fn (Variant $record) => $record->weight
                                ? "{$record->weight} {$record->weight_unit}"
                                : '—'),
                        TextEntry::make('requires_shipping')
                            ->label(Ui::t('Requires Shipping'))
                            ->badge()
                            ->color(fn ($state) => $state ? 'success' : 'gray')
                            ->formatStateUsing(fn ($state) => $state ? Ui::t('Yes') : Ui::t('No')),
                        TextEntry::make('taxable')
                            ->label(Ui::t('Taxable'))
                            ->badge()
                            ->color(fn ($state) => $state ? 'success' : 'gray')
                            ->formatStateUsing(fn ($state) => $state ? Ui::t('Yes') : Ui::t('No')),
                    ])
                    ->columns(3)
                    ->collapsed()
                    ->collapsible(),

                Section::make(Ui::t('Timestamps'))
                    ->icon('heroicon-o-clock')
                    ->schema([
                        TextEntry::make('created_at')
                            ->label(Ui::t('Created'))
                            ->dateTime(),
                        TextEntry::make('updated_at')
                            ->label(Ui::t('Local Updated'))
                            ->dateTime(),
                        TextEntry::make('shopify_updated_at')
                            ->label(Ui::t('Shopify Updated'))
                            ->dateTime(),
                    ])
                    ->columns(3)
                    ->collapsed()
                    ->collapsible(),
            ]);
    }
}
