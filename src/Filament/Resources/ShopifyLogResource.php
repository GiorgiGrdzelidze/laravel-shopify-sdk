<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Resources;

use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use LaravelShopifySdk\Filament\NavigationGroup;
use LaravelShopifySdk\Filament\NavigationIcon;
use LaravelShopifySdk\Filament\Resources\ShopifyLogResource\Pages;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Filament\Traits\HasShopifyPermissions;
use LaravelShopifySdk\Models\Sync\ShopifyLog;
use LaravelShopifySdk\Filament\Concerns\HasShopifyLabels;
use LaravelShopifySdk\Filament\Concerns\HasShopifySlug;

class ShopifyLogResource extends Resource
{
    use HasShopifyPermissions;
    use HasShopifyLabels;
    use HasShopifySlug;

    protected static ?string $resourceKey = 'shopify_log';

    protected static ?string $model = ShopifyLog::class;

    protected static string|\BackedEnum|null $navigationIcon = NavigationIcon::OutlinedClipboardDocumentList;

    protected static \UnitEnum|string|null $navigationGroup = NavigationGroup::Reports;

    protected static ?int $navigationSort = 9;

    protected static ?string $modelLabel = 'Activity Log';

    protected static ?string $pluralModelLabel = 'Activity Logs';

    protected static function getPermissionPrefix(): string
    {
        return 'sync.logs';
    }

    public static function canViewAny(): bool
    {
        return static::checkPermission('sync.logs');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label(Ui::t('Time'))
                    ->dateTime('M d, Y H:i:s')
                    ->sortable(),
                Tables\Columns\TextColumn::make('store.shop_domain')
                    ->label(Ui::t('Store'))
                    ->visibleFrom('md')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('user.name')
                    ->label(Ui::t('User'))
                    ->visibleFrom('md')
                    ->placeholder(Ui::t('System'))
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('action')
                    ->label(Ui::t('Action'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::actionLabels()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'sync' => 'info',
                        'create' => 'success',
                        'update' => 'warning',
                        'delete' => 'danger',
                        'fetch' => 'gray',
                        default => 'primary',
                    })
                    ->searchable(query: fn (Builder $query, string $search) => self::searchByLabel($query, 'action', self::actionLabels(), $search)),
                Tables\Columns\TextColumn::make('entity_type')
                    ->label(Ui::t('Entity'))
                    ->visibleFrom('md')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::entityLabels()[$state] ?? $state)
                    ->color('gray')
                    ->searchable(query: fn (Builder $query, string $search) => self::searchByLabel($query, 'entity_type', self::entityLabels(), $search)),
                Tables\Columns\TextColumn::make('entity_id')
                    ->label(Ui::t('Entity ID'))
                    ->visibleFrom('md')
                    ->limit(20)
                    ->toggleable(),
                Tables\Columns\TextColumn::make('status')
                    ->label(Ui::t('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::statusLabels()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'success' => 'success',
                        'error' => 'danger',
                        'info' => 'info',
                        'warning' => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('message')
                    ->label(Ui::t('Message'))
                    ->visibleFrom('md')
                    ->limit(50)
                    ->wrap()
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('action')
                    ->label(Ui::t('Action'))
                    ->options(self::actionLabels())
                    ->multiple(),
                Tables\Filters\SelectFilter::make('entity_type')
                    ->label(Ui::t('Entity type'))
                    ->options(self::entityLabels())
                    ->multiple(),
                Tables\Filters\SelectFilter::make('status')
                    ->label(Ui::t('Status'))
                    ->options(self::statusLabels())
                    ->multiple(),
                Tables\Filters\Filter::make('created_at')
                    ->label(Ui::t('Created at'))
                    ->form([
                        DatePicker::make('from')->label(Ui::t('From')),
                        DatePicker::make('until')->label(Ui::t('Until')),
                    ])
                    ->columns(2)
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['from'], fn ($q, $date) => $q->whereDate('created_at', '>=', $date))
                            ->when($data['until'], fn ($q, $date) => $q->whereDate('created_at', '<=', $date));
                    }),
            ])
            ->actions([
            ])
            ->bulkActions([
            ])
            ->defaultSort('created_at', 'desc')
            ->poll('30s');
    }

    /**
     * A badge shows a word, the column keeps a code: the search finds either.
     *
     * @param  array<string, string>  $labels
     */
    protected static function searchByLabel(Builder $query, string $column, array $labels, string $search): Builder
    {
        $codes = array_keys(array_filter(
            $labels,
            fn (string $label): bool => mb_stripos($label, $search) !== false,
        ));

        return $query->where(fn (Builder $query) => $query
            ->whereRaw("lower({$column}) like ?", ['%' . mb_strtolower($search) . '%'])
            ->orWhereIn($column, $codes));
    }

    /**
     * @return array<string, string>
     */
    public static function actionLabels(): array
    {
        return [
            'sync' => Ui::t('Sync'),
            'create' => Ui::t('Create'),
            'update' => Ui::t('Update'),
            'delete' => Ui::t('Delete'),
            'fetch' => Ui::t('Fetch'),
            'inventory_update' => Ui::t('Inventory Update'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function entityLabels(): array
    {
        return [
            'Product' => Ui::t('Product'),
            'Variant' => Ui::t('Variant'),
            'Order' => Ui::t('Order'),
            'Customer' => Ui::t('Customer'),
            'Store' => Ui::t('Store'),
            'Location' => Ui::t('Location'),
            'InventoryLevel' => Ui::t('Inventory Level'),
            'Collection' => Ui::t('Collection'),
            'Discount' => Ui::t('Discount'),
            'DraftOrder' => Ui::t('Draft Order'),
            'Fulfillment' => Ui::t('Fulfillment'),
            'Metafield' => Ui::t('Metafield'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            'success' => Ui::t('Success'),
            'error' => Ui::t('Error'),
            'info' => Ui::t('Info'),
            'warning' => Ui::t('Warning'),
        ];
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListShopifyLogs::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
