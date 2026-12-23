<?php
/**
 * AJAX endpoints (via ?wc-ajax=, which boots the WooCommerce session cheaply).
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Frontend;

use BrainlessITC\RequestAQuote\Basket;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoints: blraq_add_item, blraq_update_item, blraq_remove_item, blraq_refresh.
 */
class Ajax {

	/**
	 * Basket.
	 *
	 * @var Basket
	 */
	private $basket;

	/**
	 * Constructor.
	 *
	 * @param Basket $basket Basket.
	 */
	public function __construct( Basket $basket ) {
		$this->basket = $basket;
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		foreach ( array( 'add_item', 'update_item', 'remove_item', 'refresh' ) as $action ) {
			add_action( 'wc_ajax_blraq_' . $action, array( $this, $action ) );
		}
	}

	/**
	 * Common response payload.
	 *
	 * @param array $extra Extra data.
	 * @return array
	 */
	private function payload( array $extra = array() ) {
		return array_merge(
			array(
				'count'     => $this->basket->count(),
				'quote_url' => blraq_get_quote_page_url(),
			),
			$extra
		);
	}

	/**
	 * Add a product.
	 */
	public function add_item() {
		if ( ! QuotePage::verify_add_nonce() ) {
			wp_send_json_error(
				$this->payload(
					array(
						'code'    => 'blraq_nonce',
						'message' => __( 'Your session has expired. Please reload the page.', 'brainlessitc-request-product-quote-for-woocommerce' ),
					)
				),
				403
			);
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by QuotePage::verify_add_nonce() above.
		$product_id   = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$quantity     = isset( $_POST['quantity'] ) ? wc_stock_amount( sanitize_text_field( wp_unslash( $_POST['quantity'] ) ) ) : 1;
		$variation_id = isset( $_POST['variation_id'] ) ? absint( wp_unslash( $_POST['variation_id'] ) ) : 0;
		$attributes   = isset( $_POST['attributes'] ) && is_array( $_POST['attributes'] ) ? QuotePage::posted_attributes( map_deep( wp_unslash( $_POST['attributes'] ), 'sanitize_text_field' ) ) : array();
		$meta         = isset( $_POST['meta'] ) && is_array( $_POST['meta'] ) ? map_deep( wp_unslash( $_POST['meta'] ), 'sanitize_text_field' ) : array();
		// phpcs:enable

		/**
		 * Filter item meta accepted from the AJAX request. The free plugin accepts
		 * none; add-ons pick (and validate) their own keys from the raw posted meta.
		 *
		 * @param array $accepted Accepted meta.
		 * @param array $posted   Raw posted meta (sanitized text).
		 */
		$meta = (array) apply_filters( 'blraq_ajax_item_meta', array(), $meta );

		$result = $this->basket->add( $product_id, $quantity > 0 ? $quantity : 1, $variation_id, $attributes, $meta );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $this->payload( array( 'message' => $result->get_error_message() ) ), 400 );
		}

		$redirect = 'redirect' === blraq_get_setting( 'after_add_action' );
		wp_send_json_success(
			$this->payload(
				array(
					'key'      => $result,
					'message'  => QuotePage::added_text( wc_get_product( $product_id ) ),
					'redirect' => $redirect ? blraq_get_quote_page_url() : '',
				)
			)
		);
	}

	/**
	 * Verify the basket nonce.
	 */
	private function verify_nonce() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, QuotePage::NONCE_BASKET ) ) {
			wp_send_json_error( $this->payload( array( 'message' => __( 'Your session has expired. Please reload the page.', 'brainlessitc-request-product-quote-for-woocommerce' ) ) ), 403 );
		}
	}

	/**
	 * Update a quantity.
	 */
	public function update_item() {
		$this->verify_nonce();
		$key      = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_nonce().
		$quantity = isset( $_POST['quantity'] ) ? wc_stock_amount( sanitize_text_field( wp_unslash( $_POST['quantity'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_nonce().
		$result   = $this->basket->update_quantity( $key, $quantity );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $this->payload( array( 'message' => $result->get_error_message(), 'html' => QuotePage::basket_html() ) ), 400 );
		}

		$meta = isset( $_POST['meta'] ) && is_array( $_POST['meta'] ) ? map_deep( wp_unslash( $_POST['meta'] ), 'sanitize_text_field' ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_nonce().

		/**
		 * Fires on AJAX basket update so add-ons can save extra item data.
		 *
		 * @param string $key  Item key.
		 * @param array  $meta Extra item fields, sanitized as text (add-ons validate their own keys).
		 */
		do_action( 'blraq_ajax_update_item', $key, $meta );

		wp_send_json_success( $this->payload( array( 'html' => QuotePage::basket_html() ) ) );
	}

	/**
	 * Remove an item.
	 */
	public function remove_item() {
		$this->verify_nonce();
		$key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_nonce().
		$this->basket->remove( $key );
		wp_send_json_success(
			$this->payload(
				array(
					'html'    => QuotePage::basket_html(),
					'message' => __( 'Item removed from your quote.', 'brainlessitc-request-product-quote-for-woocommerce' ),
				)
			)
		);
	}

	/**
	 * Current count and a fresh add-to-quote nonce (pages served from a full-page
	 * cache may carry an expired one). Read-only; the response is not readable
	 * cross-origin, so it does not weaken the nonce.
	 */
	public function refresh() {
		nocache_headers();
		wp_send_json_success( $this->payload( array( 'add_nonce' => wp_create_nonce( QuotePage::NONCE_ADD ) ) ) );
	}
}
