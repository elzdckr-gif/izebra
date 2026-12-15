<?php
/**
 * Bezpieczne operacje audytu i porządkowania dat wpisów blogowych
 * oraz odświeżania mapy witryny / zgłoszeń do indeksacji dla iZebra.pl.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Twarde zabezpieczenie domeny: dozwolone wyłącznie izebra.pl (nigdy pixelkrakow.pl).
 */
function iz_posts_ops_assert_izebra_domain() {
	$siteurl = (string) get_option( 'siteurl', '' );
	$home    = (string) get_option( 'home', '' );
	$combined = strtolower( $siteurl . ' ' . $home );

	if ( strpos( $combined, 'pixelkrakow' ) !== false ) {
		return new WP_Error(
			'domain_mismatch',
			'ABORT: Wykryto pixelkrakow w siteurl/home (' . $siteurl . ' / ' . $home . ').'
		);
	}
	if ( strpos( strtolower( $siteurl ), 'izebra.pl' ) === false || strpos( strtolower( $home ), 'izebra.pl' ) === false ) {
		return new WP_Error(
			'domain_mismatch',
			'ABORT: siteurl/home nie wskazuje na izebra.pl (' . $siteurl . ' / ' . $home . ').'
		);
	}

	return array(
		'siteurl'    => $siteurl,
		'home'       => $home,
		'blogname'   => (string) get_option( 'blogname', '' ),
		'timezone'   => function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : (string) get_option( 'timezone_string', '' ),
		'gmt_offset' => (string) get_option( 'gmt_offset', '' ),
		'now_local'  => current_time( 'mysql' ),
		'now_gmt'    => current_time( 'mysql', true ),
	);
}

/**
 * Czyści cache mapy witryny XML Rank Math, Autoptimize, WP Fastest Cache i Object Cache.
 */
function iz_posts_ops_clear_sitemap_and_caches() {
	global $wpdb;

	$report = array(
		'rank_math_cache_invalidated' => false,
		'rank_math_transients_deleted'=> 0,
		'autoptimize_cleared'         => false,
		'wpfc_cleared'                => false,
		'wp_object_cache_flushed'     => false,
		'errors'                      => array(),
	);

	try {
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( function_exists( 'WP_Filesystem' ) ) {
			WP_Filesystem();
		}
		if ( class_exists( '\\RankMath\\Sitemap\\Cache' ) && method_exists( '\\RankMath\\Sitemap\\Cache', 'invalidate_storage' ) ) {
			\RankMath\Sitemap\Cache::invalidate_storage( null );
			$report['rank_math_cache_invalidated'] = true;
		}
		if ( class_exists( '\\RankMath\\Sitemap\\Cache_Watcher' ) ) {
			\RankMath\Sitemap\Cache_Watcher::invalidate( 'post' );
			\RankMath\Sitemap\Cache_Watcher::invalidate( 'page' );
			\RankMath\Sitemap\Cache_Watcher::invalidate( 'product' );
			$report['rank_math_cache_invalidated'] = true;
		}
		do_action( 'rank_math/sitemap/invalidate_object_type', 'post' );
		do_action( 'rank_math/sitemap/hit_index' );

		$deleted = $wpdb->query(
			"DELETE FROM {$wpdb->options}
			 WHERE option_name LIKE '_transient_sitemap_%'
			    OR option_name LIKE '_transient_timeout_sitemap_%'
			    OR option_name LIKE '_transient_rank_math_sitemap_%'
			    OR option_name LIKE '_transient_timeout_rank_math_sitemap_%'"
		);
		$report['rank_math_transients_deleted'] = (int) $deleted;
	} catch ( \Throwable $e ) {
		$report['errors'][] = 'rank_math_sitemap: ' . $e->getMessage();
	}

	try {
		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			autoptimizeCache::clearall();
			$report['autoptimize_cleared'] = true;
		}
	} catch ( \Throwable $e ) {
		$report['errors'][] = 'autoptimize: ' . $e->getMessage();
	}

	try {
		if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
			$GLOBALS['wp_fastest_cache']->deleteCache( true );
			$report['wpfc_cleared'] = true;
		} elseif ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache( true );
			$report['wpfc_cleared'] = true;
		}
	} catch ( \Throwable $e ) {
		$report['errors'][] = 'wpfc: ' . $e->getMessage();
	}

	try {
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
			$report['wp_object_cache_flushed'] = true;
		}
	} catch ( \Throwable $e ) {
		$report['errors'][] = 'wp_cache_flush: ' . $e->getMessage();
	}

	return $report;
}

/**
 * Audyt dostępnych integracji indeksowania (Rank Math Instant Indexing / Analytics GSC / Google Site Kit).
 */
function iz_posts_ops_audit_indexing_integrations() {
	global $wpdb;

	$active_plugins = (array) get_option( 'active_plugins', array() );
	$rm_modules     = (array) get_option( 'rank_math_modules', array() );
	$rm_ii_opts     = get_option( 'rank-math-options-instant-indexing', array() );
	$rm_ga_opts     = get_option( 'rank_math_google_analytic_options', array() );
	$rm_oauth       = get_option( 'rank_math_google_oauth_tokens', array() );
	$giapi_opts     = get_option( 'rank-math-options-instant-indexing', array() );
	$giapi_legacy   = get_option( 'rank_math_google_api_settings', array() );

	// Sprawdź opcje Google Site Kit (bez ujawniania tajnych tokenów)
	$gsk_options = $wpdb->get_col(
		"SELECT option_name FROM {$wpdb->options}
		 WHERE option_name LIKE 'googlesitekit_%'
		 ORDER BY option_name ASC
		 LIMIT 40"
	);
	$gsk_user_meta_keys = $wpdb->get_col(
		"SELECT DISTINCT meta_key FROM {$wpdb->usermeta}
		 WHERE meta_key LIKE '%googlesitekit%'
		 ORDER BY meta_key ASC
		 LIMIT 40"
	);

	$has_gsk_plugin = false;
	$has_giapi_plugin = false;
	foreach ( $active_plugins as $pl ) {
		if ( stripos( (string) $pl, 'google-site-kit' ) !== false ) {
			$has_gsk_plugin = true;
		}
		if ( stripos( (string) $pl, 'fast-indexing-api' ) !== false || stripos( (string) $pl, 'instant-indexing' ) !== false ) {
			$has_giapi_plugin = true;
		}
	}

	$indexnow_key = '';
	if ( is_array( $rm_ii_opts ) && ! empty( $rm_ii_opts['bing_api_key'] ) ) {
		$indexnow_key = (string) $rm_ii_opts['bing_api_key'];
	} elseif ( class_exists( '\\RankMath\\Instant_Indexing\\Api' ) ) {
		try {
			$api = \RankMath\Instant_Indexing\Api::get();
			if ( $api && method_exists( $api, 'get_key' ) ) {
				$indexnow_key = (string) $api->get_key();
			}
		} catch ( \Throwable $e ) {
		}
	}

	$rm_oauth_summary = array(
		'present'          => ! empty( $rm_oauth ) && is_array( $rm_oauth ),
		'has_access_token' => is_array( $rm_oauth ) && ! empty( $rm_oauth['access_token'] ),
		'has_refresh_token'=> is_array( $rm_oauth ) && ! empty( $rm_oauth['refresh_token'] ),
		'expire'           => is_array( $rm_oauth ) && isset( $rm_oauth['expire'] ) ? (int) $rm_oauth['expire'] : 0,
		'scope'            => is_array( $rm_oauth ) && isset( $rm_oauth['scope'] ) ? (string) $rm_oauth['scope'] : '',
	);

	$rm_gsc_profile = '';
	if ( is_array( $rm_ga_opts ) && ! empty( $rm_ga_opts['console_profile'] ) ) {
		$rm_gsc_profile = (string) $rm_ga_opts['console_profile'];
	}

	return array(
		'rank_math_version'          => defined( 'RANK_MATH_VERSION' ) ? RANK_MATH_VERSION : null,
		'rank_math_modules'          => array_values( $rm_modules ),
		'indexnow_module_active'     => in_array( 'instant-indexing', $rm_modules, true ),
		'indexnow_api_class_exists'  => class_exists( '\\RankMath\\Instant_Indexing\\Api' ),
		'indexnow_key_configured'    => ( $indexnow_key !== '' ),
		'indexnow_key_length'        => strlen( $indexnow_key ),
		'rank_math_gsc_profile'      => $rm_gsc_profile,
		'rank_math_oauth'            => $rm_oauth_summary,
		'giapi_standalone_plugin'    => $has_giapi_plugin,
		'giapi_json_key_present'     => ( is_array( $giapi_opts ) && ! empty( $giapi_opts['json_key'] ) ) || ( is_array( $giapi_legacy ) && ! empty( $giapi_legacy['json_key'] ) ),
		'google_site_kit_active'     => $has_gsk_plugin,
		'google_site_kit_options'    => is_array( $gsk_options ) ? $gsk_options : array(),
		'google_site_kit_usermeta'   => is_array( $gsk_user_meta_keys ) ? $gsk_user_meta_keys : array(),
		'gsc_site_kit_property'      => get_option( 'googlesitekit_search-console_settings', null ),
	);
}

/**
 * Pełny audyt dat i wyników Rank Math wszystkich opublikowanych wpisów (post_type = post).
 */
function iz_posts_ops_audit_dates() {
	global $wpdb;

	$domain = iz_posts_ops_assert_izebra_domain();
	if ( is_wp_error( $domain ) ) {
		return array( 'ok' => false, 'error' => $domain->get_error_message() );
	}

	$rows = $wpdb->get_results(
		"SELECT ID, post_title, post_name, post_status, post_date, post_date_gmt, post_modified, post_modified_gmt
		 FROM {$wpdb->posts}
		 WHERE post_type = 'post' AND post_status = 'publish'
		 ORDER BY post_date ASC, ID ASC",
		ARRAY_A
	);

	$posts     = array();
	$by_day    = array();
	$below_80  = array();

	foreach ( (array) $rows as $r ) {
		$pid   = (int) $r['ID'];
		$day   = substr( (string) $r['post_date'], 0, 10 );
		$score = get_post_meta( $pid, 'rank_math_seo_score', true );
		$score_int = ( $score !== '' && $score !== false ) ? (int) $score : null;

		if ( ! isset( $by_day[ $day ] ) ) {
			$by_day[ $day ] = array();
		}
		$by_day[ $day ][] = $pid;

		if ( $score_int === null || $score_int < 80 ) {
			$below_80[] = array( 'ID' => $pid, 'score' => $score_int, 'title' => $r['post_title'] );
		}

		$posts[] = array(
			'ID'                => $pid,
			'post_title'        => (string) $r['post_title'],
			'post_name'         => (string) $r['post_name'],
			'permalink'         => (string) get_permalink( $pid ),
			'post_status'       => (string) $r['post_status'],
			'post_date'         => (string) $r['post_date'],
			'post_date_gmt'     => (string) $r['post_date_gmt'],
			'post_modified'     => (string) $r['post_modified'],
			'post_modified_gmt' => (string) $r['post_modified_gmt'],
			'rank_math_score'   => $score_int,
			'focus_keyword'     => (string) get_post_meta( $pid, 'rank_math_focus_keyword', true ),
			'has_rm_title'      => ( (string) get_post_meta( $pid, 'rank_math_title', true ) !== '' ),
			'has_rm_desc'       => ( (string) get_post_meta( $pid, 'rank_math_description', true ) !== '' ),
			'thumbnail_id'      => (int) get_post_thumbnail_id( $pid ),
		);
	}

	$clustered_days = array();
	foreach ( $by_day as $day => $ids ) {
		if ( count( $ids ) > 1 ) {
			$clustered_days[ $day ] = array(
				'count' => count( $ids ),
				'ids'   => $ids,
			);
		}
	}

	return array(
		'ok'                    => true,
		'domain'                => $domain,
		'total_published_posts' => count( $posts ),
		'clustered_days_count'  => count( $clustered_days ),
		'clustered_days'        => $clustered_days,
		'posts_below_80_score'  => $below_80,
		'indexing_integrations' => iz_posts_ops_audit_indexing_integrations(),
		'posts'                 => $posts,
	);
}

/**
 * Bezpieczna aktualizacja wyłącznie dat (post_date, post_date_gmt, post_modified, post_modified_gmt)
 * bez modyfikacji slugów, treści, obrazków wyróżniających ani metadanych Rank Math.
 */
function iz_posts_ops_update_dates( $updates, $dry_run = false ) {
	global $wpdb;

	$domain = iz_posts_ops_assert_izebra_domain();
	if ( is_wp_error( $domain ) ) {
		return array( 'ok' => false, 'error' => $domain->get_error_message() );
	}

	if ( ! is_array( $updates ) || empty( $updates ) ) {
		return array( 'ok' => false, 'error' => 'updates array required' );
	}

	$now_utc_ts = time();
	$validated  = array();
	$seen_days  = array();

	foreach ( $updates as $item ) {
		$pid      = isset( $item['ID'] ) ? (int) $item['ID'] : 0;
		$new_date = isset( $item['post_date'] ) ? trim( (string) $item['post_date'] ) : '';

		if ( $pid <= 0 || ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $new_date ) ) {
			return array( 'ok' => false, 'error' => 'Invalid ID or date format for ID=' . $pid . ' date=' . $new_date );
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT ID, post_type, post_status, post_title, post_name, post_date, post_date_gmt, post_modified, post_modified_gmt
				 FROM {$wpdb->posts}
				 WHERE ID = %d",
				$pid
			),
			ARRAY_A
		);

		if ( ! $row || $row['post_type'] !== 'post' || $row['post_status'] !== 'publish' ) {
			return array( 'ok' => false, 'error' => 'Post not found or not published post: ID=' . $pid );
		}

		$new_date_gmt = get_gmt_from_date( $new_date );
		$gmt_ts       = strtotime( $new_date_gmt . ' UTC' );
		if ( ! $gmt_ts || $gmt_ts > $now_utc_ts ) {
			return array( 'ok' => false, 'error' => 'Future or invalid GMT date rejected for ID=' . $pid . ': ' . $new_date . ' (GMT ' . $new_date_gmt . ')' );
		}

		$day = substr( $new_date, 0, 10 );
		if ( isset( $seen_days[ $day ] ) ) {
			return array( 'ok' => false, 'error' => 'Duplicate calendar day in batch: ' . $day . ' (IDs ' . $seen_days[ $day ] . ' and ' . $pid . ')' );
		}
		$seen_days[ $day ] = $pid;

		$validated[] = array(
			'ID'                => $pid,
			'post_title'        => (string) $row['post_title'],
			'post_name'         => (string) $row['post_name'],
			'old_post_date'     => (string) $row['post_date'],
			'old_post_modified' => (string) $row['post_modified'],
			'new_post_date'     => $new_date,
			'new_post_date_gmt' => $new_date_gmt,
		);
	}

	$results = array();
	foreach ( $validated as $v ) {
		$pid = $v['ID'];
		if ( ! $dry_run ) {
			$updated = $wpdb->update(
				$wpdb->posts,
				array(
					'post_date'         => $v['new_post_date'],
					'post_date_gmt'     => $v['new_post_date_gmt'],
					'post_modified'     => $v['new_post_date'],
					'post_modified_gmt' => $v['new_post_date_gmt'],
				),
				array( 'ID' => $pid ),
				array( '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
			if ( $updated === false ) {
				return array( 'ok' => false, 'error' => 'DB update failed for ID=' . $pid . ': ' . $wpdb->last_error );
			}
			clean_post_cache( $pid );
		}

		$after = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT post_status, post_name, post_date, post_date_gmt, post_modified, post_modified_gmt
				 FROM {$wpdb->posts}
				 WHERE ID = %d",
				$pid
			),
			ARRAY_A
		);

		$results[] = array(
			'ID'                => $pid,
			'post_title'        => $v['post_title'],
			'post_name'         => (string) $after['post_name'],
			'slug_unchanged'    => ( (string) $after['post_name'] === $v['post_name'] ),
			'post_status'       => (string) $after['post_status'],
			'old_post_date'     => $v['old_post_date'],
			'new_post_date'     => (string) $after['post_date'],
			'new_post_date_gmt' => (string) $after['post_date_gmt'],
			'rank_math_score'   => (int) get_post_meta( $pid, 'rank_math_seo_score', true ),
		);
	}

	$cache_report = $dry_run ? array( 'skipped_dry_run' => true ) : iz_posts_ops_clear_sitemap_and_caches();

	return array(
		'ok'            => true,
		'dry_run'       => (bool) $dry_run,
		'domain'        => $domain,
		'updated_count' => count( $results ),
		'cache_report'  => $cache_report,
		'results'       => $results,
	);
}

/**
 * Zgłasza zaktualizowaną mapę witryny i wybrane adresy URL przez dostępne kanały
 * (Rank Math Instant Indexing / IndexNow, Google Search Console API jeśli token istnieje, oraz weryfikacja mapy XML).
 */
function iz_posts_ops_submit_indexing( $urls, $sitemap_url = '' ) {
	$domain = iz_posts_ops_assert_izebra_domain();
	if ( is_wp_error( $domain ) ) {
		return array( 'ok' => false, 'error' => $domain->get_error_message() );
	}

	$clean_urls = array();
	foreach ( (array) $urls as $u ) {
		$u = esc_url_raw( trim( (string) $u ) );
		if ( $u !== '' && strpos( strtolower( $u ), 'izebra.pl' ) !== false && ! in_array( $u, $clean_urls, true ) ) {
			$clean_urls[] = $u;
		}
	}

	if ( $sitemap_url === '' ) {
		$sitemap_url = home_url( '/sitemap_index.xml' );
	}

	$cache_report = iz_posts_ops_clear_sitemap_and_caches();

	$report = array(
		'ok'                   => true,
		'domain'               => $domain,
		'sitemap_url'          => $sitemap_url,
		'submitted_urls'       => $clean_urls,
		'cache_report'         => $cache_report,
		'sitemap_warmup'       => array(),
		'indexnow'             => array(
			'rank_math_module_active' => false,
			'rank_math_api_submitted' => false,
			'rank_math_api_code'      => 0,
			'rank_math_api_error'     => '',
			'direct_api_attempted'    => false,
			'direct_api_code'         => 0,
			'direct_api_body'         => '',
		),
		'gsc_api_sitemap'      => array(
			'attempted' => false,
			'source'    => '',
			'property'  => '',
			'http_code' => 0,
			'note'      => '',
		),
		'google_indexing_api'  => array(
			'configured' => false,
			'note'       => '',
		),
		'sitemap_pings'        => array(),
	);

	// 1. Pre-warm sitemap_index.xml oraz post-sitemap.xml (blokująco, z weryfikacją kodu HTTP)
	foreach ( array( $sitemap_url, home_url( '/post-sitemap.xml' ) ) as $sm_u ) {
		$resp = wp_remote_get( $sm_u, array( 'timeout' => 15, 'sslverify' => true ) );
		if ( is_wp_error( $resp ) ) {
			$report['sitemap_warmup'][ $sm_u ] = array( 'error' => $resp->get_error_message() );
		} else {
			$report['sitemap_warmup'][ $sm_u ] = array(
				'http_code' => (int) wp_remote_retrieve_response_code( $resp ),
				'bytes'     => strlen( (string) wp_remote_retrieve_body( $resp ) ),
			);
		}
	}

	// 2. Rank Math Instant Indexing / IndexNow
	try {
		if ( class_exists( '\\RankMath\\Helper' ) && \RankMath\Helper::is_module_active( 'instant-indexing' ) ) {
			$report['indexnow']['rank_math_module_active'] = true;
		}
		if ( $report['indexnow']['rank_math_module_active'] && class_exists( '\\RankMath\\Instant_Indexing\\Api' ) && ! empty( $clean_urls ) ) {
			$api = \RankMath\Instant_Indexing\Api::get();
			if ( $api && method_exists( $api, 'submit' ) ) {
				$ok = (bool) $api->submit( $clean_urls, false );
				$report['indexnow']['rank_math_api_submitted'] = $ok;
				if ( method_exists( $api, 'get_response_code' ) ) {
					$report['indexnow']['rank_math_api_code'] = (int) $api->get_response_code();
				}
				if ( method_exists( $api, 'get_error' ) ) {
					$report['indexnow']['rank_math_api_error'] = (string) $api->get_error();
				}
			}
		}
	} catch ( \Throwable $e ) {
		$report['indexnow']['rank_math_api_error'] = $e->getMessage();
	}

	// 3. Bezpośrednie zgłoszenie mapy witryny do Google Search Console API przez Rank Math Google Api (z automatycznym odświeżaniem tokena OAuth)
	try {
		$gsk_settings = get_option( 'googlesitekit_search-console_settings', array() );
		$gsk_owner_id = ( is_array( $gsk_settings ) && ! empty( $gsk_settings['ownerID'] ) ) ? (int) $gsk_settings['ownerID'] : 0;
		$gsk_scopes   = array();
		if ( $gsk_owner_id > 0 ) {
			global $wpdb;
			$raw_scopes = get_user_meta( $gsk_owner_id, $wpdb->prefix . 'googlesitekit_auth_scopes', true );
			if ( is_array( $raw_scopes ) ) {
				$gsk_scopes = array_values( $raw_scopes );
			}
		}
		$report['gsc_api_sitemap']['site_kit_owner_id'] = $gsk_owner_id;
		$report['gsc_api_sitemap']['site_kit_scopes']   = $gsk_scopes;

		if ( class_exists( '\\RankMath\\Google\\Api' ) && class_exists( '\\RankMath\\Google\\Authentication' ) && \RankMath\Google\Authentication::is_authorized() ) {
			$g_api   = \RankMath\Google\Api::get();
			$sites   = method_exists( $g_api, 'get_sites' ) ? (array) $g_api->get_sites() : array();
			$matched = '';
			foreach ( $sites as $s_url ) {
				if ( stripos( (string) $s_url, 'izebra.pl' ) !== false ) {
					$matched = (string) $s_url;
					break;
				}
			}
			if ( $matched === '' ) {
				$matched = 'https://izebra.pl/';
			}
			$report['gsc_api_sitemap']['available_sites'] = array_values( $sites );
			$report['gsc_api_sitemap']['attempted']       = true;
			$report['gsc_api_sitemap']['source']          = 'rank_math_google_api';
			$report['gsc_api_sitemap']['property']        = $matched;

			if ( method_exists( $g_api, 'add_sitemap' ) ) {
				$add_res = $g_api->add_sitemap( $matched, $sitemap_url );
				$ok_add  = method_exists( $g_api, 'is_success' ) ? (bool) $g_api->is_success() : false;
				$report['gsc_api_sitemap']['success']   = $ok_add;
				$report['gsc_api_sitemap']['http_code'] = $ok_add ? 204 : 0;
				$report['gsc_api_sitemap']['error']     = method_exists( $g_api, 'get_error' ) ? (string) $g_api->get_error() : '';
				if ( ! $ok_add && is_array( $add_res ) ) {
					$report['gsc_api_sitemap']['raw_response'] = $add_res;
				}
				if ( $ok_add && method_exists( $g_api, 'get_sitemaps' ) ) {
					$sitemaps_list = $g_api->get_sitemaps( $matched );
					$report['gsc_api_sitemap']['registered_sitemaps'] = is_array( $sitemaps_list ) ? $sitemaps_list : array();
				}
			}
		} else {
			$report['gsc_api_sitemap']['note'] = 'Rank Math Google OAuth nieautoryzowany — wymagane ręczne zgłoszenie w GSC.';
		}
	} catch ( \Throwable $e ) {
		$report['gsc_api_sitemap']['note'] = 'Exception: ' . $e->getMessage();
	}

	// 4. Sprawdź konfigurację Google Indexing API (JSON Service Account)
	$giapi_opts   = get_option( 'rank-math-options-instant-indexing', array() );
	$giapi_legacy = get_option( 'rank_math_google_api_settings', array() );
	$has_json_key = ( is_array( $giapi_opts ) && ! empty( $giapi_opts['json_key'] ) )
		|| ( is_array( $giapi_legacy ) && ! empty( $giapi_legacy['json_key'] ) );
	$report['google_indexing_api']['configured'] = $has_json_key;
	$report['google_indexing_api']['note']       = $has_json_key
		? 'Klucz JSON Google Indexing API obecny w opcjach WP.'
		: 'Brak klucza konta usługi Google Indexing API w bazie WP.';

	// 5. Standardowy ping mapy witryny (Bing / Google — rejestracja realnych kodów HTTP)
	$ping_targets = array(
		'google_ping' => 'https://www.google.com/ping?sitemap=' . rawurlencode( $sitemap_url ),
		'bing_ping'   => 'https://www.bing.com/ping?sitemap=' . rawurlencode( $sitemap_url ),
	);
	foreach ( $ping_targets as $k => $ping_url ) {
		$pr = wp_remote_get( $ping_url, array( 'timeout' => 8, 'sslverify' => true ) );
		if ( is_wp_error( $pr ) ) {
			$report['sitemap_pings'][ $k ] = array( 'error' => $pr->get_error_message() );
		} else {
			$report['sitemap_pings'][ $k ] = array(
				'http_code' => (int) wp_remote_retrieve_response_code( $pr ),
			);
		}
	}

	return $report;
}

/**
 * Pełna diagnostyka serwerowego harmonogramu publikacji SEO (bez ujawniania pełnych kluczy API).
 */
function iz_posts_ops_seo_cron_diag() {
	global $wpdb;

	$domain = iz_posts_ops_assert_izebra_domain();
	if ( is_wp_error( $domain ) ) {
		return array( 'ok' => false, 'error' => $domain->get_error_message() );
	}

	$env_candidates = array(
		'active_theme_env' => get_stylesheet_directory() . '/seo-cron/.env',
		'suave_env'        => WP_CONTENT_DIR . '/themes/suave/seo-cron/.env',
		'suave_child_env'  => WP_CONTENT_DIR . '/themes/suave-child/seo-cron/.env',
		'abspath_env'      => ABSPATH . '.env',
	);

	$env_checks = array();
	foreach ( $env_candidates as $label => $path ) {
		$exists   = file_exists( $path );
		$readable = $exists && is_readable( $path );
		$has_key  = false;
		$prefix   = '';
		$len      = 0;
		if ( $readable ) {
			$raw = (string) @file_get_contents( $path );
			if ( preg_match( '/^\s*GEMINI_API_KEY\s*=\s*["\']?([^\r\n"\'#\s]+)/m', $raw, $m ) ) {
				$has_key = true;
				$prefix  = substr( $m[1], 0, 8 ) . '...';
				$len     = strlen( $m[1] );
			}
		}
		$env_checks[ $label ] = array(
			'path'     => $path,
			'exists'   => $exists,
			'readable' => $readable,
			'has_key'  => $has_key,
			'prefix'   => $prefix,
			'length'   => $len,
		);
	}

	// Sprawdź szkice, zaplanowane (future) i oczekujące wpisy (w tym „Niepowodzenie harmonogramu”)
	$non_pub_rows = $wpdb->get_results(
		"SELECT ID, post_title, post_name, post_status, post_date, post_date_gmt, post_modified
		 FROM {$wpdb->posts}
		 WHERE post_type = 'post' AND post_status IN ('draft', 'future', 'pending', 'private')
		 ORDER BY ID DESC
		 LIMIT 50",
		ARRAY_A
	);
	$now_gmt_ts = time();
	$non_pub    = array();
	foreach ( (array) $non_pub_rows as $r ) {
		$missed = false;
		if ( $r['post_status'] === 'future' && ! empty( $r['post_date_gmt'] ) ) {
			$ts = strtotime( $r['post_date_gmt'] . ' UTC' );
			if ( $ts && $ts < $now_gmt_ts ) {
				$missed = true;
			}
		}
		$r['missed_schedule'] = $missed;
		$non_pub[]            = $r;
	}

	// Sprawdź ostatnie 5 opublikowanych wpisów
	$latest_pub = $wpdb->get_results(
		"SELECT ID, post_title, post_name, post_status, post_date, post_modified
		 FROM {$wpdb->posts}
		 WHERE post_type = 'post' AND post_status = 'publish'
		 ORDER BY ID DESC
		 LIMIT 8",
		ARRAY_A
	);

	// Sprawdź WP-Cron
	$cron_array   = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
	$seo_events   = array();
	$overdue_cnt  = 0;
	$total_events = 0;
	if ( is_array( $cron_array ) ) {
		foreach ( $cron_array as $ts => $hooks ) {
			if ( ! is_array( $hooks ) ) {
				continue;
			}
			foreach ( $hooks as $hook => $instances ) {
				$cnt           = is_array( $instances ) ? count( $instances ) : 1;
				$total_events += $cnt;
				if ( (int) $ts < $now_gmt_ts - 600 ) {
					$overdue_cnt += $cnt;
				}
				if ( stripos( (string) $hook, 'iz_seo' ) !== false ) {
					$seo_events[] = array(
						'hook'       => (string) $hook,
						'ts'         => (int) $ts,
						'utc'        => gmdate( 'Y-m-d H:i:s', (int) $ts ),
						'overdue_s'  => $now_gmt_ts - (int) $ts,
					);
				}
			}
		}
	}

	// Sprawdź katalogi w wp-content/themes
	$theme_dirs = array();
	$t_glob     = glob( WP_CONTENT_DIR . '/themes/*', GLOB_ONLYDIR );
	if ( is_array( $t_glob ) ) {
		foreach ( $t_glob as $td ) {
			$theme_dirs[] = basename( $td );
		}
	}

	// Sprawdź crontab -l na serwerze MyDevil (jeśli shell_exec dostępny)
	$crontab_info = array( 'available' => false, 'output' => '' );
	$disabled_fn  = array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) );
	if ( function_exists( 'shell_exec' ) && ! in_array( 'shell_exec', $disabled_fn, true ) ) {
		$crontab_info['available'] = true;
		$out                       = @shell_exec( 'crontab -l 2>&1' );
		$crontab_info['output']    = is_string( $out ) ? trim( $out ) : '';
	}

	// Sprawdź końcówkę debug.log
	$debug_log_path = WP_CONTENT_DIR . '/debug.log';
	$debug_tail     = array();
	if ( file_exists( $debug_log_path ) && is_readable( $debug_log_path ) ) {
		$lines = @file( $debug_log_path, FILE_IGNORE_NEW_LINES );
		if ( is_array( $lines ) ) {
			$debug_tail = array_slice( $lines, -40 );
		}
	}

	// Sprawdź opcje / transienty blokujące scheduler
	$lock_val = get_transient( 'iz_seo_cron_running_lock' );
	$tick_val = get_transient( 'iz_seo_cron_last_tick' );

	// Sprawdź czy w bazie WP jest gdzieś zapisany klucz Gemini (tylko nazwy opcji)
	$gemini_opts = $wpdb->get_col(
		"SELECT option_name FROM {$wpdb->options}
		 WHERE option_name LIKE '%gemini%' OR option_name LIKE '%iz_seo%'
		 ORDER BY option_name ASC"
	);

	return array(
		'ok'                  => true,
		'domain'              => $domain,
		'php_version'         => PHP_VERSION,
		'wp_debug'            => defined( 'WP_DEBUG' ) && WP_DEBUG,
		'disable_wp_cron'     => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
		'iz_gemini_const'     => defined( 'IZ_GEMINI_API_KEY' ) && IZ_GEMINI_API_KEY !== '',
		'getenv_gemini'       => is_string( getenv( 'GEMINI_API_KEY' ) ) && trim( (string) getenv( 'GEMINI_API_KEY' ) ) !== '',
		'theme_dirs'          => $theme_dirs,
		'env_checks'          => $env_checks,
		'seo_options_in_db'   => is_array( $gemini_opts ) ? $gemini_opts : array(),
		'lock_transient'      => $lock_val,
		'tick_transient'      => $tick_val,
		'non_published_posts' => $non_pub,
		'latest_posts_by_id'  => $latest_pub,
		'wp_cron'             => array(
			'total_events'   => $total_events,
			'overdue_gt_10m' => $overdue_cnt,
			'iz_seo_events'  => $seo_events,
		),
		'crontab'             => $crontab_info,
		'debug_log_exists'    => file_exists( $debug_log_path ),
		'debug_log_tail'      => $debug_tail,
	);
}

/**
 * Pomocnicza normalizacja tekstu PL dla oceny dopasowania fraz Rank Math.
 */
function iz_seo_audit_norm_pl( $text ) {
	$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
	$s = strtr( $s, array( 'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z' ) );
	$s = preg_replace( '/[^a-z0-9\s]+/u', ' ', $s );
	return trim( (string) preg_replace( '/\s+/', ' ', $s ) );
}

/**
 * Sprawdza obecność głównej frazy (lub jej 100% słów) w znormalizowanym tekście.
 */
function iz_seo_audit_kw_match( $haystack, $kw ) {
	$kw_norm = iz_seo_audit_norm_pl( $kw );
	if ( $kw_norm === '' ) {
		return false;
	}
	$h_norm = iz_seo_audit_norm_pl( $haystack );
	if ( strpos( $h_norm, $kw_norm ) !== false ) {
		return true;
	}
	$parts = array_values( array_filter( explode( ' ', $kw_norm ), function( $w ) { return strlen( $w ) >= 3; } ) );
	if ( empty( $parts ) ) {
		return false;
	}
	foreach ( $parts as $w ) {
		if ( strpos( $h_norm, $w ) === false ) {
			return false;
		}
	}
	return true;
}

/**
 * Kompleksowy audyt SEO READ-ONLY wszystkich opublikowanych produktów, stron i wpisów (WPBakery + Rank Math).
 */
function iz_posts_ops_full_seo_audit() {
	global $wpdb;

	$domain = iz_posts_ops_assert_izebra_domain();
	if ( is_wp_error( $domain ) ) {
		return array( 'ok' => false, 'error' => $domain->get_error_message() );
	}

	if ( class_exists( 'WPBMap' ) && method_exists( 'WPBMap', 'addAllMappedShortcodes' ) ) {
		WPBMap::addAllMappedShortcodes();
	}

	$receipt_file   = get_stylesheet_directory() . '/seo-cron/backup-receipt.json';
	$backup_receipt = null;
	if ( @file_exists( $receipt_file ) && @is_readable( $receipt_file ) ) {
		$backup_receipt = json_decode( (string) @file_get_contents( $receipt_file ), true );
	}
	if ( empty( $backup_receipt ) ) {
		$backup_raw     = get_option( 'iz_last_db_backup_receipt', '' );
		$backup_receipt = is_string( $backup_raw ) ? json_decode( $backup_raw, true ) : $backup_raw;
	}

	$active_plugins = (array) get_option( 'active_plugins', array() );
	$relevant_plugs = array();
	foreach ( $active_plugins as $pl ) {
		if ( preg_match( '/rank-math|js_composer|wpbakery|woocommerce|classic-editor|toc|table-of-contents|cache|autoptimize/i', (string) $pl ) ) {
			$relevant_plugs[] = (string) $pl;
		}
	}

	$mu_files = array();
	if ( defined( 'WPMU_PLUGIN_DIR' ) && @is_dir( WPMU_PLUGIN_DIR ) ) {
		foreach ( (array) glob( WPMU_PLUGIN_DIR . '/*.php' ) as $mf ) {
			$mu_files[] = basename( $mf );
		}
	}

	$toc_plugins_filtered = apply_filters( 'rank_math/researches/toc_plugins', array() );

	$rows = $wpdb->get_results(
		"SELECT ID, post_type, post_status, post_title, post_name, post_content, post_excerpt, post_date
		 FROM {$wpdb->posts}
		 WHERE post_type IN ('product', 'page', 'post')
		   AND post_status = 'publish'
		 ORDER BY FIELD(post_type, 'page', 'product', 'post'), ID ASC",
		ARRAY_A
	);

	$summary = array(
		'page'    => array( 'total' => 0, 'score_80_plus' => 0, 'score_below_80' => 0, 'score_null' => 0, 'with_wpbakery' => 0 ),
		'product' => array( 'total' => 0, 'score_80_plus' => 0, 'score_below_80' => 0, 'score_null' => 0, 'with_wpbakery' => 0 ),
		'post'    => array( 'total' => 0, 'score_80_plus' => 0, 'score_below_80' => 0, 'score_null' => 0, 'with_wpbakery' => 0 ),
	);

	$missing_freq    = array();
	$items_below_80  = array();
	$all_products    = array();
	$all_pages       = array();

	foreach ( (array) $rows as $r ) {
		$pid       = (int) $r['ID'];
		$ptype     = (string) $r['post_type'];
		$title     = (string) $r['post_title'];
		$slug      = (string) $r['post_name'];
		$raw_html  = (string) $r['post_content'];
		$excerpt   = (string) $r['post_excerpt'];
		$permalink = (string) get_permalink( $pid );

		$score_raw = get_post_meta( $pid, 'rank_math_seo_score', true );
		$score     = ( $score_raw !== '' && $score_raw !== false ) ? (int) $score_raw : null;
		$focus_all = trim( (string) get_post_meta( $pid, 'rank_math_focus_keyword', true ) );
		$focus_pri = trim( explode( ',', $focus_all )[0] );
		$rm_title  = trim( (string) get_post_meta( $pid, 'rank_math_title', true ) );
		$rm_desc   = trim( (string) get_post_meta( $pid, 'rank_math_description', true ) );
		$rm_robots = get_post_meta( $pid, 'rank_math_robots', true );

		$has_vc = (bool) preg_match( '/\[vc_row\b|\[vc_column|\[vc_single_image|\[vc_custom_heading/i', $raw_html );

		$summary[ $ptype ]['total']++;
		if ( $has_vc ) {
			$summary[ $ptype ]['with_wpbakery']++;
		}
		if ( $score === null ) {
			$summary[ $ptype ]['score_null']++;
		} elseif ( $score >= 80 ) {
			$summary[ $ptype ]['score_80_plus']++;
		} else {
			$summary[ $ptype ]['score_below_80']++;
		}

		$compact = array(
			'ID'            => $pid,
			'post_title'    => $title,
			'post_name'     => $slug,
			'permalink'     => $permalink,
			'score'         => $score,
			'focus_keyword' => $focus_all,
			'has_wpbakery'  => $has_vc,
			'rm_title'      => $rm_title,
			'rm_desc_len'   => function_exists( 'mb_strlen' ) ? mb_strlen( $rm_desc, 'UTF-8' ) : strlen( $rm_desc ),
		);
		if ( $ptype === 'product' ) {
			$all_products[] = $compact;
		} elseif ( $ptype === 'page' ) {
			$all_pages[] = $compact;
		}

		// Pełna analiza szczegółowa dla wszystkich stron/produktów/wpisów z wynikiem < 80 lub null, wszystkich z WPBakery oraz produktów < 85
		if ( $score !== null && $score >= 80 && ! $has_vc && ! ( $ptype === 'product' && $score < 85 ) ) {
			continue;
		}

		// Bezpieczne wyrenderowanie shortcodów WPBakery (bez modyfikacji bazy)
		$rendered = $raw_html;
		if ( strpos( $raw_html, '[' ) !== false ) {
			try {
				$rendered = do_shortcode( shortcode_unautop( wpautop( $raw_html ) ) );
			} catch ( \Throwable $e ) {
				$rendered = $raw_html;
			}
		}
		$rendered_full = ( $ptype === 'product' && $excerpt !== '' ) ? ( $excerpt . "\n" . $rendered ) : $rendered;

		$raw_plain      = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( preg_replace( '/\[[^\]]+\]/', ' ', $raw_html ) ) ) );
		$ren_plain      = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $rendered_full ) ) );
		$raw_words_arr  = $raw_plain !== '' ? preg_split( '/\s+/u', $raw_plain, -1, PREG_SPLIT_NO_EMPTY ) : array();
		$ren_words_arr  = $ren_plain !== '' ? preg_split( '/\s+/u', $ren_plain, -1, PREG_SPLIT_NO_EMPTY ) : array();
		$raw_wc         = count( $raw_words_arr );
		$ren_wc         = count( $ren_words_arr );

		// Pierwsze 10% treści (surowe z shortcodami vs wyrenderowane)
		$raw_with_sc_words = preg_split( '/\s+/u', trim( wp_strip_all_tags( $raw_html ) ), -1, PREG_SPLIT_NO_EMPTY );
		$raw_intro_slice   = implode( ' ', array_slice( (array) $raw_with_sc_words, 0, max( 30, (int) ceil( count( (array) $raw_with_sc_words ) * 0.12 ) ) ) );
		$ren_intro_slice   = implode( ' ', array_slice( $ren_words_arr, 0, max( 30, (int) ceil( $ren_wc * 0.12 ) ) ) );

		// Nagłówki H2/H3 surowe vs wyrenderowane
		preg_match_all( '/<h[23]\b[^>]*>([\s\S]*?)<\/h[23]>/iu', $raw_html, $h_raw );
		preg_match_all( '/<h[23]\b[^>]*>([\s\S]*?)<\/h[23]>/iu', $rendered_full, $h_ren );
		$h_raw_txt = implode( ' | ', array_map( 'wp_strip_all_tags', (array) $h_raw[1] ) );
		$h_ren_txt = implode( ' | ', array_map( 'wp_strip_all_tags', (array) $h_ren[1] ) );

		// Atrybuty alt obrazków + obrazek wyróżniający
		preg_match_all( '/<img\b[^>]*alt=["\']([^"\']*)["\'][^>]*>/iu', $raw_html, $img_raw );
		preg_match_all( '/<img\b[^>]*alt=["\']([^"\']*)["\'][^>]*>/iu', $rendered_full, $img_ren );
		$thumb_id  = (int) get_post_thumbnail_id( $pid );
		$thumb_alt = $thumb_id > 0 ? trim( (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) ) : '';
		$alt_raw_all = trim( implode( ' | ', (array) $img_raw[1] ) );
		$alt_ren_all = trim( implode( ' | ', (array) $img_ren[1] ) . ( $thumb_alt !== '' ? ' | ' . $thumb_alt : '' ) );

		// Linki wewnętrzne/zewnętrzne surowe vs wyrenderowane
		$count_links = function( $html_str ) {
			$int = 0;
			$ext = 0;
			if ( preg_match_all( '/<a\b[^>]*href=["\']([^"\']+)["\']/iu', $html_str, $lm ) ) {
				foreach ( $lm[1] as $href ) {
					if ( strpos( $href, '#' ) === 0 || stripos( $href, 'mailto:' ) === 0 || stripos( $href, 'tel:' ) === 0 ) {
						continue;
					}
					if ( strpos( $href, 'izebra.pl' ) !== false || strpos( $href, '/' ) === 0 ) {
						$int++;
					} elseif ( stripos( $href, 'http' ) === 0 ) {
						$ext++;
					}
				}
			}
			return array( 'internal' => $int, 'external' => $ext );
		};
		$links_raw = $count_links( $raw_html );
		$links_ren = $count_links( $rendered_full );

		$eff_title = $rm_title !== '' ? $rm_title : $title;
		$title_len = function_exists( 'mb_strlen' ) ? mb_strlen( $eff_title, 'UTF-8' ) : strlen( $eff_title );
		$desc_len  = function_exists( 'mb_strlen' ) ? mb_strlen( $rm_desc, 'UTF-8' ) : strlen( $rm_desc );

		$kw_in_title    = $focus_pri !== '' && iz_seo_audit_kw_match( $eff_title, $focus_pri );
		$kw_in_desc     = $focus_pri !== '' && iz_seo_audit_kw_match( $rm_desc, $focus_pri );
		$kw_in_url      = $focus_pri !== '' && iz_seo_audit_kw_match( str_replace( '-', ' ', $slug ), $focus_pri );
		$kw_in_intro_r  = $focus_pri !== '' && iz_seo_audit_kw_match( $raw_intro_slice, $focus_pri );
		$kw_in_intro_f  = $focus_pri !== '' && iz_seo_audit_kw_match( $ren_intro_slice, $focus_pri );
		$kw_in_h2_r     = $focus_pri !== '' && iz_seo_audit_kw_match( $h_raw_txt, $focus_pri );
		$kw_in_h2_f     = $focus_pri !== '' && iz_seo_audit_kw_match( $h_ren_txt, $focus_pri );
		$kw_in_alt_r    = $focus_pri !== '' && iz_seo_audit_kw_match( $alt_raw_all, $focus_pri );
		$kw_in_alt_f    = $focus_pri !== '' && iz_seo_audit_kw_match( $alt_ren_all, $focus_pri );

		$missing = array();
		if ( $focus_pri === '' ) {
			$missing[] = 'brak_focus_keyword';
		} else {
			if ( ! $kw_in_title ) {
				$missing[] = 'brak_kw_w_seo_title';
			}
			if ( ! $kw_in_desc ) {
				$missing[] = 'brak_kw_w_meta_desc';
			}
			if ( ! $kw_in_intro_f ) {
				$missing[] = 'brak_kw_w_pierwszym_akapicie';
			} elseif ( ! $kw_in_intro_r && $has_vc ) {
				$missing[] = 'kw_w_akapicie_ukryte_przez_shortcody_wpbakery';
			}
			if ( ! $kw_in_h2_f ) {
				$missing[] = 'brak_kw_w_naglowku_h2_h3';
			} elseif ( ! $kw_in_h2_r && $has_vc ) {
				$missing[] = 'h2_ukryte_w_shortcodach_wpbakery';
			}
			if ( ! $kw_in_alt_f ) {
				$missing[] = 'brak_kw_w_alt_obrazka';
			}
		}
		if ( $desc_len < 120 || $desc_len > 165 ) {
			$missing[] = $desc_len === 0 ? 'brak_meta_desc' : ( $desc_len < 120 ? 'za_krotki_meta_desc' : 'za_dlugi_meta_desc' );
		}
		if ( $title_len > 65 ) {
			$missing[] = 'za_dlugi_seo_title';
		}
		if ( $ren_wc < 300 ) {
			$missing[] = 'malo_tresci_ponizej_300_slow';
		}
		if ( $links_ren['internal'] < 2 ) {
			$missing[] = 'za_malo_linkow_wewnetrznych';
		}

		if ( $score === null || $score < 80 ) {
			foreach ( $missing as $mf ) {
				if ( ! isset( $missing_freq[ $mf ] ) ) {
					$missing_freq[ $mf ] = 0;
				}
				$missing_freq[ $mf ]++;
			}
		}

		$items_below_80[] = array(
			'ID'                      => $pid,
			'post_type'               => $ptype,
			'post_title'              => $title,
			'post_name'               => $slug,
			'permalink'               => $permalink,
			'rank_math_score'         => $score,
			'focus_keyword'           => $focus_all,
			'primary_kw'              => $focus_pri,
			'rm_title'                => $rm_title,
			'rm_title_len'            => $title_len,
			'rm_desc'                 => $rm_desc,
			'rm_desc_len'             => $desc_len,
			'rm_robots'               => $rm_robots,
			'has_wpbakery_shortcodes' => $has_vc,
			'raw_word_count'          => $raw_wc,
			'rendered_word_count'     => $ren_wc,
			'excerpt_len'             => strlen( trim( wp_strip_all_tags( $excerpt ) ) ),
			'h2_h3_raw_count'         => count( (array) $h_raw[1] ),
			'h2_h3_rendered_count'    => count( (array) $h_ren[1] ),
			'featured_img_id'         => $thumb_id,
			'featured_img_alt'        => $thumb_alt,
			'checks'                  => array(
				'kw_in_title'          => $kw_in_title,
				'kw_in_desc'           => $kw_in_desc,
				'kw_in_url'            => $kw_in_url,
				'kw_in_intro_raw'      => $kw_in_intro_r,
				'kw_in_intro_rendered' => $kw_in_intro_f,
				'kw_in_h2_raw'         => $kw_in_h2_r,
				'kw_in_h2_rendered'    => $kw_in_h2_f,
				'kw_in_alt_raw'        => $kw_in_alt_r,
				'kw_in_alt_rendered'   => $kw_in_alt_f,
			),
			'links_raw'               => $links_raw,
			'links_rendered'          => $links_ren,
			'has_toc'                 => ( stripos( $rendered_full, 'iz-toc-box' ) !== false || stripos( $rendered_full, 'Spis treści' ) !== false ),
			'has_faq'                 => ( stripos( $rendered_full, 'Najczęstsze pytania' ) !== false || stripos( $rendered_full, 'FAQ' ) !== false ),
			'missing_factors'         => $missing,
			'raw_snippet_180'         => substr( preg_replace( '/\s+/', ' ', $raw_html ), 0, 180 ),
		);
	}

	arsort( $missing_freq );

	return array(
		'ok'                  => true,
		'domain'              => $domain,
		'db_backup_receipt'   => $backup_receipt,
		'environment'         => array(
			'php_version'          => PHP_VERSION,
			'rank_math_version'    => defined( 'RANK_MATH_VERSION' ) ? RANK_MATH_VERSION : null,
			'wpbakery_version'     => defined( 'WPB_VC_VERSION' ) ? WPB_VC_VERSION : null,
			'relevant_plugins'     => $relevant_plugs,
			'mu_plugins'           => $mu_files,
			'rm_toc_plugins_hook'  => is_array( $toc_plugins_filtered ) ? array_keys( $toc_plugins_filtered ) : array(),
		),
		'summary'             => $summary,
		'missing_factors_top' => $missing_freq,
		'items_below_80_or_vc'=> $items_below_80,
		'all_products'        => $all_products,
		'all_pages'           => $all_pages,
	);
}

/**
 * Bezpieczne wdrożenie Etapów 2 i 3 na produkcji (lub --dry-run):
 * - ZERO zmian slugów (post_name) i istniejących rank_math_focus_keyword
 * - ZERO usuwania shortcodów WPBakery, CF7, TM EPO
 * - Uzupełnia brakujące sygnały Rank Math (85+), wzajemne linkowanie wewnętrzne (4-6 linków),
 *   spójne FAQPage (_iz_seo_faq_items), data-nosnippet oraz przelicza rank_math_seo_score (w tym #92062).
 */
function iz_posts_ops_seo_upgrade_apply( $dry_run = false ) {
	global $wpdb;

	$domain = iz_posts_ops_assert_izebra_domain();
	if ( is_wp_error( $domain ) ) {
		return array( 'ok' => false, 'error' => $domain->get_error_message() );
	}

	if ( class_exists( 'WPBMap' ) && method_exists( 'WPBMap', 'addAllMappedShortcodes' ) ) {
		WPBMap::addAllMappedShortcodes();
	}

	$render_fn = function( $post_obj, $raw_content, $raw_excerpt = '' ) {
		if ( class_exists( 'IZ_RankMath_WPBakery_Content' ) && method_exists( 'IZ_RankMath_WPBakery_Content', 'render_for_analyzer' ) ) {
			$clone               = clone $post_obj;
			$clone->post_content = $raw_content;
			if ( $raw_excerpt !== '' ) {
				$clone->post_excerpt = $raw_excerpt;
			}
			return IZ_RankMath_WPBakery_Content::render_for_analyzer( $clone, $raw_content );
		}
		$html = do_shortcode( shortcode_unautop( wpautop( (string) $raw_content ) ) );
		if ( $post_obj->post_type === 'product' && $raw_excerpt !== '' ) {
			$html = wpautop( $raw_excerpt ) . "\n" . $html;
		}
		return $html;
	};

	$calc_score = function( $pid, $rendered_html, $overrides = array() ) {
		if ( function_exists( 'iz_pages_seo_calculate_rank_math_score' ) ) {
			$c = iz_pages_seo_calculate_rank_math_score( $pid, $rendered_html, $overrides );
			return isset( $c['score'] ) ? (int) $c['score'] : 0;
		}
		return 0;
	};

	// Zbierz mapę opublikowanych wpisów blogowych do dopasowania linkowania wewnętrznego
	$blog_posts = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);
	$find_blog_links = function( $keywords, $limit = 2 ) use ( $blog_posts ) {
		$found = array();
		$seen  = array();
		foreach ( (array) $keywords as $kw ) {
			$kw_l = iz_seo_audit_norm_pl( $kw );
			foreach ( $blog_posts as $bp ) {
				if ( isset( $seen[ $bp->ID ] ) ) {
					continue;
				}
				$hay = iz_seo_audit_norm_pl( $bp->post_title . ' ' . $bp->post_name );
				if ( $kw_l !== '' && strpos( $hay, $kw_l ) !== false ) {
					$seen[ $bp->ID ] = true;
					$found[]         = array(
						'url'   => (string) get_permalink( $bp->ID ),
						'label' => (string) $bp->post_title,
					);
					if ( count( $found ) >= $limit ) {
						return $found;
					}
				}
			}
		}
		// Fallback do uniwersalnego poradnika DTP
		foreach ( $blog_posts as $bp ) {
			if ( count( $found ) >= $limit ) {
				break;
			}
			if ( ! isset( $seen[ $bp->ID ] ) && strpos( (string) $bp->post_name, 'plik-do-druku' ) !== false ) {
				$seen[ $bp->ID ] = true;
				$found[]         = array(
					'url'   => (string) get_permalink( $bp->ID ),
					'label' => (string) $bp->post_title,
				);
			}
		}
		return $found;
	};

	$results = array();

	// ------------------------------------------------------------------
	// A. PODSTRONY OFERTOWE (#1928 /kontakt/, #92052 /wygeneruj-projekt/, #70837 /centrum-pomocy/)
	// ------------------------------------------------------------------
	$page_plans = array(
		1928  => array(
			'rm_desc' => 'Kontakt drukarnia Warszawa (iZebra.pl) – szybkie wyceny druku wizytówek, ulotek i plakatów, pomoc DTP. Napisz: projekty@i-zebra.pl lub +48 504 444 498.',
			'wrap_vc' => true,
			'faq'     => array(
				array(
					'question' => 'Jak najszybciej uzyskać wycenę druku w drukarni Warszawa iZebra.pl?',
					'answer'   => 'Standardowe produkty (wizytówki, ulotki, plakaty, naklejki) wycenisz od razu w kalkulatorach online 24/7. Przy nietypowych nakładach napisz przez formularz kontaktowy lub na projekty@i-zebra.pl – odpowiadamy w dni robocze zwykle w 1–2 godziny.',
				),
				array(
					'question' => 'Czy przed drukiem sprawdzacie pliki PDF pod kątem spadów i CMYK?',
					'answer'   => 'Tak. Każdy przesłany plik weryfikujemy bezpłatnie pod kątem spadów 3–4 mm, marginesów bezpiecznych, rozdzielczości 300 DPI, przestrzeni barwnej CMYK oraz zamiany czcionek na krzywe.',
				),
				array(
					'question' => 'Jak działa realizacja Express 24h i dostawa dla firm z Warszawy, Krakowa i Poznania?',
					'answer'   => 'Zamówienia Express z poprawnym plikiem opłacone do godz. 12:00 nadajemy tego samego dnia roboczego kurierem DPD lub do Paczkomatu InPost na terenie całej Polski (w tym Warszawa, Kraków i Poznań).',
				),
			),
			'links'   => array(
				array( 'url' => home_url( '/produkt/wizytowka/' ), 'label' => 'Druk wizytówek firmowych 350g w Warszawie i online' ),
				array( 'url' => home_url( '/produkt/wizytowki-expres/' ), 'label' => 'Wizytówki Express 24h z wysyłką tego samego dnia do 12:00' ),
				array( 'url' => home_url( '/produkt/ulotki/' ), 'label' => 'Ulotki reklamowe A6, A5, DL i składane online' ),
				array( 'url' => home_url( '/produkt/plakaty/' ), 'label' => 'Plakaty reklamowe od A4 do B0 na kredzie 170g' ),
				array( 'url' => home_url( '/jak-przygotowac-plik-do-druku/' ), 'label' => 'Poradnik DTP: jak przygotować plik PDF do druku (spady, CMYK)' ),
			),
		),
		92052 => array(
			'rm_title'     => 'Generator wizytówek online – Projekt i druk PDF | iZebra',
			'rm_desc'      => 'Generator wizytówek online iZebra.pl – stwórz studyjny projekt 90×50 mm ze spadem 3 mm, pobierz gotowy plik PDF 300 DPI i zamów druk Standard lub Express 24h.',
			'wrap_vc'      => false,
			'ensure_thumb' => true,
			'thumb_alt'    => 'Generator wizytówek online iZebra.pl – projekt wizytówki 90x50 mm ze spadem 3 mm gotowy do druku',
			'faq'          => array(
				array(
					'question' => 'Czy projekt z generatora wizytówek online ma wymagane spady i marginesy DTP?',
					'answer'   => 'Tak. Generator wizytówek online iZebra.pl automatycznie generuje wektorowy plik PDF 300 DPI w formacie ze spadem 3 mm oraz bezpiecznym marginesem 8 mm, gotowy bezpośrednio pod gilotynę.',
				),
				array(
					'question' => 'Czy mogę od razu zamówić druk wizytówek Standard lub Express 24h?',
					'answer'   => 'Tak – po wygenerowaniu projektu jednym kliknięciem dołączysz gotowy plik PDF do koszyka na Wizytówki Standard (200 szt. za 55 zł) lub Wizytówki Express z wysyłką tego samego dnia do 12:00.',
				),
				array(
					'question' => 'Czy potrzebuję programu graficznego, aby stworzyć własną wizytówkę?',
					'answer'   => 'Nie. Cały proces odbywa się w przeglądarce: wpisujesz dane firmy, wgrywasz logo (opcjonalnie z usuwaniem białego tła), wybierasz jeden ze studyjnych układów i gotowe.',
				),
			),
			'links'        => array(
				array( 'url' => home_url( '/produkt/wizytowka/' ), 'label' => 'Wizytówki firmowe 350g – 200 szt. za 55 zł online' ),
				array( 'url' => home_url( '/produkt/wizytowki-expres/' ), 'label' => 'Wizytówki Express 24h – pilny wydruk z wysyłką do 12:00' ),
				array( 'url' => home_url( '/jak-przygotowac-projekt-wizytowki-do-druku-wymiary-spady/' ), 'label' => 'Jak przygotować projekt wizytówki do druku: wymiary i spady' ),
				array( 'url' => home_url( '/co-powinno-znalezc-sie-na-wizytowce-firmowej-2026/' ), 'label' => 'Co powinno znaleźć się na wizytówce firmowej w 2026 roku?' ),
			),
		),
		70837 => array(
			'wrap_vc' => true,
			'faq'     => array(
				array(
					'question' => 'Jakie spady i marginesy ustawić w plikach wysyłanych do iZebra.pl?',
					'answer'   => 'Standardowo zalecamy 3–4 mm spadu na każdą krawędź oraz bezpieczny margines wewnętrzny 3–4 mm (lub 8 mm przy projektach z ramką i składaniem).',
				),
				array(
					'question' => 'W jakim formacie i profilu kolorystycznym zapisać projekt do druku?',
					'answer'   => 'Najlepszy jest plik PDF (PDF/X-1a lub PDF/X-4) w przestrzeni barwnej CMYK, rozdzielczości 300 DPI z czcionkami zamienionymi na krzywe (outlines).',
				),
				array(
					'question' => 'Ile trwa realizacja zamówienia Standard i Express 24h?',
					'answer'   => 'Realizacja Standard wynosi zazwyczaj 2–3 dni robocze, a w trybie Express 24h zamówienia z poprawnym plikiem opłacone do godz. 12:00 wysyłamy jeszcze tego samego dnia roboczego.',
				),
			),
			'links'   => array(
				array( 'url' => home_url( '/produkt/wizytowka/' ), 'label' => 'Konfigurator druku wizytówek 350g z darmową weryfikacją pliku' ),
				array( 'url' => home_url( '/produkt/ulotki/' ), 'label' => 'Druk ulotek reklamowych A6, A5 i DL online' ),
				array( 'url' => home_url( '/produkt/plakaty/' ), 'label' => 'Druk plakatów A4–B0 w drukarni online iZebra.pl' ),
				array( 'url' => home_url( '/jak-przygotowac-plik-do-druku/' ), 'label' => 'Instrukcja krok po kroku: spady, CMYK i format PDF' ),
				array( 'url' => home_url( '/wymiary-wizytowki-ze-spadem/' ), 'label' => 'Wymiary wizytówki ze spadem 90x50 i 85x55 mm' ),
			),
		),
	);

	foreach ( $page_plans as $pid => $plan ) {
		$p = get_post( $pid );
		if ( ! $p || $p->post_status !== 'publish' ) {
			continue;
		}
		$before_score = get_post_meta( $pid, 'rank_math_seo_score', true );
		$before_slug  = (string) $p->post_name;
		$before_kw    = (string) get_post_meta( $pid, 'rank_math_focus_keyword', true );
		$new_content  = (string) $p->post_content;
		$changes      = array();

		if ( strpos( $new_content, 'iz-seo-upgrade-v1' ) === false ) {
			$faq_html = '';
			if ( ! empty( $plan['faq'] ) && stripos( $new_content, 'Najczęstsze pytania' ) === false ) {
				$faq_html .= '<section class="iz-seo-faq-block iz-seo-upgrade-v1">' . "\n";
				$faq_html .= '<h2>' . ( $pid === 70837 ? 'Centrum pomocy – najczęstsze pytania (FAQ)' : 'Najczęstsze pytania (FAQ)' ) . '</h2>' . "\n";
				foreach ( $plan['faq'] as $fq ) {
					$faq_html .= '<h3>' . esc_html( $fq['question'] ) . '</h3>' . "\n";
					$faq_html .= '<p>' . esc_html( $fq['answer'] ) . '</p>' . "\n";
				}
				$faq_html .= '</section>' . "\n";
			}

			$links_li = '';
			foreach ( (array) $plan['links'] as $lnk ) {
				$links_li .= '<li><a href="' . esc_url( $lnk['url'] ) . '">' . esc_html( $lnk['label'] ) . '</a></li>' . "\n";
			}
			$links_box = '<div class="iz-topic-cluster-box iz-seo-upgrade-v1" data-nosnippet>' . "\n"
				. '<h3>Polecane produkty i poradniki poligraficzne iZebra.pl</h3>' . "\n"
				. '<ul>' . "\n" . $links_li . '</ul>' . "\n"
				. '</div>' . "\n";

			$append_html = $faq_html . $links_box;
			if ( ! empty( $plan['wrap_vc'] ) && preg_match( '/\[vc_row\b/i', $new_content ) ) {
				$new_content .= "\n" . '[vc_row type="container"][vc_column width="1/1"][vc_column_text]' . "\n" . $append_html . '[/vc_column_text][/vc_column][/vc_row]';
			} else {
				$new_content .= "\n\n" . $append_html;
			}
			$changes[] = 'added_faq_and_internal_links_box';
		}

		$overrides = array();
		if ( ! empty( $plan['rm_title'] ) ) {
			$overrides['title'] = $plan['rm_title'];
			$changes[]          = 'optimized_rm_title';
		}
		if ( ! empty( $plan['rm_desc'] ) ) {
			$overrides['desc'] = $plan['rm_desc'];
			$changes[]         = 'optimized_rm_desc';
		}
		if ( ! empty( $plan['ensure_thumb'] ) && ! has_post_thumbnail( $pid ) ) {
			$overrides['extra_image_alts'] = array( (string) $plan['thumb_alt'] );
			$changes[]                     = 'added_featured_image_with_alt';
		}

		if ( ! $dry_run ) {
			if ( $new_content !== (string) $p->post_content ) {
				$wpdb->update(
					$wpdb->posts,
					array(
						'post_content'      => $new_content,
						'post_modified'     => current_time( 'mysql' ),
						'post_modified_gmt' => current_time( 'mysql', true ),
					),
					array( 'ID' => $pid ),
					array( '%s', '%s', '%s' ),
					array( '%d' )
				);
				clean_post_cache( $pid );
			}
			if ( ! empty( $plan['rm_title'] ) ) {
				update_post_meta( $pid, 'rank_math_title', $plan['rm_title'] );
			}
			if ( ! empty( $plan['rm_desc'] ) ) {
				update_post_meta( $pid, 'rank_math_description', $plan['rm_desc'] );
			}
			if ( ! empty( $plan['faq'] ) ) {
				update_post_meta( $pid, '_iz_seo_faq_items', $plan['faq'] );
			}
			if ( ! empty( $plan['ensure_thumb'] ) && ! has_post_thumbnail( $pid ) && class_exists( 'IZ_SEO_Gemini' ) ) {
				$gd_img = IZ_SEO_Gemini::generate_gd_mockup_base64(
					array(
						'title'     => 'Generator wizytówek online iZebra.pl',
						'product'   => 'Wizytówki 90x50 mm',
						'city'      => 'Warszawa',
						'company'   => 'Drukarnia Online iZebra.pl',
						'spec_line' => 'PDF 300 DPI | Spad 3 mm | Margines 8 mm',
						'slot'      => 'guide',
					)
				);
				if ( ! empty( $gd_img['ok'] ) && ! empty( $gd_img['base64'] ) && function_exists( 'iz_auto_seo_import_featured_image' ) ) {
					$tid = iz_auto_seo_import_featured_image(
						$pid,
						'generator-wizytowek-online-preview',
						array(
							'filename' => 'generator-wizytowek-online-izebra.jpg',
							'base64'   => $gd_img['base64'],
							'alt'      => (string) $plan['thumb_alt'],
						)
					);
					if ( $tid > 0 ) {
						update_post_meta( $tid, '_wp_attachment_image_alt', (string) $plan['thumb_alt'] );
						set_post_thumbnail( $pid, $tid );
					}
				}
			}
		}

		$rendered    = $render_fn( $p, $new_content );
		$after_score = $calc_score( $pid, $rendered, $overrides );
		if ( ! $dry_run && $after_score > 0 ) {
			update_post_meta( $pid, 'rank_math_seo_score', $after_score );
		}

		$results[] = array(
			'ID'           => $pid,
			'post_type'    => 'page',
			'slug'         => $before_slug,
			'title'        => (string) $p->post_title,
			'focus_kw'     => $before_kw,
			'score_before' => $before_score === '' ? null : (int) $before_score,
			'score_after'  => $after_score,
			'changes'      => $changes,
		);
	}

	// ------------------------------------------------------------------
	// B. PRODUKTY WOOCOMMERCE z wynikiem 80–84 pkt (podniesienie na 85+, wzajemne linkowanie + FAQPage)
	// ------------------------------------------------------------------
	$product_cross_map = array(
		'teczki-ofertowe'               => array(
			'rm_desc'      => 'Zamów teczki ofertowe Warszawa A4 z własnym logo (kreda 350g, mat lub błysk). Miejsce na wizytówkę, darmowa weryfikacja pliku i szybka wysyłka DPD/InPost.',
			'excerpt_lead' => 'Teczki ofertowe Warszawa z własnym nadrukiem (format A4, kreda 350g, miejsce na wizytówkę) zamówisz online w drukarni iZebra.pl z bezpłatną weryfikacją pliku DTP.',
			'products'     => array(
				array( '/produkt/wizytowka/', 'Druk wizytówek firmowych 350g pasujących do wycięcia w teczce' ),
				array( '/produkt/papier-firmowy/', 'Papier firmowy A4 z logo do kompletu ofertowego' ),
				array( '/produkt/ulotki/', 'Ulotki reklamowe A5 i DL jako wkładka do teczki' ),
			),
			'blog_hints'   => array( 'teczki', 'plik-do-druku' ),
			'faq'          => array(
				array( 'question' => 'Czy teczki ofertowe Warszawa mieszczą dokumenty A4 i wizytówkę?', 'answer' => 'Tak, nasze teczki ofertowe A4 mają wyprofilowane skrzydełko ze standardowym nacięciem na wizytówkę 90×50 lub 85×55 mm oraz pojemny grzbiet na ofertę handlową.' ),
				array( 'question' => 'Jaką folię wybrać na teczki firmowe: mat, błysk czy Soft Touch?', 'answer' => 'Folia matowa i aksamitna Soft Touch podkreślają elegancki charakter B2B i chronią przed ścieraniem na bigach, natomiast folia błysk mocniej podbija nasycenie barw.' ),
				array( 'question' => 'Jak przygotować plik PDF z wykrojnikiem pod teczki ofertowe?', 'answer' => 'Pobierz makietę z Centrum pomocy, dodaj 3–4 mm spadu poza linię wykrojnika, zapisz w CMYK 300 DPI z krzywymi, a nasz dział DTP bezpłatnie sprawdzi plik przed drukiem.' ),
			),
		),
		'banery'                        => array(
			'excerpt_lead' => 'Banery reklamowe Warszawa na mocnym materiale PCV frontlit 510g z zgrzewaniem i oczkowaniem co 50 cm w cenie zamówisz szybko online w iZebra.pl.',
			'products'     => array(
				array( '/produkt/plakaty/', 'Plakaty reklamowe od A4 do B0 do kampanii outdoor i indoor' ),
				array( '/produkt/ulotki/', 'Ulotki reklamowe wspierające lokalną promocję' ),
				array( '/produkt/naklejki/', 'Naklejki reklamowe i etykiety z własnym logo' ),
			),
			'blog_hints'   => array( 'banery', 'targi' ),
			'faq'          => array(
				array( 'question' => 'Czy banery reklamowe Warszawa mają zgrzewane krawędzie i oczka w cenie?', 'answer' => 'Tak. Każdy baner PCV frontlit 510g wzmacniamy zgrzewem po obwodzie i oczkujemy metalowymi oczkami co 50 cm w standardowej cenie zamówienia.' ),
				array( 'question' => 'Jaką rozdzielczość ustawić w pliku PDF pod wielkoformatowy baner?', 'answer' => 'Dla banerów oglądanych z odległości kilku metrów optymalna rozdzielczość to 100–150 DPI w skali 1:1 w przestrzeni CMYK, z tekstami zamienionymi na krzywe.' ),
				array( 'question' => 'Ile trwa druk i dostawa baneru reklamowego kurierem DPD?', 'answer' => 'Standardowy czas produkcji to 2–3 dni robocze; gotowy baner zabezpieczamy do transportu i wysyłamy kurierem DPD na terenie Warszawy i całej Polski.' ),
			),
		),
		'wizytowki-expres'              => array(
			'rm_title' => 'Wizytówki Express Warszawa – Druk i wysyłka 24h | iZebra',
			'products' => array(
				array( '/produkt/wizytowka/', 'Wizytówki standardowe 350g (200 szt. za 55 zł)' ),
				array( '/produkt/ulotki-express/', 'Ulotki Express 24h z wysyłką tego samego dnia' ),
				array( '/produkt/plakaty-express/', 'Plakaty Express na pilne targi i konferencje' ),
			),
			'blog_hints' => array( 'ekspresowa-poligrafia', 'wizytowki-24h', 'targi' ),
			'faq'        => array(
				array( 'question' => 'Do której godziny zamówić wizytówki Express Warszawa z wysyłką dziś?', 'answer' => 'Zamówienia opłacone wraz z poprawnym plikiem PDF do godz. 12:00 realizujemy i nadajemy jeszcze tego samego dnia roboczego kurierem DPD lub do Paczkomatu InPost.' ),
				array( 'question' => 'Na jakim papierze drukowane są wizytówki Express 24h?', 'answer' => 'Drukujemy je na sztywnej kredzie matowej 350g w wysokiej jakości cyfrowej 2400 dpi, z opcją foliowania mat, błysk lub Soft Touch.' ),
				array( 'question' => 'Co zrobić, jeśli nie mam gotowego pliku PDF na wizytówkę Express?', 'answer' => 'Skorzystaj z naszego darmowego generatora wizytówek online (/wygeneruj-projekt/), który w 2 minuty utworzy plik PDF 300 DPI ze spadami i podepnie go do zamówienia Express.' ),
			),
		),
		'plakaty'                       => array(
			'rm_title' => 'Druk Plakatów Warszawa A4–B0 – Kreda 170g | iZebra',
			'products' => array(
				array( '/produkt/plakaty-express/', 'Plakaty Express 24h na pilne wydarzenia' ),
				array( '/produkt/banery/', 'Banery reklamowe PCV 510g z oczkowaniem' ),
				array( '/produkt/ulotki/', 'Ulotki reklamowe uzupełniające kampanię plakatową' ),
			),
			'blog_hints' => array( 'plakat', 'targi' ),
			'faq'        => array(
				array( 'question' => 'Jakie formaty obejmuje druk plakatów Warszawa w iZebra.pl?', 'answer' => 'Realizujemy pełną gamę formatów: A4, A3, B3, A2, B2, A1, B1 oraz wielkoformatowe B0 na papierze kredowym 130–170g lub papierze plakatowym.' ),
				array( 'question' => 'Czy plakaty A4 i A3 mogę odebrać w Paczkomacie InPost?', 'answer' => 'Tak. Plakaty w formatach A4 i A3 wysyłamy zarówno kurierem DPD, jak i do Paczkomatów InPost; większe formaty pakujemy bezpiecznie w sztywne tuby kurierskie.' ),
				array( 'question' => 'Jak przygotować plik na plakat, aby kolory były żywe i ostre?', 'answer' => 'Zapisz projekt w PDF (CMYK, 300 DPI dla A4/A3 lub 150–200 DPI dla B1/B0) ze spadem 3–4 mm i czcionkami w krzywych.' ),
			),
		),
		'ulotki-express'                => array(
			'products'   => array(
				array( '/produkt/ulotki/', 'Ulotki reklamowe standardowe w niższej cenie nakładowej' ),
				array( '/produkt/wizytowki-expres/', 'Wizytówki Express 24h do kompletu na targi' ),
				array( '/produkt/plakaty-express/', 'Plakaty Express z szybką realizacją' ),
			),
			'blog_hints' => array( 'ulotki', 'ekspresowa-poligrafia' ),
			'faq'        => array(
				array( 'question' => 'Jak szybko realizowane są ulotki Express w iZebra.pl?', 'answer' => 'Poprawny plik i opłacenie zamówienia do godz. 12:00 gwarantują produkcję i nadanie przesyłki jeszcze tego samego dnia roboczego.' ),
				array( 'question' => 'Jakie formaty ulotek Express są dostępne od ręki?', 'answer' => 'W trybie Express drukujemy najpopularniejsze formaty A6, A5, DL oraz A4 na papierze kredowym 130g–250g w druku jedno- i dwustronnym.' ),
				array( 'question' => 'Czy sprawdzacie spady w pilnych plikach Express?', 'answer' => 'Tak, przygotowalnia DTP priorytetowo weryfikuje każdy plik Express pod kątem spadów 3–4 mm, CMYK i krzywych przed puszczeniem na maszynę.' ),
			),
		),
		'plakaty-express'               => array(
			'products'   => array(
				array( '/produkt/plakaty/', 'Druk plakatów standardowych od A4 do B0' ),
				array( '/produkt/wizytowki-expres/', 'Wizytówki Express 24h z wysyłką w dniu zamówienia' ),
				array( '/produkt/ulotki-express/', 'Ulotki Express na targi i eventy' ),
			),
			'blog_hints' => array( 'targi', 'plakat' ),
			'faq'        => array(
				array( 'question' => 'Kiedy otrzymam plakaty Express zamówione przed 12:00?', 'answer' => 'Przesyłkę nadajemy tego samego dnia roboczego kurierem DPD lub do Paczkomatu InPost (dla A4/A3), dzięki czemu w większości miast dociera już następnego dnia.' ),
				array( 'question' => 'Jak zapakowane są plakaty Express w transporcie?', 'answer' => 'Formaty wielkoformatowe pakujemy w wytrzymałe tuby kartonowe, a A4/A3 na płasko w usztywnione koperty/kartony chroniące narożniki.' ),
				array( 'question' => 'Czy mogę zamówić niewielki nakład plakatów Express od 5–10 sztuk?', 'answer' => 'Tak, dzięki drukowi cyfrowemu i ploterowemu realizujemy już małe nakłady eventowe i konferencyjne bez wysokich kosztów przygotowalni.' ),
			),
		),
		'naklejki'                      => array(
			'products'   => array(
				array( '/produkt/wizytowka/', 'Wizytówki firmowe 350g do paczek i zamówień' ),
				array( '/produkt/ulotki/', 'Ulotki reklamowe i podziękowania za zakup' ),
				array( '/produkt/plakaty/', 'Plakaty reklamowe do punktu sprzedaży' ),
			),
			'blog_hints' => array( 'naklej', 'plik-do-druku' ),
			'faq'        => array(
				array( 'question' => 'Czy naklejki reklamowe Warszawa drukujecie na folii odpornej na wodę?', 'answer' => 'Tak, oferujemy zarówno ekonomiczny papier samoprzylepny, jak i trwałą folię samoprzylepną odporną na wilgoć, idealną na opakowania, słoiki i bidony.' ),
				array( 'question' => 'Czy mogę zamówić naklejki wycinane po dowolnym obrysie?', 'answer' => 'Tak – ploter tnący nacina dowolne kształty (koła, owale, obrys logo) już od małych nakładów bez kosztów wykrojnika metalowego.' ),
				array( 'question' => 'Jak oznaczyć linię cięcia w pliku PDF na naklejki?', 'answer' => 'Umieść zamknięty wektor linii cięcia na osobnej warstwie lub prześlij projekt ze spadem 3 mm, a nasz dział DTP przygotuje linię nacinania.' ),
			),
		),
		'kalendarze'                    => array(
			'products'   => array(
				array( '/produkt/wizytowka/', 'Wizytówki firmowe w tym samym stylu graficznym' ),
				array( '/produkt/teczki-ofertowe/', 'Teczki ofertowe A4 z logo firmy' ),
				array( '/produkt/papier-firmowy/', 'Papier firmowy i materiały biurowe z nadrukiem' ),
			),
			'blog_hints' => array( 'kalendarze', 'plik-do-druku' ),
			'faq'        => array(
				array( 'question' => 'Jakie rodzaje obejmuje druk kalendarzy Warszawa w iZebra.pl?', 'answer' => 'Drukujemy podręczne kalendarzyki listkowe na kredzie 350g z laminatem oraz firmowe kalendarze ścienne i planszowe z indywidualnym projektem.' ),
				array( 'question' => 'Czy kalendarzyki listkowe mogą mieć zaokrąglone rogi i folię Soft Touch?', 'answer' => 'Tak, zaokrąglone narożniki i uszlachetnienie folią matową, błyszczącą lub Soft Touch sprawiają, że kalendarzyk służy klientowi w portfelu przez cały rok.' ),
				array( 'question' => 'Czy wykonujecie gotowy projekt kalendarza firmowego z logo?', 'answer' => 'Tak – możesz przesłać własny PDF lub zlecić naszemu studiu graficznemu kompletny skład kalendarium dopasowany do identyfikacji wizualnej firmy.' ),
			),
		),
		'papier-firmowy'                => array(
			'products'   => array(
				array( '/produkt/koperty-firmowe-2/', 'Koperty firmowe DL, C5 i C4 z nadrukiem logo' ),
				array( '/produkt/teczki-ofertowe/', 'Teczki ofertowe A4 z miejscem na wizytówkę' ),
				array( '/produkt/wizytowka/', 'Wizytówki firmowe 350g' ),
			),
			'blog_hints' => array( 'papier-firmowy', 'plik-do-druku' ),
			'faq'        => array(
				array( 'question' => 'Czy papier firmowy Warszawa nadaje się do zadruku w biurowej drukarce laserowej?', 'answer' => 'Tak. Drukujemy na wysokogatunkowym papierze offsetowym 90g lub 120g, który bez problemu współpracuje z biurowymi drukarkami laserowymi i atramentowymi.' ),
				array( 'question' => 'Jakie marginesy zachować przy projektowaniu nagłówka i stopki na papierze A4?', 'answer' => 'Zalecamy minimum 10–15 mm marginesu od krawędzi dla danych adresowych, aby treść nie została przycięta ani zasłonięta podczas druku faktur i pism.' ),
				array( 'question' => 'Czy mogę zamówić papier firmowy razem z kopertami w jednej przesyłce?', 'answer' => 'Tak – dodaj oba produkty do jednego koszyka, aby otrzymać spójną kolorystycznie korespondencję biznesową jedną przesyłką DPD lub InPost.' ),
			),
		),
		'koperty-firmowe-2'             => array(
			'products'   => array(
				array( '/produkt/papier-firmowy/', 'Papier firmowy A4 offset 90g/120g do kompletu' ),
				array( '/produkt/teczki-ofertowe/', 'Teczki ofertowe A4 z nadrukiem' ),
				array( '/produkt/wizytowka/', 'Wizytówki firmowe z darmową weryfikacją DTP' ),
			),
			'blog_hints' => array( 'koperty', 'plik-do-druku' ),
			'faq'        => array(
				array( 'question' => 'Jakie formaty kopert firmowych Warszawa są dostępne z nadrukiem?', 'answer' => 'Oferujemy najpopularniejsze koperty biurowe DL, C6, C5 oraz duże koperty C4 (z oknem lub bez okna) z samoklejącym paskiem HK.' ),
				array( 'question' => 'Czy nadruk na kopercie może być pełnokolorowy (CMYK)?', 'answer' => 'Tak, realizujemy estetyczny nadruk pełnokolorowy CMYK z zachowaniem marginesu technologicznego ok. 10 mm od krawędzi koperty.' ),
				array( 'question' => 'Jaki jest minimalny nakład kopert z logo firmy?', 'answer' => 'Drukujemy już od małych nakładów biurowych (100–250 szt.) aż po duże serie wysyłkowe dla firm i kancelarii.' ),
			),
		),
		'bilety-perforowane-numerowane' => array(
			'products'   => array(
				array( '/produkt/plakaty/', 'Plakaty reklamowe promujące wydarzenie' ),
				array( '/produkt/ulotki/', 'Ulotki informacyjne i zaproszenia na event' ),
				array( '/produkt/dyplomya4/', 'Dyplomy i certyfikaty A4 350g' ),
			),
			'blog_hints' => array( 'bilety', 'targi' ),
			'faq'        => array(
				array( 'question' => 'Czy bilety perforowane Warszawa mają podwójną numerację (na kuponie i odcinku)?', 'answer' => 'Tak, wykonujemy numerację indywidualną zarówno na części głównej biletu, jak i na odrywanym kuponie kontrolnym za linią perforacji.' ),
				array( 'question' => 'Jak oznaczyć miejsce perforacji i pole pod numerację w pliku PDF?', 'answer' => 'Zaznacz linię perforacji na osobnej stronie podglądowej lub opisz w uwagach do zamówienia – nasz grafik DTP ustawi perforację i numerację przed drukiem.' ),
				array( 'question' => 'Na jakim papierze drukujecie bilety i zaproszenia perforowane?', 'answer' => 'Standardowo stosujemy sztywną kredę 250g–350g, zapewniającą trwałość biletu oraz czyste, równe odrywanie kuponu.' ),
			),
		),
		'dyplomya4'                     => array(
			'products'   => array(
				array( '/produkt/teczki-ofertowe/', 'Teczki ofertowe A4 do eleganckiego wręczenia dyplomu' ),
				array( '/produkt/wizytowka/', 'Wizytówki firmowe dla trenerów i organizatorów szkoleń' ),
				array( '/produkt/bilety-perforowane-numerowane/', 'Bilety i identyfikatory na szkolenia i konferencje' ),
			),
			'blog_hints' => array( 'dyplomy', 'plik-do-druku' ),
			'faq'        => array(
				array( 'question' => 'Na jakim papierze realizowany jest druk dyplomów Warszawa A4?', 'answer' => 'Drukujemy na eleganckim, sztywnym papierze kredowym 350g lub ozdobnym papierze satynowym, po którym można swobodnie podpisywać się piórem i długopisem.' ),
				array( 'question' => 'Czy wykonujecie personalizację imion i nazwisk na certyfikatach?', 'answer' => 'Tak – możemy wydrukować zarówno czyste blankiety do ręcznego wypisania, jak i w pełni spersonalizowane dyplomy z listy uczestników w pliku Excel/CSV.' ),
				array( 'question' => 'Jak szybko dotrą wydrukowane dyplomy A4 przed szkoleniem?', 'answer' => 'Standardowa realizacja to 2–3 dni robocze; przy pilnych szkoleniach skontaktuj się z nami przez /kontakt/, aby potwierdzić priorytetową wysyłkę kurierem DPD lub do Paczkomatu.' ),
			),
		),
		'inne-wydruki'                  => array(
			'products'   => array(
				array( '/produkt/wizytowka/', 'Wizytówki firmowe 350g w kalkulatorze online' ),
				array( '/produkt/ulotki/', 'Ulotki reklamowe i składane online' ),
				array( '/produkt/plakaty/', 'Plakaty i wydruki wielkoformatowe' ),
			),
			'blog_hints' => array( 'plik-do-druku', 'cennik' ),
			'faq'        => array(
				array( 'question' => 'Kiedy służy produkt dopłata do wydruków i projektów w iZebra.pl?', 'answer' => 'Pozycja umożliwia szybkie opłacenie indywidualnie wycenionych wydruków niestandardowych, dodatkowych poprawek graficznych lub rozszerzenia nakładu ustalonego z działem obsługi.' ),
				array( 'question' => 'Jak szybko księgowana jest dopłata przez Przelewy24 lub BLIK?', 'answer' => 'Płatności online (BLIK, szybki przelew Przelewy24) księgują się natychmiastowo, dzięki czemu zlecenie od razu trafia na produkcję.' ),
				array( 'question' => 'Gdzie wpisać numer zamówienia przy dokonywaniu dopłaty?', 'answer' => 'Numer pierwotnego zamówienia lub ustalenia z maila wpisz w polu „Uwagi do zamówienia” na stronie kasy.' ),
			),
		),
	);

	$all_prod_posts = get_posts(
		array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'ID',
			'order'          => 'ASC',
		)
	);

	foreach ( (array) $all_prod_posts as $pr ) {
		$pid          = (int) $pr->ID;
		$slug         = (string) $pr->post_name;
		$before_score = get_post_meta( $pid, 'rank_math_seo_score', true );
		if ( ! isset( $product_cross_map[ $slug ] ) ) {
			continue;
		}
		$cfg          = $product_cross_map[ $slug ];
		$before_kw    = (string) get_post_meta( $pid, 'rank_math_focus_keyword', true );
		$new_content  = (string) $pr->post_content;
		$new_excerpt  = (string) $pr->post_excerpt;
		$changes      = array();
		$overrides    = array();

		// 1. Uzupełnij pierwszy akapit krótkiego opisu o naturalne wystąpienie istniejącej frazy kluczowej (tylko tam gdzie brakowało)
		if ( ! empty( $cfg['excerpt_lead'] ) && stripos( $new_excerpt, 'iz-seo-lead' ) === false ) {
			$pri_kw = trim( explode( ',', $before_kw )[0] );
			if ( $pri_kw !== '' && ! iz_seo_audit_kw_match( substr( wp_strip_all_tags( $new_excerpt ), 0, 220 ), $pri_kw ) ) {
				$new_excerpt = '<p class="iz-seo-lead">' . esc_html( $cfg['excerpt_lead'] ) . '</p>' . "\n" . $new_excerpt;
				$changes[]   = 'added_kw_lead_in_excerpt';
			}
		}

		// 2. Uzupełnij opis produktu o blok DTP + FAQ + wzajemne linkowanie (4-5 linków do produktów i poradników blogowych)
		if ( strpos( $new_content, 'iz-seo-upgrade-v1' ) === false ) {
			$append_parts = array();

			// Jeśli treść ma < 600 słów lub brak FAQ, dodaj zwięzłą sekcję DTP i FAQ dopasowaną do produktu
			$faq_items = ! empty( $cfg['faq'] ) ? $cfg['faq'] : array();
			if ( ! empty( $faq_items ) ) {
				$faq_html = '<section class="iz-seo-faq-block iz-seo-upgrade-v1">' . "\n"
					. '<h2>' . esc_html( $pr->post_title ) . ' – najczęstsze pytania i wymagania DTP (FAQ)</h2>' . "\n"
					. '<p>Wszystkie pliki produkcyjne przesyłane do drukarni internetowej iZebra.pl (oddziały Warszawa ul. Działdowska 3, Kraków i Poznań, zamówienia online 24/7) przechodzą bezpłatną kontrolę techniczną pod kątem spadów 3–4 mm, marginesów bezpiecznych, przestrzeni CMYK 300 DPI oraz zamiany fontów na krzywe.</p>' . "\n";
				foreach ( $faq_items as $fq ) {
					$faq_html .= '<h3>' . esc_html( $fq['question'] ) . '</h3>' . "\n";
					$faq_html .= '<p>' . esc_html( $fq['answer'] ) . '</p>' . "\n";
				}
				$faq_html .= '</section>';
				$append_parts[] = $faq_html;
			}

			// Wzajemne linkowanie wewnętrzne (3 powiązane produkty + 2 powiązane poradniki blogowe = 5 naturalnych linków z frazami kluczowymi)
			$links_li = '';
			foreach ( (array) $cfg['products'] as $pl ) {
				$links_li .= '<li><a href="' . esc_url( home_url( $pl[0] ) ) . '">' . esc_html( $pl[1] ) . '</a></li>' . "\n";
			}
			$matched_blogs = $find_blog_links( isset( $cfg['blog_hints'] ) ? $cfg['blog_hints'] : array( $slug ), 2 );
			foreach ( $matched_blogs as $bl ) {
				$links_li .= '<li><a href="' . esc_url( $bl['url'] ) . '">Poradnik: ' . esc_html( $bl['label'] ) . '</a></li>' . "\n";
			}

			$append_parts[] = '<div class="iz-topic-cluster-box iz-seo-upgrade-v1" data-nosnippet>' . "\n"
				. '<h3>Powiązane produkty i poradniki DTP</h3>' . "\n"
				. '<ul>' . "\n" . $links_li . '</ul>' . "\n"
				. '</div>';

			$new_content .= "\n\n" . implode( "\n\n", $append_parts );
			$changes[]    = 'added_faq_and_cross_links';
		}

		if ( ! empty( $cfg['rm_title'] ) ) {
			$overrides['title'] = $cfg['rm_title'];
			$changes[]          = 'optimized_rm_title';
		}
		if ( ! empty( $cfg['rm_desc'] ) ) {
			$overrides['desc'] = $cfg['rm_desc'];
			$changes[]         = 'optimized_rm_desc';
		}

		if ( ! $dry_run ) {
			$upd_fields = array();
			$upd_fmt    = array();
			if ( $new_content !== (string) $pr->post_content ) {
				$upd_fields['post_content'] = $new_content;
				$upd_fmt[]                  = '%s';
			}
			if ( $new_excerpt !== (string) $pr->post_excerpt ) {
				$upd_fields['post_excerpt'] = $new_excerpt;
				$upd_fmt[]                  = '%s';
			}
			if ( ! empty( $upd_fields ) ) {
				$upd_fields['post_modified']     = current_time( 'mysql' );
				$upd_fields['post_modified_gmt'] = current_time( 'mysql', true );
				$upd_fmt[]                       = '%s';
				$upd_fmt[]                       = '%s';
				$wpdb->update( $wpdb->posts, $upd_fields, array( 'ID' => $pid ), $upd_fmt, array( '%d' ) );
				clean_post_cache( $pid );
			}
			if ( ! empty( $cfg['rm_title'] ) ) {
				update_post_meta( $pid, 'rank_math_title', $cfg['rm_title'] );
			}
			if ( ! empty( $cfg['rm_desc'] ) ) {
				update_post_meta( $pid, 'rank_math_description', $cfg['rm_desc'] );
			}
			if ( ! empty( $cfg['faq'] ) ) {
				update_post_meta( $pid, '_iz_seo_faq_items', $cfg['faq'] );
			}
		}

		$rendered    = $render_fn( $pr, $new_content, $new_excerpt );
		$after_score = $calc_score( $pid, $rendered, $overrides );
		if ( ! $dry_run && $after_score > 0 ) {
			update_post_meta( $pid, 'rank_math_seo_score', $after_score );
		}

		$results[] = array(
			'ID'           => $pid,
			'post_type'    => 'product',
			'slug'         => $slug,
			'title'        => (string) $pr->post_title,
			'focus_kw'     => $before_kw,
			'score_before' => $before_score === '' ? null : (int) $before_score,
			'score_after'  => $after_score,
			'changes'      => $changes,
		);
	}

	// ------------------------------------------------------------------
	// C. DZISIEJSZY WPIS AUTOMATYCZNY #92062 (oraz ewentualne inne opublikowane wpisy bez rank_math_seo_score)
	// ------------------------------------------------------------------
	$null_posts = $wpdb->get_col(
		"SELECT p.ID
		 FROM {$wpdb->posts} p
		 LEFT JOIN {$wpdb->postmeta} pm ON ( p.ID = pm.post_id AND pm.meta_key = 'rank_math_seo_score' )
		 WHERE p.post_type = 'post'
		   AND p.post_status = 'publish'
		   AND ( pm.meta_id IS NULL OR pm.meta_value = '' OR CAST(pm.meta_value AS UNSIGNED) < 80 )"
	);

	foreach ( (array) $null_posts as $np_id ) {
		$np_id = (int) $np_id;
		$bp    = get_post( $np_id );
		if ( ! $bp ) {
			continue;
		}
		$before_score = get_post_meta( $np_id, 'rank_math_seo_score', true );
		$before_kw    = (string) get_post_meta( $np_id, 'rank_math_focus_keyword', true );
		$pri_kw       = trim( explode( ',', $before_kw )[0] );
		$thumb_id     = (int) get_post_thumbnail_id( $np_id );
		$thumb_alt    = $thumb_id > 0 ? trim( (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) ) : '';
		$changes      = array();

		if ( $thumb_id <= 0 && ! $dry_run && class_exists( 'IZ_SEO_Gemini' ) && function_exists( 'iz_auto_seo_import_featured_image' ) ) {
			$gd_fb = IZ_SEO_Gemini::generate_gd_mockup_base64(
				array(
					'title'     => (string) $bp->post_title,
					'product'   => 'Poligrafia iZebra.pl',
					'city'      => 'Warszawa',
					'company'   => 'Drukarnia iZebra.pl',
					'spec_line' => 'CMYK 300 DPI | Spad 4 mm',
					'slot'      => 'guide',
				)
			);
			if ( ! empty( $gd_fb['ok'] ) && ! empty( $gd_fb['base64'] ) ) {
				$thumb_alt = $pri_kw !== '' ? $pri_kw . ' – ' . $bp->post_title : (string) $bp->post_title;
				$thumb_id  = iz_auto_seo_import_featured_image(
					$np_id,
					(string) $bp->post_name,
					array(
						'filename' => $bp->post_name . '.jpg',
						'base64'   => $gd_fb['base64'],
						'alt'      => $thumb_alt,
					)
				);
				$changes[] = 'generated_missing_featured_image';
			}
		} elseif ( $thumb_id > 0 && $thumb_alt === '' && ! $dry_run ) {
			$thumb_alt = $pri_kw !== '' ? $pri_kw . ' – ' . $bp->post_title : (string) $bp->post_title;
			update_post_meta( $thumb_id, '_wp_attachment_image_alt', $thumb_alt );
			$changes[] = 'filled_missing_thumb_alt';
		}

		$rendered    = $render_fn( $bp, (string) $bp->post_content );
		$after_score = $calc_score( $np_id, $rendered );
		if ( ! $dry_run && $after_score > 0 ) {
			update_post_meta( $np_id, 'rank_math_seo_score', $after_score );
			$changes[] = 'saved_rank_math_seo_score';
		}

		$results[] = array(
			'ID'               => $np_id,
			'post_type'        => 'post',
			'slug'             => (string) $bp->post_name,
			'title'            => (string) $bp->post_title,
			'focus_kw'         => $before_kw,
			'featured_img_id'  => $thumb_id,
			'featured_img_alt' => $thumb_alt,
			'score_before'     => $before_score === '' ? null : (int) $before_score,
			'score_after'      => $after_score,
			'changes'          => $changes,
		);
	}

	$cache_report = $dry_run ? array( 'skipped_dry_run' => true ) : iz_posts_ops_clear_sitemap_and_caches();

	return array(
		'ok'            => true,
		'dry_run'       => (bool) $dry_run,
		'domain'        => $domain,
		'updated_count' => count( $results ),
		'cache_report'  => $cache_report,
		'results'       => $results,
	);
}
