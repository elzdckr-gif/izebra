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

	if ( $action === 'apply_hero_and_blog_covers' ) {
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}

		$raw_body = file_get_contents( 'php://input' );
		$payload  = json_decode( $raw_body, true );
		if ( ! is_array( $payload ) ) {
			wp_send_json_error( array( 'message' => 'Invalid JSON payload' ), 400 );
		}

		$upload_dir = wp_upload_dir();
		$target_dir = trailingslashit( $upload_dir['basedir'] ) . '2026/12';
		if ( ! file_exists( $target_dir ) ) {
			wp_mkdir_p( $target_dir );
		}

		$insert_media = function( $filename, $b64, $title, $alt ) use ( $target_dir ) {
			$bin = base64_decode( $b64 );
			if ( ! $bin ) {
				return new WP_Error( 'decode_failed', 'Failed to decode ' . $filename );
			}
			$safe_name = sanitize_file_name( $filename );
			$file_path = trailingslashit( $target_dir ) . $safe_name;
			file_put_contents( $file_path, $bin );

			$existing = $GLOBALS['wpdb']->get_var(
				$GLOBALS['wpdb']->prepare(
					"SELECT post_id FROM {$GLOBALS['wpdb']->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1",
					'2026/12/' . $safe_name
				)
			);
			if ( $existing ) {
				$attach_id = (int) $existing;
			} else {
				$filetype  = wp_check_filetype( basename( $file_path ), null );
				$attach_id = wp_insert_attachment(
					array(
						'guid'           => content_url( 'uploads/2026/12/' . $safe_name ),
						'post_mime_type' => $filetype['type'] ? $filetype['type'] : 'image/jpeg',
						'post_title'     => $title,
						'post_content'   => '',
						'post_status'    => 'inherit',
					),
					$file_path
				);
			}
			if ( ! is_wp_error( $attach_id ) && $attach_id ) {
				$meta = wp_generate_attachment_metadata( $attach_id, $file_path );
				wp_update_attachment_metadata( $attach_id, $meta );
				update_post_meta( $attach_id, '_wp_attachment_image_alt', $alt );
			}
			return $attach_id;
		};

		$results = array();

		if ( ! empty( $payload['hero_banner_b64'] ) ) {
			$hero_id  = $insert_media(
				'baner-drukarnia-warszawa-aqua.jpg',
				$payload['hero_banner_b64'],
				'Drukarnia Warszawa z dostawą – iZebra.pl',
				'Drukarnia Warszawa z dostawą – szybki druk online wizytówek i ulotek iZebra.pl'
			);
			$hero_url = wp_get_attachment_url( $hero_id );
			$home     = get_post( 70494 );
			if ( $home && $hero_url ) {
				$replaced_count = 0;
				$new_content    = preg_replace(
					'/(<[^>]*class=["\'][^"\']*iz-home-hero-media[^"\']*["\'][^>]*>.*?<img[^>]*\bsrc=["\'])([^"\']+)(["\'])/is',
					'$1' . esc_url_raw( $hero_url ) . '$3',
					$home->post_content,
					1,
					$replaced_count
				);
				if ( $replaced_count > 0 && $new_content !== $home->post_content ) {
					$GLOBALS['wpdb']->update(
						$GLOBALS['wpdb']->posts,
						array( 'post_content' => $new_content ),
						array( 'ID' => 70494 )
					);
					clean_post_cache( 70494 );
				}
				$results['hero'] = array(
					'attach_id' => $hero_id,
					'url'       => $hero_url,
					'replaced'  => (int) $replaced_count,
				);
			}
		}

		$cover_ids = array();
		if ( ! empty( $payload['blog_covers'] ) && is_array( $payload['blog_covers'] ) ) {
			foreach ( $payload['blog_covers'] as $key => $b64 ) {
				$fname            = 'blog-cover-' . sanitize_key( $key ) . '-aqua.jpg';
				$cover_ids[ $key ] = $insert_media(
					$fname,
					$b64,
					'Poradnik poligraficzny iZebra.pl – ' . strtoupper( $key ),
					'Drukarnia iZebra.pl Warszawa – poradnik poligraficzny'
				);
			}
		}

		$assigned_posts = array();
		if ( ! empty( $cover_ids ) ) {
			$posts = get_posts(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
				)
			);
			foreach ( $posts as $p ) {
				$thumb_id    = (int) get_post_thumbnail_id( $p->ID );
				$needs_cover = ( $thumb_id <= 0 );
				if ( $thumb_id > 0 ) {
					$meta = wp_get_attachment_metadata( $thumb_id );
					if ( is_array( $meta ) && isset( $meta['height'] ) && (int) $meta['height'] < 150 ) {
						$needs_cover = true;
					}
				}
				if ( ! $needs_cover ) {
					continue;
				}
				$haystack = strtolower( $p->post_name . ' ' . $p->post_title );
				$pick     = 'drukarnia';
				if ( strpos( $haystack, 'wizytowk' ) !== false ) {
					$pick = 'wizytowki';
				} elseif ( strpos( $haystack, 'ulotk' ) !== false || strpos( $haystack, 'plakat' ) !== false || strpos( $haystack, 'naklejk' ) !== false || strpos( $haystack, 'kalendarz' ) !== false ) {
					$pick = 'ulotki';
				} elseif ( strpos( $haystack, 'dtp' ) !== false || strpos( $haystack, 'pdf' ) !== false || strpos( $haystack, 'spad' ) !== false || strpos( $haystack, 'cmyk' ) !== false || strpos( $haystack, 'plik' ) !== false ) {
					$pick = 'dtp';
				}
				if ( empty( $cover_ids[ $pick ] ) ) {
					$pick = array_key_first( $cover_ids );
				}
				if ( ! empty( $cover_ids[ $pick ] ) ) {
					set_post_thumbnail( $p->ID, $cover_ids[ $pick ] );
					$assigned_posts[] = array(
						'id'    => $p->ID,
						'slug'  => $p->post_name,
						'cover' => $pick,
					);
				}
			}
		}
		$results['blog_covers']    = $cover_ids;
		$results['assigned_posts'] = $assigned_posts;

		wp_send_json_success( $results );
	}

	if ( $action === 'enhance_product_thumbnails' ) {
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}

		$offset = isset( $_REQUEST['offset'] ) ? max( 0, (int) $_REQUEST['offset'] ) : 0;
		$limit  = isset( $_REQUEST['limit'] ) ? max( 1, min( 15, (int) $_REQUEST['limit'] ) ) : 5;

		$product_ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'offset'         => $offset,
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		);

		$upload_dir = wp_upload_dir();
		$target_dir = trailingslashit( $upload_dir['basedir'] ) . '2026/12';
		if ( ! file_exists( $target_dir ) ) {
			wp_mkdir_p( $target_dir );
		}

		$processed = array();
		foreach ( $product_ids as $pid ) {
			$post          = get_post( $pid );
			$orig_thumb_id = (int) get_post_meta( $pid, '_iz_orig_thumbnail_id', true );
			if ( $orig_thumb_id <= 0 ) {
				$orig_thumb_id = (int) get_post_thumbnail_id( $pid );
				if ( $orig_thumb_id > 0 ) {
					update_post_meta( $pid, '_iz_orig_thumbnail_id', $orig_thumb_id );
				}
			}
			if ( $orig_thumb_id <= 0 ) {
				$processed[] = array( 'id' => $pid, 'slug' => $post->post_name, 'status' => 'no_thumb' );
				continue;
			}
			$src_path = get_attached_file( $orig_thumb_id );
			if ( ! $src_path || ! file_exists( $src_path ) ) {
				$processed[] = array( 'id' => $pid, 'slug' => $post->post_name, 'status' => 'file_missing' );
				continue;
			}
			$info = @getimagesize( $src_path );
			if ( ! $info ) {
				$processed[] = array( 'id' => $pid, 'slug' => $post->post_name, 'status' => 'bad_image' );
				continue;
			}
			$src_img = null;
			if ( $info[2] === IMAGETYPE_JPEG ) {
				$src_img = @imagecreatefromjpeg( $src_path );
			} elseif ( $info[2] === IMAGETYPE_PNG ) {
				$src_img = @imagecreatefrompng( $src_path );
			} elseif ( $info[2] === IMAGETYPE_WEBP && function_exists( 'imagecreatefromwebp' ) ) {
				$src_img = @imagecreatefromwebp( $src_path );
			}
			if ( ! $src_img ) {
				$processed[] = array( 'id' => $pid, 'slug' => $post->post_name, 'status' => 'gd_open_failed' );
				continue;
			}

			$w     = imagesx( $src_img );
			$h     = imagesy( $src_img );
			$min_x = $w;
			$min_y = $h;
			$max_x = -1;
			$max_y = -1;

			for ( $y = 0; $y < $h; $y += 2 ) {
				for ( $x = 0; $x < $w; $x += 2 ) {
					$rgba = imagecolorat( $src_img, $x, $y );
					$a    = ( $rgba >> 24 ) & 0x7F;
					if ( $a > 115 ) {
						continue;
					}
					$r   = ( $rgba >> 16 ) & 0xFF;
					$g   = ( $rgba >> 8 ) & 0xFF;
					$b   = $rgba & 0xFF;
					$lum = ( 0.299 * $r + 0.587 * $g + 0.114 * $b );
					if ( $lum <= 236 ) {
						if ( $x < $min_x ) { $min_x = $x; }
						if ( $y < $min_y ) { $min_y = $y; }
						if ( $x > $max_x ) { $max_x = $x; }
						if ( $y > $max_y ) { $max_y = $y; }
					}
				}
			}

			if ( $max_x <= $min_x || $max_y <= $min_y ) {
				$min_x = 0;
				$min_y = 0;
				$max_x = $w - 1;
				$max_y = $h - 1;
			}

			$crop_w = $max_x - $min_x + 1;
			$crop_h = $max_y - $min_y + 1;

			$work  = imagecreatetruecolor( $crop_w, $crop_h );
			$white = imagecolorallocate( $work, 255, 255, 255 );
			imagefill( $work, 0, 0, $white );

			for ( $yy = 0; $yy < $crop_h; $yy++ ) {
				for ( $xx = 0; $xx < $crop_w; $xx++ ) {
					$rgba = imagecolorat( $src_img, $min_x + $xx, $min_y + $yy );
					$a    = ( $rgba >> 24 ) & 0x7F;
					if ( $a > 110 ) {
						imagesetpixel( $work, $xx, $yy, $white );
						continue;
					}
					$r = ( $rgba >> 16 ) & 0xFF;
					$g = ( $rgba >> 8 ) & 0xFF;
					$b = $rgba & 0xFF;
					if ( $a > 0 && $info[2] === IMAGETYPE_PNG ) {
						$alpha_ratio = $a / 127.0;
						$r           = (int) round( $r * ( 1 - $alpha_ratio ) + 255 * $alpha_ratio );
						$g           = (int) round( $g * ( 1 - $alpha_ratio ) + 255 * $alpha_ratio );
						$b           = (int) round( $b * ( 1 - $alpha_ratio ) + 255 * $alpha_ratio );
					}
					$lum = ( 0.299 * $r + 0.587 * $g + 0.114 * $b );
					if ( $lum > 241 && ( max( $r, $g, $b ) - min( $r, $g, $b ) ) < 16 ) {
						imagesetpixel( $work, $xx, $yy, $white );
						continue;
					}
					$max_gb = max( $g, $b );
					if ( ( $r - $max_gb ) > 28 && $r > 105 ) {
						$strength = min( 1.0, ( $r - $max_gb ) / 120.0 );
						$nr       = (int) round( $r * ( 1 - $strength ) + 0 * $strength );
						$ng       = (int) round( $g * ( 1 - $strength ) + 168 * $strength );
						$nb       = (int) round( $b * ( 1 - $strength ) + 181 * $strength );
						if ( $r > 190 ) {
							$nr = 0;
							$ng = 168;
							$nb = 181;
						}
						$col = imagecolorallocate( $work, max( 0, min( 255, $nr ) ), max( 0, min( 255, $ng ) ), max( 0, min( 255, $nb ) ) );
						imagesetpixel( $work, $xx, $yy, $col );
						continue;
					}
					$col = imagecolorallocate( $work, $r, $g, $b );
					imagesetpixel( $work, $xx, $yy, $col );
				}
			}

			$canvas_size = 800;
			$target_max  = (int) round( $canvas_size * 0.82 );
			$scale       = min( $target_max / max( 1, $crop_w ), $target_max / max( 1, $crop_h ) );
			$dst_w       = max( 1, (int) round( $crop_w * $scale ) );
			$dst_h       = max( 1, (int) round( $crop_h * $scale ) );
			$dst_x       = (int) floor( ( $canvas_size - $dst_w ) / 2 );
			$dst_y       = (int) floor( ( $canvas_size - $dst_h ) / 2 );

			$canvas = imagecreatetruecolor( $canvas_size, $canvas_size );
			$cwhite = imagecolorallocate( $canvas, 255, 255, 255 );
			imagefill( $canvas, 0, 0, $cwhite );
			imagecopyresampled( $canvas, $work, $dst_x, $dst_y, 0, 0, $dst_w, $dst_h, $crop_w, $crop_h );

			$out_name = 'prod-aqua-' . sanitize_title( $post->post_name ) . '.jpg';
			$out_path = trailingslashit( $target_dir ) . $out_name;
			imagejpeg( $canvas, $out_path, 90 );

			imagedestroy( $src_img );
			imagedestroy( $work );
			imagedestroy( $canvas );

			$existing_id = $GLOBALS['wpdb']->get_var(
				$GLOBALS['wpdb']->prepare(
					"SELECT post_id FROM {$GLOBALS['wpdb']->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1",
					'2026/12/' . $out_name
				)
			);
			if ( $existing_id ) {
				$new_attach_id = (int) $existing_id;
			} else {
				$new_attach_id = wp_insert_attachment(
					array(
						'guid'           => content_url( 'uploads/2026/12/' . $out_name ),
						'post_mime_type' => 'image/jpeg',
						'post_title'     => $post->post_title . ' – iZebra.pl',
						'post_content'   => '',
						'post_status'    => 'inherit',
					),
					$out_path
				);
			}
			if ( ! is_wp_error( $new_attach_id ) && $new_attach_id ) {
				$meta = wp_generate_attachment_metadata( $new_attach_id, $out_path );
				wp_update_attachment_metadata( $new_attach_id, $meta );
				$orig_alt = get_post_meta( $orig_thumb_id, '_wp_attachment_image_alt', true );
				update_post_meta( $new_attach_id, '_wp_attachment_image_alt', $orig_alt ? $orig_alt : $post->post_title );
				set_post_thumbnail( $pid, $new_attach_id );
			}

			$processed[] = array(
				'id'        => $pid,
				'slug'      => $post->post_name,
				'status'    => 'ok',
				'new_thumb' => $new_attach_id,
				'crop_box'  => "{$crop_w}x{$crop_h}",
			);
		}

		wp_send_json_success(
			array(
				'offset'    => $offset,
				'limit'     => $limit,
				'processed' => $processed,
			)
		);
	}

	if ( $action === 'cleanup_plugins' ) {
		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! function_exists( 'delete_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$candidates = array(
			'wp-popups-lite/wp-popups-lite.php',
			'sliding-widgets/sliding-widgets.php',
			'bootstrap-for-contact-form-7/bootstrap-for-contact-form-7.php',
			'wp-2fa/wp-2fa.php',
		);

		$wc_customizer_opts = get_option( 'wc_customizer_active_customizations', null );
		$wc_cust_safe       = ( empty( $wc_customizer_opts ) || ( is_array( $wc_customizer_opts ) && count( $wc_customizer_opts ) === 0 ) );
		if ( $wc_cust_safe ) {
			$candidates[] = 'woocommerce-customizer/woocommerce-customizer.php';
		}

		$installed   = get_plugins();
		$to_remove   = array();
		$backup_info = 'skipped';
		foreach ( $candidates as $pfile ) {
			if ( isset( $installed[ $pfile ] ) ) {
				$to_remove[] = $pfile;
			}
		}

		if ( ! empty( $to_remove ) ) {
			$backup_dir = WP_CONTENT_DIR . '/iz-db-backups';
			if ( ! file_exists( $backup_dir ) ) {
				wp_mkdir_p( $backup_dir );
			}
			$zip_path = $backup_dir . '/removed-plugins-' . gmdate( 'Ymd-His' ) . '.zip';
			if ( class_exists( 'ZipArchive' ) ) {
				$zip = new ZipArchive();
				if ( $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) === true ) {
					foreach ( $to_remove as $pfile ) {
						$slug_dir = WP_PLUGIN_DIR . '/' . dirname( $pfile );
						if ( is_dir( $slug_dir ) ) {
							$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $slug_dir, RecursiveDirectoryIterator::SKIP_DOTS ) );
							foreach ( $it as $file ) {
								$local = dirname( $pfile ) . '/' . substr( $file->getPathname(), strlen( $slug_dir ) + 1 );
								$zip->addFile( $file->getPathname(), str_replace( '\\', '/', $local ) );
							}
						}
					}
					$zip->close();
					$backup_info = basename( $zip_path );
				}
			}

			deactivate_plugins( $to_remove, true );
			$del_res = delete_plugins( $to_remove );
		} else {
			$del_res = true;
		}

		wp_send_json_success(
			array(
				'removed'          => $to_remove,
				'wc_customizer'    => $wc_customizer_opts,
				'backup_zip'       => $backup_info,
				'delete_result'    => is_wp_error( $del_res ) ? $del_res->get_error_message() : 'ok',
				'active_remaining' => count( get_option( 'active_plugins', array() ) ),
			)
		);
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
