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
		}
		iz_child_add_class( $img, 'iz-desc-img' );
	}

	// 2. Lists get turkish markers via CSS class.
	foreach ( $xp->query( './/ul|.//ol', $root ) as $list ) {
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
