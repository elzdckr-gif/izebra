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
