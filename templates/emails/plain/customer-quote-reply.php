<?php
/**
 * Customer quote reply email (plain text).
 *
 * Override: yourtheme/brainlessitc-request-product-quote-for-woocommerce/emails/plain/customer-quote-reply.php
 *
 * @package BrainlessITC\RequestAQuote
 * @version 1.0.0
 *
 * @var \BrainlessITC\RequestAQuote\Quote\Quote $quote              Quote.
 * @var string                                  $email_heading      Heading.
 * @var string                                  $additional_content Additional content.
 * @var string                                  $message            Message.
 * @var bool                                    $show_prices        Show prices.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template file: variables are local to wc_get_template(); woocommerce_* hooks are WooCommerce's own.

echo "=\n" . esc_html( wp_strip_all_tags( $email_heading ) ) . "\n=\n\n";

$first = $quote->get_field( 'first_name' );
/* translators: %s: customer first name. */
echo esc_html( $first ? sprintf( __( 'Hi %s,', 'brainlessitc-request-product-quote-for-woocommerce' ), $first ) : __( 'Hi there,', 'brainlessitc-request-product-quote-for-woocommerce' ) ) . "\n\n";

echo esc_html( wp_strip_all_tags( $message ) ) . "\n\n----------\n\n";

/* translators: %s: quote number. */
echo esc_html( sprintf( __( 'Your quote request #%s', 'brainlessitc-request-product-quote-for-woocommerce' ), $quote->get_number() ) ) . "\n\n";

blraq_get_template(
	'emails/plain/quote-items.php',
	array(
		'quote'         => $quote,
		'show_prices'   => $show_prices,
		'sent_to_admin' => false,
	)
);

echo "\n";

if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}

echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
