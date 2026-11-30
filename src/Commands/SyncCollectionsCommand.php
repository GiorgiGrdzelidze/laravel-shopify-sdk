<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Commands;

use Illuminate\Console\Command;
use LaravelShopifySdk\Auth\StoreRepository;
use LaravelShopifySdk\Sync\CollectionSyncer;

class SyncCollectionsCommand extends Command
{
    protected $signature = 'shopify:sync:collections
                            {--store= : Specific store domain to sync}
                            {--dry-run : Preview without syncing}';

    protected $description = 'Sync collections from Shopify';

    public function handle(StoreRepository $repository, CollectionSyncer $syncer): int
    {
        $storeDomain = $this->option('store');
        $dryRun = $this->option('dry-run');

        if ($dryRun) {
            $this->info('🔍 Dry run mode - no changes will be made');
        }

        $stores = $storeDomain
            ? collect([$repository->findByDomain($storeDomain)])->filter()
            : $repository->getActiveStores();

        if ($stores->isEmpty()) {
            $this->error('No stores found to sync.');
            return self::FAILURE;
        }

        $failed = false;

        foreach ($stores as $store) {
            $this->info("📦 Syncing collections for {$store->shop_domain}...");

            if ($dryRun) {
                $this->line('  Would sync all collections');
                continue;
            }

            $syncRun = $syncer->sync($store);

            if (empty($syncRun->errors)) {
                $counts = $syncRun->counts ?? [];
                $this->info("  ✅ Synced {$counts['total']} collections");
                $this->line("     Created: {$counts['created']}, Updated: {$counts['updated']}");
                $this->line("     Duration: {$syncRun->duration_ms}ms");
            } else {
                $failed = true;
                $this->error("  ❌ Sync failed: " . implode(', ', $syncRun->errors ?? []));
            }
        }

        $this->newLine();

        if ($failed) {
            return self::FAILURE;
        }

        $this->info('✅ Collection sync complete!');

        return self::SUCCESS;
    }
}
