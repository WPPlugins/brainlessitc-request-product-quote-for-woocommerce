<?php
/**
 * Gutenberg blocks (server rendered).
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote;

use BrainlessITC\RequestAQuote\Frontend\QuotePage;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the "Request a Quote" and "Quote List Link" blocks.
 */
class Blocks {

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Register blocks.
	 */
	public function register() {
		wp_register_script(
			'blraq-blocks-editor',
			BLRAQ_URL . 'assets/js/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
			Frontend\Assets::version( 'assets/js/blocks.js' ),
			true
		);
		wp_set_script_translations( 'blraq-blocks-editor', 'brainlessitc-request-product-quote-for-woocommerce' );

		register_block_type(
			BLRAQ_PATH . 'blocks/quote',
			array(
				'render_callback' => array( $this, 'render_quote' ),
			)
		);
		register_block_type(
			BLRAQ_PATH . 'blocks/quote-link',
			array(
				'render_callback' => array( $this, 'render_link' ),
			)
		);
	}

	/**
	 * Render the quote page block.
	 *
	 * @return string
	 */
	public function render_quote() {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return '<div class="blraq-block-placeholder">' . esc_html__( 'The quote list and request form will be displayed here.', 'brainlessitc-request-product-quote-for-woocommerce' ) . '</div>';
		}
		return '<div ' . get_block_wrapper_attributes() . '>' . do_shortcode( '[blraq_quote]' ) . '</div>';
	}

	/**
	 * Render the link block.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	public function render_link( $attributes ) {
		$label = isset( $attributes['label'] ) && '' !== $attributes['label'] ? (string) $attributes['label'] : __( 'Quote', 'brainlessitc-request-product-quote-for-woocommerce' );
		$show  = ! isset( $attributes['showCount'] ) || (bool) $attributes['showCount'];
		return '<div ' . get_block_wrapper_attributes( array( 'class' => 'blraq-quote-link-block' ) ) . '>' . QuotePage::link_html( $label, $show ) . '</div>';
	}
}
