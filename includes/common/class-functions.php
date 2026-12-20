<?php // phpcs:ignore
/**
 * Shared helper functions.
 *
 * @package ACRWC
 * @since 1.0.0
 */

namespace ACRWC\Includes\Common;

use ACRWC\Includes\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Functions class.
 *
 * Central helpers: settings access, table names and asset loading.
 */
class Functions {

	/**
	 * Singleton instance.
	 *
	 * @var Functions|null
	 */
	private static $instance = null;

	/**
	 * Runtime cache of settings.
	 *
	 * @var array|null
	 */
	private $settings = null;

	/**
	 * Get the shared instance.
	 *
	 * @since 1.0.0
	 * @return Functions
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Default plugin settings.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	public function default_settings() {
		return array(
			// Tracking.
			'abandon_threshold'        => 15,    // Minutes of inactivity before a cart counts as abandoned.
			'track_interval'           => 10,    // Seconds the frontend debounces before capturing.
			'consent_required'         => false, // Ask for consent before tracking guests.
			'consent_text'             => __( 'Email me about my order and cart reminders.', 'abandoned-cart-recovery-suite-for-woocommerce' ),
			'exclude_emails'           => '',    // One address or domain per line. Never tracked.
			'exclude_roles'            => array(), // User roles that are never tracked.

			// Email steps: delay is in minutes after abandonment. An empty message keeps the built-in text.
			'email1_enabled'           => true,
			'email1_delay'             => 60,
			'email1_subject'           => __( 'You left something behind!', 'abandoned-cart-recovery-suite-for-woocommerce' ),
			'email1_message'           => '',
			'email2_enabled'           => true,
			'email2_delay'             => 1440,
			'email2_subject'           => __( 'Still thinking it over? Here is a little gift', 'abandoned-cart-recovery-suite-for-woocommerce' ),
			'email2_message'           => '',
			'email3_enabled'           => true,
			'email3_delay'             => 4320,
			'email3_subject'           => __( 'Last chance — your cart is about to expire', 'abandoned-cart-recovery-suite-for-woocommerce' ),
			'email3_message'           => '',

			// Coupon.
			'coupon_enabled'           => false,
			'coupon_step'              => 2,         // Which email includes the coupon.
			'coupon_source'            => 'generate', // generate | existing.
			'coupon_existing_code'     => '',        // Used when coupon_source is "existing".
			'coupon_type'              => 'percent', // percent | fixed_cart.
			'coupon_amount'            => 10,
			'coupon_expiry_days'       => 3,

			// Notifications to the store owner. Off unless switched on.
			'admin_notify_abandoned'   => false,
			'admin_notify_recovered'   => false,
			'admin_notify_email'       => '',        // Empty uses the site admin email.

			// Data management.
			'retention_days'           => 30,    // Delete cart records older than this. 0 disables cleanup.
			'delete_data_on_uninstall' => false,
		);
	}

	/**
	 * Get all settings merged with defaults.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	public function get_settings() {
		if ( null === $this->settings ) {
			$saved          = get_option( 'acrwc_settings', array() );
			$this->settings = wp_parse_args( is_array( $saved ) ? $saved : array(), $this->default_settings() );
		}
		return $this->settings;
	}

	/**
	 * Get a single setting value.
	 *
	 * @since 1.0.0
	 * @param string $key     Setting key.
	 * @param mixed  $fallback Fallback when the key is unknown.
	 * @return mixed
	 */
	public function get_setting( $key, $fallback = null ) {
		$settings = $this->get_settings();
		return isset( $settings[ $key ] ) ? $settings[ $key ] : $fallback;
	}

	/**
	 * Sanitize and persist settings coming from the REST API.
	 *
	 * Unknown keys are dropped; every known key is cast to the type of
	 * its default value.
	 *
	 * @since 1.0.0
	 * @param array $input Raw key-value pairs.
	 * @return array The sanitized settings that were saved.
	 */
	public function save_settings( $input ) {
		$defaults = $this->default_settings();
		$current  = $this->get_settings();

		foreach ( $defaults as $key => $default_value ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}

			$value = $input[ $key ];

			if ( is_bool( $default_value ) ) {
				$current[ $key ] = rest_sanitize_boolean( $value );
			} elseif ( is_int( $default_value ) ) {
				$current[ $key ] = absint( $value );
			} elseif ( is_float( $default_value ) ) {
				$current[ $key ] = (float) $value;
			} elseif ( is_array( $default_value ) ) {
				$current[ $key ] = array_values( array_unique( array_filter( array_map( 'sanitize_key', is_array( $value ) ? $value : array() ) ) ) );
			} elseif ( in_array( $key, $this->multiline_keys(), true ) ) {
				$current[ $key ] = sanitize_textarea_field( (string) $value );
			} else {
				$current[ $key ] = sanitize_text_field( (string) $value );
			}
		}

		// Constrain enumerated values.
		if ( ! in_array( $current['coupon_type'], array( 'percent', 'fixed_cart' ), true ) ) {
			$current['coupon_type'] = 'percent';
		}
		if ( ! in_array( $current['coupon_source'], array( 'generate', 'existing' ), true ) ) {
			$current['coupon_source'] = 'generate';
		}
		$current['coupon_step']          = min( max( (int) $current['coupon_step'], 1 ), 3 );
		$current['admin_notify_email']   = sanitize_email( (string) $current['admin_notify_email'] );
		$current['coupon_existing_code'] = function_exists( 'wc_format_coupon_code' )
			? wc_format_coupon_code( (string) $current['coupon_existing_code'] )
			: strtolower( (string) $current['coupon_existing_code'] );

		update_option( 'acrwc_settings', $current );
		$this->settings = $current;

		return $current;
	}

	/**
	 * Settings that hold several lines of text, so line breaks are kept.
	 *
	 * @since 1.2.0
	 * @return string[]
	 */
	private function multiline_keys() {
		return array( 'exclude_emails', 'email1_message', 'email2_message', 'email3_message' );
	}

	/**
	 * Whether a shopper is on the "never track" list, by address or user role.
	 *
	 * @since 1.2.0
	 * @param string $email Shopper email.
	 * @return bool
	 */
	public function is_excluded( $email ) {
		$rules = Exclusions::parse( $this->get_setting( 'exclude_emails', '' ) );

		if ( $rules && Exclusions::email_matches( $email, $rules ) ) {
			return true;
		}

		$roles = (array) $this->get_setting( 'exclude_roles', array() );
		if ( $roles && is_email( $email ) ) {
			$user = get_user_by( 'email', $email );

			if ( $user && array_intersect( $roles, (array) $user->roles ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Remember that an address opted out. Kept outside the carts table so the
	 * retention cleanup does not erase the opt-out.
	 *
	 * @since 1.1.0
	 * @param string $email Email address.
	 * @return void
	 */
	public function add_unsubscribed( $email ) {
		$list = (array) get_option( 'acrwc_unsubscribed', array() );

		$list[ $this->email_hash( $email ) ] = 1;

		update_option( 'acrwc_unsubscribed', $list, false );
	}

	/**
	 * Whether an address has ever unsubscribed.
	 *
	 * @since 1.1.0
	 * @param string $email Email address.
	 * @return bool
	 */
	public function is_unsubscribed( $email ) {
		global $wpdb;

		$list = (array) get_option( 'acrwc_unsubscribed', array() );
		if ( isset( $list[ $this->email_hash( $email ) ] ) ) {
			return true;
		}

		// Opt-outs made before the list existed are only on the cart rows.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (bool) $wpdb->get_var(
			$wpdb->prepare( 'SELECT 1 FROM %i WHERE email = %s AND unsubscribed = 1 LIMIT 1', $this->carts_table(), $email )
		);
	}

	/**
	 * Case-insensitive hash, so the opt-out list holds no readable addresses.
	 *
	 * @param string $email Email address.
	 * @return string
	 */
	private function email_hash( $email ) {
		return hash( 'sha256', strtolower( trim( (string) $email ) ) );
	}

	/**
	 * Fully-prefixed carts table name.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function carts_table() {
		global $wpdb;
		return $wpdb->prefix . Installer::CARTS_TABLE;
	}

	/**
	 * Fully-prefixed email log table name.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function emails_table() {
		global $wpdb;
		return $wpdb->prefix . Installer::EMAILS_TABLE;
	}

	/**
	 * Current UTC datetime in MySQL format.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Generate a URL-safe random token.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function generate_token() {
		return wp_generate_password( 40, false, false );
	}

	/**
	 * Enqueue a built script with its generated asset file.
	 *
	 * @since 1.0.0
	 * @param string $handle Script handle.
	 * @param string $name   Build file name without extension.
	 * @param array  $extra_deps Additional dependencies.
	 * @return void
	 */
	public function enqueue_script( $handle, $name, $extra_deps = array() ) {
		$asset_file = ACRWC_PATH . 'assets/build/' . $name . '.asset.php';
		$asset      = file_exists( $asset_file )
			? require $asset_file
			: array(
				'dependencies' => array(),
				'version'      => ACRWC_VER,
			);

		wp_enqueue_script(
			$handle,
			ACRWC_URL . 'assets/build/' . $name . '.js',
			array_merge( $asset['dependencies'], $extra_deps ),
			$asset['version'],
			true
		);
	}

	/**
	 * Enqueue a built stylesheet.
	 *
	 * @since 1.0.0
	 * @param string $handle Style handle.
	 * @param string $name   Build file name without extension.
	 * @param array  $deps   Style dependencies.
	 * @return void
	 */
	public function enqueue_style( $handle, $name, $deps = array() ) {
		$file = ACRWC_PATH . 'assets/build/' . $name . '.css';
		if ( ! file_exists( $file ) ) {
			return;
		}

		wp_enqueue_style(
			$handle,
			ACRWC_URL . 'assets/build/' . $name . '.css',
			$deps,
			ACRWC_VER
		);
	}
}
