<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Resources\MetafieldResource\Pages;

use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use LaravelShopifySdk\Filament\Resources\MetafieldResource;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Models\Core\Store;
use LaravelShopifySdk\Sync\MetafieldSyncer;

class ListMetafields extends ListRecords
{
    protected static string $resource = MetafieldResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),

            Actions\Action::make('sync_metafields')
                ->label(Ui::t('Sync Metafields'))
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading(Ui::t('Sync Metafields'))
                ->modalDescription(Ui::t('This will sync all product metafields from Shopify. Continue?'))
                ->action(function () {
                    $syncer = app(MetafieldSyncer::class);
                    $stores = Store::where('status', 'active')->get();

                    $total = 0;
                    foreach ($stores as $store) {
                        $syncRun = $syncer->sync($store);
                        $total += $syncRun->counts['total'] ?? 0;
                    }

                    Notification::make()
                        ->title(Ui::t('Metafields Synced'))
                        ->body(Ui::t('Synced :count metafields from Shopify.', ['count' => $total]))
                        ->success()
                        ->send();

                    $this->redirect(static::getResource()::getUrl('index'));
                }),
        ];
    }
}
