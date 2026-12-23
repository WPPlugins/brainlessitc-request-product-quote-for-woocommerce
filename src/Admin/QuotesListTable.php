<?php
/**
 * Quotes list table.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Admin;

use BrainlessITC\RequestAQuote\Quote\Quote;
use BrainlessITC\RequestAQuote\Quote\QuoteRepository;
use BrainlessITC\RequestAQuote\Quote\Statuses;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * WP_List_Table implementation for quotes.
 */
class QuotesListTable extends \WP_List_Table {

	/**
	 * Repository.
	 *
	 * @var QuoteRepository
	 */
	private $quotes;

	/**
	 * Constructor.
	 *
	 * @param QuoteRepository $quotes Quotes.
	 */
	public function __construct( QuoteRepository $quotes ) {
		$this->quotes = $quotes;
		parent::__construct(
			array(
				'singular' => 'quote',
				'plural'   => 'quotes',
				'ajax'     => false,
				'screen'   => 'toplevel_page_' . Admin::MENU_SLUG,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		$columns = array(
			'cb'       => '<input type="checkbox" />',
			'quote'    => __( 'Quote', 'brainlessitc-request-product-quote-for-woocommerce' ),
			'email'    => __( 'Email', 'brainlessitc-request-product-quote-for-woocommerce' ),
			'items'    => __( 'Products', 'brainlessitc-request-product-quote-for-woocommerce' ),
			'total'    => __( 'Est. total', 'brainlessitc-request-product-quote-for-woocommerce' ),
			'status'   => __( 'Status', 'brainlessitc-request-product-quote-for-woocommerce' ),
			'date'     => __( 'Date', 'brainlessitc-request-product-quote-for-woocommerce' ),
		);
		/**
		 * Filter list table columns.
		 *
		 * @param array $columns Columns.
		 */
		return apply_filters( 'blraq_list_table_columns', $columns );
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'quote'  => array( 'id', true ),
			'email'  => array( 'customer_email', false ),
			'total'  => array( 'total', false ),
			'status' => array( 'status', false ),
			'date'   => array( 'date_created_gmt', true ),
		);
	}

	/**
	 * Primary column.
	 *
	 * @return string
	 */
	protected function get_default_primary_column_name() {
		return 'quote';
	}

	/**
	 * Status views.
	 *
	 * @return array
	 */
	protected function get_views() {
		$counts  = $this->quotes->count_by_status();
		$current = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$base    = admin_url( 'admin.php?page=' . Admin::MENU_SLUG );
		$views   = array();

		$views['all'] = sprintf(
			'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
			esc_url( $base ),
			'' === $current ? ' class="current" aria-current="page"' : '',
			esc_html__( 'All', 'brainlessitc-request-product-quote-for-woocommerce' ),
			esc_html( number_format_i18n( array_sum( $counts ) ) )
		);

		$labels = Statuses::labels();
		foreach ( $counts as $status => $count ) {
			if ( ! isset( $labels[ $status ] ) ) {
				$labels[ $status ] = Statuses::label( $status );
			}
		}
		foreach ( $labels as $status => $label ) {
			if ( empty( $counts[ $status ] ) ) {
				continue;
			}
			$views[ $status ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url( add_query_arg( 'status', $status, $base ) ),
				$current === $status ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $counts[ $status ] ) )
			);
		}
		return $views;
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		$actions = array();
		foreach ( Statuses::labels() as $status => $label ) {
			/* translators: %s: status label. */
			$actions[ 'mark_' . $status ] = sprintf( __( 'Change status to %s', 'brainlessitc-request-product-quote-for-woocommerce' ), $label );
		}
		$actions['delete'] = __( 'Delete permanently', 'brainlessitc-request-product-quote-for-woocommerce' );
		return $actions;
	}

	/**
	 * Handle bulk actions (called on load-{page}).
	 */
	public function process_bulk_action() {
		$action = $this->current_action();
		if ( ! $action || empty( $_REQUEST['quote_ids'] ) ) {
			return;
		}
		check_admin_referer( 'bulk-quotes' );
		if ( ! current_user_can( Admin::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to manage quotes.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
		}

		$ids = array_filter( array_map( 'absint', (array) wp_unslash( $_REQUEST['quote_ids'] ) ) );
		foreach ( $ids as $id ) {
			if ( 'delete' === $action ) {
				$this->quotes->delete( $id );
				continue;
			}
			if ( 0 === strpos( $action, 'mark_' ) ) {
				$status = substr( $action, 5 );
				$quote  = $this->quotes->find( $id );
				if ( $quote && Statuses::exists( $status ) ) {
					$this->quotes->update_status( $quote, $status );
				}
			}
		}

		wp_safe_redirect(
			add_query_arg(
				'blraq_msg',
				'delete' === $action ? 'deleted' : 'bulk',
				remove_query_arg( array( 'action', 'action2', 'quote_ids', '_wpnonce', '_wp_http_referer', 'blraq_msg' ), wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . Admin::MENU_SLUG ) )
			)
		);
		exit;
	}

	/**
	 * Load items.
	 */
	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$per_page = $this->get_items_per_page( 'blraq_quotes_per_page', 20 );
		$result   = $this->quotes->query(
			array(
				'status'   => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
				'search'   => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
				'orderby'  => isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'id',
				'order'    => isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc',
				'per_page' => $per_page,
				'page'     => $this->get_pagenum(),
			)
		);
		// phpcs:enable

		$this->items = $result['items'];
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $result['total'] / $per_page ),
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'quote' );
	}

	/**
	 * Empty state.
	 */
	public function no_items() {
		esc_html_e( 'No quote requests found.', 'brainlessitc-request-product-quote-for-woocommerce' );
	}

	/**
	 * Checkbox column.
	 *
	 * @param Quote $quote Quote.
	 * @return string
	 */
	protected function column_cb( $quote ) {
		return sprintf(
			'<label class="screen-reader-text" for="cb-select-%1$d">%2$s</label><input id="cb-select-%1$d" type="checkbox" name="quote_ids[]" value="%1$d" />',
			$quote->get_id(),
			/* translators: %s: quote number. */
			esc_html( sprintf( __( 'Select quote #%s', 'brainlessitc-request-product-quote-for-woocommerce' ), $quote->get_number() ) )
		);
	}

	/**
	 * Quote column.
	 *
	 * @param Quote $quote Quote.
	 * @return string
	 */
	protected function column_quote( $quote ) {
		$title = sprintf(
			'<a class="row-title" href="%s"><strong>#%s %s</strong></a>',
			esc_url( $quote->get_admin_url() ),
			esc_html( $quote->get_number() ),
			esc_html( $quote->get_customer_name() )
		);
		$company = $quote->get_field( 'company' );
		if ( $company ) {
			$title .= '<br /><span class="description">' . esc_html( $company ) . '</span>';
		}
		$actions = array(
			'view'   => '<a href="' . esc_url( $quote->get_admin_url() ) . '">' . esc_html__( 'View', 'brainlessitc-request-product-quote-for-woocommerce' ) . '</a>',
			'delete' => '<a class="blraq-confirm-delete submitdelete" href="' . esc_url( QuoteScreen::delete_url( $quote->get_id() ) ) . '">' . esc_html__( 'Delete permanently', 'brainlessitc-request-product-quote-for-woocommerce' ) . '</a>',
		);
		/**
		 * Filter row actions.
		 *
		 * @param array $actions Actions.
		 * @param Quote $quote   Quote.
		 */
		$actions = apply_filters( 'blraq_list_table_row_actions', $actions, $quote );
		return $title . $this->row_actions( $actions );
	}

	/**
	 * Email column.
	 *
	 * @param Quote $quote Quote.
	 * @return string
	 */
	protected function column_email( $quote ) {
		$email = $quote->get_customer_email();
		return $email ? '<a href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>' : '&ndash;';
	}

	/**
	 * Items column.
	 *
	 * @param Quote $quote Quote.
	 * @return string
	 */
	protected function column_items( $quote ) {
		$names = array();
		foreach ( array_slice( $quote->get_items(), 0, 3 ) as $item ) {
			$names[] = esc_html( $item['name'] ) . ' &times; ' . esc_html( wc_stock_amount( $item['quantity'] ) );
		}
		$more = $quote->get_item_count() - count( $names );
		$html = implode( '<br />', $names );
		if ( $more > 0 ) {
			/* translators: %d: number of more products. */
			$html .= '<br /><span class="description">' . esc_html( sprintf( _n( '+ %d more', '+ %d more', $more, 'brainlessitc-request-product-quote-for-woocommerce' ), $more ) ) . '</span>';
		}
		return $html;
	}

	/**
	 * Total column.
	 *
	 * @param Quote $quote Quote.
	 * @return string
	 */
	protected function column_total( $quote ) {
		return wp_kses_post( blraq_price( $quote->get_total(), $quote->get_currency() ) );
	}

	/**
	 * Status column.
	 *
	 * @param Quote $quote Quote.
	 * @return string
	 */
	protected function column_status( $quote ) {
		return QuoteScreen::status_badge( $quote->get_status() );
	}

	/**
	 * Date column.
	 *
	 * @param Quote $quote Quote.
	 * @return string
	 */
	protected function column_date( $quote ) {
		$date = $quote->get_date_created();
		if ( ! $date ) {
			return '&ndash;';
		}
		$ts = $date->getTimestamp();
		if ( $ts > time() - DAY_IN_SECONDS && $ts <= time() ) {
			/* translators: %s: human time diff. */
			$show = sprintf( __( '%s ago', 'brainlessitc-request-product-quote-for-woocommerce' ), human_time_diff( $ts ) );
		} else {
			$show = $date->date_i18n( get_option( 'date_format' ) );
		}
		return '<time datetime="' . esc_attr( $date->date( 'c' ) ) . '" title="' . esc_attr( $date->date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) . '">' . esc_html( $show ) . '</time>';
	}

	/**
	 * Fallback column (for add-on columns).
	 *
	 * @param Quote  $quote       Quote.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $quote, $column_name ) {
		/**
		 * Render a custom column.
		 *
		 * @param string $html        HTML.
		 * @param Quote  $quote       Quote.
		 */
		return (string) apply_filters( 'blraq_list_table_column_' . $column_name, '', $quote );
	}
}
