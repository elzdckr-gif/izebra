<?php
/**
 * Single Product wrapper template for suave-child (forces clean 3-column Viperprint layout).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header( 'shop' );
?>
<main id="main" class="iz-single-product-main site-main">
	<div class="iz-container">
		<?php
		while ( have_posts() ) :
			the_post();
			wc_get_template_part( 'content', 'single-product-no-sidebar' );
		endwhile;
		?>
	</div>
</main>
<?php
get_footer( 'shop' );
