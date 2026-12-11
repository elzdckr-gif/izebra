<?php
/**
 * Natywna obsługa zakładek produktów WooCommerce dla motywu suave (iZebra.pl).
 *
 * Zastępuje wtyczkę WooCommerce Tab Manager 1.2.0 w 100% 1:1 bez narzutu i przestarzałego kodu z PHP 5.
 * Czyta zapisane ustawienia z wp_options (`wc_tab_manager_default_layout`), wpisów `wc_product_tab`
 * (z fallbackiem 1:1 dla ID 70795, 71663, 71764) oraz nadpisań produktów (`_override_tab_layout`, `_product_tabs`),
 * a także opcjonalnie rejestruje czysty CPT `wc_product_tab` pod WooCommerce (zgodny z ACF).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'iz_register_product_tab_cpt' ) ) {
    add_action( 'init', 'iz_register_product_tab_cpt', 15 );
    /**
     * Rejestruje lekki typ wpisów wc_product_tab do wygodnej edycji zakładek z panelu WP / ACF.
     */
    function iz_register_product_tab_cpt() {
        if ( post_type_exists( 'wc_product_tab' ) ) {
            return;
        }

        register_post_type(
            'wc_product_tab',
            array(
                'labels'              => array(
                    'name'          => 'Zakładki produktów',
                    'singular_name' => 'Zakładka produktu',
                    'menu_name'     => 'Zakładki produktów',
                    'edit_item'     => 'Edytuj zakładkę',
                    'add_new_item'  => 'Dodaj nową zakładkę',
                ),
                'public'              => false,
                'show_ui'             => true,
                'show_in_menu'        => current_user_can( 'manage_woocommerce' ) ? 'woocommerce' : false,
                'publicly_queryable'  => false,
                'exclude_from_search' => true,
                'show_in_nav_menus'   => false,
                'hierarchical'        => false,
                'rewrite'             => false,
                'query_var'           => false,
                'supports'            => array( 'title', 'editor', 'page-attributes' ),
                'show_in_rest'        => true,
            )
        );
    }
}

if ( ! function_exists( 'iz_get_default_tab_layout_fallback' ) ) {
    /**
     * Domyślny układ zakładek z bazy (`wc_tab_manager_default_layout`).
     */
    function iz_get_default_tab_layout_fallback() {
        return array(
            'core_tab_description' => array(
                'position' => 0,
                'type'     => 'core',
                'id'       => 'description',
                'title'    => 'Opis',
                'heading'  => 'Opis produktu',
            ),
            'core_tab_reviews'     => array(
                'position' => 1,
                'type'     => 'core',
                'id'       => 'reviews',
                'title'    => 'Opinie (%d)',
            ),
        );
    }
}

if ( ! function_exists( 'iz_get_migrated_tab_fallbacks' ) ) {
    /**
     * Zapasowe definicje 1:1 trzech zmigrowanych zakładek `wc_product_tab` na wypadek braku wpisu w DB.
     */
    function iz_get_migrated_tab_fallbacks() {
        return array(
            70795 => array(
                'title'   => 'Przygotowanie plików',
                'content' => "<p><strong>Materiał do druku musi być przygotowany zgodnie z ogólnymi zasadami przygotowywania prac do druku:</strong></p>\n<ul>\n  <li>rozdzielczość plików: <strong>najlepiej 900 dpi (minimum 300 dpi)</strong>,</li>\n  <li>załączone fonty lub <strong>czcionki zamienione w krzywe</strong>,</li>\n  <li><strong>spady min. 4 mm</strong> (elementy tła muszą wychodzić poza format netto),</li>\n  <li>odsunięcie istotnych elementów od krawędzi strony (<strong>4 mm</strong>),</li>\n  <li>minimalna grubość linii <strong>0,2 pkt.</strong>,</li>\n  <li>odpowiednia wielkość drobnych wielobarwnych elementów graficznych lub drukowanych w kontrze,</li>\n  <li><strong>wzmocnione aple czarne</strong>,</li>\n  <li>kolorystyka <strong>CMYK</strong>.</li>\n</ul>\n<p><strong>Dopuszczalne rozszerzenia:</strong><br>\n<strong>PDF, TIFF, JPG (najlepiej 900 dpi, min. 300 dpi), CDR</strong></p>\n<details style=\"background-color: #f8f9fa; border-left: 4px solid #e65100; padding: 12px 18px; margin: 20px 0; cursor: pointer;\">\n  <summary style=\"font-weight: bold; outline: none;\">📂 Pobierz gotowe makiety PDF w skali 1:1 (kliknij, aby rozwinąć listę)</summary>\n  <ul style=\"margin-top: 12px; margin-bottom: 0; cursor: default;\">\n    <li><a href=\"/wp-content/uploads/2026/12/makieta-wizytowka-90x50mm.pdf\" target=\"_blank\" rel=\"noopener\"><strong>Wizytówka 90×50 mm</strong> – pobierz makietę PDF</a></li>\n    <li><a href=\"/wp-content/uploads/2026/12/makieta-ulotka-a5-148x210mm.pdf\" target=\"_blank\" rel=\"noopener\"><strong>Ulotka A5 (148×210 mm)</strong> – pobierz makietę PDF</a></li>\n    <li><a href=\"/wp-content/uploads/2026/12/makieta-ulotka-dl-99x210mm.pdf\" target=\"_blank\" rel=\"noopener\"><strong>Ulotka DL (99×210 mm)</strong> – pobierz makietę PDF</a></li>\n    <li><a href=\"/wp-content/uploads/2026/12/makieta-plakat-a3-297x420mm.pdf\" target=\"_blank\" rel=\"noopener\"><strong>Plakat A3 (297×420 mm)</strong> – pobierz makietę PDF</a></li>\n    <li><a href=\"/wp-content/uploads/2026/12/makieta-teczka-ofertowa-a4.pdf\" target=\"_blank\" rel=\"noopener\"><strong>Teczka ofertowa A4 (grzbiet 5 mm)</strong> – pobierz makietę PDF</a></li>\n  </ul>\n</details>\n<p>Jeżeli nasz dział graficzny będzie zmuszony dokonać zmian w pliku, które mogą wpłynąć na zmianę jego wyglądu względem przesłanego przez Państwa pliku, prześle drogą mailową podgląd pliku po zmianach celem <strong>koniecznej w takim wypadku akceptacji do druku</strong>.</p>\n<p>Prace wielostronicowe powinny być zapisane <strong>w jednym pliku</strong> (zawierającym wszystkie strony, także puste).</p>\n<p><strong>Uwaga!</strong> Prace przeznaczone do oprawy zeszytowej powinny być przygotowane <strong>składkami</strong> (czyli pierwsza strona z ostatnią, druga z przedostatnią itd.). Jeśli nie dysponujesz projektem, w którym strony są złożone składkami, prześlij nam plik z pojedynczymi stronami. Należy pamiętać także, że liczba stron w pracach do oprawy zeszytowej musi być <strong>podzielna przez 4</strong>.</p>",
            ),
            71663 => array(
                'title'   => 'Dostawa',
                'content' => "<p style=\"text-align: left;\"><strong>DOSTĘPNE OPCJE DOSTAWY:</strong>\n- przesyłka kurierska <strong>16zł</strong>\n- paczkomat INPOST <strong>16zł</strong></p>",
            ),
            71764 => array(
                'title'   => 'Dostawa',
                'content' => "<p style=\"text-align: left;\"><strong>DOSTĘPNE OPCJE DOSTAWY:</strong>\n- przesyłka kurierska <strong>16zł</strong>\n- paczkomat InPost <strong>16zł</strong></p>",
            ),
        );
    }
}

if ( ! function_exists( 'iz_get_product_tab_layout_config' ) ) {
    /**
     * Zwraca tablicę układu zakładek dla wskazanego produktu zgodnie z regułami _override_tab_layout / default layout.
     */
    function iz_get_product_tab_layout_config( $product_id ) {
        static $cache = array();
        $product_id   = (int) $product_id;

        if ( $product_id <= 0 ) {
            return false;
        }

        if ( isset( $cache[ $product_id ] ) ) {
            return $cache[ $product_id ];
        }

        $override = (string) get_post_meta( $product_id, '_override_tab_layout', true );
        if ( 'yes' === $override ) {
            $layout = get_post_meta( $product_id, '_product_tabs', true );
        } else {
            $layout = get_option( 'wc_tab_manager_default_layout', false );
            if ( ! is_array( $layout ) || empty( $layout ) ) {
                $layout = iz_get_default_tab_layout_fallback();
            }
        }

        $cache[ $product_id ] = is_array( $layout ) ? $layout : false;
        return $cache[ $product_id ];
    }
}

if ( ! function_exists( 'iz_render_migrated_tab_content' ) ) {
    /**
     * Renderuje treść zakładki globalnej/produktowej (z wpisu wc_product_tab lub zapasowej definicji 1:1).
     */
    function iz_render_migrated_tab_content( $key, $tab ) {
        global $product;

        $tab_id   = isset( $tab['id'] ) ? (int) $tab['id'] : 0;
        $tab_name = isset( $tab['name'] ) ? (string) $tab['name'] : sanitize_title( (string) $key );

        // Obsługa opcjonalnego szablonu w motywie single-product/tabs/content-{slug}.php
        if ( $tab_name !== '' ) {
            $template_name = "single-product/tabs/content-{$tab_name}.php";
            $located       = locate_template(
                array(
                    trailingslashit( function_exists( 'WC' ) ? WC()->template_path() : 'woocommerce/' ) . $template_name,
                    $template_name,
                )
            );
            if ( $located && file_exists( $located ) ) {
                include $located;
                return;
            }
        }

        $raw_content = '';
        if ( $tab_id > 0 ) {
            $tab_post = get_post( $tab_id );
            if ( $tab_post && 'publish' === $tab_post->post_status && (string) $tab_post->post_content !== '' ) {
                $raw_content = (string) $tab_post->post_content;
            } else {
                $fallbacks = iz_get_migrated_tab_fallbacks();
                if ( isset( $fallbacks[ $tab_id ]['content'] ) ) {
                    $raw_content = (string) $fallbacks[ $tab_id ]['content'];
                }
            }
        }

        // Opcjonalna nadpisywalność przez ACF (jeśli skonfigurowane pole `iz_tab_content` na wpisie wc_product_tab)
        if ( $tab_id > 0 && function_exists( 'get_field' ) ) {
            $acf_override = get_field( 'iz_tab_content', $tab_id );
            if ( is_string( $acf_override ) && trim( $acf_override ) !== '' ) {
                $raw_content = $acf_override;
            }
        }

        if ( $raw_content === '' ) {
            return;
        }

        $content = apply_filters( 'the_content', $raw_content );
        $content = str_replace( ']]>', ']]&gt;', $content );
        echo apply_filters( 'woocommerce_tab_manager_tab_panel_content', do_shortcode( $content ), $tab, $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
}

if ( ! function_exists( 'iz_migrated_core_tab_heading' ) ) {
    /**
     * Zwraca skonfigurowany nagłówek dla zakładek core (`Opis produktu` / `Dodatkowe informacje`).
     */
    function iz_migrated_core_tab_heading( $heading ) {
        global $product;
        if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
            return $heading;
        }
        $layout = iz_get_product_tab_layout_config( $product->get_id() );
        if ( ! is_array( $layout ) ) {
            return $heading;
        }
        $current_filter = current_filter();
        if ( 'woocommerce_product_additional_information_heading' === $current_filter && isset( $layout['core_tab_additional_information']['heading'] ) ) {
            return (string) $layout['core_tab_additional_information']['heading'];
        }
        if ( 'woocommerce_product_description_heading' === $current_filter && isset( $layout['core_tab_description']['heading'] ) ) {
            return (string) $layout['core_tab_description']['heading'];
        }
        return $heading;
    }
}

add_filter( 'woocommerce_product_tabs', 'iz_setup_migrated_product_tabs', 98 );
/**
 * Układa i renderuje zakładki produktów 1:1 bez aktywnej wtyczki WooCommerce Tab Manager.
 */
function iz_setup_migrated_product_tabs( $tabs ) {
    // Gdy stara wtyczka jeszcze działa (okno tuż przed dezaktywacją), nie dublujemy jej działania.
    if ( class_exists( 'WC_Tab_Manager' ) || function_exists( 'wc_tab_manager' ) ) {
        return $tabs;
    }

    global $product;

    if ( ! is_array( $tabs ) ) {
        $tabs = array();
    }
    if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
        return $tabs;
    }

    $product_id   = (int) $product->get_id();
    $product_tabs = iz_get_product_tab_layout_config( $product_id );

    if ( ! is_array( $product_tabs ) ) {
        return $tabs;
    }

    // Zbierz zakładki zewnętrznych wtyczek (wszystkie poza core)
    $third_party_tabs = array();
    foreach ( $tabs as $t_key => $t_val ) {
        if ( in_array( $t_key, array( 'description', 'additional_information', 'reviews' ), true ) ) {
            continue;
        }
        $allowed = apply_filters( 'woocommerce_tab_manager_integration_tab_allowed', true, $t_val );
        if ( ! $allowed ) {
            $t_val['ignore'] = true;
        } else {
            $t_val['id'] = $t_key;
        }
        $third_party_tabs[ 'third_party_tab_' . $t_key ] = $t_val;
    }

    $new_tabs  = array();
    $fallbacks = iz_get_migrated_tab_fallbacks();

    foreach ( $product_tabs as $key => $tab ) {
        if ( ! is_array( $tab ) || ! isset( $tab['type'], $tab['id'] ) ) {
            continue;
        }

        $position = isset( $tab['position'] ) ? (int) $tab['position'] : 0;
        $priority = ( $position + 1 ) * 10;
        $tab_id   = $tab['id'];
        $tab_type = (string) $tab['type'];

        if ( 'core' === $tab_type ) {
            if ( ! isset( $tabs[ $tab_id ] ) ) {
                continue;
            }
            $title = isset( $tab['title'] ) ? (string) $tab['title'] : (string) $tabs[ $tab_id ]['title'];
            if ( 'reviews' === $tab_id && false !== strpos( $title, '%d' ) ) {
                $title = str_replace( '%d', (string) get_comments_number( $product_id ), $title );
            }
            $new_tabs[ $tab_id ] = array(
                'title'    => $title,
                'priority' => $priority,
                'callback' => $tabs[ $tab_id ]['callback'],
            );
            if ( 'additional_information' === $tab_id ) {
                add_filter( 'woocommerce_product_additional_information_heading', 'iz_migrated_core_tab_heading' );
            } elseif ( 'description' === $tab_id ) {
                add_filter( 'woocommerce_product_description_heading', 'iz_migrated_core_tab_heading' );
            }
        } elseif ( 'third_party' === $tab_type ) {
            if ( ! isset( $third_party_tabs[ $key ] ) || ! empty( $third_party_tabs[ $key ]['ignore'] ) ) {
                continue;
            }
            $new_tabs[ $tab_id ]             = $third_party_tabs[ $key ];
            $new_tabs[ $tab_id ]['priority'] = $priority;
        } else {
            $tab_post_id = (int) $tab_id;
            $tab_post    = $tab_post_id > 0 ? get_post( $tab_post_id ) : null;
            $tab_title   = '';

            if ( $tab_post && 'publish' === $tab_post->post_status && trim( (string) $tab_post->post_title ) !== '' ) {
                $tab_title = (string) $tab_post->post_title;
            } elseif ( isset( $fallbacks[ $tab_post_id ]['title'] ) ) {
                $tab_title = (string) $fallbacks[ $tab_post_id ]['title'];
            }

            if ( $tab_title === '' ) {
                continue;
            }

            $tab_slug_key = ! empty( $tab['name'] ) ? (string) $tab['name'] : sanitize_title( $tab_title );
            $new_tabs[ $tab_slug_key ] = array(
                'title'    => $tab_title,
                'priority' => $priority,
                'callback' => 'iz_render_migrated_tab_content',
                'id'       => $tab_post_id,
                'name'     => $tab_slug_key,
            );
        }
    }

    // Dodaj zakładki wtyczek trzecich niezarządzane przez układ
    foreach ( $third_party_tabs as $tp_key => $tp_tab ) {
        if ( ! empty( $tp_tab['ignore'] ) ) {
            $new_tabs[ $tp_key ] = $tp_tab;
        }
    }

    return apply_filters( 'wc_tab_manager_product_tabs', $new_tabs );
}
