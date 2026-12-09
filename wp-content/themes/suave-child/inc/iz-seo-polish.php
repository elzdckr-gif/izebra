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

	$graph = array(
		'@context' => 'https://schema.org',
		'@graph'   => array(
			array(
				'@type'       => $map[ $post->post_name ],
				'@id'         => $url . '#webpage',
				'url'         => $url,
				'name'        => wp_strip_all_tags( $name ),
				'description' => wp_strip_all_tags( $desc ),
				'inLanguage'  => 'pl-PL',
				'isPartOf'    => array( '@type' => 'WebSite', 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) ),
				'breadcrumb'  => array( '@id' => $url . '#breadcrumb' ),
			),
			array(
				'@type'           => 'BreadcrumbList',
				'@id'             => $url . '#breadcrumb',
				'itemListElement' => array(
					array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Strona główna', 'item' => home_url( '/' ) ),
					array( '@type' => 'ListItem', 'position' => 2, 'name' => get_the_title( $post ), 'item' => $url ),
				),
			),
		),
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
