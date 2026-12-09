<?php
/**
 * /projekty/ — symmetric gallery of real print projects from the Media Library
 * with infinite scroll (AJAX) and a lightbox (see assets/js/aqua-projects.js).
 *
 * Excluded on purpose: WooCommerce product images (featured + galleries + variations), images attached to
 * blog posts, post featured images and any file already used inside blog/product/page content (illustrations,
 * description banners, site design assets). Read-only: nothing in the database is modified.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const IZ_PROJECTS_PER_PAGE = 24;

/**
 * Normalised key for an uploaded file: lower-case basename without extension and without -WxH suffix.
 */
function iz_child_projects_file_key( $path ) {
	$base = strtolower( pathinfo( (string) $path, PATHINFO_FILENAME ) );
	$base = preg_replace( '/-\d+x\d+$/', '', $base );
	$base = preg_replace( '/-scaled$/', '', $base );
	return $base;
}

/**
 * Collect file keys used inside content of the given post types (one query per type group).
 */
function iz_child_projects_used_file_keys( $post_types, $exclude_ids = array() ) {
	global $wpdb;
	$keys = array();
	$in   = "'" . implode( "','", array_map( 'esc_sql', $post_types ) ) . "'";
	$sql  = "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type IN ($in) AND post_status = 'publish'";
	$rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	if ( ! $rows ) {
		return $keys;
	}
	foreach ( $rows as $row ) {
		if ( in_array( (int) $row->ID, $exclude_ids, true ) ) {
			continue;
		}
		if ( preg_match_all( '#/([^/"\'\s?\)\\\\]+)\.(?:jpe?g|png|webp)#i', (string) $row->post_content, $m ) ) {
			foreach ( $m[1] as $name ) {
				$keys[ iz_child_projects_file_key( $name ) ] = true;
			}
		}
	}
	return $keys;
}

/**
 * Ordered list of attachment IDs that qualify as "realizacje". Cached for 6 hours.
 */
function iz_child_projects_ids() {
	$cached = get_transient( 'iz_projects_ids_v1' );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	global $wpdb;

	// 1. IDs to exclude outright: product thumbs/galleries/variations and post featured images.
	$excluded = array();
	$thumbs   = $wpdb->get_col(
		"SELECT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
		 WHERE pm.meta_key = '_thumbnail_id' AND p.post_type IN ('product','product_variation','post')"
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $thumbs as $tid ) {
		$excluded[ (int) $tid ] = true;
	}
	$galleries = $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_product_image_gallery'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $galleries as $csv ) {
		foreach ( array_filter( array_map( 'intval', explode( ',', (string) $csv ) ) ) as $gid ) {
			$excluded[ $gid ] = true;
		}
	}

	// 2. Files used inside content of posts, products and other pages (not the Projekty page itself).
	$projects_page = get_page_by_path( 'projekty' );
	$skip_page_ids = $projects_page ? array( (int) $projects_page->ID ) : array();
	$used          = iz_child_projects_used_file_keys( array( 'post', 'product', 'page' ), $skip_page_ids );

	// 3. Candidate attachments not attached to posts/products.
	$rows = $wpdb->get_results(
		"SELECT a.ID, a.post_title, pm.meta_value AS file
		 FROM {$wpdb->posts} a
		 LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = a.ID AND pm.meta_key = '_wp_attached_file'
		 LEFT JOIN {$wpdb->posts} par ON par.ID = a.post_parent
		 WHERE a.post_type = 'attachment'
		   AND a.post_mime_type IN ('image/jpeg','image/png','image/webp')
		   AND ( par.ID IS NULL OR par.post_type NOT IN ('post','product','product_variation','shop_order','shop_order_placehold') )
		 ORDER BY a.ID DESC
		 LIMIT 2500"
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	$name_block = '/logo|ikon|icon|favicon|banner|baner|makiet|placeholder|avatar|orly|hero|aqua|cropped|sprite|flag|partner|google|inpost|dpd|przelewy|blik|payment|badge|tlo|background|screenshot|zrzut/i';
	$ids        = array();

	foreach ( (array) $rows as $row ) {
		$id = (int) $row->ID;
		if ( isset( $excluded[ $id ] ) || empty( $row->file ) ) {
			continue;
		}
		if ( preg_match( '#(^|/)(makiety|woocommerce_uploads|wc-logs|wpforms|cache|wp-staging|elementor|revslider)/#i', $row->file ) ) {
			continue;
		}
		if ( preg_match( $name_block, basename( $row->file ) . ' ' . $row->post_title ) ) {
			continue;
		}
		if ( isset( $used[ iz_child_projects_file_key( $row->file ) ] ) ) {
			continue;
		}
		$meta = wp_get_attachment_metadata( $id );
		$w    = isset( $meta['width'] ) ? (int) $meta['width'] : 0;
		$h    = isset( $meta['height'] ) ? (int) $meta['height'] : 0;
		if ( $w < 500 || $h < 350 ) {
			continue;
		}
		$ratio = $w / max( 1, $h );
		if ( $ratio > 3 || $ratio < 0.33 ) {
			continue;
		}
		$ids[] = $id;
		if ( count( $ids ) >= 800 ) {
			break;
		}
	}

	/**
	 * Lets the theme/owner adjust the final list (e.g. remove or force specific attachment IDs).
	 */
	$ids = apply_filters( 'iz_child_projects_ids', $ids );

	set_transient( 'iz_projects_ids_v1', $ids, 6 * HOUR_IN_SECONDS );
	return $ids;
}

/**
 * Build item data for a slice of the ID list.
 */
function iz_child_projects_items( $offset, $limit ) {
	$ids   = iz_child_projects_ids();
	$slice = array_slice( $ids, (int) $offset, (int) $limit );
	$items = array();
	foreach ( $slice as $id ) {
		$thumb = wp_get_attachment_image_src( $id, 'medium_large' );
		$full  = wp_get_attachment_image_src( $id, 'large' );
		if ( ! $thumb || ! $full ) {
			continue;
		}
		$alt = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		if ( '' === $alt ) {
			$title = trim( preg_replace( '/[-_]+/', ' ', (string) get_the_title( $id ) ) );
			$alt   = ( '' !== $title && ! preg_match( '/^[\d\s]+$/', $title ) ) ? 'Realizacja druku – ' . $title : 'Realizacja druku w drukarni iZebra.pl';
		}
		$items[] = array(
			'id'    => (int) $id,
			'thumb' => $thumb[0],
			'w'     => (int) $thumb[1],
			'h'     => (int) $thumb[2],
			'full'  => $full[0],
			'alt'   => $alt,
		);
	}
	return $items;
}

function iz_child_projects_item_html( $it ) {
	return '<a class="izp-item" href="' . esc_url( $it['full'] ) . '" data-full="' . esc_url( $it['full'] ) . '" data-alt="' . esc_attr( $it['alt'] ) . '">'
		. '<img src="' . esc_url( $it['thumb'] ) . '" width="' . (int) $it['w'] . '" height="' . (int) $it['h'] . '" alt="' . esc_attr( $it['alt'] ) . '" loading="lazy" decoding="async">'
		. '</a>';
}

/**
 * Render the gallery section. Returns true when something was printed.
 */
function iz_child_render_projects_gallery() {
	$ids   = iz_child_projects_ids();
	$total = count( $ids );
	if ( $total < 1 ) {
		return false;
	}
	$items = iz_child_projects_items( 0, IZ_PROJECTS_PER_PAGE );
	?>
	<section class="izp iz-container" data-per="<?php echo (int) IZ_PROJECTS_PER_PAGE; ?>" data-total="<?php echo (int) $total; ?>" data-loaded="<?php echo (int) count( $items ); ?>" aria-label="Galeria realizacji">
		<div class="izp-grid">
			<?php
			foreach ( $items as $it ) {
				echo iz_child_projects_item_html( $it ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
		</div>
		<div class="izp-sentinel" aria-hidden="true"></div>
		<p class="izp-status" aria-live="polite"></p>
	</section>
	<?php
	return true;
}

function iz_child_projects_ajax() {
	$offset = isset( $_GET['offset'] ) ? max( 0, (int) $_GET['offset'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
	$items  = iz_child_projects_items( $offset, IZ_PROJECTS_PER_PAGE );
	$html   = '';
	foreach ( $items as $it ) {
		$html .= iz_child_projects_item_html( $it );
	}
	$total = count( iz_child_projects_ids() );
	wp_send_json_success( array(
		'html'     => $html,
		'count'    => count( $items ),
		'has_more' => ( $offset + IZ_PROJECTS_PER_PAGE ) < $total,
		'total'    => $total,
	) );
}
add_action( 'wp_ajax_iz_projects_page', 'iz_child_projects_ajax' );
add_action( 'wp_ajax_nopriv_iz_projects_page', 'iz_child_projects_ajax' );

add_action( 'wp_enqueue_scripts', function() {
	if ( ! is_page( 'projekty' ) ) {
		return;
	}
	$file = get_stylesheet_directory() . '/assets/js/aqua-projects.js';
	wp_enqueue_script(
		'iz-aqua-projects',
		get_stylesheet_directory_uri() . '/assets/js/aqua-projects.js',
		array(),
		file_exists( $file ) ? (string) filemtime( $file ) : IZ_CHILD_VERSION,
		true
	);
	wp_localize_script( 'iz-aqua-projects', 'IZP', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ) ) );
}, 10000 );
