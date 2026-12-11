<?php
/**
 * Blog post card template for home/archive/page-blog grid in Aqua Splash.
 */
defined( 'ABSPATH' ) || exit;

$cats     = get_the_category();
$cat_name = ( ! empty( $cats ) && isset( $cats[0]->name ) ) ? $cats[0]->name : 'Poradnik';
$cat_link = ( ! empty( $cats ) && isset( $cats[0]->term_id ) ) ? get_category_link( $cats[0]->term_id ) : '';
?>
<article id="post-<?php the_ID(); ?>" <?php post_class( 'iz-blog-card' ); ?>>
	<a class="iz-blog-card__media" href="<?php the_permalink(); ?>" aria-label="<?php the_title_attribute(); ?>">
		<?php if ( has_post_thumbnail() ) : ?>
			<?php the_post_thumbnail( 'medium_large', array( 'loading' => 'lazy', 'class' => 'iz-blog-card__img' ) ); ?>
		<?php else : ?>
			<div class="iz-blog-card__placeholder" aria-hidden="true">iZEBRA.PL • DTP &amp; Druk</div>
		<?php endif; ?>
	</a>

	<div class="iz-blog-card__body">
		<div class="iz-blog-card__meta">
			<?php if ( $cat_link !== '' ) : ?>
				<a class="iz-blog-card__cat" href="<?php echo esc_url( $cat_link ); ?>"><?php echo esc_html( $cat_name ); ?></a>
			<?php else : ?>
				<span class="iz-blog-card__cat"><?php echo esc_html( $cat_name ); ?></span>
			<?php endif; ?>
			<time class="iz-blog-card__date" datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time>
		</div>

		<h2 class="entry-title iz-blog-card__title">
			<a href="<?php the_permalink(); ?>" rel="bookmark"><?php the_title(); ?></a>
		</h2>

		<div class="entry-content iz-blog-card__excerpt">
			<?php echo wp_kses_post( wp_trim_words( get_the_excerpt(), 24, '...' ) ); ?>
		</div>

		<div class="iz-blog-card__foot">
			<a class="iz-blog-card__more" href="<?php the_permalink(); ?>">Czytaj poradnik <span aria-hidden="true">→</span></a>
		</div>
	</div>
</article>
