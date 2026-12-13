<?php
/**
 * Header template for iZebra Aqua Splash (Suave Child) — Viperprint-inspired clean light header.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $cg_options;
$cg_favicon       = isset( $cg_options['cg_favicon']['url'] ) ? $cg_options['cg_favicon']['url'] : '';
$cg_retina_fav    = isset( $cg_options['cg_retina_favicon']['url'] ) ? $cg_options['cg_retina_favicon']['url'] : '';
$cart_url         = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/koszyk/' );
$cart_count       = ( function_exists( 'WC' ) && WC()->cart ) ? WC()->cart->get_cart_contents_count() : 0;
$cart_subtotal    = ( function_exists( 'WC' ) && WC()->cart ) ? WC()->cart->get_cart_subtotal() : '0,00 zł';
$logo_aqua_url    = get_stylesheet_directory_uri() . '/assets/images/logo-izebra-aqua.png';
$icon_base        = get_stylesheet_directory_uri() . '/assets/images';
$all_products     = function_exists( 'iz_child_get_header_products_list' ) ? iz_child_get_header_products_list() : array();
?>
<!doctype html>
<!--[if IE 9 ]><html class="no-js ie9" <?php language_attributes(); ?>> <![endif]-->
<!--[if (gt IE 9)|!(IE)]><!--><html class="no-js" <?php language_attributes(); ?>> <!--<![endif]-->
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title><?php wp_title( '|', true, 'right' ); ?></title>
	<link rel="profile" href="http://gmpg.org/xfn/11">
	<link rel="pingback" href="<?php bloginfo( 'pingback_url' ); ?>">
	<link rel="icon" href="<?php echo esc_url( home_url( '/favicon.ico?v=3' ) ); ?>" sizes="any">
	<link rel="icon" type="image/png" sizes="32x32" href="<?php echo esc_url( $icon_base . '/favicon-izebra-aqua-32.png?v=3' ); ?>">
	<link rel="icon" type="image/png" sizes="48x48" href="<?php echo esc_url( $icon_base . '/favicon-izebra-aqua-48.png?v=3' ); ?>">
	<link rel="icon" type="image/png" sizes="192x192" href="<?php echo esc_url( $icon_base . '/favicon-izebra-aqua-192.png?v=3' ); ?>">
	<link rel="icon" type="image/png" sizes="512x512" href="<?php echo esc_url( $icon_base . '/favicon-izebra-aqua-512.png?v=3' ); ?>">
	<link rel="apple-touch-icon" sizes="180x180" href="<?php echo esc_url( $icon_base . '/favicon-izebra-aqua-180.png?v=3' ); ?>">
	<?php if ( ! empty( $cg_favicon ) ) : ?>
		<link rel="shortcut icon" href="<?php echo esc_url( $cg_favicon ); ?>">
	<?php endif; ?>
	<?php if ( ! empty( $cg_retina_fav ) ) : ?>
		<link rel="apple-touch-icon-precomposed" href="<?php echo esc_url( $cg_retina_fav ); ?>">
	<?php endif; ?>
	<style id="iz-anti-fouc-css">
		[hidden],.iz-mobile-drawer[hidden],.iz-live-search__results[hidden],.iz-break-popup[hidden]{display:none!important}
		.iz-products-dd,.iz-nav-list .sub-menu{display:none!important;position:absolute;opacity:0;visibility:hidden}
		.iz-nav-item--products:hover>.iz-products-dd,.iz-nav-item--products:focus-within>.iz-products-dd,.iz-nav-item--products.is-mega-open>.iz-products-dd,.iz-nav-list>li:hover>.sub-menu,.iz-nav-list>li:focus-within>.sub-menu{display:block!important;opacity:1;visibility:visible}
	</style>
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'iz-aqua-site' ); ?>>
<div id="wrapper" class="iz-aqua-site">

	<!-- Viperprint-style clean top info bar -->
	<div class="iz-topbar">
		<div class="iz-container iz-topbar__inner">
			<div class="iz-topbar__left">
				<a class="iz-topbar__item iz-topbar__link" href="tel:+48504444498" aria-label="Telefon do drukarni">
					<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
					<span>+48 504 444 498</span>
				</a>
				<a class="iz-topbar__item iz-topbar__link" href="mailto:projekty@i-zebra.pl">
					<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><polyline points="22,6 12,13 2,6"/></svg>
					<span>projekty@i-zebra.pl</span>
				</a>
				<span class="iz-topbar__ship">
					<span class="iz-topbar__dot" aria-hidden="true"></span>
					Wysyłka Standard / <strong>EXPRESS 24h</strong>
				</span>
			</div>
			<nav class="iz-topbar__right" aria-label="Szybkie linki">
				<a href="<?php echo esc_url( home_url( '/konto/' ) ); ?>">Twoje konto</a>
				<a href="<?php echo esc_url( home_url( '/centrum-pomocy/' ) ); ?>">Centrum pomocy</a>
				<a href="<?php echo esc_url( home_url( '/regulamin/' ) ); ?>">Regulamin</a>
				<a href="<?php echo esc_url( home_url( '/polityka-prywatnosci/' ) ); ?>">Polityka prywatności</a>
			</nav>
		</div>
	</div>

	<!-- Main light navigation bar -->
	<header class="iz-header" role="banner">
		<div class="iz-container iz-header__inner">
			<div class="iz-header__logo">
				<a class="iz-logo-link" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home">
					<img src="<?php echo esc_url( $logo_aqua_url ); ?>" alt="<?php bloginfo( 'name' ); ?> – Drukarnia internetowa" width="258" height="65">
				</a>
			</div>

			<nav class="iz-header__nav" aria-label="Menu główne">
				<?php
				$iz_nav_args = array(
					'theme_location' => 'primary',
					'container'      => false,
					'menu_class'     => 'iz-nav-list',
					'menu_id'        => 'iz-primary-nav',
					'depth'          => 2,
					'fallback_cb'    => false,
					'walker'         => new IZ_Aqua_Nav_Walker(),
				);
				if ( has_nav_menu( 'primary' ) ) {
					wp_nav_menu( $iz_nav_args );
				} else {
					$iz_menus = wp_get_nav_menus();
					if ( ! empty( $iz_menus ) ) {
						$iz_nav_args['menu'] = $iz_menus[0]->term_id;
						unset( $iz_nav_args['theme_location'] );
						wp_nav_menu( $iz_nav_args );
					}
				}
				?>
			</nav>

			<div class="iz-header__actions">
				<div class="iz-live-search" id="iz-live-search">
					<form class="iz-live-search__form" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
						<input type="hidden" name="post_type" value="product">
						<input type="search" class="iz-live-search__input" id="iz-search-input" name="s" value="<?php echo esc_attr( get_search_query() ); ?>" placeholder="Szukaj produktu..." autocomplete="off" aria-label="Szukaj produktu">
						<button type="submit" class="iz-live-search__btn" aria-label="Szukaj">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
						</button>
					</form>
					<div class="iz-live-search__results" id="iz-search-results" hidden></div>
				</div>

				<a class="iz-header-cart-link" href="<?php echo esc_url( $cart_url ); ?>" aria-label="Koszyk">
					<span class="iz-header-cart-link__icon" aria-hidden="true">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg>
						<span class="iz-header-cart-link__badge"><?php echo esc_html( (string) $cart_count ); ?></span>
					</span>
					<span class="iz-header-cart-link__meta">
						<span class="iz-header-cart-link__label">Koszyk</span>
						<span class="iz-header-cart-link__total"><?php echo wp_kses_post( $cart_subtotal ); ?></span>
					</span>
				</a>

				<button type="button" class="iz-mobile-toggle" id="iz-mobile-toggle" aria-expanded="false" aria-controls="iz-mobile-drawer" aria-label="Otwórz menu">
					<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
				</button>
			</div>
		</div>

		<!-- Mobile Drawer -->
		<div class="iz-mobile-drawer" id="iz-mobile-drawer" hidden>
			<div class="iz-container iz-mobile-drawer__inner">
				<form class="iz-mobile-search" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
					<input type="hidden" name="post_type" value="product">
					<input type="search" name="s" placeholder="Szukaj produktu..." aria-label="Szukaj produktu">
					<button type="submit">Szukaj</button>
				</form>
				<div class="iz-mobile-links">
					<a href="<?php echo esc_url( home_url( '/drukujemy/' ) ); ?>" class="is-strong">Wszystkie produkty</a>
					<a href="<?php echo esc_url( home_url( '/wygeneruj-projekt/' ) ); ?>" class="is-strong">Wygeneruj projekt</a>
					<a href="<?php echo esc_url( home_url( '/zebra/' ) ); ?>">O nas</a>
					<a href="<?php echo esc_url( home_url( '/centrum-pomocy/' ) ); ?>">Centrum pomocy</a>
					<a href="<?php echo esc_url( home_url( '/projekty/' ) ); ?>">Projekty</a>
					<a href="<?php echo esc_url( home_url( '/kontakt/' ) ); ?>">Kontakt</a>
					<a href="<?php echo esc_url( home_url( '/blog/' ) ); ?>">Blog</a>
					<a href="<?php echo esc_url( home_url( '/konto/' ) ); ?>">Twoje konto</a>
				</div>
				<?php if ( ! empty( $all_products ) ) : ?>
					<div class="iz-mobile-products-title">Szybki wybór wydruku</div>
					<div class="iz-mobile-products">
						<?php foreach ( $all_products as $mp ) : ?>
							<a href="<?php echo esc_url( $mp['url'] ); ?>">
								<span><?php echo esc_html( $mp['title'] ); ?></span>
								<?php if ( ! empty( $mp['is_express'] ) ) : ?>
									<em>EXPRESS 24H</em>
								<?php endif; ?>
							</a>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</header>

	<div id="cg-page-wrap" class="hfeed site">
<?php
// Keep clean WooCommerce & theme flow; footer.php closes #cg-page-wrap and #wrapper.
