<?php
/**
 * Quote entity.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Quote;

defined( 'ABSPATH' ) || exit;

/**
 * A quote request. Persist with QuoteRepository::save().
 *
 * Items are arrays with the keys: id, product_id, variation_id, name, sku,
 * quantity, price (unit price at request time or null), variation (attribute
 * => value), meta (free-form array add-ons can use), position.
 */
class Quote {

	/**
	 * Row data.
	 *
	 * @var array
	 */
	protected $data = array(
		'id'                => 0,
		'quote_key'         => '',
		'status'            => 'new',
		'customer_id'       => 0,
		'customer_name'     => '',
		'customer_email'    => '',
		'currency'          => '',
		'total'             => null,
		'form_data'         => array(),
		'order_id'          => 0,
		'customer_ip'       => '',
		'source'            => 'frontend',
		'date_created_gmt'  => null,
		'date_modified_gmt' => null,
		'date_expires_gmt'  => null,
	);

	/**
	 * Line items.
	 *
	 * @var array[]|null Null until loaded.
	 */
	protected $items = null;

	/**
	 * Whether items were modified and need saving.
	 *
	 * @var bool
	 */
	protected $items_dirty = false;

	/**
	 * Status before changes (for change events).
	 *
	 * @var string|null
	 */
	protected $original_status = null;

	/**
	 * Constructor.
	 *
	 * @param array $row DB row / data.
	 */
	public function __construct( array $row = array() ) {
		foreach ( $row as $key => $value ) {
			if ( array_key_exists( $key, $this->data ) ) {
				$this->data[ $key ] = $value;
			}
		}
		if ( is_string( $this->data['form_data'] ) ) {
			$decoded                 = json_decode( $this->data['form_data'], true );
			$this->data['form_data'] = is_array( $decoded ) ? $decoded : array();
		}
		$this->data['id']          = (int) $this->data['id'];
		$this->data['customer_id'] = (int) $this->data['customer_id'];
		$this->data['order_id']    = (int) $this->data['order_id'];
		if ( null !== $this->data['total'] && '' !== $this->data['total'] ) {
			$this->data['total'] = (float) $this->data['total'];
		} else {
			$this->data['total'] = null;
		}
		$this->original_status = $this->data['id'] ? $this->data['status'] : null;
	}

	/* ------------------------------------------------------------------ */
	/* Getters                                                            */
	/* ------------------------------------------------------------------ */

	/** @return int */
	public function get_id() {
		return $this->data['id'];
	}

	/** @return string */
	public function get_key() {
		return (string) $this->data['quote_key'];
	}

	/** @return string */
	public function get_status() {
		return (string) $this->data['status'];
	}

	/** @return string|null Status loaded from the DB. */
	public function get_original_status() {
		return $this->original_status;
	}

	/** @return string */
	public function get_status_label() {
		return Statuses::label( $this->get_status() );
	}

	/** @return int */
	public function get_customer_id() {
		return $this->data['customer_id'];
	}

	/** @return string */
	public function get_customer_name() {
		return (string) $this->data['customer_name'];
	}

	/** @return string */
	public function get_customer_email() {
		return (string) $this->data['customer_email'];
	}

	/** @return string */
	public function get_currency() {
		return $this->data['currency'] ? (string) $this->data['currency'] : get_woocommerce_currency();
	}

	/** @return float|null */
	public function get_total() {
		return $this->data['total'];
	}

	/**
	 * Submitted form values: key => [label, value, type].
	 *
	 * @return array
	 */
	public function get_form_data() {
		return (array) $this->data['form_data'];
	}

	/**
	 * A single submitted field value.
	 *
	 * @param string $key Field key.
	 * @return string
	 */
	public function get_field( $key ) {
		$data = $this->get_form_data();
		return isset( $data[ $key ]['value'] ) ? (string) $data[ $key ]['value'] : '';
	}

	/** @return int */
	public function get_order_id() {
		return $this->data['order_id'];
	}

	/** @return string */
	public function get_customer_ip() {
		return (string) $this->data['customer_ip'];
	}

	/** @return string */
	public function get_source() {
		return (string) $this->data['source'];
	}

	/**
	 * Date created.
	 *
	 * @return \WC_DateTime|null
	 */
	public function get_date_created() {
		return $this->to_datetime( $this->data['date_created_gmt'] );
	}

	/**
	 * Date modified.
	 *
	 * @return \WC_DateTime|null
	 */
	public function get_date_modified() {
		return $this->to_datetime( $this->data['date_modified_gmt'] );
	}

	/**
	 * Expiry date (used by add-ons).
	 *
	 * @return \WC_DateTime|null
	 */
	public function get_date_expires() {
		return $this->to_datetime( $this->data['date_expires_gmt'] );
	}

	/**
	 * Display number (e.g. "#12"). Filterable for custom numbering.
	 *
	 * @return string
	 */
	public function get_number() {
		/**
		 * Filter the displayed quote number.
		 *
		 * @param string $number Number.
		 * @param Quote  $quote  Quote.
		 */
		return (string) apply_filters( 'blraq_quote_number', (string) $this->get_id(), $this );
	}

	/**
	 * Admin edit URL.
	 *
	 * @return string
	 */
	public function get_admin_url() {
		return add_query_arg(
			array(
				'page'  => 'blraq-quotes',
				'quote' => $this->get_id(),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Raw data array (for DB writes).
	 *
	 * @return array
	 */
	public function get_data() {
		return $this->data;
	}

	/* ------------------------------------------------------------------ */
	/* Setters                                                            */
	/* ------------------------------------------------------------------ */

	/** @param int $id ID. */
	public function set_id( $id ) {
		$this->data['id'] = absint( $id );
	}

	/** @param string $key Key. */
	public function set_key( $key ) {
		$this->data['quote_key'] = (string) $key;
	}

	/** @param string $status Status slug. */
	public function set_status( $status ) {
		$this->data['status'] = sanitize_key( $status );
	}

	/** @param int $id User ID. */
	public function set_customer_id( $id ) {
		$this->data['customer_id'] = absint( $id );
	}

	/** @param string $name Name. */
	public function set_customer_name( $name ) {
		$this->data['customer_name'] = sanitize_text_field( $name );
	}

	/** @param string $email Email. */
	public function set_customer_email( $email ) {
		$this->data['customer_email'] = sanitize_email( $email );
	}

	/** @param string $currency Currency code. */
	public function set_currency( $currency ) {
		$this->data['currency'] = strtoupper( sanitize_text_field( $currency ) );
	}

	/** @param float|null $total Total. */
	public function set_total( $total ) {
		$this->data['total'] = ( null === $total || '' === $total ) ? null : (float) $total;
	}

	/** @param array $data Form data. */
	public function set_form_data( array $data ) {
		$this->data['form_data'] = $data;
	}

	/** @param int $order_id Order ID. */
	public function set_order_id( $order_id ) {
		$this->data['order_id'] = absint( $order_id );
	}

	/** @param string $ip IP address. */
	public function set_customer_ip( $ip ) {
		$this->data['customer_ip'] = (string) $ip;
	}

	/** @param string $source Source (frontend, admin, ...). */
	public function set_source( $source ) {
		$this->data['source'] = sanitize_key( $source );
	}

	/**
	 * Set a GMT datetime column.
	 *
	 * @param string                $prop  date_created_gmt|date_modified_gmt|date_expires_gmt.
	 * @param string|int|\DateTimeInterface|null $value Value (timestamp, MySQL GMT string, DateTime) or null.
	 */
	public function set_date( $prop, $value ) {
		if ( ! in_array( $prop, array( 'date_created_gmt', 'date_modified_gmt', 'date_expires_gmt' ), true ) ) {
			return;
		}
		if ( null === $value || '' === $value ) {
			$this->data[ $prop ] = null;
			return;
		}
		if ( $value instanceof \DateTimeInterface ) {
			$value = $value->getTimestamp();
		}
		if ( is_numeric( $value ) ) {
			$this->data[ $prop ] = gmdate( 'Y-m-d H:i:s', (int) $value );
			return;
		}
		$this->data[ $prop ] = (string) $value;
	}

	/* ------------------------------------------------------------------ */
	/* Items                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Line items.
	 *
	 * @return array[]
	 */
	public function get_items() {
		if ( null === $this->items ) {
			$this->items = $this->get_id() ? blraq()->quotes->get_items( $this->get_id() ) : array();
		}
		return $this->items;
	}

	/**
	 * Replace all items.
	 *
	 * @param array[] $items Items.
	 */
	public function set_items( array $items ) {
		$clean = array();
		$pos   = 0;
		foreach ( $items as $item ) {
			$clean[] = self::normalize_item( $item, $pos++ );
		}
		$this->items       = $clean;
		$this->items_dirty = true;
	}

	/**
	 * Whether items need to be written.
	 *
	 * @return bool
	 */
	public function items_dirty() {
		return $this->items_dirty;
	}

	/**
	 * Mark items as saved.
	 *
	 * @param array[] $items Saved items (with IDs).
	 */
	public function items_saved( array $items ) {
		$this->items       = $items;
		$this->items_dirty = false;
	}

	/**
	 * Mark the current status as persisted.
	 */
	public function status_saved() {
		$this->original_status = $this->get_status();
	}

	/**
	 * Number of line items.
	 *
	 * @return int
	 */
	public function get_item_count() {
		return count( $this->get_items() );
	}

	/**
	 * Sum of price * quantity for items with a known price.
	 *
	 * @return float|null Null when no item has a price.
	 */
	public function calculate_total() {
		$total = null;
		foreach ( $this->get_items() as $item ) {
			if ( null === $item['price'] ) {
				continue;
			}
			$total = (float) $total + (float) $item['price'] * (float) $item['quantity'];
		}
		/**
		 * Filter the calculated quote total.
		 *
		 * @param float|null $total Total.
		 * @param Quote      $quote Quote.
		 */
		return apply_filters( 'blraq_quote_calculated_total', $total, $this );
	}

	/**
	 * Normalize an item array.
	 *
	 * @param array $item     Item.
	 * @param int   $position Position.
	 * @return array
	 */
	public static function normalize_item( array $item, $position = 0 ) {
		$item = wp_parse_args(
			$item,
			array(
				'id'           => 0,
				'product_id'   => 0,
				'variation_id' => 0,
				'name'         => '',
				'sku'          => '',
				'quantity'     => 1,
				'price'        => null,
				'variation'    => array(),
				'meta'         => array(),
				'position'     => $position,
			)
		);

		$item['id']           = absint( $item['id'] );
		$item['product_id']   = absint( $item['product_id'] );
		$item['variation_id'] = absint( $item['variation_id'] );
		$item['name']         = wp_strip_all_tags( (string) $item['name'] );
		$item['sku']          = sanitize_text_field( (string) $item['sku'] );
		$item['quantity']     = max( 0, (float) $item['quantity'] );
		$item['price']        = ( null === $item['price'] || '' === $item['price'] ) ? null : (float) $item['price'];
		$item['variation']    = is_array( $item['variation'] ) ? $item['variation'] : (array) json_decode( (string) $item['variation'], true );
		$item['meta']         = is_array( $item['meta'] ) ? $item['meta'] : (array) json_decode( (string) $item['meta'], true );
		$item['position']     = (int) $item['position'];

		return $item;
	}

	/* ------------------------------------------------------------------ */
	/* Meta (WordPress metadata API on wp_blraq_quotemeta)                */
	/* ------------------------------------------------------------------ */

	/**
	 * Get meta.
	 *
	 * @param string $key    Key.
	 * @param bool   $single Single.
	 * @return mixed
	 */
	public function get_meta( $key, $single = true ) {
		if ( ! $this->get_id() ) {
			return $single ? '' : array();
		}
		return get_metadata( 'blraq_quote', $this->get_id(), $key, $single );
	}

	/**
	 * Update meta (quote must be saved first).
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 * @return bool
	 */
	public function update_meta( $key, $value ) {
		if ( ! $this->get_id() ) {
			return false;
		}
		return (bool) update_metadata( 'blraq_quote', $this->get_id(), $key, $value );
	}

	/**
	 * Delete meta.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public function delete_meta( $key ) {
		if ( ! $this->get_id() ) {
			return false;
		}
		return delete_metadata( 'blraq_quote', $this->get_id(), $key );
	}

	/**
	 * Convert GMT MySQL datetime to WC_DateTime in site timezone.
	 *
	 * @param string|null $gmt GMT datetime.
	 * @return \WC_DateTime|null
	 */
	protected function to_datetime( $gmt ) {
		if ( empty( $gmt ) || '0000-00-00 00:00:00' === $gmt ) {
			return null;
		}
		try {
			$dt = new \WC_DateTime( $gmt, new \DateTimeZone( 'UTC' ) );
			$dt->setTimezone( new \DateTimeZone( wc_timezone_string() ) );
			return $dt;
		} catch ( \Exception $e ) {
			return null;
		}
	}
}
