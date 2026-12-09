# EOSITE StoreProbe Monitor for WooCommerce

[![Plugin CI](https://github.com/shoyebjhd/eosite-wc-checkout-canary/actions/workflows/ci.yml/badge.svg)](https://github.com/shoyebjhd/eosite-wc-checkout-canary/actions/workflows/ci.yml)
![WordPress 6.2–7.2](https://img.shields.io/badge/WordPress-6.2%E2%80%937.2-21759b?style=flat-square)
![PHP 7.4–8.3](https://img.shields.io/badge/PHP-7.4%E2%80%938.3-777bb4?style=flat-square)
![License GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-10b981?style=flat-square)
![Release v2.6.0](https://img.shields.io/badge/Release-v2.6.0-6366f1?style=flat-square)

6-point synthetic WooCommerce health monitor validating Cart, Checkout Blocks, Store API, Gateways, Action Scheduler & CDN cache isolation.

- **Direct WordPress Install ZIP (v2.6.0):** [eosite-storeprobe-for-woocommerce.zip](https://github.com/shoyebjhd/eosite-wc-checkout-canary/releases/latest/download/eosite-storeprobe-for-woocommerce.zip)
- **Try Live in Browser (WordPress Playground):** [Launch Interactive Demo](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/shoyebjhd/eosite-wc-checkout-canary/main/.wordpress-org/blueprints/blueprint.json)
- **EOSITE Open-Source Hub & Companion Tools:** [https://eosite.com/open-source/#eosite-storeprobe-for-woocommerce](https://eosite.com/open-source/#eosite-storeprobe-for-woocommerce)
- **Plugin Slug / Text Domain:** `eosite-storeprobe-for-woocommerce`
- **Author:** [Abdullah Al Shoyeb](https://eosite.com/about/) (`@abdullahalshoyeb` / `@shoyebjhd`)

## Highlights in v2.6.0

- 6-point synthetic storefront probe including Cart & Store API Cache/Cookie Isolation check + JSON Blueprint Export/Import
- WP Dashboard Health Widget, scheduled WP-Cron cadence, latency sparkline, Site Health test, and Slack/Discord/email alerts
- GitHub Actions PHP 7.4–8.3 CI + CORS-safe WordPress Playground (`git:directory`) live demo blueprint
- WordPress 7.2 + PHP 8.3 verified: 0 PCP errors, 0 warnings

## Quick Installation

1. Download the ready-to-install ZIP from the [Latest Release](https://github.com/shoyebjhd/eosite-wc-checkout-canary/releases/latest/download/eosite-storeprobe-for-woocommerce.zip).
2. In your WordPress Admin, open **Plugins -> Add New -> Upload Plugin**.
3. Upload `eosite-storeprobe-for-woocommerce.zip`, click **Install Now**, and activate.

For full documentation, FAQs, WP-CLI commands, and External Services disclosures, see [`readme.txt`](./readme.txt).

## License

Licensed under the [GNU General Public License v2 or later](https://www.gnu.org/licenses/gpl-2.0.html).
