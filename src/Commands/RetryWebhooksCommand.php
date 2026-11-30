<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Commands;

use LaravelShopifySdk\Jobs\ProcessWebhookJob;
use LaravelShopifySdk\Models\Sync\WebhookEvent;
use Illuminate\Console\Command;

class RetryWebhooksCommand extends Command
{
    protected $signature = 'shopify:webhooks:retry
                            {--store= : Only retry for this shop domain}
                            {--topic= : Only retry this webhook topic}
                            {--limit=50 : Max events to retry}
                            {--hours= : Only events received within this many hours (default: shopify.webhooks.retry_within_hours)}
                            {--all : Events of any age}
                            {--dry-run : Show what would be retried without dispatching}';

    protected $description = 'Retry webhook events that failed or never finished';

    public function handle(): int
    {
        $hours = $this->option('all')
            ? null
            : max(1, (int) ($this->option('hours') ?? WebhookEvent::retryWithinHours()));

        $events = $this->filtered($hours)
            ->orderBy('updated_at')
            ->orderBy('id')
            ->limit((int) $this->option('limit'))
            ->get();

        $older = $hours === null ? 0 : $this->filtered(null)->count() - $this->filtered($hours)->count();

        if ($events->isEmpty()) {
            $this->info('No failed webhook events found.');
            $this->mentionOlder($older, $hours);

            return self::SUCCESS;
        }

        $this->info("Found {$events->count()} failed event(s) to retry.");
        $this->mentionOlder($older, $hours);

        if ($this->option('dry-run')) {
            $this->warn('DRY RUN — no events will be dispatched.');
            $this->table(
                ['ID', 'Topic', 'Shop', 'Status', 'Last attempt'],
                $events->map(fn ($e) => [$e->id, $e->topic, $e->shop_domain, $e->status, $e->updated_at])->toArray()
            );
            return self::SUCCESS;
        }

        $queued = (bool) config('shopify.webhooks.process_async', true);
        $retried = 0;
        $failed = 0;

        foreach ($events as $event) {
            // Finished by another attempt since it was listed.
            if (! $event->release()) {
                continue;
            }

            $retried++;
            $this->line("  Retrying #{$event->id} [{$event->topic}] for {$event->shop_domain}");

            if ($queued) {
                ProcessWebhookJob::dispatch($event)
                    ->onQueue(config('shopify.webhooks.queue', 'default'));

                continue;
            }

            // Webhooks handled inside the request have no worker to wait for.
            try {
                ProcessWebhookJob::dispatchSync($event);
            } catch (\Throwable $e) {
                $failed++;
                $this->error("    ✗ #{$event->id}: {$e->getMessage()}");
            }
        }

        if ($queued) {
            $this->info("Dispatched {$retried} event(s) for reprocessing.");
        } else {
            $this->info('Processed '.($retried - $failed)." event(s), {$failed} failed again.");
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<WebhookEvent>
     */
    protected function filtered(?int $hours)
    {
        $query = WebhookEvent::query()->needingProcessingAgain($hours);

        if ($store = $this->option('store')) {
            $query->where('shop_domain', $store);
        }

        if ($topic = $this->option('topic')) {
            $query->where('topic', $topic);
        }

        return $query;
    }

    protected function mentionOlder(int $older, ?int $hours): void
    {
        if ($older > 0) {
            $this->line("{$older} older event(s) left alone (received more than {$hours} hours ago); --all or --hours= includes them.");
        }
    }
}
