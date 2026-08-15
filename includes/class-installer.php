<?php // phpcs:ignore
/**
 * Activation, deactivation and upgrade routines.
 *
 * @package ACRWC
 * @since 1.0.0
 */

namespace ACRWC\Includes;

defined( 'ABSPATH' ) || exit;

/**
 * Installer class.
 *
 * Creates the custom tables, schedules cron events and stores defaults.
 */
class Installer {

	/**
	 * Carts table name (without prefix).
	 */
	const CARTS_TABLE = 'acrwc_carts';

	/**
	 * Email log table name (without prefix).
	 */
	const EMAILS_TABLE = 'acrwc_emails';

	/**
	 * Cron hook fired every 15 minutes to process the queue.
	 */
	const CRON_HOOK = 'acrwc_process_queue';

	/**
	 * Daily cron hook for data cleanup.
	 */
	const CLEANUP_HOOK = 'acrwc_daily_cleanup';

	/**
	 * Runs on plugin activation.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function activate() {
		self::create_tables();
		self::schedule_events();

		// Store defaults only once so user changes survive re-activation.
		if ( false === get_option( 'acrwc_settings' ) ) {
			add_option( 'acrwc_settings', Common\Functions::get_instance()->default_settings() );
		}

		update_option( 'acrwc_version', ACRWC_VER );
	}

	/**
	 * Runs on plugin deactivation.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( self::CLEANUP_HOOK );
	}

	/**
	 * Run upgrade routines when the stored version differs.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function maybe_update() {
		$stored = get_option( 'acrwc_version' );

		if ( ACRWC_VER === $stored ) {
			return;
		}

		self::create_tables();
		self::schedule_events();
		update_option( 'acrwc_version', ACRWC_VER );
	}

	/**
	 * Create or update the custom database tables.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$carts_table     = $wpdb->prefix . self::CARTS_TABLE;
		$emails_table    = $wpdb->prefix . self::EMAILS_TABLE;

		$sql = "CREATE TABLE {$carts_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED DEFAULT NULL,
			session_key VARCHAR(191) NOT NULL,
			email VARCHAR(191) DEFAULT NULL,
			first_name VARCHAR(100) DEFAULT NULL,
			cart_contents LONGTEXT NULL,
			cart_total DECIMAL(19,4) NOT NULL DEFAULT 0,
			currency VARCHAR(10) DEFAULT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			unsubscribed TINYINT(1) NOT NULL DEFAULT 0,
			recovery_token VARCHAR(64) NOT NULL,
			abandoned_at DATETIME DEFAULT NULL,
			recovered_at DATETIME DEFAULT NULL,
			created_at DATETIME DEFAULT NULL,
			updated_at DATETIME DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY recovery_token (recovery_token),
			KEY session_key (session_key),
			KEY email (email),
			KEY status (status),
			KEY abandoned_at (abandoned_at)
		) {$charset_collate};

		CREATE TABLE {$emails_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			cart_id BIGINT UNSIGNED NOT NULL,
			step TINYINT UNSIGNED NOT NULL DEFAULT 1,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			coupon_code VARCHAR(50) DEFAULT NULL,
			scheduled_at DATETIME DEFAULT NULL,
			sent_at DATETIME DEFAULT NULL,
			opened_at DATETIME DEFAULT NULL,
			clicked_at DATETIME DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY cart_id (cart_id),
			KEY status (status),
			KEY scheduled_at (scheduled_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Schedule the recurring cron events.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function schedule_events() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'acrwc_fifteen_minutes', self::CRON_HOOK );
		}

		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK );
		}
	}
}
