<?php
/**
 * Main plugin bootstrap.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote;

use BrainlessITC\RequestAQuote\Quote\QuoteRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Service container / bootstrapper.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Settings service.
	 *
	 * @var Settings
	 */
	public $settings;

	/**
	 * Quote repository.
	 *
	 * @var QuoteRepository
	 */
	public $quotes;

	/**
	 * Quote basket.
	 *
	 * @var Basket
	 */
	public $basket;

	/**
	 * Product rules (visibility of price / buttons).
	 *
	 * @var Products
	 */
	public $products;

	/**
	 * Request form.
	 *
	 * @var Frontend\Form
	 */
	public $form;

	/**
	 * Get the instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Boot on plugins_loaded.
	 */
	public static function boot() {
		if ( ! self::woocommerce_ready() ) {
			add_action( 'admin_notices', array( __CLASS__, 'woocommerce_missing_notice' ) );
			return;
		}
		self::instance()->init();
	}

	/**
	 * Whether a supported WooCommerce is active.
	 *
	 * @return bool
	 */
	public static function woocommerce_ready() {
		return class_exists( 'WooCommerce' ) && defined( 'WC_VERSION' ) && version_compare( WC_VERSION, BLRAQ_MIN_WC, '>=' );
	}

	/**
	 * Admin notice when WooCommerce is missing or too old.
	 */
	public static function woocommerce_missing_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>';
		/* translators: %s: minimum WooCommerce version. */
		echo esc_html( sprintf( __( 'BrainlessITC Request Product Quote requires WooCommerce %s or newer to be installed and active.', 'brainlessitc-request-product-quote-for-woocommerce' ), BLRAQ_MIN_WC ) );
		echo '</p></div>';
	}

	/**
	 * Wire up services.
	 */
	private function init() {
		Install::init();

		$this->settings = new Settings();
		$this->quotes   = new QuoteRepository();
		$this->products = new Products( $this->settings );
		$this->basket   = new Basket( $this->products );
		$this->form     = new Frontend\Form( $this->settings );

		$this->products->hooks();
		$this->basket->hooks();

		( new Frontend\Buttons( $this->settings, $this->products ) )->hooks();
		( new Frontend\QuotePage( $this->settings, $this->basket, $this->form, $this->quotes ) )->hooks();
		( new Frontend\Ajax( $this->basket ) )->hooks();
		( new Frontend\Assets( $this->settings ) )->hooks();
		( new Blocks() )->hooks();
		( new Emails\Emails() )->hooks();
		( new Privacy( $this->quotes ) )->hooks();

		if ( is_admin() ) {
			( new Admin\Admin( $this->settings, $this->quotes ) )->hooks();
			( new Admin\ProductFields() )->hooks();
		}

		/**
		 * Fires once the free plugin is fully loaded. Add-ons boot here.
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		do_action( 'blraq_loaded', $this );
	}

	/**
	 * Prevent cloning.
	 */
	private function __clone() {}
}
