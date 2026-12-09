<?php
/**
 * Audyt SEO, kopia zapasowa (wp_posts + wp_postmeta), optymalizacja i przeliczenie wyniku Rank Math
 * wyłącznie dla 9 aktywnych stron statycznych sklepu iZebra.pl oraz wykluczenie przekierowania /wizytowka/ z page-sitemap.xml.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Wyklucza stronę /wizytowka/ (posiadającą przekierowanie 301 na /produkt/wizytowka/) z mapy witryny page-sitemap.xml,
 * bez modyfikacji jej treści i bez wyłączania przekierowania 301.
 */
add_filter( 'rank_math/sitemap/entry', function( $url, $type, $object ) {
    if ( $type === 'post' && is_object( $object ) && isset( $object->post_type, $object->post_name ) ) {
        if ( $object->post_type === 'page' && $object->post_name === 'wizytowka' ) {
            return false;
        }
    }
    return $url;
}, 10, 3 );

if ( ! function_exists( 'iz_pages_seo_backup_tables' ) ) {
    /**
     * Tworzy pełny zrzut tabel wp_posts i wp_postmeta do pliku .sql.gz przed edycją stron.
     */
    function iz_pages_seo_backup_tables() {
        global $wpdb;

        if ( function_exists( 'set_time_limit' ) ) {
            @set_time_limit( 300 );
        }
        if ( ! function_exists( 'iz_db_cleaner_get_backup_dir' ) ) {
            return array( 'ok' => false, 'error' => 'iz_db_cleaner_get_backup_dir not loaded' );
        }

        $dir = iz_db_cleaner_get_backup_dir();
        if ( ! is_dir( $dir ) || ! is_writable( $dir ) ) {
            return array( 'ok' => false, 'error' => 'Katalog backupu niedostępny: ' . $dir );
        }

        $dbh = isset( $wpdb->dbh ) ? $wpdb->dbh : null;
        if ( ! ( $dbh instanceof mysqli ) ) {
            return array( 'ok' => false, 'error' => 'Brak aktywnego uchwytu mysqli.' );
        }

        $use_gz       = function_exists( 'gzopen' ) && function_exists( 'gzwrite' ) && function_exists( 'gzclose' );
        $ts           = gmdate( 'Ymd-His' );
        $filename     = 'izebra-pages-preseo-' . $ts . ( $use_gz ? '.sql.gz' : '.sql' );
        $filepath     = $dir . '/' . $filename;
        $filepath_tmp = $filepath . '.tmp';

        $fh = $use_gz ? @gzopen( $filepath_tmp, 'wb4' ) : @fopen( $filepath_tmp, 'wb' );
        if ( ! $fh ) {
            return array( 'ok' => false, 'error' => 'Nie można utworzyć pliku backupu.' );
        }

        $write = function( $chunk ) use ( $fh, $use_gz ) {
            if ( $use_gz ) {
                gzwrite( $fh, $chunk );
            } else {
                fwrite( $fh, $chunk );
            }
        };

        $write( "-- iZebra.pl wp_posts + wp_postmeta pre-page-SEO backup\n" );
        $write( "-- Generated UTC: " . gmdate( 'Y-m-d H:i:s' ) . "\n" );
        $write( "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n" );

        $tables      = array( $wpdb->posts, $wpdb->postmeta );
        $rows_dumped = 0;

        foreach ( $tables as $raw_table ) {
            $table      = str_replace( '`', '', (string) $raw_table );
            $create_row = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N );
            if ( empty( $create_row[1] ) ) {
                continue;
            }
            $write( "DROP TABLE IF EXISTS `{$table}`;\n" );
            $write( $create_row[1] . ";\n\n" );

            $res = $dbh->query( "SELECT * FROM `{$table}`", MYSQLI_USE_RESULT );
            if ( $res ) {
                $tuples    = array();
                $bytes_buf = 0;
                while ( $row = $res->fetch_row() ) {
                    $rows_dumped++;
                    $vals = array();
                    foreach ( $row as $val ) {
                        $vals[] = is_null( $val ) ? 'NULL' : "'" . $dbh->real_escape_string( (string) $val ) . "'";
                    }
                    $tuple      = '(' . implode( ',', $vals ) . ')';
                    $tuples[]   = $tuple;
                    $bytes_buf += strlen( $tuple );
                    if ( count( $tuples ) >= 150 || $bytes_buf >= 524288 ) {
                        $write( "INSERT INTO `{$table}` VALUES " . implode( ',', $tuples ) . ";\n" );
                        $tuples    = array();
                        $bytes_buf = 0;
                    }
                }
                if ( ! empty( $tuples ) ) {
                    $write( "INSERT INTO `{$table}` VALUES " . implode( ',', $tuples ) . ";\n" );
                }
                $res->free();
                $write( "\n" );
            }
        }

        $write( "SET FOREIGN_KEY_CHECKS=1;\n" );
        if ( $use_gz ) {
            gzclose( $fh );
        } else {
            fclose( $fh );
        }

        $bytes = file_exists( $filepath_tmp ) ? (int) filesize( $filepath_tmp ) : 0;
        if ( $bytes < 1024 ) {
            @unlink( $filepath_tmp );
            return array( 'ok' => false, 'error' => 'Zrzut tabel zbyt mały (' . $bytes . ' B).' );
        }

        if ( ! @rename( $filepath_tmp, $filepath ) ) {
            @unlink( $filepath_tmp );
            return array( 'ok' => false, 'error' => 'Błąd finalizacji pliku backupu.' );
        }
        @chmod( $filepath, 0600 );

        return array(
            'ok'          => true,
            'tables'      => $tables,
            'filename'    => $filename,
            'size_bytes'  => $bytes,
            'size_kb'     => round( $bytes / 1024, 1 ),
            'rows_dumped' => $rows_dumped,
            'htaccess'    => file_exists( $dir . '/.htaccess' ),
        );
    }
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
    function iz_pages_seo_calculate_rank_math_score( $post_id, $rendered_html = null ) {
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
        $seo_title = (string) get_post_meta( $post_id, 'rank_math_title', true );
        if ( $seo_title === '' && class_exists( '\\RankMath\\Helper' ) ) {
            $seo_title = (string) \RankMath\Helper::replace_vars( '%seo_title%', $p );
        }
        if ( $seo_title === '' ) {
            $seo_title = (string) $p->post_title;
        }
        $seo_desc = (string) get_post_meta( $post_id, 'rank_math_description', true );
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

        $img_cnt   = count( $metrics['images'] ) + ( has_post_thumbnail( $post_id ) ? 1 : 0 );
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

if ( ! function_exists( 'iz_pages_seo_audit' ) ) {
    /**
     * Audytuje wszystkie opublikowane strony statyczne (ze szczególnym wyróżnieniem 9 stron docelowych i /wizytowka/).
     */
    function iz_pages_seo_audit() {
        global $wpdb;

        $front_id = (int) get_option( 'page_on_front' );
        $blog_id  = (int) get_option( 'page_for_posts' );

        $pages = get_posts(
            array(
                'post_type'      => 'page',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'orderby'        => 'title',
                'order'          => 'ASC',
            )
        );

        $out = array();
        foreach ( $pages as $pg ) {
            $pid     = (int) $pg->ID;
            $raw     = (string) $pg->post_content;
            $rendered = do_shortcode( $raw );
            $metrics = iz_pages_seo_extract_metrics( $rendered );
            $calc    = iz_pages_seo_calculate_rank_math_score( $pid, $rendered );

            $out[] = array(
                'ID'                      => $pid,
                'post_title'              => $pg->post_title,
                'post_name'               => $pg->post_name,
                'permalink'               => get_permalink( $pid ),
                'is_front_page'           => ( $pid === $front_id ),
                'is_blog_page'            => ( $pid === $blog_id ),
                'rank_math_focus_keyword' => (string) get_post_meta( $pid, 'rank_math_focus_keyword', true ),
                'rank_math_title'         => (string) get_post_meta( $pid, 'rank_math_title', true ),
                'rank_math_description'   => (string) get_post_meta( $pid, 'rank_math_description', true ),
                'rank_math_seo_score_db'  => get_post_meta( $pid, 'rank_math_seo_score', true ),
                'rank_math_seo_score_est' => $calc['score'],
                'score_checks'            => $calc['checks'],
                'rank_math_robots'        => get_post_meta( $pid, 'rank_math_robots', true ),
                'rank_math_canonical_url' => (string) get_post_meta( $pid, 'rank_math_canonical_url', true ),
                'metrics'                 => $metrics,
                'raw_content_excerpt'     => substr( $raw, 0, 1200 ),
                'raw_content_full'        => $raw,
            );
        }

        $redirs = array();
        $redir_table = $wpdb->prefix . 'rank_math_redirections';
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $redir_table ) ) === $redir_table ) {
            $redirs = $wpdb->get_results( "SELECT id, sources, url_to, header_code, status FROM {$redir_table} WHERE status = 'active' ORDER BY id ASC LIMIT 100", ARRAY_A );
        }

        $sitemap_opts = get_option( 'rank-math-options-sitemap', array() );

        return array(
            'ok'                => true,
            'front_page_id'     => $front_id,
            'blog_page_id'      => $blog_id,
            'total_pages'       => count( $out ),
            'pages'             => $out,
            'wizytowka_redirs'  => $redirs,
            'sitemap_exclude_posts' => isset( $sitemap_opts['exclude_posts'] ) ? $sitemap_opts['exclude_posts'] : '',
        );
    }
}

if ( ! function_exists( 'iz_pages_seo_apply' ) ) {
    /**
     * Aktualizuje treść i metadane Rank Math wskazanych stron statycznych po wykonaniu kopii wp_posts + wp_postmeta.
     */
    function iz_pages_seo_apply( $items ) {
        if ( empty( $items ) || ! is_array( $items ) ) {
            return array( 'ok' => false, 'error' => 'Brak tablicy items.' );
        }

        $backup = iz_pages_seo_backup_tables();
        if ( empty( $backup['ok'] ) ) {
            return array(
                'ok'     => false,
                'error'  => 'Przerwano — nie udało się wykonać kopii wp_posts + wp_postmeta: ' . ( $backup['error'] ?? 'Unknown' ),
                'backup' => $backup,
            );
        }

        $had_rev_hook = has_action( 'post_updated', 'wp_save_post_revision' );
        if ( $had_rev_hook ) {
            remove_action( 'post_updated', 'wp_save_post_revision', 10 );
        }
        $admin_users = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
        if ( ! empty( $admin_users[0] ) ) {
            wp_set_current_user( (int) $admin_users[0] );
        }
        if ( function_exists( 'kses_remove_filters' ) ) {
            kses_remove_filters();
        }

        $updated = array();
        $errors  = array();

        foreach ( $items as $it ) {
            $pid = isset( $it['ID'] ) ? (int) $it['ID'] : 0;
            $pg  = $pid > 0 ? get_post( $pid ) : null;
            if ( ! $pg || $pg->post_type !== 'page' ) {
                $errors[] = array( 'ID' => $pid, 'error' => 'Nie znaleziono strony (post_type=page)' );
                continue;
            }
            if ( $pg->post_name === 'wizytowka' ) {
                $errors[] = array( 'ID' => $pid, 'error' => 'Strona /wizytowka/ jest chroniona przed edycją.' );
                continue;
            }

            $before_score = get_post_meta( $pid, 'rank_math_seo_score', true );

            if ( isset( $it['post_content'] ) && (string) $it['post_content'] !== '' ) {
                $res = wp_update_post(
                    array(
                        'ID'           => $pid,
                        'post_content' => wp_slash( (string) $it['post_content'] ),
                    ),
                    true
                );
                if ( is_wp_error( $res ) ) {
                    $errors[] = array( 'ID' => $pid, 'error' => $res->get_error_message() );
                    continue;
                }
            }

            if ( isset( $it['rank_math_focus_keyword'] ) ) {
                update_post_meta( $pid, 'rank_math_focus_keyword', sanitize_text_field( (string) $it['rank_math_focus_keyword'] ) );
            }
            if ( isset( $it['rank_math_title'] ) ) {
                update_post_meta( $pid, 'rank_math_title', sanitize_text_field( (string) $it['rank_math_title'] ) );
            }
            if ( isset( $it['rank_math_description'] ) ) {
                update_post_meta( $pid, 'rank_math_description', sanitize_text_field( (string) $it['rank_math_description'] ) );
            }
            if ( isset( $it['rank_math_canonical_url'] ) ) {
                $canon = trim( (string) $it['rank_math_canonical_url'] );
                if ( $canon === '' ) {
                    delete_post_meta( $pid, 'rank_math_canonical_url' );
                } else {
                    update_post_meta( $pid, 'rank_math_canonical_url', esc_url_raw( $canon ) );
                }
            }
            update_post_meta( $pid, 'rank_math_robots', array( 'index' ) );

            $after_post = get_post( $pid );
            $calc       = iz_pages_seo_calculate_rank_math_score( $pid, do_shortcode( (string) $after_post->post_content ) );
            update_post_meta( $pid, 'rank_math_seo_score', (int) $calc['score'] );

            $updated[] = array(
                'ID'           => $pid,
                'post_title'   => $after_post->post_title,
                'slug'         => $after_post->post_name,
                'permalink'    => get_permalink( $pid ),
                'score_before' => $before_score,
                'score_after'  => (int) $calc['score'],
                'checks'       => $calc['checks'],
            );
        }

        if ( function_exists( 'kses_init_filters' ) ) {
            kses_init_filters();
        }
        if ( $had_rev_hook ) {
            add_action( 'post_updated', 'wp_save_post_revision', 10, 1 );
        }

        // Wyklucz stronę /wizytowka/ również w opcji Rank Math Sitemap (bez użycia adminowego cmb2_options())
        $wiz_page = get_page_by_path( 'wizytowka', OBJECT, 'page' );
        if ( $wiz_page ) {
            $sm_opts = get_option( 'rank-math-options-sitemap', array() );
            if ( ! is_array( $sm_opts ) ) {
                $sm_opts = array();
            }
            $ex_ids = ! empty( $sm_opts['exclude_posts'] ) ? wp_parse_id_list( $sm_opts['exclude_posts'] ) : array();
            if ( ! in_array( (int) $wiz_page->ID, $ex_ids, true ) ) {
                $ex_ids[]                 = (int) $wiz_page->ID;
                $sm_opts['exclude_posts'] = implode( ',', array_filter( $ex_ids ) );
                update_option( 'rank-math-options-sitemap', $sm_opts );
            }
        }

        if ( function_exists( 'iz_auto_seo_notify_indexing' ) ) {
            iz_auto_seo_notify_indexing( $updated );
        }
        if ( function_exists( 'iz_auto_seo_flush_all_caches' ) ) {
            iz_auto_seo_flush_all_caches();
        }

        return array(
            'ok'      => empty( $errors ),
            'backup'  => $backup,
            'updated' => $updated,
            'errors'  => $errors,
        );
    }
}
