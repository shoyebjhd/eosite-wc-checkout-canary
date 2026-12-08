# EOSITE StoreProbe Monitor for WooCommerce

![WordPress 6.2–7.1](https://img.shields.io/badge/WordPress-6.2%E2%80%937.1-21759b?style=flat-square)
![PHP 7.4–8.3](https://img.shields.io/badge/PHP-7.4%E2%80%938.3-777bb4?style=flat-square)
![License GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-10b981?style=flat-square)
![Release v2.5.0](https://img.shields.io/badge/Release-v2.5.0-6366f1?style=flat-square)

Synthetic WooCommerce Cart, Checkout, Store API JSON, Payment Gateway & Action Scheduler health monitor with Dashboard widget & Slack/Discord alerts.

- **Direct WordPress Install ZIP (v2.5.0):** [eosite-storeprobe-for-woocommerce.zip](https://github.com/shoyebjhd/eosite-wc-checkout-canary/releases/latest/download/eosite-storeprobe-for-woocommerce.zip)
- **EOSITE Open-Source Hub & Companion Tools:** [https://eosite.com/open-source/#eosite-storeprobe-for-woocommerce](https://eosite.com/open-source/#eosite-storeprobe-for-woocommerce)
- **Plugin Slug / Text Domain:** `eosite-storeprobe-for-woocommerce`
- **Author:** [Abdullah Al Shoyeb](https://eosite.com/about/) (`@abdullahalshoyeb` / `@shoyebjhd`)

## Highlights in v2.5.0

- New in v2.5.0: **EOSITE StoreProbe WC Health** WP-Admin Dashboard Widget displaying live checkout health score and latency
- 5-point synthetic storefront probe (Cart, Classic/Blocks Checkout, dynamic `rest_url('wc/store/v1/cart')` JSON validation, Payment Gateways, Action Scheduler failed jobs)
- Scheduled WP-Cron cadence, 30-run latency sparkline, dual Slack/Discord + email alerts, HPOS/Blocks compatibility, and WP-CLI (`wp eosite-wcsp run --alert`)
- WordPress 7.1 + PHP 8.3 verified: 0 PCP errors, 0 warnings

## Quick Installation

1. Download the ready-to-install ZIP from the [Latest Release](https://github.com/shoyebjhd/eosite-wc-checkout-canary/releases/latest/download/eosite-storeprobe-for-woocommerce.zip).
2. In your WordPress Admin, open **Plugins -> Add New -> Upload Plugin**.
3. Upload `eosite-storeprobe-for-woocommerce.zip`, click **Install Now**, and activate.

For full documentation, FAQs, WP-CLI commands, and External Services disclosures, see [`readme.txt`](./readme.txt).

## License

Licensed under the [GNU General Public License v2 or later](https://www.gnu.org/licenses/gpl-2.0.html).
