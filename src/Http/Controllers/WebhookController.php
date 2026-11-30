<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Http\Controllers;

use LaravelShopifySdk\Auth\StoreRepository;
use LaravelShopifySdk\Exceptions\WebhookException;
use LaravelShopifySdk\Jobs\ProcessWebhookJob;
use LaravelShopifySdk\Models\Sync\WebhookEvent;
use LaravelShopifySdk\Webhooks\WebhookVerifier;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;

/**
 * Webhook Controller
 *
 * Handles incoming Shopify webhooks with HMAC verification.
 * Stores events and dispatches async processing jobs.
 *
 * @package LaravelShopifySdk\Http\Controllers
 */
class WebhookController extends Controller
{
    public function __construct(
        protected WebhookVerifier $verifier,
        protected StoreRepository $storeRepository
    ) {}

    /**
     * Handle incoming webhook.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function handle(Request $request)
    {
        try {
            if (!$this->verifier->verifyRequest($request)) {
                Log::warning('Webhook verification failed', [
                    'shop_domain' => $request->header('X-Shopify-Shop-Domain'),
                    'topic' => $request->header('X-Shopify-Topic'),
                ]);

                return response()->json(['error' => 'Invalid signature'], 401);
            }

            $shopDomain = $request->header('X-Shopify-Shop-Domain');
            $topic = $request->header('X-Shopify-Topic');
            $webhookId = $request->header('X-Shopify-Webhook-Id');
            $payload = $request->all();

            if (! is_string($shopDomain) || $shopDomain === '' || ! is_string($topic) || $topic === '') {
                return response()->json(['error' => 'Missing shop domain or topic'], 400);
            }

            $store = $this->storeRepository->findByDomain($shopDomain);

            if (!$store) {
                Log::warning('Webhook received for unknown store', [
                    'shop_domain' => $shopDomain,
                    'topic' => $topic,
                ]);

                return response()->json(['error' => 'Store not found'], 404);
            }

            $event = $this->storeWebhookEvent($store->id, $shopDomain, $topic, $webhookId, $payload);

            // A delivery Shopify repeats is answered and not processed again,
            // unless the first attempt failed or never finished.
            if (! $event->wasRecentlyCreated) {
                if (! $event->needsProcessingAgain() || ! $event->release()) {
                    return response()->json(['success' => true], 200);
                }
            }

            if (config('shopify.webhooks.process_async', true)) {
                ProcessWebhookJob::dispatch($event)
                    ->onQueue(config('shopify.webhooks.queue', 'default'));
            } else {
                ProcessWebhookJob::dispatchSync($event);
            }

            return response()->json(['success' => true], 200);

        } catch (WebhookException $e) {
            Log::error('Webhook handling failed', [
                'error' => $e->getMessage(),
                'shop_domain' => $request->header('X-Shopify-Shop-Domain'),
            ]);

            return response()->json(['error' => 'Webhook processing failed'], 500);
        }
    }

    /**
     * Store webhook event.
     *
     * @param int $storeId
     * @param string $shopDomain
     * @param string $topic
     * @param string|null $webhookId
     * @param array<string, mixed> $payload
     * @return WebhookEvent
     */
    protected function storeWebhookEvent(
        int $storeId,
        string $shopDomain,
        string $topic,
        ?string $webhookId,
        array $payload
    ): WebhookEvent {
        $values = [
            'shop_domain' => $shopDomain,
            'payload' => $payload,
            'status' => 'pending',
            'received_at' => now(),
        ];

        $webhookId = $webhookId === '' ? null : $webhookId;

        $key = [
            'store_id' => $storeId,
            'topic' => $topic,
            'webhook_id' => $webhookId,
        ];

        // Without an id two deliveries cannot be told apart: each is its own event.
        if ($webhookId === null) {
            return WebhookEvent::create($key + $values);
        }

        return WebhookEvent::firstOrCreate($key, $values);
    }
}
