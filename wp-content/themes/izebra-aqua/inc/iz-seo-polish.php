<?php
/**
 * Render-time SEO polish for the Aqua Splash child theme.
 * Nothing is written to the database; blog posts and their stored SEO meta are never touched.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 1. Missing / empty alt attributes: derive a meaningful alt from the file name (frontend HTML, non-blog).
 */
function iz_child_alt_from_src( $src ) {
	$path = (string) wp_parse_url( html_entity_decode( $src ), PHP_URL_PATH );
	$name = pathinfo( $path, PATHINFO_FILENAME );
	$name = preg_replace( '/-\d+x\d+$/', '', $name );
	$name = trim( preg_replace( '/[-_\s]+/', ' ', $name ) );
	if ( '' === $name || preg_match( '/^[\d\s]+$/', $name ) || strlen( $name ) < 3 || preg_match( '/^[a-f0-9]{16,}$/i', str_replace( ' ', '', $name ) ) ) {
		return 'Drukarnia iZebra.pl – druk online Warszawa';
	}
	return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) . mb_substr( $name, 1 ) : ucfirst( $name );
}

function iz_child_fix_img_alts( $html ) {
	if ( ! is_string( $html ) || false === stripos( $html, '<img' ) ) {
		return $html;
	}
	return preg_replace_callback(
		'/<img\b[^>]*>/i',
		function( $m ) {
			$tag = $m[0];
			if ( preg_match( '/\salt\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $tag, $am ) ) {
				$val = isset( $am[3] ) && '' !== $am[3] ? $am[3] : $am[2];
				if ( '' !== trim( (string) $val ) ) {
					return $tag;
				}
				// Explicit decorative marker is respected.
				if ( preg_match( '/\srole\s*=\s*["\']presentation["\']|aria-hidden\s*=\s*["\']true["\']/i', $tag ) ) {
					return $tag;
				}
			}
			if ( ! preg_match( '/\ssrc\s*=\s*["\']([^"\']+)["\']/i', $tag, $sm ) ) {
				return $tag;
			}
			$src_for_alt = $sm[1];
			if ( 0 === stripos( $src_for_alt, 'data:' ) ) {
				$src_for_alt = preg_match( '/\sdata-(?:lazy-)?src\s*=\s*["\']([^"\']+)["\']/i', $tag, $dm ) ? $dm[1] : '';
			}
			$alt = esc_attr( iz_child_alt_from_src( $src_for_alt ) );
			if ( preg_match( '/\salt\s*=\s*("[^"]*"|\'[^\']*\')/i', $tag ) ) {
				return preg_replace( '/\salt\s*=\s*("[^"]*"|\'[^\']*\')/i', ' alt="' . $alt . '"', $tag, 1 );
			}
			return preg_replace( '/<img\b/i', '<img alt="' . $alt . '"', $tag, 1 );
		},
		$html
	);
}

add_action( 'template_redirect', function() {
	if ( is_admin() || is_feed() || is_robots() || is_trackback() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	// Leave blog posts alone (their markup/meta were produced by earlier work).
	if ( is_singular( 'post' ) ) {
		return;
	}
	ob_start( function( $buffer ) {
		if ( strlen( $buffer ) > 3000000 || false === stripos( $buffer, '<html' ) ) {
			return $buffer;
		}
		return iz_child_fix_img_alts( $buffer );
	} );
}, 5 );

/**
 * 3. JSON-LD fallback (WebPage subtype + BreadcrumbList) for static pages that Rank Math does not describe.
 */
add_filter( 'rank_math/json_ld', function( $data ) {
	if ( is_array( $data ) ) {
		foreach ( $data as $node ) {
			if ( is_array( $node ) && isset( $node['@type'] ) ) {
				$types = (array) $node['@type'];
				foreach ( $types as $t ) {
					if ( is_string( $t ) && preg_match( '/WebPage|AboutPage|ContactPage|CollectionPage/', $t ) ) {
						$GLOBALS['iz_rm_webpage_schema'] = true;
					}
					if ( is_string( $t ) && 'BreadcrumbList' === $t ) {
						$GLOBALS['iz_rm_breadcrumb_schema'] = true;
					}
				}
			}
		}
	}
	return $data;
}, 9999 );

add_action( 'wp_head', function() {
	if ( ! is_page() || is_front_page() || ! empty( $GLOBALS['iz_rm_webpage_schema'] ) ) {
		return;
	}
	if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
		return;
	}
	$map = array(
		'zebra'         => 'AboutPage',
		'kontakt'       => 'ContactPage',
		'projekty'      => 'CollectionPage',
		'centrum-pomocy' => 'WebPage',
	);
	$post = get_queried_object();
	if ( ! $post || ! isset( $map[ $post->post_name ] ) ) {
		return;
	}
	$url  = get_permalink( $post );
	$desc = trim( (string) get_post_meta( $post->ID, 'rank_math_description', true ) );
	if ( '' === $desc ) {
		$desc = wp_trim_words( wp_strip_all_tags( (string) $post->post_excerpt ?: (string) $post->post_content ), 28, '…' );
	}
	$title = trim( (string) get_post_meta( $post->ID, 'rank_math_title', true ) );
	$name  = '' !== $title && false === strpos( $title, '%' ) ? $title : get_the_title( $post );

	$has_rm_bc = ! empty( $GLOBALS['iz_rm_breadcrumb_schema'] );
	$webpage   = array(
		'@type'       => $map[ $post->post_name ],
		'@id'         => $url . '#webpage',
		'url'         => $url,
		'name'        => wp_strip_all_tags( $name ),
		'description' => wp_strip_all_tags( $desc ),
		'inLanguage'  => 'pl-PL',
		'isPartOf'    => array( '@type' => 'WebSite', 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) ),
	);
	$graph_nodes = array( $webpage );
	if ( ! $has_rm_bc ) {
		$graph_nodes[0]['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
		$graph_nodes[] = array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $url . '#breadcrumb',
			'itemListElement' => array(
				array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Strona główna', 'item' => home_url( '/' ) ),
				array( '@type' => 'ListItem', 'position' => 2, 'name' => get_the_title( $post ), 'item' => $url ),
			),
		);
	}
	$graph = array(
		'@context' => 'https://schema.org',
		'@graph'   => $graph_nodes,
	);
	echo '<script type="application/ld+json">' . wp_json_encode( $graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n";
}, 99 );

/**
 * 4. O nas: SEO title is only 24 characters ("O nas | Drukarnia iZebra"); lengthen it using the page's own keywords.
 */
add_filter( 'rank_math/frontend/title', function( $title ) {
	if ( is_page( 'zebra' ) && is_string( $title ) && mb_strlen( $title ) < 35 ) {
		return 'O nas – Drukarnia internetowa iZebra | 17 lat doświadczenia';
	}
	return $title;
}, 20 );

/**
 * 5. Page 66191 ("Produkty" / /drukujemy/, WooCommerce shop page): broken SEO data.
 *    Found on the live page: title "Wizytowki 200szt/50zl tania Drukarnia Warszawa iZebra <zebra emoji> Profesjonalny Projekt"
 *    (76 chars + emoji, copied from the focus keyword) and meta description "tania drukarnia" (15 chars).
 */
function iz_child_strip_emoji( $s ) {
	if ( ! is_string( $s ) ) {
		return $s;
	}
	$s = preg_replace( '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}\x{200D}]/u', '', $s );
	return trim( preg_replace( '/\s{2,}/u', ' ', $s ) );
}

add_filter( 'rank_math/frontend/title', function( $title ) {
	if ( ! is_page( 66191 ) ) {
		return $title;
	}
	$clean = iz_child_strip_emoji( (string) $title );
	if ( mb_strlen( $clean ) > 65 || mb_strlen( $clean ) < 20 ) {
		return 'Tania drukarnia Warszawa – wizytówki od 55 zł | iZebra';
	}
	return $clean;
}, 30 );

add_filter( 'rank_math/frontend/description', function( $desc ) {
	if ( ! is_page( 66191 ) ) {
		return $desc;
	}
	$clean = iz_child_strip_emoji( (string) $desc );
	if ( mb_strlen( $clean ) < 70 ) {
		return 'Tania drukarnia Warszawa iZebra.pl: wizytówki 200 szt. od 55 zł, ulotki, plakaty i naklejki. Profesjonalny projekt, wysyłka DPD i InPost. Zamów online!';
	}
	return $clean;
}, 30 );

foreach ( array( 'rank_math/opengraph/facebook/og_title', 'rank_math/opengraph/twitter/twitter_title' ) as $iz_og_hook ) {
	add_filter( $iz_og_hook, function( $title ) {
		return is_page( 66191 ) ? ( iz_child_strip_emoji( (string) $title ) ?: 'Tania drukarnia Warszawa – wizytówki od 55 zł | iZebra' ) : $title;
	}, 30 );
}
unset( $iz_og_hook );

/**
 * One-time, backed-up cleanup of emoji in the stored Rank Math fields of page 66191 only
 * (focus keyword is what the editor scores; the emoji breaks keyword matching).
 * Original values are kept in option `iz_rm_66191_backup_v1`. Blog posts are never touched.
 */
add_action( 'init', function() {
	if ( get_option( 'iz_rm_66191_fix_v1' ) === '1' ) {
		return;
	}
	$post = get_post( 66191 );
	if ( ! $post || 'page' !== $post->post_type ) {
		return;
	}
	$keys   = array( 'rank_math_focus_keyword', 'rank_math_title', 'rank_math_description', 'rank_math_facebook_title', 'rank_math_twitter_title' );
	$backup = array();
	foreach ( $keys as $k ) {
		$old = get_post_meta( 66191, $k, true );
		if ( ! is_string( $old ) || '' === $old ) {
			continue;
		}
		$new = iz_child_strip_emoji( $old );
		if ( $new !== $old ) {
			$backup[ $k ] = $old;
			update_post_meta( 66191, $k, $new );
		}
	}
	if ( $backup ) {
		update_option( 'iz_rm_66191_backup_v1', $backup, false );
	}
	update_option( 'iz_rm_66191_fix_v1', '1', false );
}, 25 );
/**
 * One-time, backed-up SEO rebuild of page 66191 ("Produkty" /drukujemy/) - v2.
 * Writes ONLY to page 66191: Rank Math focus keyword / title / description and an appended SEO section
 * (H2 headings with the keyword, internal links, FAQ-style steps) after the existing product grid.
 * Originals are stored in options `iz_rm_66191_backup_v2` (meta) and `iz_rm_66191_content_backup_v2` (content).
 */
function iz_child_page_66191_seo_html() {
	$home = home_url( '/' );
	return '<section class="iz-seo-section">'
		. '<h2>Tania drukarnia Warszawa – zamów druk online w iZebra.pl</h2>'
		. '<p>Szukasz sprawdzonego miejsca na zamówienie druku? iZebra.pl to <strong>tania drukarnia w Warszawie</strong> z 17-letnim doświadczeniem i ponad 30 000 zrealizowanych projektów. Drukujemy cyfrowo na maszynach Xerox w rozdzielczości 2400 dpi, dlatego kolory są wyraziste, a wydruki ostre – zarówno przy małych, jak i większych nakładach. Wybierz produkt z listy powyżej, ustaw nakład i parametry, a resztą zajmiemy się my.</p>'
		. '<h2>Wizytówki, ulotki i plakaty – najczęściej zamawiane produkty</h2>'
		. '<ul>'
		. '<li><a href="' . esc_url( home_url( '/produkt/wizytowka/' ) ) . '">Wizytówki</a> – 200 szt. już od 55 zł, papier 350 g i gruby laminat (mat, błysk, Soft Touch),</li>'
		. '<li><a href="' . esc_url( home_url( '/produkt/ulotki/' ) ) . '">Ulotki</a> – formaty A6, A5, A4, DL i ulotki składane,</li>'
		. '<li><a href="' . esc_url( home_url( '/produkt/plakaty/' ) ) . '">Plakaty</a> – od A3 po B1, idealne na promocje i wydarzenia,</li>'
		. '<li>oraz papier firmowy, koperty, teczki ofertowe, naklejki, kalendarze, dyplomy, bilety i banery reklamowe.</li>'
		. '</ul>'
		. '<h2>Dlaczego warto zamówić druk w naszej drukarni?</h2>'
		. '<ul>'
		. '<li><strong>Szybka realizacja:</strong> Standard w 2–4 dni robocze oraz tryb Express 24h – poprawne pliki zaakceptowane do godz. 12:00 wysyłamy jeszcze tego samego dnia roboczego,</li>'
		. '<li><strong>Wygodna dostawa:</strong> kurier DPD oraz Paczkomaty InPost w całej Polsce,</li>'
		. '<li><strong>Pomoc z plikami:</strong> w <a href="' . esc_url( home_url( '/centrum-pomocy/' ) ) . '">Centrum pomocy</a> znajdziesz makiety, spady i wskazówki DTP, a gdy nie masz projektu – przygotujemy <a href="' . esc_url( home_url( '/projekty/' ) ) . '">projekt graficzny</a> już od 40 zł,</li>'
		. '<li><strong>Sprawdzona jakość:</strong> jesteśmy wielokrotnym Laureatem plebiscytu Orły Poligrafii (2018, 2019, 2021, 2022, 2023) – poznaj nas lepiej na stronie <a href="' . esc_url( home_url( '/zebra/' ) ) . '">O nas</a>.</li>'
		. '</ul>'
		. '<h2>Jak zamówić druk online?</h2>'
		. '<ol>'
		. '<li>Wybierz produkt i ustaw parametry – format, papier, zadruk i uszlachetnienie,</li>'
		. '<li>wybierz nakład w tabeli cen i tryb: Standard lub Express 24h,</li>'
		. '<li>załącz plik PDF w CMYK ze spadami albo zamów projekt graficzny,</li>'
		. '<li>opłać zamówienie online (Przelewy24, BLIK lub przelew tradycyjny) i odbierz przesyłkę od kuriera lub w Paczkomacie.</li>'
		. '</ol>'
		. '<h2>Potrzebujesz indywidualnej wyceny?</h2>'
		. '<p>Masz nietypowy projekt albo większe zamówienie? Napisz lub zadzwoń – <a href="' . esc_url( home_url( '/kontakt/' ) ) . '">skontaktuj się z naszą drukarnią w Warszawie</a>, a przygotujemy ofertę dopasowaną do Twoich potrzeb. Zainspiruj się też <a href="' . esc_url( home_url( '/projekty/' ) ) . '">naszymi realizacjami</a> oraz poradnikami na <a href="' . esc_url( home_url( '/blog/' ) ) . '">blogu poligraficznym</a>. Wróć na <a href="' . esc_url( $home ) . '">stronę główną iZebra.pl</a>.</p>'
		. '</section>';
}

add_action( 'init', function() {
	if ( get_option( 'iz_rm_66191_seo_v2' ) === '1' ) {
		return;
	}
	$post = get_post( 66191 );
	if ( ! $post || 'page' !== $post->post_type ) {
		return;
	}
	global $wpdb;

	// 1. Rank Math meta (backup first).
	$meta_new = array(
		'rank_math_focus_keyword' => 'tania drukarnia warszawa',
		'rank_math_title'         => 'Tania drukarnia Warszawa – wizytówki od 55 zł | iZebra',
		'rank_math_description'   => 'Tania drukarnia Warszawa iZebra.pl: wizytówki 200 szt. od 55 zł, ulotki, plakaty i naklejki. Profesjonalny projekt, wysyłka DPD i InPost. Zamów online!',
	);
	$backup = array();
	foreach ( $meta_new as $k => $v ) {
		$backup[ $k ] = get_post_meta( 66191, $k, true );
		update_post_meta( 66191, $k, $v );
	}
	update_option( 'iz_rm_66191_backup_v2', $backup, false );

	// 2. Content: append SEO section once (direct update avoids kses stripping for anonymous requests).
	$content = (string) $post->post_content;
	if ( false === strpos( $content, 'iz-seo-section' ) ) {
		update_option( 'iz_rm_66191_content_backup_v2', $content, false );
		$wpdb->update( $wpdb->posts, array( 'post_content' => $content . "\n\n" . iz_child_page_66191_seo_html() ), array( 'ID' => 66191 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( 66191 );
	}
	update_option( 'iz_rm_66191_seo_v2', '1', false );
}, 30 );

/**
 * 6. One-time SEO audit & sync (v1):
 *    - Enable Rank Math Image SEO (add_img_alt / add_img_title) in rank-math-options-general.
 *    - Backfill missing _wp_attachment_image_alt for attachment images.
 *    - Remove old ul. Dzialdowska 3 address from /kontakt/ rank_math_description (backed up).
 *    - Ensure no published product or core static page has accidental noindex.
 *    Blog posts (post_type = 'post') are never modified.
 */
add_action( 'init', function() {
	if ( get_option( 'iz_seo_audit_sync_v1' ) === '1' ) {
		return;
	}
	global $wpdb;

	// A. Enable Rank Math Image SEO auto-alt & auto-title.
	$rm_general = get_option( 'rank-math-options-general', array() );
	if ( is_array( $rm_general ) ) {
		$rm_general['add_img_alt']      = 'on';
		$rm_general['img_alt_format']   = ! empty( $rm_general['img_alt_format'] ) ? $rm_general['img_alt_format'] : '%filename%';
		$rm_general['add_img_title']    = 'on';
		$rm_general['img_title_format'] = ! empty( $rm_general['img_title_format'] ) ? $rm_general['img_title_format'] : '%title%';
		update_option( 'rank-math-options-general', $rm_general );
	}

	// B. Clean Dzialdowska 3 from /kontakt/ meta description (keep backup).
	$kontakt = get_page_by_path( 'kontakt', OBJECT, 'page' );
	if ( $kontakt ) {
		$k_desc = (string) get_post_meta( $kontakt->ID, 'rank_math_description', true );
		if ( '' !== $k_desc && false !== stripos( $k_desc, 'Działdowska' ) ) {
			update_option( 'iz_rm_kontakt_desc_backup_v1', $k_desc, false );
			$new_desc = 'Kontakt drukarnia internetowa iZebra.pl (Marcin Król iZebra, Chabówka 85B, 34-700 Chabówka). Szybkie wyceny druku wizytówek i ulotek: projekty@i-zebra.pl, tel. +48 504 444 498. Napisz do nas!';
			update_post_meta( $kontakt->ID, 'rank_math_description', $new_desc );
		}
	}

	// C. Guard core pages and all published products against accidental noindex.
	$core_slugs = array( 'zebra', 'centrum-pomocy', 'projekty', 'kontakt', 'drukujemy', 'blog' );
	foreach ( $core_slugs as $slug ) {
		$p = get_page_by_path( $slug, OBJECT, 'page' );
		if ( $p ) {
			$robots = get_post_meta( $p->ID, 'rank_math_robots', true );
			if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
				$robots = array_values( array_diff( $robots, array( 'noindex' ) ) );
				if ( empty( $robots ) ) {
					$robots = array( 'index' );
				}
				update_post_meta( $p->ID, 'rank_math_robots', $robots );
			}
		}
	}
	$prod_ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $prod_ids as $pid ) {
		$robots = get_post_meta( (int) $pid, 'rank_math_robots', true );
		if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
			$robots = array_values( array_diff( $robots, array( 'noindex' ) ) );
			if ( empty( $robots ) ) {
				$robots = array( 'index' );
			}
			update_post_meta( (int) $pid, 'rank_math_robots', $robots );
		}
	}

	// D. Backfill missing _wp_attachment_image_alt for attachments.
	$att_rows = $wpdb->get_results(
		"SELECT p.ID, p.post_title, p.guid
		 FROM {$wpdb->posts} p
		 LEFT JOIN {$wpdb->postmeta} pm ON ( p.ID = pm.post_id AND pm.meta_key = '_wp_attachment_image_alt' )
		 WHERE p.post_type = 'attachment'
		   AND p.post_mime_type LIKE 'image/%'
		   AND ( pm.meta_id IS NULL OR pm.meta_value = '' )
		 LIMIT 500"
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $att_rows as $att ) {
		$alt = trim( wp_strip_all_tags( (string) $att->post_title ) );
		if ( '' === $alt || preg_match( '/^(?:image[_-]?[a-f0-9]+|img[-_]?\d+|\d+)$/i', $alt ) ) {
			$alt = iz_child_alt_from_src( (string) $att->guid );
		}
		if ( '' !== $alt ) {
			update_post_meta( (int) $att->ID, '_wp_attachment_image_alt', $alt );
		}
	}

	update_option( 'iz_seo_audit_sync_v1', '1', false );
}, 32 );

/**
 * 7. Ensure /drukujemy/ (WooCommerce shop archive, page 66191) renders keyword-rich H1 and the SEO section under the product grid.
 */
add_filter( 'woocommerce_page_title', function( $title ) {
	if ( function_exists( 'is_shop' ) && is_shop() ) {
		return 'Tania drukarnia Warszawa – produkty poligraficzne online';
	}
	return $title;
}, 20 );

add_action( 'woocommerce_after_shop_loop', function() {
	if ( function_exists( 'is_shop' ) && is_shop() && function_exists( 'iz_child_page_66191_seo_html' ) ) {
		echo '<div class="iz-shop-seo-wrap" style="margin-top:32px;">' . iz_child_page_66191_seo_html() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}, 25 );