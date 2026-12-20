<?php // phpcs:ignore
/**
 * Cart recovery, unsubscribe and open-tracking endpoints.
 *
 * @package ACRWC
 * @since 1.0.0
 */

namespace ACRWC\Includes\Cart;

use ACRWC\Includes\Email\Scheduler;

defined( 'ABSPATH' ) || exit;

/**
 * Recovery class.
 *
 * Handles the tokenized links included in recovery emails:
 * - recover:     restores the saved cart into the current session.
 * - unsubscribe: stops all future reminders for that cart/email.
 * - open:        1x1 tracking pixel that records email opens.
 */
class Recovery {

	/**
	 * Query variable carrying the requested action.
	 */
	const QUERY_VAR = 'acrwc_action';

	/**
	 * Setup class.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'template_redirect', array( $this, 'handle_request' ) );
	}

	/**
	 * Route incoming recovery-link requests.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function handle_request() {
		if ( ! isset( $_GET[ self::QUERY_VAR ], $_GET['token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public tokenized links from emails; the token is the credential.
			return;
		}

		$action   = sanitize_key( wp_unslash( $_GET[ self::QUERY_VAR ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token    = sanitize_text_field( wp_unslash( $_GET['token'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$email_id = isset( $_GET['eid'] ) ? absint( $_GET['eid'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$cart_row = $this->get_cart_by_token( $token );
		if ( ! $cart_row ) {
			return;
		}

		switch ( $action ) {
			case 'recover':
				$this->handle_recover( $cart_row, $email_id );
				break;
			case 'unsubscribe':
				$this->handle_unsubscribe( $cart_row );
				break;
			case 'open':
				$this->handle_open( $cart_row, $email_id );
				break;
		}
	}

	/**
	 * Fetch a cart row by its recovery token.
	 *
	 * @since 1.0.0
	 * @param string $token Recovery token.
	 * @return object|null
	 */
	private function get_cart_by_token( $token ) {
		global $wpdb;

		if ( '' === $token ) {
			return null;
		}

		$table = acrwc()->carts_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE recovery_token = %s', $table, $token )
		);
	}

	/**
	 * Restore the saved cart and send the shopper to the cart page.
	 *
	 * @since 1.0.0
	 * @param object $cart_row Cart record.
	 * @param int    $email_id Email log id that was clicked.
	 * @return void
	 */
	private function handle_recover( $cart_row, $email_id ) {
		if ( $email_id ) {
			$this->log_email_event( (int) $cart_row->id, $email_id, 'clicked_at' );
		}

		if ( ! function_exists( 'WC' ) || null === WC()->cart ) {
			return;
		}

		$items = json_decode( (string) $cart_row->cart_contents, true );

		if ( is_array( $items ) && ! empty( $items ) && 'recovered' !== $cart_row->status ) {
			WC()->cart->empty_cart();

			foreach ( $items as $item ) {
				$product_id   = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
				$quantity     = isset( $item['quantity'] ) ? (float) $item['quantity'] : 1;
				$variation_id = isset( $item['variation_id'] ) ? absint( $item['variation_id'] ) : 0;
				$variation    = isset( $item['variation'] ) && is_array( $item['variation'] ) ? $item['variation'] : array();

				if ( ! $product_id ) {
					continue;
				}

				WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $variation );
			}

			// Apply the coupon that was issued with the clicked email, if any.
			$coupon_code = $this->get_email_coupon( (int) $cart_row->id, $email_id );
			if ( $coupon_code && ! WC()->cart->has_discount( $coupon_code ) ) {
				WC()->cart->apply_coupon( $coupon_code );
			}

			if ( function_exists( 'wc_add_notice' ) ) {
				wc_add_notice( __( 'Welcome back! Your cart has been restored.', 'abandoned-cart-recovery-suite-for-woocommerce' ) );
			}
		}

		wp_safe_redirect( wc_get_cart_url() );
		exit;
	}

	/**
	 * Stop future reminder emails for this cart.
	 *
	 * @since 1.0.0
	 * @param object $cart_row Cart record.
	 * @return void
	 */
	private function handle_unsubscribe( $cart_row ) {
		global $wpdb;

		$table = acrwc()->carts_table();

		// Unsubscribe every record with this email address, not just this cart.
		if ( ! empty( $cart_row->email ) ) {
			acrwc()->add_unsubscribed( $cart_row->email );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( $table, array( 'unsubscribed' => 1 ), array( 'email' => $cart_row->email ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( $table, array( 'unsubscribed' => 1 ), array( 'id' => (int) $cart_row->id ) );
		}

		Scheduler::cancel_pending_emails( array( (int) $cart_row->id ) );

		if ( function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( __( 'You have been unsubscribed from cart reminder emails.', 'abandoned-cart-recovery-suite-for-woocommerce' ), 'notice' );
		}

		wp_safe_redirect( home_url( '/' ) );
		exit;
	}

	/**
	 * Serve a 1x1 transparent GIF and record the email open.
	 *
	 * @since 1.0.0
	 * @param object $cart_row Cart record.
	 * @param int    $email_id Email log id.
	 * @return void
	 */
	private function handle_open( $cart_row, $email_id ) {
		if ( $email_id ) {
			$this->log_email_event( (int) $cart_row->id, $email_id, 'opened_at' );
		}

		nocache_headers();
		header( 'Content-Type: image/gif' );
		header( 'Content-Length: 42' );
		// Static 1x1 transparent GIF, raw binary bytes.
		echo "\x47\x49\x46\x38\x39\x61\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xFF\xFF\xFF\x21\xF9\x04\x01\x00\x00\x00\x00\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x01\x44\x00\x3B";
		exit;
	}

	/**
	 * Record an email event timestamp (first occurrence only).
	 *
	 * @since 1.0.0
	 * @param int    $cart_id  Cart id the email must belong to.
	 * @param int    $email_id Email log id.
	 * @param string $column   Either 'opened_at' or 'clicked_at'.
	 * @return void
	 */
	private function log_email_event( $cart_id, $email_id, $column ) {
		global $wpdb;

		if ( ! in_array( $column, array( 'opened_at', 'clicked_at' ), true ) ) {
			return;
		}

		$table = acrwc()->emails_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET %i = %s WHERE id = %d AND cart_id = %d AND %i IS NULL',
				$table,
				$column,
				acrwc()->now(),
				$email_id,
				$cart_id,
				$column
			)
		);
	}

	/**
	 * Get the coupon code attached to a specific sent email.
	 *
	 * @since 1.0.0
	 * @param int $cart_id  Cart id.
	 * @param int $email_id Email log id.
	 * @return string Empty string when none.
	 */
	private function get_email_coupon( $cart_id, $email_id ) {
		global $wpdb;

		if ( ! $email_id ) {
			return '';
		}

		$table = acrwc()->emails_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$code = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT coupon_code FROM %i WHERE id = %d AND cart_id = %d',
				$table,
				$email_id,
				$cart_id
			)
		);

		return $code ? (string) $code : '';
	}
}
