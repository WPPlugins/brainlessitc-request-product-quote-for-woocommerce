<?php
/**
 * Per-product quote settings (Product data > Request a Quote).
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Admin;

use BrainlessITC\RequestAQuote\Products;

defined( 'ABSPATH' ) || exit;

/**
 * Product data tab.
 */
class ProductFields {

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'tab_icon' ), 20 );
	}

	/**
	 * Icon for the product data tab (inline style attached to WooCommerce's admin stylesheet).
	 */
	public function tab_icon() {
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->id || ! wp_style_is( 'woocommerce_admin_styles', 'enqueued' ) ) {
			return;
		}
		wp_add_inline_style( 'woocommerce_admin_styles', '#woocommerce-product-data ul.wc-tabs li.blraq_options a::before{content:"\f481";}' );
	}

	/**
	 * Add tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function tab( $tabs ) {
		$tabs['blraq'] = array(
			'label'    => __( 'Request a Quote', 'brainlessitc-request-product-quote-for-woocommerce' ),
			'target'   => 'blraq_product_data',
			'class'    => array( 'show_if_simple', 'show_if_variable' ),
			'priority' => 75,
		);
		return $tabs;
	}

	/**
	 * Options for tri-state selects.
	 *
	 * @param string $global Global setting description.
	 * @return array
	 */
	private function options( $global ) {
		return array(
			''    => $global,
			'yes' => __( 'Yes', 'brainlessitc-request-product-quote-for-woocommerce' ),
			'no'  => __( 'No', 'brainlessitc-request-product-quote-for-woocommerce' ),
		);
	}

	/**
	 * Panel.
	 */
	public function panel() {
		$settings = blraq()->settings;
		$yes_no   = static function ( $on ) {
			return $on ? __( 'Yes', 'brainlessitc-request-product-quote-for-woocommerce' ) : __( 'No', 'brainlessitc-request-product-quote-for-woocommerce' );
		};
		echo '<div id="blraq_product_data" class="panel woocommerce_options_panel hidden"><div class="options_group">';

		woocommerce_wp_select(
			array(
				'id'          => Products::META_QUOTE,
				'label'       => __( 'Allow quote requests', 'brainlessitc-request-product-quote-for-woocommerce' ),
				/* translators: %s: Yes/No. */
				'options'     => $this->options( sprintf( __( 'Use global setting (%s)', 'brainlessitc-request-product-quote-for-woocommerce' ), $yes_no( 'all' === $settings->get( 'enable_for' ) ) ) ),
				'desc_tip'    => true,
				'description' => __( 'Show the "Add to quote" button for this product.', 'brainlessitc-request-product-quote-for-woocommerce' ),
			)
		);
		woocommerce_wp_select(
			array(
				'id'          => Products::META_HIDE_PRICE,
				'label'       => __( 'Hide price', 'brainlessitc-request-product-quote-for-woocommerce' ),
				/* translators: %s: Yes/No. */
				'options'     => $this->options( sprintf( __( 'Use global setting (%s)', 'brainlessitc-request-product-quote-for-woocommerce' ), $yes_no( $settings->is( 'hide_price' ) ) ) ),
				'desc_tip'    => true,
				'description' => __( 'Hide the price of this product on the storefront.', 'brainlessitc-request-product-quote-for-woocommerce' ),
			)
		);
		woocommerce_wp_select(
			array(
				'id'          => Products::META_HIDE_ATC,
				'label'       => __( 'Hide Add to cart', 'brainlessitc-request-product-quote-for-woocommerce' ),
				/* translators: %s: Yes/No. */
				'options'     => $this->options( sprintf( __( 'Use global setting (%s)', 'brainlessitc-request-product-quote-for-woocommerce' ), $yes_no( $settings->is( 'hide_add_to_cart' ) ) ) ),
				'desc_tip'    => true,
				'description' => __( 'Make this product quote-only: it cannot be added to the cart.', 'brainlessitc-request-product-quote-for-woocommerce' ),
			)
		);

		/**
		 * Fires inside the product panel (add-ons add fields here).
		 */
		do_action( 'blraq_product_panel' );

		echo '</div></div>';
	}

	/**
	 * Save.
	 *
	 * @param \WC_Product $product Product.
	 */
	public function save( $product ) {
		// WooCommerce verifies this nonce before the hook runs; checked again so the handler is safe on its own.
		$nonce = isset( $_POST['woocommerce_meta_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'woocommerce_save_data' ) || ! current_user_can( 'edit_post', $product->get_id() ) ) {
			return;
		}
		foreach ( array( Products::META_QUOTE, Products::META_HIDE_PRICE, Products::META_HIDE_ATC ) as $key ) {
			$value = isset( $_POST[ $key ] ) ? sanitize_key( wp_unslash( $_POST[ $key ] ) ) : '';
			if ( in_array( $value, array( 'yes', 'no' ), true ) ) {
				$product->update_meta_data( $key, $value );
			} else {
				$product->delete_meta_data( $key );
			}
		}
		/**
		 * Fires when product quote settings are saved.
		 *
		 * @param \WC_Product $product Product.
		 */
		do_action( 'blraq_save_product_fields', $product );
	}
}
