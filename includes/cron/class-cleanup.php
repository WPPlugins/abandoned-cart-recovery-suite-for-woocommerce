<?php // phpcs:ignore
/**
 * Scheduled data cleanup.
 *
 * @package ACRWC
 * @since 1.0.0
 */

namespace ACRWC\Includes\Cron;

use ACRWC\Includes\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Cleanup class.
 *
 * Removes cart and email records older than the configured retention
 * period so the tables never grow unbounded.
 */
class Cleanup {

	/**
	 * Setup class.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( Installer::CLEANUP_HOOK, array( $this, 'run' ) );
	}

	/**
	 * Delete old records.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function run() {
		global $wpdb;

		$retention_days = (int) acrwc()->get_setting( 'retention_days', 30 );
		if ( $retention_days <= 0 ) {
			return;
		}

		$carts_table  = acrwc()->carts_table();
		$emails_table = acrwc()->emails_table();
		$cutoff       = gmdate( 'Y-m-d H:i:s', time() - ( $retention_days * DAY_IN_SECONDS ) );

		// Delete email logs of expired carts first, then the carts.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				'DELETE e FROM %i e
				INNER JOIN %i c ON c.id = e.cart_id
				WHERE c.updated_at < %s',
				$emails_table,
				$carts_table,
				$cutoff
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE updated_at < %s',
				$carts_table,
				$cutoff
			)
		);
	}
}
