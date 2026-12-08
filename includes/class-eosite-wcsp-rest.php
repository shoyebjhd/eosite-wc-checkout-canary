<?php
/**
 * REST API endpoints for EOSITE StoreProbe Monitor for WooCommerce.
 *
 * @package Eosite_StoreProbe_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Eosite_Wcsp_Rest
 */
class Eosite_Wcsp_Rest {

	/**
	 * Register REST init hook.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Capability check (WooCommerce shop manager or admin).
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Register routes under eosite-wcsp/v1.
	 */
	public static function register_routes() {
		register_rest_route(
			'eosite-wcsp/v1',
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_state' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'save_settings' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
			)
		);

		register_rest_route(
			'eosite-wcsp/v1',
			'/run',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'run_probe' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);

		register_rest_route(
			'eosite-wcsp/v1',
			'/test-alert',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'test_alert' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);

		register_rest_route(
			'eosite-wcsp/v1',
			'/export-settings',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'export_settings' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);

		register_rest_route(
			'eosite-wcsp/v1',
			'/import-settings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'import_settings' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
	}

	/**
	 * GET /settings
	 *
	 * @return WP_REST_Response
	 */
	public static function get_state() {
		return rest_ensure_response(
			array(
				'settings' => Eosite_Wcsp_Probe::get_settings(),
				'history'  => get_option( EOSITE_WCSP_OPT_HISTORY, array() ),
				'next_run' => wp_next_scheduled( 'eosite_wcsp_scheduled_probe' ),
			)
		);
	}

	/**
	 * POST /settings
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public static function save_settings( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}
		$existing = Eosite_Wcsp_Probe::get_settings();
		$clean    = Eosite_Wcsp_Probe::sanitize_settings( is_array( $params ) ? $params : array(), $existing );
		update_option( EOSITE_WCSP_OPT_CFG, $clean, false );
		Eosite_Wcsp_Probe::sync_cron_schedule( $clean );

		return rest_ensure_response(
			array(
				'saved'    => true,
				'settings' => $clean,
				'next_run' => wp_next_scheduled( 'eosite_wcsp_scheduled_probe' ),
			)
		);
	}

	/**
	 * POST /run
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public static function run_probe( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$alert  = ! empty( $params['dispatch_alerts'] );
		$run    = Eosite_Wcsp_Probe::run_probe( $alert );

		return rest_ensure_response(
			array(
				'run'     => $run,
				'history' => get_option( EOSITE_WCSP_OPT_HISTORY, array() ),
			)
		);
	}

	/**
	 * POST /test-alert
	 *
	 * @return WP_REST_Response
	 */
	public static function test_alert() {
		return rest_ensure_response( Eosite_Wcsp_Probe::dispatch_alert( array(), true ) );
	}

	/**
	 * GET /export-settings
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public static function export_settings( WP_REST_Request $request ) {
		$mask_param = $request->get_param( 'mask' );
		$mask       = null === $mask_param ? true : ! in_array( strtolower( (string) $mask_param ), array( '0', 'false', 'no' ), true );
		return rest_ensure_response( Eosite_Wcsp_Probe::export_blueprint( $mask ) );
	}

	/**
	 * POST /import-settings
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function import_settings( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			return new WP_Error( 'invalid_blueprint', __( 'Invalid JSON blueprint payload.', 'eosite-storeprobe-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$raw_settings = isset( $params['settings'] ) && is_array( $params['settings'] ) ? $params['settings'] : $params;
		if ( empty( $raw_settings ) || ! is_array( $raw_settings ) ) {
			return new WP_Error( 'empty_blueprint', __( 'Blueprint contains no recognizable settings.', 'eosite-storeprobe-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$existing = Eosite_Wcsp_Probe::get_settings();
		$clean    = Eosite_Wcsp_Probe::sanitize_settings( $raw_settings, $existing );
		update_option( EOSITE_WCSP_OPT_CFG, $clean, false );
		Eosite_Wcsp_Probe::sync_cron_schedule( $clean );

		return rest_ensure_response(
			array(
				'imported' => true,
				'settings' => $clean,
				'next_run' => wp_next_scheduled( 'eosite_wcsp_scheduled_probe' ),
			)
		);
	}
}
