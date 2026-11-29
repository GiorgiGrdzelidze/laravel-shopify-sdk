<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Concerns;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Cache;
use LaravelShopifySdk\Helpers\CurrencyHelper;
use LaravelShopifySdk\Models\Core\Store;
use LaravelShopifySdk\Models\Orders\Order;
use Livewire\Attributes\Locked;

/**
 * Narrows a widget to one store. Without a store the widget covers every store.
 */
trait ScopesToStore
{
    #[Locked]
    public ?int $storeId = null;

    /**
     * @template TQuery of EloquentBuilder|QueryBuilder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    protected function forStore(EloquentBuilder|QueryBuilder $query, string $column = 'store_id'): EloquentBuilder|QueryBuilder
    {
        return $this->storeId === null ? $query : $query->where($column, $this->storeId);
    }

    protected function storeCacheKey(string $key): string
    {
        return $key . ':' . ($this->storeId ?? 'all');
    }

    protected function storeCurrency(): string
    {
        $store = $this->storeId === null
            ? Store::where('status', Store::STATUS_ACTIVE)->first()
            : Store::find($this->storeId);

        return $store?->currency ?? 'USD';
    }

    /**
     * The currency the counted orders were placed in; the store's own when no order names one, and
     * none when they name several.
     */
    protected function ordersCurrency(): ?string
    {
        $code = Cache::remember($this->storeCacheKey('shopify_orders_currency'), 60, function (): string {
            $placedIn = $this->forStore(Order::query())->whereNotNull('currency')->distinct()->limit(2)->pluck('currency');

            return match ($placedIn->count()) {
                0 => $this->storeCurrency(),
                1 => (string) $placedIn->first(),
                default => '',
            };
        });

        return $code === '' ? null : $code;
    }

    /**
     * Money of the counted orders: without a sign when they are of several currencies.
     */
    protected function money(float|int|string|null $amount): string
    {
        $currency = $this->ordersCurrency();

        return $currency === null ? number_format((float) $amount, 2) : CurrencyHelper::format($amount ?? 0, $currency);
    }
}
