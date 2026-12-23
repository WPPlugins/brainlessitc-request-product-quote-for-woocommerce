<?php
/**
 * Quote request form.
 *
 * Override: yourtheme/brainlessitc-request-product-quote-for-woocommerce/quote/form.php
 *
 * @package BrainlessITC\RequestAQuote
 * @version 1.0.0
 *
 * @var \BrainlessITC\RequestAQuote\Frontend\Form $form   Form.
 * @var array                                     $values Values.
 * @var string                                    $nonce  Nonce.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template file: variables are local to wc_get_template(); woocommerce_* hooks are WooCommerce's own.
?>
<div class="blraq-request">
	<h2 class="blraq-request__title"><?php esc_html_e( 'Your details', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></h2>
	<form class="blraq-request-form woocommerce-form" method="post" action="<?php echo esc_url( blraq_get_quote_page_url() ); ?>" enctype="multipart/form-data" novalidate>
		<?php
		/**
		 * Fires at the start of the request form.
		 */
		do_action( 'blraq_before_form_fields' );
		?>
		<div class="blraq-fields">
			<?php $form->render_fields( $values ); ?>
		</div>
		<input type="hidden" name="_blraq_nonce" value="<?php echo esc_attr( $nonce ); ?>" />
		<p class="form-row blraq-submit-row">
			<button type="submit" class="button alt blraq-submit<?php echo esc_attr( function_exists( 'wc_wp_theme_get_element_class_name' ) && wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ); ?>" name="blraq_submit_quote" value="1">
				<?php echo esc_html( apply_filters( 'blraq_submit_button_text', __( 'Send quote request', 'brainlessitc-request-product-quote-for-woocommerce' ) ) ); ?>
			</button>
		</p>
	</form>
</div>
