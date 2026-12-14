<?php
/**
 * Plugin Name: iZebra – Rank Math + WPBakery content renderer
 * Description: In the classic editor, feeds Rank Math's content analysis with rendered HTML
 *              (shortcodes expanded) instead of raw WPBakery shortcodes. Falls back to the
 *              original content on any error.
 * Version:     1.0.0
 *
 * Mechanism:
 *  - JS: registers a synchronous `rank_math_content` filter. It returns rendered HTML from a cache
 *    keyed by the raw content; on a cache miss it returns the raw content and (debounced) asks the
 *    server to render it, then asks Rank Math to refresh.
 *  - PHP: admin-ajax endpoint (nonce + edit_post capability) that renders shortcodes via do_shortcode().
 *  - Score: Rank Math itself recalculates the score after our refresh and saves rank_math_seo_score
 *    when the post is saved/updated; this plugin intentionally does not write the score.
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'IZ_RankMath_WPBakery_Content' ) ) {

	final class IZ_RankMath_WPBakery_Content {

		const ACTION    = 'iz_rm_render_content';
		const MAX_BYTES = 1048576; // 1 MB of raw content.

		public static function init() {
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
			add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax_render' ) );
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

			$config = array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::ACTION,
				'postId'  => $post_id,
				'nonce'   => wp_create_nonce( self::ACTION . '_' . $post_id ),
				'delay'   => 1000,
			);

			// wp-hooks is a dependency of Rank Math's editor scripts, so it is loaded before they run.
			wp_enqueue_script( 'wp-hooks' );
			wp_add_inline_script(
				'wp-hooks',
				'window.izRmRender = ' . wp_json_encode( $config ) . ';' . self::js(),
				'after'
			);
		}

		/**
		 * Client-side part.
		 */
		private static function js() {
			return <<<'JS'
(function () {
	var cfg = window.izRmRender;
	if (!cfg || !window.wp || !wp.hooks) { return; }

	var cache = {};      // raw -> rendered HTML
	var failed = {};     // raw -> true (do not retry the same content)
	var timer = null;
	var inflight = null; // raw content currently requested

	function refresh() {
		try {
			if (window.rankMathEditor && typeof rankMathEditor.refresh === 'function') {
				rankMathEditor.refresh('content');
			}
		} catch (e) { /* ignore */ }
	}

	function request(raw) {
		if (inflight === raw) { return; }
		inflight = raw;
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
					refresh();
				} else {
					failed[raw] = true;
				}
			})
			.catch(function () { failed[raw] = true; })
			.then(function () { if (inflight === raw) { inflight = null; } });
	}

	function schedule(raw) {
		clearTimeout(timer);
		timer = setTimeout(function () { request(raw); }, cfg.delay);
	}

	wp.hooks.addFilter('rank_math_content', 'izebra/wpbakery-render', function (content) {
		if (typeof content !== 'string' || content === '') { return content; }
		// Nothing to render if there are no shortcodes.
		if (content.indexOf('[') === -1) { return content; }
		if (Object.prototype.hasOwnProperty.call(cache, content)) { return cache[content]; }
		if (!failed[content]) { schedule(content); }
		return content; // fallback: original content
	}, 20);
})();
JS;
		}

		/**
		 * Server-side renderer.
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

			$prev_post = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
			$level     = ob_get_level();
			$html      = '';

			try {
				$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
				setup_postdata( $post );

				// In AJAX context WPBakery does not register its shortcodes automatically.
				if ( class_exists( 'WPBMap' ) && method_exists( 'WPBMap', 'addAllMappedShortcodes' ) ) {
					WPBMap::addAllMappedShortcodes();
				}

				ob_start();
				$html = do_shortcode( wpautop( $raw ) );
				$extra = ob_get_clean();
				if ( is_string( $extra ) && '' !== $extra ) {
					$html .= $extra;
				}

				// Remove only <script>/<style>/<noscript>; keep classes and other attributes for the analyzer.
				// The HTML is only returned to the same logged-in editor for analysis, never stored or printed on the front end.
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

			if ( '' === trim( wp_strip_all_tags( $html ) ) && false === stripos( $html, '<img' ) ) {
				wp_send_json_error( array( 'message' => 'empty_render' ) );
			}

			wp_send_json_success( array( 'html' => $html ) );
		}
	}

	IZ_RankMath_WPBakery_Content::init();
}
