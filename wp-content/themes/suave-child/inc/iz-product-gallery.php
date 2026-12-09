<?php
/**
 * Product page: scrollable photo carousel of finished prints (WooCommerce product gallery images),
 * the equivalent of the slider the old Suave theme showed. Click opens a lightbox (see aqua-theme.js).
 * Read-only: nothing in the database is modified.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function iz_child_product_carousel_ids( $product ) {
	if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
		return array();
	}
	$ids      = array_map( 'intval', (array) $product->get_gallery_image_ids() );
	$featured = (int) $product->get_image_id();

	// Express / Standard twin products share their finished-print photos.
	if ( empty( $ids ) && function_exists( 'iz_child_get_express_pairs' ) ) {
		$pairs = iz_child_get_express_pairs();
		$slug  = $product->get_slug();
		if ( isset( $pairs[ $slug ]['paired_slug'] ) ) {
			$twin = get_page_by_path( $pairs[ $slug ]['paired_slug'], OBJECT, 'product' );
			if ( $twin ) {
				$twin_product = wc_get_product( $twin->ID );
				if ( $twin_product ) {
					$ids = array_map( 'intval', (array) $twin_product->get_gallery_image_ids() );
				}
			}
		}
	}

	$block = '/logo|ikon|icon|banner|baner|makiet|placeholder|inpost|dpd|przelewy|blik|payment|badge|prod-aqua/i';
	$out   = array();
	foreach ( $ids as $id ) {
		if ( $id <= 0 || $id === $featured || isset( $out[ $id ] ) ) {
			continue;
		}
		$file = (string) get_post_meta( $id, '_wp_attached_file', true );
		if ( '' === $file || preg_match( $block, basename( $file ) ) ) {
			continue;
		}
		$out[ $id ] = $id;
	}
	return array_values( apply_filters( 'iz_child_product_carousel_ids', $out, $product ) );
}

function iz_child_render_product_carousel( $product ) {
	$ids = iz_child_product_carousel_ids( $product );
	if ( empty( $ids ) ) {
		return;
	}
	$title = $product->get_name();
	?>
	<section class="iz-pcar" aria-label="Zdjęcia realizacji – <?php echo esc_attr( $title ); ?>">
		<div class="iz-pcar__head">
			<h2 class="iz-pcar__title">Zdjęcia realizacji – <?php echo esc_html( $title ); ?></h2>
			<div class="iz-pcar__nav">
				<button type="button" class="iz-pcar__btn iz-pcar__btn--prev" aria-label="Przewiń w lewo">&larr;</button>
				<button type="button" class="iz-pcar__btn iz-pcar__btn--next" aria-label="Przewiń w prawo">&rarr;</button>
			</div>
		</div>
		<div class="iz-pcar__track" tabindex="0">
			<?php
			$i = 0;
			foreach ( $ids as $id ) :
				$thumb = wp_get_attachment_image_src( $id, 'medium_large' );
				$full  = wp_get_attachment_image_src( $id, 'large' );
				if ( ! $thumb || ! $full ) {
					continue;
				}
				$i++;
				$alt = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
				if ( '' === $alt ) {
					$alt = $title . ' – realizacja nr ' . $i . ' | iZebra.pl';
				}
				?>
				<a class="iz-pcar__item" href="<?php echo esc_url( $full[0] ); ?>" data-full="<?php echo esc_url( $full[0] ); ?>" data-alt="<?php echo esc_attr( $alt ); ?>">
					<img src="<?php echo esc_url( $thumb[0] ); ?>" width="<?php echo (int) $thumb[1]; ?>" height="<?php echo (int) $thumb[2]; ?>" alt="<?php echo esc_attr( $alt ); ?>" loading="lazy" decoding="async">
				</a>
			<?php endforeach; ?>
		</div>
	</section>
	<?php
}
