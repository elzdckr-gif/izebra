<?php
/**
 * Template Name: Full width page
 */
defined( 'ABSPATH' ) || exit;

get_header();
?>
<div class="content-area">
	<?php
	while ( have_posts() ) :
		the_post();
		get_template_part( 'content', 'fullwidthpage' );
	endwhile;
	?>
</div>
<?php
get_footer();
