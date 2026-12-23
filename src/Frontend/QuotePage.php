<?php
/**
 * Quote page: basket, request form, submission handling.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Frontend;

use BrainlessITC\RequestAQuote\Basket;
use BrainlessITC\RequestAQuote\Quote\QuoteFactory;
use BrainlessITC\RequestAQuote\Quote\QuoteRepository;
use BrainlessITC\RequestAQuote\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Handles non-JS form posts (progressive enhancement) and renders the page.
 *
 * Nonce actions are prefixed with "woocommerce" on purpose: WooCommerce ties
 * such nonces to the guest's session ID, so guests don't share one nonce.
 */
class QuotePage {

	const NONCE_SUBMIT = 'woocommerce-blraq-submit';
	const NONCE_BASKET = 'woocommerce-blraq-basket';

	/**
	 * "Add to quote" nonce. Deliberately NOT prefixed with "woocommerce": a guest's
	 * WooCommerce session starts with the first add, and a session-bound nonce
	 * rendered before that would fail on the second add from the same page.
	 */
	const NONCE_ADD       = 'blraq-add-to-quote';
	const NONCE_ADD_FIELD = '_blraq_add_nonce';

	/**
	 * Whether the request carries a valid add-to-quote nonce.
	 *
	 * @return bool
	 */
	public static function verify_add_nonce() {
		$nonce = isset( $_REQUEST[ self::NONCE_ADD_FIELD ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ self::NONCE_ADD_FIELD ] ) ) : '';
		return (bool) wp_verify_nonce( $nonce, self::NONCE_ADD );
	}

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Basket.
	 *
	 * @var Basket
	 */
	private $basket;

	/**
	 * Form.
	 *
	 * @var Form
	 */
	private $form;

	/**
	 * Repository.
	 *
	 * @var QuoteRepository
	 */
	private $quotes;

	/**
	 * Values to re-render after a failed submission.
	 *
	 * @var array|null
	 */
	private static $posted_values = null;

	/**
	 * Constructor.
	 *
	 * @param Settings        $settings Settings.
	 * @param Basket          $basket   Basket.
	 * @param Form            $form     Form.
	 * @param QuoteRepository $quotes   Quotes.
	 */
	public function __construct( Settings $settings, Basket $basket, Form $form, QuoteRepository $quotes ) {
		$this->settings = $settings;
		$this->basket   = $basket;
		$this->form     = $form;
		$this->quotes   = $quotes;
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'wp_loaded', array( $this, 'handle_add' ), 15 );
		add_action( 'wp_loaded', array( $this, 'handle_basket_update' ), 15 );
		add_action( 'wp_loaded', array( $this, 'handle_submit' ), 16 );
		add_action( 'template_redirect', array( $this, 'no_cache' ) );
		add_shortcode( 'blraq_quote', array( $this, 'shortcode' ) );
		add_shortcode( 'blraq_quote_link', array( $this, 'link_shortcode' ) );
		add_filter( 'display_post_states', array( $this, 'post_state' ), 10, 2 );
	}

	/**
	 * Quote pages must never be cached (session specific).
	 */
	public function no_cache() {
		if ( blraq_is_quote_page() ) {
			wc_nocache_headers();
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard page-cache constant.
			}
		}
	}

	/**
	 * "Quote Page" label in Pages list.
	 *
	 * @param string[] $states States.
	 * @param \WP_Post $post   Post.
	 * @return string[]
	 */
	public function post_state( $states, $post ) {
		if ( (int) $this->settings->get( 'quote_page_id' ) === (int) $post->ID ) {
			$states['blraq_quote_page'] = __( 'Quote Page', 'brainlessitc-request-product-quote-for-woocommerce' );
		}
		return $states;
	}

	/* ------------------------------------------------------------------ */
	/* Handlers                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Add to quote without JavaScript (?blraq_add_to_quote=ID&_blraq_add_nonce=… or product form post).
	 */
	public function handle_add() {
		if ( ! isset( $_REQUEST['blraq_add_to_quote'] ) || wp_doing_ajax() || is_admin() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only detects the action; the nonce is verified below.
			return;
		}

		// Never let WooCommerce add the same product to the cart on this request.
		unset( $_REQUEST['add-to-cart'], $_POST['add-to-cart'], $_GET['add-to-cart'] );

		if ( ! self::verify_add_nonce() ) {
			wc_add_notice( __( 'Your session has expired. Please try again.', 'brainlessitc-request-product-quote-for-woocommerce' ), 'error' );
			wp_safe_redirect( remove_query_arg( array( 'blraq_add_to_quote', self::NONCE_ADD_FIELD ) ) );
			exit;
		}

		// phpcs:disable WordPress.Security.NonceVerification -- Verified by verify_add_nonce() above.
		$product_id   = absint( wp_unslash( $_REQUEST['blraq_add_to_quote'] ) );
		$quantity     = isset( $_REQUEST['quantity'] ) ? wc_stock_amount( sanitize_text_field( wp_unslash( $_REQUEST['quantity'] ) ) ) : 1;
		$variation_id = isset( $_REQUEST['variation_id'] ) ? absint( wp_unslash( $_REQUEST['variation_id'] ) ) : 0;
		$attributes   = self::request_attributes();
		// phpcs:enable

		$result = $this->basket->add( $product_id, $quantity > 0 ? $quantity : 1, $variation_id, $attributes );

		if ( is_wp_error( $result ) ) {
			wc_add_notice( $result->get_error_message(), 'error' );
			$redirect = remove_query_arg( array( 'blraq_add_to_quote', self::NONCE_ADD_FIELD ) );
		} else {
			$product = wc_get_product( $product_id );
			wc_add_notice( self::added_message( $product ), 'success' );
			$redirect = 'redirect' === $this->settings->get( 'after_add_action' ) ? blraq_get_quote_page_url() : remove_query_arg( array( 'blraq_add_to_quote', self::NONCE_ADD_FIELD ) );
		}

		wp_safe_redirect( $redirect ? $redirect : home_url( '/' ) );
		exit;
	}

	/**
	 * Update quantities / remove items without JavaScript.
	 */
	public function handle_basket_update() {
		if ( isset( $_GET['blraq_remove_item'], $_GET['_wpnonce'] ) ) {
			if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::NONCE_BASKET ) ) {
				wc_add_notice( __( 'Your session has expired. Please try again.', 'brainlessitc-request-product-quote-for-woocommerce' ), 'error' );
			} else {
				$this->basket->remove( sanitize_key( wp_unslash( $_GET['blraq_remove_item'] ) ) );
				wc_add_notice( __( 'Item removed from your quote.', 'brainlessitc-request-product-quote-for-woocommerce' ), 'success' );
			}
			wp_safe_redirect( remove_query_arg( array( 'blraq_remove_item', '_wpnonce' ) ) );
			exit;
		}

		if ( ! isset( $_POST['blraq_update_basket'], $_POST['_blraq_basket_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_blraq_basket_nonce'] ) ), self::NONCE_BASKET ) ) {
			wc_add_notice( __( 'Your session has expired. Please try again.', 'brainlessitc-request-product-quote-for-woocommerce' ), 'error' );
			return;
		}
		$quantities = isset( $_POST['blraq_qty'] ) && is_array( $_POST['blraq_qty'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['blraq_qty'] ) ) : array();
		foreach ( $quantities as $key => $qty ) {
			$qty = wc_stock_amount( $qty );
			if ( $qty >= 0 ) {
				$this->basket->update_quantity( sanitize_key( $key ), $qty );
			}
		}

		// Extra per-item fields (blraq_item_meta[item key][field]) sanitized as text; add-ons validate their own keys.
		$item_meta = array();
		if ( isset( $_POST['blraq_item_meta'] ) && is_array( $_POST['blraq_item_meta'] ) ) {
			foreach ( map_deep( wp_unslash( $_POST['blraq_item_meta'] ), 'sanitize_text_field' ) as $key => $meta ) {
				if ( is_array( $meta ) ) {
					$item_meta[ sanitize_key( $key ) ] = $meta;
				}
			}
		}

		/**
		 * Fires after the quote list form was posted (add-ons save extra item fields).
		 *
		 * @param array $item_meta Sanitized extra item fields keyed by basket item key.
		 */
		do_action( 'blraq_basket_form_updated', $item_meta );
		wc_add_notice( __( 'Quote list updated.', 'brainlessitc-request-product-quote-for-woocommerce' ), 'success' );
		wp_safe_redirect( blraq_get_quote_page_url() );
		exit;
	}

	/**
	 * Handle the quote request submission.
	 */
	public function handle_submit() {
		if ( ! isset( $_POST['blraq_submit_quote'] ) ) {
			return;
		}
		$nonce = isset( $_POST['_blraq_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_blraq_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_SUBMIT ) ) {
			wc_add_notice( __( 'Your session has expired. Please review your details and submit again.', 'brainlessitc-request-product-quote-for-woocommerce' ), 'error' );
			self::$posted_values = $this->raw_values();
			return;
		}

		if ( ! is_user_logged_in() && ! $this->settings->is( 'allow_guests' ) ) {
			wc_add_notice( __( 'Please log in to request a quote.', 'brainlessitc-request-product-quote-for-woocommerce' ), 'error' );
			return;
		}

		if ( $this->basket->is_empty() ) {
			wc_add_notice( __( 'Your quote list is empty.', 'brainlessitc-request-product-quote-for-woocommerce' ), 'error' );
			return;
		}

		$result = $this->form->validate( $this->submission() );

		if ( ! $result['errors']->has_errors() && $this->rate_limited() ) {
			$result['errors']->add( 'blraq_rate_limit', __( 'You have sent too many requests. Please try again later.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
		}

		if ( $result['errors']->has_errors() ) {
			foreach ( $result['errors']->get_error_messages() as $message ) {
				wc_add_notice( $message, 'error' );
			}
			self::$posted_values = $result['values'];
			return;
		}

		$quote = QuoteFactory::from_basket( $this->basket, $result['data'] );
		if ( is_wp_error( $quote ) ) {
			wc_add_notice( $quote->get_error_message(), 'error' );
			self::$posted_values = $result['values'];
			return;
		}

		$this->hit_rate_limit();
		$this->basket->clear();

		if ( WC()->session ) {
			WC()->session->set( 'blraq_last_quote', $quote->get_id() );
		}

		/**
		 * Filter the redirect URL after a successful submission.
		 *
		 * @param string                                  $url   URL.
		 * @param \BrainlessITC\RequestAQuote\Quote\Quote $quote Quote.
		 */
		$url = apply_filters(
			'blraq_submit_redirect',
			add_query_arg(
				array(
					'quote-received' => $quote->get_id(),
					'key'            => $quote->get_key(),
				),
				blraq_get_quote_page_url()
			),
			$quote
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Raw posted field values for re-rendering.
	 *
	 * @return array
	 */
	private function raw_values() {
		$submission = $this->submission();
		return $submission['blraq_fields'];
	}

	/**
	 * The request form submission, sanitized on read. Only the keys the form uses
	 * are taken from $_POST; Form::validate() then sanitizes and validates each
	 * field by its type.
	 *
	 * @return array
	 */
	private function submission() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in handle_submit() (raw_values() only re-displays the visitor's own input).
		$fields = isset( $_POST['blraq_fields'] ) && is_array( $_POST['blraq_fields'] ) ? map_deep( wp_unslash( $_POST['blraq_fields'] ), 'sanitize_textarea_field' ) : array();
		$data   = array(
			'blraq_fields'    => array(),
			Form::HONEYPOT    => isset( $_POST[ Form::HONEYPOT ] ) ? sanitize_text_field( wp_unslash( $_POST[ Form::HONEYPOT ] ) ) : '',
			Form::TIME_FIELD  => isset( $_POST[ Form::TIME_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ Form::TIME_FIELD ] ) ) : '',
			'blraq_privacy'   => isset( $_POST['blraq_privacy'] ) ? sanitize_key( wp_unslash( $_POST['blraq_privacy'] ) ) : '',
		);
		// phpcs:enable
		foreach ( $fields as $key => $value ) {
			$data['blraq_fields'][ sanitize_key( $key ) ] = $value;
		}
		return $data;
	}

	/**
	 * Variation attributes (attribute_*) of a non-JS add-to-quote request,
	 * sanitized on read.
	 *
	 * @return array
	 */
	private static function request_attributes() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified by verify_add_nonce() in handle_add().
		$attributes = array();
		foreach ( array_keys( $_REQUEST ) as $name ) {
			if ( is_string( $name ) && 0 === strpos( $name, 'attribute_' ) && isset( $_REQUEST[ $name ] ) && is_scalar( $_REQUEST[ $name ] ) ) {
				$attributes[ sanitize_title( $name ) ] = sanitize_text_field( wp_unslash( $_REQUEST[ $name ] ) );
			}
		}
		// phpcs:enable
		return $attributes;
	}

	/**
	 * Rate limit bucket key.
	 *
	 * @return string
	 */
	private function rate_key() {
		return 'blraq_rl_' . md5( blraq_get_ip() . '|' . gmdate( 'YmdH' ) );
	}

	/**
	 * Whether the visitor hit the hourly limit.
	 *
	 * @return bool
	 */
	private function rate_limited() {
		$limit = (int) $this->settings->get( 'rate_limit' );
		if ( $limit <= 0 || current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		return (int) get_transient( $this->rate_key() ) >= $limit;
	}

	/**
	 * Count a successful submission.
	 */
	private function hit_rate_limit() {
		if ( (int) $this->settings->get( 'rate_limit' ) <= 0 ) {
			return;
		}
		$key = $this->rate_key();
		set_transient( $key, (int) get_transient( $key ) + 1, HOUR_IN_SECONDS );
	}

	/* ------------------------------------------------------------------ */
	/* Rendering                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * [blraq_quote] shortcode / block output.
	 *
	 * @return string
	 */
	public function shortcode() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return '';
		}
		ob_start();
		echo '<div class="woocommerce blraq-quote-page">';

		if ( function_exists( 'wc_print_notices' ) && WC()->session ) {
			echo '<div class="blraq-notices">';
			wc_print_notices();
			echo '</div>';
		}

		/**
		 * Whether an add-on replaces the quote page content (e.g. a proposal view).
		 *
		 * @param bool $override True to replace the default content.
		 */
		if ( apply_filters( 'blraq_has_quote_page_override', false ) ) {
			/**
			 * Print the replacement content. Add-ons output it through their own
			 * templates, escaping every value when it is printed.
			 */
			do_action( 'blraq_quote_page_override' );
			echo '</div>';
			return (string) ob_get_clean();
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['quote-received'], $_GET['key'] ) ) {
			$quote = $this->quotes->find( absint( $_GET['quote-received'] ) );
			if ( $quote && hash_equals( $quote->get_key(), sanitize_text_field( wp_unslash( $_GET['key'] ) ) ) ) {
				blraq_get_template(
					'quote/received.php',
					array(
						'quote'   => $quote,
						'message' => (string) $this->settings->get( 'success_message' ),
						'show_prices' => $this->settings->is( 'show_prices_in_quote' ),
					)
				);
				echo '</div>';
				return (string) ob_get_clean();
			}
		}
		// phpcs:enable

		if ( $this->basket->is_empty() ) {
			blraq_get_template( 'quote/empty.php' );
		} else {
			self::render_basket();

			if ( ! is_user_logged_in() && ! $this->settings->is( 'allow_guests' ) ) {
				blraq_get_template( 'quote/login-required.php', array( 'login_url' => wc_get_page_permalink( 'myaccount' ) ) );
			} else {
				$values = null !== self::$posted_values ? array_merge( $this->form->default_values(), self::$posted_values ) : $this->form->default_values();
				blraq_get_template(
					'quote/form.php',
					array(
						'form'   => $this->form,
						'values' => $values,
						'nonce'  => wp_create_nonce( self::NONCE_SUBMIT ),
					)
				);
			}
		}

		echo '</div>';
		return (string) ob_get_clean();
	}

	/**
	 * Basket table HTML (also used by AJAX refreshes).
	 *
	 * @return string
	 */
	public static function basket_html() {
		ob_start();
		self::render_basket();
		return (string) ob_get_clean();
	}

	/**
	 * Print the quote list (the templates escape every value on output).
	 */
	public static function render_basket() {
		$basket = blraq()->basket;
		$items  = $basket->get_items();
		if ( empty( $items ) ) {
			blraq_get_template( 'quote/empty.php' );
			return;
		}
		blraq_get_template(
			'quote/basket.php',
			array(
				'items'       => $items,
				'basket'      => $basket,
				'show_prices' => blraq()->settings->is( 'show_prices_in_quote' ),
				'total'       => $basket->estimated_total(),
				'nonce'       => wp_create_nonce( self::NONCE_BASKET ),
			)
		);
	}

	/**
	 * [blraq_quote_link] — link to the quote page with a live counter.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function link_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'label'      => __( 'Quote', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'show_count' => 'yes',
			),
			$atts,
			'blraq_quote_link'
		);
		return self::link_html( (string) $atts['label'], 'no' !== $atts['show_count'] );
	}

	/**
	 * Quote link HTML.
	 *
	 * @param string $label      Label.
	 * @param bool   $show_count Show counter.
	 * @return string
	 */
	public static function link_html( $label, $show_count = true ) {
		$count = 0;
		if ( function_exists( 'WC' ) && WC()->session ) {
			$count = blraq()->basket->count();
		}
		$html  = '<a class="blraq-quote-link" href="' . esc_url( blraq_get_quote_page_url() ) . '">';
		$html .= '<span class="blraq-quote-link__label">' . esc_html( $label ) . '</span>';
		if ( $show_count ) {
			$html .= ' <span class="blraq-quote-count" data-count="' . esc_attr( (string) $count ) . '">' . esc_html( (string) $count ) . '</span>';
		}
		$html .= '</a>';
		return $html;
	}

	/**
	 * Success notice after adding.
	 *
	 * @param \WC_Product|null|false $product Product.
	 * @return string
	 */
	public static function added_message( $product ) {
		$text = self::added_text( $product );
		$link = sprintf( '<a href="%s" class="button wc-forward">%s</a>', esc_url( blraq_get_quote_page_url() ), esc_html( (string) blraq_get_setting( 'view_quote_label' ) ) );
		/**
		 * Filter the "added to quote" message.
		 *
		 * @param string                 $message Message HTML.
		 * @param \WC_Product|null|false $product Product.
		 */
		return (string) apply_filters( 'blraq_added_message', $link . ' ' . esc_html( $text ), $product );
	}

	/**
	 * Plain "added" text (AJAX adds its own link).
	 *
	 * @param \WC_Product|null|false $product Product.
	 * @return string
	 */
	public static function added_text( $product ) {
		$name = $product ? $product->get_name() : __( 'Product', 'brainlessitc-request-product-quote-for-woocommerce' );
		/* translators: %s: product name. */
		return sprintf( __( '“%s” has been added to your quote.', 'brainlessitc-request-product-quote-for-woocommerce' ), $name );
	}

	/**
	 * Extract posted attribute_* values.
	 *
	 * @param array $request Request data (unslashed).
	 * @return array
	 */
	public static function posted_attributes( array $request ) {
		$attributes = array();
		foreach ( $request as $key => $value ) {
			if ( is_string( $key ) && 0 === strpos( $key, 'attribute_' ) && is_scalar( $value ) ) {
				$attributes[ sanitize_title( $key ) ] = wc_clean( (string) $value );
			}
		}
		return $attributes;
	}
}
