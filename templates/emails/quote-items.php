<?php
/**
 * Quote items table (emails + received page).
 *
 * Override: yourtheme/brainlessitc-request-product-quote-for-woocommerce/emails/quote-items.php
 *
 * @package BrainlessITC\RequestAQuote
 * @version 1.0.0
 *
 * @var \BrainlessITC\RequestAQuote\Quote\Quote $quote         Quote.
 * @var bool                                    $show_prices   Show prices.
 * @var bool                                    $sent_to_admin Admin context (always shows prices).
 * @var string                                  $context       email|received|account.
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template file: variables are local to wc_get_template(); woocommerce_* hooks are WooCommerce's own.

$sent_to_admin = ! empty( $sent_to_admin );
$context       = isset( $context ) ? $context : 'email';
$show_prices   = $sent_to_admin || ! empty( $show_prices );
$currency      = $quote->get_currency();
$is_email      = 'email' === $context;
$rows          = array();
$has_price     = false;

foreach ( $quote->get_items() as $item ) {
	$product = wc_get_product( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] );
	$price   = $item['price'];
	if ( ! $sent_to_admin && ( ! $show_prices || ( $product && blraq()->products->hides_price( $product ) ) ) ) {
		$price = null;
	}
	/**
	 * Filter the unit price displayed for a quote line (null hides it).
	 *
	 * @param float|null                              $price         Price.
	 * @param array                                   $item          Item.
	 * @param \BrainlessITC\RequestAQuote\Quote\Quote $quote         Quote.
	 * @param bool                                    $sent_to_admin Admin context.
	 */
	$price = apply_filters( 'blraq_display_item_price', $price, $item, $quote, $sent_to_admin );
	if ( null !== $price ) {
		$has_price = true;
	}
	$rows[] = array(
		'item'    => $item,
		'product' => $product,
		'price'   => $price,
	);
}

$total = null;
foreach ( $rows as $row ) {
	if ( null !== $row['price'] ) {
		$total = (float) $total + (float) $row['price'] * (float) $row['item']['quantity'];
	}
}

/**
 * Filter the totals rows below the items: array of [label, value(HTML)].
 *
 * @param array                                   $totals        Rows.
 * @param \BrainlessITC\RequestAQuote\Quote\Quote $quote         Quote.
 * @param float|null                              $total         Sum of displayed line totals.
 * @param bool                                    $sent_to_admin Admin context.
 */
$totals = apply_filters(
	'blraq_quote_totals_rows',
	$has_price && null !== $total ? array(
		'total' => array(
			'label' => __( 'Estimated total', 'brainlessitc-request-product-quote-for-woocommerce' ),
			'value' => wc_price( $total, array( 'currency' => $currency ) ),
		),
	) : array(),
	$quote,
	$total,
	$sent_to_admin
);

// Inline styles for email clients only; escaped where they are printed.
$cell_style  = $is_email ? 'text-align:left;vertical-align:middle;border:1px solid #e5e5e5;padding:12px;' : '';
$table_style = $is_email ? 'width:100%;border-collapse:collapse;border:1px solid #e5e5e5;margin:0 0 24px;' : '';
?>
<table class="td shop_table blraq-quote-items" style="<?php echo esc_attr( $table_style ); ?>"<?php if ( $is_email ) : ?> cellspacing="0" cellpadding="6" border="1"<?php endif; ?>>
	<thead>
		<tr>
			<th class="td" scope="col" style="<?php echo esc_attr( $cell_style ); ?>"><?php esc_html_e( 'Product', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></th>
			<th class="td" scope="col" style="<?php echo esc_attr( $cell_style ); ?>"><?php esc_html_e( 'Quantity', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></th>
			<?php if ( $has_price ) : ?>
				<th class="td" scope="col" style="<?php echo esc_attr( $cell_style ); ?>"><?php esc_html_e( 'Price', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></th>
				<th class="td" scope="col" style="<?php echo esc_attr( $cell_style ); ?>"><?php esc_html_e( 'Subtotal', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></th>
			<?php endif; ?>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( $rows as $row ) : ?>
			<?php $item = $row['item']; ?>
			<tr>
				<td class="td" style="<?php echo esc_attr( $cell_style ); ?>">
					<?php
					$link = $row['product'] && ! $sent_to_admin && $row['product']->is_visible() ? $row['product']->get_permalink() : '';
					if ( $sent_to_admin && $item['product_id'] && current_user_can( 'edit_post', $item['product_id'] ) ) {
						$link = get_edit_post_link( $item['product_id'], 'raw' );
					}
					echo $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $item['name'] ) . '</a>' : esc_html( $item['name'] );
					$attributes = blraq_format_item_variation( $item );
					if ( '' !== $attributes ) {
						echo '<br /><small>' . wp_kses_post( $attributes ) . '</small>';
					}
					if ( $item['sku'] ) {
						echo '<br /><small>' . esc_html__( 'SKU:', 'brainlessitc-request-product-quote-for-woocommerce' ) . ' ' . esc_html( $item['sku'] ) . '</small>';
					}
					/**
					 * Fires after an item name in quote tables.
					 *
					 * @param array                                   $item          Item.
					 * @param \BrainlessITC\RequestAQuote\Quote\Quote $quote         Quote.
					 * @param bool                                    $sent_to_admin Admin.
					 */
					do_action( 'blraq_quote_item_meta', $item, $quote, $sent_to_admin );
					?>
				</td>
				<td class="td" style="<?php echo esc_attr( $cell_style ); ?>"><?php echo esc_html( wc_stock_amount( $item['quantity'] ) ); ?></td>
				<?php if ( $has_price ) : ?>
					<td class="td" style="<?php echo esc_attr( $cell_style ); ?>"><?php echo null === $row['price'] ? '&ndash;' : wp_kses_post( wc_price( $row['price'], array( 'currency' => $currency ) ) ); ?></td>
					<td class="td" style="<?php echo esc_attr( $cell_style ); ?>"><?php echo null === $row['price'] ? '&ndash;' : wp_kses_post( wc_price( $row['price'] * (float) $item['quantity'], array( 'currency' => $currency ) ) ); ?></td>
				<?php endif; ?>
			</tr>
		<?php endforeach; ?>
	</tbody>
	<?php if ( $totals ) : ?>
		<tfoot>
			<?php foreach ( $totals as $key => $total_row ) : ?>
				<tr class="blraq-total-<?php echo esc_attr( $key ); ?>">
					<th class="td" scope="row" colspan="<?php echo esc_attr( $has_price ? 3 : 1 ); ?>" style="<?php echo esc_attr( $cell_style ); ?>"><?php echo esc_html( $total_row['label'] ); ?></th>
					<td class="td" style="<?php echo esc_attr( $cell_style ); ?>"><?php echo wp_kses_post( $total_row['value'] ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tfoot>
	<?php endif; ?>
</table>
