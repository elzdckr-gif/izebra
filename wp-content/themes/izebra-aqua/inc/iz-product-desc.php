<?php
/**
 * Product descriptions: render-time structure (classes + wrappers only).
 *
 * SEO safety: no text, heading, link, attribute or image is removed or changed. We only add CSS classes
 * (iz-desc*, iz-desc-media, iz-desc-contact ...) so the stylesheet can lay descriptions out as clean sections.
 * Descriptions stored in the database are not modified.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function iz_child_add_class( DOMElement $el, $class ) {
	$cur = trim( (string) $el->getAttribute( 'class' ) );
	foreach ( explode( ' ', $class ) as $c ) {
		if ( '' !== $c && false === strpos( ' ' . $cur . ' ', ' ' . $c . ' ' ) ) {
			$cur .= ( '' === $cur ? '' : ' ' ) . $c;
		}
	}
	$el->setAttribute( 'class', $cur );
}


/**
 * Aqua Splash panoramic banner (pure HTML/CSS, 1200x360 ratio) used in place of the old raster banners
 * inside product descriptions. Old files stay in the Media Library untouched; stored descriptions are not edited.
 */
function iz_child_banner_data( $slug, $title ) {
	$std   = array( 'Druk cyfrowy Xerox 2400 dpi', 'Standard 2–4 dni rob. lub Express 24h', 'Wysyłka DPD / InPost' );
	$map   = array(
		'wizytowka'                     => array( 'Wizytówki', 'Papier 350 g, gruby laminat – mat, błysk, Soft Touch', array( '200 szt. od 55 zł', 'Standard 2–4 dni rob.', 'Express 24h do 12:00' ) ),
		'ulotki'                        => array( 'Ulotki', 'A6, A5, A4, DL i składane – wyraziste kolory CMYK', $std ),
		'plakaty'                       => array( 'Plakaty', 'A3, A2, A1, B2, B1 – wydruk wysokiej jakości', $std ),
		'papier-firmowy'                => array( 'Papier firmowy', 'A4 • offset 90 g • kolor', $std ),
		'kalendarze'                    => array( 'Kalendarze', 'Listkowe i ścienne A3', $std ),
		'dyplomya4'                     => array( 'Dyplomy A4', 'Papier ozdobny 300 g', $std ),
		'naklejki'                      => array( 'Naklejki', 'Folia, papier, cięcie na wymiar', $std ),
		'koperty-firmowe-2'             => array( 'Koperty firmowe', 'DL, C5, C4 – z Twoim logo', $std ),
		'teczki-ofertowe'               => array( 'Teczki ofertowe', 'Format A4 • jednobigowe i dwubigowe', array( 'Miejsce na wizytówkę', 'Zadruk zewnętrzny', 'Realizacja do 10 dni rob.' ) ),
		'bilety-perforowane-numerowane' => array( 'Bilety', 'Numeracja i perforacja', $std ),
		'banery'                        => array( 'Banery reklamowe', 'Oczkowanie i zgrzew – cena za m²', $std ),
		'inne-wydruki'                  => array( 'Inne wydruki', 'Nietypowe i indywidualne zlecenia', $std ),
	);
	$alias = array( 'wizytowki-expres' => 'wizytowka', 'ulotki-express' => 'ulotki', 'plakaty-express' => 'plakaty' );
	$key   = isset( $alias[ $slug ] ) ? $alias[ $slug ] : $slug;
	if ( isset( $map[ $key ] ) ) {
		return array( 'title' => $map[ $key ][0], 'sub' => $map[ $key ][1], 'chips' => $map[ $key ][2] );
	}
	return array( 'title' => $title, 'sub' => 'Druk online w Warszawie – szybka realizacja', 'chips' => $std );
}

function iz_child_banner_xml( $slug, $title, $alt, $express ) {
	$d     = iz_child_banner_data( $slug, $title );
	$chips = '';
	foreach ( $d['chips'] as $c ) {
		$chips .= '<li class="iz-banner__chip">' . esc_html( $c ) . '</li>';
	}
	return '<div class="iz-banner" role="img" aria-label="' . esc_attr( $alt ) . '">'
		. '<div class="iz-banner__main">'
		. '<span class="iz-banner__eyebrow">Drukarnia online iZebra.pl</span>'
		. '<strong class="iz-banner__title">' . esc_html( $d['title'] ) . '</strong>'
		. '<span class="iz-banner__sub">' . esc_html( $d['sub'] ) . '</span>'
		. '<ul class="iz-banner__chips">' . $chips . '</ul>'
		. '</div>'
		. '<div class="iz-banner__art" aria-hidden="true"><i></i><i></i><i></i></div>'
		. ( $express ? '<span class="iz-banner__express">EXPRESS 24h</span>' : '' )
		. '</div>';
}

/**
 * Is this <img> an old wide promotional banner (>= 700 px wide, ratio 1.3 - 2.6)?
 */
function iz_child_is_old_banner( DOMElement $img ) {
	$w = (int) $img->getAttribute( 'width' );
	$h = (int) $img->getAttribute( 'height' );
	if ( ( ! $w || ! $h ) && preg_match( '/wp-image-(\d+)/', (string) $img->getAttribute( 'class' ), $m ) ) {
		$meta = wp_get_attachment_metadata( (int) $m[1] );
		$w    = isset( $meta['width'] ) ? (int) $meta['width'] : 0;
		$h    = isset( $meta['height'] ) ? (int) $meta['height'] : 0;
	}
	if ( $w < 700 || $h < 200 ) {
		return false;
	}
	$ratio = $w / $h;
	return ( $ratio >= 1.3 && $ratio <= 2.6 );
}
function iz_child_structure_description( $html ) {
	if ( ! class_exists( 'DOMDocument' ) || '' === trim( $html ) || strlen( $html ) > 400000 || false !== strpos( $html, 'iz-desc' ) ) {
		return $html;
	}

	$prev = libxml_use_internal_errors( true );
	$dom  = new DOMDocument( '1.0', 'UTF-8' );
	$ok   = $dom->loadHTML( '<?xml encoding="utf-8" ?><div id="iz-desc-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );
	if ( ! $ok ) {
		return $html;
	}

	$root = $dom->getElementById( 'iz-desc-root' );
	if ( ! $root ) {
		return $html;
	}
	$xp = new DOMXPath( $dom );

	$prod_obj     = get_queried_object();
	$prod_slug    = ( $prod_obj && isset( $prod_obj->post_name ) ) ? $prod_obj->post_name : '';
	$prod_title   = ( $prod_obj && isset( $prod_obj->post_title ) ) ? $prod_obj->post_title : '';
	$prod_express = function_exists( 'iz_child_product_has_express' ) && iz_child_product_has_express( $prod_slug );
	$banner_count  = 0;

	// 1. Banners / images: block that only wraps an image becomes a rounded, size-limited media block.
	foreach ( $xp->query( './/img', $root ) as $img ) {
		$parent = $img->parentNode;
		if ( $parent instanceof DOMElement && 'a' === strtolower( $parent->nodeName ) && $parent->parentNode instanceof DOMElement ) {
			$parent = $parent->parentNode;
		}
		if ( $parent instanceof DOMElement && in_array( strtolower( $parent->nodeName ), array( 'p', 'div', 'figure' ), true ) && '' === trim( $parent->textContent ) ) {
			iz_child_add_class( $parent, 'iz-desc-media' );
			$next = $parent->nextSibling;
			while ( $next && XML_ELEMENT_NODE !== $next->nodeType ) {
				$next = $next->nextSibling;
			}
			if ( $next instanceof DOMElement && 'p' === strtolower( $next->nodeName ) ) {
				iz_child_add_class( $next, 'iz-desc-lead' );
			}
			// Swap the old raster banner for the Aqua Splash CSS banner (max 3 per description).
			if ( $banner_count < 3 && apply_filters( 'iz_child_replace_desc_banners', true ) && iz_child_is_old_banner( $img ) ) {
				$frag = $dom->createDocumentFragment();
				$xml  = iz_child_banner_xml( $prod_slug, $prod_title, $img->getAttribute( 'alt' ) ?: $prod_title, $prod_express );
				if ( $frag->appendXML( $xml ) ) {
					$link = $img->parentNode;
					if ( $link instanceof DOMElement && 'a' === strtolower( $link->nodeName ) && $link->getAttribute( 'href' ) ) {
						$wrap = $dom->createElement( 'a' );
						$wrap->setAttribute( 'href', $link->getAttribute( 'href' ) );
						$wrap->setAttribute( 'class', 'iz-banner-link' );
						$wrap->appendChild( $frag );
						$new_node = $wrap;
					} else {
						$new_node = $frag;
					}
					$parent->parentNode->replaceChild( $new_node, $parent );
					$banner_count++;
					continue;
				}
			}
		}
		iz_child_add_class( $img, 'iz-desc-img' );
	}

	// 2. Lists get turquoise markers via CSS class (skip banner chip lists).
	foreach ( $xp->query( './/ul|.//ol', $root ) as $list ) {
		if ( $list instanceof DOMElement && false !== strpos( ' ' . $list->getAttribute( 'class' ) . ' ', ' iz-banner__chips ' ) ) {
			continue;
		}
		iz_child_add_class( $list, 'iz-desc-list' );
	}

	// 3. Contact paragraph/blocks near the end (mailto:, tel:, /kontakt) become a unified box.
	$tops = array();
	foreach ( $root->childNodes as $child ) {
		if ( $child instanceof DOMElement ) {
			$tops[] = $child;
		}
	}
	$tail = array_slice( $tops, -3 );
	foreach ( $tail as $node ) {
		if ( in_array( strtolower( $node->nodeName ), array( 'p', 'div' ), true ) && mb_strlen( $node->textContent ) < 600 ) {
			foreach ( $xp->query( './/a[@href]', $node ) as $a ) {
				$href = strtolower( (string) $a->getAttribute( 'href' ) );
				if ( 0 === strpos( $href, 'mailto:' ) || 0 === strpos( $href, 'tel:' ) || false !== strpos( $href, '/kontakt' ) ) {
					iz_child_add_class( $node, 'iz-desc-contact' );
					break;
				}
			}
		}
	}

	// 4. Headings, tables, quotes.
	foreach ( $xp->query( './/h2|.//h3|.//h4', $root ) as $h ) {
		iz_child_add_class( $h, 'iz-desc-heading' );
	}
	foreach ( $xp->query( './/table', $root ) as $t ) {
		iz_child_add_class( $t, 'iz-desc-table' );
	}

	$out = '';
	foreach ( $root->childNodes as $child ) {
		$out .= $dom->saveHTML( $child );
	}
	if ( '' === trim( wp_strip_all_tags( $out ) ) && false === stripos( $out, '<img' ) ) {
		return $html;
	}
	return '<div class="iz-desc">' . $out . '</div>';
}

add_filter( 'the_content', function( $content ) {
	if ( ! function_exists( 'is_product' ) || ! is_product() || ! is_string( $content ) ) {
		return $content;
	}
	if ( (int) get_the_ID() !== (int) get_queried_object_id() ) {
		return $content;
	}
	return iz_child_structure_description( $content );
}, 40 );
