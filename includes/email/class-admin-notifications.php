<?php // phpcs:ignore
/**
 * Emails to the store owner about abandoned and recovered carts.
 *
 * @package ACRWC
 * @since 1.2.0
 */

namespace ACRWC\Includes\Email;

defined( 'ABSPATH' ) || exit;

/**
 * Admin_Notifications class.
 *
 * Both notices are off until switched on under Settings → Notifications.
 */
class Admin_Notifications {

	/**
	 * Setup class.
	 *
	 * @since 1.2.0
	 */
	public function __construct() {
		add_action( 'acrwc_cart_abandoned', array( $this, 'notify_abandoned' ) );
		add_action( 'acrwc_cart_recovered', array( $this, 'notify_recovered' ), 10, 3 );
	}

	/**
	 * A cart was abandoned.
	 *
	 * @since 1.2.0
	 * @param int $cart_id Cart record id.
	 * @return void
	 */
	public function notify_abandoned( $cart_id ) {
		if ( ! acrwc()->get_setting( 'admin_notify_abandoned', false ) ) {
			return;
		}

		$cart = $this->get_cart( $cart_id );
		if ( ! $cart ) {
			return;
		}

		/* translators: %s: store name */
		$subject = sprintf( __( '[%s] A cart was abandoned', 'abandoned-cart-recovery-suite-for-woocommerce' ), $this->store_name() );

		$this->send( $subject, $this->describe( $cart, __( 'A shopper left without buying.', 'abandoned-cart-recovery-suite-for-woocommerce' ) ) );
	}

	/**
	 * An order closed a tracked cart.
	 *
	 * @since 1.2.0
	 * @param int       $cart_id       Cart record id.
	 * @param \WC_Order $order         The order.
	 * @param bool      $was_abandoned False when the shopper bought before the cart was abandoned.
	 * @return void
	 */
	public function notify_recovered( $cart_id, $order = null, $was_abandoned = true ) {
		if ( ! $was_abandoned || ! acrwc()->get_setting( 'admin_notify_recovered', false ) ) {
			return;
		}

		$cart = $this->get_cart( $cart_id );
		if ( ! $cart ) {
			return;
		}

		/* translators: %s: store name */
		$subject = sprintf( __( '[%s] An abandoned cart was recovered', 'abandoned-cart-recovery-suite-for-woocommerce' ), $this->store_name() );

		$this->send( $subject, $this->describe( $cart, __( 'A shopper came back and bought.', 'abandoned-cart-recovery-suite-for-woocommerce' ) ) );
	}

	/**
	 * Load a cart record.
	 *
	 * @param int $cart_id Cart record id.
	 * @return object|null
	 */
	private function get_cart( $cart_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', acrwc()->carts_table(), (int) $cart_id ) );
	}

	/**
	 * Plain-text body.
	 *
	 * @param object $cart    Cart record.
	 * @param string $summary First line.
	 * @return string
	 */
	private function describe( $cart, $summary ) {
		$total = html_entity_decode( wp_strip_all_tags( wc_price( (float) $cart->cart_total, array( 'currency' => $cart->currency ) ) ), ENT_QUOTES, 'UTF-8' );
		$lines = array(
			$summary,
			'',
			/* translators: %s: shopper email */
			sprintf( __( 'Email: %s', 'abandoned-cart-recovery-suite-for-woocommerce' ), $cart->email ),
			/* translators: %s: formatted cart total */
			sprintf( __( 'Cart total: %s', 'abandoned-cart-recovery-suite-for-woocommerce' ), $total ),
			'',
			__( 'Dashboard:', 'abandoned-cart-recovery-suite-for-woocommerce' ) . ' ' . admin_url( 'admin.php?page=acrwc' ),
		);

		return implode( "\n", $lines );
	}

	/**
	 * Send to the chosen address, or the site admin.
	 *
	 * @param string $subject Subject.
	 * @param string $message Plain-text body.
	 * @return void
	 */
	private function send( $subject, $message ) {
		$to = acrwc()->get_setting( 'admin_notify_email', '' );
		$to = is_email( $to ) ? $to : get_option( 'admin_email' );

		if ( is_email( $to ) ) {
			wp_mail( $to, $subject, $message );
		}
	}

	/**
	 * Store name without HTML entities.
	 *
	 * @return string
	 */
	private function store_name() {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}
}
