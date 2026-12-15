<?php
/**
 * Serwerowy estymator wyniku Rank Math (0-100) odtwarzajacy wagi testow analyzer.js (locale pl).
 * UWAGA: to ESTYMACJA po stronie serwera. Autorytatywny wynik Rank Math liczy edytor (JS) przy zapisie wpisu.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'iz_pages_seo_extract_metrics' ) ) {
    /**
     * Analizuje wyrenderowaną treść HTML strony (nagłówki H1/H2/H3, słowa, linki wew/zew, obrazki i alt).
     */
    function iz_pages_seo_extract_metrics( $html ) {
        $site_host = (string) parse_url( home_url( '/' ), PHP_URL_HOST );

        $h1 = array();
        $h2 = array();
        $h3 = array();
        if ( preg_match_all( '/<h1\b[^>]*>(.*?)<\/h1>/isu', $html, $m1 ) ) {
            foreach ( $m1[1] as $t ) {
                $h1[] = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $t ) ) );
            }
        }
        if ( preg_match_all( '/<h2\b[^>]*>(.*?)<\/h2>/isu', $html, $m2 ) ) {
            foreach ( $m2[1] as $t ) {
                $h2[] = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $t ) ) );
            }
        }
        if ( preg_match_all( '/<h3\b[^>]*>(.*?)<\/h3>/isu', $html, $m3 ) ) {
            foreach ( $m3[1] as $t ) {
                $h3[] = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $t ) ) );
            }
        }

        $internal_links = array();
        $external_links = array();
        if ( preg_match_all( '/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/isu', $html, $am, PREG_SET_ORDER ) ) {
            foreach ( $am as $lnk ) {
                $href  = trim( (string) $lnk[1] );
                $label = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $lnk[2] ) ) );
                if ( $href === '' || strpos( $href, '#' ) === 0 || stripos( $href, 'javascript:' ) === 0 || stripos( $href, 'mailto:' ) === 0 || stripos( $href, 'tel:' ) === 0 ) {
                    continue;
                }
                $h_host = (string) parse_url( $href, PHP_URL_HOST );
                if ( $h_host === '' || strcasecmp( $h_host, $site_host ) === 0 || strcasecmp( $h_host, 'www.' . $site_host ) === 0 ) {
                    $internal_links[] = array( 'href' => $href, 'text' => $label );
                } else {
                    $external_links[] = array( 'href' => $href, 'text' => $label );
                }
            }
        }

        $images = array();
        if ( preg_match_all( '/<img\b([^>]*)>/isu', $html, $im ) ) {
            foreach ( $im[1] as $attrs ) {
                $src = '';
                $alt = '';
                if ( preg_match( '/\bsrc=["\']([^"\']*)["\']/i', $attrs, $sm ) ) {
                    $src = (string) $sm[1];
                }
                if ( preg_match( '/\balt=["\']([^"\']*)["\']/i', $attrs, $alm ) ) {
                    $alt = (string) $alm[1];
                }
                $images[] = array( 'src' => $src, 'alt' => $alt );
            }
        }

        $no_script = preg_replace( '/<(script|style)\b[^>]*>.*?<\/\1>/isu', ' ', $html );
        $plain     = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $no_script ) ) );
        $words     = $plain !== '' ? preg_split( '/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY ) : array();

        return array(
            'word_count'     => is_array( $words ) ? count( $words ) : 0,
            'h1'             => $h1,
            'h2'             => $h2,
            'h3'             => $h3,
            'internal_links' => $internal_links,
            'external_links' => $external_links,
            'images'         => $images,
        );
    }
}

if ( ! function_exists( 'iz_pages_seo_calculate_rank_math_score' ) ) {
    /**
     * Oblicza wynik Rank Math (0-100) zgodnie z wagami modułu analyzer.js (locale pl).
     */
    function iz_pages_seo_calculate_rank_math_score( $post_id, $rendered_html = null, $overrides = array() ) {
        $p = get_post( $post_id );
        if ( ! $p ) {
            return array( 'score' => 0, 'checks' => array() );
        }

        $fk_raw    = (string) get_post_meta( $post_id, 'rank_math_focus_keyword', true );
        $keywords  = array_values( array_filter( array_map( 'trim', explode( ',', $fk_raw ) ) ) );
        $primary   = ! empty( $keywords ) ? $keywords[0] : '';
        if ( $primary === '' ) {
            return array( 'score' => 0, 'checks' => array( 'no_focus_keyword' => true ) );
        }

        $norm_str = function( $s ) {
            $s = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $s, 'UTF-8' ) : strtolower( (string) $s );
            return trim( preg_replace( '/\s+/u', ' ', $s ) );
        };
        $strip_pl = function( $s ) {
            $s = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $s, 'UTF-8' ) : strtolower( (string) $s );
            return strtr( $s, array( 'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z' ) );
        };

        $kw_low    = $norm_str( $primary );
        $kw_ascii  = $strip_pl( $kw_low );
        $seo_title = isset( $overrides['title'] ) ? (string) $overrides['title'] : (string) get_post_meta( $post_id, 'rank_math_title', true );
        if ( $seo_title === '' && class_exists( '\\RankMath\\Helper' ) ) {
            $seo_title = (string) \RankMath\Helper::replace_vars( '%seo_title%', $p );
        }
        if ( $seo_title === '' ) {
            $seo_title = (string) $p->post_title;
        }
        $seo_desc = isset( $overrides['desc'] ) ? (string) $overrides['desc'] : (string) get_post_meta( $post_id, 'rank_math_description', true );
        if ( $seo_desc === '' && class_exists( '\\RankMath\\Helper' ) ) {
            $seo_desc = (string) \RankMath\Helper::replace_vars( '%seo_description%', $p );
        }

        $title_low = $norm_str( $seo_title );
        $desc_low  = $norm_str( $seo_desc );
        $permalink = urldecode( (string) get_permalink( $post_id ) );
        $url_low   = $strip_pl( $permalink );

        if ( $rendered_html === null ) {
            $rendered_html = do_shortcode( (string) $p->post_content );
        }
        $metrics   = iz_pages_seo_extract_metrics( $rendered_html );
        // Rank Math (edytor) analizuje także obrazek wyróżniający (setThumbnail) — uwzględnij go w teście alt.
        $thumb_id_est = (int) get_post_thumbnail_id( $post_id );
        if ( $thumb_id_est > 0 ) {
            $metrics['images'][] = array(
                'src' => (string) wp_get_attachment_url( $thumb_id_est ),
                'alt' => (string) get_post_meta( $thumb_id_est, '_wp_attachment_image_alt', true ),
            );
        }
        if ( ! empty( $overrides['extra_image_alts'] ) && is_array( $overrides['extra_image_alts'] ) ) {
            foreach ( $overrides['extra_image_alts'] as $xa ) {
                $metrics['images'][] = array( 'src' => '', 'alt' => (string) $xa );
            }
        }
        $plain     = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( preg_replace( '/<(script|style)\b[^>]*>.*?<\/\1>/isu', ' ', (string) $rendered_html ) ) ) );
        $plain_low = $norm_str( $plain );
        $wc        = (int) $metrics['word_count'];

        $score  = 0;
        $checks = array();

        // 1. keywordInTitle (38 pts for pl)
        $kw_in_title = ( $kw_low !== '' && strpos( $title_low, $kw_low ) !== false );
        if ( $kw_in_title ) {
            $score += 38;
        }
        $checks['keywordInTitle'] = $kw_in_title ? 38 : 0;

        // 2. titleStartWithKeyword (3 pts)
        $title_starts = ( $kw_low !== '' && strpos( $title_low, $kw_low ) === 0 );
        if ( $title_starts ) {
            $score += 3;
        }
        $checks['titleStartWithKeyword'] = $title_starts ? 3 : 0;

        // 3. titleHasNumber (1 pt)
        $has_num = (bool) preg_match( '/\d/', $seo_title );
        if ( $has_num ) {
            $score += 1;
        }
        $checks['titleHasNumber'] = $has_num ? 1 : 0;

        // 4. keywordInMetaDescription (2 pts)
        $kw_in_desc = ( $kw_low !== '' && strpos( $desc_low, $kw_low ) !== false );
        if ( $kw_in_desc ) {
            $score += 2;
        }
        $checks['keywordInMetaDescription'] = $kw_in_desc ? 2 : 0;

        // 5. keywordInPermalink (5 pts) & permalinkLength (4 pts)
        $kw_slug_part = str_replace( ' ', '-', $kw_ascii );
        $is_front     = ( (int) get_option( 'page_on_front' ) === (int) $post_id );
        $kw_in_url    = $is_front || ( strpos( $url_low, $kw_slug_part ) !== false );
        if ( $kw_in_url ) {
            $score += 5;
        }
        $checks['keywordInPermalink'] = $kw_in_url ? 5 : 0;

        if ( strlen( $permalink ) <= 75 ) {
            $score += 4;
            $checks['permalinkLength'] = 4;
        } else {
            $checks['permalinkLength'] = 0;
        }

        // 6. keywordIn10Percent (3 pts) & keywordInContent (3 pts)
        $first_10_len = max( 120, (int) floor( strlen( $plain_low ) * 0.10 ) );
        $first_10     = substr( $plain_low, 0, $first_10_len );
        $kw_in_10     = ( strpos( $first_10, $kw_low ) !== false );
        $kw_in_body   = ( strpos( $plain_low, $kw_low ) !== false );
        if ( $kw_in_10 ) {
            $score += 3;
        }
        if ( $kw_in_body ) {
            $score += 3;
        }
        $checks['keywordIn10Percent'] = $kw_in_10 ? 3 : 0;
        $checks['keywordInContent']   = $kw_in_body ? 3 : 0;

        // 7. lengthContent (up to 8 pts)
        if ( $wc >= 600 ) {
            $len_pts = 8;
        } elseif ( $wc >= 350 ) {
            $len_pts = 5;
        } elseif ( $wc >= 200 ) {
            $len_pts = 2;
        } else {
            $len_pts = 0;
        }
        $score += $len_pts;
        $checks['lengthContent'] = $len_pts;

        // 8. keywordInSubheadings (3 pts)
        $kw_in_sub = false;
        foreach ( array_merge( $metrics['h2'], $metrics['h3'] ) as $sh ) {
            if ( strpos( $norm_str( $sh ), $kw_low ) !== false ) {
                $kw_in_sub = true;
                break;
            }
        }
        if ( $kw_in_sub ) {
            $score += 3;
        }
        $checks['keywordInSubheadings'] = $kw_in_sub ? 3 : 0;

        // 9. keywordInImageAlt (2 pts) & contentHasAssets (up to 6 pts)
        $kw_in_alt = false;
        foreach ( $metrics['images'] as $img ) {
            if ( strpos( $norm_str( $img['alt'] ), $kw_low ) !== false ) {
                $kw_in_alt = true;
                break;
            }
        }
        if ( $kw_in_alt ) {
            $score += 2;
        }
        $checks['keywordInImageAlt'] = $kw_in_alt ? 2 : 0;

        $img_cnt   = count( $metrics['images'] );
        $asset_pts = ( $img_cnt >= 4 ) ? 6 : ( ( $img_cnt === 3 ) ? 4 : ( ( $img_cnt === 2 ) ? 2 : ( ( $img_cnt === 1 ) ? 1 : 0 ) ) );
        $score    += $asset_pts;
        $checks['contentHasAssets'] = $asset_pts;

        // 10. keywordDensity (up to 6 pts)
        $hits     = ( $kw_low !== '' ) ? preg_match_all( '/' . preg_quote( $kw_low, '/' ) . '/iu', $plain_low ) : 0;
        $kw_words = max( 1, count( preg_split( '/\s+/u', $kw_low, -1, PREG_SPLIT_NO_EMPTY ) ) );
        $density  = ( $wc > 0 ) ? ( ( $hits * $kw_words ) / $wc ) * 100 : 0.0;
        if ( $density >= 0.5 && $density <= 2.5 && $hits >= 2 ) {
            $dens_pts = 6;
        } elseif ( $hits >= 1 && $density > 0 && $density <= 3.5 ) {
            $dens_pts = 3;
        } else {
            $dens_pts = 0;
        }
        $score += $dens_pts;
        $checks['keywordDensity'] = array( 'pts' => $dens_pts, 'hits' => (int) $hits, 'density_pct' => round( $density, 2 ) );

        // 11. linksHasInternal (5 pts) & linksHasExternals (4 pts)
        $has_int = ! empty( $metrics['internal_links'] );
        $has_ext = ! empty( $metrics['external_links'] );
        if ( $has_int ) {
            $score += 5;
        }
        if ( $has_ext ) {
            $score += 4;
        }
        $checks['linksHasInternal']  = $has_int ? 5 : 0;
        $checks['linksHasExternals'] = $has_ext ? 4 : 0;

        // 12. contentHasShortParagraphs (3 pts)
        $long_p = false;
        if ( preg_match_all( '/<p\b[^>]*>(.*?)<\/p>/isu', $rendered_html, $pm ) ) {
            foreach ( $pm[1] as $p_txt ) {
                $pw = preg_split( '/\s+/u', trim( wp_strip_all_tags( $p_txt ) ), -1, PREG_SPLIT_NO_EMPTY );
                if ( is_array( $pw ) && count( $pw ) > 120 ) {
                    $long_p = true;
                    break;
                }
            }
        }
        if ( ! $long_p && $wc >= 100 ) {
            $score += 3;
            $checks['contentHasShortParagraphs'] = 3;
        } else {
            $checks['contentHasShortParagraphs'] = 0;
        }

        // 13. keywordNotUsed (3 pts)
        global $wpdb;
        $dup_kw = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->postmeta} pm
                 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                 WHERE pm.meta_key = 'rank_math_focus_keyword'
                   AND p.post_status = 'publish'
                   AND p.ID != %d
                   AND LOWER(TRIM(SUBSTRING_INDEX(pm.meta_value, ',', 1))) = %s",
                $post_id,
                $kw_low
            )
        );
        if ( $dup_kw === 0 ) {
            $score += 3;
            $checks['keywordNotUsed'] = 3;
        } else {
            $checks['keywordNotUsed'] = 0;
        }

        return array(
            'score'  => min( 100, max( 0, (int) $score ) ),
            'checks' => $checks,
        );
    }
}

