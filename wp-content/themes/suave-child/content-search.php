<?php
/**
 * Individual Search Result card in Aqua Splash.
 */
defined( 'ABSPATH' ) || exit;

$ptype = get_post_type();
$badge = 'Strona';
$extra = '';
if ( $ptype === 'product' ) {
	$badge = 'Produkt';
	$prod  = function_exists( 'wc_get_product' ) ? wc_get_product( get_the_ID() ) : null;
	if ( $prod ) {
		$min_p = $prod->is_type( 'variable' ) ? (float) $prod->get_variation_price( 'min', true ) : (float) $prod->get_price();
		if ( $min_p > 0 ) {
			$extra = 'od ' . number_format( $min_p, 2, ',', ' ' ) . ' zł';
		}
	}
} elseif ( $ptype === 'post' ) {
	$badge = 'Poradnik';
	$extra = get_the_date();
}
?>
<article id="post-<?php the_ID(); ?>" <?php post_class( 'iz-blog-card iz-search-card' ); ?>>
	<a class="iz-blog-card__media" href="<?php the_permalink(); ?>" aria-label="<?php the_title_attribute(); ?>">
		<?php if ( has_post_thumbnail() ) : ?>
			<?php the_post_thumbnail( 'medium', array( 'loading' => 'lazy', 'class' => 'iz-blog-card__img' ) ); ?>
		<?php else : ?>
			<div class="iz-blog-card__placeholder" aria-hidden="true">iZEBRA.PL</div>
		<?php endif; ?>
	</a>

	<div class="iz-blog-card__body">
		<div class="iz-blog-card__meta">
			<span class="iz-blog-card__cat <?php echo $ptype === 'product' ? 'is-product' : ''; ?>"><?php echo esc_html( $badge ); ?></span>
			<?php if ( $extra !== '' ) : ?>
				<span class="iz-blog-card__date"><?php echo esc_html( $extra ); ?></span>
			<?php endif; ?>
		</div>

		<h2 class="entry-title iz-blog-card__title">
			<a href="<?php the_permalink(); ?>" rel="bookmark"><?php the_title(); ?></a>
		</h2>

		<div class="entry-content iz-blog-card__excerpt">
			<?php echo wp_kses_post( wp_trim_words( get_the_excerpt(), 20, '...' ) ); ?>
		</div>

		<div class="iz-blog-card__foot">
			<a class="iz-blog-card__more" href="<?php the_permalink(); ?>">
				<?php echo $ptype === 'product' ? 'Konfiguruj i zamów →' : 'Zobacz szczegóły →'; ?>
			</a>
		</div>
	</div>
</article>
