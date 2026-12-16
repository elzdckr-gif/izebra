<?php
/**
 * Email Order Items — Aqua Splash.
 * Quantity and price columns are right-aligned (with right padding), product column is left-aligned.
 * Empty meta rows ("• :") are removed by the iz_child_clean_item_meta filter in functions.php.
 *
 * @package WooCommerce\Templates\Emails
 * @version 11.2.0
 */

defined( 'ABSPATH' ) || exit;

$ff   = "font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:14px;line-height:1.5;color:#1F2937;";
$cell = $ff . 'vertical-align:top;padding:12px 14px;border:0;border-bottom:1px solid #E5E7EB;';

foreach ( $items as $item_id => $item ) :
	$product       = $item->get_product();
	$sku           = '';
	$purchase_note = '';
	$image         = '';

	if ( ! apply_filters( 'woocommerce_order_item_visible', true, $item ) ) {
		continue;
	}

	if ( is_object( $product ) ) {
		$sku           = $product->get_sku();
		$purchase_note = $product->get_purchase_note();
		$image         = $product->get_image( $image_size );
	}

	$order_item_class = apply_filters( 'woocommerce_order_item_class', 'order_item', $item, $order );
	?>
	<tr class="<?php echo esc_attr( $order_item_class ); ?>">
		<td class="td" width="58%" style="<?php echo esc_attr( $cell ); ?>width:58%;text-align:left;word-wrap:break-word;word-break:break-all;overflow-wrap:anywhere;">
			<?php
			if ( $show_image ) {
				echo wp_kses_post( apply_filters( 'woocommerce_order_item_thumbnail', $image, $item ) );
			}

			echo '<strong style="color:#111827;">' . wp_kses_post( apply_filters( 'woocommerce_order_item_name', $item->get_name(), $item, false ) ) . '</strong>';

			if ( $show_sku && $sku ) {
				echo wp_kses_post( ' (#' . $sku . ')' );
			}

			do_action( 'woocommerce_order_item_meta_start', $item_id, $item, $order, $plain_text );

			$iz_meta = wc_display_item_meta(
				$item,
				array(
					'before'       => '<div style="margin:6px 0 0;font-size:13px;color:#4B5563;word-break:break-all;overflow-wrap:anywhere;">',
					'after'        => '</div>',
					'separator'    => '<br>',
					'echo'         => false,
					'label_before' => '<strong style="color:#111827;">',
					'label_after'  => ':</strong> ',
				)
			);
			$iz_meta_safe = wp_kses_post( str_replace( array( '<p>', '</p>' ), '', (string) $iz_meta ) );
			if ( function_exists( 'iz_child_insert_url_wbr' ) ) {
				$iz_meta_safe = iz_child_insert_url_wbr( $iz_meta_safe );
			}
			echo $iz_meta_safe; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			do_action( 'woocommerce_order_item_meta_end', $item_id, $item, $order, $plain_text );
			?>
		</td>
		<td class="td" width="14%" style="<?php echo esc_attr( $cell ); ?>width:14%;text-align:right !important;padding:12px 10px;white-space:nowrap;word-break:break-word;overflow-wrap:anywhere;">
			<?php
			$qty          = $item->get_quantity();
			$refunded_qty = $order->get_qty_refunded_for_item( $item_id );

			if ( $refunded_qty ) {
				$qty_display = '<del>' . esc_html( $qty ) . '</del> <ins>' . esc_html( $qty - ( $refunded_qty * -1 ) ) . '</ins>';
			} else {
				$qty_display = esc_html( $qty );
			}
			echo wp_kses_post( apply_filters( 'woocommerce_email_order_item_quantity', $qty_display, $item ) );
			?>
		</td>
		<td class="td" width="28%" style="<?php echo esc_attr( $cell ); ?>width:28%;text-align:right !important;padding:12px 12px;white-space:nowrap;font-weight:700;color:#111827;word-break:break-word;overflow-wrap:anywhere;">
			<?php echo wp_kses_post( $order->get_formatted_line_subtotal( $item ) ); ?>
		</td>
	</tr>
	<?php

	if ( $show_purchase_note && $purchase_note ) {
		?>
		<tr>
			<td colspan="3" style="<?php echo esc_attr( $ff ); ?>vertical-align:middle;text-align:left;">
				<?php echo wp_kses_post( wpautop( do_shortcode( $purchase_note ) ) ); ?>
			</td>
		</tr>
		<?php
	}
endforeach;
