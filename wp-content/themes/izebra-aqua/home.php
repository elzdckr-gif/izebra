<?php
/**
 * Posts index / /blog/ archive template in Aqua Splash.
 * Preserves iz_render_blog_page_intro() for SEO without legacy Suave sidebar clutter.
 */
defined( 'ABSPATH' ) || exit;

get_header();
?>
<div class="iz-page-hero">
	<div class="iz-container">
		<?php if ( function_exists( 'rank_math_the_breadcrumbs' ) ) : ?>
			<div class="iz-breadcrumb-wrap"><?php rank_math_the_breadcrumbs(); ?></div>
		<?php endif; ?>
		<h1 class="iz-page-hero__title">
			<?php
			$blog_page_id = (int) get_option( 'page_for_posts' );
			echo $blog_page_id > 0 ? esc_html( get_the_title( $blog_page_id ) ) : 'Blog i Poradniki DTP';
			?>
		</h1>
		<p class="iz-page-hero__sub">Praktyczne poradniki przygotowania plików PDF, porównania papierów 350g, druku EXPRESS 24h i realizacji z naszej drukarni.</p>
	</div>
</div>

<main id="main" class="iz-blog-main site-main" role="main">
	<div class="iz-container">
		<?php if ( have_posts() ) : ?>
			<div class="iz-blog-grid">
				<?php while ( have_posts() ) : the_post(); ?>
					<?php get_template_part( 'content' ); ?>
				<?php endwhile; ?>
			</div>

			<nav class="iz-pagination" aria-label="Nawigacja stron bloga">
				<?php
				echo wp_kses_post( paginate_links( array(
					'type'      => 'list',
					'prev_text' => '← Poprzednia',
					'next_text' => 'Następna →',
				) ) );
				?>
			</nav>
		<?php else : ?>
			<?php get_template_part( 'no-results', 'index' ); ?>
		<?php endif; ?>

		<?php
		// SEO intro (page content of /blog/) is NOT a post: render it as a compact card AFTER the uniform post grid.
		if ( function_exists( 'iz_render_blog_page_intro' ) ) {
			iz_render_blog_page_intro();
		}
		?>

		<?php
		if ( function_exists( 'iz_child_render_blog_cta_box' ) ) {
			iz_child_render_blog_cta_box();
		}
		?>
	</div>
</main>
<?php
get_footer();
