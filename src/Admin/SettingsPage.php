<?php
/**
 * Settings page (schema driven, tabbed).
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Admin;

use BrainlessITC\RequestAQuote\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Renders and saves Settings::schema(). Each field can target its own option
 * (key `option`), which is how the Pro add-on keeps its settings separate.
 */
class SettingsPage {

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
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'admin_post_blraq_save_settings', array( $this, 'save' ) );
	}

	/**
	 * Current tab key.
	 *
	 * @param array $schema Schema.
	 * @return string
	 */
	private function current_tab( array $schema ) {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $schema[ $tab ] ) ? $tab : (string) key( $schema );
	}

	/**
	 * Stored value of a field.
	 *
	 * @param array $field Field.
	 * @return mixed
	 */
	private function value( array $field ) {
		$option = isset( $field['option'] ) ? $field['option'] : Settings::OPTION;
		if ( Settings::OPTION === $option ) {
			return $this->settings->get( $field['id'], isset( $field['default'] ) ? $field['default'] : '' );
		}
		$stored = get_option( $option, array() );
		if ( is_array( $stored ) && array_key_exists( $field['id'], $stored ) ) {
			return $stored[ $field['id'] ];
		}
		return isset( $field['default'] ) ? $field['default'] : '';
	}

	/**
	 * Render the page.
	 */
	public function render() {
		if ( ! current_user_can( Admin::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to manage quote settings.', 'brainlessitc-request-product-quote-for-woocommerce' ) );
		}
		$schema  = $this->settings->schema();
		$current = $this->current_tab( $schema );
		$tab     = $schema[ $current ];
		?>
		<div class="wrap blraq-wrap blraq-settings">
			<h1><?php esc_html_e( 'Quote Settings', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></h1>
			<nav class="nav-tab-wrapper woo-nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Settings sections', 'brainlessitc-request-product-quote-for-woocommerce' ); ?>">
				<?php foreach ( $schema as $key => $item ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::SETTINGS_SLUG . '&tab=' . $key ) ); ?>" class="nav-tab <?php echo $key === $current ? 'nav-tab-active' : ''; ?>" <?php echo $key === $current ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $item['label'] ); ?></a>
				<?php endforeach; ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=email' ) ); ?>" class="nav-tab"><?php esc_html_e( 'Emails', 'brainlessitc-request-product-quote-for-woocommerce' ); ?> <span class="dashicons dashicons-external" aria-hidden="true"></span></a>
			</nav>

			<div class="blraq-settings-layout">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="blraq-settings-form">
					<input type="hidden" name="action" value="blraq_save_settings" />
					<input type="hidden" name="tab" value="<?php echo esc_attr( $current ); ?>" />
					<?php wp_nonce_field( 'blraq_save_settings_' . $current ); ?>

					<?php if ( ! empty( $tab['render'] ) && is_callable( $tab['render'] ) ) : ?>
						<?php call_user_func( $tab['render'], $this ); ?>
					<?php else : ?>
						<?php foreach ( (array) $tab['sections'] as $section_key => $section ) : ?>
							<div class="blraq-section blraq-section--<?php echo esc_attr( $section_key ); ?>">
								<?php if ( ! empty( $section['title'] ) ) : ?>
									<h2><?php echo esc_html( $section['title'] ); ?></h2>
								<?php endif; ?>
								<?php if ( ! empty( $section['desc'] ) ) : ?>
									<p><?php echo wp_kses_post( $section['desc'] ); ?></p>
								<?php endif; ?>
								<table class="form-table" role="presentation">
									<tbody>
										<?php foreach ( (array) $section['fields'] as $field ) : ?>
											<?php $this->render_field( $field ); ?>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>

					<?php if ( empty( $tab['hide_save'] ) ) : ?>
						<?php submit_button( __( 'Save changes', 'brainlessitc-request-product-quote-for-woocommerce' ) ); ?>
					<?php endif; ?>
				</form>

				<?php if ( ! defined( 'BLRAQ_PRO_VERSION' ) ) : ?>
					<aside class="blraq-upsell" aria-label="<?php esc_attr_e( 'Pro features', 'brainlessitc-request-product-quote-for-woocommerce' ); ?>">
						<h2><?php esc_html_e( 'Do more with Pro', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></h2>
						<ul>
							<li><?php esc_html_e( 'Send priced proposals with discounts and shipping', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></li>
							<li><?php esc_html_e( 'Customers accept online and pay — quote becomes an order', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></li>
							<li><?php esc_html_e( 'PDF quotes attached to emails', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></li>
							<li><?php esc_html_e( 'Rules by user role, category and stock status', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></li>
							<li><?php esc_html_e( 'Form builder with file uploads', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></li>
							<li><?php esc_html_e( 'Quotes in My Account, expiry & reminders', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></li>
						</ul>
						<a class="button" href="<?php echo esc_url( Admin::upgrade_url() ); ?>"><?php esc_html_e( 'See Pro features', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></a>
					</aside>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a field row.
	 *
	 * @param array $field Field.
	 */
	public function render_field( array $field ) {
		$field = wp_parse_args(
			$field,
			array(
				'id'          => '',
				'type'        => 'text',
				'label'       => '',
				'desc'        => '',
				'options'     => array(),
				'class'       => '',
				'placeholder' => '',
			)
		);
		$value = $this->value( $field );
		$name  = 'blraq[' . $field['id'] . ']';
		$id    = 'blraq_' . $field['id'];

		if ( 'custom' === $field['type'] ) {
			echo '<tr class="blraq-row blraq-row--custom"><td colspan="2">';
			if ( isset( $field['render'] ) && is_callable( $field['render'] ) ) {
				call_user_func( $field['render'], $value, $field, $name );
			}
			echo '</td></tr>';
			return;
		}

		if ( 'heading' === $field['type'] ) {
			echo '<tr class="blraq-row blraq-row--heading"><th colspan="2"><h3>' . esc_html( $field['label'] ) . '</h3>' . ( $field['desc'] ? '<p class="description">' . wp_kses_post( $field['desc'] ) . '</p>' : '' ) . '</th></tr>';
			return;
		}

		echo '<tr class="blraq-row blraq-row--' . esc_attr( $field['type'] ) . ' blraq-field-' . esc_attr( $field['id'] ) . '">';
		echo '<th scope="row">' . ( 'checkbox' === $field['type'] ? esc_html( $field['label'] ) : '<label for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>' ) . '</th><td>';

		switch ( $field['type'] ) {
			case 'checkbox':
				printf(
					'<label for="%1$s"><input type="hidden" name="%2$s" value="no" /><input type="checkbox" id="%1$s" name="%2$s" value="yes" %3$s /> %4$s</label>',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( 'yes', $value, false ),
					wp_kses_post( $field['desc'] )
				);
				$field['desc'] = '';
				break;
			case 'textarea':
				printf( '<textarea id="%1$s" name="%2$s" rows="4" class="large-text" placeholder="%3$s">%4$s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_attr( $field['placeholder'] ), esc_textarea( (string) $value ) );
				break;
			case 'select':
				printf( '<select id="%1$s" name="%2$s" class="%3$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( $field['class'] ) );
				foreach ( (array) $field['options'] as $key => $label ) {
					printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( (string) $key ), selected( (string) $value, (string) $key, false ), esc_html( $label ) );
				}
				echo '</select>';
				break;
			case 'multiselect':
				printf( '<select id="%1$s" name="%2$s[]" multiple="multiple" class="%3$s" data-placeholder="%4$s" style="min-width:350px">', esc_attr( $id ), esc_attr( $name ), esc_attr( $field['class'] ? $field['class'] : 'wc-enhanced-select' ), esc_attr( $field['placeholder'] ) );
				foreach ( (array) $field['options'] as $key => $label ) {
					printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( (string) $key ), selected( in_array( (string) $key, array_map( 'strval', (array) $value ), true ), true, false ), esc_html( $label ) );
				}
				echo '</select>';
				break;
			case 'number':
				printf(
					'<input type="number" id="%1$s" name="%2$s" value="%3$s" class="small-text" min="%4$s" max="%5$s" step="%6$s" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					esc_attr( isset( $field['min'] ) ? (string) $field['min'] : '' ),
					esc_attr( isset( $field['max'] ) ? (string) $field['max'] : '' ),
					esc_attr( isset( $field['step'] ) ? (string) $field['step'] : '1' )
				);
				break;
			case 'color':
				printf( '<input type="text" id="%1$s" name="%2$s" value="%3$s" class="blraq-color" data-default-color="%4$s" />', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ), esc_attr( isset( $field['default'] ) ? (string) $field['default'] : '' ) );
				break;
			case 'password':
				printf( '<input type="password" id="%1$s" name="%2$s" value="%3$s" class="regular-text" autocomplete="new-password" />', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				break;
			default:
				printf(
					'<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" class="regular-text %5$s" placeholder="%6$s" />',
					esc_attr( in_array( $field['type'], array( 'email', 'url', 'date' ), true ) ? $field['type'] : 'text' ),
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					esc_attr( $field['class'] ),
					esc_attr( $field['placeholder'] )
				);
		}

		if ( $field['desc'] ) {
			echo '<p class="description">' . wp_kses_post( $field['desc'] ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Save handler.
	 */
	public function save() {
		$schema = $this->settings->schema();
		$tab    = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
		check_admin_referer( 'blraq_save_settings_' . $tab );
		if ( ! current_user_can( Admin::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to manage quote settings.', 'brainlessitc-request-product-quote-for-woocommerce' ), 403 );
		}
		if ( ! isset( $schema[ $tab ] ) ) {
			wp_die( esc_html__( 'Unknown settings section.', 'brainlessitc-request-product-quote-for-woocommerce' ), 400 );
		}

		$updates = array();

		foreach ( (array) $schema[ $tab ]['sections'] as $section ) {
			foreach ( (array) $section['fields'] as $field ) {
				if ( empty( $field['id'] ) || 'heading' === ( isset( $field['type'] ) ? $field['type'] : '' ) ) {
					continue;
				}
				$option = isset( $field['option'] ) ? $field['option'] : Settings::OPTION;

				// Sanitized on read, then validated against the field definition.
				$updates[ $option ][ $field['id'] ] = $this->sanitize( $this->posted_value( $field ), $field );
			}
		}

		foreach ( $updates as $option => $values ) {
			if ( Settings::OPTION === $option ) {
				$this->settings->update( $values );
				continue;
			}
			$stored = get_option( $option, array() );
			$stored = is_array( $stored ) ? $stored : array();
			update_option( $option, array_merge( $stored, $values ) );
		}

		/**
		 * Fires after a settings tab was saved.
		 *
		 * @param string $tab     Tab.
		 * @param array  $updates Saved values per option.
		 */
		do_action( 'blraq_settings_saved', $tab, $updates );

		wp_safe_redirect( admin_url( 'admin.php?page=' . Admin::SETTINGS_SLUG . '&tab=' . $tab . '&blraq_msg=settings' ) );
		exit;
	}

	/**
	 * Read one field from $_POST and sanitize it immediately with a core function
	 * matching the field type ("input" can override: html, text, textarea, url,
	 * urls, list, deep). Nothing unsanitized leaves this method.
	 *
	 * @param array $field Field definition.
	 * @return mixed Sanitized value, or null when the field was not posted.
	 */
	private function posted_value( array $field ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability are verified in save() before this runs.
		$id = (string) $field['id'];
		if ( ! isset( $_POST['blraq'] ) || ! is_array( $_POST['blraq'] ) || ! isset( $_POST['blraq'][ $id ] ) ) {
			return null;
		}

		$type   = isset( $field['type'] ) ? $field['type'] : 'text';
		$filter = isset( $field['input'] ) ? $field['input'] : '';
		if ( '' === $filter ) {
			$map    = array(
				'textarea'    => 'html',
				'url'         => 'url',
				'multiselect' => 'list',
				'custom'      => 'deep',
			);
			$filter = isset( $map[ $type ] ) ? $map[ $type ] : 'text';
		}

		$is_array = is_array( $_POST['blraq'][ $id ] );
		if ( in_array( $filter, array( 'list', 'deep' ), true ) !== $is_array ) {
			return null; // Shape does not match the field definition.
		}

		switch ( $filter ) {
			case 'html':
				$value = wp_kses_post( wp_unslash( $_POST['blraq'][ $id ] ) );
				break;
			case 'url':
				$value = esc_url_raw( wp_unslash( $_POST['blraq'][ $id ] ) );
				break;
			case 'urls':
				// One URL per line; esc_url_raw() per line keeps query strings and %-encoding intact.
				$value = implode( "\n", array_filter( array_map( 'esc_url_raw', preg_split( '/\s*[\r\n]+\s*/', trim( wp_strip_all_tags( wp_unslash( $_POST['blraq'][ $id ] ) ) ) ) ) ) );
				break;
			case 'textarea':
				$value = sanitize_textarea_field( wp_unslash( $_POST['blraq'][ $id ] ) );
				break;
			case 'list':
				$value = array_map( 'sanitize_text_field', wp_unslash( $_POST['blraq'][ $id ] ) );
				break;
			case 'deep':
				$value = map_deep( wp_unslash( $_POST['blraq'][ $id ] ), 'sanitize_textarea_field' );
				break;
			default:
				$value = sanitize_text_field( wp_unslash( $_POST['blraq'][ $id ] ) );
		}
		// phpcs:enable

		return $value;
	}

	/**
	 * Validate an already sanitized value against its field definition.
	 *
	 * @param mixed $raw   Sanitized posted value (null when absent).
	 * @param array $field Field.
	 * @return mixed
	 */
	private function sanitize( $raw, array $field ) {
		$type     = isset( $field['type'] ) ? $field['type'] : 'text';
		$defaults = $this->settings->defaults();
		$default  = isset( $field['default'] ) ? $field['default'] : ( empty( $field['option'] ) && isset( $defaults[ $field['id'] ] ) ? $defaults[ $field['id'] ] : '' );

		if ( isset( $field['sanitize'] ) && is_callable( $field['sanitize'] ) ) {
			return call_user_func( $field['sanitize'], $raw, $field );
		}

		switch ( $type ) {
			case 'checkbox':
				return 'yes' === $raw ? 'yes' : 'no';
			case 'textarea':
				return wp_kses_post( (string) $raw );
			case 'select':
				$raw = (string) $raw;
				return array_key_exists( $raw, (array) $field['options'] ) ? ( is_int( key( (array) $field['options'] ) ) ? (int) $raw : $raw ) : $default;
			case 'multiselect':
				$allowed = array_map( 'strval', array_keys( (array) $field['options'] ) );
				return array_values( array_intersect( array_map( 'strval', (array) $raw ), $allowed ) );
			case 'number':
				$num = is_numeric( $raw ) ? 0 + $raw : ( '' === $default ? 0 : $default );
				if ( isset( $field['min'] ) ) {
					$num = max( $field['min'], $num );
				}
				if ( isset( $field['max'] ) ) {
					$num = min( $field['max'], $num );
				}
				return $num;
			case 'color':
				$color = sanitize_hex_color( (string) $raw );
				return $color ? $color : $default;
			case 'email':
				return sanitize_email( (string) $raw );
			case 'url':
				return esc_url_raw( (string) $raw );
			case 'password':
				return trim( sanitize_text_field( (string) $raw ) );
			default:
				return sanitize_text_field( (string) $raw );
		}
	}
}
