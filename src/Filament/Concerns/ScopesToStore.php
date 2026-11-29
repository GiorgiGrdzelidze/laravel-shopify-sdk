<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Concerns;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use LaravelShopifySdk\Models\Core\Store;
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
}
