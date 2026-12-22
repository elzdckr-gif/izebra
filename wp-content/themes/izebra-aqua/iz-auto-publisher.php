<?php
/**
 * Stały, zabezpieczony moduł automatycznej publikacji SEO i audytu Rank Math dla iZebra.pl.
 * Autoryzacja wyłącznie nagłówkiem HTTP X-IZ-SEO-TOKEN (weryfikacja przez SHA-256).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'IZ_SEO_BOOTSTRAP_TOKEN_HASH' ) ) {
    define( 'IZ_SEO_BOOTSTRAP_TOKEN_HASH', '9122939ad9cda7579fed43910df9dafa31a8e56f5cbb0a18ad06efb77fefb5ea' );
}

/**
 * Odczytuje nagłówek X-IZ-SEO-TOKEN niezależnie od konfiguracji SAPI (Apache/FastCGI/Nginx).
 */
function iz_auto_seo_read_token() {
    if ( ! empty( $_SERVER['HTTP_X_IZ_SEO_TOKEN'] ) ) {
        return trim( (string) wp_unslash( $_SERVER['HTTP_X_IZ_SEO_TOKEN'] ) );
    }
    if ( ! empty( $_SERVER['REDIRECT_HTTP_X_IZ_SEO_TOKEN'] ) ) {
        return trim( (string) wp_unslash( $_SERVER['REDIRECT_HTTP_X_IZ_SEO_TOKEN'] ) );
    }
    if ( function_exists( 'getallheaders' ) ) {
        $headers = getallheaders();
        if ( is_array( $headers ) ) {
            foreach ( $headers as $k => $v ) {
                if ( strcasecmp( (string) $k, 'X-IZ-SEO-TOKEN' ) === 0 ) {
                    return trim( (string) $v );
                }
            }
        }
    }
    return '';
}

/**
 * Weryfikuje tajny token nagłówka przeciwko stałej w wp-config.php, opcji wp_options lub hash startowy.
 */
function iz_auto_seo_verify_token( $raw_token ) {
    if ( $raw_token === '' ) {
        return false;
    }

    $provided_hash = hash( 'sha256', $raw_token );

    if ( defined( 'IZ_SEO_AUTO_TOKEN_HASH' ) && IZ_SEO_AUTO_TOKEN_HASH !== '' ) {
        return hash_equals( strtolower( (string) IZ_SEO_AUTO_TOKEN_HASH ), $provided_hash );
    }

    $stored_hash = get_option( 'iz_seo_api_token_hash', '' );
    if ( is_string( $stored_hash ) && $stored_hash !== '' ) {
        return hash_equals( strtolower( $stored_hash ), $provided_hash );
    }

    if ( hash_equals( strtolower( IZ_SEO_BOOTSTRAP_TOKEN_HASH ), $provided_hash ) ) {
        update_option( 'iz_seo_api_token_hash', $provided_hash, false );
        return true;
    }

    return false;
}

/**
 * Czyści pamięć podręczną Autoptimize, WP Fastest Cache oraz WordPress Object Cache.
 */
function iz_auto_seo_flush_all_caches() {
    if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
        autoptimizeCache::clearall();
    }
    if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
        $GLOBALS['wp_fastest_cache']->deleteCache( true );
    } elseif ( function_exists( 'wpfc_clear_all_cache' ) ) {
        wpfc_clear_all_cache( true );
    }
    if ( function_exists( 'wp_cache_flush' ) ) {
        wp_cache_flush();
    }
}

/**
 * Zwraca listę zajętych fraz Rank Math, postów i produktów do kontroli anty-kanibalizacyjnej.
 */
function iz_auto_seo_build_audit_payload() {
    global $wpdb;

    $rm_rows = $wpdb->get_results(
        "SELECT p.ID, p.post_type, p.post_status, p.post_title, p.post_name, pm.meta_value AS focus_keyword
         FROM {$wpdb->postmeta} pm
         INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
         WHERE pm.meta_key = 'rank_math_focus_keyword'
           AND p.post_type IN ('post', 'page', 'product')
           AND p.post_status IN ('publish', 'draft', 'private', 'pending', 'future')
         ORDER BY p.post_type ASC, p.ID ASC",
        ARRAY_A
    );

    $occupied_normalized = array();
    $rank_math_items     = array();

    foreach ( (array) $rm_rows as $row ) {
        $pid = (int) $row['ID'];
        $kw  = (string) $row['focus_keyword'];
        $rank_math_items[] = array(
            'ID'            => $pid,
            'post_type'     => $row['post_type'],
            'post_status'   => $row['post_status'],
            'post_title'    => $row['post_title'],
            'post_name'     => $row['post_name'],
            'permalink'     => get_permalink( $pid ),
            'focus_keyword' => $kw,
        );
        foreach ( explode( ',', $kw ) as $part ) {
            $norm = trim( function_exists( 'mb_strtolower' ) ? mb_strtolower( $part, 'UTF-8' ) : strtolower( $part ) );
            if ( $norm !== '' && ! in_array( $norm, $occupied_normalized, true ) ) {
                $occupied_normalized[] = $norm;
            }
        }
    }

    $post_objs = get_posts( array(
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'date',
        'order'          => 'DESC',
    ) );
    $posts = array();
    foreach ( $post_objs as $p ) {
        $cats = wp_get_post_categories( $p->ID, array( 'fields' => 'slugs' ) );
        $posts[] = array(
            'ID'            => (int) $p->ID,
            'post_title'    => $p->post_title,
            'post_name'     => $p->post_name,
            'permalink'     => get_permalink( $p->ID ),
            'post_date'     => $p->post_date,
            'categories'    => is_array( $cats ) ? $cats : array(),
            'focus_keyword' => (string) get_post_meta( $p->ID, 'rank_math_focus_keyword', true ),
        );
    }

    $prod_objs = get_posts( array(
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'title',
        'order'          => 'ASC',
    ) );
    $products = array();
    foreach ( $prod_objs as $pr ) {
        $products[] = array(
            'ID'            => (int) $pr->ID,
            'post_title'    => $pr->post_title,
            'post_name'     => $pr->post_name,
            'permalink'     => get_permalink( $pr->ID ),
            'focus_keyword' => (string) get_post_meta( $pr->ID, 'rank_math_focus_keyword', true ),
        );
    }

    return array(
        'ok'                          => true,
        'rank_math_version'           => defined( 'RANK_MATH_VERSION' ) ? RANK_MATH_VERSION : null,
        'occupied_keywords_count'     => count( $occupied_normalized ),
        'occupied_keywords_normalized'=> $occupied_normalized,
        'rank_math_focus_keywords'    => $rank_math_items,
        'posts'                       => $posts,
        'products'                    => $products,
    );
}

/**
 * Importuje grafikę zakodowaną w base64 do Biblioteki Mediów i podpina jako Featured Image.
 */
function iz_auto_seo_import_featured_image( $post_id, $slug, $img_spec ) {
    if ( empty( $img_spec ) || ! is_array( $img_spec ) || empty( $img_spec['base64'] ) ) {
        return 0;
    }

    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';

    $asset_key    = sanitize_key( $slug );
    $force_new    = ! empty( $img_spec['force_new'] );
    $existing_att = $force_new ? array() : get_posts( array(
        'post_type'      => 'attachment',
        'post_status'    => 'inherit',
        'posts_per_page' => 1,
        'meta_key'       => '_iz_seo_asset_key',
        'meta_value'     => $asset_key,
        'fields'         => 'ids',
    ) );

    $attach_id = ! empty( $existing_att ) ? (int) $existing_att[0] : 0;
    $alt_text  = isset( $img_spec['alt'] ) ? sanitize_text_field( (string) $img_spec['alt'] ) : '';
    $att_title = ! empty( $img_spec['title'] ) ? sanitize_text_field( (string) $img_spec['title'] ) : $alt_text;

    if ( $attach_id === 0 ) {
        $b64 = (string) $img_spec['base64'];
        if ( strpos( $b64, 'base64,' ) !== false ) {
            $parts = explode( 'base64,', $b64, 2 );
            $b64   = $parts[1];
        }
        $binary = base64_decode( $b64, true );
        if ( $binary === false || strlen( $binary ) < 100 ) {
            return 0;
        }

        $filename = ! empty( $img_spec['filename'] ) ? sanitize_file_name( (string) $img_spec['filename'] ) : $asset_key . '.webp';
        $ext      = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
        if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'webp', 'png' ), true ) ) {
            $filename = $asset_key . '.webp';
        }

        $tmp_file = wp_tempnam( $filename );
        if ( ! $tmp_file || file_put_contents( $tmp_file, $binary ) === false ) {
            if ( $tmp_file && file_exists( $tmp_file ) ) {
                @unlink( $tmp_file );
            }
            return 0;
        }

        $file_array = array(
            'name'     => $filename,
            'tmp_name' => $tmp_file,
        );
        $sideload_id = media_handle_sideload( $file_array, $post_id, $att_title );
        if ( is_wp_error( $sideload_id ) ) {
            if ( file_exists( $tmp_file ) ) {
                @unlink( $tmp_file );
            }
            return 0;
        }
        $attach_id = (int) $sideload_id;
        update_post_meta( $attach_id, '_iz_seo_asset_key', $asset_key );
    }

    if ( $attach_id > 0 ) {
        if ( $att_title !== '' ) {
            wp_update_post( array(
                'ID'         => $attach_id,
                'post_title' => $att_title,
            ) );
        }
        if ( $alt_text !== '' ) {
            update_post_meta( $attach_id, '_wp_attachment_image_alt', $alt_text );
        }
        set_post_thumbnail( $post_id, $attach_id );
    }

    return $attach_id;
}

/**
 * Dodaje kontekstowe linki obustronne do powiązanych starszych wpisów bez duplikowania URL-i.
 */
function iz_auto_seo_apply_bidirectional_links( $created_posts ) {
    if ( empty( $created_posts ) ) {
        return array();
    }

    $new_ids = array();
    foreach ( $created_posts as $cp ) {
        $new_ids[] = (int) $cp['ID'];
    }

    $candidates = get_posts( array(
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'post__not_in'   => $new_ids,
        'orderby'        => 'date',
        'order'          => 'DESC',
    ) );

    $updated_ids = array();
    $max_updates = 12;

    foreach ( $candidates as $ep ) {
        if ( count( $updated_ids ) >= $max_updates ) {
            break;
        }

        $content      = (string) $ep->post_content;
        $haystack     = function_exists( 'mb_strtolower' ) ? mb_strtolower( $ep->post_title . ' ' . $content, 'UTF-8' ) : strtolower( $ep->post_title . ' ' . $content );
        $links_to_add = array();

        foreach ( $created_posts as $cp ) {
            $rel_url = '/' . trim( (string) $cp['slug'], '/' ) . '/';
            if ( strpos( $content, $rel_url ) !== false ) {
                continue;
            }
            $hint = ! empty( $cp['related_match'] ) ? (string) $cp['related_match'] : '';
            if ( $hint !== '' ) {
                $hint_low = function_exists( 'mb_strtolower' ) ? mb_strtolower( $hint, 'UTF-8' ) : strtolower( $hint );
                if ( strpos( $haystack, $hint_low ) === false && count( $updated_ids ) >= 4 ) {
                    continue;
                }
            }
            $links_to_add[] = array(
                'url'   => $rel_url,
                'title' => (string) $cp['post_title'],
            );
        }

        if ( empty( $links_to_add ) ) {
            continue;
        }

        $items_html = '';
        foreach ( $links_to_add as $lnk ) {
            $items_html .= '<li><a href="' . esc_attr( $lnk['url'] ) . '"><strong>' . esc_html( $lnk['title'] ) . '</strong></a></li>' . "\n";
        }

        $is_gutenberg = ( strpos( $content, '<!-- wp:' ) !== false );
        $block_inner  = '<div class="iz-auto-related-links">' . "\n"
            . '<h3>Powiązane poradniki poligraficzne iZebra.pl</h3>' . "\n"
            . '<ul>' . "\n" . $items_html . '</ul>' . "\n"
            . '</div>';

        $append_block = $is_gutenberg
            ? "\n\n<!-- wp:html -->\n" . $block_inner . "\n<!-- /wp:html -->"
            : "\n\n" . $block_inner;

        $res = wp_update_post( array(
            'ID'           => (int) $ep->ID,
            'post_content' => $content . $append_block,
        ), true );

        if ( ! is_wp_error( $res ) ) {
            $updated_ids[] = (int) $ep->ID;
        }
    }

    return $updated_ids;
}

/**
 * Zgłasza nowo opublikowane adresy URL do indeksacji (Rank Math Sitemap, Instant Indexing / IndexNow oraz ping XML).
 */
function iz_auto_seo_notify_indexing( $created_posts ) {
    $urls = array();
    foreach ( (array) $created_posts as $cp ) {
        if ( ! empty( $cp['permalink'] ) ) {
            $urls[] = (string) $cp['permalink'];
        }
    }

    $report = array(
        'urls'                 => $urls,
        'sitemap_invalidated'  => false,
        'hit_index_fired'      => false,
        'indexnow_active'      => false,
        'indexnow_submitted'   => false,
        'indexnow_code'        => 0,
        'indexnow_error'       => '',
        'sitemap_url'          => '',
        'sitemap_ping_queued'  => false,
    );

    if ( empty( $urls ) ) {
        return $report;
    }

    try {
        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        if ( function_exists( 'WP_Filesystem' ) ) {
            WP_Filesystem();
        }
        if ( class_exists( '\\RankMath\\Sitemap\\Cache' ) && method_exists( '\\RankMath\\Sitemap\\Cache', 'invalidate_storage' ) ) {
            \RankMath\Sitemap\Cache::invalidate_storage( null );
            $report['sitemap_invalidated'] = true;
        }
        if ( class_exists( '\\RankMath\\Sitemap\\Cache_Watcher' ) ) {
            \RankMath\Sitemap\Cache_Watcher::invalidate( 'post' );
            $report['sitemap_invalidated'] = true;
        }
        do_action( 'rank_math/sitemap/invalidate_object_type', 'post' );
        do_action( 'rank_math/sitemap/hit_index' );
        $report['hit_index_fired'] = true;
    } catch ( \Throwable $e ) {
        $report['indexnow_error'] = $e->getMessage();
    }

    try {
        if (
            class_exists( '\\RankMath\\Helper' )
            && \RankMath\Helper::is_module_active( 'instant-indexing' )
            && class_exists( '\\RankMath\\Instant_Indexing\\Api' )
        ) {
            $report['indexnow_active'] = true;
            $api = \RankMath\Instant_Indexing\Api::get();
            if ( $api && method_exists( $api, 'submit' ) ) {
                $ok = (bool) $api->submit( $urls, false );
                $report['indexnow_submitted'] = $ok;
                if ( method_exists( $api, 'get_response_code' ) ) {
                    $report['indexnow_code'] = (int) $api->get_response_code();
                }
                if ( ! $ok && method_exists( $api, 'get_error' ) ) {
                    $report['indexnow_error'] = (string) $api->get_error();
                }
            }
        }
    } catch ( \Throwable $e ) {
        $report['indexnow_error'] = $e->getMessage();
    }

    $sitemap_url = home_url( '/sitemap_index.xml' );
    if ( class_exists( '\\RankMath\\Sitemap\\Router' ) && class_exists( '\\RankMath\\Sitemap\\Sitemap' ) ) {
        try {
            $sitemap_url = (string) \RankMath\Sitemap\Router::get_base_url( \RankMath\Sitemap\Sitemap::get_sitemap_index_slug() . '.xml' );
        } catch ( \Throwable $e ) { }
    }
    $report['sitemap_url'] = $sitemap_url;

    // Odśwież cache mapy witryny (nieblokująco) oraz uruchom hooki/ping XML sitemap.
    wp_remote_get( $sitemap_url, array( 'timeout' => 5, 'blocking' => false, 'sslverify' => false ) );
    wp_remote_get( home_url( '/post-sitemap.xml' ), array( 'timeout' => 5, 'blocking' => false, 'sslverify' => false ) );
    wp_remote_get( 'https://www.google.com/ping?sitemap=' . rawurlencode( $sitemap_url ), array( 'timeout' => 4, 'blocking' => false, 'sslverify' => false ) );
    wp_remote_get( 'https://www.bing.com/ping?sitemap=' . rawurlencode( $sitemap_url ), array( 'timeout' => 4, 'blocking' => false, 'sslverify' => false ) );
    $report['sitemap_ping_queued'] = true;

    return $report;
}

if ( file_exists( __DIR__ . '/iz-db-cleaner.php' ) ) {
    require_once __DIR__ . '/iz-db-cleaner.php';
}
if ( file_exists( __DIR__ . '/iz-blog-interlinker.php' ) ) {
    require_once __DIR__ . '/iz-blog-interlinker.php';
}
if ( file_exists( __DIR__ . '/iz-pages-seo.php' ) ) {
    require_once __DIR__ . '/iz-pages-seo.php';
}
if ( file_exists( __DIR__ . '/inc/iz-tab-migration-ops.php' ) ) {
    require_once __DIR__ . '/inc/iz-tab-migration-ops.php';
}
if ( file_exists( __DIR__ . '/inc/iz-seo-score-estimator.php' ) ) {
    require_once __DIR__ . '/inc/iz-seo-score-estimator.php';
}
if ( file_exists( __DIR__ . '/inc/iz-posts-schedule-ops.php' ) ) {
    require_once __DIR__ . '/inc/iz-posts-schedule-ops.php';
}
if ( file_exists( __DIR__ . '/seo-cron/class-iz-seo-gemini.php' ) ) {
    require_once __DIR__ . '/seo-cron/class-iz-seo-gemini.php';
}
if ( file_exists( __DIR__ . '/seo-cron/class-iz-seo-scheduler.php' ) ) {
    require_once __DIR__ . '/seo-cron/class-iz-seo-scheduler.php';
    IZ_SEO_Scheduler::register();
}
if ( file_exists( __DIR__ . '/seo-cron/class-iz-social-autopost.php' ) ) {
    require_once __DIR__ . '/seo-cron/class-iz-social-autopost.php';
    IZ_Social_Autopost::register();
}

add_action( 'init', function() {
    if ( ! isset( $_GET['iz_auto_seo'] ) || empty( $_GET['action'] ) ) {
        return;
    }

    if ( ! defined( 'DONOTCACHEPAGE' ) ) {
        define( 'DONOTCACHEPAGE', true );
    }

    header( 'Content-Type: application/json; charset=utf-8' );
    header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
    header( 'X-Robots-Tag: noindex, nofollow' );

    $action = sanitize_key( (string) $_GET['action'] );

    // Wewnętrzny loopback WP-Cron/tick autoryzowany sekretem jednorazowym tylko dla run_cron_slot.
    $internal_ok = false;
    if ( $action === 'run_cron_slot' && ! empty( $_GET['internal_key'] ) ) {
        $stored_secret = (string) get_option( 'iz_seo_cron_internal_secret', '' );
        if ( $stored_secret !== '' && hash_equals( $stored_secret, (string) $_GET['internal_key'] ) ) {
            $internal_ok = true;
        }
    }

    $raw_token = iz_auto_seo_read_token();
    if ( ! $internal_ok && ! iz_auto_seo_verify_token( $raw_token ) ) {
        status_header( 403 );
        echo wp_json_encode( array( 'ok' => false, 'error' => 'Unauthorized' ), JSON_UNESCAPED_UNICODE );
        exit;
    }

    if ( $action === 'init_token' ) {
        $hash = hash( 'sha256', $raw_token );
        update_option( 'iz_seo_api_token_hash', $hash, false );
        status_header( 200 );
        echo wp_json_encode(
            array(
                'ok'                => true,
                'token_initialized' => true,
                'stored_hash_prefix'=> substr( $hash, 0, 12 ),
            ),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        exit;
    }

    if ( $action === 'audit' ) {
        status_header( 200 );
        echo wp_json_encode( iz_auto_seo_build_audit_payload(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'replace_thumbnails' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }

        $raw_body = file_get_contents( 'php://input' );
        $payload  = json_decode( (string) $raw_body, true );
        if ( ! is_array( $payload ) || empty( $payload['items'] ) || ! is_array( $payload['items'] ) ) {
            status_header( 400 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Invalid JSON payload: items array required' ), JSON_UNESCAPED_UNICODE );
            exit;
        }

        $replaced = array();
        foreach ( $payload['items'] as $item ) {
            $post_id = isset( $item['post_id'] ) ? (int) $item['post_id'] : 0;
            $slug    = ! empty( $item['slug'] ) ? sanitize_title( (string) $item['slug'] ) : '';
            if ( $post_id <= 0 && $slug !== '' ) {
                $found_p = get_page_by_path( $slug, OBJECT, 'post' );
                if ( $found_p && isset( $found_p->ID ) ) {
                    $post_id = (int) $found_p->ID;
                }
            }
            if ( $post_id <= 0 || empty( $item['image'] ) || ! is_array( $item['image'] ) ) {
                continue;
            }

            $old_thumb_id         = (int) get_post_thumbnail_id( $post_id );
            $img_spec             = $item['image'];
            $img_spec['force_new'] = true;
            $asset_slug           = ( $slug !== '' ? $slug : 'post-' . $post_id ) . '-' . substr( md5( wp_rand() . microtime() ), 0, 6 );
            $new_thumb_id         = iz_auto_seo_import_featured_image( $post_id, $asset_slug, $img_spec );

            if ( $new_thumb_id > 0 ) {
                $deleted_old = false;
                if ( $old_thumb_id > 0 && $old_thumb_id !== $new_thumb_id ) {
                    $del_res     = wp_delete_attachment( $old_thumb_id, true );
                    $deleted_old = ( false !== $del_res && null !== $del_res );
                }
                $replaced[] = array(
                    'post_id'          => $post_id,
                    'old_thumbnail_id' => $old_thumb_id,
                    'deleted_old'      => $deleted_old,
                    'new_thumbnail_id' => $new_thumb_id,
                    'new_thumbnail_url'=> wp_get_attachment_url( $new_thumb_id ),
                    'alt'              => (string) get_post_meta( $new_thumb_id, '_wp_attachment_image_alt', true ),
                );
            }
        }

        iz_auto_seo_flush_all_caches();

        status_header( 200 );
        echo wp_json_encode(
            array(
                'ok'       => true,
                'replaced' => $replaced,
            ),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        );
        exit;
    }

    if ( $action === 'publish_batch' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }

        $raw_body = file_get_contents( 'php://input' );
        $payload  = json_decode( (string) $raw_body, true );
        if ( ! is_array( $payload ) || empty( $payload['articles'] ) || ! is_array( $payload['articles'] ) ) {
            status_header( 400 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Invalid JSON payload: articles array required' ), JSON_UNESCAPED_UNICODE );
            exit;
        }

        $articles = array_slice( $payload['articles'], 0, 5 );
        $audit    = iz_auto_seo_build_audit_payload();
        $occupied = $audit['occupied_keywords_normalized'];

        $created_posts = array();

        foreach ( $articles as $art ) {
            if ( ! is_array( $art ) || empty( $art['slug'] ) || empty( $art['post_title'] ) || empty( $art['content'] ) ) {
                status_header( 400 );
                echo wp_json_encode( array( 'ok' => false, 'error' => 'Each article requires slug, post_title, and content' ), JSON_UNESCAPED_UNICODE );
                exit;
            }

            $slug          = sanitize_title( (string) $art['slug'] );
            $focus_keyword = isset( $art['focus_keyword'] ) ? sanitize_text_field( (string) $art['focus_keyword'] ) : '';
            $primary_kw    = trim( explode( ',', $focus_keyword )[0] );
            $primary_norm  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $primary_kw, 'UTF-8' ) : strtolower( $primary_kw );

            $existing = get_page_by_path( $slug, OBJECT, 'post' );
            if ( ! $existing && empty( $art['allow_duplicate_keyword'] ) && $primary_norm !== '' && in_array( $primary_norm, $occupied, true ) ) {
                status_header( 409 );
                echo wp_json_encode(
                    array(
                        'ok'    => false,
                        'error' => 'Focus keyword cannibalization blocked: ' . $primary_kw,
                        'slug'  => $slug,
                    ),
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                );
                exit;
            }

            $cats = ! empty( $art['categories'] ) && is_array( $art['categories'] )
                ? array_map( 'intval', $art['categories'] )
                : array( 68, 1 );

            $post_data = array(
                'post_title'    => sanitize_text_field( (string) $art['post_title'] ),
                'post_name'     => $slug,
                'post_content'  => class_exists( 'IZ_SEO_Scheduler' ) && method_exists( 'IZ_SEO_Scheduler', 'sanitize_generated_html' )
                    ? IZ_SEO_Scheduler::sanitize_generated_html( (string) $art['content'] )
                    : (string) $art['content'],
                'post_status'   => 'publish',
                'post_type'     => 'post',
                'post_author'   => 18,
                'post_category' => $cats,
            );

            if ( $existing && isset( $existing->ID ) ) {
                $post_data['ID'] = (int) $existing->ID;
                $post_id         = wp_update_post( $post_data, true );
            } else {
                $post_id = wp_insert_post( $post_data, true );
            }

            if ( is_wp_error( $post_id ) ) {
                status_header( 500 );
                echo wp_json_encode( array( 'ok' => false, 'error' => $post_id->get_error_message(), 'slug' => $slug ), JSON_UNESCAPED_UNICODE );
                exit;
            }

            $attach_id = 0;
            if ( ! empty( $art['image'] ) ) {
                $attach_id = iz_auto_seo_import_featured_image( $post_id, $slug, $art['image'] );
            }

            if ( $focus_keyword !== '' ) {
                update_post_meta( $post_id, 'rank_math_focus_keyword', $focus_keyword );
            }
            if ( ! empty( $art['seo_title'] ) ) {
                update_post_meta( $post_id, 'rank_math_title', sanitize_text_field( (string) $art['seo_title'] ) );
            }
            if ( ! empty( $art['seo_desc'] ) ) {
                update_post_meta( $post_id, 'rank_math_description', sanitize_text_field( (string) $art['seo_desc'] ) );
            }
            update_post_meta( $post_id, 'rank_math_robots', array( 'index' ) );
            update_post_meta( $post_id, 'rank_math_rich_snippet', 'article' );
            update_post_meta( $post_id, 'rank_math_snippet_article_type', ! empty( $art['schema_type'] ) ? sanitize_text_field( (string) $art['schema_type'] ) : 'BlogPosting' );

            if ( ! empty( $art['meta_product_slug'] ) ) {
                $prod_meta_slug = sanitize_title( (string) $art['meta_product_slug'] );
                update_post_meta( $post_id, '_iz_seo_product_slug', $prod_meta_slug );
                delete_transient( 'iz_prod_guides_' . sanitize_key( $prod_meta_slug ) );
            }
            if ( ! empty( $art['faq'] ) && is_array( $art['faq'] ) ) {
                $clean_faq = array();
                foreach ( array_slice( $art['faq'], 0, 6 ) as $fq ) {
                    if ( ! empty( $fq['question'] ) && ! empty( $fq['answer'] ) ) {
                        $clean_faq[] = array(
                            'question' => trim( wp_strip_all_tags( (string) $fq['question'] ) ),
                            'answer'   => trim( wp_strip_all_tags( (string) $fq['answer'] ) ),
                        );
                    }
                }
                if ( ! empty( $clean_faq ) ) {
                    update_post_meta( $post_id, '_iz_seo_faq_items', $clean_faq );
                }
            }

            if ( $primary_norm !== '' ) {
                $occupied[] = $primary_norm;
            }

            $words = preg_split( '/\s+/u', trim( wp_strip_all_tags( (string) $art['content'] ) ), -1, PREG_SPLIT_NO_EMPTY );

            $created_posts[] = array(
                'ID'            => (int) $post_id,
                'post_title'    => $post_data['post_title'],
                'slug'          => $slug,
                'permalink'     => get_permalink( $post_id ),
                'word_count'    => is_array( $words ) ? count( $words ) : 0,
                'focus_keyword' => $focus_keyword,
                'thumbnail_id'  => $attach_id,
                'thumbnail_url' => $attach_id > 0 ? wp_get_attachment_url( $attach_id ) : '',
                'related_match' => isset( $art['related_match'] ) ? (string) $art['related_match'] : '',
            );
        }

        $bidirectional_enabled = ! isset( $payload['bidirectional_links'] ) || (bool) $payload['bidirectional_links'];
        $updated_related_ids   = $bidirectional_enabled ? iz_auto_seo_apply_bidirectional_links( $created_posts ) : array();

        iz_auto_seo_flush_all_caches();
        $indexing_report = iz_auto_seo_notify_indexing( $created_posts );

        status_header( 200 );
        echo wp_json_encode(
            array(
                'ok'                  => true,
                'published_at'        => current_time( 'mysql' ),
                'created_posts'       => $created_posts,
                'updated_related_ids' => $updated_related_ids,
                'indexing'            => $indexing_report,
            ),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        );
        exit;
    }

    if ( $action === 'save_server_config' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $payload = json_decode( (string) file_get_contents( 'php://input' ), true );
        if ( ! is_array( $payload ) || empty( $payload['gemini_api_key'] ) ) {
            status_header( 400 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'gemini_api_key required' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $save_res = class_exists( 'IZ_SEO_Gemini' )
            ? IZ_SEO_Gemini::save_api_key_env( (string) $payload['gemini_api_key'] )
            : array( 'ok' => false, 'error' => 'IZ_SEO_Gemini not loaded' );
        $state    = class_exists( 'IZ_SEO_Scheduler' ) ? IZ_SEO_Scheduler::seed_state_from_matrix( true ) : array();

        status_header( ! empty( $save_res['ok'] ) ? 200 : 500 );
        echo wp_json_encode(
            array(
                'ok'             => ! empty( $save_res['ok'] ),
                'env'            => $save_res,
                'seeded_cities'  => isset( $state['cities'] ) ? count( $state['cities'] ) : 0,
                'seeded_products'=> isset( $state['products'] ) ? count( $state['products'] ) : 0,
                'wp_cron_next'   => wp_next_scheduled( 'iz_seo_cron_heartbeat' ),
            ),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        );
        exit;
    }

    if ( $action === 'test_gemini' ) {
        if ( ! class_exists( 'IZ_SEO_Scheduler' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'IZ_SEO_Scheduler not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $res = IZ_SEO_Scheduler::run_slot( 'guide', true );
        status_header( 200 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'run_cron_slot' ) {
        if ( ! class_exists( 'IZ_SEO_Scheduler' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'IZ_SEO_Scheduler not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $slot    = isset( $_GET['slot'] ) ? sanitize_key( (string) $_GET['slot'] ) : 'auto';
        $dry_run = ! empty( $_GET['dry_run'] );
        $res     = IZ_SEO_Scheduler::run_slot( $slot, $dry_run );
        status_header( 200 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'inspect_post' ) {
        $post_id = isset( $_GET['post_id'] ) ? (int) $_GET['post_id'] : 0;
        $p       = $post_id > 0 ? get_post( $post_id ) : null;
        if ( ! $p || $p->post_type !== 'post' ) {
            status_header( 404 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Post not found' ), JSON_UNESCAPED_UNICODE );
            exit;
        }

        $content = (string) $p->post_content;
        preg_match_all( '/<h2\b[^>]*>(.*?)<\/h2>/isu', $content, $h2_m );
        preg_match_all( '/<h3\b[^>]*>(.*?)<\/h3>/isu', $content, $h3_m );
        preg_match_all( '/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/isu', $content, $a_m, PREG_SET_ORDER );

        $h2_list = array();
        foreach ( (array) $h2_m[1] as $h ) {
            $h2_list[] = trim( wp_strip_all_tags( $h ) );
        }
        $h3_list = array();
        foreach ( (array) $h3_m[1] as $h ) {
            $h3_list[] = trim( wp_strip_all_tags( $h ) );
        }

        $product_links  = array();
        $internal_links = array();
        foreach ( $a_m as $lnk ) {
            $href  = (string) $lnk[1];
            $label = trim( wp_strip_all_tags( (string) $lnk[2] ) );
            if ( strpos( $href, '/produkt/' ) !== false ) {
                $product_links[] = array( 'href' => $href, 'text' => $label );
            } elseif ( strpos( $href, 'izebra.pl' ) !== false || strpos( $href, '/' ) === 0 ) {
                $internal_links[] = array( 'href' => $href, 'text' => $label );
            }
        }

        $plain_text  = trim( wp_strip_all_tags( $content ) );
        $word_arr    = preg_split( '/\s+/u', $plain_text, -1, PREG_SPLIT_NO_EMPTY );
        $focus_kw    = (string) get_post_meta( $post_id, 'rank_math_focus_keyword', true );
        $primary_kw  = trim( explode( ',', $focus_kw )[0] );
        $kw_count    = 0;
        if ( $primary_kw !== '' ) {
            $kw_count = preg_match_all( '/' . preg_quote( $primary_kw, '/' ) . '/iu', $plain_text );
        }

        $thumb_id   = (int) get_post_thumbnail_id( $post_id );
        $thumb_meta = $thumb_id > 0 ? wp_get_attachment_metadata( $thumb_id ) : array();
        $thumb_file = $thumb_id > 0 ? get_attached_file( $thumb_id ) : '';
        $thumb_size = ( $thumb_file && file_exists( $thumb_file ) ) ? @getimagesize( $thumb_file ) : false;

        $p_early_m = array();
        preg_match_all( '/<p\b[^>]*>.*?<\/p>/isu', $content, $p_early_m );
        $first_two_html = ! empty( $p_early_m[0] ) ? implode( ' ', array_slice( $p_early_m[0], 0, 2 ) ) : '';
        $has_early_prod = ( strpos( $first_two_html, '/produkt/' ) !== false );

        status_header( 200 );
        echo wp_json_encode(
            array(
                'ok'               => true,
                'ID'               => $post_id,
                'post_title'       => $p->post_title,
                'post_status'      => $p->post_status,
                'post_date'        => $p->post_date,
                'slug'             => $p->post_name,
                'permalink'        => get_permalink( $post_id ),
                'edit_url'         => admin_url( 'post.php?post=' . $post_id . '&action=edit' ),
                'preview_url'      => get_preview_post_link( $post_id ),
                'word_count'       => is_array( $word_arr ) ? count( $word_arr ) : 0,
                'has_polish_chars' => (bool) preg_match( '/[ąćęłńóśźżĄĆĘŁŃÓŚŹŻ]/u', $p->post_title . ' ' . $plain_text ),
                'has_dtp_tip_box'  => ( strpos( $content, 'iz-dtp-tip' ) !== false ),
                'has_mid_cta_box'  => ( strpos( $content, 'iz-mid-cta-box' ) !== false ),
                'has_early_prod_link' => $has_early_prod,
                'has_table'        => ( stripos( $content, '<table' ) !== false ),
                'h2_headings'      => $h2_list,
                'h3_headings'      => $h3_list,
                'product_links'    => $product_links,
                'internal_links'   => $internal_links,
                'seo_meta'         => array(
                    'focus_keyword'      => $focus_kw,
                    'primary_kw_hits'    => (int) $kw_count,
                    'rank_math_title'    => (string) get_post_meta( $post_id, 'rank_math_title', true ),
                    'rank_math_desc'     => (string) get_post_meta( $post_id, 'rank_math_description', true ),
                    'rank_math_robots'   => get_post_meta( $post_id, 'rank_math_robots', true ),
                    'faq_items_count'    => is_array( get_post_meta( $post_id, '_iz_seo_faq_items', true ) ) ? count( get_post_meta( $post_id, '_iz_seo_faq_items', true ) ) : 0,
                    'product_slug_meta'  => (string) get_post_meta( $post_id, '_iz_seo_product_slug', true ),
                ),
                'thumbnail'        => array(
                    'id'     => $thumb_id,
                    'url'    => $thumb_id > 0 ? wp_get_attachment_url( $thumb_id ) : '',
                    'alt'    => $thumb_id > 0 ? (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) : '',
                    'width'  => $thumb_size ? (int) $thumb_size[0] : ( isset( $thumb_meta['width'] ) ? (int) $thumb_meta['width'] : 0 ),
                    'height' => $thumb_size ? (int) $thumb_size[1] : ( isset( $thumb_meta['height'] ) ? (int) $thumb_meta['height'] : 0 ),
                ),
            ),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        );
        exit;
    }

    if ( $action === 'cron_status' ) {
        $state   = class_exists( 'IZ_SEO_Scheduler' ) ? IZ_SEO_Scheduler::get_state() : array();
        $history = get_option( 'iz_seo_cron_history', array() );
        $next_ts = wp_next_scheduled( 'iz_seo_cron_heartbeat' );
        $next_pl = '';
        if ( $next_ts ) {
            $dt = new \DateTimeImmutable( '@' . $next_ts );
            $next_pl = $dt->setTimezone( new \DateTimeZone( 'Europe/Warsaw' ) )->format( 'Y-m-d H:i:s' );
        }
        status_header( 200 );
        echo wp_json_encode(
            array(
                'ok'                  => true,
                'warsaw_now'          => class_exists( 'IZ_SEO_Scheduler' ) ? IZ_SEO_Scheduler::get_warsaw_now()->format( 'Y-m-d H:i:s' ) : '',
                'env_configured'      => class_exists( 'IZ_SEO_Gemini' ) ? ( IZ_SEO_Gemini::get_api_key() !== '' ) : false,
                'disable_wp_cron'     => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
                'wp_cron_next_utc'    => $next_ts ? gmdate( 'Y-m-d H:i:s', $next_ts ) : null,
                'wp_cron_next_warsaw' => $next_pl,
                'wp_cron_schedule'    => wp_get_schedule( 'iz_seo_cron_heartbeat' ),
                'daily_slots_config'  => class_exists( 'IZ_SEO_Scheduler' ) ? IZ_SEO_Scheduler::get_daily_slots() : array(),
                'rotation'            => array(
                    'next_product_index'          => isset( $state['next_product_index'] ) ? (int) $state['next_product_index'] : 0,
                    'next_city_index'             => isset( $state['next_city_index'] ) ? (int) $state['next_city_index'] : 0,
                    'next_guide_topic_index'      => isset( $state['next_guide_topic_index'] ) ? (int) $state['next_guide_topic_index'] : 0,
                    'next_specialist_topic_index' => isset( $state['next_specialist_topic_index'] ) ? (int) $state['next_specialist_topic_index'] : 0,
                    'last_layout'                 => isset( $state['last_layout'] ) ? (string) $state['last_layout'] : '',
                ),
                'daily_slots'         => isset( $state['daily_slots'] ) ? $state['daily_slots'] : array(),
                'published_count'     => isset( $state['published_log'] ) ? count( $state['published_log'] ) : 0,
                'history'             => $history,
            ),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        );
        exit;
    }

    if ( $action === 'test_cannibalization' ) {
        if ( ! class_exists( 'IZ_SEO_Scheduler' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'IZ_SEO_Scheduler not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $state    = IZ_SEO_Scheduler::get_state();
        $audit    = iz_auto_seo_build_audit_payload();
        $products = ! empty( $state['products'] ) ? $state['products'] : array();
        $cases    = array(
            array( 'kw' => 'wizytówki', 'title' => 'Wizytówki online — szybki druk' ),
            array( 'kw' => 'druk wizytówek', 'title' => 'Druk wizytówek w Warszawie' ),
            array( 'kw' => 'ulotki express', 'title' => 'Ulotki express wysyłka dziś' ),
            array( 'kw' => 'jakie są wymiary ulotek do bigowania', 'title' => 'Wymiary ulotek składanych oraz bigowanie' ),
            array( 'kw' => 'wymiary wizytówki ze spadem', 'title' => 'Jakie wymiary ma wizytówka ze spadem 4 mm' ),
            array( 'kw' => 'spad 4 mm eksport pdf canva dla ulotek dl', 'title' => 'Eksport pliku PDF z Canvy ze spadem 4 mm dla ulotek DL' ),
            array( 'kw' => 'dostawa ulotek express kurierem dpd do wrocławia na targi', 'title' => 'Jak zamówić ulotki na targi we Wrocławiu z dostawą DPD w 24h' ),
        );
        $results = array();
        foreach ( $cases as $c ) {
            $chk       = IZ_SEO_Scheduler::check_cannibalization( $c['kw'], $c['title'], $audit, $products );
            $results[] = array(
                'kw'     => $c['kw'],
                'title'  => $c['title'],
                'allowed'=> ! empty( $chk['ok'] ),
                'reason' => $chk['reason'],
            );
        }
        status_header( 200 );
        echo wp_json_encode(
            array(
                'ok'                      => true,
                'audited_posts'           => count( $audit['posts'] ),
                'audited_products'        => count( $audit['products'] ),
                'occupied_keywords_count' => $audit['occupied_keywords_count'],
                'forbidden_product_terms' => count( IZ_SEO_Scheduler::build_forbidden_product_terms( $audit, $products ) ),
                'test_cases'              => $results,
            ),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        );
        exit;
    }

    if ( $action === 'test_seo_features' ) {
        if ( ! class_exists( 'IZ_SEO_Scheduler' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'IZ_SEO_Scheduler not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $state    = IZ_SEO_Scheduler::get_state();
        $audit    = iz_auto_seo_build_audit_payload();
        $products = ! empty( $state['products'] ) ? $state['products'] : array();
        $sample_p = ! empty( $products ) ? $products[0] : array( 'slug' => 'wizytowka', 'name' => 'Wizytówki', 'url' => '/produkt/wizytowka/' );

        $ac_raw      = IZ_SEO_Scheduler::fetch_google_autocomplete( 'wizytówki jak przygotować do druku', 'pl' );
        $ac_filtered = IZ_SEO_Scheduler::get_filtered_autocomplete_ideas( $sample_p, 'Kraków', $audit, $products );
        $cluster     = IZ_SEO_Scheduler::find_cluster_posts( $sample_p, $audit, $state, 0, 3 );

        $bad_qg  = IZ_SEO_Scheduler::validate_article_quality( array( 'content' => '<p>Krótki tekst.</p>' ), $sample_p, array() );
        $good_c  = '<p>W pierwszym akapicie poradnika warto <a href="https://izebra.pl/produkt/wizytowka/">skonfigurować wizytówki na papierze kredowym 350g</a> zgodnie ze spadem 4 mm.</p>'
                 . '<p>' . str_repeat( 'Drukarnia iZebra Warszawa przygotowuje pliki CMYK 300 DPI i czcionki zamienione na krzywe ze spadem 4 mm. ', 50 ) . '</p>'
                 . '<table><tr><td>Format</td><td>90x50 mm</td></tr></table>'
                 . '<p>Do pakietu targowego możesz od razu <a href="https://izebra.pl/produkt/ulotki/">zamówić ulotki składane online</a> lub <a href="https://izebra.pl/produkt/naklejki/">dobrać naklejki firmowe na opakowania</a>.</p>'
                 . '<h2>Najczęstsze pytania (FAQ)</h2><h3>Pytanie 1?</h3><p>Odp 1</p>';
        $faq_arr = array(
            array( 'question' => 'P1?', 'answer' => 'A1' ),
            array( 'question' => 'P2?', 'answer' => 'A2' ),
            array( 'question' => 'P3?', 'answer' => 'A3' ),
        );
        $good_qg     = IZ_SEO_Scheduler::validate_article_quality( array( 'content' => $good_c ), $sample_p, $faq_arr, 'guide' );
        $cta_injected = IZ_SEO_Scheduler::ensure_mid_cta_box_in_content( $good_c, $sample_p );
        $cross_sell  = IZ_SEO_Scheduler::get_cross_sell_products( $sample_p, $products );

        $sim_10_guide = array();
        $sim_10_local = array();
        $wiz_count_g  = 0;
        $wiz_count_l  = 0;
        for ( $wi = 0; $wi < 10; $wi++ ) {
            $pg = IZ_SEO_Scheduler::pick_weighted_product( $products, $wi, 'guide' );
            $pl = IZ_SEO_Scheduler::pick_weighted_product( $products, $wi, 'local' );
            $sim_10_guide[] = $pg['slug'];
            $sim_10_local[] = $pl['slug'];
            if ( in_array( $pg['slug'], array( 'wizytowka', 'wizytowki-expres' ), true ) ) {
                $wiz_count_g++;
            }
            if ( in_array( $pl['slug'], array( 'wizytowka', 'wizytowki-expres' ), true ) ) {
                $wiz_count_l++;
            }
        }
        $next_local = IZ_SEO_Scheduler::pick_assignment( 'local', $state, $audit );
        $next_guide = IZ_SEO_Scheduler::pick_assignment( 'guide', $state, $audit );
        $next_spec  = IZ_SEO_Scheduler::pick_assignment( 'specialist', $state, $audit );

        status_header( 200 );
        echo wp_json_encode(
            array(
                'ok'                     => true,
                'daily_slots_today'      => IZ_SEO_Scheduler::get_daily_slots( '2026-12-08' ),
                'daily_slots_tomorrow'   => IZ_SEO_Scheduler::get_daily_slots( '2026-12-09' ),
                'top_b2b_cities_count'   => ! empty( $state['top_b2b_cities'] ) ? count( $state['top_b2b_cities'] ) : 0,
                'top_b2b_cities'         => ! empty( $state['top_b2b_cities'] ) ? $state['top_b2b_cities'] : array(),
                'weighted_cycle_guide'   => array( 'wizytowki_share_pct' => $wiz_count_g * 10, 'sequence' => $sim_10_guide ),
                'weighted_cycle_local'   => array( 'wizytowki_share_pct' => $wiz_count_l * 10, 'sequence' => $sim_10_local ),
                'next_assignments'       => array(
                    'guide'      => array( 'product' => $next_guide['product']['slug'], 'topic' => $next_guide['topic'] ),
                    'specialist' => array( 'product' => $next_spec['product']['slug'], 'topic' => $next_spec['topic'] ),
                    'local'      => array( 'product' => $next_local['product']['slug'], 'city' => $next_local['city'], 'topic' => $next_local['topic'] ),
                ),
                'autocomplete_raw_count' => count( $ac_raw ),
                'autocomplete_raw_top5'  => array_slice( $ac_raw, 0, 5 ),
                'autocomplete_filtered'  => $ac_filtered,
                'cluster_wizytowka'      => $cluster,
                'quality_gate_bad'       => $bad_qg,
                'quality_gate_good'      => $good_qg,
                'mid_cta_after_table'    => ( strpos( $cta_injected, '</table>' . "\n" . '<div class="iz-mid-cta-box">' ) !== false ),
                'cross_sell_for_wizytowka' => array_map( function( $c ) { return array( 'slug' => $c['slug'], 'anchor_example' => $c['anchor_example'] ); }, $cross_sell ),
            ),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        );
        exit;
    }

    if ( $action === 'db_audit' ) {
        if ( ! function_exists( 'iz_db_cleaner_audit' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz-db-cleaner.php not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        status_header( 200 );
        echo wp_json_encode( iz_db_cleaner_audit(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'db_cleanup' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        if ( ! function_exists( 'iz_db_cleaner_execute' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz-db-cleaner.php not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $res = iz_db_cleaner_execute();
        status_header( ! empty( $res['ok'] ) ? 200 : 500 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'plugins_audit' ) {
        if ( ! function_exists( 'iz_plugins_audit' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_plugins_audit not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        status_header( 200 );
        echo wp_json_encode( iz_plugins_audit(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'clear_caches' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        if ( function_exists( 'iz_clear_all_caches' ) ) {
            $res = iz_clear_all_caches();
        } elseif ( function_exists( 'iz_posts_ops_clear_sitemap_and_caches' ) ) {
            $res = array(
                'ok'           => true,
                'cache_report' => iz_posts_ops_clear_sitemap_and_caches(),
            );
        } else {
            iz_auto_seo_flush_all_caches();
            $res = array( 'ok' => true, 'flushed' => true );
        }
        status_header( ! empty( $res['ok'] ) ? 200 : 500 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'geo_schema_audit' ) {
        if ( function_exists( 'iz_posts_ops_assert_izebra_domain' ) ) {
            $domain = iz_posts_ops_assert_izebra_domain();
            if ( is_wp_error( $domain ) ) {
                status_header( 403 );
                echo wp_json_encode( array( 'ok' => false, 'error' => $domain->get_error_message() ), JSON_UNESCAPED_UNICODE );
                exit;
            }
        } else {
            $domain = array(
                'siteurl' => (string) get_option( 'siteurl', '' ),
                'home'    => (string) get_option( 'home', '' ),
            );
        }

        $rm_titles  = get_option( 'rank-math-options-titles', array() );
        $rm_general = get_option( 'rank-math-options-general', array() );
        $rm_titles  = is_array( $rm_titles ) ? $rm_titles : array();
        $rm_general = is_array( $rm_general ) ? $rm_general : array();

        $llms_path = ABSPATH . 'llms.txt';
        $llms_info = array(
            'exists' => file_exists( $llms_path ),
            'bytes'  => file_exists( $llms_path ) ? (int) filesize( $llms_path ) : 0,
        );

        global $wpdb;
        $below_80_count = (int) $wpdb->get_var(
            "SELECT COUNT(p.ID)
             FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} pm ON (p.ID = pm.post_id AND pm.meta_key = 'rank_math_seo_score')
             WHERE p.post_type = 'post'
               AND p.post_status = 'publish'
               AND (pm.meta_value IS NULL OR CAST(pm.meta_value AS UNSIGNED) < 80)"
        );

        status_header( 200 );
        echo wp_json_encode(
            array(
                'ok'                      => true,
                'domain'                  => $domain,
                'geo_org_synced_v2'       => get_option( 'iz_rm_geo_org_synced_v2', '' ),
                'llms_txt'                => $llms_info,
                'posts_below_80_score'    => $below_80_count,
                'rank_math_titles_org'    => array(
                    'knowledgegraph_type'        => isset( $rm_titles['knowledgegraph_type'] ) ? $rm_titles['knowledgegraph_type'] : null,
                    'knowledgegraph_name'        => isset( $rm_titles['knowledgegraph_name'] ) ? $rm_titles['knowledgegraph_name'] : null,
                    'local_business_type'        => isset( $rm_titles['local_business_type'] ) ? $rm_titles['local_business_type'] : null,
                    'organization_description'   => isset( $rm_titles['organization_description'] ) ? $rm_titles['organization_description'] : null,
                    'social_url_facebook'        => isset( $rm_titles['social_url_facebook'] ) ? $rm_titles['social_url_facebook'] : null,
                    'social_additional_profiles' => isset( $rm_titles['social_additional_profiles'] ) ? preg_split( '/\r\n|\r|\n/', trim( (string) $rm_titles['social_additional_profiles'] ) ) : array(),
                ),
                'rank_math_general_check' => array(
                    'robots_txt_content' => isset( $rm_general['robots_txt_content'] ) ? $rm_general['robots_txt_content'] : null,
                    'add_img_alt'        => isset( $rm_general['add_img_alt'] ) ? $rm_general['add_img_alt'] : null,
                    'llms_post_types'    => isset( $rm_general['llms_post_types'] ) ? $rm_general['llms_post_types'] : null,
                ),
            ),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        );
        exit;
    }

    if ( $action === 'refresh_sitemap' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $recent = get_posts(
            array(
                'post_type'      => 'post',
                'post_status'    => 'publish',
                'posts_per_page' => 4,
                'orderby'        => 'date',
                'order'          => 'DESC',
            )
        );
        $target_posts = array();
        foreach ( $recent as $rp ) {
            $target_posts[] = array(
                'ID'        => (int) $rp->ID,
                'permalink' => (string) get_permalink( (int) $rp->ID ),
            );
        }
        $indexing_report = iz_auto_seo_notify_indexing( $target_posts );
        iz_auto_seo_flush_all_caches();
        status_header( 200 );
        echo wp_json_encode(
            array(
                'ok'       => true,
                'indexing' => $indexing_report,
            ),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        );
        exit;
    }

    if ( $action === 'blog_audit_all' ) {
        if ( ! function_exists( 'iz_blog_interlinker_audit_all' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_blog_interlinker_audit_all not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        status_header( 200 );
        echo wp_json_encode( iz_blog_interlinker_audit_all(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'blog_interlink_apply' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        if ( ! function_exists( 'iz_blog_interlinker_execute' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_blog_interlinker_execute not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $dry_run = ! empty( $_GET['dry_run'] );
        $res     = iz_blog_interlinker_execute( $dry_run );
        status_header( ! empty( $res['ok'] ) ? 200 : 500 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'pages_audit' ) {
        if ( ! function_exists( 'iz_pages_seo_audit' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_pages_seo_audit not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        status_header( 200 );
        echo wp_json_encode( iz_pages_seo_audit(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'pages_backup' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        if ( ! function_exists( 'iz_pages_seo_backup_tables' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_pages_seo_backup_tables not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $res = iz_pages_seo_backup_tables();
        status_header( ! empty( $res['ok'] ) ? 200 : 500 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'pages_apply' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        if ( ! function_exists( 'iz_pages_seo_apply' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_pages_seo_apply not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $payload = json_decode( (string) file_get_contents( 'php://input' ), true );
        $items   = ( is_array( $payload ) && ! empty( $payload['items'] ) ) ? $payload['items'] : array();
        $res     = iz_pages_seo_apply( $items );
        status_header( ! empty( $res['ok'] ) ? 200 : 500 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'upload_media_item' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $payload   = json_decode( (string) file_get_contents( 'php://input' ), true );
        $b64       = isset( $payload['base64'] ) ? (string) $payload['base64'] : '';
        $filename  = isset( $payload['filename'] ) ? sanitize_file_name( (string) $payload['filename'] ) : 'banner-izebra.jpg';
        $title     = isset( $payload['title'] ) ? sanitize_text_field( (string) $payload['title'] ) : '';
        $alt       = isset( $payload['alt'] ) ? sanitize_text_field( (string) $payload['alt'] ) : '';
        $mime_type = isset( $payload['mime_type'] ) ? sanitize_text_field( (string) $payload['mime_type'] ) : 'image/jpeg';

        if ( $b64 === '' ) {
            status_header( 400 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Missing base64' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $bits = base64_decode( $b64, true );
        if ( $bits === false || strlen( $bits ) < 500 ) {
            status_header( 400 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Invalid base64 image data' ), JSON_UNESCAPED_UNICODE );
            exit;
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $upload = wp_upload_bits( $filename, null, $bits );
        if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => (string) ( $upload['error'] ?? 'Upload failed' ) ), JSON_UNESCAPED_UNICODE );
            exit;
        }

        $attach_id = wp_insert_attachment(
            array(
                'guid'           => $upload['url'],
                'post_mime_type' => $mime_type,
                'post_title'     => $title !== '' ? $title : preg_replace( '/\.[^.]+$/', '', $filename ),
                'post_content'   => '',
                'post_status'    => 'inherit',
            ),
            $upload['file']
        );
        if ( is_wp_error( $attach_id ) || ! $attach_id ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Failed to insert attachment' ), JSON_UNESCAPED_UNICODE );
            exit;
        }

        $attach_data = wp_generate_attachment_metadata( $attach_id, $upload['file'] );
        wp_update_attachment_metadata( $attach_id, $attach_data );
        if ( $alt !== '' ) {
            update_post_meta( $attach_id, '_wp_attachment_image_alt', $alt );
        }

        // Opcjonalnie zaktualizuj również tytuł i alt wskazanego załącznika źródłowego (np. 90717)
        if ( ! empty( $payload['update_source_id'] ) ) {
            $src_id = (int) $payload['update_source_id'];
            if ( $src_id > 0 && get_post_type( $src_id ) === 'attachment' ) {
                if ( $title !== '' ) {
                    wp_update_post( array( 'ID' => $src_id, 'post_title' => $title ) );
                }
                if ( $alt !== '' ) {
                    update_post_meta( $src_id, '_wp_attachment_image_alt', $alt );
                }
            }
        }

        status_header( 200 );
        echo wp_json_encode(
            array(
                'ok'            => true,
                'attachment_id' => (int) $attach_id,
                'url'           => wp_get_attachment_url( $attach_id ),
                'title'         => get_the_title( $attach_id ),
                'alt'           => get_post_meta( $attach_id, '_wp_attachment_image_alt', true ),
                'width'         => isset( $attach_data['width'] ) ? (int) $attach_data['width'] : 0,
                'height'        => isset( $attach_data['height'] ) ? (int) $attach_data['height'] : 0,
            ),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        );
        exit;
    }

    if ( $action === 'tab_migration_backup_audit' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        if ( ! function_exists( 'iz_tab_migration_backup_and_audit' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_tab_migration_backup_and_audit not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $res = iz_tab_migration_backup_and_audit();
        status_header( ! empty( $res['ok'] ) ? 200 : 500 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'tab_migration_remove_plugin' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        if ( ! function_exists( 'iz_tab_migration_remove_old_plugin' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_tab_migration_remove_old_plugin not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $res = iz_tab_migration_remove_old_plugin();
        status_header( ! empty( $res['ok'] ) ? 200 : 500 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'update_free_plugins' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        if ( ! function_exists( 'iz_tab_migration_update_free_plugins' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_tab_migration_update_free_plugins not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $res = iz_tab_migration_update_free_plugins();
        status_header( ! empty( $res['ok'] ) ? 200 : 500 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'complianz_audit' ) {
        if ( ! function_exists( 'iz_complianz_audit' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_complianz_audit not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        status_header( 200 );
        echo wp_json_encode( iz_complianz_audit(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'complianz_configure' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        if ( ! function_exists( 'iz_complianz_configure_bottom_bar' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_complianz_configure_bottom_bar not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $res = iz_complianz_configure_bottom_bar();
        status_header( ! empty( $res['ok'] ) ? 200 : 500 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'wc_backup_and_update' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        if ( ! function_exists( 'iz_wc_safe_backup_and_update' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_wc_safe_backup_and_update not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $res = iz_wc_safe_backup_and_update();
        status_header( ! empty( $res['ok'] ) ? 200 : 500 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'wp_core_backup_and_update' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        if ( ! function_exists( 'iz_wp_core_safe_backup_and_update' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_wp_core_safe_backup_and_update not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $res = iz_wp_core_safe_backup_and_update();
        status_header( ! empty( $res['ok'] ) ? 200 : 500 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'wp_core_check' ) {
        require_once ABSPATH . 'wp-admin/includes/update.php';
        delete_site_transient( 'update_core' );
        wp_version_check( array(), true );
        $t      = get_site_transient( 'update_core' );
        $offers = array();
        if ( is_object( $t ) && ! empty( $t->updates ) ) {
            foreach ( (array) $t->updates as $uo ) {
                $offers[] = array(
                    'response' => isset( $uo->response ) ? $uo->response : '',
                    'version'  => isset( $uo->version ) ? $uo->version : ( isset( $uo->current ) ? $uo->current : '' ),
                    'locale'   => isset( $uo->locale ) ? $uo->locale : '',
                );
            }
        }
        $disk = function_exists( 'iz_read_wp_version_from_disk' ) ? iz_read_wp_version_from_disk() : array();
        $trans = function_exists( 'wp_get_translation_updates' ) ? wp_get_translation_updates() : array();
        status_header( 200 );
        echo wp_json_encode(
            array(
                'ok'                 => true,
                'wp_version_runtime' => get_bloginfo( 'version' ),
                'wp_version_disk'    => $disk,
                'db_version_option'  => (int) get_option( 'db_version', 0 ),
                'offers'             => $offers,
                'pending_translations'=> is_array( $trans ) ? count( $trans ) : 0,
            ),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        );
        exit;
    }

    if ( $action === 'plugins_update_all_safe' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        if ( ! function_exists( 'iz_plugins_safe_backup_and_update_all' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_plugins_safe_backup_and_update_all not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $res = iz_plugins_safe_backup_and_update_all();
        status_header( ! empty( $res['ok'] ) ? 200 : 500 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'seo_upgrade_apply' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        if ( ! function_exists( 'iz_posts_ops_seo_upgrade_apply' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_posts_ops_seo_upgrade_apply not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $payload = json_decode( (string) file_get_contents( 'php://input' ), true );
        $dry_run = ( is_array( $payload ) && ! empty( $payload['dry_run'] ) );
        $res     = iz_posts_ops_seo_upgrade_apply( $dry_run );
        status_header( ! empty( $res['ok'] ) ? 200 : 400 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'full_seo_audit' ) {
        if ( ! function_exists( 'iz_posts_ops_full_seo_audit' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_posts_ops_full_seo_audit not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $res = iz_posts_ops_full_seo_audit();
        status_header( ! empty( $res['ok'] ) ? 200 : 403 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'seo_cron_diag' ) {
        if ( ! function_exists( 'iz_posts_ops_seo_cron_diag' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_posts_ops_seo_cron_diag not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $res = iz_posts_ops_seo_cron_diag();
        status_header( ! empty( $res['ok'] ) ? 200 : 403 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'posts_dates_audit' ) {
        if ( ! function_exists( 'iz_posts_ops_audit_dates' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_posts_ops_audit_dates not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $res = iz_posts_ops_audit_dates();
        status_header( ! empty( $res['ok'] ) ? 200 : 403 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'posts_dates_update' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        if ( ! function_exists( 'iz_posts_ops_update_dates' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_posts_ops_update_dates not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $payload = json_decode( (string) file_get_contents( 'php://input' ), true );
        $updates = ( is_array( $payload ) && ! empty( $payload['updates'] ) ) ? $payload['updates'] : array();
        $dry_run = ( is_array( $payload ) && ! empty( $payload['dry_run'] ) );
        $res     = iz_posts_ops_update_dates( $updates, $dry_run );
        status_header( ! empty( $res['ok'] ) ? 200 : 400 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    if ( $action === 'submit_indexing' ) {
        if ( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) !== 'POST' ) {
            status_header( 405 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'Method Not Allowed (use POST)' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        if ( ! function_exists( 'iz_posts_ops_submit_indexing' ) ) {
            status_header( 500 );
            echo wp_json_encode( array( 'ok' => false, 'error' => 'iz_posts_ops_submit_indexing not loaded' ), JSON_UNESCAPED_UNICODE );
            exit;
        }
        $payload     = json_decode( (string) file_get_contents( 'php://input' ), true );
        $urls        = ( is_array( $payload ) && ! empty( $payload['urls'] ) ) ? $payload['urls'] : array();
        $sitemap_url = ( is_array( $payload ) && ! empty( $payload['sitemap_url'] ) ) ? (string) $payload['sitemap_url'] : '';
        $res         = iz_posts_ops_submit_indexing( $urls, $sitemap_url );
        status_header( ! empty( $res['ok'] ) ? 200 : 400 );
        echo wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
        exit;
    }

    status_header( 400 );
    echo wp_json_encode( array( 'ok' => false, 'error' => 'Unknown action' ), JSON_UNESCAPED_UNICODE );
    exit;
}, 20 );
