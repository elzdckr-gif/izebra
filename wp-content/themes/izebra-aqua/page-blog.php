<?php
/**
 * Template Name: Blog
 * Preserves pages assigned directly to the "Blog" page template in Aqua Splash card grid.
 */
defined( 'ABSPATH' ) || exit;

get_header();
$paged_val = max( 1, (int) get_query_var( 'paged' ) );
$blog_q    = new WP_Query( array(
	'post_status' => 'publish',
	'post_type'   => 'post',
	'paged'       => $paged_val,
) );
?>
<div class="iz-page-hero">
	<div class="iz-container">
		<h1 class="iz-page-hero__title"><?php the_title(); ?></h1>
		<p class="iz-page-hero__sub">Praktyczne poradniki DTP, wskazówki dotyczące druku i nowości drukarni iZebra.pl.</p>
	</div>
</div>

<main id="main" class="iz-blog-main site-main" role="main">
	<div class="iz-container">
		<?php if ( $blog_q->have_posts() ) : ?>
			<div class="iz-blog-grid">
				<?php while ( $blog_q->have_posts() ) : $blog_q->the_post(); ?>
					<?php get_template_part( 'content' ); ?>
				<?php endwhile; ?>
			</div>
			<nav class="iz-pagination" aria-label="Nawigacja stron bloga">
				<?php
				echo wp_kses_post( paginate_links( array(
					'total'     => $blog_q->max_num_pages,
					'current'   => $paged_val,
					'type'      => 'list',
					'prev_text' => '← Poprzednia',
					'next_text' => 'Następna →',
				) ) );
				?>
			</nav>
			<?php wp_reset_postdata(); ?>
		<?php else : ?>
			<?php get_template_part( 'no-results', 'index' ); ?>
		<?php endif; ?>

		<?php
		if ( function_exists( 'iz_child_render_blog_cta_box' ) ) {
			iz_child_render_blog_cta_box();
		}
		?>
	</div>
</main>
<?php
get_footer();
