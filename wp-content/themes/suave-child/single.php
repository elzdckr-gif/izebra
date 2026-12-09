<?php
/**
 * Single blog post template in Aqua Splash (clean centered layout, internal links, and quote CTA box).
 */
defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="main" class="iz-single-post-main site-main" role="main">
	<div class="iz-container iz-single-post-container">
		<?php while ( have_posts() ) : the_post(); ?>
			<?php get_template_part( 'content', 'single' ); ?>

			<nav class="iz-post-nav" aria-label="Poprzedni i następny artykuł">
				<div class="iz-post-nav__prev"><?php previous_post_link( '%link', '← %title' ); ?></div>
				<div class="iz-post-nav__next"><?php next_post_link( '%link', '%title →' ); ?></div>
			</nav>

			<?php
			if ( comments_open() || '0' != get_comments_number() ) {
				comments_template();
			}
			?>
		<?php endwhile; ?>
	</div>
</main>
<?php
get_footer();
