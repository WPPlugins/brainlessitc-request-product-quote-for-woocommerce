<?php
/**
 * Admin new quote request email (plain text).
 *
 * Override: yourtheme/brainlessitc-request-product-quote-for-woocommerce/emails/plain/admin-new-quote.php
 *
 * @package BrainlessITC\RequestAQuote
 * @version 1.0.0
 *
 * @var \BrainlessITC\RequestAQuote\Quote\Quote $quote              Quote.
 * @var string                                  $email_heading      Heading.
 * @var string                                  $additional_content Additional content.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template file: variables are local to wc_get_template(); woocommerce_* hooks are WooCommerce's own.

echo "=\n" . esc_html( wp_strip_all_tags( $email_heading ) ) . "\n=\n\n";

/* translators: 1: customer name, 2: quote number. */
echo esc_html( sprintf( __( '%1$s has requested a quote (#%2$s):', 'brainlessitc-request-product-quote-for-woocommerce' ), $quote->get_customer_name(), $quote->get_number() ) ) . "\n\n";

blraq_get_template(
	'emails/plain/quote-items.php',
	array(
		'quote'         => $quote,
		'show_prices'   => true,
		'sent_to_admin' => true,
	)
);

echo "\n----------\n\n";

foreach ( $quote->get_form_data() as $field ) {
	if ( ! is_array( $field ) || '' === (string) $field['value'] || ( isset( $field['type'] ) && 'system' === $field['type'] ) ) {
		continue;
	}
	echo esc_html( $field['label'] ) . ': ' . esc_html( $field['value'] ) . "\n";
}

echo "\n" . esc_url( $quote->get_admin_url() ) . "\n\n";

if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}

echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
