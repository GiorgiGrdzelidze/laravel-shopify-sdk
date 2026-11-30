<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Support;

use Illuminate\Support\Str;
use LaravelShopifySdk\Auth\StoreRepository;
use LaravelShopifySdk\Models\Core\Store;

/**
 * The stores a page shows one at a time: money and counts of two shops are
 * never added together.
 */
final class StoreChoice
{
    /**
     * The active stores by id, each under a short name.
     *
     * @return array<int, string>
     */
    public static function labels(): array
    {
        return Store::query()
            ->where('status', Store::STATUS_ACTIVE)
            ->orderBy('id')
            ->get(['id', 'shop_domain', 'custom_domain'])
            ->mapWithKeys(fn (Store $store): array => [
                (int) $store->id => filled($store->custom_domain)
                    ? (string) $store->custom_domain
                    : Str::before((string) $store->shop_domain, '.myshopify.com'),
            ])
            ->all();
    }

    /**
     * The asked store when it can be shown, otherwise the configured single
     * store, otherwise the first one. With no store to show the id is one no
     * row has.
     */
    public static function known(?int $asked): int
    {
        $ids = array_keys(self::labels());

        if ($asked !== null && in_array($asked, $ids, true)) {
            return $asked;
        }

        $configured = Store::query()
            ->where('status', Store::STATUS_ACTIVE)
            ->whereRaw('lower(shop_domain) = ?', [StoreRepository::normalizeDomain((string) config('shopify.single_store.shop_domain'))])
            ->value('id');

        return (int) ($configured ?? $ids[0] ?? 0);
    }
}
