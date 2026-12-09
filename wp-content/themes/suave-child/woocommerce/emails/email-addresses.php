<?php
/**
 * Email Addresses — equal-height Aqua Splash address cards (cell-based so Outlook renders them evenly).
 */
defined( 'ABSPATH' ) || exit;

$text_align = is_rtl() ? 'right' : 'left';
$address    = $order->get_formatted_billing_address();
$shipping   = $order->get_formatted_shipping_address();
$has_ship   = ( ! wc_ship_to_billing_address_only() && $order->needs_shipping_address() && $shipping );
$ff         = "font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;";
$head       = $ff . 'color:#111827;font-size:15px;font-weight:700;margin:0;padding:0 0 6px;';
$card       = $ff . 'font-size:14px;line-height:1.55;color:#1F2937;background-color:#F0FAFB;border:1px solid #B2EBF2;padding:14px 16px;vertical-align:top;text-align:' . esc_attr( $text_align ) . ';';
?>
<table id="addresses" cellspacing="0" cellpadding="0" style="width:100%;table-layout:fixed;margin-bottom:24px;border-collapse:separate;" border="0" width="100%">
	<tr>
		<td width="<?php echo $has_ship ? '48%' : '100%'; ?>" valign="top" style="<?php echo esc_attr( $ff ); ?>border:0;padding:0 0 6px;text-align:<?php echo esc_attr( $text_align ); ?>;">
			<h2 style="<?php echo esc_attr( $head ); ?>"><?php esc_html_e( 'Billing address', 'woocommerce' ); ?></h2>
		</td>
		<?php if ( $has_ship ) : ?>
			<td width="4%" style="border:0;padding:0;"></td>
			<td width="48%" valign="top" style="<?php echo esc_attr( $ff ); ?>border:0;padding:0 0 6px;text-align:<?php echo esc_attr( $text_align ); ?>;">
				<h2 style="<?php echo esc_attr( $head ); ?>"><?php esc_html_e( 'Shipping address', 'woocommerce' ); ?></h2>
			</td>
		<?php endif; ?>
	</tr>
	<tr>
		<td valign="top" class="address" style="<?php echo esc_attr( $card ); ?>">
			<?php echo wp_kses_post( $address ? $address : esc_html__( 'N/A', 'woocommerce' ) ); ?>
			<?php if ( $order->get_billing_phone() ) : ?>
				<br/><?php echo wc_make_phone_clickable( $order->get_billing_phone() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php endif; ?>
			<?php if ( $order->get_billing_email() ) : ?>
				<br/><?php echo esc_html( $order->get_billing_email() ); ?>
			<?php endif; ?>
		</td>
		<?php if ( $has_ship ) : ?>
			<td style="border:0;padding:0;"></td>
			<td valign="top" class="address" style="<?php echo esc_attr( $card ); ?>">
				<?php echo wp_kses_post( $shipping ); ?>
				<?php if ( $order->get_shipping_phone() ) : ?>
					<br/><?php echo wc_make_phone_clickable( $order->get_shipping_phone() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php endif; ?>
			</td>
		<?php endif; ?>
	</tr>
</table>
