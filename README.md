<div align="center">

<img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo">

# 🛍️ Laravel Shopify SDK

### Production-Grade Shopify Integration for Laravel 12 & 13

<p align="center">
  <a href="https://php.net"><img src="https://img.shields.io/badge/PHP-8.3%2B-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.3+"></a>
  <a href="https://laravel.com"><img src="https://img.shields.io/badge/Laravel-12%20%7C%2013-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 12 | 13"></a>
  <a href="https://filamentphp.com"><img src="https://img.shields.io/badge/Filament-v5-FDAE4B?style=for-the-badge" alt="Filament v5"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-MIT-22C55E?style=for-the-badge" alt="MIT License"></a>
  <a href="https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/actions/workflows/ci.yml"><img src="https://img.shields.io/github/actions/workflow/status/GiorgiGrdzelidze/laravel-shopify-sdk/ci.yml?branch=main&style=for-the-badge&label=Tests" alt="Tests"></a>
</p>

<p align="center">
  <a href="#-quick-start">Quick Start</a> •
  <a href="#-features">Features</a> •
  <a href="#-several-stores-in-one-app">Several Stores</a> •
  <a href="#-filament-admin-panel-optional">Filament</a> •
  <a href="#-changelog">Changelog</a>
</p>

---

**🔐 OAuth** · **🪝 Webhooks** · **⚡ GraphQL & REST** · **🔄 Data Sync** · **🏪 Multi-Store** · **🎛️ Filament v5** · **🌍 en / ka / ru**

</div>

---

A Laravel package that connects an application to the Shopify Admin API: it installs stores, keeps a local mirror of their products, orders, customers and stock, receives webhooks, and, if you want it, adds a complete Filament v5 admin panel on top.

> **Used in production.** The package runs the Shopify side of a retail back office: one Laravel app that keeps two Shopify stores (a main store and a second storefront) supplied with products, prices, stock and orders every day. The [several-stores setup](#-several-stores-in-one-app) described below is the one that app runs on.

| | |
|---|---|
| **Composer name** | `giorgigrdzelidze/laravel-shopify-sdk` |
| **PHP namespace** | `LaravelShopifySdk\` |
| **Shopify API** | `2026-04` by default (`SHOPIFY_API_VERSION`) |
| **Releases** | [CHANGELOG.md](CHANGELOG.md) · [GitHub releases](https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/releases) |

## 📋 Contents

- [Features](#-features)
- [Requirements](#-requirements)
- [Quick Start](#-quick-start)
- [Configuration](#-configuration)
- [Several stores in one app](#-several-stores-in-one-app)
- [Usage](#-usage)
  - [OAuth installation](#oauth-installation) · [API calls](#api-calls) · [Webhooks](#webhooks) · [Syncing data](#syncing-data) · [Models](#models) · [Events](#events)
- [Artisan commands](#-artisan-commands)
- [Filament admin panel](#-filament-admin-panel-optional)
- [Rate limiting](#-rate-limiting) · [API versioning](#-api-versioning)
- [Upgrading](#-upgrading)
- [Testing](#-testing) · [Security](#-security) · [Troubleshooting](#-troubleshooting)
- [Changelog](#-changelog)

---

## ✨ Features

**Authentication**
- OAuth authorization code grant, for apps that merchants install.
- Client credentials grant, for apps created in the Shopify Dev Dashboard (2026+).
- Access tokens encrypted at rest.

**API clients**
- GraphQL (recommended) and REST clients with cursor pagination helpers.
- Rate limiting that follows Shopify's own limits, retries with exponential backoff.

**Local mirror of Shopify data**

| Pulled from Shopify | Written back to Shopify from the panel |
|---|---|
| Products and variants | create, update, delete, images, stock per variant |
| Product types, product tags | assign to products, rename |
| Collections (smart and custom) | create, update, delete, products of a collection |
| Orders and line items | — |
| Customers | — |
| Inventory levels and locations | stock per variant |
| Discounts | create, update |
| Draft orders | create, update |
| Fulfillments | — |
| Metafields | create, update, delete |

**Webhooks**
- HMAC-SHA256 verification, every event stored, duplicate deliveries processed once.
- Your own handler class per topic; failed events can be retried.

**Stores**
- One store from `.env`, or any number of stores from the database.
- With several stores the panel shows one store at a time and each store's money in its own currency, which is read from Shopify.
- Users can be limited to the stores assigned to them.

**Filament v5 admin panel (optional)**
- 15 resources, an analytics page and 10 widgets, registered with one line.
- Every text in English, Georgian and Russian.
- Lists stay readable on a phone.
- 7 roles and 62 permissions, or your application's own access rules.
- Activity log of every action.

---

## 📦 Requirements

| Requirement | Version |
|---|---|
| PHP | 8.3+ |
| Laravel | 12.x / 13.x |
| Database | MySQL / PostgreSQL / SQLite |
| Filament *(optional)* | 5.x |

---

## 🚀 Quick Start

One store, credentials in `.env`, five steps.

```bash
# 1. Install
composer require giorgigrdzelidze/laravel-shopify-sdk

# 2. Publish the config and the migrations, then migrate
php artisan vendor:publish --tag=shopify-config
php artisan vendor:publish --tag=shopify-migrations
php artisan migrate
```

```env
# 3. .env
SHOPIFY_SINGLE_STORE_ENABLED=true
SHOPIFY_SHOP_DOMAIN=your-store.myshopify.com
SHOPIFY_ACCESS_TOKEN=shpat_xxxxxxxxxxxxxxxxxxxxx
```

```bash
# 4. Create the store row (it carries the currency and the custom domain)
php artisan shopify:setup --custom-domain=your-store.com

# 5. Sync
php artisan shopify:sync:all
```

No access token yet? An app created in the Shopify Dev Dashboard gets one from its Client ID and Secret:

```bash
php artisan shopify:setup --oauth --custom-domain=your-store.com
```

To add the admin panel, continue with [Filament admin panel](#-filament-admin-panel-optional). For more than one store, read [Several stores in one app](#-several-stores-in-one-app).

---

## 🔩 Configuration

### Environment variables

| Variable | Default | Purpose |
|---|---|---|
| `SHOPIFY_API_VERSION` | `2026-04` | Admin API version used for every call |
| `SHOPIFY_SINGLE_STORE_ENABLED` | `false` | `true`: one store, read from the two lines below |
| `SHOPIFY_SHOP_DOMAIN` | — | The store's `*.myshopify.com` domain. With several stores it names the main one |
| `SHOPIFY_ACCESS_TOKEN` | — | Admin API access token of that store |
| `SHOPIFY_CLIENT_ID` / `SHOPIFY_CLIENT_SECRET` | — | App credentials: OAuth install and `shopify:setup --oauth` |
| `SHOPIFY_SCOPES` | products, orders, customers, inventory (read and write) | Scopes asked for during OAuth install |
| `SHOPIFY_REDIRECT_URI` | `/shopify/callback` | OAuth callback |
| `SHOPIFY_AFTER_INSTALL_URL` | `/` | Where the browser lands once an OAuth install has finished or failed |
| `SHOPIFY_WEBHOOK_SECRET` | — | Verifies incoming webhooks |
| `SHOPIFY_WEBHOOK_QUEUE` / `SHOPIFY_WEBHOOK_ASYNC` | `default` / `true` | Where and how webhook events are processed |
| `SHOPIFY_WEBHOOK_STALE_AFTER` | `5` | Minutes after which an unfinished attempt at a webhook event counts as lost |
| `SHOPIFY_WEBHOOK_RETRY_WITHIN` | `48` | Hours for which `shopify:webhooks:retry` still takes an event |
| `SHOPIFY_SYNC_CHUNK_SIZE` | `250` | Records per page while syncing |
| `SHOPIFY_FILAMENT_ENABLED` | `false` | Turns the Filament panel on |
| `SHOPIFY_FILAMENT_SLUG_PREFIX` | `shopify` | URL prefix of the panel's resources |
| `SHOPIFY_FILAMENT_CACHE_TTL` | `300` | Seconds the widgets keep their numbers |
| `SHOPIFY_TESTING_CRUD_ENABLED` | `false` | Local-only create/edit/delete, for testing |
| `SHOPIFY_LOG_CHANNEL` / `SHOPIFY_LOG_LEVEL` | `stack` / `info` | Logging |

Timeouts, retries, rate limits, table names and the per-resource switches of the panel are in `config/shopify.php`.

### Single-store mode

```env
SHOPIFY_SINGLE_STORE_ENABLED=true
SHOPIFY_SHOP_DOMAIN=your-store.myshopify.com
SHOPIFY_ACCESS_TOKEN=shpat_xxxxxxxxxxxxxxxxxxxxx
```

The credentials are read from `.env`. The store still has a row of its own in `shopify_stores` (found by its domain and made the first time the package looks the store up, a dry run included), so everything synced for it belongs to that row.

Syncs, webhooks and API calls made through the package use the token in `.env`; the row keeps the token it was created with, and the panel's own actions (Test Connection, Push to Shopify, the edit pages) read the row. After changing the token in `.env`, run `php artisan shopify:setup` once to write it to the row as well. Without `SHOPIFY_ACCESS_TOKEN` the row's own token is used, the one `shopify:setup --oauth` or an OAuth install saved.

The single store is always treated as active while its token is in `.env`: deactivating its row hides it in the panel but does not stop its syncs.

> In this mode the package knows that one store only. `--store=` with another domain finds no store and the command fails, a webhook of another shop is answered with `404`, and another shop cannot be installed through OAuth. For a second store use multi-store mode.

### Multi-store mode

```env
SHOPIFY_SINGLE_STORE_ENABLED=false
```

Each store is a row in the `shopify_stores` table and carries its own encrypted access token; `.env` holds no per-store keys. A store gets its row in one of four ways:

- the OAuth install route, for an app merchants install (see [OAuth installation](#oauth-installation));
- `php artisan shopify:setup --domain=… --token=…` (or `--oauth`);
- the **Stores** page of the Filament panel;
- code:

```php
use LaravelShopifySdk\Auth\StoreRepository;

app(StoreRepository::class)->createOrUpdate(
    shopDomain: 'your-store.myshopify.com',
    accessToken: 'shpat_xxxxxxxxxxxxxxxxxxxxx',
    scopes: 'read_products,write_products,read_orders'
);
```

### Where the access token comes from

**Apps created in the Shopify Dev Dashboard (2026+).** Since January 1, 2026 Shopify no longer lets you create legacy custom apps in the store admin. Create the app in the Dev Dashboard, install it on the store, put its Client ID and Secret in `.env`, and let the setup command ask for a token:

```bash
php artisan shopify:setup --oauth
```

**Legacy custom apps (created before 2026).** Shopify Admin → Settings → Apps and sales channels → Develop apps → your app → Admin API access token.

---

## 🏪 Several stores in one app

A worked example: a main store and a second storefront, both served by one Laravel app.

```env
SHOPIFY_SINGLE_STORE_ENABLED=false

# The main store. In multi-store mode this line only names it:
# the orders list and the analytics page open on this store.
SHOPIFY_SHOP_DOMAIN=main-store.myshopify.com

# Used by `shopify:setup --oauth`
SHOPIFY_CLIENT_ID=your-client-id
SHOPIFY_CLIENT_SECRET=your-client-secret
```

```bash
# One row per store
php artisan shopify:setup --domain=main-store.myshopify.com --token=shpat_xxx --custom-domain=main-store.com
php artisan shopify:setup --domain=second-store.myshopify.com --token=shpat_yyy --custom-domain=second-store.com

# Check
php artisan shopify:sync:stores
```

**What you get**

- **Sync commands** run for every active store; `--store=second-store.myshopify.com` limits a run to one.
- **Orders list**: a tab per store, opening on the main store; the stat cards count the store of the open tab.
- **Analytics page**: one store at a time, never a sum across stores.
- **Currency**: each store's currency is read from Shopify while its orders or products are synced, and money is shown in the currency of the order.

**Things to know**

- **One Client ID / Secret pair.** `SHOPIFY_CLIENT_ID` and `SHOPIFY_CLIENT_SECRET` are the only app credentials the package reads. A store that belongs to another Shopify app is added with its own token (`--token`, the Stores page or `createOrUpdate()`); where that app's keys are kept is up to your application.
- **Tokens from the client credentials grant expire** (Shopify issues them for about 24 hours; `shopify:setup --oauth` prints `expires_in`). The package does not renew them. Run `shopify:setup --oauth --domain=…` on a schedule, or renew the token in your own code and save it on the store row.
- **Order numbers repeat across stores** (each store starts at `#1001`), so anything that looks an order up by its number has to name the store as well.
- **Users can be limited to stores**: `$user->canAccessStore($store)`; a user with no stores assigned sees all of them.

---

## 📖 Usage

### OAuth installation

For an app that merchants install themselves.

1. In your Shopify app settings set **App URL** to `https://your-app.com` and **Allowed redirection URL** to `https://your-app.com/shopify/callback`.
2. Send the merchant to the install route:

```
https://your-app.com/shopify/install?shop=store-name.myshopify.com
```

The package redirects to Shopify, validates the callback's HMAC, exchanges the code for an access token and stores it, encrypted, on the store's row. The store is then active and ready for API calls, and the browser is sent to `SHOPIFY_AFTER_INSTALL_URL` with a `success` or an `error` message in the session.

### API calls

```php
use LaravelShopifySdk\Clients\ShopifyClient;

$client = app(ShopifyClient::class);
$store = $client->getStore('store-name.myshopify.com');
```

**GraphQL (recommended)**

```php
$query = <<<GQL
{
  products(first: 10) {
    edges { node { id title status } }
  }
}
GQL;

$response = $client->graphql($store)->query($store, $query);

// A query with variables takes them as the third argument
$response = $client->graphql($store)->query($store, $queryWithVariables, ['first' => 10]);
```

**REST**

```php
$products = $client->rest($store)->get($store, 'products.json', ['limit' => 50, 'status' => 'active']);

$product = $client->rest($store)->post($store, 'products.json', [
    'product' => ['title' => 'New Product', 'vendor' => 'My Store'],
]);

$updated = $client->rest($store)->put($store, 'products/123.json', [
    'product' => ['status' => 'draft'],
]);

$client->rest($store)->delete($store, 'products/123.json');
```

Both clients have a `paginate()` method that walks every page and hands each one to your callback.

### Webhooks

Webhooks arrive at `POST /shopify/webhooks`. Register the address in Shopify, for example:

```
POST /admin/api/2026-04/webhooks.json
{
  "webhook": {
    "topic": "products/create",
    "address": "https://your-app.com/shopify/webhooks",
    "format": "json"
  }
}
```

- Every request is verified with HMAC-SHA256 against `SHOPIFY_WEBHOOK_SECRET`; a wrong or missing signature gets a `401`.
- Every event is stored in `shopify_webhook_events`: an audit trail and something to retry from.
- A delivery Shopify repeats (same store, topic and `X-Shopify-Webhook-Id`) is answered and not processed a second time, unless the first attempt failed or was lost. A unique index keeps one event per delivery even when two requests bring it at the same moment.
- Events are processed on the queue by default; with `SHOPIFY_WEBHOOK_ASYNC=false` the handler runs inside the request.
- `app/uninstalled` marks the store inactive out of the box in multi-store mode, also when the config maps no handler for it.

Your own handler for a topic is a class with one method, named in the config:

```php
use LaravelShopifySdk\Models\Sync\WebhookEvent;
use LaravelShopifySdk\Webhooks\WebhookHandlerInterface;

class OrderCreatedHandler implements WebhookHandlerInterface
{
    public function handle(WebhookEvent $event): void
    {
        // $event->payload
    }
}
```

```php
// config/shopify.php
'webhooks' => [
    'handlers' => [
        'orders/create' => \App\Webhooks\OrderCreatedHandler::class,
    ],
],
```

```bash
# Run failed events again
php artisan shopify:webhooks:retry --topic=orders/create --limit=50
```

**How an event moves.** It is stored as `pending`, becomes `processing` when an attempt takes it, and ends as `processed` or `failed`. Only one attempt can hold an event at a time, so two workers, or a worker and a repeated delivery, never run its handler side by side, and an attempt that lost the event to a later one can no longer change its status. An attempt that has not finished after `SHOPIFY_WEBHOOK_STALE_AFTER` minutes (5 by default) counts as lost (a worker that died, a request that timed out) and the event may be taken again. Keep that number above the time your slowest handler needs.

**Retrying.** `shopify:webhooks:retry` takes failed events and those a lost attempt left unfinished, the ones tried longest ago first:

| Option | Meaning |
|---|---|
| `--store=`, `--topic=` | Only this shop domain, only this topic |
| `--limit=50` | How many events one run takes |
| `--hours=` | Only events received within this many hours. Default: `SHOPIFY_WEBHOOK_RETRY_WITHIN`, 48 |
| `--all` | Events of any age |
| `--dry-run` | Lists what would run and changes nothing |

Events older than the window are left alone, and the command says how many: replaying a months-old `app/uninstalled` or stock update over current data is rarely what anyone wants, so that takes an explicit `--all` or `--hours=`. With `SHOPIFY_WEBHOOK_ASYNC=false` the command runs the handlers itself, needs no queue worker and exits with a failure code when an event failed again; otherwise it puts the jobs on `SHOPIFY_WEBHOOK_QUEUE`. An event a live attempt is working on, or one still waiting its turn, is never taken from it.

Shopify stops repeating a delivery once it has been answered, so an app that takes webhooks puts the command on a schedule:

```php
Schedule::command('shopify:webhooks:retry')->everyTenMinutes()->withoutOverlapping();
```

An event that keeps failing is tried on every run until it leaves the window; look at its `error` column, fix the handler, and it goes through on the next run.

### Syncing data

```bash
php artisan shopify:sync:products
php artisan shopify:sync:orders --date-from=2026-01-01 --date-to=2026-03-16
php artisan shopify:sync:customers --since=2026-03-01
php artisan shopify:sync:all

# One store only
php artisan shopify:sync:products --store=store-name.myshopify.com

# See what would run
php artisan shopify:sync:products --dry-run
```

**On a schedule** (`routes/console.php`):

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shopify:sync:products')->dailyAt('02:00');
Schedule::command('shopify:sync:orders')->hourly();
Schedule::command('shopify:sync:customers')->dailyAt('03:00');
Schedule::command('shopify:sync:inventory')->everyFifteenMinutes();
```

**From code:**

```php
use LaravelShopifySdk\Auth\StoreRepository;
use LaravelShopifySdk\Sync\SyncRunner;

$store = app(StoreRepository::class)->findByDomain('store-name.myshopify.com');
$runner = app(SyncRunner::class);

$run = $runner->syncProducts($store, ['since' => '2026-03-01']);
echo "Synced {$run->counts['products']} products in {$run->duration_ms}ms";

$run = $runner->syncOrders($store, [
    'date_from' => '2026-01-01',
    'date_to' => '2026-03-16',
]);
```

`SyncRunner` also has `syncCustomers`, `syncInventory`, `syncCollections`, `syncDiscounts`, `syncDraftOrders`, `syncFulfillments` and `syncMetafields`. Every run is recorded in `shopify_sync_runs` with its counts, duration and errors.

### Models

Every synced record keeps the full Shopify payload in a `payload` column next to the columns you search by.

```php
use LaravelShopifySdk\Models\Core\Product;
use LaravelShopifySdk\Models\Orders\Order;

$products = Product::where('store_id', $store->id)
    ->where('status', 'active')
    ->where('vendor', 'Nike')
    ->get();

$variants = $product->variants;
$raw = $product->payload;

$orders = Order::where('store_id', $store->id)
    ->where('financial_status', 'paid')
    ->whereBetween('processed_at', [$from, $to])
    ->with('lineItems')
    ->get();
```

| Namespace | Models |
|---|---|
| `LaravelShopifySdk\Models\Core` | `Store`, `Product`, `Variant`, `ProductType`, `ProductTag`, `Collection`, `Customer`, `Location` |
| `LaravelShopifySdk\Models\Orders` | `Order`, `OrderLine`, `DraftOrder`, `Fulfillment`, `FulfillmentOrder`, `FulfillmentEvent` |
| `LaravelShopifySdk\Models\Inventory` | `InventoryLevel` |
| `LaravelShopifySdk\Models\Marketing` | `Discount`, `DiscountCode`, `Metafield`, `MetafieldDefinition` |
| `LaravelShopifySdk\Models\Sync` | `SyncRun`, `WebhookEvent`, `ShopifyLog` |
| `LaravelShopifySdk\Models\Access` | `Role`, `Permission` |

### Events

```php
use Illuminate\Support\Facades\Event;
use LaravelShopifySdk\Events\SyncCompleted;
use LaravelShopifySdk\Events\SyncFailed;

Event::listen(SyncCompleted::class, function (SyncCompleted $event) {
    // $event->store, $event->entity, $event->syncRun, $event->counts, $event->durationMs
});

Event::listen(SyncFailed::class, function (SyncFailed $event) {
    // $event->store, $event->entity, $event->syncRun, $event->exception, $event->durationMs
});
```

---

## 🎯 Artisan commands

| Command | What it does |
|---|---|
| `shopify:setup` | Creates or updates a store row |
| `shopify:sync:stores` | Lists the active stores |
| `shopify:sync:products` | Products and variants |
| `shopify:sync:orders` | Orders and line items |
| `shopify:sync:customers` | Customers |
| `shopify:sync:inventory` | Inventory levels and locations |
| `shopify:sync:collections` | Smart and custom collections |
| `shopify:sync:discounts` | Discounts and their codes |
| `shopify:sync:draft-orders` | Draft orders |
| `shopify:sync:fulfillments` | Fulfillments |
| `shopify:sync:metafields` | Metafields |
| `shopify:sync:all` | Every entity above in one run |
| `shopify:webhooks:retry` | Runs webhook events again that failed or never finished |
| `shopify:assign-admin {email}` | Gives a user the Super Admin role of the panel |

**Options of the sync commands**

| Option | Commands | Meaning |
|---|---|---|
| `--store=` | all | Shop domain; without it every active store is synced |
| `--dry-run` | all | Shows what would run, syncs nothing |
| `--since=` | products, orders, customers, inventory, all | Only records updated since this date |
| `--date-from=`, `--date-to=` | orders, all | Orders created in this range |
| `--queue` | products, orders, customers, inventory, all | Dispatches the sync as a job |

A sync command exits with a failure code when the sync of any store failed, so a scheduler or a deploy script notices.

**`shopify:setup`**

```bash
# From SHOPIFY_SHOP_DOMAIN and SHOPIFY_ACCESS_TOKEN
php artisan shopify:setup

# Token from the app's Client ID and Secret
php artisan shopify:setup --oauth --custom-domain=lumino.ge --currency=GEL

# Everything named
php artisan shopify:setup --domain=your-store.myshopify.com --token=shpat_xxx
```

| Option | Description |
|---|---|
| `--domain` | Shop domain (defaults to `SHOPIFY_SHOP_DOMAIN`) |
| `--token` | Access token (defaults to `SHOPIFY_ACCESS_TOKEN`) |
| `--oauth` | Ask Shopify for a token with `SHOPIFY_CLIENT_ID` and `SHOPIFY_CLIENT_SECRET` (client credentials grant) |
| `--custom-domain` | The store's public domain (e.g. `lumino.ge`) |
| `--currency` | Starting currency (e.g. `GEL`). From v2.3.0 the order and product syncs read the shop's currency from Shopify and keep the store row equal to it |

---

## 🧩 Filament admin panel (optional)

Filament is not a hard dependency: install it only if you want the panel.

```bash
composer require filament/filament:"^5.0"
```

```php
// config/shopify.php
'filament' => [
    'enabled' => true,
    'slug_prefix' => 'shopify',     // resources live at /admin/shopify/…
    'navigation_group' => null,     // null = each resource's own group; a string = one group for all
],
```

Register everything with one line in your panel provider:

```php
use LaravelShopifySdk\Filament\ShopifyPanel;

public function panel(Panel $panel): Panel
{
    return ShopifyPanel::registerOn(
        $panel
            ->default()
            ->id('admin')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            // ... your own panel config
    );
}
```

`ShopifyPanel::registerOn()` reads the config, registers the resources, pages and widgets that are switched on, and applies the navigation group. With `shopify.filament.enabled` set to `false` it returns the panel untouched.

### What the panel contains

| | |
|---|---|
| **Resources** | Stores, Products (with variants), Product Types, Product Tags, Collections, Orders, Draft Orders, Fulfillments, Customers, Discounts, Metafields, Activity Log. Users, Roles and Permissions are off by default, since most apps have their own |
| **Page** | Analytics |
| **Widgets** | Order, product, customer and store statistics, orders and products charts, top products, inventory alerts, store overview, sync health |

Every resource, page and widget has its own switch in `config/shopify.php` under `filament.resources`, `filament.pages` and `filament.widgets`.

### Several stores

- The **orders list** has a tab per store and opens on the store named in `SHOPIFY_SHOP_DOMAIN`; the stat cards under the tabs count that store alone. With a single store the page has no tabs.
- The **Analytics page** shows one store at a time and never adds stores together.
- Money is shown in the currency of the order; a store's currency is read from Shopify during the order and product syncs.

### Languages

Every text of the panel (navigation, labels, columns, filters, buttons, confirmation windows, notifications) ships in **English, Georgian and Russian** and follows the application's locale. A language without a file reads English.

```bash
# Only if you want to change the wording
php artisan vendor:publish --tag=shopify-lang
```

The package's own files are read without publishing anything; lines you put in `lang/vendor/shopify/{locale}/` replace the package's.

### On a phone

Below the `md` width each list keeps its main columns and hides the secondary ones, so a row stays on one screen.

### Stores page

- Add a store by hand (domain, access token, scopes), edit it, rotate its token, activate or deactivate it, delete it.
- **Test Connection** checks the credentials with one light API call and stores the shop's currency.
- Sync buttons for products, orders, customers or everything.
- Tokens are encrypted at rest.

A store's mode is `oauth` (installed through the OAuth flow) or `token` (added by hand).

### Sync buttons

- **Products**: Sync Products, Sync Inventory, Sync All.
- **Orders**: Sync Orders.
- **Customers**: Sync Customers.

Each asks for confirmation and reports how many records it synced.

### Filtered order summary

With a filter applied on the orders list, a summary bar shows:

| Metric | Description |
|---|---|
| **Filtered Orders** | Count of orders matching the filters |
| **Total Revenue** | Sum of their totals |
| **Average Order** | Average order value |
| **% of All Orders** | Their share of all orders |

### Collections

- Pull smart and custom collections from Shopify.
- Create and edit custom collections locally (title, description, handle, image), add and remove their products.
- **Push to Shopify** creates the collection there if it is new, updates it otherwise, and sends its products.
- Smart collections are read-only; their rules are shown in plain words (e.g. "Tag equals paintglow").
- An image has to be a public `https://` address to reach Shopify; a local upload stays local.

### Sync Health widget

The latest sync run per entity per store, refreshed every 60 seconds:

| Column | Description |
|---|---|
| Store | Shop domain |
| Entity | products, orders, customers, inventory, collections, discounts, draft orders, fulfillments, metafields |
| Status | running, completed, failed |
| Records | What the run counted |
| Duration | Time taken |
| Errors | Error count or ✓ |
| Last Sync | Time of the run |

### Roles and permissions

```bash
php artisan db:seed --class="LaravelShopifySdk\\Database\\Seeders\\ShopifyRolesAndPermissionsSeeder"
php artisan shopify:assign-admin your-email@example.com
```

```php
use LaravelShopifySdk\Traits\HasShopifyRoles;

class User extends Authenticatable
{
    use HasShopifyRoles;
}
```

| Role | Description |
|---|---|
| **Super Admin** | Full access to all features and settings |
| **Store Manager** | Full access to assigned stores |
| **Product Manager** | Manage products, collections and inventory |
| **Order Manager** | Manage orders, fulfillments and customers |
| **Marketing Manager** | Manage discounts, collections and reports |
| **Fulfillment Staff** | Process orders and fulfillments |
| **Viewer** | Read-only access to all data |

Permissions are grouped by area: `stores`, `products`, `collections`, `orders`, `draft_orders`, `fulfillments`, `customers`, `discounts`, `metafields`, `inventory`, `sync`, `logs`, `webhooks`, `reports`, `bulk` and `settings` (for example `products.view`, `products.edit`, `products.push`). The Analytics page asks for `analytics.view`, which Store Manager, Marketing Manager and Viewer have; run the seeder again after upgrading to 2.5.0 to add it to roles seeded earlier.

```php
$user->hasShopifyPermission('products.edit');
$user->hasShopifyRole('super-admin');
$user->assignShopifyRole('product-manager');
$user->canAccessStore($store);
```

> Every resource and the Analytics page ask `hasShopifyPermission()`. An app whose User model does **not** have that method keeps full access, so you can leave the package's roles out and guard the panel with your own rules.

### Sandbox CRUD mode (testing only)

```env
SHOPIFY_TESTING_CRUD_ENABLED=true
```

Adds create, edit and delete to the mirrored products, orders and customers, with a warning badge in the forms and a raw payload editor. The changes are **local only** and never reach Shopify. Useful for trying out filters, relations and demo data.

---

## 📊 Rate limiting

- **REST**: a bucket of 40 requests that empties at 2 per second; the client reads `X-Shopify-Shop-Api-Call-Limit` and slows down before the bucket is full.
- **GraphQL**: 1000 cost points, restored at 50 per second; the client reads `extensions.cost` and throttles when the points run low.
- **Retries**: 429 responses and 5xx errors are retried with exponential backoff; attempts and delays are set in `config/shopify.php` → `client`.

## 🔖 API versioning

The package defaults to `2026-04`; Shopify keeps a version stable for at least 12 months. To move on, change `SHOPIFY_API_VERSION`, read [Shopify's release notes](https://shopify.dev/docs/api/release-notes) and test before deploying. The version is one setting for the whole app; every store is called with it.

---

## 🆙 Upgrading

### Within 2.x

Nothing to change: run `composer update giorgigrdzelidze/laravel-shopify-sdk`. What each release adds is in [CHANGELOG.md](CHANGELOG.md).

### From 1.x to 2.0

- **Slug prefix.** Resources live at `/admin/shopify/orders`, `/admin/shopify/products` and so on, so they no longer collide with your own `/admin/orders`. Set `'slug_prefix' => null` to keep the v1 addresses.
- **Labels from language files.** Republish them only if you had changed the wording: `php artisan vendor:publish --tag=shopify-lang`.
- **Switches in the config.** Every resource, page and widget has one; User, Role and Permission are off by default.
- **`ShopifyPanel::registerOn()`** replaces the manual registration of resources and widgets in your panel provider.

```bash
composer require giorgigrdzelidze/laravel-shopify-sdk:^2.0
php artisan vendor:publish --tag=shopify-config --force
```

---

## 🧪 Testing

```bash
composer install
vendor/bin/pest
```

The suite runs on PHP 8.3 and 8.4 in CI and covers HMAC validation, the store repository, token encryption, the OAuth callback, rate limiting, the syncs, permission gating of the panel, store scoping, currencies and the translations.

**Trying it against your own store**

```bash
# Install a development store through OAuth
open "http://localhost:8000/shopify/install?shop=your-dev-store.myshopify.com"

# Receive webhooks locally
ngrok http 8000   # then register https://<your-ngrok-address>/shopify/webhooks in Shopify

# Sync it
php artisan shopify:sync:products --store=your-dev-store.myshopify.com
```

---

## 🔒 Security

- Access tokens are encrypted at rest with Laravel's encryption and hidden from model output.
- OAuth callbacks are verified with a timing-safe comparison.
- Webhooks are verified against the raw request body and the `X-Shopify-Hmac-SHA256` header.
- Use HTTPS for every endpoint and rotate the webhook secret from time to time.

---

## 🔧 Troubleshooting

**"Invalid HMAC signature" during OAuth install.** `SHOPIFY_CLIENT_SECRET` has to match the app, and the callback address has to be exactly the one configured in Shopify.

**Webhooks return 401.** Check `SHOPIFY_WEBHOOK_SECRET`, and make sure no middleware reads or changes the request body before the package does.

**"No stores found to sync."** In single-store mode `SHOPIFY_SHOP_DOMAIN` has to be set, and either `SHOPIFY_ACCESS_TOKEN` or an active row with a token of its own (`shopify:setup --oauth`); in multi-store mode the store needs an active row (`php artisan shopify:sync:stores` lists them).

**A second store is never synced.** `SHOPIFY_SINGLE_STORE_ENABLED` is `true`: see [Several stores in one app](#-several-stores-in-one-app).

**"The MAC is invalid" on any command.** A store's token was encrypted with another `APP_KEY`. Save the token again in the environment it is used in.

**A store stops answering after a day.** Its token came from the client credentials grant and has expired: run `shopify:setup --oauth --domain=…` again, and put it on a schedule.

**429 responses despite throttling.** Lower `SHOPIFY_SYNC_CHUNK_SIZE`, sync with `--since`, or move the sync to quieter hours.

---

## 🤝 Contributing

Contributions are welcome. Please keep the tests passing, follow PSR-12 and update the README and the CHANGELOG with what you add.

## 📄 License

MIT. See [LICENSE](LICENSE).

## 💬 Support

Questions, problems and ideas: [open an issue](https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/issues).

## 📝 Changelog

Every release is described in [CHANGELOG.md](CHANGELOG.md) and on the [releases page](https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/releases).

---

**Powered by** [Laravel](https://laravel.com) · [Shopify Admin API](https://shopify.dev/docs/api/admin) · [Filament v5](https://filamentphp.com)
