<?php
/**
 * Email Addresses — Clean non-italic Aqua Splash address cards.
 */
defined( 'ABSPATH' ) || exit;

$text_align = is_rtl() ? 'right' : 'left';
$address    = $order->get_formatted_billing_address();
$shipping   = $order->get_formatted_shipping_address();
?>
<table id="addresses" cellspacing="0" cellpadding="0" style="width:100%;vertical-align:top;margin-bottom:24px;padding:0;" border="0">
	<tr>
		<td style="text-align:<?php echo esc_attr( $text_align ); ?>;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;border:0;padding:0;" valign="top" width="50%">
			<h2 style="color:#111827;font-size:15px;font-weight:700;margin:0 0 8px;"><?php esc_html_e( 'Billing address', 'woocommerce' ); ?></h2>
			<address class="address" style="font-style:normal;background-color:#F0FAFB;border:1px solid #B2EBF2;border-radius:8px;padding:14px 16px;color:#1F2937;line-height:1.55;">
				<?php echo wp_kses_post( $address ? $address : esc_html__( 'N/A', 'woocommerce' ) ); ?>
				<?php if ( $order->get_billing_phone() ) : ?>
					<br/><?php echo wc_make_phone_clickable( $order->get_billing_phone() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php endif; ?>
				<?php if ( $order->get_billing_email() ) : ?>
					<br/><?php echo esc_html( $order->get_billing_email() ); ?>
				<?php endif; ?>
			</address>
		</td>
		<?php if ( ! wc_ship_to_billing_address_only() && $order->needs_shipping_address() && $shipping ) : ?>
			<td style="width:16px;" width="16"></td>
			<td style="text-align:<?php echo esc_attr( $text_align ); ?>;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;padding:0;" valign="top" width="50%">
				<h2 style="color:#111827;font-size:15px;font-weight:700;margin:0 0 8px;"><?php esc_html_e( 'Shipping address', 'woocommerce' ); ?></h2>
				<address class="address" style="font-style:normal;background-color:#F0FAFB;border:1px solid #B2EBF2;border-radius:8px;padding:14px 16px;color:#1F2937;line-height:1.55;">
					<?php echo wp_kses_post( $shipping ); ?>
					<?php if ( $order->get_shipping_phone() ) : ?>
						<br/><?php echo wc_make_phone_clickable( $order->get_shipping_phone() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php endif; ?>
				</address>
			</td>
		<?php endif; ?>
	</tr>
</table>
