<?php
/**
 * Klient Google Gemini API (tekst: gemini-2.5-flash, grafika: Gemini Image API + fallback PHP GD/Imagick)
 * uruchamiany wyłącznie po stronie serwera.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class IZ_SEO_Gemini {

    const TEXT_MODEL  = 'gemini-flash-latest';
    const IMAGE_MODEL = 'gemini-3.1-flash-image-preview';

    /**
     * Modele tekstowe z rodziny Gemini Flash (w pełni kompatybilne z planem Free tier).
     * Możliwość nadpisania stałą IZ_GEMINI_TEXT_MODEL lub opcją WP iz_gemini_text_model.
     */
    public static function get_text_models() {
        $models = array();
        if ( defined( 'IZ_GEMINI_TEXT_MODEL' ) && trim( (string) IZ_GEMINI_TEXT_MODEL ) !== '' ) {
            $models[] = trim( (string) IZ_GEMINI_TEXT_MODEL );
        }
        if ( function_exists( 'get_option' ) ) {
            $opt_mdl = trim( (string) get_option( 'iz_gemini_text_model', '' ) );
            if ( $opt_mdl !== '' && ! in_array( $opt_mdl, $models, true ) ) {
                $models[] = $opt_mdl;
            }
        }
        $defaults = array(
            'gemini-flash-latest',
            'gemini-2.5-flash',
            'gemini-3.8-flash',
            'gemini-2.5-flash-lite',
            'gemini-flash-lite-latest',
        );
        foreach ( $defaults as $m ) {
            if ( ! in_array( $m, $models, true ) ) {
                $models[] = $m;
            }
        }
        return $models;
    }

    public static function get_image_models() {
        return array(
            'gemini-3.1-flash-image-preview',
            'gemini-3.1-flash-lite-image',
            'gemini-2.5-flash-image',
        );
    }

    /**
     * Odczytuje GEMINI_API_KEY ze stałej wp-config.php, trwałej opcji WP (iz_gemini_api_key),
     * pliku seo-cron/.env lub zmiennej środowiskowej.
     */
    public static function get_api_key() {
        if ( defined( 'IZ_GEMINI_API_KEY' ) && trim( (string) IZ_GEMINI_API_KEY ) !== '' ) {
            return trim( (string) IZ_GEMINI_API_KEY );
        }

        if ( function_exists( 'get_option' ) ) {
            $opt_key = trim( (string) get_option( 'iz_gemini_api_key', '' ) );
            if ( $opt_key !== '' ) {
                return $opt_key;
            }
        }

        $env_file = __DIR__ . '/.env';
        if ( file_exists( $env_file ) && is_readable( $env_file ) ) {
            $lines = @file( $env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
            if ( is_array( $lines ) ) {
                foreach ( $lines as $line ) {
                    $line = trim( (string) $line );
                    if ( $line === '' || strpos( $line, '#' ) === 0 ) {
                        continue;
                    }
                    if ( strpos( $line, 'GEMINI_API_KEY=' ) === 0 ) {
                        $val = trim( substr( $line, strlen( 'GEMINI_API_KEY=' ) ) );
                        $val = trim( $val, "\"' \t\r\n" );
                        if ( $val !== '' ) {
                            return $val;
                        }
                    }
                }
            }
        }

        $env_val = getenv( 'GEMINI_API_KEY' );
        return is_string( $env_val ) ? trim( $env_val ) : '';
    }

    /**
     * Zapisuje bezpiecznie GEMINI_API_KEY zarówno w bazie WP (opcja iz_gemini_api_key, odporna na zmianę motywu),
     * jak i w pliku seo-cron/.env (poza repozytorium Git).
     */
    public static function save_api_key_env( $api_key ) {
        $api_key = trim( (string) $api_key, "\"' \t\r\n" );
        if ( $api_key === '' ) {
            return array( 'ok' => false, 'error' => 'Pusty klucz GEMINI_API_KEY.' );
        }

        $db_saved = false;
        if ( function_exists( 'update_option' ) ) {
            update_option( 'iz_gemini_api_key', $api_key, false );
            $db_saved = ( trim( (string) get_option( 'iz_gemini_api_key', '' ) ) === $api_key );
        }

        $env_file = __DIR__ . '/.env';
        $content  = "# iZebra Server SEO Cron Secrets (outside Git)\nGEMINI_API_KEY=" . $api_key . "\n";
        $written  = @file_put_contents( $env_file, $content, LOCK_EX );
        if ( false !== $written ) {
            @chmod( $env_file, 0600 );
        }

        if ( ! $db_saved && false === $written ) {
            return array( 'ok' => false, 'error' => 'Nie można zapisać klucza GEMINI_API_KEY ani w bazie WP, ani w seo-cron/.env.' );
        }

        return array(
            'ok'         => true,
            'db_saved'   => $db_saved,
            'env_exists' => file_exists( $env_file ),
            'key_prefix' => substr( $api_key, 0, 8 ) . '...',
        );
    }

    /**
     * Wywołuje Gemini REST API generateContent.
     */
    public static function call_generate_content( $model, $payload, $timeout = 75 ) {
        $api_key = self::get_api_key();
        if ( $api_key === '' ) {
            return array(
                'ok'        => false,
                'http_code' => 0,
                'error'     => 'Brak klucza GEMINI_API_KEY w seo-cron/.env.',
            );
        }

        $url  = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
        $resp = wp_remote_post(
            $url,
            array(
                'timeout' => $timeout,
                'headers' => array(
                    'Content-Type'   => 'application/json; charset=utf-8',
                    'X-goog-api-key' => $api_key,
                ),
                'body'    => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
            )
        );

        if ( is_wp_error( $resp ) ) {
            return array(
                'ok'        => false,
                'http_code' => 0,
                'error'     => 'WP_Error: ' . $resp->get_error_message(),
            );
        }

        $code = (int) wp_remote_retrieve_response_code( $resp );
        $body = (string) wp_remote_retrieve_body( $resp );
        $json = json_decode( $body, true );

        if ( $code < 200 || $code >= 300 || ! is_array( $json ) ) {
            $err_msg = ( is_array( $json ) && ! empty( $json['error']['message'] ) )
                ? (string) $json['error']['message']
                : substr( trim( wp_strip_all_tags( $body ) ), 0, 260 );
            return array(
                'ok'        => false,
                'http_code' => $code,
                'error'     => $err_msg !== '' ? $err_msg : ( 'HTTP ' . $code ),
                'raw'       => $json,
            );
        }

        return array(
            'ok'        => true,
            'http_code' => $code,
            'model'     => $model,
            'data'      => $json,
        );
    }

    /**
     * Próbuje kolejnych modeli z listy na wypadek chwilowego przeciążenia (503/429) lub wycofania modelu (404).
     */
    public static function call_generate_content_with_fallback( $models, $payload, $timeout = 75 ) {
        $last_err = array(
            'ok'        => false,
            'http_code' => 0,
            'model'     => '',
            'error'     => 'Brak modeli do wywołania.',
        );
        foreach ( (array) $models as $mdl ) {
            $res          = self::call_generate_content( $mdl, $payload, $timeout );
            $res['model'] = $mdl;
            if ( ! empty( $res['ok'] ) ) {
                return $res;
            }
            $last_err = $res;
            // Jeśli klucz odrzucony (401/403) lub brak środków / wyczerpane kredyty (402), przerwanie pętli.
            if ( isset( $res['http_code'] ) && in_array( (int) $res['http_code'], array( 401, 402, 403 ), true ) ) {
                break;
            }
        }
        return $last_err;
    }

    /**
     * Weryfikuje połączenie i dostępność modeli tekstowego/graficznego oraz bibliotek GD/Imagick/czcionek.
     */
    public static function run_diagnostics_test( $include_image_probe = true ) {
        $key = self::get_api_key();
        $out = array(
            'env_file_exists' => file_exists( __DIR__ . '/.env' ),
            'key_configured'  => ( $key !== '' ),
            'key_prefix'      => $key !== '' ? ( substr( $key, 0, 8 ) . '...' ) : '',
            'php_version'     => PHP_VERSION,
            'gd_loaded'       => extension_loaded( 'gd' ) && function_exists( 'imagecreatetruecolor' ),
            'imagick_loaded'  => class_exists( 'Imagick' ),
            'ttf_font_path'   => (string) self::find_unicode_ttf_font(),
            'text_api'        => array( 'ok' => false ),
            'image_api'       => array( 'ok' => false, 'fallback_gd_ready' => false ),
        );

        if ( $key !== '' ) {
            $text_res = self::call_generate_content_with_fallback(
                self::get_text_models(),
                array(
                    'contents'         => array(
                        array(
                            'parts' => array(
                                array( 'text' => 'Odpowiedz wyłącznie poprawnym JSON: {"status":"ok","service":"iz-seo-gemini"}' ),
                            ),
                        ),
                    ),
                    'generationConfig' => array(
                        'responseMimeType' => 'application/json',
                        'temperature'      => 0.1,
                        'maxOutputTokens'  => 64,
                    ),
                ),
                20
            );

            $text_reply = '';
            if ( $text_res['ok'] && ! empty( $text_res['data']['candidates'][0]['content']['parts'] ) ) {
                foreach ( $text_res['data']['candidates'][0]['content']['parts'] as $tp ) {
                    if ( isset( $tp['text'] ) ) {
                        $text_reply .= (string) $tp['text'];
                    }
                }
                $text_reply = trim( $text_reply );
            }
            $out['text_api'] = array(
                'ok'        => $text_res['ok'] && $text_reply !== '',
                'model'     => ! empty( $text_res['model'] ) ? $text_res['model'] : self::TEXT_MODEL,
                'http_code' => $text_res['http_code'],
                'reply'     => $text_reply,
                'error'     => isset( $text_res['error'] ) ? $text_res['error'] : '',
            );

            if ( $include_image_probe ) {
                $img_res = self::call_generate_content_with_fallback(
                    self::get_image_models(),
                    array(
                        'contents'         => array(
                            array(
                                'parts' => array(
                                    array( 'text' => 'Minimal photorealistic white business card mockup on wooden desk, Polish text Biuro Horizon Warszawa' ),
                                ),
                            ),
                        ),
                        'generationConfig' => array(
                            'responseModalities' => array( 'TEXT', 'IMAGE' ),
                        ),
                    ),
                    18
                );

                $has_img = false;
                if ( $img_res['ok'] && ! empty( $img_res['data']['candidates'][0]['content']['parts'] ) ) {
                    foreach ( $img_res['data']['candidates'][0]['content']['parts'] as $part ) {
                        if ( ! empty( $part['inlineData']['data'] ) ) {
                            $has_img = true;
                            break;
                        }
                    }
                }
                $out['image_api'] = array(
                    'ok'        => $has_img,
                    'model'     => ! empty( $img_res['model'] ) ? $img_res['model'] : self::IMAGE_MODEL,
                    'http_code' => $img_res['http_code'],
                    'error'     => $has_img ? '' : ( isset( $img_res['error'] ) ? $img_res['error'] : 'No inlineData image returned' ),
                );
            } else {
                $out['image_api'] = array(
                    'ok'      => false,
                    'skipped' => true,
                    'note'    => 'Pominięto sondę Image API w trybie --dry-run (aktywny fallback PHP GD).',
                );
            }
        }

        // Test generatora fallback GD/Imagick w pamięci (bez zapisu do Mediów)
        $gd_test = self::generate_gd_mockup_base64(
            array(
                'title'      => 'Wizytówki firmowe — test systemu E-E-A-T',
                'product'    => 'Wizytówki',
                'city'       => 'Warszawa',
                'company'    => 'Biuro Projektowe Horizon',
                'spec_line'  => '90x50 mm | Spad 4 mm | Kreda mat 350g',
                'slot'       => 'guide',
            )
        );
        $out['image_api']['fallback_gd_ready']  = ! empty( $gd_test['ok'] );
        $out['image_api']['fallback_gd_engine'] = ! empty( $gd_test['engine'] ) ? $gd_test['engine'] : '';
        $out['image_api']['fallback_gd_bytes']  = ! empty( $gd_test['base64'] ) ? strlen( base64_decode( $gd_test['base64'] ) ) : 0;

        return $out;
    }

    /**
     * Zwraca pulę opisowych, naturalnych anchor textów dla linkowania produktów WooCommerce (opartych m.in. na frazach GSC).
     */
    public static function get_descriptive_anchor_pools() {
        return array(
            'wizytowka' => array(
                'skonfiguruj wizytówki na papierze kredowym 350g',
                'ekonomiczny druk wizytówek online z darmową weryfikacją pliku',
                'zamów wydruk wizytówek firmowych w Warszawie',
                'sprawdź cennik druku wizytówek w Warszawie i online',
                'wyceń tanie wizytówki firmowe bez utraty jakości',
                'zamów druk wizytówek w Warszawie z dostawą DPD lub InPost',
                'sprawdź kalkulator wydruku wizytówek online',
            ),
            'wizytowki-expres' => array(
                'ekspresowy druk wizytówek w Warszawie z realizacją do 12:00',
                'wizytówki 24h z wysyłką tego samego dnia',
                'wizytówki od ręki w Warszawie (odbiór na Bemowie/Woli)',
                'sprawdź cennik wizytówek express z wysyłką tego samego dnia',
                'zamów pilny wydruk wizytówek 24h online przed 12:00',
                'skonfiguruj wizytówki od ręki w Warszawie na targi i spotkania',
                'ekspresowy wydruk wizytówek 24h w warszawskiej drukarni',
            ),
            'ulotki' => array(
                'zamów ulotki składane lub standardowe online',
                'sprawdź cennik druku ulotek reklamowych w iZebra.pl',
                'skonfiguruj ulotki promocyjne dla firmy w kalkulatorze online',
            ),
            'ulotki-express' => array(
                'zamów ekspresowy druk ulotek z odbiorem lub wysyłką do 12:00',
                'sprawdź pilny druk ulotek 24h na targi i wydarzenia',
            ),
            'naklejki' => array(
                'dobierz naklejki firmowe na opakowania i słoiki',
                'skonfiguruj samoprzylepne naklejki i etykiety z logo online',
            ),
            'dyplomya4' => array(
                'sprawdź sztywne dyplomy i certyfikaty A4 350g',
            ),
            'plakaty' => array(
                'zobacz ofertę druku plakatów reklamowych od A3 do B0',
            ),
            'teczki-ofertowe' => array(
                'zamów teczki ofertowe A4 z miejscem na wizytówkę',
            ),
        );
    }

    /**
     * Pobiera listę opisowych anchor textów dla wskazanego slugu produktu.
     */
    public static function get_descriptive_anchors_for_product( $product_slug ) {
        $pools = self::get_descriptive_anchor_pools();
        $slug  = sanitize_title( (string) $product_slug );
        if ( isset( $pools[ $slug ] ) ) {
            return $pools[ $slug ];
        }
        return array(
            'skonfiguruj parametry wydruku w kalkulatorze online iZebra.pl',
            'sprawdź cennik i terminy realizacji tego produktu online',
        );
    }

    /**
     * Generuje kompletny artykuł SEO/E-E-A-T w formacie JSON przez Gemini 2.5 Flash.
     */
    public static function generate_article( $ctx ) {
        $slot              = (string) $ctx['slot'];
        $layout            = (string) $ctx['layout'];
        $product           = $ctx['product'];
        $city              = isset( $ctx['city'] ) ? (string) $ctx['city'] : '';
        $topic_title       = isset( $ctx['topic'] ) ? (string) $ctx['topic'] : '';
        $occupied_list     = array_slice( (array) $ctx['occupied_keywords'], 0, 260 );
        $existing_posts    = array_slice( (array) $ctx['existing_posts'], 0, 70 );
        $cluster_posts     = isset( $ctx['cluster_posts'] ) ? array_slice( (array) $ctx['cluster_posts'], 0, 4 ) : array();
        $cross_sell_list   = isset( $ctx['cross_sell_products'] ) ? array_slice( (array) $ctx['cross_sell_products'], 0, 3 ) : array();
        $wc_products       = isset( $ctx['wc_products'] ) && is_array( $ctx['wc_products'] ) ? $ctx['wc_products'] : array();
        $priority_new_wc   = isset( $ctx['priority_new_products'] ) && is_array( $ctx['priority_new_products'] ) ? $ctx['priority_new_products'] : array();
        $wc_categories     = isset( $ctx['product_categories'] ) && is_array( $ctx['product_categories'] ) ? array_slice( $ctx['product_categories'], 0, 15 ) : array();
        $autocomplete_list = isset( $ctx['autocomplete_ideas'] ) ? array_slice( (array) $ctx['autocomplete_ideas'], 0, 8 ) : array();
        $forbidden_prod    = isset( $ctx['forbidden_product_terms'] ) ? array_slice( (array) $ctx['forbidden_product_terms'], 0, 80 ) : array();
        $rejected_feedback = isset( $ctx['rejected_reason'] ) ? trim( (string) $ctx['rejected_reason'] ) : '';

        $links_hint = array();
        foreach ( $existing_posts as $ep ) {
            if ( ! empty( $ep['permalink'] ) && ! empty( $ep['post_title'] ) ) {
                $kw_part      = ! empty( $ep['focus_keyword'] ) ? ' [focus_keyword: ' . $ep['focus_keyword'] . ']' : '';
                $links_hint[] = '- ' . $ep['post_title'] . ' => ' . $ep['permalink'] . $kw_part;
            }
        }

        $wc_priority_lines = array();
        foreach ( $priority_new_wc as $np ) {
            $cats = ! empty( $np['categories'] ) ? implode( ', ', (array) $np['categories'] ) : 'Druk online';
            $desc = ! empty( $np['short_desc'] ) ? ' | Opis: ' . $np['short_desc'] : '';
            $wc_priority_lines[] = '- [PRIORYTET — NOWY PRODUKT ' . $np['date'] . '] ' . $np['title'] . ' => ' . $np['url'] . ' (kategoria: ' . $cats . ')' . $desc;
        }
        $wc_priority_str = ! empty( $wc_priority_lines )
            ? implode( "\n", $wc_priority_lines )
            : '(brak nowo dodanych produktów z ostatnich 30 dni — priorytetowo linkuj główny produkt oraz powiązane produkty cross-sellingowe poniżej)';

        $wc_catalog_lines = array();
        foreach ( array_slice( $wc_products, 0, 35 ) as $wp_item ) {
            $cats   = ! empty( $wp_item['categories'] ) ? implode( ', ', (array) $wp_item['categories'] ) : 'Poligrafia';
            $tag    = ! empty( $wp_item['is_priority_new'] ) ? '[PRIORYTET NOWY] ' : '';
            $desc   = ! empty( $wp_item['short_desc'] ) ? ' — ' . $wp_item['short_desc'] : '';
            $wc_catalog_lines[] = '- ' . $tag . $wp_item['title'] . ' => ' . $wp_item['url'] . ' [kat: ' . $cats . ', dodano: ' . $wp_item['date'] . ']' . $desc;
        }
        $wc_catalog_str = ! empty( $wc_catalog_lines ) ? implode( "\n", $wc_catalog_lines ) : '(użyj listy produktów cross-sellingowych)';

        $wc_cat_lines = array();
        foreach ( $wc_categories as $wcat ) {
            if ( ! empty( $wcat['name'] ) && ! empty( $wcat['url'] ) ) {
                $wc_cat_lines[] = '- Kategoria: ' . $wcat['name'] . ' => ' . $wcat['url'];
            }
        }
        $wc_cat_str = ! empty( $wc_cat_lines ) ? "\nKATEGORIE SKLEPU WOOCOMMERCE:\n" . implode( "\n", $wc_cat_lines ) : '';

        $cluster_hint = array();
        foreach ( $cluster_posts as $cp ) {
            if ( ! empty( $cp['permalink'] ) && ! empty( $cp['post_title'] ) ) {
                $kw_part        = ! empty( $cp['focus_keyword'] ) ? ' [focus_keyword: ' . $cp['focus_keyword'] . ']' : '';
                $cluster_hint[] = '- ' . $cp['post_title'] . ' => ' . $cp['permalink'] . $kw_part;
            }
        }
        $cluster_str = ! empty( $cluster_hint ) ? implode( "\n", $cluster_hint ) : '(brak wcześniejszych wpisów klastrowych dla tego produktu — wybierz 2-3 powiązane tematycznie poradniki z listy bloga poniżej)';

        $cross_sell_hint = array();
        foreach ( $cross_sell_list as $cs ) {
            if ( ! empty( $cs['url'] ) && ! empty( $cs['name'] ) ) {
                $ex = ! empty( $cs['anchor_example'] ) ? ' (przykładowy anchor: "' . $cs['anchor_example'] . '")' : '';
                $cross_sell_hint[] = '- ' . $cs['name'] . ' => https://izebra.pl' . $cs['url'] . $ex;
            }
        }
        $cross_sell_str = ! empty( $cross_sell_hint )
            ? implode( "\n", $cross_sell_hint )
            : "- Ulotki => https://izebra.pl/produkt/ulotki/ (przykładowy anchor: \"zamów ulotki składane online\")\n- Naklejki => https://izebra.pl/produkt/naklejki/ (przykładowy anchor: \"dobierz naklejki firmowe na opakowania\")";
        $prod_slug           = isset( $product['slug'] ) ? (string) $product['slug'] : '';
        $primary_anchors     = self::get_descriptive_anchors_for_product( $prod_slug );
        $primary_anchors_str = '- "' . implode( "\"\n- \"", $primary_anchors ) . '"';
        $ac_str              = ! empty( $autocomplete_list ) ? implode( ', ', $autocomplete_list ) : '(brak dodatkowych podpowiedzi)';

        $layout_instructions = array(
            'A' => 'UKŁAD A (Poradnik krok po kroku + Spis Treści + Słowniczek DTP): bezpośredni wstęp z praktyki drukarni (z kontekstowym linkiem do głównego produktu już w 1. lub 2. akapicie <p>) -> klikalny Spis Treści (<nav class="iz-toc-box" data-nosnippet>) oparty o kotwice id="..." wszystkich nagłówków H2 -> poradnik krok po kroku (H2 z id="...") -> sekcja "Słowniczek DTP i wskazówka z drukarni" (<div class="iz-dtp-glossary"> + <div class="iz-dtp-tip">) -> tabela porównawcza HTML <table> (formaty netto/brutto ze spadem 3-4 mm, marginesem 8 mm lub nakłady 100/250/500/1000 szt.) -> boks rekomendacji produktu <div class="iz-mid-cta-box">...</div> -> checklista przygotowania pliku do druku (<div class="iz-dtp-checklist">) + naturalne linki do produktów i wpisów blogowych -> sekcja <h2 id="najczestsze-pytania-faq">Najczęstsze pytania (FAQ)</h2> (3-4 H3 + P).',
            'B' => 'UKŁAD B (Porównanie wariantów + 3 branże + Słowniczek DTP): wstęp problemowy z linkiem do głównego produktu już w 1. lub 2. akapicie <p> -> klikalny Spis Treści (<nav class="iz-toc-box" data-nosnippet>) -> tabela porównawcza HTML <table> (Standard 2-3 dni vs Express do 12:00, gramatury i folia Soft Touch/mat/błysk) -> boks rekomendacji produktu <div class="iz-mid-cta-box">...</div> -> rekomendacje dla 3 konkretnych branż (z naturalnymi linkami do produktów sklepu i powiązanych poradników blogowych) -> sekcja "Słowniczek DTP i wskazówka z drukarni" (<div class="iz-dtp-glossary"> + <div class="iz-dtp-tip">) -> checklista DTP + dostawa InPost/DPD -> sekcja <h2 id="najczestsze-pytania-faq">Najczęstsze pytania (FAQ)</h2> (3-4 H3 + P).',
            'C' => 'UKŁAD C (Scenariusz lokalny / Case study + Logistyka + Słowniczek DTP): wstęp osadzony w realiach miasta/wydarzenia z linkiem do głównego produktu już w 1. lub 2. akapicie <p> -> klikalny Spis Treści (<nav class="iz-toc-box" data-nosnippet>) -> 2-3 konkretne lokalne scenariusze firm i branż (dzielnice, targi, punkty usługowe — bez doorway spamu) -> sekcja "Słowniczek DTP i wskazówka z drukarni" (<div class="iz-dtp-glossary"> + <div class="iz-dtp-tip">) + tabela czasów dostawy InPost/DPD oraz wariantów <table> -> boks rekomendacji produktu <div class="iz-mid-cta-box">...</div> -> akapit cross-sellingowy z linkami do produktów i wpisów blogowych + checklista DTP -> sekcja <h2 id="najczestsze-pytania-faq">Najczęstsze pytania (FAQ)</h2> (3-4 H3 + P).',
            'D' => 'UKŁAD D (Błędy Przed vs Po + Specyfikacja DTP + Słowniczek DTP): konkretny wstęp o problemach odrzucanych przez przygotowalnię DTP z linkiem do głównego produktu już w 1. lub 2. akapicie <p> -> klikalny Spis Treści (<nav class="iz-toc-box" data-nosnippet>) -> tabela HTML <table> zestawiająca błędy "Przed poprawką vs Po poprawce" (Canva PDF bez spadu 3-4 mm, tekst bliżej niż margines bezpieczny 8 mm / 3 mm, RGB zamiast CMYK, czcionki bez krzywych) -> boks rekomendacji produktu <div class="iz-mid-cta-box">...</div> -> sekcja "Słowniczek DTP i wskazówka z drukarni" (<div class="iz-dtp-glossary"> + <div class="iz-dtp-tip">) -> checklista DTP + naturalne linki do produktów i bloga -> sekcja <h2 id="najczestsze-pytania-faq">Najczęstsze pytania (FAQ)</h2> (3-4 H3 + P).',
        );

        $chosen_layout_desc = isset( $layout_instructions[ $layout ] ) ? $layout_instructions[ $layout ] : $layout_instructions['A'];

        $product_json  = wp_json_encode( $product, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        $occ_str       = implode( ', ', $occupied_list );
        $forbidden_str = implode( ', ', $forbidden_prod );
        $links_str     = implode( "\n", $links_hint );

        $slot_scope = ( $slot === 'local' )
            ? "SLOT: local (UNIKALNY poradnik ekspresowego zamówienia online dla firm i wydarzeń B2B w mieście {$city}, dotyczący produktu {$product['name']}). BEZWZGLĘDNY ZAKAZ DOORWAY PAGES: artykuł NIE może być szablonem z podmienioną nazwą miasta! Musi zawierać: (1) dokładny harmonogram dostawy (wysyłka EXPRESS tego samego dnia do godz. 12:00, kurier DPD 1-2 dni robocze do {$city}, Paczkomaty InPost 24/7), (2) 2-3 autentyczne lokalne zastosowania B2B/targowe/eventowe specyficzne dla {$city} (konkretne dzielnice biznesowe, centra targowe, konferencje lub branże w {$city}), (3) sekcję Słowniczek DTP / Wskazówka z drukarni, tabelę parametrów/dostawy, boks CTA po tabeli, checklistę DTP oraz lokalne FAQ, (4) OBOWIĄZKOWY krótki akapit cross-sellingowy (np. w jednej przesyłce klient może od razu domówić także ulotki lub naklejki firmowe). W meta_desc akcentuj szybką dostawę do {$city}."
            : ( ( $slot === 'specialist' )
                ? "SLOT: specialist (ekspercki artykuł specjalistyczny/porównawczy dla produktu {$product['name']} na temat: {$topic_title})."
                : "SLOT: guide (poradnik produktowy o intencji informacyjnej/DTP dla produktu {$product['name']} i tematu: {$topic_title})." );

        $retry_note = $rejected_feedback !== ''
            ? "\nPOPRZEDNIA PRÓBA ZOSTAŁA ODRZUCONA PRZEZ QUALITY GATE / ANTY-KANIBALIZACJĘ:\n{$rejected_feedback}\nNAPRAW TEN BŁĄD BEZWZGLĘDNIE i wygeneruj poprawną, unikalną wersję spełniającą wszystkie wymogi!\n"
            : '';

        $prompt = <<<PROMPT
Jesteś starszym doradcą poligraficznym i operatorem DTP w drukarni internetowej iZebra.pl (oddziały i punkty obsługi: Warszawa ul. Działdowska 3, Kraków, Poznań; zamówienia online 24/7 z dostawą w całej Polsce). Napisz kompletny, unikalny ekspercki artykuł blogowy po polsku.

{$slot_scope}
{$retry_note}

WYMAGANY UKŁAD STRUKTURY (zachowaj tę kolejność sekcji):
{$chosen_layout_desc}

DANE GŁÓWNEGO PRODUKTU IZEBRA.PL (użyj dokładnych parametrów, link produktu: https://izebra.pl{$product['url']}):
{$product_json}

PRIORYTETOWE NOWE PRODUKTY SKLEPU (dodane w ostatnich 30 dniach — wpleć link jeśli tematycznie pasuje!):
{$wc_priority_str}

PEŁNA LISTA OPUBLIKOWANYCH PRODUKTÓW WOOCOMMERCE NA IZEBRA.PL:
{$wc_catalog_str}{$wc_cat_str}

REALNE PODPOWIEDZI UŻYTKOWNIKÓW Z GOOGLE AUTOCOMPLETE PL (uwzględnij w tematyce lub pytaniach FAQ, jeśli pasują bez kanibalizacji):
{$ac_str}

STAŁE PARAMETRY DRUKARNI:
- Spady: 3–4 mm na stronę (standard iZebra 4 mm; w projektach wielkoformatowych i wizytówkach zawsze zachowuj bezpieczny margines wewnętrzny 3–4 mm, a przy składaniu/bigowaniu lub wizytówkach z ramką i generatorem DTP nawet 8 mm od linii cięcia).
- Pliki: PDF / JPG / TIFF, przestrzeń barwna CMYK, 300 DPI, czcionki zamienione na krzywe (outlines).
- Tryb EXPRESS: wysyłka tego samego dnia roboczego przy zamówieniu i opłaceniu poprawnego pliku do godz. 12:00.
- Dostawa: Paczkomaty InPost 24/7, kurier DPD (1-2 dni robocze na terenie całej Polski), wsparcie dla firm z Warszawy (ul. Działdowska 3), Krakowa i Poznania.
- Pomoc graficzna: bezpłatna weryfikacja techniczna pliku przed drukiem + możliwość zamówienia projektu graficznego.

ARCHITEKTURA TREŚCI (TOPICAL AUTHORITY + UX + GOOGLE E-E-A-T — OBOWIĄZKOWE!):
1. Długość treści HTML w polu "content": 950 do 1300 słów (bezwzględnie minimum 700 słów). NIE umieszczaj znacznika <h1> w "content" (H1 generuje motyw z "post_title").
2. KLIKALNY SPIS TREŚCI (Table of Contents) + KOTWICE H2:
   - Każdemu nagłówkowi <h2> w treści nadaj krótki, unikalny atrybut id="slug-bez-polskich-znakow" (np. <h2 id="jak-przygotowac-plik-do-druku">...</h2>).
   - Po 1–2 akapitach wstępu wstaw klikalny spis treści:
     <nav class="iz-toc-box" aria-label="Spis treści" data-nosnippet><p class="iz-toc-box__title">Spis treści</p><ol><li><a href="#id-naglowka">Tytuł H2</a></li>...</ol></nav>
3. SEKCJA „SŁOWNICZEK DTP / WSKAZÓWKA Z DRUKARNI” (OBOWIĄZKOWA!):
   - Dodaj osobną sekcję z nagłówkiem <h2 id="slowniczek-dtp-wskazowka-z-drukarni">Słowniczek DTP i wskazówka z drukarni</h2> zawierającą:
     a) Blok <div class="iz-dtp-glossary"><dl><dt>Spad drukarski (3–4 mm)</dt><dd>...</dd><dt>Margines bezpieczny (do 8 mm)</dt><dd>...</dd><dt>Przestrzeń barwna CMYK</dt><dd>...</dd><dt>Czcionki zamienione na krzywe</dt><dd>...</dd></dl></div> — wyjaśnij konkretne pojęcia DTP w kontekście tematu artykułu!
     b) Wyróżniony blok praktyczny <div class="iz-dtp-tip"><strong>Wskazówka z przygotowalni DTP iZebra.pl:</strong><p>...</p></div> opisujący realny przypadek klienta.
4. TABELA I CHECKLISTA DTP:
   - Obowiązkowo zawrzyj min. 1 przejrzystą tabelę HTML <table><thead>...</thead><tbody>...</tbody></table> (formaty, gramatury, terminy Standard vs Express).
   - Obowiązkowo zawrzyj checklistę <div class="iz-dtp-checklist"><h3>Checklista przygotowania pliku do druku</h3><ul><li>CMYK 300 DPI...</li><li>czcionki zamienione na krzywe...</li><li>spady 3–4 mm i margines bezpieczny...</li></ul></div>.
5. WYRÓŻNIONY BOKS REKOMENDACJI PRODUKTU (CTA) Z OCHRONĄ data-nosnippet:
   - Bezpośrednio po zamykającym tagu </table> tabeli wstaw boks rekomendacji produktu z atrybutem data-nosnippet na etykietach pomocniczych i przycisku:
     <div class="iz-mid-cta-box"><div class="iz-mid-cta-box__body"><span class="iz-mid-cta-box__badge" data-nosnippet>Rekomendacja drukarni iZebra.pl</span><h3 class="iz-mid-cta-box__title">Krótki nagłówek CTA dopasowany do produktu</h3><ul class="iz-mid-cta-box__benefits"><li>Natychmiastowa wycena online według nakładu i uszlachetnień</li><li>Bezpłatna weryfikacja pliku (spady 3–4 mm, CMYK, krzywe)</li><li>Wysyłka DPD / InPost 24/7 lub tryb Express do 12:00</li></ul></div><div class="iz-mid-cta-box__action" data-nosnippet><a class="iz-mid-cta-box__btn" href="https://izebra.pl{$product['url']}">Zróżnicowany opisowy przycisk CTA</a></div></div>
6. LINKOWANIE WEWNĘTRZNE (4 DO 6 NATURALNYCH LINKÓW <a href="..."> W TREŚCI — KRYTYCZNE!):
   - Wpleć w akapity artykułu łącznie **od 4 do 6 naturalnych linków wewnętrznych** prowadzących do stron na https://izebra.pl/:
     a) **MINIMUM 2 LINKI DO PRODUKTÓW LUB KATEGORII SKLEPU**:
        - Pierwszy link do głównego produktu (https://izebra.pl{$product['url']}) MUSI pojawić się już w 1. lub 2. akapicie (<p>) wstępu!
        - Co najmniej 1–2 kolejne linki do pasujących merytorycznie produktów/kategorii z powyższej listy WooCommerce (PRIORYTETOWO wybierz nowy produkt z ostatnich 30 dni, jeśli pasuje tematycznie, albo produkt cross-sellingowy poniżej):
{$cross_sell_str}
        - Pula przykładowych opisowych anchorów dla głównego produktu:
{$primary_anchors_str}
     b) **MINIMUM 2 LINKI DO POWIĄZANYCH TEMATYCZNIE WPISÓW BLOGOWYCH** (wplecione naturalnie w treść lub w boksie <div class="iz-topic-cluster-box" data-nosnippet><h3>Powiązane poradniki poligraficzne</h3><ul>...</ul></div>):
        - Priorytetowe wpisy klastrowe tego samego produktu:
{$cluster_str}
        - Pełna lista opublikowanych wpisów blogowych na izebra.pl (z frazami Rank Math):
{$links_str}
   - **BEZWZGLĘDNY ZAKAZ OGÓLNYCH I JEDNOWYRAZOWYCH ANCHORÓW**: nigdy nie używaj jako treści linku pojedynczych słów („tutaj”, „kliknij”, „zobacz”, „sprawdź”, „ulotki”, „plakaty”, „naklejki”, „wizytówki”) ani gołych URL-i. **KAŻDY anchor linku produktowego i blogowego MUSI mieć minimum 2–5 słów** zawierających opisowe frazy kluczowe (np. „druk naklejek samoprzylepnych z własnym logo”, „ekonomiczny druk ulotek reklamowych online”, „plakaty reklamowe dla studia fitness”).
7. SEKCJA FAQ NA KOŃCU WPISU (3–4 PYTANIA — SPÓJNE 1:1 Z JSON "faq"):
   - Dodaj sekcję <h2 id="najczestsze-pytania-faq">Najczęstsze pytania (FAQ)</h2> zawierającą dokładnie 3–4 konkretne pytania techniczne lub logistyczne oznaczone jako <h3>...</h3> z odpowiedziami w <p>...</p>.
   - Dokładnie te same 3–4 pytania i odpowiedzi (identyczne brzmienie!) wpisz w tablicy "faq" w zwracanym JSON (pod Schema.org FAQPage).
8. ZAKAZ FRAZESÓW AI, CZYSTY JĘZYK POLSKI I POPRAWNY HTML:
   - ZAKAZ zwrotów typu: "W dzisiejszym dynamicznym świecie biznesu", "W erze cyfryzacji", "Współczesny rynek wymaga", "Podsumowując", "Reasumując", "Nie ulega wątpliwości, że", "Kluczową rolę odgrywa", "Warto również pamiętać, że".
   - ZAKAZ wtrąceń cyrylicy (zawsze "wektory", nigdy "векторы"). Każdy otwarty <div> i <nav> musi mieć dokładnie jedno zamknięcie.

ANTY-KANIBALIZACJA SEO — OCHRONA KART PRODUKTÓW I ISTNIEJĄCYCH WPISÓW (KRYTYCZNE!):
1. Wpis blogowy ma intencję PORADNIKOWĄ / INFORMACYJNĄ / LOGISTYCZNĄ — NIGDY czysto transakcyjną jak karta sklepu. ZABRONIONE jako focus_keyword i główny tytuł:
   {$forbidden_str}
2. Wybierz świeżą frazę long-tail (4-6 słów, małe litery) o innych rdzeniach niż już zajęte frazy Rank Math:
   {$occ_str}

Umieść dokładną frazę główną w: "post_title", "slug", "seo_title" (50-60 znaków), "seo_desc" (145-158 znaków), w pierwszym akapicie treści, w jednym śródtytule <h2> oraz w "image_alt".

Zwróć WYŁĄCZNIE poprawny obiekt JSON z dokładnie tymi polami:
{
  "post_title": "Tytuł artykułu (max 68 znaków)",
  "slug": "przyjazny-slug-url-bez-polskich-znakow",
  "focus_keyword": "główna fraza long tail o intencji poradnikowej",
  "additional_keywords": ["fraza dodatkowa poradnikowa 1", "fraza dodatkowa 2"],
  "seo_title": "Tytuł SEO 50-60 znaków | iZebra.pl",
  "seo_desc": "Meta opis 145-158 znaków dopasowany do intencji artykułu i iZebra.pl.",
  "related_match": "krótkie słowo kluczowe produktu np. wizytówki",
  "image_alt": "Opis grafiki zawierający focus_keyword",
  "image_company": "Fikcyjna realistyczna polska firma + miasto (np. Pracownia Vektor Kraków)",
  "image_spec_line": "Krótka linia parametrów np. 90x50 mm | Spad 4 mm | Kreda 350g",
  "image_prompt": "Detailed English prompt for a photorealistic studio mockup on a designer wooden desk featuring Polish sample print materials for the company in image_company, sharp legible Polish text, natural daylight, 16:9",
  "faq": [
    {"question": "Pytanie techniczne lub logistyczne 1?", "answer": "Konkretna odpowiedź..."},
    {"question": "Pytanie techniczne lub logistyczne 2?", "answer": "Konkretna odpowiedź..."},
    {"question": "Pytanie techniczne lub logistyczne 3?", "answer": "Konkretna odpowiedź..."}
  ],
  "content": "<p>...</p><nav class=\"iz-toc-box\" aria-label=\"Spis treści\" data-nosnippet>...</nav><h2 id=\"...\">...</h2>..."
}
PROMPT;

        $res = self::call_generate_content_with_fallback(
            self::get_text_models(),
            array(
                'contents'         => array(
                    array(
                        'parts' => array(
                            array( 'text' => $prompt ),
                        ),
                    ),
                ),
                'generationConfig' => array(
                    'responseMimeType' => 'application/json',
                    'temperature'      => 0.72,
                    'maxOutputTokens'  => 8192,
                ),
            ),
            90
        );

        if ( ! $res['ok'] ) {
            $used_mdl = ! empty( $res['model'] ) ? $res['model'] : self::TEXT_MODEL;
            return array(
                'ok'    => false,
                'error' => 'Błąd Gemini API (' . $used_mdl . '): ' . ( isset( $res['error'] ) ? $res['error'] : 'Unknown' ),
            );
        }

        $raw_text = '';
        if ( ! empty( $res['data']['candidates'][0]['content']['parts'] ) ) {
            foreach ( $res['data']['candidates'][0]['content']['parts'] as $p ) {
                if ( ! empty( $p['thought'] ) ) {
                    continue;
                }
                if ( isset( $p['text'] ) ) {
                    $raw_text .= (string) $p['text'];
                }
            }
        }

        $clean_json = trim( $raw_text );
        $clean_json = preg_replace( '/^```(?:json)?\s*|\s*```$/m', '', $clean_json );
        $parsed     = json_decode( $clean_json, true );

        if ( ! is_array( $parsed ) || empty( $parsed['post_title'] ) || empty( $parsed['content'] ) || empty( $parsed['slug'] ) ) {
            return array(
                'ok'    => false,
                'error' => 'Nieprawidłowy JSON odpowiedzi z Gemini API.',
                'raw'   => substr( $clean_json, 0, 500 ),
            );
        }

        $parsed['ok']         = true;
        $parsed['model_used'] = ! empty( $res['model'] ) ? (string) $res['model'] : self::TEXT_MODEL;
        return $parsed;
    }

    /**
     * Generuje grafikę wyróżniającą: najpierw Gemini Image API, a przy błędzie limitów/rozliczeń automatyczny fallback PHP GD/Imagick.
     */
    public static function generate_featured_image( $image_prompt, $fallback_meta ) {
        $gemini_error = '';

        if ( trim( (string) $image_prompt ) !== '' ) {
            $img_res = self::call_generate_content_with_fallback(
                self::get_image_models(),
                array(
                    'contents'         => array(
                        array(
                            'parts' => array(
                                array( 'text' => (string) $image_prompt ),
                            ),
                        ),
                    ),
                    'generationConfig' => array(
                        'responseModalities' => array( 'TEXT', 'IMAGE' ),
                        'imageConfig'        => array(
                            'aspectRatio' => '16:9',
                        ),
                    ),
                ),
                60
            );

            if ( $img_res['ok'] && ! empty( $img_res['data']['candidates'][0]['content']['parts'] ) ) {
                foreach ( $img_res['data']['candidates'][0]['content']['parts'] as $part ) {
                    if ( ! empty( $part['inlineData']['data'] ) ) {
                        $bin = base64_decode( (string) $part['inlineData']['data'] );
                        if ( $bin !== false && strlen( $bin ) > 2048 ) {
                            $optimized = self::optimize_binary_to_jpeg_base64( $bin );
                            return array(
                                'ok'                 => true,
                                'source'             => 'gemini_image_api',
                                'mime'               => 'image/jpeg',
                                'base64'             => $optimized !== '' ? $optimized : (string) $part['inlineData']['data'],
                                'gemini_image_error' => '',
                            );
                        }
                    }
                }
                $gemini_error = 'Gemini Image API nie zwróciło danych obrazu.';
            } else {
                $gemini_error = isset( $img_res['error'] ) ? (string) $img_res['error'] : 'Błąd Gemini Image API';
            }
        }

        $gd_res = self::generate_gd_mockup_base64( $fallback_meta );
        if ( ! empty( $gd_res['ok'] ) ) {
            $gd_res['gemini_image_error'] = $gemini_error;
            return $gd_res;
        }

        return array(
            'ok'                 => false,
            'error'              => 'Nie udało się wygenerować grafiki przez Gemini Image API ani PHP GD/Imagick.',
            'gemini_image_error' => $gemini_error,
        );
    }

    /**
     * Skaluje i konwertuje binarny obraz z API do JPEG max 1200px szerokości.
     */
    private static function optimize_binary_to_jpeg_base64( $binary ) {
        if ( ! function_exists( 'imagecreatefromstring' ) ) {
            return '';
        }
        $src = @imagecreatefromstring( $binary );
        if ( ! $src ) {
            return '';
        }
        $w = imagesx( $src );
        $h = imagesy( $src );
        if ( $w > 1200 && $h > 0 ) {
            $new_w = 1200;
            $new_h = (int) round( $h * ( $new_w / $w ) );
            $dst   = imagecreatetruecolor( $new_w, $new_h );
            imagecopyresampled( $dst, $src, 0, 0, 0, 0, $new_w, $new_h, $w, $h );
            imagedestroy( $src );
            $src = $dst;
        }
        ob_start();
        imagejpeg( $src, null, 85 );
        $jpg_bin = ob_get_clean();
        imagedestroy( $src );
        return $jpg_bin ? base64_encode( $jpg_bin ) : '';
    }

    /**
     * Szuka czcionki TTF obsługującej polskie znaki diakrytyczne na serwerze Linux/FreeBSD (MyDevil).
     */
    public static function find_unicode_ttf_font() {
        $candidates = array(
            __DIR__ . '/fonts/DejaVuSans-Bold.ttf',
            __DIR__ . '/fonts/DejaVuSans.ttf',
            '/usr/local/share/fonts/dejavu/DejaVuSans-Bold.ttf',
            '/usr/local/share/fonts/dejavu/DejaVuSans.ttf',
            '/usr/local/share/fonts/Liberation/LiberationSans-Bold.ttf',
            '/usr/local/share/fonts/liberation-fonts-ttf/LiberationSans-Bold.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
            '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
        );
        foreach ( $candidates as $path ) {
            if ( @file_exists( $path ) && @is_readable( $path ) ) {
                return $path;
            }
        }
        foreach ( array( '/usr/share/fonts', '/usr/local/share/fonts' ) as $root ) {
            if ( @is_dir( $root ) ) {
                try {
                    $it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, RecursiveDirectoryIterator::SKIP_DOTS ) );
                    foreach ( $it as $file ) {
                        if ( preg_match( '/(DejaVuSans|LiberationSans|FreeSans|NotoSans|OpenSans).*\.ttf$/i', $file->getFilename() ) ) {
                            return $file->getPathname();
                        }
                    }
                } catch ( \Throwable $e ) { }
            }
        }
        return '';
    }

    private static function to_ascii_fallback( $text ) {
        if ( function_exists( 'remove_accents' ) ) {
            return remove_accents( (string) $text );
        }
        return strtr(
            (string) $text,
            array(
                'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
                'Ą' => 'A', 'Ć' => 'C', 'Ę' => 'E', 'Ł' => 'L', 'Ń' => 'N', 'Ó' => 'O', 'Ś' => 'S', 'Ź' => 'Z', 'Ż' => 'Z',
                '×' => 'x', '—' => '-', '–' => '-',
            )
        );
    }

    /**
     * Wbudowany generator estetycznych mockupów poligraficznych 1200x675 w PHP GD (fallback 0 zł).
     */
    public static function generate_gd_mockup_base64( $meta ) {
        if ( ! function_exists( 'imagecreatetruecolor' ) ) {
            return self::generate_imagick_mockup_base64( $meta );
        }

        $w   = 1200;
        $h   = 675;
        $img = imagecreatetruecolor( $w, $h );
        if ( ! $img ) {
            return array( 'ok' => false, 'error' => 'imagecreatetruecolor failed' );
        }
        imagealphablending( $img, true );

        // 1. Gradient tła stołu projektowego (ciemny grafit -> głęboki antracyt)
        for ( $y = 0; $y < $h; $y++ ) {
            $ratio = $y / $h;
            $r     = (int) round( 26 + 14 * $ratio );
            $g     = (int) round( 30 + 14 * $ratio );
            $b     = (int) round( 38 + 16 * $ratio );
            $col   = imagecolorallocate( $img, $r, $g, $b );
            imageline( $img, 0, $y, $w, $y, $col );
        }

        $grid_col   = imagecolorallocatealpha( $img, 255, 255, 255, 118 );
        $red_col    = imagecolorallocate( $img, 255, 0, 58 );
        $dark_col   = imagecolorallocate( $img, 20, 23, 30 );
        $white_col  = imagecolorallocate( $img, 252, 252, 253 );
        $light_gray = imagecolorallocate( $img, 238, 240, 244 );
        $muted_col  = imagecolorallocate( $img, 108, 115, 128 );
        $silver_col = imagecolorallocate( $img, 195, 202, 214 );
        $shadow1    = imagecolorallocatealpha( $img, 0, 0, 0, 75 );
        $shadow2    = imagecolorallocatealpha( $img, 0, 0, 0, 98 );

        // Delikatna siatka kreślarska DTP w tle
        for ( $gx = 40; $gx < $w; $gx += 40 ) {
            imageline( $img, $gx, 0, $gx, $h, $grid_col );
        }
        for ( $gy = 40; $gy < $h; $gy += 40 ) {
            imageline( $img, 0, $gy, $w, $gy, $grid_col );
        }

        // Górny pasek iZebra Red + etykieta drukarni
        imagefilledrectangle( $img, 0, 0, $w, 8, $red_col );
        imagefilledrectangle( $img, 60, 52, 320, 92, $red_col );

        // Drugi arkusz w tle (efekt stosu wydruków po prawej)
        imagefilledrectangle( $img, 636, 136, 1136, 566, $shadow2 );
        imagefilledrectangle( $img, 646, 118, 1130, 548, $light_gray );
        imagefilledrectangle( $img, 646, 118, 662, 548, $red_col );

        // Główna karta wydruku z cieniem po prawej (mockup produktu)
        imagefilledrectangle( $img, 588, 174, 1098, 594, $shadow1 );
        imagefilledrectangle( $img, 578, 158, 1088, 578, $white_col );
        imagerectangle( $img, 578, 158, 1088, 578, $silver_col );

        // Znaczniki cięcia (crop marks) i linia bezpieczna wewnątrz karty
        $crop_col = imagecolorallocate( $img, 45, 50, 60 );
        $cm_len   = 22;
        $cx1      = 578;
        $cy1      = 158;
        $cx2      = 1088;
        $cy2      = 578;
        imageline( $img, $cx1 - $cm_len - 6, $cy1, $cx1 - 6, $cy1, $crop_col );
        imageline( $img, $cx1, $cy1 - $cm_len - 6, $cx1, $cy1 - 6, $crop_col );
        imageline( $img, $cx2 + 6, $cy1, $cx2 + $cm_len + 6, $cy1, $crop_col );
        imageline( $img, $cx2, $cy1 - $cm_len - 6, $cx2, $cy1 - 6, $crop_col );
        imageline( $img, $cx1 - $cm_len - 6, $cy2, $cx1 - 6, $cy2, $crop_col );
        imageline( $img, $cx1, $cy2 + 6, $cx1, $cy2 + $cm_len + 6, $crop_col );
        imageline( $img, $cx2 + 6, $cy2, $cx2 + $cm_len + 6, $cy2, $crop_col );
        imageline( $img, $cx2, $cy2 + 6, $cx2, $cy2 + $cm_len + 6, $crop_col );

        // Strefa bezpieczna (przerywana ramka na karcie)
        $safe_col = imagecolorallocatealpha( $img, 255, 0, 58, 90 );
        imagerectangle( $img, $cx1 + 18, $cy1 + 18, $cx2 - 18, $cy2 - 18, $safe_col );

        // Akcent na karcie i stylizowany blok QR vCard
        imagefilledrectangle( $img, $cx1, $cy1, $cx2, $cy1 + 14, $red_col );
        $qr_x = $cx2 - 135;
        $qr_y = $cy2 - 135;
        imagefilledrectangle( $img, $qr_x - 8, $qr_y - 8, $qr_x + 104, $qr_y + 104, $light_gray );
        srand( crc32( (string) ( $meta['title'] . $meta['company'] ) ) );
        for ( $r = 0; $r < 12; $r++ ) {
            for ( $c = 0; $c < 12; $c++ ) {
                $is_corner = ( $r < 3 && $c < 3 ) || ( $r < 3 && $c > 8 ) || ( $r > 8 && $c < 3 );
                if ( $is_corner || ( rand( 0, 10 ) > 4 ) ) {
                    imagefilledrectangle( $img, $qr_x + $c * 8, $qr_y + $r * 8, $qr_x + $c * 8 + 6, $qr_y + $r * 8 + 6, $dark_col );
                }
            }
        }

        // Teksty po lewej + wewnątrz karty
        $font      = self::find_unicode_ttf_font();
        $product   = ! empty( $meta['product'] ) ? (string) $meta['product'] : 'Druk online';
        $city      = ! empty( $meta['city'] ) ? (string) $meta['city'] : 'Warszawa';
        $company   = ! empty( $meta['company'] ) ? (string) $meta['company'] : 'Studio Projektowe Nova';
        $spec_line = ! empty( $meta['spec_line'] ) ? (string) $meta['spec_line'] : '90x50 mm | Spady 4 mm | CMYK 300 DPI';
        $title     = ! empty( $meta['title'] ) ? (string) $meta['title'] : $product;

        $wrap_title = wordwrap( $title, 26, "\n", true );
        $title_lines = array_slice( explode( "\n", $wrap_title ), 0, 4 );

        if ( $font !== '' && function_exists( 'imagettftext' ) ) {
            imagettftext( $img, 14, 0, 76, 78, $white_col, $font, 'DRUKARNIA IZEBRA.PL' );

            $ty = 185;
            foreach ( $title_lines as $tl ) {
                imagettftext( $img, 26, 0, 60, $ty, $white_col, $font, $tl );
                $ty += 42;
            }

            imagettftext( $img, 15, 0, 60, 420, $silver_col, $font, 'Produkt: ' . $product . ( $city ? '  |  Miasto: ' . $city : '' ) );
            imagettftext( $img, 14, 0, 60, 462, $red_col, $font, $spec_line );
            imagettftext( $img, 13, 0, 60, 590, $silver_col, $font, 'Wysyłka z Warszawy (InPost / DPD) • Express do 12:00' );

            // Tekst na realistycznym mockupe karty
            imagettftext( $img, 21, 0, $cx1 + 36, $cy1 + 78, $dark_col, $font, mb_substr( $company, 0, 26, 'UTF-8' ) );
            imagettftext( $img, 13, 0, $cx1 + 36, $cy1 + 114, $red_col, $font, mb_strtoupper( $product, 'UTF-8' ) );
            imagettftext( $img, 12, 0, $cx1 + 36, $cy1 + 195, $muted_col, $font, 'tel. +48 501 234 567' );
            imagettftext( $img, 12, 0, $cx1 + 36, $cy1 + 225, $muted_col, $font, 'kontakt@twoja-firma.pl' );
            imagettftext( $img, 12, 0, $cx1 + 36, $cy1 + 255, $muted_col, $font, $city . ', Polska' );
            imagettftext( $img, 11, 0, $cx1 + 36, $cy2 - 34, $crop_col, $font, $spec_line );
        } else {
            imagestring( $img, 5, 76, 64, 'DRUKARNIA IZEBRA.PL', $white_col );
            $ty = 165;
            foreach ( $title_lines as $tl ) {
                imagestring( $img, 5, 60, $ty, self::to_ascii_fallback( $tl ), $white_col );
                $ty += 32;
            }
            imagestring( $img, 4, 60, 415, self::to_ascii_fallback( $product . ' | ' . $city ), $silver_col );
            imagestring( $img, 4, 60, 455, self::to_ascii_fallback( $spec_line ), $red_col );
            imagestring( $img, 5, $cx1 + 36, $cy1 + 65, self::to_ascii_fallback( $company ), $dark_col );
            imagestring( $img, 4, $cx1 + 36, $cy1 + 110, self::to_ascii_fallback( $product ), $red_col );
            imagestring( $img, 4, $cx1 + 36, $cy1 + 195, 'tel. +48 501 234 567', $muted_col );
            imagestring( $img, 3, $cx1 + 36, $cy2 - 40, self::to_ascii_fallback( $spec_line ), $crop_col );
        }

        ob_start();
        imagejpeg( $img, null, 88 );
        $jpg = ob_get_clean();
        imagedestroy( $img );

        if ( ! $jpg ) {
            return array( 'ok' => false, 'error' => 'imagejpeg returned empty' );
        }

        return array(
            'ok'     => true,
            'source' => 'php_gd_mockup',
            'engine' => $font !== '' ? 'GD+TTF' : 'GD+Builtin',
            'mime'   => 'image/jpeg',
            'base64' => base64_encode( $jpg ),
        );
    }

    /**
     * Alternatywny generator fallback przez Imagick (gdy GD niedostępne).
     */
    private static function generate_imagick_mockup_base64( $meta ) {
        if ( ! class_exists( 'Imagick' ) ) {
            return array( 'ok' => false, 'error' => 'Brak bibliotek GD i Imagick w PHP.' );
        }
        try {
            $im = new \Imagick();
            $im->newImage( 1200, 675, new \ImagickPixel( '#1e222b' ) );
            $im->setImageFormat( 'jpeg' );
            $im->setImageCompressionQuality( 86 );
            $draw = new \ImagickDraw();
            $draw->setFillColor( '#ff003a' );
            $draw->rectangle( 0, 0, 1200, 12 );
            $draw->setFillColor( '#fcfcfd' );
            $draw->rectangle( 580, 150, 1100, 560 );
            $im->drawImage( $draw );

            $txt = new \ImagickDraw();
            $txt->setFillColor( '#ffffff' );
            $txt->setFontSize( 32 );
            $im->annotateImage( $txt, 60, 200, 0, (string) ( ! empty( $meta['title'] ) ? $meta['title'] : 'iZebra.pl' ) );
            $blob = $im->getImageBlob();
            $im->destroy();

            return array(
                'ok'     => true,
                'source' => 'php_imagick_mockup',
                'engine' => 'Imagick',
                'mime'   => 'image/jpeg',
                'base64' => base64_encode( $blob ),
            );
        } catch ( \Throwable $e ) {
            return array( 'ok' => false, 'error' => $e->getMessage() );
        }
    }
}
