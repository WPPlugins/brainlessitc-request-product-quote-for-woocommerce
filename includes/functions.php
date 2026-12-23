<?php
/**
 * Public helper functions.
 *
 * @package BrainlessITC\RequestAQuote
 */

defined( 'ABSPATH' ) || exit;

use BrainlessITC\RequestAQuote\Plugin;

/**
 * Main plugin instance.
 *
 * @return Plugin
 */
function blraq() {
	return Plugin::instance();
}

/**
 * Get a setting value.
 *
 * @param string $key      Key.
 * @param mixed  $fallback Fallback.
 * @return mixed
 */
function blraq_get_setting( $key, $fallback = null ) {
	return blraq()->settings->get( $key, $fallback );
}

/**
 * Get a quote.
 *
 * @param int $id Quote ID.
 * @return \BrainlessITC\RequestAQuote\Quote\Quote|null
 */
function blraq_get_quote( $id ) {
	return blraq()->quotes->find( $id );
}

/**
 * Quote page URL (falls back to the home URL when not configured).
 *
 * @return string
 */
function blraq_get_quote_page_url() {
	$page_id = (int) blraq_get_setting( 'quote_page_id' );
	$url     = $page_id ? get_permalink( $page_id ) : '';
	/**
	 * Filter the quote page URL.
	 *
	 * @param string $url URL.
	 */
	return (string) apply_filters( 'blraq_quote_page_url', $url ? $url : home_url( '/' ) );
}

/**
 * Whether the current request is the quote page.
 *
 * @return bool
 */
function blraq_is_quote_page() {
	$page_id = (int) blraq_get_setting( 'quote_page_id' );
	return ( $page_id && is_page( $page_id ) ) || ( is_singular() && has_shortcode( (string) get_post_field( 'post_content', get_queried_object_id() ), 'blraq_quote' ) );
}

/**
 * Load a template, overridable from `yourtheme/brainlessitc-request-product-quote-for-woocommerce/`.
 *
 * Add-ons can register an additional default path with the
 * `blraq_template_default_path` filter.
 *
 * @param string $template_name Relative template path (e.g. quote/basket.php).
 * @param array  $args          Variables for the template.
 */
function blraq_get_template( $template_name, array $args = array() ) {
	/**
	 * Filter the default template path for a template.
	 *
	 * @param string $path          Absolute directory, with trailing slash.
	 * @param string $template_name Template name.
	 */
	$default_path = apply_filters( 'blraq_template_default_path', BLRAQ_PATH . 'templates/', $template_name );
	wc_get_template( $template_name, $args, 'brainlessitc-request-product-quote-for-woocommerce/', $default_path );
}

/**
 * Get a template as a string.
 *
 * @param string $template_name Template name.
 * @param array  $args          Arguments.
 * @return string
 */
function blraq_get_template_html( $template_name, array $args = array() ) {
	ob_start();
	blraq_get_template( $template_name, $args );
	return (string) ob_get_clean();
}

/**
 * Format item attributes for display ("Color: Blue, Size: L").
 *
 * @param array $item Quote/basket item (product_id, variation_id, variation).
 * @param bool  $flat Plain text.
 * @return string
 */
function blraq_format_item_variation( array $item, $flat = false ) {
	$variation = isset( $item['variation'] ) && is_array( $item['variation'] ) ? $item['variation'] : array();
	if ( empty( $variation ) ) {
		return '';
	}
	$product = ! empty( $item['product_id'] ) ? wc_get_product( $item['product_id'] ) : null;
	$parts   = array();
	foreach ( $variation as $name => $value ) {
		$raw = 0 === strpos( $name, 'attribute_' ) ? substr( $name, 10 ) : $name;
		if ( taxonomy_exists( $raw ) ) {
			$term  = get_term_by( 'slug', $value, $raw );
			$value = $term && ! is_wp_error( $term ) ? $term->name : $value;
			$label = wc_attribute_label( $raw );
		} else {
			$label = wc_attribute_label( $raw, $product ? $product : '' );
		}
		if ( '' === (string) $value ) {
			continue;
		}
		$parts[] = $flat ? $label . ': ' . $value : '<span class="blraq-attr"><span class="blraq-attr__name">' . esc_html( $label ) . ':</span> ' . esc_html( $value ) . '</span>';
	}
	return implode( ', ', $parts );
}

/**
 * Format a price in the given currency.
 *
 * @param float|null $amount   Amount.
 * @param string     $currency Currency.
 * @return string HTML.
 */
function blraq_price( $amount, $currency = '' ) {
	if ( null === $amount ) {
		return '&ndash;';
	}
	return wc_price( $amount, $currency ? array( 'currency' => $currency ) : array() );
}

/**
 * Client IP address (respects common proxy headers only when the site opts in via filter).
 *
 * @return string
 */
function blraq_get_ip() {
	$ip = class_exists( 'WC_Geolocation' ) ? WC_Geolocation::get_ip_address() : ( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
	return (string) apply_filters( 'blraq_client_ip', $ip );
}
