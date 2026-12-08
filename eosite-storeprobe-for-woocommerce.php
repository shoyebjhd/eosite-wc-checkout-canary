<?php
/**
 * Plugin Name:       EOSITE StoreProbe Monitor for WooCommerce
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Synthetic WooCommerce Cart, Checkout, Store API JSON, Payment Gateway, and Action Scheduler health monitor with scheduled WP-Cron probes, latency sparkline, Site Health integration, and Slack, Discord & email outage alerts.
 * Version:           2.6.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Abdullah Al Shoyeb
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eosite-storeprobe-for-woocommerce
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EOSITE_WCSP_VERSION', '2.6.0' );
define( 'EOSITE_WCSP_PATH', plugin_dir_path( __FILE__ ) );
define( 'EOSITE_WCSP_URL', plugin_dir_url( __FILE__ ) );
define( 'EOSITE_WCSP_BASENAME', plugin_basename( __FILE__ ) );
define( 'EOSITE_WCSP_OPT_CFG', 'eosite_wcsp_settings' );
define( 'EOSITE_WCSP_OPT_HISTORY', 'eosite_wcsp_probe_history' );

require_once EOSITE_WCSP_PATH . 'includes/class-eosite-wcsp-probe.php';
require_once EOSITE_WCSP_PATH . 'includes/class-eosite-wcsp-rest.php';
require_once EOSITE_WCSP_PATH . 'includes/class-eosite-wcsp-admin.php';
require_once EOSITE_WCSP_PATH . 'includes/class-eosite-wcsp-cli.php';

/**
 * Declare WooCommerce HPOS and Cart/Checkout Blocks compatibility.
 */
function eosite_wcsp_declare_wc_compat() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'eosite_wcsp_declare_wc_compat' );

/**
 * Retrieve StoreProbe settings merged with defaults.
 *
 * @return array<string, mixed>
 */
function eosite_wcsp_get_settings() {
	return Eosite_Wcsp_Probe::get_settings();
}

/**
 * Activation hook: seed settings and schedule initial WP-Cron probe if enabled.
 */
function eosite_wcsp_activate() {
	$defaults = Eosite_Wcsp_Probe::get_default_settings();
	if ( false === get_option( EOSITE_WCSP_OPT_CFG, false ) ) {
		add_option( EOSITE_WCSP_OPT_CFG, $defaults, '', false );
	}
	Eosite_Wcsp_Probe::sync_cron_schedule( Eosite_Wcsp_Probe::get_settings() );
}
register_activation_hook( __FILE__, 'eosite_wcsp_activate' );

/**
 * Deactivation hook: unschedule cron cleanly.
 */
function eosite_wcsp_deactivate() {
	wp_clear_scheduled_hook( 'eosite_wcsp_scheduled_probe' );
}
register_deactivation_hook( __FILE__, 'eosite_wcsp_deactivate' );

/**
 * Boot StoreProbe modules.
 */
function eosite_wcsp_boot() {
	Eosite_Wcsp_Probe::init();
	Eosite_Wcsp_Rest::init();
	if ( is_admin() ) {
		Eosite_Wcsp_Admin::init();
	}
	Eosite_Wcsp_Cli::init();
}
add_action( 'plugins_loaded', 'eosite_wcsp_boot' );
