=== EOSITE StoreProbe Monitor for WooCommerce ===
Contributors: abdullahalshoyeb
Tags: woocommerce, checkout monitor, uptime, store api, action scheduler
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.6.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Synthetic WooCommerce Cart, Checkout, Store API JSON, Payment Gateway & Action Scheduler health monitor with Dashboard widget & Slack/Discord alerts.

== Description ==

**EOSITE StoreProbe Monitor for WooCommerce** catches silent e-commerce checkout regressions before shoppers abandon carts. Standard HTTP uptime pingers only check whether your homepage returns `200 OK`—completely missing broken WooCommerce Checkout pages, Store API JSON errors, misconfigured payment gateways, or stalled Action Scheduler queues.

StoreProbe runs non-destructive 5-point synthetic storefront probes on a configurable WP-Cron schedule, displays your real-time checkout health score on the WP-Admin Dashboard, tracks response latency across 30 runs, and dispatches instant outage notifications to **Slack**, **Discord**, or **Email**.

### Ideal Use Cases

* **High-Volume WooCommerce Stores:** Verify automatically every hour that shoppers can render Cart and Checkout (both Classic shortcodes and WooCommerce Checkout Blocks) without PHP fatal errors or missing checkout containers.
* **Post-Update & Deployment Verification:** Run a 1-click probe (or `wp eosite-wcsp run --alert` from CI/CD) immediately after updating WooCommerce, payment gateway extensions, or caching rules.
* **Agency Retainer Care Plans:** Monitor multiple WooCommerce client storefronts with instant Slack or Discord incident alerts and live Site Health status reporting.
* **Action Scheduler Reliability:** Catch failed background order, subscription renewal, or webhook jobs accumulating inside Action Scheduler before they impact fulfillment.

### Key Capabilities

* **WP-Admin Dashboard Checkout Health Widget (New in 2.5.0):** See your latest Checkout Health Score (`0–100`), average latency in milliseconds, pass/fail breakdown, and last probe timestamp directly on the WordPress Dashboard home screen (`EOSITE StoreProbe WC Health`).
* **6-Point Synthetic Storefront Probe:** Runs read-only `wp_safe_remote_get()` checks covering:
  1. **Cart Endpoint Reachability** (HTTP status, latency, fatal-error scan).
  2. **Checkout Endpoint & DOM Integrity** (validates classic `woocommerce-checkout` form or Checkout Blocks markers plus fatal PHP error scanning).
  3. **Store API Cart JSON Schema** (dynamically calls `rest_url( 'wc/store/v1/cart' )` and validates `items` + `totals` keys cleanly on both pretty and plain permalinks).
  4. **Active Payment Gateways Check** (verifies at least one enabled gateway is ready to accept orders).
  5. **Action Scheduler Queue Health** (monitors `action_scheduler_failed` backlog inside `wp_actionscheduler_actions`).
  6. **Cache & Cookie Isolation Check (New in 2.6.0):** Optional `check_cache_isolation` check inspecting `Cache-Control`, `Vary`, and public CDN cache `HIT` headers on Store API & Cart endpoints.
* **Settings JSON Blueprint Export / Import (New in 2.6.0):** Export StoreProbe schedule, thresholds, and alert configs cleanly as JSON (with optional webhook secret masking) and import blueprints across staging/production stores while preserving existing secrets.
* **Scheduled WP-Cron Monitoring:** Run automated background checks `hourly`, `twicedaily`, or `daily` directly from **Tools -> StoreProbe WC**.
* **Smart Slack, Discord & Email Outage Alerts:** Automatically detects Discord (`discord.com/api/webhooks`) vs. Slack (`hooks.slack.com`) incoming webhook URLs to emit properly structured `content` or `text` JSON payloads, complete with a 1-click **Send Test Alert** button.
* **30-Run Latency Sparkline & Site Health Integration:** Visualize checkout response time trends via an inline SVG sparkline, inspect historical probe logs, and surface store health inside **Tools -> Site Health**.
* **HPOS & Cart/Checkout Blocks Compatible + WP-CLI:** Declares full WooCommerce High-Performance Order Storage (`custom_order_tables`) and `cart_checkout_blocks` compatibility, uses WordPress `Requires Plugins: woocommerce`, and includes WP-CLI commands.

### WP-CLI & REST API Reference

Run an immediate synthetic checkout probe from SSH or post-deploy pipelines:

`wp eosite-wcsp run`
`wp eosite-wcsp run --alert`

Authenticated admin REST routes live under `eosite-wcsp/v1` (`/settings`, `/run`, `/test-alert`, `/export-settings`, `/import-settings`).

== External services ==

By default, StoreProbe only queries your own site URLs (`Cart`, `Checkout`, and `wc/store/v1/cart`). It transmits data to an external service **only if** an administrator explicitly enters an optional Slack, Discord, or custom Incoming Webhook URL in **Tools -> StoreProbe WC -> Schedule & Alerts**.

* **What data is sent:** Store hostname, overall health score (0–100), average latency in ms, and failing check names/HTTP status codes. No customer PII, order details, or payment information is ever transmitted.
* **When data is sent:** When a scheduled probe fails/degrades, or when you click **Send Test Alert**.
* **Service provider policies:** [Slack Privacy Policy](https://slack.com/trust/privacy/privacy-policy) / [Slack Terms](https://slack.com/terms-of-service) and [Discord Privacy Policy](https://discord.com/privacy) / [Discord Terms](https://discord.com/terms).

== Installation ==

1. Ensure **WooCommerce** is installed and active.
2. Upload the `eosite-storeprobe-for-woocommerce` folder to `/wp-content/plugins/` or install the ZIP via **Plugins -> Add New -> Upload Plugin**.
3. Activate and open **Tools -> StoreProbe WC**.
4. Click **Run Synthetic Probe Now** to baseline your store, configure your WP-Cron schedule (`hourly`, `twicedaily`, or `daily`), and optionally add a Slack, Discord, or email alert destination.

== Frequently Asked Questions ==

= Does StoreProbe place fake orders, send customer emails, or charge credit cards? =
No. Every probe is 100% read-only: non-destructive HTTP GET checks against your public Cart, Checkout, and Store API Cart endpoints paired with local PHP checks for enabled payment gateways and Action Scheduler failed jobs.

= Does StoreProbe work with WooCommerce HPOS and Cart/Checkout Blocks? =
Yes. StoreProbe declares full compatibility with `custom_order_tables` (HPOS) and `cart_checkout_blocks`, and explicitly validates both classic `[woocommerce_checkout]` templates and Gutenberg Checkout Block DOM markers.

= Does it work on WordPress sites using plain permalinks or installed in a subdirectory? =
Yes. Store API Cart checks resolve dynamically via WordPress core `rest_url( 'wc/store/v1/cart' )` rather than hardcoding `/wp-json/`.

= How do Slack and Discord webhook payloads work? =
Simply paste either a Slack Incoming Webhook URL or a Discord Webhook URL into the **Slack / Discord Webhook URL** field. StoreProbe detects the host automatically and dispatches `{"content": "..."}` for Discord or `{"text": "..."}` for Slack via `wp_safe_remote_post()`.

= Does StoreProbe load any CSS or JavaScript on my storefront? =
Never. All Studio CSS and JS assets enqueue strictly on `tools_page_eosite-storeprobe-for-woocommerce` inside WP-Admin, adding zero frontend weight.

= Who can view the EOSITE StoreProbe WC Health Dashboard widget? =
Only store administrators with `manage_options` capability see the dashboard widget and can execute probes or modify alert settings.

= Can I trigger probes from GitHub Actions or deployment scripts? =
Yes. Execute `wp eosite-wcsp run --alert` via WP-CLI right after deploying theme, plugin, or WooCommerce updates to verify checkout integrity automatically.

= What happens when I uninstall StoreProbe? =
Uninstalling cleanly unschedules `eosite_wcsp_cron_probe` and removes all `eosite_wcsp_*` database options.

== Screenshots ==

1. EOSITE StoreProbe Studio dashboard with Checkout Health score ring, average latency KPI, and 5-point subsystem check table.
2. WP-Cron probe schedule settings and Slack, Discord & email outage alert configuration.
3. 30-run checkout latency sparkline and historical audit log.
4. Site Health integration reporting WooCommerce Checkout Health score and average response latency.

== Changelog ==

= 2.6.0 =
* Added optional 6th synthetic probe check (**Cache & Cookie Isolation**) via `wp_safe_remote_get()` verifying non-cacheable `Cache-Control`, `Vary`, and absence of public CDN cache `HIT` headers on Cart and Store API endpoints.
* Added Settings JSON Blueprint Export/Import (`GET /eosite-wcsp/v1/export-settings` & `POST /eosite-wcsp/v1/import-settings`) plus Studio UI with optional webhook URL masking and non-empty secret preservation.

= 2.5.0 =
* Added **EOSITE StoreProbe WC Health** WP-Admin Dashboard Widget (`wp_dashboard_setup`) showing live Checkout Health Score, average latency, and quick jump to the probe studio.
* Expanded WordPress.org SEO documentation, WP-CLI automation reference, and FAQs; verified full WordPress 7.1 + PHP 8.3 Plugin Check compliance.

= 2.4.0 =
* Re-architected as modular **EOSITE StoreProbe Monitor for WooCommerce** (`eosite-storeprobe-for-woocommerce`) with unified `eosite_wcsp_` prefixing, `Requires Plugins: woocommerce` header, and REST API (`eosite-wcsp/v1`).
* Wired live WP-Cron scheduling (`hourly`, `twicedaily`, `daily`, `off`) with UI controls, replaced hardcoded `/wp-json/` URLs with `rest_url( 'wc/store/v1/cart' )`, added Store API JSON schema validation, Action Scheduler failed job checks, and dual Slack (`text`) / Discord (`content`) webhook support.
* Migrated all outbound HTTP calls to `wp_safe_remote_get()` and `wp_safe_remote_post()` with `wp_http_validate_url()`.

= 2.3.0 =
* Initial synthetic Cart/Checkout/Store API probe with HPOS compatibility and Site Health test.

== Upgrade Notice ==

= 2.6.0 =
Adds optional 6th Cache & Cookie Isolation synthetic probe check plus JSON Settings Blueprint Export/Import with secret masking.

= 2.5.0 =
Adds the EOSITE StoreProbe WC Health WP-Admin Dashboard Widget for instant checkout monitoring right on your WordPress Dashboard plus full WordPress 7.1 compatibility.
