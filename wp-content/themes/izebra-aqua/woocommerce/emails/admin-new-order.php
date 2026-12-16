<?php
/**
 * Admin new order email
 *
 * @author WooThemes
 * @package WooCommerce/Templates/Emails/HTML
 * @version 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

?>

<?php do_action( 'woocommerce_email_header', $email_heading, isset( $email ) ? $email : null ); ?>

<p><?php printf( __( 'You have received an order from %s. The order is as follows:', 'woocommerce' ), $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ); ?></p>

<?php
$sent_to_admin = isset( $sent_to_admin ) ? (bool) $sent_to_admin : true;
$plain_text    = isset( $plain_text ) ? (bool) $plain_text : false;
$email_obj     = isset( $email ) ? $email : null;

do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email_obj );

do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email_obj );

do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email_obj );

do_action( 'woocommerce_email_footer', $email_obj );
?>
