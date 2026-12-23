<?php
/**
 * Plugin Name:          Request a Quote, Hide Price & Catalog Mode for WooCommerce – BrainlessITC
 * Plugin URI:           https://brainlessitc.github.io/wpplugins/
 * Description:          Let customers add products to a quote list and send you a quote request instead of (or alongside) buying. Hide prices and Add to Cart buttons, manage requests and reply from your dashboard.
 * Version:              1.0.0
 * Author:               BrainlessITC
 * Author URI:           https://brainlessitc.github.io/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          brainlessitc-request-product-quote-for-woocommerce
 * Domain Path:          /languages
 * Requires at least:    6.4
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      11.1
 *
 * @package BrainlessITC\RequestAQuote
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'BLRAQ_VERSION' ) ) {
	return;
}

define( 'BLRAQ_VERSION', '1.0.0' );
define( 'BLRAQ_DB_VERSION', '1.0.0' );
define( 'BLRAQ_FILE', __FILE__ );
define( 'BLRAQ_PATH', plugin_dir_path( __FILE__ ) );
define( 'BLRAQ_URL', plugin_dir_url( __FILE__ ) );
define( 'BLRAQ_BASENAME', plugin_basename( __FILE__ ) );
define( 'BLRAQ_MIN_PHP', '7.4' );
define( 'BLRAQ_MIN_WC', '8.0' );

if ( version_compare( PHP_VERSION, BLRAQ_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>';
			/* translators: 1: required PHP version, 2: current PHP version. */
			echo esc_html( sprintf( __( 'BrainlessITC Request Product Quote requires PHP %1$s or newer. You are running PHP %2$s.', 'brainlessitc-request-product-quote-for-woocommerce' ), BLRAQ_MIN_PHP, PHP_VERSION ) );
			echo '</p></div>';
		}
	);
	return;
}

require_once BLRAQ_PATH . 'src/Autoloader.php';
\BrainlessITC\RequestAQuote\Autoloader::register( 'BrainlessITC\\RequestAQuote\\', BLRAQ_PATH . 'src/' );

require_once BLRAQ_PATH . 'includes/functions.php';
require_once BLRAQ_PATH . 'includes/cleanup.php';
require_once BLRAQ_PATH . 'includes/freemius.php';

register_activation_hook( __FILE__, array( '\BrainlessITC\RequestAQuote\Install', 'activate' ) );
register_activation_hook( __FILE__, 'blraq_register_uninstall_fallback' );

/**
 * Without the Freemius SDK (which registers its own uninstall hook and then
 * runs our cleanup), register the cleanup with WordPress directly.
 */
function blraq_register_uninstall_fallback() {
	if ( ! blraq_fs() ) {
		register_uninstall_hook( __FILE__, 'blraq_uninstall_cleanup' );
	}
}

// Declare compatibility with WooCommerce features (HPOS + Cart/Checkout blocks).
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', array( '\BrainlessITC\RequestAQuote\Plugin', 'boot' ), 5 );
