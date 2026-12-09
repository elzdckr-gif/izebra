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

if ( ! function_exists( 'iz_complianz_audit' ) ) {
    /**
     * Odczytuje stan wtyczki Complianz oraz wykluczeń JS Autoptimize z bazy danych.
     */
    function iz_complianz_audit() {
        global $wpdb;

        $table = $wpdb->prefix . 'cmplz_cookiebanners';
        $banners = array();
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
            $banners = $wpdb->get_results( "SELECT * FROM `{$table}`", ARRAY_A );
        }

        $cmplz_opts = get_option( 'cmplz_options', array() );
        $wizard_done = get_option( 'cmplz_wizard_completed_once', false );
        $ao_js_excl  = get_option( 'autoptimize_js_exclude', '' );
        $ao_js_agg   = get_option( 'autoptimize_js_aggregate', '' );
        $ao_js_defer = get_option( 'autoptimize_js_defer_not_aggregate', '' );
        $ao_css_excl = get_option( 'autoptimize_css_exclude', '' );

        $banner_css_path = cmplz_upload_dir() . 'css/banner-1-optin.css';

        return array(
            'ok'                         => true,
            'wizard_completed_once'      => $wizard_done,
            'cmplz_options_subset'       => array(
                'enable_cookie_banner'   => isset( $cmplz_opts['enable_cookie_banner'] ) ? $cmplz_opts['enable_cookie_banner'] : null,
                'regions'                => isset( $cmplz_opts['regions'] ) ? $cmplz_opts['regions'] : null,
                'eu_consent_regions'     => isset( $cmplz_opts['eu_consent_regions'] ) ? $cmplz_opts['eu_consent_regions'] : null,
                'compile_statistics'     => isset( $cmplz_opts['compile_statistics'] ) ? $cmplz_opts['compile_statistics'] : null,
                'site_needs_warning'     => ( class_exists( 'COMPLIANZ' ) && isset( COMPLIANZ::$banner_loader ) ) ? COMPLIANZ::$banner_loader->site_needs_cookie_warning() : null,
            ),
            'cmplz_options_raw'          => $cmplz_opts,
            'banners'                    => $banners,
            'banner_1_css_exists'        => file_exists( $banner_css_path ),
            'banner_1_css_mtime'         => file_exists( $banner_css_path ) ? gmdate( 'c', filemtime( $banner_css_path ) ) : null,
            'autoptimize_js_exclude'     => $ao_js_excl,
            'autoptimize_js_aggregate'   => $ao_js_agg,
            'autoptimize_js_defer'       => $ao_js_defer,
            'autoptimize_css_exclude'    => $ao_css_excl,
        );
    }
}

if ( ! function_exists( 'iz_complianz_configure_bottom_bar' ) ) {
    /**
     * Wykonuje pełny backup bazy, włącza i konfiguruje kompaktowy dolny pasek Complianz
     * oraz zabezpiecza wykluczenia JS w Autoptimize.
     */
    function iz_complianz_configure_bottom_bar() {
        $backup = function_exists( 'iz_db_cleaner_backup_database' )
            ? iz_db_cleaner_backup_database()
            : array( 'ok' => false, 'error' => 'iz_db_cleaner_backup_database not loaded' );

        if ( empty( $backup['ok'] ) ) {
            return array(
                'ok'     => false,
                'error'  => 'Przerwano: nie udało się utworzyć kopii zapasowej bazy.',
                'backup' => $backup,
            );
        }

        // Upewnij się, że użytkownik ma uprawnienia do zapisu banera Complianz
        $admin_users = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
        if ( ! empty( $admin_users[0] ) ) {
            wp_set_current_user( (int) $admin_users[0] );
        }

        // Upewnij się, że kreator oraz globalne włączenie banera są aktywne
        if ( ! get_option( 'cmplz_wizard_completed_once' ) ) {
            update_option( 'cmplz_wizard_completed_once', 1, false );
        }
        $cmplz_opts = get_option( 'cmplz_options', array() );
        if ( is_array( $cmplz_opts ) ) {
            $cmplz_opts['enable_cookie_banner'] = 'yes';
            update_option( 'cmplz_options', $cmplz_opts );
        }

        // Wyklucz skrypty i style Complianz z agregacji/optymalizacji JS/CSS w Autoptimize (zapobiega konfliktom)
        $ao_excl = (string) get_option( 'autoptimize_js_exclude', 'wp-includes/js/dist/, wp-includes/js/tinymce/, js/jquery/jquery.min.js' );
        $needles = array( 'complianz', 'complianz-gdpr', 'cmplz', 'cmplz-cookiebanner' );
        foreach ( $needles as $needle ) {
            if ( stripos( $ao_excl, $needle ) === false ) {
                $ao_excl = rtrim( $ao_excl, ", \t\n\r\0\x0B" ) . ', ' . $needle;
            }
        }
        update_option( 'autoptimize_js_exclude', ltrim( $ao_excl, ', ' ) );

        $ao_css_excl = (string) get_option( 'autoptimize_css_exclude', 'admin-bar.min.css, dashicons.min.css' );
        $css_needles = array( 'complianz', 'complianz-gdpr', 'cmplz-banner', 'banner-1-optin' );
        foreach ( $css_needles as $needle ) {
            if ( stripos( $ao_css_excl, $needle ) === false ) {
                $ao_css_excl = rtrim( $ao_css_excl, ", \t\n\r\0\x0B" ) . ', ' . $needle;
            }
        }
        update_option( 'autoptimize_css_exclude', ltrim( $ao_css_excl, ', ' ) );

        $banner_res = array( 'ok' => false );
        if ( class_exists( 'CMPLZ_COOKIEBANNER' ) ) {
            $banner_id = function_exists( 'cmplz_get_default_banner_id' ) ? (int) cmplz_get_default_banner_id() : 1;
            if ( $banner_id <= 0 ) {
                $banner_id = 1;
            }
            $banner = new CMPLZ_COOKIEBANNER( $banner_id );
            $banner->disable_cookiebanner      = 0;
            $banner->hide_preview              = 0;
            $banner->position                  = 'bottom';
            $banner->animation                 = 'none';
            $banner->manage_consent_options    = 'show-everywhere';
            $banner->dismiss_on_scroll         = 0;
            $banner->dismiss_on_timeout        = 0;
            $banner->disable_width_correction  = 1;
            $banner->use_categories            = 'view-preferences';
            $banner->use_logo                  = 'hide';
            $banner->close_button              = 0;
            $banner->soft_cookiewall           = 0;
            $banner->legal_documents           = 1;
            $banner->revoke                    = 'Pliki cookie';
            $banner->accept                    = 'Akceptuj';
            $banner->dismiss              = array( 'text' => 'Odrzuć', 'show' => 1 );
            $banner->view_preferences     = 'Ustawienia';
            $banner->save_preferences     = 'Zapisz ustawienia';
            $banner->font_size            = 13;
            $banner->use_box_shadow       = 1;
            $banner->colorpalette_background = array(
                'color'  => '#111827',
                'border' => '#1f2937',
            );
            $banner->colorpalette_text = array(
                'color'     => '#f8fafc',
                'hyperlink' => '#f9a8d4',
            );
            $banner->colorpalette_toggles = array(
                'background' => '#e6007e',
                'bullet'     => '#ffffff',
                'inactive'   => '#4b5563',
            );
            $banner->colorpalette_button_accept = array(
                'background' => '#e6007e',
                'border'     => '#e6007e',
                'text'       => '#ffffff',
            );
            $banner->colorpalette_button_deny = array(
                'background' => '#1f2937',
                'border'     => '#4b5563',
                'text'       => '#f8fafc',
            );
            $banner->colorpalette_button_settings = array(
                'background' => '#1f2937',
                'border'     => '#4b5563',
                'text'       => '#e5e7eb',
            );
            $banner->colorpalette_border_radius = array(
                'top'    => '0',
                'right'  => '0',
                'bottom' => '0',
                'left'   => '0',
                'type'   => 'px',
            );
            $banner->buttons_border_radius = array(
                'top'    => '6',
                'right'  => '6',
                'bottom' => '6',
                'left'   => '6',
                'type'   => 'px',
            );
            $banner->save();

            $banner_res = array(
                'ok'                     => true,
                'banner_id'              => (int) $banner->ID,
                'banner_version'         => (int) $banner->banner_version,
                'position'               => $banner->position,
                'manage_consent_options' => $banner->manage_consent_options,
            );
        }

        if ( function_exists( 'iz_clear_all_caches' ) ) {
            iz_clear_all_caches();
        }

        return array(
            'ok'                      => true,
            'backup'                  => $backup,
            'banner'                  => $banner_res,
            'autoptimize_js_exclude'  => get_option( 'autoptimize_js_exclude' ),
            'autoptimize_css_exclude' => get_option( 'autoptimize_css_exclude' ),
        );
    }
}

if ( ! function_exists( 'iz_wc_safe_backup_and_update' ) ) {
    /**
     * Create full DB + WooCommerce plugin backups, check/apply WooCommerce plugin and DB updates,
     * inspect recent PHP error logs, and clear caches.
     *
     * @return array
     */
    function iz_wc_safe_backup_and_update() {
        @set_time_limit( 300 );

        $backup_db = function_exists( 'iz_db_cleaner_backup_database' )
            ? iz_db_cleaner_backup_database()
            : new WP_Error( 'no_backup_fn', 'Brak funkcji backupu bazy' );

        if ( is_wp_error( $backup_db ) || empty( $backup_db['ok'] ) ) {
            return array(
                'ok'    => false,
                'stage' => 'db_backup',
                'error' => is_wp_error( $backup_db ) ? $backup_db->get_error_message() : 'Backup bazy nie powiodl sie',
            );
        }

        $wc_dir = WP_PLUGIN_DIR . '/woocommerce';
        if ( ! is_dir( $wc_dir ) ) {
            return array(
                'ok'    => false,
                'stage' => 'wc_dir_check',
                'error' => 'Katalog wtyczki WooCommerce nie istnieje',
            );
        }

        $backup_dir = function_exists( 'iz_db_cleaner_get_backup_dir' )
            ? iz_db_cleaner_get_backup_dir()
            : ( WP_CONTENT_DIR . '/uploads/iz-backups' );

        if ( ! is_dir( $backup_dir ) ) {
            wp_mkdir_p( $backup_dir );
        }

        $zip_name = 'woocommerce-plugin-' . gmdate( 'Ymd-His' ) . '.zip';
        $zip_path = trailingslashit( $backup_dir ) . $zip_name;
        $zip_info = array(
            'ok'    => false,
            'file'  => $zip_name,
            'path'  => $zip_path,
            'files' => 0,
            'bytes' => 0,
        );

        if ( class_exists( 'ZipArchive' ) ) {
            $zip = new ZipArchive();
            if ( $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) === true ) {
                $real_wc  = realpath( $wc_dir );
                $prefix_l = strlen( $real_wc ) + 1;
                $it       = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator( $real_wc, RecursiveDirectoryIterator::SKIP_DOTS ),
                    RecursiveIteratorIterator::SELF_FIRST
                );
                $count = 0;
                foreach ( $it as $item ) {
                    $full = $item->getRealPath();
                    $rel  = 'woocommerce/' . str_replace( '\\', '/', substr( $full, $prefix_l ) );
                    if ( $item->isDir() ) {
                        $zip->addEmptyDir( $rel );
                    } else {
                        $zip->addFile( $full, $rel );
                        $count++;
                    }
                }
                $zip->close();
                if ( file_exists( $zip_path ) ) {
                    $zip_info['ok']    = true;
                    $zip_info['files'] = $count;
                    $zip_info['bytes'] = (int) filesize( $zip_path );
                }
            }
        }

        if ( empty( $zip_info['ok'] ) ) {
            return array(
                'ok'        => false,
                'stage'     => 'wc_plugin_backup',
                'backup_db' => $backup_db,
                'error'     => 'Nie udalo sie utworzyc archiwum ZIP wtyczki WooCommerce',
            );
        }

        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        require_once ABSPATH . 'wp-admin/includes/update.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/misc.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

        $plugin_file = 'woocommerce/woocommerce.php';
        $plugin_path = WP_PLUGIN_DIR . '/' . $plugin_file;
        $header_before = get_plugin_data( $plugin_path, false, false );
        $wc_ver_before = ! empty( $header_before['Version'] ) ? (string) $header_before['Version'] : ( defined( 'WC_VERSION' ) ? WC_VERSION : '' );
        $wc_db_before  = (string) get_option( 'woocommerce_db_version', '' );

        delete_site_transient( 'update_plugins' );
        wp_update_plugins();
        $updates = get_site_transient( 'update_plugins' );

        $available_version = '';
        if ( is_object( $updates ) && ! empty( $updates->response[ $plugin_file ]->new_version ) ) {
            $available_version = (string) $updates->response[ $plugin_file ]->new_version;
        }

        $upgrade_status = 'up_to_date';
        $upgrade_detail = null;

        if ( $available_version !== '' && version_compare( $wc_ver_before, $available_version, '<' ) ) {
            WP_Filesystem();
            $skin     = new Automatic_Upgrader_Skin();
            $upgrader = new Plugin_Upgrader( $skin );
            $was_active = is_plugin_active( $plugin_file );
            $res      = $upgrader->upgrade( $plugin_file );

            if ( is_wp_error( $res ) ) {
                return array(
                    'ok'             => false,
                    'stage'          => 'wc_plugin_upgrade',
                    'backup_db'      => $backup_db,
                    'backup_plugin'  => $zip_info,
                    'version_before' => $wc_ver_before,
                    'target_version' => $available_version,
                    'error'          => $res->get_error_message(),
                );
            }

            if ( $was_active && ! is_plugin_active( $plugin_file ) ) {
                activate_plugin( $plugin_file );
            }

            $upgrade_status = $res ? 'upgraded' : 'upgrade_returned_false';
            $upgrade_detail = $skin->get_upgrade_messages();
        }

        wp_cache_flush();
        $header_after = get_plugin_data( $plugin_path, false, false );
        $wc_ver_after = ! empty( $header_after['Version'] ) ? (string) $header_after['Version'] : $wc_ver_before;

        $db_update_needed_before = false;
        $db_update_ran           = array();
        $db_update_needed_after  = false;

        if ( defined( 'WC_ABSPATH' ) && file_exists( WC_ABSPATH . 'includes/class-wc-install.php' ) ) {
            include_once WC_ABSPATH . 'includes/class-wc-install.php';
            if ( file_exists( WC_ABSPATH . 'includes/wc-update-functions.php' ) ) {
                include_once WC_ABSPATH . 'includes/wc-update-functions.php';
            }

            if ( class_exists( 'WC_Install' ) ) {
                $db_update_needed_before = (bool) WC_Install::needs_db_update();
                if ( $db_update_needed_before ) {
                    $callbacks = WC_Install::get_db_update_callbacks();
                    foreach ( $callbacks as $version => $cb_list ) {
                        if ( version_compare( $wc_db_before, (string) $version, '<' ) ) {
                            foreach ( (array) $cb_list as $cb ) {
                                if ( is_callable( $cb ) ) {
                                    $tries = 0;
                                    while ( $tries < 20 && call_user_func( $cb ) ) {
                                        $tries++;
                                    }
                                    $db_update_ran[] = (string) $cb . ' (' . ( $tries + 1 ) . 'x)';
                                }
                            }
                        }
                    }
                    WC_Install::update_db_version();
                    $db_update_needed_after = (bool) WC_Install::needs_db_update();
                }
            }
        }

        $wc_db_after = (string) get_option( 'woocommerce_db_version', '' );

        $log_tail = array();
        $candidates = array_filter( array_unique( array(
            WP_CONTENT_DIR . '/debug.log',
            ini_get( 'error_log' ),
        ) ) );
        foreach ( $candidates as $log_file ) {
            if ( is_string( $log_file ) && $log_file !== '' && file_exists( $log_file ) && is_readable( $log_file ) ) {
                $lines = @file( $log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
                if ( is_array( $lines ) ) {
                    $log_tail[ basename( $log_file ) ] = array_slice( $lines, -20 );
                }
            }
        }

        if ( function_exists( 'iz_clear_all_caches' ) ) {
            iz_clear_all_caches();
        }

        return array(
            'ok'                        => true,
            'backup_db'                 => $backup_db,
            'backup_plugin'             => $zip_info,
            'wp_version'                => get_bloginfo( 'version' ),
            'php_version'               => PHP_VERSION,
            'wc_version_before'         => $wc_ver_before,
            'wc_version_after'          => $wc_ver_after,
            'wc_available_update'       => $available_version !== '' ? $available_version : null,
            'wc_upgrade_status'         => $upgrade_status,
            'wc_upgrade_messages'       => $upgrade_detail,
            'wc_db_version_before'      => $wc_db_before,
            'wc_db_version_after'       => $wc_db_after,
            'wc_db_update_needed_pre'   => $db_update_needed_before,
            'wc_db_update_needed_post'  => $db_update_needed_after,
            'wc_db_callbacks_ran'       => $db_update_ran,
            'log_tail'                  => $log_tail,
        );
    }
}

add_filter( 'autoptimize_filter_js_exclude', function( $exclude ) {
    $str = is_string( $exclude ) ? $exclude : '';
    foreach ( array( 'complianz', 'complianz-gdpr', 'cmplz', 'cmplz-cookiebanner' ) as $needle ) {
        if ( stripos( $str, $needle ) === false ) {
            $str = rtrim( $str, ", \t\n\r\0\x0B" ) . ', ' . $needle;
        }
    }
    return ltrim( $str, ', ' );
} );

add_filter( 'autoptimize_filter_css_exclude', function( $exclude ) {
    $str = is_string( $exclude ) ? $exclude : '';
    foreach ( array( 'complianz', 'complianz-gdpr', 'cmplz-banner', 'banner-1-optin' ) as $needle ) {
        if ( stripos( $str, $needle ) === false ) {
            $str = rtrim( $str, ", \t\n\r\0\x0B" ) . ', ' . $needle;
        }
    }
    return ltrim( $str, ', ' );
} );

add_filter( 'autoptimize_filter_js_dontmove', function( $dontmove ) {
    if ( ! is_array( $dontmove ) ) {
        $dontmove = array();
    }
    foreach ( array( 'complianz', 'cmplz-cookiebanner' ) as $needle ) {
        if ( ! in_array( $needle, $dontmove, true ) ) {
            $dontmove[] = $needle;
        }
    }
    return $dontmove;
} );

add_filter( 'style_loader_tag', function( $tag, $handle ) {
    if ( strpos( (string) $handle, 'cmplz' ) !== false && strpos( (string) $tag, 'data-noptimize' ) === false ) {
        $tag = str_replace( '<link ', '<link data-noptimize="1" ', $tag );
    }
    return $tag;
}, 10, 2 );

add_filter( 'script_loader_tag', function( $tag, $handle ) {
    if ( strpos( (string) $handle, 'cmplz' ) !== false && strpos( (string) $tag, 'data-noptimize' ) === false ) {
        $tag = str_replace( '<script ', '<script data-noptimize="1" ', $tag );
    }
    return $tag;
}, 10, 2 );
