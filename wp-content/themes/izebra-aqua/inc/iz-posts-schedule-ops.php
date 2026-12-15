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
