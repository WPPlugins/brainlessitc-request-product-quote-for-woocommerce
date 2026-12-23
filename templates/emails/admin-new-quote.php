<?php
/**
 * Admin new quote request email (HTML).
 *
 * Override: yourtheme/brainlessitc-request-product-quote-for-woocommerce/emails/admin-new-quote.php
 *
 * @package BrainlessITC\RequestAQuote
 * @version 1.0.0
 *
 * @var \BrainlessITC\RequestAQuote\Quote\Quote $quote              Quote.
 * @var string                                  $email_heading      Heading.
 * @var string                                  $additional_content Additional content.
 * @var bool                                    $sent_to_admin      Sent to admin.
 * @var bool                                    $plain_text         Plain text.
 * @var \WC_Email                               $email              Email.
 * @var bool                                    $show_prices        Show prices.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template file: variables are local to wc_get_template(); woocommerce_* hooks are WooCommerce's own.

do_action( 'woocommerce_email_header', $email_heading, $email );
?>
<p>
	<?php
	/* translators: 1: customer name, 2: quote number. */
	echo esc_html( sprintf( __( '%1$s has requested a quote (#%2$s):', 'brainlessitc-request-product-quote-for-woocommerce' ), $quote->get_customer_name(), $quote->get_number() ) );
	?>
</p>
<?php
blraq_get_template(
	'emails/quote-items.php',
	array(
		'quote'         => $quote,
		'show_prices'   => true,
		'sent_to_admin' => true,
		'context'       => 'email',
	)
);
blraq_get_template(
	'emails/quote-details.php',
	array(
		'quote'         => $quote,
		'sent_to_admin' => true,
	)
);
?>
<p>
	<a href="<?php echo esc_url( $quote->get_admin_url() ); ?>"><?php esc_html_e( 'View and manage this quote request', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></a>
</p>
<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
