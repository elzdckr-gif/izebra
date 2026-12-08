<?php
/**
 * Masowe dopracowanie linkowania wewnętrznego (stare <-> nowe wpisy), linków produktowych i boksów CTA
 * dla wszystkich opublikowanych artykułów blogowych bez zmiany tytułów, slugów, dat ani meta Rank Math.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'iz_blog_interlinker_classify_post' ) ) {
    /**
     * Przypisuje wpis do klastra produktowego/tematycznego oraz głównego produktu WooCommerce.
     */
    function iz_blog_interlinker_classify_post( $post ) {
        $pid       = (int) $post->ID;
        $meta_slug = trim( (string) get_post_meta( $pid, '_iz_seo_product_slug', true ) );
        $title     = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $post->post_title, 'UTF-8' ) : strtolower( (string) $post->post_title );
        $slug      = strtolower( (string) $post->post_name );
        $plain     = function_exists( 'mb_strtolower' ) ? mb_strtolower( wp_strip_all_tags( (string) $post->post_content ), 'UTF-8' ) : strtolower( wp_strip_all_tags( (string) $post->post_content ) );
        $haystack  = $title . ' ' . $slug;

        $products_map = array(
            'wizytowka'        => array( 'slug' => 'wizytowka', 'name' => 'Wizytówki', 'url' => '/produkt/wizytowka/', 'cluster' => 'wizytowki' ),
            'wizytowki-expres' => array( 'slug' => 'wizytowki-expres', 'name' => 'Wizytówki EXPRESS', 'url' => '/produkt/wizytowki-expres/', 'cluster' => 'wizytowki' ),
            'ulotki'           => array( 'slug' => 'ulotki', 'name' => 'Ulotki', 'url' => '/produkt/ulotki/', 'cluster' => 'ulotki' ),
            'ulotki-express'   => array( 'slug' => 'ulotki-express', 'name' => 'Ulotki EXPRESS', 'url' => '/produkt/ulotki-express/', 'cluster' => 'ulotki' ),
            'naklejki'         => array( 'slug' => 'naklejki', 'name' => 'Naklejki', 'url' => '/produkt/naklejki/', 'cluster' => 'naklejki_dtp' ),
            'dyplomya4'        => array( 'slug' => 'dyplomya4', 'name' => 'Dyplomy A4', 'url' => '/produkt/dyplomya4/', 'cluster' => 'wielki_format_event' ),
            'plakaty'          => array( 'slug' => 'plakaty', 'name' => 'Plakaty', 'url' => '/produkt/plakaty/', 'cluster' => 'wielki_format_event' ),
            'banery'           => array( 'slug' => 'banery', 'name' => 'Banery reklamowe', 'url' => '/produkt/banery/', 'cluster' => 'wielki_format_event' ),
            'bilety-perforowane-numerowane' => array( 'slug' => 'bilety-perforowane-numerowane', 'name' => 'Bilety perforowane / numerowane', 'url' => '/produkt/bilety-perforowane-numerowane/', 'cluster' => 'wielki_format_event' ),
        );

        if ( $meta_slug !== '' && isset( $products_map[ $meta_slug ] ) ) {
            return $products_map[ $meta_slug ];
        }

        if ( preg_match( '/wizyt[oó]w/iu', $haystack ) ) {
            if ( preg_match( '/ekspres|express|24h|tego samego dnia/iu', $haystack ) ) {
                return $products_map['wizytowki-expres'];
            }
            return $products_map['wizytowka'];
        }
        if ( preg_match( '/ulot|bigow/iu', $haystack ) ) {
            if ( preg_match( '/ekspres|express|24h/iu', $haystack ) ) {
                return $products_map['ulotki-express'];
            }
            return $products_map['ulotki'];
        }
        if ( preg_match( '/naklejk|etykiet|wlepk/iu', $haystack ) ) {
            return $products_map['naklejki'];
        }
        if ( preg_match( '/dyplom|certyfikat/iu', $haystack ) ) {
            return $products_map['dyplomya4'];
        }
        if ( preg_match( '/bilet|karnet/iu', $haystack ) ) {
            return $products_map['bilety-perforowane-numerowane'];
        }
        if ( preg_match( '/plakat/iu', $haystack ) ) {
            return $products_map['plakaty'];
        }
        if ( preg_match( '/baner/iu', $haystack ) ) {
            return $products_map['banery'];
        }

        if ( strpos( $plain, 'ulot' ) !== false && strpos( $plain, 'wizyt' ) === false ) {
            return array( 'slug' => 'ulotki', 'name' => 'Ulotki', 'url' => '/produkt/ulotki/', 'cluster' => 'naklejki_dtp' );
        }

        return array( 'slug' => 'wizytowka', 'name' => 'Wizytówki', 'url' => '/produkt/wizytowka/', 'cluster' => 'naklejki_dtp' );
    }
}

if ( ! function_exists( 'iz_blog_interlinker_backup_posts_table' ) ) {
    /**
     * Wykonuje szybki zrzut tabeli wp_posts (.sql.gz) przed masową aktualizacją treści wpisów.
     */
    function iz_blog_interlinker_backup_posts_table() {
        global $wpdb;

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
        $filename     = 'izebra-wp_posts-prelink-' . $ts . ( $use_gz ? '.sql.gz' : '.sql' );
        $filepath     = $dir . '/' . $filename;
        $filepath_tmp = $filepath . '.tmp';

        $fh = $use_gz ? @gzopen( $filepath_tmp, 'wb4' ) : @fopen( $filepath_tmp, 'wb' );
        if ( ! $fh ) {
            return array( 'ok' => false, 'error' => 'Nie można utworzyć pliku backupu wp_posts.' );
        }

        $write = function( $chunk ) use ( $fh, $use_gz ) {
            if ( $use_gz ) {
                gzwrite( $fh, $chunk );
            } else {
                fwrite( $fh, $chunk );
            }
        };

        $table      = str_replace( '`', '', (string) $wpdb->posts );
        $create_row = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N );
        if ( empty( $create_row[1] ) ) {
            if ( $use_gz ) {
                gzclose( $fh );
            } else {
                fclose( $fh );
            }
            @unlink( $filepath_tmp );
            return array( 'ok' => false, 'error' => 'Nie udało się odczytać struktury tabeli ' . $table );
        }

        $write( "-- iZebra.pl wp_posts pre-interlink backup\n" );
        $write( "-- Generated UTC: " . gmdate( 'Y-m-d H:i:s' ) . "\n" );
        $write( "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n" );
        $write( "DROP TABLE IF EXISTS `{$table}`;\n" );
        $write( $create_row[1] . ";\n\n" );

        $rows_dumped = 0;
        $res         = $dbh->query( "SELECT * FROM `{$table}`", MYSQLI_USE_RESULT );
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
                if ( count( $tuples ) >= 100 || $bytes_buf >= 524288 ) {
                    $write( "INSERT INTO `{$table}` VALUES " . implode( ',', $tuples ) . ";\n" );
                    $tuples    = array();
                    $bytes_buf = 0;
                }
            }
            if ( ! empty( $tuples ) ) {
                $write( "INSERT INTO `{$table}` VALUES " . implode( ',', $tuples ) . ";\n" );
            }
            $res->free();
        }
        $write( "\nSET FOREIGN_KEY_CHECKS=1;\n" );

        if ( $use_gz ) {
            gzclose( $fh );
        } else {
            fclose( $fh );
        }

        $bytes = file_exists( $filepath_tmp ) ? (int) filesize( $filepath_tmp ) : 0;
        if ( $bytes < 512 ) {
            @unlink( $filepath_tmp );
            return array( 'ok' => false, 'error' => 'Zrzut wp_posts zbyt mały (' . $bytes . ' B).' );
        }

        if ( ! @rename( $filepath_tmp, $filepath ) ) {
            @unlink( $filepath_tmp );
            return array( 'ok' => false, 'error' => 'Błąd finalizacji pliku backupu wp_posts.' );
        }
        @chmod( $filepath, 0600 );

        return array(
            'ok'          => true,
            'table'       => $table,
            'filename'    => $filename,
            'size_bytes'  => $bytes,
            'size_kb'     => round( $bytes / 1024, 1 ),
            'rows_dumped' => $rows_dumped,
            'htaccess'    => file_exists( $dir . '/.htaccess' ),
        );
    }
}

if ( ! function_exists( 'iz_blog_interlinker_audit_all' ) ) {
    /**
     * Audytuje wszystkie opublikowane wpisy blogowe (bez modyfikacji).
     */
    function iz_blog_interlinker_audit_all() {
        $posts = get_posts(
            array(
                'post_type'      => 'post',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'orderby'        => 'date',
                'order'          => 'ASC',
            )
        );

        $site_host = parse_url( home_url( '/' ), PHP_URL_HOST );
        $report    = array();

        foreach ( $posts as $p ) {
            $pid     = (int) $p->ID;
            $content = (string) $p->post_content;
            $cls     = iz_blog_interlinker_classify_post( $p );

            $p_matches = array();
            preg_match_all( '/<p\b[^>]*>.*?<\/p>/isu', $content, $p_matches );
            $first_2p = ! empty( $p_matches[0] ) ? implode( ' ', array_slice( $p_matches[0], 0, 2 ) ) : '';

            $links_m = array();
            preg_match_all( '/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/isu', $content, $links_m, PREG_SET_ORDER );

            $prod_links = array();
            $blog_links = array();
            foreach ( $links_m as $lm ) {
                $href  = (string) $lm[1];
                $label = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $lm[2] ) ) );
                if ( strpos( $href, '/produkt/' ) !== false ) {
                    $prod_links[] = array( 'href' => $href, 'anchor' => $label );
                } elseif ( ( strpos( $href, $site_host ) !== false || strpos( $href, '/' ) === 0 ) && strpos( $href, '/wp-content/' ) === false ) {
                    $blog_links[] = array( 'href' => $href, 'anchor' => $label );
                }
            }

            $plain = trim( wp_strip_all_tags( $content ) );
            $words = preg_split( '/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY );

            $report[] = array(
                'ID'                   => $pid,
                'post_date'            => $p->post_date,
                'post_title'           => $p->post_title,
                'post_name'            => $p->post_name,
                'permalink'            => get_permalink( $pid ),
                'cluster'              => $cls['cluster'],
                'primary_product_slug' => $cls['slug'],
                'primary_product_url'  => $cls['url'],
                'word_count'           => is_array( $words ) ? count( $words ) : 0,
                'p_tag_count'          => ! empty( $p_matches[0] ) ? count( $p_matches[0] ) : 0,
                'has_vc_shortcode'     => ( strpos( $content, '[vc_' ) !== false ),
                'has_gutenberg'        => ( strpos( $content, '<!-- wp:' ) !== false ),
                'has_table'            => ( stripos( $content, '<table' ) !== false ),
                'has_mid_cta'          => ( strpos( $content, 'iz-mid-cta-box' ) !== false ),
                'has_cluster_box'      => ( strpos( $content, 'iz-topic-cluster-box' ) !== false ),
                'has_early_prod_link'  => ( $first_2p !== '' && strpos( $first_2p, '/produkt/' ) !== false ),
                'product_links_count'  => count( $prod_links ),
                'product_links'        => $prod_links,
                'blog_links_count'     => count( $blog_links ),
                'blog_links'           => $blog_links,
            );
        }

        return array(
            'ok'          => true,
            'total_posts' => count( $report ),
            'posts'       => $report,
        );
    }
}

if ( ! function_exists( 'iz_blog_interlinker_pick_peers' ) ) {
    /**
     * Dobiera 3 powiązane tematycznie artykuły (mieszając starsze <-> najnowsze i unikając duplikatów względem treści wpisu).
     */
    function iz_blog_interlinker_pick_peers( $current_item, $all_items, $already_in_body_urls ) {
        $cid     = (int) $current_item['ID'];
        $cluster = (string) $current_item['cluster'];
        $is_new  = ( $cid >= 90586 );

        $norm_body = array();
        foreach ( (array) $already_in_body_urls as $u ) {
            $p = untrailingslashit( strtolower( trim( (string) $u ) ) );
            if ( $p !== '' ) {
                $norm_body[ $p ] = true;
            }
        }

        $same_new_unlinked = array();
        $same_old_unlinked = array();
        $dtp_unlinked      = array();
        $other_unlinked    = array();
        $same_new_all      = array();
        $same_old_all      = array();

        foreach ( $all_items as $item ) {
            if ( (int) $item['ID'] === $cid ) {
                continue;
            }
            $path   = untrailingslashit( strtolower( trim( (string) parse_url( $item['permalink'], PHP_URL_PATH ) ) ) );
            $used   = isset( $norm_body[ $path ] );
            $it_new = ( (int) $item['ID'] >= 90586 );

            if ( $item['cluster'] === $cluster ) {
                if ( $it_new ) {
                    $same_new_all[] = $item;
                    if ( ! $used ) {
                        $same_new_unlinked[] = $item;
                    }
                } else {
                    $same_old_all[] = $item;
                    if ( ! $used ) {
                        $same_old_unlinked[] = $item;
                    }
                }
            } elseif ( ! $used ) {
                if ( $item['cluster'] === 'naklejki_dtp' ) {
                    $dtp_unlinked[] = $item;
                } else {
                    $other_unlinked[] = $item;
                }
            }
        }

        $chosen     = array();
        $chosen_ids = array( $cid => true );

        $add_rotated = function( $pool, $limit ) use ( &$chosen, &$chosen_ids, $cid ) {
            if ( empty( $pool ) || count( $chosen ) >= 3 ) {
                return;
            }
            $n     = count( $pool );
            $start = $cid % $n;
            $added = 0;
            for ( $i = 0; $i < $n; $i++ ) {
                $cand = $pool[ ( $start + $i ) % $n ];
                if ( isset( $chosen_ids[ (int) $cand['ID'] ] ) ) {
                    continue;
                }
                $chosen[]                        = $cand;
                $chosen_ids[ (int) $cand['ID'] ] = true;
                $added++;
                if ( $added >= $limit || count( $chosen ) >= 3 ) {
                    break;
                }
            }
        };

        if ( $is_new ) {
            $add_rotated( $same_old_unlinked, 2 );
            $add_rotated( $same_new_unlinked, 1 );
        } else {
            $add_rotated( $same_new_unlinked, 2 );
            $add_rotated( $same_old_unlinked, 2 );
        }

        // Uzupełnij najpierw pozostałymi niepodlinkowanymi wpisami w klastrze/DTP, zanim użyjesz linków obecnych w treści
        $add_rotated( $same_old_unlinked, 3 );
        $add_rotated( $same_new_unlinked, 3 );
        $add_rotated( $dtp_unlinked, 3 );
        $add_rotated( $other_unlinked, 3 );
        $add_rotated( $same_old_all, 3 );
        $add_rotated( $same_new_all, 3 );

        return array_slice( $chosen, 0, 3 );
    }
}

if ( ! function_exists( 'iz_blog_interlinker_execute' ) ) {
    /**
     * Kopia wp_posts + masowe dopracowanie linkowania i CTA we wszystkich opublikowanych artykułach blogowych.
     */
    function iz_blog_interlinker_execute( $dry_run = false ) {
        $backup = iz_blog_interlinker_backup_posts_table();
        if ( empty( $backup['ok'] ) ) {
            return array(
                'ok'     => false,
                'error'  => 'Przerwano aktualizację — nie udało się wykonać kopii tabeli wp_posts: ' . ( $backup['error'] ?? 'Unknown' ),
                'backup' => $backup,
            );
        }

        $posts = get_posts(
            array(
                'post_type'      => 'post',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'orderby'        => 'date',
                'order'          => 'ASC',
            )
        );

        $state        = class_exists( 'IZ_SEO_Scheduler' ) ? IZ_SEO_Scheduler::get_state() : array();
        $all_products = ! empty( $state['products'] ) ? $state['products'] : array();

        $all_items = array();
        foreach ( $posts as $p ) {
            $cls         = iz_blog_interlinker_classify_post( $p );
            $all_items[] = array(
                'ID'                   => (int) $p->ID,
                'post_date'            => $p->post_date,
                'post_title'           => $p->post_title,
                'permalink'            => get_permalink( (int) $p->ID ),
                'cluster'              => $cls['cluster'],
                'primary_product'      => $cls,
            );
        }

        $early_anchors_map = array(
            'wizytowka' => array(
                'skonfiguruj wizytówki na papierze kredowym 350g',
                'sprawdź kalkulator online druku wizytówek w iZebra.pl',
                'zamów wizytówki firmowe z darmową weryfikacją pliku do druku',
                'wybierz format i uszlachetnienie wizytówek online',
            ),
            'wizytowki-expres' => array(
                'sprawdź cennik wizytówek express z wysyłką tego samego dnia',
                'zamów ekspresowe wizytówki online z realizacją do godz. 12:00',
                'skonfiguruj pilne wizytówki EXPRESS do druku jeszcze dziś',
                'sprawdź warianty wizytówek EXPRESS z odbiorem w Warszawie lub dostawą InPost',
            ),
            'ulotki' => array(
                'zamów ulotki reklamowe lub składane online z weryfikacją pliku',
                'sprawdź cennik druku ulotek w wybranym formacie i gramaturze',
                'skonfiguruj ulotki promocyjne dla firmy w kalkulatorze iZebra.pl',
                'wybierz format ulotek i sprawdź terminy realizacji online',
            ),
            'ulotki-express' => array(
                'zamów ulotki EXPRESS z ekspresową wysyłką jeszcze tego samego dnia',
                'sprawdź dostępność pilnego druku ulotek do godz. 12:00',
                'skonfiguruj ekspresowe ulotki na targi i wydarzenia w iZebra.pl',
            ),
            'naklejki' => array(
                'dobierz naklejki firmowe na opakowania i słoiki online',
                'sprawdź cennik druku naklejek samoprzylepnych ciętych po obrysie',
                'skonfiguruj własne naklejki i etykiety z logo w iZebra.pl',
            ),
            'dyplomya4' => array(
                'skonfiguruj sztywne dyplomy i certyfikaty A4 350g online',
                'zamów drukowane dyplomy szkoleniowe z darmową kontrolą DTP',
            ),
            'plakaty' => array(
                'sprawdź cennik druku plakatów od A3 do B0 w iZebra.pl',
                'zamów plakaty reklamowe w wysokiej jakości druku online',
            ),
            'banery' => array(
                'skonfiguruj odporne banery reklamowe z oczkowaniem na wymiar',
            ),
            'bilety-perforowane-numerowane' => array(
                'zamów bilety perforowane i numerowane na wydarzenie online',
            ),
        );

        $updated_posts = array();
        $errors        = array();
        $had_rev_hook  = ( ! $dry_run ) && has_action( 'post_updated', 'wp_save_post_revision' );
        if ( $had_rev_hook ) {
            remove_action( 'post_updated', 'wp_save_post_revision', 10 );
        }

        foreach ( $posts as $p ) {
            $pid         = (int) $p->ID;
            $orig_title  = $p->post_title;
            $orig_slug   = $p->post_name;
            $orig_date   = $p->post_date;
            $orig_rm_kw  = (string) get_post_meta( $pid, 'rank_math_focus_keyword', true );
            $orig_rm_t   = (string) get_post_meta( $pid, 'rank_math_title', true );
            $orig_rm_d   = (string) get_post_meta( $pid, 'rank_math_description', true );

            $item         = null;
            foreach ( $all_items as $it ) {
                if ( (int) $it['ID'] === $pid ) {
                    $item = $it;
                    break;
                }
            }
            $primary_prod = $item['primary_product'];
            $content      = (string) $p->post_content;

            // 1. Naprawa znanych literówek w slugach i gołych URL-i w anchorach
            $content = str_replace( 'href="/ulotki"', 'href="https://izebra.pl/produkt/ulotki/"', $content );
            $content = str_replace( 'href=\'/ulotki\'', 'href="https://izebra.pl/produkt/ulotki/"', $content );
            $content = str_replace( '/wymiary-ulotek-i-bigowania/', '/wymiary-ulotek-i-zasady-bigowania-w-izebra-pl/', $content );
            $content = preg_replace_callback(
                '/(<a\b[^>]*href=["\']([^"\']*\/produkt\/([^\/"\']+)\/?[^"\']*)["\'][^>]*>)(https?:\/\/[^<]+)(<\/a>)/iu',
                function( $m ) use ( $early_anchors_map ) {
                    $slug_hit = (string) $m[3];
                    $anchor   = ! empty( $early_anchors_map[ $slug_hit ][0] )
                        ? $early_anchors_map[ $slug_hit ][0]
                        : 'sprawdź konfigurator druku tego produktu';
                    return $m[1] . esc_html( $anchor ) . $m[5];
                },
                $content
            );

            // 2. Usuń poprzedni boks .iz-topic-cluster-box (idempotencja bez duplikatów)
            $content = preg_replace( '/\s*<div\b[^>]*class=["\'][^"\']*iz-topic-cluster-box[^"\']*["\'][^>]*>.*?<\/div>\s*/isu', "\n\n", $content );

            // 3. Wczesny link kontekstowy do głównego produktu w 1. lub 2. akapicie <p>
            $prod_full_url = 'https://izebra.pl/' . ltrim( (string) $primary_prod['url'], '/' );
            $p_matches     = array();
            preg_match_all( '/<p\b[^>]*>.*?<\/p>/isu', $content, $p_matches, PREG_OFFSET_CAPTURE );
            $first_2p_text = '';
            if ( ! empty( $p_matches[0] ) ) {
                $slice = array_slice( $p_matches[0], 0, 2 );
                foreach ( $slice as $pm ) {
                    $first_2p_text .= ' ' . $pm[0];
                }
            }
            $added_early_link = false;
            if ( $first_2p_text !== '' && strpos( $first_2p_text, $primary_prod['url'] ) === false && ! empty( $p_matches[0] ) ) {
                $target_idx   = min( 1, count( $p_matches[0] ) - 1 );
                $target_match = $p_matches[0][ $target_idx ][0];
                $target_pos   = $p_matches[0][ $target_idx ][1];
                $close_pos    = strripos( $target_match, '</p>' );
                if ( false !== $close_pos ) {
                    $pool         = isset( $early_anchors_map[ $primary_prod['slug'] ] ) ? $early_anchors_map[ $primary_prod['slug'] ] : array( 'sprawdź ofertę druku online w iZebra.pl' );
                    $anchor_txt   = $pool[ $pid % count( $pool ) ];
                    $early_phrase = ' Na etapie planowania projektu możesz od razu <a href="' . esc_url( $prod_full_url ) . '">' . esc_html( $anchor_txt ) . '</a> i dopasować parametry do nakładu.';
                    $patched_p    = substr_replace( $target_match, $early_phrase, $close_pos, 0 );
                    $content      = substr_replace( $content, $patched_p, $target_pos, strlen( $target_match ) );
                    $added_early_link = true;
                }
            }

            // 4. Cross-selling (1-2 produkty uzupełniające, aby łącznie były 2-3 linki produktowe w treści)
            $existing_prod_slugs = array();
            $pm_all              = array();
            preg_match_all( '/<a\b[^>]*href=["\'][^"\']*\/produkt\/([^\/"\'?#]+)\/?["\'][^>]*>/i', $content, $pm_all );
            if ( ! empty( $pm_all[1] ) ) {
                foreach ( $pm_all[1] as $sl ) {
                    $existing_prod_slugs[ $sl ] = true;
                }
            }

            $cross_candidates = class_exists( 'IZ_SEO_Scheduler' )
                ? IZ_SEO_Scheduler::get_cross_sell_products( $primary_prod, $all_products )
                : array();
            $cross_to_add = array();
            foreach ( $cross_candidates as $cc ) {
                if ( empty( $existing_prod_slugs[ $cc['slug'] ] ) ) {
                    $cross_to_add[] = $cc;
                    if ( count( $cross_to_add ) >= 2 ) {
                        break;
                    }
                }
            }

            // Jeśli wpis ma dotąd tylko 1 unikalny produkt i brak cross-sellu, dodajemy zwięzły akapit cross-sellingowy przed FAQ/checklistą
            $added_cross_sell = 0;
            if ( count( $existing_prod_slugs ) < 2 && ! empty( $cross_to_add ) ) {
                $links_parts = array();
                foreach ( array_slice( $cross_to_add, 0, 2 ) as $cs ) {
                    $cs_url        = 'https://izebra.pl/' . ltrim( (string) $cs['url'], '/' );
                    $links_parts[] = '<a href="' . esc_url( $cs_url ) . '">' . esc_html( $cs['anchor_example'] ) . '</a>';
                    $added_cross_sell++;
                }
                if ( ! empty( $links_parts ) ) {
                    $cross_p = '<p>W jednej przesyłce kurierem DPD lub do Paczkomatu InPost możesz wygodnie uzupełnić pakiet materiałów firmowych — ' . implode( ' oraz ', $links_parts ) . '.</p>' . "\n";
                    if ( strpos( $content, '<!-- wp:' ) !== false ) {
                        $cross_p = "<!-- wp:paragraph -->\n" . $cross_p . "<!-- /wp:paragraph -->\n";
                    }
                    if ( preg_match( '/(<div\b[^>]*class=["\'][^"\']*iz-dtp-checklist)/i', $content ) ) {
                        $content = preg_replace( '/(<div\b[^>]*class=["\'][^"\']*iz-dtp-checklist)/i', $cross_p . '$1', $content, 1 );
                    } elseif ( preg_match( '/(<h2\b[^>]*>\s*(?:Najczęstsze pytania|FAQ))/iu', $content ) ) {
                        $content = preg_replace( '/(<h2\b[^>]*>\s*(?:Najczęstsze pytania|FAQ))/iu', $cross_p . '$1', $content, 1 );
                    } else {
                        $content .= "\n" . $cross_p;
                    }
                }
            }

            // 5. Boks CTA (.iz-mid-cta-box) bezpośrednio po pierwszej tabeli </table> (wyłącznie gdy w treści jest <table>)
            $added_mid_cta = false;
            if ( stripos( $content, '<table' ) !== false && strpos( $content, 'iz-mid-cta-box' ) === false && class_exists( 'IZ_SEO_Scheduler' ) ) {
                $content       = IZ_SEO_Scheduler::ensure_mid_cta_box_in_content( $content, $primary_prod );
                $added_mid_cta = ( strpos( $content, 'iz-mid-cta-box' ) !== false );
            }

            // 6. Boks "Zobacz także przed drukiem" (wzajemne linkowanie 3 wpisów w klastrze: stare <-> nowe)
            $body_blog_urls = array();
            $bm_all         = array();
            preg_match_all( '/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>/i', $content, $bm_all );
            if ( ! empty( $bm_all[1] ) ) {
                foreach ( $bm_all[1] as $bh ) {
                    if ( strpos( $bh, '/produkt/' ) === false ) {
                        $bp = (string) parse_url( $bh, PHP_URL_PATH );
                        if ( $bp !== '' ) {
                            $body_blog_urls[] = $bp;
                        }
                    }
                }
            }

            $peers       = iz_blog_interlinker_pick_peers( $item, $all_items, $body_blog_urls );
            $cluster_fmt = array();
            foreach ( $peers as $pr ) {
                $cluster_fmt[] = array(
                    'ID'         => $pr['ID'],
                    'post_title' => $pr['post_title'],
                    'permalink'  => $pr['permalink'],
                );
            }
            if ( ! empty( $cluster_fmt ) && class_exists( 'IZ_SEO_Scheduler' ) ) {
                $content = IZ_SEO_Scheduler::ensure_cluster_box_in_content( $content, $cluster_fmt );
            }

            if ( ! $dry_run && $content !== (string) $p->post_content ) {
                $res = wp_update_post(
                    array(
                        'ID'           => $pid,
                        'post_content' => wp_slash( $content ),
                    ),
                    true
                );
                if ( is_wp_error( $res ) ) {
                    $errors[] = array( 'ID' => $pid, 'error' => $res->get_error_message() );
                    continue;
                }
                // Weryfikacja nienaruszalności tytułu, slugu, daty oraz metadanych Rank Math
                $after_p = get_post( $pid );
                if (
                    $after_p->post_title !== $orig_title ||
                    $after_p->post_name !== $orig_slug ||
                    $after_p->post_date !== $orig_date ||
                    (string) get_post_meta( $pid, 'rank_math_focus_keyword', true ) !== $orig_rm_kw ||
                    (string) get_post_meta( $pid, 'rank_math_title', true ) !== $orig_rm_t ||
                    (string) get_post_meta( $pid, 'rank_math_description', true ) !== $orig_rm_d
                ) {
                    $errors[] = array( 'ID' => $pid, 'error' => 'Wykryto niezamierzoną zmianę meta/sluga/daty po wp_update_post' );
                }
            }

            $updated_posts[] = array(
                'ID'               => $pid,
                'cluster'          => $item['cluster'],
                'primary_product'  => $primary_prod['slug'],
                'added_early_link' => $added_early_link,
                'added_cross_sell' => $added_cross_sell,
                'added_mid_cta'    => $added_mid_cta,
                'cluster_box_peers'=> array_map( function( $x ) { return $x['ID']; }, $cluster_fmt ),
            );
        }

        if ( $had_rev_hook ) {
            add_action( 'post_updated', 'wp_save_post_revision', 10, 1 );
        }

        if ( ! $dry_run && function_exists( 'iz_auto_seo_flush_all_caches' ) ) {
            iz_auto_seo_flush_all_caches();
        }

        return array(
            'ok'            => empty( $errors ),
            'dry_run'       => (bool) $dry_run,
            'backup'        => $backup,
            'processed'     => count( $updated_posts ),
            'errors_count'  => count( $errors ),
            'errors'        => $errors,
            'caches_flushed'=> ( ! $dry_run ),
            'summary'       => array(
                'added_early_links' => count( array_filter( $updated_posts, function( $x ) { return ! empty( $x['added_early_link'] ); } ) ),
                'added_cross_sells' => array_sum( array_map( function( $x ) { return (int) $x['added_cross_sell']; }, $updated_posts ) ),
                'added_mid_ctas'    => count( array_filter( $updated_posts, function( $x ) { return ! empty( $x['added_mid_cta'] ); } ) ),
            ),
            'details'       => $updated_posts,
        );
    }
}
