<?php
/**
 * "Add to quote" buttons on product pages and product lists.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Frontend;

use BrainlessITC\RequestAQuote\Products;
use BrainlessITC\RequestAQuote\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Renders buttons for classic templates and WooCommerce blocks.
 *
 * - Single product: inside the add to cart form (classic template, "Add to Cart
 *   Form" block and "Add to Cart with Options" block all fire
 *   woocommerce_after_add_to_cart_button). Products without a price (or out of
 *   stock, when allowed) get a standalone form.
 * - Lists: woocommerce_loop_add_to_cart_link (classic loop + Product Button block).
 */
class Buttons {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Product rules.
	 *
	 * @var Products
	 */
	private $products;

	/**
	 * Products that already got a single-product button on this request.
	 *
	 * @var int[]
	 */
	private $rendered = array();

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 * @param Products $products Products.
	 */
	public function __construct( Settings $settings, Products $products ) {
		$this->settings = $settings;
		$this->products = $products;
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'woocommerce_after_add_to_cart_button', array( $this, 'single_button' ), 20 );
		add_action( 'woocommerce_simple_add_to_cart', array( $this, 'standalone_form' ), 35 );
		add_filter( 'woocommerce_loop_add_to_cart_link', array( $this, 'loop_button' ), 20, 3 );
		add_shortcode( 'blraq_button', array( $this, 'shortcode' ) );
	}

	/**
	 * Button label.
	 *
	 * @param \WC_Product $product Product.
	 * @param string      $context single|loop|shortcode.
	 * @return string
	 */
	public function label( \WC_Product $product, $context ) {
		$label = (string) $this->settings->get( 'button_label' );
		if ( '' === trim( $label ) ) {
			$label = __( 'Add to quote', 'brainlessitc-request-product-quote-for-woocommerce' );
		}
		/**
		 * Filter the quote button label.
		 *
		 * @param string      $label   Label.
		 * @param \WC_Product $product Product.
		 * @param string      $context Context.
		 */
		return (string) apply_filters( 'blraq_button_label', $label, $product, $context );
	}

	/**
	 * CSS classes of the button.
	 *
	 * @param string $context Context.
	 * @param array  $extra   Extra classes.
	 * @return string
	 */
	private function classes( $context, array $extra = array() ) {
		$classes = array_merge( array( 'blraq-add-to-quote', 'button', 'blraq-context-' . $context ), $extra );
		if ( function_exists( 'wc_wp_theme_get_element_class_name' ) ) {
			$classes[] = wc_wp_theme_get_element_class_name( 'button' );
		}
		if ( 'custom' === $this->settings->get( 'button_style' ) ) {
			$classes[] = 'blraq-custom-style';
		}
		/**
		 * Filter the quote button classes.
		 *
		 * @param string[] $classes Classes.
		 * @param string   $context Context.
		 */
		$classes = (array) apply_filters( 'blraq_button_classes', array_filter( $classes ), $context );
		return implode( ' ', array_map( 'sanitize_html_class', $classes ) );
	}

	/**
	 * Button inside the add to cart form of a single product.
	 */
	public function single_button() {
		global $product;
		if ( ! $product instanceof \WC_Product || ! $this->settings->is( 'show_on_single' ) ) {
			return;
		}
		if ( in_array( $product->get_id(), $this->rendered, true ) || ! $this->products->is_quotable( $product ) ) {
			return;
		}
		$this->rendered[] = $product->get_id();

		$is_variable = $product->is_type( 'variable' );
		$classes     = $this->classes( 'single', $is_variable ? array( 'blraq-needs-variation', 'disabled' ) : array() );

		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( QuotePage::NONCE_ADD_FIELD ), esc_attr( wp_create_nonce( QuotePage::NONCE_ADD ) ) );
		printf(
			'<button type="submit" name="blraq_add_to_quote" value="%1$d" class="%2$s" data-product_id="%1$d" data-product_type="%3$s">%4$s</button>',
			(int) $product->get_id(),
			esc_attr( $classes ),
			esc_attr( $product->get_type() ),
			esc_html( $this->label( $product, 'single' ) )
		);
		$this->feedback_container( $product );
	}

	/**
	 * Standalone form for simple products that have no WooCommerce add to cart form
	 * (no price or out of stock).
	 */
	public function standalone_form() {
		global $product;
		if ( ! $product instanceof \WC_Product || ! $this->settings->is( 'show_on_single' ) ) {
			return;
		}
		if ( $product->is_purchasable() && $product->is_in_stock() ) {
			return; // WooCommerce renders its own form; the button is added inside it.
		}
		if ( in_array( $product->get_id(), $this->rendered, true ) || ! $this->products->is_quotable( $product ) ) {
			return;
		}
		$this->rendered[] = $product->get_id();

		echo '<form class="cart blraq-standalone-form" method="post" enctype="multipart/form-data" action="' . esc_url( get_permalink( $product->get_id() ) ) . '">';
		if ( ! $product->is_sold_individually() ) {
			woocommerce_quantity_input(
				array(
					'min_value'   => 1,
					'max_value'   => '',
					'input_value' => isset( $_POST['quantity'] ) ? wc_stock_amount( sanitize_text_field( wp_unslash( $_POST['quantity'] ) ) ) : 1, // phpcs:ignore WordPress.Security.NonceVerification.Missing
				),
				$product
			);
		}
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( QuotePage::NONCE_ADD_FIELD ), esc_attr( wp_create_nonce( QuotePage::NONCE_ADD ) ) );
		printf(
			'<button type="submit" name="blraq_add_to_quote" value="%1$d" class="%2$s" data-product_id="%1$d" data-product_type="%3$s">%4$s</button>',
			(int) $product->get_id(),
			esc_attr( $this->classes( 'single', array( 'alt' ) ) ),
			esc_attr( $product->get_type() ),
			esc_html( $this->label( $product, 'single' ) )
		);
		$this->feedback_container( $product );
		echo '</form>';
	}

	/**
	 * Live region for AJAX feedback.
	 *
	 * @param \WC_Product $product Product.
	 */
	private function feedback_container( \WC_Product $product ) {
		printf( '<span class="blraq-feedback" data-product_id="%d" aria-live="polite"></span>', (int) $product->get_id() );
	}

	/**
	 * Loop button (appended to, or replacing, the add to cart link).
	 *
	 * @param string      $html    Add to cart HTML.
	 * @param \WC_Product $product Product.
	 * @param array       $args    Args.
	 * @return string
	 */
	public function loop_button( $html, $product, $args = array() ) {
		unset( $args );
		if ( ! $product instanceof \WC_Product || ! $this->products->is_quotable( $product ) ) {
			return $html;
		}

		// Inside the Product Button block: reuse the block's wrapper/button classes so our button matches.
		$block        = $this->block_classes( (string) $html );
		$extra        = $block ? $block['button'] : array();
		$wrap_classes = 'blraq-loop-actions' . ( $block ? ' ' . $block['wrapper'] : '' );

		$button = $this->settings->is( 'show_on_loop' ) ? $this->loop_button_html( $product, $extra ) : '';

		if ( $this->products->hides_add_to_cart( $product ) ) {
			if ( '' === $button ) {
				// Keep a way to the product page when the list button is disabled.
				$button = sprintf(
					'<a href="%s" class="%s">%s</a>',
					esc_url( $product->get_permalink() ),
					esc_attr( $this->classes( 'loop', array_merge( array( 'blraq-view-product' ), $extra ) ) ),
					esc_html__( 'Read more', 'brainlessitc-request-product-quote-for-woocommerce' )
				);
			}
			return '<div class="' . esc_attr( $wrap_classes ) . '">' . $button . '</div>';
		}

		return '' === $button ? $html : $html . '<div class="' . esc_attr( $wrap_classes ) . '">' . $button . '</div>';
	}

	/**
	 * Extract wrapper + button classes of a WooCommerce Product Button block.
	 *
	 * @param string $html Block HTML.
	 * @return array|null [ 'wrapper' => string, 'button' => string[] ]
	 */
	private function block_classes( $html ) {
		if ( false === strpos( $html, 'wc-block-components-product-button' ) ) {
			return null;
		}
		$wrapper = '';
		if ( preg_match( '/<div[^>]+class="([^"]*wc-block-components-product-button[^"]*)"/', $html, $m ) ) {
			$wrapper = implode( ' ', array_diff( preg_split( '/\s+/', $m[1] ), array( 'wp-block-woocommerce-product-button' ) ) );
		}
		$button = array();
		if ( preg_match( '/<(?:a|button)[^>]+class="([^"]*wc-block-components-product-button__button[^"]*)"/', $html, $m ) ) {
			foreach ( preg_split( '/\s+/', $m[1] ) as $class ) {
				if ( preg_match( '/^(wp-block-button__link|wp-element-button|has-[a-z0-9-]+|wc-block-components-product-button__button)$/', $class ) ) {
					$button[] = $class;
				}
			}
		}
		return array(
			'wrapper' => $wrapper,
			'button'  => $button,
		);
	}

	/**
	 * HTML of the list button.
	 *
	 * @param \WC_Product $product Product.
	 * @param string[]    $extra   Extra classes (theme/block).
	 * @return string
	 */
	public function loop_button_html( \WC_Product $product, array $extra = array() ) {
		$label = $this->label( $product, 'loop' );

		// Variable products need options to be chosen on the product page.
		if ( $product->is_type( 'variable' ) ) {
			return sprintf(
				'<a href="%s" class="%s" aria-label="%s" rel="nofollow">%s</a>',
				esc_url( $product->get_permalink() ),
				esc_attr( $this->classes( 'loop', array_merge( array( 'blraq-select-options' ), $extra ) ) ),
				/* translators: %s: product name. */
				esc_attr( sprintf( __( 'Select options for “%s” to add it to your quote', 'brainlessitc-request-product-quote-for-woocommerce' ), $product->get_name() ) ),
				esc_html( $label )
			);
		}

		return sprintf(
			'<a href="%1$s" data-product_id="%2$d" class="%3$s" aria-label="%4$s" rel="nofollow">%5$s</a><span class="blraq-feedback" data-product_id="%2$d" aria-live="polite"></span>',
			esc_url(
				add_query_arg(
					array(
						'blraq_add_to_quote'       => $product->get_id(),
						QuotePage::NONCE_ADD_FIELD => wp_create_nonce( QuotePage::NONCE_ADD ),
					),
					$product->get_permalink()
				)
			),
			(int) $product->get_id(),
			esc_attr( $this->classes( 'loop', array_merge( array( 'blraq-ajax' ), $extra ) ) ),
			/* translators: %s: product name. */
			esc_attr( sprintf( __( 'Add “%s” to your quote', 'brainlessitc-request-product-quote-for-woocommerce' ), $product->get_name() ) ),
			esc_html( $label )
		);
	}

	/**
	 * [blraq_button id="123"] shortcode.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts    = shortcode_atts( array( 'id' => 0 ), $atts, 'blraq_button' );
		$product = wc_get_product( $atts['id'] ? absint( $atts['id'] ) : get_the_ID() );
		if ( ! $product || ! $this->products->is_quotable( $product ) ) {
			return '';
		}
		return '<div class="blraq-loop-actions blraq-shortcode-button">' . $this->loop_button_html( $product ) . '</div>';
	}
}
