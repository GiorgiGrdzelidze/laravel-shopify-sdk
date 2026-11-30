<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Commands;

use Illuminate\Console\Command;
use LaravelShopifySdk\Auth\StoreRepository;
use LaravelShopifySdk\Sync\MetafieldSyncer;

class SyncMetafieldsCommand extends Command
{
    protected $signature = 'shopify:sync:metafields
                            {--store= : Specific store domain to sync}
                            {--dry-run : Preview without syncing}';

    protected $description = 'Sync metafields from Shopify';

    public function handle(StoreRepository $repository, MetafieldSyncer $syncer): int
    {
        $stores = ($domain = $this->option('store'))
            ? collect([$repository->findByDomain($domain)])->filter()
            : $repository->getActiveStores();

        if ($stores->isEmpty()) {
            $this->error('No active stores found.');
            return self::FAILURE;
        }

        $failed = false;

        foreach ($stores as $store) {
            $this->info("Syncing metafields for {$store->shop_domain}...");

            if ($this->option('dry-run')) {
                $this->warn('Dry run - no changes will be made.');
                continue;
            }

            $syncRun = $syncer->sync($store);

            if (empty($syncRun->errors)) {
                $counts = $syncRun->counts ?? [];
                $this->info("✓ Synced {$counts['total']} metafields ({$counts['created']} created, {$counts['updated']} updated)");
            } else {
                $failed = true;
                $this->error("✗ Failed: " . implode(', ', $syncRun->errors));
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
