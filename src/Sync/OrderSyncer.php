<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Sync;

use LaravelShopifySdk\Clients\ShopifyClient;
use LaravelShopifySdk\Models\Orders\Order;
use LaravelShopifySdk\Models\Orders\OrderLine;
use LaravelShopifySdk\Models\Sync\ShopifyLog;
use LaravelShopifySdk\Models\Core\Store;
use LaravelShopifySdk\Sync\Concerns\ReadsShopCurrency;

/**
 * Order Syncer
 *
 * Syncs orders and line items from Shopify using GraphQL cursor pagination.
 * Supports date range filtering and incremental updates.
 *
 * @package LaravelShopifySdk\Sync
 */
class OrderSyncer implements EntitySyncerInterface
{
    use ReadsShopCurrency;

    public function __construct(
        protected ShopifyClient $client
    ) {}

    public function sync(Store $store, array $options = []): array
    {
        $since = $options['since'] ?? null;
        $dateFrom = $options['date_from'] ?? null;
        $dateTo = $options['date_to'] ?? null;
        $orderCount = 0;
        $lineCount = 0;

        $query = $this->buildQuery($since, $dateFrom, $dateTo);

        $this->client->graphql($store)->paginate(
            $store,
            $query,
            ['cursor' => null],
            function ($response) use ($store, &$orderCount, &$lineCount) {
                $this->noteShopCurrency($store, $response);
                $orders = $response['data']['orders']['edges'] ?? [];

                foreach ($orders as $edge) {
                    $node = $edge['node'];

                    $order = Order::updateOrCreate(
                        [
                            'store_id' => $store->id,
                            'shopify_id' => $node['id'],
                        ],
                        [
                            'name' => $node['name'] ?? null,
                            'order_number' => $node['name'] ?? null, // Use name field (e.g., "#1001")
                            'email' => $node['email'] ?? null,
                            'financial_status' => $node['displayFinancialStatus'] ?? null,
                            'fulfillment_status' => $node['displayFulfillmentStatus'] ?? null,
                            'total_price' => $node['totalPriceSet']['shopMoney']['amount'] ?? null,
                            'currency' => $node['currencyCode'] ?? null,
                            'payload' => $node,
                            'processed_at' => $node['processedAt'] ?? null,
                            'shopify_updated_at' => $node['updatedAt'] ?? null,
                        ]
                    );

                    $orderCount++;

                    if (isset($node['lineItems']['edges'])) {
                        foreach ($node['lineItems']['edges'] as $lineEdge) {
                            $lineNode = $lineEdge['node'];

                            // Find local product and variant by Shopify IDs or SKU
                            $localProductId = null;
                            $localVariantId = null;
                            $variant = null;

                            // Try matching by Shopify variant ID first
                            if (isset($lineNode['variant']['id'])) {
                                $variant = \LaravelShopifySdk\Models\Core\Variant::where('store_id', $store->id)
                                    ->where('shopify_id', $lineNode['variant']['id'])
                                    ->first();
                            }

                            // If no match by Shopify ID, try matching by SKU
                            if (!$variant && !empty($lineNode['sku'])) {
                                $variant = \LaravelShopifySdk\Models\Core\Variant::where('store_id', $store->id)
                                    ->where('sku', $lineNode['sku'])
                                    ->first();
                            }

                            // Set variant and product IDs if found
                            if ($variant) {
                                $localVariantId = $variant->id;
                                $localProductId = $variant->product_id;
                            }

                            // Fallback: try matching product by Shopify ID if variant not found
                            if (!$localProductId && isset($lineNode['product']['id'])) {
                                $product = \LaravelShopifySdk\Models\Core\Product::where('store_id', $store->id)
                                    ->where('shopify_id', $lineNode['product']['id'])
                                    ->first();
                                $localProductId = $product?->id;
                            }

                            OrderLine::updateOrCreate(
                                [
                                    'store_id' => $store->id,
                                    'shopify_id' => $lineNode['id'],
                                ],
                                [
                                    'order_id' => $order->id,
                                    'product_id' => $localProductId,
                                    'variant_id' => $localVariantId,
                                    'title' => $lineNode['title'] ?? null,
                                    'quantity' => $lineNode['quantity'] ?? null,
                                    'price' => $lineNode['originalUnitPriceSet']['shopMoney']['amount'] ?? null,
                                    'payload' => $lineNode,
                                ]
                            );

                            $lineCount++;
                        }
                    }
                }
            }
        );

        ShopifyLog::success(
            'sync',
            'Order',
            null,
            "Synced {$orderCount} orders and {$lineCount} line items",
            ['orders' => $orderCount, 'line_items' => $lineCount],
            $store->id
        );

        return [
            'orders' => $orderCount,
            'line_items' => $lineCount,
        ];
    }

    protected function buildQuery(?string $since, ?string $dateFrom, ?string $dateTo): string
    {
        $filters = [];

        // Always include status:any to fetch all orders (open, closed, cancelled, archived)
        $filters[] = "status:any";

        if ($since) {
            $filters[] = "updated_at:>'{$since}'";
        }

        if ($dateFrom) {
            $filters[] = "created_at:>='{$dateFrom}'";
        }

        if ($dateTo) {
            $filters[] = "created_at:<='{$dateTo}'";
        }

        $queryFilter = ', query: "' . implode(' AND ', $filters) . '"';

        return <<<GQL
        query(\$cursor: String) {
          shop { currencyCode }
          orders(first: 50, after: \$cursor{$queryFilter}) {
            edges {
              node {
                id
                name
                email
                phone
                note
                tags
                sourceName
                confirmationNumber
                displayFinancialStatus
                displayFulfillmentStatus
                cancelledAt
                cancelReason
                closedAt
                currencyCode
                processedAt
                updatedAt
                createdAt
                customer {
                  id
                  firstName
                  lastName
                  displayName
                  email
                  phone
                }
                shippingAddress {
                  firstName
                  lastName
                  name
                  phone
                  company
                  address1
                  address2
                  city
                  province
                  provinceCode
                  country
                  countryCodeV2
                  zip
                  latitude
                  longitude
                }
                billingAddress {
                  firstName
                  lastName
                  name
                  phone
                  company
                  address1
                  address2
                  city
                  province
                  provinceCode
                  country
                  countryCodeV2
                  zip
                }
                shippingLine {
                  title
                  code
                  source
                  carrierIdentifier
                  originalPriceSet {
                    shopMoney {
                      amount
                    }
                  }
                }
                totalPriceSet {
                  shopMoney {
                    amount
                  }
                }
                subtotalPriceSet {
                  shopMoney {
                    amount
                  }
                }
                totalShippingPriceSet {
                  shopMoney {
                    amount
                  }
                }
                totalTaxSet {
                  shopMoney {
                    amount
                  }
                }
                totalDiscountsSet {
                  shopMoney {
                    amount
                  }
                }
                totalRefundedSet {
                  shopMoney {
                    amount
                  }
                }
                totalOutstandingSet {
                  shopMoney {
                    amount
                  }
                }
                taxLines {
                  title
                  rate
                  priceSet {
                    shopMoney {
                      amount
                    }
                  }
                }
                discountApplications(first: 10) {
                  edges {
                    node {
                      __typename
                      targetSelection
                      targetType
                      allocationMethod
                      value {
                        __typename
                        ... on MoneyV2 {
                          amount
                          currencyCode
                        }
                        ... on PricingPercentageValue {
                          percentage
                        }
                      }
                      ... on DiscountCodeApplication {
                        code
                      }
                      ... on ManualDiscountApplication {
                        title
                        description
                      }
                      ... on AutomaticDiscountApplication {
                        title
                      }
                    }
                  }
                }
                fulfillments(first: 10) {
                  id
                  status
                  createdAt
                  updatedAt
                  trackingInfo {
                    number
                    url
                    company
                  }
                }
                refunds(first: 10) {
                  id
                  note
                  createdAt
                  totalRefundedSet {
                    shopMoney {
                      amount
                    }
                  }
                }
                lineItems(first: 100) {
                  edges {
                    node {
                      id
                      title
                      name
                      variantTitle
                      vendor
                      quantity
                      currentQuantity
                      refundableQuantity
                      unfulfilledQuantity
                      sku
                      requiresShipping
                      taxable
                      originalUnitPriceSet {
                        shopMoney {
                          amount
                        }
                      }
                      discountedUnitPriceSet {
                        shopMoney {
                          amount
                        }
                      }
                      originalTotalSet {
                        shopMoney {
                          amount
                        }
                      }
                      discountedTotalSet {
                        shopMoney {
                          amount
                        }
                      }
                      totalDiscountSet {
                        shopMoney {
                          amount
                        }
                      }
                      image {
                        url
                        altText
                      }
                      product {
                        id
                      }
                      variant {
                        id
                      }
                      taxLines {
                        title
                        rate
                        priceSet {
                          shopMoney {
                            amount
                          }
                        }
                      }
                      discountAllocations {
                        allocatedAmountSet {
                          shopMoney {
                            amount
                          }
                        }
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
}
