<?php // phpcs:ignore
/**
 * Cart tracking.
 *
 * @package ACRWC
 * @since 1.0.0
 */

namespace ACRWC\Includes\Cart;

use ACRWC\Includes\Email\Scheduler;
use ACRWC\Includes\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Tracker class.
 *
 * Captures carts from guests (via checkout fields) and logged-in
 * customers (automatically), flags them as abandoned after a period of
 * inactivity, and marks them recovered when an order is placed.
 */
class Tracker {

	/**
	 * Setup class.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		// Guest capture from the checkout email field.
		add_action( 'wp_ajax_acrwc_capture', array( $this, 'ajax_capture' ) );
		add_action( 'wp_ajax_nopriv_acrwc_capture', array( $this, 'ajax_capture' ) );

		// Automatic capture for logged-in customers.
		add_action( 'woocommerce_cart_updated', array( $this, 'capture_logged_in_cart' ) );

		// Optional consent checkbox on the classic checkout.
		add_action( 'woocommerce_review_order_before_submit', array( $this, 'render_consent_checkbox' ) );

		// Mark carts recovered — classic checkout and Store API (checkout block).
		add_action( 'woocommerce_checkout_order_created', array( $this, 'mark_recovered' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'mark_recovered' ) );

		// Cron: flag stale pending carts as abandoned.
		add_action( Installer::CRON_HOOK, array( $this, 'flag_abandoned_carts' ), 5 );
	}

	/**
	 * AJAX: capture the cart session with the shopper's email.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function ajax_capture() {
		check_ajax_referer( 'acrwc_capture', 'nonce' );

		$email      = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$first_name = isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';

		if ( empty( $email ) || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid email address.', 'abandoned-cart-recovery-suite-for-woocommerce' ) ) );
		}

		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			wp_send_json_error( array( 'message' => __( 'Cart is empty.', 'abandoned-cart-recovery-suite-for-woocommerce' ) ) );
		}

		$this->upsert_cart( $email, $first_name );

		wp_send_json_success();
	}

	/**
	 * Capture cart changes for logged-in customers automatically.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function capture_logged_in_cart() {
		if ( ! is_user_logged_in() || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		// Never track other admin-side cart manipulations.
		if ( is_admin() ) {
			return;
		}

		$user = wp_get_current_user();
		if ( empty( $user->user_email ) ) {
			return;
		}

		if ( WC()->cart->is_empty() ) {
			$this->delete_pending_cart();
			return;
		}

		$this->upsert_cart( $user->user_email, $user->first_name );
	}

	/**
	 * Insert or update the tracked cart row for the current session.
	 *
	 * @since 1.0.0
	 * @param string $email      Shopper email.
	 * @param string $first_name Shopper first name.
	 * @return void
	 */
	private function upsert_cart( $email, $first_name ) {
		global $wpdb;

		if ( ! WC()->session ) {
			return;
		}

		$session_key = (string) WC()->session->get_customer_id();
		if ( '' === $session_key ) {
			return;
		}

		$table = acrwc()->carts_table();
		$now   = acrwc()->now();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, no cache needed.
		$existing_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE session_key = %s AND status IN ( 'pending', 'abandoned' ) ORDER BY id DESC LIMIT 1",
				$table,
				$session_key
			)
		);

		$data = array(
			'user_id'       => get_current_user_id() ? get_current_user_id() : null,
			'email'         => $email,
			'first_name'    => $first_name,
			'cart_contents' => wp_json_encode( WC()->cart->get_cart_for_session() ),
			'cart_total'    => (float) WC()->cart->get_cart_contents_total(),
			'currency'      => get_woocommerce_currency(),
			'status'        => 'pending',
			'updated_at'    => $now,
		);

		if ( $existing_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( $table, $data, array( 'id' => (int) $existing_id ) );
			return;
		}

		$data['session_key']    = $session_key;
		$data['recovery_token'] = acrwc()->generate_token();
		$data['created_at']     = $now;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert( $table, $data );
	}

	/**
	 * Remove the pending row for the current session (cart was emptied).
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function delete_pending_cart() {
		global $wpdb;

		if ( ! WC()->session ) {
			return;
		}

		$session_key = (string) WC()->session->get_customer_id();
		if ( '' === $session_key ) {
			return;
		}

		$table = acrwc()->carts_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete(
			$table,
			array(
				'session_key' => $session_key,
				'status'      => 'pending',
			)
		);
	}

	/**
	 * Print the optional tracking-consent checkbox on the classic checkout.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render_consent_checkbox() {
		if ( ! acrwc()->get_setting( 'consent_required', false ) || is_user_logged_in() ) {
			return;
		}

		printf(
			'<p class="form-row acrwc-consent-row"><label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">
				<input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox" id="acrwc-consent" name="acrwc_consent" value="1" />
				<span>%s</span></label></p>',
			esc_html( acrwc()->get_setting( 'consent_text', '' ) )
		);
	}

	/**
	 * Cron: flag stale pending carts as abandoned and queue their emails.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function flag_abandoned_carts() {
		global $wpdb;

		$threshold = max( 5, (int) acrwc()->get_setting( 'abandon_threshold', 15 ) );
		$table     = acrwc()->carts_table();
		$cutoff    = gmdate( 'Y-m-d H:i:s', time() - ( $threshold * MINUTE_IN_SECONDS ) );
		$now       = acrwc()->now();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET status = 'abandoned', abandoned_at = %s WHERE status = 'pending' AND email IS NOT NULL AND updated_at < %s",
				$table,
				$now,
				$cutoff
			)
		);

		Scheduler::queue_emails_for_new_abandoned_carts();
	}

	/**
	 * Mark the current session's cart as recovered once an order exists.
	 *
	 * Matches by session key first and falls back to the billing email so
	 * recoveries are detected even if the shopper returns in a new browser.
	 *
	 * @since 1.0.0
	 * @param \WC_Order $order The created order.
	 * @return void
	 */
	public function mark_recovered( $order ) {
		global $wpdb;

		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$table       = acrwc()->carts_table();
		$session_key = ( function_exists( 'WC' ) && WC()->session ) ? (string) WC()->session->get_customer_id() : '';
		$email       = $order->get_billing_email();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$cart_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE status IN ( 'pending', 'abandoned' ) AND ( session_key = %s OR email = %s )",
				$table,
				$session_key,
				$email
			)
		);

		if ( empty( $cart_ids ) ) {
			return;
		}

		$now = acrwc()->now();

		foreach ( $cart_ids as $cart_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update(
				$table,
				array(
					'status'       => 'recovered',
					'recovered_at' => $now,
					'updated_at'   => $now,
				),
				array( 'id' => (int) $cart_id )
			);
		}

		Scheduler::cancel_pending_emails( array_map( 'intval', $cart_ids ) );
	}
}
