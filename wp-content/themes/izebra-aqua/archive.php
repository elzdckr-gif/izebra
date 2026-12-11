<?php
/**
 * Archive template (categories, tags, dates, authors) in Aqua Splash card grid.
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
			if ( is_category() ) {
				single_cat_title();
			} elseif ( is_tag() ) {
				single_tag_title( 'Tag: ' );
			} elseif ( is_author() ) {
				echo esc_html( 'Autor: ' . get_the_author() );
			} elseif ( is_day() ) {
				echo esc_html( 'Archiwum: ' . get_the_date() );
			} elseif ( is_month() ) {
				echo esc_html( 'Archiwum: ' . get_the_date( 'F Y' ) );
			} elseif ( is_year() ) {
				echo esc_html( 'Archiwum: ' . get_the_date( 'Y' ) );
			} else {
				echo 'Archiwum artykułów';
			}
			?>
		</h1>
		<?php if ( category_description() ) : ?>
			<div class="iz-page-hero__sub"><?php echo wp_kses_post( category_description() ); ?></div>
		<?php endif; ?>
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
			<nav class="iz-pagination" aria-label="Nawigacja archiwum">
				<?php
				echo wp_kses_post( paginate_links( array(
					'type'      => 'list',
					'prev_text' => '← Poprzednia',
					'next_text' => 'Następna →',
				) ) );
				?>
			</nav>
		<?php else : ?>
			<?php get_template_part( 'no-results', 'archive' ); ?>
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
