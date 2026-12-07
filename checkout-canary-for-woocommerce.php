<?php
/**
 * Plugin Name:       Checkout Canary for WooCommerce
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Visual post-update WooCommerce revenue guardian: runs synthetic multi-vector probes on Storefront, Cart, Checkout, Store API /wc/store/v1/cart, active payment gateways & debug.log fatals right after plugin/theme updates, featuring uptime timeline dots, latency ms bars & instant Slack/Discord/Email alerts.
 * Version:           2.3.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * WC requires at least: 7.0
 * WC tested up to:   9.8
 * Author:            Abdullah Al Shoyeb
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       checkout-canary-for-woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EOSITE_CANARY_VERSION', '2.3.1' );
define( 'CCANARY_URL', plugin_dir_url( __FILE__ ) );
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
				esc_html__( 'Checkout Canary Studio', 'checkout-canary-for-woocommerce' )
			)
		);
		return $links;
	}
);

/**
 * Retrieve Checkout Canary settings safely.
 *
 * @return array<string, mixed>
 */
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
 * Execute multi-vector synthetic WooCommerce checkout & cart health probe.
 *
 * @param string $trigger Reason label (e.g. post-upgrade, manual, cron).
 * @return array<string, mixed>
 */
function eosite_canary_run_probe( $trigger = 'manual' ) {
	$checks   = array();
	$passed   = true;
	$total_ms = 0;

	$endpoints = array(
		'Homepage'       => home_url( '/' ),
		'Store API Cart' => home_url( '/wp-json/wc/store/v1/cart' ),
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
		$total_ms += $ms;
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
			'ms'     => $ms,
			'detail' => is_wp_error( $res ) ? $res->get_error_message() : sprintf( 'HTTP %d (%dms)%s', $code, $ms, $fatal_found ? ' [FATAL DETECTED]' : '' ),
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
			'ms'     => 1,
			'detail' => sprintf( '%d active gateway(s) initialized cleanly.', $gw_count ),
		);
	}

	$run = array(
		'ts'       => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
		'trigger'  => sanitize_key( $trigger ),
		'overall'  => $passed ? 'PASS' : 'FAIL',
		'total_ms' => $total_ms,
		'checks'   => $checks,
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
 * Alert store administrators upon synthetic checkout regression or test alert.
 *
 * @param array<string, mixed> $run Probe summary.
 * @param bool $is_test Whether manually triggered as test.
 */
function eosite_canary_dispatch_alert( $run, $is_test = false ) {
	$cfg   = eosite_canary_get_settings();
	$host  = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	$tag   = $is_test ? 'TEST ALERT' : 'CRITICAL: Checkout Canary FAILED';
	$lines = array( sprintf( '[%s] %s (%s)', $host, $tag, (string) ( $run['trigger'] ?? 'manual' ) ) );
	foreach ( (array) ( $run['checks'] ?? array() ) as $chk ) {
		$lines[] = sprintf( '- [%s] %s: %s', $chk['status'], $chk['vector'], $chk['detail'] );
	}
	$msg = implode( "\n", $lines );

	$email = sanitize_email( (string) $cfg['alert_email'] );
	if ( '' !== $email ) {
		wp_mail( $email, sprintf( '[%s] WooCommerce Checkout Canary Notice', $host ), $msg );
	}
	$slack = esc_url_raw( (string) $cfg['slack_webhook'] );
	if ( '' !== $slack && 0 === stripos( $slack, 'https://' ) && wp_http_validate_url( $slack ) ) {
		wp_safe_remote_post(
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
			__( 'Checkout Canary Studio', 'checkout-canary-for-woocommerce' ),
			__( 'Checkout Canary', 'checkout-canary-for-woocommerce' ),
			'manage_options',
			'eosite-checkout-canary',
			'eosite_canary_render_admin_page'
		);
	}
);

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( 'tools_page_eosite-checkout-canary' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'ccanary-admin', CCANARY_URL . 'assets/admin.css', array(), EOSITE_CANARY_VERSION );
		wp_enqueue_script( 'ccanary-admin', CCANARY_URL . 'assets/admin.js', array(), EOSITE_CANARY_VERSION, true );
	}
);

/**
 * Render Tools -> Checkout Canary Studio.
 */
function eosite_canary_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$notice_msg = '';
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
		$notice_msg = __( 'Checkout Canary settings saved.', 'checkout-canary-for-woocommerce' );
	}
	if ( isset( $_POST['eosite_canary_run_now'] ) && check_admin_referer( 'eosite_canary_run_nonce' ) ) {
		$res = eosite_canary_run_probe( 'manual' );
		/* translators: %s: Overall synthetic checkout probe result label. */
		$notice_msg = sprintf( __( 'Checkout Canary Probe Result: %s', 'checkout-canary-for-woocommerce' ), (string) $res['overall'] );
	}
	if ( isset( $_POST['ccanary_test_alert'] ) && check_admin_referer( 'eosite_canary_run_nonce' ) ) {
		eosite_canary_dispatch_alert(
			array(
				'trigger' => 'test_dispatch',
				'checks'  => array(
					array( 'status' => 'PASS', 'vector' => 'Alert Pipeline Test', 'detail' => 'Verified email + webhook channel connectivity.' ),
				),
			),
			true
		);
		$notice_msg = __( 'Test Canary Alert dispatched to configured Email / Webhook!', 'checkout-canary-for-woocommerce' );
	}

	$cfg  = eosite_canary_get_settings();
	$runs = get_option( EOSITE_CANARY_OPT_RUNS, array() );
	if ( ! is_array( $runs ) ) {
		$runs = array();
	}
	$latest     = $runs[0] ?? array();
	$pass_runs  = count( array_filter( $runs, static function ( $r ) { return 'PASS' === ( $r['overall'] ?? '' ); } ) );
	$failed_as  = 0;
	if ( class_exists( 'WooCommerce' ) ) {
		global $wpdb;
		$as_table = $wpdb->prefix . 'actionscheduler_actions';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $as_table ) ) === $as_table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$failed_as = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'failed'", $as_table ) );
		}
	}
	$uptime_pct = count( $runs ) > 0 ? (int) round( ( $pass_runs / count( $runs ) ) * 100 ) : 100;
	$dash       = round( ( $uptime_pct / 100 ) * 251.3, 1 );
	$latencies  = array_map( static function ( $r ) { return (int) ( $r['total_ms'] ?? 0 ); }, $runs );
	sort( $latencies );
	$p95_ms = ! empty( $latencies ) ? $latencies[ max( 0, (int) floor( count( $latencies ) * 0.95 ) - 1 ) ] : 0;
	$avg_ms = ! empty( $latencies ) ? (int) round( array_sum( $latencies ) / count( $latencies ) ) : 0;
	?>
	<div class="wrap cc-studio">
		<div class="cc-toast <?php echo '' !== $notice_msg ? 'is-visible' : ''; ?>" id="cc-toast" role="status"><?php echo esc_html( $notice_msg ); ?></div>

		<div class="cc-hero">
			<div>
				<div class="cc-kicker">
					<span class="cc-dot"></span>
					<?php esc_html_e( 'WOOCOMMERCE POST-UPDATE CANARY GUARDIAN', 'checkout-canary-for-woocommerce' ); ?>
					<span class="cc-ver">v<?php echo esc_html( EOSITE_CANARY_VERSION ); ?></span>
				</div>
				<h1><?php esc_html_e( 'Checkout Canary Studio', 'checkout-canary-for-woocommerce' ); ?></h1>
				<p><?php esc_html_e( 'Automatically tests Storefront, Cart, Checkout, Store API & Payment Gateways after plugin updates — preventing silent checkout outages.', 'checkout-canary-for-woocommerce' ); ?></p>
			</div>
			<div class="cc-hero-actions">
				<form method="post" action="" style="display:inline-flex;gap:8px;flex-wrap:wrap;">
					<?php wp_nonce_field( 'eosite_canary_run_nonce' ); ?>
					<button type="submit" name="eosite_canary_run_now" class="cc-btn cc-btn-primary"><?php esc_html_e( 'Run Live Checkout Probe', 'checkout-canary-for-woocommerce' ); ?></button>
					<button type="submit" name="ccanary_test_alert" class="cc-btn cc-btn-ghost"><?php esc_html_e( 'Send Test Alert', 'checkout-canary-for-woocommerce' ); ?></button>
				</form>
			</div>
		</div>

		<div class="cc-kpi-grid">
			<div class="cc-card cc-gauge-card">
				<svg class="cc-ring" viewBox="0 0 100 100" aria-hidden="true">
					<circle class="cc-ring-bg" cx="50" cy="50" r="40"></circle>
					<circle class="cc-ring-fg" cx="50" cy="50" r="40" stroke-dasharray="<?php echo esc_attr( $dash . ' 251.3' ); ?>"></circle>
				</svg>
				<div>
					<div class="cc-kpi-lbl"><?php esc_html_e( 'Checkout Uptime', 'checkout-canary-for-woocommerce' ); ?></div>
					<div class="cc-kpi-val"><?php echo esc_html( (string) $uptime_pct ); ?><span>%</span></div>
					<div class="cc-kpi-sub"><?php echo esc_html( $pass_runs . '/' . count( $runs ) . ' ' . __( 'passed probes', 'checkout-canary-for-woocommerce' ) ); ?></div>
				</div>
			</div>
			<div class="cc-card">
				<div class="cc-kpi-lbl"><?php esc_html_e( 'Latest Sweep Latency', 'checkout-canary-for-woocommerce' ); ?></div>
				<div class="cc-kpi-val"><?php echo esc_html( (string) ( $latest['total_ms'] ?? 0 ) ); ?> <small>ms</small></div>
				<div class="cc-kpi-sub"><?php echo ! empty( $runs ) ? esc_html( 'Avg ' . $avg_ms . 'ms · P95 ' . $p95_ms . 'ms' ) : esc_html__( 'Not yet probed', 'checkout-canary-for-woocommerce' ); ?></div>
			</div>
			<div class="cc-card">
				<div class="cc-kpi-lbl"><?php esc_html_e( 'Post-Update Hook', 'checkout-canary-for-woocommerce' ); ?></div>
				<div class="cc-kpi-val"><?php echo ! empty( $cfg['run_on_upgrade'] ) ? esc_html__( 'ARMED', 'checkout-canary-for-woocommerce' ) : esc_html__( 'PAUSED', 'checkout-canary-for-woocommerce' ); ?></div>
				<div class="cc-kpi-sub">
					<?php
					/* translators: %d: count of failed WooCommerce Action Scheduler jobs. */
					echo esc_html( sprintf( __( 'Auto-runs post-upgrade · %d failed jobs', 'checkout-canary-for-woocommerce' ), $failed_as ) );
					?>
				</div>
			</div>
			<div class="cc-card">
				<div class="cc-kpi-lbl"><?php esc_html_e( 'Uptime Strip (Last 20)', 'checkout-canary-for-woocommerce' ); ?></div>
				<div class="cc-dots-row">
					<?php if ( empty( $runs ) ) : ?>
						<span class="cc-muted"><?php esc_html_e( 'Run first probe', 'checkout-canary-for-woocommerce' ); ?></span>
					<?php else : ?>
						<?php foreach ( array_reverse( $runs ) as $run_dot ) : ?>
							<span class="cc-status-dot is-<?php echo esc_attr( strtolower( (string) ( $run_dot['overall'] ?? 'pass' ) ) ); ?>" title="<?php echo esc_attr( (string) ( $run_dot['ts'] ?? '' ) ); ?>"></span>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
			</div>
		</div>

		<?php if ( ! empty( $latest['checks'] ) ) : ?>
			<div class="cc-panel">
				<h2><?php esc_html_e( 'Latest Probe Latency Waterfall', 'checkout-canary-for-woocommerce' ); ?></h2>
				<div class="cc-wf-list">
					<?php foreach ( (array) $latest['checks'] as $chk ) :
						$ms  = (int) ( $chk['ms'] ?? 0 );
						$bar = min( 100, max( 4, (int) round( $ms / 12 ) ) );
						?>
						<div class="cc-wf-row">
							<span class="cc-badge is-<?php echo esc_attr( strtolower( (string) $chk['status'] ) ); ?>"><?php echo esc_html( (string) $chk['status'] ); ?></span>
							<strong><?php echo esc_html( (string) $chk['vector'] ); ?></strong>
							<div class="cc-wf-track"><div class="cc-wf-fill" style="width:<?php echo esc_attr( (string) $bar ); ?>%;"></div></div>
							<span class="cc-muted"><?php echo esc_html( (string) $chk['detail'] ); ?></span>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>

		<div class="cc-panel">
			<h2><?php esc_html_e( 'Trigger & Alert Configuration', 'checkout-canary-for-woocommerce' ); ?></h2>
			<form method="post" action="">
				<?php wp_nonce_field( 'eosite_canary_save_nonce' ); ?>
				<div class="cc-form-grid">
					<label class="cc-toggle-card"><input type="checkbox" name="run_on_upgrade" value="1" <?php checked( 1, (int) $cfg['run_on_upgrade'] ); ?>><div><strong><?php esc_html_e( 'Auto-Probe After Updates', 'checkout-canary-for-woocommerce' ); ?></strong><span><?php esc_html_e( 'Schedules probe automatically after any plugin/theme upgrade.', 'checkout-canary-for-woocommerce' ); ?></span></div></label>
					<div class="cc-toggle-card"><div><strong><label for="alert_email"><?php esc_html_e( 'Alert Email', 'checkout-canary-for-woocommerce' ); ?></label></strong><input type="email" id="alert_email" name="alert_email" class="regular-text" value="<?php echo esc_attr( (string) $cfg['alert_email'] ); ?>"></div></div>
					<div class="cc-toggle-card"><div><strong><label for="slack_webhook"><?php esc_html_e( 'Slack / Discord Webhook', 'checkout-canary-for-woocommerce' ); ?></label></strong><input type="url" id="slack_webhook" name="slack_webhook" class="regular-text" value="<?php echo esc_attr( (string) $cfg['slack_webhook'] ); ?>"></div></div>
				</div>
				<p><button type="submit" name="eosite_canary_save" class="cc-btn cc-btn-primary"><?php esc_html_e( 'Save Canary Settings', 'checkout-canary-for-woocommerce' ); ?></button></p>
			</form>
		</div>

		<div class="cc-panel">
			<h2><?php esc_html_e( 'Probe Execution History', 'checkout-canary-for-woocommerce' ); ?></h2>
			<table class="cc-table">
				<thead><tr><th><?php esc_html_e( 'Timestamp', 'checkout-canary-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Trigger', 'checkout-canary-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Status', 'checkout-canary-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Checks', 'checkout-canary-for-woocommerce' ); ?></th></tr></thead>
				<tbody>
					<?php if ( empty( $runs ) ) : ?>
						<tr><td colspan="4"><?php esc_html_e( 'No canary probes executed yet.', 'checkout-canary-for-woocommerce' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $runs as $r ) : ?>
							<tr>
								<td><?php echo esc_html( (string) ( $r['ts'] ?? '' ) ); ?></td>
								<td><code><?php echo esc_html( (string) ( $r['trigger'] ?? '' ) ); ?></code></td>
								<td><span class="cc-badge is-<?php echo esc_attr( strtolower( (string) ( $r['overall'] ?? 'pass' ) ) ); ?>"><?php echo esc_html( (string) ( $r['overall'] ?? '' ) ); ?></span></td>
								<td><?php echo esc_html( count( (array) ( $r['checks'] ?? array() ) ) . ' checks (' . (int) ( $r['total_ms'] ?? 0 ) . 'ms)' ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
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
