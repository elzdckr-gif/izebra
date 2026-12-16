<?php
/**
 * Email Order Details — Clean rounded card container in Aqua Splash.
 */
defined( 'ABSPATH' ) || exit;

$text_align = is_rtl() ? 'right' : 'left';

do_action( 'woocommerce_email_before_order_table', $order, $sent_to_admin, $plain_text, $email );
?>
<h2 style="color:#111827;font-size:17px;font-weight:700;margin:20px 0 10px;">
	<?php
	if ( $sent_to_admin ) {
		$before = '<a class="link" href="' . esc_url( $order->get_edit_order_url() ) . '" style="color:#008B99;">';
		$after  = '</a>';
	} else {
		$before = '';
		$after  = '';
	}
	echo wp_kses_post( $before . sprintf( __( '[Order #%s]', 'woocommerce' ) . $after . ' (<time datetime="%s">%s</time>)', $order->get_order_number(), $order->get_date_created()->format( 'c' ), wc_format_datetime( $order->get_date_created() ) ) );
	?>
</h2>

<div style="margin-bottom:24px;border:1px solid #E5E7EB;border-radius:10px;overflow:hidden;width:100%;max-width:100%;">
	<table class="td iz-email-items-table" cellspacing="0" cellpadding="10" style="width:100%;max-width:100%;table-layout:fixed;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;border-collapse:collapse;border:0;" width="100%" border="0">
		<colgroup>
			<col style="width:58%;" />
			<col style="width:14%;" />
			<col style="width:28%;" />
		</colgroup>
		<thead>
			<tr>
				<th class="td" scope="col" width="58%" style="width:58%;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:14px;text-align:<?php echo esc_attr( $text_align ); ?>;background-color:#F6F8FA;color:#111827;padding:11px 12px;border:0;border-bottom:1px solid #E5E7EB;word-break:break-all;overflow-wrap:anywhere;"><?php esc_html_e( 'Product', 'woocommerce' ); ?></th>
				<th class="td" scope="col" width="14%" style="width:14%;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:14px;text-align:right !important;background-color:#F6F8FA;color:#111827;padding:11px 10px;border:0;border-bottom:1px solid #E5E7EB;word-break:break-word;overflow-wrap:anywhere;"><?php esc_html_e( 'Quantity', 'woocommerce' ); ?></th>
				<th class="td" scope="col" width="28%" style="width:28%;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:14px;text-align:right;background-color:#F6F8FA;color:#111827;padding:11px 12px;border:0;border-bottom:1px solid #E5E7EB;word-break:break-word;overflow-wrap:anywhere;"><?php esc_html_e( 'Price', 'woocommerce' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php
			echo wc_get_email_order_items( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				$order,
				array(
					'show_sku'      => $sent_to_admin,
					'show_image'    => false,
					'image_size'    => array( 32, 32 ),
					'plain_text'    => $plain_text,
					'sent_to_admin' => $sent_to_admin,
				)
			);
			?>
		</tbody>
	</table>
	<table class="td iz-email-totals-table" cellspacing="0" cellpadding="10" style="width:100%;max-width:100%;table-layout:fixed;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;border-collapse:collapse;border:0;" width="100%" border="0">
		<colgroup>
			<col style="width:55%;" />
			<col style="width:45%;" />
		</colgroup>
		<tbody>
			<?php
			$item_totals = $order->get_order_item_totals();
			if ( $item_totals ) {
				foreach ( $item_totals as $total ) {
					$is_total_row = ( strpos( mb_strtolower( (string) $total['label'], 'UTF-8' ), 'suma' ) !== false || strpos( mb_strtolower( (string) $total['label'], 'UTF-8' ), 'razem' ) !== false || strpos( mb_strtolower( (string) $total['label'], 'UTF-8' ), 'total' ) !== false );
					?>
					<tr>
						<th class="td" scope="row" width="55%" style="width:55%;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:14px;text-align:<?php echo esc_attr( $text_align ); ?>;padding:10px 12px;border:0;border-top:1px solid #E5E7EB;word-break:break-word;overflow-wrap:anywhere;<?php echo $is_total_row ? 'background-color:#F0FAFB;color:#111827;font-weight:700;' : 'color:#4B5563;'; ?>">
							<?php echo wp_kses_post( $total['label'] ); ?>
						</th>
						<td class="td" width="45%" style="width:45%;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:14px;text-align:right !important;padding:10px 12px;border:0;border-top:1px solid #E5E7EB;white-space:normal;word-break:break-all;overflow-wrap:anywhere;<?php echo $is_total_row ? 'background-color:#F0FAFB;color:#008B99;font-weight:800;font-size:15px;' : 'color:#111827;font-weight:600;'; ?>">
							<?php echo wp_kses_post( $total['value'] ); ?>
						</td>
					</tr>
					<?php
				}
			}
			if ( $order->get_customer_note() ) {
				?>
				<tr>
					<th class="td" scope="row" width="55%" style="width:55%;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:14px;text-align:<?php echo esc_attr( $text_align ); ?>;padding:10px 12px;border:0;border-top:1px solid #E5E7EB;color:#4B5563;word-break:break-word;overflow-wrap:anywhere;"><?php esc_html_e( 'Note:', 'woocommerce' ); ?></th>
					<td class="td" width="45%" style="width:45%;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;font-size:14px;text-align:<?php echo esc_attr( $text_align ); ?>;padding:10px 12px;border:0;border-top:1px solid #E5E7EB;color:#111827;word-break:break-all;overflow-wrap:anywhere;"><?php echo wp_kses_post( nl2br( wptexturize( $order->get_customer_note() ) ) ); ?></td>
				</tr>
				<?php
			}
			?>
		</tbody>
	</table>
</div>

<?php do_action( 'woocommerce_email_after_order_table', $order, $sent_to_admin, $plain_text, $email ); ?>
