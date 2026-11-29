<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Resources;

use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use LaravelShopifySdk\Filament\NavigationGroup;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Models\Orders\Fulfillment;
use LaravelShopifySdk\Models\Core\Store;
use LaravelShopifySdk\Filament\Concerns\HasShopifyLabels;
use LaravelShopifySdk\Filament\Concerns\HasShopifySlug;
use LaravelShopifySdk\Filament\Traits\HasShopifyPermissions;

class FulfillmentResource extends Resource
{
    use HasShopifyPermissions;
    use HasShopifyLabels;
    use HasShopifySlug;

    protected static ?string $resourceKey = 'fulfillment';

    protected static ?string $model = Fulfillment::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?int $navigationSort = 26;

    protected static \UnitEnum|string|null $navigationGroup = NavigationGroup::Operations;

    protected static function getPermissionPrefix(): string
    {
        return 'fulfillments';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(Ui::t('Fulfillment'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('order.name')
                    ->label(Ui::t('Order'))
                    ->searchable()
                    ->url(fn ($record) => $record->order_id ? OrderResource::getUrl('view', ['record' => $record->order_id]) : null),

                TextColumn::make('store.shop_domain')
                    ->label(Ui::t('Store'))
                    ->visibleFrom('md')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('status')
                    ->label(Ui::t('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::statusLabels()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'success' => 'success',
                        'pending' => 'warning',
                        'open' => 'info',
                        'cancelled', 'failure', 'error' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('tracking_company')
                    ->label(Ui::t('Carrier'))
                    ->visibleFrom('md')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('tracking_number')
                    ->label(Ui::t('Tracking #'))
                    ->visibleFrom('md')
                    ->searchable()
                    ->copyable()
                    ->url(fn ($record) => $record->tracking_url, shouldOpenInNewTab: true),

                TextColumn::make('shipment_status')
                    ->label(Ui::t('Shipment'))
                    ->visibleFrom('md')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => match (strtolower((string) $state)) {
                        'label_printed' => Ui::t('Label Printed'),
                        'label_purchased' => Ui::t('Label Purchased'),
                        'attempted_delivery' => Ui::t('Attempted Delivery'),
                        'ready_for_pickup' => Ui::t('Ready For Pickup'),
                        'confirmed' => Ui::t('Confirmed'),
                        'in_transit' => Ui::t('In Transit'),
                        'out_for_delivery' => Ui::t('Out For Delivery'),
                        'delivered' => Ui::t('Delivered'),
                        'failure' => Ui::t('Failure'),
                        'carrier_picked_up' => Ui::t('Carrier Picked Up'),
                        'delayed' => Ui::t('Delayed'),
                        'picked_up' => Ui::t('Picked Up'),
                        default => $state ? ucwords(str_replace('_', ' ', $state)) : '-',
                    }),

                TextColumn::make('location.name')
                    ->label(Ui::t('Location'))
                    ->visibleFrom('md')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label(Ui::t('Created'))
                    ->visibleFrom('md')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('store_id')
                    ->label(Ui::t('Store'))
                    ->options(Store::pluck('shop_domain', 'id')->toArray()),

                SelectFilter::make('status')
                    ->label(Ui::t('Status'))
                    ->options(self::statusLabels()),
            ])
            ->actions([
                ViewAction::make(),
            ])
            ->defaultSort('created_at', 'desc');
    }

    /**
     * @return array<string, string>
     */
    protected static function statusLabels(): array
    {
        return [
            'pending' => Ui::t('Pending fulfillment'),
            'open' => Ui::t('Open'),
            'success' => Ui::t('Success'),
            'cancelled' => Ui::t('Cancelled'),
            'error' => Ui::t('Error'),
            'failure' => Ui::t('Failure'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => \LaravelShopifySdk\Filament\Resources\FulfillmentResource\Pages\ListFulfillments::route('/'),
        ];
    }
}
