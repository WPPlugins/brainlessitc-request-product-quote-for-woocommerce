<?php
/**
 * Admin: new quote request.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Emails;

defined( 'ABSPATH' ) || exit;

/**
 * Sent to the store when a quote request is submitted.
 */
class AdminNewQuote extends AbstractQuoteEmail {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id             = 'blraq_admin_new_quote';
		$this->title          = __( 'New quote request', 'brainlessitc-request-product-quote-for-woocommerce' );
		$this->description    = __( 'Sent to the store when a customer submits a quote request.', 'brainlessitc-request-product-quote-for-woocommerce' );
		$this->email_group    = 'blraq-quotes';
		$this->template_html  = 'emails/admin-new-quote.php';
		$this->template_plain = 'emails/plain/admin-new-quote.php';

		add_action( 'blraq_quote_created_notification', array( $this, 'trigger' ), 10, 2 );

		parent::__construct();

		$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( '[{site_title}]: New quote request #{quote_number} from {customer_name}', 'brainlessitc-request-product-quote-for-woocommerce' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'New quote request #{quote_number}', 'brainlessitc-request-product-quote-for-woocommerce' );
	}

	/**
	 * Default additional content.
	 *
	 * @return string
	 */
	public function get_default_additional_content() {
		return __( 'Reply from the quote screen in your dashboard, or simply reply to this email.', 'brainlessitc-request-product-quote-for-woocommerce' );
	}

	/**
	 * Trigger.
	 *
	 * @param int                                          $quote_id Quote ID.
	 * @param \BrainlessITC\RequestAQuote\Quote\Quote|null $quote    Quote.
	 */
	public function trigger( $quote_id, $quote = null ) {
		$this->setup_locale();
		if ( $this->setup_quote( $quote ? $quote : $quote_id ) && $this->is_enabled() && $this->get_recipient() ) {
			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}
		$this->restore_locale();
	}

	/**
	 * Settings fields.
	 */
	public function init_form_fields() {
		parent::init_form_fields();
		$this->form_fields = array_merge(
			array_slice( $this->form_fields, 0, 1, true ),
			array(
				'recipient' => array(
					'title'       => __( 'Recipient(s)', 'brainlessitc-request-product-quote-for-woocommerce' ),
					'type'        => 'text',
					/* translators: %s: admin email. */
					'description' => sprintf( __( 'Enter recipients (comma separated) for this email. Defaults to %s.', 'brainlessitc-request-product-quote-for-woocommerce' ), '<code>' . esc_html( get_option( 'admin_email' ) ) . '</code>' ),
					'placeholder' => '',
					'default'     => '',
					'desc_tip'    => true,
				),
			),
			array_slice( $this->form_fields, 1, null, true )
		);
	}
}
