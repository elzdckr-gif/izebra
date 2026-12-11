<?php
/**
 * Product Loop Start
 *
 * @author 		WooThemes
 * @package 	WooCommerce/Templates
 * @version     2.0.0
 */
global $cg_options, $woocommerce_loop;

$product_layout         = ( is_array( $cg_options ) && ! empty( $cg_options['product_layout'] ) ) ? $cg_options['product_layout'] : 'grid-layout';
$woo_product_grid_count = ( is_array( $woocommerce_loop ) && ! empty( $woocommerce_loop['columns'] ) ) ? (int) $woocommerce_loop['columns'] : 5;
?>


<div class="product-wrap">
    <div class="row">
        <ul class="products woogrid col-xs-product-2 col-sm-product-3 col-md-product-3 col-lg-product-<?php echo (int) $woo_product_grid_count; ?> <?php echo esc_attr( $product_layout ); ?>">
