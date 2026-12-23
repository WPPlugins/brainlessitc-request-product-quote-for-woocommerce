<?php
/**
 * GDPR tools integration (Tools > Export / Erase Personal Data).
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote;

use BrainlessITC\RequestAQuote\Quote\QuoteRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Personal data exporter / eraser and privacy policy text.
 */
class Privacy {

	const PER_PAGE = 20;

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
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
		add_action( 'admin_init', array( $this, 'policy_content' ) );
	}

	/**
	 * Register exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function register_exporter( $exporters ) {
		$exporters['brainlessitc-request-product-quote-for-woocommerce'] = array(
			'exporter_friendly_name' => __( 'Quote requests', 'brainlessitc-request-product-quote-for-woocommerce' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function register_eraser( $erasers ) {
		$erasers['brainlessitc-request-product-quote-for-woocommerce'] = array(
			'eraser_friendly_name' => __( 'Quote requests', 'brainlessitc-request-product-quote-for-woocommerce' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export quotes by email.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public function export( $email, $page = 1 ) {
		$result = $this->quotes->query(
			array(
				'email'    => $email,
				'per_page' => self::PER_PAGE,
				'page'     => (int) $page,
				'order'    => 'ASC',
			)
		);
		$data   = array();
		foreach ( $result['items'] as $quote ) {
			$items = array();
			foreach ( $quote->get_items() as $item ) {
				$items[] = $item['name'] . ' × ' . wc_stock_amount( $item['quantity'] );
			}
			$fields = array(
				array(
					'name'  => __( 'Quote number', 'brainlessitc-request-product-quote-for-woocommerce' ),
					'value' => $quote->get_number(),
				),
				array(
					'name'  => __( 'Date', 'brainlessitc-request-product-quote-for-woocommerce' ),
					'value' => $quote->get_date_created() ? $quote->get_date_created()->date_i18n( 'Y-m-d H:i' ) : '',
				),
				array(
					'name'  => __( 'Status', 'brainlessitc-request-product-quote-for-woocommerce' ),
					'value' => $quote->get_status_label(),
				),
				array(
					'name'  => __( 'Products', 'brainlessitc-request-product-quote-for-woocommerce' ),
					'value' => implode( ', ', $items ),
				),
				array(
					'name'  => __( 'IP address', 'brainlessitc-request-product-quote-for-woocommerce' ),
					'value' => $quote->get_customer_ip(),
				),
			);
			foreach ( $quote->get_form_data() as $field ) {
				if ( is_array( $field ) && isset( $field['label'], $field['value'] ) && '' !== (string) $field['value'] ) {
					$fields[] = array(
						'name'  => $field['label'],
						'value' => $field['value'],
					);
				}
			}
			$data[] = array(
				'group_id'    => 'blraq_quotes',
				'group_label' => __( 'Quote requests', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'item_id'     => 'blraq-quote-' . $quote->get_id(),
				'data'        => $fields,
			);
		}
		return array(
			'data' => $data,
			'done' => count( $result['items'] ) < self::PER_PAGE,
		);
	}

	/**
	 * Anonymize quotes by email (quotes are kept for the store's records).
	 *
	 * @param string $email Email.
	 * @param int    $page  Page (always 1: anonymized rows no longer match).
	 * @return array
	 */
	public function erase( $email, $page = 1 ) {
		unset( $page );
		$result  = $this->quotes->query(
			array(
				'email'    => $email,
				'per_page' => self::PER_PAGE,
				'page'     => 1,
			)
		);
		$removed = false;
		foreach ( $result['items'] as $quote ) {
			$form = array();
			foreach ( $quote->get_form_data() as $key => $field ) {
				if ( is_array( $field ) ) {
					$field['value'] = wp_privacy_anonymize_data( 'text', (string) $field['value'] );
					$form[ $key ]   = $field;
				}
			}
			$quote->set_form_data( $form );
			$quote->set_customer_name( wp_privacy_anonymize_data( 'text', $quote->get_customer_name() ) );
			$quote->set_customer_email( 'deleted@site.invalid' );
			$quote->set_customer_ip( wp_privacy_anonymize_data( 'ip', $quote->get_customer_ip() ) );
			$quote->set_customer_id( 0 );
			$this->quotes->save( $quote );
			$this->quotes->add_note( $quote->get_id(), __( 'Personal data removed on request.', 'brainlessitc-request-product-quote-for-woocommerce' ), 'system' );
			$removed = true;
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $result['items'] ) < self::PER_PAGE,
		);
	}

	/**
	 * Suggested privacy policy text.
	 */
	public function policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content = '<p>' . __( 'When you request a quote we collect the details you enter in the quote form (such as your name, email address, phone number, company and message), the products you are interested in and your IP address. We use this information to respond to your request and to protect the form against abuse. Quote requests are kept as part of our business records.', 'brainlessitc-request-product-quote-for-woocommerce' ) . '</p>';
		wp_add_privacy_policy_content( 'BrainlessITC Request Product Quote for WooCommerce', wp_kses_post( wpautop( $content, false ) ) );
	}
}
