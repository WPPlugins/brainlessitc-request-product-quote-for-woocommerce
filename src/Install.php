<?php
/**
 * Installation, database schema and upgrades.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote;

defined( 'ABSPATH' ) || exit;

/**
 * Installer.
 *
 * Data ownership contract (keeps data intact across Free <-> Pro):
 * - The free plugin owns every table and the `blraq_settings` option.
 * - Add-ons store extra data in quote meta / item meta JSON / their own options.
 * - Nothing is ever deleted on deactivation; uninstall only removes data when
 *   the "Remove data on uninstall" setting is enabled.
 */
final class Install {

	const DB_VERSION_OPTION = 'blraq_db_version';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 5 );
		add_action( 'wp_initialize_site', array( __CLASS__, 'on_new_site' ), 20 );
		add_filter( 'wpmu_drop_tables', array( __CLASS__, 'drop_tables_on_site_delete' ) );
	}

	/**
	 * Activation hook.
	 *
	 * @param bool $network_wide Network activation.
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( $site_id );
				self::install();
				restore_current_blog();
			}
			return;
		}
		self::install();
	}

	/**
	 * Install for a newly created site when network active.
	 *
	 * @param \WP_Site $site Site.
	 */
	public static function on_new_site( $site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( is_plugin_active_for_network( BLRAQ_BASENAME ) ) {
			switch_to_blog( $site->blog_id );
			self::install();
			restore_current_blog();
		}
	}

	/**
	 * Run schema upgrades when the stored DB version is behind.
	 */
	public static function maybe_upgrade() {
		if ( version_compare( (string) get_option( self::DB_VERSION_OPTION, '0' ), BLRAQ_DB_VERSION, '<' ) ) {
			self::install();
		}
	}

	/**
	 * Create/upgrade tables, default options and the quote page.
	 */
	public static function install() {
		if ( 'yes' === get_transient( 'blraq_installing' ) ) {
			return;
		}
		set_transient( 'blraq_installing', 'yes', MINUTE_IN_SECONDS * 5 );

		self::create_tables();

		if ( false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, array(), '', true );
		}

		self::maybe_create_quote_page();

		update_option( self::DB_VERSION_OPTION, BLRAQ_DB_VERSION, true );
		if ( ! get_option( 'blraq_installed_at' ) ) {
			update_option( 'blraq_installed_at', time(), false );
		}

		delete_transient( 'blraq_installing' );

		/**
		 * Fires after install / upgrade routines ran.
		 */
		do_action( 'blraq_installed' );
	}

	/**
	 * Table names.
	 *
	 * @return string[]
	 */
	public static function tables() {
		global $wpdb;
		return array(
			$wpdb->prefix . 'blraq_quotes',
			$wpdb->prefix . 'blraq_quote_items',
			$wpdb->prefix . 'blraq_quote_notes',
			$wpdb->prefix . 'blraq_quotemeta',
		);
	}

	/**
	 * Create DB tables via dbDelta (safe to re-run).
	 */
	private static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix;

		$sql = "CREATE TABLE {$p}blraq_quotes (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  quote_key varchar(64) NOT NULL,
  status varchar(40) NOT NULL DEFAULT 'new',
  customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
  customer_name varchar(255) NOT NULL DEFAULT '',
  customer_email varchar(200) NOT NULL DEFAULT '',
  currency varchar(10) NOT NULL DEFAULT '',
  total decimal(26,8) NULL DEFAULT NULL,
  form_data longtext NULL,
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  customer_ip varchar(100) NOT NULL DEFAULT '',
  source varchar(40) NOT NULL DEFAULT 'frontend',
  date_created_gmt datetime NOT NULL,
  date_modified_gmt datetime NOT NULL,
  date_expires_gmt datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY quote_key (quote_key),
  KEY status (status),
  KEY customer_id (customer_id),
  KEY customer_email (customer_email(191)),
  KEY date_created_gmt (date_created_gmt)
) $collate;
CREATE TABLE {$p}blraq_quote_items (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  quote_id bigint(20) unsigned NOT NULL,
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name text NOT NULL,
  sku varchar(100) NOT NULL DEFAULT '',
  quantity decimal(18,4) NOT NULL DEFAULT 1,
  price decimal(26,8) NULL DEFAULT NULL,
  variation longtext NULL,
  meta longtext NULL,
  position int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY quote_id (quote_id),
  KEY product_id (product_id)
) $collate;
CREATE TABLE {$p}blraq_quote_notes (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  quote_id bigint(20) unsigned NOT NULL,
  content longtext NOT NULL,
  type varchar(20) NOT NULL DEFAULT 'private',
  author_id bigint(20) unsigned NOT NULL DEFAULT 0,
  author_name varchar(255) NOT NULL DEFAULT '',
  date_created_gmt datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY quote_id (quote_id)
) $collate;
CREATE TABLE {$p}blraq_quotemeta (
  meta_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  blraq_quote_id bigint(20) unsigned NOT NULL DEFAULT 0,
  meta_key varchar(255) NULL DEFAULT NULL,
  meta_value longtext NULL,
  PRIMARY KEY  (meta_id),
  KEY blraq_quote_id (blraq_quote_id),
  KEY meta_key (meta_key(191))
) $collate;";

		dbDelta( $sql );
	}

	/**
	 * Create the "View Quote" page once (never recreated if the admin deletes it).
	 */
	private static function maybe_create_quote_page() {
		if ( get_option( 'blraq_page_created' ) ) {
			return;
		}
		$settings = (array) get_option( Settings::OPTION, array() );
		if ( ! empty( $settings['quote_page_id'] ) && get_post( (int) $settings['quote_page_id'] ) ) {
			update_option( 'blraq_page_created', 1, false );
			return;
		}

		$page_id = wp_insert_post(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'post_title'     => _x( 'View Quote', 'Page title', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'post_name'      => _x( 'view-quote', 'Page slug', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'post_content'   => '<!-- wp:brainlessitc-request-product-quote-for-woocommerce/quote {"align":"wide"} /-->',
				'comment_status' => 'closed',
			),
			true
		);

		if ( ! is_wp_error( $page_id ) ) {
			$settings['quote_page_id'] = (int) $page_id;
			update_option( Settings::OPTION, $settings, true );
			update_option( 'blraq_page_created', 1, false );
		}
	}

	/**
	 * Drop our tables when a multisite sub-site is deleted.
	 *
	 * @param string[] $tables Tables.
	 * @return string[]
	 */
	public static function drop_tables_on_site_delete( $tables ) {
		return array_merge( $tables, self::tables() );
	}
}
