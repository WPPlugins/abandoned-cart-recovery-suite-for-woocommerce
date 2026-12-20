<?php // phpcs:ignore

/**
 * Admin menu and dashboard page.
 *
 * @package ACRWC
 * @since 1.0.0
 */

namespace ACRWC\Includes\Admin;

defined('ABSPATH') || exit;

/**
 * Menu class.
 *
 * Registers the plugin admin page and loads the React app on it.
 */
class Menu
{

	/**
	 * Admin page slug.
	 */
	const PAGE_SLUG = 'acrwc';

	/**
	 * Setup class.
	 *
	 * @since 1.0.0
	 */
	public function __construct()
	{
		add_action('admin_menu', array($this, 'register_menu'));
		add_action('admin_enqueue_scripts', array($this, 'admin_scripts_callback'));
		add_filter('plugin_action_links_' . ACRWC_BASE, array($this, 'action_links'));
	}

	/**
	 * Register the top-level menu page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_menu()
	{
		add_menu_page(
			__('Abandoned Cart Recovery Suite for WooCommerce', 'abandoned-cart-recovery-suite-for-woocommerce'),
			__('Cart Recovery', 'abandoned-cart-recovery-suite-for-woocommerce'),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array($this, 'render_page'),
			$this->menu_icon(),
			56
		);
	}

	/**
	 * Render the React root element.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render_page()
	{
		echo '<div id="acrwc-root" class="wrap acrwc-wrap"></div>';
	}

	/**
	 * Enqueue the dashboard app only on our page.
	 *
	 * @since 1.0.0
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function admin_scripts_callback($hook)
	{
		if ('toplevel_page_' . self::PAGE_SLUG !== $hook) {
			return;
		}

		acrwc()->enqueue_script('acrwc-admin', 'admin', array('wp-element', 'wp-i18n', 'wp-api-fetch'));
		acrwc()->enqueue_style('acrwc-admin', 'admin');

		wp_localize_script(
			'acrwc-admin',
			'acrwcAdmin',
			array(
				'restUrl' => esc_url_raw(rest_url('acrwc/v1')),
				'nonce'   => wp_create_nonce('wp_rest'),
				'logoUrl' => esc_url(ACRWC_URL . 'assets/img/logo.svg'),
				'version' => ACRWC_VER,
					'roles'   => $this->get_roles(),
			)
		);
	}

	/**
	 * User roles for the "never track" setting.
	 *
	 * @since 1.2.0
	 * @return array<int,array{value:string,label:string}>
	 */
	private function get_roles()
	{
		$roles = array();

		foreach (wp_roles()->get_names() as $key => $name) {
			$roles[] = array(
				'value' => $key,
				'label' => translate_user_role($name),
			);
		}

		return $roles;
	}

	/**
	 * Add a Settings shortcut on the Plugins screen.
	 *
	 * @since 1.0.0
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function action_links($links)
	{
		$links[] = sprintf(
			'<a href="%s">%s</a>',
			esc_url(admin_url('admin.php?page=' . self::PAGE_SLUG)),
			esc_html__('Dashboard', 'abandoned-cart-recovery-suite-for-woocommerce')
		);
		return $links;
	}

	/**
	 * Base64-encoded SVG menu icon.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	private function menu_icon()
	{
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none">'
			. '<path d="M3 4h2.4l1.1 2.2M8 16h9.6a1 1 0 0 0 .97-.76L20.5 8H6.1M8 16 6.5 6.2M8 16l-1.2 2.5" stroke="#a7aaad" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>'
			. '<circle cx="9" cy="20.5" r="1.4" fill="#a7aaad"/><circle cx="16.5" cy="20.5" r="1.4" fill="#a7aaad"/>'
			. '<path d="M12.2 11.6 13.6 13l2.8-2.9" stroke="#a7aaad" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>'
			. '</svg>';

		return 'data:image/svg+xml;base64,' . base64_encode($svg); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}
}
