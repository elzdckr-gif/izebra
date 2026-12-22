<?php
/**
 * iZebra Aqua — standalone WordPress / WooCommerce theme for iZebra.pl.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'IZ_CHILD_VERSION', '2.0.0' );

/**
 * 0. Load standalone theme setup (replaces Redux/Suave bloat) and core iZebra store/SEO/EPO logic.
 */
require_once get_template_directory() . '/inc/iz-theme-setup.php';
require_once get_template_directory() . '/inc/iz-store-core.php';

/**
 * 1. Keep runtime accent colors aligned to Pantone Aqua Splash (#00A8B5).
 */
add_action( 'wp_head', function() {
	global $cg_options;
	if ( is_array( $cg_options ) ) {
		$cg_options['cg_skin_color']              = '#00A8B5';
		$cg_options['cg_primary_color']           = '#00A8B5';
		$cg_options['cg_active_link_color']       = '#008B99';
		$cg_options['cg_link_hover_color']        = '#00A8B5';
		$cg_options['cg_woo_sale_label_bg_color'] = '#00A8B5';
	}
}, 99 );

/**
 * 1b. WooCommerce transactional email branding in Aqua Splash (#00A8B5 + Aqua logo).
 */
add_action( 'init', function() {
	if ( get_option( 'iz_child_wc_email_synced_v1', '' ) === '1' ) {
		return;
	}
	$logo_url = get_stylesheet_directory_uri() . '/assets/images/logo-izebra-aqua.png';
	$keys     = array(
		'woocommerce_email_base_color',
		'woocommerce_email_header_image',
		'woocommerce_email_background_color',
		'woocommerce_email_body_background_color',
		'woocommerce_email_text_color',
	);
	$backup   = array();
	foreach ( $keys as $k ) {
		$backup[ $k ] = get_option( $k, '' );
	}
	update_option( 'iz_backup_wc_email_opts', $backup, false );

	update_option( 'woocommerce_email_base_color', '#00A8B5' );
	update_option( 'woocommerce_email_header_image', $logo_url );
	if ( empty( $backup['woocommerce_email_background_color'] ) ) {
		update_option( 'woocommerce_email_background_color', '#F6F8FA' );
	}
	if ( empty( $backup['woocommerce_email_body_background_color'] ) ) {
		update_option( 'woocommerce_email_body_background_color', '#FFFFFF' );
	}
	if ( empty( $backup['woocommerce_email_text_color'] ) ) {
		update_option( 'woocommerce_email_text_color', '#1F2937' );
	}
	update_option( 'iz_child_wc_email_synced_v1', '1', false );
}, 15 );

add_filter( 'option_woocommerce_email_base_color', function( $val ) {
	return '#00A8B5';
}, 99 );

add_filter( 'option_woocommerce_email_header_image', function( $val ) {
	return get_stylesheet_directory_uri() . '/assets/images/logo-izebra-aqua.png';
}, 99 );

add_filter( 'woocommerce_email_styles', function( $css ) {
	$extra = "
		#template_header { background-color: #F0FAFB !important; color: #111827 !important; border-bottom: 3px solid #00A8B5 !important; }
		#template_header h1 { color: #111827 !important; }
		#body_content_inner h2 { color: #111827 !important; border-bottom: 2px solid #B2EBF2 !important; padding-bottom: 6px !important; }
		#body_content_inner h3 { color: #008B99 !important; }
		#body_content_inner a { color: #008B99 !important; font-weight: 600; }
		#body_content_inner img, table.td img { max-height: 28px !important; width: auto !important; height: auto !important; vertical-align: middle !important; }
		#header_wrapper img { max-height: 46px !important; width: auto !important; }
		#body_content_inner a.button, #body_content_inner .button { display: inline-block !important; background-color: #00A8B5 !important; color: #FFFFFF !important; border: 1px solid #00A8B5 !important; border-radius: 6px !important; padding: 10px 18px !important; text-decoration: none !important; font-weight: 700 !important; }
		address.address { font-style: normal !important; background-color: #F0FAFB !important; border: 1px solid #B2EBF2 !important; border-radius: 8px !important; }
		table.td th, table.td td { border-color: #E5E7EB !important; }
	";
	return $css . $extra;
}, 99 );

/**
 * Clean empty file upload meta rows in WooCommerce emails & order views
 * so "Załącz pliki do zamówienia:" is hidden when customer didn't attach a file,
 * or shows clean filename when attached.
 */
add_filter( 'woocommerce_order_item_get_formatted_meta_data', function( $formatted_meta, $order_item ) {
	if ( empty( $formatted_meta ) || ! is_array( $formatted_meta ) ) {
		return $formatted_meta;
	}
	foreach ( $formatted_meta as $meta_id => $meta ) {
		$label = isset( $meta->display_key ) ? wp_strip_all_tags( (string) $meta->display_key ) : '';
		$val   = isset( $meta->display_value ) ? trim( wp_strip_all_tags( (string) $meta->display_value ) ) : '';
		$val   = trim( str_replace( array( "\xc2\xa0", '&nbsp;' ), '', $val ) );
		if ( preg_match( '/załącz|zalacz|plik/iu', $label ) ) {
			if ( $val === '' || $val === '-' || $val === ':' ) {
				unset( $formatted_meta[ $meta_id ] );
			} elseif ( strpos( (string) $meta->display_value, 'iz_download_card_design' ) === false && preg_match( '/https?:\/\/[^\s"<]+\/([^\/\s"<]+)$/i', (string) $meta->display_value, $m ) ) {
				$url  = esc_url( $m[0] );
				$name = esc_html( rawurldecode( $m[1] ) );
				$meta->display_value = '<p><a href="' . $url . '" target="_blank" rel="noopener">' . $name . '</a></p>';
			}
		}
	}
	return $formatted_meta;
}, 20, 2 );

/**
 * 2. Auto-purge caches when child theme assets deploy.
 */
add_action( 'init', function() {
	$dir      = get_stylesheet_directory();
	$files    = array(
		$dir . '/style.css',
		$dir . '/functions.php',
		$dir . '/content-fullwidthpage.php',
		$dir . '/woocommerce/emails/email-footer.php',
		$dir . '/inc/iz-product-desc.php',
		$dir . '/assets/css/aqua-theme.css',
		$dir . '/assets/js/aqua-theme.js',
		$dir . '/inc/iz-card-generator.php',
		$dir . '/inc/iz-card-vector-pdf.php',
		$dir . '/assets/css/iz-card-generator.css',
		$dir . '/assets/js/iz-card-presets.js',
		$dir . '/assets/js/iz-card-generator.js',
	);
	$mtimes   = array();
	foreach ( $files as $f ) {
		$mtimes[] = file_exists( $f ) ? (string) filemtime( $f ) : '0';
	}
	$hash = md5( implode( ':', $mtimes ) );
	if ( get_option( 'iz_child_assets_hash' ) === $hash ) {
		return;
	}
	update_option( 'iz_child_assets_hash', $hash, false );

	if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
		autoptimizeCache::clearall();
	}
	if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
		$GLOBALS['wp_fastest_cache']->deleteCache( true );
	} elseif ( function_exists( 'wpfc_clear_all_cache' ) ) {
		wpfc_clear_all_cache( true );
	}
	if ( function_exists( 'wp_cache_flush' ) ) {
		wp_cache_flush();
	}
}, 6 );

/**
 * 3. Express <-> Standard pairing metadata for izebra.pl products.
 */
function iz_child_get_express_pairs() {
	return array(
		'wizytowka'        => array( 'paired_slug' => 'wizytowki-expres', 'role' => 'standard', 'group' => 'wizytowki' ),
		'wizytowki-expres' => array( 'paired_slug' => 'wizytowka', 'role' => 'express', 'group' => 'wizytowki' ),
		'ulotki'           => array( 'paired_slug' => 'ulotki-express', 'role' => 'standard', 'group' => 'ulotki' ),
		'ulotki-express'   => array( 'paired_slug' => 'ulotki', 'role' => 'express', 'group' => 'ulotki' ),
		'plakaty'          => array( 'paired_slug' => 'plakaty-express', 'role' => 'standard', 'group' => 'plakaty' ),
		'plakaty-express'  => array( 'paired_slug' => 'plakaty', 'role' => 'express', 'group' => 'plakaty' ),
	);
}

/**
 * Check whether a product slug supports EXPRESS mode (Wizytowki, Ulotki, Plakaty).
 */
function iz_child_product_has_express( $slug ) {
	$pairs = iz_child_get_express_pairs();
	return isset( $pairs[ $slug ] );
}

/**
 * Normalize attribute keys/values so Standard & Express variants match seamlessly.
 */
function iz_child_normalize_attr_value( $key, $val ) {
	$v = mb_strtolower( trim( (string) $val ), 'UTF-8' );
	$v = str_replace( array( '×', '✕', '✖' ), 'x', $v );
	$k = sanitize_title( preg_replace( '/^(?:attribute_)?(?:pa_)?/', '', (string) $key ) );
	if ( $k === 'zadruk' ) {
		if ( strpos( $v, 'jednostronn' ) !== false ) {
			return 'jednostronny';
		}
		if ( strpos( $v, 'dwustronn' ) !== false ) {
			return 'dwustronny';
		}
	}
	return preg_replace( '/\s+/u', ' ', $v );
}

/**
 * Mirror TM Extra Product Options global forms (e.g. project notes & file uploads) from each
 * Standard product to its paired EXPRESS product while keeping the EXPRESS product's own builder
 * post keyed under $post_id so TM EPO evaluates variations_disabled properly.
 */
add_filter( 'wc_epo_global_forms', function( $tmglobalprices, $post_id, $epo_instance = null, $variations_for_conditional_logic = array(), $no_cache = false, $no_disabled = false ) {
	static $in_mirror = false;
	if ( $in_mirror || ! $post_id || ! is_object( $epo_instance ) || ! method_exists( $epo_instance, 'get_product_tm_epos' ) ) {
		return $tmglobalprices;
	}
	$post_obj = get_post( $post_id );
	if ( ! $post_obj || 'product' !== $post_obj->post_type ) {
		return $tmglobalprices;
	}
	$pairs = iz_child_get_express_pairs();
	$slug  = $post_obj->post_name;
	if ( ! isset( $pairs[ $slug ] ) || 'express' !== $pairs[ $slug ]['role'] ) {
		return $tmglobalprices;
	}
	$std_post = get_page_by_path( $pairs[ $slug ]['paired_slug'], OBJECT, 'product' );
	if ( ! $std_post || (int) $std_post->ID === (int) $post_id ) {
		return $tmglobalprices;
	}

	$in_mirror = true;
	$std_epos  = $epo_instance->get_product_tm_epos( $std_post->ID, '', (bool) $no_cache, (bool) $no_disabled );
	$in_mirror = false;

	if ( is_array( $std_epos ) && ! empty( $std_epos['global_ids'] ) && is_array( $std_epos['global_ids'] ) ) {
		$own_tm      = get_post_meta( $post_id, 'tm_meta', true );
		$has_own_epo = is_array( $own_tm )
			&& ! empty( $own_tm['tmfbuilder']['element_type'] )
			&& is_array( $own_tm['tmfbuilder']['element_type'] );

		if ( ! $has_own_epo ) {
			return $std_epos['global_ids'];
		}

		$merged = array();
		$seen   = array();
		foreach ( $std_epos['global_ids'] as $form_post ) {
			if ( ! $form_post instanceof WP_Post ) {
				continue;
			}
			// Replace the paired standard product post with the current EXPRESS product post
			// so $global_epos[1000][$post_id] matches $post_id (fixes variations_disabled lookup).
			$target_post = ( (int) $form_post->ID === (int) $std_post->ID ) ? $post_obj : $form_post;
			if ( ! isset( $seen[ $target_post->ID ] ) ) {
				$seen[ $target_post->ID ] = true;
				$merged[]                 = $target_post;
			}
		}
		if ( ! isset( $seen[ $post_obj->ID ] ) ) {
			$merged[] = $post_obj;
		}
		return $merged;
	}
	return $tmglobalprices;
}, 20, 6 );

/**
 * Identify which attribute key acts as the middle-table quantity/size row dimension.
 */
function iz_child_detect_qty_attr_key( $attr_keys ) {
	foreach ( (array) $attr_keys as $raw ) {
		$stripped = preg_replace( '/^(?:attribute_)?(?:pa_)?/', '', (string) $raw );
		$clean    = function_exists( 'sanitize_title' ) ? sanitize_title( $stripped ) : strtolower( $stripped );
		if ( in_array( $clean, array( 'naklad', 'ilosc', 'metrow-kwadratowych' ), true ) ) {
			return $raw;
		}
	}
	return '';
}

/**
 * Friendly attribute (i) tooltip descriptions for Left Column Configurator.
 */
function iz_child_get_attr_tooltip( $attr_name ) {
	$clean = sanitize_title( preg_replace( '/^(?:attribute_)?(?:pa_)?/', '', (string) $attr_name ) );
	$map   = array(
		'format'              => 'Wybierz docelowy format produktu netto po przycięciu.',
		'rozmiar'             => 'Docelowy format wydruku (wymiary podane w milimetrach).',
		'zadruk'              => '4+0 oznacza druk kolorowy jednostronny, 4+4 pełny kolor dwustronny.',
		'uszlachetnienie'     => 'Folia zabezpiecza wydruk przed ścieraniem i nadaje elegancki wygląd.',
		'papier'              => 'Gramatura i rodzaj podłoża dopasowane do przeznaczenia wydruku.',
		'papier-a4'           => 'Wybierz gramaturę i wykończenie kartonu dla dyplomów A4.',
		'typ'                 => 'Wybierz rodzaj kalendarza – listkowy kieszonkowy lub ścienny jednodzielny.',
		'rogi'                => 'Możesz wybrać klasyczne rogi proste lub eleganckie zaokrąglone.',
		'perforacja'          => 'Dodatkowe nacięcie ułatwiające estetyczne odrywanie kuponu kontrolnego.',
		'numeracja'           => 'Kolejna numeracja na biletach / kuponach ułatwiająca kontrolę sprzedaży.',
		'metrow-kwadratowych' => 'Łączna powierzchnia zamawianych banerów (w m²).',
	);
	return isset( $map[ $clean ] ) ? $map[ $clean ] : 'Wybierz parametr konfigurowanego wydruku.';
}

/**
 * Return makiety PDF + tailored DTP guidelines for a given product slug.
 */
function iz_child_get_dtp_pack( $slug ) {
	$base_up = content_url( '/uploads' );
	$guide   = array(
		'label' => 'Poradnik przygotowania plików DTP (PDF)',
		'url'   => $base_up . '/makiety/poradnik-dtp-izebra.pdf',
		'badge' => 'DTP',
	);

	$packs = array(
		'wizytowka' => array(
			'title'   => 'Wizytówki (90×50 / 85×55 mm)',
			'makiety' => array(
				array( 'label' => 'Wizytówka 90×50 mm', 'url' => $base_up . '/2026/12/makieta-wizytowka-90x50mm.pdf', 'badge' => 'PDF' ),
				array( 'label' => 'Wizytówka 85×55 mm', 'url' => $base_up . '/makiety/wizytowka-85x55mm.pdf', 'badge' => 'PDF' ),
			),
			'tips'    => array(
				'Spad: 3–4 mm z każdej strony (tło wychodzi poza linię cięcia)',
				'Margines bezpieczny: min. 4 mm od krawędzi dla tekstów i logo',
				'Rozdzielczość: min. 300 DPI (najlepiej 600 DPI), tryb CMYK',
				'Wszystkie fonty zamienione na krzywe, brak linii cięcia wewnątrz projektu',
			),
		),
		'ulotki' => array(
			'title'   => 'Ulotki (A6, A5, A4, DL, składane)',
			'makiety' => array(
				array( 'label' => 'Ulotka A5 (148×210 mm)', 'url' => $base_up . '/2026/12/makieta-ulotka-a5-148x210mm.pdf', 'badge' => 'PDF' ),
				array( 'label' => 'Ulotka DL (99×210 mm)', 'url' => $base_up . '/2026/12/makieta-ulotka-dl-99x210mm.pdf', 'badge' => 'PDF' ),
				array( 'label' => 'Ulotka A6 (105×148 mm)', 'url' => $base_up . '/makiety/ulotka-a6-105x148mm.pdf', 'badge' => 'PDF' ),
				array( 'label' => 'Ulotka A4 (210×297 mm)', 'url' => $base_up . '/makiety/ulotka-a4-210x297mm.pdf', 'badge' => 'PDF' ),
			),
			'tips'    => array(
				'Spad: min. 3 mm z każdej strony (np. A5 brutto: 154×216 mm)',
				'Margines bezpieczny: 4 mm od krawędzi i linii bigowania',
				'Kolorystyka CMYK, rozdzielczość min. 300 DPI, teksty w krzywych',
				'Projekt dwustronny prześlij w jednym 2-stronicowym pliku PDF',
			),
		),
		'plakaty' => array(
			'title'   => 'Plakaty (A4, A3, A2, B2, B1, A0, B0)',
			'makiety' => array(
				array( 'label' => 'Plakat A3 (297×420 mm)', 'url' => $base_up . '/2026/12/makieta-plakat-a3-297x420mm.pdf', 'badge' => 'PDF' ),
				array( 'label' => 'Plakat A4 (210×297 mm)', 'url' => $base_up . '/makiety/plakat-a4-210x297mm.pdf', 'badge' => 'PDF' ),
				array( 'label' => 'Plakat B2 (480×680 mm)', 'url' => $base_up . '/makiety/plakat-b2-480x680mm.pdf', 'badge' => 'PDF' ),
			),
			'tips'    => array(
				'Spad: 3 mm po całym obwodzie w skali 1:1',
				'Margines bezpieczny: min. 5 mm od krawędzi plakatu',
				'Rozdzielczość: 300 DPI (dla A1/B1/B0 min. 200–300 DPI), CMYK',
				'Czcionki zamienione na krzywe, osadzone grafiki',
			),
		),
		'papier-firmowy' => array(
			'title'   => 'Papier firmowy A4 (210×297 mm)',
			'makiety' => array(
				array( 'label' => 'Papier firmowy A4 (210×297 mm)', 'url' => $base_up . '/makiety/papier-firmowy-a4-210x297mm.pdf', 'badge' => 'PDF' ),
			),
			'tips'    => array(
				'Format netto A4 (210×297 mm), ze spadem 216×303 mm',
				'Margines bezpieczny min. 5 mm od krawędzi arkusza',
				'Nadruk CMYK 300 DPI – unikaj grubych apli w strefie zadruku biurowego',
				'Czcionki zamienione na krzywe lub osadzone w PDF',
			),
		),
		'kalendarze' => array(
			'title'   => 'Kalendarze listkowe i jednodzielne',
			'makiety' => array(
				array( 'label' => 'Kalendarz listkowy 90×50 mm', 'url' => $base_up . '/makiety/kalendarz-listkowy-90x50mm.pdf', 'badge' => 'PDF' ),
				array( 'label' => 'Kalendarz ścienny A3 (297×420 mm)', 'url' => $base_up . '/makiety/kalendarz-jednodzielny-297x420mm.pdf', 'badge' => 'PDF' ),
			),
			'tips'    => array(
				'Listkowe: 90×50 mm (+3 mm spad), jednodzielne: główka A3 (+3 mm)',
				'Margines bezpieczny: min. 4 mm (ważne przy rogach zaokrąglonych)',
				'Tryb barwny CMYK, rozdzielczość min. 300 DPI, fonty w krzywych',
				'Unikaj cienkich ramek tuż przy krawędzi cięcia',
			),
		),
		'dyplomya4' => array(
			'title'   => 'Dyplomy i certyfikaty A4',
			'makiety' => array(
				array( 'label' => 'Dyplom A4 (210×297 mm)', 'url' => $base_up . '/makiety/dyplom-a4-210x297mm.pdf', 'badge' => 'PDF' ),
			),
			'tips'    => array(
				'Format netto: 210×297 mm (brutto ze spadem 216×303 mm)',
				'Margines bezpieczny min. 5 mm (szczególnie przy ozdobnych ramkach)',
				'Tryb barwny CMYK, bitmapy min. 300 DPI, teksty zamienione na krzywe',
			),
		),
		'naklejki' => array(
			'title'   => 'Naklejki prostokątne i okrągłe',
			'makiety' => array(
				array( 'label' => 'Naklejka A5 (147×210 mm)', 'url' => $base_up . '/makiety/naklejki-a5-147x210mm.pdf', 'badge' => 'PDF' ),
				array( 'label' => 'Naklejka okrągła ø 60 mm', 'url' => $base_up . '/makiety/naklejki-kolko-60mm.pdf', 'badge' => 'PDF' ),
			),
			'tips'    => array(
				'Spad: 3 mm poza obrys wycinania (również przy kółkach fi 20/40/60)',
				'Margines bezpieczny: min. 4 mm wewnątrz linii cięcia',
				'Tryb CMYK, min. 300 DPI, czcionki w krzywych',
			),
		),
		'koperty-firmowe-2' => array(
			'title'   => 'Koperty firmowe (DL, C6, C5, C4)',
			'makiety' => array(
				array( 'label' => 'Koperta DL (220×110 mm)', 'url' => $base_up . '/makiety/koperta-dl-220x110mm.pdf', 'badge' => 'PDF' ),
				array( 'label' => 'Koperta C5 (229×162 mm)', 'url' => $base_up . '/makiety/koperta-c5-229x162mm.pdf', 'badge' => 'PDF' ),
			),
			'tips'    => array(
				'Koperty gotowe drukowane są BEZ spadów (unikaj tła do krawędzi)',
				'Zostaw min. 8–10 mm czystego marginesu chwytaka od wszystkich krawędzi',
				'Kolory CMYK, min. 300 DPI, teksty zamienione na krzywe',
			),
		),
		'teczki-ofertowe' => array(
			'title'   => 'Teczki ofertowe A4 (grzbiet 5 mm)',
			'makiety' => array(
				array( 'label' => 'Teczka ofertowa A4 (wykrojnik)', 'url' => $base_up . '/2026/12/makieta-teczka-ofertowa-a4.pdf', 'badge' => 'PDF' ),
			),
			'tips'    => array(
				'Projektuj wyłącznie na naszej gotowej makiecie wykrojnika A4',
				'Wyciągnij tło 4 mm poza obrys noży (spady), bigi nie stanowią cięcia',
				'Margines bezpieczny min. 5 mm od linii bigowania i wykrojnika',
				'Linię wykrojnika zostaw na osobnej warstwie lub usuń przed eksportem PDF',
			),
		),
		'bilety-perforowane-numerowane' => array(
			'title'   => 'Bilety perforowane / numerowane',
			'makiety' => array(
				array( 'label' => 'Bilet perforowany 200×70 mm', 'url' => $base_up . '/makiety/bilet-perforowany-200x70mm.pdf', 'badge' => 'PDF' ),
			),
			'tips'    => array(
				'Spad: 3 mm, margines bezpieczny 4 mm od krawędzi i linii perforacji',
				'Zostaw puste, jasne pole min. 22×8 mm w miejscu nadruku numeratora',
				'Zaznacz linię perforacji na makiecie podglądowej (poza plikiem produkcyjnym)',
			),
		),
		'banery' => array(
			'title'   => 'Banery reklamowe (oczkowane / zgrzewane)',
			'makiety' => array(
				array( 'label' => 'Wytyczne DTP baner 200×100 cm', 'url' => $base_up . '/makiety/baner-reklamowy-dtp.pdf', 'badge' => 'PDF' ),
			),
			'tips'    => array(
				'Brak spadów – przygotuj plik dokładnie w rozmiarze netto (1:1 lub 1:10)',
				'Rozdzielczość docelowa w skali 1:1: 100–150 DPI, tryb CMYK',
				'Odstęp ważnych elementów od krawędzi: min. 40 mm (strefa oczek co 50 cm)',
				'Wszystkie teksty zamienione na krzywe, spłaszczone przezroczystości',
			),
		),
		'inne-wydruki' => array(
			'title'   => 'Zamówienia indywidualne / DTP',
			'makiety' => array(
				array( 'label' => 'Makieta poglądowa A4', 'url' => $base_up . '/makiety/inne-wydruki-dtp.pdf', 'badge' => 'PDF' ),
			),
			'tips'    => array(
				'Wytyczne dopasujemy do ustaleń z działem graficznym',
				'Zalecany PDF (CMYK, 300 DPI, spady 3–4 mm, teksty na krzywe)',
				'W razie pytań prześlij projekt na projekty@i-zebra.pl',
			),
		),
	);

	// Alias express slugs to same DTP pack with express hint
	$aliases = array(
		'wizytowki-expres' => 'wizytowka',
		'ulotki-express'   => 'ulotki',
		'plakaty-express'  => 'plakaty',
	);
	$lookup = isset( $aliases[ $slug ] ) ? $aliases[ $slug ] : $slug;
	$pack   = isset( $packs[ $lookup ] ) ? $packs[ $lookup ] : $packs['inne-wydruki'];
	$pack['guide'] = $guide;
	if ( isset( $aliases[ $slug ] ) || iz_child_product_has_express( $slug ) ) {
		$pack['express_note'] = 'Tryb EXPRESS 24h: poprawne pliki PDF zaakceptowane do godz. 12:00 wysyłamy jeszcze tego samego dnia roboczego.';
	}
	return $pack;
}

/**
 * Render the "Pomoc i makiety" right-column card for single product pages.
 */
function iz_child_render_help_card( $product ) {
	if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
		return;
	}
	$dtp_pack = iz_child_get_dtp_pack( $product->get_slug() );
	?>
	<div class="iz-vp-box iz-vp-help-card">
		<div class="iz-vp-help-card__head">
			<span class="iz-vp-help-card__icon" aria-hidden="true">
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
			</span>
			<h2 class="iz-vp-box__title">Pomoc i makiety</h2>
		</div>

		<?php if ( ! empty( $dtp_pack['makiety'] ) ) : ?>
			<div class="iz-vp-help-sub">
				<h3 class="iz-vp-help-sub__title">Makiety do pobrania (1:1)</h3>
				<p class="iz-vp-help-sub__desc">Pobierz gotowy szablon PDF ze spadami i linią bezpieczną dla formatu <strong><?php echo esc_html( $dtp_pack['title'] ); ?></strong>:</p>
				<div class="iz-vp-makiety-pills">
					<?php foreach ( $dtp_pack['makiety'] as $mk ) : ?>
						<a class="iz-makieta-pill" href="<?php echo esc_url( $mk['url'] ); ?>" target="_blank" rel="noopener">
							<span class="iz-makieta-pill__badge"><?php echo esc_html( $mk['badge'] ); ?></span>
							<span class="iz-makieta-pill__text"><?php echo esc_html( $mk['label'] ); ?></span>
							<span class="iz-makieta-pill__dl" aria-hidden="true">↓</span>
						</a>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>

		<div class="iz-vp-help-sub">
			<h3 class="iz-vp-help-sub__title">Przykładowe pliki i podpowiedzi DTP</h3>
			<?php if ( ! empty( $dtp_pack['tips'] ) ) : ?>
				<ul class="iz-vp-dtp-list">
					<?php foreach ( $dtp_pack['tips'] as $tip ) : ?>
						<li><?php echo esc_html( $tip ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?php if ( ! empty( $dtp_pack['express_note'] ) ) : ?>
				<div class="iz-vp-express-tip">
					<strong>EXPRESS 24h:</strong> <?php echo esc_html( $dtp_pack['express_note'] ); ?>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $dtp_pack['guide']['url'] ) ) : ?>
				<a class="iz-makieta-pill iz-makieta-pill--guide" href="<?php echo esc_url( $dtp_pack['guide']['url'] ); ?>" target="_blank" rel="noopener">
					<span class="iz-makieta-pill__badge"><?php echo esc_html( $dtp_pack['guide']['badge'] ); ?></span>
					<span class="iz-makieta-pill__text"><?php echo esc_html( $dtp_pack['guide']['label'] ); ?></span>
					<span class="iz-makieta-pill__dl" aria-hidden="true">↓</span>
				</a>
			<?php endif; ?>
		</div>

		<div class="iz-vp-help-contact">
			<div>Masz pytania o plik lub spady?</div>
			<a href="mailto:projekty@i-zebra.pl">projekty@i-zebra.pl</a>
			<a href="tel:+48504444498">+48 504 444 498</a>
		</div>
	</div>
	<?php
}

/**
 * 4. Build variation matrix payload for current product (plus paired Standard/Express product).
 */
function iz_child_build_product_payload( $product ) {
	if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
		return null;
	}
	$slug    = $product->get_slug();
	$pairs   = iz_child_get_express_pairs();
	$pair    = isset( $pairs[ $slug ] ) ? $pairs[ $slug ] : null;
	$paired  = null;
	$p_vars  = array();

	if ( $pair && ! empty( $pair['paired_slug'] ) ) {
		$p_obj = get_page_by_path( $pair['paired_slug'], OBJECT, 'product' );
		if ( $p_obj ) {
			$paired = wc_get_product( $p_obj->ID );
		}
	}

	$extract_vars = function( $wc_prod ) {
		$out = array();
		if ( ! $wc_prod || ! $wc_prod->is_type( 'variable' ) ) {
			return $out;
		}
		foreach ( $wc_prod->get_children() as $vid ) {
			$vp = wc_get_product( $vid );
			if ( ! $vp || ! $vp->is_purchasable() ) {
				continue;
			}
			$raw_attrs = $vp->get_attributes();
			$norm      = array();
			foreach ( $raw_attrs as $k => $v ) {
				$clean_k          = sanitize_title( preg_replace( '/^(?:attribute_)?(?:pa_)?/', '', (string) $k ) );
				$norm[ $clean_k ] = array(
					'raw_key' => 'attribute_' . $k,
					'raw_val' => (string) $v,
					'norm'    => iz_child_normalize_attr_value( $k, $v ),
				);
			}
			$price_val = (float) $vp->get_price();
			$out[]     = array(
				'variation_id' => (int) $vid,
				'price'        => $price_val,
				'price_html'   => number_format( $price_val, 2, ',', ' ' ) . ' zł',
				'in_stock'     => $vp->is_in_stock(),
				'attrs'        => $norm,
			);
		}
		return $out;
	};

	$cur_attrs = $product->is_type( 'variable' ) ? $product->get_variation_attributes() : array();
	$qty_key   = iz_child_detect_qty_attr_key( array_keys( $cur_attrs ) );
	$qty_clean = $qty_key ? sanitize_title( preg_replace( '/^(?:attribute_)?(?:pa_)?/', '', $qty_key ) ) : '';
	$cur_vars  = $extract_vars( $product );
	$qty_opts  = ( $qty_key && isset( $cur_attrs[ $qty_key ] ) ) ? array_values( $cur_attrs[ $qty_key ] ) : array();

	// Safety net: ensure >1000 quantities present on active Ulotki Standard variations always appear in qty_options.
	if ( 'ulotki' === $slug && '' !== $qty_clean ) {
		foreach ( $cur_vars as $cv ) {
			if ( isset( $cv['attrs'][ $qty_clean ]['raw_val'] ) ) {
				$rv = (string) $cv['attrs'][ $qty_clean ]['raw_val'];
				if ( preg_match( '/(\d+)/', $rv, $qm ) && (int) $qm[1] > 1000 && ! in_array( $rv, $qty_opts, true ) ) {
					$qty_opts[] = $rv;
				}
			}
		}
	}

	$payload = array(
		'product_id'   => (int) $product->get_id(),
		'slug'         => $slug,
		'permalink'    => get_permalink( $product->get_id() ),
		'title'        => $product->get_name(),
		'type'         => $product->get_type(),
		'role'         => $pair ? $pair['role'] : 'standard',
		'has_express'  => (bool) $pair,
		'qty_attr_key' => $qty_key,
		'qty_clean'    => $qty_clean,
		'qty_options'  => $qty_opts,
		'current_vars' => $cur_vars,
		'paired'       => null,
	);

	if ( $paired ) {
		$p_attrs    = $paired->is_type( 'variable' ) ? $paired->get_variation_attributes() : array();
		$p_qty_key  = iz_child_detect_qty_attr_key( array_keys( $p_attrs ) );
		$p_qty_clean = $p_qty_key ? sanitize_title( preg_replace( '/^(?:attribute_)?(?:pa_)?/', '', $p_qty_key ) ) : '';
		$p_vars_arr = $extract_vars( $paired );
		$p_qty_opts = ( $p_qty_key && isset( $p_attrs[ $p_qty_key ] ) ) ? array_values( $p_attrs[ $p_qty_key ] ) : array();

		if ( 'ulotki' === $paired->get_slug() && '' !== $p_qty_clean ) {
			foreach ( $p_vars_arr as $pv ) {
				if ( isset( $pv['attrs'][ $p_qty_clean ]['raw_val'] ) ) {
					$rv = (string) $pv['attrs'][ $p_qty_clean ]['raw_val'];
					if ( preg_match( '/(\d+)/', $rv, $qm ) && (int) $qm[1] > 1000 && ! in_array( $rv, $p_qty_opts, true ) ) {
						$p_qty_opts[] = $rv;
					}
				}
			}
		}

		$payload['paired'] = array(
			'product_id'   => (int) $paired->get_id(),
			'slug'         => $paired->get_slug(),
			'permalink'    => get_permalink( $paired->get_id() ),
			'title'        => $paired->get_name(),
			'role'         => ( $pair && $pair['role'] === 'standard' ) ? 'express' : 'standard',
			'qty_attr_key' => $p_qty_key,
			'qty_options'  => $p_qty_opts,
			'vars'         => $p_vars_arr,
		);
	}

	return $payload;
}

/**
 * 5. Remove unused legacy Suave stylesheets and enqueue Aqua Splash CSS/JS cleanly AFTER all base styles.
 */
add_action( 'wp_enqueue_scripts', function() {
	wp_dequeue_style( 'cg-livepreviewcss' );
	wp_dequeue_style( 'cg-non-responsive' );

	$child_dir = get_stylesheet_directory();
	$child_uri = get_stylesheet_directory_uri();

	$css_file = $child_dir . '/assets/css/aqua-theme.css';
	$deps     = array();
	foreach ( array( 'cg-style', 'cg-font-awesome', 'cg-bootstrap', 'cg-commercegurus', 'cg-responsive', 'iz-custom-style' ) as $base_handle ) {
		if ( wp_style_is( $base_handle, 'registered' ) || wp_style_is( $base_handle, 'enqueued' ) ) {
			$deps[] = $base_handle;
		}
	}

	wp_enqueue_style(
		'iz-aqua-theme',
		$child_uri . '/assets/css/aqua-theme.css',
		$deps,
		file_exists( $css_file ) ? (string) filemtime( $css_file ) : IZ_CHILD_VERSION
	);

	$js_file = $child_dir . '/assets/js/aqua-theme.js';
	wp_enqueue_script(
		'iz-aqua-theme-js',
		$child_uri . '/assets/js/aqua-theme.js',
		array( 'jquery' ),
		file_exists( $js_file ) ? (string) filemtime( $js_file ) : IZ_CHILD_VERSION,
		true
	);

	$loc = array(
		'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
		'cartUrl'  => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/koszyk/' ),
		'homeUrl'  => home_url( '/' ),
		'isProduct'=> function_exists( 'is_product' ) && is_product(),
		'emblemUrl'=> get_stylesheet_directory_uri() . '/assets/images/orly-poligrafii-aqua.svg',
		'product'  => null,
	);

	if ( function_exists( 'is_product' ) && is_product() ) {
		global $post;
		if ( $post ) {
			$prod = wc_get_product( $post->ID );
			if ( $prod ) {
				$loc['product'] = iz_child_build_product_payload( $prod );
			}
		}
	}

	wp_localize_script( 'iz-aqua-theme-js', 'IZ_AQUA', $loc );
}, 9999 );

/**
 * 6. Printworld-style 5-column product grid on shop & homepage (15 products = 3x5, zero orphan).
 */
add_filter( 'loop_shop_columns', function() {
	return 5;
}, 99 );

add_filter( 'woocommerce_output_related_products_args', function( $args ) {
	$args['columns']        = 4;
	$args['posts_per_page'] = 4;
	return $args;
}, 99 );

/**
 * 7. Remove legacy WC loop add-to-cart button on homepage/catalog tiles (Printworld whole-tile click).
 */
add_action( 'init', function() {
	remove_action( 'woocommerce_after_shop_loop_item', 'woocommerce_template_loop_add_to_cart', 10 );
}, 30 );

/**
 * 8. WooCommerce AJAX Cart fragments for new Aqua header cart widget.
 */
add_filter( 'woocommerce_add_to_cart_fragments', function( $fragments ) {
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return $fragments;
	}
	ob_start();
	$count = WC()->cart->get_cart_contents_count();
	$total = WC()->cart->get_cart_subtotal();
	?>
	<a class="iz-header-cart-link" href="<?php echo esc_url( wc_get_cart_url() ); ?>" aria-label="Koszyk">
		<span class="iz-header-cart-link__icon" aria-hidden="true">
			<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg>
			<span class="iz-header-cart-link__badge"><?php echo esc_html( (string) $count ); ?></span>
		</span>
		<span class="iz-header-cart-link__meta">
			<span class="iz-header-cart-link__label">Koszyk</span>
			<span class="iz-header-cart-link__total"><?php echo wp_kses_post( $total ); ?></span>
		</span>
	</a>
	<?php
	$fragments['a.iz-header-cart-link'] = ob_get_clean();
	return $fragments;
} );

/**
 * 9. AJAX live product search endpoint for header "Szukaj" bar.
 */
function iz_child_ajax_live_search() {
	$term = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
	if ( mb_strlen( $term, 'UTF-8' ) < 2 ) {
		wp_send_json_success( array( 'items' => array() ) );
	}

	$posts = get_posts( array(
		'post_type'      => 'product',
		'post_status'    => 'publish',
		'posts_per_page' => 20,
		'orderby'        => 'menu_order',
		'order'          => 'ASC',
	) );

	$needle  = mb_strtolower( $term, 'UTF-8' );
	$matches = array();
	foreach ( $posts as $p ) {
		$prod = function_exists( 'wc_get_product' ) ? wc_get_product( $p->ID ) : null;
		if ( ! $prod ) {
			continue;
		}
		$hay = mb_strtolower( $p->post_title . ' ' . $p->post_name . ' ' . wp_strip_all_tags( $p->post_excerpt ), 'UTF-8' );
		if ( mb_strpos( $hay, $needle, 0, 'UTF-8' ) === false ) {
			continue;
		}
		$min_p = $prod->is_type( 'variable' ) ? (float) $prod->get_variation_price( 'min', true ) : (float) $prod->get_price();
		$thumb = get_the_post_thumbnail_url( $p->ID, 'thumbnail' );
		$matches[] = array(
			'id'         => (int) $p->ID,
			'title'      => $prod->get_name(),
			'url'        => get_permalink( $p->ID ),
			'thumb'      => $thumb ? $thumb : wc_placeholder_img_src( 'thumbnail' ),
			'price_text' => $min_p > 0 ? ( 'od ' . number_format( $min_p, 2, ',', ' ' ) . ' zł' ) : 'wycena indywidualna',
			'is_express' => iz_child_product_has_express( $prod->get_slug() ),
		);
		if ( count( $matches ) >= 8 ) {
			break;
		}
	}

	wp_send_json_success( array( 'items' => $matches ) );
}
add_action( 'wp_ajax_iz_live_search', 'iz_child_ajax_live_search' );
add_action( 'wp_ajax_nopriv_iz_live_search', 'iz_child_ajax_live_search' );

/**
 * 10. Active product catalog items for header "Produkty" Aqua dropdown and mobile drawer.
 */
function iz_child_get_header_products_list() {
	static $cached = null;
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$items = array();
	$posts = get_posts( array(
		'post_type'      => 'product',
		'post_status'    => 'publish',
		'posts_per_page' => 20,
		'orderby'        => 'menu_order',
		'order'          => 'ASC',
	) );
	foreach ( $posts as $p ) {
		$prod = function_exists( 'wc_get_product' ) ? wc_get_product( $p->ID ) : null;
		if ( ! $prod ) {
			continue;
		}
		$min_p = $prod->is_type( 'variable' ) ? (float) $prod->get_variation_price( 'min', true ) : (float) $prod->get_price();
		$thumb = get_the_post_thumbnail_url( $p->ID, 'thumbnail' );
		$items[] = array(
			'title'      => $prod->get_name(),
			'url'        => get_permalink( $p->ID ),
			'thumb'      => $thumb ? $thumb : '',
			'price_text' => $min_p > 0 ? ( 'od ' . number_format( $min_p, 0, ',', ' ' ) . ' zł' ) : 'indywidualna',
			'is_express' => ( strpos( $prod->get_slug(), 'expres' ) !== false ),
			'has_express'=> iz_child_product_has_express( $prod->get_slug() ),
		);
	}
	$cached = $items;
	return $cached;
}

/**
 * 11. Custom top-level Walker for Viperprint-style header navigation.
 * Keeps existing WordPress Menu 32 items while replacing legacy image-only Produkty mega-menu
 * with a structured Aqua Splash 15-product dropdown and preserving GTranslate item.
 */
class IZ_Aqua_Nav_Walker extends Walker_Nav_Menu {
	public function start_lvl( &$output, $depth = 0, $args = null ) {
		// Suppress raw nested levels for Produkty; handled directly in start_el.
	}
	public function end_lvl( &$output, $depth = 0, $args = null ) {}
	public function start_el( &$output, $item, $depth = 0, $args = null, $id = 0 ) {
		if ( (int) $depth > 0 ) {
			return;
		}
		$classes = empty( $item->classes ) ? array() : (array) $item->classes;
		$is_prod = ( stripos( (string) $item->title, 'Produkty' ) !== false || strpos( (string) $item->url, '/drukujemy' ) !== false );
		$li_cls  = 'iz-nav-item';
		if ( $is_prod ) {
			$li_cls .= ' iz-nav-item--products iz-has-dd';
		}
		if ( in_array( 'current-menu-item', $classes, true ) ) {
			$li_cls .= ' is-active';
		}
		$output .= '<li class="' . esc_attr( $li_cls ) . '">';
		$output .= '<a class="iz-nav-link" href="' . esc_url( $item->url ) . '">';
		$output .= esc_html( wp_strip_all_tags( $item->title ) );
		if ( $is_prod ) {
			$output .= ' <span class="iz-nav-caret" aria-hidden="true">▾</span>';
		}
		$output .= '</a>';

		if ( $is_prod ) {
			$all = iz_child_get_header_products_list();
			if ( ! empty( $all ) ) {
				$output .= '<div class="iz-products-dd" role="menu" aria-label="Oferta wydruków">';
				$output .= '<div class="iz-products-dd__grid">';
				foreach ( $all as $pr ) {
					$output .= '<a class="iz-products-dd__item" href="' . esc_url( $pr['url'] ) . '">';
					if ( ! empty( $pr['thumb'] ) ) {
						$output .= '<img src="' . esc_url( $pr['thumb'] ) . '" alt="' . esc_attr( $pr['title'] ) . '" width="28" height="28" loading="lazy">';
					}
					$output .= '<span class="iz-products-dd__meta">';
					$output .= '<span class="iz-products-dd__name">' . esc_html( $pr['title'] ) . '</span>';
					$output .= '<span class="iz-products-dd__sub">' . esc_html( $pr['price_text'] ) . '</span>';
					$output .= '</span>';
					if ( ! empty( $pr['is_express'] ) ) {
						$output .= '<span class="iz-products-dd__exp">EXPRESS 24H</span>';
					}
					$output .= '</a>';
				}
				$output .= '</div>';
				$output .= '</div>';
			}
		}
	}
	public function end_el( &$output, $item, $depth = 0, $args = null ) {
		if ( (int) $depth === 0 ) {
			$output .= '</li>';
		}
	}
}

/**
 * 12. Compact Aqua Splash CTA box for blog posts & search results.
 */
function iz_child_render_blog_cta_box() {
	?>
	<aside class="iz-aqua-cta-box" aria-label="Szybkie zamówienie druku">
		<div class="iz-aqua-cta-box__text">
			<span class="iz-aqua-cta-box__badge">Drukarnia online iZebra.pl</span>
			<h3>Potrzebujesz druku lub wyceny indywidualnej?</h3>
			<p>Zamów wizytówki, ulotki i plakaty również w trybie <strong>EXPRESS 24h</strong> lub skonsultuj plik DTP z naszym zespołem.</p>
		</div>
		<div class="iz-aqua-cta-box__actions">
			<a class="iz-aqua-cta-btn iz-aqua-cta-btn--primary" href="<?php echo esc_url( home_url( '/produkt/wizytowka/' ) ); ?>">Wizytówki</a>
			<a class="iz-aqua-cta-btn iz-aqua-cta-btn--soft" href="<?php echo esc_url( home_url( '/produkt/ulotki/' ) ); ?>">Ulotki</a>
			<a class="iz-aqua-cta-btn iz-aqua-cta-btn--soft" href="<?php echo esc_url( home_url( '/produkt/plakaty/' ) ); ?>">Plakaty</a>
			<a class="iz-aqua-cta-btn iz-aqua-cta-btn--outline" href="<?php echo esc_url( home_url( '/kontakt/' ) ); ?>">Zapytaj o wycenę</a>
		</div>
	</aside>
	<?php
}

/**
 * 13. Inject Aqua Splash Orly Poligrafii emblem inside O nas (/zebra/) trust card without altering DB content.
 */
add_filter( 'the_content', function( $content ) {
	if ( is_page( 1948 ) && strpos( $content, 'iz-page-orly-note' ) !== false && strpos( $content, 'iz-orly-emblem' ) === false ) {
		$emblem_url = esc_url( get_stylesheet_directory_uri() . '/assets/images/orly-poligrafii-aqua.svg' );
		$emblem_img = '<img class="iz-orly-emblem" src="' . $emblem_url . '" alt="Laureat Orły Poligrafii 2018–2023" width="72" height="72" loading="lazy">';
		$content    = preg_replace(
			'/(<div[^>]*class="[^"]*iz-page-orly-note[^"]*"[^>]*>)([\s\S]*?)<\/div>/i',
			'$1' . $emblem_img . '<div class="iz-page-orly-note__body">$2</div></div>',
			$content,
			1
		);
	}
	return $content;
}, 25 );

/**
 * 13b. Wrap orphan .iz-seo-dtp-note / .iz-seo-dtp-extra SEO blocks in a standard page container
 *      when they sit outside the upper content wrapper (e.g. /zebra/, /kontakt/, or full-width pages).
 */
function iz_child_wrap_orphan_seo_dtp_blocks( $html ) {
	if ( ! is_string( $html ) || strpos( $html, 'iz-seo-dtp-' ) === false || strpos( $html, 'iz-seo-dtp-container' ) !== false ) {
		return $html;
	}
	if ( strpos( $html, 'class="iz-desc"' ) !== false ) {
		return $html;
	}
	if ( ! preg_match_all( '/<(\/?)div\b([^>]*)>/i', $html, $matches, PREG_OFFSET_CAPTURE ) ) {
		return $html;
	}

	$stack       = array();
	$last_closed = array();
	$blocks      = array();
	$tracking    = null;

	foreach ( $matches[0] as $i => $full_tag ) {
		$tag_str   = $full_tag[0];
		$tag_pos   = (int) $full_tag[1];
		$tag_end   = $tag_pos + strlen( $tag_str );
		$is_close  = ( '/' === $matches[1][ $i ][0] );
		$attrs_str = $matches[2][ $i ][0];

		if ( ! $is_close && substr( rtrim( $tag_str ), -2 ) === '/>' ) {
			continue;
		}

		if ( ! $is_close ) {
			$depth = count( $stack );
			$cls   = '';
			$sty   = '';
			if ( preg_match( '/\bclass\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $attrs_str, $cm ) ) {
				$cls = isset( $cm[2] ) && '' !== $cm[2] ? $cm[2] : $cm[1];
			}
			if ( preg_match( '/\bstyle\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $attrs_str, $sm ) ) {
				$sty = isset( $sm[2] ) && '' !== $sm[2] ? $sm[2] : $sm[1];
			}

			$is_dtp = (bool) preg_match( '/(?:^|\s)iz-seo-dtp-(?:note|extra)(?:\s|$)/i', $cls );
			if ( null === $tracking && $is_dtp ) {
				$prev_at_depth = isset( $last_closed[ $depth ] ) ? $last_closed[ $depth ] : null;
				$prev_cls      = $prev_at_depth ? $prev_at_depth['class'] : '';
				$prev_sty      = $prev_at_depth ? $prev_at_depth['style'] : '';

				if ( 0 === $depth ) {
					$mode     = preg_match( '/max-width\s*:\s*850px/i', $prev_sty ) ? '850' : 'default';
					$tracking = array(
						'start' => $tag_pos,
						'depth' => $depth,
						'mode'  => $mode,
					);
				} elseif ( preg_match( '/(?:^|\s)iz-contact-wrap(?:\s|$)/i', $prev_cls ) ) {
					$tracking = array(
						'start' => $tag_pos,
						'depth' => $depth,
						'mode'  => '1120',
					);
				} elseif ( preg_match( '/max-width\s*:\s*850px/i', $prev_sty ) ) {
					$tracking = array(
						'start' => $tag_pos,
						'depth' => $depth,
						'mode'  => '850-inner',
					);
				}
			}

			$stack[] = array(
				'class' => $cls,
				'style' => $sty,
			);
		} else {
			if ( empty( $stack ) ) {
				continue;
			}
			$popped = array_pop( $stack );
			$depth  = count( $stack );
			unset( $last_closed[ $depth + 1 ] );

			if ( null !== $tracking && $depth === $tracking['depth'] ) {
				$tracking['end'] = $tag_end;
				$blocks[]        = $tracking;
				$tracking        = null;
			} else {
				$last_closed[ $depth ] = $popped;
			}
		}
	}

	if ( empty( $blocks ) ) {
		return $html;
	}

	$groups = array();
	foreach ( $blocks as $b ) {
		$last_idx = count( $groups ) - 1;
		if ( $last_idx >= 0 && $groups[ $last_idx ]['depth'] === $b['depth'] ) {
			$between = substr( $html, $groups[ $last_idx ]['end'], $b['start'] - $groups[ $last_idx ]['end'] );
			if ( '' === trim( (string) preg_replace( '/<p>\s*(?:&nbsp;)?\s*<\/p>/i', '', (string) $between ) ) ) {
				$groups[ $last_idx ]['end'] = $b['end'];
				continue;
			}
		}
		$groups[] = $b;
	}

	for ( $g = count( $groups ) - 1; $g >= 0; $g-- ) {
		$grp = $groups[ $g ];
		if ( '850' === $grp['mode'] ) {
			$wrap_cls = 'iz-container iz-seo-dtp-container iz-seo-dtp-container--850';
		} elseif ( '850-inner' === $grp['mode'] ) {
			$wrap_cls = 'iz-seo-dtp-container iz-seo-dtp-container--850-inner';
		} elseif ( '1120' === $grp['mode'] ) {
			$wrap_cls = 'iz-seo-dtp-container iz-seo-dtp-container--1120';
		} else {
			$wrap_cls = 'iz-container iz-seo-dtp-container';
		}
		$inner = substr( $html, $grp['start'], $grp['end'] - $grp['start'] );
		$repl  = '<div class="' . $wrap_cls . '">' . "\n" . $inner . "\n" . '</div>';
		$html  = substr_replace( $html, $repl, $grp['start'], $grp['end'] - $grp['start'] );
	}

	return $html;
}

add_filter( 'the_content', function( $content ) {
	if ( is_admin() || is_singular( 'post' ) || ( function_exists( 'is_product' ) && is_product() ) ) {
		return $content;
	}
	return iz_child_wrap_orphan_seo_dtp_blocks( $content );
}, 35 );

/**
 * Prevent PHP 8 warning in parent Suave cg_blog_header_banner() when a page/post
 * has no featured image (wp_get_attachment_image_src returns false).
 */
add_action( 'wp_enqueue_scripts', function() {
	remove_action( 'wp_enqueue_scripts', 'cg_blog_header_banner' );
}, 1 );

/**
 * Fix PHP 8 "Undefined array key priority" warning in woocommerce-checkout-field-editor
 * on /zamowienie/ by guaranteeing every checkout field has an integer priority.
 */
function iz_child_ensure_field_priority( $fields ) {
	if ( ! is_array( $fields ) ) {
		return $fields;
	}
	$idx = 1;
	foreach ( $fields as $key => &$field ) {
		if ( is_array( $field ) && ! isset( $field['priority'] ) ) {
			$field['priority'] = $idx * 10;
		}
		$idx++;
	}
	unset( $field );
	return $fields;
}

foreach ( array( 'billing', 'shipping', 'additional', 'account', 'order' ) as $iz_ft ) {
	add_filter( 'option_wc_fields_' . $iz_ft, 'iz_child_ensure_field_priority', 1 );
	add_filter( 'default_option_wc_fields_' . $iz_ft, 'iz_child_ensure_field_priority', 1 );
}
unset( $iz_ft );
add_filter( 'woocommerce_billing_fields', 'iz_child_ensure_field_priority', 1 );
add_filter( 'woocommerce_shipping_fields', 'iz_child_ensure_field_priority', 1 );
add_filter( 'woocommerce_default_address_fields', 'iz_child_ensure_field_priority', 1 );
$iz_fix_groups = function( $groups ) {
	if ( ! is_array( $groups ) ) {
		return $groups;
	}
	foreach ( $groups as $gkey => $fields ) {
		$groups[ $gkey ] = iz_child_ensure_field_priority( $fields );
	}
	return $groups;
};
add_filter( 'woocommerce_checkout_fields', $iz_fix_groups, 1 );
add_filter( 'woocommerce_checkout_fields', $iz_fix_groups, PHP_INT_MAX );

/**
 * Email polish: strip <p> inside item meta (huge gaps), shrink carrier logos (Outlook ignores max-height),
 * drop empty customer detail rows (e.g. empty NIP).
 */
add_filter( 'woocommerce_display_item_meta', function( $html ) {
	return is_string( $html ) ? str_replace( array( '<p>', '</p>' ), '', $html ) : $html;
}, 20 );

function iz_child_shrink_email_imgs( $html ) {
	if ( ! is_string( $html ) || stripos( $html, '<img' ) === false ) {
		return $html;
	}
	return preg_replace_callback( '/<img\b([^>]*)>/i', function( $m ) {
		$attrs = preg_replace( '/\s(?:width|height|style)=("[^"]*"|\'[^\']*\')/i', '', $m[1] );
		return '<img' . $attrs . ' height="28" style="max-height:28px;height:28px;width:auto;vertical-align:middle;border:0;">';
	}, $html );
}

add_filter( 'woocommerce_get_order_item_totals', function( $rows ) {
	if ( is_array( $rows ) ) {
		foreach ( $rows as $k => $row ) {
			if ( isset( $row['value'] ) ) {
				$rows[ $k ]['value'] = iz_child_shrink_email_imgs( $row['value'] );
			}
		}
	}
	return $rows;
}, 99 );

add_filter( 'woocommerce_email_customer_details_fields', function( $fields ) {
	if ( is_array( $fields ) ) {
		foreach ( $fields as $k => $f ) {
			if ( empty( $f['value'] ) || trim( wp_strip_all_tags( (string) $f['value'] ) ) === '' ) {
				unset( $fields[ $k ] );
			}
		}
	}
	return $fields;
}, 99 );

/**
 * Strip personal pickup references (odbiór osobisty) from all pages, guides, posts, and products
 * (shipping-only sales).
 */
function iz_child_strip_pelczynskiego( $html ) {
	if ( ! is_string( $html ) ) {
		return $html;
	}
	if ( stripos( $html, 'Pełczyńskiego' ) !== false || stripos( $html, 'Pelczynskiego' ) !== false ) {
		$html = preg_replace( '/<li[^>]*>[\s\S]*?(?:Pełczyńskiego|Pelczynskiego)[\s\S]*?<\/li>/iu', '', $html );
		$html = preg_replace( '/[^.<>]*?(?:odbiór\s+osobisty|odbior\s+osobisty)[^.<>]*?(?:Pełczyńskiego|Pelczynskiego)[^.<>]*\.?/iu', '', $html );
		$html = preg_replace( '/(?:,\s*)?(?:ul\.?\s*)?(?:Pełczyńskiego|Pelczynskiego)(?:\s*\d+[a-zA-Z0-9\/\-]*)?(?:\s*,?\s*Warszawa)?/iu', '', $html );
	}
	if ( preg_match( '/odbi[oó]r\w*\s+osobist|odebra[cć]\s+osobi[sś]cie/iu', $html ) ) {
		$html = preg_replace( '/<li[^>]*>[\s\S]*?(?:odbi[oó]r\w*\s+osobist|odebra[cć]\s+osobi[sś]cie)[\s\S]*?<\/li>/iu', '', $html );
		$html = preg_replace( '/<p[^>]*>[^<]*(?:odbi[oó]r\w*\s+osobist|odebra[cć]\s+osobi[sś]cie)[^<]*<\/p>/iu', '', $html );
		$html = preg_replace( '/[^.<>\n]*(?:odbi[oó]r\w*\s+osobist|odebra[cć]\s+osobi[sś]cie)[^.<>\n]*\.?/iu', '', $html );
	}
	return $html;
}

add_filter( 'the_content', 'iz_child_strip_pelczynskiego', 30 );
add_filter( 'woocommerce_short_description', 'iz_child_strip_pelczynskiego', 30 );

/**
 * One-time DB cleanup removing personal pickup mentions from wp_posts (pages, blog posts, guides, products).
 */
add_action( 'init', function() {
	if ( get_option( 'iz_strip_pickup_db_v1', '' ) === '1' ) {
		return;
	}
	global $wpdb;
	$rows = $wpdb->get_results(
		"SELECT ID, post_content, post_excerpt FROM {$wpdb->posts}
		 WHERE post_type IN ('page','post','product','wc_product_tab')
		   AND ( post_content LIKE '%osobist%' OR post_excerpt LIKE '%osobist%' OR post_content LIKE '%Pełczyń%' )"
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $rows as $row ) {
		$new_c = iz_child_strip_pelczynskiego( (string) $row->post_content );
		$new_e = iz_child_strip_pelczynskiego( (string) $row->post_excerpt );
		if ( $new_c !== $row->post_content || $new_e !== $row->post_excerpt ) {
			$wpdb->update(
				$wpdb->posts,
				array(
					'post_content' => $new_c,
					'post_excerpt' => $new_e,
				),
				array( 'ID' => (int) $row->ID )
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_post_cache( (int) $row->ID );
		}
	}
	update_option( 'iz_strip_pickup_db_v1', '1', false );
}, 28 );

/**
 * Wizytowki minimum 2 sets when ordering 100-pc variation (no single 100-pc orders).
 */
add_filter( 'woocommerce_add_to_cart_quantity', function( $quantity, $product_id ) {
	$prod = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
	if ( $prod && in_array( $prod->get_slug(), array( 'wizytowka', 'wizytowki-expres' ), true ) ) {
		$naklad = '';
		foreach ( $_POST as $k => $v ) { // phpcs:ignore WordPress.Security.NonceVerification
			if ( stripos( (string) $k, 'naklad' ) !== false ) {
				$naklad = trim( (string) wp_unslash( $v ) );
				break;
			}
		}
		if ( '100' === $naklad && (int) $quantity < 2 ) {
			return 2;
		}
	}
	return $quantity;
}, 20, 2 );

/**
 * Plakaty shipping rule: Paczkomat InPost allowed up to A3 (A4, A3); formats >= A2 (A2, A1, A0, B2, B1, B0)
 * are courier-only.
 */
function iz_child_poster_format_is_large( $val ) {
	$v = mb_strtolower( trim( (string) $val ), 'UTF-8' );
	if ( '' === $v ) {
		return false;
	}
	if ( preg_match( '/\b(?:a2|a1|a0|b2|b1|b0)\b|420\s*[x×]\s*594|594\s*[x×]\s*841|840\s*[x×]\s*1180|480\s*[x×]\s*680|680\s*[x×]\s*980|1000\s*[x×]\s*1400|50\s*[x×]\s*70|70\s*[x×]\s*100|100\s*[x×]\s*70/iu', $v ) ) {
		return true;
	}
	if ( preg_match( '/\b(?:a4|a3)\b/iu', $v ) ) {
		return false;
	}
	return false;
}

function iz_child_cart_has_large_poster( $package = null ) {
	$items = array();
	if ( is_array( $package ) && ! empty( $package['contents'] ) && is_array( $package['contents'] ) ) {
		$items = $package['contents'];
	} elseif ( function_exists( 'WC' ) && WC()->cart ) {
		$items = WC()->cart->get_cart();
	}
	if ( empty( $items ) ) {
		return false;
	}
	foreach ( $items as $item ) {
		$prod = isset( $item['data'] ) ? $item['data'] : null;
		if ( ! $prod || ! is_a( $prod, 'WC_Product' ) ) {
			continue;
		}
		$parent_id = $prod->is_type( 'variation' ) ? (int) $prod->get_parent_id() : (int) $prod->get_id();
		$parent    = $parent_id ? wc_get_product( $parent_id ) : $prod;
		$slug      = $parent ? (string) $parent->get_slug() : '';
		if ( false === stripos( $slug, 'plakat' ) && ! in_array( $parent_id, array( 70821, 86430 ), true ) ) {
			continue;
		}
		$parts = array( $prod->get_name() );
		if ( method_exists( $prod, 'get_attribute_summary' ) ) {
			$parts[] = (string) $prod->get_attribute_summary();
		}
		if ( method_exists( $prod, 'get_attributes' ) && is_array( $prod->get_attributes() ) ) {
			foreach ( $prod->get_attributes() as $pak => $pav ) {
				if ( is_scalar( $pav ) ) {
					$parts[] = (string) $pav;
					if ( ( stripos( (string) $pak, 'format' ) !== false || stripos( (string) $pak, 'rozmiar' ) !== false ) && iz_child_poster_format_is_large( $pav ) ) {
						return true;
					}
				}
			}
		}
		$attrs = isset( $item['variation'] ) && is_array( $item['variation'] ) ? $item['variation'] : array();
		foreach ( $attrs as $ak => $av ) {
			$parts[] = (string) $av;
			if ( ( stripos( (string) $ak, 'format' ) !== false || stripos( (string) $ak, 'rozmiar' ) !== false ) && iz_child_poster_format_is_large( $av ) ) {
				return true;
			}
		}
		if ( iz_child_poster_format_is_large( implode( ' ', $parts ) ) ) {
			return true;
		}
	}
	return false;
}

add_filter( 'woocommerce_package_rates', function( $rates, $package ) {
	if ( ! iz_child_cart_has_large_poster( $package ) ) {
		return $rates;
	}
	foreach ( $rates as $rate_id => $rate ) {
		$mid   = isset( $rate->method_id ) ? strtolower( (string) $rate->method_id ) : '';
		$label = isset( $rate->label ) ? mb_strtolower( (string) $rate->label, 'UTF-8' ) : '';
		if ( preg_match( '/easypack|paczkomat|parcel_machine|inpost_locker|punkt|odbi[oó]r/iu', $mid . ' ' . $label ) ) {
			unset( $rates[ $rate_id ] );
		}
	}
	return $rates;
}, PHP_INT_MAX, 2 );

/**
 * Ensure Plakaty / Plakaty EXPRESS allow InPost Paczkomat at the product-meta level
 * so woocommerce_package_rates controls per-format blocking (A4/A3 allowed, A2+ courier-only).
 */
add_action( 'init', function() {
	if ( get_option( 'iz_plakaty_inpost_fix_v4', '' ) === '1' ) {
		return;
	}
	$allowed_inpost = array();
	if ( function_exists( 'EasyPack_Helper' ) ) {
		foreach ( (array) EasyPack_Helper()->get_inpost_methods() as $m ) {
			if ( ! empty( $m['method_title_with_id'] ) && 0 === strpos( (string) $m['method_title_with_id'], 'easypack_parcel_machines' ) ) {
				$allowed_inpost[] = (string) $m['method_title_with_id'];
			}
		}
	}
	if ( empty( $allowed_inpost ) ) {
		$allowed_inpost = array( 'easypack_parcel_machines:13' );
	}
	foreach ( array( 'plakaty', 'plakaty-express' ) as $pslug ) {
		$p = get_page_by_path( $pslug, OBJECT, 'product' );
		if ( ! $p ) {
			continue;
		}
		foreach ( array( '_easypack_parcel_machines_disabled', 'easypack_parcel_machines_disabled', 'easypack_shipping_methods_allowed', '_easypack_shipping_methods_allowed' ) as $mkey ) {
			delete_post_meta( $p->ID, $mkey );
		}
		$cur_allowed = get_post_meta( $p->ID, 'woo_inpost_shipping_methods_allowed', true );
		if ( ! is_array( $cur_allowed ) || empty( $cur_allowed ) ) {
			update_post_meta( $p->ID, 'woo_inpost_shipping_methods_allowed', $allowed_inpost );
		}
		$prod_obj = function_exists( 'wc_get_product' ) ? wc_get_product( $p->ID ) : null;
		if ( $prod_obj ) {
			$sc_id = (int) $prod_obj->get_shipping_class_id();
			if ( $sc_id > 0 ) {
				$term = get_term( $sc_id, 'product_shipping_class' );
				if ( $term && ! is_wp_error( $term ) && preg_match( '/tuba|kurier|gabaryt|duz/i', $term->slug . ' ' . $term->name ) ) {
					$prod_obj->set_shipping_class_id( 0 );
					$prod_obj->save();
				}
			}
			if ( $prod_obj->is_type( 'variable' ) ) {
				foreach ( $prod_obj->get_children() as $var_id ) {
					foreach ( array( '_easypack_parcel_machines_disabled', 'easypack_parcel_machines_disabled', 'easypack_shipping_methods_allowed', '_easypack_shipping_methods_allowed' ) as $mkey ) {
						delete_post_meta( $var_id, $mkey );
					}
					$v_obj = wc_get_product( $var_id );
					if ( $v_obj && ! iz_child_poster_format_is_large( $v_obj->get_name() . ' ' . $v_obj->get_attribute_summary() ) ) {
						$v_sc = (int) $v_obj->get_shipping_class_id();
						if ( $v_sc > 0 ) {
							$v_obj->set_shipping_class_id( 0 );
							$v_obj->save();
						}
					}
				}
			}
		}
	}

	if ( class_exists( 'WC_Cache_Helper' ) ) {
		WC_Cache_Helper::get_transient_version( 'shipping', true );
	}
	update_option( 'iz_plakaty_inpost_fix_v4', '1', false );
}, 29 );

/**
 * Also clean Dzialdowska / pickup lines in wp_postmeta (tab manager) once.
 */
add_action( 'init', function() {
	if ( get_option( 'iz_strip_pickup_db_v2', '' ) === '1' ) {
		return;
	}
	global $wpdb;
	$meta_rows = $wpdb->get_results(
		"SELECT meta_id, meta_value FROM {$wpdb->postmeta}
		 WHERE meta_key NOT LIKE '_oembed%' AND ( meta_value LIKE '%osobist%' OR meta_value LIKE '%Pełczyń%' )"
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $meta_rows as $mr ) {
		if ( is_serialized( $mr->meta_value ) ) {
			continue;
		}
		$clean = iz_child_strip_pelczynskiego( (string) $mr->meta_value );
		if ( $clean !== $mr->meta_value ) {
			$wpdb->update( $wpdb->postmeta, array( 'meta_value' => $clean ), array( 'meta_id' => (int) $mr->meta_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
	update_option( 'iz_strip_pickup_db_v2', '1', false );
}, 29 );

add_action( 'woocommerce_before_cart_totals', function() {
	if ( iz_child_cart_has_large_poster() ) {
		echo '<div class="iz-config-notice" style="margin-bottom:14px;"><span class="iz-config-notice__icon">i</span><span>Dla plakatów w formatach większych niż A3 wysyłka realizowana jest wyłącznie kurierem (ze względu na gabaryt tuby/paczki).</span></div>';
	}
} );


// Aqua Splash feature modules.
foreach ( array( 'iz-projects-gallery', 'iz-seo-polish', 'iz-product-desc', 'iz-product-gallery', 'iz-cennik-sync', 'iz-blog-layout' ) as $iz_mod ) {
	$iz_file = get_stylesheet_directory() . '/inc/' . $iz_mod . '.php';
	if ( file_exists( $iz_file ) ) {
		try {
			require_once $iz_file;
		} catch ( \Throwable $iz_err ) {
			error_log( 'iz-child module ' . $iz_mod . ' failed: ' . $iz_err->getMessage() );
		}
	}
}
unset( $iz_mod, $iz_file );

/**
 * Drop order item meta rows that have an empty label or an empty value (prevents "• :" bullets in emails/order views).
 */
add_filter( 'woocommerce_order_item_get_formatted_meta_data', function( $formatted_meta, $order_item ) {
	if ( empty( $formatted_meta ) || ! is_array( $formatted_meta ) ) {
		return $formatted_meta;
	}
	foreach ( $formatted_meta as $meta_id => $meta ) {
		$label = isset( $meta->display_key ) ? trim( str_replace( array( "\xc2\xa0", '&nbsp;' ), '', wp_strip_all_tags( (string) $meta->display_key ) ) ) : '';
		$value = isset( $meta->display_value ) ? trim( str_replace( array( "\xc2\xa0", '&nbsp;' ), '', wp_strip_all_tags( (string) $meta->display_value ) ) ) : '';
		if ( '' === $label || '' === $value || ':' === $label || ':' === $value ) {
			unset( $formatted_meta[ $meta_id ] );
		}
	}
	return $formatted_meta;
}, 30, 2 );
/**
 * Emails: no WooCommerce mobile-app promo in the footer, and unified iZebra.pl contact details
 * (+48 663 244 441 / projekty@i-zebra.pl / Drukarnia internetowa iZebra.pl) across all outgoing
 * customer & admin/shop emails (headers, subjects, headings, additional content, plain-text footer, CF7 templates).
 */
function iz_child_sanitize_store_email_text( $text ) {
	if ( ! is_string( $text ) || '' === $text ) {
		return $text;
	}
	$text = preg_replace( '/tel:\s*(?:\+?48)?[\s\-]*504[\s\-]*444[\s\-]*498/iu', 'tel:+48663244441', $text );
	$text = preg_replace( '/(?:\+?48[\s\-\x{00A0}]*)?504[\s\-\x{00A0}]*444[\s\-\x{00A0}]*498\b/iu', '+48 663 244 441', $text );
	$text = preg_replace( '/(?:,\s*)?Chab[óo]wka\s+85B\s*(?:,\s*34-700\s+Chab[óo]wka)?/iu', '', $text );
	$text = preg_replace( '/(?:,\s*)?34-700\s+Chab[óo]wka/iu', '', $text );
	$text = preg_replace( '/Marcin\s+Kr[óo]l(?:\s+iZebra(?:\.pl)?)?\s*(?:&nbsp;|\x{00A0}|\s)*[•|,\-–—]\s*(?:&nbsp;|\x{00A0}|\s)*(?=tel\b)/iu', '', $text );
	$text = preg_replace( '/Marcin\s+Kr[óo]l(?:\s+iZebra(?:\.pl)?)?/iu', 'Drukarnia internetowa iZebra.pl', $text );
	return $text;
}

foreach ( array(
	'option_woocommerce_email_from_name',
	'woocommerce_email_from_name',
	'option_woocommerce_email_reply_to_name',
	'woocommerce_email_reply_to_name',
	'woocommerce_email_subject_low_stock',
	'woocommerce_email_subject_no_stock',
	'woocommerce_email_subject_backorder',
) as $iz_email_filter ) {
	add_filter( $iz_email_filter, 'iz_child_sanitize_store_email_text', 99 );
}
unset( $iz_email_filter );

add_filter( 'wp_mail_from_name', function( $from_name ) {
	if ( ! is_string( $from_name ) ) {
		return $from_name;
	}
	if ( 'WordPress' === trim( $from_name ) ) {
		return 'Drukarnia internetowa iZebra.pl';
	}
	return iz_child_sanitize_store_email_text( $from_name );
}, 99 );

add_filter( 'woocommerce_email_classes', function( $emails ) {
	if ( ! is_array( $emails ) ) {
		return $emails;
	}
	if ( isset( $emails['WC_Email_New_Order'] ) && is_object( $emails['WC_Email_New_Order'] ) ) {
		remove_action( 'woocommerce_email_footer', array( $emails['WC_Email_New_Order'], 'mobile_messaging' ), 9 );
	}
	foreach ( $emails as $email_obj ) {
		if ( is_object( $email_obj ) && ! empty( $email_obj->id ) ) {
			$eid = (string) $email_obj->id;
			add_filter( 'woocommerce_email_subject_' . $eid, 'iz_child_sanitize_store_email_text', 99 );
			add_filter( 'woocommerce_email_heading_' . $eid, 'iz_child_sanitize_store_email_text', 99 );
			add_filter( 'woocommerce_email_preheader' . $eid, 'iz_child_sanitize_store_email_text', 99 );
			add_filter( 'woocommerce_email_additional_content_' . $eid, 'iz_child_sanitize_store_email_text', 99 );
		}
	}
	return $emails;
}, 99 );

add_filter( 'woocommerce_email_footer_text', function( $text ) {
	if ( ! is_string( $text ) ) {
		return $text;
	}
	$text = preg_replace( '/<p>[^<]*(?:aplikacj[ęe] mobiln|mobile app)[^<]*(?:<a\b[^>]*>[^<]*<\/a>)?[^<]*<\/p>/iu', '', $text );
	$text = preg_replace( '/Realizuj swoje zam[óo]wienia w biegu\.?\s*(?:<a\b[^>]*>)?\s*Pobierz aplikacj[ęe] mobiln[ąa]\.?(?:<\/a>)?\.?/iu', '', $text );
	$text = iz_child_sanitize_store_email_text( $text );
	if ( '' === trim( wp_strip_all_tags( $text ) ) || preg_match( '/Built with|Zbudowano z/iu', $text ) ) {
		return "Drukarnia internetowa iZebra.pl\ntel. +48 663 244 441 • e-mail: projekty@i-zebra.pl\nizebra.pl | Centrum pomocy DTP | Twoje konto";
	}
	return $text;
}, 99 );

/**
 * Wstawia znaczniki <wbr> po znakach "/" i "_" w wyświetlanym tekście linków oraz surowych URL-ach
 * (bez modyfikacji atrybutów href/src), dzięki czemu silnik Word/Outlook łamie długie adresy wewnątrz wąskich kolumn.
 */
if ( ! function_exists( 'iz_child_insert_url_wbr' ) ) {
	function iz_child_insert_url_wbr( $html ) {
		if ( ! is_string( $html ) || $html === '' ) {
			return $html;
		}

		$break_text = function( $txt ) {
			if ( $txt === '' || ( strpos( $txt, '/' ) === false && strpos( $txt, '_' ) === false ) ) {
				return $txt;
			}
			// Nie duplikuj istniejących <wbr>
			$txt = str_replace( array( '/<wbr>', '_<wbr>' ), array( '/', '_' ), $txt );
			return str_replace( array( '/', '_' ), array( '/<wbr>', '_<wbr>' ), $txt );
		};

		// 1. Przetwórz wnętrza tagów <a>...</a> oraz dopisz inline style word-break dla Outlooka
		$html = preg_replace_callback(
			'/<a\b([^>]*)>(.*?)<\/a>/is',
			function( $m ) use ( $break_text ) {
				$attrs = $m[1];
				$inner = $m[2];

				if ( stripos( $attrs, 'style=' ) !== false ) {
					$attrs = preg_replace_callback(
						'/style=(["\'])(.*?)\1/is',
						function( $sm ) {
							$st = rtrim( trim( $sm[2] ), ';' );
							if ( stripos( $st, 'word-break' ) === false ) {
								$st .= ( $st !== '' ? ';' : '' ) . 'word-break:break-all;overflow-wrap:anywhere;';
							}
							return 'style=' . $sm[1] . $st . $sm[1];
						},
						$attrs,
						1
					);
				} else {
					$attrs .= ' style="word-break:break-all;overflow-wrap:anywhere;"';
				}

				// Podziel wnętrze <a> na tagi i tekst, aby nigdy nie modyfikować atrybutów np. <img src="...">
				$parts = preg_split( '/(<[^>]+>)/s', $inner, -1, PREG_SPLIT_DELIM_CAPTURE );
				if ( is_array( $parts ) ) {
					foreach ( $parts as $idx => $seg ) {
						if ( $seg !== '' && $seg[0] !== '<' ) {
							$parts[ $idx ] = $break_text( $seg );
						}
					}
					$inner = implode( '', $parts );
				}

				return '<a' . $attrs . '>' . $inner . '</a>';
			},
			$html
		);

		// 2. Złam także surowe adresy URL występujące poza tagami HTML
		$parts = preg_split( '/(<[^>]+>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( is_array( $parts ) ) {
			$in_anchor = false;
			foreach ( $parts as $idx => $seg ) {
				if ( $seg === '' ) {
					continue;
				}
				if ( $seg[0] === '<' ) {
					if ( preg_match( '/^<a\b/i', $seg ) ) {
						$in_anchor = true;
					} elseif ( preg_match( '/^<\/a>/i', $seg ) ) {
						$in_anchor = false;
					}
					continue;
				}
				if ( ! $in_anchor && stripos( $seg, 'http' ) !== false ) {
					$parts[ $idx ] = preg_replace_callback(
						'#https?://[^\s<]+#i',
						function( $um ) use ( $break_text ) {
							return $break_text( $um[0] );
						},
						$seg
					);
				}
			}
			$html = implode( '', $parts );
		}

		return $html;
	}
}

add_filter( 'woocommerce_display_item_meta', function( $html, $item, $args ) {
	if ( ! is_string( $html ) || $html === '' ) {
		return $html;
	}
	return iz_child_insert_url_wbr( $html );
}, 99, 3 );

add_filter( 'wpcf7_mail_components', function( $components, $contact_form = null, $mail = null ) {
	if ( ! is_array( $components ) ) {
		return $components;
	}
	foreach ( array( 'sender', 'additional_headers' ) as $hdr_key ) {
		if ( isset( $components[ $hdr_key ] ) && is_string( $components[ $hdr_key ] ) ) {
			$components[ $hdr_key ] = iz_child_sanitize_store_email_text( $components[ $hdr_key ] );
		}
	}
	$tpl = ( is_object( $contact_form ) && method_exists( $contact_form, 'prop' ) && is_object( $mail ) && method_exists( $mail, 'name' ) )
		? $contact_form->prop( $mail->name() )
		: null;
	if ( is_array( $tpl ) ) {
		foreach ( array( 'subject', 'body' ) as $part ) {
			if ( ! empty( $tpl[ $part ] ) && is_string( $tpl[ $part ] ) && preg_match( '/504[\s\-]*444[\s\-]*498|Chab[óo]wka|Marcin\s+Kr[óo]l/iu', $tpl[ $part ] ) && isset( $components[ $part ] ) && is_string( $components[ $part ] ) ) {
				$components[ $part ] = iz_child_sanitize_store_email_text( $components[ $part ] );
			}
		}
	}
	return $components;
}, 25, 3 );

/**
 * Register Aqua Splash 512x512 zebra-stripes favicon in Media Library and activate as WordPress site_icon.
 */
add_action( 'init', function() {
	if ( get_option( 'iz_child_site_icon_v3', '' ) === '1' ) {
		return;
	}
	$src = get_stylesheet_directory() . '/assets/images/favicon-izebra-aqua-512.png';
	if ( ! file_exists( $src ) ) {
		return;
	}
	$upload_dir = wp_upload_dir();
	if ( ! empty( $upload_dir['error'] ) ) {
		return;
	}
	$filename = 'favicon-izebra-aqua-512-v3.png';
	$dest     = trailingslashit( $upload_dir['path'] ) . $filename;
	if ( ! @copy( $src, $dest ) ) {
		return;
	}

	require_once ABSPATH . 'wp-admin/includes/image.php';
	$attachment = array(
		'guid'           => trailingslashit( $upload_dir['url'] ) . $filename,
		'post_mime_type' => 'image/png',
		'post_title'     => 'iZebra.pl – Ikona witryny Aqua Splash Paski v3 (512x512)',
		'post_content'   => '',
		'post_status'    => 'inherit',
	);
	$attach_id = wp_insert_attachment( $attachment, $dest );
	if ( is_wp_error( $attach_id ) || ! $attach_id ) {
		return;
	}
	$attach_data = wp_generate_attachment_metadata( $attach_id, $dest );
	if ( is_array( $attach_data ) ) {
		wp_update_attachment_metadata( $attach_id, $attach_data );
	}
	update_option( 'iz_backup_site_icon_v3', get_option( 'site_icon', 0 ), false );
	update_option( 'site_icon', (int) $attach_id );
	update_option( 'iz_child_site_icon_v3', '1', false );

	if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
		autoptimizeCache::clearall();
	}
	if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
		$GLOBALS['wp_fastest_cache']->deleteCache( true );
	} elseif ( function_exists( 'wpfc_clear_all_cache' ) ) {
		wpfc_clear_all_cache( true );
	}
	if ( function_exists( 'wp_cache_flush' ) ) {
		wp_cache_flush();
	}
}, 20 );

add_filter( 'get_site_icon_url', function( $url, $size, $blog_id ) {
	if ( empty( $url ) ) {
		return get_stylesheet_directory_uri() . '/assets/images/favicon-izebra-aqua-512.png';
	}
	return $url;
}, 10, 3 );

/**
 * Avoid duplicate WordPress core <link rel="icon"> / <link rel="apple-touch-icon"> tags
 * because header.php outputs the exact Aqua Splash favicon set (32, 48, 180, 192, 512, .ico).
 */
add_filter( 'site_icon_meta_tags', function( $meta_tags ) {
	if ( ! is_array( $meta_tags ) ) {
		return $meta_tags;
	}
	return array_values( array_filter( $meta_tags, function( $tag ) {
		return is_string( $tag ) && false !== strpos( $tag, 'msapplication-TileImage' );
	} ) );
}, 99 );

/**
 * Global front-end Polish translations for WooCommerce, TM Extra Product Options, and parent Suave theme.
 * Never alters wp-admin (unless processing front-end AJAX).
 */
function iz_child_is_frontend_i18n_context() {
	if ( ! is_admin() ) {
		return true;
	}
	if ( wp_doing_ajax() ) {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 0 === strpos( $action, 'woocommerce_' ) || false !== strpos( $action, 'cart' ) || false !== strpos( $action, 'checkout' ) ) {
			return true;
		}
	}
	return false;
}

function iz_child_frontend_translation_map() {
	return array(
		'Edit options'                                                        => 'Edytuj opcje',
		'Edit product'                                                        => 'Edytuj opcje',
		'"%s" is a required field.'                                           => 'Pole „%s” jest wymagane.',
		'%s is a required field.'                                             => 'Pole %s jest wymagane.',
		'Invalid file type.'                                                  => 'Nieprawidłowy format pliku.',
		'File size is too big.'                                               => 'Plik jest za duży.',
		'Maximum file size: %s'                                               => 'Maksymalny rozmiar pliku: %s',
		'Choose an option'                                                    => 'Wybierz opcję',
		'Select an option'                                                    => 'Wybierz opcję',
		'Final total'                                                         => 'Razem do zapłaty',
		'Options amount'                                                      => 'Dodatkowe opcje',
		'Product price'                                                       => 'Cena produktu',
		'Quantity'                                                            => 'Ilość',
		'Product'                                                             => 'Produkt',
		'Total'                                                               => 'Łącznie',
		'Subtotal'                                                            => 'Kwota',
		'Shipping'                                                            => 'Przesyłka',
		'Coupon'                                                              => 'Kupon rabatowy',
		'Apply Coupon'                                                        => 'Zastosuj kupon',
		'Enter Coupon'                                                        => 'Wpisz kod kuponu',
		'Update cart'                                                         => 'Przelicz koszyk',
		'Proceed to Checkout'                                                 => 'Kontynuuj',
		'Continue shopping'                                                   => 'Kontynuuj zakupy',
		'View cart'                                                           => 'Zobacz koszyk',
		'Remove this item'                                                    => 'Usuń ten produkt',
		'Available on backorder'                                              => 'Dostępny na zamówienie',
		'This product is currently out of stock and unavailable.'             => 'Ten produkt jest obecnie niedostępny.',
		'Out of stock'                                                        => 'Brak w magazynie',
		'In stock'                                                            => 'Dostępny',
		'Clear'                                                               => 'Wyczyść',
		'Close'                                                               => 'Zamknij',
		'Search'                                                              => 'Szukaj',
		'No products were found matching your selection.'                     => 'Nie znaleziono produktów spełniających kryteria.',
		'Please select some product options before adding this product to your cart.' => 'Wybierz parametry produktu przed dodaniem do koszyka.',
		'Sorry, this product is unavailable. Please choose a different combination.' => 'Ten wariant jest niedostępny. Wybierz inną kombinację parametrów.',
		'Related Products'                                                    => 'Klienci zamawiają również',
		'Order:'                                                              => 'Numer zamówienia:',
		'Reviews'                                                             => 'Opinie',
		'Reviews (%d)'                                                        => 'Opinie (%d)',
		'There are no reviews yet.'                                           => 'Brak jeszcze opinii o tym produkcie.',
		'There are no reviews yet!'                                           => 'Brak jeszcze opinii o tym produkcie.',
		'Be the first to review &ldquo;%s&rdquo;'                             => 'Bądź pierwszą osobą, która oceni produkt „%s”',
		'Be the first to review “%s”'                                         => 'Bądź pierwszą osobą, która oceni produkt „%s”',
		'Be the first to write a review'                                      => 'Dodaj pierwszą opinię',
		'Add a review'                                                        => 'Dodaj opinię',
		'Your email address will not be published.'                           => 'Twój adres e-mail nie zostanie opublikowany.',
		'Required fields are marked %s'                                       => 'Wymagane pola są oznaczone %s',
		'Your email address will not be published. Required fields are marked *' => 'Twój adres e-mail nie zostanie opublikowany. Wymagane pola są oznaczone *',
		'Your rating'                                                         => 'Twoja ocena',
		'Rating'                                                              => 'Twoja ocena',
		'Rate&hellip;'                                                        => 'Oceń…',
		'Rate…'                                                               => 'Oceń…',
		'Perfect'                                                             => 'Doskonały',
		'Good'                                                                => 'Dobry',
		'Average'                                                             => 'Przeciętny',
		'Not that bad'                                                        => 'Nie najlepszy',
		'Very poor'                                                           => 'Bardzo słaby',
		'Very Poor'                                                           => 'Bardzo słaby',
		'Your review'                                                         => 'Treść opinii',
		'Your Review'                                                         => 'Treść opinii',
		'Name'                                                                => 'Imię',
		'Email'                                                               => 'Adres e-mail',
		'Save my name, email, and website in this browser for the next time I comment.' => 'Zapamiętaj moje imię i adres e-mail w przeglądarce podczas pisania kolejnych opinii.',
		'Submit'                                                              => 'Wyślij opinię',
		'Submit Review'                                                       => 'Wyślij opinię',
	);
}

add_filter( 'woocommerce_product_tabs', function( $tabs ) {
	if ( isset( $tabs['reviews'] ) ) {
		global $product;
		$cnt = ( $product && is_a( $product, 'WC_Product' ) ) ? (int) $product->get_review_count() : 0;
		$tabs['reviews']['title'] = sprintf( 'Opinie (%d)', $cnt );
	}
	return $tabs;
}, 98 );

add_filter( 'gettext', function( $translated, $text, $domain ) {
	if ( ! iz_child_is_frontend_i18n_context() ) {
		return $translated;
	}
	if ( $translated !== $text ) {
		return $translated;
	}
	$map = iz_child_frontend_translation_map();
	if ( isset( $map[ $text ] ) ) {
		return $map[ $text ];
	}
	if ( preg_match( '/^"(.+)"\s+is a required field\.?$/iu', $text, $m ) ) {
		return 'Pole „' . $m[1] . '” jest wymagane.';
	}
	return $translated;
}, 25, 3 );

add_filter( 'woocommerce_add_error', function( $message ) {
	if ( ! is_string( $message ) || '' === $message ) {
		return $message;
	}
	if ( preg_match( '/"([^"]+)"\s+is a required field\.?/iu', $message ) ) {
		$message = preg_replace( '/"([^"]+)"\s+is a required field\.?/iu', 'Pole „$1” jest wymagane.', $message );
	}
	if ( preg_match( '/^(.+?)\s+is a required field\.?$/iu', $message ) ) {
		$message = preg_replace( '/^(.+?)\s+is a required field\.?$/iu', 'Pole $1 jest wymagane.', $message );
	}
	return $message;
}, 25 );

function iz_child_translate_epo_cart_links( $html ) {
	if ( ! is_string( $html ) || '' === $html ) {
		return $html;
	}
	$is_checkout_ctx = ( function_exists( 'is_checkout' ) && is_checkout() )
		|| ( wp_doing_ajax() && isset( $_REQUEST['wc-ajax'] ) && 'update_order_review' === sanitize_key( wp_unslash( $_REQUEST['wc-ajax'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( $is_checkout_ctx ) {
		return preg_replace( '/<a\b[^>]*class="[^"]*tm-cart-edit-options[^"]*"[^>]*>.*?<\/a>/is', '', $html );
	}
	return preg_replace(
		'/(<a\b[^>]*class="[^"]*tm-cart-edit-options[^"]*"[^>]*>)\s*(?:Edit options|Edit product)\s*(<\/a>)/iu',
		'$1Edytuj opcje$2',
		$html
	);
}
add_filter( 'woocommerce_cart_item_name', 'iz_child_translate_epo_cart_links', 99 );
add_filter( 'woocommerce_order_item_name', 'iz_child_translate_epo_cart_links', 99 );

/**
 * 16. Standardize "Zadruk" display labels (strip "4+0" / "4+4") while preserving WooCommerce slugs,
 *     disable auto-redirect to cart after add-to-cart, and keep each added configuration as a separate cart item.
 */
function iz_child_clean_zadruk_label( $text ) {
	if ( ! is_string( $text ) || '' === $text ) {
		return $text;
	}
	if ( ! preg_match( '/4\s*\+\s*[04]/i', $text ) ) {
		return $text;
	}
	$cleaned = preg_replace( '/\s*(?:\(\s*)?4\s*\+\s*[04](?:\s*\))?/i', '', $text );
	$cleaned = preg_replace( '/\s{2,}/u', ' ', (string) $cleaned );
	return trim( $cleaned, " \t\n\r\0\x0B-–—" );
}

add_filter( 'woocommerce_dropdown_variation_attribute_options_html', function( $html, $args ) {
	if ( ! is_string( $html ) || '' === $html ) {
		return $html;
	}
	$attr = isset( $args['attribute'] ) ? sanitize_title( preg_replace( '/^(?:attribute_)?(?:pa_)?/', '', (string) $args['attribute'] ) ) : '';
	if ( 'zadruk' !== $attr ) {
		return $html;
	}
	return preg_replace_callback(
		'/(<option\b[^>]*>)(.*?)(<\/option>)/is',
		function( $m ) {
			return $m[1] . iz_child_clean_zadruk_label( $m[2] ) . $m[3];
		},
		$html
	);
}, 20, 2 );

add_filter( 'woocommerce_variation_option_name', function( $term_name ) {
	if ( is_string( $term_name ) && preg_match( '/(?:jednostronn|dwustronn)/iu', $term_name ) ) {
		return iz_child_clean_zadruk_label( $term_name );
	}
	return $term_name;
}, 20 );

add_filter( 'woocommerce_get_item_data', function( $item_data ) {
	if ( ! is_array( $item_data ) ) {
		return $item_data;
	}
	foreach ( $item_data as $idx => $row ) {
		$key = isset( $row['key'] ) ? (string) $row['key'] : ( isset( $row['name'] ) ? (string) $row['name'] : '' );
		$val = isset( $row['display'] ) ? (string) $row['display'] : ( isset( $row['value'] ) ? (string) $row['value'] : '' );
		if ( false !== stripos( $key, 'zadruk' ) || preg_match( '/(?:jednostronn|dwustronn)/iu', $val ) ) {
			if ( isset( $row['display'] ) && is_string( $row['display'] ) ) {
				$item_data[ $idx ]['display'] = iz_child_clean_zadruk_label( $row['display'] );
			}
			if ( isset( $row['value'] ) && is_string( $row['value'] ) ) {
				$item_data[ $idx ]['value'] = iz_child_clean_zadruk_label( $row['value'] );
			}
		}
	}
	return $item_data;
}, 99 );

add_filter( 'woocommerce_order_item_display_meta_value', function( $display_value, $meta = null ) {
	if ( is_string( $display_value ) && preg_match( '/(?:jednostronn|dwustronn)/iu', $display_value ) ) {
		return iz_child_clean_zadruk_label( $display_value );
	}
	return $display_value;
}, 99, 2 );

// Direct redirect to /koszyk/ ONLY for product 71377 ("Dopłata do wydruków i projektów");
// all other products keep AJAX/no-redirect behavior 100% unchanged.
if ( ! defined( 'IZ_DOPLATA_PRODUCT_ID' ) ) {
	define( 'IZ_DOPLATA_PRODUCT_ID', 71377 );
}
add_filter( 'pre_option_woocommerce_cart_redirect_after_add', function() {
	if ( isset( $_REQUEST['add-to-cart'] ) && IZ_DOPLATA_PRODUCT_ID === absint( wp_unslash( $_REQUEST['add-to-cart'] ) ) ) {
		return 'yes';
	}
	return 'no';
}, 99 );
add_filter( 'woocommerce_add_to_cart_redirect', function( $url, $adding_to_cart = null ) {
	$added_id = ( is_a( $adding_to_cart, 'WC_Product' ) ) ? (int) $adding_to_cart->get_id() : 0;
	$req_id   = isset( $_REQUEST['add-to-cart'] ) ? absint( wp_unslash( $_REQUEST['add-to-cart'] ) ) : 0;
	if ( IZ_DOPLATA_PRODUCT_ID === $added_id || IZ_DOPLATA_PRODUCT_ID === $req_id ) {
		return function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/koszyk/' );
	}
	return false;
}, 99, 2 );
add_filter( 'wc_add_to_cart_message_html', function( $message, $products = array(), $show_qty = false ) {
	$req_id = isset( $_REQUEST['add-to-cart'] ) ? absint( wp_unslash( $_REQUEST['add-to-cart'] ) ) : 0;
	if ( IZ_DOPLATA_PRODUCT_ID === $req_id || ( is_array( $products ) && isset( $products[ IZ_DOPLATA_PRODUCT_ID ] ) ) ) {
		return '';
	}
	return $message;
}, 99, 3 );

// Every add-to-cart creates an independent cart line item (own files, project notes & naklad)
add_filter( 'woocommerce_add_cart_item_data', function( $cart_item_data, $product_id, $variation_id ) {
	if ( empty( $cart_item_data['iz_unique_item_key'] ) ) {
		$cart_item_data['iz_unique_item_key'] = md5( microtime( true ) . '_' . wp_rand() . '_' . (int) $product_id . '_' . (int) $variation_id );
	}
	return $cart_item_data;
}, 20, 3 );

/**
 * Sanitize blog post HTML: remove premature/unmatched </div> (and stray </article>, </main>)
 * that break .iz-article / .iz-single-post-container layout, and fix Cyrillic intrusions (e.g. векторы -> wektory).
 */
function iz_child_sanitize_blog_post_html( $html ) {
	if ( ! is_string( $html ) || $html === '' ) {
		return $html;
	}

	// 1. Replace Cyrillic printing-term intrusions with clean Polish equivalents.
	if ( preg_match( '/\p{Cyrillic}/u', $html ) ) {
		$cyr_map = array(
			'векторы' => 'wektory',
			'Векторы' => 'Wektory',
			'вектор'  => 'wektor',
			'Вектор'  => 'Wektor',
			'кривые'  => 'krzywe',
			'Кривые'  => 'Krzywe',
			'шрифты'  => 'czcionki',
			'Шрифты'  => 'Czcionki',
			'печать'  => 'druk',
			'Печать'  => 'Druk',
			'бумага'  => 'papier',
			'Бумага'  => 'Papier',
			'макет'   => 'projekt',
			'Макет'   => 'Projekt',
			'формат'  => 'format',
			'Формат'  => 'Format',
			'цвет'    => 'kolor',
			'Цвет'    => 'Kolor',
			'вылеты'  => 'spady',
			'Вылеты'  => 'Spady',
			'обрезка' => 'cięcie',
			'Обрезка' => 'Cięcie',
		);
		$html = strtr( $html, $cyr_map );
	}

	// 2. Never allow stray </article> or </main> closing tags inside post content.
	$html = preg_replace( '/<\/(?:article|main)\s*>/i', '', $html );

	// 3. Balance <div> / </div> tags so an extra </div> cannot close .entry-content / .iz-article prematurely.
	if ( stripos( $html, '<div' ) !== false || stripos( $html, '</div' ) !== false ) {
		$depth = 0;
		$html  = preg_replace_callback(
			'/<(\/?)div\b[^>]*>/i',
			function( $m ) use ( &$depth ) {
				if ( $m[1] === '/' ) {
					if ( $depth <= 0 ) {
						return '';
					}
					$depth--;
					return $m[0];
				}
				if ( substr( rtrim( $m[0] ), -2 ) !== '/>' ) {
					$depth++;
				}
				return $m[0];
			},
			$html
		);
		if ( $depth > 0 ) {
			$html .= str_repeat( '</div>', $depth );
		}
	}

	return $html;
}

add_filter( 'the_content', function( $content ) {
	if ( is_singular( 'post' ) ) {
		return iz_child_sanitize_blog_post_html( $content );
	}
	return $content;
}, 28 );

/**
 * One-time DB cleanup for existing blog posts: fix unmatched </div> tags and Cyrillic intrusions (векторы -> wektory).
 */
add_action( 'init', function() {
	if ( get_option( 'iz_fix_blog_html_cyrillic_db_v1', '' ) === '1' ) {
		return;
	}
	global $wpdb;
	$rows = $wpdb->get_results(
		"SELECT ID, post_content FROM {$wpdb->posts}
		 WHERE post_type = 'post'
		   AND post_status IN ('publish', 'draft', 'future', 'private')"
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $rows as $row ) {
		$orig  = (string) $row->post_content;
		$clean = iz_child_sanitize_blog_post_html( $orig );
		if ( $clean !== $orig ) {
			$wpdb->update(
				$wpdb->posts,
				array( 'post_content' => $clean ),
				array( 'ID' => (int) $row->ID )
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
	update_option( 'iz_fix_blog_html_cyrillic_db_v1', '1', false );
}, 46 );

/**
 * Replace "od 15 lat", "15 lat", "15+ lat", and "15+" (stat tiles) with "17" equivalents.
 */
function iz_child_replace_tenure_15_to_17( $text ) {
	if ( ! is_string( $text ) || strpos( $text, '15' ) === false ) {
		return $text;
	}
	// 1. "15 lat", "15+ lat", "15 + lat", "15&nbsp;lat", "15+&nbsp;lat" -> "17..."
	$text = preg_replace( '/\b15(\s*\+)?((?:\s|&nbsp;|\x{00A0})+)lat\b/iu', '17$1$2lat', $text );
	// 2. "15+" (e.g. "<strong>15+</strong> lat doświadczenia" or standalone stat value "15+") -> "17+"
	$text = preg_replace( '/\b15(\s*)\+(?!\d)/u', '17$1+', $text );
	return $text;
}

/**
 * Recursively apply tenure replacement inside strings or unserialized arrays.
 */
function iz_child_replace_tenure_recursive( $data ) {
	if ( is_string( $data ) ) {
		return iz_child_replace_tenure_15_to_17( $data );
	}
	if ( is_array( $data ) ) {
		foreach ( $data as $k => $v ) {
			$data[ $k ] = iz_child_replace_tenure_recursive( $v );
		}
	}
	return $data;
}

/**
 * One-time safe DB migration (v2): unify printing house tenure ("od 15 lat", "15 lat", "15+ lat", "15+")
 * to "17" / "17+" across wp_posts, wp_postmeta (plain & serialized arrays), and text/HTML widgets,
 * then purge Autoptimize, WP Fastest Cache, and WP Object Cache.
 */
add_action( 'init', function() {
	if ( get_option( 'iz_migrate_tenure_17_lat_v2', '' ) === '1' ) {
		return;
	}
	global $wpdb;
	$changed = false;

	// 1. Posts, pages, products (content, excerpt, title) — covers /zebra/ ("O nas") and all other pages.
	$rows = $wpdb->get_results(
		"SELECT ID, post_title, post_content, post_excerpt FROM {$wpdb->posts}
		 WHERE post_type IN ('page', 'post', 'product')
		   AND post_status IN ('publish', 'draft', 'future', 'private')
		   AND (
		     post_content LIKE '%15%lat%' OR post_content LIKE '%15+%'
		     OR post_excerpt LIKE '%15%lat%' OR post_excerpt LIKE '%15+%'
		     OR post_title LIKE '%15%lat%' OR post_title LIKE '%15+%'
		   )"
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $rows as $row ) {
		$new_title   = iz_child_replace_tenure_15_to_17( (string) $row->post_title );
		$new_content = iz_child_replace_tenure_15_to_17( (string) $row->post_content );
		$new_excerpt = iz_child_replace_tenure_15_to_17( (string) $row->post_excerpt );
		if ( $new_title !== (string) $row->post_title || $new_content !== (string) $row->post_content || $new_excerpt !== (string) $row->post_excerpt ) {
			$wpdb->update(
				$wpdb->posts,
				array(
					'post_title'   => $new_title,
					'post_content' => $new_content,
					'post_excerpt' => $new_excerpt,
				),
				array( 'ID' => (int) $row->ID )
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_post_cache( (int) $row->ID );
			$changed = true;
		}
	}

	// 2. Postmeta values (plain strings & safely re-serialized arrays, e.g. SEO meta / page builder fields).
	$meta_rows = $wpdb->get_results(
		"SELECT meta_id, post_id, meta_value FROM {$wpdb->postmeta}
		 WHERE meta_value LIKE '%15%lat%' OR meta_value LIKE '%15+%'"
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $meta_rows as $mrow ) {
		$orig = (string) $mrow->meta_value;
		if ( is_serialized( $orig ) ) {
			$unser = @unserialize( $orig, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			if ( is_array( $unser ) ) {
				$upd_arr = iz_child_replace_tenure_recursive( $unser );
				if ( $upd_arr !== $unser ) {
					$wpdb->update(
						$wpdb->postmeta,
						array( 'meta_value' => maybe_serialize( $upd_arr ) ),
						array( 'meta_id' => (int) $mrow->meta_id )
					); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					clean_post_cache( (int) $mrow->post_id );
					$changed = true;
				}
			}
			continue;
		}
		$upd = iz_child_replace_tenure_15_to_17( $orig );
		if ( $upd !== $orig ) {
			$wpdb->update(
				$wpdb->postmeta,
				array( 'meta_value' => $upd ),
				array( 'meta_id' => (int) $mrow->meta_id )
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_post_cache( (int) $mrow->post_id );
			$changed = true;
		}
	}

	// 3. Text & Custom HTML widgets (handled safely through WP Options API).
	foreach ( array( 'widget_text', 'widget_custom_html' ) as $opt_name ) {
		$widgets = get_option( $opt_name );
		if ( ! is_array( $widgets ) ) {
			continue;
		}
		$w_changed = false;
		foreach ( $widgets as $k => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			foreach ( array( 'title', 'text', 'content' ) as $field ) {
				if ( isset( $item[ $field ] ) && is_string( $item[ $field ] ) ) {
					$upd = iz_child_replace_tenure_15_to_17( $item[ $field ] );
					if ( $upd !== $item[ $field ] ) {
						$widgets[ $k ][ $field ] = $upd;
						$w_changed               = true;
					}
				}
			}
		}
		if ( $w_changed ) {
			update_option( $opt_name, $widgets );
			$changed = true;
		}
	}

	// Purge Autoptimize, WP Fastest Cache, and WP Object Cache so updated /zebra/ content is served immediately.
	if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
		autoptimizeCache::clearall();
	}
	if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
		$GLOBALS['wp_fastest_cache']->deleteCache( true );
	} elseif ( function_exists( 'wpfc_clear_all_cache' ) ) {
		wpfc_clear_all_cache( true );
	}
	if ( function_exists( 'wp_cache_flush' ) ) {
		wp_cache_flush();
	}

	update_option( 'iz_migrate_tenure_17_lat_v2', '1', false );
}, 47 );

/**
 * Built-in lightweight Break / Announcement Pop-up (Wygląd -> Komunikat / Pop-up).
 */
if ( file_exists( get_stylesheet_directory() . '/inc/iz-break-popup.php' ) ) {
	require_once get_stylesheet_directory() . '/inc/iz-break-popup.php';
}

/**
 * Clean WooCommerce checkout fields, Polish labels, and input format placeholders.
 */
if ( file_exists( get_stylesheet_directory() . '/inc/iz-checkout-fields.php' ) ) {
	require_once get_stylesheet_directory() . '/inc/iz-checkout-fields.php';
}

/**
 * Apaczka.pl dual-account switcher (courier vs InPost Paczkomat) & manual dispatch safeguards.
 */
if ( file_exists( get_stylesheet_directory() . '/inc/iz-apaczka-accounts.php' ) ) {
	require_once get_stylesheet_directory() . '/inc/iz-apaczka-accounts.php';
}

/**
 * Online Business Card Generator (AI + vector templates + 300 DPI PDF + WooCommerce cart attach).
 */
if ( file_exists( get_stylesheet_directory() . '/inc/iz-card-generator.php' ) ) {
	require_once get_stylesheet_directory() . '/inc/iz-card-generator.php';
}

/**
 * Protect manually modified plugins (WPBakery Page Builder & WooCommerce Checkout Field Editor)
 * from manual and automatic WordPress updates.
 */
if ( ! function_exists( 'iz_get_protected_plugins' ) ) {
	function iz_get_protected_plugins() {
		return array(
			'js_composer/js_composer.php',
			'woocommerce-checkout-field-editor/woocommerce-checkout-field-editor.php',
		);
	}
}

add_filter( 'site_transient_update_plugins', function( $value ) {
	if ( is_object( $value ) && isset( $value->response ) && is_array( $value->response ) ) {
		foreach ( iz_get_protected_plugins() as $plugin_file ) {
			if ( isset( $value->response[ $plugin_file ] ) ) {
				unset( $value->response[ $plugin_file ] );
			}
		}
	}
	return $value;
}, 99 );

add_filter( 'auto_update_plugin', function( $update, $item ) {
	if ( is_object( $item ) && isset( $item->plugin ) && in_array( $item->plugin, iz_get_protected_plugins(), true ) ) {
		return false;
	}
	return $update;
}, 99, 2 );

/**
 * Hide red CodeCanyon/ThemeComplete promo banner under Extra Product Options on Plugins screen.
 */
add_action( 'admin_head', function() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'plugins' !== $screen->id ) {
		return;
	}
	echo '<style>
		tr[data-plugin*="tm-extra-product-options"] + tr.plugin-update-tr,
		tr[data-plugin*="tm-extra-product-options"] + tr.plugin-update-tr .update-message,
		tr[data-plugin*="tm-extra-product-options"] + tr.plugin-update-tr .notice {
			display: none !important;
		}
	</style>';
} );

/**
 * LCP & Performance: reset first-row tile counter, preload LCP image with fetchpriority="high",
 * prevent lazy-loading on first-row tiles and hover-only images, and drop unused editor CSS on frontend.
 */
add_action( 'woocommerce_before_shop_loop', function() {
	$GLOBALS['iz_product_tile_idx'] = 0;
}, 1 );

add_action( 'wp_head', function() {
	$img_id = 0;
	$size   = 'woocommerce_single';
	$sizes  = '';
	if ( function_exists( 'is_product' ) && is_product() ) {
		$img_id = (int) get_post_thumbnail_id( get_queried_object_id() );
		$sizes  = '(max-width: 800px) 100vw, 800px';
	} elseif ( is_front_page() || is_page( 'drukujemy' ) || ( function_exists( 'is_shop' ) && is_shop() ) ) {
		// Pierwszy kafelek w pierwszym rzędzie siatki ofertowej (Wizytówki, ID 70675).
		$img_id = (int) get_post_thumbnail_id( 70675 );
		$sizes  = '(max-width: 767px) 46vw, (max-width: 1199px) 30vw, 240px';
	} elseif ( is_single() ) {
		$img_id = (int) get_post_thumbnail_id( get_queried_object_id() );
		$size   = 'large';
		$sizes  = '(max-width: 820px) 100vw, 760px';
	} elseif ( is_home() ) {
		$latest = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
			)
		);
		if ( ! empty( $latest[0] ) ) {
			$img_id = (int) get_post_thumbnail_id( (int) $latest[0] );
			$size   = 'large';
			$sizes  = '(max-width: 767px) 100vw, 680px';
		}
	} elseif ( is_page() ) {
		$img_id = (int) get_post_thumbnail_id( get_queried_object_id() );
		$size   = 'large';
		$sizes  = '(max-width: 820px) 100vw, 800px';
	}
	if ( $img_id <= 0 ) {
		return;
	}
	$href   = wp_get_attachment_image_url( $img_id, $size );
	$srcset = wp_get_attachment_image_srcset( $img_id, $size );
	if ( ! $href ) {
		return;
	}
	echo '<link rel="preload" as="image" href="' . esc_url( $href ) . '"'
		. ( $srcset ? ' imagesrcset="' . esc_attr( $srcset ) . '"' : '' )
		. ( $sizes ? ' imagesizes="' . esc_attr( $sizes ) . '"' : '' )
		. ' fetchpriority="high">' . "\n";
}, 2 );

add_filter( 'autoptimize_filter_imgopt_lazyload_exclude_classes', function( $classes ) {
	$extra = array( 'skip-lazy', 'no-lazyload', 'iz-pw-tile__img--hover', 'iz-article__img', 'iz-blog-featured__img', 'iz-vp-thumb-img' );
	if ( is_array( $classes ) ) {
		return array_values( array_unique( array_merge( $classes, $extra ) ) );
	}
	return $extra;
} );

add_action( 'wp_enqueue_scripts', function() {
	if ( ! is_admin() ) {
		wp_dequeue_style( 'metaslider-blocks-editor-css' );
	}
}, 100 );

/**
 * Anti-spam: automatically reject comments and WooCommerce product reviews
 * containing links in the comment body or author URL field (no DB insert, no email).
 */
add_filter( 'preprocess_comment', function( $commentdata ) {
	if ( ! is_array( $commentdata ) ) {
		return $commentdata;
	}

	$content    = isset( $commentdata['comment_content'] ) ? wp_unslash( (string) $commentdata['comment_content'] ) : '';
	$author_url = isset( $commentdata['comment_author_url'] ) ? wp_unslash( (string) $commentdata['comment_author_url'] ) : '';
	$haystack   = $content . "\n" . $author_url;

	$has_link = false;
	$blocked  = array(
		'[url=',
		'[/url]',
		'[link=',
		'[/link]',
		'http://',
		'https://',
		'www.',
	);

	foreach ( $blocked as $needle ) {
		if ( false !== stripos( $haystack, $needle ) ) {
			$has_link = true;
			break;
		}
	}

	if ( ! $has_link && preg_match( '/<a\s+href/i', $haystack ) ) {
		$has_link = true;
	}

	if ( $has_link ) {
		wp_die(
			esc_html__( 'Komentarze oraz opinie zawierające linki nie są akceptowane.', 'izebra-aqua' ),
			esc_html__( 'Komentarz odrzucony', 'izebra-aqua' ),
			array(
				'response'  => 403,
				'back_link' => true,
			)
		);
	}

	return $commentdata;
}, 1 );
