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
     * Usuwa niekompletne pliki .tmp z poprzednich przerwanych prób backupu.
     */
    function iz_db_cleaner_cleanup_stale_temps( $dir ) {
        $temps = glob( rtrim( $dir, '/' ) . '/*.tmp' );
        if ( is_array( $temps ) ) {
            foreach ( $temps as $tmp ) {
                @unlink( $tmp );
            }
        }
    }

    /**
     * Próbuje szybkiego zrzutu przez mysqldump (O(N), kilka sekund nawet dla baz >200 MB).
     */
    function iz_db_cleaner_mysqldump_stream( $filepath_tmp, $use_gz ) {
        if ( ! function_exists( 'proc_open' ) || ! defined( 'DB_NAME' ) || ! defined( 'DB_USER' ) ) {
            return array( 'ok' => false, 'reason' => 'proc_open_unavailable' );
        }
        $disabled = array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) );
        if ( in_array( 'proc_open', $disabled, true ) ) {
            return array( 'ok' => false, 'reason' => 'proc_open_disabled' );
        }

        $bin = '';
        foreach ( array( '/usr/local/bin/mysqldump', '/usr/bin/mysqldump', 'mysqldump' ) as $candidate ) {
            if ( strpos( $candidate, '/' ) === false || @is_executable( $candidate ) ) {
                $bin = $candidate;
                break;
            }
        }
        if ( $bin === '' ) {
            return array( 'ok' => false, 'reason' => 'mysqldump_not_found' );
        }

        $host_raw = defined( 'DB_HOST' ) ? (string) DB_HOST : 'localhost';
        $host_arg = $host_raw;
        $port_arg = '';
        $sock_arg = '';
        if ( strpos( $host_raw, ':' ) !== false ) {
            list( $h, $rest ) = explode( ':', $host_raw, 2 );
            if ( strpos( $rest, '/' ) !== false ) {
                $host_arg = $h !== '' ? $h : 'localhost';
                $sock_arg = $rest;
            } elseif ( is_numeric( $rest ) ) {
                $host_arg = $h;
                $port_arg = $rest;
            }
        }

        $cmd = escapeshellcmd( $bin )
            . ' --single-transaction --quick --lock-tables=false --default-character-set=utf8mb4'
            . ' -u ' . escapeshellarg( (string) DB_USER )
            . ' -h ' . escapeshellarg( $host_arg );
        if ( $port_arg !== '' ) {
            $cmd .= ' -P ' . escapeshellarg( $port_arg );
        }
        if ( $sock_arg !== '' ) {
            $cmd .= ' -S ' . escapeshellarg( $sock_arg );
        }
        $cmd .= ' ' . escapeshellarg( (string) DB_NAME );

        $env = array(
            'PATH'      => getenv( 'PATH' ) ?: '/usr/local/bin:/usr/bin:/bin',
            'MYSQL_PWD' => defined( 'DB_PASSWORD' ) ? (string) DB_PASSWORD : '',
        );
        $spec = array(
            0 => array( 'pipe', 'r' ),
            1 => array( 'pipe', 'w' ),
            2 => array( 'pipe', 'w' ),
        );

        $proc = @proc_open( $cmd, $spec, $pipes, null, $env );
        if ( ! is_resource( $proc ) ) {
            return array( 'ok' => false, 'reason' => 'proc_open_failed' );
        }
        fclose( $pipes[0] );

        $fh = $use_gz ? @gzopen( $filepath_tmp, 'wb4' ) : @fopen( $filepath_tmp, 'wb' );
        if ( ! $fh ) {
            fclose( $pipes[1] );
            fclose( $pipes[2] );
            proc_close( $proc );
            return array( 'ok' => false, 'reason' => 'file_open_failed' );
        }

        while ( ! feof( $pipes[1] ) ) {
            $buf = fread( $pipes[1], 131072 );
            if ( $buf !== false && $buf !== '' ) {
                if ( $use_gz ) {
                    gzwrite( $fh, $buf );
                } else {
                    fwrite( $fh, $buf );
                }
            }
        }
        $stderr = stream_get_contents( $pipes[2] );
        fclose( $pipes[1] );
        fclose( $pipes[2] );
        if ( $use_gz ) {
            gzclose( $fh );
        } else {
            fclose( $fh );
        }

        $code = proc_close( $proc );
        if ( $code !== 0 ) {
            @unlink( $filepath_tmp );
            return array( 'ok' => false, 'reason' => 'mysqldump_exit_' . $code . ': ' . trim( (string) $stderr ) );
        }
        return array( 'ok' => true, 'method' => 'mysqldump' );
    }

    /**
     * Szybki fallback strumieniowy na niebuforowanym mysqli (MYSQLI_USE_RESULT + multi-row INSERT).
     */
    function iz_db_cleaner_mysqli_stream_dump( $filepath_tmp, $use_gz ) {
        global $wpdb;
        $dbh = isset( $wpdb->dbh ) ? $wpdb->dbh : null;
        if ( ! ( $dbh instanceof mysqli ) ) {
            return array( 'ok' => false, 'reason' => 'mysqli_unavailable' );
        }

        $fh = $use_gz ? @gzopen( $filepath_tmp, 'wb4' ) : @fopen( $filepath_tmp, 'wb' );
        if ( ! $fh ) {
            return array( 'ok' => false, 'reason' => 'file_open_failed' );
        }

        $write = function( $chunk ) use ( $fh, $use_gz ) {
            if ( $use_gz ) {
                gzwrite( $fh, $chunk );
            } else {
                fwrite( $fh, $chunk );
            }
        };

        $write( "-- iZebra.pl WordPress DB Backup (pre-cleanup, mysqli-stream)\n" );
        $write( "-- Generated UTC: " . gmdate( 'Y-m-d H:i:s' ) . "\n" );
        $write( "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n" );

        $tables      = $wpdb->get_col( 'SHOW TABLES' );
        $table_count = 0;
        $total_rows  = 0;

        foreach ( (array) $tables as $table ) {
            $safe_table = str_replace( '`', '', (string) $table );
            $create_row = $wpdb->get_row( "SHOW CREATE TABLE `{$safe_table}`", ARRAY_N );
            if ( empty( $create_row[1] ) ) {
                continue;
            }
            $table_count++;
            $write( "DROP TABLE IF EXISTS `{$safe_table}`;\n" );
            $write( $create_row[1] . ";\n\n" );

            $res = $dbh->query( "SELECT * FROM `{$safe_table}`", MYSQLI_USE_RESULT );
            if ( ! $res ) {
                continue;
            }

            $tuples = array();
            $bytes_buf = 0;
            while ( $row = $res->fetch_row() ) {
                $total_rows++;
                $vals = array();
                foreach ( $row as $val ) {
                    if ( is_null( $val ) ) {
                        $vals[] = 'NULL';
                    } else {
                        $vals[] = "'" . $dbh->real_escape_string( (string) $val ) . "'";
                    }
                }
                $tuple       = '(' . implode( ',', $vals ) . ')';
                $tuples[]    = $tuple;
                $bytes_buf  += strlen( $tuple );

                if ( count( $tuples ) >= 100 || $bytes_buf >= 524288 ) {
                    $write( "INSERT INTO `{$safe_table}` VALUES " . implode( ',', $tuples ) . ";\n" );
                    $tuples    = array();
                    $bytes_buf = 0;
                }
            }
            if ( ! empty( $tuples ) ) {
                $write( "INSERT INTO `{$safe_table}` VALUES " . implode( ',', $tuples ) . ";\n" );
            }
            $res->free();
            $write( "\n" );
        }

        $write( "SET FOREIGN_KEY_CHECKS=1;\n" );
        if ( $use_gz ) {
            gzclose( $fh );
        } else {
            fclose( $fh );
        }

        return array(
            'ok'          => true,
            'method'      => 'mysqli_stream',
            'tables'      => $table_count,
            'rows_dumped' => $total_rows,
        );
    }

    /**
     * Tworzy pełny strumieniowy zrzut bazy MySQL (.sql.gz) w wp-content/uploads/iz-db-backups/.
     */
    function iz_db_cleaner_backup_database() {
        if ( function_exists( 'set_time_limit' ) ) {
            @set_time_limit( 300 );
        }
        if ( function_exists( 'ignore_user_abort' ) ) {
            @ignore_user_abort( true );
        }

        $dir = iz_db_cleaner_get_backup_dir();
        if ( ! is_dir( $dir ) || ! is_writable( $dir ) ) {
            return array( 'ok' => false, 'error' => 'Katalog backupu nie istnieje lub brak praw zapisu: ' . $dir );
        }

        iz_db_cleaner_cleanup_stale_temps( $dir );

        $use_gz       = function_exists( 'gzopen' ) && function_exists( 'gzwrite' ) && function_exists( 'gzclose' );
        $ts           = gmdate( 'Ymd-His' );
        $filename     = 'izebra-db-preclean-' . $ts . ( $use_gz ? '.sql.gz' : '.sql' );
        $filepath     = $dir . '/' . $filename;
        $filepath_tmp = $filepath . '.tmp';

        $dump_res = iz_db_cleaner_mysqldump_stream( $filepath_tmp, $use_gz );
        if ( empty( $dump_res['ok'] ) ) {
            $fallback_res = iz_db_cleaner_mysqli_stream_dump( $filepath_tmp, $use_gz );
            if ( empty( $fallback_res['ok'] ) ) {
                @unlink( $filepath_tmp );
                return array(
                    'ok'    => false,
                    'error' => 'Backup failed (mysqldump: ' . ( $dump_res['reason'] ?? 'err' ) . '; mysqli: ' . ( $fallback_res['reason'] ?? 'err' ) . ')',
                );
            }
            $dump_res = $fallback_res;
        }

        if ( ! file_exists( $filepath_tmp ) || (int) filesize( $filepath_tmp ) < 1024 ) {
            $bytes = file_exists( $filepath_tmp ) ? (int) filesize( $filepath_tmp ) : 0;
            @unlink( $filepath_tmp );
            return array( 'ok' => false, 'error' => 'Zrzut bazy danych ma nieprawidłowy rozmiar (' . $bytes . ' B).' );
        }

        if ( ! @rename( $filepath_tmp, $filepath ) ) {
            @unlink( $filepath_tmp );
            return array( 'ok' => false, 'error' => 'Nie udało się sfinalizować pliku backupu.' );
        }

        @chmod( $filepath, 0600 );
        $bytes = (int) filesize( $filepath );

        return array(
            'ok'          => true,
            'filename'    => $filename,
            'method'      => $dump_res['method'] ?? 'unknown',
            'size_bytes'  => $bytes,
            'size_mb'     => round( $bytes / 1048576, 2 ),
            'tables'      => $dump_res['tables'] ?? null,
            'rows_dumped' => $dump_res['rows_dumped'] ?? null,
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

if ( ! function_exists( 'iz_plugins_audit' ) ) {
    /**
     * Pobiera aktualną listę wtyczek oraz dostępnych aktualizacji z WordPressa (read-only).
     */
    function iz_plugins_audit() {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        require_once ABSPATH . 'wp-admin/includes/update.php';

        delete_site_transient( 'update_plugins' );
        wp_update_plugins();

        $all_plugins = get_plugins();
        $updates     = get_site_transient( 'update_plugins' );
        $response    = ( is_object( $updates ) && ! empty( $updates->response ) && is_array( $updates->response ) )
            ? $updates->response
            : array();
        $no_update   = ( is_object( $updates ) && ! empty( $updates->no_update ) && is_array( $updates->no_update ) )
            ? $updates->no_update
            : array();

        $updates_list = array();
        $active_count = 0;

        foreach ( $all_plugins as $plugin_file => $data ) {
            $is_active = is_plugin_active( $plugin_file );
            if ( $is_active ) {
                $active_count++;
            }
            if ( isset( $response[ $plugin_file ] ) ) {
                $u = $response[ $plugin_file ];
                $pkg = is_object( $u ) && ! empty( $u->package ) ? (string) $u->package : '';
                $updates_list[] = array(
                    'plugin_file'     => $plugin_file,
                    'slug'            => is_object( $u ) && isset( $u->slug ) ? (string) $u->slug : dirname( $plugin_file ),
                    'name'            => isset( $data['Name'] ) ? (string) $data['Name'] : $plugin_file,
                    'active'          => $is_active,
                    'current_version' => isset( $data['Version'] ) ? (string) $data['Version'] : '',
                    'new_version'     => is_object( $u ) && isset( $u->new_version ) ? (string) $u->new_version : '',
                    'has_package'     => $pkg !== '',
                    'package_url'     => $pkg,
                    'requires_php'    => is_object( $u ) && isset( $u->requires_php ) ? (string) $u->requires_php : '',
                    'requires_wp'     => is_object( $u ) && isset( $u->requires ) ? (string) $u->requires : '',
                    'tested'          => is_object( $u ) && isset( $u->tested ) ? (string) $u->tested : '',
                );
            }
        }

        $ao_stats = ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'stats' ) )
            ? autoptimizeCache::stats()
            : null;

        return array(
            'ok'                => true,
            'php_version'       => PHP_VERSION,
            'wp_version'        => get_bloginfo( 'version' ),
            'total_plugins'     => count( $all_plugins ),
            'active_plugins'    => $active_count,
            'updates_count'     => count( $updates_list ),
            'updates_available' => $updates_list,
            'up_to_date_count'  => count( $no_update ),
            'autoptimize_stats' => $ao_stats,
        );
    }
}

if ( ! function_exists( 'iz_clear_all_caches' ) ) {
    /**
     * Czyści pamięć podręczną Autoptimize, WP Fastest Cache oraz cache obiektów WordPressa.
     */
    function iz_clear_all_caches() {
        $ao_cleared = false;
        $ao_before  = ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'stats' ) )
            ? autoptimizeCache::stats()
            : null;
        if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
            $ao_cleared = (bool) autoptimizeCache::clearall( true );
        }
        $ao_after = ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'stats' ) )
            ? autoptimizeCache::stats()
            : null;

        $wpfc_cleared = false;
        if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
            $GLOBALS['wp_fastest_cache']->deleteCache( true );
            $wpfc_cleared = true;
        }

        if ( function_exists( 'wp_cache_flush' ) ) {
            wp_cache_flush();
        }

        return array(
            'ok'                 => true,
            'autoptimize_before' => $ao_before,
            'autoptimize_cleared'=> $ao_cleared,
            'autoptimize_after'  => $ao_after,
            'wpfc_cleared'       => $wpfc_cleared,
        );
    }
}
