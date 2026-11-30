<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Auth;

use Illuminate\Support\Collection;
use InvalidArgumentException;
use LaravelShopifySdk\Models\Core\Store;

/**
 * Store Repository
 *
 * Manages store data access and provides single-store mode fallback.
 * Handles encrypted token storage and multi-store/single-store mode switching.
 *
 * @package LaravelShopifySdk\Auth
 */
class StoreRepository
{
    /**
     * Find store by shop domain.
     *
     * @param string $shopDomain
     * @return Store|null
     */
    public function findByDomain(string $shopDomain): ?Store
    {
        if ($this->isSingleStoreMode()) {
            return $this->isSingleStoreDomain($shopDomain) ? $this->getSingleStoreInstance() : null;
        }

        return Store::where('shop_domain', $shopDomain)->first();
    }

    /**
     * Create or update store.
     *
     * @param string $shopDomain
     * @param string $accessToken
     * @param string|null $scopes
     * @return Store
     */
    public function createOrUpdate(string $shopDomain, string $accessToken, ?string $scopes = null): Store
    {
        $single = $this->isSingleStoreMode();

        if ($single && ! $this->isSingleStoreDomain($shopDomain)) {
            throw new InvalidArgumentException(
                "Single-store mode keeps one store, the one named in shopify.single_store.shop_domain: [{$shopDomain}] cannot be added."
            );
        }

        if ($single) {
            $shopDomain = self::normalizeDomain($shopDomain);
        }

        $store = Store::updateOrCreate(
            ['shop_domain' => $single ? (self::findRow($shopDomain)?->shop_domain ?? $shopDomain) : $shopDomain],
            [
                'access_token' => $accessToken,
                'scopes' => $scopes,
                'status' => 'active',
                'installed_at' => now(),
                'uninstalled_at' => null,
            ]
        );

        return $single ? ($this->getSingleStoreInstance() ?? $store) : $store;
    }

    /**
     * Whether a shop may be installed: any in multi-store mode, the
     * configured one alone in single-store mode.
     */
    public function accepts(string $shopDomain): bool
    {
        return ! $this->isSingleStoreMode() || $this->isSingleStoreDomain($shopDomain);
    }

    /**
     * Get all active stores.
     *
     * @return Collection<int, Store>
     */
    public function getActiveStores(): Collection
    {
        if ($this->isSingleStoreMode()) {
            $store = $this->getSingleStoreInstance();

            return $store && $store->status === Store::STATUS_ACTIVE ? collect([$store]) : collect();
        }

        return Store::where('status', 'active')->get();
    }

    /**
     * Mark store as uninstalled.
     *
     * @param string $shopDomain
     * @return void
     */
    public function markAsUninstalled(string $shopDomain): void
    {
        if ($this->isSingleStoreMode()) {
            return;
        }

        $store = $this->findByDomain($shopDomain);
        if ($store) {
            $store->markAsInactive();
        }
    }

    /**
     * Check if running in single-store mode.
     *
     * @return bool
     */
    protected function isSingleStoreMode(): bool
    {
        return config('shopify.single_store.enabled', false);
    }

    /**
     * Whether a domain is the single store's own, however it is written.
     */
    protected function isSingleStoreDomain(string $shopDomain): bool
    {
        return self::normalizeDomain($shopDomain) === self::normalizeDomain((string) config('shopify.single_store.shop_domain'));
    }

    /**
     * A shop domain as the package stores it: lower case, no scheme, no slash.
     */
    public static function normalizeDomain(string $shopDomain): string
    {
        return rtrim((string) preg_replace('/^https?:\/\//', '', strtolower(trim($shopDomain))), '/');
    }

    /**
     * The row of a normalized domain, however an older version wrote it.
     */
    public static function findRow(string $domain): ?Store
    {
        return Store::whereRaw('lower(shop_domain) = ?', [$domain])->orderBy('id')->first();
    }

    /**
     * The single store: its own row, found by the domain and made on first
     * use, carrying the token of the config. What a sync or a webhook writes
     * for it goes to that row and to no other.
     */
    protected function getSingleStoreInstance(): ?Store
    {
        $configDomain = config('shopify.single_store.shop_domain');
        $accessToken = config('shopify.single_store.access_token');

        if (! $configDomain) {
            return null;
        }

        $domain = self::normalizeDomain((string) $configDomain);
        $store = self::findRow($domain);

        // Without a token in the config the row's own is used, the one
        // `shopify:setup --oauth` or an OAuth install wrote.
        if (! $accessToken) {
            return $store;
        }

        $store ??= Store::createOrFirst(['shop_domain' => $domain], [
            'access_token' => $accessToken,
            'mode' => Store::MODE_TOKEN,
            'status' => Store::STATUS_ACTIVE,
            'installed_at' => now(),
        ]);

        // The config's token is the one used; the row's stays as it is.
        $store->setAttribute('access_token', $accessToken);
        $store->syncOriginalAttribute('access_token');
        $store->setAttribute('status', Store::STATUS_ACTIVE);
        $store->syncOriginalAttribute('status');

        return $store;
    }
}
