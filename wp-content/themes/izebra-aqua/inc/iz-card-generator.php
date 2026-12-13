<?php
/**
 * iZebra.pl — Generator wizytówek online (Wariant 1: AI + studyjny silnik szablonów wektorowych)
 *
 * - Shortcode: [iz_card_generator]
 * - Podstrona: /wygeneruj-projekt/ (automatyczne utworzenie + Rank Math 80+ + menu główne)
 * - Podgląd: czysty podgląd ekranowy 72 DPI na <canvas> (bez znaku wodnego, z linią cięcia 90x50 mm i spadem 3 mm)
 * - Produkcja: 96x56 mm (90x50 mm + spady 3 mm), 300 DPI, PDF z TrimBox — 100% zgodny z 6 układami studyjnymi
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
						<p class="description">Możesz też zdefiniować stałą <code>IZ_GEMINI_API_KEY</code> w <code>wp-config.php</code>. Jeśli klucz nie jest podany, kreator automatycznie używa studyjnego silnika doboru palet i układów.</p>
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

	iz_card_get_protected_dir();

	$page_slug  = 'wygeneruj-projekt';
	$page_title = 'Wygeneruj projekt wizytówki online – Stwórz i zamów druk | iZebra';

	$seo_content = "[iz_card_generator]\n\n"
		. '<section class="iz-cg-seo-section" aria-label="Informacje o generatorze wizytówek online">'
		. '<div class="iz-cg-seo-container">'
		. '<h2>Generator wizytówek online – zaprojektuj i wydrukuj w drukarni iZebra.pl</h2>'
		. '<p>Nasz <strong>generator wizytówek online</strong> pozwala w kilka minut przygotować profesjonalny, studyjny projekt wizytówki firmowej 90×50 mm i od razu przesłać go do druku w Warszawie lub z wysyłką na całą Polskę. Nie potrzebujesz programów graficznych ani wiedzy DTP — wystarczy wpisać dane kontaktowe, opisać swoją branżę dla asystenta AI i wybrać jeden z 6 nowoczesnych układów.</p>'
		. '<div class="iz-cg-seo-grid">'
		. '<div class="iz-cg-seo-card">'
		. '<h3>1. Sztuczna inteligencja + 6 studyjnych układów DTP</h3>'
		. '<p>Opisz swój biznes (np. salon kosmetyczny, kancelaria prawna, architektura, IT), a nasz <strong>generator wizytówek online</strong> zaproponuje szlachetną paletę barw, typografię i układ dopasowany do branży. Możesz dodać własne logo w formacie PNG, JPG lub SVG z automatycznym usuwaniem białego tła.</p>'
		. '</div>'
		. '<div class="iz-cg-seo-card">'
		. '<h3>2. Gotowy plik produkcyjny 96×56 mm (300 DPI) ze spadami 3 mm</h3>'
		. '<p>Każdy projekt zatwierdzony w kreatorze jest automatycznie generowany na serwerze w pełnej rozdzielczości 300 DPI z zachowaniem obowiązkowych spadów po 3 mm z każdej strony (format brutto 96×56 mm, format po przycięciu 90×50 mm) oraz zasad bezpieczeństwa cięcia na gilotynie.</p>'
		. '</div>'
		. '<div class="iz-cg-seo-card">'
		. '<h3>3. Szybkie zamówienie druku — 200 szt. już od 55 zł</h3>'
		. '<p>Jednym kliknięciem dołączasz gotowy plik produkcyjny do koszyka z produktem <a href="' . esc_url( home_url( '/produkt/wizytowka/' ) ) . '">Wizytówki 90×50 mm na papierze kreda mat 350 g</a>. Potrzebujesz ekspresowej realizacji w 24h? Sprawdź również <a href="' . esc_url( home_url( '/produkt/wizytowki-expres/' ) ) . '">wizytówki EXPRESS</a>.</p>'
		. '</div>'
		. '</div>'
		. '<h2>Jak działa generator wizytówek online w iZebra.pl?</h2>'
		. '<ol class="iz-cg-seo-steps">'
		. '<li><strong>Uzupełnij dane na wizytówce:</strong> wpisz nazwę firmy, opcjonalnie imię i nazwisko, stanowisko, telefon, adres e-mail, stronę WWW oraz adres siedziby. Wgraj własne logo i włącz wektorowe ikonki kontaktowe.</li>'
		. '<li><strong>Wybierz zadruk i styl AI:</strong> zdecyduj, czy potrzebujesz wizytówek jednostronnych (4+0) czy dwustronnych (4+4), a następnie kliknij <em>„Generuj propozycje AI”</em> lub wybierz jeden z 6 nowoczesnych szablonów studyjnych.</li>'
		. '<li><strong>Sprawdź podgląd i zamów druk:</strong> zweryfikuj poprawność danych na czystym podglądzie przodu i tyłu, a następnie kliknij <em>„Załącz projekt i zamów wizytówki”</em>. Plik produkcyjny PDF 300 DPI zostanie automatycznie przypisany do Twojego zamówienia.</li>'
		. '</ol>'
		. '<h3>Najczęściej zadawane pytania (FAQ) – generator wizytówek online</h3>'
		. '<div class="iz-cg-faq-list">'
		. '<details class="iz-cg-faq-item" open><summary>W jakiej jakości generowany jest plik do druku?</summary><p>Podgląd na ekranie renderowany jest lekko w 72 DPI, natomiast po kliknięciu przycisku zamówienia serwer iZebra generuje profesjonalny plik produkcyjny PDF 300 DPI w formacie brutto 96×56 mm ze spadami 3 mm i zapisanym polem TrimBox 90×50 mm.</p></details>'
		. '<details class="iz-cg-faq-item"><summary>Na jakim papierze drukowane są wizytówki z kreatora?</summary><p>Standardowo wizytówki trafiają do koszyka w najpopularniejszym wariancie: sztywny papier kreda mat 350 g, format 90×50 mm, nakład 200 sztuk (55 zł jednostronne / 70 zł dwustronne). W razie pytań o uszlachetnienia lub większy nakład skontaktuj się z nami przez stronę <a href="' . esc_url( home_url( '/kontakt/' ) ) . '">Kontakt</a> lub sprawdź <a href="' . esc_url( home_url( '/centrum-pomocy/' ) ) . '">Centrum pomocy</a>.</p></details>'
		. '<details class="iz-cg-faq-item"><summary>Czy mogę wgrać własne logo z białym tłem (JPG)?</summary><p>Tak. Kreator obsługuje pliki logo w formatach PNG, JPG oraz SVG i automatycznie usuwa jasne/białe tło z logo, dzięki czemu znak firmowy czysto wtapia się w tło wizytówki.</p></details>'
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
		update_post_meta( $page_id, 'rank_math_focus_keyword', 'generator wizytówek online' );
		update_post_meta( $page_id, 'rank_math_title', 'Generator wizytówek online – Wygeneruj projekt i zamów druk | iZebra' );
		update_post_meta( $page_id, 'rank_math_description', 'Generator wizytówek online iZebra.pl – stwórz studyjny projekt wizytówki 90×50 mm ze spadami 3 mm z pomocą AI i zamów druk 200 szt. za 55 zł.' );
		update_post_meta( $page_id, 'rank_math_robots', array( 'index', 'follow' ) );
		update_post_meta( $page_id, 'rank_math_canonical_url', home_url( '/wygeneruj-projekt/' ) );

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
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( 'iz_card_gen_nonce' ),
			'aiLimit'     => IZ_CARD_AI_DAILY_LIMIT,
			'aiRemaining' => iz_card_get_ai_remaining_quota(),
			'productId'   => IZ_CARD_PRODUCT_ID,
			'priceSingle' => '55 zł',
			'priceDouble' => '70 zł',
			'cartUrl'     => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/koszyk/' ),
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
 * Zwraca token sesyjny z ciasteczka dla limitu AI.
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
 * Inkrementuje licznik użyć AI na dobę.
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
 * Lista 6 studyjnych układów wizytówek.
 */
function iz_card_allowed_layouts() {
	return array(
		'studio-editorial',
		'split-left',
		'dark-executive',
		'soft-organic',
		'bold-brand',
		'tech-clean',
	);
}

/**
 * Mapowanie ewentualnych starszych nazw układów na 6 nowoczesnych szablonów studyjnych.
 */
function iz_card_normalize_layout( $layout ) {
	$map = array(
		'minimal-split'   => 'split-left',
		'luxury-edge'     => 'soft-organic',
		'luxury-frame'    => 'soft-organic',
		'modern-diagonal' => 'bold-brand',
		'geo-accent'      => 'tech-clean',
		'editorial-clean' => 'studio-editorial',
	);
	$layout = (string) $layout;
	if ( isset( $map[ $layout ] ) ) {
		$layout = $map[ $layout ];
	}
	return in_array( $layout, iz_card_allowed_layouts(), true ) ? $layout : 'studio-editorial';
}

/**
 * Shortcode [iz_card_generator] — kompletny interfejs studyjnego kreatora wizytówek.
 */
add_shortcode( 'iz_card_generator', function() {
	iz_card_enqueue_assets();
	$remaining = iz_card_get_ai_remaining_quota();

	ob_start();
	?>
	<div class="iz-cg-app" id="iz-cg-app">
		<div class="iz-cg-hero">
			<div class="iz-cg-hero__badge">Kreator AI + Studyjne Szablony DTP 300 DPI</div>
			<h1 class="iz-cg-hero__title">Generator wizytówek online</h1>
			<p class="iz-cg-hero__subtitle">Wpisz dane firmowe, wybierz jeden z 6 nowoczesnych układów studyjnych lub skorzystaj z podpowiedzi AI, zobacz czysty podgląd (90×50 mm + spady 3 mm) i jednym kliknięciem zamów druk w iZebra.pl.</p>
		</div>

		<div class="iz-cg-workspace">
			<!-- LEWA KOLUMNA: FORMULARZ -->
			<div class="iz-cg-panel iz-cg-panel--form">
				<div class="iz-cg-section">
					<div class="iz-cg-section__head">
						<span class="iz-cg-step-num">1</span>
						<h2>Asystent AI – dobierz studyjny styl i paletę</h2>
					</div>
					<label class="iz-cg-label" for="iz-cg-ai-prompt">Opisz swoją branżę i styl (np. salon kosmetyczny, złoto i beż, styl minimalistyczny)</label>
					<textarea id="iz-cg-ai-prompt" class="iz-cg-textarea" rows="2" maxlength="320" placeholder="Opisz swoją branżę i styl (np. salon kosmetyczny, złoto i beż, styl minimalistyczny)"></textarea>
					<span class="iz-cg-hint">Bezpieczeństwo cięcia na gilotynie: bez ramek wokół 4 krawędzi — wyłącznie nowoczesne panele/paski przy jednej krawędzi (ze spadem 3 mm) lub czyste układy typograficzne.</span>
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
						<h2>Studyjny szablon i kolorystyka</h2>
					</div>

					<div class="iz-cg-templates" id="iz-cg-templates" role="group" aria-label="Wybierz studyjny układ szablonu">
						<button type="button" class="iz-cg-tpl-btn is-active" data-layout="studio-editorial">
							<span class="iz-cg-tpl-btn__name">Studio Editorial</span>
							<span class="iz-cg-tpl-btn__sub">Minimalistyczny B2B</span>
						</button>
						<button type="button" class="iz-cg-tpl-btn" data-layout="split-left">
							<span class="iz-cg-tpl-btn__name">Split Left</span>
							<span class="iz-cg-tpl-btn__sub">Panel boczny 34%</span>
						</button>
						<button type="button" class="iz-cg-tpl-btn" data-layout="dark-executive">
							<span class="iz-cg-tpl-btn__name">Dark Executive</span>
							<span class="iz-cg-tpl-btn__sub">Ciemny prestiż</span>
						</button>
						<button type="button" class="iz-cg-tpl-btn" data-layout="soft-organic">
							<span class="iz-cg-tpl-btn__name">Soft Organic</span>
							<span class="iz-cg-tpl-btn__sub">Beauty &amp; Pastel</span>
						</button>
						<button type="button" class="iz-cg-tpl-btn" data-layout="bold-brand">
							<span class="iz-cg-tpl-btn__name">Bold Brand</span>
							<span class="iz-cg-tpl-btn__sub">Górny blok marki</span>
						</button>
						<button type="button" class="iz-cg-tpl-btn" data-layout="tech-clean">
							<span class="iz-cg-tpl-btn__name">Tech &amp; Clean</span>
							<span class="iz-cg-tpl-btn__sub">Korporacyjna siatka</span>
						</button>
					</div>

					<div class="iz-cg-colors-row">
						<label class="iz-cg-color-pick">
							<span>Tło przodu</span>
							<input type="color" id="iz-cg-bg-front" value="#FAF9F6">
						</label>
						<label class="iz-cg-color-pick">
							<span>Kolor akcentu</span>
							<input type="color" id="iz-cg-accent" value="#0F766E">
						</label>
						<label class="iz-cg-color-pick">
							<span>Tekst główny</span>
							<input type="color" id="iz-cg-text-primary" value="#14171F">
						</label>
						<label class="iz-cg-color-pick">
							<span>Tło tyłu</span>
							<input type="color" id="iz-cg-bg-back" value="#14171F">
						</label>
					</div>
				</div>
			</div>

			<!-- Prawa kolumna: czysty podgląd 72 DPI -->
			<div class="iz-cg-panel iz-cg-panel--preview">
				<div class="iz-cg-preview-header">
					<div>
						<h2>Podgląd wizytówki (90×50 mm + spady 3 mm)</h2>
						<p class="iz-cg-preview-meta">Czysty podgląd ekranowy 72 DPI. Do druku generujemy plik <strong>PDF 300 DPI (96×56 mm)</strong>.</p>
					</div>
					<span class="iz-cg-shield-badge" title="Podgląd chroniony przed zapisem">Podgląd 72 DPI</span>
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
						<span><strong>Plik:</strong> PDF 300 DPI z TrimBox</span>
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
function iz_card_sanitize_hex( $color, $fallback = '#0F766E' ) {
	$color = trim( (string) $color );
	if ( preg_match( '/^#[0-9a-fA-F]{6}$/', $color ) ) {
		return strtoupper( $color );
	}
	return $fallback;
}

/**
 * Studyjny silnik słów kluczowych (fallback 0 zł — szlachetne palety agencyjne i 6 nowych układów).
 */
function iz_card_intelligent_fallback_proposals( $prompt ) {
	$p = mb_strtolower( trim( (string) $prompt ), 'UTF-8' );

	// Domyślny zestaw agencyjny B2B / Studio
	$proposals = array(
		array(
			'title'         => 'Studio Editorial Petrol',
			'layout'        => 'studio-editorial',
			'fontPair'      => 'sans-modern',
			'bgFront'       => '#FAF9F6',
			'bgBack'        => '#141A24',
			'accent'        => '#0F766E',
			'textPrimary'   => '#14171F',
			'textSecondary' => '#5C6675',
			'textBack'      => '#F8FAFC',
			'tagline'       => 'Precyzja i nowoczesny standard',
		),
		array(
			'title'         => 'Split Left Grafit & Aqua',
			'layout'        => 'split-left',
			'fontPair'      => 'sans-modern',
			'bgFront'       => '#FFFFFF',
			'bgBack'        => '#18222F',
			'accent'        => '#164E63',
			'textPrimary'   => '#141A24',
			'textSecondary' => '#5A6577',
			'textBack'      => '#F8FAFC',
			'tagline'       => 'Zaufany partner w biznesie',
		),
		array(
			'title'         => 'Dark Executive Obsidian',
			'layout'        => 'dark-executive',
			'fontPair'      => 'serif-luxury',
			'bgFront'       => '#161A22',
			'bgBack'        => '#12151C',
			'accent'        => '#C6A364',
			'textPrimary'   => '#F7F5F0',
			'textSecondary' => '#B6BECA',
			'textBack'      => '#F7F5F0',
			'tagline'       => 'Klasa i bezkompromisowa jakość',
		),
	);

	if ( preg_match( '/kosmety|beauty|urod|spa|paznok|fryzj|makija|estet|złot|zlot|beż|bez|pastel|róż|rozow/u', $p ) ) {
		$proposals = array(
			array(
				'title'         => 'Soft Organic Kaszmir & Złoto',
				'layout'        => 'soft-organic',
				'fontPair'      => 'serif-luxury',
				'bgFront'       => '#FAF5EE',
				'bgBack'        => '#2A231E',
				'accent'        => '#B58D54',
				'textPrimary'   => '#29211C',
				'textSecondary' => '#786A60',
				'textBack'      => '#F6EFE6',
				'tagline'       => 'Naturalne piękno i harmonia',
			),
			array(
				'title'         => 'Studio Editorial Pudrowy Beż',
				'layout'        => 'studio-editorial',
				'fontPair'      => 'serif-luxury',
				'bgFront'       => '#FDF9F6',
				'bgBack'        => '#3B2D2A',
				'accent'        => '#A66F63',
				'textPrimary'   => '#2B201D',
				'textSecondary' => '#7C6762',
				'textBack'      => '#FDF9F6',
				'tagline'       => 'Sztuka świadomej pielęgnacji',
			),
			array(
				'title'         => 'Dark Executive Szampan',
				'layout'        => 'dark-executive',
				'fontPair'      => 'serif-luxury',
				'bgFront'       => '#1E1A18',
				'bgBack'        => '#181412',
				'accent'        => '#C9A769',
				'textPrimary'   => '#F8F4EE',
				'textSecondary' => '#C6BBAE',
				'textBack'      => '#F8F4EE',
				'tagline'       => 'Butikowy standard urody',
			),
		);
	} elseif ( preg_match( '/praw|kancelar|adwokat|radca|notar|finans|księg|ksieg|podatk|doradz|granat|konsult/u', $p ) ) {
		$proposals = array(
			array(
				'title'         => 'Dark Executive Granat & Mosiądz',
				'layout'        => 'dark-executive',
				'fontPair'      => 'serif-luxury',
				'bgFront'       => '#101D30',
				'bgBack'        => '#0D1726',
				'accent'        => '#B9985A',
				'textPrimary'   => '#F8FAFC',
				'textSecondary' => '#B7C4D6',
				'textBack'      => '#F8FAFC',
				'tagline'       => 'Rzetelność i poufność',
			),
			array(
				'title'         => 'Studio Editorial Kancelaria',
				'layout'        => 'studio-editorial',
				'fontPair'      => 'serif-luxury',
				'bgFront'       => '#F9F8F4',
				'bgBack'        => '#132238',
				'accent'        => '#1D3557',
				'textPrimary'   => '#101B2D',
				'textSecondary' => '#546175',
				'textBack'      => '#F8FAFC',
				'tagline'       => 'Bezpieczeństwo prawne biznesu',
			),
			array(
				'title'         => 'Split Left Głęboki Granat',
				'layout'        => 'split-left',
				'fontPair'      => 'serif-luxury',
				'bgFront'       => '#FFFFFF',
				'bgBack'        => '#122238',
				'accent'        => '#162B47',
				'textPrimary'   => '#121B28',
				'textSecondary' => '#5A6577',
				'textBack'      => '#F8FAFC',
				'tagline'       => 'Doświadczenie i strategia',
			),
		);
	} elseif ( preg_match( '/budow|remont|architekt|wnętrz|wnetrz|nieruchom|dewelop|stolar|hydraul|elektr|mechan|auto|warsztat/u', $p ) ) {
		$proposals = array(
			array(
				'title'         => 'Bold Brand Grafit & Terakota',
				'layout'        => 'bold-brand',
				'fontPair'      => 'geometric-tech',
				'bgFront'       => '#FAF9F7',
				'bgBack'        => '#1E2024',
				'accent'        => '#242933',
				'textPrimary'   => '#191C21',
				'textSecondary' => '#5D6470',
				'textBack'      => '#F8F7F4',
				'tagline'       => 'Solidna realizacja w detalach',
			),
			array(
				'title'         => 'Tech & Clean Architektura',
				'layout'        => 'tech-clean',
				'fontPair'      => 'sans-modern',
				'bgFront'       => '#F7F6F3',
				'bgBack'        => '#1F2429',
				'accent'        => '#B5623D',
				'textPrimary'   => '#1B1F24',
				'textSecondary' => '#5B626B',
				'textBack'      => '#F7F6F3',
				'tagline'       => 'Przestrzeń zaprojektowana z sensem',
			),
			array(
				'title'         => 'Dark Executive Stal & Bursztyn',
				'layout'        => 'dark-executive',
				'fontPair'      => 'geometric-tech',
				'bgFront'       => '#191B1F',
				'bgBack'        => '#14161A',
				'accent'        => '#C98A3E',
				'textPrimary'   => '#F6F7F9',
				'textSecondary' => '#AEB5C0',
				'textBack'      => '#F6F7F9',
				'tagline'       => 'Precyzja wykonania na lata',
			),
		);
	} elseif ( preg_match( '/it\b|tech|software|program|web|digital|marketing|agencj|startup|cyber|kreatyw/u', $p ) ) {
		$proposals = array(
			array(
				'title'         => 'Tech & Clean Indigo Slate',
				'layout'        => 'tech-clean',
				'fontPair'      => 'geometric-tech',
				'bgFront'       => '#F8FAFC',
				'bgBack'        => '#111827',
				'accent'        => '#3730A3',
				'textPrimary'   => '#0F172A',
				'textSecondary' => '#546175',
				'textBack'      => '#F8FAFC',
				'tagline'       => 'Nowoczesne produkty cyfrowe',
			),
			array(
				'title'         => 'Dark Executive Cyber Petrol',
				'layout'        => 'dark-executive',
				'fontPair'      => 'geometric-tech',
				'bgFront'       => '#0F1623',
				'bgBack'        => '#0C121D',
				'accent'        => '#0EA5A4',
				'textPrimary'   => '#F8FAFC',
				'textSecondary' => '#9FB0C7',
				'textBack'      => '#F8FAFC',
				'tagline'       => 'Technologia napędzająca wzrost',
			),
			array(
				'title'         => 'Bold Brand Studio Digital',
				'layout'        => 'bold-brand',
				'fontPair'      => 'sans-modern',
				'bgFront'       => '#FFFFFF',
				'bgBack'        => '#161B2E',
				'accent'        => '#1E293B',
				'textPrimary'   => '#0F172A',
				'textSecondary' => '#5A677A',
				'textBack'      => '#F8FAFC',
				'tagline'       => 'Design, kod i strategia',
			),
		);
	} elseif ( preg_match( '/medy|lekarz|stomat|dentyst|fizjo|rehabilit|psycholog|zdrow|klinik|optyk/u', $p ) ) {
		$proposals = array(
			array(
				'title'         => 'Studio Editorial Klinika',
				'layout'        => 'studio-editorial',
				'fontPair'      => 'sans-modern',
				'bgFront'       => '#FAFCFC',
				'bgBack'        => '#123C47',
				'accent'        => '#0E7490',
				'textPrimary'   => '#102A33',
				'textSecondary' => '#56707A',
				'textBack'      => '#F7FCFD',
				'tagline'       => 'Nowoczesna opieka medyczna',
			),
			array(
				'title'         => 'Soft Organic Szałwia Med',
				'layout'        => 'soft-organic',
				'fontPair'      => 'sans-modern',
				'bgFront'       => '#F5FAF8',
				'bgBack'        => '#1C423A',
				'accent'        => '#2F7D6D',
				'textPrimary'   => '#14332C',
				'textSecondary' => '#54736B',
				'textBack'      => '#F5FAF8',
				'tagline'       => 'Spokój, empatia i skuteczność',
			),
			array(
				'title'         => 'Split Left Czysty Petrol',
				'layout'        => 'split-left',
				'fontPair'      => 'sans-modern',
				'bgFront'       => '#FFFFFF',
				'bgBack'        => '#134E5E',
				'accent'        => '#135D6E',
				'textPrimary'   => '#0F252C',
				'textSecondary' => '#546E77',
				'textBack'      => '#FFFFFF',
				'tagline'       => 'Troska o Twoje zdrowie',
			),
		);
	} elseif ( preg_match( '/eko|eco|ogród|ogrod|floryst|kwiat|natura|zieleń|zielen|zielon|bio|vegan|kawiarn|gastron|restaur/u', $p ) ) {
		$proposals = array(
			array(
				'title'         => 'Soft Organic Botanika',
				'layout'        => 'soft-organic',
				'fontPair'      => 'serif-luxury',
				'bgFront'       => '#F6F7F2',
				'bgBack'        => '#1F3A2E',
				'accent'        => '#3F6A52',
				'textPrimary'   => '#1E3228',
				'textSecondary' => '#5B7064',
				'textBack'      => '#F6F7F2',
				'tagline'       => 'Naturalna estetyka i smak',
			),
			array(
				'title'         => 'Split Left Głęboki Las',
				'layout'        => 'split-left',
				'fontPair'      => 'serif-luxury',
				'bgFront'       => '#FAF8F3',
				'bgBack'        => '#213B2E',
				'accent'        => '#274938',
				'textPrimary'   => '#222A25',
				'textSecondary' => '#5D6B63',
				'textBack'      => '#F7F5EE',
				'tagline'       => 'Blisko natury każdego dnia',
			),
			array(
				'title'         => 'Bold Brand Espresso & Oliwa',
				'layout'        => 'bold-brand',
				'fontPair'      => 'sans-modern',
				'bgFront'       => '#FAF7F2',
				'bgBack'        => '#2D241E',
				'accent'        => '#3B2F27',
				'textPrimary'   => '#231C17',
				'textSecondary' => '#6E6158',
				'textBack'      => '#FAF7F2',
				'tagline'       => 'Rzemieślnicza jakość',
			),
		);
	}

	if ( preg_match( '/czerwon|karmin|bordo/u', $p ) ) {
		$proposals[0]['accent'] = '#8F2D36';
	} elseif ( preg_match( '/fiolet|lawend|śliw|sliw/u', $p ) ) {
		$proposals[0]['accent'] = '#5B3E7A';
	}

	return $proposals;
}

/**
 * AJAX: Generowanie 3 studyjnych propozycji wizytówki przez Gemini API (z fallbackiem i limitem 5/dobę).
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

	$allowed_layouts = iz_card_allowed_layouts();
	$allowed_fonts   = array( 'sans-modern', 'serif-luxury', 'geometric-tech' );

	$proposals = array();
	$source    = 'smart_engine';
	$api_key   = iz_card_get_gemini_api_key();

	if ( $api_key !== '' ) {
		$sys_instruction = 'Jesteś senior art directorem studia brandingu i drukarni iZebra.pl (standard Behance / MOO). Na podstawie opisu branży i stylu klienta zaproponuj dokładnie 3 zróżnicowane, studyjne projekty wizytówki 90x50 mm (format brutto ze spadami 96x56 mm). '
			. 'ZASADY ESTETYKI I DTP: '
			. '1) Używaj wyłącznie szlachetnych, stonowanych palet studyjnych o wysokim kontraście tekstu względem tła (np. kość słoniowa #FAF8F4, głęboki grafit #161A22, granat #112036, szampańskie złoto #B9975B, szałwia #3B6350, petrol #0F766E, terakota #A8573B) — unikaj jaskrawych, krzykliwych kolorów podstawowych RGB. '
			. '2) KRYTYCZNA ZASADA CIĘCIA NA GILOTYNIE: projekt NIE MOŻE zawierać ramek obwodowych wokół 4 krawędzi — korzystaj wyłącznie z 6 dostępnych układów: '
			. 'studio-editorial (jasny minimalizm B2B), split-left (lewy panel 34% w kolorze akcentu + jasna prawa strona), dark-executive (głębokie ciemne matowe tło + cienki dolny pasek akcentu), soft-organic (pastelowe tło + organiczny łuk przy prawej krawędzi), bold-brand (górny blok marki w kolorze akcentu + jasny dół), tech-clean (czysty układ z lewym paskiem akcentu). '
			. '3) Dla układu dark-executive ustaw ciemne bgFront (#111622-#1F1C1A) i jasny textPrimary (#F6F7F9). Dla jasnych układów ustaw jasne bgFront (#FFFFFF-#FAF7F2) i ciemny textPrimary (#111827-#2A221D). '
			. 'Zwróć WYŁĄCZNIE poprawny JSON: {"proposals":[{"title":"...","layout":"studio-editorial|split-left|dark-executive|soft-organic|bold-brand|tech-clean","fontPair":"sans-modern|serif-luxury|geometric-tech","bgFront":"#FAF9F6","bgBack":"#141A24","accent":"#0F766E","textPrimary":"#14171F","textSecondary":"#5C6675","textBack":"#F8FAFC","tagline":"krótkie hasło po polsku max 38 znaków"}]}.';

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
				'temperature'      => 0.72,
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
			$clean_json = preg_replace( '/^```(?:json)?\s*|\s*```$/m', '', trim( $text ) );
			$parsed     = json_decode( $clean_json, true );
			if ( is_array( $parsed ) && ! empty( $parsed['proposals'] ) && is_array( $parsed['proposals'] ) ) {
				$valid = array();
				foreach ( array_slice( $parsed['proposals'], 0, 3 ) as $idx => $item ) {
					if ( ! is_array( $item ) ) {
						continue;
					}
					$layout  = isset( $item['layout'] ) ? iz_card_normalize_layout( $item['layout'] ) : $allowed_layouts[ $idx % count( $allowed_layouts ) ];
					$font    = isset( $item['fontPair'] ) && in_array( $item['fontPair'], $allowed_fonts, true ) ? $item['fontPair'] : 'sans-modern';
					$valid[] = array(
						'title'         => sanitize_text_field( ! empty( $item['title'] ) ? mb_substr( (string) $item['title'], 0, 38, 'UTF-8' ) : 'Propozycja AI #' . ( $idx + 1 ) ),
						'layout'        => $layout,
						'fontPair'      => $font,
						'bgFront'       => iz_card_sanitize_hex( isset( $item['bgFront'] ) ? $item['bgFront'] : '', '#FAF9F6' ),
						'bgBack'        => iz_card_sanitize_hex( isset( $item['bgBack'] ) ? $item['bgBack'] : '', '#141A24' ),
						'accent'        => iz_card_sanitize_hex( isset( $item['accent'] ) ? $item['accent'] : '', '#0F766E' ),
						'textPrimary'   => iz_card_sanitize_hex( isset( $item['textPrimary'] ) ? $item['textPrimary'] : '', '#14171F' ),
						'textSecondary' => iz_card_sanitize_hex( isset( $item['textSecondary'] ) ? $item['textSecondary'] : '', '#5C6675' ),
						'textBack'      => iz_card_sanitize_hex( isset( $item['textBack'] ) ? $item['textBack'] : '', '#F8FAFC' ),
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
	$hex = ltrim( iz_card_sanitize_hex( $hex, '#14171F' ), '#' );
	return array(
		hexdec( substr( $hex, 0, 2 ) ),
		hexdec( substr( $hex, 2, 2 ) ),
		hexdec( substr( $hex, 4, 2 ) ),
	);
}

/**
 * Zwraca jasność (0..255) koloru HEX.
 */
function iz_card_hex_luminance( $hex ) {
	list( $r, $g, $b ) = iz_card_hex_to_rgb( $hex );
	return ( 0.299 * $r ) + ( 0.587 * $g ) + ( 0.114 * $b );
}

/**
 * Miesza dwa kolory HEX w proporcji $ratio (0 = hex1, 1 = hex2).
 */
function iz_card_mix_rgb( $hex1, $hex2, $ratio ) {
	list( $r1, $g1, $b1 ) = iz_card_hex_to_rgb( $hex1 );
	list( $r2, $g2, $b2 ) = iz_card_hex_to_rgb( $hex2 );
	$t = max( 0.0, min( 1.0, (float) $ratio ) );
	return array(
		(int) round( $r1 + ( $r2 - $r1 ) * $t ),
		(int) round( $g1 + ( $g2 - $g1 ) * $t ),
		(int) round( $b1 + ( $b2 - $b1 ) * $t ),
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
 * Rysuje tekst TTF w PHP GD z automatycznym skalowaniem w dół, jeśli przekracza $max_w.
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
	$ascii = function_exists( 'remove_accents' ) ? remove_accents( $text ) : $text;
	imagestring( $img, 5, (int) round( $centered ? $x - 100 : $x ), (int) round( $y - 16 ), $ascii, $color );
}

/**
 * Rysuje studyjny tekst z powiększonym trackingiem (rozstrzelone wersaliki dla stanowiska/nagłówka).
 */
function iz_card_gd_draw_tracked_fit( $img, $size_pt, $x, $y, $max_w, $color, $font_path, $text, $centered = false ) {
	$text = trim( (string) $text );
	if ( $text === '' ) {
		return;
	}
	// Rozstrzelone wersaliki (subtelny tracking studyjny z użyciem cienkich spacji)
	$upper = mb_strtoupper( $text, 'UTF-8' );
	$chars = preg_split( '//u', $upper, -1, PREG_SPLIT_NO_EMPTY );
	if ( is_array( $chars ) && count( $chars ) <= 38 ) {
		$tracked = implode( "\xE2\x80\x89", $chars ); // Thin space U+2009
	} else {
		$tracked = $upper;
	}
	iz_card_gd_draw_text_fit( $img, $size_pt, $x, $y, $max_w, $color, $font_path, $tracked, $centered );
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

			if ( $a >= 120 || ( $r > 240 && $g > 240 && $b > 240 ) ) {
				continue;
			}
			$new_a = $a;
			if ( $r > 226 && $g > 226 && $b > 226 ) {
				$min_c = min( $r, $g, $b );
				$fade  = ( $min_c - 226 ) / 15.0;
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
 * Jeśli logo jest umieszczane na ciemnym panelu/tle i jego nieprzezroczyste piksele są ciemne,
 * automatycznie tworzy rozjaśnioną/białą wersję kontrastową logo (zwraca nowy zasób GD lub oryginał).
 */
function iz_card_prepare_logo_for_bg_gd( $logo_gd, $bg_hex ) {
	if ( ! $logo_gd || iz_card_hex_luminance( $bg_hex ) >= 135 ) {
		return array( 'img' => $logo_gd, 'owned' => false );
	}
	$w     = imagesx( $logo_gd );
	$h     = imagesy( $logo_gd );
	$step  = max( 1, (int) floor( min( $w, $h ) / 40 ) );
	$sum   = 0.0;
	$count = 0;

	for ( $y = 0; $y < $h; $y += $step ) {
		for ( $x = 0; $x < $w; $x += $step ) {
			$rgba = imagecolorat( $logo_gd, $x, $y );
			$a    = ( $rgba >> 24 ) & 0x7F;
			if ( $a < 95 ) {
				$r = ( $rgba >> 16 ) & 0xFF;
				$g = ( $rgba >> 8 ) & 0xFF;
				$b = $rgba & 0xFF;
				$sum += ( 0.299 * $r ) + ( 0.587 * $g ) + ( 0.114 * $b );
				$count++;
			}
		}
	}

	if ( $count === 0 || ( $sum / $count ) >= 130 ) {
		return array( 'img' => $logo_gd, 'owned' => false );
	}

	$light = imagecreatetruecolor( $w, $h );
	if ( ! $light ) {
		return array( 'img' => $logo_gd, 'owned' => false );
	}
	imagealphablending( $light, false );
	imagesavealpha( $light, true );
	$trans = imagecolorallocatealpha( $light, 0, 0, 0, 127 );
	imagefilledrectangle( $light, 0, 0, $w, $h, $trans );

	for ( $y = 0; $y < $h; $y++ ) {
		for ( $x = 0; $x < $w; $x++ ) {
			$rgba = imagecolorat( $logo_gd, $x, $y );
			$a    = ( $rgba >> 24 ) & 0x7F;
			if ( $a >= 125 ) {
				continue;
			}
			$r   = ( $rgba >> 16 ) & 0xFF;
			$g   = ( $rgba >> 8 ) & 0xFF;
			$b   = $rgba & 0xFF;
			$lum = ( 0.299 * $r ) + ( 0.587 * $g ) + ( 0.114 * $b );
			if ( $lum < 140 ) {
				$nr = 248;
				$ng = 250;
				$nb = 252;
			} else {
				$nr = min( 255, (int) round( $r + ( 255 - $r ) * 0.45 ) );
				$ng = min( 255, (int) round( $g + ( 255 - $g ) * 0.45 ) );
				$nb = min( 255, (int) round( $b + ( 255 - $b ) * 0.45 ) );
			}
			$col = imagecolorallocatealpha( $light, $nr, $ng, $nb, $a );
			imagesetpixel( $light, $x, $y, $col );
		}
	}

	return array( 'img' => $light, 'owned' => true );
}

/**
 * Rysuje logo GD w zadanym boksie z zachowaniem proporcji i automatycznym kontrastem względem tła.
 */
function iz_card_gd_place_logo( $img, $logo_gd, $bg_hex, $box_x, $box_y, $max_w, $max_h, $align = 'center' ) {
	if ( ! $logo_gd ) {
		return array( 'w' => 0, 'h' => 0, 'x' => $box_x, 'y' => $box_y );
	}
	$prep = iz_card_prepare_logo_for_bg_gd( $logo_gd, $bg_hex );
	$src  = $prep['img'];
	$lw   = imagesx( $src );
	$lh   = imagesy( $src );
	$dw   = 0;
	$dh   = 0;
	$dx   = $box_x;
	$dy   = $box_y;

	if ( $lw > 0 && $lh > 0 ) {
		$scale = min( $max_w / $lw, $max_h / $lh );
		$dw    = max( 1, (int) round( $lw * $scale ) );
		$dh    = max( 1, (int) round( $lh * $scale ) );
		if ( $align === 'right' ) {
			$dx = (int) round( $box_x + $max_w - $dw );
		} elseif ( $align === 'left' ) {
			$dx = (int) round( $box_x );
		} else {
			$dx = (int) round( $box_x + ( $max_w - $dw ) / 2 );
		}
		$dy = (int) round( $box_y + ( $max_h - $dh ) / 2 );
		imagecopyresampled( $img, $src, $dx, $dy, 0, 0, $dw, $dh, $lw, $lh );
	}

	if ( ! empty( $prep['owned'] ) && $src ) {
		imagedestroy( $src );
	}

	return array( 'w' => $dw, 'h' => $dh, 'x' => $dx, 'y' => $dy );
}

/**
 * Rysuje ostre, wektorowe ikonki kontaktowe (telefon, e-mail, WWW, adres) w PHP GD 300 DPI.
 */
function iz_card_gd_draw_contact_icon( $img, $type, $cx, $cy, $color, $bg_color ) {
	$cx = (int) round( $cx );
	$cy = (int) round( $cy );
	imagesetthickness( $img, 3 );

	if ( $type === 'phone' ) {
		imagearc( $img, $cx + 4, $cy - 4, 22, 22, 95, 175, $color );
		imagefilledellipse( $img, $cx - 6, $cy - 8, 7, 7, $color );
		imagefilledellipse( $img, $cx + 7, $cy + 6, 7, 7, $color );
		imageline( $img, $cx - 5, $cy - 4, $cx + 4, $cy + 5, $color );
	} elseif ( $type === 'email' ) {
		imagerectangle( $img, $cx - 11, $cy - 7, $cx + 11, $cy + 7, $color );
		imageline( $img, $cx - 11, $cy - 7, $cx, $cy + 1, $color );
		imageline( $img, $cx + 11, $cy - 7, $cx, $cy + 1, $color );
	} elseif ( $type === 'website' ) {
		imageellipse( $img, $cx, $cy, 20, 20, $color );
		imageellipse( $img, $cx, $cy, 9, 20, $color );
		imageline( $img, $cx - 10, $cy, $cx + 10, $cy, $color );
	} elseif ( $type === 'address' ) {
		imagefilledellipse( $img, $cx, $cy - 4, 15, 15, $color );
		$tri = array( $cx - 6, $cy - 1, $cx + 6, $cy - 1, $cx, $cy + 11 );
		if ( PHP_VERSION_ID >= 80100 ) {
			imagefilledpolygon( $img, $tri, $color );
		} else {
			imagefilledpolygon( $img, $tri, 3, $color );
		}
		imagefilledellipse( $img, $cx, $cy - 4, 5, 5, $bg_color );
	}

	imagesetthickness( $img, 1 );
}

/**
 * Rysuje blok danych kontaktowych w PHP GD (1 lub 2 kolumny, z opcjonalnymi ikonkami).
 */
function iz_card_gd_draw_contacts( $img, $contacts, $x, $y_start, $max_w, $line_h, $font_pt, $show_icons, $col_text, $col_icon, $col_bg, $font_reg, $two_cols = false ) {
	if ( empty( $contacts ) ) {
		return;
	}
	if ( $two_cols && count( $contacts ) >= 2 ) {
		$col_gap = 34;
		$col_w   = ( $max_w - $col_gap ) / 2;
		$left    = array_slice( $contacts, 0, 2 );
		$right   = array_slice( $contacts, 2 );
		foreach ( $left as $idx => $c_item ) {
			$ly = $y_start + ( $idx * $line_h );
			if ( $show_icons ) {
				iz_card_gd_draw_contact_icon( $img, $c_item['type'], $x + 11, $ly - 8, $col_icon, $col_bg );
				iz_card_gd_draw_text_fit( $img, $font_pt, $x + 36, $ly, $col_w - 36, $col_text, $font_reg, $c_item['text'], false );
			} else {
				iz_card_gd_draw_text_fit( $img, $font_pt, $x, $ly, $col_w, $col_text, $font_reg, $c_item['text'], false );
			}
		}
		$rx = $x + $col_w + $col_gap;
		foreach ( $right as $idx => $c_item ) {
			$ly = $y_start + ( $idx * $line_h );
			if ( $show_icons ) {
				iz_card_gd_draw_contact_icon( $img, $c_item['type'], $rx + 11, $ly - 8, $col_icon, $col_bg );
				iz_card_gd_draw_text_fit( $img, $font_pt, $rx + 36, $ly, $col_w - 36, $col_text, $font_reg, $c_item['text'], false );
			} else {
				iz_card_gd_draw_text_fit( $img, $font_pt, $rx, $ly, $col_w, $col_text, $font_reg, $c_item['text'], false );
			}
		}
		return;
	}

	foreach ( $contacts as $idx => $c_item ) {
		$ly = $y_start + ( $idx * $line_h );
		if ( $show_icons ) {
			iz_card_gd_draw_contact_icon( $img, $c_item['type'], $x + 11, $ly - 8, $col_icon, $col_bg );
			iz_card_gd_draw_text_fit( $img, $font_pt, $x + 38, $ly, $max_w - 38, $col_text, $font_reg, $c_item['text'], false );
		} else {
			iz_card_gd_draw_text_fit( $img, $font_pt, $x, $ly, $max_w, $col_text, $font_reg, $c_item['text'], false );
		}
	}
}

/**
 * Generuje obraz PHP GD 1134x661 px (96x56 mm przy 300 DPI) dla przodu lub tyłu wizytówki (6 układów studyjnych, 1:1 z canvas).
 */
function iz_card_render_production_side_jpeg( $data, $side = 'front', $logo_gd = null ) {
	if ( ! function_exists( 'imagecreatetruecolor' ) ) {
		return '';
	}

	// 96x56 mm @ 300 DPI = 1134 x 661 px (spad 3 mm = 35 px z każdej strony, strefa bezpieczna 7 mm = 82 px).
	$w    = 1134;
	$h    = 661;
	$safe = 82;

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

	$layout     = iz_card_normalize_layout( $data['layout'] );
	$bg_hex     = ( $side === 'back' ) ? $data['bgBack'] : $data['bgFront'];
	$accent_hex = $data['accent'];
	$tp_hex     = ( $side === 'back' ) ? $data['textBack'] : $data['textPrimary'];
	$ts_hex     = $data['textSecondary'];

	list( $bgr, $bgg, $bgb ) = iz_card_hex_to_rgb( $bg_hex );
	list( $acr, $acg, $acb ) = iz_card_hex_to_rgb( $accent_hex );
	list( $tpr, $tpg, $tpb ) = iz_card_hex_to_rgb( $tp_hex );
	list( $tsr, $tsg, $tsb ) = iz_card_hex_to_rgb( $ts_hex );

	$col_bg      = imagecolorallocate( $img, $bgr, $bgg, $bgb );
	$col_accent  = imagecolorallocate( $img, $acr, $acg, $acb );
	$col_tp      = imagecolorallocate( $img, $tpr, $tpg, $tpb );
	$col_ts      = imagecolorallocate( $img, $tsr, $tsg, $tsb );
	$col_white   = imagecolorallocate( $img, 248, 250, 252 );
	$col_dark    = imagecolorallocate( $img, 20, 23, 31 );
	$col_hair    = imagecolorallocatealpha( $img, $tpr, $tpg, $tpb, 104 );
	$col_ac_soft = imagecolorallocatealpha( $img, $acr, $acg, $acb, 108 );

	// Tło bazowe (dla Dark Executive: subtelne matowe przejście tonalne)
	if ( $layout === 'dark-executive' ) {
		$top_r = max( 0, $bgr - 8 );
		$top_g = max( 0, $bgg - 8 );
		$top_b = max( 0, $bgb - 6 );
		$bot_r = min( 255, $bgr + 14 );
		$bot_g = min( 255, $bgg + 14 );
		$bot_b = min( 255, $bgb + 18 );
		for ( $yy = 0; $yy < $h; $yy++ ) {
			$t  = $yy / max( 1, $h - 1 );
			$cr = (int) round( $top_r + ( $bot_r - $top_r ) * $t );
			$cg = (int) round( $top_g + ( $bot_g - $top_g ) * $t );
			$cb = (int) round( $top_b + ( $bot_b - $top_b ) * $t );
			$lc = imagecolorallocate( $img, $cr, $cg, $cb );
			imageline( $img, 0, $yy, $w, $yy, $lc );
		}
	} else {
		imagefilledrectangle( $img, 0, 0, $w, $h, $col_bg );
	}

	$fonts      = iz_card_find_fonts( $data['fontPair'] );
	$show_icons = ! empty( $data['showIcons'] );
	$company    = trim( (string) $data['company'] );
	$fullname   = trim( (string) $data['fullname'] );
	$role       = trim( (string) $data['role'] );
	$tagline    = trim( (string) $data['tagline'] );
	$website    = trim( (string) $data['website'] );

	$contacts = array();
	if ( trim( (string) $data['phone'] ) !== '' ) {
		$contacts[] = array( 'type' => 'phone', 'text' => trim( (string) $data['phone'] ) );
	}
	if ( trim( (string) $data['email'] ) !== '' ) {
		$contacts[] = array( 'type' => 'email', 'text' => trim( (string) $data['email'] ) );
	}
	if ( $website !== '' ) {
		$contacts[] = array( 'type' => 'website', 'text' => $website );
	}
	if ( trim( (string) $data['address'] ) !== '' ) {
		$contacts[] = array( 'type' => 'address', 'text' => trim( (string) $data['address'] ) );
	}

	$on_accent_col = ( iz_card_hex_luminance( $accent_hex ) < 145 ) ? $col_white : $col_dark;

	if ( $side === 'front' ) {
		if ( $layout === 'studio-editorial' ) {
			// 1. STUDIO EDITORIAL (Minimalistyczny B2B — ≥35% oddechu, czysta typografia, linia podziału nad kontaktem)
			$x_left     = $safe + 12;
			$right_lim  = $w - $safe - 12;
			$header_max = $right_lim - $x_left;

			if ( $logo_gd ) {
				$placed     = iz_card_gd_place_logo( $img, $logo_gd, $bg_hex, $right_lim - 290, $safe + 4, 290, 210, 'right' );
				$header_max = max( 340, ( $placed['x'] - 34 ) - $x_left );
			}

			// Subtelny krótki akcent typograficzny nad nagłówkiem
			imagefilledrectangle( $img, $x_left, $safe + 16, $x_left + 72, $safe + 22, $col_accent );

			$y_cur = 158;
			if ( $company !== '' ) {
				iz_card_gd_draw_text_fit( $img, 36, $x_left, $y_cur, $header_max, $col_accent, $fonts['bold'], mb_strtoupper( $company, 'UTF-8' ), false );
				$y_cur += ( $fullname !== '' ) ? 66 : 44;
			}
			if ( $fullname !== '' ) {
				iz_card_gd_draw_text_fit( $img, 44, $x_left, $y_cur, $header_max, $col_tp, $fonts['bold'], $fullname, false );
				$y_cur += ( $role !== '' ) ? 46 : 36;
			}
			if ( $role !== '' ) {
				iz_card_gd_draw_tracked_fit( $img, 19, $x_left, $y_cur, $header_max, $col_ts, $fonts['regular'], $role, false );
				$y_cur += 34;
			}

			$div_y = max( 320, min( 420, $y_cur + 56 ) );
			imagefilledrectangle( $img, $x_left, $div_y, $right_lim, $div_y + 2, $col_hair );

			iz_card_gd_draw_contacts(
				$img,
				$contacts,
				$x_left,
				$div_y + 54,
				$right_lim - $x_left,
				56,
				22,
				$show_icons,
				$col_tp,
				$col_accent,
				$col_bg,
				$fonts['regular'],
				true
			);
		} elseif ( $layout === 'split-left' ) {
			// 2. SPLIT LEFT (Nowoczesny Panel Boczny 34% — pełny spad lewa/góra/dół + auto-kontrast logo)
			$panel_w = 386;
			imagefilledrectangle( $img, 0, 0, $panel_w, $h, $col_accent );

			if ( $logo_gd ) {
				iz_card_gd_place_logo( $img, $logo_gd, $accent_hex, 54, 150, $panel_w - 108, 360, 'center' );
			} else {
				$mono = mb_strtoupper( mb_substr( $company !== '' ? $company : 'IZ', 0, 2, 'UTF-8' ), 'UTF-8' );
				iz_card_gd_draw_text_fit( $img, 76, $panel_w / 2, 355, 260, $on_accent_col, $fonts['bold'], $mono, true );
				if ( $tagline !== '' ) {
					iz_card_gd_draw_text_fit( $img, 17, $panel_w / 2, 412, $panel_w - 90, $on_accent_col, $fonts['regular'], $tagline, true );
				}
			}

			$text_x   = $panel_w + 56;
			$body_max = ( $w - $safe - 10 ) - $text_x;
			$y_cur    = 152;

			if ( $company !== '' ) {
				iz_card_gd_draw_text_fit( $img, 34, $text_x, $y_cur, $body_max, $col_accent, $fonts['bold'], mb_strtoupper( $company, 'UTF-8' ), false );
				$y_cur += ( $fullname !== '' ) ? 66 : 42;
			}
			if ( $fullname !== '' ) {
				iz_card_gd_draw_text_fit( $img, 44, $text_x, $y_cur, $body_max, $col_tp, $fonts['bold'], $fullname, false );
				$y_cur += ( $role !== '' ) ? 44 : 38;
			}
			if ( $role !== '' ) {
				iz_card_gd_draw_tracked_fit( $img, 18, $text_x, $y_cur, $body_max, $col_ts, $fonts['regular'], $role, false );
				$y_cur += 32;
			}

			$rule_y = max( 242, min( 322, $y_cur + 22 ) );
			imagefilledrectangle( $img, $text_x, $rule_y, $text_x + 92, $rule_y + 4, $col_accent );

			$line_h    = ( count( $contacts ) >= 4 && $rule_y > 295 ) ? 48 : 54;
			$y_contact = $rule_y + 52;
			if ( count( $contacts ) > 0 && ( $y_contact + ( count( $contacts ) - 1 ) * $line_h ) > ( $h - $safe + 4 ) ) {
				$y_contact = max( 240, ( $h - $safe + 4 ) - ( count( $contacts ) - 1 ) * $line_h );
			}

			iz_card_gd_draw_contacts(
				$img,
				$contacts,
				$text_x,
				$y_contact,
				$body_max,
				$line_h,
				22,
				$show_icons,
				$col_tp,
				$col_accent,
				$col_bg,
				$fonts['regular'],
				false
			);
		} elseif ( $layout === 'dark-executive' ) {
			// 3. DARK EXECUTIVE (Ciemny matowy prestiż + cienki dolny pasek akcentu pełnym spadem 3 mm)
			imagefilledrectangle( $img, 0, $h - 46, $w, $h, $col_accent );

			$x_left     = $safe + 14;
			$right_lim  = $w - $safe - 14;
			$header_max = $right_lim - $x_left;

			if ( $logo_gd ) {
				$placed     = iz_card_gd_place_logo( $img, $logo_gd, $bg_hex, $right_lim - 295, $safe + 8, 295, 220, 'right' );
				$header_max = max( 340, ( $placed['x'] - 34 ) - $x_left );
			}

			$y_cur = 154;
			if ( $company !== '' ) {
				iz_card_gd_draw_tracked_fit( $img, 24, $x_left, $y_cur, $header_max, $col_accent, $fonts['bold'], $company, false );
				$y_cur += ( $fullname !== '' ) ? 66 : 44;
			}
			if ( $fullname !== '' ) {
				iz_card_gd_draw_text_fit( $img, 46, $x_left, $y_cur, $header_max, $col_tp, $fonts['bold'], $fullname, false );
				$y_cur += ( $role !== '' ) ? 46 : 38;
			}
			if ( $role !== '' ) {
				iz_card_gd_draw_text_fit( $img, 24, $x_left, $y_cur, $header_max, $col_ts, $fonts['regular'], $role, false );
				$y_cur += 34;
			}

			$rule_y = max( 256, min( 336, $y_cur + 24 ) );
			imagefilledrectangle( $img, $x_left, $rule_y, $x_left + 110, $rule_y + 4, $col_accent );

			$line_h    = ( count( $contacts ) >= 4 && $rule_y > 305 ) ? 46 : 52;
			$y_contact = $rule_y + 52;
			if ( count( $contacts ) > 0 && ( $y_contact + ( count( $contacts ) - 1 ) * $line_h ) > ( $h - 78 ) ) {
				$y_contact = max( 250, ( $h - 78 ) - ( count( $contacts ) - 1 ) * $line_h );
			}

			iz_card_gd_draw_contacts(
				$img,
				$contacts,
				$x_left,
				$y_contact,
				$right_lim - $x_left,
				$line_h,
				22,
				$show_icons,
				$col_tp,
				$col_accent,
				$col_bg,
				$fonts['regular'],
				false
			);
		} elseif ( $layout === 'soft-organic' ) {
			// 4. SOFT ORGANIC / BEAUTY (Pastelowe tło + miękki organiczny łuk przy prawej krawędzi ze spadem 3 mm)
			list( $or, $og, $ob )   = iz_card_mix_rgb( $bg_hex, $accent_hex, 0.16 );
			list( $or2, $og2, $ob2 ) = iz_card_mix_rgb( $bg_hex, $accent_hex, 0.28 );
			$col_org1 = imagecolorallocate( $img, $or, $og, $ob );
			$col_org2 = imagecolorallocate( $img, $or2, $og2, $ob2 );

			// Miękki organiczny łuk wychodzący poza prawą krawędź spadu 96x56 mm
			imagefilledellipse( $img, $w + 40, (int) round( $h * 0.46 ), 760, 860, $col_org1 );
			imagefilledellipse( $img, $w + 115, (int) round( $h * 0.62 ), 560, 620, $col_org2 );

			$x_left     = $safe + 14;
			$right_lim  = $w - $safe - 10;
			$header_max = 640;

			if ( $logo_gd ) {
				$placed     = iz_card_gd_place_logo( $img, $logo_gd, $bg_hex, $right_lim - 300, 140, 300, 250, 'center' );
				$header_max = max( 360, ( $placed['x'] - 32 ) - $x_left );
			}

			$y_cur = 152;
			if ( $company !== '' ) {
				iz_card_gd_draw_text_fit( $img, 36, $x_left, $y_cur, $header_max, $col_accent, $fonts['bold'], $company, false );
				$y_cur += ( $fullname !== '' ) ? 64 : 42;
			}
			if ( $fullname !== '' ) {
				iz_card_gd_draw_text_fit( $img, 42, $x_left, $y_cur, $header_max, $col_tp, $fonts['bold'], $fullname, false );
				$y_cur += ( $role !== '' ) ? 44 : 36;
			}
			if ( $role !== '' ) {
				iz_card_gd_draw_tracked_fit( $img, 18, $x_left, $y_cur, $header_max, $col_ts, $fonts['regular'], $role, false );
				$y_cur += 32;
			}

			$line_h    = ( count( $contacts ) >= 4 && $y_cur > 290 ) ? 48 : 54;
			$y_contact = max( 256, min( 360, $y_cur + 44 ) );
			if ( count( $contacts ) > 0 && ( $y_contact + ( count( $contacts ) - 1 ) * $line_h ) > ( $h - $safe + 4 ) ) {
				$y_contact = max( 245, ( $h - $safe + 4 ) - ( count( $contacts ) - 1 ) * $line_h );
			}

			iz_card_gd_draw_contacts(
				$img,
				$contacts,
				$x_left,
				$y_contact,
				$header_max + 40,
				$line_h,
				22,
				$show_icons,
				$col_tp,
				$col_accent,
				$col_bg,
				$fonts['regular'],
				false
			);
		} elseif ( $layout === 'bold-brand' ) {
			// 5. BOLD BRAND (Górny blok barwny pełnym spadem góra/lewo/prawo + dwukolumnowy dół)
			$band_h = 252;
			imagefilledrectangle( $img, 0, 0, $w, $band_h, $col_accent );

			$x_left    = $safe + 12;
			$right_lim = $w - $safe - 12;

			if ( $logo_gd ) {
				$placed = iz_card_gd_place_logo( $img, $logo_gd, $accent_hex, $x_left, 56, 270, 160, 'left' );
				$tx     = $placed['x'] + $placed['w'] + 34;
				$tmax   = max( 300, $right_lim - $tx );
				if ( $company !== '' ) {
					iz_card_gd_draw_text_fit( $img, 38, $tx, $tagline !== '' ? 146 : 162, $tmax, $on_accent_col, $fonts['bold'], mb_strtoupper( $company, 'UTF-8' ), false );
				}
				if ( $tagline !== '' ) {
					iz_card_gd_draw_text_fit( $img, 20, $tx, 192, $tmax, $on_accent_col, $fonts['regular'], $tagline, false );
				}
			} else {
				if ( $company !== '' ) {
					iz_card_gd_draw_text_fit( $img, 42, $x_left, $tagline !== '' ? 148 : 168, $right_lim - $x_left, $on_accent_col, $fonts['bold'], mb_strtoupper( $company, 'UTF-8' ), false );
				}
				if ( $tagline !== '' ) {
					iz_card_gd_draw_text_fit( $img, 21, $x_left, 196, $right_lim - $x_left, $on_accent_col, $fonts['regular'], $tagline, false );
				}
			}

			// Dolna część dwukolumnowa (lub pełna 2-kolumnowa sekcja kontaktów jeśli brak imienia i stanowiska)
			$has_person = ( $fullname !== '' || $role !== '' );
			if ( $has_person ) {
				$col1_w = 430;
				$div_x  = $x_left + $col1_w + 26;
				imagefilledrectangle( $img, $div_x, $band_h + 52, $div_x + 2, $h - $safe + 6, $col_hair );

				$py = $band_h + 114;
				if ( $fullname !== '' ) {
					iz_card_gd_draw_text_fit( $img, 38, $x_left, $py, $col1_w, $col_tp, $fonts['bold'], $fullname, false );
					$py += 48;
				}
				if ( $role !== '' ) {
					iz_card_gd_draw_tracked_fit( $img, 18, $x_left, $py, $col1_w, $col_ts, $fonts['regular'], $role, false );
				}

				$col2_x = $div_x + 34;
				$col2_w = $right_lim - $col2_x;
				$line_h = ( count( $contacts ) >= 4 ) ? 54 : 60;
				iz_card_gd_draw_contacts(
					$img,
					$contacts,
					$col2_x,
					$band_h + 102,
					$col2_w,
					$line_h,
					22,
					$show_icons,
					$col_tp,
					$col_accent,
					$col_bg,
					$fonts['regular'],
					false
				);
			} else {
				iz_card_gd_draw_contacts(
					$img,
					$contacts,
					$x_left,
					$band_h + 125,
					$right_lim - $x_left,
					66,
					24,
					$show_icons,
					$col_tp,
					$col_accent,
					$col_bg,
					$fonts['regular'],
					true
				);
			}
		} else {
			// 6. TECH & CLEAN (Precyzyjna siatka korporacyjna z lewym pionowym paskiem akcentu pełnym spadem 3 mm)
			imagefilledrectangle( $img, 0, 0, 52, $h, $col_accent );

			// Subtelna siatka kropek w prawym górnym narożniku wewnątrz strefy bezpiecznej
			for ( $dx = 0; $dx < 4; $dx++ ) {
				for ( $dy = 0; $dy < 3; $dy++ ) {
					imagefilledellipse( $img, $w - 94 - ( $dx * 28 ), 92 + ( $dy * 28 ), 5, 5, $col_ac_soft );
				}
			}

			$x_left     = 106;
			$right_lim  = $w - $safe - 10;
			$header_max = $right_lim - $x_left;

			if ( $logo_gd ) {
				$placed     = iz_card_gd_place_logo( $img, $logo_gd, $bg_hex, $right_lim - 285, $safe + 8, 285, 205, 'right' );
				$header_max = max( 340, ( $placed['x'] - 32 ) - $x_left );
			}

			$y_cur = 152;
			if ( $company !== '' ) {
				iz_card_gd_draw_text_fit( $img, 35, $x_left, $y_cur, $header_max, $col_accent, $fonts['bold'], mb_strtoupper( $company, 'UTF-8' ), false );
				$y_cur += ( $fullname !== '' ) ? 64 : 42;
			}
			if ( $fullname !== '' ) {
				iz_card_gd_draw_text_fit( $img, 44, $x_left, $y_cur, $header_max, $col_tp, $fonts['bold'], $fullname, false );
				$y_cur += ( $role !== '' ) ? 44 : 36;
			}
			if ( $role !== '' ) {
				iz_card_gd_draw_tracked_fit( $img, 18, $x_left, $y_cur, $header_max, $col_ts, $fonts['regular'], $role, false );
				$y_cur += 32;
			}

			$div_y = max( 264, min( 344, $y_cur + 28 ) );
			imagefilledrectangle( $img, $x_left, $div_y, $right_lim, $div_y + 2, $col_hair );
			imagefilledrectangle( $img, $x_left, $div_y, $x_left + 120, $div_y + 4, $col_accent );

			$line_h    = ( count( $contacts ) >= 4 && $div_y > 315 ) ? 48 : 54;
			$y_contact = $div_y + 52;
			if ( count( $contacts ) > 0 && ( $y_contact + ( count( $contacts ) - 1 ) * $line_h ) > ( $h - $safe + 4 ) ) {
				$y_contact = max( 256, ( $h - $safe + 4 ) - ( count( $contacts ) - 1 ) * $line_h );
			}

			iz_card_gd_draw_contacts(
				$img,
				$contacts,
				$x_left,
				$y_contact,
				$right_lim - $x_left,
				$line_h,
				22,
				$show_icons,
				$col_tp,
				$col_accent,
				$col_bg,
				$fonts['regular'],
				false
			);
		}
	} else {
		// NOWOCZESNY REWERS (TYŁ) — stylistycznie dopasowany do przodu, duże logo na środku, maks. 1 krawędź pełnym spadem 3 mm
		if ( $layout === 'dark-executive' || $layout === 'split-left' ) {
			imagefilledrectangle( $img, 0, $h - 46, $w, $h, $col_accent );
		} elseif ( $layout === 'bold-brand' ) {
			imagefilledrectangle( $img, 0, 0, $w, 46, $col_accent );
		} elseif ( $layout === 'tech-clean' ) {
			imagefilledrectangle( $img, 0, 0, 52, $h, $col_accent );
		} elseif ( $layout === 'soft-organic' ) {
			list( $or, $og, $ob ) = iz_card_mix_rgb( $bg_hex, $accent_hex, 0.22 );
			$col_org = imagecolorallocate( $img, $or, $og, $ob );
			imagefilledellipse( $img, $w + 60, (int) round( $h * 0.5 ), 640, 740, $col_org );
		} else {
			// studio-editorial: subtelna linia akcentu u dołu (bez obwodowej ramki)
			imagefilledrectangle( $img, 0, $h - 38, $w, $h, $col_accent );
		}

		$back_max = $w - ( $safe * 2 ) - 40;
		$cy       = 335;
		if ( $logo_gd ) {
			iz_card_gd_place_logo( $img, $logo_gd, $bg_hex, (int) round( ( $w - 400 ) / 2 ), 108, 400, 245, 'center' );
			$cy = 420;
		}

		if ( $company !== '' ) {
			iz_card_gd_draw_tracked_fit( $img, $logo_gd ? 30 : 42, $w / 2, $cy, $back_max, $col_tp, $fonts['bold'], $company, true );
		}
		if ( $tagline !== '' ) {
			iz_card_gd_draw_text_fit( $img, 22, $w / 2, $cy + 52, $back_max, $col_accent, $fonts['regular'], $tagline, true );
		}
		if ( $website !== '' ) {
			iz_card_gd_draw_text_fit( $img, 24, $w / 2, $h - 94, $back_max, $col_tp, $fonts['regular'], $website, true );
		}
	}

	ob_start();
	imagejpeg( $img, null, 98 );
	$jpeg_bin = ob_get_clean();
	imagedestroy( $img );

	return is_string( $jpeg_bin ) ? $jpeg_bin : '';
}

/**
 * Składa 1- lub 2-stronicowy plik produkcyjny PDF 1.4 (MediaBox 96x56 mm, TrimBox 90x50 mm, 300 DPI).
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

	$objects  = array();
	$page_ids = array();
	$next_id  = 3;

	foreach ( $jpeg_pages as $idx => $jpg_bin ) {
		$img_id     = $next_id++;
		$content_id = $next_id++;
		$page_id    = $next_id++;
		$img_name   = 'Im' . ( $idx + 1 );

		$objects[ $img_id ] = "<< /Type /XObject /Subtype /Image /Width {$px_w} /Height {$px_h} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen( $jpg_bin ) . " >>\nstream\n" . $jpg_bin . "\nendstream";

		$stream                 = sprintf( "q\n%.3F 0 0 %.3F 0 0 cm\n/%s Do\nQ\n", $pt_w, $pt_h, $img_name );
		$objects[ $content_id ] = "<< /Length " . strlen( $stream ) . " >>\nstream\n" . $stream . "\nendstream";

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
				$score += ( $vn === '200' ) ? 10 : -50;
			} elseif ( $kn === 'zadruk' ) {
				$is_2   = ( strpos( $vn, 'dwustron' ) !== false || strpos( $vn, '4+4' ) !== false );
				$is_1   = ( strpos( $vn, 'jednostron' ) !== false || strpos( $vn, '4+0' ) !== false );
				$score += ( ( $want_double && $is_2 ) || ( ! $want_double && $is_1 ) ) ? 10 : -50;
			} elseif ( $kn === 'papier' ) {
				$score += ( strpos( $vn, 'kreda' ) !== false && strpos( $vn, '350' ) !== false ) ? 8 : -20;
			} elseif ( $kn === 'uszlachetnienie' ) {
				$score += ( strpos( $vn, 'kreda' ) !== false || strpos( $vn, 'bez laminatu' ) !== false || strpos( $vn, 'brak' ) !== false ) ? 8 : -10;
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

	$allowed_fonts = array( 'sans-modern', 'serif-luxury', 'geometric-tech' );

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
		'layout'        => iz_card_normalize_layout( $decoded['layout'] ?? 'studio-editorial' ),
		'fontPair'      => ( isset( $decoded['fontPair'] ) && in_array( $decoded['fontPair'], $allowed_fonts, true ) ) ? $decoded['fontPair'] : 'sans-modern',
		'bgFront'       => iz_card_sanitize_hex( $decoded['bgFront'] ?? '#FAF9F6', '#FAF9F6' ),
		'bgBack'        => iz_card_sanitize_hex( $decoded['bgBack'] ?? '#14171F', '#14171F' ),
		'accent'        => iz_card_sanitize_hex( $decoded['accent'] ?? '#0F766E', '#0F766E' ),
		'textPrimary'   => iz_card_sanitize_hex( $decoded['textPrimary'] ?? '#14171F', '#14171F' ),
		'textSecondary' => iz_card_sanitize_hex( $decoded['textSecondary'] ?? '#5C6675', '#5C6675' ),
		'textBack'      => iz_card_sanitize_hex( $decoded['textBack'] ?? '#F8FAFC', '#F8FAFC' ),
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
