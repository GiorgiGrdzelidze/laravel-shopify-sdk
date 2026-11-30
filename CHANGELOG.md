# Changelog

All notable changes to `laravel-shopify-sdk` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/).

## [2.5.0] - 2026-11-30

### Added
- `shopify:webhooks:retry --hours=` and `--all`. By default the command takes events received within `SHOPIFY_WEBHOOK_RETRY_WITHIN` hours (48) and says how many older ones it left alone.
- Config `shopify.webhooks.stale_after_minutes` and `shopify.webhooks.retry_within_hours`.

### Changed
- `shopify:webhooks:retry` no longer takes failed events of any age: older than the window they need `--all` or `--hours=`.

### Fixed
- **Single-store mode answered for any shop.** A lookup by another domain returned the configured store: `--store=other-shop` synced the configured store and reported success, a webhook of another shop was booked to it, and an OAuth install of another shop fetched a token and dropped it. Another domain now finds no store: the command fails, the webhook gets `404`, the install is refused before Shopify is asked for a token.
- **Single-store mode wrote to row 1.** The configured store was a stand-in with id 1, so products, sync runs and webhook events went to whatever row had that id. The store is now its own row, found by its domain and made on first use; the token used is still the configured one, and without a configured token the row's own is used. An OAuth install of the configured shop saves its token to that row.
- `shopify:setup` makes a store active again. It wrote an attribute the model does not have, so an inactive or uninstalled store stayed that way.
- **A webhook delivered twice ran its handler twice.** A repeated delivery is now answered and not processed again unless the first attempt failed or was lost. An event is held by one attempt at a time (new status `processing`), and a unique index on store, topic and webhook id keeps one event per delivery when two requests bring it at the same moment. Deliveries without `X-Shopify-Webhook-Id` are kept apart instead of folding into one event.
- **A webhook whose first attempt never finished stayed pending for good.** A handler that broke with a PHP error now leaves the event failed; an attempt that is still unfinished after `SHOPIFY_WEBHOOK_STALE_AFTER` minutes (default 5), such as a job the queue killed on its timeout, counts as lost, and a repeated delivery or `shopify:webhooks:retry` takes the event again.
- `shopify:webhooks:retry` puts its jobs on `SHOPIFY_WEBHOOK_QUEUE` (they went to the default queue), runs the handlers itself when webhooks are handled inside the request, takes the events tried longest ago first instead of the same oldest ones every run, never takes an event from an attempt that is working on it, and exits with a failure code when an event it ran itself failed again.
- `app/uninstalled` marks the store inactive when the config has no entry for the topic, such as a config published before 1.5.0 or an empty `handlers` array. Mapping the topic to `null` turns this off.
- With `SHOPIFY_WEBHOOK_ASYNC=false` the configured handlers did not run at all; they now run inside the request.
- A webhook without a signature is answered `401` (was `500`); a signed one without the shop or the topic header `400` (was `500`).
- **OAuth install ended in an error page** in any app without a route named `home`, after the store had been saved. The browser now goes to `shopify.oauth.after_install_url` (`SHOPIFY_AFTER_INSTALL_URL`, default `/`).
- **The roles seeder could not be loaded** in a consuming app: its namespace was missing from the package's autoload, so the documented `db:seed --class=…` failed.
- The seeder adds `analytics.view`, the permission the Analytics page asks for, to Store Manager, Marketing Manager and Viewer. Before, only a Super Admin could open the page with the package's roles.
- `shopify:sync:discounts`, `shopify:sync:draft-orders`, `shopify:sync:fulfillments` and `shopify:sync:metafields` find their stores the way the other sync commands do, so in single-store mode they use the configured store and its token.
- A product or a collection without an image showed a picture loaded from another site (one of them no longer answers); the panel now draws it itself.
- The sync commands exit with a failure code when a store's sync failed (they exited 0). `shopify:sync:all` also fails when collections, discounts, draft orders, fulfillments or metafields recorded an error, and goes on with the remaining ones instead of stopping.
- `shopify:sync:collections` printed "Sync failed" after a sync that worked.
- A shop domain is written one way (lower case, no scheme, no trailing slash) by `shopify:setup`, the single-store lookup and the panel's choice of the store to open on; a row an older version wrote with capitals is found and kept.
- Discount, draft order, fulfillment and metafield syncs recorded a negative duration; it is now measured like the other syncs.
- Removed the `Shopify` alias from `composer.json`: it pointed to a facade class the package never had.

### Security
- The product page printed a product's handle, id, image addresses and description as raw HTML, so a panel user allowed to edit products could store markup that ran as script in the browser of whoever opened the product. These values are now escaped, the description is passed through the HTML sanitizer, and the collection page escapes its Shopify link. The description preview in the panel therefore no longer shows embedded videos (`iframe`) or `style` blocks; what is pushed to Shopify is unchanged.

### Upgrading
- **Single-store mode:** if the first row of `shopify_stores` is not the configured shop, what was synced before stays under that row and the next sync writes the configured shop's data under a row of its own. Check which row holds the data before syncing, and remove the stray row's records if they are the same shop's.
- An app that seeded the package's roles runs the seeder again to get `analytics.view`. The seeder gives every seeded role its default permissions back, so permissions taken from those roles by hand have to be taken again.
- An app that relied on the redirect to its `home` route after an OAuth install sets `SHOPIFY_AFTER_INSTALL_URL` to that address. With a published `config/shopify.php`, add `'after_install_url' => env('SHOPIFY_AFTER_INSTALL_URL', '/')` to its `oauth` array first.
- Run `php artisan migrate`: two migrations add the unique index and the column `claim_token` to `shopify_webhook_events`; an app that publishes the migrations publishes them again first. Rows an earlier version stored twice for one delivery are kept; all but the first get their row id added to the webhook id and are closed as processed, with "Duplicate of event N" in `error` when they were not processed themselves. When one of the copies was processed and the first row was not, the first row is closed as well, with "Processed as event N".
- With a published `config/shopify.php`, add `'stale_after_minutes' => env('SHOPIFY_WEBHOOK_STALE_AFTER', 5)` and `'retry_within_hours' => env('SHOPIFY_WEBHOOK_RETRY_WITHIN', 48)` to its `webhooks` array; without them the two variables are not read and the defaults apply.
- The status of a webhook event is now changed by direct queries, so `updated` and `saved` model events no longer fire for it. Code that listened to them to notice a failed event reads the `status` column, or the result of `shopify:webhooks:retry`, instead.
- An app that takes webhooks schedules `shopify:webhooks:retry` (see the README) so that an event whose first attempt never finished is run again. The first runs only touch events of the last 48 hours; `--dry-run --all` shows what older ones exist.
- A handler slower than five minutes needs a higher `SHOPIFY_WEBHOOK_STALE_AFTER`, or its event may be taken a second time while it runs.
- Code that reads `shopify_webhook_events.status` meets a fourth value, `processing`.
- A script that ignores the exit code of a sync command keeps working; one that checks it now sees failures.

## [2.4.0] - 2026-11-29

### Added
- **Every text of the panel is translatable**: labels, column headings, filters, buttons, confirmation windows and notifications of all resources and pages are read from `resources/lang/{locale}/ui.php`, keyed by their English wording. Georgian and Russian are complete (681 texts each). English is the wording in the code itself, and a language without a file reads English whatever the app's fallback language is. `LaravelShopifySdk\Filament\Support\Ui::t()` is the reader.
- **Lists on a phone**: below the `md` width each list keeps its main columns and hides the secondary ones. A customer without a name is listed by the email or the phone.

### Changed
- Column and field labels that Filament generated from attribute names are now named in the language files.
- The log list finds a row by the word its badge shows as well as by the stored code.
- README rewritten against the code: one quick start, a table of the environment variables, a worked example of several stores in one app, the commands and their options, and the panel's pages; statements the code no longer backed are gone.
- Order fulfillment statuses as Shopify names them (`PARTIALLY_FULFILLED`, `IN_PROGRESS`, `ON_HOLD` and the rest), the financial status `EXPIRED` and three more shipment statuses have names of their own.

### Fixed
- Sync Health widget: the Records column showed dashes instead of what the sync counted, and a sync that ended with errors broke the widget.
- The SEO title and description counters counted bytes, so a Georgian or Russian text read three or two times its length.

### Upgrading
Nothing to change. The package's own `ui.php` is read without publishing anything; an app that wants other wording puts its lines in `lang/vendor/shopify/{locale}/ui.php`.

## [2.3.0] - 2026-11-29

### Added
- **Store currency from Shopify**: the order and product syncs ask for `shop { currencyCode }` in the request they already make and keep `shopify_stores.currency` equal to it; only that column is written, to the row of the shop's own domain, in single-store mode too. "Test Connection" on the Stores page stores it too. No extra request, no new scope.
- **Orders list, one store at a time**: with more than one active store the list has a tab per store and opens on the store named in `shopify.single_store.shop_domain`; the stat cards stand under the tabs and count that store alone. With a single store the page is as before. A page class that defines tabs of its own keeps them.
- `CurrencyHelper::decimals()`; signs for more currencies. The store form offers `JEP`, `KID`, `SLE` and `VED`.

### Fixed
- An order's money is shown in the currency the order was placed in (`shopify_orders.currency`), with the store's currency only as a fallback. Before, a store row left at the default `USD` put a dollar sign on every amount. The stat widgets take the currency of the orders they count, and show no sign when those are of several currencies.
- The summary above a filtered orders list counts the store on screen and shows no currency sign when the counted orders are of several currencies.
- `CurrencyHelper::format()` writes as many decimals as the currency has (`¥1,235`, `1.500 KWD`) and names a currency without a sign of its own after the amount (`10.00 CHF` instead of `CHF10.00`); roubles are written `100.00 ₽`.
- Georgian and Russian menu labels for Metafields; Georgian label of the sync log.

### Upgrading
Nothing to change. Store rows correct themselves on the next order or product sync. With more than one active store the orders list no longer offers the store filter and column: the tabs take their place.

## [2.2.0] - 2026-11-29

### Added
- **Analytics page, one store at a time**: with more than one active store the page shows a tab per store and opens on the store named in `shopify.single_store.shop_domain`. With a single store nothing changes and no tabs are shown.
- `ScopesToStore` trait on the seven analytics widgets: each counts the chosen store alone and keeps a cache entry per store.
- Translations (`en`, `ka`, `ru`) for the page title, section headings, every stat, chart and table label on the Analytics page.

### Fixed
- The product and inventory widgets added every store together; they now follow the chosen store like the order widgets.
- The Analytics page and the top-products widget carry their own styles, so they render the same in an app whose Tailwind build does not scan the package views.
- The inventory table stays inside the screen on a phone.
- The orders chart accepts only the ranges it offers.

### Upgrading
The analytics widgets now have a public locked `$storeId` property. A subclass that declares its own `$storeId` has to drop it.

## [2.1.0] - 2026-07-16

### Fixed
- **Permission gating**: the DraftOrder, Fulfillment, Discount and Metafield resources now use `HasShopifyPermissions`, so they are hidden from users without `draft_orders.view`, `fulfillments.view`, `discounts.view` or `metafields.view`. Before this, every user could see them.
- **Analytics page**: now checks `analytics.view` through `canAccess()`.

### Changed
- `filament/filament` added to `require-dev` so resource and page gating is covered by the test suite, plus a Filament-free trait matrix test.

Backward compatible: a User model without `hasShopifyPermission()` keeps full access, as with the other eleven resources.

## [2.0.0] - 2026-06-12

A release focused on living alongside an admin panel that already has its own Order, Product, Customer or User resources.

### Added
- `shopify.filament.slug_prefix` config (default `'shopify'`) and a `HasShopifySlug` trait on all 15 Filament resources.
- `HasShopifyLabels` trait: singular, plural and navigation labels come from the package translations (`en`, `ka`, `ru`).
- Config-driven panel: per-key switches for `shopify.filament.resources`, `pages` and `widgets`, and a `navigation_group` override.
- `LaravelShopifySdk\Filament\ShopifyPanel::registerOn($panel)` for one-line registration in an `AdminPanelProvider`.

### Changed
- **Breaking:** SDK resources move from `/admin/orders`, `/admin/products` and so on to `/admin/shopify/orders`, `/admin/shopify/products`. Set `slug_prefix => null` to keep the v1 URLs.
- **Breaking:** the User, Role and Permission resources are off by default.
- Hard-coded English `$navigationLabel` strings removed from all resources.

### Upgrading from 1.x
1. `composer require giorgigrdzelidze/laravel-shopify-sdk:^2.0`
2. `php artisan vendor:publish --tag=shopify-config --force`
3. Replace manual resource registration with `ShopifyPanel::registerOn($panel)`.

## [1.7.1] - 2026-06-12

### Fixed
- DraftOrder, Fulfillment, Discount and Metafield resources now declare their navigation group as the `$navigationGroup` static property instead of a `getNavigationGroup()` method, so apps can override it. Defaults are unchanged.

## [1.7.0] - 2026-06-12

### Added
- Order sync now stores the full practical Admin API order: customer, shipping and billing addresses, shipping line, money breakdown (subtotal, shipping, tax, discounts, refunded, outstanding), tax lines, discount applications, fulfillments and refunds.
- Line items gain variant title, vendor, quantities, discounted and original totals, image, tax lines and discount allocations.

No schema change: new fields land in the existing `payload` JSON columns. Validated against Admin API 2026-01.

## [1.6.0] - 2026-06-09

### Changed
- Laravel 13 support: `laravel/framework` and the `illuminate/*` packages now accept `^12.0 || ^13.0`. No source changes were needed.

## [1.5.0] - 2026-04-22

### Security
- OAuth callback validates a session-based `state` parameter (CSRF protection).
- Shop domains are checked against a strict pattern after normalisation.
- GraphQL errors now throw `ShopifyApiException` instead of being swallowed, and are no longer retried.

### Added
- `WebhookHandlerInterface` and a config-based handler registry; `AppUninstalledHandler` ships as the first handler.
- `SyncCompleted` and `SyncFailed` events from `SyncRunner`.
- `shopify:webhooks:retry` command (`--store`, `--topic`, `--limit`, `--dry-run`).
- Test suite grows from 23 to 75 tests covering the GraphQL and REST clients, OAuth, webhooks, sync events and the retry command.

### Fixed
- REST pagination via the `Link` header (it previously returned `null`).
- API version fallback corrected from `2024-01` to `2026-04` in both clients.
- SQLite-compatible column changes in migrations.

### Changed
- Widget chart queries use one `GROUP BY` instead of a query per day.
- Redesigned Analytics page and Top Products widget.

## [1.4.0] - 2026-03-20

### Added
- Product Types and Product Tags with full CRUD and Shopify sync, including "Assign to Products", "Rename on Shopify" and "Sync from Products" actions.
- README: Artisan command reference and a five-minute setup guide.

## [1.3.0] - 2026-03-20

### Added
- Metafields: sync, push, update and delete for products, collections and customers.
- Discounts: sync and push discount codes and automatic discounts.
- Draft orders: sync, create, push, complete and send invoices.
- Fulfillments: sync fulfillments, fulfillment orders and tracking events.
- Commands: `shopify:sync:discounts`, `shopify:sync:draft-orders`, `shopify:sync:fulfillments`.

### Fixed
- GraphQL client sent an empty `variables` parameter on some mutations.

## [1.2.0] - 2026-03-20

### Added
- Collections: smart and custom collection sync, full CRUD, image upload and diff-based product sync back to Shopify.
- Product images: featured image and full image list synced from GraphQL.
- Roles and permissions: five default roles, 27 permissions, `HasShopifyRoles` trait and `shopify:assign-admin` command.

## [1.1.0] - 2026-03-19

### Added
- `shopify:setup` command, including the OAuth2 client credentials grant for 2026+ apps.
- Sync buttons on the Products, Orders and Customers pages, and a filtered order summary bar.

### Fixed
- Inventory sync uses the 2026 `quantities` field instead of the deprecated `available`; adds `on_hand` to `inventory_levels`.
- Variant inventory display, InventoryAlert and SyncHealth widgets, and empty product descriptions in the product view.

## [1.0.0] - 2026-03-19

First release: OAuth and token modes, GraphQL client with cursor pagination, rate limiting and retries, HMAC-verified webhooks, encrypted token storage, sync runner, Filament v5 resources and widgets, and English, Georgian and Russian translations.

[2.5.0]: https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/compare/v2.4.0...v2.5.0
[2.4.0]: https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/compare/v2.3.0...v2.4.0
[2.3.0]: https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/compare/v2.2.0...v2.3.0
[2.2.0]: https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/compare/v2.1.0...v2.2.0
[2.1.0]: https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/compare/v1.7.1...v2.0.0
[1.7.1]: https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/compare/v1.7.0...v1.7.1
[1.7.0]: https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/compare/v1.6.0...v1.7.0
[1.6.0]: https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/compare/v1.5.0...v1.6.0
[1.5.0]: https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/compare/v1.4.0...v1.5.0
[1.4.0]: https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/compare/v1.3.0...v1.4.0
[1.3.0]: https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/GiorgiGrdzelidze/laravel-shopify-sdk/releases/tag/v1.0.0
