<?php
/**
 * Uninstall cleanup: removes data ONLY when "Remove data on uninstall" is enabled.
 *
 * Deleting the plugin to reinstall it, or while moving to Pro, keeps all quotes
 * and settings by default.
 *
 * There is intentionally no uninstall.php: the Freemius SDK registers the
 * uninstall hook and fires `after_uninstall`, where this cleanup runs. When the
 * SDK is unavailable the cleanup is registered with register_uninstall_hook()
 * on activation instead.
 *
 * @package BrainlessITC\RequestAQuote
 */

defined( 'ABSPATH' ) || exit;

/**
 * Remove data for the current site.
 */
function blraq_uninstall_site() {
	global $wpdb;

	$settings = get_option( 'blraq_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['delete_data_on_uninstall'] ) || 'yes' !== $settings['delete_data_on_uninstall'] ) {
		return;
	}

	// Keep data while the Pro add-on is still installed: it depends on it.
	if ( defined( 'BLRAQ_PRO_VERSION' ) ) {
		return;
	}
	// The folder is normally "brainlessitc-request-product-quote-for-woocommerce-pro"; Freemius may also deliver it as "…-premium".
	foreach ( array( 'brainlessitc-request-product-quote-for-woocommerce-pro', 'brainlessitc-request-product-quote-for-woocommerce-pro-premium' ) as $pro_dir ) {
		if ( file_exists( WP_PLUGIN_DIR . '/' . $pro_dir . '/brainlessitc-request-product-quote-for-woocommerce-pro.php' ) ) {
			return;
		}
	}

	foreach ( array( 'blraq_quotes', 'blraq_quote_items', 'blraq_quote_notes', 'blraq_quotemeta' ) as $table ) {
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $wpdb->prefix . $table ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
	}

	foreach ( array( 'blraq_settings', 'blraq_db_version', 'blraq_installed_at', 'blraq_page_created' ) as $option ) {
		delete_option( $option );
	}

	// Per-product settings and saved quote lists.
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ('_blraq_quote','_blraq_hide_price','_blraq_hide_atc')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key = '_blraq_basket'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	// WooCommerce email settings of our emails.
	foreach ( array( 'blraq_admin_new_quote', 'blraq_customer_quote_received', 'blraq_customer_quote_reply' ) as $email ) {
		delete_option( 'woocommerce_' . $email . '_settings' );
	}

	// Rate limit transients.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_blraq\\_%' OR option_name LIKE '\\_transient\\_timeout\\_blraq\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	wp_cache_flush();
}

/**
 * Uninstall callback (all sites on multisite).
 */
function blraq_uninstall_cleanup() {
	if ( is_multisite() ) {
		foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
			switch_to_blog( $site_id );
			blraq_uninstall_site();
			restore_current_blog();
		}
		return;
	}
	blraq_uninstall_site();
}
