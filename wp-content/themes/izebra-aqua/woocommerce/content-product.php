<?php
/**
 * Printworld-inspired lightweight product tile for catalog & homepage grid.
 * Entire tile is clickable, clean white card with Aqua Splash hover and discreet EXPRESS pill.
 */
defined( 'ABSPATH' ) || exit;

global $product;
if ( empty( $product ) || ! $product->is_visible() ) {
	return;
}

$slug          = $product->get_slug();
$express_slugs = array( 'wizytowki-expres', 'ulotki-express', 'plakaty-express' );
$is_express    = in_array( $slug, $express_slugs, true );
$is_variable   = $product->is_type( 'variable' );
$min_price     = $is_variable ? (float) $product->get_variation_price( 'min', true ) : (float) $product->get_price();
$cat_map       = array(
	'wizytowka'                     => 'wizytowki',
	'wizytowki-expres'              => 'wizytowki',
	'ulotki'                        => 'ulotki-plakaty',
	'ulotki-express'                => 'ulotki-plakaty',
	'plakaty'                       => 'ulotki-plakaty',
	'plakaty-express'               => 'ulotki-plakaty',
	'papier-firmowy'                => 'materialy-firmowe',
	'dyplomya4'                     => 'materialy-firmowe',
	'koperty-firmowe-2'             => 'materialy-firmowe',
	'teczki-ofertowe'               => 'materialy-firmowe',
	'inne-wydruki'                  => 'materialy-firmowe',
	'naklejki'                      => 'reklama-banery',
	'banery'                        => 'reklama-banery',
	'bilety-perforowane-numerowane' => 'reklama-banery',
	'kalendarze'                    => 'kalendarze',
);
$data_category = isset( $cat_map[ $slug ] ) ? $cat_map[ $slug ] : '';
if ( '' === $data_category ) {
	if ( false !== strpos( $slug, 'wizytowk' ) ) {
		$data_category = 'wizytowki';
	} elseif ( false !== strpos( $slug, 'ulotk' ) || false !== strpos( $slug, 'plakat' ) ) {
		$data_category = 'ulotki-plakaty';
	} elseif ( false !== strpos( $slug, 'kalendarz' ) ) {
		$data_category = 'kalendarze';
	} elseif ( false !== strpos( $slug, 'baner' ) || false !== strpos( $slug, 'naklejk' ) || false !== strpos( $slug, 'bilet' ) ) {
		$data_category = 'reklama-banery';
	} else {
		$data_category = 'materialy-firmowe';
	}
}
?>
<li <?php wc_product_class( 'iz-pw-item cg-product-wrap', $product ); ?> data-category="<?php echo esc_attr( $data_category ); ?>">
	<a href="<?php echo esc_url( $product->get_permalink() ); ?>" class="iz-pw-tile" aria-label="<?php echo esc_attr( $product->get_name() ); ?>">
		<div class="iz-pw-tile__top">
			<?php if ( $is_express ) : ?>
				<span class="iz-pw-badge iz-pw-badge--express">EXPRESS 24H</span>
			<?php else : ?>
				<span class="iz-pw-badge iz-pw-badge--spacer" aria-hidden="true"></span>
			<?php endif; ?>
		</div>

		<div class="iz-pw-tile__media">
			<?php
			if ( ! isset( $GLOBALS['iz_product_tile_idx'] ) ) {
				$GLOBALS['iz_product_tile_idx'] = 0;
			}
			$GLOBALS['iz_product_tile_idx']++;
			$tile_idx      = (int) $GLOBALS['iz_product_tile_idx'];
			$is_catalog    = ( function_exists( 'is_product' ) && ! is_product() );
			$is_eager_tile = ( $is_catalog && $tile_idx <= 5 );
			$is_lcp_tile   = ( $is_catalog && 1 === $tile_idx );
			$tile_sizes    = '(max-width: 767px) 46vw, (max-width: 1199px) 30vw, 240px';

			$thumb_id    = $product->get_image_id();
			$gallery_ids = $product->get_gallery_image_ids();
			$hover_id    = ! empty( $gallery_ids ) ? (int) $gallery_ids[0] : 0;
			if ( $thumb_id ) {
				$primary_attrs = array(
					'class'    => 'iz-pw-tile__img iz-pw-tile__img--primary' . ( $is_eager_tile ? ' skip-lazy no-lazyload' : '' ),
					'loading'  => $is_eager_tile ? 'eager' : 'lazy',
					'decoding' => 'async',
					'sizes'    => $tile_sizes,
					'alt'      => $product->get_name(),
				);
				if ( $is_lcp_tile ) {
					$primary_attrs['fetchpriority'] = 'high';
				}
				echo wp_get_attachment_image( $thumb_id, 'woocommerce_single', false, $primary_attrs );
			} else {
				$ph_class = 'iz-pw-tile__img iz-pw-tile__img--primary' . ( $is_eager_tile ? ' skip-lazy no-lazyload' : '' );
				$ph_load  = $is_eager_tile ? 'eager' : 'lazy';
				$ph_fp    = $is_lcp_tile ? ' fetchpriority="high"' : '';
				echo '<img class="' . esc_attr( $ph_class ) . '" src="' . esc_url( wc_placeholder_img_src( 'woocommerce_single' ) ) . '" alt="' . esc_attr( $product->get_name() ) . '" loading="' . esc_attr( $ph_load ) . '"' . $ph_fp . '>';
			}
			if ( $hover_id > 0 && $hover_id !== (int) $thumb_id ) {
				$hover_src    = wp_get_attachment_image_url( $hover_id, 'woocommerce_single' );
				$hover_srcset = wp_get_attachment_image_srcset( $hover_id, 'woocommerce_single' );
				$hover_meta   = wp_get_attachment_image_src( $hover_id, 'woocommerce_single' );
				if ( $hover_src ) {
					$hw = ( is_array( $hover_meta ) && ! empty( $hover_meta[1] ) ) ? (int) $hover_meta[1] : 500;
					$hh = ( is_array( $hover_meta ) && ! empty( $hover_meta[2] ) ) ? (int) $hover_meta[2] : 500;
					echo '<img class="iz-pw-tile__img iz-pw-tile__img--hover skip-lazy no-lazyload"'
						. ' data-iz-hover-src="' . esc_url( $hover_src ) . '"'
						. ( $hover_srcset ? ' data-iz-hover-srcset="' . esc_attr( $hover_srcset ) . '"' : '' )
						. ' data-iz-hover-sizes="' . esc_attr( $tile_sizes ) . '"'
						. ' width="' . $hw . '" height="' . $hh . '"'
						. ' alt="" aria-hidden="true" decoding="async">';
				}
			}
			?>
		</div>

		<div class="iz-pw-tile__body">
			<h3 class="iz-pw-tile__title"><?php echo esc_html( $product->get_name() ); ?></h3>
			<div class="iz-pw-tile__price">
				<?php if ( in_array( $slug, array( 'wizytowka', 'wizytowki-expres' ), true ) && $min_price > 0 ) : ?>
					od <strong><?php echo esc_html( number_format( $min_price, 2, ',', ' ' ) ); ?> zł / kompl.</strong> <span class="iz-pw-tile__min-note">(min. 2 kompl.)</span>
				<?php elseif ( $min_price > 0 ) : ?>
					od <strong><?php echo esc_html( number_format( $min_price, 2, ',', ' ' ) ); ?> zł</strong>
				<?php else : ?>
					<span>wycena indywidualna</span>
				<?php endif; ?>
			</div>
		</div>
	</a>
</li>
