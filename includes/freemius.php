<?php
/**
 * Freemius SDK integration (opt-in usage insights + add-on marketplace).
 *
 * The free plugin carries no premium code. Freemius is only used to show the
 * opt-in screen and to list/sell the Pro add-on. Nothing is sent without the
 * site owner opting in (WordPress.org guideline 7).
 *
 * Fill in the product ID / public key from the Freemius dashboard below
 * (Products > BrainlessITC Request Product Quote > Settings > Keys). While the ID is empty the
 * SDK is not loaded at all, so the plugin works fully without it.
 *
 * @package BrainlessITC\RequestAQuote
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'BLRAQ_FS_ID' ) ) {
	define( 'BLRAQ_FS_ID', '40528' );
}
if ( ! defined( 'BLRAQ_FS_PUBLIC_KEY' ) ) {
	define( 'BLRAQ_FS_PUBLIC_KEY', 'pk_5a59dce0b51bd8b3b4fe1ef269b77' );
}

if ( ! function_exists( 'blraq_fs' ) ) {
	/**
	 * Freemius instance for the free plugin, or null when not configured.
	 *
	 * @return \Freemius|null
	 */
	function blraq_fs() {
		global $blraq_fs;

		if ( isset( $blraq_fs ) ) {
			return $blraq_fs;
		}

		$sdk = BLRAQ_PATH . 'vendor/freemius/wordpress-sdk/start.php';
		if ( '' === BLRAQ_FS_ID || '' === BLRAQ_FS_PUBLIC_KEY || ! is_readable( $sdk ) ) {
			$blraq_fs = null;
			return $blraq_fs;
		}

		require_once $sdk;

		$blraq_fs = fs_dynamic_init(
			array(
				'id'             => BLRAQ_FS_ID,
				'slug'           => 'brainlessitc-request-product-quote-for-woocommerce',
				'type'           => 'plugin',
				'public_key'     => BLRAQ_FS_PUBLIC_KEY,
				'is_premium'     => false,
				'has_addons'     => true,
				'has_paid_plans' => false,
				'menu'           => array(
					'slug'       => 'blraq-quotes',
					'first-path' => 'admin.php?page=blraq-settings',
					'account'    => true,
					'contact'    => false,
					'support'    => false,
				),
			)
		);

		return $blraq_fs;
	}

	if ( blraq_fs() ) {
		// Data cleanup on uninstall (replaces uninstall.php, which the SDK does not allow).
		blraq_fs()->add_action( 'after_uninstall', 'blraq_uninstall_cleanup' );

		// Signal the SDK has been initiated (the Pro add-on waits for this).
		do_action( 'blraq_fs_loaded' );
	}
}
