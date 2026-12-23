<?php
/**
 * Email registration.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Emails;

defined( 'ABSPATH' ) || exit;

/**
 * Registers quote emails with WooCommerce (WooCommerce > Settings > Emails).
 */
class Emails {

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_filter( 'woocommerce_email_classes', array( $this, 'register' ) );
		add_filter( 'woocommerce_email_actions', array( $this, 'actions' ) );
		add_filter( 'woocommerce_email_groups', array( $this, 'groups' ) );
	}

	/**
	 * Group quote emails in the WooCommerce email settings.
	 *
	 * @param array $groups Groups.
	 * @return array
	 */
	public function groups( $groups ) {
		$groups['blraq-quotes'] = __( 'Quote requests', 'brainlessitc-request-product-quote-for-woocommerce' );
		return $groups;
	}

	/**
	 * Register email classes.
	 *
	 * @param array $emails Emails.
	 * @return array
	 */
	public function register( $emails ) {
		$emails['BLRAQ_Admin_New_Quote']         = new AdminNewQuote();
		$emails['BLRAQ_Customer_Quote_Received'] = new CustomerQuoteReceived();
		$emails['BLRAQ_Customer_Quote_Reply']    = new CustomerQuoteReply();
		return $emails;
	}

	/**
	 * Actions that trigger emails ({action}_notification is fired by WooCommerce).
	 *
	 * @param string[] $actions Actions.
	 * @return string[]
	 */
	public function actions( $actions ) {
		$actions[] = 'blraq_quote_created';
		return $actions;
	}
}
