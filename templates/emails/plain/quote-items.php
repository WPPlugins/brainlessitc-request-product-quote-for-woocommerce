<?php
/**
 * Quote items (plain text emails).
 *
 * Override: yourtheme/brainlessitc-request-product-quote-for-woocommerce/emails/plain/quote-items.php
 *
 * @package BrainlessITC\RequestAQuote
 * @version 1.0.0
 *
 * @var \BrainlessITC\RequestAQuote\Quote\Quote $quote         Quote.
 * @var bool                                    $show_prices   Show prices.
 * @var bool                                    $sent_to_admin Admin.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template file: variables are local to wc_get_template(); woocommerce_* hooks are WooCommerce's own.

$sent_to_admin = ! empty( $sent_to_admin );
$currency      = $quote->get_currency();
$total         = null;

foreach ( $quote->get_items() as $item ) {
	$product = wc_get_product( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] );
	$price   = $item['price'];
	if ( ! $sent_to_admin && ( empty( $show_prices ) || ( $product && blraq()->products->hides_price( $product ) ) ) ) {
		$price = null;
	}
	$price = apply_filters( 'blraq_display_item_price', $price, $item, $quote, $sent_to_admin );

	echo esc_html( $item['name'] );
	$attributes = blraq_format_item_variation( $item, true );
	if ( '' !== $attributes ) {
		echo ' (' . esc_html( $attributes ) . ')';
	}
	echo ' × ' . esc_html( wc_stock_amount( $item['quantity'] ) );
	if ( null !== $price ) {
		$line   = (float) $price * (float) $item['quantity'];
		$total  = (float) $total + $line;
		echo ' = ' . esc_html( html_entity_decode( wp_strip_all_tags( wc_price( $line, array( 'currency' => $currency ) ) ), ENT_QUOTES, 'UTF-8' ) );
	}
	if ( $item['sku'] ) {
		echo "\n" . esc_html__( 'SKU:', 'brainlessitc-request-product-quote-for-woocommerce' ) . ' ' . esc_html( $item['sku'] );
	}
	echo "\n\n";
}

$totals = apply_filters(
	'blraq_quote_totals_rows',
	null !== $total ? array(
		'total' => array(
			'label' => __( 'Estimated total', 'brainlessitc-request-product-quote-for-woocommerce' ),
			'value' => wc_price( $total, array( 'currency' => $currency ) ),
		),
	) : array(),
	$quote,
	$total,
	$sent_to_admin
);

foreach ( $totals as $total_row ) {
	echo esc_html( $total_row['label'] ) . ': ' . esc_html( html_entity_decode( wp_strip_all_tags( $total_row['value'] ), ENT_QUOTES, 'UTF-8' ) ) . "\n";
}
