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
 * Attachment IDs of the slides of the MetaSlider slideshow(s) that used to power /projekty/ (finished-print photos).
 */
function iz_child_projects_slider_ids() {
	global $wpdb;
	$slider_ids = array( 90316 );
	$page       = get_page_by_path( 'projekty' );
	if ( $page && preg_match_all( '/metaslider[^\]]*?\bid=["\']?(\d+)/i', (string) $page->post_content, $m ) ) {
		foreach ( $m[1] as $sid ) {
			$slider_ids[] = (int) $sid;
		}
	}
	$slider_ids = array_values( array_unique( array_filter( array_map( 'intval', $slider_ids ) ) ) );
	$ids        = array();
	foreach ( $slider_ids as $sid ) {
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT pm.meta_value
				 FROM {$wpdb->posts} s
				 INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = s.ID
				 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'ml-slider'
				 INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id AND ( t.name = %s OR t.slug = %s )
				 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = s.ID AND pm.meta_key = '_thumbnail_id'
				 WHERE s.post_type = 'ml-slide' AND s.post_status = 'publish'
				 ORDER BY s.menu_order ASC, s.ID ASC",
				(string) $sid,
				(string) $sid
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $rows as $aid ) {
			$ids[] = (int) $aid;
		}
	}
	return $ids;
}

/**
 * Photos kept in WooCommerce product galleries (_product_image_gallery) - the finished-print photos the old
 * Suave theme showed in the product slider. Featured images (product thumbnails) are NOT included.
 */
function iz_child_projects_gallery_ids() {
	global $wpdb;
	$featured = array();
	$thumbs   = $wpdb->get_col(
		"SELECT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
		 WHERE pm.meta_key = '_thumbnail_id' AND p.post_type IN ('product','product_variation')"
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $thumbs as $tid ) {
		$featured[ (int) $tid ] = true;
	}
	$csvs = $wpdb->get_col(
		"SELECT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
		 WHERE pm.meta_key = '_product_image_gallery' AND p.post_type = 'product' AND p.post_status = 'publish'
		 ORDER BY p.menu_order ASC, p.ID ASC"
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$ids = array();
	foreach ( (array) $csvs as $csv ) {
		foreach ( array_filter( array_map( 'intval', explode( ',', (string) $csv ) ) ) as $gid ) {
			if ( ! isset( $featured[ $gid ] ) ) {
				$ids[] = $gid;
			}
		}
	}
	return $ids;
}

/**
 * Strict whitelist for the "realizacje" gallery. Only two sources are used:
 *   1. slides of the MetaSlider slideshow that was on /projekty/,
 *   2. product gallery photos (not product thumbnails).
 * Banners, courier icons, client logos and product tiles are never queried at all.
 * Cached for 6 hours. Admins can add ?izp_debug=1 to see counts per source in the HTML source.
 */
function iz_child_projects_ids() {
	$cached = get_transient( 'iz_projects_ids_v2' );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$slider  = iz_child_projects_slider_ids();
	$gallery = iz_child_projects_gallery_ids();

	$name_block = '/logo|ikon|icon|favicon|banner|baner|makiet|placeholder|avatar|orly|hero|aqua|sprite|flag|partner|google|inpost|dpd|przelewy|blik|payment|badge|screenshot|zrzut|prod-aqua/i';
	$ids        = array();
	$seen       = array();

	$consider = function( $id, $strict ) use ( &$ids, &$seen, $name_block ) {
		$id = (int) $id;
		if ( $id <= 0 || isset( $seen[ $id ] ) || 'attachment' !== get_post_type( $id ) ) {
			return;
		}
		$mime = get_post_mime_type( $id );
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return;
		}
		$file = (string) get_post_meta( $id, '_wp_attached_file', true );
		if ( '' === $file ) {
			return;
		}
		$key = iz_child_projects_file_key( $file );
		if ( isset( $seen[ 'k:' . $key ] ) ) {
			return;
		}
		if ( $strict && preg_match( $name_block, basename( $file ) . ' ' . get_the_title( $id ) ) ) {
			return;
		}
		$meta = wp_get_attachment_metadata( $id );
		$w    = isset( $meta['width'] ) ? (int) $meta['width'] : 0;
		$h    = isset( $meta['height'] ) ? (int) $meta['height'] : 0;
		if ( $w < ( $strict ? 400 : 200 ) || $h < ( $strict ? 300 : 150 ) ) {
			return;
		}
		$seen[ $id ]           = true;
		$seen[ 'k:' . $key ] = true;
		$ids[]                 = $id;
	};

	foreach ( $slider as $id ) {
		$consider( $id, false );
	}
	foreach ( $gallery as $id ) {
		$consider( $id, true );
	}

	$ids = apply_filters( 'iz_child_projects_ids', $ids );
	$GLOBALS['iz_projects_debug'] = array( 'slider_raw' => count( $slider ), 'gallery_raw' => count( $gallery ), 'final' => count( $ids ) );

	set_transient( 'iz_projects_ids_v2', $ids, 6 * HOUR_IN_SECONDS );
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
 * Render the top scrollable realization carousel on /projekty/ (above "Zamów indywidualny projekt graficzny").
 * Includes ALL realization photos from the bottom "Galeria realizacji" (visible + infinite-scroll items),
 * and aqua-theme.js also merges any extra realization images from collapsible panels/tabs in .entry-content.
 */
function iz_child_render_projects_carousel() {
	$ids = iz_child_projects_ids();
	if ( empty( $ids ) ) {
		return false;
	}
	$items = iz_child_projects_items( 0, count( $ids ) );
	if ( empty( $items ) ) {
		return false;
	}
	?>
	<section class="iz-pcar iz-pcar--projects iz-container" aria-label="Karuzela realizacji druku">
		<div class="iz-pcar__head">
			<div class="iz-pcar__head-text">
				<h2 class="iz-pcar__title">Wybrane realizacje druku</h2>
				<span class="iz-pcar__sub">Przesuwaj lub kliknij zdjęcie, aby powiększyć</span>
			</div>
			<div class="iz-pcar__nav">
				<button type="button" class="iz-pcar__btn iz-pcar__btn--prev" aria-label="Poprzednie realizacje">&larr;</button>
				<button type="button" class="iz-pcar__btn iz-pcar__btn--next" aria-label="Następne realizacje">&rarr;</button>
			</div>
		</div>
		<div class="iz-pcar__track" tabindex="0">
			<?php foreach ( $items as $it ) : ?>
				<?php $fkey = iz_child_projects_file_key( (string) wp_parse_url( $it['full'], PHP_URL_PATH ) ); ?>
				<a class="iz-pcar__item" href="<?php echo esc_url( $it['full'] ); ?>" data-full="<?php echo esc_url( $it['full'] ); ?>" data-alt="<?php echo esc_attr( $it['alt'] ); ?>" data-file-key="<?php echo esc_attr( $fkey ); ?>">
					<img src="<?php echo esc_url( $it['thumb'] ); ?>" width="<?php echo (int) $it['w']; ?>" height="<?php echo (int) $it['h']; ?>" alt="<?php echo esc_attr( $it['alt'] ); ?>" loading="lazy" decoding="async">
				</a>
			<?php endforeach; ?>
		</div>
	</section>
	<?php
	return true;
}

/**
 * Render the gallery section. Returns true when something was printed.
 */
function iz_child_render_projects_gallery() {
	$ids   = iz_child_projects_ids();
	$total = count( $ids );
	if ( current_user_can( 'manage_options' ) && isset( $_GET['izp_debug'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$dbg = isset( $GLOBALS['iz_projects_debug'] ) ? $GLOBALS['iz_projects_debug'] : array( 'cached_total' => $total );
		echo '<!-- izp debug: ' . esc_html( wp_json_encode( $dbg ) ) . ' -->';
		delete_transient( 'iz_projects_ids_v2' );
	}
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
