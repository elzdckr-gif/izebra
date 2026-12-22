<?php
/**
 * Serwerowy harmonogram publikacji SEO (10:00 guide, 13:00 local, 15:00 specialist, Europe/Warsaw).
 * Stan rotacji zapisywany wyłącznie w bazie WordPressa (wp_options: iz_seo_cron_state).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class IZ_SEO_Scheduler {

    const STATE_OPTION    = 'iz_seo_cron_state';
    const HISTORY_OPTION  = 'iz_seo_cron_history';
    const LOCK_TRANSIENT  = 'iz_seo_cron_running_lock';
    const TICK_TRANSIENT  = 'iz_seo_cron_last_tick';
    const CRON_HOOK       = 'iz_seo_cron_heartbeat';
    const MATRIX_SYNC_VER = '20261208_70_30';

    private static $in_run_slot = false;
    private static $in_thumb_guard = false;

    public static function register() {
        add_action( self::CRON_HOOK, array( __CLASS__, 'handle_wp_cron_heartbeat' ) );
        add_action( 'init', array( __CLASS__, 'maybe_schedule_and_tick' ), 30 );
        add_action( 'wp_head', array( __CLASS__, 'output_faq_json_ld' ), 25 );
        add_action( 'transition_post_status', array( __CLASS__, 'ensure_published_post_thumbnail' ), 20, 3 );
        add_shortcode( 'iz_product_guides', array( __CLASS__, 'render_product_guides_shortcode' ) );
        add_action( 'woocommerce_after_single_product_summary', array( __CLASS__, 'render_product_guides_hook' ), 14 );
        add_action( 'woocommerce_after_single_product', array( __CLASS__, 'render_product_guides_hook' ), 10 );
    }

    /**
     * Bezpiecznik: przy publikacji dowolnego wpisu blogowego (WP Admin, REST API, WP-CLI, import)
     * sprawdza czy istnieje poprawny _thumbnail_id; jeśli brak, generuje i podpina grafikę .webp 1200x675
     * w brandingu iZebra z tytułem załącznika i alt zawierającym focus_keyword.
     */
    public static function ensure_published_post_thumbnail( $new_status, $old_status, $post ) {
        if ( self::$in_run_slot || self::$in_thumb_guard ) {
            return;
        }
        if ( $new_status !== 'publish' || ! ( $post instanceof \WP_Post ) || $post->post_type !== 'post' ) {
            return;
        }
        if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
            return;
        }
        $existing_tid = (int) get_post_thumbnail_id( $post->ID );
        if ( $existing_tid > 0 ) {
            $existing_file = get_attached_file( $existing_tid );
            if ( $existing_file && file_exists( $existing_file ) ) {
                return;
            }
        }
        if ( ! class_exists( 'IZ_SEO_Gemini' ) || ! function_exists( 'iz_auto_seo_import_featured_image' ) ) {
            return;
        }

        self::$in_thumb_guard = true;
        try {
            $slug = sanitize_title( (string) ( $post->post_name !== '' ? $post->post_name : $post->post_title ) );
            if ( $slug === '' ) {
                $slug = 'poradnik-dtp-' . (int) $post->ID;
            }
            $raw_kw   = (string) get_post_meta( $post->ID, 'rank_math_focus_keyword', true );
            $focus_kw = trim( (string) explode( ',', $raw_kw )[0] );
            $title    = sanitize_text_field( (string) $post->post_title );
            $alt_txt  = ( $focus_kw !== '' && stripos( self::normalize_polish_text( $title ), self::normalize_polish_text( $focus_kw ) ) === false )
                ? ( $focus_kw . ' – ' . $title )
                : $title;

            $gd_res = IZ_SEO_Gemini::generate_gd_mockup_base64(
                array(
                    'title'     => $title,
                    'product'   => $focus_kw !== '' ? $focus_kw : 'Poradnik DTP iZebra.pl',
                    'city'      => 'Warszawa',
                    'spec_line' => 'Spady 3 mm  •  Margines 8 mm  •  CMYK  •  Krzywe',
                )
            );
            if ( ! empty( $gd_res['ok'] ) && ! empty( $gd_res['base64'] ) ) {
                $ext = ! empty( $gd_res['ext'] ) ? sanitize_key( (string) $gd_res['ext'] ) : 'webp';
                iz_auto_seo_import_featured_image(
                    (int) $post->ID,
                    $slug,
                    array(
                        'filename'  => $slug . '.' . $ext,
                        'base64'    => $gd_res['base64'],
                        'title'     => $title,
                        'alt'       => $alt_txt,
                        'force_new' => true,
                    )
                );
            }
        } catch ( \Throwable $e ) {
            // Nie blokuj zapisu wpisu w razie błędu pobocznego
        } finally {
            self::$in_thumb_guard = false;
        }
    }

    public static function get_warsaw_now() {
        return new \DateTimeImmutable( 'now', new \DateTimeZone( 'Europe/Warsaw' ) );
    }

    /**
     * Harmonogram 2 wpisy dziennie (60 miesięcznie):
     * - 10:00 zawsze guide (poradnik)
     * - 15:00 naprzemiennie co drugi dzień: specialist <-> local
     */
    public static function get_daily_slots( $date_str = null ) {
        $today = $date_str ? (string) $date_str : self::get_warsaw_now()->format( 'Y-m-d' );
        $state = get_option( self::STATE_OPTION, array() );

        $afternoon = '';
        if ( ! empty( $state['daily_slots'][ $today ] ) && is_array( $state['daily_slots'][ $today ] ) ) {
            if ( ! empty( $state['daily_slots'][ $today ]['specialist'] ) ) {
                $afternoon = 'specialist';
            } elseif ( ! empty( $state['daily_slots'][ $today ]['local'] ) ) {
                $afternoon = 'local';
            }
        }
        if ( $afternoon === '' && ! empty( $state['last_afternoon_slot'] ) ) {
            $last_date = ! empty( $state['last_afternoon_date'] ) ? (string) $state['last_afternoon_date'] : '';
            if ( $last_date === $today ) {
                $afternoon = (string) $state['last_afternoon_slot'];
            } else {
                $afternoon = ( $state['last_afternoon_slot'] === 'specialist' ) ? 'local' : 'specialist';
            }
        }
        if ( $afternoon === '' ) {
            $day_num   = (int) floor( strtotime( $today . ' 12:00:00 UTC' ) / 86400 );
            $afternoon = ( $day_num % 2 === 0 ) ? 'specialist' : 'local';
        }

        return array(
            array( 'time' => '10:00', 'slot' => 'guide' ),
            array( 'time' => '15:00', 'slot' => $afternoon ),
        );
    }

    /**
     * Ładuje lub inicjalizuje stan rotacji z seo-automation/matrix.json do wp_options,
     * automatycznie synchronizując pule tematów/miast bez utraty historii i liczników.
     */
    public static function get_state() {
        $state = get_option( self::STATE_OPTION, null );
        if (
            is_array( $state )
            && ! empty( $state['products'] )
            && ! empty( $state['top_b2b_cities'] )
            && isset( $state['matrix_sync_ver'] )
            && $state['matrix_sync_ver'] === self::MATRIX_SYNC_VER
        ) {
            return $state;
        }
        return self::seed_state_from_matrix( true );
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

        $rot       = isset( $matrix['rotation_state'] ) && is_array( $matrix['rotation_state'] ) ? $matrix['rotation_state'] : array();
        $top_cities = ! empty( $matrix['top_b2b_cities'] ) ? $matrix['top_b2b_cities'] : ( ! empty( $matrix['cities'] ) ? array_slice( $matrix['cities'], 0, 18 ) : array() );
        $new_state = array(
            'matrix_sync_ver'             => self::MATRIX_SYNC_VER,
            'products'                    => ! empty( $matrix['products'] ) ? $matrix['products'] : array(),
            'cities'                      => ! empty( $matrix['cities'] ) ? $matrix['cities'] : $top_cities,
            'top_b2b_cities'              => $top_cities,
            'guide_topics'                => ! empty( $matrix['guide_topics'] ) ? $matrix['guide_topics'] : array(),
            'specialist_topics'           => ! empty( $matrix['specialist_topics'] ) ? $matrix['specialist_topics'] : array(),
            'next_product_index'          => isset( $rot['next_product_index'] ) ? (int) $rot['next_product_index'] : 0,
            'next_weight_index'           => 0,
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
            foreach ( array( 'next_product_index', 'next_weight_index', 'next_city_index', 'next_guide_topic_index', 'next_specialist_topic_index', 'next_layout_index', 'last_layout', 'last_afternoon_slot', 'last_afternoon_date', 'daily_slots' ) as $k ) {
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
            if ( false === get_transient( 'iz_seo_cron_missing_key_logged' ) ) {
                set_transient( 'iz_seo_cron_missing_key_logged', time(), 6 * HOUR_IN_SECONDS );
                self::append_history(
                    'auto',
                    'error',
                    array( 'error' => 'Brak klucza GEMINI_API_KEY — zapisz klucz w WP Admin (Ustawienia -> Kreator wizytówek AI) lub przez save_server_config.' )
                );
            }
            return;
        }
        delete_transient( 'iz_seo_cron_missing_key_logged' );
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

        if ( count( $today_map ) >= 2 ) {
            return '';
        }

        foreach ( self::get_daily_slots( $today ) as $def ) {
            $slot      = $def['slot'];
            $slot_time = new \DateTimeImmutable( $today . ' ' . $def['time'] . ':00', new \DateTimeZone( 'Europe/Warsaw' ) );
            if ( $now >= $slot_time && empty( $today_map[ $slot ] ) ) {
                return $slot;
            }
        }

        return '';
    }

    /**
     * Normalizuje polski tekst (małe litery bez znaków diakrytycznych i interpunkcji).
     */
    public static function normalize_polish_text( $text ) {
        $s = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
        $s = strtr(
            $s,
            array(
                'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
            )
        );
        $s = preg_replace( '/[^a-z0-9\s]+/u', ' ', $s );
        return trim( (string) preg_replace( '/\s+/', ' ', $s ) );
    }

    /**
     * Wyciąga znormalizowane rdzenie słów (lekki stemmer języka polskiego do wykrywania duplikatów odmian).
     */
    public static function extract_polish_stems( $text ) {
        $norm = self::normalize_polish_text( $text );
        if ( $norm === '' ) {
            return array();
        }
        $stop = array(
            'w', 'z', 'do', 'na', 'i', 'lub', 'czy', 'dla', 'jak', 'jaki', 'jaka', 'jakie', 'jakich', 'jakim',
            'co', 'czym', 'od', 'po', 'pod', 'przy', 'ze', 'we', 'o', 'u', 'sie', 'oraz', 'albo', 'jest', 'sa',
            'nad', 'przed', 'za', 'aby', 'byl', 'byc', 'ktore', 'ktory', 'ktora', 'dlaczego', 'kiedy', 'gdzie',
            'ile', 'izebra', 'pl', 'drukarnia', 'drukarni', 'twoja', 'swoja', 'przez',
        );
        $stems = array();
        foreach ( explode( ' ', $norm ) as $tok ) {
            if ( strlen( $tok ) < 3 || in_array( $tok, $stop, true ) ) {
                continue;
            }
            $s = $tok;
            if ( strlen( $s ) >= 7 ) {
                $s = preg_replace( '/(ach|ami|owi|ego|emu|ych|ymi|cie|nie|owa|owe|owy)$/', '', $s );
            }
            if ( strlen( $s ) >= 6 ) {
                $s = preg_replace( '/(ow|om|em|ej|ie)$/', '', $s );
            }
            if ( strlen( $s ) >= 5 ) {
                $s = preg_replace( '/(a|e|i|o|u|y)$/', '', $s );
            }
            // Ujednolicenie końcówek typu wizytówek/wizytówce -> wizytowk, ulotek/ulotce -> ulotk
            $s = preg_replace( '/(ek|ce)$/', 'k', $s );
            if ( strlen( $s ) >= 3 ) {
                $stems[ $s ] = true;
            }
        }
        $keys = array_keys( $stems );
        sort( $keys );
        return $keys;
    }

    public static function stems_jaccard( $stems_a, $stems_b ) {
        if ( empty( $stems_a ) || empty( $stems_b ) ) {
            return 0.0;
        }
        $inter = count( array_intersect( $stems_a, $stems_b ) );
        if ( $inter === 0 ) {
            return 0.0;
        }
        $union = count( array_unique( array_merge( $stems_a, $stems_b ) ) );
        return $union > 0 ? ( $inter / $union ) : 0.0;
    }

    public static function is_stem_collision( $stems_a, $stems_b, $threshold = 0.70 ) {
        if ( empty( $stems_a ) || empty( $stems_b ) ) {
            return false;
        }
        $inter = count( array_intersect( $stems_a, $stems_b ) );
        if ( $inter === 0 ) {
            return false;
        }
        $jaccard = self::stems_jaccard( $stems_a, $stems_b );
        $overlap = $inter / min( count( $stems_a ), count( $stems_b ) );
        if ( $jaccard >= $threshold ) {
            return true;
        }
        if ( $inter >= 3 && $overlap >= 0.75 ) {
            return true;
        }
        return ( count( $stems_a ) <= count( $stems_b ) && count( array_diff( $stems_a, $stems_b ) ) === 0 );
    }

    /**
     * Buduje listę głównych fraz transakcyjnych produktów WooCommerce zakazanych jako focus_keyword na blogu.
     */
    public static function build_forbidden_product_terms( $audit, $matrix_products ) {
        $terms = array();
        $add   = function( $t ) use ( &$terms ) {
            $norm = self::normalize_polish_text( $t );
            if ( $norm !== '' ) {
                $terms[ $norm ] = true;
            }
        };

        if ( ! empty( $audit['products'] ) && is_array( $audit['products'] ) ) {
            foreach ( $audit['products'] as $pr ) {
                if ( ! empty( $pr['post_title'] ) ) {
                    $title = (string) $pr['post_title'];
                    $add( $title );
                    $add( 'druk ' . $title );
                    $add( 'tanie ' . $title );
                    $add( 'zamow ' . $title );
                    $add( $title . ' online' );
                    $add( $title . ' cena' );
                    $add( $title . ' cennik' );
                }
                if ( ! empty( $pr['post_name'] ) ) {
                    $add( str_replace( '-', ' ', (string) $pr['post_name'] ) );
                }
                if ( ! empty( $pr['focus_keyword'] ) ) {
                    foreach ( explode( ',', (string) $pr['focus_keyword'] ) as $part ) {
                        $add( $part );
                    }
                }
            }
        }

        foreach ( (array) $matrix_products as $mp ) {
            if ( ! empty( $mp['name'] ) ) {
                $name = (string) $mp['name'];
                $add( $name );
                $add( 'druk ' . $name );
                $add( $name . ' online' );
                $add( $name . ' cena' );
            }
            if ( ! empty( $mp['slug'] ) ) {
                $add( str_replace( '-', ' ', (string) $mp['slug'] ) );
            }
        }

        // Jawne frazy sprzedażowe głównych kategorii
        foreach ( array( 'wizytowki', 'druk wizytowek', 'wizytowki express', 'wizytowki online', 'ulotki', 'druk ulotek', 'ulotki express', 'ulotki reklamowe', 'naklejki', 'banery reklamowe', 'plakaty', 'plakaty express', 'dyplomy a4', 'teczki ofertowe', 'kalendarze', 'papier firmowy', 'koperty firmowe', 'bilety perforowane' ) as $base_t ) {
            $add( $base_t );
        }

        return array_keys( $terms );
    }

    /**
     * Weryfikuje kandydującą frazę kluczową i tytuł przeciwko produktom WooCommerce oraz wszystkim opublikowanym wpisom (rdzenie + exact).
     */
    public static function check_cannibalization( $candidate_kw, $candidate_title, $audit, $matrix_products = array() ) {
        $kw_norm    = self::normalize_polish_text( $candidate_kw );
        $kw_stems   = self::extract_polish_stems( $candidate_kw );
        $title_stems = self::extract_polish_stems( $candidate_title );

        if ( $kw_norm === '' || count( $kw_stems ) < 2 ) {
            return array(
                'ok'     => false,
                'reason' => 'Fraza kluczowa "' . $candidate_kw . '" jest zbyt ogólna lub za krótka (wymagany long-tail >= 2 unikalne rdzenie, najlepiej 4-6 słów).',
            );
        }

        // 1. Twarda blokada głównych fraz transakcyjnych produktów WooCommerce
        $forbidden_prod = self::build_forbidden_product_terms( $audit, $matrix_products );
        if ( in_array( $kw_norm, $forbidden_prod, true ) ) {
            return array(
                'ok'     => false,
                'reason' => 'Kanibalizacja karty produktu: "' . $candidate_kw . '" jest chronioną frazą transakcyjną sklepu.',
            );
        }
        foreach ( $forbidden_prod as $fp ) {
            $fp_stems = self::extract_polish_stems( $fp );
            if ( ! empty( $fp_stems ) && count( $kw_stems ) <= count( $fp_stems ) && count( array_diff( $kw_stems, $fp_stems ) ) === 0 ) {
                return array(
                    'ok'     => false,
                    'reason' => 'Kanibalizacja karty produktu (zbieżne rdzenie z frazą sprzedażową "' . $fp . '").',
                );
            }
        }

        // 2. Dokładne dopasowanie z Rank Math wszystkich typów treści (post, page, product)
        $occupied = ! empty( $audit['occupied_keywords_normalized'] ) ? (array) $audit['occupied_keywords_normalized'] : array();
        foreach ( $occupied as $occ ) {
            if ( self::normalize_polish_text( $occ ) === $kw_norm ) {
                return array(
                    'ok'     => false,
                    'reason' => 'Fraza "' . $candidate_kw . '" jest już zajęta w rank_math_focus_keyword: "' . $occ . '".',
                );
            }
        }

        // 3. Podobieństwo rdzeni słów przeciwko wszystkim opublikowanym wpisom (tytuł + focus_keyword) i stronom/produktom
        if ( ! empty( $audit['rank_math_focus_keywords'] ) && is_array( $audit['rank_math_focus_keywords'] ) ) {
            foreach ( $audit['rank_math_focus_keywords'] as $rm ) {
                $rm_parts = explode( ',', (string) $rm['focus_keyword'] );
                foreach ( $rm_parts as $part ) {
                    $p_stems = self::extract_polish_stems( $part );
                    if ( empty( $p_stems ) ) {
                        continue;
                    }
                    $sim = self::stems_jaccard( $kw_stems, $p_stems );
                    if ( self::is_stem_collision( $kw_stems, $p_stems, 0.70 ) ) {
                        return array(
                            'ok'     => false,
                            'reason' => sprintf(
                                'Kanibalizacja rdzeni fraz z istniejącym %s #%d ("%s" / kw: "%s", podobieństwo %.0f%%).',
                                (string) $rm['post_type'],
                                (int) $rm['ID'],
                                (string) $rm['post_title'],
                                trim( (string) $part ),
                                $sim * 100
                            ),
                        );
                    }
                }
            }
        }

        if ( ! empty( $audit['posts'] ) && is_array( $audit['posts'] ) ) {
            foreach ( $audit['posts'] as $ep ) {
                $ep_title_stems = self::extract_polish_stems( (string) $ep['post_title'] );
                $sim_title      = self::stems_jaccard( $title_stems, $ep_title_stems );
                $sim_kw_title   = self::stems_jaccard( $kw_stems, $ep_title_stems );
                if ( self::is_stem_collision( $title_stems, $ep_title_stems, 0.70 ) || self::is_stem_collision( $kw_stems, $ep_title_stems, 0.72 ) ) {
                    return array(
                        'ok'     => false,
                        'reason' => sprintf(
                            'Zbyt duże podobieństwo intencji/tytułu do opublikowanego wpisu #%d ("%s", podobieństwo %.0f%%).',
                            (int) $ep['ID'],
                            (string) $ep['post_title'],
                            max( $sim_title, $sim_kw_title ) * 100
                        ),
                    );
                }
            }
        }

        return array( 'ok' => true, 'reason' => '' );
    }

    /**
     * Cykl wagowy 70% / 30%:
     * - 70% artykułów (7 na 10) dotyczy flagowych wizytówek ('wizytowka' / 'wizytowki-expres'),
     * - 30% artykułów (3 na 10) przypada na ofertę uzupełniającą ('ulotki', 'naklejki', 'dyplomya4').
     */
    public static function get_weighted_product_cycle( $slot = 'guide' ) {
        if ( $slot === 'local' ) {
            return array(
                'wizytowki-expres',
                'wizytowka',
                'wizytowki-expres',
                'ulotki',
                'wizytowka',
                'wizytowki-expres',
                'naklejki',
                'wizytowka',
                'wizytowki-expres',
                'dyplomya4',
            );
        }
        return array(
            'wizytowka',
            'wizytowka',
            'ulotki',
            'wizytowki-expres',
            'wizytowka',
            'naklejki',
            'wizytowka',
            'wizytowki-expres',
            'dyplomya4',
            'wizytowka',
        );
    }

    public static function pick_weighted_product( $products, $weight_idx, $slot ) {
        $cycle       = self::get_weighted_product_cycle( $slot );
        $target_slug = $cycle[ ( (int) $weight_idx ) % count( $cycle ) ];
        foreach ( (array) $products as $p ) {
            if ( isset( $p['slug'] ) && $p['slug'] === $target_slug ) {
                return $p;
            }
        }
        return ! empty( $products ) ? $products[0] : array( 'slug' => 'wizytowka', 'name' => 'Wizytówki', 'url' => '/produkt/wizytowka/' );
    }

    /**
     * Wybiera produkt (z priorytetem 70% dla wizytówek), temat/miasto (top 18 B2B) oraz kolejny układ A/B/C/D bez duplikacji.
     */
    public static function pick_assignment( $slot, $state, $audit = null ) {
        $products = ! empty( $state['products'] ) ? $state['products'] : array();
        $cities   = ! empty( $state['top_b2b_cities'] ) ? $state['top_b2b_cities'] : ( ! empty( $state['cities'] ) ? array_slice( $state['cities'], 0, 18 ) : array() );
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

        $w_idx   = isset( $state['next_weight_index'] ) ? (int) $state['next_weight_index'] : 0;
        $product = self::pick_weighted_product( $products, $w_idx, $slot );
        $is_wiz  = in_array( $product['slug'], array( 'wizytowka', 'wizytowki-expres' ), true );

        $city  = '';
        $topic = '';

        if ( $slot === 'guide' || $slot === 'specialist' ) {
            $pool    = ( $slot === 'guide' ) ? $guides : $specs;
            $idx_key = ( $slot === 'guide' ) ? 'next_guide_topic_index' : 'next_specialist_topic_index';
            $t_idx   = isset( $state[ $idx_key ] ) ? (int) $state[ $idx_key ] : 0;

            $chosen = null;
            if ( ! empty( $pool ) ) {
                // 1. Szukaj wolnego tematu dokładnie dla wybranego produktu z cyklu 70/30 (lub grupy wizytówek)
                for ( $attempt = 0; $attempt < count( $pool ); $attempt++ ) {
                    $cand      = $pool[ ( $t_idx + $attempt ) % count( $pool ) ];
                    $cand_slug = isset( $cand['product_slug'] ) ? (string) $cand['product_slug'] : '';
                    $match_prd = ( $cand_slug === $product['slug'] ) || ( $is_wiz && in_array( $cand_slug, array( 'wizytowka', 'wizytowki-expres' ), true ) );
                    if ( ! $match_prd ) {
                        continue;
                    }
                    $chk = $audit ? self::check_cannibalization( (string) $cand['topic'], (string) $cand['topic'], $audit, $products ) : array( 'ok' => true );
                    if ( ! empty( $chk['ok'] ) ) {
                        $chosen = $cand;
                        break;
                    }
                }
            }

            if ( $chosen ) {
                $topic = (string) $chosen['topic'];
                if ( ! empty( $chosen['product_slug'] ) ) {
                    foreach ( $products as $p ) {
                        if ( $p['slug'] === $chosen['product_slug'] ) {
                            $product = $p;
                            break;
                        }
                    }
                }
            } else {
                // Fallback dla zachowania proporcji 70/30 po wyczerpaniu statycznych tematów z puli
                $industries = array(
                    'branża nieruchomości i agencje deweloperskie',
                    'gabinet stomatologiczny i przychodnia prywatna',
                    'serwis samochodowy, detailing i motoryzacja',
                    'architekt wnętrz i biuro projektowe',
                    'fotograf ślubny, eventy i agencja kreatywna',
                    'trener personalny, dietetyk i studio fitness',
                    'firma budowlana, instalator i usługi remontowe',
                );
                $ind   = $industries[ $w_idx % count( $industries ) ];
                $topic = ( $slot === 'specialist' )
                    ? ( $product['name'] . ' — zaawansowane wymagania DTP, spady 4 mm i dobór uszlachetnienia dla branży: ' . $ind )
                    : ( $product['name'] . ' dla branży (' . $ind . ') — praktyczny poradnik projektowania i przygotowania pliku PDF' );
            }
        } else {
            // SLOT LOCAL: ekspresowa dostawa dla topowych miast B2B (ze szczególnym akcentem na wizytówki express)
            $used_pairs = array();
            foreach ( $log as $e ) {
                if ( ! empty( $e['product_slug'] ) && ! empty( $e['city'] ) ) {
                    $used_pairs[ $e['product_slug'] . '|' . self::normalize_polish_text( (string) $e['city'] ) ] = true;
                }
            }
            $existing_posts_norm = array();
            if ( ! empty( $audit['posts'] ) && is_array( $audit['posts'] ) ) {
                foreach ( $audit['posts'] as $ep ) {
                    $existing_posts_norm[] = self::normalize_polish_text( $ep['post_title'] . ' ' . $ep['focus_keyword'] );
                }
            }
            $c_idx = isset( $state['next_city_index'] ) ? (int) $state['next_city_index'] : 0;
            if ( ! empty( $cities ) ) {
                $prod_stems = self::extract_polish_stems( (string) $product['name'] );
                for ( $attempt = 0; $attempt < count( $cities ); $attempt++ ) {
                    $cand_city = (string) $cities[ ( $c_idx + $attempt ) % count( $cities ) ];
                    $city_norm = self::normalize_polish_text( $cand_city );
                    if ( ! empty( $used_pairs[ $product['slug'] . '|' . $city_norm ] ) ) {
                        continue;
                    }
                    $city_stems = self::extract_polish_stems( $cand_city );
                    $db_dup     = false;
                    foreach ( $existing_posts_norm as $ep_str ) {
                        $ep_stems = self::extract_polish_stems( $ep_str );
                        if ( ! empty( $city_stems ) && count( array_intersect( $city_stems, $ep_stems ) ) > 0 && count( array_intersect( $prod_stems, $ep_stems ) ) > 0 ) {
                            $db_dup = true;
                            break;
                        }
                    }
                    if ( ! $db_dup ) {
                        $city = $cand_city;
                        break;
                    }
                }
                if ( $city === '' ) {
                    $city = (string) $cities[ $c_idx % count( $cities ) ];
                }
            }
            $topic = $product['name'] . ' z ekspresową dostawą InPost/DPD dla firm w mieście ' . $city;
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

            if ( ! $dry_run && ( ! empty( $today_map[ $slot ] ) || count( $today_map ) >= 2 ) ) {
                return array(
                    'ok'      => true,
                    'skipped' => true,
                    'reason'  => 'Slot ' . $slot . ' lub dzienny limit 2 wpisów został już wykorzystany (' . $today . ').',
                );
            }

            $audit         = iz_auto_seo_build_audit_payload();
            $wc_ctx        = self::collect_dynamic_wc_context();
            $assignment    = self::pick_assignment( $slot, $state, $audit );
            $products      = ! empty( $state['products'] ) ? $state['products'] : array();
            $forbidden     = self::build_forbidden_product_terms( $audit, $products );
            $cluster_posts = self::find_cluster_posts( $assignment['product'], $audit, $state, 0, 4 );
            $cross_sell    = self::get_cross_sell_products( $assignment['product'], $products );
            $ac_ideas      = self::get_filtered_autocomplete_ideas( $assignment['product'], $assignment['city'], $audit, $products );

            if ( $dry_run ) {
                $diag         = IZ_SEO_Gemini::run_diagnostics_test( false );
                $key_ready    = ! empty( $diag['key_configured'] );
                $preview_art  = null;
                $live_gen_ok  = false;
                $live_gen_err = '';

                if ( $key_ready && ! empty( $diag['text_api']['ok'] ) ) {
                    $gen = IZ_SEO_Gemini::generate_article(
                        array(
                            'slot'                    => $slot,
                            'layout'                  => $assignment['layout'],
                            'product'                 => $assignment['product'],
                            'city'                    => $assignment['city'],
                            'topic'                   => $assignment['topic'],
                            'occupied_keywords'       => $audit['occupied_keywords_normalized'],
                            'existing_posts'          => $audit['posts'],
                            'cluster_posts'           => $cluster_posts,
                            'cross_sell_products'     => $cross_sell,
                            'wc_products'             => $wc_ctx['wc_products'],
                            'priority_new_products'   => $wc_ctx['priority_new_products'],
                            'product_categories'      => $wc_ctx['product_categories'],
                            'autocomplete_ideas'      => $ac_ideas,
                            'forbidden_product_terms' => $forbidden,
                            'rejected_reason'         => '',
                        )
                    );
                    if ( ! empty( $gen['ok'] ) ) {
                        $preview_art = $gen;
                        $live_gen_ok = true;
                    } else {
                        $live_gen_err = isset( $gen['error'] ) ? (string) $gen['error'] : 'Nieznany błąd Gemini API';
                    }
                }

                // Jeśli brak aktywnego klucza Gemini na serwerze, zbuduj podgląd strukturalny na bazie realnego kontekstu WP (bez zapisu do bazy)
                if ( ! is_array( $preview_art ) ) {
                    $p_name    = (string) $assignment['product']['name'];
                    $p_url     = 'https://izebra.pl/' . ltrim( (string) $assignment['product']['url'], '/' );
                    $cs_item   = ! empty( $wc_ctx['priority_new_products'] ) ? $wc_ctx['priority_new_products'][0] : ( ! empty( $cross_sell ) ? array( 'title' => $cross_sell[0]['name'], 'url' => 'https://izebra.pl' . $cross_sell[0]['url'] ) : array( 'title' => 'Ulotki', 'url' => 'https://izebra.pl/produkt/ulotki/' ) );
                    $blog_l1   = ! empty( $cluster_posts[0] ) ? $cluster_posts[0] : ( ! empty( $audit['posts'][0] ) ? $audit['posts'][0] : null );
                    $blog_l2   = ! empty( $cluster_posts[1] ) ? $cluster_posts[1] : ( ! empty( $audit['posts'][1] ) ? $audit['posts'][1] : null );
                    $blog_html = '';
                    if ( $blog_l1 ) {
                        $blog_html .= ' Warto porównać ten etap z poradnikiem <a href="' . esc_url( $blog_l1['permalink'] ) . '">' . esc_html( $blog_l1['post_title'] ) . '</a>.';
                    }
                    if ( $blog_l2 ) {
                        $blog_html .= ' Dodatkowe wskazówki DTP opisaliśmy w artykule <a href="' . esc_url( $blog_l2['permalink'] ) . '">' . esc_html( $blog_l2['post_title'] ) . '</a>.';
                    }
                    $sample_html = '<p>Przygotowanie pliku produkcyjnego decyduje o ostrości druku i braku opóźnień — zanim wyślesz projekt, <a href="' . esc_url( $p_url ) . '">skonfiguruj ' . esc_html( mb_strtolower( $p_name, 'UTF-8' ) ) . ' na papierze kredowym 350g w iZebra.pl</a>.' . $blog_html . '</p>'
                        . '<h2>Jak przygotować plik PDF do druku bez odrzuceń DTP?</h2>'
                        . '<p>Sprawdź spady 3–4 mm, przestrzeń barwną CMYK, rozdzielczość 300 DPI oraz zamianę fontów na krzywe. Do pakietu firmowego możesz od razu dobrać <a href="' . esc_url( $cs_item['url'] ) . '">zamówienie produktu ' . esc_html( mb_strtolower( (string) $cs_item['title'], 'UTF-8' ) ) . ' online w iZebra.pl</a>.</p>'
                        . '<table><thead><tr><th>Parametr</th><th>Standard (2-3 dni)</th><th>Express 24h (do 12:00)</th></tr></thead><tbody><tr><td>Spady / Margines</td><td>4 mm / do 8 mm</td><td>4 mm / do 8 mm</td></tr><tr><td>Kolor / Rozdzielczość</td><td>CMYK / 300 DPI</td><td>CMYK / 300 DPI</td></tr></tbody></table>'
                        . '<div class="iz-dtp-checklist"><h3>Checklista przygotowania pliku do druku</h3><ul><li>CMYK 300 DPI</li><li>Czcionki zamienione na krzywe</li><li>Spady 3–4 mm i margines bezpieczny do 8 mm</li></ul></div>'
                        . '<h2>Najczęstsze pytania (FAQ)</h2>'
                        . '<h3>Jakie spady ustawić przed eksportem PDF?</h3><p>Zalecamy 4 mm spadu na każdą stronę oraz bezpieczny margines wewnętrzny 3–8 mm od linii cięcia.</p>'
                        . '<h3>Czy muszę zamienić czcionki na krzywe?</h3><p>Tak — zamiana fontów na krzywe (outlines) w CMYK eliminuje ryzyko podmiany kroju pisma.</p>'
                        . '<h3>Kiedy przesyłka Express wyjdzie tego samego dnia?</h3><p>Przy zamówieniu i akceptacji pliku do godz. 12:00 wysyłka kurierem DPD lub do Paczkomatu InPost realizowana jest tego samego dnia roboczego.</p>';

                    $preview_art = array(
                        'ok'            => true,
                        'model_used'    => 'structural-preview-no-api-key',
                        'post_title'    => $assignment['topic'],
                        'slug'          => sanitize_title( $assignment['topic'] ),
                        'focus_keyword' => self::normalize_polish_text( $assignment['product']['name'] . ' przygotowanie pliku dtp' ),
                        'seo_title'     => mb_substr( $assignment['topic'], 0, 48, 'UTF-8' ) . ' | iZebra.pl',
                        'seo_desc'      => 'Sprawdź jak przygotować plik CMYK 300 DPI ze spadem 4 mm i zamówić druk online z dostawą DPD i InPost w drukarni iZebra.pl.',
                        'faq'           => array(
                            array( 'question' => 'Jakie spady ustawić przed eksportem PDF?', 'answer' => 'Zalecamy 4 mm spadu na każdą stronę oraz bezpieczny margines wewnętrzny 3–8 mm od linii cięcia.' ),
                            array( 'question' => 'Czy muszę zamienić czcionki na krzywe?', 'answer' => 'Tak — zamiana fontów na krzywe (outlines) w CMYK eliminuje ryzyko podmiany kroju pisma.' ),
                            array( 'question' => 'Kiedy przesyłka Express wyjdzie tego samego dnia?', 'answer' => 'Przy zamówieniu i akceptacji pliku do godz. 12:00 wysyłka kurierem DPD lub do Paczkomatu InPost realizowana jest tego samego dnia roboczego.' ),
                        ),
                        'content'       => $sample_html,
                    );
                }

                $preview_content = self::finalize_article_html( (string) $preview_art['content'], $assignment['product'], $cluster_posts );
                $preview_art['content'] = $preview_content;
                $preview_faq     = self::extract_faq_items( $preview_art );
                $structure       = self::analyze_content_structure( $preview_content );
                $qg_preview      = self::validate_article_quality( $preview_art, $assignment['product'], $preview_faq, $slot );
                $preview_url     = home_url( '/' . sanitize_title( (string) $preview_art['slug'] ) . '/' );
                $retro_preview   = self::apply_retroactive_internal_links(
                    0,
                    (string) $preview_art['post_title'],
                    $preview_url,
                    (string) $preview_art['focus_keyword'],
                    (string) $assignment['product']['slug'],
                    true
                );
                $schema_preview  = self::build_post_schema_graph(
                    0,
                    array(
                        'title'       => (string) $preview_art['post_title'],
                        'url'         => $preview_url,
                        'description' => isset( $preview_art['seo_desc'] ) ? (string) $preview_art['seo_desc'] : '',
                        'keywords'    => isset( $preview_art['focus_keyword'] ) ? (string) $preview_art['focus_keyword'] : '',
                        'faq_items'   => $preview_faq,
                    )
                );

                return array(
                    'ok'                            => $live_gen_ok ? ! empty( $qg_preview['ok'] ) : true,
                    'dry_run'                       => true,
                    'gemini_live_generated'         => $live_gen_ok,
                    'gemini_model_used'             => isset( $preview_art['model_used'] ) ? (string) $preview_art['model_used'] : '',
                    'gemini_configured_models'      => IZ_SEO_Gemini::get_text_models(),
                    'gemini_note'                   => $live_gen_ok
                        ? 'Wygenerowano pełny szkic przez Gemini Flash API (bez zapisu do bazy).'
                        : ( $key_ready
                            ? ( 'Gemini API odrzuciło wywołanie (HTTP ' . (int) ( $diag['text_api']['http_code'] ?? 0 ) . '): ' . ( $live_gen_err !== '' ? $live_gen_err : (string) ( $diag['text_api']['error'] ?? 'Unknown' ) ) )
                            : 'Brak klucza GEMINI_API_KEY na serwerze — zweryfikowano pełny pipeline strukturalny, kontekst WooCommerce, linkowanie wsteczne i Schema.org na realnych danych WP.' ),
                    'slot'                          => $slot,
                    'today'                         => $today,
                    'assignment'                    => array(
                        'layout'  => $assignment['layout'],
                        'product' => $assignment['product']['slug'],
                        'city'    => $assignment['city'],
                        'topic'   => $assignment['topic'],
                    ),
                    'dynamic_context_summary'       => array(
                        'total_wc_products'       => count( $wc_ctx['wc_products'] ),
                        'priority_new_30d_count'  => count( $wc_ctx['priority_new_products'] ),
                        'priority_new_30d'        => $wc_ctx['priority_new_products'],
                        'product_categories_cnt'  => count( $wc_ctx['product_categories'] ),
                        'total_blog_posts'        => count( $audit['posts'] ),
                        'cluster_posts_found'     => count( $cluster_posts ),
                    ),
                    'generated_preview'             => array(
                        'post_title'    => (string) $preview_art['post_title'],
                        'slug'          => sanitize_title( (string) $preview_art['slug'] ),
                        'focus_keyword' => isset( $preview_art['focus_keyword'] ) ? (string) $preview_art['focus_keyword'] : '',
                        'seo_title'     => isset( $preview_art['seo_title'] ) ? (string) $preview_art['seo_title'] : '',
                        'seo_desc'      => isset( $preview_art['seo_desc'] ) ? (string) $preview_art['seo_desc'] : '',
                        'faq_count'     => count( $preview_faq ),
                        'structure'     => $structure,
                        'quality_gate'  => $qg_preview,
                    ),
                    'retroactive_linking_preview'   => $retro_preview,
                    'schema_json_ld_preview'        => $schema_preview,
                    'autocomplete_ideas'            => $ac_ideas,
                    'forbidden_product_terms_count' => count( $forbidden ),
                    'diagnostics'                   => $diag,
                );
            }

            // 1. Wygeneruj treść artykułu przez Gemini z weryfikacją anty-kanibalizacyjną oraz Quality Gate (maks. 2 próby)
            $article         = null;
            $rejected_reason = '';
            $validation_ok   = false;
            $faq_items       = array();

            for ( $gen_try = 1; $gen_try <= 2; $gen_try++ ) {
                $article = IZ_SEO_Gemini::generate_article(
                    array(
                        'slot'                    => $slot,
                        'layout'                  => $assignment['layout'],
                        'product'                 => $assignment['product'],
                        'city'                    => $assignment['city'],
                        'topic'                   => $assignment['topic'],
                        'occupied_keywords'       => $audit['occupied_keywords_normalized'],
                        'existing_posts'          => $audit['posts'],
                        'cluster_posts'           => $cluster_posts,
                        'cross_sell_products'     => $cross_sell,
                        'wc_products'             => $wc_ctx['wc_products'],
                        'priority_new_products'   => $wc_ctx['priority_new_products'],
                        'product_categories'      => $wc_ctx['product_categories'],
                        'autocomplete_ideas'      => $ac_ideas,
                        'forbidden_product_terms' => $forbidden,
                        'rejected_reason'         => $rejected_reason,
                    )
                );

                if ( empty( $article['ok'] ) ) {
                    self::append_history( $slot, 'error', $article );
                    return $article;
                }

                $cannib_check = self::check_cannibalization(
                    (string) $article['focus_keyword'],
                    (string) $article['post_title'],
                    $audit,
                    $products
                );

                if ( empty( $cannib_check['ok'] ) ) {
                    $rejected_reason = (string) $cannib_check['reason'];
                    continue;
                }

                // Uzupełnij deterministycznie TOC, Słowniczek DTP, boks CTA, klaster oraz data-nosnippet przed ostatecznym Quality Gate
                $article['content'] = self::finalize_article_html( (string) $article['content'], $assignment['product'], $cluster_posts );
                $faq_items          = self::extract_faq_items( $article );
                $quality_res        = self::validate_article_quality( $article, $assignment['product'], $faq_items, $slot );
                if ( ! empty( $quality_res['ok'] ) ) {
                    $validation_ok = true;
                    break;
                }
                $rejected_reason = 'Quality Gate odrzucił szkic: ' . implode( '; ', $quality_res['errors'] );
            }

            if ( ! $validation_ok ) {
                $blocked_err = array(
                    'ok'                      => false,
                    'blocked_quality_or_seo'  => true,
                    'error'                   => 'Zablokowano publikację po 2 próbach: ' . $rejected_reason,
                );
                self::append_history( $slot, 'blocked', $blocked_err );
                return $blocked_err;
            }

            $final_content = (string) $article['content'];

            $slug     = sanitize_title( (string) $article['slug'] );
            $focus_kw = sanitize_text_field( (string) $article['focus_keyword'] );

            if ( get_page_by_path( $slug, OBJECT, 'post' ) ) {
                $slug .= '-' . substr( md5( $today . $slot . wp_rand() ), 0, 5 );
            }

            // 2. Wygeneruj grafikę 16:9 .webp (Gemini Image API -> fallback PHP GD/Imagick)
            $img_res = IZ_SEO_Gemini::generate_featured_image(
                isset( $article['image_prompt'] ) ? (string) $article['image_prompt'] : '',
                array(
                    'title'     => (string) $article['post_title'],
                    'product'   => (string) $assignment['product']['name'],
                    'city'      => $assignment['city'] !== '' ? $assignment['city'] : 'Warszawa',
                    'company'   => ! empty( $article['image_company'] ) ? (string) $article['image_company'] : 'Studio Projektowe Nova',
                    'spec_line' => ! empty( $article['image_spec_line'] ) ? (string) $article['image_spec_line'] : 'Spady 3 mm | Margines 8 mm | CMYK | Krzywe',
                    'slot'      => $slot,
                )
            );

            // 3. Zapisz wpis jako opublikowany + Rank Math SEO + FAQPage meta + klaster produktu + grafika + indeksacja
            self::$in_run_slot = true;
            $post_id = wp_insert_post(
                array(
                    'post_title'    => sanitize_text_field( (string) $article['post_title'] ),
                    'post_name'     => $slug,
                    'post_content'  => $final_content,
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

            update_post_meta( $post_id, '_iz_seo_product_slug', sanitize_title( (string) $assignment['product']['slug'] ) );
            if ( ! empty( $faq_items ) ) {
                update_post_meta( $post_id, '_iz_seo_faq_items', $faq_items );
            }

            $post_title_clean = sanitize_text_field( (string) $article['post_title'] );
            $img_alt_final    = ! empty( $article['image_alt'] ) ? sanitize_text_field( (string) $article['image_alt'] ) : ( $focus_kw !== '' ? $focus_kw . ' – ' . $post_title_clean : $post_title_clean );
            if ( $focus_kw !== '' && stripos( self::normalize_polish_text( $img_alt_final ), self::normalize_polish_text( $focus_kw ) ) === false ) {
                $img_alt_final = $focus_kw . ' – ' . $img_alt_final;
            }

            $attach_id = 0;
            if ( ! empty( $img_res['ok'] ) && ! empty( $img_res['base64'] ) ) {
                $img_ext = ! empty( $img_res['ext'] )
                    ? sanitize_key( (string) $img_res['ext'] )
                    : ( ( ! empty( $img_res['mime'] ) && $img_res['mime'] === 'image/webp' ) ? 'webp' : 'jpg' );
                $attach_id = iz_auto_seo_import_featured_image(
                    $post_id,
                    $slug,
                    array(
                        'filename'  => $slug . '.' . $img_ext,
                        'base64'    => $img_res['base64'],
                        'title'     => $post_title_clean,
                        'alt'       => $img_alt_final,
                        'force_new' => true,
                    )
                );
            }

            // Gwarancja obrazka wyróżniającego (Featured Image): jeśli główny generator zawiódł, wymuś fallback PHP GD (.webp)
            if ( $attach_id <= 0 && class_exists( 'IZ_SEO_Gemini' ) && method_exists( 'IZ_SEO_Gemini', 'generate_gd_mockup_base64' ) ) {
                $gd_fb = IZ_SEO_Gemini::generate_gd_mockup_base64(
                    array(
                        'title'     => $post_title_clean,
                        'product'   => (string) $assignment['product']['name'],
                        'city'      => $assignment['city'] !== '' ? $assignment['city'] : 'Warszawa',
                        'company'   => ! empty( $article['image_company'] ) ? (string) $article['image_company'] : 'Studio Projektowe Nova',
                        'spec_line' => ! empty( $article['image_spec_line'] ) ? (string) $article['image_spec_line'] : 'Spady 3 mm | Margines 8 mm | CMYK | Krzywe',
                        'slot'      => $slot,
                    )
                );
                if ( ! empty( $gd_fb['ok'] ) && ! empty( $gd_fb['base64'] ) ) {
                    $fb_ext    = ! empty( $gd_fb['ext'] ) ? sanitize_key( (string) $gd_fb['ext'] ) : 'webp';
                    $attach_id = iz_auto_seo_import_featured_image(
                        $post_id,
                        $slug,
                        array(
                            'filename'  => $slug . '.' . $fb_ext,
                            'base64'    => $gd_fb['base64'],
                            'title'     => $post_title_clean,
                            'alt'       => $img_alt_final,
                            'force_new' => true,
                        )
                    );
                }
            }
            if ( $attach_id > 0 ) {
                update_post_meta( $attach_id, '_wp_attachment_image_alt', $img_alt_final );
                set_post_thumbnail( $post_id, $attach_id );
            }

            $all_kws = $focus_kw;
            if ( ! empty( $article['additional_keywords'] ) && is_array( $article['additional_keywords'] ) ) {
                $safe_additional = array();
                foreach ( $article['additional_keywords'] as $ak ) {
                    $ak_clean = sanitize_text_field( (string) $ak );
                    $ak_check = self::check_cannibalization( $ak_clean, $ak_clean . ' poradnik', $audit, $products );
                    if ( ! empty( $ak_check['ok'] ) ) {
                        $safe_additional[] = $ak_clean;
                    }
                }
                if ( ! empty( $safe_additional ) ) {
                    $all_kws .= ',' . implode( ',', $safe_additional );
                }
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

            // Automatyczne przeliczenie i zapis rank_math_seo_score przy publikacji
            if ( function_exists( 'iz_pages_seo_calculate_rank_math_score' ) ) {
                $rm_calc = iz_pages_seo_calculate_rank_math_score( (int) $post_id, $final_content );
                if ( ! empty( $rm_calc['score'] ) ) {
                    update_post_meta( $post_id, 'rank_math_seo_score', (int) $rm_calc['score'] );
                }
            }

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

            $retro_report    = self::apply_retroactive_internal_links(
                (int) $post_id,
                sanitize_text_field( (string) $article['post_title'] ),
                (string) get_permalink( $post_id ),
                $focus_kw,
                (string) $assignment['product']['slug'],
                false
            );
            $updated_related = isset( $retro_report['updated_ids'] ) ? $retro_report['updated_ids'] : array();
            delete_transient( 'iz_prod_guides_' . sanitize_key( (string) $assignment['product']['slug'] ) );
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
            $state['next_weight_index'] = ( isset( $state['next_weight_index'] ) ? (int) $state['next_weight_index'] + 1 : 1 ) % 10;
            if ( $slot === 'guide' && ! empty( $state['guide_topics'] ) ) {
                $state['next_guide_topic_index'] = ( (int) $state['next_guide_topic_index'] + 1 ) % count( $state['guide_topics'] );
            } elseif ( $slot === 'local' && ! empty( $state['cities'] ) ) {
                $state['next_city_index'] = ( (int) $state['next_city_index'] + 1 ) % count( $state['cities'] );
            } elseif ( $slot === 'specialist' && ! empty( $state['specialist_topics'] ) ) {
                $state['next_specialist_topic_index'] = ( (int) $state['next_specialist_topic_index'] + 1 ) % count( $state['specialist_topics'] );
            }

            if ( in_array( $slot, array( 'specialist', 'local' ), true ) ) {
                $state['last_afternoon_slot'] = $slot;
                $state['last_afternoon_date'] = $today;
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
                'faq_count'           => count( $faq_items ),
                'cluster_links_count' => count( $cluster_posts ),
                'image_source'        => isset( $img_res['source'] ) ? $img_res['source'] : 'none',
                'gemini_image_error'  => isset( $img_res['gemini_image_error'] ) ? $img_res['gemini_image_error'] : '',
                'updated_related_ids' => $updated_related,
                'indexing'            => $indexing,
            );
            self::append_history( $slot, 'ok', $res );
            return $res;
        } finally {
            self::$in_run_slot = false;
            if ( ! $dry_run ) {
                delete_transient( self::LOCK_TRANSIENT );
            }
        }
    }

    /**
     * Pobiera 2-3 najnowsze opublikowane wpisy klastrowe powiązane z danym produktem WooCommerce.
     */
    public static function find_cluster_posts( $product, $audit, $state = array(), $exclude_post_id = 0, $limit = 3 ) {
        $prod_slug   = isset( $product['slug'] ) ? (string) $product['slug'] : '';
        $prod_name   = isset( $product['name'] ) ? (string) $product['name'] : '';
        $prod_stems  = self::extract_polish_stems( $prod_name . ' ' . str_replace( '-', ' ', $prod_slug ) );
        $log_map     = array();
        if ( ! empty( $state['published_log'] ) && is_array( $state['published_log'] ) ) {
            foreach ( $state['published_log'] as $le ) {
                if ( ! empty( $le['post_id'] ) && ! empty( $le['product_slug'] ) ) {
                    $log_map[ (int) $le['post_id'] ] = (string) $le['product_slug'];
                }
            }
        }

        $matched = array();
        if ( ! empty( $audit['posts'] ) && is_array( $audit['posts'] ) ) {
            foreach ( $audit['posts'] as $ep ) {
                $eid = (int) $ep['ID'];
                if ( $eid === (int) $exclude_post_id ) {
                    continue;
                }
                $meta_prod = (string) get_post_meta( $eid, '_iz_seo_product_slug', true );
                $is_match  = false;
                if ( $meta_prod !== '' && $meta_prod === $prod_slug ) {
                    $is_match = true;
                } elseif ( isset( $log_map[ $eid ] ) && $log_map[ $eid ] === $prod_slug ) {
                    $is_match = true;
                } else {
                    $ep_stems = self::extract_polish_stems( (string) $ep['post_title'] . ' ' . (string) $ep['focus_keyword'] );
                    if ( ! empty( $prod_stems ) && count( array_intersect( $prod_stems, $ep_stems ) ) > 0 ) {
                        $is_match = true;
                    }
                }
                if ( $is_match ) {
                    $matched[] = array(
                        'ID'         => $eid,
                        'post_title' => (string) $ep['post_title'],
                        'permalink'  => (string) $ep['permalink'],
                    );
                    if ( count( $matched ) >= $limit ) {
                        break;
                    }
                }
            }
        }
        return $matched;
    }

    /**
     * Pobiera dynamicznie z bazy WordPressa wszystkie opublikowane produkty WooCommerce
     * (oznaczając najnowsze produkty z ostatnich 30 dni jako PRIORYTETOWE) oraz kategorie sklepu.
     */
    public static function collect_dynamic_wc_context() {
        $prod_posts = get_posts(
            array(
                'post_type'      => 'product',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'orderby'        => 'date',
                'order'          => 'DESC',
            )
        );

        $cutoff_ts             = time() - ( 30 * DAY_IN_SECONDS );
        $wc_products           = array();
        $priority_new_products = array();

        foreach ( (array) $prod_posts as $pr ) {
            $pid        = (int) $pr->ID;
            $post_ts    = ! empty( $pr->post_date_gmt ) && $pr->post_date_gmt !== '0000-00-00 00:00:00'
                ? strtotime( $pr->post_date_gmt . ' UTC' )
                : strtotime( (string) $pr->post_date );
            $is_new     = ( $post_ts && $post_ts >= $cutoff_ts );
            $cat_names  = wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'names' ) );
            $cat_names  = is_array( $cat_names ) ? array_values( array_filter( $cat_names, function( $c ) {
                return stripos( (string) $c, 'bez kategorii' ) === false && stripos( (string) $c, 'uncategorized' ) === false;
            } ) ) : array();
            $raw_desc   = trim( wp_strip_all_tags( (string) ( $pr->post_excerpt !== '' ? $pr->post_excerpt : $pr->post_content ) ) );
            $raw_desc   = trim( (string) preg_replace( '/\s+/u', ' ', $raw_desc ) );
            $short_desc = function_exists( 'mb_substr' ) ? mb_substr( $raw_desc, 0, 150, 'UTF-8' ) : substr( $raw_desc, 0, 150 );

            $item = array(
                'ID'              => $pid,
                'title'           => (string) $pr->post_title,
                'slug'            => (string) $pr->post_name,
                'url'             => (string) get_permalink( $pid ),
                'categories'      => $cat_names,
                'short_desc'      => $short_desc,
                'date'            => substr( (string) $pr->post_date, 0, 10 ),
                'is_priority_new' => $is_new,
            );
            $wc_products[] = $item;
            if ( $is_new ) {
                $priority_new_products[] = $item;
            }
        }

        $product_categories = array();
        $terms              = get_terms(
            array(
                'taxonomy'   => 'product_cat',
                'hide_empty' => true,
            )
        );
        if ( ! is_wp_error( $terms ) && is_array( $terms ) ) {
            foreach ( $terms as $term ) {
                if ( stripos( (string) $term->name, 'bez kategorii' ) !== false || stripos( (string) $term->slug, 'uncategorized' ) !== false ) {
                    continue;
                }
                $t_link = get_term_link( $term );
                if ( ! is_wp_error( $t_link ) ) {
                    $product_categories[] = array(
                        'name'  => (string) $term->name,
                        'slug'  => (string) $term->slug,
                        'url'   => (string) $t_link,
                        'count' => (int) $term->count,
                    );
                }
            }
        }

        return array(
            'wc_products'           => $wc_products,
            'priority_new_products' => $priority_new_products,
            'product_categories'    => $product_categories,
        );
    }

    /**
     * Wstrzykuje boks "Powiązane poradniki poligraficzne" przed sekcją FAQ, jeśli w treści brak linków do klastra.
     */
    public static function ensure_cluster_box_in_content( $content, $cluster_posts ) {
        if ( empty( $cluster_posts ) ) {
            return $content;
        }
        $existing_hits = 0;
        foreach ( $cluster_posts as $cp ) {
            if ( ! empty( $cp['permalink'] ) && strpos( $content, (string) $cp['permalink'] ) !== false ) {
                $existing_hits++;
            }
        }
        if ( $existing_hits >= min( 2, count( $cluster_posts ) ) ) {
            return $content;
        }
        if ( strpos( $content, 'iz-topic-cluster-box' ) !== false ) {
            return $content;
        }

        $items = '';
        $added = 0;
        foreach ( $cluster_posts as $cp ) {
            if ( empty( $cp['permalink'] ) || strpos( $content, (string) $cp['permalink'] ) !== false ) {
                continue;
            }
            $items .= '<li><a href="' . esc_url( $cp['permalink'] ) . '">' . esc_html( $cp['post_title'] ) . '</a></li>' . "\n";
            $added++;
            if ( $added >= 3 ) {
                break;
            }
        }
        if ( $items === '' ) {
            return $content;
        }
        $box = '<div class="iz-topic-cluster-box" data-nosnippet>' . "\n"
             . '<h3>Powiązane poradniki poligraficzne</h3>' . "\n"
             . '<ul>' . "\n" . $items . '</ul>' . "\n"
             . '</div>' . "\n";

        if ( preg_match( '/(<h2\b[^>]*>\s*Najczęstsze pytania)/iu', $content ) ) {
            return preg_replace( '/(<h2\b[^>]*>\s*Najczęstsze pytania)/iu', $box . '$1', $content, 1 );
        }
        return $content . "\n" . $box;
    }

    /**
     * Dobiera 2-3 powiązane cross-sellingowo produkty WooCommerce oraz przykładowe opisowe anchory.
     */
    public static function get_cross_sell_products( $primary_product, $all_products ) {
        $primary_slug = isset( $primary_product['slug'] ) ? (string) $primary_product['slug'] : 'wizytowka';
        $by_slug      = array();
        foreach ( (array) $all_products as $p ) {
            if ( ! empty( $p['slug'] ) ) {
                $by_slug[ (string) $p['slug'] ] = $p;
            }
        }

        $cross_map = array(
            'wizytowka'        => array( 'wizytowki-expres', 'ulotki', 'naklejki' ),
            'wizytowki-expres' => array( 'wizytowka', 'ulotki-express', 'naklejki' ),
            'ulotki'           => array( 'wizytowka', 'ulotki-express', 'naklejki' ),
            'ulotki-express'   => array( 'ulotki', 'wizytowki-expres', 'naklejki' ),
            'naklejki'         => array( 'wizytowka', 'ulotki', 'plakaty' ),
            'dyplomya4'        => array( 'wizytowka', 'ulotki', 'naklejki' ),
        );
        $anchor_examples = array(
            'wizytowka'        => 'skonfiguruj wizytówki na papierze kredowym 350g',
            'wizytowki-expres' => 'sprawdź cennik wizytówek express z wysyłką tego samego dnia',
            'ulotki'           => 'zamów ulotki składane lub standardowe online',
            'ulotki-express'   => 'zamów ekspresowy druk ulotek z odbiorem lub wysyłką do 12:00',
            'naklejki'         => 'dobierz naklejki firmowe na opakowania i słoiki',
            'dyplomya4'        => 'sprawdź sztywne dyplomy i certyfikaty A4 350g',
            'plakaty'          => 'zobacz ofertę druku plakatów reklamowych od A3 do B0',
        );

        $targets = isset( $cross_map[ $primary_slug ] )
            ? $cross_map[ $primary_slug ]
            : array( 'wizytowka', 'ulotki', 'naklejki' );

        $out = array();
        foreach ( $targets as $slug ) {
            if ( $slug === $primary_slug ) {
                continue;
            }
            $prod = isset( $by_slug[ $slug ] ) ? $by_slug[ $slug ] : array(
                'slug' => $slug,
                'name' => ucfirst( str_replace( '-', ' ', $slug ) ),
                'url'  => '/produkt/' . $slug . '/',
            );
            $prod['anchor_example'] = isset( $anchor_examples[ $slug ] )
                ? $anchor_examples[ $slug ]
                : 'sprawdź konfigurator druku ' . mb_strtolower( (string) $prod['name'], 'UTF-8' );
            $out[] = $prod;
        }
        return array_slice( $out, 0, 3 );
    }

    /**
     * Usuwa nadmiarowe/przedwczesne </div> (i </article>, </main>) oraz wtrącenia cyrylicy (np. векторы -> wektory).
     */
    public static function sanitize_generated_html( $html ) {
        $html = (string) $html;
        if ( $html === '' ) {
            return $html;
        }

        if ( preg_match( '/\p{Cyrillic}/u', $html ) ) {
            $html = strtr(
                $html,
                array(
                    'векторы' => 'wektory',
                    'Векторы' => 'Wektory',
                    'вектор'  => 'wektor',
                    'Вектор'  => 'Wektor',
                    'кривые'  => 'krzywe',
                    'Кривые'  => 'Krzywe',
                    'шрифты'  => 'czcionki',
                    'Шрифты'  => 'Czcionki',
                    'печать'  => 'druk',
                    'Печать'  => 'Druk',
                    'бумага'  => 'papier',
                    'Бумага'  => 'Papier',
                    'макет'   => 'projekt',
                    'Макет'   => 'Projekt',
                    'формат'  => 'format',
                    'Формат'  => 'Format',
                    'цвет'    => 'kolor',
                    'Цвет'    => 'Kolor',
                    'вылеты'  => 'spady',
                    'Вылеты'  => 'Spady',
                    'обрезка' => 'cięcie',
                    'Обрезка' => 'Cięcie',
                )
            );
        }

        $html = preg_replace( '/<\/(?:article|main)\s*>/i', '', $html );

        if ( stripos( $html, '<div' ) !== false || stripos( $html, '</div' ) !== false ) {
            $depth = 0;
            $html  = preg_replace_callback(
                '/<(\/?)div\b[^>]*>/i',
                function( $m ) use ( &$depth ) {
                    if ( $m[1] === '/' ) {
                        if ( $depth <= 0 ) {
                            return '';
                        }
                        $depth--;
                        return $m[0];
                    }
                    if ( substr( rtrim( $m[0] ), -2 ) !== '/>' ) {
                        $depth++;
                    }
                    return $m[0];
                },
                $html
            );
            if ( $depth > 0 ) {
                $html .= str_repeat( '</div>', $depth );
            }
        }

        return $html;
    }

    /**
     * Gwarantuje obecność estetycznego boksu CTA (.iz-mid-cta-box) bezpośrednio po pierwszej tabeli HTML.
     */
    public static function ensure_mid_cta_box_in_content( $content, $product ) {
        $content   = (string) $content;
        $prod_slug = isset( $product['slug'] ) ? (string) $product['slug'] : 'wizytowka';
        $prod_name = isset( $product['name'] ) ? (string) $product['name'] : 'Wizytówki';
        $prod_url  = isset( $product['url'] ) ? (string) $product['url'] : '/produkt/wizytowka/';
        if ( strpos( $prod_url, 'http' ) !== 0 ) {
            $prod_url = 'https://izebra.pl/' . ltrim( $prod_url, '/' );
        }

        if ( strpos( $content, 'iz-mid-cta-box' ) !== false ) {
            return $content;
        }

        $cta_labels = array(
            'wizytowka'        => 'Skonfiguruj wizytówki i sprawdź cenę online',
            'wizytowki-expres' => 'Zamów wizytówki EXPRESS do godz. 12:00',
            'ulotki'           => 'Oblicz cenę ulotek w kalkulatorze online',
            'ulotki-express'   => 'Zamów ulotki EXPRESS z ekspresową wysyłką',
            'naklejki'         => 'Wyceniaj i zamów naklejki firmowe online',
            'dyplomya4'        => 'Skonfiguruj dyplomy i certyfikaty A4 350g',
        );
        $btn_label = isset( $cta_labels[ $prod_slug ] )
            ? $cta_labels[ $prod_slug ]
            : 'Sprawdź cennik i zamów ' . mb_strtolower( $prod_name, 'UTF-8' );

        $cta_box = '<div class="iz-mid-cta-box">' . "\n"
            . '<div class="iz-mid-cta-box__body">' . "\n"
            . '<span class="iz-mid-cta-box__badge" data-nosnippet>Rekomendacja drukarni iZebra.pl</span>' . "\n"
            . '<h3 class="iz-mid-cta-box__title">Gotowy plik do druku? Zamów ' . esc_html( mb_strtolower( $prod_name, 'UTF-8' ) ) . ' w iZebra.pl</h3>' . "\n"
            . '<ul class="iz-mid-cta-box__benefits">' . "\n"
            . '<li>Natychmiastowa wycena online według nakładu, papieru i uszlachetnień</li>' . "\n"
            . '<li>Bezpłatna weryfikacja pliku pod kątem spadów 3–4 mm, marginesów, CMYK i krzywych</li>' . "\n"
            . '<li>Wysyłka kurierem DPD, Paczkomaty InPost 24/7 lub tryb Express do 12:00</li>' . "\n"
            . '</ul>' . "\n"
            . '</div>' . "\n"
            . '<div class="iz-mid-cta-box__action" data-nosnippet>' . "\n"
            . '<a class="iz-mid-cta-box__btn" href="' . esc_url( $prod_url ) . '">' . esc_html( $btn_label ) . '</a>' . "\n"
            . '</div>' . "\n"
            . '</div>' . "\n";

        if ( preg_match( '/<\/table>/i', $content ) ) {
            return preg_replace( '/(<\/table>)/i', '$1' . "\n" . $cta_box, $content, 1 );
        }
        if ( preg_match( '/(<div\b[^>]*class=["\'][^"\']*iz-dtp-checklist)/i', $content ) ) {
            return preg_replace( '/(<div\b[^>]*class=["\'][^"\']*iz-dtp-checklist)/i', $cta_box . '$1', $content, 1 );
        }
        if ( preg_match( '/(<h2\b[^>]*>\s*Najczęstsze pytania)/iu', $content ) ) {
            return preg_replace( '/(<h2\b[^>]*>\s*Najczęstsze pytania)/iu', $cta_box . '$1', $content, 1 );
        }
        return $content . "\n" . $cta_box;
    }

    /**
     * Gwarantuje obecność sekcji "Słowniczek DTP i wskazówka z drukarni" (.iz-dtp-glossary + .iz-dtp-tip).
     */
    public static function ensure_dtp_glossary_in_content( $content, $product ) {
        $content   = (string) $content;
        $prod_name = isset( $product['name'] ) ? (string) $product['name'] : 'wydruki firmowe';
        $has_gloss = ( stripos( $content, 'iz-dtp-glossary' ) !== false || stripos( $content, 'Słowniczek DTP' ) !== false );
        $has_tip   = ( stripos( $content, 'iz-dtp-tip' ) !== false );

        if ( $has_gloss && $has_tip ) {
            return $content;
        }

        $block = '';
        if ( ! $has_gloss ) {
            $block .= '<h2 id="slowniczek-dtp-wskazowka-z-drukarni">Słowniczek DTP i wskazówka z drukarni</h2>' . "\n"
                . '<div class="iz-dtp-glossary">' . "\n"
                . '<dl>' . "\n"
                . '<dt>Spad drukarski (3–4 mm)</dt>' . "\n"
                . '<dd>Nadmiar grafiki i tła wyciągnięty poza linię cięcia netto, który chroni przed powstaniem białych pasków na krawędziach po docięciu nakładu (' . esc_html( mb_strtolower( $prod_name, 'UTF-8' ) ) . ').</dd>' . "\n"
                . '<dt>Margines bezpieczny (3–8 mm)</dt>' . "\n"
                . '<dd>Strefa wewnątrz formatu netto wolna od kluczowych napisów i logo (minimum 3–4 mm, a przy projektach z ramką, składaniem lub cięciem gilotyną zalecamy margines do 8 mm).</dd>' . "\n"
                . '<dt>Przestrzeń barwna CMYK</dt>' . "\n"
                . '<dd>Czterokolorowy model druku (Cyan, Magenta, Yellow, Black), zapewniający wierne odwzorowanie barw na papierze bez przesunięć znanych z plików ekranowych RGB.</dd>' . "\n"
                . '<dt>Czcionki zamienione na krzywe (outlines)</dt>' . "\n"
                . '<dd>Konwersja tekstu na obiekty wektorowe przed zapisem PDF (300 DPI), dzięki czemu drukarnia otworzy projekt bez podmiany kroju pisma i przesunięcia polskich znaków.</dd>' . "\n"
                . '</dl>' . "\n"
                . '</div>' . "\n";
        }
        if ( ! $has_tip ) {
            $block .= '<div class="iz-dtp-tip"><strong>Wskazówka z przygotowalni DTP iZebra.pl:</strong><p>Najczęstszym powodem wstrzymania realizacji Express jest eksport PDF z programu Canva bez zaznaczonych spadów lub w przestrzeni RGB. Przed wysyłką włącz spady 3–4 mm, odsuń teksty na bezpieczny margines i zapisz plik w CMYK 300 DPI z krzywymi.</p></div>' . "\n";
        }

        if ( preg_match( '/(<h2\b[^>]*>\s*Najczęstsze pytania)/iu', $content ) ) {
            return preg_replace( '/(<h2\b[^>]*>\s*Najczęstsze pytania)/iu', $block . '$1', $content, 1 );
        }
        return $content . "\n" . $block;
    }

    /**
     * Nadaje unikalne kotwice id="..." wszystkim nagłówkom <h2> oraz wstawia spójny klikalny Spis Treści (TOC).
     */
    public static function ensure_h2_anchors_and_toc( $content ) {
        $content = (string) $content;
        // Usuń ewentualny niezsynchronizowany TOC wygenerowany przez LLM i zbuduj czysty TOC 1:1 z finalnych H2
        $content = preg_replace( '/<nav\b[^>]*class=["\'][^"\']*iz-toc-box[^"\']*["\'][^>]*>[\s\S]*?<\/nav>\s*/iu', '', $content );

        $used_ids = array();
        $toc_rows = array();

        $content = preg_replace_callback(
            '/<h2(\b[^>]*)>([\s\S]*?)<\/h2>/iu',
            function( $m ) use ( &$used_ids, &$toc_rows ) {
                $attrs = (string) $m[1];
                $inner = (string) $m[2];
                $label = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $inner ) ) );

                $anchor = '';
                if ( preg_match( '/\bid\s*=\s*["\']([^"\']+)["\']/i', $attrs, $id_m ) ) {
                    $anchor = sanitize_title( self::normalize_polish_text( $id_m[1] ) );
                }
                if ( $anchor === '' ) {
                    $anchor = sanitize_title( self::normalize_polish_text( $label ) );
                }
                if ( $anchor === '' ) {
                    $anchor = 'sekcja-' . ( count( $toc_rows ) + 1 );
                }
                $base = $anchor;
                $n    = 2;
                while ( isset( $used_ids[ $anchor ] ) ) {
                    $anchor = $base . '-' . $n;
                    $n++;
                }
                $used_ids[ $anchor ] = true;
                $toc_rows[]          = array(
                    'id'    => $anchor,
                    'label' => $label,
                );

                $clean_attrs = preg_replace( '/\s*\bid\s*=\s*["\'][^"\']*["\']/i', '', $attrs );
                return '<h2 id="' . esc_attr( $anchor ) . '"' . $clean_attrs . '>' . $inner . '</h2>';
            },
            $content
        );

        if ( count( $toc_rows ) < 2 ) {
            return $content;
        }

        $items_html = '';
        foreach ( $toc_rows as $row ) {
            $items_html .= '<li><a href="#' . esc_attr( $row['id'] ) . '">' . esc_html( $row['label'] ) . '</a></li>' . "\n";
        }
        $toc_html = '<nav class="iz-toc-box" aria-label="Spis treści" data-nosnippet>' . "\n"
            . '<p class="iz-toc-box__title" data-nosnippet>Spis treści</p>' . "\n"
            . '<ol class="iz-toc-box__list">' . "\n" . $items_html . '</ol>' . "\n"
            . '</nav>' . "\n";

        if ( preg_match( '/<h2\b/i', $content ) ) {
            return preg_replace( '/(<h2\b)/i', $toc_html . '$1', $content, 1 );
        }
        return $toc_html . $content;
    }

    /**
     * Gwarantuje atrybut data-nosnippet na elementach pomocniczych, etykietach CTA i boksach nawigacyjnych.
     */
    public static function ensure_nosnippet_on_aux_elements( $content ) {
        $classes = array(
            'iz-toc-box',
            'iz-mid-cta-box__badge',
            'iz-mid-cta-box__action',
            'iz-topic-cluster-box',
            'iz-auto-related-links',
        );
        foreach ( $classes as $cls ) {
            $pattern = '/<(div|nav|span|p)\b([^>]*class=["\'][^"\']*\b' . preg_quote( $cls, '/' ) . '\b[^"\']*["\'][^>]*)>/i';
            $content = preg_replace_callback(
                $pattern,
                function( $m ) {
                    if ( stripos( $m[2], 'data-nosnippet' ) !== false ) {
                        return $m[0];
                    }
                    return '<' . $m[1] . $m[2] . ' data-nosnippet>';
                },
                $content
            );
        }
        return $content;
    }

    /**
     * Kompletna finalizacja architektury HTML artykułu (CTA, Słowniczek DTP, klaster, kotwice H2 + TOC, data-nosnippet, sanityzacja).
     */
    public static function finalize_article_html( $content, $product, $cluster_posts ) {
        $html = self::ensure_mid_cta_box_in_content( (string) $content, $product );
        $html = self::ensure_dtp_glossary_in_content( $html, $product );
        $html = self::ensure_cluster_box_in_content( $html, $cluster_posts );
        $html = self::ensure_h2_anchors_and_toc( $html );
        $html = self::ensure_nosnippet_on_aux_elements( $html );
        $html = self::sanitize_generated_html( $html );
        return $html;
    }

    /**
     * Automatyczne linkowanie wsteczne (Retroactive Internal Linking):
     * Wybiera 2 najbardziej zbliżone tematycznie opublikowane wpisy i bezpiecznie dopisuje w nich link do nowego artykułu.
     */
    public static function apply_retroactive_internal_links( $new_post_id, $new_title, $new_url, $new_focus_kw, $new_product_slug = '', $dry_run = false ) {
        global $wpdb;

        $new_post_id = (int) $new_post_id;
        $new_url     = (string) $new_url;
        $new_path    = (string) wp_parse_url( $new_url, PHP_URL_PATH );
        $new_stems   = self::extract_polish_stems( $new_title . ' ' . $new_focus_kw . ' ' . str_replace( '-', ' ', (string) $new_product_slug ) );

        $candidates = get_posts(
            array(
                'post_type'      => 'post',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'post__not_in'   => $new_post_id > 0 ? array( $new_post_id ) : array(),
                'orderby'        => 'date',
                'order'          => 'DESC',
            )
        );

        $scored = array();
        foreach ( (array) $candidates as $ep ) {
            $eid     = (int) $ep->ID;
            $content = (string) $ep->post_content;
            if ( $new_url !== '' && strpos( $content, $new_url ) !== false ) {
                continue;
            }
            if ( $new_path !== '' && $new_path !== '/' && strpos( $content, $new_path ) !== false ) {
                continue;
            }

            $ep_kw    = (string) get_post_meta( $eid, 'rank_math_focus_keyword', true );
            $ep_prod  = (string) get_post_meta( $eid, '_iz_seo_product_slug', true );
            $ep_stems = self::extract_polish_stems( $ep->post_title . ' ' . $ep_kw );
            $score    = self::stems_jaccard( $new_stems, $ep_stems );

            if ( $new_product_slug !== '' && $ep_prod === $new_product_slug ) {
                $score += 0.35;
            } elseif ( $new_product_slug !== '' && strpos( $content, '/produkt/' . $new_product_slug . '/' ) !== false ) {
                $score += 0.15;
            }

            $scored[] = array(
                'post'       => $ep,
                'ID'         => $eid,
                'title'      => (string) $ep->post_title,
                'url'        => (string) get_permalink( $eid ),
                'focus_kw'   => $ep_kw,
                'similarity' => round( $score, 3 ),
            );
        }

        usort(
            $scored,
            function( $a, $b ) {
                if ( $a['similarity'] === $b['similarity'] ) {
                    return $b['ID'] <=> $a['ID'];
                }
                return ( $b['similarity'] > $a['similarity'] ) ? 1 : -1;
            }
        );

        $selected    = array_slice( $scored, 0, 2 );
        $updated_ids = array();
        $targets     = array();

        $link_li = '<li><a href="' . esc_url( $new_url ) . '"><strong>' . esc_html( $new_title ) . '</strong></a></li>';

        foreach ( $selected as $sel ) {
            $ep       = $sel['post'];
            $eid      = (int) $sel['ID'];
            $content  = (string) $ep->post_content;
            $mode     = 'append_new_box';
            $new_html = $content;

            // 1. Jeśli istnieje już boks .iz-auto-related-links lub .iz-topic-cluster-box z </ul>, dopisz <li> wewnątrz
            if ( preg_match( '/(<div\b[^>]*class=["\'][^"\']*(?:iz-auto-related-links|iz-topic-cluster-box)[^"\']*["\'][^>]*>[\s\S]*?<ul\b[^>]*>[\s\S]*?)(<\/ul>)/iu', $content ) ) {
                $mode     = 'append_to_existing_related_box';
                $new_html = preg_replace(
                    '/(<div\b[^>]*class=["\'][^"\']*(?:iz-auto-related-links|iz-topic-cluster-box)[^"\']*["\'][^>]*>[\s\S]*?<ul\b[^>]*>[\s\S]*?)(<\/ul>)/iu',
                    '$1' . "\n" . $link_li . "\n" . '$2',
                    $content,
                    1
                );
            } else {
                $is_gutenberg = ( strpos( $content, '<!-- wp:' ) !== false );
                $box_inner    = '<div class="iz-auto-related-links" data-nosnippet>' . "\n"
                    . '<h3>Powiązane poradniki poligraficzne</h3>' . "\n"
                    . '<ul>' . "\n" . $link_li . "\n" . '</ul>' . "\n"
                    . '</div>';
                $box_markup   = $is_gutenberg
                    ? "\n\n<!-- wp:html -->\n" . $box_inner . "\n<!-- /wp:html -->\n\n"
                    : "\n\n" . $box_inner . "\n\n";

                if ( preg_match( '/(<h2\b[^>]*>\s*(?:Podsumowanie|Najczęstsze pytania))/iu', $content ) ) {
                    $mode     = 'insert_before_summary_or_faq';
                    $new_html = preg_replace( '/(<h2\b[^>]*>\s*(?:Podsumowanie|Najczęstsze pytania))/iu', $box_markup . '$1', $content, 1 );
                } else {
                    $mode     = 'append_new_box_at_end';
                    $new_html = $content . $box_markup;
                }
            }

            if ( ! $dry_run && $new_html !== $content ) {
                $ok = $wpdb->update(
                    $wpdb->posts,
                    array(
                        'post_content'      => $new_html,
                        'post_modified'     => current_time( 'mysql' ),
                        'post_modified_gmt' => current_time( 'mysql', true ),
                    ),
                    array( 'ID' => $eid ),
                    array( '%s', '%s', '%s' ),
                    array( '%d' )
                );
                if ( false !== $ok ) {
                    clean_post_cache( $eid );
                    $updated_ids[] = $eid;
                }
            }

            $targets[] = array(
                'ID'             => $eid,
                'title'          => $sel['title'],
                'url'            => $sel['url'],
                'focus_keyword'  => $sel['focus_kw'],
                'similarity'     => $sel['similarity'],
                'insertion_mode' => $mode,
                'applied'        => ( ! $dry_run && in_array( $eid, $updated_ids, true ) ),
            );
        }

        return array(
            'dry_run'     => (bool) $dry_run,
            'updated_ids' => $updated_ids,
            'targets'     => $targets,
        );
    }

    /**
     * Analizuje wygenerowaną strukturę HTML (sekcje H2, TOC, Słowniczek DTP, CTA, linki produktowe i blogowe, data-nosnippet).
     */
    public static function analyze_content_structure( $content ) {
        $content = (string) $content;
        $plain   = trim( wp_strip_all_tags( $content ) );
        $words   = preg_split( '/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY );
        $wc      = is_array( $words ) ? count( $words ) : 0;

        $h2_sections = array();
        if ( preg_match_all( '/<h2(\b[^>]*)>([\s\S]*?)<\/h2>/iu', $content, $h2_m, PREG_SET_ORDER ) ) {
            foreach ( $h2_m as $hm ) {
                $hid = '';
                if ( preg_match( '/\bid\s*=\s*["\']([^"\']+)["\']/i', $hm[1], $idm ) ) {
                    $hid = (string) $idm[1];
                }
                $h2_sections[] = array(
                    'id'   => $hid,
                    'text' => trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $hm[2] ) ) ),
                );
            }
        }

        $toc_links = array();
        if ( preg_match( '/<nav\b[^>]*class=["\'][^"\']*iz-toc-box[^"\']*["\'][^>]*>([\s\S]*?)<\/nav>/iu', $content, $toc_m ) ) {
            if ( preg_match_all( '/<a\b[^>]*href=["\'](#[^"\']+)["\'][^>]*>([\s\S]*?)<\/a>/iu', $toc_m[1], $tl_m, PREG_SET_ORDER ) ) {
                foreach ( $tl_m as $tl ) {
                    $toc_links[] = array(
                        'href'  => (string) $tl[1],
                        'label' => trim( wp_strip_all_tags( $tl[2] ) ),
                    );
                }
            }
        }

        $generic_anchors = array( 'tutaj', 'kliknij', 'kliknij tutaj', 'zobacz', 'sprawdź', 'więcej', 'link', 'produkt', 'karta produktu', 'ten wpis', 'ten artykuł', 'czytaj więcej' );
        $prod_cat_links  = array();
        $blog_links      = array();
        $bad_anchors     = array();

        if ( preg_match_all( '/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>([\s\S]*?)<\/a>/iu', $content, $a_m, PREG_SET_ORDER ) ) {
            foreach ( $a_m as $am ) {
                $tag    = (string) $am[0];
                $href   = trim( (string) $am[1] );
                $anchor = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $am[2] ) ) );
                if ( strpos( $href, '#' ) === 0 ) {
                    continue;
                }
                if ( strpos( $href, 'izebra.pl' ) === false && strpos( $href, '/' ) !== 0 ) {
                    continue;
                }
                $is_cta_btn = ( stripos( $tag, 'iz-mid-cta-box__btn' ) !== false );
                $anchor_low = function_exists( 'mb_strtolower' ) ? mb_strtolower( $anchor, 'UTF-8' ) : strtolower( $anchor );
                $anchor_len = function_exists( 'mb_strlen' ) ? mb_strlen( $anchor, 'UTF-8' ) : strlen( $anchor );
                if ( ! $is_cta_btn && ( $anchor_len < 8 || strpos( $anchor_low, 'http' ) === 0 || in_array( $anchor_low, $generic_anchors, true ) ) ) {
                    $bad_anchors[] = $anchor;
                }

                $entry = array(
                    'href'       => $href,
                    'anchor'     => $anchor,
                    'is_cta_btn' => $is_cta_btn,
                );
                if ( strpos( $href, '/produkt/' ) !== false || strpos( $href, '/kategoria-produktu/' ) !== false || strpos( $href, '/drukujemy/' ) !== false ) {
                    $prod_cat_links[] = $entry;
                } else {
                    $blog_links[] = $entry;
                }
            }
        }

        $ctx_prod_links = array_values( array_filter( $prod_cat_links, function( $l ) { return empty( $l['is_cta_btn'] ); } ) );

        return array(
            'word_count'             => $wc,
            'has_toc'                => ! empty( $toc_links ),
            'toc_links_count'        => count( $toc_links ),
            'toc_links'              => $toc_links,
            'h2_sections_count'      => count( $h2_sections ),
            'h2_sections'            => $h2_sections,
            'has_dtp_glossary'       => ( stripos( $content, 'iz-dtp-glossary' ) !== false || stripos( $content, 'Słowniczek DTP' ) !== false ),
            'has_dtp_tip'            => ( stripos( $content, 'iz-dtp-tip' ) !== false ),
            'has_cta_box'            => ( stripos( $content, 'iz-mid-cta-box' ) !== false ),
            'has_data_nosnippet'     => ( stripos( $content, 'data-nosnippet' ) !== false ),
            'product_category_links' => $ctx_prod_links,
            'cta_button_links_count' => count( $prod_cat_links ) - count( $ctx_prod_links ),
            'blog_links'             => $blog_links,
            'total_internal_links'   => count( $ctx_prod_links ) + count( $blog_links ),
            'generic_anchors_found'  => array_values( array_unique( $bad_anchors ) ),
        );
    }

    /**
     * Pobiera realne podpowiedzi fraz z Google Autocomplete (hl=pl).
     */
    public static function fetch_google_autocomplete( $query, $hl = 'pl' ) {
        $q = trim( (string) $query );
        if ( $q === '' ) {
            return array();
        }
        $cache_key = 'iz_gac_' . md5( $hl . '|' . $q );
        $cached    = get_transient( $cache_key );
        if ( is_array( $cached ) ) {
            return $cached;
        }

        $url  = 'https://suggestqueries.google.com/complete/search?client=firefox&hl=' . rawurlencode( $hl ) . '&gl=pl&q=' . rawurlencode( $q );
        $resp = wp_remote_get(
            $url,
            array(
                'timeout' => 7,
                'headers' => array(
                    'Accept-Language' => 'pl-PL,pl;q=0.9',
                ),
            )
        );

        if ( is_wp_error( $resp ) || (int) wp_remote_retrieve_response_code( $resp ) !== 200 ) {
            return array();
        }

        $body = (string) wp_remote_retrieve_body( $resp );
        // Odpowiedź może przyjść w UTF-8 lub ISO-8859-2 w starszych endpointach — upewnij się co do UTF-8
        if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $body, 'UTF-8' ) ) {
            $body = mb_convert_encoding( $body, 'UTF-8', 'ISO-8859-2' );
        }
        $decoded = json_decode( $body, true );
        $out     = array();
        if ( is_array( $decoded ) && isset( $decoded[1] ) && is_array( $decoded[1] ) ) {
            foreach ( $decoded[1] as $sug ) {
                $s = trim( (string) $sug );
                if ( $s !== '' && self::normalize_polish_text( $s ) !== self::normalize_polish_text( $q ) ) {
                    $out[] = $s;
                }
            }
        }

        set_transient( $cache_key, $out, 12 * HOUR_IN_SECONDS );
        return $out;
    }

    /**
     * Zbiera podpowiedzi Google Autocomplete PL dla produktu/miasta i przepuszcza je przez filtr anty-kanibalizacyjny.
     */
    public static function get_filtered_autocomplete_ideas( $product, $city, $audit, $all_products ) {
        $prod_name = isset( $product['name'] ) ? (string) $product['name'] : '';
        $seeds     = array(
            $prod_name . ' jak przygotować do druku',
            $prod_name . ' wymiary spady',
        );
        if ( $city !== '' ) {
            $seeds[] = $prod_name . ' ' . $city;
        }

        $filtered = array();
        $seen     = array();
        foreach ( $seeds as $seed ) {
            $raw_sugs = self::fetch_google_autocomplete( $seed, 'pl' );
            foreach ( $raw_sugs as $s ) {
                $norm = self::normalize_polish_text( $s );
                if ( $norm === '' || isset( $seen[ $norm ] ) ) {
                    continue;
                }
                $seen[ $norm ] = true;
                $chk           = self::check_cannibalization( $s, $s, $audit, $all_products );
                if ( ! empty( $chk['ok'] ) ) {
                    $filtered[] = $s;
                    if ( count( $filtered ) >= 8 ) {
                        return $filtered;
                    }
                }
            }
        }
        return $filtered;
    }

    /**
     * Ekstrahuje listę pytań/odpowiedzi FAQ z JSON-a Gemini lub bezpośrednio z HTML treści.
     */
    public static function extract_faq_items( $article ) {
        $items = array();
        if ( ! empty( $article['faq'] ) && is_array( $article['faq'] ) ) {
            foreach ( $article['faq'] as $f ) {
                if ( ! empty( $f['question'] ) && ! empty( $f['answer'] ) ) {
                    $items[] = array(
                        'question' => trim( wp_strip_all_tags( (string) $f['question'] ) ),
                        'answer'   => trim( wp_strip_all_tags( (string) $f['answer'] ) ),
                    );
                }
            }
        }

        if ( count( $items ) < 3 && ! empty( $article['content'] ) ) {
            $content = (string) $article['content'];
            $faq_pos = stripos( $content, 'Najczęstsze pytania' );
            if ( false === $faq_pos ) {
                $faq_pos = stripos( $content, 'FAQ' );
            }
            $slice = ( false !== $faq_pos ) ? substr( $content, $faq_pos ) : $content;
            if ( preg_match_all( '/<h3\b[^>]*>(.*?)<\/h3>\s*<p\b[^>]*>(.*?)<\/p>/isu', $slice, $m, PREG_SET_ORDER ) ) {
                $items = array();
                foreach ( $m as $pair ) {
                    $q = trim( wp_strip_all_tags( $pair[1] ) );
                    $a = trim( wp_strip_all_tags( $pair[2] ) );
                    if ( $q !== '' && $a !== '' ) {
                        $items[] = array( 'question' => $q, 'answer' => $a );
                    }
                }
            }
        }
        return array_slice( $items, 0, 6 );
    }

    /**
     * Quality Gate przed wp_insert_post(): weryfikuje długość, tabelę HTML, link produktu, checklistę DTP, sekcję FAQ oraz brak frazesów AI.
     */
    public static function validate_article_quality( $article, $product, $faq_items, $slot = 'guide' ) {
        $errors  = array();
        $content = isset( $article['content'] ) ? (string) $article['content'] : '';
        $plain   = trim( wp_strip_all_tags( $content ) );
        $words   = preg_split( '/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY );
        $wc      = is_array( $words ) ? count( $words ) : 0;

        if ( $wc < 650 ) {
            $errors[] = 'Zbyt krótka treść (' . $wc . ' słów; wymagane min. 650, docelowo 900-1200)';
        }
        if ( stripos( $content, '<table' ) === false || stripos( $content, '</table>' ) === false ) {
            $errors[] = 'Brak przejrzystej tabeli HTML <table> w treści';
        }
        $prod_url = isset( $product['url'] ) ? (string) $product['url'] : '/produkt/';
        if ( strpos( $content, $prod_url ) === false ) {
            $errors[] = 'Brak naturalnego linku wewnętrznego do karty produktu (' . $prod_url . ')';
        }

        // 1) Główny produkt musi być podlinkowany kontekstowo w 1. lub 2. akapicie <p>
        $p_matches = array();
        preg_match_all( '/<p\b[^>]*>.*?<\/p>/isu', $content, $p_matches );
        $first_two_p = ! empty( $p_matches[0] ) ? implode( ' ', array_slice( $p_matches[0], 0, 2 ) ) : '';
        if ( $first_two_p === '' || strpos( $first_two_p, $prod_url ) === false ) {
            $errors[] = 'Główny produkt (' . $prod_url . ') musi być podlinkowany kontekstowo już w 1. lub 2. akapicie <p> na początku wpisu';
        }

        // 2) Analiza linkowania wewnętrznego (4-6 linków: min. 2 produkt/kategoria + min. 2 wpisy blogowe, zakaz ogólnych anchorów)
        $struct = self::analyze_content_structure( $content );
        $ctx_prod_links = $struct['product_category_links'];
        $blog_links     = $struct['blog_links'];
        $ctx_anchors_norm = array();
        foreach ( $ctx_prod_links as $cpl ) {
            $al = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $cpl['anchor'], 'UTF-8' ) : strtolower( (string) $cpl['anchor'] );
            if ( $al !== '' ) {
                $ctx_anchors_norm[] = $al;
            }
        }
        if ( count( $ctx_prod_links ) < 2 ) {
            $errors[] = 'Za mało kontekstowych linków do produktów/kategorii sklepu (' . count( $ctx_prod_links ) . '; wymagane min. 2)';
        } elseif ( count( array_unique( $ctx_anchors_norm ) ) < 2 ) {
            $errors[] = 'Powtarzalny anchor text linków produktowych — użyj zróżnicowanych, opisowych fraz kluczowych';
        }
        if ( count( $blog_links ) < 2 ) {
            $errors[] = 'Za mało linków do powiązanych wpisów blogowych (' . count( $blog_links ) . '; wymagane min. 2)';
        }
        if ( ! empty( $struct['generic_anchors_found'] ) ) {
            $errors[] = 'Wykryto ogólny lub surowy anchor text (' . implode( ', ', $struct['generic_anchors_found'] ) . ') — zastosuj opisowe frazy kluczowe';
        }
        if ( ! $struct['has_toc'] ) {
            $errors[] = 'Brak klikalnego Spisu Treści (.iz-toc-box) opartego o kotwice H2';
        }
        if ( ! $struct['has_dtp_glossary'] ) {
            $errors[] = 'Brak sekcji Słowniczek DTP / Wskazówka z drukarni';
        }
        if ( ! $struct['has_cta_box'] ) {
            $errors[] = 'Brak wyróżnionego boksu rekomendacji produktu (.iz-mid-cta-box)';
        }
        if ( stripos( $content, 'Najczęstsze pytania' ) === false && stripos( $content, 'FAQ' ) === false ) {
            $errors[] = 'Brak nagłówka sekcji FAQ';
        }
        if ( count( $faq_items ) < 3 ) {
            $errors[] = 'Sekcja FAQ zawiera za mało pytań/odpowiedzi (' . count( $faq_items ) . '; wymagane 3-4)';
        }
        if ( stripos( $content, 'CMYK' ) === false || ( stripos( $content, 'krzyw' ) === false && stripos( $content, 'DPI' ) === false ) ) {
            $errors[] = 'Brak checklisty / wymagań DTP (CMYK, krzywe, 300 DPI)';
        }
        if ( $slot === 'local' ) {
            $has_cross_sell = ( stripos( $content, 'ulot' ) !== false || stripos( $content, 'naklej' ) !== false );
            if ( ! $has_cross_sell ) {
                $errors[] = 'Brak akapitu cross-sellingowego we wpisie lokalnym (wspomnienie o możliwości domówienia ulotek lub naklejek w jednej przesyłce)';
            }
        }

        $banned_ai = array(
            'w dzisiejszym dynamicznym świecie',
            'w erze cyfryzacji',
            'współczesny rynek wymaga',
            'podsumowując,',
            'reasumując,',
            'nie ulega wątpliwości, że',
        );
        $plain_low = function_exists( 'mb_strtolower' ) ? mb_strtolower( $plain, 'UTF-8' ) : strtolower( $plain );
        foreach ( $banned_ai as $ban ) {
            if ( strpos( $plain_low, $ban ) !== false ) {
                $errors[] = 'Wykryto szablonowy zwrot AI: "' . $ban . '"';
            }
        }

        return array(
            'ok'         => empty( $errors ),
            'word_count' => $wc,
            'errors'     => $errors,
        );
    }

    /**
     * Zwraca kanoniczną definicję węzła Organization / LocalBusiness / ProfessionalService
     * z WYŁĄCZNIE 3 oficjalnymi oddziałami marki iZebra (Warszawa ul. Działdowska 3, Kraków Bonarka, Poznań ul. Szwedzka 10A).
     */
    public static function get_official_organization_node() {
        $home_url = home_url( '/' );
        $org_id   = $home_url . '#iz-organization';
        $org_desc = 'Drukarnia Internetowa iZebra (izebra.pl) – zamówienia druku online 24/7 z dostawą kurierem DPD i do Paczkomatów InPost w całej Polsce (oddziały: Warszawa ul. Działdowska 3, Kraków Bonarka, Poznań ul. Szwedzka 10A). Wizytówki 200 szt. za 55 zł, Wizytówki Express 24h, ulotki, plakaty, banery, naklejki i teczki ofertowe.';

        $map_waw = 'https://www.google.com/maps/place/Drukarnia+internetowa+izebra.pl/@52.2340151,20.9674188,17z/data=!4m8!3m7!1s0x471ecae3eb4a6165:0xdfbbf2c696919463!8m2!3d52.2340151!4d20.9674188!9m1!1b1!16s%2Fg%2F11c6v50x0q';
        $map_krk = 'https://www.google.com/maps/search/iZebra+Bonarka,+30-962+Krak%C3%B3w';
        $map_poz = 'https://www.google.com/maps/search/iZebra+ul.+Szwedzka+10A,+61-001+Pozna%C5%84';

        $same_as = array(
            'https://www.instagram.com/poligrafia_izebra/',
            'https://www.facebook.com/izebrapl',
            'https://www.youtube.com/channel/UC186qaNLMf_ZTy4YYvwsBNw',
            'https://www.orlypoligrafii.pl/profile-698519-poligrafia-internetowa-i-zebra-pl',
            $map_waw,
            $map_krk,
            $map_poz,
        );

        return array(
            '@type'       => array( 'Organization', 'LocalBusiness', 'ProfessionalService' ),
            '@id'         => $org_id,
            'name'        => 'Drukarnia internetowa iZebra.pl',
            'alternateName' => 'iZebra.pl',
            'url'         => $home_url,
            'description' => $org_desc,
            'telephone'   => '+48 504 444 498',
            'priceRange'  => 'PLN',
            'areaServed'  => array(
                array( '@type' => 'Country', 'name' => 'Polska' ),
                array( '@type' => 'City', 'name' => 'Warszawa' ),
                array( '@type' => 'City', 'name' => 'Kraków' ),
                array( '@type' => 'City', 'name' => 'Poznań' ),
            ),
            'address'     => array(
                '@type'           => 'PostalAddress',
                'streetAddress'   => 'ul. Działdowska 3',
                'postalCode'      => '01-184',
                'addressLocality' => 'Warszawa',
                'addressRegion'   => 'Mazowieckie',
                'addressCountry'  => 'PL',
            ),
            'geo'         => array(
                '@type'     => 'GeoCoordinates',
                'latitude'  => 52.2347974,
                'longitude' => 20.9671114,
            ),
            'hasMap'      => $map_waw,
            'department'  => array(
                array(
                    '@type'     => array( 'LocalBusiness', 'ProfessionalService' ),
                    '@id'       => $home_url . '#iz-branch-warszawa',
                    'name'      => 'Drukarnia internetowa iZebra – Oddział Warszawa',
                    'url'       => $home_url,
                    'telephone' => '+48 504 444 498',
                    'hasMap'    => $map_waw,
                    'geo'       => array(
                        '@type'     => 'GeoCoordinates',
                        'latitude'  => 52.2347974,
                        'longitude' => 20.9671114,
                    ),
                    'address'   => array(
                        '@type'           => 'PostalAddress',
                        'streetAddress'   => 'ul. Działdowska 3',
                        'postalCode'      => '01-184',
                        'addressLocality' => 'Warszawa',
                        'addressRegion'   => 'Mazowieckie',
                        'addressCountry'  => 'PL',
                    ),
                ),
                array(
                    '@type'     => array( 'LocalBusiness', 'ProfessionalService' ),
                    '@id'       => $home_url . '#iz-branch-krakow',
                    'name'      => 'Drukarnia internetowa iZebra – Oddział Kraków',
                    'url'       => $home_url,
                    'telephone' => '+48 504 444 498',
                    'hasMap'    => $map_krk,
                    'geo'       => array(
                        '@type'     => 'GeoCoordinates',
                        'latitude'  => 50.0279769,
                        'longitude' => 19.9507208,
                    ),
                    'address'   => array(
                        '@type'           => 'PostalAddress',
                        'streetAddress'   => 'Bonarka',
                        'postalCode'      => '30-962',
                        'addressLocality' => 'Kraków',
                        'addressRegion'   => 'Małopolskie',
                        'addressCountry'  => 'PL',
                    ),
                ),
                array(
                    '@type'     => array( 'LocalBusiness', 'ProfessionalService' ),
                    '@id'       => $home_url . '#iz-branch-poznan',
                    'name'      => 'Drukarnia internetowa iZebra – Oddział Poznań',
                    'url'       => $home_url,
                    'telephone' => '+48 504 444 498',
                    'hasMap'    => $map_poz,
                    'geo'       => array(
                        '@type'     => 'GeoCoordinates',
                        'latitude'  => 52.3806700,
                        'longitude' => 16.9867717,
                    ),
                    'address'   => array(
                        '@type'           => 'PostalAddress',
                        'streetAddress'   => 'ul. Szwedzka 10A',
                        'postalCode'      => '61-001',
                        'addressLocality' => 'Poznań',
                        'addressRegion'   => 'Wielkopolskie',
                        'addressCountry'  => 'PL',
                    ),
                ),
            ),
            'sameAs'      => $same_as,
        );
    }

    /**
     * Buduje rozbudowany graf Schema.org JSON-LD:
     * Organization/LocalBusiness/ProfessionalService (3 oficjalne oddziały) + Article (dla wpisów) + FAQPage (1:1 z treścią).
     */
    public static function build_post_schema_graph( $post_id = 0, $override = null ) {
        $home_url = home_url( '/' );
        $org_id   = $home_url . '#iz-organization';
        $org_node = self::get_official_organization_node();

        $p         = $post_id > 0 ? get_post( $post_id ) : null;
        $ptype     = $p ? (string) $p->post_type : 'post';
        $title     = is_array( $override ) && ! empty( $override['title'] ) ? (string) $override['title'] : ( $p ? (string) $p->post_title : '' );
        $url       = is_array( $override ) && ! empty( $override['url'] ) ? (string) $override['url'] : ( $p ? (string) get_permalink( $p->ID ) : $home_url );
        $desc      = is_array( $override ) && isset( $override['description'] ) ? (string) $override['description'] : ( $p ? (string) get_post_meta( $p->ID, 'rank_math_description', true ) : '' );
        if ( $desc === '' && $p ) {
            $desc = wp_trim_words( wp_strip_all_tags( (string) $p->post_content ), 28, '…' );
        }
        $keywords  = is_array( $override ) && isset( $override['keywords'] ) ? (string) $override['keywords'] : ( $p ? (string) get_post_meta( $p->ID, 'rank_math_focus_keyword', true ) : '' );
        $pub_iso   = $p ? get_post_time( 'c', true, $p ) : gmdate( 'c' );
        $mod_iso   = $p ? get_post_modified_time( 'c', true, $p ) : gmdate( 'c' );
        $img_url   = $p ? (string) get_the_post_thumbnail_url( $p->ID, 'full' ) : '';

        $graph = array( $org_node );

        if ( $ptype === 'post' || is_array( $override ) ) {
            $article_node = array(
                '@type'            => array( 'Article', 'BlogPosting' ),
                '@id'              => $url . '#iz-article',
                'headline'         => wp_strip_all_tags( $title ),
                'description'      => wp_strip_all_tags( $desc ),
                'url'              => $url,
                'mainEntityOfPage' => array(
                    '@type' => 'WebPage',
                    '@id'   => $url,
                ),
                'inLanguage'       => 'pl-PL',
                'datePublished'    => $pub_iso,
                'dateModified'     => $mod_iso,
                'author'           => array( '@id' => $org_id ),
                'publisher'        => array( '@id' => $org_id ),
            );
            if ( $keywords !== '' ) {
                $article_node['keywords'] = $keywords;
            }
            if ( $img_url !== '' ) {
                $article_node['image'] = $img_url;
            }
            $graph[] = $article_node;
        }

        // FAQPage spójne 1:1 z treścią sekcji FAQ (wpisy blogowe, produkty WooCommerce i podstrony ofertowe)
        $faq_items = array();
        if ( is_array( $override ) && ! empty( $override['faq_items'] ) && is_array( $override['faq_items'] ) ) {
            $faq_items = $override['faq_items'];
        } elseif ( $p ) {
            $meta_faq = get_post_meta( $p->ID, '_iz_seo_faq_items', true );
            if ( ! empty( $meta_faq ) && is_array( $meta_faq ) ) {
                $faq_items = $meta_faq;
            } else {
                $faq_items = self::extract_faq_items( array( 'content' => (string) $p->post_content ) );
            }
        }

        $faq_entities = array();
        foreach ( (array) $faq_items as $item ) {
            if ( ! empty( $item['question'] ) && ! empty( $item['answer'] ) ) {
                $faq_entities[] = array(
                    '@type'          => 'Question',
                    'name'           => wp_strip_all_tags( (string) $item['question'] ),
                    'acceptedAnswer' => array(
                        '@type' => 'Answer',
                        'text'  => wp_strip_all_tags( (string) $item['answer'] ),
                    ),
                );
            }
        }
        if ( ! empty( $faq_entities ) ) {
            $graph[] = array(
                '@type'      => 'FAQPage',
                '@id'        => $url . '#iz-faq',
                'inLanguage' => 'pl-PL',
                'mainEntity' => $faq_entities,
            );
        }

        return array(
            '@context' => 'https://schema.org',
            '@graph'   => $graph,
        );
    }

    /**
     * Wstrzykuje pełny graf JSON-LD (Organization/LocalBusiness/ProfessionalService + Article/FAQPage)
     * w <head> wpisów blogowych, kart produktów WooCommerce oraz podstron ofertowych.
     */
    public static function output_faq_json_ld() {
        $is_lang_page  = is_page( array( 'vizytivky-varshava', 'vizitki-varshava' ) );
        $is_offer_page = $is_lang_page || is_page( array( 'kontakt', 'wygeneruj-projekt', 'centrum-pomocy', 'drukujemy', 'oferta-poligraficzna-warszawa', 'projekty', 'zebra' ) );
        $is_prod       = function_exists( 'is_product' ) && is_product();
        if ( ! is_singular( 'post' ) && ! $is_prod && ! $is_offer_page ) {
            return;
        }
        $post_id = get_queried_object_id();
        if ( ! $post_id ) {
            return;
        }
        if ( $is_lang_page ) {
            echo "\n<style id=\"iz-lang-landing-css\">"
                . '.iz-lang-landing{max-width:980px;margin:0 auto;padding:12px 4px 36px;box-sizing:border-box;color:#1e293b;line-height:1.65;font-size:16px}'
                . '.iz-lang-hero{background:linear-gradient(135deg,#0b192c 0%,#10334a 100%);color:#fff;border-radius:16px;padding:34px 32px;margin-bottom:26px;box-sizing:border-box}'
                . '.iz-lang-hero h2,.iz-lang-hero p{color:#fff;margin-top:0}'
                . '.iz-lang-switch{display:inline-flex;gap:8px;font-size:13px;margin-bottom:14px;opacity:.92}'
                . '.iz-lang-switch a{color:#7dd3fc;text-decoration:underline}'
                . '.iz-lang-badge{display:inline-block;background:#00b4d8;color:#0b192c;font-weight:700;font-size:12px;letter-spacing:.04em;text-transform:uppercase;padding:5px 12px;border-radius:999px;margin-bottom:12px}'
                . '.iz-lang-btns{display:flex;flex-wrap:wrap;gap:12px;margin-top:20px}'
                . '.iz-lang-btn{display:inline-block;padding:12px 20px;border-radius:10px;font-weight:700;text-decoration:none;box-sizing:border-box;text-align:center;line-height:1.3;max-width:100%}'
                . '.iz-lang-btn--primary{background:#00b4d8;color:#0b192c!important}.iz-lang-btn--primary:hover{background:#22c9ea;color:#0b192c!important}'
                . '.iz-lang-btn--ghost{background:rgba(255,255,255,.12);color:#fff!important;border:1px solid rgba(255,255,255,.4)}.iz-lang-btn--ghost:hover{background:rgba(255,255,255,.22);color:#fff!important}'
                . '.iz-lang-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;margin:22px 0}'
                . '.iz-lang-card{background:#f8fafc;border:1px solid #e2e8f0;border-top:3px solid #00b4d8;border-radius:12px;padding:20px;box-sizing:border-box}'
                . '.iz-lang-card h3{margin:0 0 8px;font-size:18px;color:#0b192c}.iz-lang-card p{margin:0 0 12px;font-size:15px;color:#334155}'
                . '.iz-lang-card a{font-weight:700;color:#0369a1;text-decoration:underline}'
                . '.iz-lang-info{background:#ecfeff;border:1px solid #a5f3fc;border-radius:12px;padding:20px 24px;margin:24px 0}'
                . '.iz-lang-faq{margin-top:26px}.iz-lang-faq h3{font-size:17px;color:#0b192c;margin:18px 0 6px}.iz-lang-faq p{margin:0 0 12px;color:#334155}'
                . '@media(max-width:600px){.iz-lang-hero{padding:24px 18px}.iz-lang-btn{width:100%}}'
                . "</style>\n";
        }
        $schema = self::build_post_schema_graph( (int) $post_id );
        if ( empty( $schema['@graph'] ) ) {
            return;
        }
        echo "\n<script type=\"application/ld+json\">" . wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n";
    }

    /**
     * Shortcode [iz_product_guides] oraz hook pod opisem strony produktu WooCommerce wyświetlający 3 najnowsze poradniki.
     */
    public static function render_product_guides_hook() {
        static $rendered_ids = array();
        if ( function_exists( 'is_product' ) && is_product() ) {
            $pid = (int) get_queried_object_id();
            if ( $pid > 0 && ! empty( $rendered_ids[ $pid ] ) ) {
                return;
            }
            $out = self::render_product_guides_shortcode( array( 'product_id' => $pid ) );
            if ( $out !== '' && $pid > 0 ) {
                $rendered_ids[ $pid ] = true;
            }
            echo $out;
        }
    }

    public static function render_product_guides_shortcode( $atts = array() ) {
        global $product;
        $atts = shortcode_atts( array( 'product_id' => 0, 'limit' => 3 ), $atts );
        $pid  = (int) $atts['product_id'];
        if ( $pid <= 0 && $product && is_object( $product ) && method_exists( $product, 'get_id' ) ) {
            $pid = (int) $product->get_id();
        }
        if ( $pid <= 0 && function_exists( 'get_queried_object_id' ) ) {
            $pid = (int) get_queried_object_id();
        }
        $p_obj = $pid > 0 ? get_post( $pid ) : null;
        if ( ! $p_obj || $p_obj->post_type !== 'product' ) {
            return '';
        }

        $slug      = sanitize_title( (string) $p_obj->post_name );
        $cache_key = 'iz_prod_guides_' . $slug;
        $guides    = get_transient( $cache_key );

        if ( ! is_array( $guides ) ) {
            // 1. Szukaj po bezpośrednim meta _iz_seo_product_slug
            $q1 = get_posts(
                array(
                    'post_type'      => 'post',
                    'post_status'    => 'publish',
                    'posts_per_page' => (int) $atts['limit'],
                    'meta_key'       => '_iz_seo_product_slug',
                    'meta_value'     => $slug,
                    'orderby'        => 'date',
                    'order'          => 'DESC',
                )
            );
            $matched = array();
            $seen    = array();
            foreach ( $q1 as $gp ) {
                $matched[]           = $gp;
                $seen[ (int) $gp->ID ] = true;
            }

            // 2. Uzupełnij najnowszymi wpisami pasującymi po rdzeniu produktu lub linkiem /produkt/<slug>/
            if ( count( $matched ) < (int) $atts['limit'] ) {
                $prod_stems = self::extract_polish_stems( (string) $p_obj->post_title . ' ' . str_replace( '-', ' ', $slug ) );
                $recent     = get_posts(
                    array(
                        'post_type'      => 'post',
                        'post_status'    => 'publish',
                        'posts_per_page' => 25,
                        'orderby'        => 'date',
                        'order'          => 'DESC',
                    )
                );
                foreach ( $recent as $rp ) {
                    if ( isset( $seen[ (int) $rp->ID ] ) ) {
                        continue;
                    }
                    $hit = ( strpos( (string) $rp->post_content, '/produkt/' . $slug . '/' ) !== false );
                    if ( ! $hit && ! empty( $prod_stems ) ) {
                        $rp_stems = self::extract_polish_stems( (string) $rp->post_title );
                        if ( count( array_intersect( $prod_stems, $rp_stems ) ) > 0 ) {
                            $hit = true;
                        }
                    }
                    if ( $hit ) {
                        $matched[]             = $rp;
                        $seen[ (int) $rp->ID ] = true;
                        if ( count( $matched ) >= (int) $atts['limit'] ) {
                            break;
                        }
                    }
                }
            }

            $guides = array();
            foreach ( array_slice( $matched, 0, (int) $atts['limit'] ) as $m ) {
                $guides[] = array(
                    'title'     => (string) $m->post_title,
                    'permalink' => (string) get_permalink( $m->ID ),
                );
            }
            set_transient( $cache_key, $guides, 15 * MINUTE_IN_SECONDS );
        }

        if ( empty( $guides ) ) {
            return '';
        }

        $html  = '<div class="iz-product-guides">' . "\n";
        $html .= '<h3 class="iz-product-guides__title">Poradniki DTP i wskazówki przed drukiem</h3>' . "\n";
        $html .= '<ul class="iz-product-guides__list">' . "\n";
        foreach ( $guides as $g ) {
            $html .= '<li><a href="' . esc_url( $g['permalink'] ) . '">' . esc_html( $g['title'] ) . '</a></li>' . "\n";
        }
        $html .= '</ul>' . "\n</div>\n";
        return $html;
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
