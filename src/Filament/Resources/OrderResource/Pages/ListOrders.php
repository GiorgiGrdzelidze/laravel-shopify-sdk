<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Resources\OrderResource\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Livewire as WidgetComponent;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;
use LaravelShopifySdk\Filament\Support\StoreChoice;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Auth\StoreRepository;
use LaravelShopifySdk\Filament\Resources\OrderResource;
use LaravelShopifySdk\Filament\Widgets\OrderStatsWidget;
use LaravelShopifySdk\Sync\SyncRunner;
use Illuminate\Support\Str;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    /** @var list<string>|null */
    private ?array $storeTabs = null;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncOrders')
                ->label(Ui::t('Sync Orders'))
                ->icon('heroicon-o-arrow-path')
                ->color('primary')
                ->action(function () {
                    $repository = app(StoreRepository::class);
                    $runner = app(SyncRunner::class);

                    $stores = $repository->getActiveStores();
                    $totalOrders = 0;

                    foreach ($stores as $store) {
                        $syncRun = $runner->syncOrders($store);
                        $totalOrders += $syncRun->counts['orders'] ?? 0;
                    }

                    Notification::make()
                        ->title(Ui::t('Orders Synced'))
                        ->body(Ui::t('Synced :count orders from Shopify.', ['count' => $totalOrders]))
                        ->success()
                        ->send();
                })
                ->requiresConfirmation()
                ->modalHeading(Ui::t('Sync Orders'))
                ->modalDescription(Ui::t('This will sync all orders from Shopify. This may take a few minutes.'))
                ->modalSubmitActionLabel(Ui::t('Start Sync')),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [OrderStatsWidget::class];
    }

    /**
     * With store tabs the cards stand under the tabs that choose their store.
     */
    public function content(Schema $schema): Schema
    {
        if (! $this->hasStoreTabs()) {
            return parent::content($schema);
        }

        return $schema->components([
            $this->getTabsContentComponent(),
            Grid::make($this->getHeaderWidgetsColumns())
                ->schema(fn (): array => $this->getWidgetsSchemaComponents($this->getHeaderWidgets())),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    public function headerWidgets(Schema $schema): Schema
    {
        return $this->hasStoreTabs() ? $schema->components([])->hidden() : parent::headerWidgets($schema);
    }

    /**
     * With more than one store the list shows one store at a time: each
     * shop numbers its orders itself and may sell in its own currency.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $stores = StoreChoice::labels();

        if (count($stores) < 2) {
            return [];
        }

        $tabs = [];
        foreach ($stores as $id => $label) {
            $tabs['store-' . $id] = Tab::make($label)->modifyQueryUsing(fn (Builder $query): Builder => $query->where('store_id', $id));
        }

        return $tabs;
    }

    public function getDefaultActiveTab(): string | int | null
    {
        $own = 'store-' . StoreChoice::known(null);

        return array_key_exists($own, $this->getCachedTabs()) ? $own : parent::getDefaultActiveTab();
    }

    /**
     * The store on screen; null while there is only one, or under a tab that is not a store's.
     */
    public function shownStoreId(): ?int
    {
        if (! $this->hasStoreTabs()) {
            return null;
        }

        $tabs = $this->getCachedTabs();
        $stores = $this->storeTabKeys();
        // a tab the page does not offer shows the default store, never every store at once
        if (! array_key_exists((string) $this->activeTab, $tabs)) {
            $this->activeTab = (string) $this->getDefaultActiveTab();
        }

        return in_array((string) $this->activeTab, $stores, true) ? (int) Str::after((string) $this->activeTab, 'store-') : null;
    }

    /**
     * @return list<string>
     */
    private function storeTabKeys(): array
    {
        return $this->storeTabs ??= array_map(fn (int $id): string => 'store-' . $id, array_keys(StoreChoice::labels()));
    }

    private function hasStoreTabs(): bool
    {
        return array_intersect(array_keys($this->getCachedTabs()), $this->storeTabKeys()) !== [];
    }

    protected function modifyQueryWithActiveTab(Builder $query, bool $isResolvingRecord = false): Builder
    {
        $this->shownStoreId();

        return parent::modifyQueryWithActiveTab($query, $isResolvingRecord);
    }

    /**
     * @return array{storeId: int|null}
     */
    public function getWidgetData(): array
    {
        return ['storeId' => $this->shownStoreId()];
    }

    /**
     * The widgets are keyed by the store, so another tab mounts them again
     * with that store's numbers.
     */
    public function getWidgetsSchemaComponents(array $widgets, array $data = []): array
    {
        $store = $this->shownStoreId() ?? 'all';

        return array_map(
            fn ($component) => $component instanceof WidgetComponent ? $component->key($component->getKey(isAbsolute: false) . '-store-' . $store) : $component,
            parent::getWidgetsSchemaComponents($widgets, $data),
        );
    }
}
