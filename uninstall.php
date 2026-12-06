<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'eosite_canary_delayed_probe' );
delete_option( 'eosite_wc_canary_settings' );
delete_option( 'eosite_wc_canary_runs' );

