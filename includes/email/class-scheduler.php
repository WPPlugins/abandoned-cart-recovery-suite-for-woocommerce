<?php // phpcs:ignore
/**
 * Recovery email queue and sender.
 *
 * @package ACRWC
 * @since 1.0.0
 */

namespace ACRWC\Includes\Email;

use ACRWC\Includes\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Scheduler class.
 *
 * Queues up to three reminder emails per abandoned cart and sends the
 * due ones on each cron run.
 */
class Scheduler {

	/**
	 * Maximum emails sent per cron run.
	 */
	const BATCH_SIZE = 25;

	/**
	 * Setup class.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( Installer::CRON_HOOK, array( $this, 'process_due_emails' ), 10 );
	}

	/**
	 * Queue reminder emails for abandoned carts that have none yet.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function queue_emails_for_new_abandoned_carts() {
		global $wpdb;

		$carts_table  = acrwc()->carts_table();
		$emails_table = acrwc()->emails_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$carts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.id, c.abandoned_at FROM %i c
				LEFT JOIN %i e ON e.cart_id = c.id
				WHERE c.status = 'abandoned' AND c.unsubscribed = 0 AND c.email IS NOT NULL AND e.id IS NULL
				LIMIT %d",
				$carts_table,
				$emails_table,
				200
			)
		);

		if ( empty( $carts ) ) {
			return;
		}

		foreach ( $carts as $cart ) {
			$base_time = $cart->abandoned_at ? strtotime( $cart->abandoned_at . ' UTC' ) : time();

			foreach ( self::get_steps() as $step => $config ) {
				if ( ! $config['enabled'] ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->insert(
					$emails_table,
					array(
						'cart_id'      => (int) $cart->id,
						'step'         => $step,
						'status'       => 'pending',
						'scheduled_at' => gmdate( 'Y-m-d H:i:s', $base_time + ( $config['delay'] * MINUTE_IN_SECONDS ) ),
					),
					array( '%d', '%d', '%s', '%s' )
				);
			}
		}
	}

	/**
	 * Cancel all pending emails for the given carts.
	 *
	 * @since 1.0.0
	 * @param int[] $cart_ids Cart ids.
	 * @return void
	 */
	public static function cancel_pending_emails( $cart_ids ) {
		global $wpdb;

		$cart_ids = array_filter( array_map( 'intval', (array) $cart_ids ) );
		if ( empty( $cart_ids ) ) {
			return;
		}

		$emails_table = acrwc()->emails_table();

		foreach ( $cart_ids as $cart_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE %i SET status = 'cancelled' WHERE status = 'pending' AND cart_id = %d",
					$emails_table,
					$cart_id
				)
			);
		}
	}

	/**
	 * Cron: send every due pending email.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function process_due_emails() {
		global $wpdb;

		$emails_table = acrwc()->emails_table();
		$carts_table  = acrwc()->carts_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$due = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT e.id AS email_id, e.step, c.*
				FROM %i e
				INNER JOIN %i c ON c.id = e.cart_id
				WHERE e.status = 'pending' AND e.scheduled_at <= %s
				ORDER BY e.scheduled_at ASC
				LIMIT %d",
				$emails_table,
				$carts_table,
				acrwc()->now(),
				self::BATCH_SIZE
			)
		);

		foreach ( $due as $row ) {
			$this->send_email( $row );
		}
	}

	/**
	 * Send a single reminder email.
	 *
	 * @since 1.0.0
	 * @param object $row Joined email + cart record.
	 * @return void
	 */
	private function send_email( $row ) {
		global $wpdb;

		$emails_table = acrwc()->emails_table();

		// The cart may have been recovered or unsubscribed since queueing.
		if ( 'abandoned' !== $row->status || (int) $row->unsubscribed || empty( $row->email ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( $emails_table, array( 'status' => 'cancelled' ), array( 'id' => (int) $row->email_id ) );
			return;
		}

		$settings    = acrwc()->get_settings();
		$step        = (int) $row->step;
		$coupon_code = '';

		if ( ! empty( $settings['coupon_enabled'] ) && $step === (int) $settings['coupon_step'] ) {
			$coupon_code = $this->generate_coupon( $row );
		}

		$subject = isset( $settings[ 'email' . $step . '_subject' ] ) ? $settings[ 'email' . $step . '_subject' ] : __( 'Your cart is waiting!', 'abandoned-cart-recovery-suite-for-woocommerce' );
		$body    = $this->render_email_body( $row, $step, $coupon_code );

		$mailer = WC()->mailer();
		$sent   = $mailer->send(
			$row->email,
			$subject,
			$body,
			array( 'Content-Type: text/html; charset=UTF-8' ),
			array()
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			$emails_table,
			array(
				'status'      => $sent ? 'sent' : 'failed',
				'coupon_code' => $coupon_code ? $coupon_code : null,
				'sent_at'     => acrwc()->now(),
			),
			array( 'id' => (int) $row->email_id )
		);
	}

	/**
	 * Render the HTML body for a reminder email.
	 *
	 * @since 1.0.0
	 * @param object $row         Joined email + cart record.
	 * @param int    $step        Sequence step (1-3).
	 * @param string $coupon_code Coupon code or empty string.
	 * @return string
	 */
	private function render_email_body( $row, $step, $coupon_code ) {
		$items = json_decode( (string) $row->cart_contents, true );
		$items = is_array( $items ) ? $items : array();

		ob_start();
		wc_get_template(
			'emails/recovery-email.php',
			array(
				'first_name'      => $row->first_name,
				'items'           => $items,
				'cart_total'      => wc_price( (float) $row->cart_total, array( 'currency' => $row->currency ) ),
				'step'            => $step,
				'coupon_code'     => $coupon_code,
				'recovery_url'    => self::build_action_url( 'recover', $row->recovery_token, (int) $row->email_id ),
				'unsubscribe_url' => self::build_action_url( 'unsubscribe', $row->recovery_token ),
				'open_pixel_url'  => self::build_action_url( 'open', $row->recovery_token, (int) $row->email_id ),
			),
			'',
			ACRWC_PATH . 'templates/'
		);

		return ob_get_clean();
	}

	/**
	 * Build a tokenized action URL used inside emails.
	 *
	 * @since 1.0.0
	 * @param string $action   One of recover|unsubscribe|open.
	 * @param string $token    Cart recovery token.
	 * @param int    $email_id Optional email log id.
	 * @return string
	 */
	public static function build_action_url( $action, $token, $email_id = 0 ) {
		$args = array(
			'acrwc_action' => $action,
			'token'             => $token,
		);

		if ( $email_id ) {
			$args['eid'] = $email_id;
		}

		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Create a single-use WooCommerce coupon restricted to the recipient.
	 *
	 * @since 1.0.0
	 * @param object $row Cart record.
	 * @return string The coupon code, or empty string on failure.
	 */
	private function generate_coupon( $row ) {
		$settings = acrwc()->get_settings();
		$code     = strtoupper( 'REVIVE-' . wp_generate_password( 8, false, false ) );

		try {
			$coupon = new \WC_Coupon();
			$coupon->set_code( $code );
			$coupon->set_discount_type( 'fixed_cart' === $settings['coupon_type'] ? 'fixed_cart' : 'percent' );
			$coupon->set_amount( (float) $settings['coupon_amount'] );
			$coupon->set_usage_limit( 1 );
			$coupon->set_individual_use( true );
			$coupon->set_email_restrictions( array( $row->email ) );

			$expiry_days = max( 1, (int) $settings['coupon_expiry_days'] );
			$coupon->set_date_expires( time() + ( $expiry_days * DAY_IN_SECONDS ) );

			$coupon->update_meta_data( '_acrwc_cart_id', (int) $row->id );
			$coupon->save();
		} catch ( \Exception $e ) {
			return '';
		}

		return $code;
	}

	/**
	 * Send a preview email with sample data to the given address.
	 *
	 * @since 1.0.0
	 * @param string $to Recipient email.
	 * @return bool Whether the email was accepted for delivery.
	 */
	public function send_test_email( $to ) {
		$settings = acrwc()->get_settings();

		$sample = (object) array(
			'email_id'       => 0,
			'first_name'     => __( 'Alex', 'abandoned-cart-recovery-suite-for-woocommerce' ),
			'cart_contents'  => wp_json_encode( array() ),
			'cart_total'     => 59.99,
			'currency'       => get_woocommerce_currency(),
			'recovery_token' => 'test-token',
		);

		$body = $this->render_email_body( $sample, 1, ! empty( $settings['coupon_enabled'] ) ? 'REVIVE-SAMPLE' : '' );

		return (bool) WC()->mailer()->send(
			$to,
			'[' . __( 'Test', 'abandoned-cart-recovery-suite-for-woocommerce' ) . '] ' . $settings['email1_subject'],
			$body,
			array( 'Content-Type: text/html; charset=UTF-8' ),
			array()
		);
	}

	/**
	 * Email step configuration derived from settings.
	 *
	 * @since 1.0.0
	 * @return array<int,array{enabled:bool,delay:int}>
	 */
	private static function get_steps() {
		$settings = acrwc()->get_settings();
		$steps    = array();

		for ( $i = 1; $i <= 3; $i++ ) {
			$steps[ $i ] = array(
				'enabled' => ! empty( $settings[ 'email' . $i . '_enabled' ] ),
				'delay'   => max( 1, (int) $settings[ 'email' . $i . '_delay' ] ),
			);
		}

		return $steps;
	}
}
