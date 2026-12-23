<?php
/**
 * Empty quote list.
 *
 * Override: yourtheme/brainlessitc-request-product-quote-for-woocommerce/quote/empty.php
 *
 * @package BrainlessITC\RequestAQuote
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template file: variables are local to wc_get_template(); woocommerce_* hooks are WooCommerce's own.
?>
<div class="blraq-empty">
	<p class="blraq-empty__message"><?php esc_html_e( 'Your quote list is currently empty.', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></p>
	<p class="return-to-shop">
		<a class="button wc-backward" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>"><?php esc_html_e( 'Browse products', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></a>
	</p>
</div>
