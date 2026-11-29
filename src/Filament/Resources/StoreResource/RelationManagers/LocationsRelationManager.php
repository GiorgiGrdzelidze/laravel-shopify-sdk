<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Resources\StoreResource\RelationManagers;

use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use LaravelShopifySdk\Clients\GraphQLClient;
use Illuminate\Database\Eloquent\Model;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Models\Core\Location;
use LaravelShopifySdk\Services\VariantService;

class LocationsRelationManager extends RelationManager
{
    protected static string $relationship = 'locations';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return Ui::t('Locations');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(Ui::t('location'))
            ->pluralModelLabel(Ui::t('locations'))
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label(Ui::t('Location Name'))
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->icon('heroicon-o-map-pin'),
                Tables\Columns\IconColumn::make('is_active')
                    ->label(Ui::t('Active'))
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->trueColor('success')
                    ->falseColor('danger'),
                Tables\Columns\TextColumn::make('address')
                    ->label(Ui::t('Address'))
                    ->visibleFrom('md')
                    ->formatStateUsing(function (Location $record) {
                        $payload = $record->payload ?? [];
                        $address = $payload['address'] ?? [];
                        $parts = array_filter([
                            $address['address1'] ?? null,
                            $address['city'] ?? null,
                            $address['country'] ?? null,
                        ]);
                        return implode(', ', $parts) ?: '—';
                    })
                    ->wrap()
                    ->color('gray'),
                Tables\Columns\IconColumn::make('fulfills_online')
                    ->label(Ui::t('Fulfills Online'))
                    ->visibleFrom('md')
                    ->state(fn (Location $record) => $record->payload['fulfillsOnlineOrders'] ?? false)
                    ->boolean()
                    ->trueIcon('heroicon-o-truck')
                    ->falseIcon('heroicon-o-minus')
                    ->trueColor('success')
                    ->falseColor('gray'),
                Tables\Columns\TextColumn::make('shopify_id')
                    ->label(Ui::t('Shopify ID'))
                    ->visibleFrom('md')
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->fontFamily('mono')
                    ->size('sm')
                    ->color('gray'),
                Tables\Columns\TextColumn::make('updated_at')
                    ->label(Ui::t('Last Synced'))
                    ->visibleFrom('md')
                    ->since()
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label(Ui::t('Active Status'))
                    ->placeholder(Ui::t('All Locations'))
                    ->trueLabel(Ui::t('Active Only'))
                    ->falseLabel(Ui::t('Inactive Only')),
            ])
            ->headerActions([
                Action::make('sync_locations')
                    ->label(Ui::t('Sync Locations'))
                    ->icon('heroicon-o-arrow-path')
                    ->color('info')
                    ->requiresConfirmation()
                    ->modalHeading(Ui::t('Sync Locations'))
                    ->modalDescription(Ui::t('This will sync all locations from Shopify. Continue?'))
                    ->modalSubmitActionLabel(Ui::t('Sync'))
                    ->action(function () {
                        try {
                            $store = $this->getOwnerRecord();
                            $service = new VariantService(new GraphQLClient());
                            $count = $service->syncLocations($store);

                            Notification::make()
                                ->title(Ui::t('Locations Synced'))
                                ->body(Ui::t('Successfully synced :count location(s) from Shopify.', ['count' => $count]))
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
                ViewAction::make()
                    ->modalHeading(fn (Location $record) => $record->name),
            ])
            ->emptyStateHeading(Ui::t('No Locations'))
            ->emptyStateDescription(Ui::t('Click "Sync Locations" to fetch locations from Shopify.'))
            ->emptyStateIcon('heroicon-o-map-pin')
            ->defaultSort('name', 'asc');
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make(Ui::t('Location Details'))
                    ->icon('heroicon-o-map-pin')
                    ->schema([
                        TextEntry::make('name')
                            ->label(Ui::t('Name'))
                            ->weight('bold'),
                        TextEntry::make('shopify_id')
                            ->label(Ui::t('Shopify ID'))
                            ->fontFamily('mono')
                            ->copyable(),
                        TextEntry::make('is_active')
                            ->label(Ui::t('Status'))
                            ->badge()
                            ->formatStateUsing(fn ($state) => $state ? Ui::t('Active') : Ui::t('Inactive'))
                            ->color(fn ($state) => $state ? 'success' : 'danger'),
                    ])
                    ->columns(3),
                Section::make(Ui::t('Address'))
                    ->icon('heroicon-o-map')
                    ->schema([
                        TextEntry::make('address1')
                            ->label(Ui::t('Address Line 1'))
                            ->state(fn (Location $record) => $record->payload['address']['address1'] ?? '—'),
                        TextEntry::make('address2')
                            ->label(Ui::t('Address Line 2'))
                            ->state(fn (Location $record) => $record->payload['address']['address2'] ?? '—'),
                        TextEntry::make('city')
                            ->label(Ui::t('City'))
                            ->state(fn (Location $record) => $record->payload['address']['city'] ?? '—'),
                        TextEntry::make('province')
                            ->label(Ui::t('Province/State'))
                            ->state(fn (Location $record) => $record->payload['address']['province'] ?? '—'),
                        TextEntry::make('country')
                            ->label(Ui::t('Country'))
                            ->state(fn (Location $record) => $record->payload['address']['country'] ?? '—'),
                        TextEntry::make('zip')
                            ->label(Ui::t('ZIP/Postal Code'))
                            ->state(fn (Location $record) => $record->payload['address']['zip'] ?? '—'),
                        TextEntry::make('phone')
                            ->label(Ui::t('Phone'))
                            ->state(fn (Location $record) => $record->payload['address']['phone'] ?? '—'),
                    ])
                    ->columns(3),
                Section::make(Ui::t('Capabilities'))
                    ->icon('heroicon-o-cog-6-tooth')
                    ->schema([
                        TextEntry::make('fulfills_online_orders')
                            ->label(Ui::t('Fulfills Online Orders'))
                            ->badge()
                            ->state(fn (Location $record) => $record->payload['fulfillsOnlineOrders'] ?? false)
                            ->formatStateUsing(fn ($state) => $state ? Ui::t('Yes') : Ui::t('No'))
                            ->color(fn ($state) => $state ? 'success' : 'gray'),
                        TextEntry::make('has_active_inventory')
                            ->label(Ui::t('Has Active Inventory'))
                            ->badge()
                            ->state(fn (Location $record) => $record->payload['hasActiveInventory'] ?? false)
                            ->formatStateUsing(fn ($state) => $state ? Ui::t('Yes') : Ui::t('No'))
                            ->color(fn ($state) => $state ? 'success' : 'gray'),
                        TextEntry::make('ships_inventory')
                            ->label(Ui::t('Ships Inventory'))
                            ->badge()
                            ->state(fn (Location $record) => $record->payload['shipsInventory'] ?? false)
                            ->formatStateUsing(fn ($state) => $state ? Ui::t('Yes') : Ui::t('No'))
                            ->color(fn ($state) => $state ? 'success' : 'gray'),
                        TextEntry::make('has_unfulfilled_orders')
                            ->label(Ui::t('Has Unfulfilled Orders'))
                            ->badge()
                            ->state(fn (Location $record) => $record->payload['hasUnfulfilledOrders'] ?? false)
                            ->formatStateUsing(fn ($state) => $state ? Ui::t('Yes') : Ui::t('No'))
                            ->color(fn ($state) => $state ? 'warning' : 'gray'),
                    ])
                    ->columns(4),
            ]);
    }
}
