<?php
/**
 * Product level rules: quote eligibility, hidden prices, hidden Add to cart.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote;

defined( 'ABSPATH' ) || exit;

/**
 * Decides per product what the storefront should do.
 */
class Products {

	const META_QUOTE     = '_blraq_quote';
	const META_HIDE_PRICE = '_blraq_hide_price';
	const META_HIDE_ATC  = '_blraq_hide_atc';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Per-request memo.
	 *
	 * @var array
	 */
	private $memo = array();

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_filter( 'woocommerce_get_price_html', array( $this, 'filter_price_html' ), 100, 2 );
		add_filter( 'woocommerce_structured_data_product', array( $this, 'filter_structured_data' ), 20, 2 );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate_add_to_cart' ), 20, 3 );
		add_action( 'woocommerce_store_api_validate_add_to_cart', array( $this, 'validate_store_api_add_to_cart' ), 10, 1 );
		add_filter( 'body_class', array( $this, 'body_class' ) );
		add_filter( 'rest_request_after_callbacks', array( $this, 'filter_store_api_prices' ), 10, 3 );
		add_filter( 'script_module_data_@wordpress/interactivity', array( $this, 'filter_interactivity_prices' ), 20 );
		add_action( 'save_post_product', array( $this, 'flush_memo' ) );
	}

	/**
	 * Reset memoized decisions.
	 */
	public function flush_memo() {
		$this->memo = array();
	}

	/**
	 * Resolve a product argument (variations resolve to their parent for settings).
	 *
	 * @param \WC_Product|int $product Product.
	 * @return \WC_Product|null
	 */
	private function resolve( $product ) {
		if ( ! $product instanceof \WC_Product ) {
			$product = wc_get_product( $product );
		}
		return $product instanceof \WC_Product ? $product : null;
	}

	/**
	 * Product used for settings lookup (parent for variations).
	 *
	 * @param \WC_Product $product Product.
	 * @return \WC_Product
	 */
	private function settings_product( \WC_Product $product ) {
		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent ) {
				return $parent;
			}
		}
		return $product;
	}

	/**
	 * Per-product override value: '', 'yes' or 'no'.
	 *
	 * @param \WC_Product $product Product.
	 * @param string      $meta    Meta key.
	 * @return string
	 */
	public function override( \WC_Product $product, $meta ) {
		$value = (string) $this->settings_product( $product )->get_meta( $meta, true );
		return in_array( $value, array( 'yes', 'no' ), true ) ? $value : '';
	}

	/**
	 * Product types that can be quoted.
	 *
	 * @return string[]
	 */
	public function supported_types() {
		/**
		 * Filter the product types that support quotes.
		 *
		 * @param string[] $types Types.
		 */
		return (array) apply_filters( 'blraq_supported_product_types', array( 'simple', 'variable', 'variation' ) );
	}

	/**
	 * Whether the product can be added to a quote.
	 *
	 * @param \WC_Product|int $product Product.
	 * @return bool
	 */
	public function is_quotable( $product ) {
		$product = $this->resolve( $product );
		if ( ! $product ) {
			return false;
		}
		$memo_key = 'q' . $product->get_id();
		if ( isset( $this->memo[ $memo_key ] ) ) {
			return $this->memo[ $memo_key ];
		}

		$quotable = in_array( $product->get_type(), $this->supported_types(), true );
		$base     = $this->settings_product( $product );

		if ( $quotable && 'publish' !== $base->get_status() && ! current_user_can( 'read_private_products' ) ) {
			$quotable = false;
		}

		if ( $quotable ) {
			$override = $this->override( $product, self::META_QUOTE );
			if ( 'no' === $override ) {
				$quotable = false;
			} elseif ( '' === $override ) {
				$quotable = 'all' === $this->settings->get( 'enable_for' );
			}
		}

		if ( $quotable && ! $product->is_type( 'variable' ) && ! $product->is_in_stock() ) {
			/**
			 * Filter whether out of stock products can be quoted.
			 *
			 * @param bool        $allow   Allow.
			 * @param \WC_Product $product Product.
			 */
			$quotable = (bool) apply_filters( 'blraq_allow_out_of_stock', false, $product );
		}

		/**
		 * Filter whether a product can be quoted.
		 *
		 * @param bool        $quotable Quotable.
		 * @param \WC_Product $product  Product.
		 */
		$quotable                = (bool) apply_filters( 'blraq_is_product_quotable', $quotable, $product );
		$this->memo[ $memo_key ] = $quotable;
		return $quotable;
	}

	/**
	 * Whether the product price must be hidden on the storefront.
	 *
	 * @param \WC_Product|int $product Product.
	 * @return bool
	 */
	public function hides_price( $product ) {
		$product = $this->resolve( $product );
		if ( ! $product ) {
			return false;
		}
		$memo_key = 'p' . $product->get_id();
		if ( isset( $this->memo[ $memo_key ] ) ) {
			return $this->memo[ $memo_key ];
		}

		$override = $this->override( $product, self::META_HIDE_PRICE );
		if ( '' === $override ) {
			$hide = $this->settings->is( 'hide_price' ) && $this->is_quotable( $this->settings_product( $product ) );
		} else {
			$hide = 'yes' === $override;
		}

		/**
		 * Filter whether a product price is hidden.
		 *
		 * @param bool        $hide    Hide.
		 * @param \WC_Product $product Product.
		 */
		$hide                    = (bool) apply_filters( 'blraq_hide_price', $hide, $product );
		$this->memo[ $memo_key ] = $hide;
		return $hide;
	}

	/**
	 * Whether Add to cart must be hidden/blocked for the product.
	 *
	 * @param \WC_Product|int $product Product.
	 * @return bool
	 */
	public function hides_add_to_cart( $product ) {
		$product = $this->resolve( $product );
		if ( ! $product ) {
			return false;
		}
		$memo_key = 'c' . $product->get_id();
		if ( isset( $this->memo[ $memo_key ] ) ) {
			return $this->memo[ $memo_key ];
		}

		$base     = $this->settings_product( $product );
		$override = $this->override( $product, self::META_HIDE_ATC );
		if ( '' === $override ) {
			$hide = $this->settings->is( 'hide_add_to_cart' ) && $this->is_quotable( $base );
		} else {
			$hide = 'yes' === $override;
		}

		/**
		 * Filter whether Add to cart is hidden for a product.
		 *
		 * @param bool        $hide    Hide.
		 * @param \WC_Product $product Product.
		 */
		$hide                    = (bool) apply_filters( 'blraq_hide_add_to_cart', $hide, $product );
		$this->memo[ $memo_key ] = $hide;
		return $hide;
	}

	/**
	 * Replacement text for hidden prices.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	public function price_replacement_text( \WC_Product $product ) {
		/**
		 * Filter the text shown instead of a hidden price.
		 *
		 * @param string      $text    Text.
		 * @param \WC_Product $product Product.
		 */
		return (string) apply_filters( 'blraq_price_replacement_text', (string) $this->settings->get( 'hide_price_text' ), $product );
	}

	/**
	 * Replace price HTML on the storefront.
	 *
	 * @param string      $html    Price HTML.
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	public function filter_price_html( $html, $product ) {
		if ( $this->is_admin_context() || ! $product instanceof \WC_Product || ! $this->hides_price( $product ) ) {
			return $html;
		}
		$text = $this->price_replacement_text( $product );
		return '' === $text ? '' : '<span class="blraq-price-hidden">' . esc_html( $text ) . '</span>';
	}

	/**
	 * Remove price offers from structured data when prices are hidden.
	 *
	 * @param array       $markup  Markup.
	 * @param \WC_Product $product Product.
	 * @return array
	 */
	public function filter_structured_data( $markup, $product ) {
		if ( $product instanceof \WC_Product && $this->hides_price( $product ) ) {
			unset( $markup['offers'] );
		}
		return $markup;
	}

	/**
	 * Remove hidden prices from Store API product responses. Blocks embed this
	 * data in the page (interactivity state), so without this the raw price
	 * would still be readable in the page source.
	 *
	 * @param mixed            $response Response.
	 * @param array            $handler  Handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function filter_store_api_prices( $response, $handler, $request ) {
		unset( $handler );
		if ( ! $response instanceof \WP_REST_Response || ! $request instanceof \WP_REST_Request || ! preg_match( '#^/wc/store(/v\d+)?/products#', $request->get_route() ) ) {
			return $response;
		}
		$data = $response->get_data();
		if ( ! is_array( $data ) ) {
			return $response;
		}
		if ( isset( $data['id'] ) ) {
			$response->set_data( $this->scrub_product_data( $data ) );
			return $response;
		}
		foreach ( $data as $i => $item ) {
			if ( is_array( $item ) ) {
				$data[ $i ] = $this->scrub_product_data( $item );
			}
		}
		$response->set_data( $data );
		return $response;
	}

	/**
	 * Blank hidden prices in a Store API product array.
	 *
	 * @param array $item Product data.
	 * @return array
	 */
	private function scrub_product_data( array $item ) {
		if ( empty( $item['id'] ) || ! isset( $item['prices'] ) || ! $this->hides_price( (int) $item['id'] ) ) {
			return $item;
		}
		// Store API returns prices as an object; hydrated state may hold an array.
		$is_object = is_object( $item['prices'] );
		$prices    = (array) $item['prices'];
		foreach ( array( 'price', 'regular_price', 'sale_price' ) as $key ) {
			if ( array_key_exists( $key, $prices ) ) {
				$prices[ $key ] = '';
			}
		}
		$prices['price_range'] = null;
		$item['prices']        = $is_object ? (object) $prices : $prices;
		$item['on_sale']       = false;
		return $item;
	}

	/**
	 * Remove hidden prices from product data that blocks print into the page
	 * (WooCommerce hydrates Store API data into the interactivity state).
	 *
	 * @param array $data Interactivity data (state/config per store namespace).
	 * @return array
	 */
	public function filter_interactivity_prices( $data ) {
		if ( ! is_array( $data ) || empty( $data['state'] ) || ! is_array( $data['state'] ) ) {
			return $data;
		}
		foreach ( $data['state'] as $namespace => $state ) {
			if ( ! is_array( $state ) || empty( $state['products'] ) || ! is_array( $state['products'] ) ) {
				continue;
			}
			foreach ( $state['products'] as $id => $product ) {
				if ( is_array( $product ) ) {
					$data['state'][ $namespace ]['products'][ $id ] = $this->scrub_product_data( $product );
				}
			}
		}
		return $data;
	}

	/**
	 * Block classic add to cart for quote-only products.
	 *
	 * @param bool $passed       Passed.
	 * @param int  $product_id   Product ID.
	 * @param int  $quantity     Quantity.
	 * @return bool
	 */
	public function validate_add_to_cart( $passed, $product_id, $quantity = 1 ) {
		unset( $quantity );
		if ( $passed && $this->hides_add_to_cart( $product_id ) ) {
			wc_add_notice( $this->not_purchasable_message(), 'error' );
			return false;
		}
		return $passed;
	}

	/**
	 * Block Store API (blocks) add to cart for quote-only products.
	 *
	 * @param \WC_Product $product Product.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When blocked.
	 */
	public function validate_store_api_add_to_cart( $product ) {
		if ( $product instanceof \WC_Product && $this->hides_add_to_cart( $product ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'blraq_quote_only', esc_html( $this->not_purchasable_message() ), 400 );
		}
	}

	/**
	 * Message for blocked add to cart attempts.
	 *
	 * @return string
	 */
	private function not_purchasable_message() {
		return (string) apply_filters( 'blraq_not_purchasable_message', __( 'This product can only be requested for a quote.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
	}

	/**
	 * Body class used by CSS to hide the single product Add to cart button.
	 *
	 * @param string[] $classes Classes.
	 * @return string[]
	 */
	public function body_class( $classes ) {
		if ( function_exists( 'is_product' ) && is_product() ) {
			$product = wc_get_product( get_queried_object_id() );
			if ( $product && $this->hides_add_to_cart( $product ) ) {
				$classes[] = 'blraq-hide-atc';
			}
		}
		return $classes;
	}

	/**
	 * Admin screens (not AJAX/REST from the storefront) keep real prices.
	 *
	 * @return bool
	 */
	private function is_admin_context() {
		return is_admin() && ! wp_doing_ajax();
	}
}
