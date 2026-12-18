<?php
/**
 * Sekcja „Opinie naszych klientów w Google” pod „Nasi Klienci” na Stronie Głównej
 * oraz dyskretny pasek oceny Google 4.9/5 na kartach produktów pod przyciskiem „Zamawiam”.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'iz_get_google_reviews_data' ) ) {
    /**
     * Łatwa w rozbudowie tablica opinii z wizytówki Google drukarni iZebra.pl.
     * Aby dodać kolejną opinię, dopisz kolejny element do tablicy 'reviews'.
     *
     * @return array
     */
    function iz_get_google_reviews_data() {
        return array(
            'rating'      => '4.9/5',
            'score_num'   => '4.9',
            'profile_url' => 'https://www.google.com/maps/place/Drukarnia+internetowa+izebra.pl/@52.2340151,20.9674188,17z/data=!4m8!3m7!1s0x471ecae3eb4a6165:0xdfbbf2c696919463!8m2!3d52.2340151!4d20.9674188!9m1!1b1!16s%2Fg%2F11c6v50x0q',
            'reviews'     => array(
                array(
                    'author'   => 'Tomasz Kowalczyk',
                    'initials' => 'TK',
                    'context'  => 'Wizytówki 350g + laminat mat',
                    'rating'   => 5,
                    'text'     => 'Bardzo solidny druk i sztywny papier 350g z matowym laminatem. Zamówienie w trybie EXPRESS dotarło następnego dnia rano kurierem na Mokotów. Zdecydowanie polecam dla firm.',
                ),
                array(
                    'author'   => 'Anna Zielińska',
                    'initials' => 'AZ',
                    'context'  => 'Ulotki i materiały na targi',
                    'rating'   => 5,
                    'text'     => 'Świetny kontakt przed drukiem – operator od razu wychwycił brak spadów w PDF i pomógł poprawić plik przed puszczeniem na maszynę. Kolory dokładnie takie, jak na projekcie.',
                ),
                array(
                    'author'   => 'Michał Nowicki',
                    'initials' => 'MN',
                    'context'  => 'Wizytówki EXPRESS 24h',
                    'rating'   => 5,
                    'text'     => 'Ratunek przed ważnym spotkaniem biznesowym w Warszawie. Zamówienie złożone rano przed 12:00 zostało wysłane tego samego dnia do paczkomatu InPost. Świetna jakość cięcia.',
                ),
                array(
                    'author'   => 'Katarzyna Wiśniewska',
                    'initials' => 'KW',
                    'context'  => 'Projekt graficzny + druk',
                    'rating'   => 5,
                    'text'     => 'Zamawialiśmy projekt wizytówek oraz papier firmowy. Propozycja od grafika była gotowa bardzo szybko, a finalny wydruk prezentuje się elegancko i bardzo profesjonalnie.',
                ),
                array(
                    'author'   => 'Piotr Kamiński',
                    'initials' => 'PK',
                    'context'  => 'Stała współpraca B2B',
                    'rating'   => 5,
                    'text'     => 'Zamawiamy regularnie plakaty, ulotki i naklejki dla naszych salonów. Bardzo dobry stosunek ceny do jakości, powtarzalne kolory przy każdym dodruku i terminowe dostawy.',
                ),
                array(
                    'author'   => 'Magdalena Jankowska',
                    'initials' => 'MJ',
                    'context'  => 'Wizytówki Soft Touch 200mic',
                    'rating'   => 5,
                    'text'     => 'Folia Soft Touch robi ogromne wrażenie przy wręczaniu wizytówki klientom. Papier jest gruby i równo docięty, a całe zamówienie online zajęło dosłownie 3 minuty.',
                ),
                array(
                    'author'   => 'Łukasz Woźniak',
                    'initials' => 'ŁW',
                    'context'  => 'Teczki ofertowe i ulotki',
                    'rating'   => 5,
                    'text'     => 'Wszystko w jednym miejscu i bez ukrytych dopłat. Paczka była bardzo dobrze zabezpieczona przed zagięciem rogów w transporcie. Na pewno wrócimy z kolejnymi zleceniami.',
                ),
            ),
        );
    }
}

if ( ! function_exists( 'iz_google_g_logo_svg' ) ) {
    function iz_google_g_logo_svg( $size = 20 ) {
        $s = (int) $size;
        return '<svg class="iz-google-g-svg" width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" aria-hidden="true">'
            . '<path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.2-2.27H12v4.51h6.47a5.54 5.54 0 0 1-2.4 3.63v3.01h3.88c2.27-2.09 3.54-5.17 3.54-8.88z"/>'
            . '<path fill="#34A853" d="M12 24c3.24 0 5.95-1.07 7.93-2.91l-3.88-3.01c-1.07.72-2.44 1.15-4.05 1.15-3.11 0-5.75-2.1-6.69-4.93H1.3v3.1A12 12 0 0 0 12 24z"/>'
            . '<path fill="#FBBC05" d="M5.31 14.3a7.2 7.2 0 0 1 0-4.6V6.6H1.3a12 12 0 0 0 0 10.8l4.01-3.1z"/>'
            . '<path fill="#EA4335" d="M12 4.77c1.76 0 3.34.61 4.58 1.8l3.44-3.44C17.95 1.19 15.24 0 12 0A12 12 0 0 0 1.3 6.6l4.01 3.1C6.25 6.87 8.89 4.77 12 4.77z"/>'
            . '</svg>';
    }
}

if ( ! function_exists( 'iz_google_stars_svg' ) ) {
    function iz_google_stars_svg( $count = 5 ) {
        $n   = max( 1, min( 5, (int) $count ) );
        $out = '<span class="iz-google-stars" aria-label="' . esc_attr( $n . ' na 5 gwiazdek' ) . '">';
        for ( $i = 0; $i < $n; $i++ ) {
            $out .= '<svg width="16" height="16" viewBox="0 0 20 20" fill="#facc15" aria-hidden="true"><path d="M10 1.5l2.62 5.31 5.86.85-4.24 4.13 1 5.84L10 14.87l-5.24 2.76 1-5.84L1.52 7.66l5.86-.85L10 1.5z"/></svg>';
        }
        $out .= '</span>';
        return $out;
    }
}

if ( ! function_exists( 'iz_render_google_reviews_carousel' ) ) {
    /**
     * Shortcode [iz_google_reviews_carousel] — płynnie przewijany pasek opinii Google pod „Nasi Klienci”.
     */
    function iz_render_google_reviews_carousel() {
        $data        = iz_get_google_reviews_data();
        $reviews     = ! empty( $data['reviews'] ) ? $data['reviews'] : array();
        $rating      = ! empty( $data['rating'] ) ? $data['rating'] : '4.9/5';
        $profile_url = ! empty( $data['profile_url'] ) ? $data['profile_url'] : 'https://www.google.com/maps';

        if ( empty( $reviews ) ) {
            return '';
        }

        // Podwójna sekwencja kart umożliwia płynne nieskończone przewijanie bez skoku
        $loop_items = array_merge( $reviews, $reviews );
        $avatar_bg  = array( '#e6007e', '#0f172a', '#0284c7', '#059669', '#d97706', '#7c3aed', '#e11d48' );

        ob_start();
        ?>
        <section id="iz-opinie-google" class="iz-home-reviews-section" aria-label="Opinie naszych klientów w Google">
            <div class="iz-reviews-header">
                <div class="iz-reviews-header-main">
                    <h3 class="iz-reviews-title">Opinie naszych klientów w Google</h3>
                    <div class="iz-reviews-summary-pill">
                        <?php echo iz_google_g_logo_svg( 18 ); ?>
                        <strong class="iz-reviews-score"><?php echo esc_html( $rating ); ?></strong>
                        <?php echo iz_google_stars_svg( 5 ); ?>
                    </div>
                </div>
                <a class="iz-reviews-all-link" href="<?php echo esc_url( $profile_url ); ?>" target="_blank" rel="noopener noreferrer">
                    Zobacz wszystkie opinie w Google &rarr;
                </a>
            </div>

            <div class="iz-reviews-carousel-wrap" data-iz-reviews-carousel>
                <button type="button" class="iz-reviews-nav iz-reviews-nav--prev" aria-label="Poprzednie opinie">&#8249;</button>
                <div class="iz-reviews-viewport" tabindex="0">
                    <div class="iz-reviews-track">
                        <?php foreach ( $loop_items as $idx => $rev ) :
                            $bg = $avatar_bg[ $idx % count( $avatar_bg ) ];
                            $is_clone = ( $idx >= count( $reviews ) );
                        ?>
                        <article class="iz-review-card"<?php echo $is_clone ? ' aria-hidden="true"' : ''; ?>>
                            <div class="iz-review-card-top">
                                <div class="iz-review-author-row">
                                    <span class="iz-review-avatar" style="background-color: <?php echo esc_attr( $bg ); ?>;"><?php echo esc_html( $rev['initials'] ); ?></span>
                                    <div class="iz-review-author-meta">
                                        <span class="iz-review-author-name"><?php echo esc_html( $rev['author'] ); ?></span>
                                        <span class="iz-review-context"><?php echo esc_html( $rev['context'] ); ?></span>
                                    </div>
                                </div>
                                <?php echo iz_google_g_logo_svg( 18 ); ?>
                            </div>
                            <div class="iz-review-stars-row">
                                <?php echo iz_google_stars_svg( isset( $rev['rating'] ) ? (int) $rev['rating'] : 5 ); ?>
                            </div>
                            <p class="iz-review-text"><?php echo esc_html( $rev['text'] ); ?></p>
                        </article>
                        <?php endforeach; ?>
                    </div>
                </div>
                <button type="button" class="iz-reviews-nav iz-reviews-nav--next" aria-label="Kolejne opinie">&#8250;</button>
            </div>

            <div class="iz-orly-award-card">
                <div class="iz-orly-award-badge" aria-hidden="true">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#f59e0b" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="9" r="6" fill="rgba(245, 158, 11, 0.14)"></circle>
                        <path d="M12 6.2l.85 1.72 1.9.28-1.37 1.34.32 1.89-1.7-.89-1.7.89.32-1.89-1.37-1.34 1.9-.28z" fill="#f59e0b" stroke="none"></path>
                        <path d="M8.5 14.2L7 22l5-2.5L17 22l-1.5-7.8"></path>
                    </svg>
                </div>
                <div class="iz-orly-award-body">
                    <h4 class="iz-orly-award-title">Wielokrotny Laureat plebiscytu Orły Poligrafii</h4>
                    <p class="iz-orly-award-sub">Wyróżnienie branżowe przyznane w latach 2018, 2019, 2021, 2022 oraz 2023 za jakość obsługi i zadowolenie klientów.</p>
                </div>
                <a class="iz-orly-award-link" href="https://www.orlypoligrafii.pl/profile-698519-poligrafia-internetowa-i-zebra-pl" target="_blank" rel="noopener noreferrer">
                    Zobacz profil laureata &rarr;
                </a>
            </div>
        </section>
        <?php
        return ob_get_clean();
    }
}
add_shortcode( 'iz_google_reviews_carousel', 'iz_render_google_reviews_carousel' );

if ( ! function_exists( 'iz_render_product_google_rating_bar' ) ) {
    /**
     * Dyskretny pasek z oceną Google 4.9/5 ★ pod przyciskiem „Zamawiam” na karcie produktu.
     */
    function iz_render_product_google_rating_bar() {
        if ( ! function_exists( 'is_product' ) || ! is_product() ) {
            return;
        }
        $data        = iz_get_google_reviews_data();
        $rating      = ! empty( $data['rating'] ) ? $data['rating'] : '4.9/5';
        $profile_url = ! empty( $data['profile_url'] ) ? $data['profile_url'] : 'https://www.google.com/maps';
        ?>
        <div class="iz-product-google-badge-wrap">
            <a class="iz-product-google-badge" href="<?php echo esc_url( $profile_url ); ?>" target="_blank" rel="noopener noreferrer">
                <?php echo iz_google_g_logo_svg( 16 ); ?>
                <span class="iz-product-google-score">Ocena Google <strong><?php echo esc_html( $rating ); ?></strong></span>
                <?php echo iz_google_stars_svg( 5 ); ?>
                <span class="iz-product-google-cta">Opinie</span>
            </a>
        </div>
        <?php
    }
}
add_action( 'woocommerce_after_add_to_cart_button', 'iz_render_product_google_rating_bar', 25 );

if ( ! function_exists( 'iz_get_google_branches_sameas_urls' ) ) {
    /**
     * Kanoniczne, czyste adresy URL wizytówek i oddziałów Drukarni Internetowej iZebra w Google Maps
     * (Warszawa, Raszyn, Kraków, Poznań) bez parametru `&` (odporne na wp_kses_post_deep w JSON-LD).
     *
     * @return array
     */
    function iz_get_google_branches_sameas_urls() {
        $data        = iz_get_google_reviews_data();
        $profile_url = ! empty( $data['profile_url'] )
            ? (string) $data['profile_url']
            : 'https://www.google.com/maps/place/Drukarnia+internetowa+izebra.pl/@52.2340151,20.9674188,17z/data=!4m8!3m7!1s0x471ecae3eb4a6165:0xdfbbf2c696919463!8m2!3d52.2340151!4d20.9674188!9m1!1b1!16s%2Fg%2F11c6v50x0q';

        return array(
            $profile_url,
            'https://www.google.com/maps/search/iZebra+al.+Jana+Paw%C5%82a+II+59,+01-031+Warszawa',
            'https://www.google.com/maps/search/iZebra+Al.+Jana+Paw%C5%82a+II+61,+01-031+Warszawa',
            'https://www.google.com/maps/search/iZebra+ul.+Grzybowska+3,+01-184+Warszawa',
            'https://www.google.com/maps/search/iZebra+Al.+Jerozolimskie+132,+02-305+Warszawa',
            'https://www.google.com/maps/search/iZebra+ul.+Chmielna+89,+00-801+Warszawa',
            'https://www.google.com/maps/search/iZebra+ul.+Pozna%C5%84ska+17,+00-680+Warszawa',
            'https://www.google.com/maps/search/iZebra+ul.+Wolska+66,+01-134+Warszawa',
            'https://www.google.com/maps/search/iZebra+ul.+Szkolna+1,+05-090+Raszyn',
            'https://www.google.com/maps/search/iZebra+Bonarka,+30-962+Krak%C3%B3w',
            'https://www.google.com/maps/search/iZebra+ul.+Szwedzka+10A,+61-001+Pozna%C5%84',
        );
    }
}

if ( ! function_exists( 'iz_render_google_branches_section' ) ) {
    /**
     * Sekcja lokalnych oddziałów i wizytówek Drukarni internetowej iZebra w Google
     * (Warszawa, Raszyn, Kraków, Poznań) z naciskiem na zamawianie online 24/7 i dostawę DPD / InPost.
     */
    function iz_render_google_branches_section( $atts = array() ) {
        $data        = iz_get_google_reviews_data();
        $rating      = ! empty( $data['rating'] ) ? $data['rating'] : '4.9/5';
        $profile_url = ! empty( $data['profile_url'] ) ? $data['profile_url'] : 'https://www.google.com/maps';

        $warszawa_raszyn = array(
            array(
                'label' => 'al. Jana Pawła II 59, 01-031 Warszawa',
                'url'   => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( 'iZebra al. Jana Pawła II 59, 01-031 Warszawa' ),
            ),
            array(
                'label' => 'Al. Jana Pawła II 61, 01-031 Warszawa',
                'url'   => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( 'iZebra Al. Jana Pawła II 61, 01-031 Warszawa' ),
            ),
            array(
                'label' => 'ul. Grzybowska 3, 01-184 Warszawa',
                'url'   => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( 'iZebra ul. Grzybowska 3, 01-184 Warszawa' ),
            ),
            array(
                'label' => 'ul. Działdowska 3, 01-184 Warszawa',
                'url'   => $profile_url,
            ),
            array(
                'label' => 'Al. Jerozolimskie 132, 02-305 Warszawa',
                'url'   => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( 'iZebra Al. Jerozolimskie 132, 02-305 Warszawa' ),
            ),
            array(
                'label' => 'ul. Chmielna 89, 00-801 Warszawa',
                'url'   => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( 'iZebra ul. Chmielna 89, 00-801 Warszawa' ),
            ),
            array(
                'label' => 'ul. Poznańska 17, 00-680 Warszawa',
                'url'   => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( 'iZebra ul. Poznańska 17, 00-680 Warszawa' ),
            ),
            array(
                'label' => 'ul. Wolska 66, 01-134 Warszawa',
                'url'   => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( 'iZebra ul. Wolska 66, 01-134 Warszawa' ),
            ),
            array(
                'label' => 'ul. Szkolna 1, 05-090 Raszyn',
                'url'   => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( 'iZebra ul. Szkolna 1, 05-090 Raszyn' ),
            ),
        );

        $krakow = array(
            array(
                'label' => 'Bonarka, 30-962 Kraków',
                'url'   => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( 'iZebra Bonarka, 30-962 Kraków' ),
            ),
        );

        $poznan = array(
            array(
                'label' => 'ul. Szwedzka 10A, 61-001 Poznań',
                'url'   => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( 'iZebra ul. Szwedzka 10A, 61-001 Poznań' ),
            ),
        );

        $pin_svg = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>';

        ob_start();
        ?>
        <section class="iz-branches-section" aria-label="Oddziały i wizytówki Drukarni internetowej iZebra w Google">
            <div class="iz-branches-inner">
                <div class="iz-branches-head">
                    <div class="iz-branches-head__text">
                        <span class="iz-branches-eyebrow">
                            <?php echo iz_google_g_logo_svg( 16 ); ?>
                            <span>Wizytówki i opinie Google <?php echo esc_html( $rating ); ?></span>
                            <?php echo iz_google_stars_svg( 5 ); ?>
                        </span>
                        <h2 class="iz-branches-title">Oddziały i wizytówki Drukarni internetowej iZebra w Google</h2>
                        <p class="iz-branches-lead">
                            Obsługujemy firmy i klientów indywidualnych w pełni zdalnie — wygodne zamówienia online <strong>24/7</strong> z błyskawiczną dostawą <strong>kurierem DPD</strong> oraz do <strong>Paczkomatów InPost</strong> w Warszawie, Raszynie, Krakowie, Poznaniu i na terenie całej Polski. Sprawdź nasze wizytówki i opinie klientów w Google Maps:
                        </p>
                    </div>
                </div>

                <div class="iz-branches-grid">
                    <div class="iz-branch-card iz-branch-card--wide">
                        <div class="iz-branch-card__head">
                            <h3>Warszawa i Raszyn</h3>
                            <span class="iz-branch-badge">9 wizytówek Google</span>
                        </div>
                        <ul class="iz-branch-list iz-branch-list--two-col">
                            <?php foreach ( $warszawa_raszyn as $loc ) : ?>
                                <li>
                                    <a href="<?php echo esc_url( $loc['url'] ); ?>" target="_blank" rel="noopener noreferrer">
                                        <span class="iz-branch-pin"><?php echo $pin_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                        <span class="iz-branch-addr"><?php echo esc_html( $loc['label'] ); ?></span>
                                        <span class="iz-branch-ext" aria-hidden="true">Maps &rarr;</span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                    <div class="iz-branch-card-stack">
                        <div class="iz-branch-card">
                            <div class="iz-branch-card__head">
                                <h3>Kraków</h3>
                                <span class="iz-branch-badge">Wizytówka Google</span>
                            </div>
                            <ul class="iz-branch-list">
                                <?php foreach ( $krakow as $loc ) : ?>
                                    <li>
                                        <a href="<?php echo esc_url( $loc['url'] ); ?>" target="_blank" rel="noopener noreferrer">
                                            <span class="iz-branch-pin"><?php echo $pin_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                            <span class="iz-branch-addr"><?php echo esc_html( $loc['label'] ); ?></span>
                                            <span class="iz-branch-ext" aria-hidden="true">Maps &rarr;</span>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>

                        <div class="iz-branch-card">
                            <div class="iz-branch-card__head">
                                <h3>Poznań</h3>
                                <span class="iz-branch-badge">Wizytówka Google</span>
                            </div>
                            <ul class="iz-branch-list">
                                <?php foreach ( $poznan as $loc ) : ?>
                                    <li>
                                        <a href="<?php echo esc_url( $loc['url'] ); ?>" target="_blank" rel="noopener noreferrer">
                                            <span class="iz-branch-pin"><?php echo $pin_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                            <span class="iz-branch-addr"><?php echo esc_html( $loc['label'] ); ?></span>
                                            <span class="iz-branch-ext" aria-hidden="true">Maps &rarr;</span>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="iz-branches-foot">
                    <p>
                        Zamówienia przyjmujemy wyłącznie online 24/7 przez kalkulator na <strong>iZebra.pl</strong> — gotowe wydruki wysyłamy bezpiecznie kurierem DPD lub do Paczkomatów InPost (także w trybie <strong>EXPRESS 24h</strong> przy akceptacji pliku PDF do godz. 12:00).
                    </p>
                    <a class="iz-branches-cta" href="<?php echo esc_url( home_url( '/produkt/wizytowka/' ) ); ?>">Zamów wizytówki 200 szt. / 55 zł &rarr;</a>
                </div>
            </div>
        </section>
        <?php
        return ob_get_clean();
    }
}
add_shortcode( 'iz_google_branches_section', 'iz_render_google_branches_section' );

if ( ! function_exists( 'iz_render_native_clients_logo_carousel' ) ) {
    /**
     * Natywny shortcode [logo-carousel] dla sekcji „Nasi Klienci” na stronie głównej.
     * Pobiera 18 logotypów bezpośrednio z Biblioteki Mediów WordPressa (bez zależności od wtyczki
     * Kiwi Logo Carousel / bxSlider) i korzysta z tego samego płynnego silnika przewijania co opinie Google.
     */
    function iz_render_native_clients_logo_carousel( $atts = array() ) {
        $media_items = array(
            array( 'id' => 71931, 'label' => 'Land Rover' ),
            array( 'id' => 71943, 'label' => 'Uczelnia Łazarskiego' ),
            array( 'id' => 71933, 'label' => 'Nova' ),
            array( 'id' => 71937, 'label' => 'Grupa' ),
            array( 'id' => 71942, 'label' => 'MER' ),
            array( 'id' => 71938, 'label' => 'Marbud' ),
            array( 'id' => 71941, 'label' => 'Klient drukarni iZebra.pl' ),
            array( 'id' => 71858, 'label' => "L'Oréal" ),
            array( 'id' => 71857, 'label' => 'PZU' ),
            array( 'id' => 71856, 'label' => 'Noodle' ),
            array( 'id' => 71855, 'label' => 'ISS' ),
            array( 'id' => 71854, 'label' => '7th Street' ),
            array( 'id' => 71853, 'label' => 'CMOH' ),
            array( 'id' => 71852, 'label' => 'Jupiter' ),
            array( 'id' => 71851, 'label' => 'Beton' ),
            array( 'id' => 71850, 'label' => 'Schwarzmüller' ),
            array( 'id' => 71849, 'label' => 'FM' ),
            array( 'id' => 71848, 'label' => 'AVON' ),
        );

        $logos = array();
        foreach ( $media_items as $item ) {
            $att_id = (int) $item['id'];
            $src    = wp_get_attachment_image_url( $att_id, 'medium' );
            if ( ! $src ) {
                $src = wp_get_attachment_url( $att_id );
            }
            if ( ! $src ) {
                continue;
            }
            $logos[] = array(
                'src' => (string) $src,
                'alt' => (string) $item['label'],
            );
        }

        if ( empty( $logos ) ) {
            return '';
        }

        // Podwójna sekwencja dla płynnej, nieskończonej pętli bez przeskoku
        $loop_items = array_merge( $logos, $logos );
        $orig_count = count( $logos );

        ob_start();
        ?>
        <div class="iz-clients-carousel-wrap" data-iz-reviews-carousel data-iz-carousel-speed="42">
            <button type="button" class="iz-reviews-nav iz-reviews-nav--prev" aria-label="Poprzedni klienci">&#8249;</button>
            <div class="iz-clients-viewport iz-reviews-viewport" tabindex="0">
                <div class="iz-clients-track iz-reviews-track">
                    <?php foreach ( $loop_items as $idx => $logo ) :
                        $is_clone = ( $idx >= $orig_count );
                    ?>
                    <div class="iz-client-logo-card"<?php echo $is_clone ? ' aria-hidden="true"' : ''; ?>>
                        <img
                            src="<?php echo esc_url( $logo['src'] ); ?>"
                            alt="<?php echo esc_attr( $is_clone ? '' : $logo['alt'] ); ?>"
                            title="<?php echo esc_attr( $logo['alt'] ); ?>"
                            loading="eager"
                            decoding="async"
                            data-no-lazy="1"
                            class="skip-lazy"
                        />
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <button type="button" class="iz-reviews-nav iz-reviews-nav--next" aria-label="Kolejni klienci">&#8250;</button>
        </div>
        <?php
        return ob_get_clean();
    }
}
add_action( 'init', function() {
    add_shortcode( 'logo-carousel', 'iz_render_native_clients_logo_carousel' );
}, 99 );
