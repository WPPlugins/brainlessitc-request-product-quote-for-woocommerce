<?php
/**
 * PSR-4 style autoloader.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote;

defined( 'ABSPATH' ) || exit;

/**
 * Minimal PSR-4 autoloader so the plugin has no runtime dependency on Composer.
 * Also used by the Pro add-on for its own namespace.
 */
final class Autoloader {

	/**
	 * Register a namespace prefix => base directory mapping.
	 *
	 * @param string $prefix   Namespace prefix, with trailing backslash.
	 * @param string $base_dir Base directory, with trailing slash.
	 */
	public static function register( $prefix, $base_dir ) {
		spl_autoload_register(
			static function ( $class ) use ( $prefix, $base_dir ) {
				$len = strlen( $prefix );
				if ( 0 !== strncmp( $prefix, $class, $len ) ) {
					return;
				}
				$file = $base_dir . str_replace( '\\', '/', substr( $class, $len ) ) . '.php';
				if ( is_readable( $file ) ) {
					require $file;
				}
			}
		);
	}
}
