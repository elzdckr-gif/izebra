<?php
/**
 * Serwerowy harmonogram publikacji SEO (10:00 guide, 13:00 local, 15:00 specialist, Europe/Warsaw).
 * Stan rotacji zapisywany wyłącznie w bazie WordPressa (wp_options: iz_seo_cron_state).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class IZ_SEO_Scheduler {

    const STATE_OPTION   = 'iz_seo_cron_state';
    const HISTORY_OPTION = 'iz_seo_cron_history';
    const LOCK_TRANSIENT = 'iz_seo_cron_running_lock';
    const TICK_TRANSIENT = 'iz_seo_cron_last_tick';
    const CRON_HOOK      = 'iz_seo_cron_heartbeat';

    public static function register() {
        add_action( self::CRON_HOOK, array( __CLASS__, 'handle_wp_cron_heartbeat' ) );
        add_action( 'init', array( __CLASS__, 'maybe_schedule_and_tick' ), 30 );
    }

    public static function get_warsaw_now() {
        return new \DateTimeImmutable( 'now', new \DateTimeZone( 'Europe/Warsaw' ) );
    }

    public static function get_daily_slots() {
        return array(
            array( 'time' => '10:00', 'slot' => 'guide' ),
            array( 'time' => '13:00', 'slot' => 'local' ),
            array( 'time' => '15:00', 'slot' => 'specialist' ),
        );
    }

    /**
     * Ładuje lub inicjalizuje stan rotacji z seo-automation/matrix.json do wp_options.
     */
    public static function get_state() {
        $state = get_option( self::STATE_OPTION, null );
        if ( is_array( $state ) && ! empty( $state['products'] ) && ! empty( $state['cities'] ) ) {
            return $state;
        }
        return self::seed_state_from_matrix( false );
    }

    public static function seed_state_from_matrix( $preserve_counters = true ) {
        $existing    = get_option( self::STATE_OPTION, array() );
        $matrix_path = ABSPATH . 'seo-automation/matrix.json';
        $matrix      = array();
        if ( file_exists( $matrix_path ) && is_readable( $matrix_path ) ) {
            $decoded = json_decode( (string) @file_get_contents( $matrix_path ), true );
            if ( is_array( $decoded ) ) {
                $matrix = $decoded;
            }
        }

        $rot = isset( $matrix['rotation_state'] ) && is_array( $matrix['rotation_state'] ) ? $matrix['rotation_state'] : array();
        $new_state = array(
            'products'                    => ! empty( $matrix['products'] ) ? $matrix['products'] : array(),
            'cities'                      => ! empty( $matrix['cities'] ) ? $matrix['cities'] : array(),
            'guide_topics'                => ! empty( $matrix['guide_topics'] ) ? $matrix['guide_topics'] : array(),
            'specialist_topics'           => ! empty( $matrix['specialist_topics'] ) ? $matrix['specialist_topics'] : array(),
            'next_product_index'          => isset( $rot['next_product_index'] ) ? (int) $rot['next_product_index'] : 0,
            'next_city_index'             => isset( $rot['next_city_index'] ) ? (int) $rot['next_city_index'] : 0,
            'next_guide_topic_index'      => isset( $rot['next_guide_topic_index'] ) ? (int) $rot['next_guide_topic_index'] : 0,
            'next_specialist_topic_index' => isset( $rot['next_specialist_topic_index'] ) ? (int) $rot['next_specialist_topic_index'] : 0,
            'next_layout_index'           => 0,
            'last_layout'                 => '',
            'published_log'               => ! empty( $matrix['published_log'] ) ? $matrix['published_log'] : array(),
            'daily_slots'                 => array(),
            'seeded_at'                   => self::get_warsaw_now()->format( 'Y-m-d H:i:s' ),
        );

        if ( $preserve_counters && is_array( $existing ) && ! empty( $existing ) ) {
            foreach ( array( 'next_product_index', 'next_city_index', 'next_guide_topic_index', 'next_specialist_topic_index', 'next_layout_index', 'last_layout', 'daily_slots' ) as $k ) {
                if ( isset( $existing[ $k ] ) ) {
                    $new_state[ $k ] = $existing[ $k ];
                }
            }
            if ( ! empty( $existing['published_log'] ) && is_array( $existing['published_log'] ) && count( $existing['published_log'] ) > count( $new_state['published_log'] ) ) {
                $new_state['published_log'] = $existing['published_log'];
            }
        }

        update_option( self::STATE_OPTION, $new_state, false );
        return $new_state;
    }

    /**
     * Rejestruje zdarzenie WP-Cron oraz co 5 minut w tle sprawdza czy nadszedł czas publikacji dzisiejszego slotu.
     */
    public static function maybe_schedule_and_tick() {
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event( time() + 120, 'hourly', self::CRON_HOOK );
        }

        if ( wp_doing_cron() || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || is_admin() ) {
            return;
        }
        if ( isset( $_GET['iz_auto_seo'] ) ) {
            return;
        }
        if ( false !== get_transient( self::TICK_TRANSIENT ) ) {
            return;
        }

        set_transient( self::TICK_TRANSIENT, time(), 300 );

        // Uruchom wyłącznie jeśli klucz Gemini jest skonfigurowany i istnieje zaległy slot na dziś.
        if ( IZ_SEO_Gemini::get_api_key() === '' ) {
            return;
        }
        $due_slot = self::find_next_due_slot();
        if ( $due_slot === '' ) {
            return;
        }

        $token = get_option( 'iz_seo_cron_internal_secret', '' );
        if ( $token === '' ) {
            $token = wp_generate_password( 32, false, false );
            update_option( 'iz_seo_cron_internal_secret', $token, false );
        }

        // Nieblokujący loopback na dedykowany proces PHP (0 ms wpływu na czas ładowania strony klienta).
        wp_remote_post(
            add_query_arg(
                array(
                    'iz_auto_seo'  => '1',
                    'action'       => 'run_cron_slot',
                    'slot'         => $due_slot,
                    'internal_key' => $token,
                ),
                home_url( '/' )
            ),
            array(
                'timeout'   => 2,
                'blocking'  => false,
                'sslverify' => false,
            )
        );
    }

    public static function handle_wp_cron_heartbeat() {
        if ( IZ_SEO_Gemini::get_api_key() === '' ) {
            return;
        }
        $due = self::find_next_due_slot();
        if ( $due !== '' ) {
            self::run_slot( $due, false );
        }
    }

    /**
     * Sprawdza w strefie Europe/Warsaw, który slot (guide/local/specialist) minął dzisiaj i jeszcze nie został opublikowany.
     */
    public static function find_next_due_slot() {
        $state     = self::get_state();
        $now       = self::get_warsaw_now();
        $today     = $now->format( 'Y-m-d' );
        $today_map = isset( $state['daily_slots'][ $today ] ) && is_array( $state['daily_slots'][ $today ] )
            ? $state['daily_slots'][ $today ]
            : array();

        if ( count( $today_map ) >= 3 ) {
            return '';
        }

        foreach ( self::get_daily_slots() as $def ) {
            $slot      = $def['slot'];
            $slot_time = new \DateTimeImmutable( $today . ' ' . $def['time'] . ':00', new \DateTimeZone( 'Europe/Warsaw' ) );
            if ( $now >= $slot_time && empty( $today_map[ $slot ] ) ) {
                return $slot;
            }
        }

        return '';
    }

    /**
     * Wybiera produkt, temat/miasto oraz kolejny układ A/B/C/D bez duplikacji i powtórzeń.
     */
    private static function pick_assignment( $slot, $state ) {
        $products = ! empty( $state['products'] ) ? $state['products'] : array();
        $cities   = ! empty( $state['cities'] ) ? $state['cities'] : array();
        $guides   = ! empty( $state['guide_topics'] ) ? $state['guide_topics'] : array();
        $specs    = ! empty( $state['specialist_topics'] ) ? $state['specialist_topics'] : array();
        $log      = ! empty( $state['published_log'] ) ? $state['published_log'] : array();

        $layouts    = array( 'A', 'B', 'C', 'D' );
        $layout_idx = isset( $state['next_layout_index'] ) ? (int) $state['next_layout_index'] : 0;
        $layout     = $layouts[ $layout_idx % count( $layouts ) ];
        if ( ! empty( $state['last_layout'] ) && $layout === $state['last_layout'] ) {
            $layout_idx = ( $layout_idx + 1 ) % count( $layouts );
            $layout     = $layouts[ $layout_idx ];
        }
        if ( $slot === 'local' && $layout === 'A' && $state['last_layout'] !== 'C' ) {
            $layout = 'C';
        }

        $p_idx = isset( $state['next_product_index'] ) ? (int) $state['next_product_index'] : 0;
        $product = ! empty( $products ) ? $products[ $p_idx % count( $products ) ] : array( 'slug' => 'wizytowka', 'name' => 'Wizytówki', 'url' => '/produkt/wizytowka/' );

        $city  = '';
        $topic = '';

        if ( $slot === 'guide' ) {
            $g_idx = isset( $state['next_guide_topic_index'] ) ? (int) $state['next_guide_topic_index'] : 0;
            if ( ! empty( $guides ) ) {
                $g_item = $guides[ $g_idx % count( $guides ) ];
                $topic  = (string) $g_item['topic'];
                if ( ! empty( $g_item['product_slug'] ) ) {
                    foreach ( $products as $p ) {
                        if ( $p['slug'] === $g_item['product_slug'] ) {
                            $product = $p;
                            break;
                        }
                    }
                }
            }
        } elseif ( $slot === 'local' ) {
            $used_pairs = array();
            foreach ( $log as $e ) {
                if ( ! empty( $e['product_slug'] ) && ! empty( $e['city'] ) ) {
                    $used_pairs[ $e['product_slug'] . '|' . $e['city'] ] = true;
                }
            }
            $c_idx = isset( $state['next_city_index'] ) ? (int) $state['next_city_index'] : 0;
            if ( ! empty( $cities ) ) {
                for ( $attempt = 0; $attempt < count( $cities ); $attempt++ ) {
                    $cand_city = (string) $cities[ ( $c_idx + $attempt ) % count( $cities ) ];
                    if ( empty( $used_pairs[ $product['slug'] . '|' . $cand_city ] ) ) {
                        $city = $cand_city;
                        break;
                    }
                }
                if ( $city === '' ) {
                    $city = (string) $cities[ $c_idx % count( $cities ) ];
                }
            }
            $topic = $product['name'] . ' z dostawą do miasta ' . $city;
        } else {
            $s_idx = isset( $state['next_specialist_topic_index'] ) ? (int) $state['next_specialist_topic_index'] : 0;
            if ( ! empty( $specs ) ) {
                $s_item = $specs[ $s_idx % count( $specs ) ];
                $topic  = (string) $s_item['topic'];
                if ( ! empty( $s_item['product_slug'] ) ) {
                    foreach ( $products as $p ) {
                        if ( $p['slug'] === $s_item['product_slug'] ) {
                            $product = $p;
                            break;
                        }
                    }
                }
            }
        }

        return array(
            'slot'    => $slot,
            'layout'  => $layout,
            'product' => $product,
            'city'    => $city,
            'topic'   => $topic,
        );
    }

    /**
     * Wykonuje pojedynczy przebieg slotu ('guide'|'local'|'specialist'|'auto').
     * Przy $dry_run = true weryfikuje przydział, Gemini Text API oraz Image/GD fallback BEZ publikacji wpisu.
     */
    public static function run_slot( $slot = 'auto', $dry_run = false ) {
        $now   = self::get_warsaw_now();
        $today = $now->format( 'Y-m-d' );

        if ( $slot === 'auto' || $slot === '' ) {
            $slot = self::find_next_due_slot();
            if ( $slot === '' ) {
                return array(
                    'ok'      => true,
                    'skipped' => true,
                    'reason'  => 'Wszystkie należne sloty na dzień ' . $today . ' są już wykonane lub jeszcze przed godziną startu.',
                );
            }
        }

        if ( ! in_array( $slot, array( 'guide', 'local', 'specialist' ), true ) ) {
            return array( 'ok' => false, 'error' => 'Nieznany slot: ' . $slot );
        }

        if ( ! $dry_run ) {
            if ( false !== get_transient( self::LOCK_TRANSIENT ) ) {
                return array( 'ok' => false, 'skipped' => true, 'reason' => 'Trwa już równoległe wykonanie innego slotu.' );
            }
            set_transient( self::LOCK_TRANSIENT, $slot . ':' . time(), 180 );
        }

        try {
            $state     = self::get_state();
            $today_map = isset( $state['daily_slots'][ $today ] ) && is_array( $state['daily_slots'][ $today ] )
                ? $state['daily_slots'][ $today ]
                : array();

            if ( ! $dry_run && ( ! empty( $today_map[ $slot ] ) || count( $today_map ) >= 3 ) ) {
                return array(
                    'ok'      => true,
                    'skipped' => true,
                    'reason'  => 'Slot ' . $slot . ' lub dzienny limit 3 wpisów został już wykorzystany (' . $today . ').',
                );
            }

            $assignment = self::pick_assignment( $slot, $state );
            $audit      = iz_auto_seo_build_audit_payload();

            if ( $dry_run ) {
                $diag = IZ_SEO_Gemini::run_diagnostics_test();
                return array(
                    'ok'         => ! empty( $diag['text_api']['ok'] ) && ( ! empty( $diag['image_api']['ok'] ) || ! empty( $diag['image_api']['fallback_gd_ready'] ) ),
                    'dry_run'    => true,
                    'slot'       => $slot,
                    'today'      => $today,
                    'assignment' => array(
                        'layout'  => $assignment['layout'],
                        'product' => $assignment['product']['slug'],
                        'city'    => $assignment['city'],
                        'topic'   => $assignment['topic'],
                    ),
                    'diagnostics' => $diag,
                );
            }

            // 1. Wygeneruj treść artykułu przez Gemini 2.5 Flash
            $article = IZ_SEO_Gemini::generate_article(
                array(
                    'slot'              => $slot,
                    'layout'            => $assignment['layout'],
                    'product'           => $assignment['product'],
                    'city'              => $assignment['city'],
                    'topic'             => $assignment['topic'],
                    'occupied_keywords' => $audit['occupied_keywords_normalized'],
                    'existing_posts'    => $audit['posts'],
                )
            );

            if ( empty( $article['ok'] ) ) {
                self::append_history( $slot, 'error', $article );
                return $article;
            }

            $slug         = sanitize_title( (string) $article['slug'] );
            $focus_kw     = sanitize_text_field( (string) $article['focus_keyword'] );
            $primary_norm = function_exists( 'mb_strtolower' ) ? mb_strtolower( $focus_kw, 'UTF-8' ) : strtolower( $focus_kw );

            if ( get_page_by_path( $slug, OBJECT, 'post' ) || in_array( $primary_norm, $audit['occupied_keywords_normalized'], true ) ) {
                $slug .= '-' . substr( md5( $today . $slot . wp_rand() ), 0, 5 );
            }

            // 2. Wygeneruj grafikę (Gemini Image API -> fallback PHP GD/Imagick)
            $img_res = IZ_SEO_Gemini::generate_featured_image(
                isset( $article['image_prompt'] ) ? (string) $article['image_prompt'] : '',
                array(
                    'title'     => (string) $article['post_title'],
                    'product'   => (string) $assignment['product']['name'],
                    'city'      => $assignment['city'] !== '' ? $assignment['city'] : 'Warszawa',
                    'company'   => ! empty( $article['image_company'] ) ? (string) $article['image_company'] : 'Studio Projektowe Nova',
                    'spec_line' => ! empty( $article['image_spec_line'] ) ? (string) $article['image_spec_line'] : 'Spad 4 mm | CMYK 300 DPI',
                    'slot'      => $slot,
                )
            );

            // 3. Zapisz wpis jako opublikowany + Rank Math SEO + grafika + linkowanie + indeksacja
            $post_id = wp_insert_post(
                array(
                    'post_title'    => sanitize_text_field( (string) $article['post_title'] ),
                    'post_name'     => $slug,
                    'post_content'  => (string) $article['content'],
                    'post_status'   => 'publish',
                    'post_type'     => 'post',
                    'post_author'   => 18,
                    'post_category' => array( 68, 1 ),
                ),
                true
            );

            if ( is_wp_error( $post_id ) ) {
                $err = array( 'ok' => false, 'error' => $post_id->get_error_message() );
                self::append_history( $slot, 'error', $err );
                return $err;
            }

            $attach_id = 0;
            if ( ! empty( $img_res['ok'] ) && ! empty( $img_res['base64'] ) ) {
                $attach_id = iz_auto_seo_import_featured_image(
                    $post_id,
                    $slug,
                    array(
                        'filename'  => $slug . '.jpg',
                        'base64'    => $img_res['base64'],
                        'alt'       => ! empty( $article['image_alt'] ) ? (string) $article['image_alt'] : (string) $article['post_title'],
                        'force_new' => true,
                    )
                );
            }

            $all_kws = $focus_kw;
            if ( ! empty( $article['additional_keywords'] ) && is_array( $article['additional_keywords'] ) ) {
                $all_kws .= ',' . implode( ',', array_map( 'sanitize_text_field', $article['additional_keywords'] ) );
            }

            update_post_meta( $post_id, 'rank_math_focus_keyword', $all_kws );
            if ( ! empty( $article['seo_title'] ) ) {
                update_post_meta( $post_id, 'rank_math_title', sanitize_text_field( (string) $article['seo_title'] ) );
            }
            if ( ! empty( $article['seo_desc'] ) ) {
                update_post_meta( $post_id, 'rank_math_description', sanitize_text_field( (string) $article['seo_desc'] ) );
            }
            update_post_meta( $post_id, 'rank_math_robots', array( 'index' ) );
            update_post_meta( $post_id, 'rank_math_rich_snippet', 'article' );
            update_post_meta( $post_id, 'rank_math_snippet_article_type', 'BlogPosting' );

            $created_posts = array(
                array(
                    'ID'            => (int) $post_id,
                    'post_title'    => sanitize_text_field( (string) $article['post_title'] ),
                    'slug'          => $slug,
                    'permalink'     => get_permalink( $post_id ),
                    'focus_keyword' => $all_kws,
                    'thumbnail_id'  => $attach_id,
                    'thumbnail_url' => $attach_id > 0 ? wp_get_attachment_url( $attach_id ) : '',
                    'related_match' => ! empty( $article['related_match'] ) ? (string) $article['related_match'] : '',
                ),
            );

            $updated_related = iz_auto_seo_apply_bidirectional_links( $created_posts );
            iz_auto_seo_flush_all_caches();
            $indexing = iz_auto_seo_notify_indexing( $created_posts );

            // 4. Zaktualizuj stan rotacji w bazie WordPressa (wp_options)
            $state['published_log'][] = array(
                'post_id'       => (int) $post_id,
                'slug'          => $slug,
                'product_slug'  => $assignment['product']['slug'],
                'city'          => $assignment['city'] !== '' ? $assignment['city'] : null,
                'focus_keyword' => $focus_kw,
                'type'          => $slot,
                'layout'        => $assignment['layout'],
                'image_source'  => isset( $img_res['source'] ) ? $img_res['source'] : 'none',
                'published_at'  => $now->format( 'Y-m-d H:i:s' ),
            );

            if ( ! empty( $state['products'] ) ) {
                $state['next_product_index'] = ( (int) $state['next_product_index'] + 1 ) % count( $state['products'] );
            }
            if ( $slot === 'guide' && ! empty( $state['guide_topics'] ) ) {
                $state['next_guide_topic_index'] = ( (int) $state['next_guide_topic_index'] + 1 ) % count( $state['guide_topics'] );
            } elseif ( $slot === 'local' && ! empty( $state['cities'] ) ) {
                $state['next_city_index'] = ( (int) $state['next_city_index'] + 1 ) % count( $state['cities'] );
            } elseif ( $slot === 'specialist' && ! empty( $state['specialist_topics'] ) ) {
                $state['next_specialist_topic_index'] = ( (int) $state['next_specialist_topic_index'] + 1 ) % count( $state['specialist_topics'] );
            }

            $state['last_layout']       = $assignment['layout'];
            $state['next_layout_index'] = ( (int) $state['next_layout_index'] + 1 ) % 4;

            if ( ! isset( $state['daily_slots'][ $today ] ) || ! is_array( $state['daily_slots'][ $today ] ) ) {
                $state['daily_slots'][ $today ] = array();
            }
            $state['daily_slots'][ $today ][ $slot ] = array(
                'post_id'      => (int) $post_id,
                'published_at' => $now->format( 'H:i:s' ),
                'layout'       => $assignment['layout'],
            );

            // Zachowaj tylko ostatnie 14 dni licznika dziennego, by opcja była lekka
            if ( count( $state['daily_slots'] ) > 14 ) {
                $state['daily_slots'] = array_slice( $state['daily_slots'], -14, 14, true );
            }

            update_option( self::STATE_OPTION, $state, false );

            $res = array(
                'ok'                  => true,
                'slot'                => $slot,
                'layout'              => $assignment['layout'],
                'post'                => $created_posts[0],
                'image_source'        => isset( $img_res['source'] ) ? $img_res['source'] : 'none',
                'gemini_image_error'  => isset( $img_res['gemini_image_error'] ) ? $img_res['gemini_image_error'] : '',
                'updated_related_ids' => $updated_related,
                'indexing'            => $indexing,
            );
            self::append_history( $slot, 'ok', $res );
            return $res;
        } finally {
            if ( ! $dry_run ) {
                delete_transient( self::LOCK_TRANSIENT );
            }
        }
    }

    private static function append_history( $slot, $status, $payload ) {
        $hist = get_option( self::HISTORY_OPTION, array() );
        if ( ! is_array( $hist ) ) {
            $hist = array();
        }
        $hist[] = array(
            'time'    => self::get_warsaw_now()->format( 'Y-m-d H:i:s' ),
            'slot'    => $slot,
            'status'  => $status,
            'post_id' => isset( $payload['post']['ID'] ) ? (int) $payload['post']['ID'] : 0,
            'url'     => isset( $payload['post']['permalink'] ) ? (string) $payload['post']['permalink'] : '',
            'img_src' => isset( $payload['image_source'] ) ? (string) $payload['image_source'] : '',
            'error'   => isset( $payload['error'] ) ? (string) $payload['error'] : '',
        );
        if ( count( $hist ) > 30 ) {
            $hist = array_slice( $hist, -30 );
        }
        update_option( self::HISTORY_OPTION, $hist, false );
    }
}
