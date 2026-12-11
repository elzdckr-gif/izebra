<?php
/**
 * Template Name: Right Sidebar
 */
defined( 'ABSPATH' ) || exit;

get_header();
if ( function_exists( 'cg_get_page_title' ) ) {
	cg_get_page_title();
}
?>
<div class="container">
	<div class="content">
		<div class="row">
			<div class="col-lg-9 col-md-9">
				<div id="primary" class="content-area">
					<main id="main" class="site-main" role="main">
						<?php
						while ( have_posts() ) :
							the_post();
							get_template_part( 'content', 'page' );
						endwhile;
						?>
					</main>
				</div>
			</div>
			<div class="col-lg-3 col-md-3">
				<?php get_sidebar(); ?>
			</div>
		</div>
	</div>
</div>
<?php
get_footer();
