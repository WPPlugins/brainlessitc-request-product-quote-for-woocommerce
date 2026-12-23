<?php
/**
 * Shown instead of the form when guests cannot request quotes.
 *
 * Override: yourtheme/brainlessitc-request-product-quote-for-woocommerce/quote/login-required.php
 *
 * @package BrainlessITC\RequestAQuote
 * @version 1.0.0
 *
 * @var string $login_url Login URL.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template file: variables are local to wc_get_template(); woocommerce_* hooks are WooCommerce's own.
?>
<div class="blraq-login-required woocommerce-info">
	<?php esc_html_e( 'Please log in to send your quote request.', 'brainlessitc-request-product-quote-for-woocommerce' ); ?>
	<a class="button" href="<?php echo esc_url( add_query_arg( 'redirect_to', rawurlencode( blraq_get_quote_page_url() ), $login_url ) ); ?>"><?php esc_html_e( 'Log in', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></a>
</div>
