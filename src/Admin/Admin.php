<?php
/**
 * Admin bootstrap: menu, assets, notices.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Admin;

use BrainlessITC\RequestAQuote\Quote\QuoteRepository;
use BrainlessITC\RequestAQuote\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Admin menu and shared admin behaviour.
 */
class Admin {

	const MENU_SLUG     = 'blraq-quotes';
	const SETTINGS_SLUG = 'blraq-settings';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Quotes.
	 *
	 * @var QuoteRepository
	 */
	private $quotes;

	/**
	 * Quote screen.
	 *
	 * @var QuoteScreen
	 */
	private $quote_screen;

	/**
	 * Settings page.
	 *
	 * @var SettingsPage
	 */
	private $settings_page;

	/**
	 * List table page hook.
	 *
	 * @var string
	 */
	private $list_hook = '';

	/**
	 * Page hooks that belong to the plugin.
	 *
	 * @var string[]
	 */
	private static $hooks = array();

	/**
	 * Constructor.
	 *
	 * @param Settings        $settings Settings.
	 * @param QuoteRepository $quotes   Quotes.
	 */
	public function __construct( Settings $settings, QuoteRepository $quotes ) {
		$this->settings      = $settings;
		$this->quotes        = $quotes;
		$this->quote_screen  = new QuoteScreen( $quotes );
		$this->settings_page = new SettingsPage( $settings );
	}

	/**
	 * Required capability.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filter the capability needed to manage quotes and settings.
		 *
		 * @param string $cap Capability.
		 */
		return (string) apply_filters( 'blraq_manage_capability', 'manage_woocommerce' );
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'plugin_action_links_' . BLRAQ_BASENAME, array( $this, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'row_meta' ), 10, 2 );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_filter( 'set-screen-option', array( $this, 'set_screen_option' ), 10, 3 );
		add_filter( 'woocommerce_screen_ids', array( $this, 'wc_screen_ids' ) );

		$this->quote_screen->hooks();
		$this->settings_page->hooks();
	}

	/**
	 * Register menus.
	 */
	public function menu() {
		$counts = $this->quotes->count_by_status();
		$new    = isset( $counts['new'] ) ? (int) $counts['new'] : 0;
		$bubble = $new ? ' <span class="awaiting-mod count-' . $new . '"><span class="pending-count">' . number_format_i18n( $new ) . '</span></span>' : '';

		add_menu_page(
			__( 'Quote Requests', 'brainlessitc-request-product-quote-for-woocommerce' ),
			__( 'Quotes', 'brainlessitc-request-product-quote-for-woocommerce' ),
			self::capability(),
			self::MENU_SLUG,
			array( $this, 'render_quotes_page' ),
			'dashicons-clipboard',
			'55.7'
		);

		$this->list_hook = (string) add_submenu_page(
			self::MENU_SLUG,
			__( 'Quote Requests', 'brainlessitc-request-product-quote-for-woocommerce' ),
			__( 'All Quotes', 'brainlessitc-request-product-quote-for-woocommerce' ),
			self::capability(),
			self::MENU_SLUG,
			array( $this, 'render_quotes_page' )
		);
		add_action( 'load-' . $this->list_hook, array( $this, 'load_quotes_page' ) );

		/**
		 * Fires between the quotes list and settings submenus (add-ons register pages here).
		 *
		 * @param string $parent Parent slug.
		 */
		do_action( 'blraq_admin_menu', self::MENU_SLUG );

		self::$hooks[] = $this->list_hook;
		self::$hooks[] = (string) add_submenu_page(
			self::MENU_SLUG,
			__( 'Quote Settings', 'brainlessitc-request-product-quote-for-woocommerce' ),
			__( 'Settings', 'brainlessitc-request-product-quote-for-woocommerce' ),
			self::capability(),
			self::SETTINGS_SLUG,
			array( $this->settings_page, 'render' )
		);

		// Count bubble is added after registration so it never leaks into page hook names.
		if ( $bubble ) {
			global $menu;
			foreach ( (array) $menu as $index => $item ) {
				if ( isset( $item[2] ) && self::MENU_SLUG === $item[2] ) {
					$menu[ $index ][0] .= $bubble; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
					break;
				}
			}
		}
	}

	/**
	 * Register an admin page hook as a plugin screen (used by add-ons).
	 *
	 * @param string $hook Page hook suffix.
	 */
	public static function register_screen( $hook ) {
		self::$hooks[] = (string) $hook;
	}

	/**
	 * Screen options + bulk actions before output.
	 */
	public function load_quotes_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['quote'] ) ) {
			$this->quote_screen->load();
			return;
		}
		add_screen_option(
			'per_page',
			array(
				'default' => 20,
				'option'  => 'blraq_quotes_per_page',
			)
		);
		$table = new QuotesListTable( $this->quotes );
		$table->process_bulk_action();
	}

	/**
	 * Save the per-page screen option.
	 *
	 * @param mixed  $status Status.
	 * @param string $option Option.
	 * @param mixed  $value  Value.
	 * @return mixed
	 */
	public function set_screen_option( $status, $option, $value ) {
		return 'blraq_quotes_per_page' === $option ? min( 200, max( 1, absint( $value ) ) ) : $status;
	}

	/**
	 * Quotes list or single quote.
	 */
	public function render_quotes_page() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to manage quotes.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['quote'] ) ) {
			$this->quote_screen->render( absint( $_GET['quote'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$table = new QuotesListTable( $this->quotes );
		$table->prepare_items();
		?>
		<div class="wrap blraq-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Quote Requests', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></h1>
			<?php
			/**
			 * Fires next to the page title (add-ons add "Add new" here).
			 */
			do_action( 'blraq_admin_list_title_actions' );
			?>
			<hr class="wp-header-end" />
			<?php $table->views(); ?>
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>" />
				<?php
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( ! empty( $_GET['status'] ) ) {
					echo '<input type="hidden" name="status" value="' . esc_attr( sanitize_key( wp_unslash( $_GET['status'] ) ) ) . '" />'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				}
				$table->search_box( __( 'Search quotes', 'brainlessitc-request-product-quote-for-woocommerce' ), 'blraq-search' );
				$table->display();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Whether the current screen belongs to the plugin.
	 *
	 * @return bool
	 */
	public static function is_plugin_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && ( in_array( $screen->id, self::$hooks, true ) || false !== strpos( (string) $screen->id, 'blraq' ) );
	}

	/**
	 * Let WooCommerce load its admin styles/scripts (select2, tips) on our screens.
	 *
	 * @param string[] $ids Screen IDs.
	 * @return string[]
	 */
	public function wc_screen_ids( $ids ) {
		return array_merge( (array) $ids, array_filter( self::$hooks ) );
	}

	/**
	 * Admin assets.
	 */
	public function assets() {
		if ( ! self::is_plugin_screen() ) {
			return;
		}
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'blraq-admin', BLRAQ_URL . 'assets/css/admin.css', array(), \BrainlessITC\RequestAQuote\Frontend\Assets::version( 'assets/css/admin.css' ) );

		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_script( 'blraq-admin', BLRAQ_URL . 'assets/js/admin.js', array( 'jquery', 'wp-color-picker', 'jquery-ui-sortable' ), \BrainlessITC\RequestAQuote\Frontend\Assets::version( 'assets/js/admin.js' ), true );
		wp_localize_script(
			'blraq-admin',
			'blraqAdmin',
			array(
				'confirmDelete'     => __( 'Delete this quote permanently? This cannot be undone.', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'confirmDeleteNote' => __( 'Delete this note?', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'confirmBulkDelete' => __( 'Delete the selected quotes permanently? This cannot be undone.', 'brainlessitc-request-product-quote-for-woocommerce' ),
			)
		);
	}

	/**
	 * Plugin list action links.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		$settings = '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SETTINGS_SLUG ) ) . '">' . esc_html__( 'Settings', 'brainlessitc-request-product-quote-for-woocommerce' ) . '</a>';
		array_unshift( $links, $settings );
		if ( ! defined( 'BLRAQ_PRO_VERSION' ) ) {
			$links['blraq-pro'] = '<a href="' . esc_url( self::upgrade_url() ) . '">' . esc_html__( 'Get Pro', 'brainlessitc-request-product-quote-for-woocommerce' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Plugin row meta.
	 *
	 * @param string[] $meta Meta.
	 * @param string   $file File.
	 * @return string[]
	 */
	public function row_meta( $meta, $file ) {
		if ( BLRAQ_BASENAME === $file ) {
			$meta[] = '<a href="https://brainlessitc.github.io/wpplugins/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Docs', 'brainlessitc-request-product-quote-for-woocommerce' ) . '</a>';
			$meta[] = '<a href="https://wordpress.org/support/plugin/brainlessitc-request-product-quote-for-woocommerce/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Support', 'brainlessitc-request-product-quote-for-woocommerce' ) . '</a>';
		}
		return $meta;
	}

	/**
	 * Where to buy Pro.
	 *
	 * @return string
	 */
	public static function upgrade_url() {
		$url = 'https://brainlessitc.github.io/wpplugins/#pro';
		if ( function_exists( 'blraq_fs' ) && blraq_fs() ) {
			$url = admin_url( 'admin.php?page=' . self::MENU_SLUG . '-addons' );
		}
		/**
		 * Filter the Pro upgrade URL.
		 *
		 * @param string $url URL.
		 */
		return (string) apply_filters( 'blraq_upgrade_url', $url );
	}

	/**
	 * Admin notices (result messages + setup hints).
	 */
	public function notices() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( self::is_plugin_screen() && isset( $_GET['blraq_msg'] ) ) {
			$messages = array(
				'saved'        => __( 'Quote updated.', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'reply_sent'   => __( 'Reply sent to the customer.', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'reply_failed' => __( 'The reply was saved as a note, but the email could not be sent. Check that the "Quote reply" email is enabled in WooCommerce > Settings > Emails.', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'deleted'      => __( 'Quote deleted.', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'bulk'         => __( 'Quotes updated.', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'settings'     => __( 'Settings saved.', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'note_deleted' => __( 'Note deleted.', 'brainlessitc-request-product-quote-for-woocommerce' ),
			);
			/**
			 * Filter admin result messages (key => text). Keys ending in "_failed" render as warnings.
			 *
			 * @param array $messages Messages.
			 */
			$messages = (array) apply_filters( 'blraq_admin_messages', $messages );
			$key      = sanitize_key( wp_unslash( $_GET['blraq_msg'] ) );
			if ( isset( $messages[ $key ] ) ) {
				$type = '_failed' === substr( $key, -7 ) ? 'warning' : 'success';
				echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $messages[ $key ] ) . '</p></div>';
			}
		}
		// phpcs:enable

		// Quote page missing.
		if ( self::is_plugin_screen() ) {
			$page_id = (int) $this->settings->get( 'quote_page_id' );
			if ( ! $page_id || 'publish' !== get_post_status( $page_id ) ) {
				echo '<div class="notice notice-warning"><p>';
				printf(
					/* translators: %s: settings link. */
					esc_html__( 'Customers need a published quote page. Please select one in %s.', 'brainlessitc-request-product-quote-for-woocommerce' ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SETTINGS_SLUG ) ) . '">' . esc_html__( 'Quote settings', 'brainlessitc-request-product-quote-for-woocommerce' ) . '</a>'
				);
				echo '</p></div>';
			}
		}
	}
}
