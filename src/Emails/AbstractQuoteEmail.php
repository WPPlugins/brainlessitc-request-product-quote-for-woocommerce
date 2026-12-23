<?php
/**
 * Base class for quote emails.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Emails;

use BrainlessITC\RequestAQuote\Quote\Quote;

defined( 'ABSPATH' ) || exit;

/**
 * Shared behaviour: placeholders, template loading from this plugin, Reply-To.
 */
abstract class AbstractQuoteEmail extends \WC_Email {

	/**
	 * Current quote.
	 *
	 * @var Quote|null
	 */
	public $quote = null;

	/**
	 * Extra message (reply emails).
	 *
	 * @var string
	 */
	public $message = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->template_base = BLRAQ_PATH . 'templates/';
		$this->placeholders  = array_merge(
			array(
				'{quote_number}'  => '',
				'{quote_date}'    => '',
				'{customer_name}' => '',
			),
			$this->placeholders
		);
		parent::__construct();

		if ( ! has_filter( 'woocommerce_prepare_email_for_preview', array( __CLASS__, 'prepare_preview' ) ) ) {
			add_filter( 'woocommerce_prepare_email_for_preview', array( __CLASS__, 'prepare_preview' ) );
		}
	}

	/**
	 * WooCommerce email preview (Settings > Emails): swap the dummy order for a sample quote.
	 *
	 * @param \WC_Email $email Email.
	 * @return \WC_Email
	 */
	public static function prepare_preview( $email ) {
		if ( $email instanceof self ) {
			$email->setup_preview();
		}
		return $email;
	}

	/**
	 * Load an unsaved sample quote for previews.
	 */
	public function setup_preview() {
		$quote = new Quote(
			array(
				'status'           => 'new',
				'customer_name'    => 'John Doe',
				'customer_email'   => 'john@example.com',
				'currency'         => get_woocommerce_currency(),
				'date_created_gmt' => gmdate( 'Y-m-d H:i:s' ),
				'form_data'        => array(
					'first_name' => array( 'label' => __( 'First name', 'brainlessitc-request-product-quote-for-woocommerce' ), 'value' => 'John', 'type' => 'text' ),
					'last_name'  => array( 'label' => __( 'Last name', 'brainlessitc-request-product-quote-for-woocommerce' ), 'value' => 'Doe', 'type' => 'text' ),
					'email'      => array( 'label' => __( 'Email address', 'brainlessitc-request-product-quote-for-woocommerce' ), 'value' => 'john@example.com', 'type' => 'email' ),
					'company'    => array( 'label' => __( 'Company', 'brainlessitc-request-product-quote-for-woocommerce' ), 'value' => 'Example Ltd.', 'type' => 'text' ),
					'message'    => array( 'label' => __( 'Message', 'brainlessitc-request-product-quote-for-woocommerce' ), 'value' => __( 'Please quote 50 units with delivery next month.', 'brainlessitc-request-product-quote-for-woocommerce' ), 'type' => 'textarea' ),
				),
			)
		);
		$quote->set_items(
			array(
				array(
					'name'     => __( 'Sample product', 'brainlessitc-request-product-quote-for-woocommerce' ),
					'sku'      => 'SAMPLE-1',
					'quantity' => 50,
					'price'    => 12.5,
				),
				array(
					'name'      => __( 'Sample variable product', 'brainlessitc-request-product-quote-for-woocommerce' ),
					'quantity'  => 10,
					'price'     => 30,
					'variation' => array( 'attribute_color' => 'Blue' ),
				),
			)
		);
		$quote->set_total( $quote->calculate_total() );

		$number = static function ( $n, $q ) use ( $quote ) {
			return $q === $quote ? '1001' : $n;
		};
		add_filter( 'blraq_quote_number', $number, 10, 2 );

		$this->setup_quote( $quote );
		$this->message = __( 'Thanks for your request! We can offer a 10% discount for this quantity and deliver within 5 working days.', 'brainlessitc-request-product-quote-for-woocommerce' );
	}

	/**
	 * Load the quote and fill placeholders.
	 *
	 * @param Quote|int $quote Quote.
	 * @return bool
	 */
	protected function setup_quote( $quote ) {
		if ( ! $quote instanceof Quote ) {
			$quote = blraq_get_quote( $quote );
		}
		if ( ! $quote ) {
			return false;
		}
		$this->quote                           = $quote;
		$this->object                          = $quote;
		$this->placeholders['{quote_number}']  = $quote->get_number();
		$this->placeholders['{quote_date}']    = $quote->get_date_created() ? wc_format_datetime( $quote->get_date_created() ) : '';
		$this->placeholders['{customer_name}'] = $quote->get_customer_name();
		return true;
	}

	/**
	 * Whether customer-facing prices are shown.
	 *
	 * @return bool
	 */
	protected function customer_sees_prices() {
		return blraq()->settings->is( 'show_prices_in_quote' );
	}

	/**
	 * Template args.
	 *
	 * @param bool $plain Plain text.
	 * @return array
	 */
	protected function template_args( $plain ) {
		return array(
			'quote'              => $this->quote,
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'message'            => $this->message,
			'sent_to_admin'      => ! $this->is_customer_email(),
			'plain_text'         => $plain,
			'email'              => $this,
			'show_prices'        => $this->is_customer_email() ? $this->customer_sees_prices() : true,
		);
	}

	/**
	 * HTML content.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return blraq_get_template_html( $this->template_html, $this->template_args( false ) );
	}

	/**
	 * Plain content.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return blraq_get_template_html( $this->template_plain, $this->template_args( true ) );
	}

	/**
	 * Headers: admin emails reply to the customer.
	 *
	 * @return string
	 */
	public function get_headers() {
		$headers = parent::get_headers();
		if ( ! $this->is_customer_email() && $this->quote && is_email( $this->quote->get_customer_email() ) ) {
			$headers  = (string) preg_replace( '/^Reply-to:.*\r\n/mi', '', $headers );
			$name     = str_replace( array( "\r", "\n", '"' ), '', $this->quote->get_customer_name() );
			$headers .= 'Reply-to: ' . ( $name ? '"' . $name . '" ' : '' ) . '<' . $this->quote->get_customer_email() . ">\r\n";
		}
		return $headers;
	}
}
