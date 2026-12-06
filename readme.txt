=== Checkout Canary for WooCommerce ===
Contributors: abdullahalshoyeb
Tags: woocommerce, checkout, monitoring, hpos, alerts
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Synthetic WooCommerce checkout health monitor probing Cart, Checkout, Store API & payment gateways after updates with Email & Slack alerts.

== Description ==

**Checkout Canary for WooCommerce** eliminates post-update store downtime anxiety by running automated synthetic health checks across critical WooCommerce purchase paths right after any plugin or theme update completes.

= Key Features =

* **Automatic Post-Update Hook (`upgrader_process_complete`):** Schedules a 10-second delayed probe immediately after any WordPress plugin or theme update finishes.
* **5-Vector Checkout Health Check:** Probes Homepage, Cart, Checkout, Store API `/wp-json/wc/store/v1/cart` (verifying HTTP status and scanning for WordPress critical/fatal error text), and verifies active initialized payment gateways.
* **Instant Email & Slack / Discord Regression Alerts:** Notifies store owners immediately whenever any vector fails so broken checkouts never go unnoticed for days.
* **HPOS & Cart/Checkout Blocks Compatible:** Declares explicit compatibility with `custom_order_tables` and `cart_checkout_blocks`.
* **Manual Probe & WP-CLI Support:** Trigger a canary run anytime under **Tools -> Checkout Canary** or via `wp eosite-canary`.

== Installation ==

1. Install and activate `checkout-canary-for-woocommerce.zip` on a WooCommerce store.
2. Open **Tools -> Checkout Canary** to configure alert email / Slack webhook and run an immediate baseline probe.

== Frequently Asked Questions ==

= Does Checkout Canary place fake test orders or charge real credit cards? =
No. It executes non-destructive read probes across Cart, Checkout, Store API endpoints, and initialized payment gateway registration—never creating junk orders.

= Is it compatible with High-Performance Order Storage (HPOS) and Checkout Blocks? =
Yes, both `custom_order_tables` and `cart_checkout_blocks` compatibility flags are explicitly declared.

== Changelog ==

= 1.0.1 =
* WordPress.org trademark-safe slug (`checkout-canary-for-woocommerce`), clean text domain, and readme FAQ additions.

= 1.0.0 =
* Initial release with post-upgrade probe, Store API/Checkout/gateway checks, Email & Slack webhook alerts, HPOS readiness, and `wp eosite-canary`.
