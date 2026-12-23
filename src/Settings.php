<?php
/**
 * Settings registry and accessors.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote;

defined( 'ABSPATH' ) || exit;

/**
 * Settings are stored in a single autoloaded option (`blraq_settings`).
 * The schema (tabs/sections/fields) is filterable so add-ons can add tabs that
 * save into their own option (field key `option`).
 */
class Settings {

	const OPTION = 'blraq_settings';

	/**
	 * Runtime cache of merged values.
	 *
	 * @var array|null
	 */
	private $values = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'update_option_' . self::OPTION, array( $this, 'flush' ) );
		add_action( 'add_option_' . self::OPTION, array( $this, 'flush' ) );
	}

	/**
	 * Default values. Labels are resolved lazily to keep translations working.
	 *
	 * @return array
	 */
	public function defaults() {
		$defaults = array(
			// General.
			'quote_page_id'            => 0,
			'after_add_action'         => 'stay',
			'allow_guests'             => 'yes',
			'show_prices_in_quote'     => 'yes',
			'success_message'          => __( 'Thank you! We have received your quote request and will get back to you shortly.', 'brainlessitc-request-product-quote-for-woocommerce' ),
			// Products & buttons.
			'enable_for'               => 'all',
			'show_on_single'           => 'yes',
			'show_on_loop'             => 'yes',
			'button_label'             => __( 'Add to quote', 'brainlessitc-request-product-quote-for-woocommerce' ),
			'view_quote_label'         => __( 'View quote', 'brainlessitc-request-product-quote-for-woocommerce' ),
			'button_style'             => 'theme',
			'button_bg'                => '#1e1e1e',
			'button_color'             => '#ffffff',
			'button_bg_hover'          => '#3c3c3c',
			'button_color_hover'       => '#ffffff',
			'hide_price'               => 'no',
			'hide_price_text'          => '',
			'hide_add_to_cart'         => 'no',
			// Form.
			'form_fields'              => array(),
			'privacy_checkbox'         => 'yes',
			'privacy_text'             => __( 'I have read and agree to the website [privacy_policy].', 'brainlessitc-request-product-quote-for-woocommerce' ),
			'rate_limit'               => 5,
			// Advanced.
			'delete_data_on_uninstall' => 'no',
		);

		/**
		 * Filter default settings.
		 *
		 * @param array $defaults Defaults.
		 */
		return apply_filters( 'blraq_default_settings', $defaults );
	}

	/**
	 * All values merged with defaults.
	 *
	 * @return array
	 */
	public function all() {
		if ( null === $this->values ) {
			$stored       = get_option( self::OPTION, array() );
			$this->values = array_merge( $this->defaults(), is_array( $stored ) ? $stored : array() );
		}
		return $this->values;
	}

	/**
	 * Get a single value.
	 *
	 * @param string $key      Key.
	 * @param mixed  $fallback Fallback when key is unknown.
	 * @return mixed
	 */
	public function get( $key, $fallback = null ) {
		$all   = $this->all();
		$value = array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;

		/**
		 * Filter a single setting value.
		 *
		 * @param mixed  $value Value.
		 * @param string $key   Key.
		 */
		return apply_filters( 'blraq_setting_' . $key, $value, $key );
	}

	/**
	 * Boolean helper for yes/no settings.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public function is( $key ) {
		return 'yes' === $this->get( $key );
	}

	/**
	 * Persist values (merged into the stored option).
	 *
	 * @param array $values Values.
	 */
	public function update( array $values ) {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		update_option( self::OPTION, array_merge( $stored, $values ), true );
		$this->flush();
	}

	/**
	 * Clear runtime cache.
	 */
	public function flush() {
		$this->values = null;
	}

	/**
	 * Settings page schema.
	 *
	 * Field keys: id, type, label, desc, options, default, option (option name,
	 * defaults to blraq_settings), sanitize (callable), render (callable, type=custom),
	 * class, placeholder, min, max, step.
	 *
	 * @return array
	 */
	public function schema() {
		$pages = array( 0 => __( '— Select a page —', 'brainlessitc-request-product-quote-for-woocommerce' ) );
		foreach ( get_pages( array( 'post_status' => 'publish,private,draft' ) ) as $page ) {
			$pages[ $page->ID ] = $page->post_title ? $page->post_title : sprintf( '#%d', $page->ID );
		}

		$schema = array(
			'general' => array(
				'label'    => __( 'General', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'sections' => array(
					'general' => array(
						'title'  => __( 'Quote page', 'brainlessitc-request-product-quote-for-woocommerce' ),
						'fields' => array(
							array(
								'id'      => 'quote_page_id',
								'type'    => 'select',
								'label'   => __( 'Quote page', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'desc'    => __( 'Page that shows the quote list and request form. It must contain the "Request a Quote" block or the [blraq_quote] shortcode.', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'options' => $pages,
								'class'   => 'wc-enhanced-select',
							),
							array(
								'id'      => 'after_add_action',
								'type'    => 'select',
								'label'   => __( 'After adding a product', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'options' => array(
									'stay'     => __( 'Stay on the page and show a "View quote" link', 'brainlessitc-request-product-quote-for-woocommerce' ),
									'redirect' => __( 'Go to the quote page', 'brainlessitc-request-product-quote-for-woocommerce' ),
								),
							),
							array(
								'id'    => 'allow_guests',
								'type'  => 'checkbox',
								'label' => __( 'Guest requests', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'desc'  => __( 'Allow visitors who are not logged in to request a quote.', 'brainlessitc-request-product-quote-for-woocommerce' ),
							),
							array(
								'id'    => 'show_prices_in_quote',
								'type'  => 'checkbox',
								'label' => __( 'Show prices', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'desc'  => __( 'Show product prices and the estimated total on the quote page and in customer emails (products with hidden prices are never shown).', 'brainlessitc-request-product-quote-for-woocommerce' ),
							),
							array(
								'id'    => 'success_message',
								'type'  => 'textarea',
								'label' => __( 'Confirmation message', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'desc'  => __( 'Shown after a request has been sent.', 'brainlessitc-request-product-quote-for-woocommerce' ),
							),
						),
					),
				),
			),
			'display' => array(
				'label'    => __( 'Products & Buttons', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'sections' => array(
					'products' => array(
						'title'  => __( 'Where to show the quote button', 'brainlessitc-request-product-quote-for-woocommerce' ),
						'fields' => array(
							array(
								'id'      => 'enable_for',
								'type'    => 'select',
								'label'   => __( 'Enable quotes for', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'options' => array(
									'all'      => __( 'All products', 'brainlessitc-request-product-quote-for-woocommerce' ),
									'selected' => __( 'Only products where quotes are enabled individually', 'brainlessitc-request-product-quote-for-woocommerce' ),
								),
								'desc'    => __( 'Individual products can override this in Product data > Request a Quote.', 'brainlessitc-request-product-quote-for-woocommerce' ),
							),
							array(
								'id'    => 'show_on_single',
								'type'  => 'checkbox',
								'label' => __( 'Product pages', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'desc'  => __( 'Show the button on single product pages.', 'brainlessitc-request-product-quote-for-woocommerce' ),
							),
							array(
								'id'    => 'show_on_loop',
								'type'  => 'checkbox',
								'label' => __( 'Shop & category pages', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'desc'  => __( 'Show the button in product lists (shop, categories, product blocks).', 'brainlessitc-request-product-quote-for-woocommerce' ),
							),
						),
					),
					'catalog'  => array(
						'title'  => __( 'Catalog mode', 'brainlessitc-request-product-quote-for-woocommerce' ),
						'fields' => array(
							array(
								'id'    => 'hide_price',
								'type'  => 'checkbox',
								'label' => __( 'Hide prices', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'desc'  => __( 'Hide prices of quote-enabled products.', 'brainlessitc-request-product-quote-for-woocommerce' ),
							),
							array(
								'id'          => 'hide_price_text',
								'type'        => 'text',
								'label'       => __( 'Price replacement text', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'placeholder' => __( 'e.g. Price on request', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'desc'        => __( 'Optional text shown instead of a hidden price.', 'brainlessitc-request-product-quote-for-woocommerce' ),
							),
							array(
								'id'    => 'hide_add_to_cart',
								'type'  => 'checkbox',
								'label' => __( 'Hide Add to cart', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'desc'  => __( 'Remove the Add to cart button of quote-enabled products and block adding them to the cart.', 'brainlessitc-request-product-quote-for-woocommerce' ),
							),
						),
					),
					'button'   => array(
						'title'  => __( 'Button', 'brainlessitc-request-product-quote-for-woocommerce' ),
						'fields' => array(
							array(
								'id'    => 'button_label',
								'type'  => 'text',
								'label' => __( 'Button text', 'brainlessitc-request-product-quote-for-woocommerce' ),
							),
							array(
								'id'    => 'view_quote_label',
								'type'  => 'text',
								'label' => __( '"View quote" link text', 'brainlessitc-request-product-quote-for-woocommerce' ),
							),
							array(
								'id'      => 'button_style',
								'type'    => 'select',
								'label'   => __( 'Button style', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'options' => array(
									'theme'  => __( 'Use theme button style', 'brainlessitc-request-product-quote-for-woocommerce' ),
									'custom' => __( 'Custom colors', 'brainlessitc-request-product-quote-for-woocommerce' ),
								),
							),
							array(
								'id'    => 'button_bg',
								'type'  => 'color',
								'label' => __( 'Background', 'brainlessitc-request-product-quote-for-woocommerce' ),
							),
							array(
								'id'    => 'button_color',
								'type'  => 'color',
								'label' => __( 'Text color', 'brainlessitc-request-product-quote-for-woocommerce' ),
							),
							array(
								'id'    => 'button_bg_hover',
								'type'  => 'color',
								'label' => __( 'Hover background', 'brainlessitc-request-product-quote-for-woocommerce' ),
							),
							array(
								'id'    => 'button_color_hover',
								'type'  => 'color',
								'label' => __( 'Hover text color', 'brainlessitc-request-product-quote-for-woocommerce' ),
							),
						),
					),
				),
			),
			'form'    => array(
				'label'    => __( 'Request Form', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'sections' => array(
					'fields'  => array(
						'title'  => __( 'Form fields', 'brainlessitc-request-product-quote-for-woocommerce' ),
						'fields' => array(
							array(
								'id'       => 'form_fields',
								'type'     => 'custom',
								'label'    => '',
								'render'   => array( '\BrainlessITC\RequestAQuote\Admin\FormFieldsSetting', 'render' ),
								'sanitize' => array( '\BrainlessITC\RequestAQuote\Admin\FormFieldsSetting', 'sanitize' ),
							),
						),
					),
					'privacy' => array(
						'title'  => __( 'Privacy & spam protection', 'brainlessitc-request-product-quote-for-woocommerce' ),
						'fields' => array(
							array(
								'id'    => 'privacy_checkbox',
								'type'  => 'checkbox',
								'label' => __( 'Privacy checkbox', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'desc'  => __( 'Require customers to accept the privacy policy.', 'brainlessitc-request-product-quote-for-woocommerce' ),
							),
							array(
								'id'    => 'privacy_text',
								'type'  => 'textarea',
								'label' => __( 'Privacy checkbox text', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'desc'  => __( 'Use [privacy_policy] to link to your privacy policy page (Settings > Privacy).', 'brainlessitc-request-product-quote-for-woocommerce' ),
							),
							array(
								'id'    => 'rate_limit',
								'type'  => 'number',
								'label' => __( 'Requests per hour', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'desc'  => __( 'Maximum requests one visitor (IP address) can send per hour. 0 disables the limit. A hidden honeypot field and a submit-time check are always active.', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'min'   => 0,
								'max'   => 1000,
							),
						),
					),
				),
			),
			'advanced' => array(
				'label'    => __( 'Advanced', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'sections' => array(
					'data' => array(
						'title'  => __( 'Data', 'brainlessitc-request-product-quote-for-woocommerce' ),
						'fields' => array(
							array(
								'id'    => 'delete_data_on_uninstall',
								'type'  => 'checkbox',
								'label' => __( 'Remove data on uninstall', 'brainlessitc-request-product-quote-for-woocommerce' ),
								'desc'  => __( 'Permanently delete all quotes and settings when the plugin is deleted. Leave unchecked to keep your data (recommended when upgrading or reinstalling).', 'brainlessitc-request-product-quote-for-woocommerce' ),
							),
						),
					),
				),
			),
		);

		/**
		 * Filter the settings schema. Add-ons add or modify tabs here.
		 *
		 * @param array    $schema   Schema.
		 * @param Settings $settings Settings instance.
		 */
		return apply_filters( 'blraq_settings_schema', $schema, $this );
	}
}
