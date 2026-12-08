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
     * Wybiera produkt, temat/miasto oraz kolejny układ A/B/C/D bez duplikacji i powtórzeń z istniejącymi wpisami z bazy.
     */
    private static function pick_assignment( $slot, $state, $audit = null ) {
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
                $chosen_g = $guides[ $g_idx % count( $guides ) ];
                for ( $attempt = 0; $attempt < count( $guides ); $attempt++ ) {
                    $cand_g = $guides[ ( $g_idx + $attempt ) % count( $guides ) ];
                    $chk    = $audit ? self::check_cannibalization( (string) $cand_g['topic'], (string) $cand_g['topic'], $audit, $products ) : array( 'ok' => true );
                    if ( ! empty( $chk['ok'] ) ) {
                        $chosen_g = $cand_g;
                        break;
                    }
                }
                $topic = (string) $chosen_g['topic'];
                if ( ! empty( $chosen_g['product_slug'] ) ) {
                    foreach ( $products as $p ) {
                        if ( $p['slug'] === $chosen_g['product_slug'] ) {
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
                    // Sprawdź także istniejące wpisy z bazy WordPressa po rdzeniach (produkt + miasto)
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
            $topic = $product['name'] . ' — logistyka dostawy i praktyczne wskazówki dla firm w mieście ' . $city;
        } else {
            $s_idx = isset( $state['next_specialist_topic_index'] ) ? (int) $state['next_specialist_topic_index'] : 0;
            if ( ! empty( $specs ) ) {
                $chosen_s = $specs[ $s_idx % count( $specs ) ];
                for ( $attempt = 0; $attempt < count( $specs ); $attempt++ ) {
                    $cand_s = $specs[ ( $s_idx + $attempt ) % count( $specs ) ];
                    $chk    = $audit ? self::check_cannibalization( (string) $cand_s['topic'], (string) $cand_s['topic'], $audit, $products ) : array( 'ok' => true );
                    if ( ! empty( $chk['ok'] ) ) {
                        $chosen_s = $cand_s;
                        break;
                    }
                }
                $topic = (string) $chosen_s['topic'];
                if ( ! empty( $chosen_s['product_slug'] ) ) {
                    foreach ( $products as $p ) {
                        if ( $p['slug'] === $chosen_s['product_slug'] ) {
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

            $audit      = iz_auto_seo_build_audit_payload();
            $assignment = self::pick_assignment( $slot, $state, $audit );
            $products   = ! empty( $state['products'] ) ? $state['products'] : array();
            $forbidden  = self::build_forbidden_product_terms( $audit, $products );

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
                    'forbidden_product_terms_count' => count( $forbidden ),
                    'diagnostics' => $diag,
                );
            }

            // 1. Wygeneruj treść artykułu przez Gemini z weryfikacją anty-kanibalizacyjną (maks. 2 próby)
            $article         = null;
            $rejected_reason = '';
            $cannib_check    = array( 'ok' => false, 'reason' => '' );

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

                if ( ! empty( $cannib_check['ok'] ) ) {
                    break;
                }
                $rejected_reason = (string) $cannib_check['reason'];
            }

            if ( empty( $cannib_check['ok'] ) ) {
                $blocked_err = array(
                    'ok'     => false,
                    'blocked_cannibalization' => true,
                    'error'  => 'Zablokowano publikację (kanibalizacja SEO po 2 próbach): ' . $cannib_check['reason'],
                );
                self::append_history( $slot, 'blocked', $blocked_err );
                return $blocked_err;
            }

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
