<?php
/**
 * Quote list (basket) table.
 *
 * Override: yourtheme/brainlessitc-request-product-quote-for-woocommerce/quote/basket.php
 *
 * @package BrainlessITC\RequestAQuote
 * @version 1.0.0
 *
 * @var array[]                             $items       Basket items (key, product, quantity, variation, meta).
 * @var \BrainlessITC\RequestAQuote\Basket $basket      Basket.
 * @var bool                                $show_prices Show prices.
 * @var float|null                          $total       Estimated total.
 * @var string                              $nonce       Basket nonce.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template file: variables are local to wc_get_template(); woocommerce_* hooks are WooCommerce's own.

$has_prices = false;
foreach ( $items as $item ) {
	if ( null !== $basket->display_price( $item['product'] ) ) {
		$has_prices = true;
		break;
	}
}
?>
<div class="blraq-basket" data-nonce="<?php echo esc_attr( $nonce ); ?>">
	<form class="blraq-basket-form" method="post" action="<?php echo esc_url( blraq_get_quote_page_url() ); ?>">
		<table class="shop_table shop_table_responsive blraq-basket-table">
			<thead>
				<tr>
					<th class="product-thumbnail"><span class="screen-reader-text"><?php esc_html_e( 'Image', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></span></th>
					<th class="product-name"><?php esc_html_e( 'Product', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></th>
					<?php if ( $has_prices ) : ?>
						<th class="product-price"><?php esc_html_e( 'Price', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></th>
					<?php endif; ?>
					<th class="product-quantity"><?php esc_html_e( 'Quantity', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></th>
					<?php if ( $has_prices ) : ?>
						<th class="product-subtotal"><?php esc_html_e( 'Subtotal', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></th>
					<?php endif; ?>
					<th class="product-remove"><span class="screen-reader-text"><?php esc_html_e( 'Remove item', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $items as $key => $item ) :
					/** @var WC_Product $product */
					$product   = $item['product'];
					$permalink = $product->is_visible() ? $product->get_permalink() : '';
					$price     = $basket->display_price( $product );
					$remove    = add_query_arg(
						array(
							'blraq_remove_item' => $key,
							'_wpnonce'          => $nonce,
						),
						blraq_get_quote_page_url()
					);
					?>
					<tr class="blraq-basket-item" data-key="<?php echo esc_attr( $key ); ?>">
						<td class="product-thumbnail">
							<?php
							$thumbnail = $product->get_image( 'woocommerce_gallery_thumbnail' );
							echo $permalink ? '<a href="' . esc_url( $permalink ) . '">' . wp_kses_post( $thumbnail ) . '</a>' : wp_kses_post( $thumbnail );
							?>
						</td>
						<td class="product-name" data-title="<?php esc_attr_e( 'Product', 'brainlessitc-request-product-quote-for-woocommerce' ); ?>">
							<?php
							$parent = $item['variation_id'] ? wc_get_product( $item['product_id'] ) : null;
							$name   = $parent ? $parent->get_name() : $product->get_name();
							echo $permalink ? '<a href="' . esc_url( $permalink ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name );
							$attributes = blraq_format_item_variation( $item );
							if ( '' !== $attributes ) {
								echo '<div class="blraq-item-attributes">' . wp_kses_post( $attributes ) . '</div>';
							}
							if ( $product->get_sku() ) {
								echo '<div class="blraq-item-sku">' . esc_html__( 'SKU:', 'brainlessitc-request-product-quote-for-woocommerce' ) . ' ' . esc_html( $product->get_sku() ) . '</div>';
							}
							/**
							 * Fires after the product name in the quote list (add-ons add inputs here).
							 *
							 * @param array  $item Item.
							 * @param string $key  Item key.
							 */
							do_action( 'blraq_basket_item_after_name', $item, $key );
							?>
						</td>
						<?php if ( $has_prices ) : ?>
							<td class="product-price" data-title="<?php esc_attr_e( 'Price', 'brainlessitc-request-product-quote-for-woocommerce' ); ?>">
								<?php echo null === $price ? '&ndash;' : wp_kses_post( wc_price( $price ) ); ?>
							</td>
						<?php endif; ?>
						<td class="product-quantity" data-title="<?php esc_attr_e( 'Quantity', 'brainlessitc-request-product-quote-for-woocommerce' ); ?>">
							<?php
							if ( $product->is_sold_individually() ) {
								echo '1 <input type="hidden" name="blraq_qty[' . esc_attr( $key ) . ']" value="1" />';
							} else {
								woocommerce_quantity_input(
									array(
										'input_name'   => 'blraq_qty[' . $key . ']',
										'input_value'  => $item['quantity'],
										'min_value'    => 1,
										'max_value'    => '',
										'product_name' => $product->get_name(),
										'classes'      => array( 'input-text', 'qty', 'text', 'blraq-qty' ),
									),
									$product
								);
							}
							?>
						</td>
						<?php if ( $has_prices ) : ?>
							<td class="product-subtotal" data-title="<?php esc_attr_e( 'Subtotal', 'brainlessitc-request-product-quote-for-woocommerce' ); ?>">
								<?php echo null === $price ? '&ndash;' : wp_kses_post( wc_price( $price * (float) $item['quantity'] ) ); ?>
							</td>
						<?php endif; ?>
						<td class="product-remove">
							<a href="<?php echo esc_url( $remove ); ?>" class="remove blraq-remove" data-key="<?php echo esc_attr( $key ); ?>" aria-label="<?php /* translators: %s: product name. */ echo esc_attr( sprintf( __( 'Remove %s from quote', 'brainlessitc-request-product-quote-for-woocommerce' ), wp_strip_all_tags( $product->get_name() ) ) ); ?>">&times;</a>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
			<?php if ( $has_prices && null !== $total ) : ?>
				<tfoot>
					<tr class="blraq-basket-total">
						<th colspan="4" scope="row"><?php esc_html_e( 'Estimated total', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></th>
						<td colspan="2" data-title="<?php esc_attr_e( 'Estimated total', 'brainlessitc-request-product-quote-for-woocommerce' ); ?>"><?php echo wp_kses_post( wc_price( $total ) ); ?></td>
					</tr>
				</tfoot>
			<?php endif; ?>
		</table>
		<div class="blraq-basket-actions">
			<a class="button blraq-continue" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>"><?php esc_html_e( 'Continue shopping', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></a>
			<input type="hidden" name="_blraq_basket_nonce" value="<?php echo esc_attr( $nonce ); ?>" />
			<button type="submit" class="button blraq-update" name="blraq_update_basket" value="1"><?php esc_html_e( 'Update quote list', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></button>
		</div>
		<?php if ( $has_prices ) : ?>
			<p class="blraq-price-note"><?php esc_html_e( 'Prices are indicative. Your final price will be confirmed in our quote.', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></p>
		<?php endif; ?>
	</form>
</div>
