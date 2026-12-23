<?php
/**
 * Thank you view after a request has been sent.
 *
 * Override: yourtheme/brainlessitc-request-product-quote-for-woocommerce/quote/received.php
 *
 * @package BrainlessITC\RequestAQuote
 * @version 1.0.0
 *
 * @var \BrainlessITC\RequestAQuote\Quote\Quote $quote       Quote.
 * @var string                                  $message     Confirmation message.
 * @var bool                                    $show_prices Show prices.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template file: variables are local to wc_get_template(); woocommerce_* hooks are WooCommerce's own.
?>
<div class="blraq-received">
	<div class="woocommerce-message blraq-received__message" role="status"><?php echo wp_kses_post( wpautop( $message ) ); ?></div>

	<ul class="woocommerce-order-overview blraq-received__overview">
		<li><?php esc_html_e( 'Quote request number:', 'brainlessitc-request-product-quote-for-woocommerce' ); ?> <strong><?php echo esc_html( $quote->get_number() ); ?></strong></li>
		<?php if ( $quote->get_date_created() ) : ?>
			<li><?php esc_html_e( 'Date:', 'brainlessitc-request-product-quote-for-woocommerce' ); ?> <strong><?php echo esc_html( wc_format_datetime( $quote->get_date_created() ) ); ?></strong></li>
		<?php endif; ?>
		<li><?php esc_html_e( 'Email:', 'brainlessitc-request-product-quote-for-woocommerce' ); ?> <strong><?php echo esc_html( $quote->get_customer_email() ); ?></strong></li>
	</ul>

	<?php
	blraq_get_template(
		'emails/quote-items.php',
		array(
			'quote'       => $quote,
			'show_prices' => $show_prices,
			'plain_text'  => false,
			'context'     => 'received',
		)
	);

	/**
	 * Fires after the received view (add-ons link to My Account here).
	 *
	 * @param \BrainlessITC\RequestAQuote\Quote\Quote $quote Quote.
	 */
	do_action( 'blraq_after_quote_received', $quote );
	?>

	<p class="return-to-shop">
		<a class="button wc-backward" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>"><?php esc_html_e( 'Continue shopping', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></a>
	</p>
</div>
