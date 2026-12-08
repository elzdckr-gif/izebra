<?php
/**
 * Tymczasowy skrypt audytu SEO (Etap 1) - do usunięcia po pobraniu danych.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'init', function() {
    $token = '6dac4dba2b15cc6b325e168a0cc2bd28';
    if ( ! isset( $_GET['iz_seo_audit'] ) || ! hash_equals( $token, (string) $_GET['iz_seo_audit'] ) ) {
        return;
    }

    if ( ! defined( 'DONOTCACHEPAGE' ) ) {
        define( 'DONOTCACHEPAGE', true );
    }

    global $wpdb;

    // 1. Wszystkie zapisane pola Rank Math dla postów, stron i produktów.
    $rm_rows = $wpdb->get_results(
        "SELECT p.ID, p.post_type, p.post_status, p.post_title, p.post_name, pm.meta_key, pm.meta_value
         FROM {$wpdb->postmeta} pm
         INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
         WHERE pm.meta_key IN ('rank_math_focus_keyword', 'rank_math_title', 'rank_math_description')
           AND p.post_type IN ('post', 'page', 'product')
           AND p.post_status IN ('publish', 'draft', 'private', 'pending', 'future')
         ORDER BY p.post_type ASC, p.ID ASC",
        ARRAY_A
    );

    $rank_math_items = array();
    foreach ( (array) $rm_rows as $row ) {
        $pid = (int) $row['ID'];
        if ( ! isset( $rank_math_items[ $pid ] ) ) {
            $rank_math_items[ $pid ] = array(
                'ID'                        => $pid,
                'post_type'                 => $row['post_type'],
                'post_status'               => $row['post_status'],
                'post_title'                => $row['post_title'],
                'post_name'                 => $row['post_name'],
                'permalink'                 => get_permalink( $pid ),
                'rank_math_focus_keyword'   => '',
                'rank_math_title'           => '',
                'rank_math_description'     => '',
            );
        }
        $rank_math_items[ $pid ][ $row['meta_key'] ] = $row['meta_value'];
    }

    // 2. Wszystkie opublikowane wpisy na blogu.
    $post_objs = get_posts( array(
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'date',
        'order'          => 'DESC',
    ) );

    $posts = array();
    foreach ( $post_objs as $p ) {
        $cats = wp_get_post_categories( $p->ID, array( 'fields' => 'all' ) );
        $cat_list = array();
        foreach ( (array) $cats as $c ) {
            if ( is_object( $c ) ) {
                $cat_list[] = array(
                    'term_id' => (int) $c->term_id,
                    'name'    => $c->name,
                    'slug'    => $c->slug,
                );
            }
        }
        $content_raw = (string) $p->post_content;
        $len = function_exists( 'mb_strlen' ) ? mb_strlen( $content_raw, 'UTF-8' ) : strlen( $content_raw );
        $head_raw = function_exists( 'mb_substr' ) ? mb_substr( $content_raw, 0, 400, 'UTF-8' ) : substr( $content_raw, 0, 400 );
        $tail_raw = $len > 500
            ? ( function_exists( 'mb_substr' ) ? mb_substr( $content_raw, -500, 500, 'UTF-8' ) : substr( $content_raw, -500 ) )
            : $content_raw;
        $plain = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $content_raw ) ) );
        $excerpt = function_exists( 'mb_substr' ) ? mb_substr( $plain, 0, 400, 'UTF-8' ) : substr( $plain, 0, 400 );

        $posts[] = array(
            'ID'               => (int) $p->ID,
            'post_title'       => $p->post_title,
            'post_name'        => $p->post_name,
            'permalink'        => get_permalink( $p->ID ),
            'post_author'      => (int) $p->post_author,
            'post_date'        => $p->post_date,
            'categories'       => $cat_list,
            'focus_keyword'    => (string) get_post_meta( $p->ID, 'rank_math_focus_keyword', true ),
            'content_len'      => $len,
            'head_raw'         => $head_raw,
            'tail_raw'         => $tail_raw,
            'excerpt_text'     => $excerpt,
        );
    }

    // 3. Strony (page).
    $page_objs = get_posts( array(
        'post_type'      => 'page',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'title',
        'order'          => 'ASC',
    ) );
    $pages = array();
    foreach ( $page_objs as $pg ) {
        $pages[] = array(
            'ID'            => (int) $pg->ID,
            'post_title'    => $pg->post_title,
            'post_name'     => $pg->post_name,
            'permalink'     => get_permalink( $pg->ID ),
            'focus_keyword' => (string) get_post_meta( $pg->ID, 'rank_math_focus_keyword', true ),
        );
    }

    // 4. Produkty WooCommerce (product).
    $prod_objs = get_posts( array(
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'title',
        'order'          => 'ASC',
    ) );
    $products = array();
    foreach ( $prod_objs as $pr ) {
        $pcats = wp_get_post_terms( $pr->ID, 'product_cat', array( 'fields' => 'names' ) );
        $products[] = array(
            'ID'            => (int) $pr->ID,
            'post_title'    => $pr->post_title,
            'post_name'     => $pr->post_name,
            'permalink'     => get_permalink( $pr->ID ),
            'product_cats'  => is_wp_error( $pcats ) ? array() : array_values( (array) $pcats ),
            'focus_keyword' => (string) get_post_meta( $pr->ID, 'rank_math_focus_keyword', true ),
        );
    }

    // 5. Kategorie bloga.
    $cat_terms = get_terms( array(
        'taxonomy'   => 'category',
        'hide_empty' => false,
    ) );
    $blog_categories = array();
    if ( ! is_wp_error( $cat_terms ) ) {
        foreach ( $cat_terms as $t ) {
            $blog_categories[] = array(
                'term_id' => (int) $t->term_id,
                'name'    => $t->name,
                'slug'    => $t->slug,
                'count'   => (int) $t->count,
            );
        }
    }

    status_header( 200 );
    header( 'Content-Type: application/json; charset=utf-8' );
    header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
    header( 'X-Robots-Tag: noindex, nofollow' );

    echo wp_json_encode(
        array(
            'ok'                => true,
            'rank_math_version' => defined( 'RANK_MATH_VERSION' ) ? RANK_MATH_VERSION : null,
            'blog_categories'   => $blog_categories,
            'rank_math_items'   => array_values( $rank_math_items ),
            'posts'             => $posts,
            'pages'             => $pages,
            'products'          => $products,
        ),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
    );
    exit;
}, 1 );
