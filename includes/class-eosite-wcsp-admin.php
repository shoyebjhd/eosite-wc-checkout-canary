<?php
/**
 * Admin Studio UI for EOSITE StoreProbe Monitor for WooCommerce.
 *
 * @package Eosite_StoreProbe_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Eosite_Wcsp_Admin
 */
class Eosite_Wcsp_Admin {

	/**
	 * Hook into WP Admin.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register_dashboard_widget' ) );
		add_filter( 'plugin_action_links_' . EOSITE_WCSP_BASENAME, array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Register compact WooCommerce Checkout Health widget on WP-Admin Dashboard.
	 */
	public static function register_dashboard_widget() {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'eosite_wcsp_dashboard_widget',
			__( 'EOSITE StoreProbe — Checkout Health', 'eosite-storeprobe-for-woocommerce' ),
			array( __CLASS__, 'render_dashboard_widget' )
		);
	}

	/**
	 * Render Dashboard widget summary cleanly.
	 */
	public static function render_dashboard_widget() {
		$history = get_option( EOSITE_WCSP_OPT_HISTORY, array() );
		$latest  = is_array( $history ) && ! empty( $history[0] ) ? $history[0] : null;
		$url     = admin_url( 'tools.php?page=eosite-storeprobe-for-woocommerce' );
		if ( ! $latest ) {
			echo '<p>' . esc_html__( 'No synthetic checkout probe recorded yet.', 'eosite-storeprobe-for-woocommerce' ) . '</p>';
		} else {
			echo '<p><strong>' . esc_html__( 'Score:', 'eosite-storeprobe-for-woocommerce' ) . '</strong> ' . absint( $latest['score'] ) . '/100 &middot; ';
			echo '<strong>' . esc_html__( 'Avg Latency:', 'eosite-storeprobe-for-woocommerce' ) . '</strong> ' . absint( $latest['avg_latency'] ) . ' ms &middot; ';
			echo '<strong>' . esc_html__( 'Status:', 'eosite-storeprobe-for-woocommerce' ) . '</strong> ' . esc_html( strtoupper( (string) $latest['overall'] ) ) . '</p>';
		}
		echo '<p><a class="button button-secondary" href="' . esc_url( $url ) . '">' . esc_html__( 'Open StoreProbe Studio', 'eosite-storeprobe-for-woocommerce' ) . '</a></p>';
	}

	/**
	 * Register submenu under Tools (or WooCommerce when available).
	 */
	public static function register_menu() {
		$cap = current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
		add_management_page(
			__( 'EOSITE StoreProbe', 'eosite-storeprobe-for-woocommerce' ),
			__( 'StoreProbe WC', 'eosite-storeprobe-for-woocommerce' ),
			$cap,
			'eosite-storeprobe-for-woocommerce',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Add Studio action link on Plugins list.
	 *
	 * @param array<int, string> $links Existing links.
	 * @return array<int, string>
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'tools.php?page=eosite-storeprobe-for-woocommerce' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Open Studio', 'eosite-storeprobe-for-woocommerce' ) . '</a>' );
		return $links;
	}

	/**
	 * Enqueue Studio CSS & JS strictly on this page.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function enqueue_assets( $hook ) {
		if ( 'tools_page_eosite-storeprobe-for-woocommerce' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'eosite-wcsp-admin', EOSITE_WCSP_URL . 'assets/admin.css', array(), EOSITE_WCSP_VERSION );
		wp_enqueue_script( 'eosite-wcsp-admin', EOSITE_WCSP_URL . 'assets/admin.js', array(), EOSITE_WCSP_VERSION, true );

		wp_localize_script(
			'eosite-wcsp-admin',
			'eositeWcspData',
			array(
				'restUrl' => esc_url_raw( rest_url( 'eosite-wcsp/v1/' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => array(
					'running'      => __( 'Running synthetic WooCommerce probe...', 'eosite-storeprobe-for-woocommerce' ),
					'done'         => __( 'Synthetic probe complete.', 'eosite-storeprobe-for-woocommerce' ),
					'saved'        => __( 'Schedule & alert settings saved.', 'eosite-storeprobe-for-woocommerce' ),
					'alertSent'    => __( 'Test alert dispatched.', 'eosite-storeprobe-for-woocommerce' ),
					'exported'     => __( 'Settings blueprint exported as JSON.', 'eosite-storeprobe-for-woocommerce' ),
					'imported'     => __( 'Settings blueprint imported & applied.', 'eosite-storeprobe-for-woocommerce' ),
					'invalidJson'  => __( 'Please provide valid StoreProbe blueprint JSON.', 'eosite-storeprobe-for-woocommerce' ),
					'error'        => __( 'Request failed. Please retry.', 'eosite-storeprobe-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Build SVG polyline points for latency trend sparkline.
	 *
	 * @param array<int, array<string, mixed>> $history Probe history array.
	 * @return string
	 */
	private static function build_sparkline_points( $history ) {
		if ( empty( $history ) ) {
			return '';
		}
		$ordered = array_reverse( array_slice( $history, 0, 20 ) );
		$vals    = array();
		foreach ( $ordered as $h ) {
			$vals[] = max( 1, (int) ( $h['avg_latency'] ?? 0 ) );
		}
		$max = max( $vals );
		$n   = count( $vals );
		$pts = array();
		foreach ( $vals as $i => $v ) {
			$x     = $n > 1 ? round( ( $i / ( $n - 1 ) ) * 320 + 10, 1 ) : 170;
			$y     = round( 56 - ( ( $v / max( 1, $max ) ) * 44 ), 1 );
			$pts[] = $x . ',' . $y;
		}
		return implode( ' ', $pts );
	}

	/**
	 * Render Studio v2 UI.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cfg       = Eosite_Wcsp_Probe::get_settings();
		$history   = get_option( EOSITE_WCSP_OPT_HISTORY, array() );
		$history   = is_array( $history ) ? $history : array();
		$latest    = ! empty( $history[0] ) ? $history[0] : null;
		$next_cron = wp_next_scheduled( 'eosite_wcsp_scheduled_probe' );
		$score     = $latest ? absint( $latest['score'] ) : 0;
		$circ      = 176;
		$offset    = $latest ? (int) round( $circ * ( 1 - ( $score / 100 ) ) ) : $circ;
		$tone      = ! $latest ? '' : ( $score >= 85 ? '' : ( $score >= 60 ? 'eosite-wcsp-tone-warn' : 'eosite-wcsp-tone-crit' ) );
		$spark_pts = self::build_sparkline_points( $history );
		?>
		<div class="wrap eosite-wcsp-studio">
			<div class="eosite-wcsp-hero">
				<div>
					<div class="eosite-wcsp-kicker">
						<span class="eosite-wcsp-dot"></span>
						<span><?php esc_html_e( 'EOSITE WOOCOMMERCE RELIABILITY STUDIO', 'eosite-storeprobe-for-woocommerce' ); ?></span>
						<span class="eosite-wcsp-ver">v<?php echo esc_html( EOSITE_WCSP_VERSION ); ?></span>
					</div>
					<h1><?php esc_html_e( 'EOSITE StoreProbe Monitor for WooCommerce', 'eosite-storeprobe-for-woocommerce' ); ?></h1>
					<p><?php esc_html_e( 'Catch broken carts, checkout fatal errors, malformed Store API responses, missing payment gateways, and Action Scheduler backlogs before shoppers abandon checkout.', 'eosite-storeprobe-for-woocommerce' ); ?></p>
				</div>
				<div class="eosite-wcsp-hero-actions">
					<button type="button" class="eosite-wcsp-btn eosite-wcsp-btn-ghost" id="eosite-wcsp-test-alert-btn"><?php esc_html_e( 'Send Test Alert', 'eosite-storeprobe-for-woocommerce' ); ?></button>
					<button type="button" class="eosite-wcsp-btn eosite-wcsp-btn-primary" id="eosite-wcsp-run-btn"><?php esc_html_e( 'Run Synthetic Probe Now', 'eosite-storeprobe-for-woocommerce' ); ?></button>
				</div>
			</div>

			<div class="eosite-wcsp-checklist">
				<div class="eosite-wcsp-step <?php echo $latest ? 'is-done' : ''; ?>">
					<span class="eosite-wcsp-step-num">1</span>
					<div>
						<strong><?php esc_html_e( 'Run Baseline Synthetic Probe', 'eosite-storeprobe-for-woocommerce' ); ?></strong>
						<span><?php esc_html_e( 'Validates Cart, Checkout, Store API JSON, Gateways, Action Scheduler & Cache Isolation.', 'eosite-storeprobe-for-woocommerce' ); ?></span>
					</div>
				</div>
				<div class="eosite-wcsp-step <?php echo 'off' !== $cfg['probe_schedule'] ? 'is-done' : ''; ?>">
					<span class="eosite-wcsp-step-num">2</span>
					<div>
						<strong><?php esc_html_e( 'Schedule Automated Cron Probes', 'eosite-storeprobe-for-woocommerce' ); ?></strong>
						<span><?php esc_html_e( 'Run hourly, twice-daily, or daily background verification.', 'eosite-storeprobe-for-woocommerce' ); ?></span>
					</div>
				</div>
				<div class="eosite-wcsp-step <?php echo ( ! empty( $cfg['alert_email'] ) || ! empty( $cfg['alert_webhook_url'] ) ) ? 'is-done' : ''; ?>">
					<span class="eosite-wcsp-step-num">3</span>
					<div>
						<strong><?php esc_html_e( 'Wire Slack, Discord or Email Alerts', 'eosite-storeprobe-for-woocommerce' ); ?></strong>
						<span><?php esc_html_e( 'Auto-detects Discord content vs Slack text webhook payloads.', 'eosite-storeprobe-for-woocommerce' ); ?></span>
					</div>
				</div>
			</div>

			<div class="eosite-wcsp-kpi-grid">
				<div class="eosite-wcsp-card eosite-wcsp-gauge-card <?php echo esc_attr( $tone ); ?>">
					<svg class="eosite-wcsp-ring" viewBox="0 0 68 68" aria-hidden="true">
						<circle class="eosite-wcsp-ring-bg" cx="34" cy="34" r="28"></circle>
						<circle class="eosite-wcsp-ring-fg" cx="34" cy="34" r="28" stroke-dasharray="<?php echo esc_attr( (string) $circ ); ?>" stroke-dashoffset="<?php echo esc_attr( (string) $offset ); ?>"></circle>
					</svg>
					<div>
						<div class="eosite-wcsp-kpi-lbl"><?php esc_html_e( 'Checkout Health Score', 'eosite-storeprobe-for-woocommerce' ); ?></div>
						<div class="eosite-wcsp-kpi-val" id="eosite-wcsp-kpi-score"><?php echo $latest ? absint( $score ) : '--'; ?><span>/100</span></div>
						<div class="eosite-wcsp-kpi-sub"><?php echo $latest ? esc_html( (string) $latest['time'] . ' UTC' ) : esc_html__( 'Run probe to measure', 'eosite-storeprobe-for-woocommerce' ); ?></div>
					</div>
				</div>
				<div class="eosite-wcsp-card">
					<div class="eosite-wcsp-kpi-lbl"><?php esc_html_e( 'Avg Storefront Latency', 'eosite-storeprobe-for-woocommerce' ); ?></div>
					<div class="eosite-wcsp-kpi-val" id="eosite-wcsp-kpi-latency"><?php echo $latest ? absint( $latest['avg_latency'] ) : '--'; ?><span>ms</span></div>
					<div class="eosite-wcsp-kpi-sub">
						<?php
						printf(
							/* translators: %d: warning threshold ms */
							esc_html__( 'Warn threshold: %dms', 'eosite-storeprobe-for-woocommerce' ),
							absint( $cfg['latency_warn_ms'] )
						);
						?>
					</div>
				</div>
				<div class="eosite-wcsp-card">
					<div class="eosite-wcsp-kpi-lbl"><?php esc_html_e( 'Cron Cadence', 'eosite-storeprobe-for-woocommerce' ); ?></div>
					<div class="eosite-wcsp-kpi-val"><?php echo esc_html( ucfirst( (string) $cfg['probe_schedule'] ) ); ?></div>
					<div class="eosite-wcsp-kpi-sub">
						<?php
						echo $next_cron
							? esc_html( gmdate( 'Y-m-d H:i', (int) $next_cron ) . ' UTC' )
							: esc_html__( 'Scheduled checks paused', 'eosite-storeprobe-for-woocommerce' );
						?>
					</div>
				</div>
				<div class="eosite-wcsp-card">
					<div class="eosite-wcsp-kpi-lbl"><?php esc_html_e( 'Probes Recorded', 'eosite-storeprobe-for-woocommerce' ); ?></div>
					<div class="eosite-wcsp-kpi-val"><?php echo count( $history ); ?></div>
					<div class="eosite-wcsp-kpi-sub"><?php esc_html_e( 'HPOS & Checkout Blocks compatible', 'eosite-storeprobe-for-woocommerce' ); ?></div>
				</div>
			</div>

			<div class="eosite-wcsp-tabs" role="tablist">
				<button type="button" class="eosite-wcsp-tab is-active" data-tab="live" role="tab" aria-selected="true"><?php esc_html_e( 'Live 6-Point Probe', 'eosite-storeprobe-for-woocommerce' ); ?></button>
				<button type="button" class="eosite-wcsp-tab" data-tab="alerts" role="tab" aria-selected="false"><?php esc_html_e( 'Schedule & Alerts', 'eosite-storeprobe-for-woocommerce' ); ?></button>
				<button type="button" class="eosite-wcsp-tab" data-tab="history" role="tab" aria-selected="false"><?php esc_html_e( 'Latency Trend & History', 'eosite-storeprobe-for-woocommerce' ); ?></button>
			</div>

			<section class="eosite-wcsp-tab-pane is-active" data-pane="live">
				<div class="eosite-wcsp-panel">
					<div class="eosite-wcsp-panel-head">
						<h2><?php esc_html_e( 'Latest WooCommerce Synthetic Check Breakdown', 'eosite-storeprobe-for-woocommerce' ); ?></h2>
					</div>
					<div class="eosite-wcsp-table-wrap">
						<table class="eosite-wcsp-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Subsystem', 'eosite-storeprobe-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Target', 'eosite-storeprobe-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Latency', 'eosite-storeprobe-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Status', 'eosite-storeprobe-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Diagnostic Detail', 'eosite-storeprobe-for-woocommerce' ); ?></th>
								</tr>
							</thead>
							<tbody id="eosite-wcsp-checks-body">
								<?php if ( empty( $latest ) || empty( $latest['checks'] ) ) : ?>
									<tr><td colspan="5"><?php esc_html_e( 'No probe has been executed yet. Click "Run Synthetic Probe Now" to test your storefront.', 'eosite-storeprobe-for-woocommerce' ); ?></td></tr>
								<?php else : ?>
									<?php foreach ( (array) $latest['checks'] as $chk ) : ?>
										<tr>
											<td><strong><?php echo esc_html( (string) $chk['label'] ); ?></strong></td>
											<td><code><?php echo esc_html( (string) $chk['url'] ); ?></code></td>
											<td><?php echo ! empty( $chk['latency_ms'] ) ? esc_html( absint( $chk['latency_ms'] ) . ' ms' ) : '—'; ?></td>
											<td>
												<span class="eosite-wcsp-pill <?php echo 'pass' === $chk['status'] ? 'is-good' : ( 'fail' === $chk['status'] ? 'is-crit' : 'is-warn' ); ?>">
													<?php echo esc_html( strtoupper( (string) $chk['status'] ) ); ?>
												</span>
											</td>
											<td><?php echo esc_html( (string) $chk['message'] ); ?></td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>
			</section>

			<section class="eosite-wcsp-tab-pane" data-pane="alerts">
				<div class="eosite-wcsp-two-col">
					<div class="eosite-wcsp-panel">
						<div class="eosite-wcsp-panel-head">
							<h2><?php esc_html_e( 'WP-Cron Schedule & Thresholds', 'eosite-storeprobe-for-woocommerce' ); ?></h2>
						</div>
						<div class="eosite-wcsp-form">
							<label>
								<span><?php esc_html_e( 'Automated Probe Cadence', 'eosite-storeprobe-for-woocommerce' ); ?></span>
								<select id="eosite-wcsp-schedule">
									<option value="off" <?php selected( $cfg['probe_schedule'], 'off' ); ?>><?php esc_html_e( 'Manual Only (Disabled)', 'eosite-storeprobe-for-woocommerce' ); ?></option>
									<option value="hourly" <?php selected( $cfg['probe_schedule'], 'hourly' ); ?>><?php esc_html_e( 'Hourly', 'eosite-storeprobe-for-woocommerce' ); ?></option>
									<option value="twicedaily" <?php selected( $cfg['probe_schedule'], 'twicedaily' ); ?>><?php esc_html_e( 'Twice Daily', 'eosite-storeprobe-for-woocommerce' ); ?></option>
									<option value="daily" <?php selected( $cfg['probe_schedule'], 'daily' ); ?>><?php esc_html_e( 'Daily (Recommended)', 'eosite-storeprobe-for-woocommerce' ); ?></option>
								</select>
							</label>
							<label>
								<span><?php esc_html_e( 'Slow Response Warning Threshold (ms)', 'eosite-storeprobe-for-woocommerce' ); ?></span>
								<input type="number" id="eosite-wcsp-latency-warn" min="300" max="15000" value="<?php echo absint( $cfg['latency_warn_ms'] ); ?>">
							</label>
							<label>
								<span><?php esc_html_e( 'Action Scheduler Failed Jobs Alert Threshold', 'eosite-storeprobe-for-woocommerce' ); ?></span>
								<input type="number" id="eosite-wcsp-max-failed" min="1" max="1000" value="<?php echo absint( $cfg['max_failed_actions'] ); ?>">
							</label>
							<label class="eosite-wcsp-inline-check">
								<input type="checkbox" id="eosite-wcsp-cache-isolation" <?php checked( ! empty( $cfg['check_cache_isolation'] ) ); ?>>
								<span><?php esc_html_e( 'Enable 6th probe check: Cache/Cookie Isolation & Currency Vary on Cart/Store API', 'eosite-storeprobe-for-woocommerce' ); ?></span>
							</label>
						</div>
					</div>

					<div class="eosite-wcsp-panel">
						<div class="eosite-wcsp-panel-head">
							<h2><?php esc_html_e( 'Outage Alert Channels (Slack, Discord & Email)', 'eosite-storeprobe-for-woocommerce' ); ?></h2>
						</div>
						<div class="eosite-wcsp-form">
							<label>
								<span><?php esc_html_e( 'Alert Email Address (optional)', 'eosite-storeprobe-for-woocommerce' ); ?></span>
								<input type="email" id="eosite-wcsp-email" value="<?php echo esc_attr( (string) $cfg['alert_email'] ); ?>" placeholder="ops@example.com">
							</label>
							<label>
								<span><?php esc_html_e( 'Slack or Discord Incoming Webhook URL (optional)', 'eosite-storeprobe-for-woocommerce' ); ?></span>
								<input type="url" id="eosite-wcsp-webhook" value="<?php echo esc_attr( (string) $cfg['alert_webhook_url'] ); ?>" placeholder="https://hooks.slack.com/services/... or https://discord.com/api/webhooks/...">
							</label>
							<label class="eosite-wcsp-inline-check">
								<input type="checkbox" id="eosite-wcsp-alert-degraded" <?php checked( ! empty( $cfg['alert_on_degraded'] ) ); ?>>
								<span><?php esc_html_e( 'Send alerts on WARN (slow latency / backlog) in addition to FAIL', 'eosite-storeprobe-for-woocommerce' ); ?></span>
							</label>
							<button type="button" class="eosite-wcsp-btn eosite-wcsp-btn-primary" id="eosite-wcsp-save-btn"><?php esc_html_e( 'Save Schedule & Alert Settings', 'eosite-storeprobe-for-woocommerce' ); ?></button>
						</div>
					</div>
				</div>

				<div class="eosite-wcsp-panel eosite-wcsp-blueprint-panel">
					<div class="eosite-wcsp-panel-head">
						<h2><?php esc_html_e( 'Settings Blueprint (JSON Export / Import)', 'eosite-storeprobe-for-woocommerce' ); ?></h2>
					</div>
					<div class="eosite-wcsp-two-col">
						<div class="eosite-wcsp-form">
							<label class="eosite-wcsp-inline-check">
								<input type="checkbox" id="eosite-wcsp-mask-export" checked="checked">
								<span><?php esc_html_e( 'Mask Slack/Discord webhook URL on export (preserves existing secret on re-import)', 'eosite-storeprobe-for-woocommerce' ); ?></span>
							</label>
							<div>
								<button type="button" class="eosite-wcsp-btn eosite-wcsp-btn-primary" id="eosite-wcsp-export-btn"><?php esc_html_e( 'Export Blueprint JSON', 'eosite-storeprobe-for-woocommerce' ); ?></button>
							</div>
						</div>
						<div class="eosite-wcsp-form">
							<label>
								<span><?php esc_html_e( 'Load Blueprint JSON File or Paste JSON Below', 'eosite-storeprobe-for-woocommerce' ); ?></span>
								<input type="file" id="eosite-wcsp-import-file" accept=".json,application/json">
							</label>
							<textarea rows="4" id="eosite-wcsp-import-json" placeholder='{"settings":{"probe_schedule":"hourly","check_cache_isolation":true}}'></textarea>
							<div>
								<button type="button" class="eosite-wcsp-btn eosite-wcsp-btn-primary" id="eosite-wcsp-import-btn"><?php esc_html_e( 'Import Blueprint JSON', 'eosite-storeprobe-for-woocommerce' ); ?></button>
							</div>
						</div>
					</div>
				</div>
			</section>

			<section class="eosite-wcsp-tab-pane" data-pane="history">
				<div class="eosite-wcsp-panel">
					<div class="eosite-wcsp-panel-head">
						<h2><?php esc_html_e( 'Latency Trend Sparkline & Probe History (Last 30 Runs)', 'eosite-storeprobe-for-woocommerce' ); ?></h2>
					</div>
					<?php if ( '' !== $spark_pts ) : ?>
						<svg class="eosite-wcsp-sparkline" viewBox="0 0 340 64" aria-label="<?php esc_attr_e( 'Average checkout probe latency trend', 'eosite-storeprobe-for-woocommerce' ); ?>">
							<polyline fill="none" stroke="#4f46e5" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" points="<?php echo esc_attr( $spark_pts ); ?>"></polyline>
						</svg>
					<?php endif; ?>
					<div class="eosite-wcsp-table-wrap">
						<table class="eosite-wcsp-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'UTC Timestamp', 'eosite-storeprobe-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Overall', 'eosite-storeprobe-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Score', 'eosite-storeprobe-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Avg Latency', 'eosite-storeprobe-for-woocommerce' ); ?></th>
								</tr>
							</thead>
							<tbody id="eosite-wcsp-history-body">
								<?php if ( empty( $history ) ) : ?>
									<tr><td colspan="4"><?php esc_html_e( 'No historical runs logged yet.', 'eosite-storeprobe-for-woocommerce' ); ?></td></tr>
								<?php else : ?>
									<?php foreach ( $history as $h ) : ?>
										<tr>
											<td><code><?php echo esc_html( (string) ( $h['time'] ?? '' ) ); ?></code></td>
											<td><span class="eosite-wcsp-pill <?php echo 'pass' === $h['overall'] ? 'is-good' : ( 'fail' === $h['overall'] ? 'is-crit' : 'is-warn' ); ?>"><?php echo esc_html( strtoupper( (string) $h['overall'] ) ); ?></span></td>
											<td><?php echo absint( $h['score'] ); ?>/100</td>
											<td><?php echo absint( $h['avg_latency'] ); ?> ms</td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>
			</section>

			<div class="eosite-wcsp-toast" id="eosite-wcsp-toast" role="status" aria-live="polite"></div>
		</div>
		<?php
	}
}
