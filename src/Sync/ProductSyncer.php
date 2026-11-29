<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Sync;

use LaravelShopifySdk\Clients\ShopifyClient;
use LaravelShopifySdk\Models\Core\Product;
use LaravelShopifySdk\Models\Sync\ShopifyLog;
use LaravelShopifySdk\Models\Core\Store;
use LaravelShopifySdk\Models\Core\Variant;

/**
 * Product Syncer
 *
 * Syncs products and variants from Shopify using GraphQL cursor pagination.
 * Handles incremental updates and full payload storage.
 *
 * @package LaravelShopifySdk\Sync
 */
class ProductSyncer implements EntitySyncerInterface
{
    use \LaravelShopifySdk\Sync\Concerns\ReadsShopCurrency;

    public function __construct(
        protected ShopifyClient $client
    ) {}

    public function sync(Store $store, array $options = []): array
    {
        $since = $options['since'] ?? null;
        $productCount = 0;
        $variantCount = 0;

        $query = $this->buildQuery($since);

        $this->client->graphql($store)->paginate(
            $store,
            $query,
            ['cursor' => null],
            function ($response) use ($store, &$productCount, &$variantCount) {
                $this->noteShopCurrency($store, $response);
                $products = $response['data']['products']['edges'] ?? [];

                foreach ($products as $edge) {
                    $node = $edge['node'];

                    $product = Product::updateOrCreate(
                        [
                            'store_id' => $store->id,
                            'shopify_id' => $node['id'],
                        ],
                        [
                            'title' => $node['title'] ?? null,
                            'handle' => $node['handle'] ?? null,
                            'status' => $node['status'] ?? null,
                            'vendor' => $node['vendor'] ?? null,
                            'product_type' => $node['productType'] ?? null,
                            'images' => $this->extractImages($node),
                            'featured_image_url' => $node['featuredImage']['url'] ?? null,
                            'payload' => $node,
                            'shopify_updated_at' => $node['updatedAt'] ?? null,
                        ]
                    );

                    $productCount++;

                    if (isset($node['variants']['edges'])) {
                        foreach ($node['variants']['edges'] as $variantEdge) {
                            $variantNode = $variantEdge['node'];

                            Variant::updateOrCreate(
                                [
                                    'store_id' => $store->id,
                                    'shopify_id' => $variantNode['id'],
                                ],
                                [
                                    'product_id' => $product->id,
                                    'sku' => $variantNode['sku'] ?? null,
                                    'barcode' => $variantNode['barcode'] ?? null,
                                    'price' => $variantNode['price'] ?? null,
                                    'inventory_item_id' => $variantNode['inventoryItem']['id'] ?? null,
                                    'payload' => $variantNode,
                                    'shopify_updated_at' => $variantNode['updatedAt'] ?? null,
                                ]
                            );

                            $variantCount++;
                        }
                    }
                }
            }
        );

        ShopifyLog::success(
            'sync',
            'Product',
            null,
            "Synced {$productCount} products and {$variantCount} variants",
            ['products' => $productCount, 'variants' => $variantCount],
            $store->id
        );

        return [
            'products' => $productCount,
            'variants' => $variantCount,
        ];
    }

    protected function buildQuery(?string $since): string
    {
        $updatedAtFilter = $since ? ", query: \"updated_at:>'{$since}'\"" : '';

        return <<<GQL
        query(\$cursor: String) {
          shop { currencyCode }
          products(first: 25, after: \$cursor{$updatedAtFilter}) {
            edges {
              node {
                id
                title
                handle
                status
                vendor
                productType
                descriptionHtml
                tags
                createdAt
                updatedAt
                featuredImage {
                  id
                  url
                  altText
                }
                images(first: 10) {
                  edges {
                    node {
                      id
                      url
                      altText
                    }
                  }
                }
                variants(first: 50) {
                  edges {
                    node {
                      id
                      title
                      sku
                      barcode
                      price
                      compareAtPrice
                      createdAt
                      updatedAt
                      inventoryItem {
                        id
                      }
                    }
                  }
                }
              }
            }
            pageInfo {
              hasNextPage
              endCursor
            }
          }
        }
        GQL;
    }

    protected function extractImages(array $node): array
    {
        $images = [];

        if (isset($node['images']['edges'])) {
            foreach ($node['images']['edges'] as $edge) {
                $images[] = [
                    'id' => $edge['node']['id'] ?? null,
                    'url' => $edge['node']['url'] ?? null,
                    'altText' => $edge['node']['altText'] ?? null,
                ];
            }
        }

        return $images;
    }
}
