<?php
/**
 * Masowe dopracowanie linkowania wewnętrznego (stare <-> nowe wpisy), linków produktowych i boksów CTA
 * dla wszystkich opublikowanych artykułów blogowych bez zmiany tytułów, slugów, dat ani meta Rank Math.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'iz_blog_interlinker_classify_post' ) ) {
    /**
     * Przypisuje wpis do klastra produktowego/tematycznego oraz głównego produktu WooCommerce.
     */
    function iz_blog_interlinker_classify_post( $post ) {
        $pid       = (int) $post->ID;
        $meta_slug = trim( (string) get_post_meta( $pid, '_iz_seo_product_slug', true ) );
        $title     = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $post->post_title, 'UTF-8' ) : strtolower( (string) $post->post_title );
        $slug      = strtolower( (string) $post->post_name );
        $plain     = function_exists( 'mb_strtolower' ) ? mb_strtolower( wp_strip_all_tags( (string) $post->post_content ), 'UTF-8' ) : strtolower( wp_strip_all_tags( (string) $post->post_content ) );
        $haystack  = $title . ' ' . $slug;

        $products_map = array(
            'wizytowka'        => array( 'slug' => 'wizytowka', 'name' => 'Wizytówki', 'url' => '/produkt/wizytowka/', 'cluster' => 'wizytowki' ),
            'wizytowki-expres' => array( 'slug' => 'wizytowki-expres', 'name' => 'Wizytówki EXPRESS', 'url' => '/produkt/wizytowki-expres/', 'cluster' => 'wizytowki' ),
            'ulotki'           => array( 'slug' => 'ulotki', 'name' => 'Ulotki', 'url' => '/produkt/ulotki/', 'cluster' => 'ulotki' ),
            'ulotki-express'   => array( 'slug' => 'ulotki-express', 'name' => 'Ulotki EXPRESS', 'url' => '/produkt/ulotki-express/', 'cluster' => 'ulotki' ),
            'naklejki'         => array( 'slug' => 'naklejki', 'name' => 'Naklejki', 'url' => '/produkt/naklejki/', 'cluster' => 'naklejki_dtp' ),
            'dyplomya4'        => array( 'slug' => 'dyplomya4', 'name' => 'Dyplomy A4', 'url' => '/produkt/dyplomya4/', 'cluster' => 'dyplomy_event' ),
            'plakaty'          => array( 'slug' => 'plakaty', 'name' => 'Plakaty', 'url' => '/produkt/plakaty/', 'cluster' => 'wielki_format' ),
            'banery'           => array( 'slug' => 'banery', 'name' => 'Banery reklamowe', 'url' => '/produkt/banery/', 'cluster' => 'wielki_format' ),
            'bilety-perforowane-numerowane' => array( 'slug' => 'bilety-perforowane-numerowane', 'name' => 'Bilety perforowane / numerowane', 'url' => '/produkt/bilety-perforowane-numerowane/', 'cluster' => 'dyplomy_event' ),
        );

        if ( $meta_slug !== '' && isset( $products_map[ $meta_slug ] ) ) {
            return $products_map[ $meta_slug ];
        }

        if ( preg_match( '/wizyt[oó]wk/iu', $haystack ) ) {
            if ( preg_match( '/ekspres|express|24h|tego samego dnia/iu', $haystack ) ) {
                return $products_map['wizytowki-expres'];
            }
            return $products_map['wizytowka'];
        }
        if ( preg_match( '/ulot|bigow/iu', $haystack ) ) {
            if ( preg_match( '/ekspres|express|24h/iu', $haystack ) ) {
                return $products_map['ulotki-express'];
            }
            return $products_map['ulotki'];
        }
        if ( preg_match( '/naklejk|etykiet|wlepk/iu', $haystack ) ) {
            return $products_map['naklejki'];
        }
        if ( preg_match( '/dyplom|certyfikat/iu', $haystack ) ) {
            return $products_map['dyplomya4'];
        }
        if ( preg_match( '/bilet|karnet/iu', $haystack ) ) {
            return $products_map['bilety-perforowane-numerowane'];
        }
        if ( preg_match( '/plakat/iu', $haystack ) ) {
            return $products_map['plakaty'];
        }
        if ( preg_match( '/baner/iu', $haystack ) ) {
            return $products_map['banery'];
        }

        // Ogólne artykuły DTP / kolorów / drukarni — sprawdzamy treść pod kątem dominującego produktu
        if ( strpos( $plain, 'ulot' ) !== false && strpos( $plain, 'wizyt' ) === false ) {
            return array( 'slug' => 'ulotki', 'name' => 'Ulotki', 'url' => '/produkt/ulotki/', 'cluster' => 'naklejki_dtp' );
        }
        if ( strpos( $plain, 'plakat' ) !== false && strpos( $plain, 'wizyt' ) === false ) {
            return array( 'slug' => 'plakaty', 'name' => 'Plakaty', 'url' => '/produkt/plakaty/', 'cluster' => 'naklejki_dtp' );
        }

        // Domyślnie łączymy z flagowym produktem Wizytówki w klastrze DTP/drukarni
        return array( 'slug' => 'wizytowka', 'name' => 'Wizytówki', 'url' => '/produkt/wizytowka/', 'cluster' => 'naklejki_dtp' );
    }
}

if ( ! function_exists( 'iz_blog_interlinker_audit_all' ) ) {
    /**
     * Audytuje wszystkie opublikowane wpisy blogowe (bez modyfikacji).
     */
    function iz_blog_interlinker_audit_all() {
        $posts = get_posts(
            array(
                'post_type'      => 'post',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'orderby'        => 'date',
                'order'          => 'ASC',
            )
        );

        $site_host = parse_url( home_url( '/' ), PHP_URL_HOST );
        $report    = array();

        foreach ( $posts as $p ) {
            $pid     = (int) $p->ID;
            $content = (string) $p->post_content;
            $cls     = iz_blog_interlinker_classify_post( $p );

            $p_matches = array();
            preg_match_all( '/<p\b[^>]*>.*?<\/p>/isu', $content, $p_matches );
            $first_2p = ! empty( $p_matches[0] ) ? implode( ' ', array_slice( $p_matches[0], 0, 2 ) ) : '';

            $links_m = array();
            preg_match_all( '/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/isu', $content, $links_m, PREG_SET_ORDER );

            $prod_links = array();
            $blog_links = array();
            foreach ( $links_m as $lm ) {
                $href  = (string) $lm[1];
                $label = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $lm[2] ) ) );
                if ( strpos( $href, '/produkt/' ) !== false ) {
                    $prod_links[] = array( 'href' => $href, 'anchor' => $label );
                } elseif ( ( strpos( $href, $site_host ) !== false || strpos( $href, '/' ) === 0 ) && strpos( $href, '/wp-content/' ) === false ) {
                    $blog_links[] = array( 'href' => $href, 'anchor' => $label );
                }
            }

            $plain = trim( wp_strip_all_tags( $content ) );
            $words = preg_split( '/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY );

            $report[] = array(
                'ID'                   => $pid,
                'post_date'            => $p->post_date,
                'post_title'           => $p->post_title,
                'post_name'            => $p->post_name,
                'permalink'            => get_permalink( $pid ),
                'cluster'              => $cls['cluster'],
                'primary_product_slug' => $cls['slug'],
                'primary_product_url'  => $cls['url'],
                'word_count'           => is_array( $words ) ? count( $words ) : 0,
                'p_tag_count'          => ! empty( $p_matches[0] ) ? count( $p_matches[0] ) : 0,
                'has_vc_shortcode'     => ( strpos( $content, '[vc_' ) !== false ),
                'has_gutenberg'        => ( strpos( $content, '<!-- wp:' ) !== false ),
                'has_table'            => ( stripos( $content, '<table' ) !== false ),
                'has_mid_cta'          => ( strpos( $content, 'iz-mid-cta-box' ) !== false ),
                'has_cluster_box'      => ( strpos( $content, 'iz-topic-cluster-box' ) !== false ),
                'has_early_prod_link'  => ( $first_2p !== '' && strpos( $first_2p, '/produkt/' ) !== false ),
                'product_links_count'  => count( $prod_links ),
                'product_links'        => $prod_links,
                'blog_links_count'     => count( $blog_links ),
                'blog_links'           => $blog_links,
            );
        }

        return array(
            'ok'          => true,
            'total_posts' => count( $report ),
            'posts'       => $report,
        );
    }
}
