<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Resources\ProductResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use LaravelShopifySdk\Auth\StoreRepository;
use LaravelShopifySdk\Filament\Resources\ProductResource;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Filament\Widgets\ProductStatsWidget;
use LaravelShopifySdk\Sync\SyncRunner;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(Ui::t('Create Product'))
                ->icon('heroicon-o-plus'),

            Action::make('syncProducts')
                ->label(Ui::t('Sync Products'))
                ->icon('heroicon-o-cube')
                ->color('primary')
                ->action(function () {
                    $repository = app(StoreRepository::class);
                    $runner = app(SyncRunner::class);

                    $stores = $repository->getActiveStores();
                    $totalProducts = 0;

                    foreach ($stores as $store) {
                        $syncRun = $runner->syncProducts($store);
                        $totalProducts += $syncRun->counts['products'] ?? 0;
                    }

                    Notification::make()
                        ->title(Ui::t('Products Synced'))
                        ->body(Ui::t('Synced :count products from Shopify.', ['count' => $totalProducts]))
                        ->success()
                        ->send();
                })
                ->requiresConfirmation()
                ->modalHeading(Ui::t('Sync Products'))
                ->modalDescription(Ui::t('This will sync all products and variants from Shopify.'))
                ->modalSubmitActionLabel(Ui::t('Start Sync')),

            Action::make('syncInventory')
                ->label(Ui::t('Sync Inventory'))
                ->icon('heroicon-o-archive-box')
                ->color('success')
                ->action(function () {
                    $repository = app(StoreRepository::class);
                    $runner = app(SyncRunner::class);

                    $stores = $repository->getActiveStores();
                    $totalLevels = 0;

                    foreach ($stores as $store) {
                        $syncRun = $runner->syncInventory($store);
                        $totalLevels += $syncRun->counts['inventory_levels'] ?? 0;
                    }

                    Notification::make()
                        ->title(Ui::t('Inventory Synced'))
                        ->body(Ui::t('Synced :count inventory levels from Shopify.', ['count' => $totalLevels]))
                        ->success()
                        ->send();
                })
                ->requiresConfirmation()
                ->modalHeading(Ui::t('Sync Inventory'))
                ->modalDescription(Ui::t('This will sync inventory levels for all locations.'))
                ->modalSubmitActionLabel(Ui::t('Start Sync')),

            Action::make('syncAll')
                ->label(Ui::t('Sync All'))
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->action(function () {
                    $repository = app(StoreRepository::class);
                    $runner = app(SyncRunner::class);

                    $stores = $repository->getActiveStores();
                    $totalProducts = 0;
                    $totalLevels = 0;

                    foreach ($stores as $store) {
                        $productRun = $runner->syncProducts($store);
                        $totalProducts += $productRun->counts['products'] ?? 0;

                        $inventoryRun = $runner->syncInventory($store);
                        $totalLevels += $inventoryRun->counts['inventory_levels'] ?? 0;
                    }

                    Notification::make()
                        ->title(Ui::t('Full Sync Complete'))
                        ->body(Ui::t('Synced :products products and :levels inventory levels.', ['products' => $totalProducts, 'levels' => $totalLevels]))
                        ->success()
                        ->send();
                })
                ->requiresConfirmation()
                ->modalHeading(Ui::t('Sync Products & Inventory'))
                ->modalDescription(Ui::t('This will sync all products and inventory from Shopify. This may take several minutes.'))
                ->modalSubmitActionLabel(Ui::t('Start Full Sync')),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            ProductStatsWidget::class,
        ];
    }
}
