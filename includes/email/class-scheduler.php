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

		// A step added by an add-on that is no longer active has no content to send.
		if ( ! array_key_exists( $step, self::get_steps() ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( $emails_table, array( 'status' => 'cancelled' ), array( 'id' => (int) $row->email_id ) );
			return;
		}

		/**
		 * Filters whether a due reminder is sent. Return false to skip it; a
		 * skipped reminder is marked cancelled and is not retried.
		 *
		 * @since 1.2.0
		 * @param bool   $send Whether to send. Default true.
		 * @param int    $step Sequence step.
		 * @param object $row  Joined email + cart record.
		 */
		$skip = acrwc()->is_excluded( $row->email ) || ! apply_filters( 'acrwc_should_send_reminder', true, $step, $row );
		if ( $skip ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( $emails_table, array( 'status' => 'cancelled' ), array( 'id' => (int) $row->email_id ) );
			return;
		}

		$coupon_config = $this->get_coupon_config( $step, $row );
		if ( $coupon_config ) {
			$coupon_code = 'existing' === $coupon_config['source']
				? $this->resolve_existing_coupon( $coupon_config['code'] )
				: $this->generate_coupon( $row, $coupon_config );
		}

		$subject = isset( $settings[ 'email' . $step . '_subject' ] ) ? $settings[ 'email' . $step . '_subject' ] : __( 'Your cart is waiting!', 'abandoned-cart-recovery-suite-for-woocommerce' );

		/**
		 * Filters the subject of a reminder email.
		 *
		 * @since 1.1.0
		 * @param string $subject Subject line.
		 * @param int    $step    Sequence step.
		 * @param object $row     Joined email + cart record.
		 */
		$subject = (string) apply_filters( 'acrwc_email_subject', $subject, $step, $row );
		$subject = Merge_Tags::replace( $subject, $this->merge_values( $row, $coupon_code ) );
		$body    = $this->render_email_body( $row, $step, $coupon_code );

		$mailer = WC()->mailer();
		$sent   = $mailer->send(
			$row->email,
			$subject,
			$body,
			$this->get_headers( $step, $row ),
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
	 * @param int    $step        Sequence step.
	 * @param string $coupon_code Coupon code or empty string.
	 * @return string
	 */
	private function render_email_body( $row, $step, $coupon_code ) {
		$items = json_decode( (string) $row->cart_contents, true );
		$items = is_array( $items ) ? $items : array();

		/**
		 * Filters the intro message of a reminder email. An empty string
		 * keeps the template's built-in text.
		 *
		 * @since 1.1.0
		 * @param string $message Plain-text message.
		 * @param int    $step    Sequence step.
		 * @param object $row     Joined email + cart record.
		 */
		$saved_message  = (string) acrwc()->get_setting( 'email' . $step . '_message', '' );
		$custom_message = (string) apply_filters( 'acrwc_email_message', $saved_message, $step, $row );
		$custom_message = Merge_Tags::replace( $custom_message, $this->merge_values( $row, $coupon_code ) );

		ob_start();
		wc_get_template(
			'emails/recovery-email.php',
			array(
				'first_name'      => $row->first_name,
				'items'           => $items,
				'cart_total'      => wc_price( (float) $row->cart_total, array( 'currency' => $row->currency ) ),
				'step'            => $step,
				'custom_message'  => $custom_message,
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
	 * What coupon, if any, goes in the email for a step.
	 *
	 * @since 1.2.0
	 * @param int    $step Sequence step.
	 * @param object $row  Joined email + cart record.
	 * @return array|false Coupon settings (source, code, type, amount, expiry_days), or false for no coupon.
	 */
	private function get_coupon_config( $step, $row ) {
		$settings = acrwc()->get_settings();
		$config   = false;

		if ( ! empty( $settings['coupon_enabled'] ) && $step === (int) $settings['coupon_step'] ) {
			$config = array(
				'source'      => 'existing' === $settings['coupon_source'] ? 'existing' : 'generate',
				'code'        => (string) $settings['coupon_existing_code'],
				'type'        => $settings['coupon_type'],
				'amount'      => (float) $settings['coupon_amount'],
				'expiry_days' => (int) $settings['coupon_expiry_days'],
			);
		}

		/**
		 * Filters the coupon for a step. Return false for no coupon, or an array
		 * with source ("generate" or "existing"), code, type ("percent" or
		 * "fixed_cart"), amount and expiry_days.
		 *
		 * @since 1.2.0
		 * @param array|false $config Coupon settings, or false for no coupon.
		 * @param int         $step   Sequence step.
		 * @param object      $row    Joined email + cart record.
		 */
		$config = apply_filters( 'acrwc_coupon_config', $config, $step, $row );

		if ( ! is_array( $config ) ) {
			return false;
		}

		return wp_parse_args(
			$config,
			array(
				'source'      => 'generate',
				'code'        => '',
				'type'        => 'percent',
				'amount'      => 10,
				'expiry_days' => 3,
			)
		);
	}

	/**
	 * Use a coupon the store owner already made, if it still works.
	 *
	 * @since 1.2.0
	 * @param string $code Coupon code.
	 * @return string The code, or an empty string when it does not exist or has expired.
	 */
	private function resolve_existing_coupon( $code ) {
		$code = wc_format_coupon_code( $code );

		if ( '' === $code || ! wc_get_coupon_id_by_code( $code ) ) {
			return '';
		}

		$expires = ( new \WC_Coupon( $code ) )->get_date_expires();

		return ( $expires && $expires->getTimestamp() < time() ) ? '' : $code;
	}

	/**
	 * Values for the merge tags of one email.
	 *
	 * @since 1.2.0
	 * @param object $row         Joined email + cart record.
	 * @param string $coupon_code Coupon code or empty string.
	 * @return array<string,string>
	 */
	private function merge_values( $row, $coupon_code ) {
		$total = html_entity_decode( wp_strip_all_tags( wc_price( (float) $row->cart_total, array( 'currency' => $row->currency ) ) ), ENT_QUOTES, 'UTF-8' );

		return array(
			'{first_name}'  => $row->first_name ? $row->first_name : __( 'there', 'abandoned-cart-recovery-suite-for-woocommerce' ),
			'{cart_total}'  => $total,
			'{store_name}'  => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'{coupon_code}' => $coupon_code,
			'{site_url}'    => home_url( '/' ),
		);
	}

	/**
	 * Mail headers for a reminder.
	 *
	 * @since 1.2.0
	 * @param int    $step Sequence step.
	 * @param object $row  Joined email + cart record.
	 * @return string[]
	 */
	private function get_headers( $step, $row ) {
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );

		/**
		 * Filters the mail headers of a reminder, for example to add a Bcc.
		 *
		 * @since 1.2.0
		 * @param string[] $headers Header lines.
		 * @param int      $step    Sequence step.
		 * @param object   $row     Joined email + cart record.
		 */
		$filtered = apply_filters( 'acrwc_email_headers', $headers, $step, $row );

		return is_array( $filtered ) && $filtered ? $filtered : $headers;
	}

	/**
	 * Create a single-use WooCommerce coupon restricted to the recipient.
	 *
	 * @since 1.0.0
	 * @param object $row    Cart record.
	 * @param array  $config Coupon settings from get_coupon_config().
	 * @return string The coupon code, or empty string on failure.
	 */
	private function generate_coupon( $row, $config ) {
		$code = strtoupper( 'REVIVE-' . wp_generate_password( 8, false, false ) );

		try {
			$coupon = new \WC_Coupon();
			$coupon->set_code( $code );
			$coupon->set_discount_type( 'fixed_cart' === $config['type'] ? 'fixed_cart' : 'percent' );
			$coupon->set_amount( (float) $config['amount'] );
			$coupon->set_usage_limit( 1 );
			$coupon->set_individual_use( true );
			$coupon->set_email_restrictions( array( $row->email ) );

			$expiry_days = max( 1, (int) $config['expiry_days'] );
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

		/**
		 * Filters the reminder sequence, keyed by step number (1-255).
		 * Each entry is array( 'enabled' => bool, 'delay' => minutes ).
		 *
		 * @since 1.1.0
		 * @param array $steps Sequence steps.
		 */
		return apply_filters( 'acrwc_sequence_steps', $steps );
	}
}
