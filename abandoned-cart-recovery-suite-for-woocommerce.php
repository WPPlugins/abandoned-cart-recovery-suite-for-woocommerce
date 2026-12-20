<?php

/**
 * Plugin Name: Abandoned Cart Recovery Suite for WooCommerce
 * Description: Recover lost WooCommerce sales with automated abandoned cart emails, one-click cart restore links, smart discount coupons, and a recovery analytics dashboard.
 * Version:     1.2.0
 * Author:      Tazeen Ehsan
 * Author URI:  https://tazeenehsan.github.io/
 * Text Domain: abandoned-cart-recovery-suite-for-woocommerce
 * Domain Path: /languages
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * License:     GPLv3
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
 *
 * WC requires at least: 7.0
 * WC tested up to: 10.0
 *
 * @package ACRWC 
 */

use ACRWC\Includes\Initialization;
use ACRWC\Includes\Installer;

defined('ABSPATH') || exit;

// Define constants.
define('ACRWC_VER', '1.2.0');
define('ACRWC_URL', plugin_dir_url(__FILE__));
define('ACRWC_PATH', plugin_dir_path(__FILE__));
define('ACRWC_BASE', plugin_basename(__FILE__));
define('ACRWC_FILE', __FILE__);
// Version of the action hooks add-ons can rely on. Raise it when hooks are added.
define('ACRWC_HOOKS_VERSION', 3);

spl_autoload_register('acrwc_autoloader');

/**
 * Autoloader for ACRWC namespace classes.
 *
 * Maps ACRWC\Includes\Cart\Tracker to includes/cart/class-tracker.php
 * following the WordPress file naming convention.
 *
 * @since 1.0.0
 * @param string $class_name The fully-qualified class name.
 * @return void
 */
function acrwc_autoloader($class_name)
{
	$namespace = 'ACRWC\\';

	if (strncmp($namespace, $class_name, strlen($namespace)) !== 0) {
		return;
	}

	$relative_class = substr($class_name, strlen($namespace));
	$segments       = explode('\\', $relative_class);
	$file_name      = array_pop($segments);

	$subfolder = strtolower(
		implode(
			'/',
			array_map(
				function ($segment) {
					return str_replace('_', '-', $segment);
				},
				$segments
			)
		)
	);

	$file_name = strtolower(
		preg_replace(
			'/([a-z0-9])([A-Z])/',
			'$1-$2',
			str_replace('_', '-', $file_name)
		)
	);

	$file = rtrim(ACRWC_PATH . $subfolder, '/') . '/class-' . $file_name . '.php';

	if (file_exists($file)) {
		require_once $file;
	}
}

// Custom cron interval — registered unconditionally so it is available
// during activation and for WP-Cron requests.
add_filter(
	'cron_schedules', // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
	function ($schedules) {
		if (! isset($schedules['acrwc_fifteen_minutes'])) {
			$schedules['acrwc_fifteen_minutes'] = array(
				'interval' => 15 * MINUTE_IN_SECONDS,
				'display'  => __('Every 15 Minutes (Abandoned Cart Recovery)', 'abandoned-cart-recovery-suite-for-woocommerce'),
			);
		}
		return $schedules;
	}
);

// Activation / deactivation hooks.
register_activation_hook(__FILE__, array(Installer::class, 'activate'));
register_deactivation_hook(__FILE__, array(Installer::class, 'deactivate'));

if (! function_exists('acrwc')) {
	/**
	 * Returns the shared helper Functions instance.
	 *
	 * @since 1.0.0
	 * @return \ACRWC\Includes\Common\Functions
	 */
	function acrwc()
	{
		return \ACRWC\Includes\Common\Functions::get_instance();
	}
}

add_action('plugins_loaded', 'acrwc_init');

/**
 * Boot the plugin once all plugins are loaded.
 *
 * @since 1.0.0
 * @return void
 */
function acrwc_init()
{
	if (! class_exists('WooCommerce')) {
		add_action('admin_notices', 'acrwc_missing_wc_notice');
		return;
	}

	Installer::maybe_update();

	new Initialization();
}

/**
 * Admin notice shown when WooCommerce is not active.
 *
 * @since 1.0.0
 * @return void
 */
function acrwc_missing_wc_notice()
{
	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html__('Abandoned Cart Recovery Suite for WooCommerce requires WooCommerce to be installed and activated.', 'abandoned-cart-recovery-suite-for-woocommerce')
	);
}

// Declare compatibility with WooCommerce HPOS (Custom Order Tables) and Cart/Checkout Blocks.
add_action(
	'before_woocommerce_init',
	function () {
		if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
		}
	}
);
