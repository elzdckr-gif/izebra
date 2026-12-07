<?php
/**
 * Class WPCode_Usage_Tracking_Purpose - what custom code is for, as labels for the usage ping.
 *
 * @package WPCode
 */

/**
 * Builds the purpose fingerprint of the site's custom code: WordPress hook names and known script vendors.
 *
 * Only allowlisted labels and counts are sent. Hook names that are not WordPress core hooks or known plugin
 * prefixes count as custom_hook, because invented hooks can carry client or project names.
 */
class WPCode_Usage_Tracking_Purpose {

	/**
	 * Most recent active snippets scanned.
	 *
	 * @var int
	 */
	const MAX_SNIPPETS = 200;

	/**
	 * Bytes of code scanned per snippet.
	 *
	 * @var int
	 */
	const MAX_BYTES = 65536;

	/**
	 * Entries sent per list.
	 *
	 * @var int
	 */
	const MAX_ENTRIES = 50;

	/**
	 * Functions whose first argument is a hook name.
	 *
	 * @var string[]
	 */
	const HOOK_FUNCTIONS = array( 'add_action', 'add_filter', 'remove_action', 'remove_filter', 'remove_all_actions', 'remove_all_filters' );

	/**
	 * Hook name prefixes of known plugins.
	 *
	 * @var string[]
	 */
	const PLUGIN_PREFIXES = array(
		'woocommerce_',
		'wc_',
		'elementor/',
		'elementor_',
		'gform_',
		'wpforms_',
		'wpcf7_',
		'edd_',
		'mepr_',
		'mepr-',
		'learndash_',
		'acf/',
		'fluentform/',
		'fluentform_',
		'ninja_forms_',
		'rank_math/',
		'wpseo_',
		'aioseo_',
		'bp_',
		'bbp_',
		'pmpro_',
		'llms_',
		'tutor_',
		'tribe_',
		'wpml_',
		'astra_',
		'kadence_',
		'fl_builder_',
		'jetpack_',
		'wpcode_',
		'wpconsent_',
		'monsterinsights_',
	);

	/**
	 * Plugin hooks named after something the site chose (a query id, an endpoint, a status), sent as the family.
	 *
	 * @var string[] Pattern => label.
	 */
	const DYNAMIC_HOOKS = array(
		'#^elementor/query/#'                             => 'elementor/query/*',
		'#^gform_field_value_#'                           => 'gform_field_value_*',
		'#^woocommerce_account_.+_endpoint$#'             => 'woocommerce_account_*_endpoint',
		'#^woocommerce_order_status_#'                    => 'woocommerce_order_status_*',
		'#^woocommerce_email_recipient_#'                 => 'woocommerce_email_recipient_*',
		'#^woocommerce_update_options_payment_gateways_#' => 'woocommerce_update_options_payment_gateways_*',
		'#^wc_ajax_#'                                     => 'wc_ajax_*',
		'#^edd_gateway_#'                                 => 'edd_gateway_*',
	);

	/**
	 * WordPress core hooks commonly used in custom code.
	 *
	 * @var string[]
	 */
	const CORE_HOOKS = array(
		// Actions.
		'init',
		'wp_loaded',
		'plugins_loaded',
		'setup_theme',
		'after_setup_theme',
		'widgets_init',
		'wp',
		'parse_request',
		'send_headers',
		'template_redirect',
		'wp_head',
		'wp_body_open',
		'wp_footer',
		'wp_enqueue_scripts',
		'wp_print_scripts',
		'wp_print_styles',
		'wp_print_footer_scripts',
		'admin_enqueue_scripts',
		'login_enqueue_scripts',
		'enqueue_block_editor_assets',
		'enqueue_block_assets',
		'admin_init',
		'admin_menu',
		'network_admin_menu',
		'admin_bar_menu',
		'wp_before_admin_bar_render',
		'admin_head',
		'admin_footer',
		'admin_notices',
		'admin_print_styles',
		'admin_print_scripts',
		'wp_dashboard_setup',
		'add_meta_boxes',
		'save_post',
		'wp_insert_post',
		'transition_post_status',
		'publish_post',
		'before_delete_post',
		'delete_post',
		'wp_trash_post',
		'pre_get_posts',
		'wp_login',
		'wp_logout',
		'wp_login_failed',
		'login_init',
		'login_form',
		'login_head',
		'login_footer',
		'register_form',
		'user_register',
		'profile_update',
		'delete_user',
		'show_user_profile',
		'edit_user_profile',
		'personal_options_update',
		'edit_user_profile_update',
		'comment_post',
		'wp_insert_comment',
		'rest_api_init',
		'customize_register',
		'customize_preview_init',
		'after_switch_theme',
		'switch_theme',
		'wp_mail_failed',
		'phpmailer_init',
		'activated_plugin',
		'deactivated_plugin',
		'upgrader_process_complete',
		'shutdown',
		// Filters.
		'the_content',
		'the_title',
		'the_excerpt',
		'excerpt_length',
		'excerpt_more',
		'body_class',
		'post_class',
		'admin_body_class',
		'wp_nav_menu_items',
		'wp_nav_menu_args',
		'nav_menu_css_class',
		'widget_text',
		'widget_title',
		'upload_mimes',
		'wp_handle_upload_prefilter',
		'wp_check_filetype_and_ext',
		'sanitize_file_name',
		'intermediate_image_sizes',
		'intermediate_image_sizes_advanced',
		'big_image_size_threshold',
		'jpeg_quality',
		'wp_editor_set_quality',
		'image_size_names_choose',
		'wp_get_attachment_image_attributes',
		'wp_calculate_image_srcset',
		'wp_lazy_loading_enabled',
		'login_redirect',
		'logout_redirect',
		'login_headerurl',
		'login_headertext',
		'login_errors',
		'authenticate',
		'wp_mail',
		'wp_mail_from',
		'wp_mail_from_name',
		'wp_mail_content_type',
		'comments_open',
		'pings_open',
		'comment_form_defaults',
		'comment_text',
		'document_title_parts',
		'document_title_separator',
		'pre_get_document_title',
		'wp_title',
		'script_loader_tag',
		'style_loader_tag',
		'script_loader_src',
		'style_loader_src',
		'wp_resource_hints',
		'xmlrpc_enabled',
		'xmlrpc_methods',
		'rest_authentication_errors',
		'rest_endpoints',
		'wp_headers',
		'query_vars',
		'request',
		'posts_where',
		'posts_join',
		'posts_orderby',
		'posts_search',
		'redirect_canonical',
		'wp_redirect',
		'allowed_redirect_hosts',
		'user_contactmethods',
		'manage_posts_columns',
		'manage_pages_columns',
		'manage_users_columns',
		'manage_media_columns',
		'admin_footer_text',
		'update_footer',
		'show_admin_bar',
		'wp_revisions_to_keep',
		'heartbeat_settings',
		'use_block_editor_for_post',
		'use_block_editor_for_post_type',
		'use_widgets_block_editor',
		'block_categories_all',
		'allowed_block_types_all',
		'render_block',
		'register_post_type_args',
		'register_taxonomy_args',
		'template_include',
		'single_template',
		'page_template',
		'archive_template',
		'get_avatar',
		'get_the_archive_title',
		'the_permalink',
		'post_link',
		'post_type_link',
		'term_link',
		'author_link',
		'wp_sitemaps_enabled',
		'wp_robots',
		'robots_txt',
		'auto_update_plugin',
		'auto_update_theme',
		'auto_update_core',
		'automatic_updater_disabled',
		'wp_is_application_passwords_available',
		'embed_oembed_html',
		'the_password_form',
		'protected_title_format',
		'private_title_format',
		'cron_schedules',
		'http_request_args',
		'pre_http_request',
		'wp_kses_allowed_html',
		'safe_style_css',
		'map_meta_cap',
		'user_has_cap',
		'editable_roles',
		'gettext',
		'ngettext',
		'locale',
	);

	/**
	 * Known script hosts and their vendor labels. A host matches itself and its subdomains.
	 *
	 * @var string[]
	 */
	const VENDOR_HOSTS = array(
		'googletagmanager.com'      => 'google_tag_manager',
		'google-analytics.com'      => 'google_analytics',
		'googleadservices.com'      => 'google_ads',
		'googletagservices.com'     => 'google_ads',
		'doubleclick.net'           => 'google_ads',
		'googlesyndication.com'     => 'google_adsense',
		'connect.facebook.net'      => 'meta_pixel',
		'clarity.ms'                => 'microsoft_clarity',
		'bat.bing.com'              => 'microsoft_ads',
		'hotjar.com'                => 'hotjar',
		'hs-scripts.com'            => 'hubspot',
		'hs-analytics.net'          => 'hubspot',
		'hsforms.net'               => 'hubspot',
		'snap.licdn.com'            => 'linkedin_insight',
		'analytics.tiktok.com'      => 'tiktok_pixel',
		'pinimg.com'                => 'pinterest_tag',
		'ct.pinterest.com'          => 'pinterest_tag',
		'sc-static.net'             => 'snapchat_pixel',
		'ads-twitter.com'           => 'x_pixel',
		'redditstatic.com'          => 'reddit_pixel',
		'bzrcdn.openai.com'         => 'openai_pixel',
		'cloudflareinsights.com'    => 'cloudflare_analytics',
		'plausible.io'              => 'plausible',
		'matomo.cloud'              => 'matomo',
		'segment.com'               => 'segment',
		'posthog.com'               => 'posthog',
		'amplitude.com'             => 'amplitude',
		'mixpanel.com'              => 'mixpanel',
		'mxpnl.com'                 => 'mixpanel',
		'fullstory.com'             => 'fullstory',
		'mouseflow.com'             => 'mouseflow',
		'crazyegg.com'              => 'crazy_egg',
		'luckyorange.com'           => 'lucky_orange',
		'adroll.com'                => 'adroll',
		'taboola.com'               => 'taboola',
		'outbrain.com'              => 'outbrain',
		'criteo.com'                => 'criteo',
		'criteo.net'                => 'criteo',
		'youtube.com'               => 'youtube',
		'youtube-nocookie.com'      => 'youtube',
		'vimeo.com'                 => 'vimeo',
		'fonts.googleapis.com'      => 'google_fonts',
		'fonts.gstatic.com'         => 'google_fonts',
		'maps.googleapis.com'       => 'google_maps',
		'recaptcha.net'             => 'recaptcha',
		'challenges.cloudflare.com' => 'cloudflare_turnstile',
		'cdn.jsdelivr.net'          => 'jsdelivr',
		'cdnjs.cloudflare.com'      => 'cdnjs',
		'unpkg.com'                 => 'unpkg',
		'code.jquery.com'           => 'jquery_cdn',
		'js.stripe.com'             => 'stripe',
		'paypal.com'                => 'paypal',
		'paypalobjects.com'         => 'paypal',
		'intercom.io'               => 'intercom',
		'intercomcdn.com'           => 'intercom',
		'crisp.chat'                => 'crisp',
		'tawk.to'                   => 'tawk',
		'zdassets.com'              => 'zendesk',
		'tidio.co'                  => 'tidio',
		'drift.com'                 => 'drift',
		'driftt.com'                => 'drift',
		'livechatinc.com'           => 'livechat',
		'onesignal.com'             => 'onesignal',
		'omappapi.com'              => 'optinmonster',
		'chimpstatic.com'           => 'mailchimp',
		'list-manage.com'           => 'mailchimp',
		'klaviyo.com'               => 'klaviyo',
		'cookiebot.com'             => 'cookiebot',
		'cookieyes.com'             => 'cookieyes',
		'cdn-cookieyes.com'         => 'cookieyes',
		'calendly.com'              => 'calendly',
		'typeform.com'              => 'typeform',
		'trustpilot.com'            => 'trustpilot',
		'elfsightcdn.com'           => 'elfsight',
		'elfsight.com'              => 'elfsight',
		'sharethis.com'             => 'sharethis',
		'disqus.com'                => 'disqus',
	);

	/**
	 * Build the purpose fingerprint.
	 *
	 * @param string $sources_query SQL selecting the ID and source of each active snippet.
	 *
	 * @return array With scanned (items read), hooks (name => items using it) and vendors (label => items using it).
	 * @since 2.4.3
	 */
	public function get_data( $sources_query ) {
		$hooks   = array();
		$vendors = array();
		$scanned = 0;

		foreach ( $this->get_code_items( $sources_query ) as $item ) {
			++$scanned;

			if ( in_array( $item['type'], array( 'php', 'universal' ), true ) ) {
				foreach ( $this->get_hook_labels( $item['code'], $item['type'] ) as $label ) {
					$hooks[ $label ] = isset( $hooks[ $label ] ) ? $hooks[ $label ] + 1 : 1;
				}
			}

			foreach ( $this->get_vendor_labels( $item['code'] ) as $label ) {
				$vendors[ $label ] = isset( $vendors[ $label ] ) ? $vendors[ $label ] + 1 : 1;
			}
		}

		return array(
			'scanned' => $scanned,
			'hooks'   => $this->top_entries( $hooks ),
			'vendors' => $this->top_entries( $vendors ),
		);
	}

	/**
	 * Read the code to scan: the most recent active custom, AI and Abilities API snippets, then the filled Header & Footer slots.
	 *
	 * @param string $sources_query SQL selecting the ID and source of each active snippet.
	 *
	 * @return Generator Items with type and code.
	 * @since 2.4.3
	 */
	private function get_code_items( $sources_query ) {
		global $wpdb;

		$query = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The sources query is built from table names only.
			"SELECT s.ID, t.slug AS code_type FROM ( {$sources_query} ) s
			INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = s.ID
			INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'wpcode_type'
			INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
			WHERE s.source IN ( 'custom', 'ai', 'abilities' )
			ORDER BY s.ID DESC
			LIMIT %d",
			self::MAX_SNIPPETS
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Weekly cron, prepared above.
		$snippets = $wpdb->get_results( $query );

		$types = wp_list_pluck( (array) $snippets, 'code_type', 'ID' );

		// Read the code in small batches, so a page of large snippets never sits in memory at once.
		foreach ( array_chunk( array_map( 'absint', array_keys( $types ) ), 25 ) as $ids ) {
			$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Weekly cron, one %d placeholder per id.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, LEFT( post_content, %d ) AS code FROM {$wpdb->posts} WHERE ID IN ( {$placeholders} )", array_merge( array( self::MAX_BYTES ), $ids ) ) );

			foreach ( (array) $rows as $row ) {
				yield array(
					'type' => $types[ $row->ID ],
					'code' => substr( $row->code, 0, self::MAX_BYTES ),
				);
			}
		}

		foreach ( array( 'header', 'body', 'footer' ) as $slot ) {
			$code = get_option( 'ihaf_insert_' . $slot );
			if ( is_string( $code ) && ! empty( trim( $code ) ) ) {
				yield array(
					'type' => 'html',
					'code' => substr( wp_unslash( $code ), 0, self::MAX_BYTES ),
				);
			}
		}
	}

	/**
	 * Get the hook labels one PHP or universal snippet uses, each once.
	 *
	 * Only literal hook names passed to the hook functions count; dynamic names are skipped.
	 *
	 * @param string $code      The snippet code.
	 * @param string $code_type The code type: php or universal.
	 *
	 * @return string[]
	 * @since 2.4.3
	 */
	private function get_hook_labels( $code, $code_type ) {
		if ( ! function_exists( 'token_get_all' ) || ( false === stripos( $code, 'add_' ) && false === stripos( $code, 'remove_' ) ) ) {
			return array();
		}

		// PHP snippets run as PHP code; universal snippets start as HTML, as the executors run them.
		$source = 'universal' === $code_type ? $code : '<?php ' . WPCode_Snippet_Execute::normalize_code( $code, 'php' );
		// On PHP 7, code cut inside a comment raises a compile warning that no error handler can catch.
		$tokens = @token_get_all( $source ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$labels = array();
		$prev   = null;
		$before = null;

		foreach ( $tokens as $index => $token ) {
			if ( $this->is_ignorable( $token ) ) {
				continue;
			}

			if ( $this->is_hook_function( $token ) && ! $this->is_member_or_declaration( $prev, $before ) ) {
				$name = $this->get_literal_first_argument( $tokens, $index + 1 );
				if ( null !== $name ) {
					$labels[ $this->get_hook_label( $name ) ] = true;
				}
			}

			$before = $prev;
			$prev   = $token;
		}

		return array_keys( $labels );
	}

	/**
	 * Whether a token is whitespace or a comment.
	 *
	 * @param array|string $token A token from token_get_all().
	 *
	 * @return bool
	 */
	private function is_ignorable( $token ) {
		return is_array( $token ) && in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true );
	}

	/**
	 * Whether a token is a call name of one of the hook functions, with or without a leading backslash.
	 *
	 * @param array|string $token A token from token_get_all().
	 *
	 * @return bool
	 */
	private function is_hook_function( $token ) {
		if ( ! is_array( $token ) ) {
			return false;
		}

		$name_tokens = array( T_STRING );
		if ( defined( 'T_NAME_FULLY_QUALIFIED' ) ) {
			$name_tokens[] = constant( 'T_NAME_FULLY_QUALIFIED' );
		}

		return in_array( $token[0], $name_tokens, true ) && in_array( strtolower( ltrim( $token[1], '\\' ) ), self::HOOK_FUNCTIONS, true );
	}

	/**
	 * Whether the tokens before the name make it a method call, a declaration or another namespace's function.
	 *
	 * @param array|string|null $prev   The previous significant token.
	 * @param array|string|null $before The significant token before that.
	 *
	 * @return bool
	 */
	private function is_member_or_declaration( $prev, $before ) {
		if ( ! is_array( $prev ) ) {
			return false;
		}

		// On PHP 7, Foo\add_action() and namespace\add_action() arrive as separate tokens; \add_action() is the global one.
		if ( T_NS_SEPARATOR === $prev[0] ) {
			return is_array( $before ) && in_array( $before[0], array( T_STRING, T_NAMESPACE ), true );
		}

		$tokens = array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST );
		if ( defined( 'T_NULLSAFE_OBJECT_OPERATOR' ) ) {
			$tokens[] = constant( 'T_NULLSAFE_OBJECT_OPERATOR' );
		}

		return in_array( $prev[0], $tokens, true );
	}

	/**
	 * Get the first argument of a call when it is a plain string literal.
	 *
	 * @param array $tokens The tokens.
	 * @param int   $index  The index right after the function name.
	 *
	 * @return string|null The literal, or null when the call has no literal first argument.
	 */
	private function get_literal_first_argument( $tokens, $index ) {
		$expected = array( '(', T_CONSTANT_ENCAPSED_STRING );
		$literal  = null;
		$count    = count( $tokens );

		for ( ; $index < $count; $index++ ) {
			$token = $tokens[ $index ];
			if ( $this->is_ignorable( $token ) ) {
				continue;
			}

			if ( empty( $expected ) ) {
				// The literal must be the whole argument: followed by a comma or the closing parenthesis.
				return in_array( $token, array( ',', ')' ), true ) ? $literal : null;
			}

			$want = array_shift( $expected );
			if ( '(' === $want && '(' === $token ) {
				continue;
			}
			if ( T_CONSTANT_ENCAPSED_STRING === $want && is_array( $token ) && T_CONSTANT_ENCAPSED_STRING === $token[0] ) {
				$literal = substr( $token[1], 1, -1 );
				continue;
			}

			return null;
		}

		return null;
	}

	/**
	 * Get the label sent for a hook name: the name for core hooks and known plugin prefixes, or custom_hook.
	 *
	 * @param string $name The hook name.
	 *
	 * @return string
	 */
	private function get_hook_label( $name ) {
		// ACF field hooks name the field after the hook, like acf/load_field/name=price; keep only the hook.
		$name = preg_replace( '#^(acf/.+?)/(?:name|key|type)=.*$#', '$1', $name );

		if ( ! preg_match( '/^[A-Za-z0-9_.\/:-]{1,100}$/', $name ) ) {
			return 'custom_hook';
		}

		// Plugins add form or field ids to hook names, like gform_field_validation_12_4.
		$name = preg_replace( '/(?:[_\/-]\d+)+$/', '', $name );

		foreach ( self::DYNAMIC_HOOKS as $pattern => $label ) {
			if ( preg_match( $pattern, $name ) ) {
				return $label;
			}
		}

		if ( in_array( $name, self::CORE_HOOKS, true ) ) {
			return $name;
		}

		foreach ( self::PLUGIN_PREFIXES as $prefix ) {
			if ( 0 === strpos( $name, $prefix ) ) {
				return $name;
			}
		}

		return 'custom_hook';
	}

	/**
	 * Get the vendor labels of the known script hosts a piece of code loads, each once.
	 *
	 * @param string $code The code.
	 *
	 * @return string[]
	 */
	private function get_vendor_labels( $code ) {
		// Matches //host and https://host, also when the slashes are escaped in JSON (\/\/host).
		if ( ! preg_match_all( '#(?:\\\\?/){2}([a-z0-9][a-z0-9.-]*\.[a-z]{2,})#i', $code, $matches ) ) {
			return array();
		}

		$labels = array();
		foreach ( array_unique( array_map( 'strtolower', $matches[1] ) ) as $host ) {
			foreach ( self::VENDOR_HOSTS as $vendor_host => $label ) {
				if ( $host === $vendor_host || substr( $host, -strlen( '.' . $vendor_host ) ) === '.' . $vendor_host ) {
					$labels[ $label ] = true;
					break;
				}
			}
		}

		return array_keys( $labels );
	}

	/**
	 * Keep the most used entries of a label => count list.
	 *
	 * @param array $counts Label => count.
	 *
	 * @return array At most MAX_ENTRIES entries, most used first.
	 */
	private function top_entries( $counts ) {
		arsort( $counts );

		return array_slice( $counts, 0, self::MAX_ENTRIES, true );
	}
}
