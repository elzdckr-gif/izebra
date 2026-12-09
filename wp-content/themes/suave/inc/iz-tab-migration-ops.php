<?php
/**
 * Operacje migracji WooCommerce Tab Manager: pełny backup bazy + plików wtyczki,
 * pełny audyt zakładek z bazy oraz bezpieczna dezaktywacja/usunięcie i aktualizacja darmowych wtyczek WP.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'iz_tab_migration_backup_and_audit' ) ) {
    function iz_tab_migration_backup_and_audit() {
        global $wpdb;

        $db_backup = function_exists( 'iz_db_cleaner_backup_database' )
            ? iz_db_cleaner_backup_database()
            : array( 'ok' => false, 'error' => 'iz_db_cleaner_backup_database not loaded' );

        // Backup katalogu woocommerce-tab-manager po stronie serwera
        $plugin_dir    = WP_PLUGIN_DIR . '/woocommerce-tab-manager';
        $plugin_backup = array( 'ok' => false, 'plugin_dir_exists' => is_dir( $plugin_dir ) );
        if ( is_dir( $plugin_dir ) && function_exists( 'iz_db_cleaner_get_backup_dir' ) ) {
            $bdir = iz_db_cleaner_get_backup_dir();
            $ts   = gmdate( 'Ymd-His' );
            $zip_path = $bdir . '/woocommerce-tab-manager-1.2.0-' . $ts . '.zip';
            if ( class_exists( 'ZipArchive' ) ) {
                $zip = new ZipArchive();
                if ( true === $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
                    $files = new RecursiveIteratorIterator(
                        new RecursiveDirectoryIterator( $plugin_dir, RecursiveDirectoryIterator::SKIP_DOTS ),
                        RecursiveIteratorIterator::LEAVES_ONLY
                    );
                    $file_count = 0;
                    foreach ( $files as $file ) {
                        if ( ! $file->isDir() ) {
                            $fp  = $file->getRealPath();
                            $rel = 'woocommerce-tab-manager/' . ltrim( str_replace( array( $plugin_dir, '\\' ), array( '', '/' ), $fp ), '/' );
                            $zip->addFile( $fp, $rel );
                            $file_count++;
                        }
                    }
                    $zip->close();
                    if ( file_exists( $zip_path ) ) {
                        @chmod( $zip_path, 0600 );
                        $plugin_backup = array(
                            'ok'                => true,
                            'plugin_dir_exists' => true,
                            'filename'          => basename( $zip_path ),
                            'size_bytes'        => (int) filesize( $zip_path ),
                            'files_count'       => $file_count,
                        );
                    }
                }
            }
        }

        // Odczyt opcji globalnego układu zakładek oraz opcji wtyczki
        $default_layout = get_option( 'wc_tab_manager_default_layout', null );
        $tm_options     = $wpdb->get_results(
            "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE '%tab_manager%' OR option_name LIKE '%wc_product_tab%'",
            ARRAY_A
        );

        // Odczyt wszystkich wpisów typu wc_product_tab (niezależnie od statusu)
        $tab_posts = $wpdb->get_results(
            "SELECT ID, post_title, post_name, post_content, post_status, post_parent, menu_order, post_date, post_modified
             FROM {$wpdb->posts}
             WHERE post_type = 'wc_product_tab'
             ORDER BY menu_order ASC, ID ASC",
            ARRAY_A
        );

        $tabs_out = array();
        foreach ( (array) $tab_posts as $tp ) {
            $tid   = (int) $tp['ID'];
            $metas = get_post_meta( $tid );
            $parent_id = (int) $tp['post_parent'];
            $tabs_out[] = array(
                'ID'            => $tid,
                'post_title'    => $tp['post_title'],
                'post_name'     => $tp['post_name'],
                'post_status'   => $tp['post_status'],
                'post_parent'   => $parent_id,
                'parent_title'  => $parent_id > 0 ? get_the_title( $parent_id ) : '',
                'parent_slug'   => $parent_id > 0 ? get_post_field( 'post_name', $parent_id ) : '',
                'menu_order'    => (int) $tp['menu_order'],
                'post_content'  => $tp['post_content'],
                'meta'          => $metas,
            );
        }

        // Odczyt indywidualnych nadpisań w postmeta produktów (_product_tabs i _override_tab_layout)
        $override_rows = $wpdb->get_results(
            "SELECT pm.post_id, p.post_title, p.post_name, p.post_type, p.post_status, pm.meta_key, pm.meta_value
             FROM {$wpdb->postmeta} pm
             LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key IN ('_product_tabs', '_override_tab_layout', 'frs_woo_product_tabs')
             ORDER BY pm.post_id ASC, pm.meta_key ASC",
            ARRAY_A
        );

        $overrides_by_post = array();
        foreach ( (array) $override_rows as $r ) {
            $pid = (int) $r['post_id'];
            if ( ! isset( $overrides_by_post[ $pid ] ) ) {
                $overrides_by_post[ $pid ] = array(
                    'post_id'     => $pid,
                    'post_title'  => $r['post_title'],
                    'post_name'   => $r['post_name'],
                    'post_type'   => $r['post_type'],
                    'post_status' => $r['post_status'],
                    'override_tab_layout' => '',
                    'product_tabs'        => null,
                    'legacy_frs_tabs'     => null,
                );
            }
            if ( $r['meta_key'] === '_override_tab_layout' ) {
                $overrides_by_post[ $pid ]['override_tab_layout'] = (string) $r['meta_value'];
            } elseif ( $r['meta_key'] === '_product_tabs' ) {
                $overrides_by_post[ $pid ]['product_tabs'] = maybe_unserialize( $r['meta_value'] );
            } elseif ( $r['meta_key'] === 'frs_woo_product_tabs' ) {
                $overrides_by_post[ $pid ]['legacy_frs_tabs'] = maybe_unserialize( $r['meta_value'] );
            }
        }

        // Sprawdź też aktywne produkty WooCommerce (ile i jakie są opublikowane)
        $products = $wpdb->get_results(
            "SELECT ID, post_title, post_name, post_status FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' ORDER BY ID ASC",
            ARRAY_A
        );

        // Sprawdź opcje motywu suave returns_tab
        $cg_opts = get_option( 'cg_options', array() );

        return array(
            'ok'                    => true,
            'db_backup'             => $db_backup,
            'plugin_backup'         => $plugin_backup,
            'default_layout'        => $default_layout,
            'tm_options'            => $tm_options,
            'wc_product_tab_count'  => count( $tabs_out ),
            'wc_product_tabs'       => $tabs_out,
            'product_overrides'     => array_values( $overrides_by_post ),
            'published_products'    => $products,
            'suave_returns_tab'     => array(
                'returns_tab_title'   => isset( $cg_opts['returns_tab_title'] ) ? $cg_opts['returns_tab_title'] : '',
                'returns_tab_content' => isset( $cg_opts['returns_tab_content'] ) ? $cg_opts['returns_tab_content'] : '',
            ),
        );
    }
}

if ( ! function_exists( 'iz_tab_migration_remove_old_plugin' ) ) {
    /**
     * Dezaktywuje i całkowicie usuwa wtyczkę woocommerce-tab-manager z serwera.
     */
    function iz_tab_migration_remove_old_plugin() {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';

        $plugin_file = 'woocommerce-tab-manager/woocommerce-tab-manager.php';
        $was_active  = is_plugin_active( $plugin_file );

        if ( $was_active ) {
            deactivate_plugins( array( $plugin_file ), true );
        }

        WP_Filesystem();
        $del_res = delete_plugins( array( $plugin_file ) );

        $plugin_dir = WP_PLUGIN_DIR . '/woocommerce-tab-manager';
        $fallback_removed = false;
        if ( is_dir( $plugin_dir ) ) {
            global $wp_filesystem;
            if ( $wp_filesystem && method_exists( $wp_filesystem, 'delete' ) ) {
                $fallback_removed = (bool) $wp_filesystem->delete( $plugin_dir, true );
            }
        }

        if ( function_exists( 'iz_clear_all_caches' ) ) {
            iz_clear_all_caches();
        }

        return array(
            'ok'                => ! is_dir( $plugin_dir ) && ! is_plugin_active( $plugin_file ),
            'was_active'        => $was_active,
            'still_active'      => is_plugin_active( $plugin_file ),
            'delete_plugins_res'=> is_wp_error( $del_res ) ? $del_res->get_error_message() : $del_res,
            'fallback_removed'  => $fallback_removed,
            'dir_exists_after'  => is_dir( $plugin_dir ),
        );
    }
}

if ( ! function_exists( 'iz_tab_migration_update_free_plugins' ) ) {
    /**
     * Aktualizuje wyłącznie darmowe wtyczki z oficjalnego repozytorium WordPress (z pominięciem komercyjnych bez package URL).
     */
    function iz_tab_migration_update_free_plugins() {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        require_once ABSPATH . 'wp-admin/includes/update.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/misc.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

        delete_site_transient( 'update_plugins' );
        wp_update_plugins();

        $all_plugins = get_plugins();
        $updates     = get_site_transient( 'update_plugins' );
        $response    = ( is_object( $updates ) && ! empty( $updates->response ) && is_array( $updates->response ) )
            ? $updates->response
            : array();

        $to_update = array();
        $skipped   = array();

        foreach ( $response as $plugin_file => $u ) {
            $pkg = ( is_object( $u ) && ! empty( $u->package ) ) ? (string) $u->package : '';
            $name = isset( $all_plugins[ $plugin_file ]['Name'] ) ? (string) $all_plugins[ $plugin_file ]['Name'] : $plugin_file;
            if ( $pkg !== '' && strpos( $pkg, 'downloads.wordpress.org/' ) !== false ) {
                $to_update[] = $plugin_file;
            } else {
                $skipped[] = array(
                    'plugin_file' => $plugin_file,
                    'name'        => $name,
                    'reason'      => $pkg === '' ? 'Brak package URL (wtyczka komercyjna / bez subskrypcji)' : 'Zewnętrzny package URL',
                );
            }
        }

        $results = array();
        if ( ! empty( $to_update ) ) {
            WP_Filesystem();
            $skin     = new Automatic_Upgrader_Skin();
            $upgrader = new Plugin_Upgrader( $skin );
            $bulk_res = $upgrader->bulk_upgrade( $to_update );

            // Po aktualizacji odśwież informacje o wersjach i reaktywuj jeśli była aktywna
            wp_clean_plugins_cache( true );
            $after_plugins = get_plugins();

            foreach ( $to_update as $pf ) {
                $was_active = is_plugin_active( $pf );
                $res_item   = ( is_array( $bulk_res ) && isset( $bulk_res[ $pf ] ) ) ? $bulk_res[ $pf ] : null;
                $success    = ( $res_item !== false && ! is_wp_error( $res_item ) && null !== $res_item );
                if ( ! $was_active && ! is_plugin_active( $pf ) ) {
                    // nie aktywuj nieaktywnych wcześniej
                }
                $results[] = array(
                    'plugin_file' => $pf,
                    'name'        => isset( $after_plugins[ $pf ]['Name'] ) ? (string) $after_plugins[ $pf ]['Name'] : $pf,
                    'old_version' => isset( $all_plugins[ $pf ]['Version'] ) ? (string) $all_plugins[ $pf ]['Version'] : '',
                    'new_version' => isset( $after_plugins[ $pf ]['Version'] ) ? (string) $after_plugins[ $pf ]['Version'] : '',
                    'active'      => is_plugin_active( $pf ),
                    'updated'     => $success,
                    'error'       => is_wp_error( $res_item ) ? $res_item->get_error_message() : '',
                );
            }
        }

        delete_site_transient( 'update_plugins' );
        wp_update_plugins();
        $post_audit = function_exists( 'iz_plugins_audit' ) ? iz_plugins_audit() : null;

        if ( function_exists( 'iz_clear_all_caches' ) ) {
            iz_clear_all_caches();
        }

        return array(
            'ok'         => true,
            'updated'    => $results,
            'skipped'    => $skipped,
            'post_audit' => $post_audit,
        );
    }
}
