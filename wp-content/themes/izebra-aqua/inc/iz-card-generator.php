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

// Jednorazowe wyzerowanie starych transientów limitu AI w bazie danych
add_action( 'init', function() {
	if ( get_option( 'iz_card_ai_quota_reset_v2', '' ) === '1' ) {
		return;
	}
	global $wpdb;
	if ( isset( $wpdb ) && is_object( $wpdb ) ) {
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%iz_cg_ai_%' OR option_name LIKE '%iz_ai_limit_%'" );
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}
	}
	update_option( 'iz_card_ai_quota_reset_v2', '1', false );
}, 30 );

/**
 * Automatyczne utworzenie/aktualizacja podstrony /wygeneruj-projekt/ (v2: bez wzmianek o znaku wodnym),
 * metadanych Rank Math (80+ pkt) oraz pozycji "Wygeneruj projekt" w menu głównym izebra.pl.
 */
add_action( 'init', function() {
	if ( get_option( 'iz_card_generator_setup_v3', '' ) === '1' ) {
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
		. '<p>Nasz <strong>generator wizytówek online</strong> pozwala w kilka minut przygotować nowoczesny projekt wizytówki firmowej 90×50 mm lub 85×55 mm i płynnie przejść do wyboru papieru, uszlachetnienia oraz nakładu (Standard lub Express 24h) w drukarni iZebra.pl. Nie potrzebujesz programów DTP — wpisz dane, dopasuj ułożenie myszką i zatwierdź projekt.</p>'
		. '<div class="iz-cg-seo-grid">'
		. '<div class="iz-cg-seo-card">'
		. '<h3>1. 40 gotowych szablonów + pełny edytor wektorowy</h3>'
		. '<p>Wybierz jeden z 40 gotowych dwustronnych szablonów z filtrami branżowymi i dowolnie przesuwaj oraz skaluj każdą linijkę tekstu, kod QR oraz własne logo (PNG, JPG, SVG z usuwaniem białego i czarnego tła). Możesz także wgrać własne tło i ustawić indywidualne kolory oraz ikony.</p>'
		. '</div>'
		. '<div class="iz-cg-seo-card">'
		. '<h3>2. Wektorowy plik produkcyjny PDF w krzywych (Prepress)</h3>'
		. '<p>Po zatwierdzeniu projektu serwer generuje prawdziwy wektorowy plik PDF (format brutto ze spadami 3 mm, TrimBox, MediaBox, znaczniki cięcia 0,25 pt 100% K), ze wszystkimi tekstami, ikonami i kodem QR zamienionymi na krzywe wektorowe.</p>'
		. '</div>'
		. '<div class="iz-cg-seo-card">'
		. '<h3>3. Pełny wybór papieru i nakładu — Standard lub Express 24h</h3>'
		. '<p>Wygenerowane pliki (Plik nr 1 – przód oraz Plik nr 2 – tył) automatycznie podpinają się na karcie produktu <a href="' . esc_url( home_url( '/produkt/wizytowka/' ) ) . '">Wizytówki Standard</a> lub <a href="' . esc_url( home_url( '/produkt/wizytowki-expres/' ) ) . '">Wizytówki Express 24h</a>, gdzie wybierzesz papier, laminat i nakład.</p>'
		. '</div>'
		. '</div>'
		. '<h2>Jak działa generator wizytówek online w iZebra.pl?</h2>'
		. '<ol class="iz-cg-seo-steps">'
		. '<li><strong>Uzupełnij dane, logo i kod QR:</strong> wpisz nazwę firmy, opcjonalnie imię i nazwisko, stanowisko oraz dane kontaktowe. Wgraj własne logo, oczyść jego tło i dodaj wektorowy kod QR na przód lub tył wizytówki.</li>'
		. '<li><strong>Dopasuj układ na podglądzie:</strong> wybierz jeden z 30 układów typograficznych i chwyć myszką dowolną linijkę tekstu, logo lub kod QR, aby ustawić je według własnych potrzeb.</li>'
		. '<li><strong>Przejdź do wyboru papieru i nakładu:</strong> kliknij <em>Wizytówki Standard</em> lub <em>Wizytówki Express 24h</em> — gotowe pliki wektorowe PDF w krzywych zostaną automatycznie załączone jako Plik nr 1 (oraz Plik nr 2 przy wizytówkach dwustronnych).</li>'
		. '</ol>'
		. '<h3>Najczęściej zadawane pytania (FAQ) – generator wizytówek online</h3>'
		. '<div class="iz-cg-faq-list">'
		. '<details class="iz-cg-faq-item" open><summary>W jakim formacie generowany jest plik produkcyjny do druku?</summary><p>System generuje osobne, czysto wektorowe pliki PDF (<code>projekt-przod.pdf</code> oraz <code>projekt-tyl.pdf</code> dla wizytówek dwustronnych) ze spadami 3 mm, polem cięcia TrimBox, znacznikami cięcia i wszystkimi tekstami oraz kodami QR zamienionymi na krzywe wektorowe.</p></details>'
		. '<details class="iz-cg-faq-item"><summary>Czy po wygenerowaniu projektu mogę wybrać dowolny papier, laminat i nakład?</summary><p>Tak! Po zatwierdzeniu projektu przechodzisz bezpośrednio na kartę produktu Wizytówki Standard lub Wizytówki Express 24h, gdzie Twój projekt jest już podpięty, a Ty swobodnie wybierasz papier (np. kreda mat 350 g, kraft, perłowy), laminat (mat, błysk, Soft-Touch) oraz nakład. W razie pytań odwiedź <a href="' . esc_url( home_url( '/centrum-pomocy/' ) ) . '">Centrum pomocy</a> lub stronę <a href="' . esc_url( home_url( '/kontakt/' ) ) . '">Kontakt</a>.</p></details>'
		. '<details class="iz-cg-faq-item"><summary>Czy mogę wgrać własne logo z tłem (PNG/JPG/SVG) i przesunąć je na wizytówce?</summary><p>Tak. Kreator obsługuje pliki PNG, JPG oraz SVG, pozwala jednym kliknięciem usunąć białe lub czarne tło z logo oraz swobodnie przesuwać i proporcjonalnie skalować logo na przodzie i tyle wizytówki.</p></details>'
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
	update_option( 'iz_card_generator_setup_v3', '1', false );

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

// Usuń ewentualne zdublowane bloki FAQ / topic-cluster wstrzyknięte do treści strony /wygeneruj-projekt/
add_filter( 'the_content', function( $content ) {
	if ( is_page( 'wygeneruj-projekt' ) && is_string( $content ) ) {
		$content = preg_replace( '#<section[^>]*class="[^"]*iz-seo-faq-block[^"]*"[^>]*>.*?</section>#is', '', $content );
		$content = preg_replace( '#<div[^>]*class="[^"]*iz-topic-cluster-box[^"]*"[^>]*>.*?</div>#is', '', $content );
	}
	return $content;
}, 99 );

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

	$css_file     = $dir . '/assets/css/iz-card-generator.css';
	$presets_file = $dir . '/assets/js/iz-card-presets.js';
	$js_file      = $dir . '/assets/js/iz-card-generator.js';

	wp_enqueue_style(
		'iz-card-google-fonts',
		'https://fonts.googleapis.com/css2?family=Inter:wght@400;700&family=Lato:wght@400;700&family=Montserrat:wght@400;700&family=Open+Sans:wght@400;700&family=Playfair+Display:wght@400;700&family=Roboto:wght@400;700&display=swap',
		array(),
		null
	);

	wp_enqueue_style(
		'iz-card-generator-css',
		$uri . '/assets/css/iz-card-generator.css',
		array( 'iz-card-google-fonts' ),
		file_exists( $css_file ) ? (string) filemtime( $css_file ) : IZ_CHILD_VERSION
	);

	wp_enqueue_script(
		'iz-konva-js',
		'https://unpkg.com/konva@9.3.15/konva.min.js',
		array(),
		'9.3.15',
		true
	);

	wp_enqueue_script(
		'iz-qrcode-js',
		'https://unpkg.com/qrcode-generator@1.4.4/qrcode.js',
		array(),
		'1.4.4',
		true
	);

	wp_enqueue_script(
		'iz-card-presets-js',
		$uri . '/assets/js/iz-card-presets.js',
		array(),
		file_exists( $presets_file ) ? (string) filemtime( $presets_file ) : IZ_CHILD_VERSION,
		true
	);

	wp_enqueue_script(
		'iz-card-generator-js',
		$uri . '/assets/js/iz-card-generator.js',
		array( 'iz-konva-js', 'iz-qrcode-js', 'iz-card-presets-js' ),
		file_exists( $js_file ) ? (string) filemtime( $js_file ) : IZ_CHILD_VERSION,
		true
	);

	$bg_dir = $dir . '/assets/images/card-bgs';
	$bg_ver = 0;
	if ( is_dir( $bg_dir ) ) {
		foreach ( (array) glob( $bg_dir . '/bg-*.jpg' ) as $bg_file ) {
			$mt = (int) @filemtime( $bg_file );
			if ( $mt > $bg_ver ) {
				$bg_ver = $mt;
			}
		}
	}

	wp_localize_script(
		'iz-card-generator-js',
		'IZ_CARD_GEN',
		array(
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( 'iz_card_gen_nonce' ),
			'bgBaseUrl'   => $uri . '/assets/images/card-bgs/',
			'bgVer'       => $bg_ver > 0 ? (string) $bg_ver : IZ_CHILD_VERSION,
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
	if ( function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) ) {
		return 999;
	}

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
	if ( function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) ) {
		return 999;
	}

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
 * Shortcode [iz_card_generator] — nowoczesny edytor Konva.js z 30 układami typograficznymi,
 * niezależnymi linijkami tekstu, ikonami SVG, generatorem tła AI 2D oraz eksportem Prepress PDF.
 */
add_shortcode( 'iz_card_generator', function() {
	iz_card_enqueue_assets();

	ob_start();
	?>
	<div class="iz-cg-app iz-cg-wrap" id="iz-cg-app" data-nosnippet>
		<div class="iz-cg-hero">
			<div class="iz-cg-hero__badge">112 Szablonów Dwustronnych + Wektorowy PDF w Krzywych CMYK</div>
			<h1 class="iz-cg-hero__title">Generator wizytówek online</h1>
			<p class="iz-cg-hero__subtitle">Wybierz jeden z 112 gotowych szablonów wizytówek z nowoczesnymi tłami graficznymi, wpisz swoje dane, wgraj logo i kod QR — a system automatycznie dopilnuje marginesów i wygeneruje plik produkcyjny ze spadami 3 mm.</p>
		</div>

		<div class="iz-cg-workspace iz-cg-layout">
			<!-- Lewa kolumna (55%): Formularz 3 kroków + galeria szablonów -->
			<div class="iz-cg-panel iz-cg-panel--form iz-cg-form-col">

				<!-- Krok 1: Format, wariant zadruku i galeria szablonów -->
				<div class="iz-cg-section">
					<div class="iz-cg-section__head">
						<span class="iz-cg-step-num">1</span>
						<h2>Format, zadruk i galeria 112 szablonów</h2>
					</div>
					<div class="iz-cg-grid-2">
						<div class="iz-cg-field">
							<span class="iz-cg-label">Format netto (TrimBox)</span>
							<div class="iz-cg-sides-toggle" role="radiogroup" aria-label="Format wizytówki">
								<label class="iz-cg-radio-pill is-active">
									<input type="radio" name="iz_cg_format" value="90x50" checked>
									<span>90 × 50 mm</span>
								</label>
								<label class="iz-cg-radio-pill">
									<input type="radio" name="iz_cg_format" value="85x55">
									<span>85 × 55 mm</span>
								</label>
							</div>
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
					<div class="iz-cg-field" style="margin-top:12px;">
						<span class="iz-cg-label">Wybierz szablon wizytówki (112 układów — dane zostaną zachowane)</span>
						<div class="iz-cg-tpl-filterbar" id="iz-cg-tpl-filters">
							<label class="iz-cg-tpl-filter-field" for="iz-cg-cat-select">
								<span>Kategoria:</span>
								<select id="iz-cg-cat-select" class="iz-cg-select iz-cg-select--filter" aria-label="Filtr kategorii szablonów"></select>
							</label>
							<label class="iz-cg-tpl-filter-field" for="iz-cg-style-select">
								<span>Styl:</span>
								<select id="iz-cg-style-select" class="iz-cg-select iz-cg-select--filter" aria-label="Filtr stylu szablonów">
									<option value="all">Wszystkie</option>
									<option value="light">Jasne</option>
									<option value="dark">Ciemne</option>
									<option value="photo">Z tłem</option>
								</select>
							</label>
						</div>
						<div class="iz-cg-templates-grid" id="iz-cg-templates-grid" role="listbox" aria-label="Galeria szablonów wizytówek"></div>
					</div>
				</div>

				<!-- Krok 2: Treść na wizytówce -->
				<div class="iz-cg-section">
					<div class="iz-cg-section__head">
						<span class="iz-cg-step-num">2</span>
						<h2>Treść na wizytówce</h2>
					</div>
					<div class="iz-cg-data-actions">
						<button type="button" class="iz-cg-btn iz-cg-btn--ghost" id="iz-cg-clear-fields">Wyczyść dane przykładowe</button>
						<button type="button" class="iz-cg-btn iz-cg-btn--ghost" id="iz-cg-restore-fields">Przywróć przykładowe</button>
						<button type="button" class="iz-cg-btn iz-cg-btn--ghost iz-cg-btn--icons-toggle" id="iz-cg-toggle-all-icons" title="Pokaż lub ukryj ikony przy wszystkich polach kontaktowych naraz">Ukryj wszystkie ikony</button>
					</div>

					<div class="iz-cg-grid-2">
						<div class="iz-cg-field">
							<label class="iz-cg-label" for="iz-cg-company">Nazwa firmy (Enter = nowa linia)</label>
							<textarea id="iz-cg-company" class="iz-cg-textarea iz-cg-textarea--auto" data-field="company" rows="1" maxlength="100" placeholder="np. Studio Urody Lumina">Studio Urody Lumina</textarea>
						</div>
						<div class="iz-cg-field">
							<label class="iz-cg-label" for="iz-cg-fullname">Imię i nazwisko</label>
							<input type="text" id="iz-cg-fullname" class="iz-cg-input" data-field="fullname" maxlength="64" value="Anna Kowalska" placeholder="np. Anna Kowalska">
						</div>
					</div>

					<div class="iz-cg-grid-2">
						<div class="iz-cg-field">
							<label class="iz-cg-label" for="iz-cg-role">Stanowisko / specjalizacja</label>
							<input type="text" id="iz-cg-role" class="iz-cg-input" data-field="role" maxlength="64" value="Kosmetolog &amp; Właścicielka" placeholder="np. Dyrektor Handlowy">
						</div>
						<div class="iz-cg-field">
							<label class="iz-cg-label" for="iz-cg-phone">Telefon</label>
							<input type="text" id="iz-cg-phone" class="iz-cg-input" data-field="phone" maxlength="40" value="+48 504 444 498" placeholder="+48 500 000 000">
						</div>
					</div>

					<div class="iz-cg-grid-2">
						<div class="iz-cg-field">
							<label class="iz-cg-label" for="iz-cg-email">Adres e-mail</label>
							<input type="email" id="iz-cg-email" class="iz-cg-input" data-field="email" maxlength="70" value="kontakt@twoja-firma.pl" placeholder="biuro@twojafirma.pl">
						</div>
						<div class="iz-cg-field">
							<label class="iz-cg-label" for="iz-cg-website">Strona WWW</label>
							<input type="text" id="iz-cg-website" class="iz-cg-input" data-field="website" maxlength="70" value="www.twoja-firma.pl" placeholder="www.twojafirma.pl">
						</div>
					</div>

					<div class="iz-cg-grid-2">
						<div class="iz-cg-field">
							<label class="iz-cg-label" for="iz-cg-address">Adres / miasto (Enter = nowa linia)</label>
							<textarea id="iz-cg-address" class="iz-cg-textarea iz-cg-textarea--auto" data-field="address" rows="1" maxlength="140" placeholder="ul. Przykładowa 10&#10;00-001 Warszawa">ul. Mokotowska 42, 00-543 Warszawa</textarea>
						</div>
						<div class="iz-cg-field">
							<label class="iz-cg-label" for="iz-cg-extra">Dodatkowa linia (Enter = nowa linia)</label>
							<textarea id="iz-cg-extra" class="iz-cg-textarea iz-cg-textarea--auto" data-field="extra" rows="1" maxlength="120" placeholder="np. NIP: 525-000-00-00"></textarea>
						</div>
					</div>

					<!-- Pola dla Tyłu (Rewers) widoczne w wariancie Dwustronne (4+4) -->
					<div class="iz-cg-back-fields" id="iz-cg-back-fields" hidden>
						<div class="iz-cg-field">
							<label class="iz-cg-label" for="iz-cg-back-mode">Układ drugiej strony (Tył / Rewers)</label>
							<select id="iz-cg-back-mode" class="iz-cg-select">
								<option value="center-brand">Logo i/lub kod QR wycentrowane na środku</option>
								<option value="offer">Hasło reklamowe + lista usług / oferta</option>
							</select>
						</div>
						<div id="iz-cg-back-offer-fields" hidden>
							<div class="iz-cg-field" style="margin-top:8px;">
								<label class="iz-cg-label" for="iz-cg-back-headline">Nagłówek na tyle</label>
								<input type="text" id="iz-cg-back-headline" class="iz-cg-input" maxlength="64" value="Nasza oferta" placeholder="np. Zakres usług / Godziny otwarcia">
							</div>
							<div class="iz-cg-field" style="margin-top:8px;">
								<label class="iz-cg-label" for="iz-cg-back-offer">Tekst / lista usług na tyle (maks. 5 wierszy)</label>
								<textarea id="iz-cg-back-offer" class="iz-cg-textarea" rows="3" maxlength="280" placeholder="• Zabiegi pielęgnacyjne&#10;• Stylizacja brwi i rzęs&#10;• Konsultacje indywidualne">• Zabiegi pielęgnacyjne twarzy
• Stylizacja brwi i rzęs
• Konsultacje kosmetologiczne</textarea>
							</div>
						</div>
					</div>
				</div>

				<!-- Krok 3: Logo i Kod QR (rozwijane warunkowo) -->
				<div class="iz-cg-section">
					<div class="iz-cg-section__head">
						<span class="iz-cg-step-num">3</span>
						<h2>Logo i Kod QR</h2>
					</div>

					<div class="iz-cg-field iz-cg-logo-box">
						<label class="iz-cg-label" for="iz-cg-logo">Własne logo (PNG / JPG / SVG, opcjonalne)</label>
						<div class="iz-cg-upload-row">
							<input type="file" id="iz-cg-logo" class="iz-cg-file-input" accept=".png,.jpg,.jpeg,.webp,.svg,image/png,image/jpeg,image/webp,image/svg+xml">
							<button type="button" class="iz-cg-btn iz-cg-btn--ghost" id="iz-cg-logo-clear" hidden>Usuń logo</button>
						</div>

						<div class="iz-cg-logo-bg-tools" id="iz-cg-logo-bg-tools" hidden>
							<div class="iz-cg-logo-bg-btns">
								<button type="button" class="iz-cg-btn iz-cg-btn--ghost iz-cg-logo-bg-btn" id="iz-cg-logo-rm-white" data-bg-mode="white">Usuń białe tło</button>
								<button type="button" class="iz-cg-btn iz-cg-btn--ghost iz-cg-logo-bg-btn" id="iz-cg-logo-rm-black" data-bg-mode="black">Usuń czarne tło</button>
								<button type="button" class="iz-cg-btn iz-cg-btn--ghost iz-cg-logo-bg-btn is-active" id="iz-cg-logo-restore" data-bg-mode="none">Oryginał</button>
							</div>
							<label class="iz-cg-tol-row">
								<span>Czułość wycinania tła: <strong id="iz-cg-logo-tol-val">38</strong></span>
								<input type="range" id="iz-cg-logo-tol" min="10" max="120" value="38">
							</label>
						</div>
						<span class="iz-cg-hint" id="iz-cg-logo-hint">Maks. 6 MB. Logo dopasuje się proporcjonalnie, a teksty automatycznie zawiną się z zachowaniem 4 mm odstępu.</span>
						<div class="iz-cg-logo-dpi-warn" id="iz-cg-logo-dpi-warn" hidden role="status"></div>
						<div class="iz-cg-logo-back-wrap" id="iz-cg-logo-back-wrap" hidden>
							<span class="iz-cg-label">Logo na drugiej stronie (Rewers)</span>
							<div class="iz-cg-logo-back-modes">
								<label><input type="radio" name="iz_cg_logo_back_mode" value="same" checked> Pokaż to samo logo na tyle</label>
								<label><input type="radio" name="iz_cg_logo_back_mode" value="none"> Tylko na przodzie</label>
								<label><input type="radio" name="iz_cg_logo_back_mode" value="custom"> Wgraj inne logo na tył</label>
							</div>
							<div class="iz-cg-upload-row" id="iz-cg-logo-back-upload-row" hidden>
								<input type="file" id="iz-cg-logo-back" class="iz-cg-file-input" accept=".png,.jpg,.jpeg,.svg,image/png,image/jpeg,image/svg+xml">
								<button type="button" class="iz-cg-btn iz-cg-btn--ghost" id="iz-cg-logo-back-clear" hidden>Usuń logo tyłu</button>
							</div>
						</div>
					</div>

					<div class="iz-cg-field iz-cg-qr-box">
						<label class="iz-cg-qr-toggle-row">
							<input type="checkbox" id="iz-cg-qr-enable">
							<span>Dodaj kod QR na wizytówce (wektorowy CMYK w PDF)</span>
						</label>
						<div id="iz-cg-qr-fields" hidden>
							<div class="iz-cg-field" style="margin-top:8px;">
								<label class="iz-cg-label" for="iz-cg-qr-text">Co ma się znaleźć w kodzie QR?</label>
								<input type="text" id="iz-cg-qr-text" class="iz-cg-input" maxlength="240" placeholder="np. https://twojastrona.pl, tel:+48500000000 lub tekst vCard">
							</div>
							<div class="iz-cg-grid-2" style="margin-top:8px;">
								<div class="iz-cg-field">
									<label class="iz-cg-label" for="iz-cg-qr-placement">Umiejscowienie kodu QR</label>
									<select id="iz-cg-qr-placement" class="iz-cg-select">
										<option value="front">Tylko Przód</option>
										<option value="back">Tylko Tył (Rewers)</option>
										<option value="both">Obie strony</option>
									</select>
								</div>
								<div class="iz-cg-field">
									<label class="iz-cg-label" for="iz-cg-qr-color-mode">Kolor modułów QR</label>
									<select id="iz-cg-qr-color-mode" class="iz-cg-select">
										<option value="auto">Czarny na białym tle (zalecane)</option>
										<option value="black">Czarny (100% K na białym)</option>
										<option value="white">Biały (bez tła na ciemnym)</option>
									</select>
								</div>
							</div>
							<label class="iz-cg-tol-row" style="margin-top:8px;">
								<span>Rozmiar kodu QR: <strong id="iz-cg-qr-size-val">16</strong> mm</span>
								<input type="range" id="iz-cg-qr-size" min="12" max="35" step="0.5" value="16">
							</label>
						</div>
					</div>
				</div>

					<div class="iz-cg-bg-extra-row" style="margin-top:12px;">
						<label class="iz-cg-btn iz-cg-btn--upload" for="iz-cg-bg-upload">
							<span>&#128247; Wgraj własne tło / zdjęcie</span>
							<input type="file" id="iz-cg-bg-upload" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" hidden>
						</label>
						<label class="iz-cg-color-inline">
							<span>Kolor tła aktywnej strony:</span>
							<input type="color" id="iz-cg-bg-color" value="#FFFFFF">
						</label>
						<div class="iz-cg-color-inline" id="iz-cg-accent-color-wrap" hidden>
							<label for="iz-cg-accent-color">Kolor paska / akcentu:</label>
							<input type="color" id="iz-cg-accent-color" value="#00A8B5">
							<span class="iz-cg-color-dots iz-cg-color-dots--accent" id="iz-cg-accent-dots">
								<button type="button" class="iz-cg-color-dot" data-accent="#000000" title="Czerń drukarska 100% K" style="background:#000000"></button>
								<button type="button" class="iz-cg-color-dot" data-accent="#0F172A" title="Grafit CMYK" style="background:#0F172A"></button>
								<button type="button" class="iz-cg-color-dot" data-accent="#0F3460" title="Granat CMYK" style="background:#0F3460"></button>
								<button type="button" class="iz-cg-color-dot" data-accent="#B89347" title="Złoto CMYK" style="background:#B89347"></button>
							</span>
						</div>
					</div>
					<div class="iz-cg-bg-tools" id="iz-cg-bg-tools" hidden>
						<button type="button" class="iz-cg-btn iz-cg-btn--ghost" id="iz-cg-bg-fit">Dopasuj do całego spadu</button>
						<button type="button" class="iz-cg-btn iz-cg-btn--ghost" id="iz-cg-bg-center">Wycentruj</button>
						<button type="button" class="iz-cg-btn iz-cg-btn--ghost" id="iz-cg-bg-flip" title="Odbij tło lustrzanie w poziomie (lewa ↔ prawa)" aria-pressed="false">&#8644; Odbij lustrzanie</button>
						<button type="button" class="iz-cg-btn iz-cg-btn--danger-soft" id="iz-cg-bg-clear">Usuń tło graficzne</button>
					</div>
			</div>

			<!-- Prawa kolumna (45%, sticky): Podgląd Konva.js Retina + Korekta + Zamówienie -->
			<div class="iz-cg-panel iz-cg-panel--preview iz-cg-preview-col">
				<div class="iz-cg-mobile-sticky-head">
					<div class="iz-cg-preview-topbar">
						<div class="iz-cg-side-tabs" role="tablist" aria-label="Strona wizytówki">
							<button type="button" class="iz-cg-side-tab is-active" data-side="front">Przód (Awers)</button>
							<button type="button" class="iz-cg-side-tab" data-side="back" id="iz-cg-tab-back" hidden>Tył (Rewers)</button>
						</div>
						<div class="iz-cg-view-controls">
							<div class="iz-cg-zoom-group" role="group" aria-label="Powiększenie podglądu">
								<button type="button" class="iz-cg-zoom-btn is-active" data-zoom="1">100%</button>
								<button type="button" class="iz-cg-zoom-btn" data-zoom="1.5">150%</button>
								<button type="button" class="iz-cg-zoom-btn" data-zoom="2">200%</button>
							</div>
							<button type="button" class="iz-cg-btn iz-cg-btn--undo" id="iz-cg-undo-btn" title="Cofnij ostatnią zmianę (Ctrl+Z)" disabled>&#8630; Cofnij</button>
							<button type="button" class="iz-cg-btn iz-cg-btn--reset" id="iz-cg-reset-pos">&#8634; Resetuj układ</button>
						</div>
					</div>

					<div class="iz-cg-stage-scroll" id="iz-cg-stage-scroll" oncontextmenu="return false;">
						<div class="iz-cg-konva-mount" id="iz-cg-konva-mount"></div>
					</div>
				</div>

				<div class="iz-cg-mode-bar">
					<div class="iz-cg-mode-toggle iz-cg-mode-toggle--with-center" role="group" aria-label="Tryb podglądu i wyrównanie">
						<button type="button" class="iz-cg-mode-btn" data-mode="work">Tryb roboczy (spady 3 mm)</button>
						<button type="button" class="iz-cg-mode-btn is-active" data-mode="trimmed">Podgląd po przycięciu</button>
						<button type="button" class="iz-cg-edit-mode-btn iz-cg-edit-mode-btn--center" id="iz-cg-center-h-btn" title="Wyśrodkuj zaznaczony tekst, logo lub kod QR w poziomie" disabled>&#8596; Wyśrodkuj</button>
					</div>
				</div>

				<div class="iz-cg-legend" id="iz-cg-legend" hidden>
					<span class="iz-cg-legend__item"><i class="iz-cg-legend__line iz-cg-legend__line--bleed"></i> Spad 3 mm (<span id="iz-cg-dim-bleed">96×56 mm</span>)</span>
					<span class="iz-cg-legend__item"><i class="iz-cg-legend__line iz-cg-legend__line--trim"></i> Linie cięcia (<span id="iz-cg-dim-trim">90×50 mm</span>)</span>
				</div>

				<!-- Zwijany pasek ręcznej korekty zaznaczonej linijki + przycisk Kadruj tło w jednej linii -->
				<div class="iz-cg-editor-row">
					<details class="iz-cg-line-editor-details" id="iz-cg-line-editor">
						<summary>
							<span>Korekta wybranej linijki</span>
							<span class="iz-cg-selected-badge" id="iz-cg-selected-label">Kliknij element na podglądzie</span>
						</summary>
						<div class="iz-cg-line-editor-body">
						<p class="iz-cg-hint" id="iz-cg-line-empty-hint">Kliknij dowolną linijkę tekstu na podglądzie, aby zmienić jej czcionkę, rozmiar (pt), kolor lub ikonę, albo dodaj nową linijkę.</p>
						<div class="iz-cg-line-actions-top" style="margin-bottom:8px;">
							<button type="button" class="iz-cg-btn iz-cg-btn--add-line" id="iz-cg-add-line">+ Dodaj nową linijkę tekstu</button>
						</div>
						<div id="iz-cg-line-controls" hidden>
							<div class="iz-cg-field" style="margin-bottom:8px;">
								<label class="iz-cg-label" for="iz-cg-el-text">Treść linijki (Enter = nowa linia)</label>
								<textarea id="iz-cg-el-text" class="iz-cg-textarea" rows="2" maxlength="240"></textarea>
							</div>
							<div class="iz-cg-grid-2">
								<div class="iz-cg-field">
									<label class="iz-cg-label" for="iz-cg-el-font">Krój pisma (PL)</label>
									<select id="iz-cg-el-font" class="iz-cg-select">
										<option value="Montserrat">Montserrat (bezszeryfowy)</option>
										<option value="Roboto">Roboto (bezszeryfowy)</option>
										<option value="Lato">Lato (bezszeryfowy)</option>
										<option value="Open Sans">Open Sans (bezszeryfowy)</option>
										<option value="Inter">Inter (bezszeryfowy)</option>
										<option value="Playfair Display">Playfair Display (szeryfowy)</option>
									</select>
								</div>
								<div class="iz-cg-field">
									<label class="iz-cg-label" for="iz-cg-el-size">Rozmiar (pt)</label>
									<input type="number" id="iz-cg-el-size" class="iz-cg-input" min="5" max="36" step="0.5" value="8.5">
								</div>
							</div>
							<div class="iz-cg-toolbar-row">
								<button type="button" class="iz-cg-tool-btn" id="iz-cg-el-bold" title="Pogrubienie"><strong>B</strong></button>
								<div class="iz-cg-align-group" role="group" aria-label="Wyrównanie tekstu">
									<button type="button" class="iz-cg-tool-btn" data-align="left" title="Do lewej">L</button>
									<button type="button" class="iz-cg-tool-btn" data-align="center" title="Wyśrodkuj">Ś</button>
									<button type="button" class="iz-cg-tool-btn" data-align="right" title="Do prawej">P</button>
								</div>
								<label class="iz-cg-color-chip" title="Kolor tekstu">
									<span>Kolor</span>
									<input type="color" id="iz-cg-el-color" value="#14171F">
								</label>
								<button type="button" class="iz-cg-btn iz-cg-btn--danger" id="iz-cg-el-delete">Usuń</button>
							</div>
							<div class="iz-cg-grid-2" style="margin-top:8px;">
								<div class="iz-cg-field">
									<label class="iz-cg-label" for="iz-cg-el-icon-type">Ikona SVG</label>
									<select id="iz-cg-el-icon-type" class="iz-cg-select">
										<option value="none">Brak ikony</option>
										<option value="phone">Telefon</option>
										<option value="email">E-mail</option>
										<option value="website">Globus</option>
										<option value="address">Pinezka</option>
										<option value="social">Social</option>
									</select>
								</div>
								<div class="iz-cg-field">
									<label class="iz-cg-label" for="iz-cg-el-icon-style">Styl ikony</label>
									<select id="iz-cg-el-icon-style" class="iz-cg-select">
										<option value="none">Brak</option>
										<option value="line">Liniowa</option>
										<option value="filled">W kółku</option>
									</select>
								</div>
							</div>
						</div>
						</div>
					</details>
					<button type="button" class="iz-cg-edit-mode-btn iz-cg-bg-crop-btn" id="iz-cg-bg-crop-toggle" data-edit-mode="bg" aria-pressed="false">&#128444; Kadruj tło</button>
				</div>

				<div class="iz-cg-order-box">
					<div class="iz-cg-order-specs">
						<span><strong>Plik do druku:</strong> Wektorowy PDF w krzywych (MediaBox + BleedBox + TrimBox + znaczniki cięcia)</span>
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

function iz_card_find_fonts( $font_pair = 'Montserrat' ) {
	$child_fonts = get_stylesheet_directory() . '/assets/fonts';
	$theme_fonts = get_template_directory() . '/seo-cron/fonts';
	$key         = strtolower( trim( (string) $font_pair ) );
	$is_serif    = ( $key === 'serif-luxury' || strpos( $key, 'playfair' ) !== false );

	$local_map = array(
		'montserrat'       => array( 'Montserrat-Regular.ttf', 'Montserrat-Bold.ttf' ),
		'roboto'           => array( 'Roboto-Regular.ttf', 'Roboto-Bold.ttf' ),
		'lato'             => array( 'Lato-Regular.ttf', 'Lato-Bold.ttf' ),
		'open sans'        => array( 'OpenSans-Regular.ttf', 'OpenSans-Bold.ttf' ),
		'opensans'         => array( 'OpenSans-Regular.ttf', 'OpenSans-Bold.ttf' ),
		'inter'            => array( 'Inter-Regular.ttf', 'Inter-Bold.ttf' ),
		'playfair display' => array( 'PlayfairDisplay-Regular.ttf', 'PlayfairDisplay-Bold.ttf' ),
		'playfair'         => array( 'PlayfairDisplay-Regular.ttf', 'PlayfairDisplay-Bold.ttf' ),
		'serif-luxury'     => array( 'PlayfairDisplay-Regular.ttf', 'PlayfairDisplay-Bold.ttf' ),
		'sans-modern'      => array( 'Montserrat-Regular.ttf', 'Montserrat-Bold.ttf' ),
	);

	if ( isset( $local_map[ $key ] ) ) {
		$reg_local  = $child_fonts . '/' . $local_map[ $key ][0];
		$bold_local = $child_fonts . '/' . $local_map[ $key ][1];
		if ( file_exists( $reg_local ) && is_readable( $reg_local ) && file_exists( $bold_local ) && is_readable( $bold_local ) ) {
			return array(
				'regular' => $reg_local,
				'bold'    => $bold_local,
			);
		}
	}

	// Domyślny fallback na lokalny Montserrat (bezszeryfowy) przed DejaVu
	if ( ! $is_serif && file_exists( $child_fonts . '/Montserrat-Regular.ttf' ) && file_exists( $child_fonts . '/Montserrat-Bold.ttf' ) ) {
		return array(
			'regular' => $child_fonts . '/Montserrat-Regular.ttf',
			'bold'    => $child_fonts . '/Montserrat-Bold.ttf',
		);
	}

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
 * Proceduralny generator płaskiego tła 2D (bez tekstu) w PHP GD (fallback dla generatora tła AI).
 */
function iz_card_generate_procedural_bg_2d( $prompt, $format = '90x50' ) {
	if ( ! function_exists( 'imagecreatetruecolor' ) ) {
		return '';
	}
	$w = ( $format === '85x55' ) ? 1075 : 1134;
	$h = ( $format === '85x55' ) ? 720 : 661;
	$p = mb_strtolower( trim( (string) $prompt ), 'UTF-8' );

	$img = imagecreatetruecolor( $w, $h );
	if ( ! $img ) {
		return '';
	}
	imagealphablending( $img, true );

	$is_dark = (bool) preg_match( '/ciem|granat|czarn|grafit|antracyt|noc|navy|dark|obsidian|szmaragd/u', $p );
	$is_gold = (bool) preg_match( '/złot|zlot|gold|mosiądz|mosiadz|szampan/u', $p );
	$is_geo  = (bool) preg_match( '/geometr|linia|linie|siatk|tech|architekt|modern/u', $p );
	$is_warm = (bool) preg_match( '/beż|bez|bawełn|baweln|krem|papier|len|cotton|kraft|pastel|róż|rozow|beauty/u', $p );

	if ( $is_dark ) {
		$c1 = preg_match( '/granat|navy/u', $p ) ? array( 13, 25, 48 ) : ( preg_match( '/szmaragd|ziel/u', $p ) ? array( 17, 45, 36 ) : array( 18, 22, 32 ) );
		$c2 = array( min( 255, $c1[0] + 18 ), min( 255, $c1[1] + 22 ), min( 255, $c1[2] + 26 ) );
		$ac = $is_gold ? array( 198, 163, 100 ) : array( 0, 168, 181 );
		$txt_col = '#F8FAFC';
		$bg_hex  = sprintf( '#%02X%02X%02X', $c1[0], $c1[1], $c1[2] );
	} elseif ( $is_warm ) {
		$c1 = array( 250, 246, 239 );
		$c2 = array( 241, 234, 222 );
		$ac = $is_gold ? array( 186, 146, 86 ) : array( 172, 134, 114 );
		$txt_col = '#241E1A';
		$bg_hex  = '#FAF6EF';
	} else {
		$c1 = array( 249, 250, 252 );
		$c2 = array( 236, 243, 247 );
		$ac = $is_gold ? array( 185, 151, 91 ) : array( 15, 118, 110 );
		$txt_col = '#14171F';
		$bg_hex  = '#F9FAFC';
	}

	// Płynny gradient tła
	for ( $y = 0; $y < $h; $y++ ) {
		$t   = $y / max( 1, $h - 1 );
		$col = imagecolorallocate(
			$img,
			(int) round( $c1[0] + ( $c2[0] - $c1[0] ) * $t ),
			(int) round( $c1[1] + ( $c2[1] - $c1[1] ) * $t ),
			(int) round( $c1[2] + ( $c2[2] - $c1[2] ) * $t )
		);
		imageline( $img, 0, $y, $w, $y, $col );
	}

	// Subtelne ziarno papieru bawełnianego
	$grain_light = imagecolorallocatealpha( $img, 255, 255, 255, 118 );
	$grain_dark  = imagecolorallocatealpha( $img, 0, 0, 0, 121 );
	for ( $i = 0; $i < 4200; $i++ ) {
		$gx = wp_rand( 0, $w - 1 );
		$gy = wp_rand( 0, $h - 1 );
		imagesetpixel( $img, $gx, $gy, ( $i % 2 === 0 ) ? $grain_light : $grain_dark );
	}

	if ( $is_geo ) {
		$line_col = imagecolorallocatealpha( $img, $ac[0], $ac[1], $ac[2], 98 );
		imagesetthickness( $img, 2 );
		imageline( $img, (int) ( $w * 0.62 ), 0, $w, (int) ( $h * 0.55 ), $line_col );
		imageline( $img, (int) ( $w * 0.72 ), 0, $w, (int) ( $h * 0.38 ), $line_col );
		imageellipse( $img, (int) ( $w * 0.90 ), (int) ( $h * 0.85 ), 420, 420, $line_col );
		imagesetthickness( $img, 1 );
	} elseif ( $is_gold || preg_match( '/róg|rogu|akcent|plam|akwarel/u', $p ) ) {
		for ( $r = 380; $r > 40; $r -= 24 ) {
			$alpha = (int) min( 125, 102 + ( 380 - $r ) / 15 );
			$glow  = imagecolorallocatealpha( $img, $ac[0], $ac[1], $ac[2], $alpha );
			imagefilledellipse( $img, (int) ( $w * 0.92 ), (int) ( $h * 0.14 ), $r, $r, $glow );
		}
	} else {
		$soft = imagecolorallocatealpha( $img, $ac[0], $ac[1], $ac[2], 112 );
		imagefilledellipse( $img, (int) ( $w * 0.96 ), (int) ( $h * 0.88 ), 540, 540, $soft );
	}

	ob_start();
	imagepng( $img, null, 6 );
	$png_bin = ob_get_clean();
	imagedestroy( $img );

	if ( ! is_string( $png_bin ) || $png_bin === '' ) {
		return array();
	}

	return array(
		'bgDataUrl' => 'data:image/png;base64,' . base64_encode( $png_bin ),
		'bgColor'   => $bg_hex,
		'textColor' => $txt_col,
		'isDark'    => $is_dark,
	);
}

add_action( 'wp_ajax_iz_card_ai_generate_one', 'iz_card_ajax_ai_generate_3' );
add_action( 'wp_ajax_nopriv_iz_card_ai_generate_one', 'iz_card_ajax_ai_generate_3' );
add_action( 'wp_ajax_iz_card_ai_generate_3', 'iz_card_ajax_ai_generate_3' );
add_action( 'wp_ajax_nopriv_iz_card_ai_generate_3', 'iz_card_ajax_ai_generate_3' );

function iz_card_ajax_ai_generate_3() {
	check_ajax_referer( 'iz_card_gen_nonce', 'nonce' );

	$remaining_before = iz_card_get_ai_remaining_quota();
	$format           = ( isset( $_POST['format'] ) && $_POST['format'] === '85x55' ) ? '85x55' : '90x50';
	$description      = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '';
	$description      = mb_substr( trim( $description ), 0, 360, 'UTF-8' );
	$wants_center     = (bool) preg_match( '/środek|środku|wyśrodk|center/iu', $description );
	$wants_bg_tex     = (bool) preg_match( '/tekstur|grafik|tło|pastel|marmur|kwiat|akwarel|złot|papier|kraft|beton|geometrycz/iu', $description );

	// Lokalny fallback 1 spójnego projektu (0 zł kosztu API)
	$local_props_raw = iz_card_intelligent_fallback_proposals( $description !== '' ? $description : 'nowoczesny minimalizm biznesowy' );
	$build_local_one = function() use ( $local_props_raw, $description, $format, $wants_center, $wants_bg_tex ) {
		$src   = $local_props_raw[0];
		$bg_f  = iz_card_sanitize_hex( $src['bgFront'] ?? '#FFFFFF', '#FFFFFF' );
		$bg_b  = iz_card_sanitize_hex( $src['bgBack'] ?? '#14171F', '#14171F' );
		$acc   = iz_card_sanitize_hex( $src['accent'] ?? '#0F766E', '#0F766E' );
		$tp    = iz_card_sanitize_hex( $src['textPrimary'] ?? '#0F172A', '#0F172A' );
		$ts    = iz_card_sanitize_hex( $src['textSecondary'] ?? '#334155', '#334155' );
		$tb    = iz_card_sanitize_hex( $src['textBack'] ?? '#FFFFFF', '#FFFFFF' );
		$bg_2d = '';
		if ( $wants_bg_tex ) {
			$proc  = iz_card_generate_procedural_bg_2d( $description !== '' ? $description : ( $src['title'] ?? 'minimalizm' ), $format );
			$bg_2d = ! empty( $proc['bgDataUrl'] ) ? $proc['bgDataUrl'] : '';
		}
		return array(
			'name'            => (string) ( $src['title'] ?? 'Projekt AI' ),
			'layoutType'      => $wants_center ? 'center-modern' : 'left-classic',
			'logoPosition'    => $wants_center ? 'top-center' : 'top-right',
			'generateBgImage' => $wants_bg_tex,
			'front'           => array(
				'bgColorHex'       => $bg_f,
				'accentColorHex'   => $acc,
				'primaryTextHex'   => $tp,
				'secondaryTextHex' => $ts,
				'fontFamily'       => 'Montserrat',
				'accentBar'        => $wants_bg_tex ? 'none' : 'left-strip',
				'bgDataUrl'        => $bg_2d,
			),
			'back'            => array(
				'bgColorHex'       => $bg_b,
				'accentColorHex'   => $acc,
				'primaryTextHex'   => $tb,
				'secondaryTextHex' => '#E2E8F0',
				'centerLogoAndQr'  => true,
			),
			'bgImagePromptEn' => '',
		);
	};

	$api_key = iz_card_get_gemini_api_key();
	if ( $description === '' || $remaining_before <= 0 || $api_key === '' ) {
		$one = $build_local_one();
		wp_send_json_success(
			array(
				'source'    => 'local_fallback',
				'remaining' => $remaining_before,
				'design'    => $one,
				'proposals' => array( $one ),
			)
		);
	}

	// Wywołanie 1 (Tekstowe JSON): gemini-2.5-flash-lite z fallbackiem na gemini-2.5-flash — 1 konkretny projekt
	$sys_prompt = 'Jesteś dyrektorem kreatywnym DTP. Na podstawie opisu klienta zaprojektuj JEDEN spójny projekt wizytówki w formacie JSON {"design":{...}}. '
		. 'Obiekt design musi mieć pola: '
		. 'name (krótka nazwa stylu po polsku), '
		. 'layoutType ("left-classic" | "split-accent" | "center-modern"), '
		. 'logoPosition ("top-right" | "top-center"), '
		. 'generateBgImage (boolean: true tylko jeśli klient opisuje grafikę/teksturę/tło/pastel/marmur, false dla czystego minimalizmu), '
		. 'front: { bgColorHex, accentColorHex, primaryTextHex, secondaryTextHex, fontFamily ("Montserrat"|"Roboto"|"Lato"|"Inter"), accentBar ("none"|"left-strip"|"bottom-strip") }, '
		. 'back: { bgColorHex, accentColorHex, primaryTextHex, secondaryTextHex, centerLogoAndQr (boolean) }, '
		. 'bgImagePromptEn (krótki prompt po angielsku jeśli generateBgImage=true: "flat 2D top-down subtle background texture for business card, <styl>, NO text, NO letters, NO words, NO logos, NO 3D mockup"). '
		. 'Zadbaj o wysoki kontrast tekst-tło (ciemny tekst na jasnym tle, biały tekst wyłącznie na ciemnym tle).';

	$design = null;
	$source = 'local_fallback';
	foreach ( array( 'gemini-2.5-flash-lite', 'gemini-2.5-flash' ) as $txt_model ) {
		$url     = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $txt_model ) . ':generateContent';
		$payload = array(
			'contents'         => array(
				array(
					'role'  => 'user',
					'parts' => array(
						array( 'text' => $sys_prompt . "\n\nOpis klienta: " . $description . "\nFormat: " . $format ),
					),
				),
			),
			'generationConfig' => array(
				'responseMimeType' => 'application/json',
				'temperature'      => 0.65,
			),
		);
		$resp    = wp_remote_post(
			$url,
			array(
				'timeout' => 20,
				'headers' => array(
					'Content-Type'   => 'application/json; charset=utf-8',
					'X-goog-api-key' => $api_key,
				),
				'body'    => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			)
		);
		if ( is_wp_error( $resp ) || (int) wp_remote_retrieve_response_code( $resp ) < 200 || (int) wp_remote_retrieve_response_code( $resp ) >= 300 ) {
			continue;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		$raw  = $body['candidates'][0]['content']['parts'][0]['text'] ?? '';
		$json = json_decode( (string) $raw, true );
		if ( is_array( $json ) && ! empty( $json['design'] ) && is_array( $json['design'] ) ) {
			$design = $json['design'];
			$source = $txt_model;
			break;
		}
	}

	if ( ! is_array( $design ) ) {
		$design = $build_local_one();
	} else {
		$allowed_fonts   = array( 'Montserrat', 'Roboto', 'Lato', 'Inter' );
		$allowed_layouts = array( 'left-classic', 'split-accent', 'center-modern' );
		$allowed_bars    = array( 'none', 'left-strip', 'bottom-strip' );
		$f               = isset( $design['front'] ) && is_array( $design['front'] ) ? $design['front'] : array();
		$b               = isset( $design['back'] ) && is_array( $design['back'] ) ? $design['back'] : array();
		$design          = array(
			'name'            => sanitize_text_field( (string) ( $design['name'] ?? 'Projekt AI' ) ),
			'layoutType'      => in_array( (string) ( $design['layoutType'] ?? '' ), $allowed_layouts, true ) ? (string) $design['layoutType'] : 'left-classic',
			'logoPosition'    => ( isset( $design['logoPosition'] ) && $design['logoPosition'] === 'top-center' ) ? 'top-center' : 'top-right',
			'generateBgImage' => ! empty( $design['generateBgImage'] ) || $wants_bg_tex,
			'front'           => array(
				'bgColorHex'       => iz_card_sanitize_hex( $f['bgColorHex'] ?? '#FFFFFF', '#FFFFFF' ),
				'accentColorHex'   => iz_card_sanitize_hex( $f['accentColorHex'] ?? '#0F766E', '#0F766E' ),
				'primaryTextHex'   => iz_card_sanitize_hex( $f['primaryTextHex'] ?? '#0F172A', '#0F172A' ),
				'secondaryTextHex' => iz_card_sanitize_hex( $f['secondaryTextHex'] ?? '#334155', '#334155' ),
				'fontFamily'       => in_array( (string) ( $f['fontFamily'] ?? '' ), $allowed_fonts, true ) ? (string) $f['fontFamily'] : 'Montserrat',
				'accentBar'        => in_array( (string) ( $f['accentBar'] ?? '' ), $allowed_bars, true ) ? (string) $f['accentBar'] : 'none',
				'bgDataUrl'        => '',
			),
			'back'            => array(
				'bgColorHex'       => iz_card_sanitize_hex( $b['bgColorHex'] ?? '#14171F', '#14171F' ),
				'accentColorHex'   => iz_card_sanitize_hex( $b['accentColorHex'] ?? '#0F766E', '#0F766E' ),
				'primaryTextHex'   => iz_card_sanitize_hex( $b['primaryTextHex'] ?? '#FFFFFF', '#FFFFFF' ),
				'secondaryTextHex' => iz_card_sanitize_hex( $b['secondaryTextHex'] ?? '#E2E8F0', '#E2E8F0' ),
				'centerLogoAndQr'  => ! isset( $b['centerLogoAndQr'] ) || ! empty( $b['centerLogoAndQr'] ),
			),
			'bgImagePromptEn' => sanitize_text_field( (string) ( $design['bgImagePromptEn'] ?? '' ) ),
		);
	}

	// Wywołanie 2 (Opcjonalne 1 płaskie tło 2D jeśli klient opisał grafikę/teksturę)
	if ( ! empty( $design['generateBgImage'] ) ) {
		$img_prompt = ! empty( $design['bgImagePromptEn'] )
			? $design['bgImagePromptEn']
			: ( 'flat 2D top-down subtle background texture for business card, ' . $description . ', NO text, NO letters, NO words, NO logos, NO 3D mockup' );
		if ( stripos( $img_prompt, 'NO text' ) === false ) {
			$img_prompt .= ', flat 2D top-down subtle background texture for business card, NO text, NO letters, NO words, NO logos, NO 3D mockup';
		}

		$bg_2d       = '';
		$img_models  = class_exists( 'IZ_SEO_Gemini' ) && method_exists( 'IZ_SEO_Gemini', 'get_image_models' )
			? IZ_SEO_Gemini::get_image_models()
			: array( 'gemini-2.5-flash-image' );
		$img_payload = array(
			'contents'         => array(
				array(
					'role'  => 'user',
					'parts' => array( array( 'text' => $img_prompt ) ),
				),
			),
			'generationConfig' => array( 'responseModalities' => array( 'IMAGE' ) ),
		);
		foreach ( $img_models as $mdl ) {
			$resp = wp_remote_post(
				'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $mdl ) . ':generateContent',
				array(
					'timeout' => 25,
					'headers' => array(
						'Content-Type'   => 'application/json; charset=utf-8',
						'X-goog-api-key' => $api_key,
					),
					'body'    => wp_json_encode( $img_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				)
			);
			if ( is_wp_error( $resp ) || (int) wp_remote_retrieve_response_code( $resp ) < 200 || (int) wp_remote_retrieve_response_code( $resp ) >= 300 ) {
				continue;
			}
			$body  = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
			$parts = $body['candidates'][0]['content']['parts'] ?? array();
			foreach ( $parts as $part ) {
				if ( ! empty( $part['inlineData']['data'] ) ) {
					$mime  = ! empty( $part['inlineData']['mimeType'] ) ? sanitize_text_field( (string) $part['inlineData']['mimeType'] ) : 'image/png';
					$bg_2d = 'data:' . $mime . ';base64,' . $part['inlineData']['data'];
					break 2;
				}
			}
		}
		if ( $bg_2d === '' ) {
			$proc  = iz_card_generate_procedural_bg_2d( $description, $format );
			$bg_2d = ! empty( $proc['bgDataUrl'] ) ? $proc['bgDataUrl'] : '';
		}
		$design['front']['bgDataUrl'] = $bg_2d;
	}

	$remaining_after = iz_card_increment_ai_quota();
	wp_send_json_success(
		array(
			'source'    => $source,
			'remaining' => $remaining_after,
			'design'    => $design,
			'proposals' => array( $design ),
		)
	);
}

/**
 * AJAX: Rekonstrukcja przesłanego przez klienta projektu/wzoru (JPG/PNG/WebP/PDF) przez Gemini Vision
 * z OCR tekstów, doborem fontów/kolorów, pytaniami doprecyzowującymi oraz prepress min. 5 mm od cięcia.
 */
add_action( 'wp_ajax_iz_card_reconstruct_design', 'iz_card_ajax_reconstruct_design' );
add_action( 'wp_ajax_nopriv_iz_card_reconstruct_design', 'iz_card_ajax_reconstruct_design' );

function iz_card_ajax_reconstruct_design() {
	check_ajax_referer( 'iz_card_gen_nonce', 'nonce' );

	$remaining_before = iz_card_get_ai_remaining_quota();
	$format           = ( isset( $_POST['format'] ) && $_POST['format'] === '85x55' ) ? '85x55' : '90x50';
	$instructions     = isset( $_POST['instructions'] ) ? sanitize_textarea_field( wp_unslash( $_POST['instructions'] ) ) : '';
	$instructions     = mb_substr( trim( $instructions ), 0, 500, 'UTF-8' );
	$raw_file         = isset( $_POST['file_data'] ) ? (string) wp_unslash( $_POST['file_data'] ) : '';

	if ( ! preg_match( '/^data:(image\/(?:png|jpeg|webp)|application\/pdf);base64,([A-Za-z0-9+\/=\s]+)$/', $raw_file, $m ) ) {
		wp_send_json_error( array( 'message' => 'Wgraj plik JPG, PNG, WebP lub PDF do rekonstrukcji.' ), 400 );
	}
	$mime_type = $m[1];
	$b64_data  = preg_replace( '/\s+/', '', $m[2] );
	if ( strlen( $b64_data ) > 8500000 ) {
		wp_send_json_error( array( 'message' => 'Plik jest za duży do analizy (maks. 6 MB).' ), 400 );
	}

	$api_key = iz_card_get_gemini_api_key();
	if ( $remaining_before <= 0 || $api_key === '' ) {
		wp_send_json_success(
			array(
				'source'              => 'local_fallback',
				'remaining'           => $remaining_before,
				'fields'              => array(),
				'clarifyingQuestions' => array(
					'Nie udało się połączyć z analizą AI Vision lub wyczerpano dzienny limit — wpisz proszę lub zweryfikuj dane w Kroku 2 i kliknij „Wygeneruj projekt”.',
				),
				'design'              => array(
					'name'         => 'Rekonstrukcja Prepress',
					'layoutType'   => 'left-classic',
					'logoPosition' => 'top-right',
					'front'        => array(
						'bgColorHex'       => '#FFFFFF',
						'accentColorHex'   => '#0F766E',
						'primaryTextHex'   => '#0F172A',
						'secondaryTextHex' => '#334155',
						'fontFamily'       => 'Montserrat',
						'accentBar'        => 'left-strip',
						'bgDataUrl'        => '',
					),
					'back'         => array(
						'bgColorHex'       => '#14171F',
						'accentColorHex'   => '#0F766E',
						'primaryTextHex'   => '#FFFFFF',
						'secondaryTextHex' => '#E2E8F0',
						'centerLogoAndQr'  => true,
					),
				),
			)
		);
	}

	$sys_prompt = 'Jesteś ekspertem DTP Prepress i OCR. Przeanalizuj przesłany obraz/PDF wizytówki klienta. '
		. 'UWAGA: Obraz może zawierać DWIE strony wizytówki na jednym arkuszu (np. Rewers u góry i Awers na dole, lub obok siebie). '
		. 'Jeśli widzisz dwie strony (albo klient opisuje obie), ustaw isDoubleSided=true i rozdziel dane na przód (awers) i tył (rewers). '
		. 'Odtwórz projekt jako czysty układ wektorowy pod druk (format ' . $format . ' mm, bez ramek 4-stronnych, bezpieczny margines min. 6 mm). '
		. 'Zwróć wyłącznie JSON: {'
		. '"isDoubleSided": true|false, '
		. '"fields": {"company":"","fullname":"","role":"","phone":"","email":"","website":"","address":"","extra":"","topHeaderText":"","backHeadline":"","backText":""}, '
		. '"qr": {"detected": true|false, "content": "URL lub dane z QR albo adres WWW", "placement": "front"|"back"|"both"}, '
		. '"logoCropBox": {"xPct":0-100,"yPct":0-100,"wPct":0-100,"hPct":0-100,"bgToRemove":"dark"|"light"|"none"} | null, '
		. '"design": {"name":"krótka nazwa","layoutType":"left-classic"|"split-accent"|"center-modern","logoPosition":"top-right"|"top-center","hasDividerLine":true|false,"front":{"bgColorHex":"#...","accentColorHex":"#...","primaryTextHex":"#...","secondaryTextHex":"#...","fontFamily":"Montserrat"|"Roboto"|"Lato"|"Open Sans"|"Inter"|"Playfair Display","accentBar":"none"|"left-strip"|"bottom-strip"|"top-strip"},"back":{"bgColorHex":"#...","accentColorHex":"#...","primaryTextHex":"#...","secondaryTextHex":"#...","centerLogoAndQr":true}}, '
		. '"clarifyingQuestions": ["opcjonalnie 1-3 krótkie pytania po polsku TYLKO jeśli jakiś tekst jest nieczytelny lub niejasny; jeśli wszystko jest czytelne zwróć []"]'
		. '}. '
		. 'WAŻNE: logoCropBox podaj TYLKO dla samego znaku/logo (np. sygnet + nazwa na rewersie), NIGDY dla całej wizytówki! Jeśli na górze awersu jest kolorowy pasek z napisem (np. PRODUKCJA), użyj accentBar="top-strip" i wpisz napis w topHeaderText. '
		. 'Jeśli klient podał uwagi/poprawki poniżej, zastosuj je z najwyższym priorytetem.';

	$user_text = 'Odtwórz tę wizytówkę wektorowo pod druk.' . ( $instructions !== '' ? ( "\nUwagi klienta: " . $instructions ) : '' );
	$payload   = array(
		'contents'         => array(
			array(
				'role'  => 'user',
				'parts' => array(
					array( 'text' => $sys_prompt . "\n\n" . $user_text ),
					array(
						'inlineData' => array(
							'mimeType' => $mime_type,
							'data'     => $b64_data,
						),
					),
				),
			),
		),
		'generationConfig' => array(
			'responseMimeType' => 'application/json',
			'temperature'      => 0.2,
		),
	);

	$parsed     = null;
	$source     = 'local_fallback';
	$last_error = '';
	foreach ( array( 'gemini-2.5-flash', 'gemini-2.5-flash-lite' ) as $vision_model ) {
		$resp = wp_remote_post(
			'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $vision_model ) . ':generateContent',
			array(
				'timeout' => 30,
				'headers' => array(
					'Content-Type'   => 'application/json; charset=utf-8',
					'X-goog-api-key' => $api_key,
				),
				'body'    => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			)
		);
		if ( is_wp_error( $resp ) ) {
			$last_error = $resp->get_error_message();
			continue;
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		if ( $code < 200 || $code >= 300 ) {
			$last_error = 'HTTP ' . $code;
			continue;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		$raw  = (string) ( $body['candidates'][0]['content']['parts'][0]['text'] ?? '' );
		$raw  = preg_replace( '/^\s*```(?:json)?\s*|\s*```\s*$/i', '', trim( $raw ) );
		$json = json_decode( $raw, true );
		if ( is_array( $json ) && isset( $json[0] ) && is_array( $json[0] ) ) {
			$json = $json[0];
		}
		if ( is_array( $json ) && ( ! empty( $json['fields'] ) || ! empty( $json['design'] ) ) ) {
			$parsed = $json;
			$source = $vision_model;
			break;
		}
	}

	if ( ! is_array( $parsed ) ) {
		wp_send_json_success(
			array(
				'source'              => 'local_fallback',
				'debugError'          => $last_error,
				'remaining'           => $remaining_before,
				'isDoubleSided'       => false,
				'fields'              => array(),
				'qr'                  => array( 'detected' => false, 'content' => '', 'placement' => 'front' ),
				'logoCropBox'         => null,
				'clarifyingQuestions' => array(
					'Nie udało się automatycznie odczytać wszystkich napisów z przesłanego pliku — wpisz lub popraw dane w Kroku 2 oraz podaj preferowane kolory.',
				),
				'design'              => array(
					'name'           => 'Rekonstrukcja Prepress',
					'layoutType'     => 'left-classic',
					'logoPosition'   => 'top-right',
					'hasDividerLine' => false,
					'front'          => array(
						'bgColorHex'       => '#FFFFFF',
						'accentColorHex'   => '#0F766E',
						'primaryTextHex'   => '#0F172A',
						'secondaryTextHex' => '#334155',
						'fontFamily'       => 'Montserrat',
						'accentBar'        => 'left-strip',
						'bgDataUrl'        => '',
					),
					'back'           => array(
						'bgColorHex'       => '#14171F',
						'accentColorHex'   => '#0F766E',
						'primaryTextHex'   => '#FFFFFF',
						'secondaryTextHex' => '#E2E8F0',
						'centerLogoAndQr'  => true,
					),
				),
			)
		);
	}

	$raw_fields = isset( $parsed['fields'] ) && is_array( $parsed['fields'] ) ? $parsed['fields'] : array();
	$fields     = array(
		'company'       => sanitize_text_field( (string) ( $raw_fields['company'] ?? '' ) ),
		'fullname'      => sanitize_text_field( (string) ( $raw_fields['fullname'] ?? '' ) ),
		'role'          => sanitize_text_field( (string) ( $raw_fields['role'] ?? '' ) ),
		'phone'         => sanitize_text_field( (string) ( $raw_fields['phone'] ?? '' ) ),
		'email'         => sanitize_text_field( (string) ( $raw_fields['email'] ?? '' ) ),
		'website'       => sanitize_text_field( (string) ( $raw_fields['website'] ?? '' ) ),
		'address'       => sanitize_text_field( (string) ( $raw_fields['address'] ?? '' ) ),
		'extra'         => sanitize_text_field( (string) ( $raw_fields['extra'] ?? '' ) ),
		'topHeaderText' => sanitize_text_field( (string) ( $raw_fields['topHeaderText'] ?? '' ) ),
		'backHeadline'  => sanitize_text_field( (string) ( $raw_fields['backHeadline'] ?? '' ) ),
		'backText'      => sanitize_textarea_field( (string) ( $raw_fields['backText'] ?? '' ) ),
	);

	$allowed_fonts   = array( 'Montserrat', 'Roboto', 'Lato', 'Open Sans', 'Inter', 'Playfair Display' );
	$allowed_layouts = array( 'left-classic', 'split-accent', 'center-modern' );
	$allowed_bars    = array( 'none', 'left-strip', 'bottom-strip', 'top-strip' );
	$raw_d           = isset( $parsed['design'] ) && is_array( $parsed['design'] ) ? $parsed['design'] : array();
	$f               = isset( $raw_d['front'] ) && is_array( $raw_d['front'] ) ? $raw_d['front'] : array();
	$b               = isset( $raw_d['back'] ) && is_array( $raw_d['back'] ) ? $raw_d['back'] : array();

	$design = array(
		'name'           => sanitize_text_field( (string) ( $raw_d['name'] ?? 'Projekt odtworzony pod druk' ) ),
		'layoutType'     => in_array( (string) ( $raw_d['layoutType'] ?? '' ), $allowed_layouts, true ) ? (string) $raw_d['layoutType'] : 'left-classic',
		'logoPosition'   => ( isset( $raw_d['logoPosition'] ) && $raw_d['logoPosition'] === 'top-center' ) ? 'top-center' : 'top-right',
		'hasDividerLine' => ! empty( $raw_d['hasDividerLine'] ),
		'topHeaderText'  => $fields['topHeaderText'],
		'front'          => array(
			'bgColorHex'       => iz_card_sanitize_hex( $f['bgColorHex'] ?? '#FFFFFF', '#FFFFFF' ),
			'accentColorHex'   => iz_card_sanitize_hex( $f['accentColorHex'] ?? '#0F766E', '#0F766E' ),
			'primaryTextHex'   => iz_card_sanitize_hex( $f['primaryTextHex'] ?? '#0F172A', '#0F172A' ),
			'secondaryTextHex' => iz_card_sanitize_hex( $f['secondaryTextHex'] ?? '#334155', '#334155' ),
			'fontFamily'       => in_array( (string) ( $f['fontFamily'] ?? '' ), $allowed_fonts, true ) ? (string) $f['fontFamily'] : 'Montserrat',
			'accentBar'        => in_array( (string) ( $f['accentBar'] ?? '' ), $allowed_bars, true ) ? (string) $f['accentBar'] : 'none',
			'bgDataUrl'        => '',
		),
		'back'           => array(
			'bgColorHex'       => iz_card_sanitize_hex( $b['bgColorHex'] ?? '#14171F', '#14171F' ),
			'accentColorHex'   => iz_card_sanitize_hex( $b['accentColorHex'] ?? '#0F766E', '#0F766E' ),
			'primaryTextHex'   => iz_card_sanitize_hex( $b['primaryTextHex'] ?? '#FFFFFF', '#FFFFFF' ),
			'secondaryTextHex' => iz_card_sanitize_hex( $b['secondaryTextHex'] ?? '#E2E8F0', '#E2E8F0' ),
			'centerLogoAndQr'  => ! isset( $b['centerLogoAndQr'] ) || ! empty( $b['centerLogoAndQr'] ),
		),
	);

	$raw_qr = isset( $parsed['qr'] ) && is_array( $parsed['qr'] ) ? $parsed['qr'] : array();
	$qr_out = array(
		'detected'  => ! empty( $raw_qr['detected'] ),
		'content'   => sanitize_text_field( (string) ( $raw_qr['content'] ?? '' ) ),
		'placement' => ( isset( $raw_qr['placement'] ) && in_array( $raw_qr['placement'], array( 'front', 'back', 'both' ), true ) ) ? (string) $raw_qr['placement'] : 'front',
	);

	$crop_out = null;
	if ( ! empty( $parsed['logoCropBox'] ) && is_array( $parsed['logoCropBox'] ) ) {
		$lc = $parsed['logoCropBox'];
		$wp = (float) ( $lc['wPct'] ?? 0 );
		$hp = (float) ( $lc['hPct'] ?? 0 );
		if ( $wp >= 3.0 && $wp <= 65.0 && $hp >= 3.0 && $hp <= 55.0 ) {
			$crop_out = array(
				'xPct'       => max( 0.0, min( 95.0, (float) ( $lc['xPct'] ?? 0 ) ) ),
				'yPct'       => max( 0.0, min( 95.0, (float) ( $lc['yPct'] ?? 0 ) ) ),
				'wPct'       => $wp,
				'hPct'       => $hp,
				'bgToRemove' => ( isset( $lc['bgToRemove'] ) && in_array( $lc['bgToRemove'], array( 'dark', 'light', 'none' ), true ) ) ? (string) $lc['bgToRemove'] : 'none',
			);
		}
	}

	$clarify = array();
	if ( ! empty( $parsed['clarifyingQuestions'] ) && is_array( $parsed['clarifyingQuestions'] ) ) {
		foreach ( array_slice( $parsed['clarifyingQuestions'], 0, 3 ) as $q ) {
			$qt = sanitize_text_field( (string) $q );
			if ( $qt !== '' ) {
				$clarify[] = $qt;
			}
		}
	}

	$remaining_after = iz_card_increment_ai_quota();
	wp_send_json_success(
		array(
			'source'              => $source,
			'remaining'           => $remaining_after,
			'isDoubleSided'       => ! empty( $parsed['isDoubleSided'] ),
			'fields'              => $fields,
			'qr'                  => $qr_out,
			'logoCropBox'         => $crop_out,
			'design'              => $design,
			'clarifyingQuestions' => $clarify,
		)
	);
}

/**
 * AJAX: Generowanie WYŁĄCZNIE płaskiego tła / tekstury 2D AI (bez tekstu, bez logo, bez mockupu 3D).
 */
add_action( 'wp_ajax_iz_card_ai_propose', 'iz_card_ajax_ai_propose' );
add_action( 'wp_ajax_nopriv_iz_card_ai_propose', 'iz_card_ajax_ai_propose' );

function iz_card_ajax_ai_propose() {
	check_ajax_referer( 'iz_card_gen_nonce', 'nonce' );

	$remaining_before = iz_card_get_ai_remaining_quota();
	if ( $remaining_before <= 0 ) {
		wp_send_json_error(
			array(
				'message'   => 'Wykorzystano dzienny limit 5 generowań tła AI na sesję/IP. Nadal możesz korzystać z 30 układów i jednolitego koloru tła.',
				'remaining' => 0,
			),
			429
		);
	}

	$prompt = isset( $_POST['prompt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['prompt'] ) ) : '';
	$format = ( isset( $_POST['format'] ) && $_POST['format'] === '85x55' ) ? '85x55' : '90x50';
	$prompt = mb_substr( trim( $prompt ), 0, 320, 'UTF-8' );

	if ( $prompt === '' ) {
		wp_send_json_error(
			array(
				'message'   => 'Opisz oczekiwane tło (np. „jasny papier bawełniany” lub „ciemny granat ze złotym akcentem w prawym rogu”).',
				'remaining' => $remaining_before,
			),
			400
		);
	}

	$sys_suffix = 'flat 2D background texture/graphic design for business card, top-down flat view, NO text, NO letters, NO words, NO logos, NO 3D mockup, high resolution';
	$full_prompt = $prompt . '. ' . $sys_suffix;

	$api_key    = iz_card_get_gemini_api_key();
	$bg_data    = '';
	$source     = 'procedural_2d';
	$is_dark_bg = (bool) preg_match( '/ciem|granat|czarn|grafit|antracyt|noc|navy|dark|obsidian|szmaragd/iu', $prompt );

	if ( $api_key !== '' ) {
		$img_models = class_exists( 'IZ_SEO_Gemini' ) && method_exists( 'IZ_SEO_Gemini', 'get_image_models' )
			? IZ_SEO_Gemini::get_image_models()
			: array( 'gemini-3.1-flash-image-preview', 'gemini-2.5-flash-image' );

		$payload = array(
			'contents'         => array(
				array(
					'role'  => 'user',
					'parts' => array(
						array( 'text' => $full_prompt ),
					),
				),
			),
			'generationConfig' => array(
				'responseModalities' => array( 'IMAGE' ),
			),
		);

		foreach ( $img_models as $mdl ) {
			$url  = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $mdl ) . ':generateContent';
			$resp = wp_remote_post(
				$url,
				array(
					'timeout' => 30,
					'headers' => array(
						'Content-Type'   => 'application/json; charset=utf-8',
						'X-goog-api-key' => $api_key,
					),
					'body'    => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				)
			);
			if ( is_wp_error( $resp ) || (int) wp_remote_retrieve_response_code( $resp ) < 200 || (int) wp_remote_retrieve_response_code( $resp ) >= 300 ) {
				continue;
			}
			$body  = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
			$parts = isset( $body['candidates'][0]['content']['parts'] ) && is_array( $body['candidates'][0]['content']['parts'] )
				? $body['candidates'][0]['content']['parts']
				: array();
			foreach ( $parts as $part ) {
				if ( ! empty( $part['inlineData']['data'] ) ) {
					$mime    = ! empty( $part['inlineData']['mimeType'] ) ? sanitize_text_field( (string) $part['inlineData']['mimeType'] ) : 'image/png';
					$bg_data = 'data:' . $mime . ';base64,' . $part['inlineData']['data'];
					$source  = 'gemini_image';
					break 2;
				}
			}
		}
	}

	$proc = iz_card_generate_procedural_bg_2d( $prompt, $format );
	if ( $bg_data === '' && ! empty( $proc['bgDataUrl'] ) ) {
		$bg_data = $proc['bgDataUrl'];
	}

	if ( $bg_data === '' ) {
		wp_send_json_error(
			array(
				'message'   => 'Nie udało się wygenerować tła 2D na serwerze.',
				'remaining' => $remaining_before,
			),
			500
		);
	}

	$remaining_after = iz_card_increment_ai_quota();

	wp_send_json_success(
		array(
			'source'    => $source,
			'remaining' => $remaining_after,
			'bgDataUrl' => $bg_data,
			'bgColor'   => ! empty( $proc['bgColor'] ) ? $proc['bgColor'] : ( $is_dark_bg ? '#141A24' : '#FAF9F6' ),
			'textColor' => ! empty( $proc['textColor'] ) ? $proc['textColor'] : ( $is_dark_bg ? '#F8FAFC' : '#14171F' ),
			'isDark'    => $is_dark_bg,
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
	if ( file_exists( $back_pdf ) && is_readable( $back_pdf ) ) {
		$meta['back_pdf'] = $back_pdf;
	}

	$front_prev = $design_dir . '/preview-przod.png';
	if ( file_exists( $front_prev ) && is_readable( $front_prev ) ) {
		$meta['front_preview'] = $front_prev;
	}
	$back_prev = $design_dir . '/preview-tyl.png';
	if ( file_exists( $back_prev ) && is_readable( $back_prev ) ) {
		$meta['back_preview'] = $back_prev;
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
		'accentBack'      => iz_card_sanitize_hex( $decoded['accentBack'] ?? ( $decoded['accent'] ?? '#0F766E' ), '#0F766E' ),
		'bgShapeFront'    => sanitize_key( (string) ( $decoded['bgShapeFront'] ?? 'solid' ) ),
		'bgShapeBack'     => sanitize_key( (string) ( $decoded['bgShapeBack'] ?? 'solid' ) ),
		'frameInsetMm'    => isset( $decoded['frameInsetMm'] ) ? max( 0.0, min( 10.0, (float) $decoded['frameInsetMm'] ) ) : 0.0,
		'vDividerXFront'  => isset( $decoded['vDividerXFront'] ) ? max( 0.0, min( 80.0, (float) $decoded['vDividerXFront'] ) ) : 0.0,
		'doubleDivider'   => ! empty( $decoded['doubleDividerFront'] ),
		'accentBarFront'  => ( isset( $decoded['accentBarFront'] ) && in_array( $decoded['accentBarFront'], array( 'none', 'left-strip', 'bottom-strip', 'top-strip' ), true ) ) ? $decoded['accentBarFront'] : 'none',
		'accentBarBack'   => ( isset( $decoded['accentBarBack'] ) && in_array( $decoded['accentBarBack'], array( 'none', 'left-strip', 'bottom-strip', 'top-strip' ), true ) ) ? $decoded['accentBarBack'] : 'none',
		'dividerYFront'   => isset( $decoded['dividerYFront'] ) ? max( 0.0, min( 50.0, (float) $decoded['dividerYFront'] ) ) : 0.0,
		'dividerYBack'    => isset( $decoded['dividerYBack'] ) ? max( 0.0, min( 50.0, (float) $decoded['dividerYBack'] ) ) : 0.0,
		'textPrimary'     => iz_card_sanitize_hex( $decoded['textPrimary'] ?? '#14171F', '#14171F' ),
		'textSecondary'   => iz_card_sanitize_hex( $decoded['textSecondary'] ?? '#5C6675', '#5C6675' ),
		'textBack'        => iz_card_sanitize_hex( $decoded['textBack'] ?? '#F8FAFC', '#F8FAFC' ),
		'showIcons'       => ! isset( $decoded['showIcons'] ) || ! empty( $decoded['showIcons'] ),
		'removeLogoBg'    => ! isset( $decoded['removeLogoBg'] ) || ! empty( $decoded['removeLogoBg'] ),
		'logoBackMode'    => ( isset( $decoded['logoBackMode'] ) && in_array( $decoded['logoBackMode'], array( 'same', 'custom', 'none' ), true ) ) ? $decoded['logoBackMode'] : 'same',
		'logoOffsetX'     => $clamp_off( $decoded['logoOffsetX'] ?? 0 ),
		'logoOffsetY'     => $clamp_off( $decoded['logoOffsetY'] ?? 0 ),
		'textOffsetX'     => $clamp_off( $decoded['textOffsetX'] ?? 0 ),
		'textOffsetY'     => $clamp_off( $decoded['textOffsetY'] ?? 0 ),
		'backLogoOffsetX' => $clamp_off( $decoded['backLogoOffsetX'] ?? 0 ),
		'backLogoOffsetY' => $clamp_off( $decoded['backLogoOffsetY'] ?? 0 ),
		'backTextOffsetX' => $clamp_off( $decoded['backTextOffsetX'] ?? 0 ),
		'backTextOffsetY' => $clamp_off( $decoded['backTextOffsetY'] ?? 0 ),
	);

	$sanitize_elements = function( $raw_list ) {
		if ( ! is_array( $raw_list ) ) {
			return array();
		}
		$clean = array();
		foreach ( array_slice( $raw_list, 0, 24 ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$txt = sanitize_textarea_field( mb_substr( (string) ( $item['text'] ?? '' ), 0, 240, 'UTF-8' ) );
			if ( $txt === '' ) {
				continue;
			}
			$clean[] = array(
				'text'           => $txt,
				'xMm'            => max( -3.0, min( 92.0, (float) ( $item['xMm'] ?? 6.0 ) ) ),
				'yMm'            => max( -3.0, min( 57.0, (float) ( $item['yMm'] ?? 6.0 ) ) ),
				'maxWMm'         => max( 10.0, min( 92.0, (float) ( $item['maxWMm'] ?? 78.0 ) ) ),
				'fontFamily'     => sanitize_text_field( (string) ( $item['fontFamily'] ?? 'Montserrat' ) ),
				'fontSizePt'     => max( 5.0, min( 38.0, (float) ( $item['fontSizePt'] ?? 9.0 ) ) ),
				'bold'           => ! empty( $item['bold'] ),
				'align'          => in_array( (string) ( $item['align'] ?? 'left' ), array( 'left', 'center', 'right' ), true ) ? (string) $item['align'] : 'left',
				'color'          => iz_card_sanitize_hex( $item['color'] ?? '#14171F', '#14171F' ),
				'iconType'       => in_array( (string) ( $item['iconType'] ?? 'none' ), array( 'none', 'phone', 'email', 'website', 'address', 'social' ), true ) ? (string) $item['iconType'] : 'none',
				'iconStyle'      => in_array( (string) ( $item['iconStyle'] ?? 'none' ), array( 'none', 'line', 'filled' ), true ) ? (string) $item['iconStyle'] : 'none',
				'customPosition' => ! empty( $item['customPosition'] ),
			);
		}
		return $clean;
	};

	$sanitize_logo_box = function( $raw_box ) {
		if ( ! is_array( $raw_box ) ) {
			return null;
		}
		return array(
			'xMm' => max( -3.0, min( 88.0, (float) ( $raw_box['xMm'] ?? 6.0 ) ) ),
			'yMm' => max( -3.0, min( 53.0, (float) ( $raw_box['yMm'] ?? 6.0 ) ) ),
			'wMm' => max( 4.0, min( 88.0, (float) ( $raw_box['wMm'] ?? 22.0 ) ) ),
			'hMm' => max( 4.0, min( 52.0, (float) ( $raw_box['hMm'] ?? 14.0 ) ) ),
		);
	};

	$sanitize_qr_box = function( $raw_qr ) {
		if ( ! is_array( $raw_qr ) || empty( $raw_qr['modules'] ) || ! is_array( $raw_qr['modules'] ) ) {
			return null;
		}
		$modules = array();
		foreach ( array_slice( $raw_qr['modules'], 0, 177 ) as $row ) {
			$clean_row = preg_replace( '/[^01]/', '', (string) $row );
			if ( $clean_row !== '' ) {
				$modules[] = $clean_row;
			}
		}
		if ( count( $modules ) < 11 ) {
			return null;
		}
		return array(
			'xMm'     => max( -3.0, min( 84.0, (float) ( $raw_qr['xMm'] ?? 66.0 ) ) ),
			'yMm'     => max( -3.0, min( 52.0, (float) ( $raw_qr['yMm'] ?? 28.0 ) ) ),
			'sizeMm'  => max( 8.0, min( 46.0, (float) ( $raw_qr['sizeMm'] ?? 16.0 ) ) ),
			'color'   => iz_card_sanitize_hex( $raw_qr['color'] ?? '#000000', '#000000' ),
			'bgType'  => ( isset( $raw_qr['bgType'] ) && $raw_qr['bgType'] === 'transparent' ) ? 'transparent' : 'white',
			'modules' => $modules,
		);
	};

	$elements_front = $sanitize_elements( $decoded['elementsFront'] ?? array() );
	$elements_back  = $sanitize_elements( $decoded['elementsBack'] ?? array() );
	$logo_box_front = $sanitize_logo_box( $decoded['logoBoxFront'] ?? null );
	$logo_box_back  = $sanitize_logo_box( $decoded['logoBoxBack'] ?? null );
	$qr_box_front   = $sanitize_qr_box( $decoded['qrBoxFront'] ?? null );
	$qr_box_back    = $sanitize_qr_box( $decoded['qrBoxBack'] ?? null );

	if ( $data['company'] === '' && $data['fullname'] === '' && empty( $elements_front ) ) {
		wp_send_json_error( array( 'message' => 'Podaj przynajmniej nazwę firmy lub dodaj linijkę tekstu na wizytówce.' ), 400 );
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
	$logo_back_gd = ! empty( $_POST['logo_back_png'] ) ? $decode_gd( (string) wp_unslash( $_POST['logo_back_png'] ), 3000000 ) : null;
	if ( $logo_back_gd && $data['removeLogoBg'] ) {
		$logo_back_gd = iz_card_strip_white_bg_gd( $logo_back_gd );
	}

	$load_preset_bg_gd = function( $preset_name, $format ) {
		$preset_name = trim( (string) $preset_name );
		if ( ! preg_match( '/^bg-\d{2,3}\.jpg$/', $preset_name ) ) {
			return null;
		}
		$bg_path = get_stylesheet_directory() . '/assets/images/card-bgs/' . $preset_name;
		if ( ! file_exists( $bg_path ) || ! is_readable( $bg_path ) ) {
			return null;
		}
		$src = @imagecreatefromjpeg( $bg_path );
		if ( ! $src ) {
			return null;
		}
		$sw = imagesx( $src );
		$sh = imagesy( $src );
		if ( $sw <= 0 || $sh <= 0 ) {
			imagedestroy( $src );
			return null;
		}
		// Docelowy format 300 DPI ze spadem 3 mm: 96x56 mm (1134x661 px) lub 85x55 -> 91x61 mm (1075x720 px)
		$is_85x55 = ( $format === '85x55' );
		$tw       = $is_85x55 ? 1075 : 1134;
		$th       = $is_85x55 ? 720 : 661;
		$dst      = imagecreatetruecolor( $tw, $th );
		if ( ! $dst ) {
			imagedestroy( $src );
			return null;
		}
		$scale = max( $tw / $sw, $th / $sh );
		$dw    = (int) round( $sw * $scale );
		$dh    = (int) round( $sh * $scale );
		$dx    = (int) round( ( $tw - $dw ) / 2 );
		$dy    = (int) round( ( $th - $dh ) / 2 );
		imagecopyresampled( $dst, $src, $dx, $dy, 0, 0, $dw, $dh, $sw, $sh );
		imagedestroy( $src );
		return $dst;
	};

	$bg_front_from_preset = false;
	$bg_front_gd          = ! empty( $_POST['bg_front_png'] )
		? $decode_gd( (string) wp_unslash( $_POST['bg_front_png'] ), 5000000 )
		: ( ! empty( $decoded['bgImageFront'] ) ? $decode_gd( (string) $decoded['bgImageFront'], 5000000 ) : null );
	if ( ! $bg_front_gd && ! empty( $decoded['bgPresetFront'] ) ) {
		$bg_front_gd          = $load_preset_bg_gd( $decoded['bgPresetFront'], $data['format'] );
		$bg_front_from_preset = (bool) $bg_front_gd;
	}
	if ( $bg_front_gd && $bg_front_from_preset && ! empty( $decoded['bgFlipXFront'] ) && function_exists( 'imageflip' ) ) {
		imageflip( $bg_front_gd, IMG_FLIP_HORIZONTAL );
	}

	$bg_back_from_preset = false;
	$bg_back_gd          = ! empty( $_POST['bg_back_png'] )
		? $decode_gd( (string) wp_unslash( $_POST['bg_back_png'] ), 5000000 )
		: ( ! empty( $decoded['bgImageBack'] ) ? $decode_gd( (string) $decoded['bgImageBack'], 5000000 ) : null );
	if ( ! $bg_back_gd && ! empty( $decoded['bgPresetBack'] ) ) {
		$bg_back_gd          = $load_preset_bg_gd( $decoded['bgPresetBack'], $data['format'] );
		$bg_back_from_preset = (bool) $bg_back_gd;
	}
	if ( $bg_back_gd && $bg_back_from_preset && ! empty( $decoded['bgFlipXBack'] ) && function_exists( 'imageflip' ) ) {
		imageflip( $bg_back_gd, IMG_FLIP_HORIZONTAL );
	}

	// Generowanie produkcyjnych plików PDF w krzywych (projekt-przod.pdf oraz opcjonalnie projekt-tyl.pdf)
	$konva_mode              = ! empty( $decoded['konvaMode'] ) || ! empty( $elements_front ) || ! empty( $elements_back ) || ! empty( $qr_box_front ) || ! empty( $qr_box_back );
	$front_data              = $data;
	$front_data['konvaMode'] = $konva_mode;
	$front_data['elements']  = $elements_front;
	$front_data['logoBox']   = $logo_box_front;
	$front_data['qrBox']     = $qr_box_front;
	$front_data['accentBar']     = $data['accentBarFront'];
	$front_data['dividerY']      = $data['dividerYFront'];
	$front_data['bgShape']       = $data['bgShapeFront'];
	$front_data['frameInsetMm']  = $data['frameInsetMm'];
	$front_data['vDividerX']     = $data['vDividerXFront'];
	$front_data['doubleDivider'] = $data['doubleDivider'];

	$front_pdf_bin = IZ_Vector_Card_PDF_Builder::build_single_side_vector_pdf( $front_data, 'front', $logo_gd, $bg_front_gd );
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
		$back_data              = $data;
		$back_data['konvaMode'] = $konva_mode;
		$back_data['elements']  = $elements_back;
		$back_data['logoBox']   = $logo_box_back;
		$back_data['qrBox']     = $qr_box_back;
		$back_data['accent']       = $data['accentBack'];
		$back_data['accentBar']    = $data['accentBarBack'];
		$back_data['dividerY']     = $data['dividerYBack'];
		$back_data['bgShape']      = $data['bgShapeBack'];
		$back_data['frameInsetMm'] = $data['frameInsetMm'];
		$effective_back_logo   = null;
		if ( $data['logoBackMode'] === 'custom' ) {
			$effective_back_logo = $logo_back_gd;
		} elseif ( $data['logoBackMode'] === 'same' ) {
			$effective_back_logo = $logo_gd;
		} else {
			$back_data['logoBox'] = null;
		}
		$back_pdf_bin = IZ_Vector_Card_PDF_Builder::build_single_side_vector_pdf( $back_data, 'back', $effective_back_logo, $bg_back_gd );
		if ( $back_pdf_bin === '' ) {
			if ( $logo_gd ) {
				imagedestroy( $logo_gd );
			}
			if ( $logo_back_gd ) {
				imagedestroy( $logo_back_gd );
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
	if ( $logo_back_gd ) {
		imagedestroy( $logo_back_gd );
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

	// Zapisz jasne miniaturki sRGB przycięte do TrimBox (preview-przod.png / preview-tyl.png) dla koszyka
	$save_preview_png = function( $raw_uri, $dest_path, $fallback_pdf ) {
		if ( is_string( $raw_uri ) && preg_match( '/^data:image\/png;base64,([A-Za-z0-9+\/=]+)$/', $raw_uri, $m ) ) {
			$bin = base64_decode( $m[1], true );
			if ( is_string( $bin ) && strlen( $bin ) > 64 && strlen( $bin ) <= 2500000 ) {
				@file_put_contents( $dest_path, $bin, LOCK_EX );
				@chmod( $dest_path, 0640 );
				return;
			}
		}
		if ( function_exists( 'exec' ) && file_exists( $fallback_pdf ) ) {
			$gs = trim( (string) @shell_exec( 'command -v gs 2>/dev/null' ) );
			if ( $gs !== '' ) {
				$cmd = escapeshellarg( $gs ) . ' -dSAFER -dBATCH -dNOPAUSE -sDEVICE=png16m -r150 -dUseCIEColor -dUseTrimBox -dBackgroundColor=16#ffffff -o ' . escapeshellarg( $dest_path ) . ' ' . escapeshellarg( $fallback_pdf ) . ' 2>/dev/null';
				@exec( $cmd );
				if ( file_exists( $dest_path ) ) {
					@chmod( $dest_path, 0640 );
				}
			}
		}
	};
	$save_preview_png( isset( $_POST['preview_front_png'] ) ? (string) wp_unslash( $_POST['preview_front_png'] ) : '', $design_dir . '/preview-przod.png', $front_path );
	if ( $data['sides'] === 'double' && ! empty( $back_path ) ) {
		$save_preview_png( isset( $_POST['preview_back_png'] ) ? (string) wp_unslash( $_POST['preview_back_png'] ) : '', $design_dir . '/preview-tyl.png', $back_path );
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
	return ( $post && $post->post_type === 'product' && in_array( $post->post_name, array( 'wizytowka', 'wizytowki', 'wizytowki-expres' ), true ) );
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

	$is_double   = ( $meta['sides'] === 'double' && $meta['back_pdf'] !== '' );
	$detach_url  = add_query_arg( 'iz_detach_design', '1', remove_query_arg( 'iz_design' ) );
	$has_f_thumb = ! empty( $meta['front_preview'] );
	$has_b_thumb = ( $is_double && ! empty( $meta['back_preview'] ) );

	$make_asset_url = function( $side, $type ) use ( $meta ) {
		return add_query_arg(
			array(
				'action' => 'iz_card_preview_asset',
				'token'  => $meta['token'],
				'side'   => $side,
				'type'   => $type,
				'sig'    => iz_card_preview_signature( $meta['token'], $side, $type ),
			),
			admin_url( 'admin-ajax.php' )
		);
	};
	?>
	<div class="iz-attached-design-box" id="iz-attached-design-box">
		<input type="hidden" name="iz_design_token" id="iz-design-token-input" value="<?php echo esc_attr( $meta['token'] ); ?>">
		<div class="iz-attached-design-box__head">
			<strong class="iz-attached-design-box__title">&#10003; Gotowy plik produkcyjny PDF w krzywych (CMYK) z kreatora iZebra</strong>
			<a class="iz-attached-design-box__detach" href="<?php echo esc_url( $detach_url ); ?>">Odłącz i wgraj własne pliki</a>
		</div>
		<?php if ( $has_f_thumb ) : ?>
			<div class="iz-attached-design-box__thumbs<?php echo $has_b_thumb ? '' : ' is-single'; ?>">
				<a class="iz-attached-design-box__thumb-link" href="<?php echo esc_url( $make_asset_url( 'front', 'pdf' ) ); ?>" target="_blank" rel="noopener" title="Otwórz podgląd PDF przodu w nowej karcie">
					<img class="iz-attached-design-box__thumb-img" src="<?php echo esc_url( $make_asset_url( 'front', 'thumb' ) ); ?>" alt="Przód wizytówki" loading="lazy">
					<span class="iz-attached-design-box__thumb-cap">Przód (PDF)</span>
				</a>
				<?php if ( $has_b_thumb ) : ?>
					<a class="iz-attached-design-box__thumb-link" href="<?php echo esc_url( $make_asset_url( 'back', 'pdf' ) ); ?>" target="_blank" rel="noopener" title="Otwórz podgląd PDF tyłu w nowej karcie">
						<img class="iz-attached-design-box__thumb-img" src="<?php echo esc_url( $make_asset_url( 'back', 'thumb' ) ); ?>" alt="Tył wizytówki" loading="lazy">
						<span class="iz-attached-design-box__thumb-cap">Tył (PDF)</span>
					</a>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<ul class="iz-attached-design-box__files">
			<li class="iz-attached-design-box__file-row">
				<strong>Plik nr 1 (przód):</strong>
				<span class="iz-attached-design-box__file-pill" title="projekt-przod.pdf">projekt-przod.pdf</span>
			</li>
			<?php if ( $is_double ) : ?>
				<li class="iz-attached-design-box__file-row">
					<strong>Plik nr 2 (tył):</strong>
					<span class="iz-attached-design-box__file-pill" title="projekt-tyl.pdf">projekt-tyl.pdf</span>
				</li>
			<?php endif; ?>
		</ul>
	</div>
	<script>
	(function() {
		var isDouble = <?php echo $is_double ? 'true' : 'false'; ?>;
		var initialSidesSynced = false;

		function clearUploadValidation(input, slot) {
			if (input) {
				input.removeAttribute('required');
				input.removeAttribute('aria-required');
				input.setAttribute('data-tm-validation', '[]');
				input.classList.remove('tm-error', 'error');
			}
			if (slot) {
				slot.classList.remove('tm-error', 'has-error');
				slot.querySelectorAll('label.tm-error, .tm-error-message').forEach(function(errEl) {
					errEl.remove();
				});
			}
		}

		function markGeneratorSlot(input, badgeId, badgeLabel, fileTitle) {
			if (!input) return;
			var slot = input.closest('.cpf-type-upload');
			clearUploadValidation(input, slot);

			var hasManual = !!(input.files && input.files.length > 0);
			if (hasManual) {
				if (slot) slot.classList.remove('iz-upload-from-generator');
				var oldBadge = document.getElementById(badgeId);
				if (oldBadge) oldBadge.remove();
				return;
			}

			if (slot) {
				slot.classList.add('izebra-has-file', 'iz-upload-active', 'iz-upload-from-generator');
				var fb = slot.querySelector('.iz-upload-feedback');
				if (fb) {
					fb.textContent = 'Plik gotowy do druku • kliknij powyżej, aby podmienić';
				}
			}

			if (!document.getElementById(badgeId)) {
				var badge = document.createElement('div');
				badge.id = badgeId;
				badge.className = 'iz-epo-generator-badge';
				badge.title = fileTitle;
				var txt = document.createElement('span');
				txt.className = 'iz-epo-generator-badge__text';
				txt.textContent = badgeLabel;
				badge.appendChild(txt);
				var wrap = input.closest('.tmcp-field-wrap-inner') || input.parentElement;
				if (wrap) wrap.appendChild(badge);
			}

			if (!input.dataset.izGenChangeBound) {
				input.dataset.izGenChangeBound = '1';
				input.addEventListener('change', function() {
					var curSlot = input.closest('.cpf-type-upload');
					var existing = document.getElementById(badgeId);
					var activeTok = document.getElementById('iz-design-token-input');
					var hasActiveDesign = !!(document.getElementById('iz-attached-design-box') && activeTok && activeTok.value);
					if (!hasActiveDesign) {
						if (curSlot) curSlot.classList.remove('iz-upload-from-generator');
						if (existing) existing.remove();
						return;
					}
					if (input.files && input.files.length > 0) {
						if (curSlot) curSlot.classList.remove('iz-upload-from-generator');
						if (existing) existing.remove();
					} else {
						markGeneratorSlot(input, badgeId, badgeLabel, fileTitle);
					}
				});
			}
		}

		function syncSecondSlotVisibility() {
			var f2 = document.querySelector('input[type="file"][name="tmcp_upload_2"]');
			if (!f2) return;
			var slot2 = f2.closest('.cpf-type-upload');
			if (!slot2) return;
			var sel = document.querySelector('select[name="attribute_zadruk"], select[name="attribute_pa_zadruk"]');
			var selVal = sel ? ((sel.value || '') + ' ' + (sel.options && sel.selectedIndex >= 0 ? (sel.options[sel.selectedIndex].text || '') : '')).toLowerCase() : '';
			var isSingleSelected = sel ? (selVal.indexOf('jednostron') !== -1 && selVal.indexOf('dwustron') === -1) : !isDouble;
			var hasManual2 = !!(f2.files && f2.files.length > 0);
			var shouldHide = (!isDouble && isSingleSelected && !hasManual2);

			slot2.classList.toggle('iz-upload-slot--hidden-4-0', shouldHide);
			if (shouldHide) {
				clearUploadValidation(f2, slot2);
			}
			var slotsWrap = slot2.closest('.iz-upload-unified-box__slots');
			if (slotsWrap) {
				slotsWrap.classList.toggle('is-single', shouldHide);
			}
		}

		function attachBadgesAndSelectSides() {
			var activeTok = document.getElementById('iz-design-token-input');
			if (!document.getElementById('iz-attached-design-box') || !activeTok || !activeTok.value) {
				return;
			}
			var f1 = document.querySelector('input[type="file"][name="tmcp_upload_1"]');
			if (f1) {
				markGeneratorSlot(f1, 'iz-epo-badge-1', '✓ Gotowy plik PDF: projekt-przod.pdf', 'Plik nr 1 (przód – projekt-przod.pdf)');
			}

			var f2 = document.querySelector('input[type="file"][name="tmcp_upload_2"]');
			if (isDouble && f2) {
				markGeneratorSlot(f2, 'iz-epo-badge-2', '✓ Gotowy plik PDF: projekt-tyl.pdf', 'Plik nr 2 (tył – projekt-tyl.pdf)');
			}

			// Automatyczny wybór wariantu zadruku (Jednostronny 4+0 / Dwustronny 4+4)
			var sel = document.querySelector('select[name="attribute_zadruk"], select[name="attribute_pa_zadruk"]');
			if (sel) {
				if (!initialSidesSynced) {
					initialSidesSynced = true;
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
				if (!sel.dataset.izGenSidesBound) {
					sel.dataset.izGenSidesBound = '1';
					sel.addEventListener('change', syncSecondSlotVisibility);
					if (window.jQuery) {
						window.jQuery(sel).on('change', syncSecondSlotVisibility);
					}
				}
			}

			syncSecondSlotVisibility();
		}

		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', attachBadgesAndSelectSides);
		} else {
			attachBadgesAndSelectSides();
		}
		window.setTimeout(attachBadgesAndSelectSides, 350);
		window.setTimeout(attachBadgesAndSelectSides, 850);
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
	if ( ! $has_manual_2 && ( $meta['sides'] === 'double' || ! empty( $meta['back_pdf'] ) ) && ! empty( $meta['back_pdf'] ) ) {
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
		$token     = $m[1];
		$fname     = $m[2];
		$side      = ( $fname === 'projekt-tyl.pdf' ) ? 'back' : 'front';
		$meta      = iz_card_load_design_token_meta( $token );
		$is_double = ( $meta && ( $meta['sides'] === 'double' || ! empty( $meta['back_pdf'] ) ) && ! empty( $meta['back_pdf'] ) );

		$admin_dl = add_query_arg(
			array(
				'action' => 'iz_download_card_design',
				'token'  => $token,
				'side'   => $side,
				'fn'     => '/' . $fname,
			),
			admin_url( 'admin-post.php' )
		);

		if ( $side === 'front' && $is_double ) {
			$admin_dl_back = add_query_arg(
				array(
					'action' => 'iz_download_card_design',
					'token'  => $token,
					'side'   => 'back',
					'fn'     => '/projekt-tyl.pdf',
				),
				admin_url( 'admin-post.php' )
			);
			$epo_item['display'] = iz_card_get_preview_thumb_html( $token, 'front' ) . ' ' . iz_card_get_preview_thumb_html( $token, 'back' );
			$epo_item['value']   = "Przód: " . $admin_dl . "\nTył: " . $admin_dl_back;
		} else {
			$epo_item['display'] = iz_card_get_preview_thumb_html( $token, $side );
			$epo_item['value']   = $admin_dl;
		}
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

	if ( ! empty( $cart_item_data['tmcartepo'] ) && is_array( $cart_item_data['tmcartepo'] ) ) {
		$has_front_epo = false;
		foreach ( $cart_item_data['tmcartepo'] as $epo ) {
			$val = isset( $epo['value'] ) ? (string) $epo['value'] : '';
			if ( strpos( $val, 'iz_download_card_design' ) !== false && strpos( $val, 'side=front' ) !== false ) {
				$has_front_epo = true;
				break;
			}
		}
		if ( $has_front_epo ) {
			$cart_item_data['tmcartepo'] = array_values(
				array_filter(
					$cart_item_data['tmcartepo'],
					function( $epo ) {
						$name = isset( $epo['name'] ) ? trim( (string) $epo['name'] ) : '';
						$val  = isset( $epo['value'] ) ? (string) $epo['value'] : '';
						if ( $name === '' && strpos( $val, 'iz_download_card_design' ) !== false && strpos( $val, 'side=back' ) !== false && strpos( $val, 'side=front' ) === false ) {
							return false;
						}
						return true;
					}
				)
			);
		}
	}

	if ( function_exists( 'WC' ) && WC()->session ) {
		WC()->session->set( 'iz_active_card_design', '' );
	}

	return $cart_item_data;
}, 99, 2 );

/**
 * Dodatkowe zabezpieczenie po udanym dodaniu produktu do koszyka:
 * czyści wyłącznie referencję aktywnego projektu w sesji WooCommerce (nie usuwa plików na dysku).
 */
add_action( 'woocommerce_add_to_cart', function( $cart_item_key, $product_id ) {
	if ( function_exists( 'WC' ) && WC()->session && iz_card_is_wizytowki_product( $product_id ) ) {
		WC()->session->set( 'iz_active_card_design', '' );
	}
}, 20, 2 );

/**
 * Podpis HMAC dla bezpiecznego podglądu miniaturki PNG i pliku PDF przez klienta w koszyku.
 */
function iz_card_preview_signature( $token, $side, $type ) {
	return hash_hmac( 'sha256', $token . '|' . $side . '|' . $type, wp_salt( 'auth' ) );
}

function iz_card_get_preview_thumb_html( $token, $side = 'front' ) {
	$side  = ( $side === 'back' ) ? 'back' : 'front';
	$label = ( $side === 'back' ) ? 'Tył (podgląd PDF)' : 'Przód (podgląd PDF)';
	$alt   = ( $side === 'back' ) ? 'Tył wizytówki' : 'Przód wizytówki';

	$thumb_url = add_query_arg(
		array(
			'action' => 'iz_card_preview_asset',
			'token'  => $token,
			'side'   => $side,
			'type'   => 'thumb',
			'sig'    => iz_card_preview_signature( $token, $side, 'thumb' ),
		),
		admin_url( 'admin-ajax.php' )
	);
	$pdf_url = add_query_arg(
		array(
			'action' => 'iz_card_preview_asset',
			'token'  => $token,
			'side'   => $side,
			'type'   => 'pdf',
			'sig'    => iz_card_preview_signature( $token, $side, 'pdf' ),
		),
		admin_url( 'admin-ajax.php' )
	);

	return '<a class="iz-cart-thumb-link" href="' . esc_url( $pdf_url ) . '" target="_blank" rel="noopener" title="Kliknij, aby otworzyć podgląd PDF w nowej karcie">'
		. '<img class="iz-cart-thumb-img" src="' . esc_url( $thumb_url ) . '" alt="' . esc_attr( $alt ) . '">'
		. '<span class="iz-cart-thumb-caption">' . esc_html( $label ) . '</span>'
		. '</a>';
}

add_action( 'wp_ajax_iz_card_preview_asset', 'iz_card_ajax_preview_asset' );
add_action( 'wp_ajax_nopriv_iz_card_preview_asset', 'iz_card_ajax_preview_asset' );

function iz_card_ajax_preview_asset() {
	$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
	$side  = ( isset( $_GET['side'] ) && $_GET['side'] === 'back' ) ? 'back' : 'front';
	$type  = ( isset( $_GET['type'] ) && $_GET['type'] === 'pdf' ) ? 'pdf' : 'thumb';
	$sig   = isset( $_GET['sig'] ) ? sanitize_text_field( wp_unslash( $_GET['sig'] ) ) : '';

	if ( $token === '' || ! hash_equals( iz_card_preview_signature( $token, $side, $type ), $sig ) ) {
		status_header( 403 );
		exit;
	}

	$meta = iz_card_load_design_token_meta( $token );
	if ( ! $meta ) {
		status_header( 404 );
		exit;
	}

	$file = '';
	$mime = 'image/png';
	if ( $type === 'pdf' ) {
		$file = ( $side === 'back' && ! empty( $meta['back_pdf'] ) ) ? $meta['back_pdf'] : $meta['front_pdf'];
		$mime = 'application/pdf';
	} else {
		$file = ( $side === 'back' && ! empty( $meta['back_preview'] ) ) ? $meta['back_preview'] : ( $meta['front_preview'] ?? '' );
		$mime = 'image/png';
	}

	if ( $file === '' || ! file_exists( $file ) || ! is_readable( $file ) ) {
		status_header( 404 );
		exit;
	}

	nocache_headers();
	header( 'Content-Type: ' . $mime );
	header( 'Content-Disposition: inline; filename="' . basename( $file ) . '"' );
	header( 'Content-Length: ' . filesize( $file ) );
	readfile( $file );
	exit;
}

/**
 * Czytelna prezentacja załączonych plików z kreatora w koszyku i podsumowaniu zamówienia dla klienta
 * (jasne miniaturki sRGB przycięte do TrimBox + klikalny podgląd PDF w nowej karcie).
 */
add_filter( 'woocommerce_get_item_data', function( $item_data, $cart_item ) {
	if ( empty( $cart_item['iz_card_design_token'] ) ) {
		return $item_data;
	}
	$token        = (string) $cart_item['iz_card_design_token'];
	$design_meta  = iz_card_load_design_token_meta( $token );
	$is_double    = ( ! empty( $cart_item['iz_card_design_sides'] ) && $cart_item['iz_card_design_sides'] === 'double' )
		|| ( $design_meta && ! empty( $design_meta['back_pdf'] ) );
	$replaced_epo = false;
	$shown_back   = false;
	if ( is_array( $item_data ) ) {
		foreach ( $item_data as $idx => $entry ) {
			$raw_val = isset( $entry['value'] ) ? (string) $entry['value'] : '';
			$tm_val  = isset( $entry['tm_value'] ) ? (string) $entry['tm_value'] : '';
			$check   = $raw_val . ' ' . $tm_val;
			if ( strpos( $check, 'iz_download_card_design' ) !== false ) {
				$has_front = ( strpos( $check, 'side=front' ) !== false || strpos( $check, 'projekt-przod.pdf' ) !== false );
				$has_back  = ( strpos( $check, 'side=back' ) !== false || strpos( $check, 'projekt-tyl.pdf' ) !== false );
				if ( ! $has_front && $has_back && $is_double ) {
					unset( $item_data[ $idx ] );
					continue;
				}
				if ( $has_front && $is_double ) {
					$thumb_html = iz_card_get_preview_thumb_html( $token, 'front' ) . ' ' . iz_card_get_preview_thumb_html( $token, 'back' );
				} else {
					$is_back    = ( ! $has_front && $has_back );
					$thumb_html = iz_card_get_preview_thumb_html( $token, $is_back ? 'back' : 'front' );
				}
				$item_data[ $idx ]['value'] = $thumb_html;
				if ( isset( $item_data[ $idx ]['display'] ) ) {
					$item_data[ $idx ]['display'] = $thumb_html;
				}
				if ( isset( $item_data[ $idx ]['tm_value'] ) ) {
					$item_data[ $idx ]['tm_value'] = $thumb_html;
				}
				if ( isset( $item_data[ $idx ]['tc_simple_value'] ) ) {
					$item_data[ $idx ]['tc_simple_value'] = $thumb_html;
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
			'value' => iz_card_get_preview_thumb_html( $token, 'front' ),
		);
		if ( ! empty( $cart_item['iz_card_design_sides'] ) && $cart_item['iz_card_design_sides'] === 'double' ) {
			$item_data[] = array(
				'key'   => 'Plik nr 2',
				'value' => iz_card_get_preview_thumb_html( $token, 'back' ),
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
 * Dołącza wygenerowane wektorowe pliki PDF (projekt-przod.pdf oraz projekt-tyl.pdf dla 4+4)
 * jako fizyczne załączniki e-maili zamówieniowych (new_order oraz customer_processing_order).
 */
add_filter( 'woocommerce_email_attachments', function( $attachments, $email_id, $order, $email = null ) {
	if ( ! is_array( $attachments ) ) {
		$attachments = array();
	}
	if ( ! in_array( (string) $email_id, array( 'new_order', 'customer_processing_order' ), true ) ) {
		return $attachments;
	}
	if ( ! is_object( $order ) || ! is_a( $order, 'WC_Order' ) || ! method_exists( $order, 'get_items' ) ) {
		return $attachments;
	}

	foreach ( $order->get_items() as $item ) {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
			continue;
		}

		$tokens       = array();
		$direct_token = trim( (string) $item->get_meta( '_iz_card_design_token', true ) );
		if ( $direct_token !== '' ) {
			$tokens[] = $direct_token;
		}
		if ( empty( $tokens ) && method_exists( $item, 'get_meta_data' ) ) {
			foreach ( (array) $item->get_meta_data() as $meta_obj ) {
				$raw = ( isset( $meta_obj->value ) && is_scalar( $meta_obj->value ) ) ? (string) $meta_obj->value : '';
				if ( $raw !== '' && preg_match_all( '/\b(IZ-\d{8}-[a-z0-9]{10,16})\b/i', $raw, $tm ) ) {
					foreach ( $tm[1] as $found_tok ) {
						$tokens[] = $found_tok;
					}
				}
			}
		}

		foreach ( array_unique( $tokens ) as $token ) {
			$meta = iz_card_load_design_token_meta( $token );
			if ( ! $meta ) {
				continue;
			}
			$candidates = array();
			if ( ! empty( $meta['front_pdf'] ) ) {
				$candidates[] = (string) $meta['front_pdf'];
			}
			if ( ! empty( $meta['back_pdf'] ) ) {
				$candidates[] = (string) $meta['back_pdf'];
			}
			foreach ( $candidates as $pdf_path ) {
				if ( $pdf_path !== '' && file_exists( $pdf_path ) && is_readable( $pdf_path ) && ! in_array( $pdf_path, $attachments, true ) ) {
					$attachments[] = $pdf_path;
				}
			}
		}

		// Kompatybilność wsteczna dla starszych jednoczęściowych plików PDF z kreatora
		$legacy_file = trim( (string) $item->get_meta( '_iz_card_design_file', true ) );
		if ( $legacy_file !== '' ) {
			$legacy_path = file_exists( $legacy_file ) ? $legacy_file : trailingslashit( iz_card_get_protected_dir() ) . wp_basename( $legacy_file );
			if ( file_exists( $legacy_path ) && is_readable( $legacy_path ) && ! in_array( $legacy_path, $attachments, true ) ) {
				$attachments[] = $legacy_path;
			}
		}
	}

	return $attachments;
}, 20, 4 );

/**
 * W widoku klienta (podziękowanie za zamówienie / Moje konto / mail klienta) zamienia link admin-post
 * na czysty tekst potwierdzenia; w WP Admin i mailu administratora pozostawia klikalny link do PDF.
 */
add_filter( 'woocommerce_order_item_get_formatted_meta_data', function( $formatted_meta, $order_item = null ) {
	if ( empty( $formatted_meta ) || ! is_array( $formatted_meta ) ) {
		return $formatted_meta;
	}
	$is_admin_context = ( ! empty( $GLOBALS['iz_card_email_to_admin'] ) )
		|| ( is_admin() && ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) );

	foreach ( $formatted_meta as $meta_id => $meta ) {
		$disp     = isset( $meta->display_value ) ? (string) $meta->display_value : '';
		$raw      = isset( $meta->value ) ? (string) $meta->value : '';
		$combined = $disp . ' ' . $raw;
		if ( strpos( $combined, 'iz_download_card_design' ) === false ) {
			continue;
		}

		$token = '';
		if ( preg_match( '/token=(IZ-\d{8}-[a-z0-9]{10,16})/i', $combined, $tm ) ) {
			$token = $tm[1];
		} elseif ( is_object( $order_item ) && method_exists( $order_item, 'get_meta' ) ) {
			$token = (string) $order_item->get_meta( '_iz_card_design_token', true );
		}

		$design_meta = ( $token !== '' ) ? iz_card_load_design_token_meta( $token ) : null;
		$is_double   = ( $design_meta && ( $design_meta['sides'] === 'double' || ! empty( $design_meta['back_pdf'] ) ) && ! empty( $design_meta['back_pdf'] ) );
		$has_front   = ( strpos( $combined, 'side=front' ) !== false || strpos( $combined, 'projekt-przod.pdf' ) !== false );
		$has_back    = ( strpos( $combined, 'side=back' ) !== false || strpos( $combined, 'projekt-tyl.pdf' ) !== false );
		$label_plain = isset( $meta->display_key ) ? trim( wp_strip_all_tags( (string) $meta->display_key ) ) : '';

		// Jeśli tmcp_upload_2 ma pustą etykietę i dotyczy wyłącznie tyłu, nie duplikujemy go przy już połączonym polu przód+tył
		if ( $label_plain === '' && ! $has_front && $has_back ) {
			unset( $formatted_meta[ $meta_id ] );
			continue;
		}

		if ( $is_admin_context ) {
			if ( $token !== '' ) {
				$dl_front = add_query_arg(
					array(
						'action' => 'iz_download_card_design',
						'token'  => $token,
						'side'   => 'front',
						'fn'     => '/projekt-przod.pdf',
					),
					admin_url( 'admin-post.php' )
				);
				if ( $is_double && ( $has_front || ! $has_back ) ) {
					$dl_back = add_query_arg(
						array(
							'action' => 'iz_download_card_design',
							'token'  => $token,
							'side'   => 'back',
							'fn'     => '/projekt-tyl.pdf',
						),
						admin_url( 'admin-post.php' )
					);
					$meta->display_value = '<p>Przód: <a href="' . esc_url( $dl_front ) . '" target="_blank" rel="noopener">' . esc_html( $dl_front ) . '</a><br>'
						. 'Tył: <a href="' . esc_url( $dl_back ) . '" target="_blank" rel="noopener">' . esc_html( $dl_back ) . '</a></p>';
				} elseif ( ! $has_front && $has_back ) {
					$dl_back = add_query_arg(
						array(
							'action' => 'iz_download_card_design',
							'token'  => $token,
							'side'   => 'back',
							'fn'     => '/projekt-tyl.pdf',
						),
						admin_url( 'admin-post.php' )
					);
					$meta->display_value = '<p><a href="' . esc_url( $dl_back ) . '" target="_blank" rel="noopener">' . esc_html( $dl_back ) . '</a></p>';
				} else {
					$meta->display_value = '<p><a href="' . esc_url( $dl_front ) . '" target="_blank" rel="noopener">' . esc_html( $dl_front ) . '</a></p>';
				}
			}
			continue;
		}

		if ( $token !== '' ) {
			if ( $is_double && ( $has_front || ! $has_back ) ) {
				$meta->display_value = iz_card_get_preview_thumb_html( $token, 'front' ) . ' ' . iz_card_get_preview_thumb_html( $token, 'back' );
			} else {
				$is_back             = ( ! $has_front && $has_back );
				$meta->display_value = iz_card_get_preview_thumb_html( $token, $is_back ? 'back' : 'front' );
			}
		} else {
			$is_back             = ( ! $has_front && $has_back );
			$meta->display_value = $is_back
				? '<p>Załączono projekt z kreatora iZebra: Plik nr 2 (tył – projekt-tyl.pdf)</p>'
				: '<p>Załączono projekt z kreatora iZebra: Plik nr 1 (przód – projekt-przod.pdf)</p>';
		}
	}

	return $formatted_meta;
}, 30, 2 );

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
