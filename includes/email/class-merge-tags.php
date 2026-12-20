<?php // phpcs:ignore
/**
 * Merge tags for reminder emails.
 *
 * @package ACRWC
 * @since 1.2.0
 */

namespace ACRWC\Includes\Email;

defined( 'ABSPATH' ) || exit;

/**
 * Merge_Tags class.
 *
 * Replaces the tags below in an email subject or message. Only these exact
 * tags are touched, so any other text in braces is left as it is.
 */
class Merge_Tags {

	/**
	 * The tags that can be used, with a short label for the settings screen.
	 *
	 * @since 1.2.0
	 * @return array<string,string> Tag => description.
	 */
	public static function available() {
		return array(
			'{first_name}'  => __( 'Customer first name', 'abandoned-cart-recovery-suite-for-woocommerce' ),
			'{cart_total}'  => __( 'Cart total', 'abandoned-cart-recovery-suite-for-woocommerce' ),
			'{store_name}'  => __( 'Store name', 'abandoned-cart-recovery-suite-for-woocommerce' ),
			'{coupon_code}' => __( 'Coupon code (empty if the email has none)', 'abandoned-cart-recovery-suite-for-woocommerce' ),
			'{site_url}'    => __( 'Store address', 'abandoned-cart-recovery-suite-for-woocommerce' ),
		);
	}

	/**
	 * Replace the known tags in a text.
	 *
	 * @since 1.2.0
	 * @param string               $text   Text that may hold tags.
	 * @param array<string,string> $values Tag => replacement, for example '{first_name}' => 'Alex'.
	 * @return string
	 */
	public static function replace( $text, $values ) {
		$text = (string) $text;

		if ( false === strpos( $text, '{' ) ) {
			return $text;
		}

		$search  = array();
		$replace = array();

		foreach ( self::available() as $tag => $unused_label ) {
			if ( isset( $values[ $tag ] ) ) {
				$search[]  = $tag;
				$replace[] = (string) $values[ $tag ];
			}
		}

		return str_replace( $search, $replace, $text );
	}
}
