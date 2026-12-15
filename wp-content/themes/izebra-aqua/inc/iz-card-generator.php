<?php
/**
 * iZebra.pl — Generator wizytówek online (AI + 6 studyjnych układów wektorowych DTP)
 *
 * - Shortcode: [iz_card_generator] na podstronie /wygeneruj-projekt/
 * - Czysty, wyraźny podgląd 72 DPI na <canvas> (bez znaku wodnego i bez rozmywania przy utracie fokusu)
 * - Bezpieczny margines min. 8 mm od linii cięcia (11 mm od krawędzi brutto 96x56 mm) + Drag & Drop logo i tekstów
 * - Prawdziwy wektorowy PDF 96x56 mm (TrimBox 90x50 mm): zero kompresji JPEG, bezstratne PNG /SMask, teksty w krzywych
 * - Przekierowanie na Wizytówki Standard (ID 70675) lub Wizytówki Express 24h (ID 85992) z automatycznym podpięciem Pliku nr 1 i Pliku nr 2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'IZ_CARD_PRODUCT_ID' ) ) {
	define( 'IZ_CARD_PRODUCT_ID', 70675 );
}

if ( ! defined( 'IZ_CARD_EXPRESS_PRODUCT_ID' ) ) {
	define( 'IZ_CARD_EXPRESS_PRODUCT_ID', 85992 );
}

if ( ! defined( 'IZ_CARD_AI_DAILY_LIMIT' ) ) {
	define( 'IZ_CARD_AI_DAILY_LIMIT', 5 );
}

require_once __DIR__ . '/iz-card-vector-pdf.php';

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
 * Zakładka ustawień w WP Admin (Ustawienia -> Kreator wizytówek AI).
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
		$new_key = isset( $_POST['iz_gemini_api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['iz_gemini_api_key'] ) ) ) : '';
		update_option( 'iz_gemini_api_key', $new_key, false );
		if ( $new_key !== '' && class_exists( 'IZ_SEO_Gemini' ) && method_exists( 'IZ_SEO_Gemini', 'save_api_key_env' ) ) {
			IZ_SEO_Gemini::save_api_key_env( $new_key );
		}
		$notice = '<div class="notice notice-success"><p>Zapisano klucz Gemini API (aktywny dla kreatora wizytówek AI oraz automatycznej publikacji bloga SEO 2× dziennie).</p></div>';
	}
	$saved_key  = (string) get_option( 'iz_gemini_api_key', '' );
	$active_key = iz_card_get_gemini_api_key();
	$key_source = 'brak (aktywny tryb studyjnego silnika słów kluczowych)';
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
 * Automatyczne utworzenie/aktualizacja podstrony /wygeneruj-projekt/ (v2: bez wzmianek o znaku wodnym),
 * metadanych Rank Math (80+ pkt) oraz pozycji "Wygeneruj projekt" w menu głównym izebra.pl.
 */
add_action( 'init', function() {
	if ( get_option( 'iz_card_generator_setup_v2', '' ) === '1' ) {
		return;
	}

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
		. '<h2>Generator wizytówek online – zaprojektuj wektorowo i wydrukuj w drukarni iZebra.pl</h2>'
		. '<p>Nasz <strong>generator wizytówek online</strong> pozwala w kilka minut przygotować nowoczesny, studyjny projekt wizytówki firmowej 90×50 mm i płynnie przejść do wyboru papieru, uszlachetnienia oraz nakładu (Standard lub Express 24h) w drukarni iZebra.pl. Nie potrzebujesz programów DTP — wpisz dane, dopasuj ułożenie myszką w bezpiecznej strefie druku i zatwierdź projekt.</p>'
		. '<div class="iz-cg-seo-grid">'
		. '<div class="iz-cg-seo-card">'
		. '<h3>1. Sztuczna inteligencja + 6 studyjnych układów DTP</h3>'
		. '<p>Opisz swoją branżę (np. salon kosmetyczny, kancelaria prawna, architektura, IT), a nasz <strong>generator wizytówek online</strong> dobierze szlachetną paletę barw i układ. Wgraj własne logo (PNG, JPG, SVG z automatycznym usuwaniem białego tła) i przesuń elementy metodą Drag &amp; Drop.</p>'
		. '</div>'
		. '<div class="iz-cg-seo-card">'
		. '<h3>2. Wektorowy plik produkcyjny PDF w krzywych (96×56 mm)</h3>'
		. '<p>Po zatwierdzeniu projektu serwer generuje prawdziwy wektorowy plik PDF (format brutto 96×56 mm ze spadami 3 mm, TrimBox 90×50 mm, bezpieczny margines min. 8 mm od linii cięcia), z tekstami zamienionymi na krzywe wektorowe i bezstratnie osadzonym logo.</p>'
		. '</div>'
		. '<div class="iz-cg-seo-card">'
		. '<h3>3. Pełny wybór papieru i nakładu — Standard lub Express 24h</h3>'
		. '<p>Wygenerowane pliki (Plik nr 1 – przód oraz Plik nr 2 – tył) automatycznie podpinają się na karcie produktu <a href="' . esc_url( home_url( '/produkt/wizytowka/' ) ) . '">Wizytówki Standard</a> lub <a href="' . esc_url( home_url( '/produkt/wizytowki-expres/' ) ) . '">Wizytówki Express 24h</a>, gdzie wybierzesz papier, laminat i nakład.</p>'
		. '</div>'
		. '</div>'
		. '<h2>Jak działa generator wizytówek online w iZebra.pl?</h2>'
		. '<ol class="iz-cg-seo-steps">'
		. '<li><strong>Uzupełnij dane i logo:</strong> wpisz nazwę firmy, opcjonalnie imię i nazwisko, stanowisko oraz dane kontaktowe. Wgraj własne logo i zdecyduj, czy chcesz wyświetlać wektorowe ikonki kontaktowe.</li>'
		. '<li><strong>Wybierz styl AI i dopasuj układ myszką:</strong> kliknij <em>„Generuj propozycje AI”</em> lub wybierz jeden z 6 układów studyjnych. Możesz chwycić myszką logo lub blok tekstu na podglądzie i przesunąć je w obrębie bezpiecznego marginesu 8 mm od linii cięcia.</li>'
		. '<li><strong>Przejdź do wyboru papieru i nakładu:</strong> kliknij <em>Wizytówki Standard</em> lub <em>Wizytówki Express 24h</em> — gotowe pliki wektorowe PDF w krzywych zostaną automatycznie załączone jako Plik nr 1 (oraz Plik nr 2 przy wizytówkach dwustronnych).</li>'
		. '</ol>'
		. '<h3>Najczęściej zadawane pytania (FAQ) – generator wizytówek online</h3>'
		. '<div class="iz-cg-faq-list">'
		. '<details class="iz-cg-faq-item" open><summary>W jakim formacie generowany jest plik produkcyjny do druku?</summary><p>System generuje osobne, czysto wektorowe pliki PDF (<code>projekt-przod.pdf</code> oraz <code>projekt-tyl.pdf</code> dla wizytówek dwustronnych) w formacie 96×56 mm ze spadami 3 mm, polem cięcia TrimBox 90×50 mm, bez kompresji JPEG i ze wszystkimi tekstami zamienionymi na krzywe wektorowe.</p></details>'
		. '<details class="iz-cg-faq-item"><summary>Czy po wygenerowaniu projektu mogę wybrać dowolny papier, laminat i nakład?</summary><p>Tak! Po zatwierdzeniu projektu przechodzisz bezpośrednio na kartę produktu Wizytówki Standard lub Wizytówki Express 24h, gdzie Twój projekt jest już podpięty, a Ty swobodnie wybierasz papier (np. kreda mat 350 g, kraft, perłowy), laminat (mat, błysk, Soft-Touch) oraz nakład. W razie pytań odwiedź <a href="' . esc_url( home_url( '/centrum-pomocy/' ) ) . '">Centrum pomocy</a> lub stronę <a href="' . esc_url( home_url( '/kontakt/' ) ) . '">Kontakt</a>.</p></details>'
		. '<details class="iz-cg-faq-item"><summary>Czy mogę wgrać własne logo z białym tłem (JPG) i przesunąć je na wizytówce?</summary><p>Tak. Kreator obsługuje pliki PNG, JPG oraz SVG, automatycznie usuwa białe tło z logo i pozwala przesuwać logo oraz blok tekstów myszką lub dotykiem w bezpiecznym polu druku (min. 8 mm od krawędzi cięcia).</p></details>'
		. '<details class="iz-cg-faq-item"><summary>Potrzebuję indywidualnego projektu od grafika — gdzie go zamówić?</summary><p>Oprócz generatora online realizujemy dedykowane projekty DTP — szczegóły znajdziesz w zakładce <a href="' . esc_url( home_url( '/projekty/' ) ) . '">Projekty graficzne</a>.</p></details>'
		. '</div>'
		. '</div>'
		. '</section>';

	$existing_page = get_page_by_path( $page_slug, OBJECT, 'page' );
	if ( $existing_page && ! is_wp_error( $existing_page ) ) {
		$page_id = (int) $existing_page->ID;
		wp_update_post(
			array(
				'ID'           => $page_id,
				'post_title'   => $page_title,
				'post_status'  => 'publish',
				'post_content' => $seo_content,
			)
		);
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
		update_post_meta( $page_id, 'rank_math_description', 'Generator wizytówek online iZebra.pl – stwórz studyjny projekt wizytówki 90×50 mm ze spadami 3 mm z pomocą AI i zamów wydruk Standard lub Express 24h.' );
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
	update_option( 'iz_card_generator_setup_v2', '1', false );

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
}, 25 );

/**
 * Kolejkowanie stylów i skryptów generatora na podstronie z kreatorem.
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
			'standardUrl' => get_permalink( IZ_CARD_PRODUCT_ID ) ? get_permalink( IZ_CARD_PRODUCT_ID ) : home_url( '/produkt/wizytowka/' ),
			'expressUrl'  => get_permalink( IZ_CARD_EXPRESS_PRODUCT_ID ) ? get_permalink( IZ_CARD_EXPRESS_PRODUCT_ID ) : home_url( '/produkt/wizytowki-expres/' ),
		)
	);
}

add_action( 'wp_enqueue_scripts', function() {
	if ( is_page( 'wygeneruj-projekt' ) ) {
		iz_card_enqueue_assets();
	}
}, 40 );

/**
 * Limit bezpieczeństwa AI (max 5/dobę na sesję/IP).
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

function iz_card_get_session_token() {
	if ( ! empty( $_COOKIE['iz_cg_sid'] ) ) {
		$tok = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) wp_unslash( $_COOKIE['iz_cg_sid'] ) );
		if ( strlen( $tok ) >= 12 ) {
			return substr( $tok, 0, 48 );
		}
	}
	return '';
}

function iz_card_get_ai_remaining_quota() {
	$ip_key  = 'iz_cg_ai_ip_' . substr( hash( 'sha256', iz_card_get_client_ip() . '|' . wp_salt( 'auth' ) ), 0, 24 );
	$ip_used = (int) get_transient( $ip_key );

	$sid      = iz_card_get_session_token();
	$sid_used = 0;
	if ( $sid !== '' ) {
		$sid_key  = 'iz_cg_ai_sid_' . substr( hash( 'sha256', $sid . '|' . wp_salt( 'auth' ) ), 0, 24 );
		$sid_used = (int) get_transient( $sid_key );
	}

	return max( 0, IZ_CARD_AI_DAILY_LIMIT - max( $ip_used, $sid_used ) );
}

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
 * Shortcode [iz_card_generator] — interfejs kreatora z Drag & Drop i przekierowaniem na Wizytówki Standard / Express 24h.
 */
add_shortcode( 'iz_card_generator', function() {
	iz_card_enqueue_assets();
	$remaining = iz_card_get_ai_remaining_quota();

	ob_start();
	?>
	<div class="iz-cg-app" id="iz-cg-app" data-nosnippet>
		<div class="iz-cg-hero">
			<div class="iz-cg-hero__badge">Kreator AI + Wektorowy PDF w Krzywych</div>
			<h1 class="iz-cg-hero__title">Generator wizytówek online</h1>
			<p class="iz-cg-hero__subtitle">Wpisz dane firmowe, dobierz studyjny szablon lub styl AI, dopasuj położenie logo i tekstów myszką (bezpieczny margines 8 mm) i przejdź do wyboru papieru oraz nakładu.</p>
		</div>

		<div class="iz-cg-workspace">
			<!-- Lewa kolumna: formularz -->
			<div class="iz-cg-panel iz-cg-panel--form">
				<div class="iz-cg-section">
					<div class="iz-cg-section__head">
						<span class="iz-cg-step-num">1</span>
						<h2>Asystent AI – dobierz studyjny styl i paletę</h2>
					</div>
					<label class="iz-cg-label" for="iz-cg-ai-prompt">Opisz swoją branżę i styl (np. salon kosmetyczny, złoto i beż, styl minimalistyczny)</label>
					<textarea id="iz-cg-ai-prompt" class="iz-cg-textarea" rows="2" maxlength="320" placeholder="Opisz swoją branżę i styl (np. salon kosmetyczny, złoto i beż, styl minimalistyczny)"></textarea>
					<span class="iz-cg-hint">Bezpieczeństwo cięcia na gilotynie: bez ramek wokół 4 krawędzi — wyłącznie nowoczesne panele/paski przy jednej krawędzi (ze spadem 3 mm) oraz bezpieczny margines min. 8 mm od linii cięcia.</span>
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

			<!-- Prawa kolumna: interaktywny podgląd 72 DPI z Drag & Drop -->
			<div class="iz-cg-panel iz-cg-panel--preview">
				<div class="iz-cg-preview-header">
					<div>
						<h2>Podgląd wizytówki (90×50 mm + spady 3 mm)</h2>
						<p class="iz-cg-preview-meta">Chwyć myszką lub palcem <strong>logo</strong> albo <strong>blok tekstu</strong>, aby dopasować układ w bezpiecznym marginesie 8 mm.</p>
					</div>
					<button type="button" class="iz-cg-btn iz-cg-btn--reset" id="iz-cg-reset-pos" title="Przywróć domyślne położenie tekstów i logo">
						&#8634; Resetuj ułożenie
					</button>
				</div>

				<div class="iz-cg-protected-stage" id="iz-cg-protected-stage" oncontextmenu="return false;">
					<div class="iz-cg-stage-cards" id="iz-cg-stage-cards">
						<div class="iz-cg-card-wrap">
							<div class="iz-cg-card-label">
								<span>PRZÓD (AWERS) – PLIK NR 1</span>
								<span class="iz-cg-card-dim">96×56 mm brutto · cięcie 90×50 mm</span>
							</div>
							<div class="iz-cg-canvas-frame">
								<canvas id="iz-cg-canvas-front" width="272" height="159" aria-label="Podgląd przodu wizytówki"></canvas>
							</div>
						</div>

						<div class="iz-cg-card-wrap" id="iz-cg-back-wrap" hidden>
							<div class="iz-cg-card-label">
								<span>TYŁ (REWERS) – PLIK NR 2</span>
								<span class="iz-cg-card-dim">96×56 mm brutto · cięcie 90×50 mm</span>
							</div>
							<div class="iz-cg-canvas-frame">
								<canvas id="iz-cg-canvas-back" width="272" height="159" aria-label="Podgląd tyłu wizytówki"></canvas>
							</div>
						</div>
					</div>
				</div>

				<div class="iz-cg-legend">
					<span class="iz-cg-legend__item"><i class="iz-cg-legend__line iz-cg-legend__line--trim"></i> Linia cięcia (90×50 mm, spad 3 mm)</span>
					<span class="iz-cg-legend__item"><i class="iz-cg-legend__line iz-cg-legend__line--safe"></i> Margines bezpieczeństwa (min. 8 mm)</span>
				</div>

				<div class="iz-cg-order-box">
					<div class="iz-cg-order-specs">
						<span><strong>Plik do druku:</strong> Wektorowy PDF w krzywych (96×56 mm)</span>
						<span><strong>Załączanie:</strong> Automatyczne (Plik nr 1 / Plik nr 2)</span>
					</div>
					<div class="iz-cg-cta-stack">
						<button type="button" class="iz-cg-btn iz-cg-btn--order" id="iz-cg-go-standard" data-mode="standard">
							Wybierz papier i nakład: Wizytówki Standard &rarr;
						</button>
						<button type="button" class="iz-cg-btn iz-cg-btn--express" id="iz-cg-go-express" data-mode="express">
							Wybierz papier i nakład: Wizytówki Express 24h &rarr;
						</button>
					</div>
					<div class="iz-cg-order-status" id="iz-cg-order-status" aria-live="polite"></div>
				</div>
			</div>
		</div>
	</div>
	<?php
	return ob_get_clean();
} );

/**
 * Pomocnicze funkcje kolorów i czcionek.
 */
function iz_card_sanitize_hex( $color, $fallback = '#0F766E' ) {
	$color = trim( (string) $color );
	if ( preg_match( '/^#[0-9a-fA-F]{6}$/', $color ) ) {
		return strtoupper( $color );
	}
	return $fallback;
}

function iz_card_hex_to_rgb( $hex ) {
	$hex = ltrim( iz_card_sanitize_hex( $hex, '#14171F' ), '#' );
	return array(
		hexdec( substr( $hex, 0, 2 ) ),
		hexdec( substr( $hex, 2, 2 ) ),
		hexdec( substr( $hex, 4, 2 ) ),
	);
}

function iz_card_hex_luminance( $hex ) {
	list( $r, $g, $b ) = iz_card_hex_to_rgb( $hex );
	return ( 0.299 * $r ) + ( 0.587 * $g ) + ( 0.114 * $b );
}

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

	if ( ( $bold === '' || $reg === '' ) ) {
		$search_roots = array( '/usr/local/share/fonts', '/usr/share/fonts' );
		$want_bold    = $is_serif ? array( 'dejavuserif-bold.ttf', 'liberationserif-bold.ttf', 'dejavusans-bold.ttf' ) : array( 'dejavusans-bold.ttf', 'liberationsans-bold.ttf' );
		$want_reg     = $is_serif ? array( 'dejavuserif.ttf', 'liberationserif-regular.ttf', 'dejavusans.ttf' ) : array( 'dejavusans.ttf', 'liberationsans-regular.ttf' );
		foreach ( $search_roots as $root ) {
			if ( ! is_dir( $root ) || ! is_readable( $root ) ) {
				continue;
			}
			try {
				$it = new RecursiveIteratorIterator(
					new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
					RecursiveIteratorIterator::SELF_FIRST
				);
				foreach ( $it as $fi ) {
					if ( ! $fi->isFile() ) {
						continue;
					}
					$bn = strtolower( $fi->getFilename() );
					if ( $bold === '' && in_array( $bn, $want_bold, true ) && is_readable( $fi->getPathname() ) ) {
						$bold = $fi->getPathname();
					}
					if ( $reg === '' && in_array( $bn, $want_reg, true ) && is_readable( $fi->getPathname() ) ) {
						$reg = $fi->getPathname();
					}
					if ( $bold !== '' && $reg !== '' ) {
						break 2;
					}
				}
			} catch ( Exception $e ) {
				continue;
			}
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
 * Usuwanie białego tła z logo oraz rozjaśnianie ciemnego logo na ciemnych panelach.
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
				$r    = ( $rgba >> 16 ) & 0xFF;
				$g    = ( $rgba >> 8 ) & 0xFF;
				$b    = $rgba & 0xFF;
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
 * Studyjny silnik słów kluczowych (fallback 0 zł — szlachetne palety agencyjne i 6 układów).
 */
function iz_card_intelligent_fallback_proposals( $prompt ) {
	$p = mb_strtolower( trim( (string) $prompt ), 'UTF-8' );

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
 * AJAX: Generowanie 3 propozycji AI przez Gemini API (lub studyjny fallback).
 */
add_action( 'wp_ajax_iz_card_ai_propose', 'iz_card_ajax_ai_propose' );
add_action( 'wp_ajax_nopriv_iz_card_ai_propose', 'iz_card_ajax_ai_propose' );

function iz_card_ajax_ai_propose() {
	check_ajax_referer( 'iz_card_gen_nonce', 'nonce' );

	$remaining_before = iz_card_get_ai_remaining_quota();
	if ( $remaining_before <= 0 ) {
		wp_send_json_error(
			array(
				'message'   => 'Wykorzystano dzienny limit 5 generowań AI na sesję/IP. Nadal możesz ręcznie dostosować układ, kolory i przejść do zamówienia.',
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
		$sys_instruction = 'Jesteś senior art directorem studia brandingu i drukarni iZebra.pl (standard Behance / MOO). Na podstawie opisu branży i stylu klienta zaproponuj dokładnie 3 zróżnicowane, studyjne projekty wizytówki 90x50 mm / 85x55 mm (ze spadami 3 mm, bezpieczny margines tekstów min. 8 mm od linii cięcia). '
			. 'ZASADY ESTETYKI I DTP (flat 2D background design, top-down view, NO text, NO words, NO 3D mockup): '
			. '1. Używaj wyłącznie szlachetnych, stonowanych palet studyjnych o wysokim kontraście tekstu względem tła (np. kość słoniowa #FAF8F4, głęboki grafit #161A22, granat #112036, szampańskie złoto #B9975B, szałwia #3B6350, petrol #0F766E, terakota #A8573B) — unikaj jaskrawych, krzykliwych kolorów podstawowych RGB. '
			. '2. ZASADA CIĘCIA NA GILOTYNIE: projekt NIE MOŻE zawierać ramek obwodowych wokół 4 krawędzi — korzystaj wyłącznie z 6 dostępnych układów: '
			. 'studio-editorial (jasny minimalizm B2B), split-left (lewy panel 34% w kolorze akcentu + jasna prawa strona), dark-executive (głębokie ciemne matowe tło + cienki dolny pasek akcentu), soft-organic (pastelowe tło + organiczny łuk przy prawej krawędzi), bold-brand (górny blok marki w kolorze akcentu + jasny dół), tech-clean (czysty układ z lewym paskiem akcentu). '
			. '3. Dla układu dark-executive ustaw ciemne bgFront (#111622-#1F1C1A) i jasny textPrimary (#F6F7F9). Dla jasnych układów ustaw jasne bgFront (#FFFFFF-#FAF7F2) i ciemny textPrimary (#111827-#2A221D). '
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
 * Waliduje token projektu wizytówki i odczytuje jego metadane z chronionego katalogu.
 */
function iz_card_load_design_token_meta( $token ) {
	$token = trim( (string) $token );
	if ( ! preg_match( '/^IZ-\d{8}-[a-z0-9]{10,16}$/', $token ) ) {
		return null;
	}
	$base_dir = iz_card_get_protected_dir();
	if ( $base_dir === '' ) {
		return null;
	}
	$design_dir = trailingslashit( $base_dir ) . $token;
	$front_pdf  = $design_dir . '/projekt-przod.pdf';
	$meta_file  = $design_dir . '/meta.json';

	if ( ! file_exists( $front_pdf ) || ! is_readable( $front_pdf ) ) {
		return null;
	}

	$meta = array(
		'token'     => $token,
		'sides'     => 'single',
		'front_pdf' => $front_pdf,
		'back_pdf'  => '',
	);

	if ( file_exists( $meta_file ) && is_readable( $meta_file ) ) {
		$parsed = json_decode( (string) @file_get_contents( $meta_file ), true );
		if ( is_array( $parsed ) && ! empty( $parsed['sides'] ) && $parsed['sides'] === 'double' ) {
			$meta['sides'] = 'double';
		}
	}

	$back_pdf = $design_dir . '/projekt-tyl.pdf';
	if ( $meta['sides'] === 'double' && file_exists( $back_pdf ) && is_readable( $back_pdf ) ) {
		$meta['back_pdf'] = $back_pdf;
	}

	return $meta;
}

/**
 * Rozwiązuje URL docelowej karty produktu (Wizytówki Standard ID 70675 lub Wizytówki Express 24h ID 85992).
 */
function iz_card_get_target_product_url( $mode = 'standard' ) {
	if ( $mode === 'express' ) {
		$url = get_permalink( IZ_CARD_EXPRESS_PRODUCT_ID );
		if ( ! $url ) {
			$exp_post = get_page_by_path( 'wizytowki-expres', OBJECT, 'product' );
			if ( $exp_post && ! is_wp_error( $exp_post ) ) {
				$url = get_permalink( $exp_post->ID );
			}
		}
		return $url ? $url : home_url( '/produkt/wizytowki-expres/' );
	}
	$url = get_permalink( IZ_CARD_PRODUCT_ID );
	return $url ? $url : home_url( '/produkt/wizytowka/' );
}

/**
 * AJAX: Generuje czysto wektorowe pliki PDF w krzywych (projekt-przod.pdf oraz opcjonalnie projekt-tyl.pdf),
 * zapisuje token w sesji WooCommerce i przekierowuje klienta na kartę produktu Wizytówki Standard lub Express 24h.
 */
add_action( 'wp_ajax_iz_card_prepare_files', 'iz_card_ajax_prepare_files' );
add_action( 'wp_ajax_nopriv_iz_card_prepare_files', 'iz_card_ajax_prepare_files' );
add_action( 'wp_ajax_iz_card_order_attach', 'iz_card_ajax_prepare_files' );
add_action( 'wp_ajax_nopriv_iz_card_order_attach', 'iz_card_ajax_prepare_files' );

function iz_card_ajax_prepare_files() {
	check_ajax_referer( 'iz_card_gen_nonce', 'nonce' );

	$raw_payload = isset( $_POST['design'] ) ? (string) wp_unslash( $_POST['design'] ) : '';
	$decoded     = json_decode( $raw_payload, true );
	if ( ! is_array( $decoded ) ) {
		wp_send_json_error( array( 'message' => 'Nieprawidłowe dane projektu wizytówki.' ), 400 );
	}

	$target_mode   = ( isset( $_POST['target_mode'] ) && $_POST['target_mode'] === 'express' ) ? 'express' : 'standard';
	$allowed_fonts = array( 'sans-modern', 'serif-luxury', 'geometric-tech' );

	$clamp_off = function( $val ) {
		return max( -900.0, min( 900.0, (float) $val ) );
	};

	$data = array(
		'format'          => ( isset( $decoded['format'] ) && $decoded['format'] === '85x55' ) ? '85x55' : '90x50',
		'company'         => sanitize_text_field( mb_substr( (string) ( $decoded['company'] ?? '' ), 0, 60, 'UTF-8' ) ),
		'fullname'        => sanitize_text_field( mb_substr( (string) ( $decoded['fullname'] ?? '' ), 0, 60, 'UTF-8' ) ),
		'role'            => sanitize_text_field( mb_substr( (string) ( $decoded['role'] ?? '' ), 0, 60, 'UTF-8' ) ),
		'phone'           => sanitize_text_field( mb_substr( (string) ( $decoded['phone'] ?? '' ), 0, 32, 'UTF-8' ) ),
		'email'           => sanitize_email( mb_substr( (string) ( $decoded['email'] ?? '' ), 0, 70, 'UTF-8' ) ),
		'website'         => sanitize_text_field( mb_substr( (string) ( $decoded['website'] ?? '' ), 0, 70, 'UTF-8' ) ),
		'address'         => sanitize_text_field( mb_substr( (string) ( $decoded['address'] ?? '' ), 0, 90, 'UTF-8' ) ),
		'tagline'         => sanitize_text_field( mb_substr( (string) ( $decoded['tagline'] ?? '' ), 0, 48, 'UTF-8' ) ),
		'sides'           => ( isset( $decoded['sides'] ) && $decoded['sides'] === 'double' ) ? 'double' : 'single',
		'layout'          => iz_card_normalize_layout( $decoded['layout'] ?? 'studio-editorial' ),
		'fontPair'        => ( isset( $decoded['fontPair'] ) && in_array( $decoded['fontPair'], $allowed_fonts, true ) ) ? $decoded['fontPair'] : 'sans-modern',
		'bgFront'         => iz_card_sanitize_hex( $decoded['bgFront'] ?? '#FAF9F6', '#FAF9F6' ),
		'bgBack'          => iz_card_sanitize_hex( $decoded['bgBack'] ?? '#14171F', '#14171F' ),
		'accent'          => iz_card_sanitize_hex( $decoded['accent'] ?? '#0F766E', '#0F766E' ),
		'textPrimary'     => iz_card_sanitize_hex( $decoded['textPrimary'] ?? '#14171F', '#14171F' ),
		'textSecondary'   => iz_card_sanitize_hex( $decoded['textSecondary'] ?? '#5C6675', '#5C6675' ),
		'textBack'        => iz_card_sanitize_hex( $decoded['textBack'] ?? '#F8FAFC', '#F8FAFC' ),
		'showIcons'       => ! isset( $decoded['showIcons'] ) || ! empty( $decoded['showIcons'] ),
		'removeLogoBg'    => ! isset( $decoded['removeLogoBg'] ) || ! empty( $decoded['removeLogoBg'] ),
		'logoOffsetX'     => $clamp_off( $decoded['logoOffsetX'] ?? 0 ),
		'logoOffsetY'     => $clamp_off( $decoded['logoOffsetY'] ?? 0 ),
		'textOffsetX'     => $clamp_off( $decoded['textOffsetX'] ?? 0 ),
		'textOffsetY'     => $clamp_off( $decoded['textOffsetY'] ?? 0 ),
		'backLogoOffsetX' => $clamp_off( $decoded['backLogoOffsetX'] ?? 0 ),
		'backLogoOffsetY' => $clamp_off( $decoded['backLogoOffsetY'] ?? 0 ),
		'backTextOffsetX' => $clamp_off( $decoded['backTextOffsetX'] ?? 0 ),
		'backTextOffsetY' => $clamp_off( $decoded['backTextOffsetY'] ?? 0 ),
	);

	if ( $data['company'] === '' && $data['fullname'] === '' ) {
		wp_send_json_error( array( 'message' => 'Podaj przynajmniej nazwę firmy na wizytówce.' ), 400 );
	}

	$decode_gd = function( $raw_uri, $max_bytes = 3500000 ) {
		if ( ! is_string( $raw_uri ) || $raw_uri === '' ) {
			return null;
		}
		if ( preg_match( '/^data:image\/(?:png|jpeg);base64,([A-Za-z0-9+\/=]+)$/', $raw_uri, $m ) ) {
			$bin = base64_decode( $m[1], true );
			if ( is_string( $bin ) && strlen( $bin ) > 0 && strlen( $bin ) <= $max_bytes ) {
				$info = @getimagesizefromstring( $bin );
				if ( is_array( $info ) && in_array( $info[2], array( IMAGETYPE_PNG, IMAGETYPE_JPEG ), true ) ) {
					$gd = @imagecreatefromstring( $bin );
					if ( $gd ) {
						imagesavealpha( $gd, true );
						return $gd;
					}
				}
			}
		}
		return null;
	};

	// Bezstratne dekodowanie logo PNG (z zachowaniem przezroczystości) oraz opcjonalnego tła 2D
	$logo_gd = ! empty( $_POST['logo_png'] ) ? $decode_gd( (string) wp_unslash( $_POST['logo_png'] ), 3000000 ) : null;
	if ( $logo_gd && $data['removeLogoBg'] ) {
		$logo_gd = iz_card_strip_white_bg_gd( $logo_gd );
	}

	$bg_front_gd = ! empty( $_POST['bg_front_png'] )
		? $decode_gd( (string) wp_unslash( $_POST['bg_front_png'] ), 5000000 )
		: ( ! empty( $decoded['bgImageFront'] ) ? $decode_gd( (string) $decoded['bgImageFront'], 5000000 ) : null );
	$bg_back_gd  = ! empty( $_POST['bg_back_png'] )
		? $decode_gd( (string) wp_unslash( $_POST['bg_back_png'] ), 5000000 )
		: ( ! empty( $decoded['bgImageBack'] ) ? $decode_gd( (string) $decoded['bgImageBack'], 5000000 ) : null );

	// Generowanie produkcyjnych plików PDF w krzywych (projekt-przod.pdf oraz opcjonalnie projekt-tyl.pdf)
	$front_pdf_bin = IZ_Vector_Card_PDF_Builder::build_single_side_vector_pdf( $data, 'front', $logo_gd, $bg_front_gd );
	if ( $front_pdf_bin === '' ) {
		if ( $logo_gd ) {
			imagedestroy( $logo_gd );
		}
		if ( $bg_front_gd ) {
			imagedestroy( $bg_front_gd );
		}
		if ( $bg_back_gd ) {
			imagedestroy( $bg_back_gd );
		}
		wp_send_json_error( array( 'message' => 'Nie udało się wygenerować wektorowego pliku PDF przodu.' ), 500 );
	}

	$back_pdf_bin = '';
	if ( $data['sides'] === 'double' ) {
		$back_pdf_bin = IZ_Vector_Card_PDF_Builder::build_single_side_vector_pdf( $data, 'back', $logo_gd, $bg_back_gd );
		if ( $back_pdf_bin === '' ) {
			if ( $logo_gd ) {
				imagedestroy( $logo_gd );
			}
			if ( $bg_front_gd ) {
				imagedestroy( $bg_front_gd );
			}
			if ( $bg_back_gd ) {
				imagedestroy( $bg_back_gd );
			}
			wp_send_json_error( array( 'message' => 'Nie udało się wygenerować wektorowego pliku PDF tyłu.' ), 500 );
		}
	}

	if ( $logo_gd ) {
		imagedestroy( $logo_gd );
	}
	if ( $bg_front_gd ) {
		imagedestroy( $bg_front_gd );
	}
	if ( $bg_back_gd ) {
		imagedestroy( $bg_back_gd );
	}

	$protected_dir = iz_card_get_protected_dir();
	if ( $protected_dir === '' || ! is_writable( $protected_dir ) ) {
		wp_send_json_error( array( 'message' => 'Katalog na pliki produkcyjne nie jest zapisywalny.' ), 500 );
	}

	$token      = 'IZ-' . gmdate( 'Ymd' ) . '-' . strtolower( wp_generate_password( 12, false, false ) );
	$design_dir = trailingslashit( $protected_dir ) . $token;
	wp_mkdir_p( $design_dir );

	$front_path = $design_dir . '/projekt-przod.pdf';
	if ( false === @file_put_contents( $front_path, $front_pdf_bin, LOCK_EX ) ) {
		wp_send_json_error( array( 'message' => 'Błąd zapisu pliku projekt-przod.pdf.' ), 500 );
	}
	@chmod( $front_path, 0640 );

	if ( $data['sides'] === 'double' && $back_pdf_bin !== '' ) {
		$back_path = $design_dir . '/projekt-tyl.pdf';
		if ( false === @file_put_contents( $back_path, $back_pdf_bin, LOCK_EX ) ) {
			wp_send_json_error( array( 'message' => 'Błąd zapisu pliku projekt-tyl.pdf.' ), 500 );
		}
		@chmod( $back_path, 0640 );
	}

	$meta_payload = array(
		'token'      => $token,
		'format'     => $data['format'],
		'sides'      => $data['sides'],
		'layout'     => $data['layout'],
		'company'    => $data['company'],
		'created_at' => gmdate( 'c' ),
	);
	@file_put_contents( $design_dir . '/meta.json', wp_json_encode( $meta_payload, JSON_UNESCAPED_UNICODE ), LOCK_EX );

	// Zapisz token w sesji WooCommerce (jeśli dostępna)
	if ( function_exists( 'WC' ) ) {
		if ( is_null( WC()->session ) && method_exists( WC(), 'initialize_session' ) ) {
			WC()->initialize_session();
		}
		if ( WC()->session ) {
			if ( method_exists( WC()->session, 'has_session' ) && ! WC()->session->has_session() ) {
				WC()->session->set_customer_session_cookie( true );
			}
			WC()->session->set( 'iz_active_card_design', $token );
		}
	}

	$product_url  = iz_card_get_target_product_url( $target_mode );
	$redirect_url = add_query_arg( 'iz_design', rawurlencode( $token ), $product_url );

	wp_send_json_success(
		array(
			'token'        => $token,
			'sides'        => $data['sides'],
			'redirect_url' => $redirect_url,
		)
	);
}

/**
 * Sprawdza, czy bieżąca karta produktu to Wizytówki Standard (70675) lub Wizytówki Express 24h (85992).
 */
function iz_card_is_wizytowki_product( $product_id = 0 ) {
	$pid = (int) $product_id;
	if ( $pid <= 0 ) {
		$pid = (int) get_queried_object_id();
	}
	if ( in_array( $pid, array( IZ_CARD_PRODUCT_ID, IZ_CARD_EXPRESS_PRODUCT_ID ), true ) ) {
		return true;
	}
	$post = get_post( $pid );
	return ( $post && $post->post_type === 'product' && in_array( $post->post_name, array( 'wizytowka', 'wizytowki-expres' ), true ) );
}

/**
 * Pobiera aktywny projekt z parametru ?iz_design=... lub sesji WooCommerce na karcie produktu Wizytówki / Wizytówki Express.
 */
function iz_card_get_active_product_design() {
	if ( isset( $_GET['iz_detach_design'] ) ) {
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( 'iz_active_card_design', '' );
		}
		return null;
	}

	$token = '';
	if ( ! empty( $_GET['iz_design'] ) ) {
		$token = sanitize_text_field( wp_unslash( $_GET['iz_design'] ) );
	} elseif ( function_exists( 'WC' ) && WC()->session ) {
		$token = (string) WC()->session->get( 'iz_active_card_design', '' );
	}

	if ( $token === '' ) {
		return null;
	}

	$meta = iz_card_load_design_token_meta( $token );
	if ( ! $meta ) {
		return null;
	}

	if ( ! empty( $_GET['iz_design'] ) && function_exists( 'WC' ) && WC()->session ) {
		if ( method_exists( WC()->session, 'has_session' ) && ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		WC()->session->set( 'iz_active_card_design', $token );
	}

	return $meta;
}

/**
 * Wyłącza statyczny cache strony produktu podczas podpinania lub odłączania projektu z kreatora.
 */
add_action( 'template_redirect', function() {
	if ( ! empty( $_GET['iz_design'] ) || ! empty( $_GET['iz_detach_design'] ) ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
	}
}, 1 );

/**
 * Na karcie produktu Wizytówki / Wizytówki Express:
 * - wstrzykuje token projektu do formularza koszyka,
 * - wyświetla potwierdzenie podpięcia Pliku nr 1 (przód) oraz Pliku nr 2 (tył),
 * - automatycznie zaznacza wariant zadruku (Jednostronny 4+0 / Dwustronny 4+4).
 */
add_action( 'woocommerce_before_add_to_cart_button', function() {
	global $product;
	$pid = ( is_object( $product ) && method_exists( $product, 'get_id' ) ) ? (int) $product->get_id() : 0;
	if ( ! iz_card_is_wizytowki_product( $pid ) ) {
		return;
	}

	$meta = iz_card_get_active_product_design();
	if ( ! $meta ) {
		return;
	}

	$is_double  = ( $meta['sides'] === 'double' && $meta['back_pdf'] !== '' );
	$detach_url = add_query_arg( 'iz_detach_design', '1', remove_query_arg( 'iz_design' ) );
	?>
	<div class="iz-attached-design-box" id="iz-attached-design-box" style="margin:14px 0 16px;padding:14px 16px;border:1.5px solid #00a8b5;border-radius:10px;background:#f0fafb;color:#0f172a;font-size:13.5px;line-height:1.5;">
		<input type="hidden" name="iz_design_token" id="iz-design-token-input" value="<?php echo esc_attr( $meta['token'] ); ?>">
		<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
			<strong style="color:#007d88;">&#10003; Załączono wektorowy projekt PDF w krzywych z kreatora iZebra:</strong>
			<a href="<?php echo esc_url( $detach_url ); ?>" style="font-size:12px;color:#64748b;text-decoration:underline;">Odłącz i wgraj własne pliki</a>
		</div>
		<ul style="margin:8px 0 0;padding-left:18px;">
			<li><strong>Załączono projekt z kreatora iZebra: Plik nr 1 (przód)</strong> — <code>projekt-przod.pdf</code></li>
			<?php if ( $is_double ) : ?>
				<li><strong>Załączono projekt z kreatora iZebra: Plik nr 2 (tył)</strong> — <code>projekt-tyl.pdf</code></li>
			<?php endif; ?>
		</ul>
	</div>
	<script>
	(function() {
		var isDouble = <?php echo $is_double ? 'true' : 'false'; ?>;
		function attachBadgesAndSelectSides() {
			var f1 = document.querySelector('input[type="file"][name="tmcp_upload_1"]');
			if (f1 && !document.getElementById('iz-epo-badge-1')) {
				var b1 = document.createElement('div');
				b1.id = 'iz-epo-badge-1';
				b1.style.cssText = 'margin-top:6px;padding:7px 10px;border-radius:7px;background:#e6f7f9;border:1px solid #00a8b5;color:#006973;font-size:12.5px;font-weight:600;';
				b1.textContent = '✓ Załączono projekt z kreatora iZebra: Plik nr 1 (przód – projekt-przod.pdf)';
				var wrap1 = f1.closest('.tmcp-field-wrap-inner') || f1.parentElement;
				if (wrap1) wrap1.appendChild(b1);
				f1.addEventListener('change', function() {
					if (f1.files && f1.files.length > 0) {
						b1.textContent = 'Wybrano własny plik lokalny: ' + f1.files[0].name;
					}
				});
			}

			if (isDouble) {
				var f2 = document.querySelector('input[type="file"][name="tmcp_upload_2"]');
				if (f2 && !document.getElementById('iz-epo-badge-2')) {
					var b2 = document.createElement('div');
					b2.id = 'iz-epo-badge-2';
					b2.style.cssText = 'margin-top:6px;padding:7px 10px;border-radius:7px;background:#e6f7f9;border:1px solid #00a8b5;color:#006973;font-size:12.5px;font-weight:600;';
					b2.textContent = '✓ Załączono projekt z kreatora iZebra: Plik nr 2 (tył – projekt-tyl.pdf)';
					var wrap2 = f2.closest('.tmcp-field-wrap-inner') || f2.parentElement;
					if (wrap2) wrap2.appendChild(b2);
					f2.addEventListener('change', function() {
						if (f2.files && f2.files.length > 0) {
							b2.textContent = 'Wybrano własny plik lokalny: ' + f2.files[0].name;
						}
					});
				}
			}

			// Automatyczny wybór wariantu zadruku (Jednostronny 4+0 / Dwustronny 4+4)
			var sel = document.querySelector('select[name="attribute_zadruk"], select[name="attribute_pa_zadruk"]');
			if (sel) {
				var wanted = isDouble ? 'dwustron' : 'jednostron';
				for (var i = 0; i < sel.options.length; i++) {
					var optVal = (sel.options[i].value || '').toLowerCase();
					var optTxt = (sel.options[i].text || '').toLowerCase();
					if (optVal.indexOf(wanted) !== -1 || optTxt.indexOf(wanted) !== -1) {
						if (sel.value !== sel.options[i].value) {
							sel.value = sel.options[i].value;
							if (window.jQuery) {
								window.jQuery(sel).trigger('change');
							} else {
								sel.dispatchEvent(new Event('change', { bubbles: true }));
							}
						}
						break;
					}
				}
			}
		}

		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', attachBadgesAndSelectSides);
		} else {
			attachBadgesAndSelectSides();
		}
		window.setTimeout(attachBadgesAndSelectSides, 350);
	})();
	</script>
	<?php
}, 15 );

/**
 * Przed walidacją i dodaniem do koszyka: podaje ścieżki wygenerowanych plików PDF do pól TM EPO (tmcp_upload_1 i tmcp_upload_2),
 * o ile klient nie wgrał ręcznie własnego pliku zastępczego.
 */
add_filter( 'woocommerce_add_to_cart_validation', function( $passed, $product_id ) {
	if ( empty( $_POST['iz_design_token'] ) || ! iz_card_is_wizytowki_product( $product_id ) ) {
		return $passed;
	}

	$token = sanitize_text_field( wp_unslash( $_POST['iz_design_token'] ) );
	$meta  = iz_card_load_design_token_meta( $token );
	if ( ! $meta ) {
		return $passed;
	}

	$has_manual_1 = ( ! empty( $_FILES['tmcp_upload_1'] ) && ! empty( $_FILES['tmcp_upload_1']['name'] ) );
	if ( ! $has_manual_1 && ! empty( $meta['front_pdf'] ) ) {
		$_POST['tmcp_upload_1']    = $meta['front_pdf'];
		$_REQUEST['tmcp_upload_1'] = $meta['front_pdf'];
	}

	$has_manual_2 = ( ! empty( $_FILES['tmcp_upload_2'] ) && ! empty( $_FILES['tmcp_upload_2']['name'] ) );
	if ( ! $has_manual_2 && $meta['sides'] === 'double' && ! empty( $meta['back_pdf'] ) ) {
		$_POST['tmcp_upload_2']    = $meta['back_pdf'];
		$_REQUEST['tmcp_upload_2'] = $meta['back_pdf'];
	}

	return $passed;
}, 0, 2 );

/**
 * Zamienia lokalną ścieżkę chronionego pliku z kreatora w danych koszyka TM EPO na czytelny opis dla klienta
 * oraz bezpieczny URL pobierania dla administratora w zamówieniu WooCommerce.
 */
function iz_card_transform_epo_upload_item( $epo_item ) {
	if ( ! is_array( $epo_item ) || empty( $epo_item['value'] ) || ! is_string( $epo_item['value'] ) ) {
		return $epo_item;
	}
	$norm_val = str_replace( '\\', '/', $epo_item['value'] );
	if ( preg_match( '#/izebra-generated-designs/(IZ-\d{8}-[a-z0-9]{10,16})/(projekt-(?:przod|tyl)\.pdf)$#', $norm_val, $m ) ) {
		$token = $m[1];
		$fname = $m[2];
		$side  = ( $fname === 'projekt-tyl.pdf' ) ? 'back' : 'front';
		$label = ( $side === 'back' )
			? 'Załączono projekt z kreatora iZebra: Plik nr 2 (tył – projekt-tyl.pdf)'
			: 'Załączono projekt z kreatora iZebra: Plik nr 1 (przód – projekt-przod.pdf)';

		$admin_dl = add_query_arg(
			array(
				'action' => 'iz_download_card_design',
				'token'  => $token,
				'side'   => $side,
				'fn'     => '/' . $fname,
			),
			admin_url( 'admin-post.php' )
		);

		$epo_item['display'] = $label;
		$epo_item['value']   = $admin_dl;
	}
	return $epo_item;
}

add_filter( 'wc_epo_add_cart_item_data_single', 'iz_card_transform_epo_upload_item', 25 );
add_filter( 'wc_epo_add_cart_item_data_cart_fees_single', 'iz_card_transform_epo_upload_item', 25 );

/**
 * Zapisuje token projektu w pozycji koszyka (oraz jako zabezpieczenie fallbackowe, gdyby formularz TM EPO był wyłączony)
 * i czyści aktywny token z sesji po dodaniu do koszyka.
 */
add_filter( 'woocommerce_add_cart_item_data', function( $cart_item_data, $product_id ) {
	if ( empty( $_POST['iz_design_token'] ) || ! iz_card_is_wizytowki_product( $product_id ) ) {
		return $cart_item_data;
	}
	$token = sanitize_text_field( wp_unslash( $_POST['iz_design_token'] ) );
	$meta  = iz_card_load_design_token_meta( $token );
	if ( ! $meta ) {
		return $cart_item_data;
	}

	$cart_item_data['iz_card_design_token'] = $token;
	$cart_item_data['iz_card_design_sides'] = $meta['sides'];

	if ( function_exists( 'WC' ) && WC()->session ) {
		WC()->session->set( 'iz_active_card_design', '' );
	}

	return $cart_item_data;
}, 99, 2 );

/**
 * Czytelna prezentacja załączonych plików z kreatora w koszyku i podsumowaniu zamówienia dla klienta
 * (ukrywa surowy link admin-post.php po stronie klienta, oraz stanowi fallback gdy pola TM EPO są ukryte).
 */
add_filter( 'woocommerce_get_item_data', function( $item_data, $cart_item ) {
	if ( empty( $cart_item['iz_card_design_token'] ) ) {
		return $item_data;
	}
	$replaced_epo = false;
	if ( is_array( $item_data ) ) {
		foreach ( $item_data as $idx => $entry ) {
			$raw_val = isset( $entry['value'] ) ? (string) $entry['value'] : '';
			$tm_val  = isset( $entry['tm_value'] ) ? (string) $entry['tm_value'] : '';
			$check   = $raw_val . ' ' . $tm_val;
			if ( strpos( $check, 'iz_download_card_design' ) !== false ) {
				$is_back  = ( strpos( $check, 'projekt-tyl.pdf' ) !== false || strpos( $check, 'side=back' ) !== false );
				$clean_lb = $is_back
					? 'Załączono projekt z kreatora iZebra: Plik nr 2 (tył – projekt-tyl.pdf)'
					: 'Załączono projekt z kreatora iZebra: Plik nr 1 (przód – projekt-przod.pdf)';
				$item_data[ $idx ]['value'] = $clean_lb;
				if ( isset( $item_data[ $idx ]['tm_value'] ) ) {
					$item_data[ $idx ]['tm_value'] = $clean_lb;
				}
				if ( isset( $item_data[ $idx ]['tc_simple_value'] ) ) {
					$item_data[ $idx ]['tc_simple_value'] = $clean_lb;
				}
				$replaced_epo = true;
			}
		}
	}

	$has_epo_file = $replaced_epo;
	if ( ! $has_epo_file && ! empty( $cart_item['tmcartepo'] ) && is_array( $cart_item['tmcartepo'] ) ) {
		foreach ( $cart_item['tmcartepo'] as $epo ) {
			if ( ! empty( $epo['value'] ) && strpos( (string) $epo['value'], 'iz_download_card_design' ) !== false ) {
				$has_epo_file = true;
				break;
			}
		}
	}
	if ( ! $has_epo_file ) {
		$item_data[] = array(
			'key'   => 'Plik nr 1',
			'value' => 'Załączono projekt z kreatora iZebra: Plik nr 1 (przód – projekt-przod.pdf)',
		);
		if ( ! empty( $cart_item['iz_card_design_sides'] ) && $cart_item['iz_card_design_sides'] === 'double' ) {
			$item_data[] = array(
				'key'   => 'Plik nr 2',
				'value' => 'Załączono projekt z kreatora iZebra: Plik nr 2 (tył – projekt-tyl.pdf)',
			);
		}
	}
	return $item_data;
}, 60, 2 );

/**
 * Przeniesienie metadanych projektu do pozycji zamówienia WooCommerce (z pełną kompatybilnością z TM EPO).
 */
add_action( 'woocommerce_checkout_create_order_line_item', function( $item, $cart_item_key, $values ) {
	if ( empty( $values['iz_card_design_token'] ) ) {
		return;
	}
	$token = sanitize_text_field( (string) $values['iz_card_design_token'] );
	$sides = ! empty( $values['iz_card_design_sides'] ) ? sanitize_text_field( (string) $values['iz_card_design_sides'] ) : 'single';

	$item->add_meta_data( '_iz_card_design_token', $token, true );
	$item->add_meta_data( '_iz_card_design_sides', $sides, true );

	$has_epo_file = false;
	if ( ! empty( $values['tmcartepo'] ) && is_array( $values['tmcartepo'] ) ) {
		foreach ( $values['tmcartepo'] as $epo ) {
			if ( ! empty( $epo['value'] ) && strpos( (string) $epo['value'], 'iz_download_card_design' ) !== false ) {
				$has_epo_file = true;
				break;
			}
		}
	}

	if ( ! $has_epo_file ) {
		$dl_front = add_query_arg(
			array(
				'action' => 'iz_download_card_design',
				'token'  => $token,
				'side'   => 'front',
				'fn'     => '/projekt-przod.pdf',
			),
			admin_url( 'admin-post.php' )
		);
		$item->add_meta_data( 'Plik nr 1', $dl_front, true );

		if ( $sides === 'double' ) {
			$dl_back = add_query_arg(
				array(
					'action' => 'iz_download_card_design',
					'token'  => $token,
					'side'   => 'back',
					'fn'     => '/projekt-tyl.pdf',
				),
				admin_url( 'admin-post.php' )
			);
			$item->add_meta_data( 'Plik nr 2', $dl_back, true );
		}
	}
}, 30, 3 );

/**
 * Śledzenie kontekstu wysyłki maila do administratora vs klienta.
 */
add_action( 'woocommerce_email_before_order_table', function( $order, $sent_to_admin ) {
	$GLOBALS['iz_card_email_to_admin'] = ! empty( $sent_to_admin );
}, 1, 2 );

add_action( 'woocommerce_email_after_order_table', function() {
	unset( $GLOBALS['iz_card_email_to_admin'] );
}, 999 );

/**
 * W widoku klienta (podziękowanie za zamówienie / Moje konto / mail klienta) zamienia link admin-post
 * na czysty tekst potwierdzenia; w WP Admin i mailu administratora pozostawia klikalny link do PDF.
 */
add_filter( 'woocommerce_order_item_get_formatted_meta_data', function( $formatted_meta ) {
	if ( empty( $formatted_meta ) || ! is_array( $formatted_meta ) ) {
		return $formatted_meta;
	}
	$is_admin_context = ( ! empty( $GLOBALS['iz_card_email_to_admin'] ) )
		|| ( is_admin() && ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) );

	if ( $is_admin_context ) {
		return $formatted_meta;
	}

	foreach ( $formatted_meta as $meta_id => $meta ) {
		$disp = isset( $meta->display_value ) ? (string) $meta->display_value : '';
		if ( strpos( $disp, 'iz_download_card_design' ) !== false ) {
			$is_back             = ( strpos( $disp, 'projekt-tyl.pdf' ) !== false || strpos( $disp, 'side=back' ) !== false );
			$meta->display_value = $is_back
				? '<p>Załączono projekt z kreatora iZebra: Plik nr 2 (tył – projekt-tyl.pdf)</p>'
				: '<p>Załączono projekt z kreatora iZebra: Plik nr 1 (przód – projekt-przod.pdf)</p>';
		}
	}

	return $formatted_meta;
}, 30 );

/**
 * Dodatkowy wygodny boks pobierania Pliku nr 1 i Pliku nr 2 w panelu zamówienia WooCommerce dla administratora.
 */
add_action( 'woocommerce_after_order_itemmeta', function( $item_id, $item ) {
	if ( ! is_admin() || ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) ) {
		return;
	}
	if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
		return;
	}

	// Obsługa nowych zamówień (_iz_card_design_token) oraz starszych (_iz_card_design_file)
	$token = (string) $item->get_meta( '_iz_card_design_token', true );
	if ( $token !== '' ) {
		$meta = iz_card_load_design_token_meta( $token );
		if ( ! $meta ) {
			return;
		}
		$dl_1 = add_query_arg(
			array(
				'action' => 'iz_download_card_design',
				'token'  => $token,
				'side'   => 'front',
				'fn'     => '/projekt-przod.pdf',
			),
			admin_url( 'admin-post.php' )
		);
		echo '<div class="iz-admin-card-download" style="margin-top:8px;padding:8px 10px;background:#f0fafb;border:1px solid #00a8b5;border-radius:6px;">';
		echo '<strong>Wektorowy projekt PDF w krzywych z kreatora iZebra</strong> (' . esc_html( $token ) . ')<br>';
		echo '<a href="' . esc_url( $dl_1 ) . '" class="button button-small button-primary" style="margin-top:6px;margin-right:6px;">Pobierz Plik nr 1 (projekt-przod.pdf)</a>';
		if ( $meta['sides'] === 'double' && ! empty( $meta['back_pdf'] ) ) {
			$dl_2 = add_query_arg(
				array(
					'action' => 'iz_download_card_design',
					'token'  => $token,
					'side'   => 'back',
					'fn'     => '/projekt-tyl.pdf',
				),
				admin_url( 'admin-post.php' )
			);
			echo '<a href="' . esc_url( $dl_2 ) . '" class="button button-small button-primary" style="margin-top:6px;">Pobierz Plik nr 2 (projekt-tyl.pdf)</a>';
		}
		echo '</div>';
		return;
	}

	$legacy_file = (string) $item->get_meta( '_iz_card_design_file', true );
	$legacy_id   = (string) $item->get_meta( '_iz_card_design_id', true );
	if ( $legacy_file !== '' ) {
		$download_url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'iz_download_card_design',
					'file'   => rawurlencode( wp_basename( $legacy_file ) ),
				),
				admin_url( 'admin-post.php' )
			),
			'iz_download_card_' . wp_basename( $legacy_file )
		);
		echo '<div class="iz-admin-card-download" style="margin-top:8px;padding:8px 10px;background:#f0fafb;border:1px solid #00a8b5;border-radius:6px;">';
		echo '<strong>Projekt z kreatora iZebra</strong> (' . esc_html( $legacy_id ) . ')<br>';
		echo '<a href="' . esc_url( $download_url ) . '" class="button button-small button-primary" style="margin-top:6px;">Pobierz PDF</a>';
		echo '</div>';
	}
}, 20, 2 );

/**
 * Chroniony endpoint pobierania pliku produkcyjnego PDF w krzywych — wyłącznie dla zalogowanego administratora.
 */
add_action( 'admin_post_iz_download_card_design', function() {
	if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Brak uprawnień do pobrania pliku produkcyjnego.', 'Brak dostępu', array( 'response' => 403 ) );
	}

	// Nowy format token + side (front / back)
	if ( ! empty( $_GET['token'] ) ) {
		$token = sanitize_text_field( wp_unslash( $_GET['token'] ) );
		$side  = ( isset( $_GET['side'] ) && $_GET['side'] === 'back' ) ? 'back' : 'front';
		$meta  = iz_card_load_design_token_meta( $token );
		if ( ! $meta ) {
			wp_die( 'Projekt nie istnieje na serwerze.', 'Nie znaleziono', array( 'response' => 404 ) );
		}
		$filepath = ( $side === 'back' ) ? $meta['back_pdf'] : $meta['front_pdf'];
		$out_name = ( $side === 'back' ) ? ( 'projekt-tyl-' . $token . '.pdf' ) : ( 'projekt-przod-' . $token . '.pdf' );
		if ( $filepath === '' || ! file_exists( $filepath ) || ! is_readable( $filepath ) ) {
			wp_die( 'Plik produkcyjny nie istnieje na serwerze.', 'Nie znaleziono', array( 'response' => 404 ) );
		}

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . $out_name . '"' );
		header( 'Content-Length: ' . (string) filesize( $filepath ) );
		readfile( $filepath );
		exit;
	}

	// Kompatybilność wsteczna dla wcześniejszych plików jednoczęściowych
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
