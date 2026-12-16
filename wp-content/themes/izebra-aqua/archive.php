<?php
/**
 * Archive template (categories, tags, dates, authors) in Aqua Splash 2-column layout.
 */
defined( 'ABSPATH' ) || exit;

get_header();

if ( is_category() ) {
	$archive_title = single_cat_title( '', false );
} elseif ( is_tag() ) {
	$archive_title = single_tag_title( 'Tag: ', false );
} elseif ( is_author() ) {
	$archive_title = 'Autor: ' . get_the_author();
} elseif ( is_day() ) {
	$archive_title = 'Archiwum: ' . get_the_date();
} elseif ( is_month() ) {
	$archive_title = 'Archiwum: ' . get_the_date( 'F Y' );
} elseif ( is_year() ) {
	$archive_title = 'Archiwum: ' . get_the_date( 'Y' );
} else {
	$archive_title = 'Archiwum artykułów';
}

$archive_sub = category_description();
if ( ! $archive_sub ) {
	$archive_sub = 'Praktyczne poradniki DTP, wskazówki przygotowania plików do druku i realizacje drukarni iZebra.pl.';
}

if ( function_exists( 'iz_blog_render_archive_page' ) ) {
	iz_blog_render_archive_page(
		array(
			'title'            => wp_strip_all_tags( (string) $archive_title ),
			'subtitle'         => $archive_sub,
			'show_breadcrumbs' => true,
			'show_intro'       => false,
			'pagination_label' => 'Nawigacja archiwum',
		)
	);
}

get_footer();
