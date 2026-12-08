<?php
/**
 * Uninstall cleanup for EOSITE StoreProbe Monitor for WooCommerce.
 *
 * @package Eosite_StoreProbe_For_WooCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'eosite_wcsp_scheduled_probe' );
delete_option( 'eosite_wcsp_settings' );
delete_option( 'eosite_wcsp_probe_history' );
