<?php
/**
 * One-time, non-destructive WooCommerce price list sync from inc/cennik-data.json.
 *
 * CRITICAL SAFETY RULE:
 * Existing variations that already have a price > 0 are NEVER overwritten.
 * Only missing variations / quantities / papers (Ekologiczny kraft 300g, Perłowy 300g) are created,
 * and EXPRESS products are strictly capped at <= 1000 szt.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function iz_child_sync_norm( $s ) {
	$s = mb_strtolower( trim( (string) $s ), 'UTF-8' );
	$s = str_replace( array( '×', '(', ')' ), array( 'x', ' ', ' ' ), $s );
	return trim( preg_replace( '/\s+/u', ' ', $s ) );
}

function iz_child_sync_map_zadruk( $excel_val, $existing_opts ) {
	$is_2 = ( mb_stripos( $excel_val, 'dwustron', 0, 'UTF-8' ) !== false || strpos( $excel_val, '4+4' ) !== false );
	foreach ( $existing_opts as $opt ) {
		if ( $is_2 && ( mb_stripos( $opt, 'dwustron', 0, 'UTF-8' ) !== false || strpos( $opt, '4+4' ) !== false ) ) {
			return $opt;
		}
		if ( ! $is_2 && ( mb_stripos( $opt, 'jednostron', 0, 'UTF-8' ) !== false || strpos( $opt, '4+0' ) !== false ) ) {
			return $opt;
		}
	}
	return $is_2 ? 'Dwustronny 4+4' : 'Jednostronny 4+0';
}

function iz_child_sync_map_finish( $excel_val, $existing_opts ) {
	$n = iz_child_sync_norm( $excel_val );
	if ( strpos( $n, 'brak' ) !== false ) {
		foreach ( $existing_opts as $opt ) {
			if ( mb_stripos( $opt, 'brak', 0, 'UTF-8' ) !== false ) {
				return $opt;
			}
		}
		return 'Brak (nie dotyczy)';
	}
	if ( strpos( $n, 'bez laminatu' ) !== false ) {
		foreach ( $existing_opts as $opt ) {
			if ( mb_stripos( $opt, 'kreda', 0, 'UTF-8' ) !== false || mb_stripos( $opt, 'bez laminatu', 0, 'UTF-8' ) !== false ) {
				return $opt;
			}
		}
		return 'Papier kreda mat 350g';
	}
	if ( strpos( $n, 'błysk' ) !== false || strpos( $n, 'blysk' ) !== false ) {
		foreach ( $existing_opts as $opt ) {
			if ( mb_stripos( $opt, 'błysz', 0, 'UTF-8' ) !== false || mb_stripos( $opt, 'blysz', 0, 'UTF-8' ) !== false ) {
				return $opt;
			}
		}
		return 'Laminat błyszczący 160mic';
	}
	if ( strpos( $n, 'soft' ) !== false ) {
		foreach ( $existing_opts as $opt ) {
			if ( mb_stripos( $opt, 'soft', 0, 'UTF-8' ) !== false ) {
				return $opt;
			}
		}
		return 'Laminat SOFT-TOUCH 200mic';
	}
	if ( strpos( $n, 'mat' ) !== false ) {
		foreach ( $existing_opts as $opt ) {
			if ( mb_stripos( $opt, 'matow', 0, 'UTF-8' ) !== false || mb_stripos( $opt, 'laminat mat', 0, 'UTF-8' ) !== false ) {
				return $opt;
			}
		}
		return 'Laminat matowy 200mic';
	}
	return $excel_val;
}

function iz_child_sync_map_format( $excel_val, $existing_opts ) {
	$code = '';
	if ( preg_match( '/^(A4|A5|A6|DL)\b/i', trim( $excel_val ), $m ) ) {
		$code = strtoupper( $m[1] );
	}
	foreach ( $existing_opts as $opt ) {
		if ( false !== stripos( $opt, 'składan' ) || false !== stripos( $opt, 'skladan' ) ) {
			continue;
		}
		if ( $code && preg_match( '/^' . preg_quote( $code, '/' ) . '\b/i', trim( $opt ) ) ) {
			return $opt;
		}
	}
	return $excel_val;
}

/**
 * Resolve attribute storage key (pa_* or custom slug) and ensure all required options are present.
 */
function iz_child_sync_ensure_attr_options( $product, $clean_name, $wanted_options ) {
	$attrs     = $product->get_attributes();
	$found_key = '';
	foreach ( $attrs as $k => $attr ) {
		$clean = sanitize_title( preg_replace( '/^pa_/', '', (string) $k ) );
		if ( $clean === $clean_name ) {
			$found_key = $k;
			break;
		}
	}

	if ( '' === $found_key ) {
		// Add as custom variation attribute.
		$attr = new WC_Product_Attribute();
		$attr->set_id( 0 );
		$attr->set_name( ucfirst( $clean_name ) );
		$attr->set_options( array_values( array_unique( $wanted_options ) ) );
		$attr->set_position( count( $attrs ) );
		$attr->set_visible( true );
		$attr->set_variation( true );
		$attrs[ sanitize_title( $clean_name ) ] = $attr;
		$product->set_attributes( $attrs );
		return array( 'key' => sanitize_title( $clean_name ), 'options' => $wanted_options, 'is_tax' => false );
	}

	$attr = $attrs[ $found_key ];
	if ( $attr->is_taxonomy() ) {
		$tax      = $attr->get_name();
		$cur_ids  = (array) $attr->get_options();
		$opt_strs = array();
		foreach ( $cur_ids as $tid ) {
			$term = get_term( (int) $tid, $tax );
			if ( $term && ! is_wp_error( $term ) ) {
				$opt_strs[] = $term->name;
			}
		}
		foreach ( $wanted_options as $w ) {
			$term = get_term_by( 'name', $w, $tax );
			if ( ! $term ) {
				$res = wp_insert_term( $w, $tax );
				if ( ! is_wp_error( $res ) && isset( $res['term_id'] ) ) {
					$cur_ids[]  = (int) $res['term_id'];
					$opt_strs[] = $w;
				}
			} elseif ( ! in_array( (int) $term->term_id, $cur_ids, true ) ) {
				$cur_ids[]  = (int) $term->term_id;
				$opt_strs[] = $term->name;
			}
		}
		$attr->set_options( array_values( array_unique( array_map( 'intval', $cur_ids ) ) ) );
		$attrs[ $found_key ] = $attr;
		$product->set_attributes( $attrs );
		return array( 'key' => $found_key, 'options' => array_values( array_unique( $opt_strs ) ), 'is_tax' => true );
	}

	$cur_opts = (array) $attr->get_options();
	$merged   = array_values( array_unique( array_merge( $cur_opts, $wanted_options ) ) );
	$attr->set_options( $merged );
	$attrs[ $found_key ] = $attr;
	$product->set_attributes( $attrs );
	return array( 'key' => $found_key, 'options' => $merged, 'is_tax' => false );
}

/**
 * Convert an option display string to the value stored in variation postmeta (slug for taxonomy, string for custom).
 */
function iz_child_sync_meta_val( $attr_info, $display_val ) {
	if ( empty( $attr_info['is_tax'] ) ) {
		return $display_val;
	}
	$term = get_term_by( 'name', $display_val, $attr_info['key'] );
	return ( $term && ! is_wp_error( $term ) ) ? $term->slug : sanitize_title( $display_val );
}

add_action( 'init', function() {
	if ( get_option( 'iz_cennik_sync_v1', '' ) === '1' ) {
		return;
	}
	if ( ! function_exists( 'wc_get_product' ) || ! class_exists( 'WC_Product_Variation' ) ) {
		return;
	}
	$json_file = get_stylesheet_directory() . '/inc/cennik-data.json';
	if ( ! file_exists( $json_file ) ) {
		return;
	}
	$data = json_decode( (string) file_get_contents( $json_file ), true );
	if ( ! is_array( $data ) ) {
		return;
	}

	$sync_product = function( $slug, $is_express, $rows, $type ) {
		$page = get_page_by_path( $slug, OBJECT, 'product' );
		if ( ! $page ) {
			return;
		}
		$product = wc_get_product( $page->ID );
		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			return;
		}

		$qtys_all = array();
		foreach ( $rows as $r ) {
			$q = (int) $r['qty'];
			if ( $is_express && $q > 1000 ) {
				continue;
			}
			$qtys_all[] = (string) $q;
		}
		$qtys_all = array_values( array_unique( $qtys_all ) );

		if ( 'wizytowki' === $type ) {
			$papier_info = iz_child_sync_ensure_attr_options( $product, 'papier', array( 'Kreda mat 350g', 'Ekologiczny kraft 300g', 'Perłowy 300g' ) );
			$finish_info = iz_child_sync_ensure_attr_options( $product, 'uszlachetnienie', array( 'Brak (nie dotyczy)' ) );
			$zadruk_info = iz_child_sync_ensure_attr_options( $product, 'zadruk', array() );
			$naklad_info = iz_child_sync_ensure_attr_options( $product, 'naklad', $qtys_all );
		} else {
			$format_info = iz_child_sync_ensure_attr_options( $product, 'format', array() );
			$zadruk_info = iz_child_sync_ensure_attr_options( $product, 'zadruk', array() );
			$naklad_info = iz_child_sync_ensure_attr_options( $product, 'naklad', $qtys_all );
		}
		$product->save();

		// Index existing variations by normalized attribute signature; backfill Papier on existing Wizytowki variations.
		$existing_map = array();
		foreach ( $product->get_children() as $vid ) {
			$vp = wc_get_product( $vid );
			if ( ! $vp ) {
				continue;
			}
			$va      = $vp->get_attributes();
			$changed = false;

			if ( 'wizytowki' === $type ) {
				$pk = $papier_info['key'];
				if ( empty( $va[ $pk ] ) ) {
					$va[ $pk ] = iz_child_sync_meta_val( $papier_info, 'Kreda mat 350g' );
					$vp->set_attributes( $va );
					$changed = true;
				}
			}

			// Enforce EXPRESS max 1000 szt. on existing variations too.
			if ( $is_express ) {
				$nk    = $naklad_info['key'];
				$q_raw = isset( $va[ $nk ] ) ? (string) $va[ $nk ] : '';
				if ( preg_match( '/^\d+$/', $q_raw ) && (int) $q_raw > 1000 && 'private' !== $vp->get_status() ) {
					$vp->set_status( 'private' );
					$changed = true;
				}
			}

			if ( $changed ) {
				$vp->save();
			}

			ksort( $va );
			$sig_parts = array();
			foreach ( $va as $ak => $av ) {
				$sig_parts[] = $ak . '=' . iz_child_sync_norm( $av );
			}
			$sig                  = implode( '|', $sig_parts );
			$existing_map[ $sig ] = array(
				'id'    => (int) $vid,
				'price' => (float) $vp->get_price(),
			);
		}

		// Create ONLY missing variations (or fill price ONLY if existing price <= 0).
		foreach ( $rows as $r ) {
			$q = (int) $r['qty'];
			if ( $is_express && $q > 1000 ) {
				continue;
			}
			$target_price = $is_express ? $r['exp'] : $r['std'];
			if ( null === $target_price || (float) $target_price <= 0 ) {
				continue;
			}

			$attrs_for_var = array();
			if ( 'wizytowki' === $type ) {
				$p_disp = $r['papier'];
				$f_disp = iz_child_sync_map_finish( $r['finish'], $finish_info['options'] );
				$z_disp = iz_child_sync_map_zadruk( $r['zadruk'], $zadruk_info['options'] );
				$attrs_for_var[ $papier_info['key'] ] = iz_child_sync_meta_val( $papier_info, $p_disp );
				$attrs_for_var[ $finish_info['key'] ] = iz_child_sync_meta_val( $finish_info, $f_disp );
				$attrs_for_var[ $zadruk_info['key'] ] = iz_child_sync_meta_val( $zadruk_info, $z_disp );
				$attrs_for_var[ $naklad_info['key'] ] = iz_child_sync_meta_val( $naklad_info, (string) $q );
			} else {
				$fmt_disp = iz_child_sync_map_format( $r['format'], $format_info['options'] );
				$z_disp   = iz_child_sync_map_zadruk( $r['zadruk'], $zadruk_info['options'] );
				$attrs_for_var[ $format_info['key'] ] = iz_child_sync_meta_val( $format_info, $fmt_disp );
				$attrs_for_var[ $zadruk_info['key'] ] = iz_child_sync_meta_val( $zadruk_info, $z_disp );
				$attrs_for_var[ $naklad_info['key'] ] = iz_child_sync_meta_val( $naklad_info, (string) $q );
			}

			ksort( $attrs_for_var );
			$sig_parts = array();
			foreach ( $attrs_for_var as $ak => $av ) {
				$sig_parts[] = $ak . '=' . iz_child_sync_norm( $av );
			}
			$sig = implode( '|', $sig_parts );

			if ( isset( $existing_map[ $sig ] ) ) {
				// CRITICAL: Never overwrite existing price if > 0!
				if ( $existing_map[ $sig ]['price'] > 0 ) {
					continue;
				}
				$vp = wc_get_product( $existing_map[ $sig ]['id'] );
				if ( $vp ) {
					$vp->set_regular_price( (string) $target_price );
					$vp->set_price( (string) $target_price );
					$vp->save();
				}
				continue;
			}

			$vp = new WC_Product_Variation();
			$vp->set_parent_id( $product->get_id() );
			$vp->set_attributes( $attrs_for_var );
			$vp->set_regular_price( (string) $target_price );
			$vp->set_price( (string) $target_price );
			$vp->set_status( 'publish' );
			$vp->set_stock_status( 'instock' );
			$vp->save();
		}

		WC_Product_Variable::sync( $product->get_id() );
		wc_delete_product_transients( $product->get_id() );
	};

	if ( ! empty( $data['wizytowki'] ) ) {
		$sync_product( 'wizytowka', false, $data['wizytowki'], 'wizytowki' );
		$sync_product( 'wizytowki-expres', true, $data['wizytowki'], 'wizytowki' );
	}
	if ( ! empty( $data['ulotki'] ) ) {
		$sync_product( 'ulotki', false, $data['ulotki'], 'ulotki' );
		$sync_product( 'ulotki-express', true, $data['ulotki'], 'ulotki' );
	}

	update_option( 'iz_cennik_sync_v1', '1', false );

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

/**
 * v2 migration:
 * 1) Order Wizytowki / Wizytowki EXPRESS attributes as Papier -> Zadruk -> Uszlachetnienie -> Naklad.
 * 2) Fill missing EXPRESS (+50%) prices for folded flyers (A5 skladane do A6, A4 skladane do A5) up to 1000 szt.,
 *    NEVER overwriting any existing EXPRESS price (e.g. 1000 szt. = 975.00 zl).
 */
add_action( 'init', function() {
	if ( get_option( 'iz_cennik_sync_v2', '' ) === '1' ) {
		return;
	}
	if ( ! function_exists( 'wc_get_product' ) || ! class_exists( 'WC_Product_Variation' ) ) {
		return;
	}

	// 1. Reorder attributes on wizytowka & wizytowki-expres.
	$order_map = array( 'papier' => 0, 'zadruk' => 1, 'uszlachetnienie' => 2, 'naklad' => 3 );
	foreach ( array( 'wizytowka', 'wizytowki-expres' ) as $w_slug ) {
		$p = get_page_by_path( $w_slug, OBJECT, 'product' );
		if ( ! $p ) {
			continue;
		}
		$prod = wc_get_product( $p->ID );
		if ( ! $prod || ! $prod->is_type( 'variable' ) ) {
			continue;
		}
		$attrs = $prod->get_attributes();
		foreach ( $attrs as $ak => $attr ) {
			$clean = sanitize_title( preg_replace( '/^pa_/', '', (string) $ak ) );
			if ( isset( $order_map[ $clean ] ) ) {
				$attr->set_position( $order_map[ $clean ] );
				$attrs[ $ak ] = $attr;
			}
		}
		uasort( $attrs, function( $a, $b ) {
			return (int) $a->get_position() <=> (int) $b->get_position();
		} );
		$prod->set_attributes( $attrs );
		$prod->save();
		wc_delete_product_transients( $prod->get_id() );
	}

	// 2. Folded flyers: fill missing EXPRESS +50% variations <= 1000 szt.
	$std_page = get_page_by_path( 'ulotki', OBJECT, 'product' );
	$exp_page = get_page_by_path( 'ulotki-express', OBJECT, 'product' );
	if ( $std_page && $exp_page ) {
		$std_prod = wc_get_product( $std_page->ID );
		$exp_prod = wc_get_product( $exp_page->ID );
		if ( $std_prod && $exp_prod && $std_prod->is_type( 'variable' ) && $exp_prod->is_type( 'variable' ) ) {
			$exp_attrs  = $exp_prod->get_attributes();
			$exp_fmt_k  = '';
			$exp_zad_k  = '';
			$exp_nak_k  = '';
			foreach ( $exp_attrs as $k => $a ) {
				$c = sanitize_title( preg_replace( '/^pa_/', '', (string) $k ) );
				if ( 'format' === $c ) $exp_fmt_k = $k;
				elseif ( 'zadruk' === $c ) $exp_zad_k = $k;
				elseif ( 'naklad' === $c ) $exp_nak_k = $k;
			}

			$exp_map = array();
			foreach ( $exp_prod->get_children() as $vid ) {
				$vp = wc_get_product( $vid );
				if ( ! $vp ) {
					continue;
				}
				$va = $vp->get_attributes();
				ksort( $va );
				$parts = array();
				foreach ( $va as $ak => $av ) {
					$parts[] = sanitize_title( preg_replace( '/^pa_/', '', (string) $ak ) ) . '=' . iz_child_sync_norm( $av );
				}
				$exp_map[ implode( '|', $parts ) ] = array(
					'id'    => (int) $vid,
					'price' => (float) $vp->get_price(),
				);
			}

			foreach ( $std_prod->get_children() as $svid ) {
				$svp = wc_get_product( $svid );
				if ( ! $svp ) {
					continue;
				}
				$std_price = (float) $svp->get_price();
				if ( $std_price <= 0 ) {
					continue;
				}
				$sva    = $svp->get_attributes();
				$fmt_v  = '';
				$zad_v  = '';
				$nak_v  = '';
				foreach ( $sva as $ak => $av ) {
					$c = sanitize_title( preg_replace( '/^pa_/', '', (string) $ak ) );
					if ( 'format' === $c ) $fmt_v = (string) $av;
					elseif ( 'zadruk' === $c ) $zad_v = (string) $av;
					elseif ( 'naklad' === $c ) $nak_v = (string) $av;
				}
				if ( false === stripos( $fmt_v, 'składan' ) && false === stripos( $fmt_v, 'skladan' ) ) {
					continue;
				}
				if ( ! preg_match( '/^\d+$/', $nak_v ) || (int) $nak_v > 1000 ) {
					continue;
				}

				$sig_parts = array(
					'format=' . iz_child_sync_norm( $fmt_v ),
					'naklad=' . iz_child_sync_norm( $nak_v ),
					'zadruk=' . iz_child_sync_norm( $zad_v ),
				);
				$sig = implode( '|', $sig_parts );

				// NEVER overwrite existing EXPRESS price > 0 (e.g. 975.00 zl).
				if ( isset( $exp_map[ $sig ] ) && $exp_map[ $sig ]['price'] > 0 ) {
					continue;
				}

				$exp_price = round( $std_price * 1.5, 2 );
				if ( isset( $exp_map[ $sig ] ) ) {
					$evp = wc_get_product( $exp_map[ $sig ]['id'] );
					if ( $evp ) {
						$evp->set_regular_price( (string) $exp_price );
						$evp->set_price( (string) $exp_price );
						$evp->save();
					}
				} elseif ( $exp_fmt_k && $exp_zad_k && $exp_nak_k ) {
					$evp = new WC_Product_Variation();
					$evp->set_parent_id( $exp_prod->get_id() );
					$evp->set_attributes( array(
						$exp_fmt_k => $fmt_v,
						$exp_zad_k => $zad_v,
						$exp_nak_k => $nak_v,
					) );
					$evp->set_regular_price( (string) $exp_price );
					$evp->set_price( (string) $exp_price );
					$evp->set_status( 'publish' );
					$evp->set_stock_status( 'instock' );
					$evp->save();
				}
			}

			WC_Product_Variable::sync( $exp_prod->get_id() );
			wc_delete_product_transients( $exp_prod->get_id() );
		}
	}

	update_option( 'iz_cennik_sync_v2', '1', false );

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
}, 26 );

/**
 * Ensure options exist on the REAL matching WooCommerce product attribute (handling URL-encoded/accented keys like Nakład -> nak%c5%82ad).
 */
function iz_child_sync_ensure_attr_options_by_key( $product, $attr_key, $wanted_options ) {
	$attrs      = $product->get_attributes();
	$target_key = '';
	$norm_want  = sanitize_title( preg_replace( '/^pa_/', '', urldecode( (string) $attr_key ) ) );

	// 1. Prefer an existing attribute whose display name or decoded key matches (e.g. "Nakład" even if stored under encoded key).
	foreach ( $attrs as $k => $a ) {
		$k_dec  = sanitize_title( preg_replace( '/^pa_/', '', urldecode( (string) $k ) ) );
		$n_dec  = is_object( $a ) && method_exists( $a, 'get_name' ) ? sanitize_title( preg_replace( '/^pa_/', '', (string) $a->get_name() ) ) : '';
		if ( (string) $k === (string) $attr_key || $k_dec === $norm_want || ( '' !== $n_dec && $n_dec === $norm_want ) ) {
			// Prefer the attribute that already has options (e.g. original "Nakład" with 100,200,500,1000) over an empty duplicate.
			if ( '' === $target_key ) {
				$target_key = $k;
			} elseif ( is_object( $a ) && method_exists( $a, 'get_options' ) && count( (array) $a->get_options() ) > count( (array) $attrs[ $target_key ]->get_options() ) ) {
				$target_key = $k;
			}
		}
	}

	if ( '' === $target_key ) {
		return iz_child_sync_ensure_attr_options( $product, '' !== $norm_want ? $norm_want : 'naklad', $wanted_options );
	}

	// Update every matching attribute key (and keep the primary one populated) so get_variation_attributes() always includes $wanted_options.
	$primary_info = null;
	foreach ( $attrs as $k => $attr ) {
		$k_dec = sanitize_title( preg_replace( '/^pa_/', '', urldecode( (string) $k ) ) );
		$n_dec = is_object( $attr ) && method_exists( $attr, 'get_name' ) ? sanitize_title( preg_replace( '/^pa_/', '', (string) $attr->get_name() ) ) : '';
		if ( (string) $k !== (string) $target_key && $k_dec !== $norm_want && $n_dec !== $norm_want ) {
			continue;
		}

		if ( $attr->is_taxonomy() ) {
			$tax      = $attr->get_name();
			$cur_ids  = (array) $attr->get_options();
			$opt_strs = array();
			foreach ( $cur_ids as $tid ) {
				$term = get_term( (int) $tid, $tax );
				if ( $term && ! is_wp_error( $term ) ) {
					$opt_strs[] = $term->name;
				}
			}
			foreach ( $wanted_options as $w ) {
				$term = get_term_by( 'name', $w, $tax );
				if ( ! $term ) {
					$term = get_term_by( 'slug', sanitize_title( $w ), $tax );
				}
				if ( ! $term ) {
					$res = wp_insert_term( $w, $tax );
					if ( ! is_wp_error( $res ) && isset( $res['term_id'] ) ) {
						$cur_ids[]  = (int) $res['term_id'];
						$opt_strs[] = $w;
					}
				} elseif ( ! in_array( (int) $term->term_id, $cur_ids, true ) ) {
					$cur_ids[]  = (int) $term->term_id;
					$opt_strs[] = $term->name;
				}
			}
			$attr->set_options( array_values( array_unique( array_map( 'intval', $cur_ids ) ) ) );
			$attrs[ $k ] = $attr;
			if ( (string) $k === (string) $target_key ) {
				$primary_info = array( 'key' => $k, 'options' => array_values( array_unique( $opt_strs ) ), 'is_tax' => true );
			}
		} else {
			$cur_opts = (array) $attr->get_options();
			$merged   = array_values( array_unique( array_merge( $cur_opts, $wanted_options ) ) );
			$attr->set_options( $merged );
			$attrs[ $k ] = $attr;
			if ( (string) $k === (string) $target_key ) {
				$primary_info = array( 'key' => $k, 'options' => $merged, 'is_tax' => false );
			}
		}
	}

	$product->set_attributes( $attrs );
	return $primary_info ? $primary_info : array( 'key' => $target_key, 'options' => $wanted_options, 'is_tax' => false );
}

/**
 * Helper: Resolve a WooCommerce variable product reliably by slug, wc_get_products, or title.
 */
function iz_child_sync_find_product_by_slug( $slug, $fallback_title = '' ) {
	$page = get_page_by_path( $slug, OBJECT, 'product' );
	if ( $page ) {
		$prod = wc_get_product( $page->ID );
		if ( $prod && $prod->is_type( 'variable' ) ) {
			return $prod;
		}
	}
	if ( function_exists( 'wc_get_products' ) ) {
		$found = wc_get_products( array( 'slug' => $slug, 'limit' => 1, 'status' => 'publish' ) );
		if ( ! empty( $found ) && $found[0]->is_type( 'variable' ) ) {
			return $found[0];
		}
	}
	if ( '' !== $fallback_title ) {
		$by_title = get_page_by_title( $fallback_title, OBJECT, 'product' );
		if ( $by_title ) {
			$prod = wc_get_product( $by_title->ID );
			if ( $prod && $prod->is_type( 'variable' ) ) {
				return $prod;
			}
		}
	}
	return null;
}

/**
 * v5 migration (named callable):
 * Add / sync & deduplicate exact Standard prices for Ulotki (/produkt/ulotki/) quantities 1500–5000 szt.
 * (A6 starts at 2000 szt.; A5, A4, DL start at 1500 szt.).
 * Updates the REAL Nakład attribute (including accented/URL-encoded keys), deduplicates older decimal variations,
 * sets v5 option ONLY when > 0 variations were created/updated, and clears WC transients + WPFC + Autoptimize.
 * NEVER touches existing <= 1000 szt. prices and NEVER adds > 1000 szt. variations to Ulotki EXPRESS.
 */
function iz_cennik_sync_v3_ulotki_high_qty( $force = false ) {
	if ( ! $force && get_option( 'iz_cennik_sync_v5_ulotki_high_qty_done', '' ) === '1' ) {
		return array( 'skipped' => true );
	}
	if ( ! function_exists( 'wc_get_product' ) || ! class_exists( 'WC_Product_Variation' ) ) {
		return array( 'error' => 'WooCommerce not loaded' );
	}

	$std_prod = iz_child_sync_find_product_by_slug( 'ulotki', 'Ulotki' );
	if ( ! $std_prod ) {
		return array( 'error' => 'Product ulotki not found' );
	}

	$resolve_term_label = function( $attr_key, $raw_val ) {
		if ( strpos( (string) $attr_key, 'pa_' ) === 0 ) {
			$term = get_term_by( 'slug', (string) $raw_val, (string) $attr_key );
			if ( $term && ! is_wp_error( $term ) ) {
				return (string) $term->name;
			}
		}
		return (string) $raw_val;
	};

	// 1. Inspect existing variations + product attributes to detect real format, zadruk, and qty keys.
	$prod_attrs      = $std_prod->get_attributes();
	$prod_attr_keys  = array_keys( $prod_attrs );
	$children_ids    = $std_prod->get_children();
	$loaded_vars     = array();
	$qty_key_hits    = array();
	$format_key_hits = array();
	$zadruk_key_hits = array();
	$qty_has_szt     = false;

	foreach ( $children_ids as $vid ) {
		$vp = wc_get_product( $vid );
		if ( ! $vp ) {
			continue;
		}
		$va = $vp->get_attributes();
		$loaded_vars[ (int) $vid ] = array( 'vp' => $vp, 'va' => $va );

		foreach ( $va as $ak => $av ) {
			$label = trim( $resolve_term_label( $ak, $av ) );
			if ( '' === $label ) {
				continue;
			}
			if ( preg_match( '/^\d+(?:\s*szt\.?)?$/iu', $label ) ) {
				$qty_key_hits[ $ak ] = isset( $qty_key_hits[ $ak ] ) ? $qty_key_hits[ $ak ] + 1 : 1;
				if ( preg_match( '/szt/iu', $label ) ) {
					$qty_has_szt = true;
				}
			}
			if ( preg_match( '/^(A6|A5|A4|DL)\b/i', $label ) && false === stripos( $label, 'składan' ) && false === stripos( $label, 'skladan' ) ) {
				$format_key_hits[ $ak ] = isset( $format_key_hits[ $ak ] ) ? $format_key_hits[ $ak ] + 1 : 1;
			}
			if ( mb_stripos( $label, 'dwustron', 0, 'UTF-8' ) !== false || mb_stripos( $label, 'jednostron', 0, 'UTF-8' ) !== false || strpos( $label, '4+4' ) !== false || strpos( $label, '4+0' ) !== false ) {
				$zadruk_key_hits[ $ak ] = isset( $zadruk_key_hits[ $ak ] ) ? $zadruk_key_hits[ $ak ] + 1 : 1;
			}
		}
	}

	arsort( $qty_key_hits );
	arsort( $format_key_hits );
	arsort( $zadruk_key_hits );

	$detected_qty_key = '';
	if ( ! empty( $qty_key_hits ) ) {
		$detected_qty_key = (string) key( $qty_key_hits );
	} elseif ( function_exists( 'iz_child_detect_qty_attr_key' ) ) {
		$detected_qty_key = (string) iz_child_detect_qty_attr_key( $prod_attr_keys );
	}
	if ( '' === $detected_qty_key ) {
		$detected_qty_key = 'naklad';
	}

	$detected_format_key = ! empty( $format_key_hits ) ? (string) key( $format_key_hits ) : '';
	if ( '' === $detected_format_key ) {
		foreach ( $prod_attr_keys as $ak ) {
			$c = sanitize_title( preg_replace( '/^pa_/', '', urldecode( (string) $ak ) ) );
			if ( in_array( $c, array( 'format', 'rozmiar', 'format-ulotki' ), true ) ) {
				$detected_format_key = $ak;
				break;
			}
		}
	}
	if ( '' === $detected_format_key ) {
		$detected_format_key = 'format';
	}

	$detected_zadruk_key = ! empty( $zadruk_key_hits ) ? (string) key( $zadruk_key_hits ) : '';
	if ( '' === $detected_zadruk_key ) {
		foreach ( $prod_attr_keys as $ak ) {
			$c = sanitize_title( preg_replace( '/^pa_/', '', urldecode( (string) $ak ) ) );
			if ( in_array( $c, array( 'zadruk', 'kolorystyka', 'strony', 'druk' ), true ) ) {
				$detected_zadruk_key = $ak;
				break;
			}
		}
	}
	if ( '' === $detected_zadruk_key ) {
		$detected_zadruk_key = 'zadruk';
	}

	$raw_high_qtys = array( '1500', '2000', '2500', '3000', '3500', '4000', '4500', '5000' );
	$high_qtys     = array();
	foreach ( $raw_high_qtys as $q_s ) {
		$high_qtys[] = $qty_has_szt ? ( $q_s . ' szt.' ) : $q_s;
	}

	$format_info = iz_child_sync_ensure_attr_options_by_key( $std_prod, $detected_format_key, array() );
	$zadruk_info = iz_child_sync_ensure_attr_options_by_key( $std_prod, $detected_zadruk_key, array() );
	$naklad_info = iz_child_sync_ensure_attr_options_by_key( $std_prod, $detected_qty_key, $high_qtys );
	$std_prod->save();

	// Also guarantee raw _product_attributes meta has 1500..5000 on every Nakład/naklad entry.
	$raw_pa = get_post_meta( $std_prod->get_id(), '_product_attributes', true );
	if ( is_array( $raw_pa ) ) {
		$pa_changed = false;
		foreach ( $raw_pa as $pak => $pav ) {
			$p_name_clean = isset( $pav['name'] ) ? sanitize_title( (string) $pav['name'] ) : '';
			$p_key_clean  = sanitize_title( preg_replace( '/^pa_/', '', urldecode( (string) $pak ) ) );
			if ( in_array( $p_name_clean, array( 'naklad', 'ilosc' ), true ) || in_array( $p_key_clean, array( 'naklad', 'ilosc' ), true ) ) {
				if ( empty( $pav['is_taxonomy'] ) && isset( $pav['value'] ) ) {
					$parts  = array_filter( array_map( 'trim', explode( '|', (string) $pav['value'] ) ), 'strlen' );
					$merged = array_values( array_unique( array_merge( $parts, $high_qtys ) ) );
					$new_v  = implode( ' | ', $merged );
					if ( $new_v !== (string) $pav['value'] ) {
						$raw_pa[ $pak ]['value'] = $new_v;
						$pa_changed              = true;
					}
				}
			}
		}
		if ( $pa_changed ) {
			update_post_meta( $std_prod->get_id(), '_product_attributes', $raw_pa );
		}
	}

	$exact_prices = array(
		// A6 (105 x 148 mm) — 2000..5000 (brak 1500 szt.)
		'A6|1|2000' => 324, 'A6|2|2000' => 330,
		'A6|1|2500' => 342, 'A6|2|2500' => 349,
		'A6|1|3000' => 353, 'A6|2|3000' => 360,
		'A6|1|3500' => 367, 'A6|2|3500' => 383,
		'A6|1|4000' => 373, 'A6|2|4000' => 390,
		'A6|1|4500' => 382, 'A6|2|4500' => 399,
		'A6|1|5000' => 393, 'A6|2|5000' => 405,

		// A5 (148 x 210 mm) — 1500..5000
		'A5|1|1500' => 372, 'A5|2|1500' => 390,
		'A5|1|2000' => 430, 'A5|2|2000' => 431,
		'A5|1|2500' => 464, 'A5|2|2500' => 466,
		'A5|1|3000' => 494, 'A5|2|3000' => 495,
		'A5|1|3500' => 530, 'A5|2|3500' => 546,
		'A5|1|4000' => 545, 'A5|2|4000' => 556,
		'A5|1|4500' => 560, 'A5|2|4500' => 572,
		'A5|1|5000' => 619, 'A5|2|5000' => 586,

		// A4 (210 x 297 mm) — 1500..5000
		'A4|1|1500' => 511, 'A4|2|1500' => 512,
		'A4|1|2000' => 576, 'A4|2|2000' => 577,
		'A4|1|2500' => 628, 'A4|2|2500' => 629,
		'A4|1|3000' => 666, 'A4|2|3000' => 668,
		'A4|1|3500' => 764, 'A4|2|3500' => 810,
		'A4|1|4000' => 777, 'A4|2|4000' => 840,
		'A4|1|4500' => 844, 'A4|2|4500' => 911,
		'A4|1|5000' => 870, 'A4|2|5000' => 930,

		// DL (99 x 210 mm) — 1500..5000
		'DL|1|1500' => 320, 'DL|2|1500' => 360,
		'DL|1|2000' => 345, 'DL|2|2000' => 380,
		'DL|1|2500' => 361, 'DL|2|2500' => 411,
		'DL|1|3000' => 367, 'DL|2|3000' => 436,
		'DL|1|3500' => 396, 'DL|2|3500' => 455,
		'DL|1|4000' => 400, 'DL|2|4000' => 529,
		'DL|1|4500' => 438, 'DL|2|4500' => 534,
		'DL|1|5000' => 440, 'DL|2|5000' => 535,
	);

	$template_attrs = array();
	$existing_high  = array();
	$hidden_a6_1500 = 0;

	foreach ( $loaded_vars as $vid => $entry ) {
		$vp      = $entry['vp'];
		$va      = $entry['va'];
		$fmt_str = isset( $va[ $detected_format_key ] ) ? $resolve_term_label( $detected_format_key, $va[ $detected_format_key ] ) : '';
		$zad_str = isset( $va[ $detected_zadruk_key ] ) ? $resolve_term_label( $detected_zadruk_key, $va[ $detected_zadruk_key ] ) : '';
		$nak_str = isset( $va[ $detected_qty_key ] ) ? $resolve_term_label( $detected_qty_key, $va[ $detected_qty_key ] ) : '';

		// Skip folded flyers (składane).
		if ( false !== stripos( $fmt_str, 'składan' ) || false !== stripos( $fmt_str, 'skladan' ) ) {
			continue;
		}
		if ( ! preg_match( '/^(A6|A5|A4|DL)\b/i', trim( $fmt_str ), $fm ) ) {
			continue;
		}
		$fmt_code = strtoupper( $fm[1] );
		$side     = ( mb_stripos( $zad_str, 'dwustron', 0, 'UTF-8' ) !== false || strpos( $zad_str, '4+4' ) !== false ) ? '2' : '1';
		$qty_num  = preg_match( '/(\d+)/', $nak_str, $qm ) ? (int) $qm[1] : 0;

		if ( $qty_num > 0 && $qty_num <= 1000 && ! isset( $template_attrs[ $fmt_code . '|' . $side ] ) ) {
			$template_attrs[ $fmt_code . '|' . $side ] = $va;
		}

		if ( $qty_num > 1000 ) {
			// A6 does not have 1500 szt. in the price list — hide if previously created.
			if ( 'A6' === $fmt_code && 1500 === $qty_num ) {
				if ( 'private' !== $vp->get_status() ) {
					$vp->set_status( 'private' );
					$vp->save();
					$hidden_a6_1500++;
				}
				continue;
			}
			$sig_k = $fmt_code . '|' . $side . '|' . $qty_num;
			if ( ! isset( $existing_high[ $sig_k ] ) ) {
				$existing_high[ $sig_k ] = array();
			}
			$existing_high[ $sig_k ][] = (int) $vid;
		}
	}

	$created_count = 0;
	$updated_count = 0;
	$deduped_count = 0;

	foreach ( $exact_prices as $sig => $price_val ) {
		list( $fmt_code, $side, $qty_str ) = explode( '|', $sig );
		$qty_disp                          = $qty_has_szt ? ( $qty_str . ' szt.' ) : $qty_str;

		if ( ! empty( $existing_high[ $sig ] ) ) {
			$ids     = $existing_high[ $sig ];
			$keep_id = array_shift( $ids );
			$vp      = wc_get_product( $keep_id );
			if ( $vp ) {
				$vp->set_regular_price( (string) $price_val );
				$vp->set_price( (string) $price_val );
				$vp->set_status( 'publish' );
				$vp->set_stock_status( 'instock' );
				$vp->save();
				$updated_count++;
			}
			// Hide duplicate variations for the exact same (format, side, qty) so old decimal prices never shadow exact integer prices.
			foreach ( $ids as $dup_id ) {
				$dvp = wc_get_product( $dup_id );
				if ( $dvp && 'private' !== $dvp->get_status() ) {
					$dvp->set_status( 'private' );
					$dvp->save();
					$deduped_count++;
				}
			}
			continue;
		}

		if ( isset( $template_attrs[ $fmt_code . '|' . $side ] ) ) {
			$attrs_for_var = $template_attrs[ $fmt_code . '|' . $side ];
		} else {
			$fmt_disp      = iz_child_sync_map_format( $fmt_code, $format_info['options'] );
			$zad_disp      = iz_child_sync_map_zadruk( '2' === $side ? 'Dwustronne (4+4)' : 'Jednostronne (4+0)', $zadruk_info['options'] );
			$attrs_for_var = array(
				$detected_format_key => iz_child_sync_meta_val( $format_info, $fmt_disp ),
				$detected_zadruk_key => iz_child_sync_meta_val( $zadruk_info, $zad_disp ),
			);
		}
		$attrs_for_var[ $detected_qty_key ] = iz_child_sync_meta_val( $naklad_info, $qty_disp );

		$vp = new WC_Product_Variation();
		$vp->set_parent_id( $std_prod->get_id() );
		$vp->set_attributes( $attrs_for_var );
		$vp->set_regular_price( (string) $price_val );
		$vp->set_price( (string) $price_val );
		$vp->set_status( 'publish' );
		$vp->set_stock_status( 'instock' );
		$vp->save();
		$created_count++;
	}

	WC_Product_Variable::sync( $std_prod->get_id() );
	wc_delete_product_transients( $std_prod->get_id() );

	// Ensure Ulotki EXPRESS has NO active variations > 1000 szt. and clear its WooCommerce transients too.
	$exp_prod = iz_child_sync_find_product_by_slug( 'ulotki-express', 'Ulotki EXPRESS' );
	if ( $exp_prod ) {
		$exp_attr_keys = array_keys( $exp_prod->get_attributes() );
		$exp_nak_k     = function_exists( 'iz_child_detect_qty_attr_key' )
			? (string) iz_child_detect_qty_attr_key( $exp_attr_keys )
			: '';
		if ( '' !== $exp_nak_k ) {
			foreach ( $exp_prod->get_children() as $evid ) {
				$evp = wc_get_product( $evid );
				if ( ! $evp ) {
					continue;
				}
				$eva     = $evp->get_attributes();
				$nak_raw = isset( $eva[ $exp_nak_k ] ) ? $resolve_term_label( $exp_nak_k, $eva[ $exp_nak_k ] ) : '';
				$q_num   = preg_match( '/(\d+)/', $nak_raw, $qm ) ? (int) $qm[1] : 0;
				if ( $q_num > 1000 && 'private' !== $evp->get_status() ) {
					$evp->set_status( 'private' );
					$evp->save();
				}
			}
		}
		WC_Product_Variable::sync( $exp_prod->get_id() );
		wc_delete_product_transients( $exp_prod->get_id() );
	}

	// Only mark v5 done when at least 1 variation was created or updated.
	if ( ( $created_count + $updated_count ) > 0 ) {
		update_option( 'iz_cennik_sync_v5_ulotki_high_qty_done', '1', false );

		// Clear Autoptimize, WP Fastest Cache, and WP Object Cache so new variations appear immediately.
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
	}

	return array(
		'product_id'     => (int) $std_prod->get_id(),
		'created'        => $created_count,
		'updated'        => $updated_count,
		'deduped'        => $deduped_count,
		'hidden_a6_1500' => $hidden_a6_1500,
		'qty_key'        => $detected_qty_key,
		'format_key'     => $detected_format_key,
		'zadruk_key'     => $detected_zadruk_key,
	);
}

add_action( 'init', 'iz_cennik_sync_v3_ulotki_high_qty', 27 );
