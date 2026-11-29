<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Resources\FulfillmentResource\Pages;

use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use LaravelShopifySdk\Filament\Resources\FulfillmentResource;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Models\Core\Store;
use LaravelShopifySdk\Sync\FulfillmentSyncer;

class ListFulfillments extends ListRecords
{
    protected static string $resource = FulfillmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('sync_fulfillments')
                ->label(Ui::t('Sync Fulfillments'))
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading(Ui::t('Sync Fulfillments'))
                ->modalDescription(Ui::t('This will sync all fulfillments from Shopify. Continue?'))
                ->action(function () {
                    $syncer = app(FulfillmentSyncer::class);
                    $stores = Store::where('status', 'active')->get();

                    $total = 0;
                    foreach ($stores as $store) {
                        $syncRun = $syncer->sync($store);
                        $total += $syncRun->counts['total'] ?? 0;
                    }

                    Notification::make()
                        ->title(Ui::t('Fulfillments Synced'))
                        ->body(Ui::t('Synced :count fulfillments from Shopify.', ['count' => $total]))
                        ->success()
                        ->send();

                    $this->redirect(static::getResource()::getUrl('index'));
                }),
        ];
    }
}
