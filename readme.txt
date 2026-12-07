=== Checkout Canary for WooCommerce ===
Contributors: abdullahalshoyeb
Tags: woocommerce, checkout monitor, uptime monitor, store health, hpos
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Post-update WooCommerce checkout uptime guardian: probes Storefront, Cart, Checkout, Store API & Action Scheduler failed jobs with instant alerts.

== Description ==

**Checkout Canary for WooCommerce** guards store revenue right after plugin or theme updates by executing synthetic multi-vector probes across your Storefront, Cart, Checkout, Store API (`/wc/store/v1/cart`), active Payment Gateways, Action Scheduler failed job queue, and PHP fatal error logs.

### Key Features

* **Automatic Post-Update Canary Sweeps:** Schedules a non-blocking verification sweep seconds after any plugin or theme update.
* **Latency Waterfall & Last-20 Timeline Dots:** Visualizes response timing in milliseconds per checkout vector alongside an instant uptime percentage gauge.
* **Action Scheduler Failed Queue Visibility:** Surfaces stuck or failed WooCommerce Action Scheduler jobs cleanly in the Studio KPI deck.
* **HPOS & Blocks Compatible Alerts:** Dispatches instant failure notifications via Email, Slack, or Discord webhooks with a 1-click **Send Test Alert** check.

== Installation ==

1. Upload `checkout-canary-for-woocommerce.zip` via **Plugins -> Add New -> Upload Plugin** and activate.
2. Open **Tools -> Checkout Canary** to run a live probe or test alert dispatch.

== Changelog ==

= 2.3.1 =
* Enforced wp_safe_remote_post with wp_http_validate_url on Slack alert webhooks and added i18n translator comments.

= 2.3.0 =
* Added Mean & P95 checkout probe latency calculations in the Studio KPI summary.

= 2.2.0 =
* Added WP-Admin mobile & tablet responsiveness (`<= 782px`) across KPI cards, probe waterfall rows, and alert tables.

= 2.1.0 =
* Added failed WooCommerce Action Scheduler job counter in Checkout Canary Studio KPI deck.

= 2.0.0 =
* Visual Studio dashboard with SVG Uptime Ring, Last-20 Run timeline strip, latency waterfall bars, and 1-click Test Alert dispatch.
