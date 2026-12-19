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
$iz_loop_name           = function_exists( 'wc_get_loop_prop' ) ? (string) wc_get_loop_prop( 'name' ) : '';
$iz_show_filters        = ! in_array( $iz_loop_name, array( 'related', 'up-sells', 'cross-sells' ), true )
	&& ( is_front_page() || is_shop() || is_page( 66191 ) );
?>
<?php
if ( $iz_show_filters ) :
	$iz_filter_cats = array(
		'all'               => 'Wszystkie produkty',
		'wizytowki'         => 'Wizytówki',
		'ulotki-plakaty'    => 'Ulotki i plakaty',
		'materialy-firmowe' => 'Materiały firmowe',
		'reklama-banery'    => 'Reklama i banery',
		'kalendarze'        => 'Kalendarze',
	);
	?>
	<div class="iz-cat-filter">
		<div class="iz-cat-filter__tabs" role="tablist" aria-label="Filtruj produkty według kategorii">
			<?php foreach ( $iz_filter_cats as $cat_key => $cat_label ) : ?>
				<button
					type="button"
					class="iz-cat-filter__pill<?php echo 'all' === $cat_key ? ' is-active' : ''; ?>"
					data-filter="<?php echo esc_attr( $cat_key ); ?>"
					role="tab"
					aria-selected="<?php echo 'all' === $cat_key ? 'true' : 'false'; ?>"
				><?php echo esc_html( $cat_label ); ?></button>
			<?php endforeach; ?>
		</div>
		<a
			href="<?php echo esc_url( home_url( '/wygeneruj-projekt/' ) ); ?>"
			class="iz-cat-filter__cta"
		>Darmowy kreator wizytówek</a>
	</div>
<?php endif; ?>
<div class="product-wrap">
    <div class="row">
        <ul class="products woogrid col-xs-product-2 col-sm-product-3 col-md-product-3 col-lg-product-<?php echo (int) $woo_product_grid_count; ?> <?php echo esc_attr( $product_layout ); ?>">
