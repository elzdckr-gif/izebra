<?php
/**
 * Main fallback template for iZebra Aqua.
 */
defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="main" class="iz-blog-main site-main" role="main">
	<div class="iz-container">
		<?php if ( have_posts() ) : ?>
			<div class="iz-blog-grid">
				<?php
				while ( have_posts() ) :
					the_post();
					get_template_part( 'content', get_post_format() );
				endwhile;
				?>
			</div>
			<nav class="iz-pagination" aria-label="Paginacja">
				<?php
				the_posts_pagination(
					array(
						'mid_size'  => 2,
						'prev_text' => '&larr; Poprzednia',
						'next_text' => 'Następna &rarr;',
					)
				);
				?>
			</nav>
		<?php else : ?>
			<?php get_template_part( 'no-results', 'index' ); ?>
		<?php endif; ?>
	</div>
</main>
<?php
get_footer();
