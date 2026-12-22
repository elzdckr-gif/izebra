<?php
/**
 * Automatyczna publikacja nowych wpisów blogowych iZebra.pl na:
 *  - Facebook Page (1. wpis w ciągu dnia / poranny, przed 13:00 CET/CEST)
 *  - Google Business Profile (2. wpis w ciągu dnia / popołudniowy, od 13:00 CET/CEST)
 *
 * Bez zewnętrznych wtyczek i bez Make.com.
 * Konfiguracja i logi znajdują się poza public_html:
 *   <domain_root>/iz-social-autopost/.env
 *   <domain_root>/iz-social-autopost/social-autopost.log
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IZ_Social_Autopost {

	const META_FB      = '_iz_posted_fb';
	const META_GBP     = '_iz_posted_gbp';
	const CUTOFF_HOUR  = 13; // Europe/Warsaw: < 13:00 -> FB, >= 13:00 -> GBP
	const FB_API_VER   = 'v21.0';
	const MAX_AGE_SECS = 172800; // 48h — zabezpieczenie przed wysyłką wpisów wstecznych

	private static $registered      = false;
	private static $pending_ids     = array();
	private static $shutdown_hooked = false;

	/**
	 * Rejestruje hook publikacji wpisów blogowych.
	 */
	public static function register() {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;
		add_action( 'transition_post_status', array( __CLASS__, 'queue_on_publish' ), 25, 3 );
	}

	/**
	 * Zwraca ścieżkę do bezpiecznego katalogu poza public_html.
	 */
	public static function get_base_dir() {
		$domain_root = dirname( rtrim( ABSPATH, '/\\' ) );
		return $domain_root . '/iz-social-autopost';
	}

	public static function get_env_path() {
		return self::get_base_dir() . '/.env';
	}

	public static function get_log_path() {
		return self::get_base_dir() . '/social-autopost.log';
	}

	/**
	 * Bezpiecznie wczytuje zmienne z pliku .env (bez wypisywania sekretów).
	 */
	public static function load_env() {
		$keys = array(
			'FB_PAGE_ID'           => '',
			'FB_PAGE_ACCESS_TOKEN' => '',
			'GBP_CLIENT_ID'        => '',
			'GBP_CLIENT_SECRET'    => '',
			'GBP_REFRESH_TOKEN'    => '',
			'GBP_ACCOUNT_ID'       => '',
			'GBP_LOCATION_ID'      => '',
		);

		$env_file = self::get_env_path();
		if ( ! file_exists( $env_file ) || ! is_readable( $env_file ) ) {
			return $keys;
		}

		$lines = @file( $env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
		if ( ! is_array( $lines ) ) {
			return $keys;
		}

		foreach ( $lines as $line ) {
			$line = trim( (string) $line );
			if ( $line === '' || strpos( $line, '#' ) === 0 ) {
				continue;
			}
			$pos = strpos( $line, '=' );
			if ( $pos === false ) {
				continue;
			}
			$k = trim( substr( $line, 0, $pos ) );
			$v = trim( substr( $line, $pos + 1 ) );
			$v = trim( $v, "\"' \t\r\n" );
			if ( array_key_exists( $k, $keys ) ) {
				$keys[ $k ] = $v;
			}
		}

		return $keys;
	}

	/**
	 * Zapisuje wpis diagnostyczny poza public_html (bez ujawniania tokenów).
	 */
	public static function log( $level, $message, $context = array() ) {
		$dir = self::get_base_dir();
		if ( ! is_dir( $dir ) ) {
			@mkdir( $dir, 0700, true );
		}
		$tz   = new \DateTimeZone( 'Europe/Warsaw' );
		$time = ( new \DateTimeImmutable( 'now', $tz ) )->format( 'Y-m-d H:i:s T' );
		$ctx  = '';
		if ( ! empty( $context ) ) {
			$ctx = ' ' . wp_json_encode( self::redact_secrets( $context ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}
		$line = sprintf( "[%s] [%s] %s%s\n", $time, strtoupper( (string) $level ), (string) $message, $ctx );
		$file = self::get_log_path();
		@file_put_contents( $file, $line, FILE_APPEND | LOCK_EX );
		if ( file_exists( $file ) ) {
			@chmod( $file, 0600 );
		}
	}

	/**
	 * Maskuje potencjalne sekrety przed zapisem do logu.
	 */
	private static function redact_secrets( $data ) {
		if ( is_string( $data ) ) {
			return preg_replace( '/(access_token|client_secret|refresh_token)=([^&\s]+)/i', '$1=[REDACTED]', $data );
		}
		if ( is_array( $data ) ) {
			$out = array();
			foreach ( $data as $k => $v ) {
				if ( preg_match( '/token|secret|password|key/i', (string) $k ) && is_string( $v ) && $v !== '' ) {
					$out[ $k ] = '[REDACTED]';
				} else {
					$out[ $k ] = self::redact_secrets( $v );
				}
			}
			return $out;
		}
		return $data;
	}

	/**
	 * Kolejkuje nowo opublikowany wpis blogowy do wysyłki w shutdown
	 * (dzięki temu zdążą zapisać się meta Rank Math oraz obrazek wyróżniający).
	 */
	public static function queue_on_publish( $new_status, $old_status, $post ) {
		if ( $new_status !== 'publish' || $old_status === 'publish' ) {
			return;
		}
		if ( ! ( $post instanceof \WP_Post ) || $post->post_type !== 'post' ) {
			return;
		}
		if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
			return;
		}
		$pid = (int) $post->ID;
		if ( $pid <= 0 ) {
			return;
		}
		self::$pending_ids[ $pid ] = true;
		if ( ! self::$shutdown_hooked ) {
			self::$shutdown_hooked = true;
			add_action( 'shutdown', array( __CLASS__, 'flush_pending' ), 30 );
		}
	}

	/**
	 * Przetwarza zakolejkowane wpisy na końcu żądania (z pełną ochroną try/catch).
	 */
	public static function flush_pending() {
		if ( empty( self::$pending_ids ) ) {
			return;
		}
		$ids               = array_keys( self::$pending_ids );
		self::$pending_ids = array();

		foreach ( $ids as $pid ) {
			try {
				self::dispatch_for_post( (int) $pid, 'auto', false );
			} catch ( \Throwable $e ) {
				self::log( 'ERROR', 'Wyjątek podczas wysyłki społecznościowej.', array( 'post_id' => $pid, 'error' => $e->getMessage() ) );
			}
		}
	}

	/**
	 * Ustala docelowy kanał na podstawie godziny publikacji w strefie Europe/Warsaw:
	 *  - przed 13:00 -> 'fb'  (1. wpis dnia -> Facebook Page)
	 *  - od 13:00    -> 'gbp' (2. wpis dnia -> Google Business Profile)
	 */
	public static function resolve_channel( \WP_Post $post ) {
		$tz = new \DateTimeZone( 'Europe/Warsaw' );
		try {
			$dt = new \DateTimeImmutable( $post->post_date, $tz );
		} catch ( \Throwable $e ) {
			$dt = new \DateTimeImmutable( 'now', $tz );
		}
		$hour = (int) $dt->format( 'G' );
		return ( $hour < self::CUTOFF_HOUR ) ? 'fb' : 'gbp';
	}

	/**
	 * Główna metoda wysyłki (używana automatycznie oraz ręcznie z WP-CLI/PHP).
	 *
	 * @param int    $post_id ID wpisu WordPress.
	 * @param string $channel 'auto' | 'fb' | 'gbp' | 'both'
	 * @param bool   $dry_run Jeśli true, nie wysyła żądań HTTP i nie zapisuje post_meta.
	 * @param bool   $force   Jeśli true, ignoruje limit wieku 48h i wcześniejszy post_meta.
	 * @return array
	 */
	public static function dispatch_for_post( $post_id, $channel = 'auto', $dry_run = false, $force = false ) {
		$post = get_post( (int) $post_id );
		if ( ! $post || $post->post_type !== 'post' || $post->post_status !== 'publish' ) {
			return array( 'ok' => false, 'reason' => 'not_published_post', 'post_id' => (int) $post_id );
		}

		// Zabezpieczenie: nie wysyłaj automatycznie wpisów z datą starszą niż 48h (np. publikacja wsteczna).
		if ( ! $force ) {
			$tz      = new \DateTimeZone( 'Europe/Warsaw' );
			$now_ts  = ( new \DateTimeImmutable( 'now', $tz ) )->getTimestamp();
			$post_ts = ( new \DateTimeImmutable( $post->post_date, $tz ) )->getTimestamp();
			if ( ( $now_ts - $post_ts ) > self::MAX_AGE_SECS ) {
				self::log( 'SKIP', 'Pominięto wpis starszy niż 48h (ochrona przed spamem dat wstecznych).', array( 'post_id' => $post->ID, 'post_date' => $post->post_date ) );
				return array( 'ok' => true, 'skipped' => true, 'reason' => 'backdated_post', 'post_id' => $post->ID );
			}
		}

		$resolved = ( $channel === 'auto' ) ? self::resolve_channel( $post ) : strtolower( trim( (string) $channel ) );
		$targets  = ( $resolved === 'both' ) ? array( 'fb', 'gbp' ) : array( $resolved );
		$env      = self::load_env();
		$results  = array( 'ok' => true, 'post_id' => $post->ID, 'resolved_channel' => $resolved, 'dry_run' => (bool) $dry_run, 'channels' => array() );

		foreach ( $targets as $target ) {
			if ( $target === 'fb' ) {
				$results['channels']['fb'] = self::send_to_facebook( $post, $env, $dry_run, $force );
			} elseif ( $target === 'gbp' ) {
				$results['channels']['gbp'] = self::send_to_gbp( $post, $env, $dry_run, $force );
			} else {
				$results['channels'][ $target ] = array( 'ok' => false, 'error' => 'Nieznany kanał: ' . $target );
			}
		}

		return $results;
	}

	/**
	 * Buduje czysty tekst wpisu na Facebooka / GBP na bazie tytułu i meta description / zajawki.
	 */
	private static function build_post_text( \WP_Post $post, $max_chars = 1200 ) {
		$title = html_entity_decode( wp_strip_all_tags( (string) $post->post_title ), ENT_QUOTES, 'UTF-8' );
		$desc  = (string) get_post_meta( $post->ID, 'rank_math_description', true );
		if ( trim( $desc ) === '' ) {
			$desc = (string) $post->post_excerpt;
		}
		if ( trim( $desc ) === '' ) {
			$desc = wp_trim_words( wp_strip_all_tags( (string) $post->post_content ), 35, '...' );
		}
		$desc = html_entity_decode( trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $desc ) ) ), ENT_QUOTES, 'UTF-8' );

		$text = $title . "\n\n" . $desc . "\n\nCzytaj poradnik na blogu iZebra.pl!";
		if ( mb_strlen( $text, 'UTF-8' ) > $max_chars ) {
			$text = rtrim( mb_substr( $text, 0, $max_chars - 3, 'UTF-8' ) ) . '...';
		}
		return $text;
	}

	/**
	 * Zwraca publiczny URL zdjęcia do GBP (preferuje JPG/PNG; WebP konwertuje do cache JPEG).
	 */
	private static function resolve_gbp_media_url( $post_id ) {
		$thumb_id = (int) get_post_thumbnail_id( $post_id );
		if ( $thumb_id <= 0 ) {
			return '';
		}
		$url  = (string) wp_get_attachment_image_url( $thumb_id, 'large' );
		$file = (string) get_attached_file( $thumb_id );
		if ( $url === '' ) {
			return '';
		}
		$ext = strtolower( (string) pathinfo( wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
		if ( in_array( $ext, array( 'jpg', 'jpeg', 'png' ), true ) ) {
			return $url;
		}

		// Google Business Profile v4 najpewniej przyjmuje JPEG/PNG — bezpieczna konwersja WebP -> JPG w uploads/iz-gbp-cache/
		if ( $ext === 'webp' && $file !== '' && file_exists( $file ) && function_exists( 'imagecreatefromwebp' ) && function_exists( 'imagejpeg' ) ) {
			$uploads = wp_upload_dir();
			if ( empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ) && ! empty( $uploads['baseurl'] ) ) {
				$cache_dir = rtrim( $uploads['basedir'], '/\\' ) . '/iz-gbp-cache';
				if ( ! is_dir( $cache_dir ) ) {
					@mkdir( $cache_dir, 0755, true );
				}
				$jpg_name = 'post-' . (int) $post_id . '-' . $thumb_id . '.jpg';
				$jpg_path = $cache_dir . '/' . $jpg_name;
				$jpg_url  = rtrim( $uploads['baseurl'], '/' ) . '/iz-gbp-cache/' . $jpg_name;
				if ( ! file_exists( $jpg_path ) ) {
					$im = @imagecreatefromwebp( $file );
					if ( $im ) {
						$bg = imagecreatetruecolor( imagesx( $im ), imagesy( $im ) );
						imagefill( $bg, 0, 0, imagecolorallocate( $bg, 255, 255, 255 ) );
						imagecopy( $bg, $im, 0, 0, 0, 0, imagesx( $im ), imagesy( $im ) );
						imagejpeg( $bg, $jpg_path, 86 );
						imagedestroy( $bg );
						imagedestroy( $im );
					}
				}
				if ( file_exists( $jpg_path ) && filesize( $jpg_path ) > 1024 ) {
					return $jpg_url;
				}
			}
		}

		return $url;
	}

	/**
	 * Wysyła wpis na Facebook Page przez Graph API /{page_id}/feed.
	 */
	public static function send_to_facebook( \WP_Post $post, $env, $dry_run = false, $force = false ) {
		if ( ! $force && get_post_meta( $post->ID, self::META_FB, true ) !== '' ) {
			self::log( 'SKIP', 'FB: wpis był już wcześniej wysłany.', array( 'post_id' => $post->ID ) );
			return array( 'ok' => true, 'skipped' => true, 'reason' => 'already_posted' );
		}

		$page_id = trim( (string) ( $env['FB_PAGE_ID'] ?? '' ) );
		$token   = trim( (string) ( $env['FB_PAGE_ACCESS_TOKEN'] ?? '' ) );
		if ( $page_id === '' || $token === '' ) {
			self::log( 'SKIP', 'FB: brak tokenów w .env (FB_PAGE_ID / FB_PAGE_ACCESS_TOKEN) — cicho pominięto.', array( 'post_id' => $post->ID ) );
			return array( 'ok' => true, 'skipped' => true, 'reason' => 'missing_credentials' );
		}

		$permalink = (string) get_permalink( $post->ID );
		$message   = self::build_post_text( $post, 1500 );
		$endpoint  = 'https://graph.facebook.com/' . self::FB_API_VER . '/' . rawurlencode( $page_id ) . '/feed';

		if ( $dry_run ) {
			self::log( 'DRY_RUN', 'FB: przygotowano ładunek (bez wysyłki).', array( 'post_id' => $post->ID, 'endpoint' => $endpoint, 'link' => $permalink ) );
			return array(
				'ok'       => true,
				'dry_run'  => true,
				'endpoint' => $endpoint,
				'link'     => $permalink,
				'message'  => $message,
			);
		}

		$resp = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 20,
				'body'    => array(
					'message'      => $message,
					'link'         => $permalink,
					'access_token' => $token,
				),
			)
		);

		if ( is_wp_error( $resp ) ) {
			$err = $resp->get_error_message();
			self::log( 'ERROR', 'FB: błąd połączenia WP_Error.', array( 'post_id' => $post->ID, 'error' => $err ) );
			return array( 'ok' => false, 'error' => $err );
		}

		$http_code = (int) wp_remote_retrieve_response_code( $resp );
		$body      = (string) wp_remote_retrieve_body( $resp );
		$json      = json_decode( $body, true );

		if ( $http_code >= 200 && $http_code < 300 && is_array( $json ) && ! empty( $json['id'] ) ) {
			$stamp = wp_json_encode(
				array(
					'posted_at' => gmdate( 'c' ),
					'fb_id'     => (string) $json['id'],
					'http'      => $http_code,
				)
			);
			update_post_meta( $post->ID, self::META_FB, $stamp );
			self::log( 'SUCCESS', 'FB: opublikowano na Facebook Page.', array( 'post_id' => $post->ID, 'http' => $http_code, 'fb_id' => (string) $json['id'] ) );
			return array( 'ok' => true, 'http' => $http_code, 'fb_id' => (string) $json['id'] );
		}

		$api_err = is_array( $json ) && ! empty( $json['error']['message'] )
			? (string) $json['error']['message']
			: substr( trim( $body ), 0, 300 );
		self::log( 'ERROR', 'FB: odrzucona odpowiedź Graph API.', array( 'post_id' => $post->ID, 'http' => $http_code, 'response' => $api_err ) );
		return array( 'ok' => false, 'http' => $http_code, 'error' => $api_err );
	}

	/**
	 * Wysyła wpis jako Aktualność (STANDARD Post + LEARN_MORE) na Google Business Profile API v4.
	 */
	public static function send_to_gbp( \WP_Post $post, $env, $dry_run = false, $force = false ) {
		if ( ! $force && get_post_meta( $post->ID, self::META_GBP, true ) !== '' ) {
			self::log( 'SKIP', 'GBP: wpis był już wcześniej wysłany.', array( 'post_id' => $post->ID ) );
			return array( 'ok' => true, 'skipped' => true, 'reason' => 'already_posted' );
		}

		$client_id     = trim( (string) ( $env['GBP_CLIENT_ID'] ?? '' ) );
		$client_secret = trim( (string) ( $env['GBP_CLIENT_SECRET'] ?? '' ) );
		$refresh_token = trim( (string) ( $env['GBP_REFRESH_TOKEN'] ?? '' ) );
		$account_id    = preg_replace( '#^accounts/#', '', trim( (string) ( $env['GBP_ACCOUNT_ID'] ?? '' ) ) );
		$location_id   = preg_replace( '#^locations/#', '', trim( (string) ( $env['GBP_LOCATION_ID'] ?? '' ) ) );

		if ( $client_id === '' || $client_secret === '' || $refresh_token === '' || $account_id === '' || $location_id === '' ) {
			self::log( 'SKIP', 'GBP: brak tokenów/ID w .env — cicho pominięto.', array( 'post_id' => $post->ID ) );
			return array( 'ok' => true, 'skipped' => true, 'reason' => 'missing_credentials' );
		}

		$permalink = (string) get_permalink( $post->ID );
		$summary   = self::build_post_text( $post, 1450 );
		$media_url = self::resolve_gbp_media_url( $post->ID );
		$endpoint  = 'https://mybusiness.googleapis.com/v4/accounts/' . rawurlencode( $account_id ) . '/locations/' . rawurlencode( $location_id ) . '/localPosts';

		$payload = array(
			'languageCode' => 'pl',
			'topicType'    => 'STANDARD',
			'summary'      => $summary,
			'callToAction' => array(
				'actionType' => 'LEARN_MORE',
				'url'        => $permalink,
			),
		);
		if ( $media_url !== '' ) {
			$payload['media'] = array(
				array(
					'mediaFormat' => 'PHOTO',
					'sourceUrl'   => $media_url,
				),
			);
		}

		if ( $dry_run ) {
			self::log( 'DRY_RUN', 'GBP: przygotowano ładunek (bez wysyłki).', array( 'post_id' => $post->ID, 'endpoint' => $endpoint, 'media_url' => $media_url ) );
			return array(
				'ok'       => true,
				'dry_run'  => true,
				'endpoint' => $endpoint,
				'payload'  => $payload,
			);
		}

		// 1. Odświeżenie access_token OAuth2
		$tok_resp = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'timeout' => 15,
				'body'    => array(
					'client_id'     => $client_id,
					'client_secret' => $client_secret,
					'refresh_token' => $refresh_token,
					'grant_type'    => 'refresh_token',
				),
			)
		);
		if ( is_wp_error( $tok_resp ) ) {
			$err = $tok_resp->get_error_message();
			self::log( 'ERROR', 'GBP: błąd OAuth2 WP_Error.', array( 'post_id' => $post->ID, 'error' => $err ) );
			return array( 'ok' => false, 'error' => $err );
		}
		$tok_code = (int) wp_remote_retrieve_response_code( $tok_resp );
		$tok_json = json_decode( (string) wp_remote_retrieve_body( $tok_resp ), true );
		$access   = is_array( $tok_json ) && ! empty( $tok_json['access_token'] ) ? (string) $tok_json['access_token'] : '';
		if ( $tok_code < 200 || $tok_code >= 300 || $access === '' ) {
			$err = is_array( $tok_json ) && ! empty( $tok_json['error_description'] )
				? (string) $tok_json['error_description']
				: ( 'OAuth HTTP ' . $tok_code );
			self::log( 'ERROR', 'GBP: nie udało się uzyskać access_token.', array( 'post_id' => $post->ID, 'http' => $tok_code, 'response' => $err ) );
			return array( 'ok' => false, 'http' => $tok_code, 'error' => $err );
		}

		// 2. Utworzenie wpisu localPosts
		$resp = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $access,
					'Content-Type'  => 'application/json; charset=utf-8',
				),
				'body'    => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			)
		);

		if ( is_wp_error( $resp ) ) {
			$err = $resp->get_error_message();
			self::log( 'ERROR', 'GBP: błąd połączenia localPosts.', array( 'post_id' => $post->ID, 'error' => $err ) );
			return array( 'ok' => false, 'error' => $err );
		}

		$http_code = (int) wp_remote_retrieve_response_code( $resp );
		$body      = (string) wp_remote_retrieve_body( $resp );
		$json      = json_decode( $body, true );

		if ( $http_code >= 200 && $http_code < 300 && is_array( $json ) && ! empty( $json['name'] ) ) {
			$stamp = wp_json_encode(
				array(
					'posted_at' => gmdate( 'c' ),
					'gbp_name'  => (string) $json['name'],
					'http'      => $http_code,
				)
			);
			update_post_meta( $post->ID, self::META_GBP, $stamp );
			self::log( 'SUCCESS', 'GBP: opublikowano Aktualność w Wizytówce Google.', array( 'post_id' => $post->ID, 'http' => $http_code, 'gbp_name' => (string) $json['name'] ) );
			return array( 'ok' => true, 'http' => $http_code, 'gbp_name' => (string) $json['name'] );
		}

		$api_err = is_array( $json ) && ! empty( $json['error']['message'] )
			? (string) $json['error']['message']
			: substr( trim( $body ), 0, 300 );
		self::log( 'ERROR', 'GBP: odrzucona odpowiedź API localPosts.', array( 'post_id' => $post->ID, 'http' => $http_code, 'response' => $api_err ) );
		return array( 'ok' => false, 'http' => $http_code, 'error' => $api_err );
	}
}
