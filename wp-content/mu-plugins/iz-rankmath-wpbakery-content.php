<?php
/**
 * Plugin Name: iZebra – Rank Math + WPBakery content renderer & TOC bridge
 * Description: Feeds Rank Math's content analysis with pre-rendered HTML (WPBakery shortcodes expanded,
 *              WooCommerce product short descriptions & gallery image alts included) and registers
 *              iZebra Aqua's built-in Table of Contents (.iz-toc-box) for Rank Math researches.
 * Version:     1.1.0
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'IZ_RankMath_WPBakery_Content' ) ) {

	final class IZ_RankMath_WPBakery_Content {

		const ACTION    = 'iz_rm_render_content';
		const MAX_BYTES = 1048576; // 1 MB of raw content.

		public static function init() {
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
			add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax_render' ) );
			add_filter( 'rank_math/researches/toc_plugins', array( __CLASS__, 'register_builtin_toc' ), 20 );
		}

		/**
		 * Informuje Rank Math Content Analysis, że motyw izebra-aqua zapewnia wbudowany Spis Treści (.iz-toc-box).
		 */
		public static function register_builtin_toc( $toc_plugins ) {
			if ( ! is_array( $toc_plugins ) ) {
				$toc_plugins = array();
			}
			$toc_plugins['seo-by-rank-math/rank-math.php'] = 'iZebra Aqua Built-in TOC (.iz-toc-box)';
			return $toc_plugins;
		}

		/**
		 * Renderuje treść (WPBakery shortcody + krótki opis i alty galerii WooCommerce) bezpiecznie dla analizatora Rank Math.
		 */
		public static function render_for_analyzer( $post, $raw_content ) {
			if ( ! ( $post instanceof WP_Post ) ) {
				return '';
			}

			$prev_post = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
			$level     = ob_get_level();
			$html      = '';

			try {
				$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
				setup_postdata( $post );

				if ( class_exists( 'WPBMap' ) && method_exists( 'WPBMap', 'addAllMappedShortcodes' ) ) {
					WPBMap::addAllMappedShortcodes();
				}

				ob_start();
				$prepared = shortcode_unautop( wpautop( (string) $raw_content ) );
				$html     = do_shortcode( $prepared );
				$extra    = ob_get_clean();
				if ( is_string( $extra ) && '' !== $extra ) {
					$html .= $extra;
				}

				// Dla produktów WooCommerce dołącz krótki opis (excerpt) oraz alty zdjęć z galerii produktu
				if ( $post->post_type === 'product' ) {
					$excerpt = trim( (string) $post->post_excerpt );
					if ( $excerpt !== '' ) {
						$excerpt_html = do_shortcode( shortcode_unautop( wpautop( $excerpt ) ) );
						$html         = $excerpt_html . "\n" . $html;
					}
					$gallery_ids = array_filter( array_map( 'absint', explode( ',', (string) get_post_meta( $post->ID, '_product_image_gallery', true ) ) ) );
					$thumb_id    = (int) get_post_thumbnail_id( $post->ID );
					if ( $thumb_id > 0 ) {
						array_unshift( $gallery_ids, $thumb_id );
					}
					$gallery_ids = array_values( array_unique( $gallery_ids ) );
					foreach ( array_slice( $gallery_ids, 0, 6 ) as $att_id ) {
						$src = wp_get_attachment_url( $att_id );
						$alt = trim( (string) get_post_meta( $att_id, '_wp_attachment_image_alt', true ) );
						if ( $src && $alt !== '' && stripos( $html, $alt ) === false ) {
							$html .= "\n" . '<img src="' . esc_url( $src ) . '" alt="' . esc_attr( $alt ) . '" />';
						}
					}
				}

				// Usuń <script>/<style>/<noscript> — pozostaw wyłącznie czysty HTML do analizy
				$html = preg_replace( '#<(script|style|noscript)\b[^>]*>.*?</\1>#is', '', (string) $html );
			} catch ( \Throwable $e ) {
				while ( ob_get_level() > $level ) {
					ob_end_clean();
				}
				$html = '';
			}

			if ( $prev_post ) {
				$GLOBALS['post'] = $prev_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
				setup_postdata( $prev_post );
			} else {
				wp_reset_postdata();
			}

			return (string) $html;
		}

		/**
		 * Load only on the post edit screen, and only when Rank Math is active.
		 */
		public static function enqueue( $hook ) {
			if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
				return;
			}
			if ( ! defined( 'RANK_MATH_VERSION' ) ) {
				return;
			}
			$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
			if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}

			$post             = get_post( $post_id );
			$initial_raw      = ( $post instanceof WP_Post ) ? (string) $post->post_content : '';
			$initial_rendered = '';

			// Natychmiastowy pre-render na starcie edytora (eliminuje opóźnienie 1s i zaniżony wynik przy szybkim zapisie)
			if ( $post instanceof WP_Post && ( strpos( $initial_raw, '[' ) !== false || $post->post_type === 'product' ) ) {
				$rendered = self::render_for_analyzer( $post, $initial_raw );
				if ( '' !== trim( wp_strip_all_tags( $rendered ) ) || false !== stripos( $rendered, '<img' ) ) {
					$initial_rendered = $rendered;
				}
			}

			$config = array(
				'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
				'action'          => self::ACTION,
				'postId'          => $post_id,
				'postType'        => ( $post instanceof WP_Post ) ? (string) $post->post_type : '',
				'nonce'           => wp_create_nonce( self::ACTION . '_' . $post_id ),
				'delay'           => 650,
				'initialRaw'      => $initial_raw,
				'initialRendered' => $initial_rendered,
			);

			wp_enqueue_script( 'wp-hooks' );
			wp_add_inline_script(
				'wp-hooks',
				'window.izRmRender = ' . wp_json_encode( $config ) . ';' . self::js(),
				'after'
			);
		}

		/**
		 * Client-side part (pre-warmed cache + AJAX refresh for live edits).
		 */
		private static function js() {
			return <<<'JS'
(function () {
	var cfg = window.izRmRender;
	if (!cfg || !window.wp || !wp.hooks) { return; }

	var cache = {};
	var failed = {};
	var timer = null;
	var inflight = null;

	function normKey(s) {
		return typeof s === 'string' ? s.replace(/\r\n/g, '\n').trim() : '';
	}

	if (cfg.initialRendered && cfg.initialRaw) {
		cache[cfg.initialRaw] = cfg.initialRendered;
		cache[normKey(cfg.initialRaw)] = cfg.initialRendered;
	}

	function refresh() {
		try {
			if (window.rankMathEditor && typeof rankMathEditor.refresh === 'function') {
				rankMathEditor.refresh('content');
			}
		} catch (e) { /* ignore */ }
	}

	function request(raw) {
		var key = normKey(raw);
		if (inflight === key) { return; }
		inflight = key;
		var body = new URLSearchParams();
		body.append('action', cfg.action);
		body.append('post_id', cfg.postId);
		body.append('nonce', cfg.nonce);
		body.append('content', raw);

		fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.ok ? r.json() : Promise.reject(new Error('HTTP ' + r.status)); })
			.then(function (res) {
				if (res && res.success && res.data && typeof res.data.html === 'string' && res.data.html.length) {
					cache[raw] = res.data.html;
					cache[key] = res.data.html;
					refresh();
				} else {
					failed[key] = true;
				}
			})
			.catch(function () { failed[key] = true; })
			.then(function () { if (inflight === key) { inflight = null; } });
	}

	function schedule(raw) {
		clearTimeout(timer);
		timer = setTimeout(function () { request(raw); }, cfg.delay);
	}

	wp.hooks.addFilter('rank_math_content', 'izebra/wpbakery-render', function (content) {
		if (typeof content !== 'string' || content === '') { return content; }
		var key = normKey(content);
		if (Object.prototype.hasOwnProperty.call(cache, content)) { return cache[content]; }
		if (Object.prototype.hasOwnProperty.call(cache, key)) { return cache[key]; }
		if (content.indexOf('[') === -1 && cfg.postType !== 'product') { return content; }
		if (!failed[key]) { schedule(content); }
		return content;
	}, 20);
})();
JS;
		}

		/**
		 * Server-side renderer for live edits via admin-ajax.
		 */
		public static function ajax_render() {
			$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification

			if ( ! $post_id ) {
				wp_send_json_error( array( 'message' => 'bad_request' ), 400 );
			}
			if ( ! check_ajax_referer( self::ACTION . '_' . $post_id, 'nonce', false ) ) {
				wp_send_json_error( array( 'message' => 'bad_nonce' ), 403 );
			}
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
			}

			$raw = isset( $_POST['content'] ) ? wp_unslash( $_POST['content'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			if ( ! is_string( $raw ) || '' === $raw || strlen( $raw ) > self::MAX_BYTES ) {
				wp_send_json_error( array( 'message' => 'bad_content' ), 400 );
			}

			$post = get_post( $post_id );
			if ( ! $post ) {
				wp_send_json_error( array( 'message' => 'no_post' ), 404 );
			}

			$html = self::render_for_analyzer( $post, $raw );
			if ( '' === trim( wp_strip_all_tags( $html ) ) && false === stripos( $html, '<img' ) ) {
				wp_send_json_error( array( 'message' => 'empty_render' ) );
			}

			wp_send_json_success( array( 'html' => $html ) );
		}
	}

	IZ_RankMath_WPBakery_Content::init();
}
