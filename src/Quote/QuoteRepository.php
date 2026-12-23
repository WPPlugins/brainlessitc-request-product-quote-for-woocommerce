<?php
/**
 * Quote data store.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Quote;

defined( 'ABSPATH' ) || exit;

/**
 * CRUD for quotes, items and notes (custom tables).
 */
class QuoteRepository {

	const CACHE_GROUP = 'blraq_quotes';

	/**
	 * Constructor: registers the meta table with $wpdb so the metadata API works.
	 */
	public function __construct() {
		global $wpdb;
		$wpdb->blraq_quotemeta = $wpdb->prefix . 'blraq_quotemeta';
		if ( ! in_array( 'blraq_quotemeta', $wpdb->tables, true ) ) {
			$wpdb->tables[] = 'blraq_quotemeta';
		}
	}

	/**
	 * Quotes table.
	 *
	 * @return string
	 */
	public function table() {
		global $wpdb;
		return $wpdb->prefix . 'blraq_quotes';
	}

	/**
	 * Items table.
	 *
	 * @return string
	 */
	public function items_table() {
		global $wpdb;
		return $wpdb->prefix . 'blraq_quote_items';
	}

	/**
	 * Notes table.
	 *
	 * @return string
	 */
	public function notes_table() {
		global $wpdb;
		return $wpdb->prefix . 'blraq_quote_notes';
	}

	/**
	 * Find a quote by ID.
	 *
	 * @param int $id ID.
	 * @return Quote|null
	 */
	public function find( $id ) {
		global $wpdb;
		$id = absint( $id );
		if ( ! $id ) {
			return null;
		}
		$row = wp_cache_get( $id, self::CACHE_GROUP );
		if ( false === $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table(), $id ), ARRAY_A );
			if ( ! $row ) {
				return null;
			}
			wp_cache_set( $id, $row, self::CACHE_GROUP );
		}
		return $this->make( $row );
	}

	/**
	 * Find a quote by its secret key.
	 *
	 * @param string $key Key.
	 * @return Quote|null
	 */
	public function find_by_key( $key ) {
		global $wpdb;
		$key = preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $key );
		if ( '' === $key ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE quote_key = %s', $this->table(), $key ), ARRAY_A );
		return $row ? $this->make( $row ) : null;
	}

	/**
	 * Instantiate the quote class (filterable so add-ons can extend Quote).
	 *
	 * @param array $row Row.
	 * @return Quote
	 */
	protected function make( array $row ) {
		/**
		 * Filter the class used for quote objects. Must extend Quote.
		 *
		 * @param string $class Class name.
		 */
		$class = apply_filters( 'blraq_quote_class', Quote::class );
		if ( ! is_a( $class, Quote::class, true ) ) {
			$class = Quote::class;
		}
		return new $class( $row );
	}

	/**
	 * Insert or update a quote (and its items when changed).
	 *
	 * @param Quote $quote Quote.
	 * @return int|\WP_Error Quote ID.
	 */
	public function save( Quote $quote ) {
		global $wpdb;

		$is_new = ! $quote->get_id();
		$now    = gmdate( 'Y-m-d H:i:s' );

		if ( $is_new ) {
			if ( '' === $quote->get_key() ) {
				$quote->set_key( self::generate_key() );
			}
			$data = $quote->get_data();
			if ( empty( $data['date_created_gmt'] ) ) {
				$quote->set_date( 'date_created_gmt', $now );
			}
			if ( ! Statuses::exists( $quote->get_status() ) ) {
				$quote->set_status( 'new' );
			}
		}

		if ( $quote->items_dirty() ) {
			$quote->set_total( $quote->calculate_total() );
		}

		$quote->set_date( 'date_modified_gmt', $now );

		/**
		 * Fires before a quote is written.
		 *
		 * @param Quote $quote  Quote.
		 * @param bool  $is_new New quote.
		 */
		do_action( 'blraq_before_save_quote', $quote, $is_new );

		$data = $quote->get_data();
		$row  = array(
			'quote_key'         => $data['quote_key'],
			'status'            => $data['status'],
			'customer_id'       => (int) $data['customer_id'],
			'customer_name'     => (string) $data['customer_name'],
			'customer_email'    => (string) $data['customer_email'],
			'currency'          => $data['currency'] ? $data['currency'] : get_woocommerce_currency(),
			'total'             => $data['total'],
			'form_data'         => wp_json_encode( (array) $data['form_data'] ),
			'order_id'          => (int) $data['order_id'],
			'customer_ip'       => (string) $data['customer_ip'],
			'source'            => (string) $data['source'],
			'date_created_gmt'  => $data['date_created_gmt'],
			'date_modified_gmt' => $data['date_modified_gmt'],
			'date_expires_gmt'  => $data['date_expires_gmt'],
		);
		$formats = array( '%s', '%s', '%d', '%s', '%s', '%s', '%f', '%s', '%d', '%s', '%s', '%s', '%s', '%s' );

		// wpdb cannot write NULL with a format; drop nullable columns that are null and set them explicitly.
		$nulls = array();
		foreach ( array( 'total', 'date_expires_gmt' ) as $nullable ) {
			if ( null === $row[ $nullable ] ) {
				$nulls[] = $nullable;
			}
		}
		foreach ( $nulls as $nullable ) {
			$index = array_search( $nullable, array_keys( $row ), true );
			unset( $row[ $nullable ] );
			array_splice( $formats, $index, 1 );
		}

		if ( $is_new ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$ok = $wpdb->insert( $this->table(), $row, $formats );
			if ( ! $ok ) {
				return new \WP_Error( 'blraq_db_error', __( 'Could not save the quote.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
			}
			$quote->set_id( (int) $wpdb->insert_id );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$ok = $wpdb->update( $this->table(), $row, array( 'id' => $quote->get_id() ), $formats, array( '%d' ) );
			if ( false === $ok ) {
				return new \WP_Error( 'blraq_db_error', __( 'Could not save the quote.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
			}
			foreach ( $nulls as $nullable ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET %i = NULL WHERE id = %d', $this->table(), $nullable, $quote->get_id() ) );
			}
		}

		if ( $quote->items_dirty() ) {
			$this->write_items( $quote );
		}

		wp_cache_delete( $quote->get_id(), self::CACHE_GROUP );
		wp_cache_delete( 'status_counts', self::CACHE_GROUP );

		$old_status = $quote->get_original_status();
		$new_status = $quote->get_status();
		$quote->status_saved();

		/**
		 * Fires after a quote has been saved.
		 *
		 * @param Quote $quote  Quote.
		 * @param bool  $is_new New quote.
		 */
		do_action( 'blraq_quote_saved', $quote, $is_new );

		if ( ! $is_new && null !== $old_status && $old_status !== $new_status ) {
			/**
			 * Fires when a quote status changes.
			 *
			 * @param Quote  $quote      Quote.
			 * @param string $old_status Old status.
			 * @param string $new_status New status.
			 */
			do_action( 'blraq_quote_status_changed', $quote, $old_status, $new_status );
			do_action( 'blraq_quote_status_' . $new_status, $quote, $old_status );
		}

		return $quote->get_id();
	}

	/**
	 * Replace the items of a quote with the in-memory items.
	 *
	 * @param Quote $quote Quote.
	 */
	protected function write_items( Quote $quote ) {
		global $wpdb;

		$items    = $quote->get_items();
		$keep_ids = array();
		$saved    = array();

		foreach ( $items as $item ) {
			$row = array(
				'quote_id'     => $quote->get_id(),
				'product_id'   => $item['product_id'],
				'variation_id' => $item['variation_id'],
				'name'         => $item['name'],
				'sku'          => $item['sku'],
				'quantity'     => $item['quantity'],
				'variation'    => wp_json_encode( $item['variation'] ),
				'meta'         => wp_json_encode( $item['meta'] ),
				'position'     => $item['position'],
			);
			$formats = array( '%d', '%d', '%d', '%s', '%s', '%f', '%s', '%s', '%d' );
			if ( null !== $item['price'] ) {
				$row['price'] = $item['price'];
				$formats[]    = '%f';
			}

			$existing = $item['id'] ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d AND quote_id = %d', $this->items_table(), $item['id'], $quote->get_id() ) ) : 0; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $existing ) {
				$wpdb->update( $this->items_table(), $row, array( 'id' => $existing ), $formats, array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				if ( null === $item['price'] ) {
					$wpdb->query( $wpdb->prepare( 'UPDATE %i SET price = NULL WHERE id = %d', $this->items_table(), $existing ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				}
				$item['id'] = $existing;
			} else {
				$wpdb->insert( $this->items_table(), $row, $formats ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$item['id'] = (int) $wpdb->insert_id;
			}
			$keep_ids[] = $item['id'];
			$saved[]    = $item;
		}

		if ( $keep_ids ) {
			$placeholders = implode( ',', array_fill( 0, count( $keep_ids ), '%d' ) );
			// $placeholders is a list of %d matching $keep_ids, so the replacement count is correct.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE quote_id = %d AND id NOT IN ($placeholders)", array_merge( array( $this->items_table(), $quote->get_id() ), $keep_ids ) ) );
		} else {
			$wpdb->delete( $this->items_table(), array( 'quote_id' => $quote->get_id() ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		wp_cache_delete( 'items_' . $quote->get_id(), self::CACHE_GROUP );
		$quote->items_saved( $saved );
	}

	/**
	 * Items of a quote.
	 *
	 * @param int $quote_id Quote ID.
	 * @return array[]
	 */
	public function get_items( $quote_id ) {
		global $wpdb;
		$rows = wp_cache_get( 'items_' . $quote_id, self::CACHE_GROUP );
		if ( false === $rows ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE quote_id = %d ORDER BY position ASC, id ASC', $this->items_table(), $quote_id ), ARRAY_A );
			wp_cache_set( 'items_' . $quote_id, $rows, self::CACHE_GROUP );
		}
		$items = array();
		foreach ( (array) $rows as $row ) {
			$items[] = Quote::normalize_item( $row, (int) $row['position'] );
		}
		return $items;
	}

	/**
	 * Delete a quote with its items, notes and meta.
	 *
	 * @param int $id Quote ID.
	 * @return bool
	 */
	public function delete( $id ) {
		global $wpdb;
		$id    = absint( $id );
		$quote = $this->find( $id );
		if ( ! $quote ) {
			return false;
		}

		/**
		 * Fires before a quote is deleted.
		 *
		 * @param Quote $quote Quote.
		 */
		do_action( 'blraq_before_delete_quote', $quote );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $this->items_table(), array( 'quote_id' => $id ), array( '%d' ) );
		$wpdb->delete( $this->notes_table(), array( 'quote_id' => $id ), array( '%d' ) );
		$wpdb->delete( $wpdb->blraq_quotemeta, array( 'blraq_quote_id' => $id ), array( '%d' ) );
		$deleted = (bool) $wpdb->delete( $this->table(), array( 'id' => $id ), array( '%d' ) );
		// phpcs:enable

		wp_cache_delete( $id, self::CACHE_GROUP );
		wp_cache_delete( 'items_' . $id, self::CACHE_GROUP );
		wp_cache_delete( 'status_counts', self::CACHE_GROUP );
		wp_cache_delete( $id, 'blraq_quote_meta' );

		/**
		 * Fires after a quote was deleted.
		 *
		 * @param int $id Quote ID.
		 */
		do_action( 'blraq_quote_deleted', $id );

		return $deleted;
	}

	/**
	 * Query quotes.
	 *
	 * @param array $args {
	 *     @type string|string[] $status      Status(es).
	 *     @type string          $search      Search in ID, name, email.
	 *     @type int             $customer_id Customer ID.
	 *     @type string          $email       Customer email.
	 *     @type array           $customer_or_email [ user ID, email ] — quotes of a user or of their email address.
	 *     @type string          $orderby     id|date_created_gmt|status|total|customer_name.
	 *     @type string          $order       ASC|DESC.
	 *     @type int             $per_page    Per page (-1 for all).
	 *     @type int             $page        Page.
	 * }
	 * @return array{items: Quote[], total: int}
	 */
	public function query( array $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'status'      => '',
				'search'      => '',
				'customer_id' => 0,
				'email'       => '',
				'orderby'     => 'id',
				'order'       => 'DESC',
				'per_page'    => 20,
				'page'        => 1,
			)
		);

		// Always at least one placeholder so every query goes through $wpdb->prepare().
		$where  = array( '1 = %d' );
		$params = array( 1 );

		if ( ! empty( $args['status'] ) ) {
			$statuses     = array_map( 'sanitize_key', (array) $args['status'] );
			$where[]      = 'status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
			$params       = array_merge( $params, $statuses );
		}
		if ( $args['customer_id'] ) {
			$where[]  = 'customer_id = %d';
			$params[] = absint( $args['customer_id'] );
		}
		if ( $args['email'] ) {
			$where[]  = 'customer_email = %s';
			$params[] = sanitize_email( $args['email'] );
		}
		if ( ! empty( $args['customer_or_email'] ) && is_array( $args['customer_or_email'] ) ) {
			list( $cid, $cemail ) = array_pad( array_values( $args['customer_or_email'] ), 2, '' );
			$where[]              = '(customer_id = %d OR customer_email = %s)';
			$params[]             = absint( $cid );
			$params[]             = sanitize_email( (string) $cemail );
		}
		if ( '' !== trim( (string) $args['search'] ) ) {
			$search = trim( (string) $args['search'] );
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$clause = '(customer_name LIKE %s OR customer_email LIKE %s';
			array_push( $params, $like, $like );
			if ( ctype_digit( ltrim( $search, '#' ) ) ) {
				$clause  .= ' OR id = %d';
				$params[] = (int) ltrim( $search, '#' );
			}
			$where[] = $clause . ')';
		}

		$allowed_orderby = array( 'id', 'date_created_gmt', 'status', 'total', 'customer_name', 'customer_email' );
		$orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'id';
		$order           = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';

		// $where_sql only contains placeholders built above; values are passed to prepare().
		$where_sql = implode( ' AND ', $where );
		$table     = $this->table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where_sql holds only placeholders; values go through prepare().
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where_sql}", array_merge( array( $table ), $params ) ) );

		// ORDER BY column is whitelisted and passed as an identifier; direction is ASC|DESC only.
		$sql_params = array_merge( array( $table ), $params, array( $orderby ) );
		$limit_sql  = '';
		if ( (int) $args['per_page'] > 0 ) {
			$per_page     = (int) $args['per_page'];
			$limit_sql    = ' LIMIT %d OFFSET %d';
			$sql_params[] = $per_page;
			$sql_params[] = max( 0, ( (int) $args['page'] - 1 ) * $per_page );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where_sql holds only placeholders; values go through prepare().
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where_sql} ORDER BY %i {$order}, id {$order}{$limit_sql}", $sql_params ), ARRAY_A );

		$items = array();
		foreach ( (array) $rows as $row ) {
			$items[] = $this->make( $row );
		}

		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Count quotes per status.
	 *
	 * @return array status => count
	 */
	public function count_by_status() {
		global $wpdb;
		$counts = wp_cache_get( 'status_counts', self::CACHE_GROUP );
		if ( false === $counts ) {
			$counts = array();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i GROUP BY status', $this->table() ), ARRAY_A );
			foreach ( (array) $rows as $row ) {
				$counts[ $row['status'] ] = (int) $row['n'];
			}
			wp_cache_set( 'status_counts', $counts, self::CACHE_GROUP );
		}
		return $counts;
	}

	/**
	 * Update status with an optional note.
	 *
	 * @param Quote  $quote  Quote.
	 * @param string $status New status.
	 * @param string $note   Optional system note.
	 * @return bool
	 */
	public function update_status( Quote $quote, $status, $note = '' ) {
		$status = sanitize_key( $status );
		if ( $status === $quote->get_status() ) {
			return true;
		}
		$old = $quote->get_status();
		$quote->set_status( $status );
		$result = $this->save( $quote );
		if ( is_wp_error( $result ) ) {
			return false;
		}
		$message = sprintf(
			/* translators: 1: old status, 2: new status. */
			__( 'Status changed from %1$s to %2$s.', 'brainlessitc-request-product-quote-for-woocommerce' ),
			Statuses::label( $old ),
			Statuses::label( $status )
		);
		$this->add_note( $quote->get_id(), trim( $message . ' ' . $note ), 'system' );
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Notes                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Add a note.
	 *
	 * @param int    $quote_id Quote ID.
	 * @param string $content  Content (limited HTML allowed).
	 * @param string $type     private|customer|system.
	 * @param int    $user_id  Author user ID (defaults to current user).
	 * @return int Note ID.
	 */
	public function add_note( $quote_id, $content, $type = 'private', $user_id = null ) {
		global $wpdb;
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
		$author  = '';
		if ( 'system' !== $type && $user_id ) {
			$user   = get_userdata( $user_id );
			$author = $user ? $user->display_name : '';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$this->notes_table(),
			array(
				'quote_id'         => absint( $quote_id ),
				'content'          => wp_kses_post( $content ),
				'type'             => sanitize_key( $type ),
				'author_id'        => 'system' === $type ? 0 : $user_id,
				'author_name'      => $author,
				'date_created_gmt' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s' )
		);
		$note_id = (int) $wpdb->insert_id;

		/**
		 * Fires after a quote note was added.
		 *
		 * @param int    $note_id  Note ID.
		 * @param int    $quote_id Quote ID.
		 * @param string $type     Type.
		 */
		do_action( 'blraq_quote_note_added', $note_id, $quote_id, $type );

		return $note_id;
	}

	/**
	 * Notes of a quote, newest first.
	 *
	 * @param int         $quote_id Quote ID.
	 * @param string|null $type     Optional type filter.
	 * @return array[]
	 */
	public function get_notes( $quote_id, $type = null ) {
		global $wpdb;
		if ( $type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE quote_id = %d AND type = %s ORDER BY date_created_gmt DESC, id DESC', $this->notes_table(), $quote_id, $type ), ARRAY_A );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE quote_id = %d ORDER BY date_created_gmt DESC, id DESC', $this->notes_table(), $quote_id ), ARRAY_A );
	}

	/**
	 * Delete a note.
	 *
	 * @param int $note_id  Note ID.
	 * @param int $quote_id Quote ID (safety check).
	 * @return bool
	 */
	public function delete_note( $note_id, $quote_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (bool) $wpdb->delete( $this->notes_table(), array( 'id' => absint( $note_id ), 'quote_id' => absint( $quote_id ) ), array( '%d', '%d' ) );
	}

	/**
	 * Random, URL safe key.
	 *
	 * @return string
	 */
	public static function generate_key() {
		return 'q_' . wp_generate_password( 30, false, false );
	}
}
