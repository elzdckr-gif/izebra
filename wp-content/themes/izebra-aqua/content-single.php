<?php
/**
 * Single blog post article body in Aqua Splash.
 */
defined( 'ABSPATH' ) || exit;

$cats = get_the_category();
?>
<article id="post-<?php the_ID(); ?>" <?php post_class( 'iz-article' ); ?>>
	<header class="iz-article__header">
		<?php if ( function_exists( 'rank_math_the_breadcrumbs' ) ) : ?>
			<div class="iz-breadcrumb-wrap"><?php rank_math_the_breadcrumbs(); ?></div>
		<?php endif; ?>

		<div class="iz-article__meta">
			<?php if ( ! empty( $cats ) ) : ?>
				<?php foreach ( array_slice( $cats, 0, 2 ) as $cat ) : ?>
					<a class="iz-blog-card__cat" href="<?php echo esc_url( get_category_link( $cat->term_id ) ); ?>"><?php echo esc_html( $cat->name ); ?></a>
				<?php endforeach; ?>
			<?php endif; ?>
			<time class="iz-blog-card__date" datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>">Opublikowano: <?php echo esc_html( get_the_date() ); ?></time>
		</div>

		<h1 class="entry-title iz-article__title"><?php the_title(); ?></h1>
	</header>

	<?php if ( has_post_thumbnail() ) : ?>
		<div class="iz-article__thumb">
			<?php the_post_thumbnail( 'large', array( 'class' => 'iz-article__img' ) ); ?>
		</div>
	<?php endif; ?>

	<div class="entry-content iz-article__content">
		<?php the_content(); ?>
		<?php
		wp_link_pages( array(
			'before' => '<div class="page-links">Strony: ',
			'after'  => '</div>',
		) );
		?>
	</div>

	<div class="iz-article__internal-links">
		<span>Popularne działy drukarni:</span>
		<a href="<?php echo esc_url( home_url( '/produkt/wizytowka/' ) ); ?>">Wizytówki</a>
		<a href="<?php echo esc_url( home_url( '/produkt/wizytowki-expres/' ) ); ?>">Wizytówki EXPRESS 24h</a>
		<a href="<?php echo esc_url( home_url( '/produkt/ulotki/' ) ); ?>">Ulotki</a>
		<a href="<?php echo esc_url( home_url( '/produkt/plakaty/' ) ); ?>">Plakaty</a>
		<a href="<?php echo esc_url( home_url( '/centrum-pomocy/' ) ); ?>">Centrum pomocy DTP</a>
		<a href="<?php echo esc_url( home_url( '/blog/' ) ); ?>">Wszystkie poradniki</a>
	</div>

	<?php
	if ( function_exists( 'iz_child_render_blog_cta_box' ) ) {
		iz_child_render_blog_cta_box();
	}
	?>
</article>
