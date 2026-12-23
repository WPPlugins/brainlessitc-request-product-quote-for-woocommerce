<?php
/**
 * Quote basket (the customer's quote list).
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote;

defined( 'ABSPATH' ) || exit;

/**
 * Stored in the WooCommerce session (works for guests) and mirrored to user
 * meta for logged-in customers so the list survives logins and devices.
 */
class Basket {

	const SESSION_KEY = 'blraq_basket';
	const USER_META   = '_blraq_basket';
	const COOKIE      = 'blraq_items';

	/**
	 * Product rules.
	 *
	 * @var Products
	 */
	private $products;

	/**
	 * Raw items: key => [product_id, variation_id, variation, quantity, meta].
	 *
	 * @var array|null
	 */
	private $items = null;

	/**
	 * Constructor.
	 *
	 * @param Products $products Product rules.
	 */
	public function __construct( Products $products ) {
		$this->products = $products;
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'wp_login', array( $this, 'merge_on_login' ), 20, 2 );
		add_action( 'wp_logout', array( $this, 'on_logout' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Storage                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * WooCommerce session, if available on this request.
	 *
	 * @return \WC_Session|null
	 */
	private function session() {
		return function_exists( 'WC' ) && WC()->session ? WC()->session : null;
	}

	/**
	 * Load raw items.
	 *
	 * @return array
	 */
	private function load() {
		if ( null !== $this->items ) {
			return $this->items;
		}
		$items   = array();
		$session = $this->session();
		if ( $session ) {
			$items = (array) $session->get( self::SESSION_KEY, array() );
		}
		if ( empty( $items ) && is_user_logged_in() ) {
			$saved = get_user_meta( get_current_user_id(), self::USER_META, true );
			$items = is_array( $saved ) ? $saved : array();
		}
		$this->items = $this->sanitize_items( $items );
		return $this->items;
	}

	/**
	 * Persist items to session, user meta and the counter cookie.
	 */
	private function persist() {
		$items   = (array) $this->items;
		$session = $this->session();
		if ( $session ) {
			if ( ! empty( $items ) && ! $session->has_session() ) {
				$session->set_customer_session_cookie( true );
			}
			$session->set( self::SESSION_KEY, empty( $items ) ? null : $items );
		}
		if ( is_user_logged_in() ) {
			if ( empty( $items ) ) {
				delete_user_meta( get_current_user_id(), self::USER_META );
			} else {
				update_user_meta( get_current_user_id(), self::USER_META, $items );
			}
		}
		$this->set_count_cookie();

		/**
		 * Fires when the basket changed.
		 *
		 * @param Basket $basket Basket.
		 */
		do_action( 'blraq_basket_updated', $this );
	}

	/**
	 * JS-readable counter cookie (lets cached pages show the right count).
	 */
	private function set_count_cookie() {
		if ( headers_sent() ) {
			return;
		}
		$count = $this->count();
		if ( $count > 0 ) {
			wc_setcookie( self::COOKIE, (string) $count, time() + 2 * WEEK_IN_SECONDS, is_ssl(), false );
		} elseif ( isset( $_COOKIE[ self::COOKIE ] ) ) {
			wc_setcookie( self::COOKIE, '0', time() - HOUR_IN_SECONDS, is_ssl(), false );
		}
	}

	/**
	 * Ensure structure of stored items.
	 *
	 * @param array $items Items.
	 * @return array
	 */
	private function sanitize_items( array $items ) {
		$clean = array();
		foreach ( $items as $key => $item ) {
			if ( ! is_array( $item ) || empty( $item['product_id'] ) ) {
				continue;
			}
			$clean[ (string) $key ] = array(
				'product_id'   => absint( $item['product_id'] ),
				'variation_id' => isset( $item['variation_id'] ) ? absint( $item['variation_id'] ) : 0,
				'variation'    => isset( $item['variation'] ) && is_array( $item['variation'] ) ? $item['variation'] : array(),
				'quantity'     => isset( $item['quantity'] ) ? max( 0, (float) $item['quantity'] ) : 1,
				'meta'         => isset( $item['meta'] ) && is_array( $item['meta'] ) ? $item['meta'] : array(),
			);
		}
		return $clean;
	}

	/* ------------------------------------------------------------------ */
	/* API                                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Add a product.
	 *
	 * @param int   $product_id   Product or variation ID.
	 * @param float $quantity     Quantity.
	 * @param int   $variation_id Variation ID.
	 * @param array $variation    Attributes (attribute_x => value).
	 * @param array $meta         Extra item data.
	 * @return string|\WP_Error Item key.
	 */
	public function add( $product_id, $quantity = 1, $variation_id = 0, array $variation = array(), array $meta = array() ) {
		$product_id   = absint( $product_id );
		$variation_id = absint( $variation_id );
		$product      = wc_get_product( $variation_id ? $variation_id : $product_id );

		if ( ! $product ) {
			return new \WP_Error( 'blraq_invalid_product', __( 'This product does not exist.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
		}

		// A variation ID passed as product ID.
		if ( $product->is_type( 'variation' ) ) {
			$variation_id = $product->get_id();
			$product_id   = $product->get_parent_id();
		}

		$parent = wc_get_product( $product_id );
		if ( ! $parent ) {
			return new \WP_Error( 'blraq_invalid_product', __( 'This product does not exist.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
		}

		if ( $parent->is_type( 'variable' ) ) {
			$resolved = $this->resolve_variation( $parent, $variation_id, $variation );
			if ( is_wp_error( $resolved ) ) {
				return $resolved;
			}
			list( $variation_id, $variation ) = $resolved;
			$product                          = wc_get_product( $variation_id );
		} else {
			$variation_id = 0;
			$variation    = array();
			$product      = $parent;
		}

		if ( ! $this->products->is_quotable( $product ) ) {
			return new \WP_Error( 'blraq_not_quotable', __( 'This product cannot be added to a quote.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
		}

		$quantity = $this->normalize_quantity( $product, $quantity );
		if ( $quantity <= 0 ) {
			return new \WP_Error( 'blraq_invalid_quantity', __( 'Please enter a valid quantity.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
		}

		/**
		 * Filter extra item data stored with a basket item (e.g. a target price).
		 *
		 * @param array       $meta    Meta.
		 * @param \WC_Product $product Product.
		 */
		$meta = (array) apply_filters( 'blraq_basket_item_meta', $meta, $product );

		/**
		 * Validate adding a product to the basket.
		 *
		 * @param true|\WP_Error $valid    Valid.
		 * @param \WC_Product    $product  Product.
		 * @param float          $quantity Quantity.
		 */
		$valid = apply_filters( 'blraq_validate_add_to_basket', true, $product, $quantity );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$this->load();
		$key = $this->make_key( $product_id, $variation_id, $variation, $meta );

		if ( isset( $this->items[ $key ] ) ) {
			$new_qty                         = $product->is_sold_individually() ? 1 : $this->items[ $key ]['quantity'] + $quantity;
			$this->items[ $key ]['quantity'] = $new_qty;
		} else {
			$this->items[ $key ] = array(
				'product_id'   => $product_id,
				'variation_id' => $variation_id,
				'variation'    => $variation,
				'quantity'     => $quantity,
				'meta'         => $meta,
			);
		}

		$this->persist();

		/**
		 * Fires after a product was added.
		 *
		 * @param string      $key     Item key.
		 * @param \WC_Product $product Product.
		 * @param float       $quantity Quantity.
		 */
		do_action( 'blraq_added_to_basket', $key, $product, $quantity );

		return $key;
	}

	/**
	 * Resolve a variation ID + attributes for a variable product.
	 *
	 * @param \WC_Product $parent       Variable product.
	 * @param int         $variation_id Variation ID (may be 0).
	 * @param array       $posted       Posted attributes.
	 * @return array|\WP_Error [ variation_id, attributes ]
	 */
	private function resolve_variation( \WC_Product $parent, $variation_id, array $posted ) {
		$clean = array();
		foreach ( $posted as $name => $value ) {
			$name = sanitize_title( wp_unslash( (string) $name ) );
			if ( 0 !== strpos( $name, 'attribute_' ) ) {
				$name = 'attribute_' . $name;
			}
			$clean[ $name ] = wc_clean( wp_unslash( (string) $value ) );
		}

		if ( ! $variation_id ) {
			$data_store   = \WC_Data_Store::load( 'product' );
			$variation_id = (int) $data_store->find_matching_product_variation( $parent, $clean );
		}

		$variation = $variation_id ? wc_get_product( $variation_id ) : null;
		if ( ! $variation || ! $variation->is_type( 'variation' ) || (int) $variation->get_parent_id() !== (int) $parent->get_id() ) {
			return new \WP_Error( 'blraq_choose_variation', __( 'Please choose product options before adding to the quote.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
		}

		// Build final attribute set: fixed attributes from the variation, "any" attributes from the request.
		$attributes = array();
		foreach ( $variation->get_variation_attributes() as $name => $value ) {
			if ( '' === $value ) {
				if ( empty( $clean[ $name ] ) ) {
					return new \WP_Error( 'blraq_choose_variation', __( 'Please choose product options before adding to the quote.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
				}
				$value = $clean[ $name ];
				// Validate against allowed values of the parent attribute.
				$allowed = $this->allowed_attribute_values( $parent, substr( $name, 10 ) );
				if ( $allowed && ! in_array( $value, $allowed, true ) ) {
					return new \WP_Error( 'blraq_invalid_variation', __( 'Invalid product option selected.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
				}
			} elseif ( isset( $clean[ $name ] ) && '' !== $clean[ $name ] && $clean[ $name ] !== $value ) {
				return new \WP_Error( 'blraq_invalid_variation', __( 'Invalid product option selected.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
			}
			$attributes[ $name ] = $value;
		}

		return array( $variation->get_id(), $attributes );
	}

	/**
	 * Allowed values (slugs / names) for an attribute of a variable product.
	 *
	 * @param \WC_Product $parent Parent.
	 * @param string      $attr   Attribute name without "attribute_" prefix.
	 * @return string[]
	 */
	private function allowed_attribute_values( \WC_Product $parent, $attr ) {
		foreach ( $parent->get_attributes() as $key => $attribute ) {
			if ( sanitize_title( $key ) !== $attr || ! $attribute instanceof \WC_Product_Attribute ) {
				continue;
			}
			if ( $attribute->is_taxonomy() ) {
				return wc_get_product_terms( $parent->get_id(), $attribute->get_name(), array( 'fields' => 'slugs' ) );
			}
			return array_map( 'trim', $attribute->get_options() );
		}
		return array();
	}

	/**
	 * Clamp a quantity to what the product allows.
	 *
	 * @param \WC_Product $product  Product.
	 * @param mixed       $quantity Quantity.
	 * @return float
	 */
	private function normalize_quantity( \WC_Product $product, $quantity ) {
		$quantity = wc_stock_amount( is_numeric( $quantity ) ? $quantity : 1 );
		if ( $product->is_sold_individually() ) {
			$quantity = min( 1, $quantity );
		}
		/**
		 * Filter the quantity of a basket item.
		 *
		 * @param float       $quantity Quantity.
		 * @param \WC_Product $product  Product.
		 */
		return (float) apply_filters( 'blraq_basket_item_quantity', $quantity, $product );
	}

	/**
	 * Item key.
	 *
	 * @param int   $product_id   Product ID.
	 * @param int   $variation_id Variation ID.
	 * @param array $variation    Attributes.
	 * @param array $meta         Meta.
	 * @return string
	 */
	private function make_key( $product_id, $variation_id, array $variation, array $meta ) {
		ksort( $variation );
		ksort( $meta );
		return md5( wp_json_encode( array( $product_id, $variation_id, $variation, $meta ) ) );
	}

	/**
	 * Update quantity (0 removes the item).
	 *
	 * @param string $key      Item key.
	 * @param mixed  $quantity Quantity.
	 * @return bool|\WP_Error
	 */
	public function update_quantity( $key, $quantity ) {
		$this->load();
		$key = (string) $key;
		if ( ! isset( $this->items[ $key ] ) ) {
			return new \WP_Error( 'blraq_missing_item', __( 'This item is no longer in your quote.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
		}
		$item    = $this->items[ $key ];
		$product = wc_get_product( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] );
		if ( ! $product ) {
			return $this->remove( $key );
		}
		$quantity = $this->normalize_quantity( $product, $quantity );
		if ( $quantity <= 0 ) {
			return $this->remove( $key );
		}
		$this->items[ $key ]['quantity'] = $quantity;
		$this->persist();
		return true;
	}

	/**
	 * Update custom item meta (used by add-ons, e.g. target price).
	 *
	 * @param string $key  Item key.
	 * @param array  $meta Meta to merge.
	 * @return bool
	 */
	public function update_item_meta( $key, array $meta ) {
		$this->load();
		if ( ! isset( $this->items[ $key ] ) ) {
			return false;
		}
		$this->items[ $key ]['meta'] = array_merge( $this->items[ $key ]['meta'], $meta );
		$this->persist();
		return true;
	}

	/**
	 * Remove an item.
	 *
	 * @param string $key Item key.
	 * @return bool
	 */
	public function remove( $key ) {
		$this->load();
		if ( ! isset( $this->items[ (string) $key ] ) ) {
			return false;
		}
		unset( $this->items[ (string) $key ] );
		$this->persist();
		return true;
	}

	/**
	 * Empty the basket.
	 */
	public function clear() {
		$this->items = array();
		$this->persist();
	}

	/**
	 * Hydrated items (invalid / no longer quotable products are dropped).
	 *
	 * @return array[] key => item with 'key', 'product' (WC_Product), 'parent', 'quantity', 'variation', 'meta'.
	 */
	public function get_items() {
		$this->load();
		$items   = array();
		$changed = false;
		foreach ( $this->items as $key => $item ) {
			$product = wc_get_product( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] );
			if ( ! $product || ! $this->products->is_quotable( $product ) ) {
				unset( $this->items[ $key ] );
				$changed = true;
				continue;
			}
			$items[ $key ] = array_merge(
				$item,
				array(
					'key'     => $key,
					'product' => $product,
				)
			);
		}
		if ( $changed ) {
			$this->persist();
		}
		return $items;
	}

	/**
	 * Number of line items.
	 *
	 * @return int
	 */
	public function count() {
		return count( (array) $this->load() );
	}

	/**
	 * Whether the basket is empty.
	 *
	 * @return bool
	 */
	public function is_empty() {
		return 0 === $this->count();
	}

	/**
	 * Unit price to display for a product (null when prices are hidden).
	 *
	 * @param \WC_Product $product Product.
	 * @return float|null
	 */
	public function display_price( \WC_Product $product ) {
		if ( ! blraq()->settings->is( 'show_prices_in_quote' ) || $this->products->hides_price( $product ) || '' === $product->get_price() ) {
			return null;
		}
		return (float) wc_get_price_to_display( $product );
	}

	/**
	 * Estimated total of visible prices, or null if none.
	 *
	 * @return float|null
	 */
	public function estimated_total() {
		$total = null;
		foreach ( $this->get_items() as $item ) {
			$price = $this->display_price( $item['product'] );
			if ( null !== $price ) {
				$total = (float) $total + $price * (float) $item['quantity'];
			}
		}
		return $total;
	}

	/* ------------------------------------------------------------------ */
	/* Login / logout                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Merge the guest basket with the one saved for the user on login.
	 *
	 * @param string   $login Login.
	 * @param \WP_User $user  User.
	 */
	public function merge_on_login( $login, $user ) {
		unset( $login );
		$session = $this->session();
		$guest   = $session ? (array) $session->get( self::SESSION_KEY, array() ) : array();
		$saved   = get_user_meta( $user->ID, self::USER_META, true );
		$saved   = is_array( $saved ) ? $saved : array();

		$merged = $this->sanitize_items( array_merge( $saved, $guest ) );
		if ( $merged ) {
			update_user_meta( $user->ID, self::USER_META, $merged );
			if ( $session ) {
				$session->set( self::SESSION_KEY, $merged );
			}
		}
		$this->items = null;
	}

	/**
	 * Forget in-memory items on logout (user meta keeps them).
	 */
	public function on_logout() {
		$this->items = null;
		if ( ! headers_sent() && isset( $_COOKIE[ self::COOKIE ] ) ) {
			wc_setcookie( self::COOKIE, '0', time() - HOUR_IN_SECONDS, is_ssl(), false );
		}
	}
}
