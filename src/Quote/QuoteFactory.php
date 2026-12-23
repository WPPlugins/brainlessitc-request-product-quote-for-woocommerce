<?php
/**
 * Builds quotes from the basket.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Quote;

use BrainlessITC\RequestAQuote\Basket;

defined( 'ABSPATH' ) || exit;

/**
 * Factory.
 */
class QuoteFactory {

	/**
	 * Create and save a quote from basket items + validated form data.
	 *
	 * @param Basket $basket    Basket.
	 * @param array  $form_data key => [label, value, type].
	 * @param array  $args      Extra: customer_id, source, status.
	 * @return Quote|\WP_Error
	 */
	public static function from_basket( Basket $basket, array $form_data, array $args = array() ) {
		$items = $basket->get_items();
		if ( empty( $items ) ) {
			return new \WP_Error( 'blraq_empty', __( 'Your quote list is empty.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
		}

		$args = wp_parse_args(
			$args,
			array(
				'customer_id' => get_current_user_id(),
				'source'      => 'frontend',
				'status'      => 'new',
			)
		);

		$quote = new Quote();
		$quote->set_status( $args['status'] );
		$quote->set_source( $args['source'] );
		$quote->set_customer_id( $args['customer_id'] );
		$quote->set_currency( get_woocommerce_currency() );
		$quote->set_customer_ip( blraq_get_ip() );
		$quote->set_form_data( $form_data );

		$email = isset( $form_data['email']['value'] ) ? $form_data['email']['value'] : '';
		$name  = trim(
			( isset( $form_data['first_name']['value'] ) ? $form_data['first_name']['value'] : '' ) . ' ' .
			( isset( $form_data['last_name']['value'] ) ? $form_data['last_name']['value'] : '' )
		);
		if ( '' === $name && isset( $form_data['name']['value'] ) ) {
			$name = $form_data['name']['value'];
		}
		$quote->set_customer_email( $email );
		$quote->set_customer_name( '' !== $name ? $name : $email );

		$lines = array();
		foreach ( $items as $item ) {
			/** @var \WC_Product $product */
			$product = $item['product'];
			$price   = '' === $product->get_price() ? null : (float) wc_get_price_to_display( $product );
			$parent  = $item['variation_id'] ? wc_get_product( $item['product_id'] ) : null;
			$line    = array(
				'product_id'   => $item['product_id'],
				'variation_id' => $item['variation_id'],
				'name'         => $parent ? $parent->get_name() : $product->get_name(),
				'sku'          => $product->get_sku(),
				'quantity'     => $item['quantity'],
				'price'        => $price,
				'variation'    => $item['variation'],
				'meta'         => $item['meta'],
			);

			/**
			 * Filter a quote line built from a basket item.
			 *
			 * @param array $line Line.
			 * @param array $item Basket item.
			 */
			$lines[] = (array) apply_filters( 'blraq_quote_line_from_basket', $line, $item );
		}
		$quote->set_items( $lines );

		/**
		 * Fires before a quote from the basket is saved.
		 *
		 * @param Quote  $quote  Quote.
		 * @param Basket $basket Basket.
		 */
		do_action( 'blraq_before_create_quote', $quote, $basket );

		$result = blraq()->quotes->save( $quote );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		blraq()->quotes->add_note( $quote->get_id(), __( 'Quote request submitted by the customer.', 'brainlessitc-request-product-quote-for-woocommerce' ), 'system' );

		/**
		 * Fires after a new quote request was created. Emails are sent on this hook.
		 *
		 * @param int   $quote_id Quote ID.
		 * @param Quote $quote    Quote.
		 */
		do_action( 'blraq_quote_created', $quote->get_id(), $quote );

		return $quote;
	}
}
