<?php
/**
 * Default Page template in Aqua Splash (Cart, Checkout, My Account, Regulamin, Polityka prywatnosci, etc.).
 */
defined( 'ABSPATH' ) || exit;

get_header();

$show_hero = ! is_front_page();
if ( $show_hero && function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
	// Keep hero crisp & compact on WC pages too.
	$show_hero = true;
}
?>
<?php if ( $show_hero ) : ?>
	<div class="iz-page-hero iz-page-hero--compact">
		<div class="iz-container">
			<?php if ( function_exists( 'rank_math_the_breadcrumbs' ) ) : ?>
				<div class="iz-breadcrumb-wrap"><?php rank_math_the_breadcrumbs(); ?></div>
			<?php endif; ?>
			<h1 class="iz-page-hero__title"><?php the_title(); ?></h1>
		</div>
	</div>
<?php endif; ?>

<main id="main" class="iz-default-page-main site-main" role="main">
	<div class="iz-container">
		<div id="primary" class="content-area">
			<?php while ( have_posts() ) : the_post(); ?>
				<?php get_template_part( 'content', 'page' ); ?>
			<?php endwhile; ?>
		</div>
	</div>
</main>
<?php
get_footer();
