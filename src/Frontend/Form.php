<?php
/**
 * Quote request form: field registry, rendering and validation.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Frontend;

use BrainlessITC\RequestAQuote\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Field definitions follow woocommerce_form_field() arguments plus:
 * - key (string), type, label, required (bool), priority (int), enabled (bool),
 * - locked (bool) — cannot be disabled/made optional in settings (email).
 */
class Form {

	const HONEYPOT     = 'blraq_website';
	const TIME_FIELD   = 'blraq_ts';
	const MIN_SECONDS  = 3;
	const MAX_TEXT     = 500;
	const MAX_TEXTAREA = 5000;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Built-in field definitions.
	 *
	 * @return array key => definition
	 */
	public function default_fields() {
		return array(
			'first_name' => array(
				'type'         => 'text',
				'label'        => __( 'First name', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'required'     => true,
				'class'        => array( 'form-row-first' ),
				'autocomplete' => 'given-name',
				'priority'     => 10,
			),
			'last_name'  => array(
				'type'         => 'text',
				'label'        => __( 'Last name', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'required'     => true,
				'class'        => array( 'form-row-last' ),
				'autocomplete' => 'family-name',
				'priority'     => 20,
			),
			'email'      => array(
				'type'         => 'email',
				'label'        => __( 'Email address', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'required'     => true,
				'locked'       => true,
				'class'        => array( 'form-row-first' ),
				'autocomplete' => 'email',
				'priority'     => 30,
			),
			'phone'      => array(
				'type'         => 'tel',
				'label'        => __( 'Phone', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'required'     => false,
				'class'        => array( 'form-row-last' ),
				'autocomplete' => 'tel',
				'priority'     => 40,
			),
			'company'    => array(
				'type'         => 'text',
				'label'        => __( 'Company', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'required'     => false,
				'class'        => array( 'form-row-wide' ),
				'autocomplete' => 'organization',
				'priority'     => 50,
			),
			'message'    => array(
				'type'        => 'textarea',
				'label'       => __( 'Message', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'required'    => false,
				'class'       => array( 'form-row-wide' ),
				'placeholder' => __( 'Tell us about your requirements, delivery date, etc.', 'brainlessitc-request-product-quote-for-woocommerce' ),
				'priority'    => 60,
			),
		);
	}

	/**
	 * Active fields (settings applied, filtered, sorted).
	 *
	 * @return array key => definition
	 */
	public function get_fields() {
		$fields   = $this->default_fields();
		$settings = (array) $this->settings->get( 'form_fields', array() );

		foreach ( $fields as $key => &$field ) {
			$field['key']     = $key;
			$field['enabled'] = true;
			$field['locked']  = ! empty( $field['locked'] );
			if ( isset( $settings[ $key ] ) && is_array( $settings[ $key ] ) && ! $field['locked'] ) {
				if ( isset( $settings[ $key ]['enabled'] ) ) {
					$field['enabled'] = 'yes' === $settings[ $key ]['enabled'];
				}
				if ( isset( $settings[ $key ]['required'] ) ) {
					$field['required'] = 'yes' === $settings[ $key ]['required'];
				}
			}
			if ( isset( $settings[ $key ]['label'] ) && '' !== trim( (string) $settings[ $key ]['label'] ) ) {
				$field['label'] = (string) $settings[ $key ]['label'];
			}
		}
		unset( $field );

		/**
		 * Filter the request form fields. Add-ons (form builder) replace or extend them here.
		 *
		 * @param array $fields key => definition.
		 */
		$fields = (array) apply_filters( 'blraq_form_fields', $fields );

		$fields = array_filter(
			$fields,
			static function ( $field ) {
				return is_array( $field ) && ( ! isset( $field['enabled'] ) || $field['enabled'] );
			}
		);

		// Email is mandatory for the workflow; make sure it always exists.
		if ( ! isset( $fields['email'] ) ) {
			$defaults                  = $this->default_fields();
			$fields['email']           = $defaults['email'];
			$fields['email']['key']    = 'email';
			$fields['email']['locked'] = true;
		}
		$fields['email']['required'] = true;

		foreach ( $fields as $key => &$field ) {
			$field['key']      = $key;
			$field['priority'] = isset( $field['priority'] ) ? (int) $field['priority'] : 100;
			$field['type']     = isset( $field['type'] ) ? $field['type'] : 'text';
			$field['required'] = ! empty( $field['required'] );
			$field['label']    = isset( $field['label'] ) ? (string) $field['label'] : $key;
		}
		unset( $field );

		uasort(
			$fields,
			static function ( $a, $b ) {
				return $a['priority'] <=> $b['priority'];
			}
		);

		return $fields;
	}

	/**
	 * Prefill values for the current user.
	 *
	 * @return array
	 */
	public function default_values() {
		$values = array();
		if ( is_user_logged_in() ) {
			$user     = wp_get_current_user();
			$customer = new \WC_Customer( $user->ID );
			$values   = array(
				'first_name' => $customer->get_billing_first_name() ? $customer->get_billing_first_name() : $user->first_name,
				'last_name'  => $customer->get_billing_last_name() ? $customer->get_billing_last_name() : $user->last_name,
				'email'      => $customer->get_billing_email() ? $customer->get_billing_email() : $user->user_email,
				'phone'      => $customer->get_billing_phone(),
				'company'    => $customer->get_billing_company(),
			);
		}
		/**
		 * Filter the prefilled form values.
		 *
		 * @param array $values Values.
		 */
		return (array) apply_filters( 'blraq_form_default_values', $values );
	}

	/**
	 * Render the fields (without the <form> wrapper).
	 *
	 * @param array $values Current values (posted or defaults).
	 */
	public function render_fields( array $values ) {
		foreach ( $this->get_fields() as $key => $field ) {
			$value = isset( $values[ $key ] ) ? $values[ $key ] : ( isset( $field['default'] ) ? $field['default'] : '' );
			$args  = $field;
			unset( $args['key'], $args['enabled'], $args['locked'], $args['priority'] );
			$args['id'] = 'blraq_' . $key;
			if ( 'textarea' === $field['type'] && empty( $args['custom_attributes']['rows'] ) ) {
				$args['custom_attributes']['rows'] = 5;
			}
			if ( in_array( $field['type'], array( 'text', 'email', 'tel' ), true ) && empty( $args['maxlength'] ) ) {
				$args['maxlength'] = self::MAX_TEXT;
			}

			/**
			 * Filter the arguments passed to woocommerce_form_field() for a field.
			 *
			 * @param array  $args  Args.
			 * @param string $key   Field key.
			 * @param mixed  $value Value.
			 */
			$args = (array) apply_filters( 'blraq_form_field_args', $args, $key, $value );

			woocommerce_form_field( 'blraq_fields[' . $key . ']', $args, $value );
		}

		if ( $this->settings->is( 'privacy_checkbox' ) ) {
			$checked = ! empty( $values['_privacy'] );
			echo '<p class="form-row validate-required blraq-privacy-row">';
			echo '<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">';
			echo '<input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" name="blraq_privacy" id="blraq_privacy" value="1" required ' . checked( $checked, true, false ) . ' /> ';
			echo '<span>' . wp_kses_post( $this->privacy_text() ) . '</span>&nbsp;<abbr class="required" title="' . esc_attr__( 'required', 'brainlessitc-request-product-quote-for-woocommerce' ) . '">*</abbr>';
			echo '</label></p>';
		}

		// Anti-spam: honeypot (hidden from humans) and signed render timestamp.
		echo '<div class="blraq-hp" aria-hidden="true"><label for="' . esc_attr( self::HONEYPOT ) . '">' . esc_html__( 'Leave this field empty', 'brainlessitc-request-product-quote-for-woocommerce' ) . '</label>';
		echo '<input type="text" name="' . esc_attr( self::HONEYPOT ) . '" id="' . esc_attr( self::HONEYPOT ) . '" value="" tabindex="-1" autocomplete="off" /></div>';
		echo '<input type="hidden" name="' . esc_attr( self::TIME_FIELD ) . '" value="' . esc_attr( $this->sign_time( time() ) ) . '" />';

		/**
		 * Fires after the form fields (add-ons render CAPTCHA here).
		 */
		do_action( 'blraq_after_form_fields' );
	}

	/**
	 * Privacy text with the policy link.
	 *
	 * @return string
	 */
	public function privacy_text() {
		$text = (string) $this->settings->get( 'privacy_text' );
		$link = function_exists( 'get_the_privacy_policy_link' ) ? get_the_privacy_policy_link() : '';
		if ( '' === $link ) {
			$link = esc_html__( 'privacy policy', 'brainlessitc-request-product-quote-for-woocommerce' );
		}
		return str_replace( '[privacy_policy]', $link, $text );
	}

	/**
	 * Signed timestamp.
	 *
	 * @param int $time Time.
	 * @return string
	 */
	private function sign_time( $time ) {
		return $time . '.' . substr( wp_hash( 'blraq_ts|' . $time, 'nonce' ), 0, 16 );
	}

	/**
	 * Verify the render timestamp: must be signed, older than MIN_SECONDS and younger than a day.
	 *
	 * @param string $value Posted value.
	 * @return bool
	 */
	private function verify_time( $value ) {
		$parts = explode( '.', (string) $value );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) ) {
			return false;
		}
		$time = (int) $parts[0];
		if ( ! hash_equals( $this->sign_time( $time ), (string) $value ) ) {
			return false;
		}
		$age = time() - $time;
		return $age >= (int) apply_filters( 'blraq_min_submit_seconds', self::MIN_SECONDS ) && $age <= DAY_IN_SECONDS;
	}

	/**
	 * Validate a submission.
	 *
	 * @param array $posted Submission already sanitized on read (QuotePage::submission()): blraq_fields, honeypot, time token, privacy.
	 * @return array{data: array, values: array, errors: \WP_Error}
	 *               data: key => [label, value, type] for storage; values: key => value for re-rendering.
	 */
	public function validate( array $posted ) {
		$errors = new \WP_Error();
		$raw    = isset( $posted['blraq_fields'] ) && is_array( $posted['blraq_fields'] ) ? $posted['blraq_fields'] : array();
		$data   = array();
		$values = array();

		// Spam checks first; generic message so bots learn nothing.
		$spam = ! empty( $posted[ self::HONEYPOT ] ) || ! $this->verify_time( isset( $posted[ self::TIME_FIELD ] ) ? $posted[ self::TIME_FIELD ] : '' );
		if ( $spam ) {
			$errors->add( 'blraq_spam', __( 'Your request could not be sent. Please wait a few seconds and try again.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
		}

		foreach ( $this->get_fields() as $key => $field ) {
			$raw_value = isset( $raw[ $key ] ) ? $raw[ $key ] : '';
			$value     = $this->sanitize_value( $raw_value, $field );
			$label     = wp_strip_all_tags( $field['label'] );

			// sanitize_email() empties invalid addresses; report them as invalid, not missing.
			if ( 'email' === $field['type'] && is_string( $raw_value ) && '' !== trim( $raw_value ) && ! is_email( trim( $raw_value ) ) ) {
				$values[ $key ] = sanitize_text_field( $raw_value );
				/* translators: %s: field label. */
				$errors->add( 'blraq_invalid_' . $key, sprintf( __( '%s is not a valid email address.', 'brainlessitc-request-product-quote-for-woocommerce' ), '<strong>' . esc_html( $label ) . '</strong>' ) );
				continue;
			}

			$values[ $key ] = $value;
			$is_empty       = is_array( $value ) ? empty( $value ) : '' === trim( (string) $value );

			if ( $field['required'] && $is_empty ) {
				/* translators: %s: field label. */
				$errors->add( 'blraq_required_' . $key, sprintf( __( '%s is a required field.', 'brainlessitc-request-product-quote-for-woocommerce' ), '<strong>' . esc_html( $label ) . '</strong>' ) );
				continue;
			}

			if ( ! $is_empty ) {
				$error = $this->validate_value( $value, $field );
				if ( $error ) {
					$errors->add( 'blraq_invalid_' . $key, $error );
					continue;
				}
			}

			/**
			 * Validate a single field. Return a WP_Error to reject.
			 *
			 * @param true|\WP_Error $valid Valid.
			 * @param mixed          $value Value.
			 * @param array          $field Field definition.
			 */
			$valid = apply_filters( 'blraq_validate_field', true, $value, $field );
			if ( is_wp_error( $valid ) ) {
				$errors->add( $valid->get_error_code(), $valid->get_error_message() );
				continue;
			}

			$data[ $key ] = array(
				'label' => $label,
				'value' => $this->display_value( $value, $field ),
				'type'  => $field['type'],
			);
		}

		if ( $this->settings->is( 'privacy_checkbox' ) ) {
			$values['_privacy'] = ! empty( $posted['blraq_privacy'] );
			if ( empty( $posted['blraq_privacy'] ) ) {
				$errors->add( 'blraq_privacy', __( 'Please accept the privacy policy to continue.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
			} else {
				$data['_privacy'] = array(
					'label' => __( 'Privacy policy accepted', 'brainlessitc-request-product-quote-for-woocommerce' ),
					'value' => __( 'Yes', 'brainlessitc-request-product-quote-for-woocommerce' ),
					'type'  => 'system',
				);
			}
		}

		/**
		 * Validate the whole submission (CAPTCHA, custom rules...). Add errors to $errors.
		 *
		 * @param \WP_Error $errors Errors.
		 * @param array     $posted Sanitized submission.
		 * @param array     $data   Clean data.
		 */
		do_action( 'blraq_validate_submission', $errors, $posted, $data );

		/**
		 * Filter the clean submission data.
		 *
		 * @param array $data   Data.
		 * @param array $posted Sanitized submission.
		 */
		$data = (array) apply_filters( 'blraq_submission_data', $data, $posted );

		return array(
			'data'   => $data,
			'values' => $values,
			'errors' => $errors,
		);
	}

	/**
	 * Sanitize a value by field type.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @return mixed
	 */
	private function sanitize_value( $value, array $field ) {
		switch ( $field['type'] ) {
			case 'textarea':
				return mb_substr( sanitize_textarea_field( (string) $value ), 0, self::MAX_TEXTAREA );
			case 'email':
				return sanitize_email( (string) $value );
			case 'checkbox':
				return empty( $value ) ? '' : '1';
			case 'multiselect':
			case 'checkboxes':
				return array_map( 'sanitize_text_field', array_map( 'strval', (array) $value ) );
			default:
				if ( is_array( $value ) ) {
					return '';
				}
				return mb_substr( sanitize_text_field( (string) $value ), 0, self::MAX_TEXT );
		}
	}

	/**
	 * Type validation. Returns an error message or ''.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @return string
	 */
	private function validate_value( $value, array $field ) {
		$label = '<strong>' . esc_html( wp_strip_all_tags( $field['label'] ) ) . '</strong>';
		switch ( $field['type'] ) {
			case 'email':
				if ( ! is_email( $value ) ) {
					/* translators: %s: field label. */
					return sprintf( __( '%s is not a valid email address.', 'brainlessitc-request-product-quote-for-woocommerce' ), $label );
				}
				break;
			case 'tel':
				if ( ! \WC_Validation::is_phone( $value ) ) {
					/* translators: %s: field label. */
					return sprintf( __( '%s is not a valid phone number.', 'brainlessitc-request-product-quote-for-woocommerce' ), $label );
				}
				break;
			case 'number':
				if ( ! is_numeric( $value ) ) {
					/* translators: %s: field label. */
					return sprintf( __( '%s must be a number.', 'brainlessitc-request-product-quote-for-woocommerce' ), $label );
				}
				break;
			case 'date':
				$date = \DateTime::createFromFormat( 'Y-m-d', (string) $value );
				if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
					/* translators: %s: field label. */
					return sprintf( __( '%s is not a valid date.', 'brainlessitc-request-product-quote-for-woocommerce' ), $label );
				}
				break;
			case 'select':
			case 'radio':
				$options = isset( $field['options'] ) ? array_map( 'strval', array_keys( (array) $field['options'] ) ) : array();
				if ( $options && ! in_array( (string) $value, $options, true ) ) {
					/* translators: %s: field label. */
					return sprintf( __( '%s has an invalid value.', 'brainlessitc-request-product-quote-for-woocommerce' ), $label );
				}
				break;
		}
		return '';
	}

	/**
	 * Human readable stored value.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @return string
	 */
	private function display_value( $value, array $field ) {
		if ( in_array( $field['type'], array( 'select', 'radio' ), true ) && isset( $field['options'][ $value ] ) ) {
			return wp_strip_all_tags( (string) $field['options'][ $value ] );
		}
		if ( 'checkbox' === $field['type'] ) {
			return '1' === $value ? __( 'Yes', 'brainlessitc-request-product-quote-for-woocommerce' ) : __( 'No', 'brainlessitc-request-product-quote-for-woocommerce' );
		}
		if ( is_array( $value ) ) {
			return implode( ', ', $value );
		}
		return (string) $value;
	}
}
