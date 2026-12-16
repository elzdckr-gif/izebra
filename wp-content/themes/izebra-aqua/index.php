<?php
/**
 * Main fallback template for iZebra Aqua (2-column blog layout).
 */
defined( 'ABSPATH' ) || exit;

get_header();

if ( function_exists( 'iz_blog_render_archive_page' ) ) {
	iz_blog_render_archive_page(
		array(
			'title'            => 'Blog i Poradniki DTP',
			'subtitle'         => 'Praktyczne poradniki DTP, wskazówki dotyczące druku i nowości drukarni iZebra.pl.',
			'show_breadcrumbs' => true,
			'show_intro'       => is_home(),
			'pagination_label' => 'Paginacja',
		)
	);
}

get_footer();
