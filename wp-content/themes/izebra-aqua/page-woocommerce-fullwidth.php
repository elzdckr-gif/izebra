<?php
/**
 * Template Name: WooCommerce Page
 */
defined( 'ABSPATH' ) || exit;

get_header();
if ( function_exists( 'cg_get_page_title' ) ) {
	cg_get_page_title();
}
?>
<div class="content-area">
	<div class="container">
		<div class="row">
			<div class="col-lg-12 col-md-12 col-sm-12">
				<?php
				while ( have_posts() ) :
					the_post();
					get_template_part( 'content', 'wcfullwidthpage' );
				endwhile;
				?>
			</div>
		</div>
	</div>
</div>
<?php
get_footer();
