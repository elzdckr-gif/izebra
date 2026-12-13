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
	if ( function_exists( 'iz_render_google_branches_section' ) ) {
		echo '<div class="iz-container iz-home-branches-wrap">' . iz_render_google_branches_section() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	?>
</div>
<?php
get_footer();
