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

$slug        = $product->get_slug();
$is_express  = ( strpos( $slug, 'expres' ) !== false );
$has_express = function_exists( 'iz_child_product_has_express' ) && iz_child_product_has_express( $slug );
$is_variable = $product->is_type( 'variable' );
$min_price   = $is_variable ? (float) $product->get_variation_price( 'min', true ) : (float) $product->get_price();
?>
<li <?php wc_product_class( 'iz-pw-item cg-product-wrap', $product ); ?>>
	<a href="<?php echo esc_url( $product->get_permalink() ); ?>" class="iz-pw-tile" aria-label="<?php echo esc_attr( $product->get_name() ); ?>">
		<div class="iz-pw-tile__top">
			<?php if ( $is_express ) : ?>
				<span class="iz-pw-badge iz-pw-badge--express">EXPRESS 24h</span>
			<?php elseif ( $has_express ) : ?>
				<span class="iz-pw-badge iz-pw-badge--soft">EXPRESS</span>
			<?php else : ?>
				<span class="iz-pw-badge iz-pw-badge--spacer" aria-hidden="true"></span>
			<?php endif; ?>
		</div>

		<div class="iz-pw-tile__media">
			<?php
			$thumb_id    = $product->get_image_id();
			$gallery_ids = $product->get_gallery_image_ids();
			$hover_id    = ! empty( $gallery_ids ) ? (int) $gallery_ids[0] : 0;
			if ( $thumb_id ) {
				echo wp_get_attachment_image(
					$thumb_id,
					'woocommerce_single',
					false,
					array(
						'class'   => 'iz-pw-tile__img iz-pw-tile__img--primary',
						'loading' => 'lazy',
						'alt'     => $product->get_name(),
					)
				);
			} else {
				echo '<img class="iz-pw-tile__img iz-pw-tile__img--primary" src="' . esc_url( wc_placeholder_img_src( 'woocommerce_single' ) ) . '" alt="' . esc_attr( $product->get_name() ) . '" loading="lazy">';
			}
			if ( $hover_id > 0 && $hover_id !== (int) $thumb_id ) {
				echo wp_get_attachment_image(
					$hover_id,
					'woocommerce_single',
					false,
					array(
						'class'       => 'iz-pw-tile__img iz-pw-tile__img--hover',
						'loading'     => 'lazy',
						'alt'         => '',
						'aria-hidden' => 'true',
					)
				);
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
