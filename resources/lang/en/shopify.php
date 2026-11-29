<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Flash messages
    |--------------------------------------------------------------------------
    */

    'store_connected' => 'Store connected successfully!',
    'store_disconnected' => 'Store disconnected.',
    'authentication_failed' => 'Authentication failed. Please try again.',
    'sync_started' => 'Sync started for :entity',
    'sync_completed' => 'Sync completed for :entity',
    'sync_failed' => 'Sync failed for :entity',
    'webhook_received' => 'Webhook received: :topic',
    'webhook_processed' => 'Webhook processed: :topic',

    /*
    |--------------------------------------------------------------------------
    | Filament resource labels
    |--------------------------------------------------------------------------
    |
    | Each resource pulls its singular / plural / navigation label from this
    | block via the HasShopifyLabels trait. Override via translation merge or
    | by publishing this file.
    |
    */

    'resources' => [
        'store' => ['singular' => 'Store', 'plural' => 'Stores', 'nav' => 'Stores'],
        'product' => ['singular' => 'Product', 'plural' => 'Products', 'nav' => 'Products'],
        'order' => ['singular' => 'Order', 'plural' => 'Orders', 'nav' => 'Orders'],
        'draft_order' => ['singular' => 'Draft Order', 'plural' => 'Draft Orders', 'nav' => 'Draft Orders'],
        'fulfillment' => ['singular' => 'Fulfillment', 'plural' => 'Fulfillments', 'nav' => 'Fulfillments'],
        'discount' => ['singular' => 'Discount', 'plural' => 'Discounts', 'nav' => 'Discounts'],
        'customer' => ['singular' => 'Customer', 'plural' => 'Customers', 'nav' => 'Customers'],
        'collection' => ['singular' => 'Collection', 'plural' => 'Collections', 'nav' => 'Collections'],
        'metafield' => ['singular' => 'Metafield', 'plural' => 'Metafields', 'nav' => 'Metafields'],
        'product_type' => ['singular' => 'Product Type', 'plural' => 'Product Types', 'nav' => 'Product Types'],
        'product_tag' => ['singular' => 'Product Tag', 'plural' => 'Product Tags', 'nav' => 'Product Tags'],
        'shopify_log' => ['singular' => 'Activity Log', 'plural' => 'Activity Logs', 'nav' => 'Activity Logs'],
        'user' => ['singular' => 'User', 'plural' => 'Users', 'nav' => 'Users'],
        'role' => ['singular' => 'Role', 'plural' => 'Roles', 'nav' => 'Roles'],
        'permission' => ['singular' => 'Permission', 'plural' => 'Permissions', 'nav' => 'Permissions'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Filament navigation groups
    |--------------------------------------------------------------------------
    */

    'store' => [
        'currency_hint' => 'The currency is read from Shopify whenever orders or products are synced; a value chosen here lasts until then.',
    ],

    'nav_groups' => [
        'shopify' => 'Shopify',
        'operations' => 'Operations',
        'marketing' => 'Marketing',
        'reports' => 'Reports',
        'access_control' => 'Access Control',
    ],

    /*
    |--------------------------------------------------------------------------
    | Filament pages
    |--------------------------------------------------------------------------
    */

    'pages' => [
        'analytics' => ['title' => 'Analytics', 'nav' => 'Analytics'],
    ],

    'analytics' => [
        'sections' => [
            'orders' => 'Orders',
            'products' => 'Products',
            'customers' => 'Customers',
            'inventory' => 'Inventory',
        ],
        'order_stats' => [
            'total_orders' => 'Total Orders',
            'orders_today' => ':count today',
            'total_revenue' => 'Total Revenue',
            'revenue_today' => ':amount today',
            'this_week' => 'This Week',
            'this_month' => 'This Month',
            'orders_count' => ':count orders',
            'avg_order_value' => 'Avg Order Value',
            'avg_order_value_hint' => 'Per order average',
            'pending' => 'Pending',
            'fulfilled' => ':count fulfilled',
        ],
        'orders_chart' => [
            'heading' => 'Orders Overview',
            'description' => 'Order volume and revenue trends',
            'last_7_days' => 'Last 7 days',
            'last_30_days' => 'Last 30 days',
            'last_90_days' => 'Last 90 days',
            'last_year' => 'Last year',
            'orders' => 'Orders',
            'revenue' => 'Revenue',
        ],
        'product_stats' => [
            'total_products' => 'Total Products',
            'total_products_hint' => 'All synced products',
            'active' => 'Active',
            'percent_of_total' => ':percent% of total',
            'draft' => 'Draft',
            'draft_hint' => 'Unpublished products',
            'archived' => 'Archived',
            'archived_hint' => 'Hidden products',
            'variants' => 'Variants',
            'variants_hint' => 'Product variants',
            'low_stock' => 'Low Stock',
            'out_of_stock' => ':count out of stock',
        ],
        'products_chart' => [
            'heading' => 'Products by Status',
            'active' => 'Active',
            'draft' => 'Draft',
            'archived' => 'Archived',
        ],
        'top_products' => [
            'heading' => 'Top Selling Products',
            'empty' => 'No sales data available',
            'empty_hint' => 'Sync orders to see top products',
            'sold' => ':count sold',
            'rank' => 'Rank :rank',
        ],
        'customer_stats' => [
            'total_customers' => 'Total Customers',
            'total_customers_hint' => 'All synced customers',
            'new_this_month' => 'New This Month',
            'new_this_week' => ':count this week',
            'avg_spent' => 'Avg Spent',
            'avg_spent_hint' => 'Per customer average',
        ],
        'inventory' => [
            'heading' => 'Inventory Stock',
            'product' => 'Product',
            'variant' => 'Variant',
            'variant_default' => 'Default',
            'in_stock' => 'In Stock',
            'empty' => 'No products in stock',
        ],
    ],
];
