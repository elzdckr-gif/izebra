<?php
/**
 * Temporary authenticated helper for Phase-3 Aqua Splash unification:
 * - Full backups (DB .sql.gz, suave-child .zip, uploads .zip)
 * - 1:1 SEO baseline snapshot & comparison
 * - Plugin audit & safe cleanup
 * - Media attachment creation / thumbnail regeneration
 * - WooCommerce email live HTML preview
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', function() {
	if ( ! isset( $_GET['iz_p3_ops'] ) || empty( $_GET['action'] ) ) {
		return;
	}

	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}

	header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
	header( 'X-Robots-Tag: noindex, nofollow' );

	$raw_token = '';
	if ( ! empty( $_SERVER['HTTP_X_IZ_SEO_TOKEN'] ) ) {
		$raw_token = trim( (string) wp_unslash( $_SERVER['HTTP_X_IZ_SEO_TOKEN'] ) );
	} elseif ( function_exists( 'iz_auto_seo_read_token' ) ) {
		$raw_token = iz_auto_seo_read_token();
	}

	$verified = false;
	if ( function_exists( 'iz_auto_seo_verify_token' ) ) {
		$verified = iz_auto_seo_verify_token( $raw_token );
	} else {
		$stored = get_option( 'iz_seo_api_token_hash', '' );
		if ( $raw_token !== '' && is_string( $stored ) && $stored !== '' ) {
			$verified = hash_equals( strtolower( $stored ), hash( 'sha256', $raw_token ) );
		}
	}

	if ( ! $verified ) {
		header( 'Content-Type: application/json; charset=utf-8' );
		status_header( 403 );
		echo wp_json_encode( array( 'ok' => false, 'error' => 'Unauthorized' ) );
		exit;
	}

	$action = sanitize_key( (string) $_GET['action'] );

	if ( $action === 'preview_email' ) {
		if ( ! function_exists( 'WC' ) ) {
			status_header( 500 );
			echo 'WC unavailable';
			exit;
		}
		header( 'Content-Type: text/html; charset=utf-8' );
		$orders = wc_get_orders( array( 'limit' => 1, 'orderby' => 'date', 'order' => 'DESC' ) );
		$order  = ! empty( $orders ) ? $orders[0] : null;
		$mailer = WC()->mailer();
		$emails = $mailer->get_emails();
		$type   = isset( $_GET['type'] ) ? sanitize_key( (string) $_GET['type'] ) : 'customer_processing_order';
		$target = null;
		foreach ( $emails as $em ) {
			if ( $em->id === $type ) {
				$target = $em;
				break;
			}
		}
		if ( ! $target && ! empty( $emails ) ) {
			$target = reset( $emails );
		}
		if ( $target && $order ) {
			$target->object = $order;
			$target->placeholders['{order_date}']   = wc_format_datetime( $order->get_date_created() );
			$target->placeholders['{order_number}'] = $order->get_order_number();
			$html = $target->get_content_html();
			$html = $target->style_inline( $html );
			echo $html;
		} else {
			echo '<p>No order or email template found.</p>';
		}
		exit;
	}

	header( 'Content-Type: application/json; charset=utf-8' );

	if ( $action === 'baseline_and_backup' ) {
		@set_time_limit( 180 );
		$do_backup = isset( $_GET['backup'] ) ? ( $_GET['backup'] === '1' ) : true;

		$backup_dir = function_exists( 'iz_db_cleaner_get_backup_dir' )
			? iz_db_cleaner_get_backup_dir()
			: ( WP_CONTENT_DIR . '/uploads/iz-db-backups' );
		if ( ! is_dir( $backup_dir ) ) {
			wp_mkdir_p( $backup_dir );
		}

		$backups = array();
		if ( $do_backup ) {
			// 1. DB backup
			if ( function_exists( 'iz_db_cleaner_backup_database' ) ) {
				$backups['db'] = iz_db_cleaner_backup_database();
			}

			// Helper zip function
			$zip_folder = function( $src_dir, $zip_name, $prefix, $excludes = array() ) use ( $backup_dir ) {
				$res = array( 'ok' => false, 'file' => $zip_name, 'files' => 0 );
				if ( ! class_exists( 'ZipArchive' ) || ! is_dir( $src_dir ) ) {
					return $res;
				}
				$zip_path = trailingslashit( $backup_dir ) . $zip_name;
				$zip      = new ZipArchive();
				if ( $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) === true ) {
					$real = realpath( $src_dir );
					$plen = strlen( $real ) + 1;
					$it   = new RecursiveIteratorIterator(
						new RecursiveDirectoryIterator( $real, RecursiveDirectoryIterator::SKIP_DOTS ),
						RecursiveIteratorIterator::SELF_FIRST
					);
					$cnt = 0;
					foreach ( $it as $item ) {
						$full = $item->getRealPath();
						$rel  = str_replace( '\\', '/', substr( $full, $plen ) );
						$skip = false;
						foreach ( (array) $excludes as $ex ) {
							if ( $ex !== '' && strpos( $rel, $ex ) === 0 ) {
								$skip = true;
								break;
							}
						}
						if ( $skip ) {
							continue;
						}
						$entry = $prefix . '/' . $rel;
						if ( $item->isDir() ) {
							$zip->addEmptyDir( $entry );
						} else {
							$zip->addFile( $full, $entry );
							$cnt++;
						}
					}
					$zip->close();
					if ( file_exists( $zip_path ) ) {
						$res['ok']    = true;
						$res['files'] = $cnt;
						$res['bytes'] = (int) filesize( $zip_path );
					}
				}
				return $res;
			};

			$ts = gmdate( 'Ymd-His' );
			$backups['theme_child'] = $zip_folder( get_stylesheet_directory(), 'theme-suave-child-' . $ts . '.zip', 'suave-child' );
			$backups['uploads_2026'] = $zip_folder( WP_CONTENT_DIR . '/uploads/2026', 'uploads-2026-' . $ts . '.zip', 'uploads/2026' );
			$backups['uploads_makiety'] = $zip_folder( WP_CONTENT_DIR . '/uploads/makiety', 'uploads-makiety-' . $ts . '.zip', 'uploads/makiety' );
		}

		// 2. SEO Baseline Snapshot
		$seo_posts = get_posts( array(
			'post_type'      => array( 'page', 'post', 'product' ),
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'ID',
			'order'          => 'ASC',
		) );

		$baseline        = array();
		$posts_no_thumb  = array();
		$products_media  = array();
		foreach ( $seo_posts as $p ) {
			$content = (string) $p->post_content;
			$item    = array(
				'ID'            => (int) $p->ID,
				'post_type'     => $p->post_type,
				'slug'          => $p->post_name,
				'url'           => get_permalink( $p->ID ),
				'title'         => $p->post_title,
				'rm_title'      => (string) get_post_meta( $p->ID, 'rank_math_title', true ),
				'rm_desc'       => (string) get_post_meta( $p->ID, 'rank_math_description', true ),
				'rm_kw'         => (string) get_post_meta( $p->ID, 'rank_math_focus_keyword', true ),
				'rm_canonical'  => (string) get_post_meta( $p->ID, 'rank_math_canonical_url', true ),
				'rm_robots'     => get_post_meta( $p->ID, 'rank_math_robots', true ),
				'content_len'   => strlen( $content ),
				'content_md5'   => md5( $content ),
				'thumb_id'      => (int) get_post_thumbnail_id( $p->ID ),
			);
			$baseline[] = $item;

			if ( $p->post_type === 'post' ) {
				$posts_no_thumb[] = array(
					'ID'       => (int) $p->ID,
					'slug'     => $p->post_name,
					'title'    => $p->post_title,
					'thumb_id' => (int) get_post_thumbnail_id( $p->ID ),
					'thumb'    => get_the_post_thumbnail_url( $p->ID, 'medium' ),
				);
			}
			if ( $p->post_type === 'product' && function_exists( 'wc_get_product' ) ) {
				$prod = wc_get_product( $p->ID );
				$gal  = $prod ? $prod->get_gallery_image_ids() : array();
				$tid  = (int) get_post_thumbnail_id( $p->ID );
				$meta = $tid ? wp_get_attachment_metadata( $tid ) : array();
				$products_media[] = array(
					'ID'          => (int) $p->ID,
					'slug'        => $p->post_name,
					'title'       => $p->post_title,
					'thumb_id'    => $tid,
					'thumb_url'   => wp_get_attachment_url( $tid ),
					'width'       => isset( $meta['width'] ) ? (int) $meta['width'] : 0,
					'height'      => isset( $meta['height'] ) ? (int) $meta['height'] : 0,
					'gallery_ids' => $gal,
				);
			}
		}
		update_option( 'iz_phase3_seo_baseline', $baseline, false );

		// 3. Plugins Audit
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all_plugins    = get_plugins();
		$active_plugins = (array) get_option( 'active_plugins', array() );
		$plugins_audit  = array();
		foreach ( $all_plugins as $file => $pdata ) {
			$plugins_audit[] = array(
				'file'    => $file,
				'name'    => isset( $pdata['Name'] ) ? $pdata['Name'] : $file,
				'version' => isset( $pdata['Version'] ) ? $pdata['Version'] : '',
				'active'  => in_array( $file, $active_plugins, true ),
			);
		}

		// 4. Key pages content audit (home 70494, zebra 1948, centrum pomocy 70837)
		$home_post = get_post( (int) get_option( 'page_on_front' ) );
		$home_banner = '';
		if ( $home_post && preg_match( '/iz-home-hero-media[\s\S]{0,600}<img[^>]+src=["\']([^"\']+)["\']/', $home_post->post_content, $bm ) ) {
			$home_banner = $bm[1];
		}

		status_header( 200 );
		echo wp_json_encode( array(
			'ok'              => true,
			'wp_version'      => get_bloginfo( 'version' ),
			'backups'         => $backups,
			'seo_count'       => count( $baseline ),
			'plugins'         => $plugins_audit,
			'blog_posts'      => $posts_no_thumb,
			'products_media'  => $products_media,
			'home_id'         => (int) get_option( 'page_on_front' ),
			'home_banner_img' => $home_banner,
			'email_opts'      => array(
				'base'   => get_option( 'woocommerce_email_base_color' ),
				'header' => get_option( 'woocommerce_email_header_image' ),
				'bg'     => get_option( 'woocommerce_email_background_color' ),
				'body'   => get_option( 'woocommerce_email_body_background_color' ),
				'text'   => get_option( 'woocommerce_email_text_color' ),
			),
		), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
		exit;
	}

	if ( $action === 'check_plugin_usage' ) {
		global $wpdb;
		$usage = array(
			'kiwi_shortcode'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status='publish' AND post_content LIKE '%logo-carousel%'" ),
			'spu_popups_count'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='spucpt' AND post_status='publish'" ),
			'woosidebars_count'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='sidebar' AND post_status='publish'" ),
			'sliding_widgets_opt' => get_option( 'sliding_widgets_options', null ),
			'wc_customizer_opts'  => $wpdb->get_results( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'wc_customizer%'", ARRAY_A ),
			'wpcode_snippets'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='wpcode' AND post_status='publish'" ),
			'ihaf_headers'        => get_option( 'ihaf_insert_header', '' ) !== '' || get_option( 'ihaf_insert_footer', '' ) !== '',
		);
		status_header( 200 );
		echo wp_json_encode( array( 'ok' => true, 'usage' => $usage ), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
		exit;
	}

	if ( $action === 'compare_seo' ) {
		$baseline = get_option( 'iz_phase3_seo_baseline', array() );
		if ( ! is_array( $baseline ) || empty( $baseline ) ) {
			status_header( 400 );
			echo wp_json_encode( array( 'ok' => false, 'error' => 'Baseline missing' ) );
			exit;
		}
		$diffs = array();
		foreach ( $baseline as $b ) {
			$p = get_post( $b['ID'] );
			if ( ! $p || $p->post_status !== 'publish' ) {
				$diffs[] = array( 'ID' => $b['ID'], 'issue' => 'missing_or_unpublished' );
				continue;
			}
			$cur_url  = get_permalink( $p->ID );
			$cur_rmt  = (string) get_post_meta( $p->ID, 'rank_math_title', true );
			$cur_rmd  = (string) get_post_meta( $p->ID, 'rank_math_description', true );
			$cur_rmk  = (string) get_post_meta( $p->ID, 'rank_math_focus_keyword', true );
			$cur_len  = strlen( (string) $p->post_content );
			if ( $cur_url !== $b['url'] ) {
				$diffs[] = array( 'ID' => $p->ID, 'field' => 'url', 'before' => $b['url'], 'after' => $cur_url );
			}
			if ( $cur_rmt !== $b['rm_title'] ) {
				$diffs[] = array( 'ID' => $p->ID, 'field' => 'rm_title', 'before' => $b['rm_title'], 'after' => $cur_rmt );
			}
			if ( $cur_rmd !== $b['rm_desc'] ) {
				$diffs[] = array( 'ID' => $p->ID, 'field' => 'rm_desc', 'before' => $b['rm_desc'], 'after' => $cur_rmd );
			}
			if ( $cur_rmk !== $b['rm_kw'] ) {
				$diffs[] = array( 'ID' => $p->ID, 'field' => 'rm_kw', 'before' => $b['rm_kw'], 'after' => $cur_rmk );
			}
			if ( $cur_len < $b['content_len'] - 50 ) {
				$diffs[] = array( 'ID' => $p->ID, 'field' => 'content_shorter', 'before' => $b['content_len'], 'after' => $cur_len );
			}
		}
		status_header( 200 );
		echo wp_json_encode( array( 'ok' => true, 'checked' => count( $baseline ), 'diffs_count' => count( $diffs ), 'diffs' => $diffs ), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
		exit;
	}

	if ( $action === 'clear_caches' ) {
		if ( function_exists( 'iz_clear_all_caches' ) ) {
			iz_clear_all_caches();
		} else {
			if ( class_exists( 'autoptimizeCache' ) ) { autoptimizeCache::clearall(); }
			if ( function_exists( 'wpfc_clear_all_cache' ) ) { wpfc_clear_all_cache( true ); }
			if ( function_exists( 'wp_cache_flush' ) ) { wp_cache_flush(); }
		}
		status_header( 200 );
		echo wp_json_encode( array( 'ok' => true ) );
		exit;
	}

	status_header( 400 );
	echo wp_json_encode( array( 'ok' => false, 'error' => 'Unknown action' ) );
	exit;
}, 20 );
