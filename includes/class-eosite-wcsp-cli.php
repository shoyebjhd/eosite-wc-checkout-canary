<?php
/**
 * WP-CLI commands for EOSITE StoreProbe Monitor for WooCommerce.
 *
 * @package Eosite_StoreProbe_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Eosite_Wcsp_Cli
 */
class Eosite_Wcsp_Cli {

	/**
	 * Register WP-CLI commands.
	 */
	public static function init() {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			WP_CLI::add_command( 'eosite-wcsp', __CLASS__ );
		}
	}

	/**
	 * Run the 6-point WooCommerce synthetic checkout probe immediately.
	 *
	 * ## OPTIONS
	 * [--alert]
	 * : Dispatch configured Slack/Discord/email alert if probe fails or degrades.
	 *
	 * ## EXAMPLES
	 *     wp eosite-wcsp run --alert
	 *
	 * @param array<int, string>   $args       Positional args.
	 * @param array<string, mixed> $assoc_args Named flags.
	 */
	public function run( $args, $assoc_args ) {
		$alert = ! empty( $assoc_args['alert'] );
		$run   = Eosite_Wcsp_Probe::run_probe( $alert );

		WP_CLI::log( sprintf( 'EOSITE StoreProbe v%s | Overall: %s | Score: %d/100 | Avg Latency: %dms', EOSITE_WCSP_VERSION, strtoupper( (string) $run['overall'] ), absint( $run['score'] ), absint( $run['avg_latency'] ) ) );
		foreach ( (array) $run['checks'] as $c ) {
			WP_CLI::log( sprintf( '  [%s] %s — %s', strtoupper( (string) $c['status'] ), (string) $c['label'], (string) $c['message'] ) );
		}
		if ( 'fail' === $run['overall'] ) {
			WP_CLI::error( 'One or more WooCommerce checkout checks failed.' );
		}
		WP_CLI::success( 'Checkout probe completed.' );
	}
}
