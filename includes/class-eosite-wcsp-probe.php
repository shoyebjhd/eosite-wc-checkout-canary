<?php
/**
 * Synthetic WooCommerce Cart, Checkout, Store API, Gateway & Action Scheduler Probe Engine.
 *
 * @package Eosite_StoreProbe_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Eosite_Wcsp_Probe
 */
class Eosite_Wcsp_Probe {

	/**
	 * Sentinel used when masking webhook secrets in exported JSON blueprints.
	 */
	const MASKED_SECRET = '***MASKED***';

	/**
	 * Default configuration values.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_settings() {
		return array(
			'probe_schedule'        => 'daily',
			'latency_warn_ms'       => 2500,
			'alert_email'           => '',
			'alert_webhook_url'     => '',
			'alert_on_degraded'     => true,
			'max_failed_actions'    => 25,
			'check_cache_isolation' => true,
		);
	}

	/**
	 * Fetch settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings() {
		$saved = get_option( EOSITE_WCSP_OPT_CFG, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::get_default_settings() );
	}

	/**
	 * Sanitize incoming settings payload.
	 *
	 * @param array<string, mixed>      $input    Raw payload.
	 * @param array<string, mixed>|null $existing Optional existing settings used to preserve masked secrets.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $input, $existing = null ) {
		$defaults = self::get_default_settings();
		$in       = is_array( $input ) ? $input : array();
		$out      = $defaults;

		$sched                 = isset( $in['probe_schedule'] ) ? sanitize_key( (string) $in['probe_schedule'] ) : 'daily';
		$out['probe_schedule'] = in_array( $sched, array( 'off', 'hourly', 'twicedaily', 'daily' ), true ) ? $sched : 'daily';

		$lat                    = isset( $in['latency_warn_ms'] ) ? absint( $in['latency_warn_ms'] ) : 2500;
		$out['latency_warn_ms'] = max( 300, min( 15000, $lat ) );

		$email              = isset( $in['alert_email'] ) ? sanitize_email( trim( (string) $in['alert_email'] ) ) : '';
		$out['alert_email'] = is_email( $email ) ? $email : '';

		$raw_hook_input = isset( $in['alert_webhook_url'] ) ? trim( (string) $in['alert_webhook_url'] ) : '';
		if ( self::MASKED_SECRET === $raw_hook_input && is_array( $existing ) && ! empty( $existing['alert_webhook_url'] ) ) {
			$out['alert_webhook_url'] = (string) $existing['alert_webhook_url'];
		} else {
			$webhook_raw = esc_url_raw( $raw_hook_input );
			if ( '' !== $webhook_raw && wp_http_validate_url( $webhook_raw ) ) {
				$out['alert_webhook_url'] = $webhook_raw;
			} else {
				$out['alert_webhook_url'] = '';
			}
		}

		$out['alert_on_degraded']     = ! empty( $in['alert_on_degraded'] );
		$max_failed                   = isset( $in['max_failed_actions'] ) ? absint( $in['max_failed_actions'] ) : 25;
		$out['max_failed_actions']    = max( 1, min( 1000, $max_failed ) );
		$out['check_cache_isolation'] = array_key_exists( 'check_cache_isolation', $in ) ? ! empty( $in['check_cache_isolation'] ) : true;

		return $out;
	}

	/**
	 * Build JSON-ready settings blueprint with optional webhook secret masking.
	 *
	 * @param bool $mask_secrets Whether to mask alert_webhook_url when non-empty.
	 * @return array<string, mixed>
	 */
	public static function export_blueprint( $mask_secrets = true ) {
		$cfg = self::get_settings();
		if ( $mask_secrets && ! empty( $cfg['alert_webhook_url'] ) ) {
			$cfg['alert_webhook_url'] = self::MASKED_SECRET;
		}
		return array(
			'plugin'      => 'eosite-storeprobe-for-woocommerce',
			'version'     => EOSITE_WCSP_VERSION,
			'exported_at' => gmdate( 'c' ),
			'masked'      => (bool) $mask_secrets,
			'settings'    => $cfg,
		);
	}

	/**
	 * Synchronize WP-Cron schedule with saved settings.
	 *
	 * @param array<string, mixed> $cfg Plugin settings.
	 */
	public static function sync_cron_schedule( $cfg ) {
		$recurrence = isset( $cfg['probe_schedule'] ) ? (string) $cfg['probe_schedule'] : 'off';
		wp_clear_scheduled_hook( 'eosite_wcsp_scheduled_probe' );
		if ( in_array( $recurrence, array( 'hourly', 'twicedaily', 'daily' ), true ) ) {
			wp_schedule_event( time() + 300, $recurrence, 'eosite_wcsp_scheduled_probe' );
		}
	}

	/**
	 * Register runtime hooks (WP-Cron & Site Health).
	 */
	public static function init() {
		add_action( 'eosite_wcsp_scheduled_probe', array( __CLASS__, 'run_scheduled_probe' ) );
		add_filter( 'site_status_tests', array( __CLASS__, 'register_site_health_test' ) );
	}

	/**
	 * WP-Cron handler: run full probe and dispatch alerts on failure or degradation.
	 *
	 * @return array<string, mixed>
	 */
	public static function run_scheduled_probe() {
		return self::run_probe( true );
	}

	/**
	 * Probe a single storefront URL using wp_safe_remote_get() and measure latency & integrity markers.
	 *
	 * @param string             $label          Check title.
	 * @param string             $url            Endpoint URL.
	 * @param array<int, string> $expect_any     Optional substring markers (at least one expected when non-empty).
	 * @param bool               $expect_wc_json Whether to validate WooCommerce Store API Cart JSON keys.
	 * @return array<string, mixed>
	 */
	public static function probe_endpoint( $label, $url, $expect_any = array(), $expect_wc_json = false ) {
		$cfg = self::get_settings();
		if ( '' === $url ) {
			return array(
				'label'      => $label,
				'url'        => '',
				'status'     => 'fail',
				'http_code'  => 0,
				'latency_ms' => 0,
				'message'    => __( 'Page or endpoint URL is not configured.', 'eosite-storeprobe-for-woocommerce' ),
			);
		}

		$start = microtime( true );
		$resp  = wp_safe_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 3,
				'headers'     => array(
					'User-Agent' => 'EOSITE-StoreProbe/' . EOSITE_WCSP_VERSION,
					'Accept'     => $expect_wc_json ? 'application/json' : 'text/html,application/xhtml+xml',
				),
			)
		);
		$ms = (int) round( ( microtime( true ) - $start ) * 1000 );

		if ( is_wp_error( $resp ) ) {
			return array(
				'label'      => $label,
				'url'        => $url,
				'status'     => 'fail',
				'http_code'  => 0,
				'latency_ms' => $ms,
				'message'    => $resp->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $resp );
		$body = (string) wp_remote_retrieve_body( $resp );

		if ( $code < 200 || $code >= 400 ) {
			return array(
				'label'      => $label,
				'url'        => $url,
				'status'     => 'fail',
				'http_code'  => $code,
				'latency_ms' => $ms,
				/* translators: %d: HTTP status code */
				'message'    => sprintf( __( 'Unexpected HTTP %d response.', 'eosite-storeprobe-for-woocommerce' ), $code ),
			);
		}

		if ( false !== stripos( $body, 'critical error on this website' ) || false !== stripos( $body, 'Fatal error:' ) ) {
			return array(
				'label'      => $label,
				'url'        => $url,
				'status'     => 'fail',
				'http_code'  => $code,
				'latency_ms' => $ms,
				'message'    => __( 'PHP fatal or critical WordPress error string detected in response.', 'eosite-storeprobe-for-woocommerce' ),
			);
		}

		if ( $expect_wc_json ) {
			$decoded = json_decode( $body, true );
			if ( ! is_array( $decoded ) || ! array_key_exists( 'items', $decoded ) || ! array_key_exists( 'totals', $decoded ) ) {
				return array(
					'label'      => $label,
					'url'        => $url,
					'status'     => 'fail',
					'http_code'  => $code,
					'latency_ms' => $ms,
					'message'    => __( 'Store API returned invalid JSON or missing items/totals keys.', 'eosite-storeprobe-for-woocommerce' ),
				);
			}
		} elseif ( ! empty( $expect_any ) ) {
			$found = false;
			foreach ( $expect_any as $needle ) {
				if ( false !== stripos( $body, $needle ) ) {
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				return array(
					'label'      => $label,
					'url'        => $url,
					'status'     => 'warn',
					'http_code'  => $code,
					'latency_ms' => $ms,
					'message'    => __( 'HTTP 200 received, but expected WooCommerce markup markers were absent.', 'eosite-storeprobe-for-woocommerce' ),
				);
			}
		}

		$warn_ms = max( 300, absint( $cfg['latency_warn_ms'] ) );
		$status  = $ms > $warn_ms ? 'warn' : 'pass';
		$message = 'warn' === $status
			/* translators: 1: response latency ms, 2: threshold ms */
			? sprintf( __( 'Slow response (%1$dms > %2$dms threshold).', 'eosite-storeprobe-for-woocommerce' ), $ms, $warn_ms )
			/* translators: 1: HTTP code, 2: latency ms */
			: sprintf( __( 'Healthy HTTP %1$d (%2$dms).', 'eosite-storeprobe-for-woocommerce' ), $code, $ms );

		return array(
			'label'      => $label,
			'url'        => $url,
			'status'     => $status,
			'http_code'  => $code,
			'latency_ms' => $ms,
			'message'    => $message,
		);
	}

	/**
	 * Count active WooCommerce payment gateways.
	 *
	 * @return array<string, mixed>
	 */
	public static function check_payment_gateways() {
		if ( ! function_exists( 'WC' ) || ! WC() || ! method_exists( WC(), 'payment_gateways' ) ) {
			return array(
				'label'      => __( 'Payment Gateways', 'eosite-storeprobe-for-woocommerce' ),
				'url'        => 'wc://payment-gateways',
				'status'     => 'warn',
				'http_code'  => 0,
				'latency_ms' => 0,
				'message'    => __( 'WooCommerce gateway registry unavailable in this context.', 'eosite-storeprobe-for-woocommerce' ),
				'count'      => 0,
			);
		}
		$manager   = WC()->payment_gateways();
		$available = ( is_object( $manager ) && method_exists( $manager, 'get_available_payment_gateways' ) )
			? $manager->get_available_payment_gateways()
			: array();
		$count     = is_array( $available ) ? count( $available ) : 0;

		return array(
			'label'      => __( 'Active Payment Gateways', 'eosite-storeprobe-for-woocommerce' ),
			'url'        => 'wc://payment-gateways',
			'status'     => $count > 0 ? 'pass' : 'fail',
			'http_code'  => 200,
			'latency_ms' => 0,
			'count'      => $count,
			'message'    => $count > 0
				/* translators: %d: active gateway count */
				? sprintf( __( '%d payment gateway(s) enabled and available.', 'eosite-storeprobe-for-woocommerce' ), $count )
				: __( 'No active payment gateways found — customers cannot complete checkout.', 'eosite-storeprobe-for-woocommerce' ),
		);
	}

	/**
	 * Inspect Action Scheduler failed job count if table exists.
	 *
	 * @return array<string, mixed>
	 */
	public static function check_action_scheduler() {
		global $wpdb;
		$cfg    = self::get_settings();
		$limit  = max( 1, absint( $cfg['max_failed_actions'] ) );
		$failed = 0;

		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'get_var' ) ) {
			$table  = $wpdb->prefix . 'actionscheduler_actions';
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $exists === $table ) {
				$failed = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->prefix}actionscheduler_actions` WHERE status = %s", 'failed' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			}
		}

		$status = $failed >= $limit ? 'warn' : 'pass';
		return array(
			'label'      => __( 'Action Scheduler Queue', 'eosite-storeprobe-for-woocommerce' ),
			'url'        => 'wc://action-scheduler',
			'status'     => $status,
			'http_code'  => 200,
			'latency_ms' => 0,
			'failed'     => $failed,
			'message'    => 'warn' === $status
				/* translators: 1: failed count, 2: alert threshold */
				? sprintf( __( '%1$d failed background actions (threshold: %2$d).', 'eosite-storeprobe-for-woocommerce' ), $failed, $limit )
				/* translators: %d: failed count */
				: sprintf( __( '%d failed background actions (within healthy limit).', 'eosite-storeprobe-for-woocommerce' ), $failed ),
		);
	}

	/**
	 * 6th Synthetic Check: verify Cart & Store API endpoints enforce non-cacheable headers without public CDN HIT leaks,
	 * and inspect Vary headers for cookie/currency isolation.
	 *
	 * @param string $cart_url  Cart page URL.
	 * @param string $store_api Store API cart endpoint URL.
	 * @return array<string, mixed>
	 */
	public static function check_cache_isolation( $cart_url = '', $store_api = '' ) {
		$targets = array();
		if ( '' !== $store_api ) {
			$targets['Store API'] = $store_api;
		}
		if ( '' !== $cart_url ) {
			$targets['Cart'] = $cart_url;
		}
		if ( empty( $targets ) ) {
			return array(
				'label'      => __( 'Cache & Cookie Isolation', 'eosite-storeprobe-for-woocommerce' ),
				'url'        => 'wc://cache-isolation',
				'status'     => 'warn',
				'http_code'  => 0,
				'latency_ms' => 0,
				'message'    => __( 'Cart and Store API URLs unavailable for cache isolation check.', 'eosite-storeprobe-for-woocommerce' ),
			);
		}

		$cdn_headers = array(
			'cf-cache-status',
			'x-cache',
			'x-litespeed-cache',
			'x-proxy-cache',
			'x-varnish-cache',
			'x-fastcgi-cache',
			'x-sucuri-cache',
		);

		$start       = microtime( true );
		$worst       = 'pass';
		$last_code   = 200;
		$notes       = array();
		$primary_url = reset( $targets );

		foreach ( $targets as $name => $target_url ) {
			$resp = wp_safe_remote_get(
				$target_url,
				array(
					'timeout'     => 8,
					'redirection' => 2,
					'headers'     => array(
						'User-Agent' => 'EOSITE-StoreProbe-CacheCheck/' . EOSITE_WCSP_VERSION,
					),
				)
			);

			if ( is_wp_error( $resp ) ) {
				if ( 'pass' === $worst ) {
					$worst = 'warn';
				}
				$notes[] = sprintf( '%s: %s', $name, $resp->get_error_message() );
				continue;
			}

			$last_code     = (int) wp_remote_retrieve_response_code( $resp );
			$raw_headers   = function_exists( 'wp_remote_retrieve_headers' ) ? (array) wp_remote_retrieve_headers( $resp ) : ( is_array( $resp['headers'] ?? null ) ? $resp['headers'] : array() );
			$hdr_lower     = array_change_key_case( $raw_headers, CASE_LOWER );
			$get_hdr       = static function ( $k ) use ( $resp, $hdr_lower ) {
				if ( function_exists( 'wp_remote_retrieve_header' ) ) {
					return (string) wp_remote_retrieve_header( $resp, $k );
				}
				return isset( $hdr_lower[ strtolower( $k ) ] ) ? (string) $hdr_lower[ strtolower( $k ) ] : '';
			};
			$cache_control = strtolower( $get_hdr( 'cache-control' ) );
			$vary          = $get_hdr( 'vary' );
			$hit_header    = '';

			foreach ( $cdn_headers as $hdr ) {
				$val = $get_hdr( $hdr );
				if ( '' !== $val && false !== stripos( $val, 'hit' ) ) {
					$hit_header = $hdr . ': ' . $val;
					break;
				}
			}

			$is_non_cacheable = ( false !== strpos( $cache_control, 'no-store' ) )
				|| ( false !== strpos( $cache_control, 'no-cache' ) )
				|| ( false !== strpos( $cache_control, 'private' ) );
			$has_public_ttl   = ( false !== strpos( $cache_control, 'public' ) )
				|| ( 1 === preg_match( '/(?:s-maxage|max-age)=([1-9][0-9]*)/', $cache_control ) && ! $is_non_cacheable );

			if ( '' !== $hit_header ) {
				$worst   = 'fail';
				$notes[] = sprintf( '%s public CDN cache HIT (%s)', $name, $hit_header );
			} elseif ( $has_public_ttl || ! $is_non_cacheable ) {
				if ( 'pass' === $worst ) {
					$worst = 'warn';
				}
				$notes[] = sprintf(
					'%s Cache-Control "%s" lacks no-store/private',
					$name,
					'' !== $cache_control ? $cache_control : 'missing'
				);
			} else {
				$vary_note = '' !== $vary ? sprintf( ', Vary: %s', $vary ) : '';
				$notes[]   = sprintf( '%s isolated (%s%s)', $name, $cache_control, $vary_note );
			}
		}

		$ms = (int) round( ( microtime( true ) - $start ) * 1000 );

		return array(
			'label'      => __( 'Cache & Cookie Isolation', 'eosite-storeprobe-for-woocommerce' ),
			'url'        => (string) $primary_url,
			'status'     => $worst,
			'http_code'  => $last_code,
			'latency_ms' => $ms,
			'message'    => implode( ' | ', $notes ),
		);
	}

	/**
	 * Execute the synthetic WooCommerce storefront probe (5 core checks + optional 6th cache isolation check) and persist history.
	 *
	 * @param bool $dispatch_alerts Whether to send Slack/Discord/email alerts on degraded or failed results.
	 * @return array<string, mixed>
	 */
	public static function run_probe( $dispatch_alerts = false ) {
		$cfg          = self::get_settings();
		$cart_url     = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'cart' ) : home_url( '/cart/' );
		$checkout_url = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'checkout' ) : home_url( '/checkout/' );
		$store_api    = rest_url( 'wc/store/v1/cart' );

		$checks = array(
			self::probe_endpoint(
				__( 'Cart Page', 'eosite-storeprobe-for-woocommerce' ),
				$cart_url,
				array( 'woocommerce', 'wc-block-cart', 'cart' ),
				false
			),
			self::probe_endpoint(
				__( 'Checkout Page', 'eosite-storeprobe-for-woocommerce' ),
				$checkout_url,
				array( 'woocommerce-checkout', 'wp-block-woocommerce-checkout', 'wc-block-checkout' ),
				false
			),
			self::probe_endpoint(
				__( 'WooCommerce Store API (/cart)', 'eosite-storeprobe-for-woocommerce' ),
				$store_api,
				array(),
				true
			),
			self::check_payment_gateways(),
			self::check_action_scheduler(),
		);

		if ( ! empty( $cfg['check_cache_isolation'] ) ) {
			$checks[] = self::check_cache_isolation( $cart_url, $store_api );
		}

		$score      = 100;
		$has_fail   = false;
		$has_warn   = false;
		$latencies  = array();

		foreach ( $checks as $c ) {
			if ( 'fail' === $c['status'] ) {
				$has_fail = true;
				$score   -= 30;
			} elseif ( 'warn' === $c['status'] ) {
				$has_warn = true;
				$score   -= 12;
			}
			if ( ! empty( $c['latency_ms'] ) ) {
				$latencies[] = (int) $c['latency_ms'];
			}
		}

		$score       = max( 0, $score );
		$overall     = $has_fail ? 'fail' : ( $has_warn ? 'warn' : 'pass' );
		$avg_latency = ! empty( $latencies ) ? (int) round( array_sum( $latencies ) / count( $latencies ) ) : 0;

		$run = array(
			'time'        => gmdate( 'Y-m-d H:i:s' ),
			'overall'     => $overall,
			'score'       => $score,
			'avg_latency' => $avg_latency,
			'checks'      => $checks,
		);

		$history = get_option( EOSITE_WCSP_OPT_HISTORY, array() );
		if ( ! is_array( $history ) ) {
			$history = array();
		}
		array_unshift( $history, $run );
		update_option( EOSITE_WCSP_OPT_HISTORY, array_slice( $history, 0, 30 ), false );

		if ( $dispatch_alerts ) {
			$cfg = self::get_settings();
			if ( 'fail' === $overall || ( 'warn' === $overall && ! empty( $cfg['alert_on_degraded'] ) ) ) {
				self::dispatch_alert( $run );
			}
		}

		return $run;
	}

	/**
	 * Build webhook JSON body tailored for Discord (`content`) vs Slack / generic webhooks (`text`).
	 *
	 * @param string $webhook_url Target URL.
	 * @param string $message     Alert message string.
	 * @return array<string, string>
	 */
	public static function build_webhook_payload( $webhook_url, $message ) {
		$host = strtolower( (string) wp_parse_url( $webhook_url, PHP_URL_HOST ) );
		if ( false !== strpos( $host, 'discord.com' ) || false !== strpos( $host, 'discordapp.com' ) ) {
			return array( 'content' => $message );
		}
		return array( 'text' => $message );
	}

	/**
	 * Send outage/test notification to configured Slack/Discord webhook and/or email.
	 *
	 * @param array<string, mixed> $run     Probe result array.
	 * @param bool                 $is_test Whether this is a manual connectivity test.
	 * @return array<string, mixed>
	 */
	public static function dispatch_alert( $run, $is_test = false ) {
		$cfg   = self::get_settings();
		$site  = wp_parse_url( home_url(), PHP_URL_HOST );
		$lines = array();

		if ( $is_test ) {
			$lines[] = sprintf( '[EOSITE StoreProbe TEST] Alert channel verified for %s (%s UTC).', (string) $site, gmdate( 'Y-m-d H:i:s' ) );
		} else {
			$lines[] = sprintf(
				'[EOSITE StoreProbe %s] %s — Score %d/100 (Avg %dms)',
				strtoupper( (string) ( $run['overall'] ?? 'ALERT' ) ),
				(string) $site,
				absint( $run['score'] ?? 0 ),
				absint( $run['avg_latency'] ?? 0 )
			);
			foreach ( (array) ( $run['checks'] ?? array() ) as $c ) {
				if ( 'pass' !== ( $c['status'] ?? 'pass' ) ) {
					$lines[] = sprintf( '- [%s] %s: %s', strtoupper( (string) $c['status'] ), (string) $c['label'], (string) $c['message'] );
				}
			}
		}

		$message     = implode( "\n", $lines );
		$webhook_res = null;
		$email_sent  = false;

		if ( ! empty( $cfg['alert_webhook_url'] ) && wp_http_validate_url( $cfg['alert_webhook_url'] ) ) {
			$payload = self::build_webhook_payload( $cfg['alert_webhook_url'], $message );
			$resp    = wp_safe_remote_post(
				$cfg['alert_webhook_url'],
				array(
					'timeout' => 8,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode( $payload ),
				)
			);
			if ( is_wp_error( $resp ) ) {
				$webhook_res = array(
					'ok'      => false,
					'message' => $resp->get_error_message(),
				);
			} else {
				$code        = (int) wp_remote_retrieve_response_code( $resp );
				$webhook_res = array(
					'ok'      => $code >= 200 && $code < 300,
					'status'  => $code,
					'message' => ( $code >= 200 && $code < 300 ) ? __( 'Webhook alert delivered.', 'eosite-storeprobe-for-woocommerce' ) : sprintf( 'HTTP %d', $code ),
				);
			}
		}

		if ( ! empty( $cfg['alert_email'] ) && is_email( $cfg['alert_email'] ) ) {
			$subject    = $is_test
				? sprintf( '[StoreProbe Test] %s', (string) $site )
				: sprintf( '[StoreProbe %s] WooCommerce Checkout Health Alert — %s', strtoupper( (string) ( $run['overall'] ?? 'WARN' ) ), (string) $site );
			$email_sent = (bool) wp_mail( $cfg['alert_email'], $subject, $message );
		}

		return array(
			'ok'         => ( is_array( $webhook_res ) && ! empty( $webhook_res['ok'] ) ) || $email_sent,
			'webhook'    => $webhook_res,
			'email_sent' => $email_sent,
			'message'    => ( ! $webhook_res && ! $email_sent )
				? __( 'Configure an alert email or Slack/Discord webhook URL first.', 'eosite-storeprobe-for-woocommerce' )
				: __( 'Test alert dispatched.', 'eosite-storeprobe-for-woocommerce' ),
		);
	}

	/**
	 * Register WooCommerce StoreProbe check in Tools -> Site Health.
	 *
	 * @param array<string, mixed> $tests Existing Site Health tests.
	 * @return array<string, mixed>
	 */
	public static function register_site_health_test( $tests ) {
		$tests['direct']['eosite_wcsp_checkout_health'] = array(
			'label' => __( 'EOSITE StoreProbe Checkout Health', 'eosite-storeprobe-for-woocommerce' ),
			'test'  => array( __CLASS__, 'site_health_callback' ),
		);
		return $tests;
	}

	/**
	 * Site Health direct test reporter using the latest recorded probe.
	 *
	 * @return array<string, mixed>
	 */
	public static function site_health_callback() {
		$history = get_option( EOSITE_WCSP_OPT_HISTORY, array() );
		$latest  = is_array( $history ) && ! empty( $history[0] ) ? $history[0] : null;

		if ( ! $latest ) {
			return array(
				'label'       => __( 'StoreProbe has not run yet', 'eosite-storeprobe-for-woocommerce' ),
				'status'      => 'recommended',
				'badge'       => array(
					'label' => __( 'WooCommerce', 'eosite-storeprobe-for-woocommerce' ),
					'color' => 'blue',
				),
				'description' => '<p>' . esc_html__( 'Run a synthetic checkout probe from Tools -> StoreProbe to establish your baseline.', 'eosite-storeprobe-for-woocommerce' ) . '</p>',
				'test'        => 'eosite_wcsp_checkout_health',
			);
		}

		$status = 'pass' === $latest['overall'] ? 'good' : ( 'warn' === $latest['overall'] ? 'recommended' : 'critical' );
		return array(
			'label'       => sprintf(
				/* translators: 1: score, 2: avg latency ms */
				__( 'WooCommerce Checkout Health: %1$d/100 (%2$dms avg)', 'eosite-storeprobe-for-woocommerce' ),
				absint( $latest['score'] ),
				absint( $latest['avg_latency'] )
			),
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'WooCommerce', 'eosite-storeprobe-for-woocommerce' ),
				'color' => 'good' === $status ? 'green' : ( 'recommended' === $status ? 'orange' : 'red' ),
			),
			'description' => '<p>' . esc_html__( 'Synthetic checks cover Cart, Checkout, Store API JSON, Payment Gateways, Action Scheduler, and Cache/Cookie Isolation.', 'eosite-storeprobe-for-woocommerce' ) . '</p>',
			'test'        => 'eosite_wcsp_checkout_health',
		);
	}
}
