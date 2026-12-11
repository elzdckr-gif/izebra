<?php
/**
 * Standalone iZebra Aqua theme setup, safe default options (replaces Redux Framework),
 * sidebars, base CSS loading (without legacy Suave JS bloat), and minimal template helpers.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Safe default $cg_options so templates never trigger PHP 8 undefined array key warnings
 * without loading Redux Framework.
 */
function iz_aqua_default_cg_options() {
	$saved = get_option( 'cg_options', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}

	$defaults = array(
		'cg_skin_color'              => '#00A8B5',
		'cg_primary_color'           => '#00A8B5',
		'cg_active_link_color'       => '#008B99',
		'cg_link_hover_color'        => '#00A8B5',
		'cg_woo_sale_label_bg_color' => '#00A8B5',
		'cg_responsive'              => 'enabled',
		'cg_sticky_menu'             => 'yes',
		'cg_page_comments'           => 'no',
		'cg_below_body_widget'       => 'no',
		'cg_footer_top_active'       => 'yes',
		'cg_footer_bottom_active'    => 'yes',
		'cg_footer_message'          => '&copy; ' . gmdate( 'Y' ) . ' iZebra.pl – Drukarnia internetowa Warszawa. Wszelkie prawa zastrzeżone.',
		'cg_show_credit_cards'       => 'no',
		'cg_back_to_top'             => 'no',
		'product_layout'             => 'grid-layout',
		'product_grid_count'         => 5,
		'product_listing_sidebar'    => 'none',
		'product_share_icons'        => 'no',
		'upsell_title'               => '',
		'returns_tab_title'          => '',
		'returns_tab_content'        => '',
		'wc_product_sku'             => 'no',
		'cg_favicon'                 => array( 'url' => '' ),
		'cg_retina_favicon'          => array( 'url' => '' ),
	);

	// Preserve non-empty saved footer text & footer visibility flags from wp_options if present.
	foreach ( array( 'cg_footer_message', 'cg_footer_top_active', 'cg_footer_bottom_active', 'cg_below_body_widget', 'product_share_icons', 'upsell_title', 'returns_tab_title', 'returns_tab_content' ) as $keep_key ) {
		if ( isset( $saved[ $keep_key ] ) && '' !== $saved[ $keep_key ] ) {
			$defaults[ $keep_key ] = $saved[ $keep_key ];
		}
	}

	return $defaults;
}

$GLOBALS['cg_options'] = iz_aqua_default_cg_options();

/**
 * Core WordPress & WooCommerce theme setup.
 */
function iz_aqua_theme_setup() {
	load_theme_textdomain( 'commercegurus', get_template_directory() . '/languages' );
	load_theme_textdomain( 'izebra-aqua', get_template_directory() . '/languages' );

	add_theme_support( 'automatic-feed-links' );
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'woocommerce' );
	add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );

	register_nav_menus(
		array(
			'primary' => 'Menu główne',
			'mobile'  => 'Menu mobilne',
		)
	);

	add_image_size( 'hp-latest-posts', 380, 160, true );
	add_image_size( 'product-category-banner', 1200, 300, true );
}
add_action( 'after_setup_theme', 'iz_aqua_theme_setup' );

/**
 * Automatically inherit nav_menu_locations from suave-child / suave when switching to izebra-aqua
 * so the existing DB primary/mobile menu attaches immediately without manual reassignment.
 */
function iz_aqua_sync_legacy_theme_mods() {
	$current_locs = get_theme_mod( 'nav_menu_locations', array() );
	if ( is_array( $current_locs ) && ! empty( $current_locs['primary'] ) && wp_get_nav_menu_object( (int) $current_locs['primary'] ) ) {
		return;
	}

	foreach ( array( 'theme_mods_suave-child', 'theme_mods_suave' ) as $legacy_opt ) {
		$legacy_mods = get_option( $legacy_opt, array() );
		if ( ! is_array( $legacy_mods ) || empty( $legacy_mods['nav_menu_locations'] ) || ! is_array( $legacy_mods['nav_menu_locations'] ) ) {
			continue;
		}
		$migrated = is_array( $current_locs ) ? $current_locs : array();
		foreach ( array( 'primary', 'mobile' ) as $loc_key ) {
			if ( empty( $migrated[ $loc_key ] ) && ! empty( $legacy_mods['nav_menu_locations'][ $loc_key ] ) ) {
				$menu_id = (int) $legacy_mods['nav_menu_locations'][ $loc_key ];
				if ( $menu_id > 0 && wp_get_nav_menu_object( $menu_id ) ) {
					$migrated[ $loc_key ] = $menu_id;
				}
			}
		}
		if ( ! empty( $migrated['primary'] ) ) {
			set_theme_mod( 'nav_menu_locations', $migrated );
			return;
		}
	}
}
add_action( 'after_switch_theme', 'iz_aqua_sync_legacy_theme_mods', 5 );
add_action( 'after_setup_theme', 'iz_aqua_sync_legacy_theme_mods', 20 );

/**
 * Guarantee core body_class() tokens expected by Aqua Splash & Suave CSS.
 */
function iz_aqua_body_classes( $classes ) {
	global $cg_options;
	if ( ! in_array( 'iz-aqua-site', $classes, true ) ) {
		$classes[] = 'iz-aqua-site';
	}
	if ( is_multi_author() && ! in_array( 'group-blog', $classes, true ) ) {
		$classes[] = 'group-blog';
	}
	if ( is_array( $cg_options ) && isset( $cg_options['cg_sticky_menu'] ) && 'yes' === $cg_options['cg_sticky_menu'] && ! in_array( 'cg-sticky-enabled', $classes, true ) ) {
		$classes[] = 'cg-sticky-enabled';
	}
	return $classes;
}
add_filter( 'body_class', 'iz_aqua_body_classes', 20 );

if ( ! isset( $content_width ) ) {
	$content_width = 1200;
}

/**
 * Register widget areas (IDs preserved so existing WordPress DB footer/shop widgets render seamlessly).
 */
function iz_aqua_widgets_init() {
	register_sidebar(
		array(
			'name'          => 'Sidebar',
			'id'            => 'sidebar-1',
			'before_widget' => '<aside id="%1$s" class="widget %2$s">',
			'after_widget'  => '</aside>',
			'before_title'  => '<h4 class="widget-title"><span>',
			'after_title'   => '</span></h4>',
		)
	);

	register_sidebar(
		array(
			'name'          => 'Top Toolbar - Left',
			'id'            => 'top-bar-left',
			'before_widget' => '<div id="%1$s" class="%2$s">',
			'after_widget'  => '</div>',
			'before_title'  => '<h4 class="widget-title"><span>',
			'after_title'   => '</span></h4>',
		)
	);

	register_sidebar(
		array(
			'name'          => 'Top Toolbar - Right',
			'id'            => 'top-bar-right',
			'before_widget' => '<div id="%1$s" class="%2$s">',
			'after_widget'  => '</div>',
			'before_title'  => '<h4 class="widget-title"><span>',
			'after_title'   => '</span></h4>',
		)
	);

	register_sidebar(
		array(
			'name'          => 'Mobile Search',
			'id'            => 'mobile-search',
			'before_widget' => '<div id="%1$s" class="%2$s">',
			'after_widget'  => '</div>',
			'before_title'  => '<h4 class="widget-title"><span>',
			'after_title'   => '</span></h4>',
		)
	);

	register_sidebar(
		array(
			'name'          => 'Header Search',
			'id'            => 'header-search',
			'before_widget' => '<div id="%1$s" class="%2$s">',
			'after_widget'  => '</div>',
			'before_title'  => '<h4 class="widget-title"><span>',
			'after_title'   => '</span></h4>',
		)
	);

	register_sidebar(
		array(
			'name'          => 'Shop Sidebar',
			'id'            => 'shop-sidebar',
			'before_widget' => '<div id="%1$s" class="widget %2$s">',
			'after_widget'  => '</div>',
			'before_title'  => '<h4 class="widget-title"><span>',
			'after_title'   => '</span></h4>',
		)
	);

	register_sidebar(
		array(
			'name'          => 'Below main body',
			'id'            => 'below-body',
			'before_widget' => '<div class="row"><div id="%1$s" class="col-lg-12 %2$s">',
			'after_widget'  => '</div></div>',
			'before_title'  => '<h4 class="widget-title">',
			'after_title'   => '</h4>',
		)
	);

	register_sidebar(
		array(
			'name'          => 'First Footer',
			'id'            => 'first-footer',
			'before_widget' => '<div id="%1$s" class="col-lg-3 col-md-3 col-sm-6 col-xs-12 col-nr-3 %2$s"><div class="inner-widget-wrap">',
			'after_widget'  => '</div></div>',
			'before_title'  => '<h4 class="widget-title">',
			'after_title'   => '</h4>',
		)
	);

	register_sidebar(
		array(
			'name'          => 'Second Footer',
			'id'            => 'second-footer',
			'before_widget' => '<div id="%1$s" class="col-lg-3 col-md-3 col-sm-6 col-xs-12 col-nr-3 %2$s">',
			'after_widget'  => '</div>',
			'before_title'  => '<h4 class="widget-title">',
			'after_title'   => '</h4>',
		)
	);
}
add_action( 'widgets_init', 'iz_aqua_widgets_init' );

/**
 * Enqueue only essential base CSS (no legacy Suave JS libraries, no livepreview/ie/non-responsive CSS).
 */
function iz_aqua_enqueue_base_styles() {
	$dir = get_template_directory();
	$uri = get_template_directory_uri();

	$ver = static function( $rel ) use ( $dir ) {
		$path = $dir . $rel;
		return file_exists( $path ) ? (string) filemtime( $path ) : IZ_CHILD_VERSION;
	};

	wp_enqueue_style( 'cg-style', get_stylesheet_uri(), array(), $ver( '/style.css' ) );
	wp_enqueue_style( 'cg-font-awesome', $uri . '/css/font-awesome/font-awesome.min.css', array(), $ver( '/css/font-awesome/font-awesome.min.css' ) );
	wp_enqueue_style( 'cg-bootstrap', $uri . '/css/bootstrap.min.css', array(), $ver( '/css/bootstrap.min.css' ) );
	wp_enqueue_style( 'cg-commercegurus', $uri . '/css/commercegurus.css', array( 'cg-bootstrap' ), $ver( '/css/commercegurus.css' ) );
	wp_enqueue_style( 'cg-responsive', $uri . '/css/responsive.css', array( 'cg-commercegurus' ), $ver( '/css/responsive.css' ) );

	if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
		wp_enqueue_script( 'comment-reply' );
	}
}
add_action( 'wp_enqueue_scripts', 'iz_aqua_enqueue_base_styles', 10 );

/**
 * Essential WooCommerce compatibility hooks (replaces bloated woocommerce-config.php).
 */
add_filter( 'woocommerce_enqueue_styles', '__return_false' );
remove_action( 'woocommerce_before_main_content', 'woocommerce_breadcrumb', 20 );

if ( ! function_exists( 'is_wc_active' ) ) {
	function is_wc_active() {
		return class_exists( 'WooCommerce' );
	}
}

if ( ! function_exists( 'is_wc_shop' ) ) {
	function is_wc_shop() {
		return function_exists( 'is_shop' ) && is_shop();
	}
}

/**
 * Minimal page title helper for legacy page templates (e.g. page-woocommerce-fullwidth.php).
 */
if ( ! function_exists( 'cg_get_page_title' ) ) {
	function cg_get_page_title() {
		if ( is_front_page() ) {
			return;
		}
		?>
		<div class="iz-page-hero iz-page-hero--compact">
			<div class="iz-container">
				<?php if ( function_exists( 'rank_math_the_breadcrumbs' ) ) : ?>
					<div class="iz-breadcrumb-wrap"><?php rank_math_the_breadcrumbs(); ?></div>
				<?php endif; ?>
				<h1 class="iz-page-hero__title"><?php the_title(); ?></h1>
			</div>
		</div>
		<?php
	}
}

/**
 * Minimal comment callback for comments.php compatibility.
 */
if ( ! function_exists( 'cg_comment' ) ) {
	function cg_comment( $comment, $args, $depth ) {
		$GLOBALS['comment'] = $comment;
		?>
		<li id="comment-<?php comment_ID(); ?>" <?php comment_class(); ?>>
			<article id="div-comment-<?php comment_ID(); ?>" class="comment-body">
				<footer class="comment-meta">
					<div class="comment-author vcard">
						<?php if ( ! empty( $args['avatar_size'] ) ) { echo get_avatar( $comment, $args['avatar_size'] ); } ?>
						<cite class="fn"><?php comment_author_link(); ?></cite>
					</div>
					<div class="comment-metadata">
						<a href="<?php echo esc_url( get_comment_link( $comment->comment_ID ) ); ?>">
							<time datetime="<?php comment_time( 'c' ); ?>"><?php echo esc_html( get_comment_date() ); ?></time>
						</a>
					</div>
				</footer>
				<div class="comment-content"><?php comment_text(); ?></div>
			</article>
		<?php
	}
}

if ( ! function_exists( 'cg_content_nav' ) ) {
	function cg_content_nav( $nav_id = 'nav-below' ) {
		the_posts_pagination(
			array(
				'mid_size'  => 2,
				'prev_text' => '&larr; Poprzednia',
				'next_text' => 'Następna &rarr;',
			)
		);
	}
}
