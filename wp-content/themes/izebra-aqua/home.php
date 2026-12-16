<?php
/**
 * Posts index / /blog/ archive template in Aqua Splash (2-column layout + sticky sidebar).
 */
defined( 'ABSPATH' ) || exit;

get_header();

$blog_page_id = (int) get_option( 'page_for_posts' );
$blog_title   = $blog_page_id > 0 ? get_the_title( $blog_page_id ) : 'Blog i Poradniki DTP';

if ( function_exists( 'iz_blog_render_archive_page' ) ) {
	iz_blog_render_archive_page(
		array(
			'title'            => $blog_title,
			'subtitle'         => 'Praktyczne poradniki przygotowania plików PDF, porównania papierów 350g, druku EXPRESS 24h i realizacji z naszej drukarni.',
			'show_breadcrumbs' => true,
			'show_intro'       => true,
			'pagination_label' => 'Nawigacja stron bloga',
		)
	);
}

get_footer();
