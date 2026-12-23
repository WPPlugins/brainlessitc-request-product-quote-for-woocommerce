<?php
/**
 * Frontend assets.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Frontend;

use BrainlessITC\RequestAQuote\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers / enqueues CSS and JS.
 */
class Assets {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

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
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Asset version (file mtime in debug mode for cache busting).
	 *
	 * @param string $rel Relative path.
	 * @return string
	 */
	public static function version( $rel ) {
		if ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG && is_readable( BLRAQ_PATH . $rel ) ) {
			return BLRAQ_VERSION . '.' . filemtime( BLRAQ_PATH . $rel );
		}
		return BLRAQ_VERSION;
	}

	/**
	 * Enqueue.
	 */
	public function enqueue() {
		wp_enqueue_style( 'blraq-frontend', BLRAQ_URL . 'assets/css/frontend.css', array(), self::version( 'assets/css/frontend.css' ) );

		if ( 'custom' === $this->settings->get( 'button_style' ) ) {
			$css = sprintf(
				'.blraq-add-to-quote.blraq-custom-style,.blraq-add-to-quote.blraq-custom-style:visited{background:%1$s;color:%2$s;border-color:%1$s}.blraq-add-to-quote.blraq-custom-style:hover,.blraq-add-to-quote.blraq-custom-style:focus{background:%3$s;color:%4$s;border-color:%3$s}',
				$this->color( 'button_bg', '#1e1e1e' ),
				$this->color( 'button_color', '#ffffff' ),
				$this->color( 'button_bg_hover', '#3c3c3c' ),
				$this->color( 'button_color_hover', '#ffffff' )
			);
			wp_add_inline_style( 'blraq-frontend', $css );
		}

		wp_enqueue_script( 'blraq-frontend', BLRAQ_URL . 'assets/js/frontend.js', array( 'jquery' ), self::version( 'assets/js/frontend.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_localize_script(
			'blraq-frontend',
			'blraqParams',
			array(
				'ajaxUrl'       => \WC_AJAX::get_endpoint( '%%endpoint%%' ),
				'quoteUrl'      => blraq_get_quote_page_url(),
				'afterAdd'      => (string) $this->settings->get( 'after_add_action' ),
				'cookie'        => \BrainlessITC\RequestAQuote\Basket::COOKIE,
				'addNonce'      => wp_create_nonce( QuotePage::NONCE_ADD ),
				'addNonceField' => QuotePage::NONCE_ADD_FIELD,
				'i18n'          => array(
					'viewQuote'       => (string) $this->settings->get( 'view_quote_label' ),
					'adding'          => __( 'Adding…', 'brainlessitc-request-product-quote-for-woocommerce' ),
					'error'           => __( 'Something went wrong. Please try again.', 'brainlessitc-request-product-quote-for-woocommerce' ),
					'selectOptions'   => __( 'Please select product options before adding this product to your quote.', 'brainlessitc-request-product-quote-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Sanitized color setting.
	 *
	 * @param string $key      Key.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	private function color( $key, $fallback ) {
		$color = sanitize_hex_color( (string) $this->settings->get( $key ) );
		return $color ? $color : $fallback;
	}
}
