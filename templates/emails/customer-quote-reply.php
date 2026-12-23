<?php
/**
 * Customer quote reply email (HTML).
 *
 * Override: yourtheme/brainlessitc-request-product-quote-for-woocommerce/emails/customer-quote-reply.php
 *
 * @package BrainlessITC\RequestAQuote
 * @version 1.0.0
 *
 * @var \BrainlessITC\RequestAQuote\Quote\Quote $quote              Quote.
 * @var string                                  $email_heading      Heading.
 * @var string                                  $additional_content Additional content.
 * @var string                                  $message            Reply message.
 * @var \WC_Email                               $email              Email.
 * @var bool                                    $show_prices        Show prices.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template file: variables are local to wc_get_template(); woocommerce_* hooks are WooCommerce's own.

do_action( 'woocommerce_email_header', $email_heading, $email );
?>
<p>
	<?php
	$first = $quote->get_field( 'first_name' );
	/* translators: %s: customer first name. */
	echo esc_html( $first ? sprintf( __( 'Hi %s,', 'brainlessitc-request-product-quote-for-woocommerce' ), $first ) : __( 'Hi there,', 'brainlessitc-request-product-quote-for-woocommerce' ) );
	?>
</p>
<blockquote style="margin:0 0 24px;padding:12px 16px;border-left:4px solid #e5e5e5;">
	<?php echo wp_kses_post( wpautop( wptexturize( $message ) ) ); ?>
</blockquote>
<?php /* translators: %s: quote number. */ ?>
<h2><?php echo esc_html( sprintf( __( 'Your quote request #%s', 'brainlessitc-request-product-quote-for-woocommerce' ), $quote->get_number() ) ); ?></h2>
<?php
blraq_get_template(
	'emails/quote-items.php',
	array(
		'quote'         => $quote,
		'show_prices'   => $show_prices,
		'sent_to_admin' => false,
		'context'       => 'email',
	)
);

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
