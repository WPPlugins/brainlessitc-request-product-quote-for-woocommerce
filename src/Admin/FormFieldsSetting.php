<?php
/**
 * "Form fields" setting (built-in fields: label, enabled, required).
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Custom settings field renderer/sanitizer.
 */
class FormFieldsSetting {

	/**
	 * Render.
	 *
	 * @param mixed  $value Stored value.
	 * @param array  $field Field.
	 * @param string $name  Input name.
	 */
	public static function render( $value, $field, $name ) {
		unset( $field );
		$value    = is_array( $value ) ? $value : array();
		$defaults = blraq()->form->default_fields();
		?>
		<table class="widefat striped blraq-form-fields-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Field', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Label', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></th>
					<th scope="col" class="blraq-center"><?php esc_html_e( 'Enabled', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></th>
					<th scope="col" class="blraq-center"><?php esc_html_e( 'Required', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $defaults as $key => $def ) : ?>
					<?php
					$locked   = ! empty( $def['locked'] );
					$row      = isset( $value[ $key ] ) && is_array( $value[ $key ] ) ? $value[ $key ] : array();
					$enabled  = $locked || ! isset( $row['enabled'] ) || 'yes' === $row['enabled'];
					$required = $locked || ( isset( $row['required'] ) ? 'yes' === $row['required'] : ! empty( $def['required'] ) );
					$label    = isset( $row['label'] ) ? (string) $row['label'] : '';
					$base     = $name . '[' . $key . ']';
					?>
					<tr>
						<td><code><?php echo esc_html( $key ); ?></code></td>
						<td>
							<label class="screen-reader-text" for="blraq_ff_<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Label', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></label>
							<input type="text" id="blraq_ff_<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $base . '[label]' ); ?>" value="<?php echo esc_attr( $label ); ?>" placeholder="<?php echo esc_attr( $def['label'] ); ?>" class="regular-text" />
						</td>
						<td class="blraq-center">
							<input type="hidden" name="<?php echo esc_attr( $base . '[enabled]' ); ?>" value="<?php echo $locked ? 'yes' : 'no'; ?>" />
							<input type="checkbox" name="<?php echo esc_attr( $base . '[enabled]' ); ?>" value="yes" <?php checked( $enabled ); ?> <?php disabled( $locked ); ?> aria-label="<?php /* translators: %s: field name. */ echo esc_attr( sprintf( __( 'Enable %s', 'brainlessitc-request-product-quote-for-woocommerce' ), $def['label'] ) ); ?>" />
						</td>
						<td class="blraq-center">
							<input type="hidden" name="<?php echo esc_attr( $base . '[required]' ); ?>" value="<?php echo $locked ? 'yes' : 'no'; ?>" />
							<input type="checkbox" name="<?php echo esc_attr( $base . '[required]' ); ?>" value="yes" <?php checked( $required ); ?> <?php disabled( $locked ); ?> aria-label="<?php /* translators: %s: field name. */ echo esc_attr( sprintf( __( 'Require %s', 'brainlessitc-request-product-quote-for-woocommerce' ), $def['label'] ) ); ?>" />
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description">
			<?php esc_html_e( 'The email address is always enabled and required. Leave a label empty to use the default text (translatable).', 'brainlessitc-request-product-quote-for-woocommerce' ); ?>
		</p>
		<?php
	}

	/**
	 * Sanitize.
	 *
	 * @param mixed $raw Raw.
	 * @return array
	 */
	public static function sanitize( $raw ) {
		$raw   = is_array( $raw ) ? $raw : array();
		$clean = array();
		foreach ( blraq()->form->default_fields() as $key => $def ) {
			$row           = isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ? $raw[ $key ] : array();
			$locked        = ! empty( $def['locked'] );
			$clean[ $key ] = array(
				'label'    => isset( $row['label'] ) ? sanitize_text_field( $row['label'] ) : '',
				'enabled'  => $locked || ( isset( $row['enabled'] ) && 'yes' === $row['enabled'] ) ? 'yes' : 'no',
				'required' => $locked || ( isset( $row['required'] ) && 'yes' === $row['required'] ) ? 'yes' : 'no',
			);
		}
		return $clean;
	}
}
