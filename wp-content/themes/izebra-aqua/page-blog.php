<?php
/**
 * Template Name: Blog
 * Preserves pages assigned directly to the "Blog" page template in Aqua Splash 2-column layout.
 */
defined( 'ABSPATH' ) || exit;

get_header();

$paged_val = max( 1, (int) get_query_var( 'paged' ) );
$q_args    = array(
	'post_status'             => 'publish',
	'post_type'               => 'post',
	'paged'                   => $paged_val,
	'posts_per_page'          => ( $paged_val <= 1 ) ? 7 : 6,
	'iz_blog_even_pagination' => 1,
);
if ( $paged_val >= 2 ) {
	$q_args['offset'] = 7 + ( $paged_val - 2 ) * 6;
}
$blog_q = new WP_Query( $q_args );

if ( function_exists( 'iz_blog_render_archive_page' ) ) {
	iz_blog_render_archive_page(
		array(
			'title'            => get_the_title(),
			'subtitle'         => 'Praktyczne poradniki DTP, wskazówki dotyczące druku i nowości drukarni iZebra.pl.',
			'show_breadcrumbs' => true,
			'show_intro'       => true,
			'query'            => $blog_q,
			'paged'            => $paged_val,
			'pagination_label' => 'Nawigacja stron bloga',
		)
	);
}

get_footer();
