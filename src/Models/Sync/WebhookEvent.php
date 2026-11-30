<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Models\Sync;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LaravelShopifySdk\Models\Core\Store;

/**
 * Shopify Webhook Event Model
 *
 * Stores received webhook events for audit and processing.
 *
 * @package LaravelShopifySdk\Models
 *
 * @property int $id
 * @property int $store_id
 * @property string $shop_domain
 * @property string $topic
 * @property string|null $webhook_id
 * @property array $payload
 * @property string $status
 * @property string|null $error
 * @property string|null $claim_token
 * @property \Illuminate\Support\Carbon|null $received_at
 * @property \Illuminate\Support\Carbon|null $processed_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class WebhookEvent extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_PROCESSED = 'processed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'store_id',
        'shop_domain',
        'topic',
        'webhook_id',
        'payload',
        'status',
        'error',
        'received_at',
        'processed_at',
    ];

    /** The attempt this instance holds, as written to `claim_token`. */
    protected ?string $heldClaim = null;

    protected $casts = [
        'payload' => 'array',
        'received_at' => 'datetime',
        'processed_at' => 'datetime',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->table = config('shopify.tables.webhook_events', 'shopify_webhook_events');
    }

    /**
     * Minutes after which an attempt that has not finished counts as lost.
     */
    public static function staleAfterMinutes(): int
    {
        return max(1, (int) config('shopify.webhooks.stale_after_minutes', 5));
    }

    /**
     * Hours for which the retry command still runs an event; older ones are history.
     */
    public static function retryWithinHours(): int
    {
        return max(1, (int) config('shopify.webhooks.retry_within_hours', 48));
    }

    /**
     * Failed, or left unfinished by an attempt that is lost.
     */
    public function needsProcessingAgain(): bool
    {
        if ($this->status === self::STATUS_FAILED) {
            return true;
        }

        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_PROCESSING], true)
            && $this->updated_at !== null
            && $this->updated_at->lt(now()->subMinutes(self::staleAfterMinutes()));
    }

    /**
     * Events to run again: failed ones and those a lost attempt left
     * unfinished, received within the given hours (any age when null).
     */
    public function scopeNeedingProcessingAgain(Builder $query, ?int $withinHours = null): Builder
    {
        $query->where(function (Builder $query): void {
            $query->where('status', self::STATUS_FAILED)
                ->orWhere(function (Builder $query): void {
                    $query->whereIn('status', [self::STATUS_PENDING, self::STATUS_PROCESSING])
                        ->where('updated_at', '<', now()->subMinutes(self::staleAfterMinutes()));
                });
        });

        if ($withinHours !== null) {
            $query->where('created_at', '>=', now()->subHours($withinHours));
        }

        return $query;
    }

    /**
     * Take the event for processing. One attempt at a time gets it: false
     * means it is processed already or another attempt holds it.
     */
    public function claim(): bool
    {
        $token = (string) Str::uuid();

        $claimed = $this->newQuery()
            ->whereKey($this->getKey())
            ->where(function (Builder $query): void {
                $query->whereIn('status', [self::STATUS_PENDING, self::STATUS_FAILED])
                    ->orWhere(fn (Builder $query) => $this->whereLost($query, [self::STATUS_PROCESSING]));
            })
            ->update(['status' => self::STATUS_PROCESSING, 'claim_token' => $token, 'updated_at' => now()]) === 1;

        $this->heldClaim = $claimed ? $token : null;
        $this->refresh();

        return $claimed;
    }

    /**
     * Put a failed or lost event back in line for another attempt. False
     * when it is processed, waiting its turn or held by a live attempt.
     */
    public function release(): bool
    {
        $released = $this->newQuery()
            ->whereKey($this->getKey())
            ->where(function (Builder $query): void {
                $query->where('status', self::STATUS_FAILED)
                    ->orWhere(fn (Builder $query) => $this->whereLost($query, [self::STATUS_PENDING, self::STATUS_PROCESSING]));
            })
            ->update(['status' => self::STATUS_PENDING, 'claim_token' => null, 'error' => null, 'updated_at' => now()]) === 1;

        $this->heldClaim = null;
        $this->refresh();

        return $released;
    }

    /**
     * Close the attempt this instance holds. An attempt that lost the event
     * to another one changes nothing.
     */
    public function markProcessed(): bool
    {
        $done = $this->heldClaim !== null && $this->newQuery()
            ->whereKey($this->getKey())
            ->where('claim_token', $this->heldClaim)
            ->update(['status' => self::STATUS_PROCESSED, 'claim_token' => null, 'error' => null, 'processed_at' => now(), 'updated_at' => now()]) === 1;

        $this->heldClaim = null;
        $this->refresh();

        return $done;
    }

    /**
     * Fail the attempt this instance holds. Without a held attempt (a job
     * the queue gave up on, in another process) only an event nobody is
     * working on is failed; one a live attempt holds is left to it.
     */
    public function markFailed(?string $error): bool
    {
        $query = $this->newQuery()->whereKey($this->getKey());

        if ($this->heldClaim !== null) {
            $query->where('claim_token', $this->heldClaim);
        } else {
            $query->where(function (Builder $query): void {
                $query->where('status', self::STATUS_PENDING)
                    ->orWhere(fn (Builder $query) => $this->whereLost($query, [self::STATUS_PROCESSING]));
            });
        }

        $failed = $query->update(['status' => self::STATUS_FAILED, 'claim_token' => null, 'error' => $error, 'updated_at' => now()]) === 1;

        $this->heldClaim = null;
        $this->refresh();

        return $failed;
    }

    /**
     * @param  array<int, string>  $statuses
     */
    protected function whereLost(Builder $query, array $statuses): Builder
    {
        return $query->whereIn('status', $statuses)
            ->where('updated_at', '<', now()->subMinutes(self::staleAfterMinutes()));
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }
}
