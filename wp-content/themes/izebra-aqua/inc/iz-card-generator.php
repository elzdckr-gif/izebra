<?php
/**
 * iZebra.pl — Generator wizytówek online (Wariant 1: AI + silnik szablonów wektorowych)
 *
 * - Shortcode: [iz_card_generator]
 * - Podstrona: /wygeneruj-projekt/ (automatyczne utworzenie + Rank Math 80+ + menu główne)
 * - Podgląd: wyłącznie 72 DPI na <canvas> z gęstym znakiem wodnym i ochroną przed zrzutem ekranu
 * - Produkcja: 96x56 mm (90x50 mm + spady 3 mm), 300 DPI, PDF z TrimBox, bez znaku wodnego
 * - Zapis: wp-content/uploads/izebra-generated-designs/ (chroniony .htaccess Deny from all)
 * - WooCommerce: dodanie produktu Wizytówki (ID 70675) do koszyka + metadane + pobieranie wyłącznie dla admina
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'IZ_CARD_PRODUCT_ID' ) ) {
	define( 'IZ_CARD_PRODUCT_ID', 70675 );
}

if ( ! defined( 'IZ_CARD_AI_DAILY_LIMIT' ) ) {
	define( 'IZ_CARD_AI_DAILY_LIMIT', 5 );
}

/**
 * Zwraca ścieżkę chronionego katalogu na pliki produkcyjne wizytówek i wymusza .htaccess Deny from all.
 */
function iz_card_get_protected_dir() {
	$uploads = wp_upload_dir();
	if ( empty( $uploads['basedir'] ) ) {
		return '';
	}
	$dir = trailingslashit( $uploads['basedir'] ) . 'izebra-generated-designs';
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
	}
	if ( is_dir( $dir ) && is_writable( $dir ) ) {
		$htaccess = $dir . '/.htaccess';
		$rules    = "# iZebra Protected Production Designs\n"
			. "Order deny,allow\n"
			. "Deny from all\n"
			. "<IfModule mod_authz_core.c>\n"
			. "    Require all denied\n"
			. "</IfModule>\n"
			. "Options -Indexes -ExecCGI\n";
		if ( ! file_exists( $htaccess ) || strpos( (string) @file_get_contents( $htaccess ), 'Deny from all' ) === false ) {
			@file_put_contents( $htaccess, $rules, LOCK_EX );
		}
		$index_file = $dir . '/index.php';
		if ( ! file_exists( $index_file ) ) {
			@file_put_contents( $index_file, "<?php\n// Silence is golden.\n", LOCK_EX );
		}
	}
	return $dir;
}

/**
 * Odczytuje klucz Gemini API ze stałej IZ_GEMINI_API_KEY, opcji WP lub pliku seo-cron/.env.
 */
function iz_card_get_gemini_api_key() {
	if ( defined( 'IZ_GEMINI_API_KEY' ) && trim( (string) IZ_GEMINI_API_KEY ) !== '' ) {
		return trim( (string) IZ_GEMINI_API_KEY );
	}
	$opt_key = trim( (string) get_option( 'iz_gemini_api_key', '' ) );
	if ( $opt_key !== '' ) {
		return $opt_key;
	}
	if ( class_exists( 'IZ_SEO_Gemini' ) && method_exists( 'IZ_SEO_Gemini', 'get_api_key' ) ) {
		$seo_key = trim( (string) IZ_SEO_Gemini::get_api_key() );
		if ( $seo_key !== '' ) {
			return $seo_key;
		}
	}
	$env_file = get_template_directory() . '/seo-cron/.env';
	if ( file_exists( $env_file ) && is_readable( $env_file ) ) {
		$lines = @file( $env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
		if ( is_array( $lines ) ) {
			foreach ( $lines as $line ) {
				$line = trim( (string) $line );
				if ( strpos( $line, 'GEMINI_API_KEY=' ) === 0 ) {
					$val = trim( substr( $line, strlen( 'GEMINI_API_KEY=' ) ), "\"' \t\r\n" );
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
 * Opcjonalna zakładka ustawień w WP Admin (Ustawienia -> Kreator wizytówek AI) do wpisania klucza Gemini API.
 */
add_action( 'admin_menu', function() {
	add_options_page(
		'Kreator wizytówek AI – iZebra',
		'Kreator wizytówek AI',
		'manage_options',
		'iz-card-generator-settings',
		'iz_card_render_admin_settings_page'
	);
} );

function iz_card_render_admin_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$notice = '';
	if ( isset( $_POST['iz_card_save_settings'] ) && check_admin_referer( 'iz_card_settings_nonce' ) ) {
		$new_key = isset( $_POST['iz_gemini_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['iz_gemini_api_key'] ) ) : '';
		update_option( 'iz_gemini_api_key', trim( $new_key ), false );
		$notice = '<div class="notice notice-success"><p>Zapisano ustawienia kreatora wizytówek AI.</p></div>';
	}
	$saved_key  = (string) get_option( 'iz_gemini_api_key', '' );
	$active_key = iz_card_get_gemini_api_key();
	$key_source = 'brak (aktywny tryb inteligentnego silnika słów kluczowych)';
	if ( defined( 'IZ_GEMINI_API_KEY' ) && trim( (string) IZ_GEMINI_API_KEY ) !== '' ) {
		$key_source = 'stała IZ_GEMINI_API_KEY w wp-config.php';
	} elseif ( $saved_key !== '' ) {
		$key_source = 'opcja w panelu WordPress';
	} elseif ( $active_key !== '' ) {
		$key_source = 'seo-cron/.env lub zmienna środowiskowa';
	}
	?>
	<div class="wrap">
		<h1>Kreator wizytówek AI – iZebra.pl</h1>
		<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<p>Aktywne źródło klucza Gemini API: <strong><?php echo esc_html( $key_source ); ?></strong></p>
		<form method="post">
			<?php wp_nonce_field( 'iz_card_settings_nonce' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="iz_gemini_api_key">Klucz Gemini API (opcjonalny)</label></th>
					<td>
						<input type="password" id="iz_gemini_api_key" name="iz_gemini_api_key" value="<?php echo esc_attr( $saved_key ); ?>" class="regular-text" autocomplete="off">
						<p class="description">Możesz też zdefiniować stałą <code>IZ_GEMINI_API_KEY</code> w <code>wp-config.php</code>. Jeśli klucz nie jest podany, kreator automatycznie używa inteligentnego doboru palet i układów.</p>
					</td>
				</tr>
			</table>
			<p class="submit">
				<button type="submit" name="iz_card_save_settings" value="1" class="button button-primary">Zapisz zmiany</button>
			</p>
		</form>
	</div>
	<?php
}

/**
 * Automatyczne, idempotentne utworzenie podstrony /wygeneruj-projekt/, metadanych Rank Math (80+ pkt)
 * oraz pozycji "Wygeneruj projekt" w głównym menu nawigacyjnym sklepu izebra.pl.
 */
add_action( 'init', function() {
	if ( get_option( 'iz_card_generator_setup_v1', '' ) === '1' ) {
		return;
	}

	// Zabezpieczenie domenowe: działamy wyłącznie dla izebra.pl.
	$site_url = strtolower( (string) home_url( '/' ) );
	if ( strpos( $site_url, 'izebra' ) === false ) {
		return;
	}

	// Zapewnij katalog chroniony już przy pierwszym uruchomieniu.
	iz_card_get_protected_dir();

	$page_slug  = 'wygeneruj-projekt';
	$page_title = 'Wygeneruj projekt wizytówki online – Stwórz i zamów druk | iZebra';

	$seo_content = "[iz_card_generator]\n\n"
		. '<section class="iz-cg-seo-section" aria-label="Informacje o generatorze wizytówek online">'
		. '<div class="iz-cg-seo-container">'
		. '<h2>Generator wizytówek online – zaprojektuj i wydrukuj w drukarni iZebra.pl</h2>'
		. '<p>Nasz <strong>generator wizytówek online</strong> pozwala w kilka minut przygotować profesjonalny projekt wizytówki firmowej 90×50 mm i od razu przesłać go do druku w Warszawie lub z wysyłką na całą Polskę. Nie potrzebujesz programów graficznych ani wiedzy DTP — wystarczy wpisać dane kontaktowe, opisać swoją branżę dla asystenta AI i wybrać najlepszy układ wektorowy.</p>'
		. '<div class="iz-cg-seo-grid">'
		. '<div class="iz-cg-seo-card">'
		. '<h3>1. Sztuczna inteligencja + sprawdzone układy poligraficzne</h3>'
		. '<p>Opisz swój biznes (np. salon kosmetyczny, kancelaria prawna, usługi budowlane, IT), a nasz <strong>generator wizytówek online</strong> zaproponuje spójną paletę kolorów, typografię i układ dopasowany do branży. Możesz także dodać własne logo w formacie PNG, JPG lub SVG.</p>'
		. '</div>'
		. '<div class="iz-cg-seo-card">'
		. '<h3>2. Gotowy plik produkcyjny 96×56 mm (300 DPI) ze spadami 3 mm</h3>'
		. '<p>Każdy projekt zatwierdzony w kreatorze jest automatycznie generowany na serwerze w pełnej rozdzielczości 300 DPI z zachowaniem obowiązkowych spadów po 3 mm z każdej strony (format brutto 96×56 mm, format po przycięciu 90×50 mm) oraz bezpiecznych marginesów.</p>'
		. '</div>'
		. '<div class="iz-cg-seo-card">'
		. '<h3>3. Szybkie zamówienie druku — 200 szt. już od 55 zł</h3>'
		. '<p>Jednym kliknięciem dołączasz gotowy plik produkcyjny do koszyka z produktem <a href="' . esc_url( home_url( '/produkt/wizytowka/' ) ) . '">Wizytówki 90×50 mm na papierze kreda mat 350 g</a>. Potrzebujesz ekspresowej realizacji w 24h? Sprawdź również <a href="' . esc_url( home_url( '/produkt/wizytowki-expres/' ) ) . '">wizytówki EXPRESS</a>.</p>'
		. '</div>'
		. '</div>'
		. '<h2>Jak działa generator wizytówek online w iZebra.pl?</h2>'
		. '<ol class="iz-cg-seo-steps">'
		. '<li><strong>Uzupełnij dane na wizytówce:</strong> wpisz nazwę firmy, imię i nazwisko, stanowisko, telefon, adres e-mail, stronę WWW oraz adres siedziby. Opcjonalnie wgraj własne logo.</li>'
		. '<li><strong>Wybierz zadruk i styl AI:</strong> zdecyduj, czy potrzebujesz wizytówek jednostronnych (4+0) czy dwustronnych (4+4), a następnie kliknij <em>„Generuj propozycje AI”</em> lub wybierz gotowy szablon.</li>'
		. '<li><strong>Sprawdź podgląd i zamów druk:</strong> zweryfikuj poprawność danych na żywym podglądzie przodu i tyłu, a następnie kliknij <em>„Załącz projekt i zamów wizytówki”</em>. Plik produkcyjny bez znaku wodnego zostanie automatycznie przypisany do Twojego zamówienia.</li>'
		. '</ol>'
		. '<h3>Najczęściej zadawane pytania (FAQ) – generator wizytówek online</h3>'
		. '<div class="iz-cg-faq-list">'
		. '<details class="iz-cg-faq-item" open><summary>Czy znak wodny z podglądu pojawi się na wydrukowanych wizytówkach?</summary><p>Nie. Znak wodny <em>iZebra.pl – PODGLĄD</em> służy wyłącznie do zabezpieczenia ekranowego podglądu w niskiej rozdzielczości 72 DPI. Po kliknięciu przycisku zamówienia nasz serwer generuje czysty plik produkcyjny 300 DPI (96×56 mm ze spadami 3 mm) bez żadnego znaku wodnego.</p></details>'
		. '<details class="iz-cg-faq-item"><summary>Na jakim papierze drukowane są wizytówki z kreatora?</summary><p>Standardowo wizytówki trafiają do koszyka w najpopularniejszym wariancie: sztywny papier kreda mat 350 g, format 90×50 mm, nakład 200 sztuk (55 zł jednostronne / 70 zł dwustronne). W razie pytań o uszlachetnienia lub większy nakład skontaktuj się z nami przez stronę <a href="' . esc_url( home_url( '/kontakt/' ) ) . '">Kontakt</a> lub sprawdź <a href="' . esc_url( home_url( '/centrum-pomocy/' ) ) . '">Centrum pomocy</a>.</p></details>'
		. '<details class="iz-cg-faq-item"><summary>Czy mogę wgrać własne logo do generatora wizytówek online?</summary><p>Tak. Kreator obsługuje pliki logo w formatach PNG (najlepiej z przezroczystym tłem), JPG oraz SVG. Logo jest automatycznie skalowane i umieszczane w bezpiecznej strefie druku.</p></details>'
		. '<details class="iz-cg-faq-item"><summary>Potrzebuję bardziej rozbudowanego projektu graficznego — co zrobić?</summary><p>Oprócz szybkiego generatora online oferujemy indywidualne usługi graficzne — zobacz szczegóły w zakładce <a href="' . esc_url( home_url( '/projekty/' ) ) . '">Projekty graficzne</a>.</p></details>'
		. '</div>'
		. '</div>'
		. '</section>';

	$existing_page = get_page_by_path( $page_slug, OBJECT, 'page' );
	if ( $existing_page && ! is_wp_error( $existing_page ) ) {
		$page_id = (int) $existing_page->ID;
		if ( strpos( (string) $existing_page->post_content, '[iz_card_generator]' ) === false ) {
			wp_update_post(
				array(
					'ID'           => $page_id,
					'post_title'   => $page_title,
					'post_status'  => 'publish',
					'post_content' => $seo_content,
				)
			);
		}
	} else {
		$page_id = wp_insert_post(
			array(
				'post_title'     => $page_title,
				'post_name'      => $page_slug,
				'post_content'   => $seo_content,
				'post_status'    => 'publish',
				'post_type'      => 'page',
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			),
			true
		);
		if ( is_wp_error( $page_id ) ) {
			return;
		}
		$page_id = (int) $page_id;
	}

	if ( $page_id > 0 ) {
		update_post_meta( $page_id, '_wp_page_template', 'page-full-width.php' );

		// Optymalizacja Rank Math (80+ pkt dla frazy "generator wizytówek online").
		update_post_meta( $page_id, 'rank_math_focus_keyword', 'generator wizytówek online' );
		update_post_meta( $page_id, 'rank_math_title', 'Generator wizytówek online – Wygeneruj projekt i zamów druk | iZebra' );
		update_post_meta( $page_id, 'rank_math_description', 'Generator wizytówek online iZebra.pl – stwórz projekt wizytówki 90×50 mm ze spadami 3 mm z pomocą AI, zobacz podgląd i zamów druk 200 szt. za 55 zł.' );
		update_post_meta( $page_id, 'rank_math_robots', array( 'index', 'follow' ) );
		update_post_meta( $page_id, 'rank_math_canonical_url', home_url( '/wygeneruj-projekt/' ) );

		// Dodaj pozycję "Wygeneruj projekt" do głównego menu nawigacyjnego (bez duplikowania).
		$locations = get_nav_menu_locations();
		$menu_id   = ! empty( $locations['primary'] ) ? (int) $locations['primary'] : 0;
		if ( $menu_id <= 0 ) {
			$all_menus = wp_get_nav_menus();
			if ( ! empty( $all_menus ) && isset( $all_menus[0]->term_id ) ) {
				$menu_id = (int) $all_menus[0]->term_id;
			}
		}

		if ( $menu_id > 0 ) {
			$menu_items = wp_get_nav_menu_items( $menu_id );
			$already_in = false;
			if ( is_array( $menu_items ) ) {
				foreach ( $menu_items as $item ) {
					$item_url = isset( $item->url ) ? (string) $item->url : '';
					if ( (int) $item->object_id === $page_id || strpos( $item_url, '/wygeneruj-projekt' ) !== false ) {
						$already_in = true;
						break;
					}
				}
			}
			if ( ! $already_in ) {
				wp_update_nav_menu_item(
					$menu_id,
					0,
					array(
						'menu-item-title'     => 'Wygeneruj projekt',
						'menu-item-object-id' => $page_id,
						'menu-item-object'    => 'page',
						'menu-item-type'      => 'post_type',
						'menu-item-status'    => 'publish',
						'menu-item-classes'   => 'iz-nav-generator-link',
					)
				);
			}
		}
	}

	flush_rewrite_rules( false );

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

	update_option( 'iz_card_generator_setup_v1', '1', false );
}, 25 );

/**
 * Kolejkowanie stylów i skryptów generatora wyłącznie na podstronie z kreatorem.
 */
function iz_card_enqueue_assets() {
	static $enqueued = false;
	if ( $enqueued ) {
		return;
	}
	$enqueued = true;

	$dir = get_stylesheet_directory();
	$uri = get_stylesheet_directory_uri();

	$css_file = $dir . '/assets/css/iz-card-generator.css';
	$js_file  = $dir . '/assets/js/iz-card-generator.js';

	wp_enqueue_style(
		'iz-card-generator-css',
		$uri . '/assets/css/iz-card-generator.css',
		array(),
		file_exists( $css_file ) ? (string) filemtime( $css_file ) : IZ_CHILD_VERSION
	);

	wp_enqueue_script(
		'iz-card-generator-js',
		$uri . '/assets/js/iz-card-generator.js',
		array(),
		file_exists( $js_file ) ? (string) filemtime( $js_file ) : IZ_CHILD_VERSION,
		true
	);

	wp_localize_script(
		'iz-card-generator-js',
		'IZ_CARD_GEN',
		array(
			'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( 'iz_card_gen_nonce' ),
			'aiLimit'      => IZ_CARD_AI_DAILY_LIMIT,
			'aiRemaining'  => iz_card_get_ai_remaining_quota(),
			'productId'    => IZ_CARD_PRODUCT_ID,
			'priceSingle'  => '55 zł',
			'priceDouble'  => '70 zł',
			'cartUrl'      => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/koszyk/' ),
			'watermarkTxt' => 'iZebra.pl – PODGLĄD',
		)
	);
}

add_action( 'wp_enqueue_scripts', function() {
	if ( is_page( 'wygeneruj-projekt' ) ) {
		iz_card_enqueue_assets();
	}
}, 40 );

/**
 * Zwraca adres IP klienta na potrzeby limitu bezpieczeństwa AI.
 */
function iz_card_get_client_ip() {
	$candidates = array();
	if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
		$candidates[] = (string) wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] );
	}
	if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
		$parts        = explode( ',', (string) wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
		$candidates[] = trim( (string) $parts[0] );
	}
	if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
		$candidates[] = (string) wp_unslash( $_SERVER['REMOTE_ADDR'] );
	}
	foreach ( $candidates as $ip ) {
		if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return $ip;
		}
	}
	return '0.0.0.0';
}

/**
 * Zwraca token sesyjny z ciasteczka (lub generuje nowy dla limitu AI).
 */
function iz_card_get_session_token() {
	if ( ! empty( $_COOKIE['iz_cg_sid'] ) ) {
		$tok = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) wp_unslash( $_COOKIE['iz_cg_sid'] ) );
		if ( strlen( $tok ) >= 12 ) {
			return substr( $tok, 0, 48 );
		}
	}
	return '';
}

/**
 * Sprawdza pozostałą liczbę generowań AI na dobę dla bieżącej sesji/IP.
 */
function iz_card_get_ai_remaining_quota() {
	$ip_key  = 'iz_cg_ai_ip_' . substr( hash( 'sha256', iz_card_get_client_ip() . '|' . wp_salt( 'auth' ) ), 0, 24 );
	$ip_used = (int) get_transient( $ip_key );

	$sid      = iz_card_get_session_token();
	$sid_used = 0;
	if ( $sid !== '' ) {
		$sid_key  = 'iz_cg_ai_sid_' . substr( hash( 'sha256', $sid . '|' . wp_salt( 'auth' ) ), 0, 24 );
		$sid_used = (int) get_transient( $sid_key );
	}

	$used = max( $ip_used, $sid_used );
	return max( 0, IZ_CARD_AI_DAILY_LIMIT - $used );
}

/**
 * Inkrementuje licznik użyć AI na dobę (zarówno po IP, jak i po tokenie sesyjnym).
 */
function iz_card_increment_ai_quota() {
	$ip_key  = 'iz_cg_ai_ip_' . substr( hash( 'sha256', iz_card_get_client_ip() . '|' . wp_salt( 'auth' ) ), 0, 24 );
	$ip_used = (int) get_transient( $ip_key );
	set_transient( $ip_key, $ip_used + 1, DAY_IN_SECONDS );

	$sid = iz_card_get_session_token();
	if ( $sid === '' ) {
		$sid = wp_generate_password( 24, false, false );
		if ( ! headers_sent() ) {
			setcookie( 'iz_cg_sid', $sid, time() + DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		}
	}
	$sid_key  = 'iz_cg_ai_sid_' . substr( hash( 'sha256', $sid . '|' . wp_salt( 'auth' ) ), 0, 24 );
	$sid_used = (int) get_transient( $sid_key );
	set_transient( $sid_key, $sid_used + 1, DAY_IN_SECONDS );

	return max( 0, IZ_CARD_AI_DAILY_LIMIT - max( $ip_used + 1, $sid_used + 1 ) );
}

/**
 * Shortcode [iz_card_generator] — kompletny interfejs kreatora wizytówek.
 */
add_shortcode( 'iz_card_generator', function() {
	iz_card_enqueue_assets();
	$remaining = iz_card_get_ai_remaining_quota();

	ob_start();
	?>
	<div class="iz-cg-app" id="iz-cg-app">
		<div class="iz-cg-hero">
			<div class="iz-cg-hero__badge">Kreator AI + Silnik Wektorowy 300 DPI</div>
			<h1 class="iz-cg-hero__title">Generator wizytówek online</h1>
			<p class="iz-cg-hero__subtitle">Wpisz dane firmowe, opisz swoją branżę dla AI, sprawdź podgląd przodu i tyłu (90×50 mm + spady 3 mm) i jednym kliknięciem zamów wydruk w drukarni iZebra.pl.</p>
		</div>

		<div class="iz-cg-workspace">
			<!-- LEWA KOLUMNA: FORMULARZ -->
			<div class="iz-cg-panel iz-cg-panel--form">
				<div class="iz-cg-section">
					<div class="iz-cg-section__head">
						<span class="iz-cg-step-num">1</span>
						<h2>Asystent AI – dobierz styl i kolory</h2>
					</div>
					<label class="iz-cg-label" for="iz-cg-ai-prompt">Opisz swoją branżę i styl (np. salon kosmetyczny, złoto i beż, styl minimalistyczny)</label>
					<textarea id="iz-cg-ai-prompt" class="iz-cg-textarea" rows="2" maxlength="320" placeholder="Opisz swoją branżę i styl (np. salon kosmetyczny, złoto i beż, styl minimalistyczny)"></textarea>
					<span class="iz-cg-hint">Bezpieczeństwo cięcia na gilotynie: bez ramek wokół 4 krawędzi — stosujemy wyłącznie akcent przy jednej krawędzi (ze spadem 3 mm) lub czysty układ typograficzny.</span>
					<div class="iz-cg-ai-bar">
						<button type="button" class="iz-cg-btn iz-cg-btn--ai" id="iz-cg-ai-btn">
							<span class="iz-cg-btn__icon" aria-hidden="true">&#10024;</span>
							<span>Generuj propozycje AI</span>
						</button>
						<span class="iz-cg-ai-quota" id="iz-cg-ai-quota">Pozostało dzisiaj: <strong><?php echo esc_html( (string) $remaining ); ?>/<?php echo esc_html( (string) IZ_CARD_AI_DAILY_LIMIT ); ?></strong></span>
					</div>
					<div class="iz-cg-ai-status" id="iz-cg-ai-status" aria-live="polite"></div>
					<div class="iz-cg-proposals" id="iz-cg-proposals" hidden></div>
				</div>

				<div class="iz-cg-section">
					<div class="iz-cg-section__head">
						<span class="iz-cg-step-num">2</span>
						<h2>Dane na wizytówce</h2>
					</div>

					<div class="iz-cg-grid-2">
						<div class="iz-cg-field">
							<label class="iz-cg-label" for="iz-cg-company">Nazwa firmy *</label>
							<input type="text" id="iz-cg-company" class="iz-cg-input" maxlength="60" value="Studio Urody Lumina" placeholder="np. Studio Urody Lumina">
						</div>
						<div class="iz-cg-field">
							<label class="iz-cg-label" for="iz-cg-fullname">Imię i nazwisko (opcjonalne)</label>
							<input type="text" id="iz-cg-fullname" class="iz-cg-input" maxlength="60" value="Anna Kowalska" placeholder="np. Anna Kowalska (możesz zostawić puste)">
						</div>
					</div>

					<div class="iz-cg-grid-2">
						<div class="iz-cg-field">
							<label class="iz-cg-label" for="iz-cg-role">Stanowisko / specjalizacja</label>
							<input type="text" id="iz-cg-role" class="iz-cg-input" maxlength="60" value="Kosmetolog &amp; Właścicielka" placeholder="np. Dyrektor Handlowy">
						</div>
						<div class="iz-cg-field">
							<label class="iz-cg-label" for="iz-cg-phone">Telefon</label>
							<input type="text" id="iz-cg-phone" class="iz-cg-input" maxlength="32" value="+48 504 444 498" placeholder="+48 500 000 000">
						</div>
					</div>

					<div class="iz-cg-grid-2">
						<div class="iz-cg-field">
							<label class="iz-cg-label" for="iz-cg-email">Adres e-mail</label>
							<input type="email" id="iz-cg-email" class="iz-cg-input" maxlength="70" value="kontakt@lumina-studio.pl" placeholder="biuro@twojafirma.pl">
						</div>
						<div class="iz-cg-field">
							<label class="iz-cg-label" for="iz-cg-website">Strona WWW</label>
							<input type="text" id="iz-cg-website" class="iz-cg-input" maxlength="70" value="www.lumina-studio.pl" placeholder="www.twojafirma.pl">
						</div>
					</div>

					<div class="iz-cg-field">
						<label class="iz-cg-label" for="iz-cg-address">Adres / miasto</label>
						<input type="text" id="iz-cg-address" class="iz-cg-input" maxlength="90" value="ul. Mokotowska 42, 00-543 Warszawa" placeholder="ul. Przykładowa 10, Warszawa">
					</div>

					<label class="iz-cg-checkbox-row iz-cg-checkbox-row--icons">
						<input type="checkbox" id="iz-cg-show-icons" checked>
						<span>Pokaż ikonki przy danych kontaktowych (telefon, e-mail, WWW, adres)</span>
					</label>

					<div class="iz-cg-grid-2 iz-cg-grid-2--align">
						<div class="iz-cg-field">
							<label class="iz-cg-label" for="iz-cg-logo">Własne logo (PNG / JPG / SVG, opcjonalne)</label>
							<div class="iz-cg-upload-row">
								<input type="file" id="iz-cg-logo" class="iz-cg-file-input" accept=".png,.jpg,.jpeg,.svg,image/png,image/jpeg,image/svg+xml">
								<button type="button" class="iz-cg-btn iz-cg-btn--ghost" id="iz-cg-logo-clear" hidden>Usuń logo</button>
							</div>
							<label class="iz-cg-checkbox-row">
								<input type="checkbox" id="iz-cg-logo-remove-bg" checked>
								<span>Automatycznie usuń białe tło z logo</span>
							</label>
							<span class="iz-cg-hint" id="iz-cg-logo-hint">Maks. 2 MB. Białe tło z JPG/PNG usuwane automatycznie.</span>
						</div>

						<div class="iz-cg-field">
							<span class="iz-cg-label">Wariant zadruku</span>
							<div class="iz-cg-sides-toggle" role="radiogroup" aria-label="Wariant zadruku">
								<label class="iz-cg-radio-pill is-active">
									<input type="radio" name="iz_cg_sides" value="single" checked>
									<span>Jednostronne (4+0)</span>
								</label>
								<label class="iz-cg-radio-pill">
									<input type="radio" name="iz_cg_sides" value="double">
									<span>Dwustronne (4+4)</span>
								</label>
							</div>
						</div>
					</div>
				</div>

				<div class="iz-cg-section">
					<div class="iz-cg-section__head">
						<span class="iz-cg-step-num">3</span>
						<h2>Szablon wektorowy i kolorystyka</h2>
					</div>

					<div class="iz-cg-templates" id="iz-cg-templates" role="group" aria-label="Wybierz układ szablonu">
						<button type="button" class="iz-cg-tpl-btn is-active" data-layout="minimal-split">Lewy pas koloru</button>
						<button type="button" class="iz-cg-tpl-btn" data-layout="luxury-edge">Prawy akcent</button>
						<button type="button" class="iz-cg-tpl-btn" data-layout="modern-diagonal">Nowoczesny skos</button>
						<button type="button" class="iz-cg-tpl-btn" data-layout="geo-accent">Dolny pasek</button>
						<button type="button" class="iz-cg-tpl-btn" data-layout="editorial-clean">Górny pasek</button>
						<button type="button" class="iz-cg-tpl-btn" data-layout="dark-executive">Ciemny prestiż</button>
					</div>

					<div class="iz-cg-colors-row">
						<label class="iz-cg-color-pick">
							<span>Tło przodu</span>
							<input type="color" id="iz-cg-bg-front" value="#FFFFFF">
						</label>
						<label class="iz-cg-color-pick">
							<span>Kolor akcentu</span>
							<input type="color" id="iz-cg-accent" value="#00A8B5">
						</label>
						<label class="iz-cg-color-pick">
							<span>Tekst główny</span>
							<input type="color" id="iz-cg-text-primary" value="#111827">
						</label>
						<label class="iz-cg-color-pick">
							<span>Tło tyłu</span>
							<input type="color" id="iz-cg-bg-back" value="#0F172A">
						</label>
					</div>
				</div>
			</div>

			<!-- PRAWA KOLUMNA: CHRONIONY PODGLĄD 72 DPI -->
			<div class="iz-cg-panel iz-cg-panel--preview">
				<div class="iz-cg-preview-header">
					<div>
						<h2>Podgląd wizytówki (90×50 mm + spady 3 mm)</h2>
						<p class="iz-cg-preview-meta">Podgląd ekranowy 72 DPI ze znakiem wodnym. Plik do druku generujemy w <strong>300 DPI bez znaku wodnego</strong>.</p>
					</div>
					<span class="iz-cg-shield-badge" title="Podgląd chroniony przed zapisem">Podgląd chroniony</span>
				</div>

				<div class="iz-cg-protected-stage" id="iz-cg-protected-stage" oncontextmenu="return false;">
					<div class="iz-cg-stage-cards" id="iz-cg-stage-cards">
						<div class="iz-cg-card-wrap">
							<div class="iz-cg-card-label">
								<span>PRZÓD (AWERS)</span>
								<span class="iz-cg-card-dim">96×56 mm brutto · cięcie 90×50 mm</span>
							</div>
							<div class="iz-cg-canvas-frame">
								<canvas id="iz-cg-canvas-front" width="272" height="159" aria-label="Podgląd przodu wizytówki"></canvas>
								<div class="iz-cg-canvas-guard" aria-hidden="true"></div>
							</div>
						</div>

						<div class="iz-cg-card-wrap" id="iz-cg-back-wrap" hidden>
							<div class="iz-cg-card-label">
								<span>TYŁ (REWERS)</span>
								<span class="iz-cg-card-dim">96×56 mm brutto · cięcie 90×50 mm</span>
							</div>
							<div class="iz-cg-canvas-frame">
								<canvas id="iz-cg-canvas-back" width="272" height="159" aria-label="Podgląd tyłu wizytówki"></canvas>
								<div class="iz-cg-canvas-guard" aria-hidden="true"></div>
							</div>
						</div>
					</div>

					<!-- Nakładka ochronna przy próbie Print Screen / utracie fokusu -->
					<div class="iz-cg-blur-overlay" id="iz-cg-blur-overlay" hidden>
						<div class="iz-cg-blur-overlay__box">
							<div class="iz-cg-blur-overlay__icon" aria-hidden="true">&#128274;</div>
							<p class="iz-cg-blur-overlay__text">Podgląd chroniony – załącz projekt do zamówienia w iZebra.pl</p>
							<button type="button" class="iz-cg-btn iz-cg-btn--restore" id="iz-cg-restore-btn">Wróć do podglądu</button>
						</div>
					</div>
				</div>

				<div class="iz-cg-legend">
					<span class="iz-cg-legend__item"><i class="iz-cg-legend__line iz-cg-legend__line--trim"></i> Przerywana linia = linia cięcia (90×50 mm)</span>
					<span class="iz-cg-legend__item"><i class="iz-cg-legend__line iz-cg-legend__line--bleed"></i> Zewnętrzny pas = spad 3 mm</span>
				</div>

				<div class="iz-cg-order-box">
					<div class="iz-cg-order-specs">
						<span><strong>Papier:</strong> Kreda mat 350 g</span>
						<span><strong>Format:</strong> 90×50 mm (spady 3 mm)</span>
						<span><strong>Plik:</strong> PDF 300 DPI bez znaku wodnego</span>
					</div>
					<button type="button" class="iz-cg-btn iz-cg-btn--order" id="iz-cg-order-btn">
						Załącz projekt i zamów wizytówki (200 szt. / 55 zł) &rarr;
					</button>
					<div class="iz-cg-order-status" id="iz-cg-order-status" aria-live="polite"></div>
				</div>
			</div>
		</div>

		<div class="iz-cg-print-blocked" aria-hidden="true">
			Podgląd wizytówki w kreatorze iZebra.pl jest chroniony przed drukowaniem. Aby otrzymać pełnowartościowy wydruk 300 DPI, załącz projekt do zamówienia w sklepie iZebra.pl.
		</div>
	</div>
	<?php
	return ob_get_clean();
} );

/**
 * Walidacja koloru HEX.
 */
function iz_card_sanitize_hex( $color, $fallback = '#00A8B5' ) {
	$color = trim( (string) $color );
	if ( preg_match( '/^#[0-9a-fA-F]{6}$/', $color ) ) {
		return strtoupper( $color );
	}
	return $fallback;
}

/**
 * Inteligentny silnik słów kluczowych (fallback 0 zł / brak klucza Gemini API).
 */
function iz_card_intelligent_fallback_proposals( $prompt ) {
	$p = mb_strtolower( trim( (string) $prompt ), 'UTF-8' );

	// Domyślny zestaw (iZebra Aqua / Biznes / Prestiż)
	$proposals = array(
		array(
			'title'         => 'Nowoczesny Aqua',
			'layout'        => 'minimal-split',
			'fontPair'      => 'sans-modern',
			'backPattern'   => 'top-bar',
			'bgFront'       => '#FFFFFF',
			'bgBack'        => '#0F172A',
			'accent'        => '#00A8B5',
			'textPrimary'   => '#111827',
			'textSecondary' => '#4B5563',
			'textBack'      => '#FFFFFF',
			'tagline'       => 'Jakość i profesjonalizm',
		),
		array(
			'title'         => 'Klasyczny Biznes',
			'layout'        => 'editorial-clean',
			'fontPair'      => 'serif-luxury',
			'backPattern'   => 'bottom-bar',
			'bgFront'       => '#F8FAFC',
			'bgBack'        => '#1E293B',
			'accent'        => '#0E7490',
			'textPrimary'   => '#0F172A',
			'textSecondary' => '#475569',
			'textBack'      => '#F8FAFC',
			'tagline'       => 'Zaufany partner w biznesie',
		),
		array(
			'title'         => 'Ciemny Prestiż',
			'layout'        => 'dark-executive',
			'fontPair'      => 'geometric-tech',
			'backPattern'   => 'monogram',
			'bgFront'       => '#111827',
			'bgBack'        => '#00A8B5',
			'accent'        => '#00A8B5',
			'textPrimary'   => '#F9FAFB',
			'textSecondary' => '#CBD5E1',
			'textBack'      => '#FFFFFF',
			'tagline'       => 'Nowoczesne rozwiązania',
		),
	);

	// Dopasowanie branżowe i kolorystyczne
	if ( preg_match( '/kosmety|beauty|urod|spa|paznok|fryzj|makija|estet|złot|zlot|beż|bez/u', $p ) ) {
		$proposals = array(
			array(
				'title'         => 'Złoto i Beż Minimal',
				'layout'        => 'luxury-edge',
				'fontPair'      => 'serif-luxury',
				'backPattern'   => 'bottom-bar',
				'bgFront'       => '#FAF6F0',
				'bgBack'        => '#2A231D',
				'accent'        => '#C6A15B',
				'textPrimary'   => '#2B231E',
				'textSecondary' => '#73655A',
				'textBack'      => '#F6EBD8',
				'tagline'       => 'Naturalne piękno i elegancja',
			),
			array(
				'title'         => 'Pudrowy Glamour',
				'layout'        => 'minimal-split',
				'fontPair'      => 'serif-luxury',
				'backPattern'   => 'monogram',
				'bgFront'       => '#FFF9F7',
				'bgBack'        => '#C6A15B',
				'accent'        => '#B8894A',
				'textPrimary'   => '#2F2421',
				'textSecondary' => '#7A645E',
				'textBack'      => '#FFFFFF',
				'tagline'       => 'Chwila relaksu dla Ciebie',
			),
			array(
				'title'         => 'Czarny & Złoty Luksus',
				'layout'        => 'dark-executive',
				'fontPair'      => 'serif-luxury',
				'backPattern'   => 'top-bar',
				'bgFront'       => '#1A1715',
				'bgBack'        => '#F5EFE6',
				'accent'        => '#D4AF37',
				'textPrimary'   => '#F8F4EC',
				'textSecondary' => '#C9BFA9',
				'textBack'      => '#221C18',
				'tagline'       => 'Ekskluzywna pielęgnacja',
			),
		);
	} elseif ( preg_match( '/praw|kancelar|adwokat|radca|notar|finans|księg|ksieg|podatk|doradz|granat/u', $p ) ) {
		$proposals = array(
			array(
				'title'         => 'Kancelaria Granat & Złoto',
				'layout'        => 'luxury-edge',
				'fontPair'      => 'serif-luxury',
				'backPattern'   => 'bottom-bar',
				'bgFront'       => '#FFFFFF',
				'bgBack'        => '#10213A',
				'accent'        => '#B5945B',
				'textPrimary'   => '#10213A',
				'textSecondary' => '#475569',
				'textBack'      => '#F8FAFC',
				'tagline'       => 'Rzetelność i poufność',
			),
			array(
				'title'         => 'Prestiżowy Granat',
				'layout'        => 'dark-executive',
				'fontPair'      => 'serif-luxury',
				'backPattern'   => 'monogram',
				'bgFront'       => '#0F1E36',
				'bgBack'        => '#F8F6F2',
				'accent'        => '#C7A462',
				'textPrimary'   => '#FFFFFF',
				'textSecondary' => '#CBD5E1',
				'textBack'      => '#0F1E36',
				'tagline'       => 'Skuteczne doradztwo',
			),
			array(
				'title'         => 'Klasyczny Edytorial',
				'layout'        => 'editorial-clean',
				'fontPair'      => 'serif-luxury',
				'backPattern'   => 'top-bar',
				'bgFront'       => '#F9F8F5',
				'bgBack'        => '#1E293B',
				'accent'        => '#1D4ED8',
				'textPrimary'   => '#0F172A',
				'textSecondary' => '#475569',
				'textBack'      => '#FFFFFF',
				'tagline'       => 'Doświadczenie i zaufanie',
			),
		);
	} elseif ( preg_match( '/budow|remont|architekt|wnętrz|wnetrz|nieruchom|dewelop|stolar|hydraul|elektr|mechan|auto|warsztat/u', $p ) ) {
		$proposals = array(
			array(
				'title'         => 'Industrialny Skos',
				'layout'        => 'modern-diagonal',
				'fontPair'      => 'geometric-tech',
				'backPattern'   => 'left-bar',
				'bgFront'       => '#FFFFFF',
				'bgBack'        => '#1F2937',
				'accent'        => '#EAB308',
				'textPrimary'   => '#111827',
				'textSecondary' => '#4B5563',
				'textBack'      => '#FFFFFF',
				'tagline'       => 'Solidne wykonanie na lata',
			),
			array(
				'title'         => 'Grafit & Pomarańcz',
				'layout'        => 'dark-executive',
				'fontPair'      => 'geometric-tech',
				'backPattern'   => 'top-bar',
				'bgFront'       => '#1C1917',
				'bgBack'        => '#EA580C',
				'accent'        => '#F97316',
				'textPrimary'   => '#FAFAF9',
				'textSecondary' => '#D6D3D1',
				'textBack'      => '#FFFFFF',
				'tagline'       => 'Precyzja i terminowość',
			),
			array(
				'title'         => 'Architektura Minimal',
				'layout'        => 'geo-accent',
				'fontPair'      => 'sans-modern',
				'backPattern'   => 'bottom-bar',
				'bgFront'       => '#F5F5F4',
				'bgBack'        => '#292524',
				'accent'        => '#0F766E',
				'textPrimary'   => '#1C1917',
				'textSecondary' => '#57534E',
				'textBack'      => '#F5F5F4',
				'tagline'       => 'Przestrzeń zaprojektowana dla Ciebie',
			),
		);
	} elseif ( preg_match( '/it\b|tech|software|program|web|digital|marketing|agencj|startup|cyber/u', $p ) ) {
		$proposals = array(
			array(
				'title'         => 'Cyber Dark Tech',
				'layout'        => 'dark-executive',
				'fontPair'      => 'geometric-tech',
				'backPattern'   => 'dots',
				'bgFront'       => '#0B1120',
				'bgBack'        => '#00A8B5',
				'accent'        => '#06B6D4',
				'textPrimary'   => '#F8FAFC',
				'textSecondary' => '#94A3B8',
				'textBack'      => '#FFFFFF',
				'tagline'       => 'Innowacje napędzane technologią',
			),
			array(
				'title'         => 'Geo Indigo',
				'layout'        => 'geo-accent',
				'fontPair'      => 'geometric-tech',
				'backPattern'   => 'top-bar',
				'bgFront'       => '#FFFFFF',
				'bgBack'        => '#1E1B4B',
				'accent'        => '#4F46E5',
				'textPrimary'   => '#0F172A',
				'textSecondary' => '#475569',
				'textBack'      => '#FFFFFF',
				'tagline'       => 'Nowoczesne rozwiązania cyfrowe',
			),
			array(
				'title'         => 'Minimal Split',
				'layout'        => 'minimal-split',
				'fontPair'      => 'sans-modern',
				'backPattern'   => 'monogram',
				'bgFront'       => '#F8FAFC',
				'bgBack'        => '#0F172A',
				'accent'        => '#00A8B5',
				'textPrimary'   => '#0F172A',
				'textSecondary' => '#64748B',
				'textBack'      => '#F8FAFC',
				'tagline'       => 'Technologia w służbie biznesu',
			),
		);
	} elseif ( preg_match( '/medy|lekarz|stomat|dentyst|fizjo|rehabilit|psycholog|zdrow|klinik|optyk/u', $p ) ) {
		$proposals = array(
			array(
				'title'         => 'Kliniczna Świeżość',
				'layout'        => 'minimal-split',
				'fontPair'      => 'sans-modern',
				'backPattern'   => 'dots',
				'bgFront'       => '#FFFFFF',
				'bgBack'        => '#0E7490',
				'accent'        => '#00A8B5',
				'textPrimary'   => '#0F172A',
				'textSecondary' => '#475569',
				'textBack'      => '#FFFFFF',
				'tagline'       => 'Troska o Twoje zdrowie',
			),
			array(
				'title'         => 'Spokojna Mięta',
				'layout'        => 'editorial-clean',
				'fontPair'      => 'sans-modern',
				'backPattern'   => 'top-bar',
				'bgFront'       => '#F0FDFA',
				'bgBack'        => '#134E4A',
				'accent'        => '#0D9488',
				'textPrimary'   => '#134E4A',
				'textSecondary' => '#475569',
				'textBack'      => '#F0FDFA',
				'tagline'       => 'Nowoczesna opieka medyczna',
			),
			array(
				'title'         => 'Czysty Błękit',
				'layout'        => 'geo-accent',
				'fontPair'      => 'sans-modern',
				'backPattern'   => 'bottom-bar',
				'bgFront'       => '#FFFFFF',
				'bgBack'        => '#0369A1',
				'accent'        => '#0284C7',
				'textPrimary'   => '#0C4A6E',
				'textSecondary' => '#475569',
				'textBack'      => '#FFFFFF',
				'tagline'       => 'Profesjonalizm i empatia',
			),
		);
	} elseif ( preg_match( '/eko|eco|ogród|ogrod|floryst|kwiat|natura|zieleń|zielen|zielon|bio|vegan|kawiarn|gastron|restaur/u', $p ) ) {
		$proposals = array(
			array(
				'title'         => 'Botaniczna Zieleń',
				'layout'        => 'luxury-edge',
				'fontPair'      => 'serif-luxury',
				'backPattern'   => 'bottom-bar',
				'bgFront'       => '#F7FAF5',
				'bgBack'        => '#1B4332',
				'accent'        => '#2D6A4F',
				'textPrimary'   => '#1B4332',
				'textSecondary' => '#52796F',
				'textBack'      => '#F7FAF5',
				'tagline'       => 'Blisko natury',
			),
			array(
				'title'         => 'Naturalny Kraft & Oliwa',
				'layout'        => 'minimal-split',
				'fontPair'      => 'sans-modern',
				'backPattern'   => 'top-bar',
				'bgFront'       => '#FAF7F0',
				'bgBack'        => '#3F6212',
				'accent'        => '#65A30D',
				'textPrimary'   => '#292524',
				'textSecondary' => '#57534E',
				'textBack'      => '#FAF7F0',
				'tagline'       => 'Świeżość i pasja',
			),
			array(
				'title'         => 'Ciemny Szmaragd',
				'layout'        => 'dark-executive',
				'fontPair'      => 'serif-luxury',
				'backPattern'   => 'monogram',
				'bgFront'       => '#132A1E',
				'bgBack'        => '#D8F3DC',
				'accent'        => '#74C69D',
				'textPrimary'   => '#F1FAEE',
				'textSecondary' => '#B7E4C7',
				'textBack'      => '#132A1E',
				'tagline'       => 'Harmonia i styl',
			),
		);
	}

	// Nadpisanie akcentu jeśli użytkownik wskazał konkretny kolor w opisie
	if ( preg_match( '/czerwon|karmin|bordo/u', $p ) ) {
		$proposals[0]['accent'] = '#DC2626';
	} elseif ( preg_match( '/róż|rozow|fuksj|magenta/u', $p ) ) {
		$proposals[0]['accent'] = '#DB2777';
	} elseif ( preg_match( '/fiolet|lawend/u', $p ) ) {
		$proposals[0]['accent'] = '#7C3AED';
	}

	return $proposals;
}

/**
 * AJAX: Generowanie 3 propozycji wizytówki przez Gemini API (z bezpiecznym fallbackiem i limitem 5/dobę).
 */
add_action( 'wp_ajax_iz_card_ai_propose', 'iz_card_ajax_ai_propose' );
add_action( 'wp_ajax_nopriv_iz_card_ai_propose', 'iz_card_ajax_ai_propose' );

function iz_card_ajax_ai_propose() {
	check_ajax_referer( 'iz_card_gen_nonce', 'nonce' );

	$remaining_before = iz_card_get_ai_remaining_quota();
	if ( $remaining_before <= 0 ) {
		wp_send_json_error(
			array(
				'message'   => 'Wykorzystano dzienny limit 5 generowań AI na sesję/IP. Nadal możesz ręcznie dostosować układ, kolory i zamówić wydruk.',
				'remaining' => 0,
			),
			429
		);
	}

	$prompt  = isset( $_POST['prompt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['prompt'] ) ) : '';
	$company = isset( $_POST['company'] ) ? sanitize_text_field( wp_unslash( $_POST['company'] ) ) : '';
	$prompt  = mb_substr( trim( $prompt ), 0, 320, 'UTF-8' );

	if ( $prompt === '' ) {
		wp_send_json_error(
			array(
				'message'   => 'Wpisz krótki opis swojej branży i stylu (np. „salon kosmetyczny, złoto i beż, styl minimalistyczny”).',
				'remaining' => $remaining_before,
			),
			400
		);
	}

	$allowed_layouts  = array( 'minimal-split', 'luxury-edge', 'modern-diagonal', 'geo-accent', 'editorial-clean', 'dark-executive' );
	$allowed_fonts    = array( 'sans-modern', 'serif-luxury', 'geometric-tech' );
	$allowed_patterns = array( 'monogram', 'top-bar', 'bottom-bar', 'left-bar', 'dots' );

	$proposals = array();
	$source    = 'smart_engine';
	$api_key   = iz_card_get_gemini_api_key();

	if ( $api_key !== '' ) {
		$sys_instruction = 'Jesteś dyrektorem artystycznym drukarni iZebra.pl. Na podstawie opisu branży i stylu klienta zaproponuj dokładnie 3 zróżnicowane, estetyczne i wysokokontrastowe projekty wizytówki 90x50 mm (format brutto ze spadami 96x56 mm). KRYTYCZNA ZASADA POLIGRAFICZNA (CIĘCIE NA GILOTYNIE): projekt NIE MOŻE zawierać ramek obwodowych ani obramowań wokół 4 krawędzi wizytówki. Dozwolony jest wyłącznie jednolity pasek/akcent kolorystyczny przy jednej krawędzi (lewej, prawej, górnej lub dolnej, wyprowadzony pełnym spadem 3 mm poza linię cięcia) albo czysty układ typograficzny bez obramowania. Zwróć WYŁĄCZNIE poprawny obiekt JSON w formacie: {"proposals":[{"title":"...","layout":"minimal-split|luxury-edge|modern-diagonal|geo-accent|editorial-clean|dark-executive","fontPair":"sans-modern|serif-luxury|geometric-tech","backPattern":"monogram|top-bar|bottom-bar|left-bar|dots","bgFront":"#FFFFFF","bgBack":"#111827","accent":"#00A8B5","textPrimary":"#111827","textSecondary":"#4B5563","textBack":"#FFFFFF","tagline":"krótkie hasło po polsku max 38 znaków"}]}. Zadbaj o wysoki kontrast tekstu względem tła!';

		$user_msg = 'Branża i styl klienta: ' . $prompt . ( $company !== '' ? ' | Nazwa firmy: ' . $company : '' );

		$payload = array(
			'contents'         => array(
				array(
					'role'  => 'user',
					'parts' => array(
						array( 'text' => $sys_instruction . "\n\n" . $user_msg ),
					),
				),
			),
			'generationConfig' => array(
				'temperature'      => 0.75,
				'maxOutputTokens'  => 900,
				'responseMimeType' => 'application/json',
			),
		);

		$models = array( 'gemini-2.5-flash', 'gemini-flash-latest', 'gemini-2.0-flash' );
		foreach ( $models as $mdl ) {
			$url  = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $mdl ) . ':generateContent';
			$resp = wp_remote_post(
				$url,
				array(
					'timeout' => 22,
					'headers' => array(
						'Content-Type'   => 'application/json; charset=utf-8',
						'X-goog-api-key' => $api_key,
					),
					'body'    => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				)
			);

			if ( is_wp_error( $resp ) ) {
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $resp );
			if ( $code < 200 || $code >= 300 ) {
				continue;
			}

			$body = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
			$text = isset( $body['candidates'][0]['content']['parts'][0]['text'] ) ? (string) $body['candidates'][0]['content']['parts'][0]['text'] : '';
			if ( $text === '' ) {
				continue;
			}
			// Usuń ewentualne ogrodzenia markdown ```json ... ```
			$clean_json = preg_replace( '/^```(?:json)?\s*|\s*```$/m', '', trim( $text ) );
			$parsed     = json_decode( $clean_json, true );
			if ( is_array( $parsed ) && ! empty( $parsed['proposals'] ) && is_array( $parsed['proposals'] ) ) {
				$valid = array();
				foreach ( array_slice( $parsed['proposals'], 0, 3 ) as $idx => $item ) {
					if ( ! is_array( $item ) ) {
						continue;
					}
					$layout  = isset( $item['layout'] ) && in_array( $item['layout'], $allowed_layouts, true ) ? $item['layout'] : $allowed_layouts[ $idx % count( $allowed_layouts ) ];
					$font    = isset( $item['fontPair'] ) && in_array( $item['fontPair'], $allowed_fonts, true ) ? $item['fontPair'] : 'sans-modern';
					$pattern = isset( $item['backPattern'] ) && in_array( $item['backPattern'], $allowed_patterns, true ) ? $item['backPattern'] : 'top-bar';
					$valid[] = array(
						'title'         => sanitize_text_field( ! empty( $item['title'] ) ? mb_substr( (string) $item['title'], 0, 36, 'UTF-8' ) : 'Propozycja AI #' . ( $idx + 1 ) ),
						'layout'        => $layout,
						'fontPair'      => $font,
						'backPattern'   => $pattern,
						'bgFront'       => iz_card_sanitize_hex( isset( $item['bgFront'] ) ? $item['bgFront'] : '', '#FFFFFF' ),
						'bgBack'        => iz_card_sanitize_hex( isset( $item['bgBack'] ) ? $item['bgBack'] : '', '#111827' ),
						'accent'        => iz_card_sanitize_hex( isset( $item['accent'] ) ? $item['accent'] : '', '#00A8B5' ),
						'textPrimary'   => iz_card_sanitize_hex( isset( $item['textPrimary'] ) ? $item['textPrimary'] : '', '#111827' ),
						'textSecondary' => iz_card_sanitize_hex( isset( $item['textSecondary'] ) ? $item['textSecondary'] : '', '#4B5563' ),
						'textBack'      => iz_card_sanitize_hex( isset( $item['textBack'] ) ? $item['textBack'] : '', '#FFFFFF' ),
						'tagline'       => sanitize_text_field( ! empty( $item['tagline'] ) ? mb_substr( (string) $item['tagline'], 0, 42, 'UTF-8' ) : '' ),
					);
				}
				if ( count( $valid ) >= 2 ) {
					$proposals = $valid;
					$source    = 'gemini';
					break;
				}
			}
		}
	}

	if ( empty( $proposals ) ) {
		$proposals = iz_card_intelligent_fallback_proposals( $prompt );
		$source    = 'smart_engine';
	}

	$remaining_after = iz_card_increment_ai_quota();

	wp_send_json_success(
		array(
			'source'    => $source,
			'remaining' => $remaining_after,
			'proposals' => $proposals,
		)
	);
}

/**
 * Pomocnicza konwersja koloru HEX na tablicę [R, G, B].
 */
function iz_card_hex_to_rgb( $hex ) {
	$hex = ltrim( iz_card_sanitize_hex( $hex, '#111827' ), '#' );
	return array(
		hexdec( substr( $hex, 0, 2 ) ),
		hexdec( substr( $hex, 2, 2 ) ),
		hexdec( substr( $hex, 4, 2 ) ),
	);
}

/**
 * Szuka czcionek TTF (Regular & Bold, Sans & Serif) obsługujących polskie znaki na serwerze MyDevil/Linux.
 */
function iz_card_find_fonts( $font_pair = 'sans-modern' ) {
	$theme_fonts = get_template_directory() . '/seo-cron/fonts';
	$is_serif    = ( $font_pair === 'serif-luxury' );

	$bold_candidates = $is_serif ? array(
		'/usr/local/share/fonts/dejavu/DejaVuSerif-Bold.ttf',
		'/usr/share/fonts/truetype/dejavu/DejaVuSerif-Bold.ttf',
		'/usr/local/share/fonts/Liberation/LiberationSerif-Bold.ttf',
		'/usr/share/fonts/truetype/liberation/LiberationSerif-Bold.ttf',
		$theme_fonts . '/DejaVuSans-Bold.ttf',
		'/usr/local/share/fonts/dejavu/DejaVuSans-Bold.ttf',
		'/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
	) : array(
		$theme_fonts . '/DejaVuSans-Bold.ttf',
		'/usr/local/share/fonts/dejavu/DejaVuSans-Bold.ttf',
		'/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
		'/usr/local/share/fonts/Liberation/LiberationSans-Bold.ttf',
		'/usr/local/share/fonts/liberation-fonts-ttf/LiberationSans-Bold.ttf',
		'/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
	);

	$reg_candidates = $is_serif ? array(
		'/usr/local/share/fonts/dejavu/DejaVuSerif.ttf',
		'/usr/share/fonts/truetype/dejavu/DejaVuSerif.ttf',
		'/usr/local/share/fonts/Liberation/LiberationSerif-Regular.ttf',
		'/usr/share/fonts/truetype/liberation/LiberationSerif-Regular.ttf',
		$theme_fonts . '/DejaVuSans.ttf',
		'/usr/local/share/fonts/dejavu/DejaVuSans.ttf',
		'/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
	) : array(
		$theme_fonts . '/DejaVuSans.ttf',
		'/usr/local/share/fonts/dejavu/DejaVuSans.ttf',
		'/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
		'/usr/local/share/fonts/Liberation/LiberationSans-Regular.ttf',
		'/usr/local/share/fonts/liberation-fonts-ttf/LiberationSans-Regular.ttf',
		'/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
	);

	$bold = '';
	foreach ( $bold_candidates as $p ) {
		if ( file_exists( $p ) && is_readable( $p ) ) {
			$bold = $p;
			break;
		}
	}
	$reg = '';
	foreach ( $reg_candidates as $p ) {
		if ( file_exists( $p ) && is_readable( $p ) ) {
			$reg = $p;
			break;
		}
	}

	if ( $bold === '' && class_exists( 'IZ_SEO_Gemini' ) && method_exists( 'IZ_SEO_Gemini', 'find_unicode_ttf_font' ) ) {
		$bold = (string) IZ_SEO_Gemini::find_unicode_ttf_font();
	}
	if ( $reg === '' ) {
		$reg = $bold;
	}
	if ( $bold === '' ) {
		$bold = $reg;
	}

	return array(
		'bold'    => $bold,
		'regular' => $reg,
	);
}

/**
 * Rysuje tekst TTF lub bezpieczny fallback ASCII w PHP GD.
 */
function iz_card_gd_draw_text( $img, $size_pt, $x, $y, $color, $font_path, $text ) {
	$text = trim( (string) $text );
	if ( $text === '' ) {
		return;
	}
	if ( $font_path !== '' && function_exists( 'imagettftext' ) ) {
		@imagettftext( $img, (float) $size_pt, 0, (int) round( $x ), (int) round( $y ), $color, $font_path, $text );
	} else {
		$ascii = function_exists( 'remove_accents' ) ? remove_accents( $text ) : $text;
		imagestring( $img, 5, (int) round( $x ), (int) round( $y - 16 ), $ascii, $color );
	}
}

/**
 * Rysuje wycentrowany tekst TTF w PHP GD.
 */
function iz_card_gd_draw_text_centered( $img, $size_pt, $center_x, $y, $color, $font_path, $text ) {
	$text = trim( (string) $text );
	if ( $text === '' ) {
		return;
	}
	if ( $font_path !== '' && function_exists( 'imagettfbbox' ) && function_exists( 'imagettftext' ) ) {
		$box = @imagettfbbox( (float) $size_pt, 0, $font_path, $text );
		if ( is_array( $box ) ) {
			$text_w = abs( $box[4] - $box[0] );
			$x      = $center_x - ( $text_w / 2 );
			@imagettftext( $img, (float) $size_pt, 0, (int) round( $x ), (int) round( $y ), $color, $font_path, $text );
			return;
		}
	}
	iz_card_gd_draw_text( $img, $size_pt, $center_x - 120, $y, $color, $font_path, $text );
}

/**
 * Rysuje wycentrowany lub wyrównany do lewej tekst TTF w PHP GD z automatycznym skalowaniem w dół,
 * jeśli długi tekst przekroczyłby maksymalną szerokość bezpieczną ($max_w).
 */
function iz_card_gd_draw_text_fit( $img, $size_pt, $x, $y, $max_w, $color, $font_path, $text, $centered = false ) {
	$text = trim( (string) $text );
	if ( $text === '' ) {
		return;
	}
	$pt = (float) $size_pt;
	if ( $font_path !== '' && function_exists( 'imagettfbbox' ) && function_exists( 'imagettftext' ) ) {
		$box = @imagettfbbox( $pt, 0, $font_path, $text );
		if ( is_array( $box ) && $max_w > 40 ) {
			$text_w = abs( $box[4] - $box[0] );
			if ( $text_w > $max_w ) {
				$pt  = max( 12.0, $pt * ( $max_w / $text_w ) );
				$box = @imagettfbbox( $pt, 0, $font_path, $text );
			}
			$draw_x = $centered && is_array( $box ) ? ( $x - ( abs( $box[4] - $box[0] ) / 2 ) ) : $x;
			@imagettftext( $img, $pt, 0, (int) round( $draw_x ), (int) round( $y ), $color, $font_path, $text );
			return;
		}
	}
	if ( $centered ) {
		iz_card_gd_draw_text_centered( $img, $pt, $x, $y, $color, $font_path, $text );
	} else {
		iz_card_gd_draw_text( $img, $pt, $x, $y, $color, $font_path, $text );
	}
}

/**
 * Usuwa białe/jasne tło (R,G,B > 240) z obrazu GD logo, zachowując gładką przezroczystość krawędzi.
 */
function iz_card_strip_white_bg_gd( $src_gd ) {
	if ( ! $src_gd ) {
		return $src_gd;
	}
	$w   = imagesx( $src_gd );
	$h   = imagesy( $src_gd );
	$dst = imagecreatetruecolor( $w, $h );
	if ( ! $dst ) {
		return $src_gd;
	}
	imagealphablending( $dst, false );
	imagesavealpha( $dst, true );
	$transparent = imagecolorallocatealpha( $dst, 0, 0, 0, 127 );
	imagefilledrectangle( $dst, 0, 0, $w, $h, $transparent );

	for ( $y = 0; $y < $h; $y++ ) {
		for ( $x = 0; $x < $w; $x++ ) {
			$rgba = imagecolorat( $src_gd, $x, $y );
			$a    = ( $rgba >> 24 ) & 0x7F;
			$r    = ( $rgba >> 16 ) & 0xFF;
			$g    = ( $rgba >> 8 ) & 0xFF;
			$b    = $rgba & 0xFF;

			if ( $a >= 120 ) {
				continue;
			}
			if ( $r > 240 && $g > 240 && $b > 240 ) {
				continue;
			}
			$new_a = $a;
			if ( $r > 226 && $g > 226 && $b > 226 ) {
				$min_c = min( $r, $g, $b );
				$fade  = ( $min_c - 226 ) / 15.0; // 0..1
				$new_a = min( 127, max( $a, (int) round( $a + ( 127 - $a ) * $fade ) ) );
			}
			$col = imagecolorallocatealpha( $dst, $r, $g, $b, $new_a );
			imagesetpixel( $dst, $x, $y, $col );
		}
	}
	imagedestroy( $src_gd );
	return $dst;
}

/**
 * Rysuje ostre, wektorowe ikonki kontaktowe (telefon, e-mail, WWW, adres) w PHP GD 300 DPI.
 */
function iz_card_gd_draw_contact_icon( $img, $type, $cx, $cy, $color, $bg_color ) {
	$cx = (int) round( $cx );
	$cy = (int) round( $cy );
	imagesetthickness( $img, 3 );

	if ( $type === 'phone' ) {
		// Słuchawka telefonu (minimalistyczny kontur + 2 końcówki)
		imagearc( $img, $cx + 4, $cy - 4, 24, 24, 95, 175, $color );
		imagefilledellipse( $img, $cx - 7, $cy - 9, 8, 8, $color );
		imagefilledellipse( $img, $cx + 8, $cy + 7, 8, 8, $color );
		imageline( $img, $cx - 6, $cy - 5, $cx + 5, $cy + 6, $color );
	} elseif ( $type === 'email' ) {
		// Koperta e-mail
		imagerectangle( $img, $cx - 12, $cy - 8, $cx + 12, $cy + 8, $color );
		imageline( $img, $cx - 12, $cy - 8, $cx, $cy + 1, $color );
		imageline( $img, $cx + 12, $cy - 8, $cx, $cy + 1, $color );
	} elseif ( $type === 'website' ) {
		// Globus WWW
		imageellipse( $img, $cx, $cy, 22, 22, $color );
		imageellipse( $img, $cx, $cy, 10, 22, $color );
		imageline( $img, $cx - 11, $cy, $cx + 11, $cy, $color );
	} elseif ( $type === 'address' ) {
		// Pinezka lokalizacji
		imagefilledellipse( $img, $cx, $cy - 4, 16, 16, $color );
		$tri = array( $cx - 7, $cy - 1, $cx + 7, $cy - 1, $cx, $cy + 12 );
		if ( PHP_VERSION_ID >= 80100 ) {
			imagefilledpolygon( $img, $tri, $color );
		} else {
			imagefilledpolygon( $img, $tri, 3, $color );
		}
		imagefilledellipse( $img, $cx, $cy - 4, 6, 6, $bg_color );
	}

	imagesetthickness( $img, 1 );
}

/**
 * Generuje obraz PHP GD 1134x661 px (96x56 mm przy 300 DPI) dla przodu lub tyłu wizytówki (BEZ ZNAKU WODNEGO).
 */
function iz_card_render_production_side_jpeg( $data, $side = 'front', $logo_gd = null ) {
	if ( ! function_exists( 'imagecreatetruecolor' ) ) {
		return '';
	}

	// 96x56 mm @ 300 DPI = 1134 x 661 px (spad 3 mm = 35 px z każdej strony).
	$w     = 1134;
	$h     = 661;
	$bleed = 35;
	$safe  = 82; // 3 mm spad + 4 mm strefa bezpieczna

	$img = imagecreatetruecolor( $w, $h );
	if ( ! $img ) {
		return '';
	}
	imagealphablending( $img, true );
	imagesavealpha( $img, false );
	if ( function_exists( 'imageantialias' ) ) {
		@imageantialias( $img, true );
	}
	if ( function_exists( 'imageresolution' ) ) {
		@imageresolution( $img, 300, 300 );
	}

	$bg_hex     = ( $side === 'back' ) ? $data['bgBack'] : $data['bgFront'];
	$accent_hex = $data['accent'];
	$tp_hex     = ( $side === 'back' ) ? $data['textBack'] : $data['textPrimary'];
	$ts_hex     = $data['textSecondary'];

	list( $bgr, $bgg, $bgb ) = iz_card_hex_to_rgb( $bg_hex );
	list( $acr, $acg, $acb ) = iz_card_hex_to_rgb( $accent_hex );
	list( $tpr, $tpg, $tpb ) = iz_card_hex_to_rgb( $tp_hex );
	list( $tsr, $tsg, $tsb ) = iz_card_hex_to_rgb( $ts_hex );

	$col_bg     = imagecolorallocate( $img, $bgr, $bgg, $bgb );
	$col_accent = imagecolorallocate( $img, $acr, $acg, $acb );
	$col_tp     = imagecolorallocate( $img, $tpr, $tpg, $tpb );
	$col_ts     = imagecolorallocate( $img, $tsr, $tsg, $tsb );
	$col_soft   = imagecolorallocatealpha( $img, $acr, $acg, $acb, 102 );

	imagefilledrectangle( $img, 0, 0, $w, $h, $col_bg );

	$fonts  = iz_card_find_fonts( $data['fontPair'] );
	$layout = $data['layout'];

	if ( $side === 'front' ) {
		// Elementy wektorowe tła identyczne z podglądem <canvas> — BEZ ramek obwodowych (maks. 1 krawędź pełnym spadem 3 mm)
		if ( $layout === 'minimal-split' ) {
			imagefilledrectangle( $img, 0, 0, 310, $h, $col_accent );
			imagefilledrectangle( $img, 310, 0, 320, $h, $col_soft );
		} elseif ( $layout === 'luxury-edge' ) {
			// Jednolity pasek przy prawej krawędzi wyciągnięty do spadu 96x56 mm + cienki wewnętrzny separator
			imagefilledrectangle( $img, $w - 58, 0, $w, $h, $col_accent );
			imagefilledrectangle( $img, $safe + 10, 290, $safe + 170, 295, $col_accent );
		} elseif ( $layout === 'modern-diagonal' ) {
			// Wyłącznie lewy skos z pełnym spadem (bez paska po prawej)
			$pts = array( 0, 0, 420, 0, 290, $h, 0, $h );
			if ( PHP_VERSION_ID >= 80100 ) {
				imagefilledpolygon( $img, $pts, $col_accent );
			} else {
				imagefilledpolygon( $img, $pts, 4, $col_accent );
			}
		} elseif ( $layout === 'geo-accent' ) {
			// Wyłącznie dolny pasek z pełnym spadem + delikatny okrąg w tle
			imagefilledellipse( $img, $w - 60, 40, 460, 460, $col_soft );
			imagefilledrectangle( $img, 0, $h - 54, $w, $h, $col_accent );
			imagefilledrectangle( $img, $safe + 10, $safe, $safe + 120, $safe + 8, $col_accent );
		} elseif ( $layout === 'editorial-clean' ) {
			// Wyłącznie górny pasek z pełnym spadem + delikatna linia pod nagłówkiem
			imagefilledrectangle( $img, 0, 0, $w, 54, $col_accent );
			imagefilledrectangle( $img, $safe + 10, 275, $w - $safe, 278, $col_soft );
		} elseif ( $layout === 'dark-executive' ) {
			// Wyłącznie lewy pasek z pełnym spadem
			imagefilledrectangle( $img, 0, 0, 54, $h, $col_accent );
			imagefilledrectangle( $img, $safe + 10, 255, $safe + 150, 261, $col_accent );
			imagefilledellipse( $img, $w - 110, $h - 70, 380, 380, $col_soft );
		}

		// Pozycja treści w zależności od układu
		$is_split   = ( $layout === 'minimal-split' || $layout === 'modern-diagonal' );
		$text_x     = $is_split ? 385 : ( $safe + 10 );
		$right_lim  = ( $layout === 'luxury-edge' ) ? ( $w - $safe - 34 ) : ( $w - $safe - 8 );
		$header_max = $right_lim - $text_x;
		$body_max   = $right_lim - $text_x;

		// Wklejenie logo (jeśli wgrane) — powiększone o ~40%, bez białego kafelka
		if ( $logo_gd ) {
			$lw    = imagesx( $logo_gd );
			$lh    = imagesy( $logo_gd );
			$max_w = $is_split ? 265 : 280;
			$max_h = $is_split ? 230 : 220;
			if ( $lw > 0 && $lh > 0 ) {
				$scale = min( $max_w / $lw, $max_h / $lh );
				$dw    = max( 1, (int) round( $lw * $scale ) );
				$dh    = max( 1, (int) round( $lh * $scale ) );
				$dx    = $is_split
					? (int) round( 155 - $dw / 2 )
					: (int) round( $right_lim - $dw );
				$dy    = $is_split
					? (int) round( ( $h - $dh ) / 2 )
					: (int) round( $safe + 10 );
				imagecopyresampled( $img, $logo_gd, $dx, $dy, 0, 0, $dw, $dh, $lw, $lh );
				if ( ! $is_split ) {
					$header_max = max( 320, ( $dx - 24 ) - $text_x );
				}
			}
		} elseif ( $is_split ) {
			// Monogram firmowy po lewej na pasie akcentu
			$mono      = mb_strtoupper( mb_substr( $data['company'] !== '' ? $data['company'] : 'IZ', 0, 2, 'UTF-8' ), 'UTF-8' );
			$col_white = imagecolorallocate( $img, 255, 255, 255 );
			iz_card_gd_draw_text_centered( $img, 74, 155, 360, $col_white, $fonts['bold'], $mono );
		}

		// Typografia przodu (+25% większe fonty, dynamiczne domykanie odstępów przy pustym imieniu/stanowisku)
		$y_cur = ( $layout === 'editorial-clean' ) ? 156 : 146;
		if ( $data['company'] !== '' ) {
			iz_card_gd_draw_text_fit( $img, 35, $text_x, $y_cur, $header_max, $col_accent, $fonts['bold'], mb_strtoupper( $data['company'], 'UTF-8' ), false );
			$y_cur += ( $data['fullname'] !== '' ) ? 68 : 44;
		}
		if ( $data['fullname'] !== '' ) {
			iz_card_gd_draw_text_fit( $img, 44, $text_x, $y_cur, $header_max, $col_tp, $fonts['bold'], $data['fullname'], false );
			$y_cur += ( $data['role'] !== '' ) ? 46 : 42;
		}
		if ( $data['role'] !== '' ) {
			iz_card_gd_draw_text_fit( $img, 25, $text_x, $y_cur, $header_max, $col_ts, $fonts['regular'], $data['role'], false );
			$y_cur += 36;
		}

		// Dane kontaktowe (opcjonalne wektorowe ikonki w kolorze akcentu)
		$contacts = array();
		if ( $data['phone'] !== '' ) {
			$contacts[] = array( 'type' => 'phone', 'text' => $data['phone'] );
		}
		if ( $data['email'] !== '' ) {
			$contacts[] = array( 'type' => 'email', 'text' => $data['email'] );
		}
		if ( $data['website'] !== '' ) {
			$contacts[] = array( 'type' => 'website', 'text' => $data['website'] );
		}
		if ( $data['address'] !== '' ) {
			$contacts[] = array( 'type' => 'address', 'text' => $data['address'] );
		}

		$show_icons = ! empty( $data['showIcons'] );
		$line_h     = ( count( $contacts ) >= 4 && $y_cur > 295 ) ? 48 : 54;
		$y_contact  = max( 245, min( 352, $y_cur + 38 ) );
		$max_bottom = ( $layout === 'geo-accent' ) ? ( $h - 76 ) : ( $h - $safe + 4 );
		if ( count( $contacts ) > 0 && ( $y_contact + ( count( $contacts ) - 1 ) * $line_h ) > $max_bottom ) {
			$y_contact = max( 230, $max_bottom - ( count( $contacts ) - 1 ) * $line_h );
		}

		foreach ( $contacts as $idx => $c_item ) {
			$ly = $y_contact + ( $idx * $line_h );
			if ( $show_icons ) {
				iz_card_gd_draw_contact_icon( $img, $c_item['type'], $text_x + 12, $ly - 9, $col_accent, $col_bg );
				iz_card_gd_draw_text_fit( $img, 23, $text_x + 40, $ly, $body_max - 40, $col_tp, $fonts['regular'], $c_item['text'], false );
			} else {
				iz_card_gd_draw_text_fit( $img, 23, $text_x, $ly, $body_max, $col_tp, $fonts['regular'], $c_item['text'], false );
			}
		}
	} else {
		// TYŁ WIZYTÓWKI (REWERS) — wyłącznie akcent przy JEDNEJ krawędzi ze spadem 3 mm lub czysty układ typograficzny (zero ramek!)
		$pattern = $data['backPattern'];
		if ( $pattern === 'bottom-bar' ) {
			imagefilledrectangle( $img, 0, $h - 54, $w, $h, $col_accent );
		} elseif ( $pattern === 'top-bar' ) {
			imagefilledrectangle( $img, 0, 0, $w, 54, $col_accent );
		} elseif ( $pattern === 'left-bar' ) {
			imagefilledrectangle( $img, 0, 0, 58, $h, $col_accent );
		} elseif ( $pattern === 'dots' ) {
			for ( $gx = 100; $gx < $w - 80; $gx += 95 ) {
				for ( $gy = 100; $gy < $h - 80; $gy += 95 ) {
					imagefilledellipse( $img, $gx, $gy, 10, 10, $col_soft );
				}
			}
		} else {
			imagefilledellipse( $img, (int) ( $w / 2 ), (int) ( $h / 2 ), 420, 420, $col_soft );
		}

		$back_max = $w - ( $safe * 2 ) - 20;
		$cy       = 320;
		if ( $logo_gd ) {
			$lw    = imagesx( $logo_gd );
			$lh    = imagesy( $logo_gd );
			$scale = min( 370 / max( 1, $lw ), 225 / max( 1, $lh ) );
			$dw    = max( 1, (int) round( $lw * $scale ) );
			$dh    = max( 1, (int) round( $lh * $scale ) );
			imagecopyresampled( $img, $logo_gd, (int) round( ( $w - $dw ) / 2 ), 118, 0, 0, $dw, $dh, $lw, $lh );
			$cy = 415;
		}

		iz_card_gd_draw_text_fit( $img, 46, $w / 2, $cy, $back_max, $col_tp, $fonts['bold'], mb_strtoupper( $data['company'], 'UTF-8' ), true );
		if ( ! empty( $data['tagline'] ) ) {
			iz_card_gd_draw_text_fit( $img, 25, $w / 2, $cy + 58, $back_max, $col_accent, $fonts['regular'], $data['tagline'], true );
		}
		if ( $data['website'] !== '' ) {
			iz_card_gd_draw_text_fit( $img, 25, $w / 2, $h - 92, $back_max, $col_tp, $fonts['regular'], $data['website'], true );
		}
	}

	ob_start();
	imagejpeg( $img, null, 98 );
	$jpeg_bin = ob_get_clean();
	imagedestroy( $img );

	return is_string( $jpeg_bin ) ? $jpeg_bin : '';
}

/**
 * Składa 1- lub 2-stronicowy plik produkcyjny PDF 1.4 (MediaBox 96x56 mm, TrimBox 90x50 mm, 300 DPI)
 * bez jakichkolwiek zewnętrznych bibliotek PHP.
 */
function iz_card_build_print_pdf( $jpeg_pages, $px_w = 1134, $px_h = 661 ) {
	if ( empty( $jpeg_pages ) || ! is_array( $jpeg_pages ) ) {
		return '';
	}

	// 96 mm = 272.126 pt, 56 mm = 158.740 pt; spady 3 mm = 8.504 pt.
	$pt_w   = 272.126;
	$pt_h   = 158.740;
	$bleed  = 8.504;
	$trim_x = sprintf( '%.3F %.3F %.3F %.3F', $bleed, $bleed, $pt_w - $bleed, $pt_h - $bleed );
	$media  = sprintf( '0 0 %.3F %.3F', $pt_w, $pt_h );

	$objects    = array();
	$page_ids   = array();
	$next_id    = 3; // 1 = Catalog, 2 = Pages

	foreach ( $jpeg_pages as $idx => $jpg_bin ) {
		$img_id     = $next_id++;
		$content_id = $next_id++;
		$page_id    = $next_id++;
		$img_name   = 'Im' . ( $idx + 1 );

		$objects[ $img_id ] = "<< /Type /XObject /Subtype /Image /Width {$px_w} /Height {$px_h} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen( $jpg_bin ) . " >>\nstream\n" . $jpg_bin . "\nendstream";

		$stream                 = sprintf( "q\n%.3F 0 0 %.3F 0 0 cm\n/%s Do\nQ\n", $pt_w, $pt_h, $img_name );
		$objects[ $content_id ] = "<< /Length " . strlen( $stream ) . " >>\nstream\n" . $stream . "endstream";

		$objects[ $page_id ] = "<< /Type /Page /Parent 2 0 R /MediaBox [{$media}] /TrimBox [{$trim_x}] /BleedBox [{$media}] /Resources << /XObject << /{$img_name} {$img_id} 0 R >> >> /Contents {$content_id} 0 R >>";
		$page_ids[]          = $page_id . ' 0 R';
	}

	$objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
	$objects[2] = '<< /Type /Pages /Kids [' . implode( ' ', $page_ids ) . '] /Count ' . count( $page_ids ) . ' >>';
	ksort( $objects );

	$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
	$offsets = array( 0 => 0 );

	foreach ( $objects as $id => $body ) {
		$offsets[ $id ] = strlen( $pdf );
		$pdf           .= $id . " 0 obj\n" . $body . "\nendobj\n";
	}

	$xref_pos = strlen( $pdf );
	$count    = count( $objects ) + 1;
	$pdf     .= "xref\n0 {$count}\n0000000000 65535 f \n";
	for ( $i = 1; $i < $count; $i++ ) {
		$pdf .= sprintf( "%010d 00000 n \n", $offsets[ $i ] );
	}
	$pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref_pos}\n%%EOF\n";

	return $pdf;
}

/**
 * Dopasowuje wariant produktu WooCommerce Wizytówki (ID 70675) dla nakładu 200 szt., Kreda mat 350g, Bez laminatu
 * oraz wybranego zadruku (Jednostronne 4+0 / Dwustronne 4+4).
 */
function iz_card_resolve_wc_variation( $product_id, $sides = 'single' ) {
	if ( ! function_exists( 'wc_get_product' ) ) {
		return array( 'variation_id' => 0, 'attributes' => array() );
	}
	$product = wc_get_product( (int) $product_id );
	if ( ! $product || ! $product->is_type( 'variable' ) ) {
		return array( 'variation_id' => 0, 'attributes' => array() );
	}

	$want_double = ( $sides === 'double' );
	$children    = $product->get_children();
	$best_match  = array( 'variation_id' => 0, 'attributes' => array(), 'score' => -1 );

	foreach ( $children as $vid ) {
		$var = wc_get_product( $vid );
		if ( ! $var || ! $var->is_purchasable() ) {
			continue;
		}
		$attrs = $var->get_variation_attributes();
		$score = 0;

		foreach ( $attrs as $k => $v ) {
			$kn = sanitize_title( preg_replace( '/^(?:attribute_)?(?:pa_)?/', '', (string) $k ) );
			$vn = mb_strtolower( trim( (string) $v ), 'UTF-8' );

			if ( $kn === 'naklad' ) {
				if ( $vn === '200' ) {
					$score += 10;
				} else {
					$score -= 50;
				}
			} elseif ( $kn === 'zadruk' ) {
				$is_2 = ( strpos( $vn, 'dwustron' ) !== false || strpos( $vn, '4+4' ) !== false );
				$is_1 = ( strpos( $vn, 'jednostron' ) !== false || strpos( $vn, '4+0' ) !== false );
				if ( ( $want_double && $is_2 ) || ( ! $want_double && $is_1 ) ) {
					$score += 10;
				} else {
					$score -= 50;
				}
			} elseif ( $kn === 'papier' ) {
				if ( strpos( $vn, 'kreda' ) !== false && strpos( $vn, '350' ) !== false ) {
					$score += 8;
				} else {
					$score -= 20;
				}
			} elseif ( $kn === 'uszlachetnienie' ) {
				if ( strpos( $vn, 'kreda' ) !== false || strpos( $vn, 'bez laminatu' ) !== false || strpos( $vn, 'brak' ) !== false ) {
					$score += 8;
				} else {
					$score -= 10;
				}
			}
		}

		if ( $score > $best_match['score'] ) {
			$best_match = array(
				'variation_id' => (int) $vid,
				'attributes'   => $attrs,
				'score'        => $score,
			);
		}
	}

	return array(
		'variation_id' => $best_match['variation_id'],
		'attributes'   => $best_match['attributes'],
	);
}

/**
 * AJAX: Generowanie pliku produkcyjnego 300 DPI (96x56 mm, bez znaku wodnego), zapis w chronionym katalogu
 * i dodanie produktu Wizytówki (ID 70675) do koszyka WooCommerce.
 */
add_action( 'wp_ajax_iz_card_order_attach', 'iz_card_ajax_order_attach' );
add_action( 'wp_ajax_nopriv_iz_card_order_attach', 'iz_card_ajax_order_attach' );

function iz_card_ajax_order_attach() {
	check_ajax_referer( 'iz_card_gen_nonce', 'nonce' );

	if ( ! function_exists( 'WC' ) ) {
		wp_send_json_error( array( 'message' => 'WooCommerce jest chwilowo niedostępny.' ), 500 );
	}

	$raw_payload = isset( $_POST['design'] ) ? (string) wp_unslash( $_POST['design'] ) : '';
	$decoded     = json_decode( $raw_payload, true );
	if ( ! is_array( $decoded ) ) {
		wp_send_json_error( array( 'message' => 'Nieprawidłowe dane projektu wizytówki.' ), 400 );
	}

	$allowed_layouts  = array( 'minimal-split', 'luxury-edge', 'modern-diagonal', 'geo-accent', 'editorial-clean', 'dark-executive' );
	$allowed_fonts    = array( 'sans-modern', 'serif-luxury', 'geometric-tech' );
	$allowed_patterns = array( 'monogram', 'top-bar', 'bottom-bar', 'left-bar', 'dots' );

	$data = array(
		'company'       => sanitize_text_field( mb_substr( (string) ( $decoded['company'] ?? '' ), 0, 60, 'UTF-8' ) ),
		'fullname'      => sanitize_text_field( mb_substr( (string) ( $decoded['fullname'] ?? '' ), 0, 60, 'UTF-8' ) ),
		'role'          => sanitize_text_field( mb_substr( (string) ( $decoded['role'] ?? '' ), 0, 60, 'UTF-8' ) ),
		'phone'         => sanitize_text_field( mb_substr( (string) ( $decoded['phone'] ?? '' ), 0, 32, 'UTF-8' ) ),
		'email'         => sanitize_email( mb_substr( (string) ( $decoded['email'] ?? '' ), 0, 70, 'UTF-8' ) ),
		'website'       => sanitize_text_field( mb_substr( (string) ( $decoded['website'] ?? '' ), 0, 70, 'UTF-8' ) ),
		'address'       => sanitize_text_field( mb_substr( (string) ( $decoded['address'] ?? '' ), 0, 90, 'UTF-8' ) ),
		'tagline'       => sanitize_text_field( mb_substr( (string) ( $decoded['tagline'] ?? '' ), 0, 48, 'UTF-8' ) ),
		'sides'         => ( isset( $decoded['sides'] ) && $decoded['sides'] === 'double' ) ? 'double' : 'single',
		'layout'        => ( isset( $decoded['layout'] ) && in_array( $decoded['layout'], $allowed_layouts, true ) ) ? $decoded['layout'] : 'minimal-split',
		'fontPair'      => ( isset( $decoded['fontPair'] ) && in_array( $decoded['fontPair'], $allowed_fonts, true ) ) ? $decoded['fontPair'] : 'sans-modern',
		'backPattern'   => ( isset( $decoded['backPattern'] ) && in_array( $decoded['backPattern'], $allowed_patterns, true ) ) ? $decoded['backPattern'] : 'top-bar',
		'bgFront'       => iz_card_sanitize_hex( $decoded['bgFront'] ?? '#FFFFFF', '#FFFFFF' ),
		'bgBack'        => iz_card_sanitize_hex( $decoded['bgBack'] ?? '#0F172A', '#0F172A' ),
		'accent'        => iz_card_sanitize_hex( $decoded['accent'] ?? '#00A8B5', '#00A8B5' ),
		'textPrimary'   => iz_card_sanitize_hex( $decoded['textPrimary'] ?? '#111827', '#111827' ),
		'textSecondary' => iz_card_sanitize_hex( $decoded['textSecondary'] ?? '#4B5563', '#4B5563' ),
		'textBack'      => iz_card_sanitize_hex( $decoded['textBack'] ?? '#FFFFFF', '#FFFFFF' ),
		'showIcons'     => ! isset( $decoded['showIcons'] ) || ! empty( $decoded['showIcons'] ),
		'removeLogoBg'  => ! isset( $decoded['removeLogoBg'] ) || ! empty( $decoded['removeLogoBg'] ),
	);

	if ( $data['company'] === '' && $data['fullname'] === '' ) {
		wp_send_json_error( array( 'message' => 'Podaj przynajmniej nazwę firmy na wizytówce.' ), 400 );
	}

	// Bezpieczne dekodowanie opcjonalnego logo (wyłącznie zrasteryzowany PNG/JPG zweryfikowany przez GD + opcjonalne usunięcie białego tła)
	$logo_gd = null;
	if ( ! empty( $_POST['logo_png'] ) ) {
		$raw_logo = (string) wp_unslash( $_POST['logo_png'] );
		if ( preg_match( '/^data:image\/(?:png|jpeg);base64,([A-Za-z0-9+\/=]+)$/', $raw_logo, $m ) ) {
			$bin = base64_decode( $m[1], true );
			if ( is_string( $bin ) && strlen( $bin ) > 0 && strlen( $bin ) <= 2500000 ) {
				$info = @getimagesizefromstring( $bin );
				if ( is_array( $info ) && in_array( $info[2], array( IMAGETYPE_PNG, IMAGETYPE_JPEG ), true ) ) {
					$logo_gd = @imagecreatefromstring( $bin );
					if ( $logo_gd && $data['removeLogoBg'] ) {
						$logo_gd = iz_card_strip_white_bg_gd( $logo_gd );
					}
				}
			}
		}
	}

	// Generowanie stron produkcyjnych 96x56 mm @ 300 DPI (bez znaku wodnego)
	$pages   = array();
	$front_j = iz_card_render_production_side_jpeg( $data, 'front', $logo_gd );
	if ( $front_j === '' ) {
		if ( $logo_gd ) {
			imagedestroy( $logo_gd );
		}
		wp_send_json_error( array( 'message' => 'Błąd generowania pliku produkcyjnego na serwerze (GD).' ), 500 );
	}
	$pages[] = $front_j;

	if ( $data['sides'] === 'double' ) {
		$back_j = iz_card_render_production_side_jpeg( $data, 'back', $logo_gd );
		if ( $back_j !== '' ) {
			$pages[] = $back_j;
		}
	}
	if ( $logo_gd ) {
		imagedestroy( $logo_gd );
	}

	$pdf_bin = iz_card_build_print_pdf( $pages, 1134, 661 );
	if ( $pdf_bin === '' ) {
		wp_send_json_error( array( 'message' => 'Nie udało się zbudować pliku PDF do druku.' ), 500 );
	}

	$protected_dir = iz_card_get_protected_dir();
	if ( $protected_dir === '' || ! is_writable( $protected_dir ) ) {
		wp_send_json_error( array( 'message' => 'Katalog na pliki produkcyjne nie jest zapisywalny.' ), 500 );
	}

	$design_id = 'IZ-' . gmdate( 'Ymd' ) . '-' . strtolower( wp_generate_password( 10, false, false ) );
	$filename  = 'wizytowka-' . $design_id . '.pdf';
	$filepath  = trailingslashit( $protected_dir ) . $filename;

	$written = @file_put_contents( $filepath, $pdf_bin, LOCK_EX );
	if ( false === $written ) {
		wp_send_json_error( array( 'message' => 'Nie udało się zapisać pliku produkcyjnego na serwerze.' ), 500 );
	}
	@chmod( $filepath, 0640 );

	// Inicjalizacja koszyka WooCommerce w kontekście AJAX
	if ( is_null( WC()->cart ) && function_exists( 'wc_load_cart' ) ) {
		wc_load_cart();
	}
	if ( is_null( WC()->cart ) ) {
		wp_send_json_error( array( 'message' => 'Nie udało się zainicjalizować koszyka WooCommerce.' ), 500 );
	}

	$resolved = iz_card_resolve_wc_variation( IZ_CARD_PRODUCT_ID, $data['sides'] );
	$sides_pl = ( $data['sides'] === 'double' ) ? 'dwustronne 4+4' : 'jednostronne 4+0';

	$cart_item_data = array(
		'iz_card_design_id'      => $design_id,
		'iz_card_design_file'    => $filename,
		'iz_card_design_sides'   => $sides_pl,
		'iz_card_design_summary' => 'Projekt wygenerowany w kreatorze iZebra',
		'iz_unique_item_key'     => md5( $design_id . '_' . microtime( true ) ),
	);

	// Zapisz chwilowo dane w zmiennej globalnej dla filtra woocommerce_add_cart_item_data
	$GLOBALS['iz_card_pending_cart_meta'] = $cart_item_data;

	$added = WC()->cart->add_to_cart(
		IZ_CARD_PRODUCT_ID,
		1,
		$resolved['variation_id'],
		$resolved['attributes'],
		$cart_item_data
	);

	unset( $GLOBALS['iz_card_pending_cart_meta'] );

	if ( ! $added ) {
		wp_send_json_error( array( 'message' => 'Nie udało się dodać wizytówek (ID ' . IZ_CARD_PRODUCT_ID . ') do koszyka.' ), 500 );
	}

	wp_send_json_success(
		array(
			'design_id'    => $design_id,
			'redirect_url' => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/koszyk/' ),
		)
	);
}

/**
 * Zachowanie metadanych wygenerowanego projektu w pozycji koszyka WooCommerce.
 */
add_filter( 'woocommerce_add_cart_item_data', function( $cart_item_data, $product_id, $variation_id ) {
	if ( ! empty( $GLOBALS['iz_card_pending_cart_meta'] ) && is_array( $GLOBALS['iz_card_pending_cart_meta'] ) ) {
		foreach ( $GLOBALS['iz_card_pending_cart_meta'] as $k => $v ) {
			if ( ! isset( $cart_item_data[ $k ] ) ) {
				$cart_item_data[ $k ] = $v;
			}
		}
	}
	return $cart_item_data;
}, 15, 3 );

/**
 * Wyświetlanie w koszyku i podsumowaniu zamówienia (BEZ linku pobierania dla klienta).
 */
add_filter( 'woocommerce_get_item_data', function( $item_data, $cart_item ) {
	if ( ! empty( $cart_item['iz_card_design_id'] ) ) {
		$item_data[] = array(
			'key'     => 'Projekt graficzny',
			'value'   => 'Projekt wygenerowany w kreatorze iZebra (' . sanitize_text_field( (string) $cart_item['iz_card_design_id'] ) . ')',
			'display' => '',
		);
	}
	return $item_data;
}, 20, 2 );

/**
 * Przeniesienie identyfikatora i pliku produkcyjnego do metadanych pozycji zamówienia WooCommerce.
 */
add_action( 'woocommerce_checkout_create_order_line_item', function( $item, $cart_item_key, $values, $order ) {
	if ( ! empty( $values['iz_card_design_id'] ) ) {
		$item->add_meta_data( 'Projekt graficzny', 'Projekt wygenerowany w kreatorze iZebra', true );
		$item->add_meta_data( '_iz_card_design_id', sanitize_text_field( (string) $values['iz_card_design_id'] ), true );
		if ( ! empty( $values['iz_card_design_file'] ) ) {
			$item->add_meta_data( '_iz_card_design_file', wp_basename( (string) $values['iz_card_design_file'] ), true );
		}
		if ( ! empty( $values['iz_card_design_sides'] ) ) {
			$item->add_meta_data( '_iz_card_design_sides', sanitize_text_field( (string) $values['iz_card_design_sides'] ), true );
		}
	}
}, 20, 4 );

/**
 * Link do pobrania pliku produkcyjnego PDF 300 DPI WYŁĄCZNIE dla zalogowanego administratora w panelu zamówienia WooCommerce.
 */
add_action( 'woocommerce_after_order_itemmeta', function( $item_id, $item, $product ) {
	if ( ! is_admin() || ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) ) {
		return;
	}
	if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
		return;
	}
	$design_file = (string) $item->get_meta( '_iz_card_design_file', true );
	$design_id   = (string) $item->get_meta( '_iz_card_design_id', true );
	if ( $design_file === '' ) {
		return;
	}

	$download_url = wp_nonce_url(
		add_query_arg(
			array(
				'action' => 'iz_download_card_design',
				'file'   => rawurlencode( wp_basename( $design_file ) ),
			),
			admin_url( 'admin-post.php' )
		),
		'iz_download_card_' . wp_basename( $design_file )
	);

	echo '<div class="iz-admin-card-download" style="margin-top:8px;padding:8px 10px;background:#f0fafb;border:1px solid #00a8b5;border-radius:6px;">';
	echo '<strong>Projekt wygenerowany w kreatorze iZebra</strong> (' . esc_html( $design_id ) . ')<br>';
	echo '<a href="' . esc_url( $download_url ) . '" class="button button-small button-primary" style="margin-top:6px;">Pobierz plik produkcyjny PDF 300 DPI (96×56 mm)</a>';
	echo '</div>';
}, 20, 3 );

/**
 * Chroniony endpoint pobierania pliku produkcyjnego — dostęp wyłącznie dla zalogowanego administratora.
 */
add_action( 'admin_post_iz_download_card_design', function() {
	if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Brak uprawnień do pobrania pliku produkcyjnego.', 'Brak dostępu', array( 'response' => 403 ) );
	}

	$file = isset( $_GET['file'] ) ? wp_basename( rawurldecode( (string) wp_unslash( $_GET['file'] ) ) ) : '';
	if ( $file === '' || ! preg_match( '/^wizytowka-IZ-\d{8}-[a-z0-9]{8,16}\.pdf$/i', $file ) ) {
		wp_die( 'Nieprawidłowa nazwa pliku.', 'Błąd', array( 'response' => 400 ) );
	}

	check_admin_referer( 'iz_download_card_' . $file );

	$dir      = iz_card_get_protected_dir();
	$filepath = trailingslashit( $dir ) . $file;
	if ( ! file_exists( $filepath ) || ! is_readable( $filepath ) ) {
		wp_die( 'Plik produkcyjny nie istnieje na serwerze.', 'Nie znaleziono', array( 'response' => 404 ) );
	}

	nocache_headers();
	header( 'Content-Type: application/pdf' );
	header( 'Content-Disposition: attachment; filename="' . $file . '"' );
	header( 'Content-Length: ' . (string) filesize( $filepath ) );
	readfile( $filepath );
	exit;
} );
