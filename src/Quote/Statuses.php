<?php
/**
 * Quote status registry.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Quote;

defined( 'ABSPATH' ) || exit;

/**
 * Filterable list of quote statuses. Unknown statuses (for example ones
 * registered by the Pro add-on while it is inactive) still get a readable label.
 */
final class Statuses {

	/**
	 * All statuses: slug => [label, color].
	 *
	 * @return array
	 */
	public static function all() {
		$statuses = array(
			'new'        => array(
				'label' => _x( 'New', 'Quote status', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'color' => 'blue',
			),
			'processing' => array(
				'label' => _x( 'In review', 'Quote status', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'color' => 'orange',
			),
			'replied'    => array(
				'label' => _x( 'Replied', 'Quote status', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'color' => 'purple',
			),
			'accepted'   => array(
				'label' => _x( 'Accepted', 'Quote status', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'color' => 'green',
			),
			'rejected'   => array(
				'label' => _x( 'Rejected', 'Quote status', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'color' => 'red',
			),
			'closed'     => array(
				'label' => _x( 'Closed', 'Quote status', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'color' => 'gray',
			),
		);

		/**
		 * Filter quote statuses.
		 *
		 * @param array $statuses slug => [ 'label' => string, 'color' => string ].
		 */
		return apply_filters( 'blraq_quote_statuses', $statuses );
	}

	/**
	 * Slug => label map.
	 *
	 * @return array
	 */
	public static function labels() {
		return wp_list_pluck( self::all(), 'label' );
	}

	/**
	 * Whether a status is registered.
	 *
	 * @param string $status Status.
	 * @return bool
	 */
	public static function exists( $status ) {
		return array_key_exists( $status, self::all() );
	}

	/**
	 * Human label for any status (falls back to a prettified slug).
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function label( $status ) {
		$all = self::all();
		if ( isset( $all[ $status ]['label'] ) ) {
			return $all[ $status ]['label'];
		}
		return ucwords( str_replace( array( '-', '_' ), ' ', (string) $status ) );
	}

	/**
	 * Color key for badges.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function color( $status ) {
		$all = self::all();
		return isset( $all[ $status ]['color'] ) ? sanitize_html_class( $all[ $status ]['color'] ) : 'gray';
	}
}
