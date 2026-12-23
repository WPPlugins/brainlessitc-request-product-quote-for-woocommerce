<?php
/**
 * Customer: quote request received.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Emails;

defined( 'ABSPATH' ) || exit;

/**
 * Confirmation sent to the customer after submitting a request.
 */
class CustomerQuoteReceived extends AbstractQuoteEmail {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id             = 'blraq_customer_quote_received';
		$this->customer_email = true;
		$this->title          = __( 'Quote request received', 'brainlessitc-request-product-quote-for-woocommerce' );
		$this->description    = __( 'Confirmation sent to customers after they submit a quote request.', 'brainlessitc-request-product-quote-for-woocommerce' );
		$this->email_group    = 'blraq-quotes';
		$this->template_html  = 'emails/customer-quote-received.php';
		$this->template_plain = 'emails/plain/customer-quote-received.php';

		add_action( 'blraq_quote_created_notification', array( $this, 'trigger' ), 10, 2 );

		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'We received your quote request #{quote_number}', 'brainlessitc-request-product-quote-for-woocommerce' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Thanks for your quote request', 'brainlessitc-request-product-quote-for-woocommerce' );
	}

	/**
	 * Default additional content.
	 *
	 * @return string
	 */
	public function get_default_additional_content() {
		return __( 'We will review your request and get back to you shortly.', 'brainlessitc-request-product-quote-for-woocommerce' );
	}

	/**
	 * Trigger.
	 *
	 * @param int                                          $quote_id Quote ID.
	 * @param \BrainlessITC\RequestAQuote\Quote\Quote|null $quote    Quote.
	 */
	public function trigger( $quote_id, $quote = null ) {
		$this->setup_locale();
		if ( $this->setup_quote( $quote ? $quote : $quote_id ) ) {
			$this->recipient = $this->quote->get_customer_email();
			if ( $this->is_enabled() && $this->get_recipient() ) {
				$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
			}
		}
		$this->restore_locale();
	}
}
