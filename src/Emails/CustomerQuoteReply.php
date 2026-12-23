<?php
/**
 * Customer: reply from the store.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Emails;

defined( 'ABSPATH' ) || exit;

/**
 * Sent when the store replies to a quote from the quote screen.
 */
class CustomerQuoteReply extends AbstractQuoteEmail {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id             = 'blraq_customer_quote_reply';
		$this->customer_email = true;
		$this->title          = __( 'Quote reply', 'brainlessitc-request-product-quote-for-woocommerce' );
		$this->description    = __( 'Sent to the customer when you reply to a quote request from the quote screen.', 'brainlessitc-request-product-quote-for-woocommerce' );
		$this->email_group    = 'blraq-quotes';
		$this->template_html  = 'emails/customer-quote-reply.php';
		$this->template_plain = 'emails/plain/customer-quote-reply.php';

		// Triggered directly by the quote screen (synchronous, so the result can be reported).
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Re: your quote request #{quote_number}', 'brainlessitc-request-product-quote-for-woocommerce' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'About your quote request', 'brainlessitc-request-product-quote-for-woocommerce' );
	}

	/**
	 * Default additional content.
	 *
	 * @return string
	 */
	public function get_default_additional_content() {
		return __( 'Reply to this email if you have any questions.', 'brainlessitc-request-product-quote-for-woocommerce' );
	}

	/**
	 * Trigger.
	 *
	 * @param \BrainlessITC\RequestAQuote\Quote\Quote|int $quote   Quote.
	 * @param string                                      $message Message.
	 */
	public function trigger( $quote, $message = '' ) {
		$this->setup_locale();
		$sent = false;
		if ( $this->setup_quote( $quote ) ) {
			$this->message   = (string) $message;
			$this->recipient = $this->quote->get_customer_email();
			if ( $this->is_enabled() && $this->get_recipient() ) {
				$sent = $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
			}
			/**
			 * Fires after a reply email was attempted.
			 *
			 * @param bool                                    $sent  Sent.
			 * @param \BrainlessITC\RequestAQuote\Quote\Quote $quote Quote.
			 */
			do_action( 'blraq_customer_reply_sent', (bool) $sent, $this->quote );
		}
		$this->restore_locale();
	}
}
