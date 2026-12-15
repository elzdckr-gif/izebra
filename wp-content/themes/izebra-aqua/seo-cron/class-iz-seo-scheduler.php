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

    public static function register() {
        add_action( self::CRON_HOOK, array( __CLASS__, 'handle_wp_cron_heartbeat' ) );
        add_action( 'init', array( __CLASS__, 'maybe_schedule_and_tick' ), 30 );
        add_action( 'wp_head', array( __CLASS__, 'output_faq_json_ld' ), 25 );
        add_shortcode( 'iz_product_guides', array( __CLASS__, 'render_product_guides_shortcode' ) );
        add_action( 'woocommerce_after_single_product_summary', array( __CLASS__, 'render_product_guides_hook' ), 14 );
        add_action( 'woocommerce_after_single_product', array( __CLASS__, 'render_product_guides_hook' ), 10 );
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
            $assignment    = self::pick_assignment( $slot, $state, $audit );
            $products      = ! empty( $state['products'] ) ? $state['products'] : array();
            $forbidden     = self::build_forbidden_product_terms( $audit, $products );
            $cluster_posts = self::find_cluster_posts( $assignment['product'], $audit, $state, 0, 3 );
            $cross_sell    = self::get_cross_sell_products( $assignment['product'], $products );
            $ac_ideas      = self::get_filtered_autocomplete_ideas( $assignment['product'], $assignment['city'], $audit, $products );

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
                    'cluster_posts_found'           => count( $cluster_posts ),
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

                $faq_items   = self::extract_faq_items( $article );
                $quality_res = self::validate_article_quality( $article, $assignment['product'], $faq_items, $slot );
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

            // Upewnij się, że po tabeli DTP widnieje wyróżniony boks CTA oraz boks klastrowy przed FAQ
            $final_content = self::ensure_mid_cta_box_in_content( (string) $article['content'], $assignment['product'] );
            $final_content = self::ensure_cluster_box_in_content( $final_content, $cluster_posts );
            $final_content = self::sanitize_generated_html( $final_content );

            $slug     = sanitize_title( (string) $article['slug'] );
            $focus_kw = sanitize_text_field( (string) $article['focus_keyword'] );

            if ( get_page_by_path( $slug, OBJECT, 'post' ) ) {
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

            // 3. Zapisz wpis jako opublikowany + Rank Math SEO + FAQPage meta + klaster produktu + grafika + indeksacja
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
     * Wstrzykuje boks "Zobacz także przed drukiem" przed sekcją FAQ, jeśli w treści brak linków do klastra.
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
        if ( $existing_hits >= min( 2, count( $cluster_posts ) ) && strpos( $content, 'iz-topic-cluster-box' ) !== false ) {
            return $content;
        }
        if ( strpos( $content, 'iz-topic-cluster-box' ) !== false ) {
            return $content;
        }

        $items = '';
        foreach ( array_slice( $cluster_posts, 0, 3 ) as $cp ) {
            $items .= '<li><a href="' . esc_url( $cp['permalink'] ) . '">' . esc_html( $cp['post_title'] ) . '</a></li>' . "\n";
        }
        $box = '<div class="iz-topic-cluster-box">' . "\n"
             . '<h3>Zobacz także przed drukiem</h3>' . "\n"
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
            . '<h3 class="iz-mid-cta-box__title">Gotowy plik do druku? Zamów ' . esc_html( mb_strtolower( $prod_name, 'UTF-8' ) ) . ' w iZebra.pl</h3>' . "\n"
            . '<ul class="iz-mid-cta-box__benefits">' . "\n"
            . '<li>Natychmiastowa wycena online według nakładu, papieru i uszlachetnień</li>' . "\n"
            . '<li>Bezpłatna weryfikacja pliku pod kątem spadów 4 mm, CMYK i krzywych</li>' . "\n"
            . '<li>Wysyłka kurierem DPD, Paczkomaty InPost 24/7 lub tryb Express do 12:00</li>' . "\n"
            . '</ul>' . "\n"
            . '</div>' . "\n"
            . '<div class="iz-mid-cta-box__action">' . "\n"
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

        // 2) W treści (poza przyciskiem boksu CTA) powinny być łącznie >= 2 kontekstowe linki /produkt/ o zróżnicowanych, opisowych anchorach
        $prod_link_matches = array();
        preg_match_all( '/<a\b[^>]*href=["\']([^"\']*\/produkt\/[^"\']+)["\'][^>]*>(.*?)<\/a>/isu', $content, $prod_link_matches, PREG_SET_ORDER );
        $ctx_links          = array();
        $ctx_anchors_norm   = array();
        $bad_anchors        = array();
        $generic_anchors    = array( 'tutaj', 'kliknij', 'kliknij tutaj', 'zobacz', 'sprawdź', 'więcej', 'link', 'produkt', 'karta produktu' );
        foreach ( $prod_link_matches as $plm ) {
            if ( stripos( $plm[0], 'iz-mid-cta-box__btn' ) !== false ) {
                continue;
            }
            $anchor_txt = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $plm[2] ) ) );
            $anchor_low = function_exists( 'mb_strtolower' ) ? mb_strtolower( $anchor_txt, 'UTF-8' ) : strtolower( $anchor_txt );
            $ctx_links[] = array( 'href' => $plm[1], 'anchor' => $anchor_txt );
            if ( $anchor_low !== '' ) {
                $ctx_anchors_norm[] = $anchor_low;
            }
            $anchor_len = function_exists( 'mb_strlen' ) ? mb_strlen( $anchor_txt, 'UTF-8' ) : strlen( $anchor_txt );
            if ( $anchor_len < 8 || strpos( $anchor_low, 'http' ) === 0 || in_array( $anchor_low, $generic_anchors, true ) ) {
                $bad_anchors[] = $anchor_txt;
            }
        }
        if ( count( $ctx_links ) < 2 ) {
            $errors[] = 'Za mało kontekstowych linków do produktów w treści (' . count( $ctx_links ) . '; wymagane 2-3: główny produkt + cross-selling)';
        } elseif ( count( array_unique( $ctx_anchors_norm ) ) < 2 ) {
            $errors[] = 'Powtarzalny anchor text linków produktowych — użyj zróżnicowanych, opisowych fraz dopasowanych do zdania';
        }
        if ( ! empty( $bad_anchors ) ) {
            $errors[] = 'Zbyt ogólny lub surowy anchor linku produktowego (' . implode( ', ', $bad_anchors ) . ') — zastosuj opisowy anchor text';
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
     * Wstrzykuje poprawny schemat JSON-LD FAQPage w <head> pojedynczego wpisu.
     */
    public static function output_faq_json_ld() {
        if ( ! is_singular( 'post' ) ) {
            return;
        }
        $post_id = get_queried_object_id();
        if ( ! $post_id ) {
            return;
        }
        $faq_items = get_post_meta( $post_id, '_iz_seo_faq_items', true );
        if ( empty( $faq_items ) || ! is_array( $faq_items ) ) {
            return;
        }

        $entities = array();
        foreach ( $faq_items as $item ) {
            if ( ! empty( $item['question'] ) && ! empty( $item['answer'] ) ) {
                $entities[] = array(
                    '@type'          => 'Question',
                    'name'           => (string) $item['question'],
                    'acceptedAnswer' => array(
                        '@type' => 'Answer',
                        'text'  => (string) $item['answer'],
                    ),
                );
            }
        }
        if ( empty( $entities ) ) {
            return;
        }

        $schema = array(
            '@context'   => 'https://schema.org',
            '@type'      => 'FAQPage',
            'mainEntity' => $entities,
        );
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
