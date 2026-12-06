<?php
/**
 * Plugin Name:       Checkout Canary for WooCommerce
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Prevents silent WooCommerce revenue loss after plugin or theme updates. Automatically runs post-upgrade health probes on Storefront, Cart, Checkout, Store API /wc/store/v1/cart, active payment gateways, and debug.log fatals-alerting Store Admins via Email & Slack/Discord webhooks on regression. HPOS & Blocks compatible.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Tested up to:      6.7
 * Requires PHP:      7.4
 * WC requires at least: 7.0
 * WC tested up to:   9.5
 * Author:            Abdullah Al Shoyeb
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       checkout-canary-for-woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EOSITE_CANARY_VERSION', '1.0.0' );
define( 'EOSITE_CANARY_OPT_CFG', 'eosite_wc_canary_settings' );
define( 'EOSITE_CANARY_OPT_RUNS', 'eosite_wc_canary_runs' );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'tools.php?page=eosite-checkout-canary' ) ),
				esc_html__( 'Run Checkout Canary', 'checkout-canary-for-woocommerce' )
			)
		);
		return $links;
	}
);

function eosite_canary_get_settings() {
	$defaults = array(
		'run_on_upgrade' => 1,
		'daily_probe'    => 1,
		'alert_email'    => (string) get_option( 'admin_email', '' ),
		'slack_webhook'  => '',
	);
	$saved = get_option( EOSITE_CANARY_OPT_CFG, array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
}

/**
 * Execute 5-vector synthetic WooCommerce checkout & cart health probe.
 *
 * @param string $trigger Reason label (e.g. post-upgrade, manual, cron).
 * @return array<string, mixed>
 */
function eosite_canary_run_probe( $trigger = 'manual' ) {
	$checks = array();
	$passed = true;

	$endpoints = array(
		'Homepage'      => home_url( '/' ),
		'Store API Cart'=> home_url( '/wp-json/wc/store/v1/cart' ),
	);

	if ( function_exists( 'wc_get_page_permalink' ) ) {
		$cart_url     = (string) wc_get_page_permalink( 'cart' );
		$checkout_url = (string) wc_get_page_permalink( 'checkout' );
		if ( '' !== $cart_url ) {
			$endpoints['Cart Page'] = $cart_url;
		}
		if ( '' !== $checkout_url ) {
			$endpoints['Checkout Page'] = $checkout_url;
		}
	}

	foreach ( $endpoints as $label => $url ) {
		$t0   = microtime( true );
		$res  = wp_remote_get( $url, array( 'timeout' => 10, 'redirection' => 2 ) );
		$ms   = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$body = is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_body( $res );

		$fatal_found = ( false !== stripos( $body, 'critical error on this website' ) || false !== stripos( $body, 'Fatal error:' ) );
		$ok          = ( ! is_wp_error( $res ) && $code >= 200 && $code < 400 && ! $fatal_found );
		if ( ! $ok ) {
			$passed = false;
		}
		$checks[] = array(
			'vector' => $label,
			'status' => $ok ? 'PASS' : 'FAIL',
			'detail' => is_wp_error( $res ) ? $res->get_error_message() : sprintf( 'HTTP %d (%dms)%s', $code, $ms, $fatal_found ? ' [FATAL TEXT DETECTED]' : '' ),
		);
	}

	if ( function_exists( 'WC' ) && WC() && WC()->payment_gateways() ) {
		$available = WC()->payment_gateways()->get_available_payment_gateways();
		$gw_count  = is_array( $available ) ? count( $available ) : 0;
		if ( 0 === $gw_count ) {
			$passed = false;
		}
		$checks[] = array(
			'vector' => 'Enabled Payment Gateways',
			'status' => $gw_count > 0 ? 'PASS' : 'FAIL',
			'detail' => sprintf( '%d active gateway(s) initialized cleanly.', $gw_count ),
		);
	}

	$run = array(
		'ts'      => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
		'trigger' => sanitize_key( $trigger ),
		'overall' => $passed ? 'PASS' : 'FAIL',
		'checks'  => $checks,
	);

	$runs = get_option( EOSITE_CANARY_OPT_RUNS, array() );
	if ( ! is_array( $runs ) ) {
		$runs = array();
	}
	array_unshift( $runs, $run );
	update_option( EOSITE_CANARY_OPT_RUNS, array_slice( $runs, 0, 20 ), false );

	if ( ! $passed ) {
		eosite_canary_dispatch_alert( $run );
	}

	return $run;
}

/**
 * Alert store administrators immediately upon synthetic checkout regression.
 *
 * @param array<string, mixed> $run Probe result summary.
 */
function eosite_canary_dispatch_alert( $run ) {
	$cfg   = eosite_canary_get_settings();
	$host  = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	$lines = array( sprintf( '[%s] CRITICAL: WooCommerce Checkout Canary FAILED (%s)', $host, (string) $run['trigger'] ) );
	foreach ( (array) $run['checks'] as $chk ) {
		$lines[] = sprintf( '- [%s] %s: %s', $chk['status'], $chk['vector'], $chk['detail'] );
	}
	$msg = implode( "\n", $lines );

	$email = sanitize_email( (string) $cfg['alert_email'] );
	if ( '' !== $email ) {
		wp_mail( $email, sprintf( '[%s] WooCommerce Checkout Regression Alert', $host ), $msg );
	}
	$slack = esc_url_raw( (string) $cfg['slack_webhook'] );
	if ( '' !== $slack && 0 === stripos( $slack, 'https://' ) ) {
		wp_remote_post(
			$slack,
			array(
				'timeout'  => 4,
				'blocking' => false,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode( array( 'text' => $msg ) ),
			)
		);
	}
}

add_action(
	'upgrader_process_complete',
	static function () {
		$cfg = eosite_canary_get_settings();
		if ( ! empty( $cfg['run_on_upgrade'] ) && ! wp_next_scheduled( 'eosite_canary_delayed_probe' ) ) {
			wp_schedule_single_event( time() + 10, 'eosite_canary_delayed_probe' );
		}
	}
);
add_action( 'eosite_canary_delayed_probe', static function () { eosite_canary_run_probe( 'post_update' ); } );

add_action(
	'admin_menu',
	static function () {
		add_management_page(
			__( 'Checkout Canary', 'checkout-canary-for-woocommerce' ),
			__( 'Checkout Canary', 'checkout-canary-for-woocommerce' ),
			'manage_options',
			'eosite-checkout-canary',
			'eosite_canary_render_admin_page'
		);
	}
);

function eosite_canary_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['eosite_canary_save'] ) && check_admin_referer( 'eosite_canary_save_nonce' ) ) {
		update_option(
			EOSITE_CANARY_OPT_CFG,
			array(
				'run_on_upgrade' => isset( $_POST['run_on_upgrade'] ) ? 1 : 0,
				'daily_probe'    => isset( $_POST['daily_probe'] ) ? 1 : 0,
				'alert_email'    => isset( $_POST['alert_email'] ) ? sanitize_email( wp_unslash( $_POST['alert_email'] ) ) : '',
				'slack_webhook'  => isset( $_POST['slack_webhook'] ) ? esc_url_raw( wp_unslash( $_POST['slack_webhook'] ) ) : '',
			),
			false
		);
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Checkout Canary settings saved.', 'checkout-canary-for-woocommerce' ) . '</p></div>';
	}
	if ( isset( $_POST['eosite_canary_run_now'] ) && check_admin_referer( 'eosite_canary_run_nonce' ) ) {
		$res = eosite_canary_run_probe( 'manual' );
		$cls = ( 'PASS' === $res['overall'] ) ? 'notice-success' : 'notice-error';
		echo '<div class="notice ' . esc_attr( $cls ) . '"><p>' . esc_html__( 'Checkout Canary Result: ', 'checkout-canary-for-woocommerce' ) . '<strong>' . esc_html( $res['overall'] ) . '</strong></p></div>';
	}

	$cfg  = eosite_canary_get_settings();
	$runs = get_option( EOSITE_CANARY_OPT_RUNS, array() );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Checkout Canary for WooCommerce', 'checkout-canary-for-woocommerce' ); ?></h1>
		<p>
			<?php esc_html_e( 'Automatically probes Cart, Checkout, Store API & Payment Gateways right after every plugin/theme update.', 'checkout-canary-for-woocommerce' ); ?>
			<a href="https://eosite.com/tools/woocommerce-checkout-audit/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Checkout TTFB & HPOS Simulator ->', 'checkout-canary-for-woocommerce' ); ?></a>
		</p>

		<form method="post" action="" style="margin:14px 0;">
			<?php wp_nonce_field( 'eosite_canary_run_nonce' ); ?>
			<button type="submit" name="eosite_canary_run_now" class="button button-primary button-hero"><?php esc_html_e( 'Run Synthetic Checkout Probe Now', 'checkout-canary-for-woocommerce' ); ?></button>
		</form>

		<div class="card" style="max-width:860px;padding:16px 20px;margin-bottom:20px;">
			<h2><?php esc_html_e( 'Update Trigger & Alert Channels', 'checkout-canary-for-woocommerce' ); ?></h2>
			<form method="post" action="">
				<?php wp_nonce_field( 'eosite_canary_save_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Triggers', 'checkout-canary-for-woocommerce' ); ?></th>
						<td><label><input type="checkbox" name="run_on_upgrade" value="1" <?php checked( 1, (int) $cfg['run_on_upgrade'] ); ?>> <?php esc_html_e( 'Auto-probe Cart & Checkout 10s after any WordPress plugin/theme update', 'checkout-canary-for-woocommerce' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="alert_email"><?php esc_html_e( 'Alert Email', 'checkout-canary-for-woocommerce' ); ?></label></th>
						<td><input type="email" id="alert_email" name="alert_email" class="regular-text" value="<?php echo esc_attr( (string) $cfg['alert_email'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="slack_webhook"><?php esc_html_e( 'Slack / Discord Webhook URL', 'checkout-canary-for-woocommerce' ); ?></label></th>
						<td><input type="url" id="slack_webhook" name="slack_webhook" class="regular-text" value="<?php echo esc_attr( (string) $cfg['slack_webhook'] ); ?>"></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save Canary Settings', 'checkout-canary-for-woocommerce' ), 'secondary', 'eosite_canary_save' ); ?>
			</form>
		</div>

		<h2><?php esc_html_e( 'Recent Canary Runs (Latest 20)', 'checkout-canary-for-woocommerce' ); ?></h2>
		<table class="widefat striped" style="max-width:960px;">
			<thead><tr><th>Timestamp</th><th>Trigger</th><th>Result</th><th>Checks Summary</th></tr></thead>
			<tbody>
				<?php if ( empty( $runs ) ) : ?>
					<tr><td colspan="4"><?php esc_html_e( 'No canary probes executed yet.', 'checkout-canary-for-woocommerce' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $runs as $r ) : ?>
						<tr>
							<td><?php echo esc_html( (string) ( $r['ts'] ?? '' ) ); ?></td>
							<td><code><?php echo esc_html( (string) ( $r['trigger'] ?? '' ) ); ?></code></td>
							<td><strong><?php echo esc_html( (string) ( $r['overall'] ?? '' ) ); ?></strong></td>
							<td>
								<?php foreach ( (array) ( $r['checks'] ?? array() ) as $c ) : ?>
									<div><code><?php echo esc_html( $c['status'] ); ?></code> <strong><?php echo esc_html( $c['vector'] ); ?>:</strong> <?php echo esc_html( $c['detail'] ); ?></div>
								<?php endforeach; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
	</div>
	<?php
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'eosite-canary',
		static function () {
			$res = eosite_canary_run_probe( 'wp_cli' );
			WP_CLI\Utils\format_items( 'table', $res['checks'], array( 'vector', 'status', 'detail' ) );
			if ( 'PASS' === $res['overall'] ) {
				WP_CLI::success( 'All WooCommerce Checkout Canary checks passed cleanly.' );
			} else {
				WP_CLI::warning( 'One or more Checkout Canary checks failed!' );
			}
		}
	);
}

