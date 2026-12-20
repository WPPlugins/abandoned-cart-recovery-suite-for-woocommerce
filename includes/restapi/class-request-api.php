<?php // phpcs:ignore
/**
 * REST API endpoints for the admin dashboard.
 *
 * @package ACRWC
 * @since 1.0.0
 */

namespace ACRWC\Includes\Restapi;

use ACRWC\Includes\Email\Scheduler;

defined( 'ABSPATH' ) || exit;

/**
 * RequestApi class.
 *
 * Routes under /wp-json/acrwc/v1/ powering the React dashboard.
 */
class RequestApi {

	/**
	 * REST namespace.
	 */
	const NAMESPACE = 'acrwc/v1';

	/**
	 * Setup class.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register all routes.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/stats',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_stats' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/carts',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_carts' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'page'     => array(
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
					'per_page' => array(
						'default'           => 20,
						'sanitize_callback' => 'absint',
					),
					'status'   => array(
						'default'           => 'all',
						'sanitize_callback' => 'sanitize_key',
					),
					'search'   => array(
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/carts/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_cart' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'id' => array( 'sanitize_callback' => 'absint' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_settings' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/send-test',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'send_test' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'email' => array( 'sanitize_callback' => 'sanitize_email' ),
				),
			)
		);
	}

	/**
	 * Permission callback: shop managers and admins only.
	 *
	 * @since 1.0.0
	 * @return true|\WP_Error
	 */
	public function permission() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to do that.', 'abandoned-cart-recovery-suite-for-woocommerce' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}
		return true;
	}

	/**
	 * GET /stats — dashboard overview numbers.
	 *
	 * @since 1.0.0
	 * @return \WP_REST_Response
	 */
	public function get_stats() {
		global $wpdb;

		$carts_table  = acrwc()->carts_table();
		$emails_table = acrwc()->emails_table();

		// A purchase only counts as a recovery if the cart had been abandoned.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$cart_stats = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT( CASE WHEN status = 'abandoned' THEN 1 END ) AS total_abandoned,
					COUNT( CASE WHEN status = 'recovered' AND abandoned_at IS NOT NULL THEN 1 END ) AS total_recovered,
					COALESCE( SUM( CASE WHEN status = 'abandoned' THEN cart_total END ), 0 ) AS lost_revenue,
					COALESCE( SUM( CASE WHEN status = 'recovered' AND abandoned_at IS NOT NULL THEN cart_total END ), 0 ) AS recovered_revenue
				FROM %i",
				$carts_table
			),
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$email_stats = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT( CASE WHEN status = 'sent' THEN 1 END ) AS emails_sent,
					COUNT( CASE WHEN status = 'pending' THEN 1 END ) AS emails_pending,
					COUNT( CASE WHEN opened_at IS NOT NULL THEN 1 END ) AS emails_opened,
					COUNT( CASE WHEN clicked_at IS NOT NULL THEN 1 END ) AS emails_clicked
				FROM %i",
				$emails_table
			),
			ARRAY_A
		);

		$abandoned = (int) ( $cart_stats['total_abandoned'] ?? 0 );
		$recovered = (int) ( $cart_stats['total_recovered'] ?? 0 );
		$total     = $abandoned + $recovered;

		return rest_ensure_response(
			array(
				'total_abandoned'   => $abandoned,
				'total_recovered'   => $recovered,
				'recovery_rate'     => $total > 0 ? round( ( $recovered / $total ) * 100, 2 ) : 0,
				'lost_revenue'      => (float) wc_format_decimal( $cart_stats['lost_revenue'] ?? 0, 2 ),
				'recovered_revenue' => (float) wc_format_decimal( $cart_stats['recovered_revenue'] ?? 0, 2 ),
				'currency_symbol'   => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				'emails_sent'       => (int) ( $email_stats['emails_sent'] ?? 0 ),
				'emails_pending'    => (int) ( $email_stats['emails_pending'] ?? 0 ),
				'emails_opened'     => (int) ( $email_stats['emails_opened'] ?? 0 ),
				'emails_clicked'    => (int) ( $email_stats['emails_clicked'] ?? 0 ),
			)
		);
	}

	/**
	 * GET /carts — paginated cart list.
	 *
	 * @since 1.0.0
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_carts( $request ) {
		global $wpdb;

		$table    = acrwc()->carts_table();
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = min( max( 1, (int) $request->get_param( 'per_page' ) ), 100 );
		$status   = (string) $request->get_param( 'status' );
		$search   = (string) $request->get_param( 'search' );
		$offset   = ( $page - 1 ) * $per_page;

		if ( ! in_array( $status, array( 'all', 'pending', 'abandoned', 'recovered' ), true ) ) {
			$status = 'all';
		}

		$like = '%' . $wpdb->esc_like( $search ) . '%';

		// The %s = 'all' / %s = '' comparisons collapse to constants after
		// preparation, so each filter is skipped when it is not set.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i
				WHERE ( %s = 'all' OR status = %s )
				AND ( %s = '' OR email LIKE %s OR first_name LIKE %s )",
				$table,
				$status,
				$status,
				$search,
				$like,
				$like
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$carts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, user_id, email, first_name, cart_total, currency, status, unsubscribed, abandoned_at, recovered_at, created_at, updated_at
				FROM %i
				WHERE ( %s = 'all' OR status = %s )
				AND ( %s = '' OR email LIKE %s OR first_name LIKE %s )
				ORDER BY updated_at DESC LIMIT %d OFFSET %d",
				$table,
				$status,
				$status,
				$search,
				$like,
				$like,
				$per_page,
				$offset
			),
			ARRAY_A
		);

		$response = rest_ensure_response( $carts );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) ceil( $total / $per_page ) );

		return $response;
	}

	/**
	 * DELETE /carts/{id} — remove a cart record and its email logs.
	 *
	 * @since 1.0.0
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_cart( $request ) {
		global $wpdb;

		$id = (int) $request->get_param( 'id' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$deleted = $wpdb->delete( acrwc()->carts_table(), array( 'id' => $id ), array( '%d' ) );

		if ( ! $deleted ) {
			return new \WP_Error( 'acrwc_not_found', __( 'Cart record not found.', 'abandoned-cart-recovery-suite-for-woocommerce' ), array( 'status' => 404 ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( acrwc()->emails_table(), array( 'cart_id' => $id ), array( '%d' ) );

		return rest_ensure_response(
			array(
				'deleted' => true,
				'id'      => $id,
			)
		);
	}

	/**
	 * GET /settings.
	 *
	 * @since 1.0.0
	 * @return \WP_REST_Response
	 */
	public function get_settings() {
		return rest_ensure_response( acrwc()->get_settings() );
	}

	/**
	 * POST /settings.
	 *
	 * @since 1.0.0
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function save_settings( $request ) {
		$params = $request->get_json_params();
		$saved  = acrwc()->save_settings( is_array( $params ) ? $params : array() );

		return rest_ensure_response(
			array(
				'saved'    => true,
				'settings' => $saved,
			)
		);
	}

	/**
	 * POST /send-test — send a preview email.
	 *
	 * @since 1.0.0
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function send_test( $request ) {
		$email = (string) $request->get_param( 'email' );

		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'acrwc_invalid_email', __( 'Please provide a valid email address.', 'abandoned-cart-recovery-suite-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$scheduler = new Scheduler();
		$sent      = $scheduler->send_test_email( $email );

		if ( ! $sent ) {
			return new \WP_Error( 'acrwc_send_failed', __( 'The test email could not be sent. Check your site email configuration.', 'abandoned-cart-recovery-suite-for-woocommerce' ), array( 'status' => 500 ) );
		}

		return rest_ensure_response( array( 'sent' => true ) );
	}
}
