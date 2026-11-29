<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Sync\Concerns;

use LaravelShopifySdk\Models\Core\Store;

/**
 * Keeps a store's currency the one Shopify names for the shop. The sync
 * queries ask for `shop { currencyCode }` beside their own data, so no
 * request is made for it.
 */
trait ReadsShopCurrency
{
    /**
     * @param  array<string, mixed>  $response
     */
    protected function noteShopCurrency(Store $store, array $response): void
    {
        $code = $response['data']['shop']['currencyCode'] ?? null;

        if (! is_string($code) || preg_match('/^[A-Z]{3}$/', $code) !== 1 || $store->currency === $code) {
            return;
        }

        // the store may be a stand-in built from the config: only the currency is written, to the shop's own row
        Store::query()
            ->where('shop_domain', $store->shop_domain)
            ->where(fn ($query) => $query->whereNull('currency')->orWhere('currency', '!=', $code))
            ->update(['currency' => $code]);

        $store->setAttribute('currency', $code);
        $store->syncOriginalAttribute('currency');
    }
}
