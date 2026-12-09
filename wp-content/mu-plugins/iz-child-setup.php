<?php
/**
 * Temporary authenticated helper for auditing all 15 products, backing up DB + Suave theme,
 * cloning Suave theme_mods/widgets/menus/options, and activating suave-child.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'init', function() {
    if ( ! isset( $_GET['iz_child_setup'] ) || empty( $_GET['action'] ) ) {
        return;
    }

    if ( ! defined( 'DONOTCACHEPAGE' ) ) {
        define( 'DONOTCACHEPAGE', true );
    }

    header( 'Content-Type: application/json; charset=utf-8' );
    header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
    header( 'X-Robots-Tag: noindex, nofollow' );

    $raw_token = '';
    if ( ! empty( $_SERVER['HTTP_X_IZ_SEO_TOKEN'] ) ) {
        $raw_token = trim( (string) wp_unslash( $_SERVER['HTTP_X_IZ_SEO_TOKEN'] ) );
    } elseif ( function_exists( 'iz_auto_seo_read_token' ) ) {
        $raw_token = iz_auto_seo_read_token();
    }

    $verified = false;
    if ( function_exists( 'iz_auto_seo_verify_token' ) ) {
        $verified = iz_auto_seo_verify_token( $raw_token );
    } else {
        $stored = get_option( 'iz_seo_api_token_hash', '' );
        if ( $raw_token !== '' && is_string( $stored ) && $stored !== '' ) {
            $verified = hash_equals( strtolower( $stored ), hash( 'sha256', $raw_token ) );
        }
    }

    if ( ! $verified ) {
        status_header( 403 );
        echo wp_json_encode( array( 'ok' => false, 'error' => 'Unauthorized' ) );
        exit;
    }

    $action = sanitize_key( (string) $_GET['action'] );

    if ( $action === 'audit_all' ) {
        $cg_opts    = get_option( 'cg_options', array() );
        $theme_mods = get_option( 'theme_mods_suave', array() );
        $sidebars   = get_option( 'sidebars_widgets', array() );

        $menus_out = array();
        $locs      = get_nav_menu_locations();
        foreach ( $locs as $loc_key => $menu_id ) {
            $items = wp_get_nav_menu_items( (int) $menu_id );
            $list  = array();
            if ( is_array( $items ) ) {
                foreach ( $items as $it ) {
                    $list[] = array(
                        'ID'     => (int) $it->ID,
                        'parent' => (int) $it->menu_item_parent,
                        'title'  => $it->title,
                        'url'    => $it->url,
                    );
                }
            }
            $menus_out[ $loc_key ] = array(
                'menu_id' => (int) $menu_id,
                'items'   => $list,
            );
        }

        $q = get_posts( array(
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'menu_order',
            'order'          => 'ASC',
        ) );

        $products_out = array();
        foreach ( $q as $p ) {
            $prod = function_exists( 'wc_get_product' ) ? wc_get_product( $p->ID ) : null;
            if ( ! $prod ) {
                continue;
            }
            $attrs_info = array();
            if ( $prod->is_type( 'variable' ) ) {
                foreach ( $prod->get_variation_attributes() as $tax => $vals ) {
                    $attrs_info[ $tax ] = array(
                        'label'   => wc_attribute_label( $tax ),
                        'options' => array_values( (array) $vals ),
                    );
                }
            }

            $vars_sample = array();
            $vars_count  = 0;
            if ( $prod->is_type( 'variable' ) ) {
                $v_ids       = $prod->get_children();
                $vars_count  = count( $v_ids );
                foreach ( array_slice( $v_ids, 0, 5 ) as $vid ) {
                    $vp = wc_get_product( $vid );
                    if ( $vp ) {
                        $vars_sample[] = array(
                            'id'         => $vid,
                            'price'      => $vp->get_price(),
                            'attributes' => $vp->get_attributes(),
                        );
                    }
                }
            }

            $epo_ids = array();
            $tm_meta = get_post_meta( $p->ID, 'tm_meta_cpf', true );
            if ( is_array( $tm_meta ) && ! empty( $tm_meta['global_forms'] ) ) {
                $epo_ids = (array) $tm_meta['global_forms'];
            }

            $tabs_urls = array();
            if ( preg_match_all( '/href=["\']([^"\']+\.(?:pdf|cdr|zip|ai|eps))["\']/iu', (string) $p->post_content, $mm ) ) {
                $tabs_urls = $mm[1];
            }

            $products_out[] = array(
                'ID'           => (int) $p->ID,
                'slug'         => $p->post_name,
                'title'        => $p->post_title,
                'permalink'    => get_permalink( $p->ID ),
                'type'         => $prod->get_type(),
                'price'        => $prod->get_price(),
                'min_price'    => $prod->is_type( 'variable' ) ? $prod->get_variation_price( 'min', true ) : $prod->get_price(),
                'max_price'    => $prod->is_type( 'variable' ) ? $prod->get_variation_price( 'max', true ) : $prod->get_price(),
                'menu_order'   => (int) $p->menu_order,
                'thumb_url'    => wp_get_attachment_url( get_post_thumbnail_id( $p->ID ) ),
                'attrs'        => $attrs_info,
                'vars_count'   => $vars_count,
                'vars_sample'  => $vars_sample,
                'epo_forms'    => $epo_ids,
                'content_files'=> $tabs_urls,
            );
        }

        status_header( 200 );
        echo wp_json_encode( array(
            'ok'              => true,
            'stylesheet'      => get_stylesheet(),
            'template'        => get_template(),
            'site_logo'       => isset( $cg_opts['site_logo'] ) ? $cg_opts['site_logo'] : null,
            'cg_topbar_msg'   => isset( $cg_opts['cg_topbar_message'] ) ? $cg_opts['cg_topbar_message'] : '',
            'cg_footer_msg'   => isset( $cg_opts['cg_footer_message'] ) ? $cg_opts['cg_footer_message'] : '',
            'cg_product_cols' => isset( $cg_opts['product_grid_count'] ) ? $cg_opts['product_grid_count'] : '',
            'cg_product_sb'   => isset( $cg_opts['wc_product_sidebar'] ) ? $cg_opts['wc_product_sidebar'] : '',
            'theme_mods_keys' => is_array( $theme_mods ) ? array_keys( $theme_mods ) : array(),
            'custom_css_id'   => isset( $theme_mods['custom_css_post_id'] ) ? (int) $theme_mods['custom_css_post_id'] : 0,
            'menus'           => $menus_out,
            'sidebars_keys'   => is_array( $sidebars ) ? array_keys( $sidebars ) : array(),
            'products_count'  => count( $products_out ),
            'products'        => $products_out,
        ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'backup_and_clone_activate' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ) );
            exit;
        }

        $target_theme = isset( $_GET['theme'] ) ? sanitize_key( (string) $_GET['theme'] ) : 'suave-child';
        $theme_obj    = wp_get_theme( $target_theme );
        if ( ! $theme_obj->exists() ) {
            status_header( 400 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Theme not found: ' . $target_theme ) );
            exit;
        }

        $backup_db = function_exists( 'iz_db_cleaner_backup_database' )
            ? iz_db_cleaner_backup_database()
            : array( 'ok' => false, 'error' => 'iz_db_cleaner_backup_database unavailable' );
        if ( empty( $backup_db['ok'] ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'stage' => 'db_backup', 'backup_db' => $backup_db ) );
            exit;
        }

        // Backup suave theme directory to zip
        $backup_dir = function_exists( 'iz_db_cleaner_get_backup_dir' )
            ? iz_db_cleaner_get_backup_dir()
            : ( WP_CONTENT_DIR . '/uploads/iz-db-backups' );
        if ( ! is_dir( $backup_dir ) ) {
            wp_mkdir_p( $backup_dir );
        }
        $suave_dir = WP_CONTENT_DIR . '/themes/suave';
        $zip_name  = 'theme-suave-backup-' . gmdate( 'Ymd-His' ) . '.zip';
        $zip_path  = trailingslashit( $backup_dir ) . $zip_name;
        $zip_info  = array( 'ok' => false, 'file' => $zip_name, 'files' => 0 );
        if ( class_exists( 'ZipArchive' ) && is_dir( $suave_dir ) ) {
            $zip = new ZipArchive();
            if ( $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) === true ) {
                $real = realpath( $suave_dir );
                $plen = strlen( $real ) + 1;
                $it   = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator( $real, RecursiveDirectoryIterator::SKIP_DOTS ),
                    RecursiveIteratorIterator::SELF_FIRST
                );
                $cnt = 0;
                foreach ( $it as $item ) {
                    $full = $item->getRealPath();
                    $rel  = 'suave/' . str_replace( '\\', '/', substr( $full, $plen ) );
                    if ( $item->isDir() ) {
                        $zip->addEmptyDir( $rel );
                    } else {
                        $zip->addFile( $full, $rel );
                        $cnt++;
                    }
                }
                $zip->close();
                if ( file_exists( $zip_path ) ) {
                    $zip_info['ok']    = true;
                    $zip_info['files'] = $cnt;
                    $zip_info['bytes'] = (int) filesize( $zip_path );
                }
            }
        }

        // Clone theme_mods_suave -> theme_mods_{target_theme}, nav_menu_locations, custom_css_post, sidebars_widgets
        $suave_mods = get_option( 'theme_mods_suave', array() );
        if ( ! is_array( $suave_mods ) ) {
            $suave_mods = array();
        }
        $existing_child_mods = get_option( 'theme_mods_' . $target_theme, array() );
        $merged_mods         = is_array( $existing_child_mods ) ? array_merge( $suave_mods, $existing_child_mods ) : $suave_mods;
        if ( isset( $suave_mods['nav_menu_locations'] ) ) {
            $merged_mods['nav_menu_locations'] = $suave_mods['nav_menu_locations'];
        }
        if ( isset( $suave_mods['custom_css_post_id'] ) && (int) $suave_mods['custom_css_post_id'] > 0 ) {
            $merged_mods['custom_css_post_id'] = (int) $suave_mods['custom_css_post_id'];
        }
        update_option( 'theme_mods_' . $target_theme, $merged_mods );

        // Snapshot sidebars_widgets before switch_theme in case WP auto-maps
        $orig_sidebars = get_option( 'sidebars_widgets', array() );
        switch_theme( $target_theme );
        if ( is_array( $orig_sidebars ) && ! empty( $orig_sidebars ) ) {
            update_option( 'sidebars_widgets', $orig_sidebars );
        }
        // Re-affirm nav_menu_locations after switch_theme
        $after_mods = get_option( 'theme_mods_' . $target_theme, array() );
        if ( is_array( $after_mods ) && isset( $suave_mods['nav_menu_locations'] ) ) {
            $after_mods['nav_menu_locations'] = $suave_mods['nav_menu_locations'];
            update_option( 'theme_mods_' . $target_theme, $after_mods );
        }

        if ( function_exists( 'flush_rewrite_rules' ) ) {
            flush_rewrite_rules( false );
        }
        if ( function_exists( 'iz_clear_all_caches' ) ) {
            iz_clear_all_caches();
        }

        status_header( 200 );
        echo wp_json_encode( array(
            'ok'                 => true,
            'backup_db'          => $backup_db,
            'backup_theme_suave' => $zip_info,
            'stylesheet_after'   => get_stylesheet(),
            'template_after'     => get_template(),
            'nav_menu_locations' => get_nav_menu_locations(),
        ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'switch_back_suave' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ) );
            exit;
        }
        switch_theme( 'suave' );
        if ( function_exists( 'iz_clear_all_caches' ) ) {
            iz_clear_all_caches();
        }
        status_header( 200 );
        echo wp_json_encode( array(
            'ok'               => true,
            'stylesheet_after' => get_stylesheet(),
            'template_after'   => get_template(),
        ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        exit;
    }

    status_header( 400 );
    echo wp_json_encode( array( 'ok' => false, 'error' => 'Unknown action' ) );
    exit;
}, 20 );
