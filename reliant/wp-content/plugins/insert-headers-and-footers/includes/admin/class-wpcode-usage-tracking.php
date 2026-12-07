<?php
/**
 * Class WPCode_Usage_Tracking - The abstract class for the usage tracking.
 *
 * @package WPCode
 */

/**
 * The abstract class for the usage tracking.
 */
abstract class WPCode_Usage_Tracking {
	/**
	 * Returns the current plugin version type ("lite" or "pro").
	 *
	 * @return string The version type.
	 * @since 2.0.10
	 */
	abstract public function get_type();

	/**
	 * Is the usage tracking enabled?
	 *
	 * @return bool
	 * @since 2.0.10
	 */
	abstract public function is_enabled();

	/**
	 * Usage Tracking endpoint.
	 *
	 * @since 2.0.10
	 *
	 * @var string
	 */
	private $url = 'https://wpcodeusage.com/v1/track';

	/**
	 * Option name to store the timestamp of the last run.
	 *
	 * @since 2.0.10
	 */
	const LAST_RUN = 'wpcode_send_usage_last_run';

	/**
	 * Class Constructor.
	 *
	 * @since 2.0.10
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'init' ), 2 );
		add_action( 'wpcode_usage_tracking_cron', array( $this, 'process' ) );
		add_action( 'wpcode_library_api_auth_connected', array( $this, 'usage_tracking_auth' ) );
	}

	/**
	 * Schedule the usage tracking cron while tracking is on, and clear it and its config while it's off.
	 *
	 * @return void
	 * @since 2.0.10
	 */
	public function init() {
		if ( ! $this->is_enabled() ) {
			if ( wp_next_scheduled( 'wpcode_usage_tracking_cron' ) ) {
				wp_clear_scheduled_hook( 'wpcode_usage_tracking_cron' );
				delete_option( 'wpcode_usage_tracking_config' );
			}
			return;
		}

		if ( ! wp_next_scheduled( 'wpcode_usage_tracking_cron' ) ) {
			$tracking             = array();
			$tracking['day']      = wp_rand( 0, 6 );
			$tracking['hour']     = wp_rand( 0, 23 );
			$tracking['minute']   = wp_rand( 0, 59 );
			$tracking['second']   = wp_rand( 0, 59 );
			$tracking['offset']   = ( $tracking['day'] * DAY_IN_SECONDS ) + ( $tracking['hour'] * HOUR_IN_SECONDS ) + ( $tracking['minute'] * MINUTE_IN_SECONDS ) + $tracking['second'];
			$tracking['initsend'] = strtotime( 'next sunday' ) + $tracking['offset'];

			wp_schedule_event( $tracking['initsend'], 'weekly', 'wpcode_usage_tracking_cron' );
			update_option( 'wpcode_usage_tracking_config', $tracking, false );
		}
	}

	/**
	 * Processes the usage tracking.
	 *
	 * @return void
	 * @since 2.0.10
	 */
	public function process() {
		if ( ! $this->is_enabled() ) {
			return;
		}

		$last_run = get_option( self::LAST_RUN );

		// Make sure we do not run it more than once a day.
		if ( false !== $last_run && ( time() - $last_run ) < DAY_IN_SECONDS ) {
			return;
		}

		wp_remote_post(
			$this->get_url(),
			array(
				'timeout'    => 10,
				'headers'    => array(
					'Content-Type' => 'application/json; charset=utf-8',
				),
				'user-agent' => $this->get_user_agent(),
				'body'       => wp_json_encode( $this->get_data() ),
			)
		);

		// If we have completed successfully, recheck in 1 week.
		update_option( self::LAST_RUN, time() );
	}

	/**
	 * Gets the URL for the notifications api.
	 *
	 * @return string The URL to use for the api requests.
	 * @since 2.0.10
	 */
	private function get_url() {
		if ( defined( 'WPCODE_USAGE_TRACKING_URL' ) ) {
			return WPCODE_USAGE_TRACKING_URL;
		}

		return $this->url;
	}

	/**
	 * Rtrieve the data to send to the usage tracking api.
	 *
	 * @return array
	 * @since 2.0.10
	 */
	public function get_data() {
		global $wpdb;

		$theme_data     = wp_get_theme();
		$activated      = get_option( 'ihaf_activated', array() );
		$installed_date = isset( $activated['wpcode'] ) ? $activated['wpcode'] : null;

		$data = array(
			// Generic data (environment).
			'url'                        => home_url(),
			'php_version'                => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
			'wp_version'                 => get_bloginfo( 'version' ),
			'mysql_version'              => $wpdb->db_version(),
			'server_version'             => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '',
			'is_ssl'                     => is_ssl(),
			'is_multisite'               => is_multisite(),
			'sites_count'                => function_exists( 'get_blog_count' ) ? (int) get_blog_count() : 1,
			'active_plugins'             => $this->get_active_plugins(),
			'theme_name'                 => $theme_data->name,
			'theme_version'              => $theme_data->version,
			'user_count'                 => function_exists( 'get_user_count' ) ? get_user_count() : null,
			'locale'                     => get_locale(),
			'timezone_offset'            => wpcode_wp_timezone_string(),
			// WPCode specific data.
			'wpcode_version'             => WPCODE_VERSION,
			'wpcode_license_key'         => null,
			'wpcode_license_type'        => null,
			'wpcode_is_pro'              => false,
			'wpcode_lite_installed_date' => $installed_date,
			'wpcode_settings'            => $this->get_settings(),
		);

		// Add snippets data.
		$data = array_merge( $data, $this->get_snippets_data() );

		// What custom code is for, as hook and vendor labels.
		$purpose                = new WPCode_Usage_Tracking_Purpose();
		$data['wpcode_purpose'] = $purpose->get_data( $this->get_active_snippet_sources_query() );

		// Add installed packs (slugs only, no personal data).
		if ( class_exists( 'WPCode_Packs' ) ) {
			$data['wpcode_installed_packs'] = array_keys( WPCode_Packs::get_instance()->get_installed_state() );
		}

		return $data;
	}

	/**
	 * Return a list of active plugins.
	 *
	 * @return array An array of active plugin data.
	 * @since 2.0.10
	 */
	private function get_active_plugins() {
		if ( ! function_exists( 'get_plugins' ) ) {
			include ABSPATH . '/wp-admin/includes/plugin.php';
		}
		$active  = get_option( 'active_plugins', array() );
		$plugins = array_intersect_key( get_plugins(), array_flip( $active ) );

		return array_map(
			static function ( $plugin ) {
				if ( isset( $plugin['Version'] ) ) {
					return $plugin['Version'];
				}

				return 'Not Set';
			},
			$plugins
		);
	}

	/**
	 * Get the User Agent string that will be sent to the API.
	 *
	 * @return string
	 * @since 2.0.10
	 */
	public function get_user_agent() {
		return 'WPCode/' . WPCODE_VERSION . '; ' . get_bloginfo( 'url' );
	}

	/**
	 * Get the WPCode settings but anonymize some data.
	 *
	 * @return array
	 */
	public function get_settings() {
		$settings = wpcode()->settings->get_options();

		// By default, don't send the API tokens, email addresses or pixel IDs.
		$settings_to_ignore = apply_filters(
			'wpcode_usage_tracking_excluded_settings',
			array(
				'facebook_pixel_api_token',
				'pinterest_conversion_token',
				'tiktok_access_token',
				'snapchat_pixel_api_token',
				'openai_pixel_api_key',
				'emails_errors_addresses',
				'emails_deactivated_addresses',
				'facebook_pixel_id',
				'google_analytics_id',
				'google_ads_id',
				'google_ads_label',
				'pinterest_id',
				'pinterest_ad_account_id',
				'tiktok_pixel_id',
				'snapchat_pixel_id',
				'openai_pixel_id',
			)
		);

		foreach ( $settings_to_ignore as $setting ) {
			if ( isset( $settings[ $setting ] ) ) {
				$settings[ $setting ] = $this->mask( $settings[ $setting ] );
			}
		}

		// The pixel addon keeps several Facebook and Google pixels, each with its own IDs and token.
		$pixel_lists = array(
			'facebook_pixels' => array( 'id', 'token' ),
			'google_pixels'   => array( 'analytics_id', 'ads_id', 'label' ),
		);
		foreach ( $pixel_lists as $setting => $keys ) {
			foreach ( $keys as $key ) {
				if ( isset( $settings[ $setting ] ) ) {
					$settings[ $setting ] = $this->mask_in_each( $settings[ $setting ], $key );
				}
			}
		}

		// The full event rules are site config, about 650 bytes each, so only counts are sent.
		// clicks_data holds the click rules from before Custom Events, until the pixel page migrates them.
		foreach ( array( 'custom_events', 'clicks_data' ) as $setting ) {
			if ( isset( $settings[ $setting ] ) ) {
				$settings[ $setting . '_counts' ] = $this->count_custom_events( $settings[ $setting ] );
				unset( $settings[ $setting ] );
			}
		}

		return $settings;
	}

	/**
	 * Count the Conversion Pixels custom events per trigger type and per platform.
	 *
	 * An event that sends to several platforms counts once for each of them. Legacy click rules
	 * (clicks_data) have no trigger type, so they count only in the total and per platform.
	 *
	 * @param mixed $events The stored custom_events or clicks_data setting.
	 *
	 * @return array The total and the counts keyed by trigger type and by platform slug.
	 * @since 2.4.3
	 */
	private function count_custom_events( $events ) {
		$counts = array(
			'total'       => 0,
			'by_trigger'  => array(),
			'by_platform' => array(),
		);

		if ( ! is_array( $events ) ) {
			return $counts;
		}

		foreach ( $events as $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}

			++$counts['total'];

			$trigger = isset( $event['trigger_type'] ) && is_string( $event['trigger_type'] ) ? sanitize_key( $event['trigger_type'] ) : '';
			if ( '' !== $trigger ) {
				$counts['by_trigger'][ $trigger ] = ( isset( $counts['by_trigger'][ $trigger ] ) ? $counts['by_trigger'][ $trigger ] : 0 ) + 1;
			}

			$platforms = isset( $event['platforms'] ) && is_array( $event['platforms'] ) ? array_filter( $event['platforms'], 'is_string' ) : array();
			foreach ( array_unique( array_filter( array_map( 'sanitize_key', $platforms ) ) ) as $platform ) {
				$counts['by_platform'][ $platform ] = ( isset( $counts['by_platform'][ $platform ] ) ? $counts['by_platform'][ $platform ] : 0 ) + 1;
			}
		}

		return $counts;
	}

	/**
	 * Mask a secret setting value, keeping empty values so the data still shows whether it is set.
	 *
	 * @param mixed $value The setting value.
	 *
	 * @return mixed
	 * @since 2.4.3
	 */
	private function mask( $value ) {
		return empty( $value ) ? $value : '***';
	}

	/**
	 * Mask one key in each item of a list setting.
	 *
	 * @param mixed  $items The list setting.
	 * @param string $key   The key to mask in each item.
	 *
	 * @return mixed
	 * @since 2.4.3
	 */
	private function mask_in_each( $items, $key ) {
		if ( ! is_array( $items ) ) {
			return $items;
		}

		foreach ( $items as $index => $item ) {
			if ( is_array( $item ) && isset( $item[ $key ] ) ) {
				$items[ $index ][ $key ] = $this->mask( $item[ $key ] );
			}
		}

		return $items;
	}

	/**
	 * After the user has successfully authenticated with the API, we can start sending data.
	 *
	 * @return void
	 */
	public function usage_tracking_auth() {
		// If already enabled, don't do anything.
		if ( $this->is_enabled() ) {
			return;
		}
		wpcode()->settings->update_option( 'usage_tracking', true );
	}

	/**
	 * Track snippet-specific data.
	 *
	 * @return array
	 */
	public function get_snippets_data() {
		$counts        = wp_count_posts( 'wpcode' );
		$snippets_data = array(
			'wpcode_total_snippets'     => array_sum( array( $counts->publish, $counts->draft ) ),
			'wpcode_active_snippets'    => $counts->publish,
			'wpcode_trashed_snippets'   => $counts->trash,
			'wpcode_generated_snippets' => 0,
			'wpcode_generators'         => array(),
			'wpcode_errors_caught'      => absint( get_option( 'wpcode_errors_caught', 0 ) ),
			'wpcode_customizations'     => $this->get_customizations_data( (int) $counts->publish ),
		);

		if ( empty( $snippets_data['wpcode_total_snippets'] ) ) {
			// If there are no snippets to look at then we can return early.
			return $snippets_data;
		}
		global $wpdb;

		// One generator name per snippet made with a WPCode Generator, out of the same total as above.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Weekly cron, one query instead of one per snippet.
		$generators = $wpdb->get_col(
			"SELECT MIN( pm.meta_value ) FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_key = '_wpcode_generator' AND p.post_type = 'wpcode' AND p.post_status IN ( 'publish', 'draft' )
			GROUP BY pm.post_id"
		);

		// Each generator is listed once, so the list stays small on sites with many generated snippets.
		$snippets_data['wpcode_generated_snippets'] = count( $generators );
		$snippets_data['wpcode_generators']         = array_values( array_unique( $generators ) );

		return $snippets_data;
	}

	/**
	 * Count what the site publishes with WPCode, for the "customizations published" metric.
	 *
	 * Sends labels and counts only, never code, titles or notes. Snippet counts cover active snippets
	 * and use aggregate queries, so the cost stays flat on sites with many snippets.
	 *
	 * @param int $active_snippets The number of active snippets.
	 *
	 * @return array
	 * @since 2.4.3
	 */
	public function get_customizations_data( $active_snippets ) {
		$terms = $this->count_active_snippet_terms();

		$by_type  = $terms['wpcode_type'];
		$untyped  = $active_snippets - array_sum( $by_type );
		$features = $this->count_active_snippet_features();

		if ( $untyped > 0 ) {
			$by_type['none'] = $untyped;
		}

		// Snippets without an auto-insert location use the Shortcode insert method.
		$features['shortcode'] = max( 0, $active_snippets - array_sum( $terms['wpcode_location'] ) );

		// Only Pro applies these, so settings left by an import or a Pro install do not count in Lite.
		if ( 'pro' !== $this->get_type() ) {
			$features['schedule']     = 0;
			$features['device_type']  = 0;
			$features['load_as_file'] = 0;
		}

		return array(
			'snippets_by_type'     => $by_type,
			'snippets_by_location' => $terms['wpcode_location'],
			'snippets_by_source'   => $this->count_active_snippet_sources(),
			'features'             => array(
				'conditional_logic' => $features['conditional_logic'],
				'schedule'          => $features['schedule'],
				'device_type'       => $features['device_type'],
				'shortcode'         => $features['shortcode'],
				'load_as_file'      => $features['load_as_file'],
			),
			'hf_slots_filled'      => $this->count_hf_slots_filled(),
			'pixels_configured'    => $this->get_pixels_configured(),
		);
	}

	/**
	 * Count active snippets per code type and per auto-insert location.
	 *
	 * @return array Counts keyed by taxonomy, then by term slug.
	 * @since 2.4.3
	 */
	private function count_active_snippet_terms() {
		global $wpdb;

		$counts = array(
			'wpcode_type'     => array(),
			'wpcode_location' => array(),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Weekly cron aggregate, no user input.
		$rows = $wpdb->get_results(
			"SELECT tt.taxonomy, t.slug, COUNT( DISTINCT p.ID ) AS total
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
			INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
			INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
			WHERE p.post_type = 'wpcode' AND p.post_status = 'publish' AND tt.taxonomy IN ( 'wpcode_type', 'wpcode_location' )
			GROUP BY tt.taxonomy, t.slug"
		);

		foreach ( (array) $rows as $row ) {
			$counts[ $row->taxonomy ][ $row->slug ] = (int) $row->total;
		}

		return $counts;
	}

	/**
	 * Count active snippets using each feature WPCode tracks.
	 *
	 * Device type "any" and an empty schedule are stored on every snippet saved in Pro, so only real values count.
	 *
	 * @return array Counts keyed by feature.
	 * @since 2.4.3
	 */
	private function count_active_snippet_features() {
		global $wpdb;

		$features = array(
			'_wpcode_conditional_logic_enabled' => 'conditional_logic',
			'_wpcode_schedule'                  => 'schedule',
			'_wpcode_device_type'               => 'device_type',
			'_wpcode_load_as_file'              => 'load_as_file',
		);
		$counts   = array_fill_keys( array_values( $features ), 0 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Weekly cron aggregate, no user input.
		$rows = $wpdb->get_results(
			"SELECT pm.meta_key, COUNT( DISTINCT pm.post_id ) AS total
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE p.post_type = 'wpcode' AND p.post_status = 'publish' AND (
				( pm.meta_key = '_wpcode_conditional_logic_enabled' AND pm.meta_value = '1' )
				OR ( pm.meta_key = '_wpcode_device_type' AND pm.meta_value IN ( 'desktop', 'mobile' ) )
				OR ( pm.meta_key = '_wpcode_schedule' AND pm.meta_value REGEXP '\"(start|end)\";s:[1-9]' )
				OR ( pm.meta_key = '_wpcode_load_as_file' AND pm.meta_value = '1' AND p.ID IN (
					SELECT tr.object_id FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
					INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
					WHERE tt.taxonomy = 'wpcode_type' AND t.slug IN ( 'css', 'js', 'scss' )
				) )
			)
			GROUP BY pm.meta_key"
		);

		foreach ( (array) $rows as $row ) {
			if ( isset( $features[ $row->meta_key ] ) ) {
				$counts[ $features[ $row->meta_key ] ] = (int) $row->total;
			}
		}

		return $counts;
	}

	/**
	 * Count active snippets by where they came from.
	 *
	 * A snippet counts once, under the first marker it has in this order: pack, library, generator,
	 * Abilities API, AI. Pack snippets also carry a library id, and AI can improve a library snippet.
	 *
	 * @return array Counts keyed by source.
	 * @since 2.4.3
	 */
	private function count_active_snippet_sources() {
		global $wpdb;

		$counts = array_fill_keys( array( 'pack', 'library', 'generator', 'abilities', 'ai', 'custom' ), 0 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Weekly cron aggregate, no user input.
		$rows = $wpdb->get_results( 'SELECT source, COUNT( * ) AS total FROM ( ' . $this->get_active_snippet_sources_query() . ' ) sources GROUP BY source' );

		foreach ( (array) $rows as $row ) {
			if ( isset( $counts[ $row->source ] ) ) {
				$counts[ $row->source ] = (int) $row->total;
			}
		}

		return $counts;
	}

	/**
	 * Get the query that lists each active snippet id with its source.
	 *
	 * @return string SQL selecting ID and source.
	 * @since 2.4.3
	 */
	protected function get_active_snippet_sources_query() {
		global $wpdb;

		return "SELECT p.ID,
			CASE
				WHEN MAX( pm.meta_key = '_wpcode_pack_slug' AND pm.meta_value <> '' ) = 1 THEN 'pack'
				WHEN MAX( pm.meta_key = '_wpcode_library_id' AND CAST( pm.meta_value AS UNSIGNED ) > 0 ) = 1 THEN 'library'
				WHEN MAX( pm.meta_key = '_wpcode_generator' AND pm.meta_value <> '' ) = 1 THEN 'generator'
				WHEN MAX( pm.meta_key = '_wpcode_created_via' AND pm.meta_value = 'abilities' ) = 1 THEN 'abilities'
				WHEN MAX( pm.meta_key = '_wpcode_ai_generated' AND pm.meta_value = '1' ) = 1 THEN 'ai'
				ELSE 'custom'
			END AS source
			FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
				AND pm.meta_key IN ( '_wpcode_pack_slug', '_wpcode_library_id', '_wpcode_generator', '_wpcode_created_via', '_wpcode_ai_generated' )
			WHERE p.post_type = 'wpcode' AND p.post_status = 'publish'
			GROUP BY p.ID";
	}

	/**
	 * Count the Header & Footer slots that output code, using the same check as the output.
	 *
	 * @return int From 0 to 3.
	 * @since 2.4.3
	 */
	private function count_hf_slots_filled() {
		$filled = 0;

		foreach ( array( 'header', 'body', 'footer' ) as $slot ) {
			$code = get_option( 'ihaf_insert_' . $slot );
			if ( is_string( $code ) && ! empty( trim( $code ) ) ) {
				++$filled;
			}
		}

		return $filled;
	}

	/**
	 * Get the Conversion Pixels providers that output their pixel on the site.
	 *
	 * The addon decides, since its settings stay behind when it is deactivated.
	 *
	 * @return string[] Provider slugs, like "facebook".
	 * @since 2.4.3
	 */
	private function get_pixels_configured() {
		if ( ! defined( 'WPCODE_PIXEL_VERSION' ) || ! function_exists( 'wpcode_pixel' ) || empty( wpcode_pixel()->auto_insert->types ) ) {
			return array();
		}

		$configured = array();
		foreach ( wpcode_pixel()->auto_insert->types as $type ) {
			try {
				if ( ! empty( $type->type ) && method_exists( $type, 'get_global_header_snippets' ) && ! empty( $type->get_global_header_snippets() ) ) {
					$configured[] = sanitize_key( $type->type );
				}
			} catch ( Throwable $e ) {
				// A pixel filter written for page requests can throw in cron; skip that pixel, keep the ping.
				continue;
			}
		}

		return array_values( array_unique( $configured ) );
	}
}
