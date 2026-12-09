<?php

/**
 * CommerceGurus functions and definitions
 * Maybe your best course would be to tread lightly.
 *
 * @package commercegurus
 */
global $cg_options;


/**
 * Global Paths
 */
define( 'CG_FILEPATH', get_template_directory() );
define( 'CG_THEMEURI', get_template_directory_uri() );
define( 'CG_BOOTSTRAP_JS', get_template_directory_uri() . '/inc/core/bootstrap/dist/js' );
define( 'CG_JS', get_template_directory_uri() . '/js' );
define( 'CG_CORE', get_template_directory() . '/inc/core' );


/**
 * Constants for Plugins
 */
define( 'ULTIMATE_USE_BUILTIN', true );


/**
 * Load Globals
 */
require_once(CG_CORE . '/functions/javascript.php');
require_once(CG_CORE . '/functions/get-the-image.php');
require_once(CG_CORE . '/menus/wp_bootstrap_navwalker.php');
require_once(CG_CORE . '/menus/megadropdown.php');


/**
 * TGM Plugin Activation
 */
require_once (CG_CORE . '/functions/class-tgm-plugin-activation-enhanced.php');
add_action( 'tgmpa_register', 'cg_register_required_plugins' );

function cg_register_required_plugins() {

    /**
     * Array of plugin arrays. Required keys are name and slug.
     * If the source is NOT from the .org repo, then source is also required.
     */
    $plugins = array(
        array(
            'name' => 'Advanced Custom Fields', // The plugin name
            'slug' => 'advanced-custom-fields', // The plugin slug (typically the folder name)
            'required' => true, // If false, the plugin is only 'recommended' instead of required
        ),
        array(
            'name' => 'Advanced Sidebar Menu', // The plugin name
            'slug' => 'advanced-sidebar-menu', // The plugin slug (typically the folder name)
            'required' => true, // If false, the plugin is only 'recommended' instead of required
        ),
        array(
            'name' => 'Redux Framework', // The plugin name
            'slug' => 'redux-framework', // The plugin slug (typically the folder name)
            'required' => true, // If false, the plugin is only 'recommended' instead of required
        ),        
        array(
            'name' => 'CommerceGurus Toolkit', // The plugin name
            'slug' => 'commercegurus-toolkit', // The plugin slug (typically the folder name)
            'source' => get_stylesheet_directory() . '/inc/plugins/commercegurus-toolkit.zip', // The plugin source
            'required' => true, // If false, the plugin is only 'recommended' instead of required
            'version' => '1.2.7', // E.g. 1.0.0. If set, the active plugin must be this version or higher, otherwise a notice is presented
            'force_activation' => false, // If true, plugin is activated upon theme activation and cannot be deactivated until theme switch
            'force_deactivation' => false, // If true, plugin is deactivated upon theme switch, useful for theme-specific plugins
            'external_url' => '', // If set, overrides default API URL and points to an external URL
        ),
        array(
            'name' => 'Contact Form 7', // The plugin name
            'slug' => 'contact-form-7', // The plugin slug (typically the folder name)
            'required' => false, // If false, the plugin is only 'recommended' instead of required
        ),
        array(
            'name' => 'Layer Slider', // The plugin name
            'slug' => 'LayerSlider', // The plugin slug (typically the folder name)
            'source' => get_stylesheet_directory() . '/inc/plugins/layersliderwp-5.3.2.installable.zip', // The plugin source
            'required' => false, // If false, the plugin is only 'recommended' instead of required
            'version' => '5.3.2', // E.g. 1.0.0. If set, the active plugin must be this version or higher, otherwise a notice is presented
            'force_activation' => false, // If true, plugin is activated upon theme activation and cannot be deactivated until theme switch
            'force_deactivation' => false, // If true, plugin is deactivated upon theme switch, useful for theme-specific plugins
            'external_url' => '', // If set, overrides default API URL and points to an external URL
        ),
        array(
            'name' => 'MailChimp', // The plugin name
            'slug' => 'mailchimp', // The plugin slug (typically the folder name)
            'required' => false, // If false, the plugin is only 'recommended' instead of required
        ),
        array(
            'name' => 'Regenerate Thumbnails', // The plugin name
            'slug' => 'regenerate-thumbnails', // The plugin slug (typically the folder name)
            'required' => false, // If false, the plugin is only 'recommended' instead of required
        ),
        array(
            'name' => 'WooCommerce',
            'slug' => 'woocommerce',
            'required' => true,
        ),
        array(
            'name' => 'WooSidebars', // The plugin name
            'slug' => 'woosidebars', // The plugin slug (typically the folder name)
            'required' => true, // If false, the plugin is only 'recommended' instead of required
        ),
        array(
            'name' => 'WPBakery Visual Composer', // The plugin name
            'slug' => 'js_composer', // The plugin slug (typically the folder name)
            'source' => get_stylesheet_directory() . '/inc/plugins/js_composer.zip', // The plugin source
            'required' => true, // If false, the plugin is only 'recommended' instead of required
            'version' => '4.4.2', // E.g. 1.0.0. If set, the active plugin must be this version or higher, otherwise a notice is presented
            'force_activation' => false, // If true, plugin is activated upon theme activation and cannot be deactivated until theme switch
            'force_deactivation' => false, // If true, plugin is deactivated upon theme switch, useful for theme-specific plugins
            'external_url' => '', // If set, overrides default API URL and points to an external URL
        ),
        array(
            'name' => 'YITH WooCommerce Ajax Navigation', // The plugin name
            'slug' => 'yith-woocommerce-ajax-navigation', // The plugin slug (typically the folder name)
            'required' => false, // If false, the plugin is only 'recommended' instead of required
        ),
        array(
            'name' => 'YITH WooCommerce Ajax Search', // The plugin name
            'slug' => 'yith-woocommerce-ajax-search', // The plugin slug (typically the folder name)
            'required' => false, // If false, the plugin is only 'recommended' instead of required
        ),
        array(
            'name' => 'YITH WooCommerce Wishlist', // The plugin name
            'slug' => 'yith-woocommerce-wishlist', // The plugin slug (typically the folder name)
            'required' => false, // If false, the plugin is only 'recommended' instead of required
        ),
        array(
            'name' => 'WP Retina 2x', // The plugin name
            'slug' => 'wp-retina-2x', // The plugin slug (typically the folder name)
            'required' => false, // If false, the plugin is only 'recommended' instead of required
        ),
    );

    /**
     * Array of configuration settings. Amend each line as needed.
     * If you want the default strings to be available under your own theme domain,
     * leave the strings uncommented.
     * Some of the strings are added into a sprintf, so see the comments at the
     * end of each line for what each argument will be.
     */
    $config = array(
        'domain' => 'commercegurus', // Text domain - likely want to be the same as your theme.
        'default_path' => '', // Default absolute path to pre-packaged plugins
        'parent_menu_slug' => 'themes.php', // Default parent menu slug
        'parent_url_slug' => 'themes.php', // Default parent URL slug
        'menu' => 'install-required-plugins', // Menu slug
        'has_notices' => true, // Show admin notices or not
        'is_automatic' => false, // Automatically activate plugins after installation or not
        'message' => '', // Message to output right before the plugins table
        'strings' => array(
            'page_title' => __( 'Install Required Plugins', '' ),
            'menu_title' => __( 'Install Plugins', 'commercegurus' ),
            'installing' => __( 'Installing Plugin: %s', 'commercegurus' ), // %1$s = plugin name
            'oops' => __( 'Something went wrong with the plugin API.', 'commercegurus' ),
            'notice_can_install_required' => _n_noop( 'This theme requires the following plugin: %1$s.', 'This theme requires the following plugins: %1$s.' ), // %1$s = plugin name(s)
            'notice_can_install_recommended' => _n_noop( 'This theme recommends the following plugin: %1$s.', 'This theme recommends the following plugins: %1$s.' ), // %1$s = plugin name(s)
            'notice_cannot_install' => _n_noop( 'Sorry, but you do not have the correct permissions to install the %s plugin. Contact the administrator of this site for help on getting the plugin installed.', 'Sorry, but you do not have the correct permissions to install the %s plugins. Contact the administrator of this site for help on getting the plugins installed.' ), // %1$s = plugin name(s)
            'notice_can_activate_required' => _n_noop( 'The following required plugin is currently inactive: %1$s.', 'The following required plugins are currently inactive: %1$s.' ), // %1$s = plugin name(s)
            'notice_can_activate_recommended' => _n_noop( 'The following recommended plugin is currently inactive: %1$s.', 'The following recommended plugins are currently inactive: %1$s.' ), // %1$s = plugin name(s)
            'notice_cannot_activate' => _n_noop( 'Sorry, but you do not have the correct permissions to activate the %s plugin. Contact the administrator of this site for help on getting the plugin activated.', 'Sorry, but you do not have the correct permissions to activate the %s plugins. Contact the administrator of this site for help on getting the plugins activated.' ), // %1$s = plugin name(s)
            'notice_ask_to_update' => _n_noop( 'The following plugin needs to be updated to its latest version to ensure maximum compatibility with this theme: %1$s.', 'The following plugins need to be updated to their latest version to ensure maximum compatibility with this theme: %1$s.' ), // %1$s = plugin name(s)
            'notice_cannot_update' => _n_noop( 'Sorry, but you do not have the correct permissions to update the %s plugin. Contact the administrator of this site for help on getting the plugin updated.', 'Sorry, but you do not have the correct permissions to update the %s plugins. Contact the administrator of this site for help on getting the plugins updated.' ), // %1$s = plugin name(s)
            'install_link' => _n_noop( 'Begin installing plugin', 'Begin installing plugins' ),
            'activate_link' => _n_noop( 'Activate installed plugin', 'Activate installed plugins' ),
            'return' => __( 'Return to Required Plugins Installer', 'commercegurus' ),
            'plugin_activated' => __( 'Plugin activated successfully.', 'commercegurus' ),
            'complete' => __( 'All plugins installed and activated successfully. %s', 'commercegurus' ), // %1$s = dashboard link
            'nag_type' => 'updated' // Determines admin notice type - can only be 'updated' or 'error'
        )
    );

    tgmpa( $plugins, $config );
}


/**
 * Demo Data Installer
 */
require get_template_directory() . '/inc/radium-one-click-demo-install/init.php';


/**
 * Live Preview
 */
//$cg_live_preview = true;

if ( isset( $cg_live_preview ) ) {

    add_action( 'after_setup_theme', 'start_live_session', 1 );
    add_action( 'wp_logout', 'end_live_session' );
    add_action( 'wp_login', 'end_live_session' );

    //start live session
    if ( !function_exists( 'start_live_session' ) ) {

        function start_live_session() {
            if ( !session_id() ) {
                session_start();
            }
        }

    }

    //end live session 
    if ( !function_exists( 'end_live_session' ) ) {

        function end_live_session() {
            session_destroy();
        }

    }
}


/**
 * Load CSS
 */
function load_cg_styles() {
    global $cg_live_preview, $cg_options;

    $cg_responsive_status = '';

    if ( isset( $cg_options['cg_responsive'] ) ) {
        $cg_responsive_status = $cg_options['cg_responsive'];
    }

    wp_register_style( 'cg-bootstrap', get_template_directory_uri() . '/inc/core/bootstrap/dist/css/bootstrap.min.css' );
    wp_register_style( 'cg-commercegurus', get_template_directory_uri() . '/css/commercegurus.css' );

    if ( $cg_responsive_status !== 'disabled' ) {
        wp_register_style( 'cg-responsive', get_template_directory_uri() . '/css/responsive.css' );
    }
 
    if ( $cg_responsive_status == 'disabled' ) {
        wp_register_style( 'cg-non-responsive', get_template_directory_uri() . '/css/non-responsive.css' );
    }

    wp_enqueue_style( 'cg-style', get_stylesheet_uri() );
    wp_enqueue_style( 'cg-font-awesome', get_template_directory_uri() . '/css/font-awesome/font-awesome.min.css' );
    wp_enqueue_style( 'cg-bootstrap' );
    wp_enqueue_style( 'cg-commercegurus' );

    if ( $cg_responsive_status !== 'disabled' ) {
        wp_enqueue_style( 'cg-responsive' );
    }

    if ( $cg_responsive_status == 'disabled' ) {
        wp_enqueue_style( 'cg-non-responsive' );
    }
        
    if ( isset( $cg_live_preview ) ) {
        wp_enqueue_style( 'cg-livepreviewcss', get_template_directory_uri() . '/css/livepreview.css' );
    }
}

add_action( 'wp_enqueue_scripts', 'load_cg_styles' );

// Load css from theme options.
require_once( CG_CORE . '/css/custom-css.php' );


/**
 * Force Visual Composer to initialize as "built into the theme". This will hide certain tabs under the Settings->Visual Composer page
 */
if ( function_exists( 'vc_set_as_theme' ) ) {
    vc_set_as_theme( $disable_updater = true );

    // Disable frontend editor by default - to re-enable just comment out the next line
    vc_disable_frontend();
}

// Initialising Shortcodes
if ( class_exists( 'WPBakeryVisualComposerAbstract' ) ) {

    function requireVcExtend() {
        require_once locate_template( '/customvc/vc_extend.php' );
    }

    add_action( 'init', 'requireVcExtend', 2 );

    // Set VC tpl override directory
    $vcdir = get_stylesheet_directory() . '/customvc/vc_templates/';
    vc_set_template_dir( $vcdir );

    // Remove VC nag looking for key - CommerceGurus has an extended lic.
    if ( is_admin() ) :

        function remove_vc_nag() {
            remove_meta_box( 'vc_teaser', '', 'side' );
        }

        add_action( 'admin_head', 'remove_vc_nag' );
    endif;
}


/**
 * Sets up theme defaults and registers support for various WordPress features.
 */
if ( !function_exists( 'cg_setup' ) ) :

    function cg_setup() {

        /**
         * Translations can be filed in the /languages/ directory
         * If you're building a theme based on a commercegurus theme, use a find and replace
         * to change 'commercegurus' to the name of your theme in all the template files
         */
        load_theme_textdomain( 'commercegurus', get_template_directory() . '/languages' );
        
        /**
         * Add default posts and comments RSS feed links to head
         */
        add_theme_support( 'automatic-feed-links' );

        /**
         * This theme uses wp_nav_menu() in one location.
         */
        register_nav_menus( array(
            'primary' => __( 'Primary Menu', 'commercegurus' ),
            'mobile' => __( 'Mobile Menu', 'commercegurus' ),
        ) );

        /**
         * Custom Thumbnails
         */
        if ( function_exists( 'add_theme_support' ) ) {
            add_theme_support( 'post-thumbnails' );
            add_image_size( 'hp-latest-posts', 380, 160, true );
            add_image_size( 'showcase-page', 750, 450, true ); // Showcase Page thumbnail
            add_image_size( 'showcase-4col', 293, 186, true ); // Showcase 4Col thumbnail
            add_image_size( 'showcase-3col', 360, 234, true ); // Showcase 3Col thumbnail
            add_image_size( 'showcase-2col', 585, 431, true ); // Showcase 2Col thumbnail
            add_image_size( 'product-category-banner', 1200, 300, true );
        }

        /*
         * Let WordPress manage the document title.
         * By adding theme support, we declare that this theme does not use a
         * hard-coded <title> tag in the document head, and expect WordPress to
         * provide it for us.
         */
        add_theme_support( 'title-tag' );
    
        /**
         * Enable support for Post Formats
         */
        add_theme_support( 'post-formats', array( 'aside', 'image', 'video', 'audio', 'quote', 'link' ) );

        /**
         * Setup the WordPress core custom background feature.
         */
        //add_theme_support( 'custom-background', apply_filters( 'cg_custom_background_args', array(
        //  'default-color' => 'ffffff',
        //  'default-image' => '',
        //) ) );
    }

endif; // cg_setup
add_action( 'after_setup_theme', 'cg_setup' );


/**
 * Add Redux Framework
 */
require get_template_directory() . '/admin/admin-init.php';


/**
 * Set WooCommerce image dimensions upon activation
 */
global $pagenow;
if ( is_admin() && isset( $_GET['activated'] ) && $pagenow == 'themes.php' )
    add_action( 'init', 'cg_woocommerce_image_dimensions', 1 );


/**
 * Define image sizes
 */
function cg_woocommerce_image_dimensions() {
    $catalog = array(
        'width' => '220', // px
        'height' => '286', // px
        'crop' => 1        // true
    );

    $single = array(
        'width' => '500', // px
        'height' => '650', // px
        'crop' => 1        // true
    );

    $thumbnail = array(
        'width' => '120', // px
        'height' => '155', // px
        'crop' => 1        // false
    );

    // Image sizes
    update_option( 'shop_catalog_image_size', $catalog );       // Product category thumbs
    update_option( 'shop_single_image_size', $single );         // Single product image
    update_option( 'shop_thumbnail_image_size', $thumbnail );   // Image gallery thumbs
}

/**
 * Register widgetized area and update sidebar with default widgets
 */
function cg_widgets_init() {

    register_sidebar( array(
        'name' => __( 'Sidebar', 'commercegurus' ),
        'id' => 'sidebar-1',
        'before_widget' => '<aside id="%1$s" class="widget %2$s">',
        'after_widget' => '</aside>',
        'before_title' => '<h4 class="widget-title"><span>',
        'after_title' => '</span></h4>',
    ) );

    register_sidebar( array(
        'name' => __( 'Top Toolbar - Left', 'commercegurus' ),
        'id' => 'top-bar-left',
        'before_widget' => '<div id="%1$s" class="%2$s">',
        'after_widget' => '</div>',
        'before_title' => '<h4 class="widget-title"><span>',
        'after_title' => '</span></h4>',
    ) );

    register_sidebar( array(
        'name' => __( 'Top Toolbar - Right', 'commercegurus' ),
        'id' => 'top-bar-right',
        'before_widget' => '<div id="%1$s" class="%2$s">',
        'after_widget' => '</div>',
        'before_title' => '<h4 class="widget-title"><span>',
        'after_title' => '</span></h4>',
    ) );

    register_sidebar( array(
        'name' => __( 'Mobile Search', 'commercegurus' ),
        'id' => 'mobile-search',
        'before_widget' => '<div id="%1$s" class="%2$s">',
        'after_widget' => '</div>',
        'before_title' => '<h4 class="widget-title"><span>',
        'after_title' => '</span></h4>',
    ) );

    register_sidebar( array(
        'name' => __( 'Header Search', 'commercegurus' ),
        'id' => 'header-search',
        'before_widget' => '<div id="%1$s" class="%2$s">',
        'after_widget' => '</div>',
        'before_title' => '<h4 class="widget-title"><span>',
        'after_title' => '</span></h4>',
    ) );

    register_sidebar( array(
        'name' => __( 'Shop Sidebar', 'commercegurus' ),
        'id' => 'shop-sidebar',
        'before_widget' => '<div id="%1$s" class="widget %2$s">',
        'after_widget' => '</div>',
        'before_title' => '<h4 class="widget-title"><span>',
        'after_title' => '</span></h4>',
    ) );

    register_sidebar( array(
        'name' => __( 'Below main body', 'commercegurus' ),
        'id' => 'below-body',
        'before_widget' => '<div class="row"><div id="%1$s" class="col-lg-12 %2$s">',
        'after_widget' => '</div></div>',
        'before_title' => '<h4 class="widget-title">',
        'after_title' => '</h4>',
    ) );

    register_sidebar( array(
        'name' => __( 'First Footer', 'commercegurus' ),
        'id' => 'first-footer',
        'before_widget' => '<div id="%1$s" class="col-lg-3 col-md-3 col-sm-6 col-xs-12 col-nr-3 %2$s"><div class="inner-widget-wrap">',
        'after_widget' => '</div></div>',
        'before_title' => '<h4 class="widget-title">',
        'after_title' => '</h4>',
    ) );

    register_sidebar( array(
        'name' => __( 'Second Footer', 'commercegurus' ),
        'id' => 'second-footer',
        'before_widget' => '<div id="%1$s" class="col-lg-3 col-md-3 col-sm-6 col-xs-12 col-nr-3 %2$s">',
        'after_widget' => '</div>',
        'before_title' => '<h4 class="widget-title">',
        'after_title' => '</h4>',
    ) );
}

add_action( 'widgets_init', 'cg_widgets_init' );


/**
 * Custom template tags for this theme.
 */
require get_template_directory() . '/inc/template-tags.php';


/**
 * Custom functions that act independently of the theme templates.
 */
require get_template_directory() . '/inc/extras.php';


/* WooCommerce */

/* ----------------------------------------------------------------------------------- */
/* Start WooThemes Functions - Please refrain from editing this section */
/* ----------------------------------------------------------------------------------- */

// Custom function to check if WooCommerce is active - support for WPMU

if ( ! function_exists( 'is_wc_active' ) ) {
    function is_wc_active() {
        if ( class_exists( 'woocommerce' ) ) { return true; } else { return false; }
    }
}

// Custom function to check if WooCommerce is active and is the shop page

if ( ! function_exists( 'is_wc_shop' ) ) {
    function is_wc_shop() {
        if ( class_exists( 'woocommerce' ) ) { 
            if ( is_shop() ) {
                return true;    
            } else {
                return false;
            }
        } else { 
            return false; 
        }
    }
}


// Register Support
add_theme_support( 'woocommerce' );

// Set path to WooFramework and theme specific functions
$woocommerce_path = get_template_directory() . '/woocommerce/';

// WooCommerce
if ( function_exists( "is_woocommerce" ) ) {
    require_once ( $woocommerce_path . 'woocommerce-config.php' );    //woocommerce shop plugin    
}

/**
 * Change PayPal icon to a png
 */
function cg_custom_paypal_icon( $iconUrl ) {
    return 'https://www.paypalobjects.com/webstatic/mktg/Logo/AM_mc_vs_ms_ae_UK.png'; // change this to your image url or uploaded WordPress image url.
}
 
add_filter('woocommerce_paypal_icon', 'cg_custom_paypal_icon');


/**
 * Remove WooCommerce breadcrumbs and replace with Yoast
 */
remove_action( 'woocommerce_before_main_content', 'woocommerce_breadcrumb', 20, 0 );


/**
 * Set the content width based on the theme's design and stylesheet.
 */
if ( !isset( $content_width ) )
    $content_width = 640; /* pixels */

// End of core functions.

add_filter('woocommerce_gforms_strip_meta_html', 'configure_woocommerce_gforms_strip_meta_html');
function configure_woocommerce_gforms_strip_meta_html($strip_html){
$strip_html = false;
return $strip_html;
}


add_filter( 'wp_nav_menu_items', 'add_loginout_link', 10, 2 );
function add_loginout_link( $items ) {
    if (is_user_logged_in() ){
        $items .= '<li><a class="logout-button" href="http://izebra.pl/?customer-logout=true">WYLOGUJ SIĘ</a></li>';
    }
    elseif (!is_user_logged_in() ) {
        $items .= '';
    }
    return $items;
}


// Display Price For Variable Product With Same Variations Prices
add_filter('woocommerce_available_variation', function ($value, $object = null, $variation = null) {
    if ($value['price_html'] == '') {
        $value['price_html'] = '<span class="price">' . $variation->get_price_html() . '</span>';
    }
    return $value;
}, 10, 3);

add_filter( 'woocommerce_ship_to_different_address_checked', '__return_false' );



add_filter( 'woocommerce_email_order_meta_fields', 'woocommerce_email_order_meta_fields_func', 10, 3 );
function woocommerce_email_order_meta_fields_func( $fields, $sent_to_admin, $order ) {
  $order_id = is_callable( array( $order, 'get_id' ) ) ? $order->get_id() : $order->id;
  $fields['billing_nip'] = array(
    'label' => __( 'NIP', 'woocommerce' ),
    'value' => wptexturize( get_post_meta( $order_id, 'billing_nip', true ) )
  );

  return $fields;
}



add_action( 'woocommerce_email_after_order_table', 'woocommerce_email_after_order_table_func' );
function woocommerce_email_after_order_table_func( $order ) {
  $order_id = is_callable( array( $order, 'get_id' ) ) ? $order->get_id() : $order->id;
  ?>
    <table>
        <tr>
            <td>Nip: </td>
            <td><?php echo get_post_meta( $order_id, 'nip', true ); ?></td>
        </tr>
    </table>

  <?php
}

add_filter('gettext', 'x_translated_text' );
function x_translated_text($translated) {
  if ( is_string( $translated ) ) {
    $translated = str_ireplace('I&rsquo;ve read and accept the <a href="%s" target="_blank">terms & conditions</a>', 'Przeczytałem i akceptuję <a href="%s" target="_blank">regulamin sklepu</a> oraz <a href="/polityka-prywatnosci" target="_blank">politykę prywatności.</a>', $translated);
  }
  return $translated;
}

/**
 * Enqueue consolidated iZebra custom stylesheet with high priority.
 */
function iz_enqueue_custom_styles() {
    $css_path = get_template_directory() . '/custom-izebra.css';
    if ( file_exists( $css_path ) ) {
        $deps = wp_style_is( 'cg-responsive', 'enqueued' )
            ? array( 'cg-style', 'cg-commercegurus', 'cg-responsive' )
            : array( 'cg-style', 'cg-commercegurus' );
        wp_enqueue_style(
            'iz-custom-style',
            get_template_directory_uri() . '/custom-izebra.css',
            $deps,
            (string) filemtime( $css_path )
        );
    }
}
add_action( 'wp_enqueue_scripts', 'iz_enqueue_custom_styles', 999 );

/**
 * Automatyczne czyszczenie cache Autoptimize, WP Fastest Cache i WordPressa po wdrożeniu zmian w motywie.
 */
function iz_auto_purge_cache_on_deploy() {
    $theme_dir = get_template_directory();
    $css_path  = $theme_dir . '/custom-izebra.css';
    $fn_path   = $theme_dir . '/functions.php';

    $css_mtime = file_exists( $css_path ) ? (string) filemtime( $css_path ) : '0';
    $fn_mtime  = file_exists( $fn_path ) ? (string) filemtime( $fn_path ) : '0';
    $current_hash = md5( $css_mtime . ':' . $fn_mtime );

    if ( get_option( 'iz_last_deployed_assets_hash' ) === $current_hash ) {
        return;
    }

    // Zapisz nowy hash przed czyszczeniem, aby ewentualny cache-warmer nie wywołał pętli.
    update_option( 'iz_last_deployed_assets_hash', $current_hash, false );

    if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
        autoptimizeCache::clearall();
    }

    if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
        $GLOBALS['wp_fastest_cache']->deleteCache( true );
    } elseif ( function_exists( 'wpfc_clear_all_cache' ) ) {
        wpfc_clear_all_cache( true );
    }

    if ( function_exists( 'wp_cache_flush' ) ) {
        wp_cache_flush();
    }
}
add_action( 'init', 'iz_auto_purge_cache_on_deploy', 5 );

/**
 * Zamienia etykietę atrybutu "Metrów kwadratowych" na "Metry kwadratowe" (karta produktu, koszyk, zamówienie).
 */
function iz_rename_banery_attribute_label( $label ) {
    $normalized = trim( (string) $label );
    if ( preg_match( '/^metr[oó]w\s+kwadratowych$/iu', $normalized ) ) {
        return 'Metry kwadratowe';
    }
    return $label;
}
add_filter( 'woocommerce_attribute_label', 'iz_rename_banery_attribute_label', 20 );

if ( file_exists( __DIR__ . '/iz-auto-publisher.php' ) ) {
    require_once __DIR__ . '/iz-auto-publisher.php';
}

if ( file_exists( __DIR__ . '/inc/iz-google-reviews.php' ) ) {
    require_once __DIR__ . '/inc/iz-google-reviews.php';
}

if ( file_exists( __DIR__ . '/iz-upload-security.php' ) ) {
    require_once __DIR__ . '/iz-upload-security.php';
}

/**
 * Add remove button over product thumbnail in cart.
 */
add_filter( 'woocommerce_cart_item_thumbnail', 'iz_cart_item_thumbnail_remove_btn', 10, 3 );
function iz_cart_item_thumbnail_remove_btn( $thumbnail, $cart_item, $cart_item_key ) {
    if ( ! function_exists( 'is_cart' ) || ! is_cart() || strpos( $thumbnail, 'izebra-thumb-wrap' ) !== false ) {
        return $thumbnail;
    }
    $remove_url = wc_get_cart_remove_url( $cart_item_key );
    $remove_btn = sprintf( '<a href="%s" class="izebra-remove-item" title="Usuń z koszyka">&times;</a>', esc_url( $remove_url ) );
    return '<div class="izebra-thumb-wrap">' . $remove_btn . $thumbnail . '</div>';
}

/**
 * Add shared InPost / DPD SVG icon for Kurier DPD shipping method.
 */
add_action( 'woocommerce_after_shipping_rate', 'iz_shipping_rate_dpd_icon', 10, 2 );
function iz_shipping_rate_dpd_icon( $method, $index ) {
    if ( is_object( $method ) && method_exists( $method, 'get_label' ) && stripos( $method->get_label(), 'Kurier DPD' ) !== false ) {
        echo '<span class="izebra-shipping-icon" aria-hidden="true">'
           . '<svg viewBox="0 0 120 90" xmlns="http://www.w3.org/2000/svg">'
           . '<polygon points="0,0 120,0 0,90" fill="#FFCC00"/>'
           . '<polygon points="120,0 120,90 0,90" fill="#FFFFFF"/>'
           . '<line x1="0" y1="90" x2="120" y2="0" stroke="#E0E0E0" stroke-width="2"/>'
           . '<text x="10" y="34" font-family="Arial, sans-serif" font-weight="900" font-size="22" fill="#222222">InPost</text>'
           . '<rect x="52" y="52" width="14" height="14" rx="2" fill="#DC0032"/>'
           . '<text x="70" y="65" font-family="Arial, sans-serif" font-weight="900" font-size="22" fill="#414042">dpd</text>'
           . '</svg>'
           . '</span>';
    }
}

/**
 * Related products: Polish heading, 4 columns, and random fallback fill (WC 11.3 / PHP 8.2).
 */
add_filter( 'woocommerce_product_related_products_heading', 'iz_related_products_heading' );
function iz_related_products_heading() {
    return 'Klienci zamawiają również';
}

add_filter( 'gettext', 'iz_translate_related_products_heading', 20, 3 );
function iz_translate_related_products_heading( $translated_text, $text, $domain ) {
    if ( $domain === 'woocommerce' ) {
        if ( $text === 'Related Products' ) {
            return 'Klienci zamawiają również';
        }
        if ( $text === 'Order:' ) {
            return 'Numer zamówienia:';
        }
    }
    return $translated_text;
}

add_filter( 'woocommerce_output_related_products_args', 'iz_related_products_args', 20 );
function iz_related_products_args( $args ) {
    $args['posts_per_page'] = 4;
    $args['columns']        = 4;
    return $args;
}

add_filter( 'woocommerce_related_products', 'iz_fill_related_products', 10, 3 );
function iz_fill_related_products( $related_posts, $product_id, $args ) {
    $related_posts = is_array( $related_posts ) ? $related_posts : array();
    if ( count( $related_posts ) < 4 && function_exists( 'wc_get_products' ) ) {
        $extra = wc_get_products( array(
            'limit'      => 6,
            'exclude'    => array_merge( array( (int) $product_id ), $related_posts ),
            'visibility' => 'visible',
            'orderby'    => 'rand',
            'return'     => 'ids',
        ) );
        if ( is_array( $extra ) ) {
            $related_posts = array_slice( array_merge( $related_posts, $extra ), 0, 4 );
        }
    }
    return $related_posts;
}

add_filter( 'wc_epo_template_args_tm_totals', 'iz_enable_tm_epo_totals_box', 20 );
function iz_enable_tm_epo_totals_box( $args ) {
    if ( is_array( $args ) && function_exists( 'is_product' ) && is_product() ) {
        $args['tm_epo_final_total_box']  = 'enable';
        $args['tm_epo_show_final_total'] = 'show';
        $args['hidden']                  = '';
    }
    return $args;
}

if ( ! function_exists( 'iz_get_item_meta_sort_rank' ) ) {
    /**
     * Kolejność metadanych pozycji:
     * 10 = wariant, 20 = Zaokrąglenie Rogów, 30 = Projekt Graficzny, 40 = Opis projektu, 50 = Załączone pliki.
     */
    function iz_get_item_meta_sort_rank( $label, $value_html ) {
        $label_plain = mb_strtolower( trim( wp_strip_all_tags( (string) $label ) ), 'UTF-8' );
        $val_str     = (string) $value_html;

        if (
            preg_match( '/za[łl][aą]cz\s*plik|plik\s*nr/iu', $label_plain ) ||
            false !== stripos( $val_str, '<img' ) ||
            false !== stripos( $val_str, 'tmcp_upload' ) ||
            false !== stripos( $val_str, 'tc-upload' )
        ) {
            return 50;
        }
        if ( preg_match( '/opis\s+projektu|dodaj\s+informacje/iu', $label_plain ) ) {
            return 40;
        }
        if ( preg_match( '/projekt\s*graficzn/iu', $label_plain ) ) {
            return 30;
        }
        if ( preg_match( '/zaokr[aą]glen/iu', $label_plain ) ) {
            return 20;
        }
        return 10;
    }
}

if ( ! function_exists( 'iz_stable_sort_item_meta' ) ) {
    function iz_stable_sort_item_meta( $items, $extract_fn ) {
        if ( ! is_array( $items ) || count( $items ) < 2 ) {
            return $items;
        }
        $rows = array();
        $pos  = 0;
        foreach ( $items as $key => $item ) {
            $pair   = call_user_func( $extract_fn, $item );
            $rank   = iz_get_item_meta_sort_rank( $pair[0], $pair[1] );
            $rows[] = array(
                'key'  => $key,
                'item' => $item,
                'rank' => $rank,
                'pos'  => $pos++,
            );
        }
        usort(
            $rows,
            function ( $a, $b ) {
                if ( $a['rank'] !== $b['rank'] ) {
                    return $a['rank'] - $b['rank'];
                }
                return $a['pos'] - $b['pos'];
            }
        );
        $sorted = array();
        foreach ( $rows as $row ) {
            $sorted[ $row['key'] ] = $row['item'];
        }
        return $sorted;
    }
}

add_filter( 'woocommerce_get_item_data', 'iz_sort_cart_item_data_attachments_last', 999, 2 );
function iz_sort_cart_item_data_attachments_last( $item_data, $cart_item ) {
    return iz_stable_sort_item_meta(
        $item_data,
        function ( $entry ) {
            $k = isset( $entry['key'] ) ? $entry['key'] : ( isset( $entry['name'] ) ? $entry['name'] : '' );
            $v = ( isset( $entry['display'] ) && '' !== $entry['display'] )
                ? $entry['display']
                : ( isset( $entry['value'] ) ? $entry['value'] : '' );
            return array( $k, $v );
        }
    );
}

add_filter( 'woocommerce_order_item_get_formatted_meta_data', 'iz_sort_order_item_meta_attachments_last', 999, 2 );
function iz_sort_order_item_meta_attachments_last( $formatted_meta, $item ) {
    return iz_stable_sort_item_meta(
        $formatted_meta,
        function ( $meta ) {
            $k = isset( $meta->display_key ) ? $meta->display_key : ( isset( $meta->key ) ? $meta->key : '' );
            $v = isset( $meta->display_value ) ? $meta->display_value : ( isset( $meta->value ) ? $meta->value : '' );
            return array( $k, $v );
        }
    );
}

if ( ! function_exists( 'iz_fix_tm_epo_variation_price' ) ) {
    add_action( 'woocommerce_before_calculate_totals', 'iz_fix_tm_epo_variation_price', 9999 );
    function iz_fix_tm_epo_variation_price( $cart ) {
        if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
            return;
        }
        if ( ! is_object( $cart ) || ! method_exists( $cart, 'get_cart' ) ) {
            return;
        }
        foreach ( $cart->get_cart() as $cart_item ) {
            if ( ! empty( $cart_item['tmhasepo'] ) && ! empty( $cart_item['variation_id'] ) ) {
                $variation = wc_get_product( $cart_item['variation_id'] );
                if ( $variation ) {
                    $base_price    = (float) $variation->get_price();
                    $options_price = 0;
                    if ( ! empty( $cart_item['tmcartepo'] ) && is_array( $cart_item['tmcartepo'] ) ) {
                        foreach ( $cart_item['tmcartepo'] as $epo ) {
                            if ( isset( $epo['price'] ) ) {
                                $options_price += (float) $epo['price'];
                            }
                        }
                    }
                    if ( $options_price > 0 && abs( (float) $cart_item['data']->get_price() - ( $base_price + $options_price ) ) > 0.01 ) {
                        $cart_item['data']->set_price( $base_price + $options_price );
                    }
                }
            }
        }
    }
}

if ( ! function_exists( 'iz_customize_shipping_address_fields' ) ) {
    add_filter( 'woocommerce_checkout_fields', 'iz_customize_shipping_address_fields', 9999 );
    function iz_customize_shipping_address_fields( $fields ) {
        if ( isset( $fields['shipping']['shipping_address_1'] ) && is_array( $fields['shipping']['shipping_address_1'] ) ) {
            $fields['shipping']['shipping_address_1']['label']       = 'Adres dostawy';
            $fields['shipping']['shipping_address_1']['placeholder'] = 'Ulica, numer domu / lokalu';
            $fields['shipping']['shipping_address_1']['required']    = true;
        }
        if ( isset( $fields['shipping']['shipping_address_2'] ) && is_array( $fields['shipping']['shipping_address_2'] ) ) {
            $fields['shipping']['shipping_address_2']['placeholder'] = 'Kod pocztowy i miejscowość (np. 00-001 Warszawa)';
            $fields['shipping']['shipping_address_2']['required']    = true;
            if ( isset( $fields['shipping']['shipping_address_2']['class'] ) && is_array( $fields['shipping']['shipping_address_2']['class'] ) ) {
                $fields['shipping']['shipping_address_2']['class'][] = 'validate-required';
            }
        }
        return $fields;
    }
}

/**
 * Format PL addresses in orders and emails:
 * - Remove "Polska" country line for PL
 * - Add "NIP: " prefix if billing_company contains only digits/spaces/hyphens
 * - Move courier phone (shipping_last_name) from top to bottom of shipping address with "tel.: " prefix
 * - Add "tel.: " prefix before billing phone (and shipping phone if used) in email address templates
 */
add_filter( 'woocommerce_formatted_address_force_country_display', '__return_false', 999 );

add_filter( 'woocommerce_localisation_address_formats', 'iz_pl_address_format_no_country', 999 );
function iz_pl_address_format_no_country( $formats ) {
    if ( is_array( $formats ) ) {
        $formats['PL'] = "{company}\n{name}\n{address_1}\n{address_2}\n{postcode} {city}";
    }
    return $formats;
}

add_filter( 'woocommerce_order_formatted_billing_address', 'iz_format_order_billing_address_fields', 999, 2 );
function iz_format_order_billing_address_fields( $address, $order ) {
    if ( is_array( $address ) ) {
        if ( ! empty( $address['company'] ) ) {
            $company = trim( (string) $address['company'] );
            if ( stripos( $company, 'NIP' ) !== 0 && preg_match( '/^[0-9\s\-]+$/', $company ) && preg_match( '/\d/', $company ) ) {
                $address['company'] = 'NIP: ' . $company;
            }
        }
        if ( isset( $address['country'] ) && $address['country'] === 'PL' ) {
            $address['country'] = '';
        }
    }
    return $address;
}

add_filter( 'woocommerce_order_formatted_shipping_address', 'iz_format_order_shipping_address_fields', 999, 2 );
function iz_format_order_shipping_address_fields( $address, $order ) {
    if ( is_array( $address ) ) {
        if ( ! empty( $address['last_name'] ) ) {
            $last_name = trim( (string) $address['last_name'] );
            if ( preg_match( '/^[+\d][\d\s\-().]{4,}$/', $last_name ) ) {
                $address['last_name'] = '';
            }
        }
        if ( isset( $address['country'] ) && $address['country'] === 'PL' ) {
            $address['country'] = '';
        }
    }
    return $address;
}

add_filter( 'woocommerce_order_get_formatted_shipping_address', 'iz_append_shipping_courier_phone_bottom', 999, 3 );
function iz_append_shipping_courier_phone_bottom( $formatted_address, $raw_address, $order ) {
    if ( ! $order || ! is_object( $order ) || empty( $formatted_address ) ) {
        return $formatted_address;
    }
    $courier_phone = '';
    if ( method_exists( $order, 'get_shipping_last_name' ) ) {
        $last_name = trim( (string) $order->get_shipping_last_name() );
        if ( $last_name !== '' && preg_match( '/^[+\d][\d\s\-().]{4,}$/', $last_name ) ) {
            $courier_phone = $last_name;
        }
    }
    if ( $courier_phone !== '' && strpos( $formatted_address, 'tel.:' ) === false ) {
        $formatted_address .= '<br/>tel.: ' . esc_html( $courier_phone );
    }
    return $formatted_address;
}

add_action( 'woocommerce_before_template_part', 'iz_email_addresses_buffer_start', 10, 4 );
function iz_email_addresses_buffer_start( $template_name, $template_path, $located, $args ) {
    if ( $template_name === 'emails/email-addresses.php' || $template_name === 'emails/plain/email-addresses.php' ) {
        ob_start();
    }
}

add_action( 'woocommerce_after_template_part', 'iz_email_addresses_buffer_end', 10, 4 );
function iz_email_addresses_buffer_end( $template_name, $template_path, $located, $args ) {
    if ( $template_name !== 'emails/email-addresses.php' && $template_name !== 'emails/plain/email-addresses.php' ) {
        return;
    }
    $html  = ob_get_clean();
    $order = ( is_array( $args ) && isset( $args['order'] ) && is_object( $args['order'] ) ) ? $args['order'] : null;
    if ( $order && $html !== '' ) {
        $billing_phone = method_exists( $order, 'get_billing_phone' ) ? trim( (string) $order->get_billing_phone() ) : '';
        if ( $billing_phone !== '' ) {
            $quoted = preg_quote( $billing_phone, '/' );
            if ( $template_name === 'emails/email-addresses.php' ) {
                $html = preg_replace(
                    '/(<br\s*\/?>\s*)(?!tel\.:)((?:<a\b[^>]*>\s*)?' . $quoted . '(?:\s*<\/a>)?)/i',
                    '$1tel.: $2',
                    $html,
                    1
                );
            } else {
                $html = preg_replace(
                    '/(^|\n)(?!tel\.:)(' . $quoted . ')(\r?\n)/m',
                    '$1tel.: $2$3',
                    $html,
                    1
                );
            }
        }
    }
    echo $html;
}

if ( ! function_exists( 'iz_cf7_prefix_tel_in_mail_body' ) ) {
    add_filter( 'wpcf7_mail_components', 'iz_cf7_prefix_tel_in_mail_body', 20, 3 );
    function iz_cf7_prefix_tel_in_mail_body( $components, $contact_form = null, $mail = null ) {
        if ( ! is_array( $components ) || empty( $components['body'] ) || ! is_string( $components['body'] ) ) {
            return $components;
        }
        if ( ! class_exists( 'WPCF7_Submission' ) ) {
            return $components;
        }
        $submission = WPCF7_Submission::get_instance();
        if ( ! $submission || ! method_exists( $submission, 'get_posted_data' ) ) {
            return $components;
        }
        $posted_data = $submission->get_posted_data();
        if ( ! is_array( $posted_data ) || empty( $posted_data ) ) {
            return $components;
        }

        $phones = array();
        foreach ( $posted_data as $key => $value ) {
            $key_str = (string) $key;
            if ( stripos( $key_str, 'tel' ) === false && stripos( $key_str, 'phone' ) === false ) {
                continue;
            }
            $values = is_array( $value ) ? $value : array( $value );
            foreach ( $values as $item ) {
                if ( ! is_scalar( $item ) ) {
                    continue;
                }
                $raw = trim( (string) $item );
                if ( $raw === '' || ! preg_match( '/\d/', $raw ) ) {
                    continue;
                }
                $clean = trim( (string) preg_replace( '/^tel(?:efon)?\.?:?\s*/iu', '', $raw ) );
                if ( $clean !== '' ) {
                    $phones[ $clean ] = true;
                }
            }
        }

        if ( empty( $phones ) ) {
            return $components;
        }

        $body = $components['body'];
        foreach ( array_keys( $phones ) as $phone ) {
            $pattern = '/<[^>]+>|(' . preg_quote( $phone, '/' ) . ')(?![\d])/u';
            if ( preg_match_all( $pattern, $body, $matches, PREG_OFFSET_CAPTURE ) ) {
                for ( $i = count( $matches[0] ) - 1; $i >= 0; $i-- ) {
                    if ( empty( $matches[1][ $i ][0] ) ) {
                        continue;
                    }
                    $num    = $matches[1][ $i ][0];
                    $offset = (int) $matches[1][ $i ][1];
                    $before = substr( $body, max( 0, $offset - 80 ), min( 80, $offset ) );
                    $vis    = wp_strip_all_tags( $before );
                    if ( preg_match( '/(?:\btel(?:efon)?\.?:?\s*|\d)$/iu', $vis ) ) {
                        continue;
                    }
                    $body = substr_replace( $body, 'tel. ' . $num, $offset, strlen( $num ) );
                }
            }
        }

        $components['body'] = $body;
        return $components;
    }
}

if ( ! function_exists( 'iz_format_footer_copyright_links' ) ) {
    add_filter( 'iz_footer_copyright_html', 'iz_format_footer_copyright_links', 10 );
    function iz_format_footer_copyright_links( $html ) {
        if ( ! is_string( $html ) || $html === '' ) {
            return $html;
        }
        $home_url    = home_url( '/' );
        $privacy_url = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
        if ( empty( $privacy_url ) ) {
            $privacy_url = home_url( '/polityka-prywatnosci/' );
        }

        $html = preg_replace_callback(
            '/<a\b[^>]*>.*?<\/a>|(Poligrafia internetowa)|(Polityka prywatności)/isu',
            function( $matches ) use ( $home_url, $privacy_url ) {
                if ( ! empty( $matches[1] ) ) {
                    return '<a href="' . esc_url( $home_url ) . '">' . esc_html( $matches[1] ) . '</a>';
                }
                if ( ! empty( $matches[2] ) ) {
                    return '<a href="' . esc_url( $privacy_url ) . '">' . esc_html( $matches[2] ) . '</a>';
                }
                return $matches[0];
            },
            $html
        );

        return $html;
    }
}

/**
 * Oficjalne kanały społecznościowe marki iZebra.pl (wspólne źródło dla stopki oraz schema.org sameAs).
 */
if ( ! function_exists( 'iz_get_official_social_profiles' ) ) {
    function iz_get_official_social_profiles() {
        return array(
            'instagram' => 'https://www.instagram.com/poligrafia_izebra/',
            'facebook'  => 'https://www.facebook.com/izebrapl',
        );
    }
}

add_action( 'init', 'iz_sync_rank_math_social_profiles', 25 );
function iz_sync_rank_math_social_profiles() {
    if ( get_option( 'iz_rm_social_synced_v1', '' ) === '1' ) {
        return;
    }

    $titles_opt = get_option( 'rank-math-options-titles', array() );
    if ( ! is_array( $titles_opt ) ) {
        $titles_opt = array();
    }

    $profiles = iz_get_official_social_profiles();
    $titles_opt['social_url_facebook'] = $profiles['facebook'];

    $existing_raw = isset( $titles_opt['social_additional_profiles'] ) ? (string) $titles_opt['social_additional_profiles'] : '';
    $lines        = preg_split( '/\r\n|\r|\n/', $existing_raw );
    $clean_lines  = array();
    $seen         = array();

    foreach ( (array) $lines as $line ) {
        $u = trim( (string) $line );
        if ( $u === '' ) {
            continue;
        }
        $norm = untrailingslashit( strtolower( $u ) );
        if ( ! isset( $seen[ $norm ] ) ) {
            $seen[ $norm ] = true;
            $clean_lines[] = $u;
        }
    }

    $ig_norm = untrailingslashit( strtolower( $profiles['instagram'] ) );
    if ( ! isset( $seen[ $ig_norm ] ) ) {
        array_unshift( $clean_lines, $profiles['instagram'] );
    }

    $titles_opt['social_additional_profiles'] = implode( "\n", $clean_lines );
    update_option( 'rank-math-options-titles', $titles_opt );
    update_option( 'iz_rm_social_synced_v1', '1', false );
}

add_filter( 'rank_math/json_ld', 'iz_ensure_brand_social_sameas_json_ld', 998, 2 );
function iz_ensure_brand_social_sameas_json_ld( $data, $jsonld ) {
    if ( ! is_array( $data ) ) {
        return $data;
    }

    $official = array_merge(
        array_values( iz_get_official_social_profiles() ),
        array( 'https://www.orlypoligrafii.pl/profile-698519-poligrafia-internetowa-i-zebra-pl' )
    );
    $awards   = array(
        'Laureat Orły Poligrafii 2018',
        'Laureat Orły Poligrafii 2019',
        'Laureat Orły Poligrafii 2021',
        'Laureat Orły Poligrafii 2022',
        'Laureat Orły Poligrafii 2023',
    );

    foreach ( $data as $key => $schema ) {
        if ( ! is_array( $schema ) ) {
            continue;
        }
        $types    = isset( $schema['@type'] ) ? (array) $schema['@type'] : array();
        $id_str   = isset( $schema['@id'] ) ? (string) $schema['@id'] : '';
        $is_brand = in_array( 'Organization', $types, true )
            || in_array( 'LocalBusiness', $types, true )
            || ( substr( $id_str, -13 ) === '#organization' );

        if ( ! $is_brand ) {
            continue;
        }

        $same_as = isset( $schema['sameAs'] ) && is_array( $schema['sameAs'] ) ? $schema['sameAs'] : array();
        $merged  = array();
        $seen    = array();
        foreach ( array_merge( $official, $same_as ) as $url ) {
            $u = trim( (string) $url );
            if ( $u === '' ) {
                continue;
            }
            $norm = untrailingslashit( strtolower( $u ) );
            if ( ! isset( $seen[ $norm ] ) ) {
                $seen[ $norm ] = true;
                $merged[]      = $u;
            }
        }
        $data[ $key ]['sameAs'] = $merged;

        $existing_awards = isset( $schema['award'] ) ? (array) $schema['award'] : array();
        $merged_awards   = array_values( array_unique( array_filter( array_merge( $awards, $existing_awards ) ) ) );
        $data[ $key ]['award'] = $merged_awards;
    }

    return $data;
}

/**
 * Wyświetla zoptymalizowany wstęp SEO strony Blog (/blog/) nad listą wpisów na pierwszej stronie archiwum.
 */
if ( ! function_exists( 'iz_render_blog_page_intro' ) ) {
    function iz_render_blog_page_intro() {
        if ( ! is_home() || is_paged() ) {
            return;
        }
        $blog_page_id = (int) get_option( 'page_for_posts' );
        if ( $blog_page_id <= 0 ) {
            return;
        }
        $blog_page = get_post( $blog_page_id );
        if ( ! $blog_page || trim( (string) $blog_page->post_content ) === '' ) {
            return;
        }
        if ( strpos( (string) $blog_page->post_content, 'wp:query' ) !== false ) {
            return;
        }
        echo '<section class="iz-blog-intro-box">';
        echo apply_filters( 'the_content', (string) $blog_page->post_content );
        echo '</section>';
    }
}

if ( file_exists( CG_FILEPATH . '/inc/iz-product-tabs.php' ) ) {
    require_once CG_FILEPATH . '/inc/iz-product-tabs.php';
}

/**
 * Product SEO fixes: Rank Math JSON-LD, WC structured data, and legacy theme microdata cleanup.
 */
add_filter( 'rank_math/json_ld', 'iz_clean_rank_math_product_json_ld', 999, 2 );
function iz_clean_rank_math_product_json_ld( $data, $jsonld ) {
    if ( ! function_exists( 'is_woocommerce' ) || ! is_woocommerce() || ! is_array( $data ) ) {
        return $data;
    }

    $current_id = get_queried_object_id();
    if ( ! $current_id ) {
        $current_id = (int) get_the_ID();
    }

    foreach ( $data as $key => $schema ) {
        if ( ! is_array( $schema ) ) {
            continue;
        }
        $type    = isset( $schema['@type'] ) ? $schema['@type'] : '';
        $is_prod = ( $type === 'Product' || ( is_array( $type ) && in_array( 'Product', $type, true ) ) );

        if ( ! $is_prod ) {
            continue;
        }

        if ( ! is_product() ) {
            unset( $data[ $key ] );
            continue;
        }

        if ( (int) $current_id === 71377 ) {
            $data[ $key ]['name'] = 'Inne wydruki – druk na zamówienie | iZebra.pl';
            if ( empty( $data[ $key ]['description'] ) ) {
                $data[ $key ]['description'] = 'Inne wydruki i zlecenia niestandardowe oraz szybkie rozliczenie projektów poligraficznych online w drukarni iZebra.pl.';
            }
            if ( empty( $data[ $key ]['sku'] ) ) {
                $data[ $key ]['sku'] = 'IZ-71377';
            }
        } elseif ( empty( $schema['name'] ) ) {
            $title_fallback       = get_the_title( $current_id );
            $data[ $key ]['name'] = $title_fallback ? wp_strip_all_tags( $title_fallback ) : 'Produkt poligraficzny | iZebra.pl';
        }

        if ( empty( $data[ $key ]['brand'] ) ) {
            $data[ $key ]['brand'] = array(
                '@type' => 'Brand',
                'name'  => 'iZebra.pl',
            );
        }

        if ( isset( $data[ $key ]['aggregateRating'] ) && ( empty( $data[ $key ]['aggregateRating']['ratingValue'] ) || (float) $data[ $key ]['aggregateRating']['ratingValue'] <= 0 ) ) {
            unset( $data[ $key ]['aggregateRating'] );
        }

        if ( empty( $data[ $key ]['image'] ) ) {
            $img_url = get_the_post_thumbnail_url( $current_id, 'full' );
            if ( ! $img_url ) {
                $custom_logo_id = get_theme_mod( 'custom_logo' );
                $img_url        = $custom_logo_id ? wp_get_attachment_image_url( $custom_logo_id, 'full' ) : 'https://izebra.pl/wp-content/uploads/2026/11/izebra.png';
            }
            $data[ $key ]['image'] = $img_url;
        }

        $product_url = get_permalink( $current_id );
        $normalize_offer = function( &$offer ) use ( $product_url, $current_id ) {
            if ( ! is_array( $offer ) ) {
                return;
            }
            if ( empty( $offer['@type'] ) ) {
                $offer['@type'] = 'Offer';
            }
            if ( empty( $offer['url'] ) && $product_url ) {
                $offer['url'] = $product_url;
            }
            if ( empty( $offer['priceCurrency'] ) ) {
                $offer['priceCurrency'] = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'PLN';
            }
            if ( ! isset( $offer['price'] ) || $offer['price'] === '' ) {
                $offer['price'] = '0.00';
            } elseif ( is_scalar( $offer['price'] ) ) {
                $clean = preg_replace( '/[^0-9.,]/', '', (string) $offer['price'] );
                $clean = str_replace( ',', '.', $clean );
                if ( is_numeric( $clean ) ) {
                    $offer['price'] = number_format( (float) $clean, 2, '.', '' );
                }
            }
            if ( empty( $offer['availability'] ) ) {
                $offer['availability'] = 'https://schema.org/InStock';
            } else {
                $offer['availability'] = str_replace( 'http://schema.org/', 'https://schema.org/', (string) $offer['availability'] );
            }
            if ( empty( $offer['itemCondition'] ) || $offer['itemCondition'] === 'NewCondition' ) {
                $offer['itemCondition'] = 'https://schema.org/NewCondition';
            }
            if ( empty( $offer['priceValidUntil'] ) ) {
                $offer['priceValidUntil'] = '2027-12-31';
            }
            if ( (int) $current_id === 71377 && empty( $offer['seller'] ) ) {
                $offer['seller'] = array(
                    '@type' => 'Organization',
                    'name'  => 'Drukarnia iZebra.pl',
                    'url'   => home_url( '/' ),
                );
            }
        };

        if ( empty( $data[ $key ]['offers'] ) || ! is_array( $data[ $key ]['offers'] ) ) {
            $data[ $key ]['offers'] = array(
                '@type'           => 'Offer',
                'price'           => '0.00',
                'priceCurrency'   => 'PLN',
                'priceValidUntil' => '2027-12-31',
                'availability'    => 'https://schema.org/InStock',
                'itemCondition'   => 'https://schema.org/NewCondition',
                'url'             => $product_url ? $product_url : home_url( '/produkt/inne-wydruki/' ),
            );
        }

        if ( isset( $data[ $key ]['offers'][0] ) && is_array( $data[ $key ]['offers'][0] ) ) {
            foreach ( $data[ $key ]['offers'] as &$single_offer ) {
                $normalize_offer( $single_offer );
            }
            unset( $single_offer );
        } else {
            $normalize_offer( $data[ $key ]['offers'] );
        }
    }

    return $data;
}

add_filter( 'woocommerce_structured_data_product', 'iz_fix_wc_structured_data_product', 999, 2 );
function iz_fix_wc_structured_data_product( $markup, $product ) {
    if ( ! is_array( $markup ) ) {
        return $markup;
    }

    $product_id = ( is_object( $product ) && method_exists( $product, 'get_id' ) ) ? (int) $product->get_id() : (int) get_the_ID();

    if ( $product_id === 71377 ) {
        $markup['name'] = 'Inne wydruki – druk na zamówienie | iZebra.pl';
        if ( empty( $markup['sku'] ) ) {
            $markup['sku'] = 'IZ-71377';
        }
    } elseif ( empty( $markup['name'] ) && is_object( $product ) && method_exists( $product, 'get_name' ) ) {
        $markup['name'] = $product->get_name();
    }

    if ( empty( $markup['brand'] ) ) {
        $markup['brand'] = array(
            '@type' => 'Brand',
            'name'  => 'iZebra.pl',
        );
    }

    if ( empty( $markup['image'] ) && is_object( $product ) && method_exists( $product, 'get_image_id' ) ) {
        $img_id          = $product->get_image_id();
        $markup['image'] = $img_id ? wp_get_attachment_image_url( $img_id, 'full' ) : home_url( '/' );
    }

    if ( isset( $markup['aggregateRating'] ) && ( empty( $markup['aggregateRating']['ratingValue'] ) || (float) $markup['aggregateRating']['ratingValue'] <= 0 ) ) {
        unset( $markup['aggregateRating'] );
    }

    if ( isset( $markup['offers'] ) && is_array( $markup['offers'] ) ) {
        $format_offer_prices = function( &$offer ) use ( $product_id ) {
            if ( ! is_array( $offer ) ) {
                return;
            }
            if ( empty( $offer['@type'] ) ) {
                $offer['@type'] = 'Offer';
            }
            if ( empty( $offer['priceCurrency'] ) ) {
                $offer['priceCurrency'] = 'PLN';
            }
            if ( empty( $offer['availability'] ) ) {
                $offer['availability'] = 'https://schema.org/InStock';
            }
            if ( empty( $offer['url'] ) && $product_id > 0 ) {
                $offer['url'] = get_permalink( $product_id );
            }
            foreach ( array( 'price', 'lowPrice', 'highPrice' ) as $price_key ) {
                if ( isset( $offer[ $price_key ] ) && is_scalar( $offer[ $price_key ] ) ) {
                    $clean = preg_replace( '/[^0-9.,]/', '', (string) $offer[ $price_key ] );
                    $clean = str_replace( ',', '.', $clean );
                    if ( is_numeric( $clean ) ) {
                        $offer[ $price_key ] = number_format( (float) $clean, 2, '.', '' );
                    }
                }
            }
        };

        if ( isset( $markup['offers'][0] ) && is_array( $markup['offers'][0] ) ) {
            foreach ( $markup['offers'] as &$single_offer ) {
                $format_offer_prices( $single_offer );
            }
            unset( $single_offer );
        } else {
            $format_offer_prices( $markup['offers'] );
        }
    }

    return $markup;
}

add_action( 'template_redirect', 'iz_strip_legacy_product_microdata' );
function iz_strip_legacy_product_microdata() {
    if ( is_admin() || ! function_exists( 'is_product' ) || ! is_product() ) {
        return;
    }
    ob_start( function( $html ) {
        $html = preg_replace( '/\s+itemtype=["\']https?:\/\/schema\.org\/(?:Product|Offer|AggregateRating|Rating|Review)["\']/i', '', $html );
        $html = preg_replace( '/\s+itemprop=["\'][a-zA-Z0-9_-]+["\']/i', '', $html );
        $html = preg_replace( '/(<div\b[^>]*?)\s+itemscope(?=\s|>|\/)/i', '$1', $html );
        return $html;
    } );
}

/**
 * Frontend UI scripts: mobile header cart/hamburger, shipping columns (without innerHTML wipe),
 * checkout fields/labels, TM EPO upload indicator, and MetaSlider #90316 lightbox.
 */
add_action( 'wp_footer', 'iz_enqueue_frontend_ui_scripts', 99999 );
function iz_enqueue_frontend_ui_scripts() {
    if ( is_admin() ) {
        return;
    }
    $cart_url = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/koszyk/' );
    $is_cart_or_checkout = ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() );
    $is_checkout_page    = function_exists( 'is_checkout' ) && is_checkout();
    $is_product_page     = function_exists( 'is_product' ) && is_product();
    ?>
    <script>
    (function() {
      function fixMobileHeaderElements() {
        var btn = document.getElementById('iz-fixed-mobile-cart');
        if (!btn) {
          btn = document.createElement('a');
          btn.id = 'iz-fixed-mobile-cart';
          btn.href = <?php echo wp_json_encode( esc_url( $cart_url ) ); ?>;
          btn.setAttribute('aria-label', 'Koszyk');
          btn.innerHTML = '<svg viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg><span class="iz-cart-badge">0</span>';
          document.body.appendChild(btn);
        }

        var countEl = document.querySelector('.cg-cart-count, .cart-contents-count, .cart-wrap .count');
        var badge = btn.querySelector('.iz-cart-badge');
        if (countEl && badge) {
          badge.textContent = countEl.textContent.trim() || '0';
        }

        if (window.innerWidth > 1100) return;

        var burgers = document.querySelectorAll('.meanmenu-reveal');
        var visibleCount = 0;

        burgers.forEach(function(b) {
          var parent = b.offsetParent || b.parentElement;
          if (!parent || parent.offsetWidth === 0) return;

          visibleCount++;
          if (visibleCount > 1) {
            b.style.setProperty('display', 'none', 'important');
            return;
          }

          var parentRect = parent.getBoundingClientRect();
          var gapRight = document.documentElement.clientWidth - parentRect.right;
          var targetRight = Math.round(12 - gapRight);

          b.style.setProperty('right', targetRight + 'px', 'important');
          b.style.setProperty('left', 'auto', 'important');
          b.style.setProperty('top', '12px', 'important');
        });
      }

      document.addEventListener('DOMContentLoaded', fixMobileHeaderElements);
      window.addEventListener('load', fixMobileHeaderElements);
      window.addEventListener('resize', fixMobileHeaderElements);
      setTimeout(fixMobileHeaderElements, 300);
      setTimeout(fixMobileHeaderElements, 800);

      if (typeof jQuery !== 'undefined') {
        jQuery(document.body).on('wc_fragments_refreshed wc_fragments_loaded added_to_cart removed_from_cart updated_wc_div', fixMobileHeaderElements);
      }

      /* MetaSlider #90316 + Lightbox */
      if (!window._izProjektyLightboxBound) {
        window._izProjektyLightboxBound = true;
        var currentIdx = 0;
        var paused = false;

        function getSlides() {
          return Array.prototype.slice.call(document.querySelectorAll('#metaslider_container_90316 ul.slides > li:not(.clone)'));
        }

        function getFullSrc(slide) {
          var img = slide ? slide.querySelector('img') : null;
          if (!img) return '';
          var src = img.getAttribute('data-full-url') || img.getAttribute('data-src') || img.currentSrc || img.src || '';
          return src.replace(/-\d+x\d+(?=\.[a-zA-Z]{3,4}(?:\?|$))/, '');
        }

        function ensureLightbox() {
          var lb = document.getElementById('iz-lightbox');
          if (!lb) {
            lb = document.createElement('div');
            lb.id = 'iz-lightbox';
            lb.innerHTML = '<button type="button" id="iz-lb-close">&#10005;</button><button type="button" id="iz-lb-prev" class="iz-lb-nav">&#8249;</button><img id="iz-lb-img" src="" alt=""><button type="button" id="iz-lb-next" class="iz-lb-nav">&#8250;</button>';
            document.body.appendChild(lb);
          }
          return lb;
        }

        function openLightbox(idx) {
          var slides = getSlides();
          if (!slides.length) return;
          var lb = ensureLightbox();
          var lbImg = document.getElementById('iz-lb-img');
          currentIdx = (idx + slides.length) % slides.length;
          lbImg.src = getFullSrc(slides[currentIdx]);
          lb.classList.add('is-open');
          paused = true;
        }

        function closeLightbox() {
          var lb = document.getElementById('iz-lightbox');
          if (lb) lb.classList.remove('is-open');
          paused = false;
        }

        document.addEventListener('click', function(e) {
          if (e.target && e.target.id === 'iz-lb-close') { closeLightbox(); return; }
          if (e.target && e.target.id === 'iz-lb-prev') { e.stopPropagation(); openLightbox(currentIdx - 1); return; }
          if (e.target && e.target.id === 'iz-lb-next') { e.stopPropagation(); openLightbox(currentIdx + 1); return; }
          if (e.target && e.target.id === 'iz-lightbox') { closeLightbox(); return; }

          var clickedSlide = e.target.closest ? e.target.closest('#metaslider_container_90316 ul.slides > li:not(.clone)') : null;
          if (clickedSlide) {
            e.preventDefault();
            e.stopPropagation();
            var slides = getSlides();
            var idx = slides.indexOf(clickedSlide);
            if (idx !== -1) openLightbox(idx);
          }
        }, true);

        document.addEventListener('keydown', function(e) {
          var lb = document.getElementById('iz-lightbox');
          if (!lb || !lb.classList.contains('is-open')) return;
          if (e.key === 'Escape') closeLightbox();
          if (e.key === 'ArrowLeft') openLightbox(currentIdx - 1);
          if (e.key === 'ArrowRight') openLightbox(currentIdx + 1);
        });

        function initProjektyCarousel() {
          var box = document.getElementById('metaslider_container_90316');
          if (!box || box.dataset.izReady === '1') return;
          var track = box.querySelector('ul.slides');
          if (!track) return;
          box.dataset.izReady = '1';

          var clones = track.querySelectorAll('li.clone');
          for (var i = 0; i < clones.length; i++) { clones[i].remove(); }

          function slideStep(dir) {
            var firstSlide = track.querySelector('li');
            var step = firstSlide ? (firstSlide.offsetWidth + 16) * (window.innerWidth <= 768 ? 2 : 4) : track.clientWidth;
            if (dir > 0) {
              if (track.scrollLeft + track.clientWidth >= track.scrollWidth - 15) {
                track.scrollTo({ left: 0, behavior: 'smooth' });
              } else {
                track.scrollBy({ left: step, behavior: 'smooth' });
              }
            } else {
              if (track.scrollLeft <= 15) {
                track.scrollTo({ left: track.scrollWidth, behavior: 'smooth' });
              } else {
                track.scrollBy({ left: -step, behavior: 'smooth' });
              }
            }
          }

          var prev = document.createElement('button');
          prev.type = 'button';
          prev.className = 'iz-ms-arrow iz-ms-prev';
          prev.innerHTML = '&#8249;';
          prev.addEventListener('click', function(e) { e.preventDefault(); e.stopPropagation(); slideStep(-1); });

          var next = document.createElement('button');
          next.type = 'button';
          next.className = 'iz-ms-arrow iz-ms-next';
          next.innerHTML = '&#8250;';
          next.addEventListener('click', function(e) { e.preventDefault(); e.stopPropagation(); slideStep(1); });

          box.appendChild(prev);
          box.appendChild(next);

          box.addEventListener('mouseenter', function() { paused = true; });
          box.addEventListener('mouseleave', function() {
            var lb = document.getElementById('iz-lightbox');
            if (!lb || !lb.classList.contains('is-open')) paused = false;
          });
          setInterval(function() { if (!paused) slideStep(1); }, 3500);
        }

        document.addEventListener('DOMContentLoaded', initProjektyCarousel);
        window.addEventListener('load', initProjektyCarousel);
        setTimeout(initProjektyCarousel, 800);
      }

      <?php if ( $is_cart_or_checkout ) : ?>
      /* Koszyk i Kasa: ułożenie metod wysyłki w kolumnach flex bez kasowania kontrolek InPost */
      function buildIdenticalShippingColumns() {
        document.querySelectorAll('ul#shipping_method li').forEach(function(li) {
          if (li.querySelector('.izebra-col-icon') || li.querySelector('.izebra-col-label')) return;
          var icon = li.querySelector('.izebra-shipping-icon svg') || li.querySelector('.inpost_pl-shipping-method-meta-wrap img') || li.querySelector('.izebra-shipping-icon') || li.querySelector('img');
          var radio = li.querySelector('input[type="radio"]');
          var label = li.querySelector('label');
          if (icon && label) {
            var c1 = document.createElement('span'); c1.className = 'izebra-col-icon';
            var c2 = radio ? document.createElement('span') : null;
            if (c2) c2.className = 'izebra-col-radio';
            var c3 = document.createElement('span'); c3.className = 'izebra-col-label';

            var oldIconWrap = li.querySelector('.izebra-shipping-icon');
            var inpostWrap = li.querySelector('.inpost_pl-shipping-method-meta-wrap');
            var deliveryTerms = li.querySelector('.inpost_pl_shipping_meta');

            c1.appendChild(icon);
            if (c2 && radio) {
              c2.appendChild(radio);
            }
            c3.appendChild(label);

            if (deliveryTerms && deliveryTerms.textContent.trim() !== '') {
              c3.appendChild(deliveryTerms);
            }

            if (oldIconWrap && oldIconWrap.children.length === 0 && oldIconWrap.textContent.trim() === '') {
              oldIconWrap.remove();
            }
            if (inpostWrap && inpostWrap.querySelectorAll('input, button, a, select').length === 0 && inpostWrap.textContent.trim() === '') {
              inpostWrap.remove();
            }

            var extraNodes = Array.prototype.slice.call(li.children);
            extraNodes.forEach(function(node) {
              if (node !== c1 && node !== c2 && node !== c3) {
                c3.appendChild(node);
              }
            });

            li.insertBefore(c3, li.firstChild);
            if (c2) {
              li.insertBefore(c2, c3);
              li.insertBefore(c1, c2);
            } else {
              li.insertBefore(c1, c3);
            }
          }
        });
      }

      document.addEventListener('DOMContentLoaded', buildIdenticalShippingColumns);
      window.addEventListener('load', buildIdenticalShippingColumns);
      if (typeof jQuery !== 'undefined') {
        jQuery(document.body).on('updated_checkout updated_shipping_method updated_wc_div updated_cart_totals', buildIdenticalShippingColumns);
      }
      <?php endif; ?>

      <?php if ( $is_checkout_page ) : ?>
      /* Strona zamówienia: etykiety, ukrycie uwag i przełącznik tworzenia konta */
      function initCreateAccountToggle() {
        var createAccCheckbox = document.querySelector('#createaccount');
        var createAccBox = document.querySelector('div.create-account');

        function toggleCreateAccount() {
          if (!createAccCheckbox || !createAccBox) return;
          createAccBox.style.setProperty('display', createAccCheckbox.checked ? 'block' : 'none', 'important');
        }

        if (createAccCheckbox && createAccBox) {
          toggleCreateAccount();
          createAccCheckbox.onchange = toggleCreateAccount;
        }
      }

      function updateCheckoutLabels() {
        var headings = document.querySelectorAll('.woocommerce-checkout h3');
        for (var h = 0; h < headings.length; h++) {
          var hText = headings[h].textContent.trim();
          if (hText === 'Dane płatności' || hText === 'Dane płatnika') {
            headings[h].textContent = 'Dane zamawiającego / adres dostawy';
          }
        }

        var billingCompany = document.querySelector('#billing_company_field > label');
        if (billingCompany && billingCompany.textContent.indexOf('Nazwa firmy / NIP') === -1) {
          billingCompany.textContent = 'Nazwa firmy / NIP / dane do faktury';
        }

        var shippingLabels = document.querySelectorAll('.woocommerce-shipping-fields .form-row > label');
        for (var i = 0; i < shippingLabels.length; i++) {
          var lbl = shippingLabels[i];
          var text = lbl.textContent.replace('*', '').trim();
          var hasRequired = lbl.querySelector('.required') !== null;

          if (text === 'Nazwa firmy' || text === 'Nazwa firmy (opcjonalnie)') {
            lbl.innerHTML = 'Imię i nazwisko / Firma' + (hasRequired ? ' <span class="required">*</span>' : '');
          } else if (text === 'NIP' || text === 'NIP (opcjonalnie)') {
            lbl.innerHTML = 'Numer kontaktowy dla kuriera' + (hasRequired ? ' <span class="required">*</span>' : '');
          }
        }

        var commentsField = document.querySelector('#order_comments, textarea[name="order_comments"]');
        if (commentsField) {
          var row = commentsField.closest('.form-row, p, .woocommerce-additional-fields');
          if (row) {
            row.style.setProperty('display', 'none', 'important');
          }
        }

        var shipAddr1Label = document.querySelector('#shipping_address_1_field > label');
        if (shipAddr1Label) {
          shipAddr1Label.innerHTML = 'Adres dostawy&nbsp;<abbr class="required" title="wymagane">*</abbr>';
        }
        var shipAddr1 = document.querySelector('#shipping_address_1');
        if (shipAddr1) {
          shipAddr1.setAttribute('placeholder', 'Ulica, numer domu / lokalu');
        }
        var shipAddr2Field = document.querySelector('#shipping_address_2_field');
        if (shipAddr2Field) {
          shipAddr2Field.classList.add('validate-required');
        }
        var shipAddr2 = document.querySelector('#shipping_address_2');
        if (shipAddr2) {
          shipAddr2.setAttribute('placeholder', 'Kod pocztowy i miejscowość (np. 00-001 Warszawa)');
          shipAddr2.setAttribute('required', 'required');
          shipAddr2.setAttribute('aria-required', 'true');
        }
      }

      function expandInpostParcelRow() {
        var parcelRows = document.querySelectorAll('table.woocommerce-checkout-review-order-table tr.easypack-parcel-machine');
        for (var p = 0; p < parcelRows.length; p++) {
          var row = parcelRows[p];
          var th = row.querySelector('th.easypack-parcel-machine-label');
          var td = row.querySelector('td.easypack-parcel-machine-select');
          if (th && th.textContent.trim() === '') {
            th.style.setProperty('display', 'none', 'important');
          }
          if (td) {
            td.setAttribute('colspan', '2');
          }
        }
      }

      function runCheckoutUI() {
        if (!document.body || !document.body.classList.contains('woocommerce-checkout')) return;
        initCreateAccountToggle();
        updateCheckoutLabels();
        expandInpostParcelRow();
      }

      document.addEventListener('DOMContentLoaded', runCheckoutUI);
      window.addEventListener('load', runCheckoutUI);
      if (typeof jQuery !== 'undefined') {
        jQuery(document.body).on('updated_checkout init_checkout country_to_state_changed', runCheckoutUI);
      }
      <?php endif; ?>

      <?php if ( $is_product_page ) : ?>
      /* Karta produktu: wskaźnik "100%" po wybraniu pliku oraz pewne przeliczenie sumy TM EPO na mobile/dotyku */
      document.addEventListener('change', function(e) {
        if (e.target && e.target.matches('.tm-extra-product-options .cpf-type-upload input[type="file"]')) {
          var box = e.target.closest('.cpf-type-upload');
          if (box) {
            box.classList.toggle('izebra-has-file', !!(e.target.files && e.target.files.length > 0));
          }
        }
      });

      var epoRecalcTimer = null;
      function triggerEpoTotalsRecalc(targetEl) {
        if (typeof jQuery === 'undefined') return;
        var $ = jQuery;
        var $form = targetEl ? $(targetEl).closest('form.cart') : $('form.cart').first();
        if (!$form.length) $form = $('form.cart').first();
        if (!$form.length) return;

        var $totals = $form.find('.tc-epo-totals, .tm-epo-totals');
        $form.find('.tm-totals-form-main').removeClass('hidden tm-hidden');
        $totals
          .removeClass('hidden tm-hidden')
          .attr('data-tm-epo-final-total-box', 'enable')
          .attr('data-tm-epo-show-final-total', 'show')
          .data('tm-epo-final-total-box', 'enable')
          .data('tm-epo-show-final-total', 'show');

        clearTimeout(epoRecalcTimer);
        epoRecalcTimer = setTimeout(function() {
          $form.trigger({ type: 'tm-epo-update' });
          if (typeof izEpoNormalizeTotalsDecimals === 'function') {
            izEpoNormalizeTotalsDecimals($form[0]);
            setTimeout(function() { izEpoNormalizeTotalsDecimals($form[0]); }, 40);
          }
        }, 30);
      }

      document.addEventListener('DOMContentLoaded', function() {
        setTimeout(function() { triggerEpoTotalsRecalc(); }, 200);
      });
      window.addEventListener('load', function() {
        setTimeout(function() { triggerEpoTotalsRecalc(); }, 150);
      });

      document.addEventListener('change', function(e) {
        if (!e.target) return;
        if (e.target.closest && e.target.closest('.cpf-type-textarea, .cpf-type-textfield')) return;
        if (e.target.matches('.tm-extra-product-options .tm-epo-field, form.cart .variations select, form.cart input.qty')) {
          triggerEpoTotalsRecalc(e.target);
        }
      }, true);

      document.addEventListener('click', function(e) {
        var wrap = e.target && e.target.closest ? e.target.closest('.tm-extra-product-options li.tmcp-field-wrap label, .tm-extra-product-options input.tmcp-radio, .tm-extra-product-options input.tmcp-checkbox') : null;
        if (!wrap) return;
        var li = wrap.closest('li.tmcp-field-wrap');
        var input = li ? li.querySelector('input.tmcp-radio, input.tmcp-checkbox') : null;
        if (input) {
          setTimeout(function() {
            if (typeof jQuery !== 'undefined') {
              jQuery(input).trigger('change.cpf');
            }
            triggerEpoTotalsRecalc(input);
          }, 25);
        }
      }, true);

      /* Karta produktu: pole „Dodaj dane/informacje do projektu” jako elastyczna textarea z auto-powiększaniem */
      function izAutoGrowProjectTextarea(el) {
        if (!el || el.tagName !== 'TEXTAREA') return;
        el.style.height = 'auto';
        el.style.height = Math.max(96, el.scrollHeight || 96) + 'px';
      }

      function izSetupProjectTextareas() {
        /* Jeśli na którymś produkcie pole „Dodaj dane do projektu” zostało wyrenderowane jako jednoliniowy <input>, zamień na <textarea> z tą samą nazwą */
        document.querySelectorAll('.tm-extra-product-options .cpf-element').forEach(function(block) {
          var lbl = block.querySelector('.tm-epo-element-label, .tc-epo-element-label-text');
          var lblTxt = lbl ? lbl.textContent : '';
          if (/dodaj\s+(dane|informacje).*projekt/i.test(lblTxt)) {
            var singleInput = block.querySelector('input[type="text"].tm-epo-field');
            if (singleInput && singleInput.name) {
              var ta = document.createElement('textarea');
              for (var i = 0; i < singleInput.attributes.length; i++) {
                var attr = singleInput.attributes[i];
                if (attr.name !== 'type' && attr.name !== 'value') {
                  ta.setAttribute(attr.name, attr.value);
                }
              }
              ta.className = (ta.className + ' tmcp-textarea iz-project-notes-textarea').trim();
              ta.setAttribute('rows', '4');
              ta.value = singleInput.value || '';
              singleInput.parentNode.replaceChild(ta, singleInput);
            }
          }
        });

        document.querySelectorAll('form.cart .tm-extra-product-options textarea.tmcp-textarea, form.cart textarea[id^="tmcp_textarea_"]').forEach(function(ta) {
          ta.classList.add('iz-project-notes-textarea');
          if (!ta.getAttribute('placeholder')) {
            ta.setAttribute('placeholder', 'Wpisz dane do projektu (np. treść wizytówki, wymiary, uwagi do druku)...');
          }
          if (!ta.dataset.izAutogrowBound) {
            ta.dataset.izAutogrowBound = '1';
            ta.addEventListener('input', function() {
              izAutoGrowProjectTextarea(this);
            });
            ta.addEventListener('change', function() {
              izAutoGrowProjectTextarea(this);
            });
            if (ta.value && ta.value.length > 0) {
              izAutoGrowProjectTextarea(ta);
            }
          }
        });
      }

      document.addEventListener('DOMContentLoaded', izSetupProjectTextareas);
      window.addEventListener('load', izSetupProjectTextareas);
      setTimeout(izSetupProjectTextareas, 250);
      if (typeof jQuery !== 'undefined') {
        jQuery(document.body).on('tm-epo-update', izSetupProjectTextareas);
      }

      if (typeof jQuery !== 'undefined') {
        jQuery(document.body).on('found_variation woocommerce_variation_has_changed show_variation', 'form.cart', function() {
          triggerEpoTotalsRecalc(this);
        });
      }

      /*
       * Karta produktu: czerwone listy rozwijane dla "Zaokrąglenie rogów" i "Projekt graficzny".
       * Warstwa wyłącznie wizualna: oryginalne radio TM EPO zostają w DOM (ukryte wizualnie, nadal
       * "widoczne" dla jQuery i walidacji), a wybór w <select> klika odpowiadający radio button,
       * więc ceny, suma "Razem do zapłaty" i koszyk liczą się dokładnie tak jak dotychczas.
       * Select nie ma atrybutu name (nie jest wysyłany) i nie leży w table.variations (WooCommerce go nie czyta).
       */
      var IZ_EPO_PROXY_DEFS = [
        { key: 'rounding', match: /zaokr[aą]glen/i },
        { key: 'design', match: /projekt\s+graficzn/i }
      ];
      var izEpoSyncTimer = null;
      var izEpoObserved = [];

      function izEpoElementLabelText(el) {
        var lbl = el.querySelector('.tm-epo-element-label .tc-epo-element-label-text') || el.querySelector('.tm-epo-element-label');
        return lbl ? lbl.textContent.replace(/\*/g, '').replace(/\s+/g, ' ').trim() : '';
      }

      function izEpoRadios(el) {
        return Array.prototype.slice.call(el.querySelectorAll('li.tmcp-field-wrap input.tmcp-radio'));
      }

      function izEpoFindTargets(form) {
        var found = {};
        var els = form.querySelectorAll('.tm-extra-product-options .cpf-element.cpf-type-radio');
        Array.prototype.forEach.call(els, function(el) {
          if (!izEpoRadios(el).length) return;
          var text = izEpoElementLabelText(el);
          IZ_EPO_PROXY_DEFS.forEach(function(def) {
            if (!found[def.key] && def.match.test(text)) {
              found[def.key] = { el: el, label: text };
            }
          });
        });
        return found;
      }

      var izEpoTotalsObserved = [];

      function izEpoParseMoney(str) {
        if (!str) return NaN;
        var cleaned = String(str).replace(/\s+/g, '').replace(/[^0-9,.\-]/g, '');
        if (!cleaned) return NaN;
        if (cleaned.indexOf(',') !== -1 && cleaned.indexOf('.') !== -1) {
          if (cleaned.lastIndexOf(',') > cleaned.lastIndexOf('.')) {
            cleaned = cleaned.replace(/\./g, '').replace(',', '.');
          } else {
            cleaned = cleaned.replace(/,/g, '');
          }
        } else {
          cleaned = cleaned.replace(',', '.');
        }
        return parseFloat(cleaned);
      }

      function izEpoGetVariationBasePrice(form) {
        if (typeof form._izVariationPrice === 'number' && !isNaN(form._izVariationPrice)) {
          return form._izVariationPrice;
        }
        var varIdEl = form.querySelector('input.variation_id');
        var varId = varIdEl ? parseInt(varIdEl.value, 10) : 0;
        var varsJson = form.getAttribute('data-product_variations');
        if (varId > 0 && varsJson && varsJson !== 'false') {
          try {
            var vars = JSON.parse(varsJson);
            if (Array.isArray(vars)) {
              for (var i = 0; i < vars.length; i++) {
                if (parseInt(vars[i].variation_id, 10) === varId && typeof vars[i].display_price !== 'undefined') {
                  var dp = parseFloat(vars[i].display_price);
                  if (!isNaN(dp)) return dp;
                }
              }
            }
          } catch (err) {}
        }
        var priceEl = form.querySelector('.single_variation_wrap .woocommerce-variation-price .price ins .amount, .single_variation_wrap .woocommerce-variation-price .price .amount, .single_variation_wrap .price ins .amount, .single_variation_wrap .price .amount');
        if (priceEl) {
          var parsed = izEpoParseMoney(priceEl.textContent);
          if (!isNaN(parsed)) return parsed;
        }
        var cpfBase = form.querySelector('input.cpf-product-price');
        if (cpfBase && cpfBase.value !== '') {
          var cp = parseFloat(String(cpfBase.value).replace(',', '.'));
          if (!isNaN(cp)) return cp;
        }
        return NaN;
      }

      function izEpoUpdateCustomTotal(form) {
        if (!form) return;
        var amountEl = form.querySelector('.iz-custom-total-row .iz-custom-total-amount');
        if (!amountEl) return;

        var basePrice = izEpoGetVariationBasePrice(form);
        var optionsSum = 0;
        Array.prototype.forEach.call(form.querySelectorAll('.iz-epo-selects select.iz-epo-select'), function(sel) {
          var tr = sel.closest('tr');
          if (!tr || tr.style.display === 'none') return;
          if (sel.value === '') return;
          var radio = izEpoRadios(sel._izEpoEl)[parseInt(sel.value, 10)];
          if (radio && !radio.disabled) {
            optionsSum += izEpoRadioPrice(radio);
          }
        });

        var qtyEl = form.querySelector('input.qty');
        var qty = qtyEl ? parseFloat(String(qtyEl.value).replace(',', '.')) : 1;
        if (isNaN(qty) || qty <= 0) qty = 1;

        var total = (isNaN(basePrice) ? 0 : basePrice + optionsSum) * qty;
        if (isNaN(total) || total < 0) total = 0;
        amountEl.textContent = total.toFixed(2) + ' zł';
      }

      function izEpoNormalizeTotalsDecimals(scope) {
        var root = scope || document;
        var amounts = root.querySelectorAll('.tm-extra-product-options-totals .price.amount, .tm-extra-product-options-totals .amount');
        Array.prototype.forEach.call(amounts, function(el) {
          var walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT, null, false);
          var node;
          while ((node = walker.nextNode())) {
            if (/\d,\d{2}/.test(node.nodeValue)) {
              node.nodeValue = node.nodeValue.replace(/(\d),(\d{2})/g, '$1.$2');
            }
          }
        });
      }

      function izEpoObserveTotals(form) {
        if (typeof MutationObserver === 'undefined') return;
        form.querySelectorAll('.tm-extra-product-options-totals, .tc-epo-totals').forEach(function(node) {
          if (izEpoTotalsObserved.indexOf(node) !== -1) return;
          izEpoTotalsObserved.push(node);
          new MutationObserver(function() {
            izEpoNormalizeTotalsDecimals(node);
          }).observe(node, { subtree: true, childList: true, characterData: true });
        });
        izEpoNormalizeTotalsDecimals(form);
      }

      function izEpoRadioPrice(radio) {
        var li = radio.closest('li.tmcp-field-wrap');
        var pw = li ? li.querySelector('.tc-price-wrap') : null;
        var num = NaN;
        if (pw) {
          var p = pw.textContent.replace(/\s+/g, ' ').trim();
          if (p) {
            num = parseFloat(p.replace(/[^0-9,.\-]/g, '').replace(',', '.'));
          }
        }
        if (isNaN(num)) {
          var rulesAttr = radio.getAttribute('data-rules') || radio.getAttribute('data-original-rules');
          if (rulesAttr) {
            try {
              var parsed = JSON.parse(rulesAttr);
              if (Array.isArray(parsed) && parsed.length > 0 && parsed[0] !== '') {
                num = parseFloat(String(parsed[0]).replace(',', '.'));
              }
            } catch (err) {}
          }
        }
        return isNaN(num) ? 0 : num;
      }

      function izEpoFindCheapestRadioIndex(radios) {
        var bestIdx = -1;
        var bestPrice = Infinity;
        radios.forEach(function(r, i) {
          var li = r.closest('li.tmcp-field-wrap');
          if (r.disabled || (li && (li.classList.contains('tc-hidden') || li.classList.contains('tc-has-force-disabled')))) {
            return;
          }
          var price = izEpoRadioPrice(r);
          if (price < bestPrice) {
            bestPrice = price;
            bestIdx = i;
          }
        });
        return bestIdx;
      }

      function izEpoApplyRadio(radio) {
        if (!radio || radio.disabled) return;
        if (!radio.checked) {
          var changed = false;
          var onChange = function() { changed = true; };
          radio.addEventListener('change', onChange);
          radio.click();
          radio.removeEventListener('change', onChange);
          if (!radio.checked) {
            radio.checked = true;
          }
          if (!changed) {
            if (typeof jQuery !== 'undefined') {
              jQuery(radio).trigger('change');
            } else {
              radio.dispatchEvent(new Event('change', { bubbles: true }));
            }
          }
          if (typeof jQuery !== 'undefined') {
            jQuery(radio).trigger('change.cpf');
          }
        }
        triggerEpoTotalsRecalc(radio);
      }

      function izEpoFormatCompactPrice(num) {
        if (isNaN(num)) return '';
        var neg = num < 0;
        var abs = Math.abs(num);
        var valStr = (Math.abs(abs - Math.round(abs)) < 0.001)
          ? String(Math.round(abs))
          : abs.toFixed(2).replace('.', ',');
        if (abs < 0.001) return '(0 zł)';
        return '(' + (neg ? '-' : '+') + valStr + ' zł)';
      }

      function izEpoOptionText(radio) {
        var li = radio.closest('li.tmcp-field-wrap');
        var t = li ? li.querySelector('.tc-label-text') : null;
        var text = t ? t.textContent.replace(/\s+/g, ' ').trim() : '';
        if (!text) {
          text = (radio.value || '').replace(/_\d+$/, '');
        }
        text = text.replace(/(^|\s)graficzn[a-ząćęłńóśźż]*(?=$|[\s,.;:–\-()])/gi, '$1').replace(/\s{2,}/g, ' ').trim();

        var num = izEpoRadioPrice(radio);
        var priceLabel = izEpoFormatCompactPrice(num);
        if (priceLabel && !/\([^)]*z[łl]\s*\)$/i.test(text)) {
          text += ' ' + priceLabel;
        }
        return text;
      }

      function izEpoOnSelectChange(e) {
        var sel = e.currentTarget;
        var el = sel._izEpoEl;
        if (!el || sel.value === '') return;
        sel._izUserPicked = true;
        var radio = izEpoRadios(el)[parseInt(sel.value, 10)];
        if (!radio || radio.disabled) { izEpoScheduleSync(); return; }
        izEpoApplyRadio(radio);
        izEpoScheduleSync();
      }

      function izEpoMoveTooltip(sel) {
        if (sel._izTipDone) return;
        var el = sel._izEpoEl;
        var icon = el.querySelector('.tm-epo-element-label .tm-tooltip');
        if (!icon) { sel._izTipDone = true; return; }
        if (typeof jQuery === 'undefined') return;
        var $icon = jQuery(icon);
        if ($icon.data('tm-has-tm-tip') !== 1) {
          if (typeof jQuery.fn.tcToolTip !== 'function') return;
          try { $icon.tcToolTip(); } catch (err) { return; }
        }
        if ($icon.data('tm-has-tm-tip') !== 1) return;
        var th = sel.closest('tr') ? sel.closest('tr').querySelector('th.label') : null;
        if (!th) return;
        icon.classList.add('iz-epo-tip');
        th.appendChild(icon);
        sel._izTipDone = true;
      }

      function izEpoSyncSelect(sel, allowDefault) {
        var el = sel._izEpoEl;
        var tr = sel.closest('tr');
        if (!el || !tr) return;
        var radios = izEpoRadios(el);
        var wanted = [{ v: '', t: 'Wybierz opcję', d: true }];
        radios.forEach(function(r, i) {
          wanted.push({ v: String(i), t: izEpoOptionText(r), d: !!r.disabled });
        });
        var sig = JSON.stringify(wanted);
        if (sel.getAttribute('data-iz-sig') !== sig) {
          while (sel.firstChild) { sel.removeChild(sel.firstChild); }
          wanted.forEach(function(o) {
            var op = document.createElement('option');
            op.value = o.v;
            op.textContent = o.t;
            if (o.d) op.disabled = true;
            sel.appendChild(op);
          });
          sel.setAttribute('data-iz-sig', sig);
        }

        var off = el.classList.contains('tc-container-disabled') || !!el.closest('.section-disabled, .tc-hidden');
        if (!off && !sel._izApplyingDefault) {
          var cheapestIdx = izEpoFindCheapestRadioIndex(radios);
          var checkedRadio = null;
          var checkedIdxCur = -1;
          radios.forEach(function(r, i) { if (r.checked) { checkedIdxCur = i; checkedRadio = r; } });
          var needCheapest = !sel._izUserPicked && cheapestIdx >= 0 && checkedIdxCur !== cheapestIdx;
          var needFallback = sel._izUserPicked && (!checkedRadio || checkedRadio.disabled) && cheapestIdx >= 0;
          if (allowDefault && (needCheapest || needFallback)) {
            sel._izApplyingDefault = true;
            try {
              izEpoApplyRadio(radios[cheapestIdx]);
            } finally {
              sel._izApplyingDefault = false;
            }
          }
        }

        var checkedIdx = -1;
        radios.forEach(function(r, i) { if (r.checked) checkedIdx = i; });
        var val = checkedIdx >= 0 ? String(checkedIdx) : '';
        if (sel.value !== val) sel.value = val;
        if (sel.options[0]) sel.options[0].hidden = checkedIdx >= 0;

        if (off) { tr.style.setProperty('display', 'none', 'important'); } else { tr.style.removeProperty('display'); }

        var err = el.querySelector('label.tm-error');
        var hasErr = !!(err && err.style.display !== 'none' && err.textContent.trim() !== '');
        tr.classList.toggle('iz-epo-row-error', hasErr);

        izEpoMoveTooltip(sel);
      }

      function izEpoCopyStyles(from, to, props) {
        if (!from || !to) return;
        var cs = window.getComputedStyle(from);
        props.forEach(function(p) {
          var v = cs.getPropertyValue(p);
          if (v) to.style.setProperty(p, v, 'important');
        });
      }

      function izEpoClearProps(el, props) {
        if (!el) return;
        props.forEach(function(p) { el.style.removeProperty(p); });
      }

      function izEpoApplyTextareaPlaceholder(scope) {
        var root = scope || document;
        root.querySelectorAll('.tm-extra-product-options .cpf-type-textarea').forEach(function(wrap) {
          var ta = wrap.querySelector('textarea.tmcp-textarea, textarea');
          if (!ta) return;
          var sec = wrap.closest('.cpf-section');
          var labelEl = wrap.querySelector('.tm-epo-element-label') || (sec ? sec.querySelector('.tm-epo-element-label') : null);
          var rawText = labelEl ? labelEl.textContent : '';
          var cleanText = rawText ? rawText.replace(/\s*\*+\s*$/, '').replace(/\s+/g, ' ').trim() : '';
          var placeholderText = cleanText || 'Dodaj informacje i opis projektu';
          if (labelEl) {
            labelEl.style.setProperty('display', 'none', 'important');
          }
          if (ta.getAttribute('placeholder') !== placeholderText) {
            ta.setAttribute('placeholder', placeholderText);
          }
        });
      }

      function izEpoSyncUploadSpacing(form) {
        var scope = form || document;
        var seen = [];
        scope.querySelectorAll('.tm-extra-product-options .cpf-type-upload').forEach(function(u) {
          var row = u.parentElement;
          if (!row || seen.indexOf(row) !== -1) return;
          seen.push(row);
          var uploads = Array.prototype.filter.call(row.children, function(ch) {
            return ch.classList && ch.classList.contains('cpf-type-upload');
          });
          if (!uploads.length) return;
          var desc = uploads[0].querySelector('.tm-description');
          var descH = desc ? desc.offsetHeight : 0;
          var mb = descH > 0 ? Math.ceil(26 + descH + 8) : 20;
          uploads.forEach(function(boxEl) {
            boxEl.style.setProperty('margin-bottom', mb + 'px', 'important');
          });
        });
      }

      function izEpoSyncLayout(form, box) {
        izEpoApplyTextareaPlaceholder(form);
        izEpoSyncUploadSpacing(form);
        Array.prototype.forEach.call(form.querySelectorAll('table.variations th.label, table.variations td.label'), function(cell) {
          var labelTarget = cell.querySelector('label') || cell;
          if (labelTarget && /^\s*metr[oó]w\s+kwadratowych\s*$/i.test(labelTarget.textContent || '')) {
            labelTarget.textContent = 'Metry kwadratowe';
          }
        });
        var isMobile = window.innerWidth <= 768;
        var isNarrowDesktop = window.innerWidth > 768 && window.innerWidth <= 1200;
        var vRow = form.querySelector('table.variations tbody tr') || form.querySelector('table.variations tr');
        var vLabel = vRow ? vRow.querySelector('th.label, td.label, th') : null;
        var vValue = vRow ? vRow.querySelector('td.value') : null;
        var vLabelText = vLabel ? (vLabel.querySelector('label') || vLabel) : null;
        var vSelect = form.querySelector('table.variations select');
        var boxTable = box.querySelector('table.iz-epo-selects-table');
        var stacked = !isMobile && (isNarrowDesktop || (vLabel ? window.getComputedStyle(vLabel).display === 'block' : false));
        box.classList.toggle('iz-epo-stacked', stacked);

        var cellProps = ['padding-top', 'padding-bottom', 'vertical-align'];
        var textProps = ['font-family', 'font-weight', 'color', 'letter-spacing', 'text-transform'];
        var selectColorProps = ['background-color', 'color',
          'border-top-color', 'border-right-color', 'border-bottom-color', 'border-left-color',
          'border-top-width', 'border-right-width', 'border-bottom-width', 'border-left-width',
          'border-top-style', 'border-right-style', 'border-bottom-style', 'border-left-style',
          'border-top-left-radius', 'border-top-right-radius', 'border-bottom-left-radius', 'border-bottom-right-radius', 'box-shadow'];
        var selectHeightProps = ['height', 'font-family', 'font-weight', 'letter-spacing', 'text-transform'];
        var selectVisible = !!(vSelect && vSelect.offsetWidth > 0);

        if (isMobile || stacked || window.innerWidth <= 1200) {
          if (boxTable) {
            boxTable.style.removeProperty('table-layout');
            boxTable.style.removeProperty('width');
          }
        } else if (boxTable) {
          boxTable.style.setProperty('table-layout', 'fixed', 'important');
          boxTable.style.setProperty('width', '100%', 'important');
        }

        Array.prototype.forEach.call(box.querySelectorAll('tr'), function(tr) {
          var th = tr.querySelector('th.label');
          var td = tr.querySelector('td.value');
          var lab = th ? th.querySelector('label') : null;
          var sel = td ? td.querySelector('select') : null;
          izEpoClearProps(th, ['width', 'padding-left', 'padding-right']);
          izEpoClearProps(td, ['width', 'padding-left', 'padding-right']);
          izEpoClearProps(lab, ['font-size', 'line-height']);
          izEpoClearProps(sel, ['width', 'margin-left', 'font-size', 'line-height', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left']);
          if (isMobile || stacked || window.innerWidth <= 1200) {
            izEpoClearProps(th, cellProps);
            izEpoClearProps(td, cellProps);
            if (isMobile) {
              izEpoClearProps(lab, textProps);
              izEpoClearProps(sel, selectHeightProps);
              if (sel && selectVisible) izEpoCopyStyles(vSelect, sel, selectColorProps);
            } else {
              if (lab && vLabelText) izEpoCopyStyles(vLabelText, lab, textProps);
              if (sel && selectVisible) {
                izEpoCopyStyles(vSelect, sel, selectColorProps.concat(selectHeightProps));
              }
            }
            return;
          }
          if (th && vLabel) izEpoCopyStyles(vLabel, th, cellProps);
          if (td && vValue) izEpoCopyStyles(vValue, td, cellProps);
          if (lab && vLabelText) izEpoCopyStyles(vLabelText, lab, textProps);
          if (sel && selectVisible) {
            izEpoCopyStyles(vSelect, sel, selectColorProps.concat(selectHeightProps));
          }
        });

        if (window.innerWidth > 1200 && !stacked && boxTable && selectVisible) {
          var vRect = vSelect.getBoundingClientRect();
          var boxRect = boxTable.getBoundingClientRect();
          if (vRect.width > 0 && boxRect.width > 0) {
            var leftPx = Math.max(0, Math.round((vRect.left - boxRect.left) * 100) / 100);
            var selWidthPx = Math.round(vRect.width * 100) / 100;
            var tdWidthPx = Math.max(selWidthPx, Math.round((boxRect.width - leftPx) * 100) / 100);
            Array.prototype.forEach.call(box.querySelectorAll('tr'), function(tr) {
              var th = tr.querySelector('th.label');
              var td = tr.querySelector('td.value');
              var sel = td ? td.querySelector('select') : null;
              if (th && leftPx > 0) {
                th.style.setProperty('width', leftPx + 'px', 'important');
              }
              if (td && tdWidthPx > 0) {
                td.style.setProperty('width', tdWidthPx + 'px', 'important');
              }
              if (sel && selWidthPx > 0) {
                sel.style.setProperty('width', selWidthPx + 'px', 'important');
                sel.style.setProperty('max-width', '100%', 'important');
                sel.style.setProperty('margin-left', '0', 'important');
              }
            });
          }
        }
      }

      function izEpoSyncForm(form, allowDefault) {
        var box = form.querySelector('.iz-epo-selects');
        if (!box) return;
        var visibleRows = 0;
        Array.prototype.forEach.call(box.querySelectorAll('select.iz-epo-select'), function(sel) {
          izEpoSyncSelect(sel, allowDefault);
          if (sel.closest('tr').style.display !== 'none') visibleRows++;
        });
        if (visibleRows) { box.style.removeProperty('display'); } else { box.style.setProperty('display', 'none', 'important'); }

        Array.prototype.forEach.call(form.querySelectorAll('.tm-extra-product-options .cpf-section'), function(sec) {
          var real = Array.prototype.filter.call(sec.querySelectorAll('.cpf-element'), function(x) {
            return !x.classList.contains('cpf-type-header') && !x.classList.contains('cpf-type-divider');
          });
          var allProxied = real.length > 0 && real.every(function(x) { return x.classList.contains('iz-epo-proxied'); });
          if (sec.classList.contains('iz-epo-section-proxied') !== allProxied) {
            sec.classList.toggle('iz-epo-section-proxied', allProxied);
          }
        });

        izEpoSyncLayout(form, box);
        izEpoUpdateCustomTotal(form);
        izEpoObserveTotals(form);
      }

      function izEpoIsTextFocused() {
        var ae = document.activeElement;
        return !!(ae && ae.closest && ae.closest('.cpf-type-textarea, .cpf-type-textfield'));
      }

      function izEpoSyncAll(allowDefault) {
        if (izEpoIsTextFocused() && !allowDefault) return;
        document.querySelectorAll('.single-product form.cart').forEach(function(form) {
          try { izEpoSyncForm(form, allowDefault); } catch (err) { if (window.console) console.warn('iz-epo-selects', err); }
        });
      }

      function izEpoScheduleSync(allowDefault) {
        if (izEpoIsTextFocused() && !allowDefault) return;
        clearTimeout(izEpoSyncTimer);
        izEpoSyncTimer = setTimeout(function() { izEpoSyncAll(!!allowDefault); }, 40);
      }

      function izEpoObserve(el) {
        if (!el || izEpoObserved.indexOf(el) !== -1 || typeof MutationObserver === 'undefined') return;
        izEpoObserved.push(el);
        new MutationObserver(function(mutations) {
          if (izEpoIsTextFocused()) return;
          var relevant = mutations.some(function(m) {
            return !(m.target && m.target.closest && m.target.closest('.cpf-type-textarea, .cpf-type-textfield, .cpf-type-upload'));
          });
          if (relevant) izEpoScheduleSync(false);
        }).observe(el, {
          subtree: true, childList: true,
          attributes: true, attributeFilter: ['class', 'style', 'disabled']
        });
      }

      function izEpoBuild() {
        document.querySelectorAll('.single-product form.cart').forEach(function(form) {
          try {
            izEpoApplyTextareaPlaceholder(form);
            izEpoSyncUploadSpacing(form);
            izEpoObserveTotals(form);
            var varIdInput = form.querySelector('input.variation_id');
            if (varIdInput && varIdInput.value && !form.querySelector('.tm-extra-product-options-totals')) {
              triggerEpoTotalsRecalc(form);
            }
            var found = izEpoFindTargets(form);
            var defs = IZ_EPO_PROXY_DEFS.filter(function(d) { return !!found[d.key]; });
            if (!defs.length) return;

            var box = form.querySelector('.iz-epo-selects');
            var epo = found[defs[0].key].el.closest('.tm-extra-product-options');
            if (!box) {
              if (!epo || !epo.parentNode) return;
              box = document.createElement('div');
              box.className = 'iz-epo-selects';
              box.innerHTML = '<table class="iz-epo-selects-table" role="presentation"><tbody></tbody></table><div class="iz-custom-total-row"><span>Razem do zapłaty:</span><strong class="iz-custom-total-amount">0.00 zł</strong></div>';
              epo.parentNode.insertBefore(box, epo);
            } else if (!box.querySelector('.iz-custom-total-row')) {
              var totalRow = document.createElement('div');
              totalRow.className = 'iz-custom-total-row';
              totalRow.innerHTML = '<span>Razem do zapłaty:</span><strong class="iz-custom-total-amount">0.00 zł</strong>';
              box.appendChild(totalRow);
            }
            form.classList.add('iz-has-custom-total');
            if (epo && epo.parentNode === form) {
              var totalsForm = form.querySelector('.tm-totals-form-main');
              if (totalsForm && totalsForm.parentNode === form && totalsForm.nextElementSibling !== epo) {
                epo.parentNode.insertBefore(totalsForm, epo);
              }
            }
            var tbody = box.querySelector('tbody');

            defs.forEach(function(def) {
              var el = found[def.key].el;
              if (tbody.querySelector('tr[data-iz-key="' + def.key + '"]')) return;

              var selId = 'iz-epo-select-' + def.key;
              var tr = document.createElement('tr');
              tr.setAttribute('data-iz-key', def.key);
              var th = document.createElement('th');
              th.className = 'label';
              var lab = document.createElement('label');
              lab.setAttribute('for', selId);
              lab.textContent = found[def.key].label;
              th.appendChild(lab);
              var td = document.createElement('td');
              td.className = 'value';
              var sel = document.createElement('select');
              sel.id = selId;
              sel.className = 'iz-epo-select';
              sel.setAttribute('data-iz-key', def.key);
              sel._izEpoEl = el;
              sel._izUserPicked = false;
              sel.addEventListener('change', izEpoOnSelectChange);
              td.appendChild(sel);
              tr.appendChild(th);
              tr.appendChild(td);

              var designRow = tbody.querySelector('tr[data-iz-key="design"]');
              if (def.key === 'rounding' && designRow) {
                tbody.insertBefore(tr, designRow);
              } else {
                tbody.appendChild(tr);
              }

              izEpoSyncSelect(sel, true);
              el.classList.add('iz-epo-proxied');
              el.setAttribute('data-iz-proxy', def.key);
              izEpoObserve(el);
              var sec = el.closest('.cpf-section');
              if (sec && izEpoObserved.indexOf(sec) === -1 && typeof MutationObserver !== 'undefined') {
                izEpoObserved.push(sec);
                new MutationObserver(function() {
                  if (!izEpoIsTextFocused()) izEpoScheduleSync(false);
                }).observe(sec, { attributes: true, attributeFilter: ['class', 'style'] });
              }
            });

            izEpoSyncForm(form, true);
          } catch (err) {
            if (window.console) console.warn('iz-epo-selects', err);
          }
        });
      }

      document.addEventListener('DOMContentLoaded', izEpoBuild);
      window.addEventListener('load', function() {
        izEpoBuild();
        setTimeout(izEpoBuild, 700);
        setTimeout(function() { izEpoScheduleSync(true); }, 1200);
      });
      window.addEventListener('resize', function() {
        izEpoScheduleSync(false);
        document.querySelectorAll('.single-product form.cart').forEach(function(form) {
          izEpoSyncUploadSpacing(form);
        });
      });
      document.addEventListener('change', function(e) {
        if (!e.target) return;
        if (e.target.closest && e.target.closest('.cpf-type-textarea, .cpf-type-textfield')) return;
        if (e.target.matches && e.target.matches('form.cart input.qty')) {
          var f = e.target.closest('form.cart');
          if (f) izEpoUpdateCustomTotal(f);
        }
        if (e.target.matches && e.target.matches('table.variations select, .tm-extra-product-options input.tmcp-radio')) {
          izEpoScheduleSync(false);
        }
      });
      document.addEventListener('input', function(e) {
        if (e.target && e.target.matches && e.target.matches('form.cart input.qty')) {
          var f = e.target.closest('form.cart');
          if (f) izEpoUpdateCustomTotal(f);
        }
      });
      if (typeof jQuery !== 'undefined') {
        jQuery(document.body).on('found_variation', 'form.cart', function(e, variation) {
          if (variation && typeof variation.display_price !== 'undefined') {
            var p = parseFloat(variation.display_price);
            if (!isNaN(p)) this._izVariationPrice = p;
          }
          izEpoScheduleSync(true);
          izEpoUpdateCustomTotal(this);
        });
        jQuery(document.body).on('reset_data hide_variation', 'form.cart', function() {
          this._izVariationPrice = NaN;
          izEpoScheduleSync(true);
          izEpoUpdateCustomTotal(this);
        });
        jQuery(document.body).on('wc_variation_form check_variations show_variation woocommerce_variation_has_changed', 'form.cart', function() {
          izEpoScheduleSync(true);
          izEpoUpdateCustomTotal(this);
        });
        jQuery(document.body).on('tm-epo-update', 'form.cart', function() {
          var formEl = this;
          izEpoNormalizeTotalsDecimals(formEl);
          izEpoUpdateCustomTotal(formEl);
          setTimeout(function() {
            izEpoNormalizeTotalsDecimals(formEl);
            izEpoUpdateCustomTotal(formEl);
          }, 40);
          if (!izEpoIsTextFocused()) {
            izEpoScheduleSync(false);
          }
        });
      }
      <?php endif; ?>

      /* Strona Główna: płynna pętla auto-scroll karuzeli opinii Google z pauzą hover/touch i przeciąganiem */
      function initGoogleReviewsCarousel() {
        document.querySelectorAll('[data-iz-reviews-carousel]').forEach(function(wrap) {
          if (wrap.dataset.izReady === '1') return;
          wrap.dataset.izReady = '1';

          var viewport = wrap.querySelector('.iz-reviews-viewport');
          var track = wrap.querySelector('.iz-reviews-track');
          var prevBtn = wrap.querySelector('.iz-reviews-nav--prev');
          var nextBtn = wrap.querySelector('.iz-reviews-nav--next');
          if (!viewport || !track) return;

          var paused = false;
          var resumeTimer = null;
          var isPointerDown = false;
          var startX = 0;
          var startScrollLeft = 0;
          var fracScroll = 0;
          var lastTs = 0;
          var speedPxPerSec = 36;

          function getLoopWidth() {
            return Math.floor(track.scrollWidth / 2);
          }

          function pauseTemporarily(ms) {
            paused = true;
            clearTimeout(resumeTimer);
            if (ms > 0) {
              resumeTimer = setTimeout(function() { paused = false; }, ms);
            }
          }

          function tick(ts) {
            if (!lastTs) lastTs = ts;
            var dt = Math.min(0.05, (ts - lastTs) / 1000);
            lastTs = ts;

            var loopW = getLoopWidth();
            if (!paused && !isPointerDown && loopW > 0) {
              fracScroll += speedPxPerSec * dt;
              if (fracScroll >= 1) {
                var step = Math.floor(fracScroll);
                fracScroll -= step;
                viewport.scrollLeft += step;
              }
              if (viewport.scrollLeft >= loopW) {
                viewport.scrollLeft -= loopW;
              }
            }
            window.requestAnimationFrame(tick);
          }

          wrap.addEventListener('mouseenter', function() { paused = true; clearTimeout(resumeTimer); });
          wrap.addEventListener('mouseleave', function() { if (!isPointerDown) paused = false; });
          wrap.addEventListener('focusin', function() { paused = true; clearTimeout(resumeTimer); });
          wrap.addEventListener('focusout', function() { paused = false; });

          viewport.addEventListener('touchstart', function() { pauseTemporarily(0); }, { passive: true });
          viewport.addEventListener('touchend', function() { pauseTemporarily(2000); }, { passive: true });

          viewport.addEventListener('mousedown', function(e) {
            isPointerDown = true;
            paused = true;
            clearTimeout(resumeTimer);
            viewport.classList.add('is-dragging');
            startX = e.pageX;
            startScrollLeft = viewport.scrollLeft;
          });
          window.addEventListener('mousemove', function(e) {
            if (!isPointerDown) return;
            var dx = e.pageX - startX;
            viewport.scrollLeft = startScrollLeft - dx;
            var loopW = getLoopWidth();
            if (loopW > 0 && viewport.scrollLeft >= loopW) viewport.scrollLeft -= loopW;
          });
          window.addEventListener('mouseup', function() {
            if (!isPointerDown) return;
            isPointerDown = false;
            viewport.classList.remove('is-dragging');
            pauseTemporarily(1800);
          });

          function stepBy(dir) {
            pauseTemporarily(2500);
            var loopW = getLoopWidth();
            var card = track.querySelector('.iz-review-card');
            var stepW = card ? (card.offsetWidth + 18) : 340;
            if (dir < 0 && viewport.scrollLeft < stepW && loopW > 0) {
              viewport.scrollLeft += loopW;
            }
            viewport.scrollBy({ left: dir * stepW, behavior: 'smooth' });
          }

          if (prevBtn) prevBtn.addEventListener('click', function() { stepBy(-1); });
          if (nextBtn) nextBtn.addEventListener('click', function() { stepBy(1); });

          window.requestAnimationFrame(tick);
        });
      }

      /* Natywny pasek plików cookie odporny na filtry Brave/AdBlock, zintegrowany z Complianz i linkiem w stopce */
      function izWriteCookie(name, value, days) {
        var d = new Date();
        d.setTime(d.getTime() + (days * 86400000));
        var sec = window.location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = name + '=' + encodeURIComponent(value) + '; expires=' + d.toUTCString() + '; path=/; SameSite=Lax' + sec;
      }

      function izSetConsentChoice(mode) {
        var bar = document.getElementById('iz-consent-bar');
        var isAccept = (mode === 'accepted');

        try {
          localStorage.setItem('iz_cookie_consent', mode);
        } catch (e) {}
        izWriteCookie('iz_cookie_consent', mode, 365);

        /* Synchronizacja z Complianz (zarówno przez API JS, jak i ciasteczka fallback) */
        var val = isAccept ? 'allow' : 'deny';
        izWriteCookie('cmplz_functional', 'allow', 365);
        izWriteCookie('cmplz_preferences', val, 365);
        izWriteCookie('cmplz_statistics', val, 365);
        izWriteCookie('cmplz_marketing', val, 365);
        izWriteCookie('cmplz_banner-status', 'dismissed', 365);

        try {
          if (isAccept && typeof window.cmplz_accept_all === 'function') {
            window.cmplz_accept_all();
          } else if (!isAccept && typeof window.cmplz_set_consent === 'function') {
            window.cmplz_set_consent('preferences', 'deny');
            window.cmplz_set_consent('statistics', 'deny');
            window.cmplz_set_consent('marketing', 'deny');
          }
          if (typeof window.cmplz_set_banner_status === 'function') {
            window.cmplz_set_banner_status('dismissed');
          }
        } catch (err) {}

        if (typeof window.gtag === 'function') {
          try {
            window.gtag('consent', 'update', {
              ad_storage: isAccept ? 'granted' : 'denied',
              ad_user_data: isAccept ? 'granted' : 'denied',
              ad_personalization: isAccept ? 'granted' : 'denied',
              analytics_storage: isAccept ? 'granted' : 'denied',
              personalization_storage: isAccept ? 'granted' : 'denied',
              functionality_storage: 'granted',
              security_storage: 'granted'
            });
          } catch (gErr) {}
        }

        if (bar) {
          bar.classList.remove('iz-consent-bar--visible');
          bar.style.setProperty('display', 'none', 'important');
        }
      }

      function initNativeConsentBar() {
        var bar = document.getElementById('iz-consent-bar');
        var acceptBtn = document.getElementById('iz-consent-accept');
        var denyBtn = document.getElementById('iz-consent-deny');
        var footerLink = document.getElementById('iz-open-cookie-settings');

        if (bar) {
          var hasLs = false;
          try { hasLs = !!localStorage.getItem('iz_cookie_consent'); } catch (e) {}
          var hasCk = document.cookie.indexOf('iz_cookie_consent=') !== -1 || document.cookie.indexOf('cmplz_banner-status=dismissed') !== -1;

          if (!hasLs && !hasCk) {
            bar.style.setProperty('display', 'block', 'important');
            bar.classList.add('iz-consent-bar--visible');
          } else {
            bar.classList.remove('iz-consent-bar--visible');
            bar.style.setProperty('display', 'none', 'important');
          }
        }

        if (acceptBtn && !acceptBtn.dataset.izBound) {
          acceptBtn.dataset.izBound = '1';
          acceptBtn.addEventListener('click', function() {
            izSetConsentChoice('accepted');
          });
        }
        if (denyBtn && !denyBtn.dataset.izBound) {
          denyBtn.dataset.izBound = '1';
          denyBtn.addEventListener('click', function() {
            izSetConsentChoice('necessary');
          });
        }
        if (footerLink && !footerLink.dataset.izBound) {
          footerLink.dataset.izBound = '1';
          footerLink.addEventListener('click', function(e) {
            e.preventDefault();
            if (bar) {
              bar.style.setProperty('display', 'block', 'important');
              bar.classList.add('iz-consent-bar--visible');
            }
          });
        }
      }

      document.addEventListener('DOMContentLoaded', function() {
        initGoogleReviewsCarousel();
        initNativeConsentBar();
      });
      window.addEventListener('load', function() {
        initGoogleReviewsCarousel();
        initNativeConsentBar();
      });
    })();
    </script>
    <?php
}

  
  
add_action( 'wp_footer', 'iz_enqueue_kalendarze_variation_fix', 99999 );
function iz_enqueue_kalendarze_variation_fix() {
    if ( is_admin() || ! function_exists( 'is_product' ) || ! is_product() ) {
        return;
    }
    $pid = (int) get_queried_object_id();
    if ( $pid !== 70819 && ! is_single( 'kalendarze' ) ) {
        return;
    }
    ?>
    <script id="iz-kalendarze-variation-fix">
    (function($) {
      if (typeof $ === 'undefined') return;

      $(function() {
        var $form = $('form.variations_form').first();
        if (!$form.length) return;

        var $selects = $form.find('.variations select');
        if ($selects.length < 2) return;

        var $primary = $selects.first();
        var $subs = $selects.not($primary);
        var primaryAttr = $primary.data('attribute_name') || $primary.attr('name');

        function snapshotOptions($sel) {
          var list = [];
          $sel.find('option').each(function() {
            list.push({
              value: $(this).attr('value') !== undefined ? $(this).attr('value') : '',
              text: $(this).text()
            });
          });
          return list;
        }

        var primarySnapshot = snapshotOptions($primary);
        var subSnapshots = {};
        $subs.each(function() {
          var key = $(this).data('attribute_name') || $(this).attr('name');
          subSnapshots[key] = snapshotOptions($(this));
        });

        function restoreOptions($sel, snapshot) {
          var currentVal = $sel.val();
          var existing = {};
          $sel.find('option').each(function() {
            var v = $(this).attr('value') !== undefined ? $(this).attr('value') : '';
            existing[v] = $(this);
            $(this).prop('disabled', false).removeAttr('disabled').removeClass('disabled');
          });
          snapshot.forEach(function(item) {
            if (!Object.prototype.hasOwnProperty.call(existing, item.value)) {
              $sel.append($('<option></option>').attr('value', item.value).text(item.text));
            }
          });
          if (currentVal !== null && currentVal !== undefined) {
            $sel.val(currentVal);
          }
        }

        function restorePrimaryOptions() {
          restoreOptions($primary, primarySnapshot);
        }

        function getVariations() {
          var raw = $form.attr('data-product_variations');
          var parsed = $form.data('product_variations');
          if (Array.isArray(parsed) && parsed.length) return parsed;
          if (raw) {
            try {
              var arr = JSON.parse(raw);
              if (Array.isArray(arr)) return arr;
            } catch (e) {}
          }
          return [];
        }

        function attrMatches(varAttrVal, chosenVal) {
          if (!chosenVal) return true;
          if (!varAttrVal) return true;
          return String(varAttrVal) === String(chosenVal);
        }

        var isAutoSwitching = false;

        $primary.on('change.izKalendarze', function() {
          if (isAutoSwitching) return;
          var newPrimary = $primary.val();
          if (!newPrimary) {
            restorePrimaryOptions();
            return;
          }

          var variations = getVariations();
          if (!variations.length) {
            restorePrimaryOptions();
            return;
          }

          var matchingPrimary = variations.filter(function(v) {
            if (!v || v.variation_is_active === false || !v.attributes) return false;
            return attrMatches(v.attributes[primaryAttr], newPrimary);
          });

          if (!matchingPrimary.length) {
            restorePrimaryOptions();
            return;
          }

          var currentSubs = {};
          $subs.each(function() {
            var k = $(this).data('attribute_name') || $(this).attr('name');
            currentSubs[k] = $(this).val() || '';
          });

          // Sprawdź, czy jakikolwiek aktywny wariant dla nowego rodzaju pasuje do obecnie wybranych podrzędnych pól
          var exactCompatible = matchingPrimary.some(function(v) {
            return Object.keys(currentSubs).every(function(k) {
              return attrMatches(v.attributes[k], currentSubs[k]);
            });
          });

          if (!exactCompatible) {
            // Wybierz pierwszy prawidłowy wariant najlepiej pasujący do już wybranych atrybutów podrzędnych
            var bestVar = matchingPrimary[0];
            var bestScore = -1;
            matchingPrimary.forEach(function(v) {
              var score = 0;
              Object.keys(currentSubs).forEach(function(k) {
                if (currentSubs[k] && v.attributes[k] === currentSubs[k]) {
                  score += 2;
                } else if (currentSubs[k] && v.attributes[k] === '') {
                  score += 1;
                }
              });
              if (score > bestScore) {
                bestScore = score;
                bestVar = v;
              }
            });

            isAutoSwitching = true;
            $subs.each(function() {
              var $sub = $(this);
              var k = $sub.data('attribute_name') || $sub.attr('name');
              if (subSnapshots[k]) {
                restoreOptions($sub, subSnapshots[k]);
              }
              var targetVal = (bestVar.attributes && typeof bestVar.attributes[k] !== 'undefined') ? String(bestVar.attributes[k]) : '';
              if (targetVal !== '') {
                $sub.val(targetVal);
              } else {
                // Dzika karta (""): jeśli obecna wartość nie pusta i dozwolona, zachowaj; w przeciwnym razie wybierz pierwszą opcję
                var cur = $sub.val();
                if (!cur) {
                  var firstOpt = $sub.find('option[value!=""]').first().attr('value');
                  if (firstOpt) $sub.val(firstOpt);
                }
              }
            });
            isAutoSwitching = false;
          }

          setTimeout(restorePrimaryOptions, 0);
        });

        $form.on('woocommerce_update_variation_values wc_variation_form check_variations found_variation reset_data', function() {
          restorePrimaryOptions();
          setTimeout(restorePrimaryOptions, 10);
        });

        restorePrimaryOptions();
        setTimeout(restorePrimaryOptions, 150);
      });
    })(window.jQuery);
    </script>
    <?php
}

add_filter('wp_img_tag_add_auto_sizes', '__return_false');