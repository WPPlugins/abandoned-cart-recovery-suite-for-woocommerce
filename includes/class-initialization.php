<?php // phpcs:ignore
/**
 * Initialization action.
 *
 * @package ACRWC
 * @since 1.0.0
 */

namespace ACRWC\Includes;

use ACRWC\Includes\Admin\Menu;
use ACRWC\Includes\Cart\Recovery;
use ACRWC\Includes\Cart\Tracker;
use ACRWC\Includes\Cron\Cleanup;
use ACRWC\Includes\Email\Admin_Notifications;
use ACRWC\Includes\Email\Scheduler;
use ACRWC\Includes\Restapi\RequestApi;

defined( 'ABSPATH' ) || exit;

/**
 * Initialization class.
 *
 * Wires every plugin component together.
 */
class Initialization {

	/**
	 * Setup class.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->requires();

		add_action( 'wp_enqueue_scripts', array( $this, 'frontend_scripts_callback' ) );
	}

	/**
	 * Instantiate all components.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function requires() {
		new Tracker();
		new Recovery();
		new Scheduler();
		new Admin_Notifications();
		new Cleanup();
		new RequestApi();

		if ( is_admin() ) {
			new Menu();
		}
	}

	/**
	 * Frontend CSS and JS.
	 *
	 * Only loaded on cart and checkout, where tracking happens.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function frontend_scripts_callback() {
		if ( ! is_cart() && ! is_checkout() ) {
			return;
		}

		acrwc()->enqueue_script( 'acrwc-frontend', 'frontend' );
		acrwc()->enqueue_style( 'acrwc-frontend', 'frontend' );

		wp_localize_script(
			'acrwc-frontend',
			'acrwcData',
			array(
				'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
				'nonce'           => wp_create_nonce( 'acrwc_capture' ),
				'debounce'        => (int) acrwc()->get_setting( 'track_interval', 10 ),
				'consentRequired' => (bool) acrwc()->get_setting( 'consent_required', false ),
			)
		);
	}
}
