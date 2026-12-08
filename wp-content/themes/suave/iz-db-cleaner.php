<?php
/**
 * Bezpieczne czyszczenie bazy danych WordPress i WooCommerce z obowiązkowym wcześniejszym backupem SQL (.sql.gz).
 * Bezwzględnie chroni opcje seo-cron, WP-Cron (cron), aktywne transienty oraz zamówienia/sesje aktywnych klientów.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'iz_db_cleaner_get_backup_dir' ) ) {
    function iz_db_cleaner_get_backup_dir() {
        $upload_dir = wp_upload_dir();
        $base       = ! empty( $upload_dir['basedir'] ) ? untrailingslashit( (string) $upload_dir['basedir'] ) : ( WP_CONTENT_DIR . '/uploads' );
        $dir        = $base . '/iz-db-backups';
        if ( ! is_dir( $dir ) ) {
            wp_mkdir_p( $dir );
        }
        if ( is_dir( $dir ) ) {
            $ht = $dir . '/.htaccess';
            if ( ! file_exists( $ht ) ) {
                @file_put_contents(
                    $ht,
                    "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n"
                );
            }
            $idx = $dir . '/index.php';
            if ( ! file_exists( $idx ) ) {
                @file_put_contents( $idx, "<?php // Silence is golden.\n" );
            }
        }
        return $dir;
    }
}

if ( ! function_exists( 'iz_db_cleaner_backup_database' ) ) {
    /**
     * Tworzy pełny strumieniowy zrzut bazy MySQL (.sql.gz) w wp-content/uploads/iz-db-backups/.
     */
    function iz_db_cleaner_backup_database() {
        global $wpdb;

        if ( function_exists( 'set_time_limit' ) ) {
            @set_time_limit( 300 );
        }

        $dir = iz_db_cleaner_get_backup_dir();
        if ( ! is_dir( $dir ) || ! is_writable( $dir ) ) {
            return array( 'ok' => false, 'error' => 'Katalog backupu nie istnieje lub brak praw zapisu: ' . $dir );
        }

        $use_gz   = function_exists( 'gzopen' ) && function_exists( 'gzwrite' ) && function_exists( 'gzclose' );
        $ts       = gmdate( 'Ymd-His' );
        $filename = 'izebra-db-preclean-' . $ts . ( $use_gz ? '.sql.gz' : '.sql' );
        $filepath = $dir . '/' . $filename;

        $fh = $use_gz ? @gzopen( $filepath, 'wb6' ) : @fopen( $filepath, 'wb' );
        if ( ! $fh ) {
            return array( 'ok' => false, 'error' => 'Nie można otworzyć pliku backupu do zapisu.' );
        }

        $write = function( $chunk ) use ( $fh, $use_gz ) {
            if ( $use_gz ) {
                gzwrite( $fh, $chunk );
            } else {
                fwrite( $fh, $chunk );
            }
        };

        $write( "-- iZebra.pl WordPress DB Backup (pre-cleanup)\n" );
        $write( "-- Generated UTC: " . gmdate( 'Y-m-d H:i:s' ) . "\n" );
        $write( "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n" );

        $tables       = $wpdb->get_col( 'SHOW TABLES' );
        $table_count  = 0;
        $total_rows   = 0;

        foreach ( (array) $tables as $table ) {
            $safe_table = str_replace( '`', '', (string) $table );
            $create_row = $wpdb->get_row( "SHOW CREATE TABLE `{$safe_table}`", ARRAY_N );
            if ( empty( $create_row[1] ) ) {
                continue;
            }
            $table_count++;
            $write( "DROP TABLE IF EXISTS `{$safe_table}`;\n" );
            $write( $create_row[1] . ";\n\n" );

            $offset     = 0;
            $batch_size = 400;
            while ( true ) {
                $rows = $wpdb->get_results( "SELECT * FROM `{$safe_table}` LIMIT {$batch_size} OFFSET {$offset}", ARRAY_A );
                if ( empty( $rows ) ) {
                    break;
                }
                foreach ( $rows as $row ) {
                    $total_rows++;
                    $vals = array();
                    foreach ( $row as $val ) {
                        if ( is_null( $val ) ) {
                            $vals[] = 'NULL';
                        } else {
                            $vals[] = "'" . $wpdb->_real_escape( (string) $val ) . "'";
                        }
                    }
                    $write( "INSERT INTO `{$safe_table}` VALUES(" . implode( ',', $vals ) . ");\n" );
                }
                if ( count( $rows ) < $batch_size ) {
                    break;
                }
                $offset += $batch_size;
            }
            $write( "\n" );
        }

        $write( "SET FOREIGN_KEY_CHECKS=1;\n" );
        if ( $use_gz ) {
            gzclose( $fh );
        } else {
            fclose( $fh );
        }

        @chmod( $filepath, 0600 );
        $bytes = file_exists( $filepath ) ? (int) filesize( $filepath ) : 0;
        if ( $bytes < 1024 ) {
            return array( 'ok' => false, 'error' => 'Zrzut bazy danych ma nieprawidłowy rozmiar (' . $bytes . ' B).' );
        }

        return array(
            'ok'          => true,
            'filename'    => $filename,
            'size_bytes'  => $bytes,
            'size_mb'     => round( $bytes / 1048576, 2 ),
            'tables'      => $table_count,
            'rows_dumped' => $total_rows,
            'htaccess'    => file_exists( $dir . '/.htaccess' ),
        );
    }
}

if ( ! function_exists( 'iz_db_cleaner_audit' ) ) {
    /**
     * Zlicza wyłącznie bezpieczne elementy kwalifikujące się do czyszczenia (read-only).
     */
    function iz_db_cleaner_audit() {
        global $wpdb;
        $now = time();

        $revisions   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" );
        $auto_drafts = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft'" );
        $trash_posts = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash' AND post_type NOT IN ('shop_order', 'shop_order_refund', 'shop_subscription')" );
        $spam_trash_comments = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved IN ('spam', 'trash', 'post-trashed') AND comment_type != 'order_note'" );

        $orphan_postmeta    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" );
        $orphan_commentmeta = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL" );
        $orphan_termmeta    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->termmeta} tm LEFT JOIN {$wpdb->terms} t ON t.term_id = tm.term_id WHERE t.term_id IS NULL" );
        $orphan_term_rels   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_relationships} tr LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE p.ID IS NULL" );

        $expired_transients = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->options}
                 WHERE (option_name LIKE '\_transient\_timeout\_%' OR option_name LIKE '\_site\_transient\_timeout\_%')
                   AND CAST(option_value AS UNSIGNED) > 0
                   AND CAST(option_value AS UNSIGNED) < %d
                   AND option_name NOT LIKE '%iz\_seo\_cron%'",
                $now
            )
        );

        $wc_sessions_table  = $wpdb->prefix . 'woocommerce_sessions';
        $has_wc_sessions    = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wc_sessions_table ) ) === $wc_sessions_table );
        $expired_wc_sess    = 0;
        $active_wc_sess     = 0;
        if ( $has_wc_sessions ) {
            $expired_wc_sess = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wc_sessions_table}` WHERE session_expiry < %d", $now ) );
            $active_wc_sess  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wc_sessions_table}` WHERE session_expiry >= %d", $now ) );
        }

        $db_size_mb = (float) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT ROUND(SUM(data_length + index_length) / 1048576, 2) FROM information_schema.TABLES WHERE table_schema = %s',
                DB_NAME
            )
        );

        $active_gac_count = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_iz\_gac\_%' OR option_name LIKE '\_transient\_iz\_prod\_guides\_%'"
        );

        return array(
            'ok'                            => true,
            'db_size_mb'                    => $db_size_mb,
            'revisions'                     => $revisions,
            'auto_drafts'                   => $auto_drafts,
            'trash_posts_non_order'         => $trash_posts,
            'spam_and_trash_comments'       => $spam_trash_comments,
            'orphan_postmeta'               => $orphan_postmeta,
            'orphan_commentmeta'            => $orphan_commentmeta,
            'orphan_termmeta'               => $orphan_termmeta,
            'orphan_term_relationships'     => $orphan_term_rels,
            'expired_transients'            => $expired_transients,
            'expired_woocommerce_sessions'  => $expired_wc_sess,
            'active_woocommerce_sessions'   => $active_wc_sess,
            'protected_seo_cron_state'      => is_array( get_option( 'iz_seo_cron_state', null ) ),
            'protected_wp_cron_next_utc'    => wp_next_scheduled( 'iz_seo_cron_heartbeat' ) ? gmdate( 'Y-m-d H:i:s', wp_next_scheduled( 'iz_seo_cron_heartbeat' ) ) : null,
            'protected_seo_cache_entries'   => $active_gac_count,
        );
    }
}

if ( ! function_exists( 'iz_db_cleaner_execute' ) ) {
    /**
     * Najpierw wykonuje backup SQL (.sql.gz), a dopiero po weryfikacji pliku czyści bezpieczne śmieci z bazy.
     */
    function iz_db_cleaner_execute() {
        global $wpdb;

        $before = iz_db_cleaner_audit();
        $backup = iz_db_cleaner_backup_database();
        if ( empty( $backup['ok'] ) ) {
            return array(
                'ok'     => false,
                'error'  => 'Przerwano czyszczenie — nie udało się utworzyć kopii zapasowej: ' . ( isset( $backup['error'] ) ? $backup['error'] : 'Unknown' ),
                'backup' => $backup,
            );
        }

        $now     = time();
        $deleted = array();

        // 1. Stare rewizje i auto-drafty (bez postów opublikowanych, szkiców, produktów i zamówień)
        $deleted['revisions']   = (int) $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type = 'revision'" );
        $deleted['auto_drafts'] = (int) $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_status = 'auto-draft'" );

        // 2. Wpisy w koszu (z wyłączeniem zamówień/subskrypcji WooCommerce) oraz komentarze spam/kosz (bez notatek zamówień)
        $deleted['trash_posts_non_order']   = (int) $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_status = 'trash' AND post_type NOT IN ('shop_order', 'shop_order_refund', 'shop_subscription')" );
        $deleted['spam_and_trash_comments'] = (int) $wpdb->query( "DELETE FROM {$wpdb->comments} WHERE comment_approved IN ('spam', 'trash', 'post-trashed') AND comment_type != 'order_note'" );

        // 3. Osierocone rekordy meta oraz term_relationships (po usuniętych wpisach/komentarzach/taksonomiach)
        $deleted['orphan_postmeta']           = (int) $wpdb->query( "DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" );
        $deleted['orphan_commentmeta']        = (int) $wpdb->query( "DELETE cm FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL" );
        $deleted['orphan_termmeta']           = (int) $wpdb->query( "DELETE tm FROM {$wpdb->termmeta} tm LEFT JOIN {$wpdb->terms} t ON t.term_id = tm.term_id WHERE t.term_id IS NULL" );
        $deleted['orphan_term_relationships'] = (int) $wpdb->query( "DELETE tr FROM {$wpdb->term_relationships} tr LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE p.ID IS NULL AND tt.taxonomy != 'link_category'" );

        // 4. Wyłącznie WYGASŁE transienty (timeout < now); opcje seo-cron, cron i aktywny cache pozostają nietknięte
        $expired_rows = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options}
                 WHERE (option_name LIKE '\_transient\_timeout\_%' OR option_name LIKE '\_site\_transient\_timeout\_%')
                   AND CAST(option_value AS UNSIGNED) > 0
                   AND CAST(option_value AS UNSIGNED) < %d
                   AND option_name NOT LIKE '%iz\_seo\_cron%'",
                $now
            )
        );
        $del_transients = 0;
        if ( ! empty( $expired_rows ) ) {
            $names_to_delete = array();
            foreach ( $expired_rows as $timeout_name ) {
                $timeout_name      = (string) $timeout_name;
                $names_to_delete[] = $timeout_name;
                if ( strpos( $timeout_name, '_site_transient_timeout_' ) === 0 ) {
                    $names_to_delete[] = '_site_transient_' . substr( $timeout_name, strlen( '_site_transient_timeout_' ) );
                } elseif ( strpos( $timeout_name, '_transient_timeout_' ) === 0 ) {
                    $names_to_delete[] = '_transient_' . substr( $timeout_name, strlen( '_transient_timeout_' ) );
                }
            }
            foreach ( array_chunk( array_unique( $names_to_delete ), 200 ) as $chunk ) {
                $placeholders    = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
                $sql             = $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name IN ({$placeholders}) AND option_name NOT IN ('cron', 'iz_seo_cron_state', 'iz_seo_cron_history', 'iz_seo_cron_internal_secret')", $chunk );
                $del_transients += (int) $wpdb->query( $sql );
            }
        }
        $deleted['expired_transient_rows'] = $del_transients;

        // 5. Wyłącznie wygasłe sesje klientów WooCommerce (aktywne koszyki >= $now pozostają nietknięte)
        $wc_sessions_table = $wpdb->prefix . 'woocommerce_sessions';
        $del_sessions      = 0;
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wc_sessions_table ) ) === $wc_sessions_table ) {
            $del_sessions = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM `{$wc_sessions_table}` WHERE session_expiry < %d", $now ) );
        }
        $deleted['expired_woocommerce_sessions'] = $del_sessions;

        // 6. Optymalizacja głównych tabel po usunięciu śmieci
        $optimized = array();
        foreach ( array( $wpdb->posts, $wpdb->postmeta, $wpdb->comments, $wpdb->commentmeta, $wpdb->termmeta, $wpdb->options, $wc_sessions_table ) as $tbl ) {
            if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tbl ) ) === $tbl ) {
                $wpdb->query( "OPTIMIZE TABLE `{$tbl}`" );
                $optimized[] = $tbl;
            }
        }

        if ( function_exists( 'wp_cache_flush' ) ) {
            wp_cache_flush();
        }

        $after = iz_db_cleaner_audit();

        return array(
            'ok'               => true,
            'backup'           => $backup,
            'before'           => $before,
            'deleted'          => $deleted,
            'after'            => $after,
            'optimized_tables' => $optimized,
        );
    }
}
