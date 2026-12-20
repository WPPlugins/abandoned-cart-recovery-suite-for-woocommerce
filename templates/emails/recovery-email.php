<?php
/**
 * Abandoned cart recovery email template.
 *
 * This template can be overridden by copying it to
 * yourtheme/woocommerce/emails/recovery-email.php
 *
 * Available variables:
 *
 * @var string $first_name      Customer first name (may be empty).
 * @var array  $items           Saved cart items (WooCommerce session format).
 * @var string $cart_total      Formatted cart total (HTML).
 * @var int    $step            Email sequence step.
 * @var string $custom_message  Replaces the built-in intro text when not empty.
 * @var string $coupon_code     Coupon code or empty string.
 * @var string $recovery_url    One-click cart restore URL.
 * @var string $unsubscribe_url Unsubscribe URL.
 * @var string $open_pixel_url  Open-tracking pixel URL.
 *
 * @package ACRWC
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

$acrwc_greeting_name = $first_name ? $first_name : __( 'there', 'abandoned-cart-recovery-suite-for-woocommerce' );

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Rendering WooCommerce's own email header.
do_action( 'woocommerce_email_header', __( 'Your cart is waiting!', 'abandoned-cart-recovery-suite-for-woocommerce' ), null );
?>

<p>
	<?php
	/* translators: %s: customer first name */
	printf( esc_html__( 'Hi %s,', 'abandoned-cart-recovery-suite-for-woocommerce' ), esc_html( $acrwc_greeting_name ) );
	?>
</p>

<?php if ( ! empty( $custom_message ) ) : ?>
	<?php echo wp_kses_post( wpautop( esc_html( $custom_message ) ) ); ?>
<?php elseif ( 1 === $step ) : ?>
	<p><?php esc_html_e( 'It looks like you left some items in your cart. No worries — we saved everything for you!', 'abandoned-cart-recovery-suite-for-woocommerce' ); ?></p>
<?php elseif ( 2 === $step ) : ?>
	<p><?php esc_html_e( 'Still thinking it over? We would hate for you to miss out on your items.', 'abandoned-cart-recovery-suite-for-woocommerce' ); ?></p>
<?php else : ?>
	<p><?php esc_html_e( 'This is your last chance! Your saved cart is about to expire.', 'abandoned-cart-recovery-suite-for-woocommerce' ); ?></p>
<?php endif; ?>

<?php if ( ! empty( $items ) ) : ?>
	<table cellpadding="8" cellspacing="0" width="100%" style="border:1px solid #e4e4e4;border-collapse:collapse;margin:16px 0;">
		<thead>
			<tr style="background:#f8f8f8;">
				<th align="left" style="border-bottom:1px solid #e4e4e4;"><?php esc_html_e( 'Product', 'abandoned-cart-recovery-suite-for-woocommerce' ); ?></th>
				<th align="center" style="border-bottom:1px solid #e4e4e4;"><?php esc_html_e( 'Quantity', 'abandoned-cart-recovery-suite-for-woocommerce' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php
			foreach ( $items as $acrwc_item ) {
				$acrwc_product_id = ! empty( $acrwc_item['variation_id'] ) ? (int) $acrwc_item['variation_id'] : (int) ( $acrwc_item['product_id'] ?? 0 );
				$acrwc_product    = $acrwc_product_id ? wc_get_product( $acrwc_product_id ) : false;

				if ( ! $acrwc_product ) {
					continue;
				}
				?>
				<tr>
					<td style="border-bottom:1px solid #f0f0f0;"><?php echo esc_html( $acrwc_product->get_name() ); ?></td>
					<td align="center" style="border-bottom:1px solid #f0f0f0;"><?php echo esc_html( $acrwc_item['quantity'] ?? 1 ); ?></td>
				</tr>
				<?php
			}
			?>
		</tbody>
	</table>
<?php endif; ?>

<p>
	<?php
	/* translators: %s: formatted cart total */
	printf( esc_html__( 'Cart total: %s', 'abandoned-cart-recovery-suite-for-woocommerce' ), wp_kses_post( $cart_total ) );
	?>
</p>

<?php if ( $coupon_code ) : ?>
	<div style="background:#f4f8ff;border:1px dashed #3858e9;border-radius:6px;padding:14px 18px;margin:16px 0;text-align:center;">
		<strong><?php esc_html_e( 'Your exclusive discount code:', 'abandoned-cart-recovery-suite-for-woocommerce' ); ?></strong><br />
		<span style="font-size:1.5em;letter-spacing:2px;color:#3858e9;font-weight:700;"><?php echo esc_html( $coupon_code ); ?></span><br />
		<small><?php esc_html_e( 'Applied automatically when you use the button below.', 'abandoned-cart-recovery-suite-for-woocommerce' ); ?></small>
	</div>
<?php endif; ?>

<p style="text-align:center;margin:28px 0;">
	<a href="<?php echo esc_url( $recovery_url ); ?>"
		style="background-color:#3858e9;color:#ffffff;padding:14px 32px;text-decoration:none;border-radius:6px;font-weight:bold;display:inline-block;">
		<?php esc_html_e( 'Restore My Cart', 'abandoned-cart-recovery-suite-for-woocommerce' ); ?>
	</a>
</p>

<p style="color:#888;font-size:.85em;">
	<?php esc_html_e( 'You are receiving this reminder because you started an order in our store.', 'abandoned-cart-recovery-suite-for-woocommerce' ); ?>
	<a href="<?php echo esc_url( $unsubscribe_url ); ?>" style="color:#888;"><?php esc_html_e( 'Unsubscribe from cart reminders', 'abandoned-cart-recovery-suite-for-woocommerce' ); ?></a>
</p>

<img src="<?php echo esc_url( $open_pixel_url ); ?>" width="1" height="1" alt="" style="display:none;" />

<?php
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Rendering WooCommerce's own email footer.
do_action( 'woocommerce_email_footer', null );
?>
