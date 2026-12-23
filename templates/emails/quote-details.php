<?php
/**
 * Customer details submitted with a quote (HTML emails).
 *
 * Override: yourtheme/brainlessitc-request-product-quote-for-woocommerce/emails/quote-details.php
 *
 * @package BrainlessITC\RequestAQuote
 * @version 1.0.0
 *
 * @var \BrainlessITC\RequestAQuote\Quote\Quote $quote         Quote.
 * @var bool                                    $sent_to_admin Admin email (file links are admin-only).
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template file: variables are local to wc_get_template(); woocommerce_* hooks are WooCommerce's own.

$sent_to_admin = ! empty( $sent_to_admin );

$fields = array_filter(
	$quote->get_form_data(),
	static function ( $field ) {
		return is_array( $field ) && isset( $field['value'] ) && '' !== (string) $field['value'] && ( ! isset( $field['type'] ) || 'system' !== $field['type'] );
	}
);
if ( empty( $fields ) ) {
	return;
}
?>
<h2><?php esc_html_e( 'Customer details', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></h2>
<table class="td blraq-quote-details" cellspacing="0" cellpadding="6" border="1" style="width:100%;border-collapse:collapse;border:1px solid #e5e5e5;margin:0 0 24px;">
	<tbody>
		<?php foreach ( $fields as $field ) : ?>
			<tr>
				<th class="td" scope="row" style="text-align:left;vertical-align:top;border:1px solid #e5e5e5;padding:12px;width:35%;"><?php echo esc_html( $field['label'] ); ?></th>
				<td class="td" style="text-align:left;vertical-align:top;border:1px solid #e5e5e5;padding:12px;">
					<?php
					if ( isset( $field['type'] ) && 'email' === $field['type'] ) {
						echo '<a href="' . esc_url( 'mailto:' . $field['value'] ) . '">' . esc_html( $field['value'] ) . '</a>';
					} elseif ( isset( $field['type'] ) && 'tel' === $field['type'] ) {
						echo '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $field['value'] ) ) . '">' . esc_html( $field['value'] ) . '</a>';
					} elseif ( $sent_to_admin && isset( $field['type'] ) && 'file' === $field['type'] && ! empty( $field['url'] ) ) {
						echo '<a href="' . esc_url( $field['url'] ) . '">' . esc_html( $field['value'] ) . '</a>';
					} else {
						echo nl2br( esc_html( $field['value'] ) );
					}
					?>
				</td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>
