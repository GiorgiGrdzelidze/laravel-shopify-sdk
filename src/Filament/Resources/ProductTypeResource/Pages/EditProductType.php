<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Resources\ProductTypeResource\Pages;

use Filament\Actions;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use LaravelShopifySdk\Clients\GraphQLClient;
use LaravelShopifySdk\Filament\Resources\ProductTypeResource;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Models\Core\Product;
use LaravelShopifySdk\Models\Core\ProductType;
use LaravelShopifySdk\Services\ProductTypeService;

class EditProductType extends EditRecord
{
    protected static string $resource = ProductTypeResource::class;

    protected ?string $originalName = null;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->originalName = $data['name'] ?? null;
        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('assign_to_products')
                ->label(Ui::t('Assign to Products'))
                ->icon('heroicon-o-plus-circle')
                ->color('info')
                ->form([
                    Select::make('product_ids')
                        ->label(Ui::t('Select Products'))
                        ->options(fn () => Product::where('store_id', $this->record->store_id)
                            ->whereNotNull('shopify_id')
                            ->where('shopify_id', 'not like', 'local_%')
                            ->pluck('title', 'id'))
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->required()
                        ->helperText(Ui::t('Select products to set this type on')),
                ])
                ->action(function (array $data) {
                    try {
                        $service = new ProductTypeService(new GraphQLClient());
                        $products = Product::whereIn('id', $data['product_ids'])->get();
                        $count = 0;

                        foreach ($products as $product) {
                            $service->setProductType($product, $this->record->name);
                            $count++;
                        }

                        // Update products count
                        $this->record->updateProductsCount();

                        Notification::make()
                            ->title(Ui::t('Type Assigned'))
                            ->body(Ui::t('Set type on :count product(s) on Shopify.', ['count' => $count]))
                            ->success()
                            ->send();
                    } catch (\Exception $e) {
                        Notification::make()
                            ->title(Ui::t('Assignment Failed'))
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            Actions\Action::make('push_to_shopify')
                ->label(Ui::t('Rename on Shopify'))
                ->icon('heroicon-o-arrow-up-tray')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading(Ui::t('Rename Type on Shopify'))
                ->modalDescription(Ui::t('This will rename this type on all products that have it. Use this after changing the type name.'))
                ->action(function () {
                    try {
                        $service = new ProductTypeService(new GraphQLClient());
                        $count = $service->pushToShopify($this->record, $this->originalName);

                        Notification::make()
                            ->title(Ui::t('Type Renamed'))
                            ->body(Ui::t('Updated :count product(s) on Shopify.', ['count' => $count]))
                            ->success()
                            ->send();
                    } catch (\Exception $e) {
                        Notification::make()
                            ->title(Ui::t('Rename Failed'))
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            Actions\DeleteAction::make()
                ->requiresConfirmation(),
        ];
    }

    protected function afterSave(): void
    {
        // Update the original name after save for subsequent pushes
        $this->originalName = $this->record->name;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
