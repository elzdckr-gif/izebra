<?php
/**
 * Template Name: Homepage
 *
 * Clean front-page template matching suave/template-home-default.php
 * (renders builder content directly without an unwanted "Strona główna" hero bar).
 */
defined( 'ABSPATH' ) || exit;

get_header();
?>
<div class="content-area">
	<?php
	while ( have_posts() ) :
		the_post();
		the_content();
	endwhile;
	?>
</div>
<?php
get_footer();
