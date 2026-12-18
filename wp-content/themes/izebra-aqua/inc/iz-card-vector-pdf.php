<?php
/**
 * iZebra.pl — Silnik wektorowego pliku produkcyjnego PDF 1.4 (96x56 mm, TrimBox 90x50 mm)
 *
 * - ZERO kompresji JPEG (brak /DCTDecode)
 * - Tła, panele, gradienty (/ShadingType 2), łuki organiczne, linie i ikonki kontaktowe jako czyste wektory PDF
 * - Wgrane logo osadzane bezstratnie (PNG -> /FlateDecode RGB + 8-bitowy /SMask przezroczystości)
 * - Wszystkie teksty zamieniane bezpośrednio na wektorowe krzywe Béziera (parser tablic TTF cmap/hmtx/loca/glyf,
 *   obsługa glifów prostych i złożonych z polskimi znakami diakrytycznymi — 0 czcionek osadzonych w PDF!)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IZ_TTF_Outliner {

	/** @var array<string, IZ_TTF_Outliner|null> */
	private static $instances = array();

	/** @var string */
	private $bin = '';

	/** @var int */
	private $len = 0;

	/** @var array<string, array{offset:int,length:int}> */
	private $tables = array();

	/** @var int */
	public $units_per_em = 2048;

	/** @var int */
	private $loca_format = 0;

	/** @var int */
	private $num_glyphs = 0;

	/** @var int */
	private $num_hmetrics = 0;

	/** @var int */
	private $cmap_sub_offset = 0;

	/** @var int */
	private $cmap_format = 0;

	/** @var array<int, int> */
	private $gid_cache = array();

	/** @var array<int, array> */
	private $contour_cache = array();

	public static function load( $ttf_path ) {
		$ttf_path = (string) $ttf_path;
		if ( $ttf_path === '' ) {
			return null;
		}
		if ( array_key_exists( $ttf_path, self::$instances ) ) {
			return self::$instances[ $ttf_path ];
		}
		if ( ! file_exists( $ttf_path ) || ! is_readable( $ttf_path ) ) {
			self::$instances[ $ttf_path ] = null;
			return null;
		}
		$bin = @file_get_contents( $ttf_path );
		if ( ! is_string( $bin ) || strlen( $bin ) < 64 ) {
			self::$instances[ $ttf_path ] = null;
			return null;
		}
		$inst = new self( $bin );
		if ( ! $inst->is_valid() ) {
			self::$instances[ $ttf_path ] = null;
			return null;
		}
		self::$instances[ $ttf_path ] = $inst;
		return $inst;
	}

	private function __construct( $bin ) {
		$this->bin = $bin;
		$this->len = strlen( $bin );
		$this->parse_directory();
	}

	public function is_valid() {
		return (
			isset( $this->tables['head'], $this->tables['hhea'], $this->tables['hmtx'], $this->tables['maxp'], $this->tables['cmap'], $this->tables['loca'], $this->tables['glyf'] )
			&& $this->cmap_sub_offset > 0
			&& $this->units_per_em > 0
		);
	}

	private function u16( $off ) {
		if ( $off < 0 || $off + 2 > $this->len ) {
			return 0;
		}
		return ( ord( $this->bin[ $off ] ) << 8 ) | ord( $this->bin[ $off + 1 ] );
	}

	private function s16( $off ) {
		$v = $this->u16( $off );
		return ( $v >= 0x8000 ) ? ( $v - 0x10000 ) : $v;
	}

	private function u32( $off ) {
		if ( $off < 0 || $off + 4 > $this->len ) {
			return 0;
		}
		$hi = $this->u16( $off );
		$lo = $this->u16( $off + 2 );
		return ( $hi * 65536 ) + $lo;
	}

	private function parse_directory() {
		$num_tables = $this->u16( 4 );
		if ( $num_tables <= 0 || $num_tables > 128 ) {
			return;
		}
		for ( $i = 0; $i < $num_tables; $i++ ) {
			$pos = 12 + ( $i * 16 );
			if ( $pos + 16 > $this->len ) {
				break;
			}
			$tag    = substr( $this->bin, $pos, 4 );
			$offset = (int) $this->u32( $pos + 8 );
			$length = (int) $this->u32( $pos + 12 );
			if ( $offset > 0 && $offset + $length <= $this->len ) {
				$this->tables[ $tag ] = array(
					'offset' => $offset,
					'length' => $length,
				);
			}
		}

		if ( ! isset( $this->tables['head'], $this->tables['hhea'], $this->tables['maxp'], $this->tables['cmap'] ) ) {
			return;
		}

		$head_off           = $this->tables['head']['offset'];
		$this->units_per_em = max( 64, $this->u16( $head_off + 18 ) );
		$this->loca_format  = $this->s16( $head_off + 50 );
		$this->num_glyphs   = $this->u16( $this->tables['maxp']['offset'] + 4 );
		$this->num_hmetrics = max( 1, $this->u16( $this->tables['hhea']['offset'] + 34 ) );

		$cmap_off = $this->tables['cmap']['offset'];
		$num_sub  = $this->u16( $cmap_off + 2 );
		$best_f12 = 0;
		$best_f4  = 0;

		for ( $i = 0; $i < $num_sub; $i++ ) {
			$rec      = $cmap_off + 4 + ( $i * 8 );
			$plat_id  = $this->u16( $rec );
			$enc_id   = $this->u16( $rec + 2 );
			$sub_off  = $cmap_off + (int) $this->u32( $rec + 4 );
			$fmt      = $this->u16( $sub_off );
			$is_uni   = ( $plat_id === 0 || ( $plat_id === 3 && in_array( $enc_id, array( 1, 10 ), true ) ) );
			if ( ! $is_uni ) {
				continue;
			}
			if ( $fmt === 12 && $best_f12 === 0 ) {
				$best_f12 = $sub_off;
			} elseif ( $fmt === 4 && $best_f4 === 0 ) {
				$best_f4 = $sub_off;
			}
		}

		if ( $best_f12 > 0 ) {
			$this->cmap_sub_offset = $best_f12;
			$this->cmap_format     = 12;
		} elseif ( $best_f4 > 0 ) {
			$this->cmap_sub_offset = $best_f4;
			$this->cmap_format     = 4;
		}
	}

	public function char_to_gid( $cp ) {
		if ( isset( $this->gid_cache[ $cp ] ) ) {
			return $this->gid_cache[ $cp ];
		}
		$gid = 0;
		$sub = $this->cmap_sub_offset;

		if ( $this->cmap_format === 12 ) {
			$n_groups = (int) $this->u32( $sub + 12 );
			$lo       = 0;
			$hi       = $n_groups - 1;
			while ( $lo <= $hi ) {
				$mid   = ( $lo + $hi ) >> 1;
				$g_off = $sub + 16 + ( $mid * 12 );
				$start = (int) $this->u32( $g_off );
				$end   = (int) $this->u32( $g_off + 4 );
				if ( $cp < $start ) {
					$hi = $mid - 1;
				} elseif ( $cp > $end ) {
					$lo = $mid + 1;
				} else {
					$gid = (int) $this->u32( $g_off + 8 ) + ( $cp - $start );
					break;
				}
			}
		} elseif ( $this->cmap_format === 4 && $cp <= 0xFFFF ) {
			$seg_count   = $this->u16( $sub + 6 ) >> 1;
			$end_codes   = $sub + 14;
			$start_codes = $end_codes + ( $seg_count * 2 ) + 2;
			$id_deltas   = $start_codes + ( $seg_count * 2 );
			$id_roffsets = $id_deltas + ( $seg_count * 2 );

			$lo = 0;
			$hi = $seg_count - 1;
			while ( $lo <= $hi ) {
				$mid      = ( $lo + $hi ) >> 1;
				$end_code = $this->u16( $end_codes + ( $mid * 2 ) );
				if ( $cp > $end_code ) {
					$lo = $mid + 1;
				} else {
					$start_code = $this->u16( $start_codes + ( $mid * 2 ) );
					if ( $cp < $start_code ) {
						$hi = $mid - 1;
					} else {
						$id_delta   = $this->s16( $id_deltas + ( $mid * 2 ) );
						$roff_pos   = $id_roffsets + ( $mid * 2 );
						$id_roffset = $this->u16( $roff_pos );
						if ( $id_roffset === 0 ) {
							$gid = ( $cp + $id_delta ) & 0xFFFF;
						} else {
							$glyph_addr = $roff_pos + $id_roffset + ( ( $cp - $start_code ) * 2 );
							$g_idx      = $this->u16( $glyph_addr );
							$gid        = ( $g_idx !== 0 ) ? ( ( $g_idx + $id_delta ) & 0xFFFF ) : 0;
						}
						break;
					}
				}
			}
		}

		$this->gid_cache[ $cp ] = $gid;
		return $gid;
	}

	public function get_advance_units( $gid ) {
		$hmtx_off = $this->tables['hmtx']['offset'];
		if ( $gid < $this->num_hmetrics ) {
			return $this->u16( $hmtx_off + ( $gid * 4 ) );
		}
		return $this->u16( $hmtx_off + ( ( $this->num_hmetrics - 1 ) * 4 ) );
	}

	public function get_glyph_contours( $gid, $depth = 0 ) {
		if ( $gid <= 0 || $gid >= $this->num_glyphs || $depth > 6 ) {
			return array();
		}
		if ( $depth === 0 && isset( $this->contour_cache[ $gid ] ) ) {
			return $this->contour_cache[ $gid ];
		}

		$loca_off = $this->tables['loca']['offset'];
		$glyf_off = $this->tables['glyf']['offset'];

		if ( $this->loca_format === 0 ) {
			$g0 = $this->u16( $loca_off + ( $gid * 2 ) ) * 2;
			$g1 = $this->u16( $loca_off + ( ( $gid + 1 ) * 2 ) ) * 2;
		} else {
			$g0 = (int) $this->u32( $loca_off + ( $gid * 4 ) );
			$g1 = (int) $this->u32( $loca_off + ( ( $gid + 1 ) * 4 ) );
		}

		if ( $g0 >= $g1 || $glyf_off + $g1 > $this->len ) {
			return array();
		}

		$pos          = $glyf_off + $g0;
		$num_contours = $this->s16( $pos );
		$p            = $pos + 10;
		$contours     = array();

		if ( $num_contours > 0 ) {
			$end_pts = array();
			for ( $i = 0; $i < $num_contours; $i++ ) {
				$end_pts[] = $this->u16( $p );
				$p        += 2;
			}
			$num_pts   = $end_pts[ $num_contours - 1 ] + 1;
			$instr_len = $this->u16( $p );
			$p        += 2 + $instr_len;

			$flags = array();
			while ( count( $flags ) < $num_pts && $p < $this->len ) {
				$fl      = ord( $this->bin[ $p++ ] );
				$flags[] = $fl;
				if ( ( $fl & 0x08 ) !== 0 && $p < $this->len ) {
					$rep = ord( $this->bin[ $p++ ] );
					for ( $r = 0; $r < $rep && count( $flags ) < $num_pts; $r++ ) {
						$flags[] = $fl;
					}
				}
			}

			$xs = array();
			$x  = 0;
			for ( $i = 0; $i < $num_pts; $i++ ) {
				$fl = isset( $flags[ $i ] ) ? $flags[ $i ] : 0;
				if ( ( $fl & 0x02 ) !== 0 ) {
					$dx = ( $p < $this->len ) ? ord( $this->bin[ $p++ ] ) : 0;
					if ( ( $fl & 0x10 ) === 0 ) {
						$dx = -$dx;
					}
					$x += $dx;
				} elseif ( ( $fl & 0x10 ) === 0 ) {
					$x += $this->s16( $p );
					$p += 2;
				}
				$xs[] = $x;
			}

			$ys = array();
			$y  = 0;
			for ( $i = 0; $i < $num_pts; $i++ ) {
				$fl = isset( $flags[ $i ] ) ? $flags[ $i ] : 0;
				if ( ( $fl & 0x04 ) !== 0 ) {
					$dy = ( $p < $this->len ) ? ord( $this->bin[ $p++ ] ) : 0;
					if ( ( $fl & 0x20 ) === 0 ) {
						$dy = -$dy;
					}
					$y += $dy;
				} elseif ( ( $fl & 0x20 ) === 0 ) {
					$y += $this->s16( $p );
					$p += 2;
				}
				$ys[] = $y;
			}

			$start_idx = 0;
			foreach ( $end_pts as $end_idx ) {
				$c = array();
				for ( $i = $start_idx; $i <= $end_idx && $i < $num_pts; $i++ ) {
					$c[] = array(
						(float) $xs[ $i ],
						(float) $ys[ $i ],
						( ( $flags[ $i ] & 0x01 ) !== 0 ),
					);
				}
				if ( count( $c ) >= 2 ) {
					$contours[] = $c;
				}
				$start_idx = $end_idx + 1;
			}
		} elseif ( $num_contours < 0 ) {
			// Glif złożony (np. polskie znaki diakrytyczne ą, ć, ę, ó, ś, ź, ż)
			$more = true;
			while ( $more && $p + 4 <= $this->len ) {
				$flags   = $this->u16( $p );
				$sub_gid = $this->u16( $p + 2 );
				$p      += 4;

				if ( ( $flags & 0x0001 ) !== 0 ) {
					$arg1 = ( $flags & 0x0002 ) ? $this->s16( $p ) : $this->u16( $p );
					$arg2 = ( $flags & 0x0002 ) ? $this->s16( $p + 2 ) : $this->u16( $p + 2 );
					$p   += 4;
				} else {
					$b1   = ( $p < $this->len ) ? ord( $this->bin[ $p ] ) : 0;
					$b2   = ( $p + 1 < $this->len ) ? ord( $this->bin[ $p + 1 ] ) : 0;
					$p   += 2;
					$arg1 = ( ( $flags & 0x0002 ) && $b1 >= 128 ) ? ( $b1 - 256 ) : $b1;
					$arg2 = ( ( $flags & 0x0002 ) && $b2 >= 128 ) ? ( $b2 - 256 ) : $b2;
				}

				$dx = ( $flags & 0x0002 ) ? (float) $arg1 : 0.0;
				$dy = ( $flags & 0x0002 ) ? (float) $arg2 : 0.0;
				$a  = 1.0;
				$b  = 0.0;
				$c  = 0.0;
				$d  = 1.0;

				if ( ( $flags & 0x0008 ) !== 0 ) {
					$a  = $this->s16( $p ) / 16384.0;
					$d  = $a;
					$p += 2;
				} elseif ( ( $flags & 0x0040 ) !== 0 ) {
					$a  = $this->s16( $p ) / 16384.0;
					$d  = $this->s16( $p + 2 ) / 16384.0;
					$p += 4;
				} elseif ( ( $flags & 0x0080 ) !== 0 ) {
					$a  = $this->s16( $p ) / 16384.0;
					$b  = $this->s16( $p + 2 ) / 16384.0;
					$c  = $this->s16( $p + 4 ) / 16384.0;
					$d  = $this->s16( $p + 6 ) / 16384.0;
					$p += 8;
				}

				$sub_contours = $this->get_glyph_contours( $sub_gid, $depth + 1 );
				foreach ( $sub_contours as $sc ) {
					$tc = array();
					foreach ( $sc as $pt ) {
						$tc[] = array(
							( $a * $pt[0] ) + ( $c * $pt[1] ) + $dx,
							( $b * $pt[0] ) + ( $d * $pt[1] ) + $dy,
							$pt[2],
						);
					}
					$contours[] = $tc;
				}

				$more = ( ( $flags & 0x0020 ) !== 0 );
			}
		}

		if ( $depth === 0 ) {
			$this->contour_cache[ $gid ] = $contours;
		}
		return $contours;
	}

	/**
	 * Zamienia ciąg UTF-8 na tablicę punktów kodowych Unicode.
	 */
	public static function utf8_to_codepoints( $str ) {
		$cps = array();
		$len = strlen( $str );
		$i   = 0;
		while ( $i < $len ) {
			$b0 = ord( $str[ $i ] );
			if ( $b0 < 0x80 ) {
				$cps[] = $b0;
				$i++;
			} elseif ( ( $b0 & 0xE0 ) === 0xC0 && $i + 1 < $len ) {
				$cps[] = ( ( $b0 & 0x1F ) << 6 ) | ( ord( $str[ $i + 1 ] ) & 0x3F );
				$i    += 2;
			} elseif ( ( $b0 & 0xF0 ) === 0xE0 && $i + 2 < $len ) {
				$cps[] = ( ( $b0 & 0x0F ) << 12 ) | ( ( ord( $str[ $i + 1 ] ) & 0x3F ) << 6 ) | ( ord( $str[ $i + 2 ] ) & 0x3F );
				$i    += 3;
			} elseif ( ( $b0 & 0xF8 ) === 0xF0 && $i + 3 < $len ) {
				$cps[] = ( ( $b0 & 0x07 ) << 18 ) | ( ( ord( $str[ $i + 1 ] ) & 0x3F ) << 12 ) | ( ( ord( $str[ $i + 2 ] ) & 0x3F ) << 6 ) | ( ord( $str[ $i + 3 ] ) & 0x3F );
				$i    += 4;
			} else {
				$i++;
			}
		}
		return $cps;
	}

	/**
	 * Zwraca szerokość tekstu w punktach PDF (z opcjonalnym trackingiem wyrażonym jako ułamek font_pt).
	 */
	public function measure_width_pt( $cps, $font_pt, $tracking_em = 0.0 ) {
		$scale = $font_pt / $this->units_per_em;
		$w     = 0.0;
		$n     = count( $cps );
		foreach ( $cps as $idx => $cp ) {
			if ( $cp === 0x2009 ) {
				$w += 0.16 * $font_pt;
			} elseif ( $cp === 0x0020 || $cp === 0x00A0 ) {
				$sp_gid = $this->char_to_gid( 0x0020 );
				$w     += ( $sp_gid > 0 ) ? ( $this->get_advance_units( $sp_gid ) * $scale ) : ( 0.30 * $font_pt );
			} else {
				$gid = $this->char_to_gid( $cp );
				$w  += ( $gid > 0 ) ? ( $this->get_advance_units( $gid ) * $scale ) : ( 0.35 * $font_pt );
			}
			if ( $tracking_em > 0 && $idx < $n - 1 ) {
				$w += $tracking_em * $font_pt;
			}
		}
		return $w;
	}

	/**
	 * Generuje czyste ścieżki krzywych Béziera PDF (m, l, c, h, f) dla podanego tekstu — ZERO fontów w PDF!
	 */
	public function render_outlined_text( $text, $x_pt, $by_pdf_pt, $font_pt, $max_w_pt, $rgb, $centered = false, $tracking_em = 0.0 ) {
		$text = trim( (string) $text );
		if ( $text === '' ) {
			return '';
		}
		$cps = self::utf8_to_codepoints( $text );
		if ( empty( $cps ) ) {
			return '';
		}

		$pt      = (float) $font_pt;
		$total_w = $this->measure_width_pt( $cps, $pt, $tracking_em );
		if ( $max_w_pt > 12.0 && $total_w > $max_w_pt ) {
			$pt      = max( 4.2, $pt * ( $max_w_pt / $total_w ) );
			$total_w = $this->measure_width_pt( $cps, $pt, $tracking_em );
		}

		$cur_x = $centered ? ( $x_pt - ( $total_w / 2.0 ) ) : $x_pt;
		$scale = $pt / $this->units_per_em;
		$out   = IZ_Vector_Card_PDF_Builder::pdf_fill_color( $rgb );
		$paths = '';

		foreach ( $cps as $cp ) {
			if ( $cp === 0x2009 ) {
				$cur_x += ( 0.16 + $tracking_em ) * $pt;
				continue;
			}
			if ( $cp === 0x0020 || $cp === 0x00A0 ) {
				$sp_gid = $this->char_to_gid( 0x0020 );
				$adv    = ( $sp_gid > 0 ) ? ( $this->get_advance_units( $sp_gid ) * $scale ) : ( 0.30 * $pt );
				$cur_x += $adv + ( $tracking_em * $pt );
				continue;
			}

			$gid = $this->char_to_gid( $cp );
			if ( $gid <= 0 ) {
				$cur_x += ( 0.35 + $tracking_em ) * $pt;
				continue;
			}

			$contours = $this->get_glyph_contours( $gid );
			foreach ( $contours as $contour ) {
				$paths .= self::contour_to_pdf_bezier( $contour, $cur_x, $by_pdf_pt, $scale );
			}

			$cur_x += ( $this->get_advance_units( $gid ) * $scale ) + ( $tracking_em * $pt );
		}

		if ( $paths === '' ) {
			return '';
		}
		return $out . $paths . "f\n";
	}

	/**
	 * Konwertuje pojedynczy kontur TrueType (krzywe kwadratowe B-spline) na kubiczne krzywe Béziera PDF.
	 */
	private static function contour_to_pdf_bezier( $pts, $ox, $oy, $scale ) {
		$n = count( $pts );
		if ( $n < 2 ) {
			return '';
		}

		// Jeśli pierwszy punkt jest poza krzywą (off-curve), wyznacz punkt startowy na krzywej.
		$norm = array();
		if ( ! $pts[0][2] ) {
			if ( $pts[ $n - 1 ][2] ) {
				$pts = array_merge( array( $pts[ $n - 1 ] ), array_slice( $pts, 0, $n - 1 ) );
			} else {
				$mx  = ( $pts[ $n - 1 ][0] + $pts[0][0] ) * 0.5;
				$my  = ( $pts[ $n - 1 ][1] + $pts[0][1] ) * 0.5;
				$pts = array_merge( array( array( $mx, $my, true ) ), $pts );
				$n   = count( $pts );
			}
		}

		// Wstaw niejawne punkty środkowe między sąsiednimi punktami off-curve.
		for ( $i = 0; $i < $n; $i++ ) {
			$cur    = $pts[ $i ];
			$next   = $pts[ ( $i + 1 ) % $n ];
			$norm[] = $cur;
			if ( ! $cur[2] && ! $next[2] ) {
				$norm[] = array(
					( $cur[0] + $next[0] ) * 0.5,
					( $cur[1] + $next[1] ) * 0.5,
					true,
				);
			}
		}

		$m   = count( $norm );
		$p0x = $ox + ( $norm[0][0] * $scale );
		$p0y = $oy + ( $norm[0][1] * $scale );
		$cmd = sprintf( "%.3F %.3F m\n", $p0x, $p0y );

		$i = 1;
		while ( $i <= $m ) {
			$pt = $norm[ $i % $m ];
			if ( $pt[2] ) {
				$p1x  = $ox + ( $pt[0] * $scale );
				$p1y  = $oy + ( $pt[1] * $scale );
				$cmd .= sprintf( "%.3F %.3F l\n", $p1x, $p1y );
				$p0x  = $p1x;
				$p0y  = $p1y;
				$i++;
			} else {
				$qx  = $ox + ( $pt[0] * $scale );
				$qy  = $oy + ( $pt[1] * $scale );
				$np  = $norm[ ( $i + 1 ) % $m ];
				$p1x = $ox + ( $np[0] * $scale );
				$p1y = $oy + ( $np[1] * $scale );

				$c1x = $p0x + ( ( 2.0 / 3.0 ) * ( $qx - $p0x ) );
				$c1y = $p0y + ( ( 2.0 / 3.0 ) * ( $qy - $p0y ) );
				$c2x = $p1x + ( ( 2.0 / 3.0 ) * ( $qx - $p1x ) );
				$c2y = $p1y + ( ( 2.0 / 3.0 ) * ( $qy - $p1y ) );

				$cmd .= sprintf( "%.3F %.3F %.3F %.3F %.3F %.3F c\n", $c1x, $c1y, $c2x, $c2y, $p1x, $p1y );
				$p0x  = $p1x;
				$p0y  = $p1y;
				$i   += 2;
			}
		}

		$cmd .= "h\n";
		return $cmd;
	}
}

/**
 * Pomocnicze generatory prymitywów wektorowych PDF (Prepress Ready):
 * - Obsługa formatów 90x50 mm (BleedBox 96x56 mm, MediaBox 106x66 mm) oraz 85x55 mm (BleedBox 91x61 mm, MediaBox 101x71 mm)
 * - Jawne MediaBox, BleedBox, TrimBox
 * - Znaczniki cięcia 0.25 pt, 100% K (CMYK) poza spadem 3 mm
 * - Kolory CMYK (czarny tekst jako czyste K, zero żywych fontów, zero kompresji JPEG)
 */
class IZ_Vector_Card_PDF_Builder {

	const MM_TO_PT = 2.8346456692913385; // 72 / 25.4
	const GRID_W   = 1134.0;
	const GRID_H   = 661.0;

	/** @var array<string, float> */
	private static $geom = array();

	public static function get_format_spec( $format = '90x50' ) {
		$is_85x55  = ( $format === '85x55' );
		$trim_w_mm = $is_85x55 ? 85.0 : 90.0;
		$trim_h_mm = $is_85x55 ? 55.0 : 50.0;
		$bleed_mm  = 3.0;
		$margin_mm = 5.0; // +5 mm poza BleedBox na znaczniki cięcia

		$bleed_w_mm = $trim_w_mm + ( 2.0 * $bleed_mm );   // 96 mm lub 91 mm
		$bleed_h_mm = $trim_h_mm + ( 2.0 * $bleed_mm );   // 56 mm lub 61 mm
		$media_w_mm = $bleed_w_mm + ( 2.0 * $margin_mm ); // 106 mm lub 101 mm
		$media_h_mm = $bleed_h_mm + ( 2.0 * $margin_mm ); // 66 mm lub 71 mm

		$bleed_x0 = $margin_mm * self::MM_TO_PT;
		$bleed_y0 = $margin_mm * self::MM_TO_PT;
		$bleed_w  = $bleed_w_mm * self::MM_TO_PT;
		$bleed_h  = $bleed_h_mm * self::MM_TO_PT;

		$trim_x0 = ( $margin_mm + $bleed_mm ) * self::MM_TO_PT;
		$trim_y0 = ( $margin_mm + $bleed_mm ) * self::MM_TO_PT;
		$trim_w  = $trim_w_mm * self::MM_TO_PT;
		$trim_h  = $trim_h_mm * self::MM_TO_PT;

		return array(
			'format'   => $is_85x55 ? '85x55' : '90x50',
			'media_w'  => $media_w_mm * self::MM_TO_PT,
			'media_h'  => $media_h_mm * self::MM_TO_PT,
			'bleed_x0' => $bleed_x0,
			'bleed_y0' => $bleed_y0,
			'bleed_x1' => $bleed_x0 + $bleed_w,
			'bleed_y1' => $bleed_y0 + $bleed_h,
			'bleed_w'  => $bleed_w,
			'bleed_h'  => $bleed_h,
			'trim_x0'  => $trim_x0,
			'trim_y0'  => $trim_y0,
			'trim_x1'  => $trim_x0 + $trim_w,
			'trim_y1'  => $trim_y0 + $trim_h,
			'trim_w'   => $trim_w,
			'trim_h'   => $trim_h,
			'kx'       => $bleed_w / self::GRID_W,
			'ky'       => $bleed_h / self::GRID_H,
			'k_uni'    => min( $bleed_w / self::GRID_W, $bleed_h / self::GRID_H ),
		);
	}

	/**
	 * Konwersja RGB [0..255] -> CMYK [0..1]; neutralne ciemne odcienie mapowane na czysty kanał K (100% K dla czerni).
	 */
	public static function rgb_to_cmyk( $rgb ) {
		$r = max( 0, min( 255, (int) $rgb[0] ) );
		$g = max( 0, min( 255, (int) $rgb[1] ) );
		$b = max( 0, min( 255, (int) $rgb[2] ) );

		// Czysta czerń i bardzo ciemne neutralne szarości -> czysty kanał K (bez składowych CMY)
		if ( max( $r, $g, $b ) - min( $r, $g, $b ) <= 14 && max( $r, $g, $b ) <= 38 ) {
			$lum = ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) / 255.0;
			$k   = ( $r <= 10 && $g <= 10 && $b <= 10 ) ? 1.0 : max( 0.85, min( 1.0, 1.0 - $lum ) );
			return array( 0.0, 0.0, 0.0, $k );
		}

		$rf = $r / 255.0;
		$gf = $g / 255.0;
		$bf = $b / 255.0;
		$k  = 1.0 - max( $rf, $gf, $bf );
		if ( $k >= 0.999 ) {
			return array( 0.0, 0.0, 0.0, 1.0 );
		}
		$c = ( 1.0 - $rf - $k ) / ( 1.0 - $k );
		$m = ( 1.0 - $gf - $k ) / ( 1.0 - $k );
		$y = ( 1.0 - $bf - $k ) / ( 1.0 - $k );
		return array( max( 0.0, $c ), max( 0.0, $m ), max( 0.0, $y ), max( 0.0, $k ) );
	}

	public static function pdf_fill_color( $rgb ) {
		list( $c, $m, $y, $k ) = self::rgb_to_cmyk( $rgb );
		return sprintf( "%.4F %.4F %.4F %.4F k\n", $c, $m, $y, $k );
	}

	public static function pdf_stroke_color_vals( $rgb ) {
		list( $c, $m, $y, $k ) = self::rgb_to_cmyk( $rgb );
		return sprintf( '%.4F %.4F %.4F %.4F', $c, $m, $y, $k );
	}

	public static function px( $x300 ) {
		return self::$geom['bleed_x0'] + ( $x300 * self::$geom['kx'] );
	}

	public static function py( $y300 ) {
		return self::$geom['bleed_y1'] - ( $y300 * self::$geom['ky'] );
	}

	public static function ps( $v300 ) {
		return $v300 * self::$geom['k_uni'];
	}

	public static function psx( $v300 ) {
		return $v300 * self::$geom['kx'];
	}

	public static function psy( $v300 ) {
		return $v300 * self::$geom['ky'];
	}

	public static function fill_rect( $x300, $y300, $w300, $h300, $rgb, $alpha_blend_bg = null, $alpha = 1.0 ) {
		if ( is_array( $alpha_blend_bg ) && $alpha < 1.0 ) {
			$rgb = array(
				(int) round( $alpha_blend_bg[0] + ( $rgb[0] - $alpha_blend_bg[0] ) * $alpha ),
				(int) round( $alpha_blend_bg[1] + ( $rgb[1] - $alpha_blend_bg[1] ) * $alpha ),
				(int) round( $alpha_blend_bg[2] + ( $rgb[2] - $alpha_blend_bg[2] ) * $alpha ),
			);
		}
		$x = self::px( $x300 );
		$w = self::psx( $w300 );
		$h = self::psy( $h300 );
		$y = self::py( $y300 + $h300 );
		return self::pdf_fill_color( $rgb ) . sprintf( "%.3F %.3F %.3F %.3F re f\n", $x, $y, $w, $h );
	}

	public static function ellipse_path_pt( $cx, $cy, $rx, $ry ) {
		$kappa = 0.55228475;
		$ox    = $rx * $kappa;
		$oy    = $ry * $kappa;
		return sprintf(
			"%.3F %.3F m\n%.3F %.3F %.3F %.3F %.3F %.3F c\n%.3F %.3F %.3F %.3F %.3F %.3F c\n%.3F %.3F %.3F %.3F %.3F %.3F c\n%.3F %.3F %.3F %.3F %.3F %.3F c\nh\n",
			$cx + $rx, $cy,
			$cx + $rx, $cy + $oy, $cx + $ox, $cy + $ry, $cx, $cy + $ry,
			$cx - $ox, $cy + $ry, $cx - $rx, $cy + $oy, $cx - $rx, $cy,
			$cx - $rx, $cy - $oy, $cx - $ox, $cy - $ry, $cx, $cy - $ry,
			$cx + $ox, $cy - $ry, $cx + $rx, $cy - $oy, $cx + $rx, $cy
		);
	}

	public static function fill_ellipse( $cx300, $cy300, $rx300, $ry300, $rgb ) {
		return self::pdf_fill_color( $rgb )
			. self::ellipse_path_pt( self::px( $cx300 ), self::py( $cy300 ), self::psx( $rx300 ), self::psy( $ry300 ) )
			. "f\n";
	}

	/**
	 * Wektorowe ikonki kontaktowe (phone, email, website, address, social) w stylu 'line' lub 'filled' (W kółku) w krzywych CMYK.
	 */
	public static function contact_icon_pt( $type, $style, $cx, $cy, $half_pt, $rgb, $bg_rgb ) {
		if ( $type === '' || $type === 'none' || $style === '' || $style === 'none' ) {
			return '';
		}
		$col       = self::pdf_stroke_color_vals( $rgb );
		$icon_lum  = ( 0.299 * (int) $rgb[0] ) + ( 0.587 * (int) $rgb[1] ) + ( 0.114 * (int) $rgb[2] );
		$bg_lum    = ( 0.299 * (int) $bg_rgb[0] ) + ( 0.587 * (int) $bg_rgb[1] ) + ( 0.114 * (int) $bg_rgb[2] );
		$cut_rgb   = ( abs( $icon_lum - $bg_lum ) < 68.0 )
			? ( $icon_lum < 128.0 ? array( 255, 255, 255 ) : array( 15, 23, 42 ) )
			: $bg_rgb;
		$bg        = self::pdf_stroke_color_vals( $cut_rgb );
		$r         = max( 1.8, (float) $half_pt );
		$lw        = max( 0.45, $r * 0.28 );
		$is_filled = ( $style === 'filled' );
		$out       = "q\n{$col} K {$col} k " . sprintf( '%.3F', $lw ) . " w 1 J 1 j\n";

		if ( $type === 'phone' ) {
			if ( $is_filled ) {
				$out .= self::ellipse_path_pt( $cx, $cy, $r * 1.15, $r * 1.15 ) . "f\n";
				$out .= "{$bg} K {$bg} k\n";
			}
			$s    = $is_filled ? ( $r * 0.76 ) : ( $r * 0.96 );
			$out .= "1 J 1 j\n";
			$out .= sprintf(
				"%.3F w\n%.3F %.3F m %.3F %.3F %.3F %.3F %.3F %.3F c %.3F %.3F %.3F %.3F %.3F %.3F c %.3F %.3F %.3F %.3F %.3F %.3F c %.3F %.3F l %.3F %.3F %.3F %.3F %.3F %.3F c %.3F %.3F l %.3F %.3F %.3F %.3F %.3F %.3F c %.3F %.3F l %.3F %.3F %.3F %.3F %.3F %.3F c %.3F %.3F l %.3F %.3F %.3F %.3F %.3F %.3F c %.3F %.3F l %.3F %.3F %.3F %.3F %.3F %.3F c h %s\n",
				max( 0.85, $r * 0.24 ),
				$cx - 0.45 * $s, $cy + 0.78 * $s,
				$cx - 0.66 * $s, $cy + 0.78 * $s, $cx - 0.82 * $s, $cy + 0.58 * $s, $cx - 0.82 * $s, $cy + 0.34 * $s,
				$cx - 0.82 * $s, $cy - 0.24 * $s, $cx - 0.24 * $s, $cy - 0.82 * $s, $cx + 0.34 * $s, $cy - 0.82 * $s,
				$cx + 0.58 * $s, $cy - 0.82 * $s, $cx + 0.78 * $s, $cy - 0.66 * $s, $cx + 0.78 * $s, $cy - 0.45 * $s,
				$cx + 0.78 * $s, $cy - 0.24 * $s,
				$cx + 0.78 * $s, $cy - 0.15 * $s, $cx + 0.70 * $s, $cy - 0.08 * $s, $cx + 0.61 * $s, $cy - 0.08 * $s,
				$cx + 0.33 * $s, $cy - 0.08 * $s,
				$cx + 0.24 * $s, $cy - 0.08 * $s, $cx + 0.17 * $s, $cy - 0.15 * $s, $cx + 0.15 * $s, $cy - 0.24 * $s,
				$cx + 0.11 * $s, $cy - 0.37 * $s,
				$cx - 0.12 * $s, $cy - 0.27 * $s, $cx - 0.27 * $s, $cy - 0.12 * $s, $cx - 0.37 * $s, $cy + 0.11 * $s,
				$cx - 0.24 * $s, $cy + 0.15 * $s,
				$cx - 0.15 * $s, $cy + 0.17 * $s, $cx - 0.08 * $s, $cy + 0.24 * $s, $cx - 0.08 * $s, $cy + 0.33 * $s,
				$cx - 0.08 * $s, $cy + 0.61 * $s,
				$cx - 0.08 * $s, $cy + 0.70 * $s, $cx - 0.15 * $s, $cy + 0.78 * $s, $cx - 0.24 * $s, $cy + 0.78 * $s,
				$is_filled ? 'f' : 'S'
			);
		} elseif ( $type === 'email' ) {
			if ( $is_filled ) {
				$w    = $r * 1.24;
				$h    = $r * 0.86;
				$out .= self::ellipse_path_pt( $cx, $cy, $r * 1.15, $r * 1.15 ) . "f\n";
				$out .= "{$bg} K " . sprintf( '%.3F', $lw * 0.92 ) . " w\n";
				$out .= sprintf( "%.3F %.3F %.3F %.3F re S\n", $cx - $w / 2, $cy - $h / 2, $w, $h );
				$out .= sprintf( "%.3F %.3F m %.3F %.3F l %.3F %.3F l S\n", $cx - $w / 2, $cy + $h / 2, $cx, $cy - $h * 0.10, $cx + $w / 2, $cy + $h / 2 );
			} else {
				$w    = $r * 1.9;
				$h    = $r * 1.28;
				$out .= sprintf( "%.3F %.3F %.3F %.3F re S\n", $cx - $w / 2, $cy - $h / 2, $w, $h );
				$out .= sprintf( "%.3F %.3F m %.3F %.3F l %.3F %.3F l S\n", $cx - $w / 2, $cy + $h / 2, $cx, $cy - $h * 0.08, $cx + $w / 2, $cy + $h / 2 );
			}
		} elseif ( $type === 'website' ) {
			if ( $is_filled ) {
				$gr   = $r * 0.72;
				$out .= self::ellipse_path_pt( $cx, $cy, $r * 1.15, $r * 1.15 ) . "f\n";
				$out .= "{$bg} K " . sprintf( '%.3F', $lw * 0.85 ) . " w\n";
				$out .= self::ellipse_path_pt( $cx, $cy, $gr, $gr ) . "S\n";
				$out .= self::ellipse_path_pt( $cx, $cy, $gr * 0.46, $gr ) . "S\n";
				$out .= sprintf( "%.3F %.3F m %.3F %.3F l S\n", $cx - $gr, $cy, $cx + $gr, $cy );
			} else {
				$out .= self::ellipse_path_pt( $cx, $cy, $r * 0.92, $r * 0.92 ) . "S\n";
				$out .= self::ellipse_path_pt( $cx, $cy, $r * 0.42, $r * 0.92 ) . "S\n";
				$out .= sprintf( "%.3F %.3F m %.3F %.3F l S\n", $cx - $r * 0.92, $cy, $cx + $r * 0.92, $cy );
			}
		} elseif ( $type === 'address' ) {
			if ( $is_filled ) {
				$out .= self::ellipse_path_pt( $cx, $cy, $r * 1.15, $r * 1.15 ) . "f\n";
				$out .= "{$bg} k\n";
				$out .= self::ellipse_path_pt( $cx, $cy + $r * 0.18, $r * 0.48, $r * 0.48 ) . "f\n";
				$out .= sprintf( "%.3F %.3F m %.3F %.3F l %.3F %.3F l h f\n", $cx - $r * 0.40, $cy - $r * 0.02, $cx + $r * 0.40, $cy - $r * 0.02, $cx, $cy - $r * 0.72 );
				$out .= "{$col} k\n" . self::ellipse_path_pt( $cx, $cy + $r * 0.18, $r * 0.18, $r * 0.18 ) . "f\n";
			} else {
				$out .= self::ellipse_path_pt( $cx, $cy + $r * 0.28, $r * 0.68, $r * 0.68 ) . "S\n";
				$out .= sprintf( "%.3F %.3F m %.3F %.3F l %.3F %.3F l S\n", $cx - $r * 0.56, $cy - $r * 0.08, $cx, $cy - $r * 0.98, $cx + $r * 0.56, $cy - $r * 0.08 );
				$out .= self::ellipse_path_pt( $cx, $cy + $r * 0.28, $r * 0.20, $r * 0.20 ) . "f\n";
			}
		} elseif ( $type === 'social' ) {
			if ( $is_filled ) {
				$out .= self::ellipse_path_pt( $cx, $cy, $r * 1.15, $r * 1.15 ) . "f\n";
				$out .= "{$bg} K {$bg} k\n";
			}
			$out .= self::ellipse_path_pt( $cx, $cy, $r * 0.38, $r * 0.38 ) . "S\n";
			if ( ! $is_filled ) {
				$out .= self::ellipse_path_pt( $cx, $cy, $r * 0.88, $r * 0.88 ) . "S\n";
			}
		}

		$out .= "Q\n";
		return $out;
	}

	public static function contact_icon( $type, $cx300, $cy300, $rgb, $bg_rgb ) {
		return self::contact_icon_pt( $type, 'filled', self::px( $cx300 ), self::py( $cy300 ), 2.6, $rgb, $bg_rgb );
	}

	/**
	 * Rysuje cienkie znaczniki cięcia (0.25 pt, 100% K CMYK) w 4 narożnikach wskazujących TrimBox,
	 * odsunięte na zewnątrz poza obszar spadu 3 mm (BleedBox), aby nigdy nie wchodziły w spad.
	 */
	public static function draw_trim_marks( $g ) {
		$gap = 0.5 * self::MM_TO_PT; // 0.5 mm odstępu od krawędzi BleedBox
		$len = 4.0 * self::MM_TO_PT; // 4.0 mm długości znacznika w strefie 5 mm MediaBox

		$tx0 = $g['trim_x0'];
		$ty0 = $g['trim_y0'];
		$tx1 = $g['trim_x1'];
		$ty1 = $g['trim_y1'];

		$bx0 = $g['bleed_x0'];
		$by0 = $g['bleed_y0'];
		$bx1 = $g['bleed_x1'];
		$by1 = $g['bleed_y1'];

		$out  = "q\n0.25 w\n0 0 0 1 K\n0 J\n";
		// Lewy dolny narożnik
		$out .= sprintf( "%.3F %.3F m %.3F %.3F l S\n", $tx0, $by0 - $gap, $tx0, $by0 - $gap - $len );
		$out .= sprintf( "%.3F %.3F m %.3F %.3F l S\n", $bx0 - $gap, $ty0, $bx0 - $gap - $len, $ty0 );
		// Prawy dolny narożnik
		$out .= sprintf( "%.3F %.3F m %.3F %.3F l S\n", $tx1, $by0 - $gap, $tx1, $by0 - $gap - $len );
		$out .= sprintf( "%.3F %.3F m %.3F %.3F l S\n", $bx1 + $gap, $ty0, $bx1 + $gap + $len, $ty0 );
		// Lewy górny narożnik
		$out .= sprintf( "%.3F %.3F m %.3F %.3F l S\n", $tx0, $by1 + $gap, $tx0, $by1 + $gap + $len );
		$out .= sprintf( "%.3F %.3F m %.3F %.3F l S\n", $bx0 - $gap, $ty1, $bx0 - $gap - $len, $ty1 );
		// Prawy górny narożnik
		$out .= sprintf( "%.3F %.3F m %.3F %.3F l S\n", $tx1, $by1 + $gap, $tx1, $by1 + $gap + $len );
		$out .= sprintf( "%.3F %.3F m %.3F %.3F l S\n", $bx1 + $gap, $ty1, $bx1 + $gap + $len, $ty1 );
		$out .= "Q\n";
		return $out;
	}

	/**
	 * Bezstratna ekstrakcja strumieni CMYK (/DeviceCMYK, 4 bajty/px) + opcjonalny 8-bit Alpha (/SMask) z zasobu GD.
	 * Zapewnia 100% czystą przestrzeń barwną /DeviceCMYK w pliku produkcyjnym PDF (bez /DeviceRGB).
	 */
	public static function encode_lossless_cmyk_xobjects( $gd_img ) {
		if ( ! $gd_img ) {
			return null;
		}
		$w        = imagesx( $gd_img );
		$h        = imagesy( $gd_img );
		$cmyk_raw = '';
		$alp_raw  = '';
		$has_alp  = false;

		for ( $y = 0; $y < $h; $y++ ) {
			$row_cmyk = '';
			$row_alp  = '';
			for ( $x = 0; $x < $w; $x++ ) {
				$rgba = imagecolorat( $gd_img, $x, $y );
				$gd_a = ( $rgba >> 24 ) & 0x7F;
				$r    = ( $rgba >> 16 ) & 0xFF;
				$g    = ( $rgba >> 8 ) & 0xFF;
				$b    = $rgba & 0xFF;
				$a8   = (int) round( ( 127 - $gd_a ) * 255 / 127 );
				if ( $a8 < 255 ) {
					$has_alp = true;
				}
				$max_c = ( $r >= $g ) ? ( ( $r >= $b ) ? $r : $b ) : ( ( $g >= $b ) ? $g : $b );
				if ( $max_c === 0 ) {
					$c8 = 0;
					$m8 = 0;
					$y8 = 0;
					$k8 = 255;
				} else {
					$k8 = 255 - $max_c;
					$c8 = (int) round( ( ( $max_c - $r ) * 255 ) / $max_c );
					$m8 = (int) round( ( ( $max_c - $g ) * 255 ) / $max_c );
					$y8 = (int) round( ( ( $max_c - $b ) * 255 ) / $max_c );
				}
				$row_cmyk .= chr( $c8 ) . chr( $m8 ) . chr( $y8 ) . chr( $k8 );
				$row_alp  .= chr( $a8 );
			}
			$cmyk_raw .= $row_cmyk;
			$alp_raw  .= $row_alp;
		}

		return array(
			'w'          => $w,
			'h'          => $h,
			'colorspace' => '/DeviceCMYK',
			'cmyk_zlib'  => gzcompress( $cmyk_raw, 6 ),
			'alp_zlib'   => $has_alp ? gzcompress( $alp_raw, 6 ) : '',
		);
	}

	/**
	 * Bezstratna ekstrakcja strumieni RGB + 8-bit Alpha (/FlateDecode + /SMask) z zasobu GD (kompatybilność wsteczna).
	 */
	public static function encode_lossless_png_xobjects( $gd_img ) {
		return self::encode_lossless_cmyk_xobjects( $gd_img );
	}

	/**
	 * Buduje 1-stronicowy, produkcyjny plik PDF 1.4 gotowy pod impozycję (MediaBox, BleedBox, TrimBox,
	 * znaczniki cięcia 0.25 pt 100% K, bezstratne logo/tło PNG, teksty w krzywych wektorowych).
	 */
	public static function build_single_side_vector_pdf( $data, $side = 'front', $logo_gd = null, $bg_gd = null ) {
		$format     = isset( $data['format'] ) ? (string) $data['format'] : '90x50';
		self::$geom = self::get_format_spec( $format );
		$g          = self::$geom;

		$w    = self::GRID_W;
		$h    = self::GRID_H;
		$safe = 130.0; // Bezpieczny margines 8 mm od linii cięcia (11 mm od krawędzi BleedBox)

		$layout     = iz_card_normalize_layout( $data['layout'] );
		$bg_hex     = ( $side === 'back' ) ? $data['bgBack'] : $data['bgFront'];
		$accent_hex = $data['accent'];
		$tp_hex     = ( $side === 'back' ) ? $data['textBack'] : $data['textPrimary'];
		$ts_hex     = $data['textSecondary'];

		$rgb_bg     = iz_card_hex_to_rgb( $bg_hex );
		$rgb_accent = iz_card_hex_to_rgb( $accent_hex );
		$rgb_tp     = iz_card_hex_to_rgb( $tp_hex );
		$rgb_ts     = iz_card_hex_to_rgb( $ts_hex );
		$rgb_white  = array( 248, 250, 252 );
		$rgb_dark   = array( 20, 23, 31 );
		$rgb_on_acc = ( iz_card_hex_luminance( $accent_hex ) < 145 ) ? $rgb_white : $rgb_dark;

		$fonts    = iz_card_find_fonts( ! empty( $data['fontPair'] ) ? $data['fontPair'] : 'Montserrat' );
		$out_bold = IZ_TTF_Outliner::load( $fonts['bold'] );
		$out_reg  = IZ_TTF_Outliner::load( $fonts['regular'] );
		if ( ! $out_bold && $out_reg ) {
			$out_bold = $out_reg;
		}
		if ( ! $out_reg && $out_bold ) {
			$out_reg = $out_bold;
		}

		$show_icons = ! empty( $data['showIcons'] );
		$company    = trim( (string) $data['company'] );
		$fullname   = trim( (string) $data['fullname'] );
		$role       = trim( (string) $data['role'] );
		$tagline    = trim( (string) $data['tagline'] );
		$website    = trim( (string) $data['website'] );

		$contacts = array();
		if ( trim( (string) $data['phone'] ) !== '' ) {
			$contacts[] = array( 'type' => 'phone', 'text' => trim( (string) $data['phone'] ) );
		}
		if ( trim( (string) $data['email'] ) !== '' ) {
			$contacts[] = array( 'type' => 'email', 'text' => trim( (string) $data['email'] ) );
		}
		if ( $website !== '' ) {
			$contacts[] = array( 'type' => 'website', 'text' => $website );
		}
		if ( trim( (string) $data['address'] ) !== '' ) {
			$contacts[] = array( 'type' => 'address', 'text' => trim( (string) $data['address'] ) );
		}

		$logo_ox = (float) ( $side === 'back' ? ( $data['backLogoOffsetX'] ?? 0 ) : ( $data['logoOffsetX'] ?? 0 ) );
		$logo_oy = (float) ( $side === 'back' ? ( $data['backLogoOffsetY'] ?? 0 ) : ( $data['logoOffsetY'] ?? 0 ) );
		$text_ox = (float) ( $side === 'back' ? ( $data['backTextOffsetX'] ?? 0 ) : ( $data['textOffsetX'] ?? 0 ) );
		$text_oy = (float) ( $side === 'back' ? ( $data['backTextOffsetY'] ?? 0 ) : ( $data['textOffsetY'] ?? 0 ) );

		// Otwórz strumień zawartości z przycięciem (clip) dokładnie do BleedBox (spady 3 mm)
		$stream       = sprintf( "q\n%.3F %.3F %.3F %.3F re W n\n", $g['bleed_x0'], $g['bleed_y0'], $g['bleed_w'], $g['bleed_h'] );
		$use_shading  = false;
		$shading_c0   = array( 0, 0, 0, 1 );
		$shading_c1   = array( 0, 0, 0, 1 );
		$logo_xobj    = null;
		$bg_xobj      = null;
		$logo_draw_op = '';

		// 1. Tło wypełniające cały BleedBox (grafika 2D CMYK ze spadami 3 mm, gradient CMYK lub jednolity kolor CMYK)
		if ( $bg_gd ) {
			$bg_xobj = self::encode_lossless_cmyk_xobjects( $bg_gd );
			if ( is_array( $bg_xobj ) && ( ! empty( $bg_xobj['cmyk_zlib'] ) || ! empty( $bg_xobj['rgb_zlib'] ) ) ) {
				$stream .= sprintf( "q %.3F 0 0 %.3F %.3F %.3F cm /ImBg Do Q\n", $g['bleed_w'], $g['bleed_h'], $g['bleed_x0'], $g['bleed_y0'] );
			} else {
				$stream .= self::fill_rect( 0, 0, $w, $h, $rgb_bg );
			}
		} elseif ( $layout === 'dark-executive' && empty( $data['elements'] ) && empty( $data['konvaMode'] ) ) {
			$use_shading = true;
			$top_rgb     = array( max( 0, $rgb_bg[0] - 8 ), max( 0, $rgb_bg[1] - 8 ), max( 0, $rgb_bg[2] - 6 ) );
			$bot_rgb     = array( min( 255, $rgb_bg[0] + 14 ), min( 255, $rgb_bg[1] + 14 ), min( 255, $rgb_bg[2] + 18 ) );
			$shading_c0  = self::rgb_to_cmyk( $top_rgb );
			$shading_c1  = self::rgb_to_cmyk( $bot_rgb );
			$stream     .= "q /Sh1 sh Q\n";
		} else {
			$stream .= self::fill_rect( 0, 0, $w, $h, $rgb_bg );
		}

		// Kompozycje wektorowe 100 szablonów Canva (pełny spad 3 mm, 100% CMYK)
		$bg_shape   = isset( $data['bgShape'] ) ? (string) $data['bgShape'] : 'solid';
		$accent_bar = isset( $data['accentBar'] ) ? (string) $data['accentBar'] : 'none';
		if ( ! $bg_gd ) {
			if ( $bg_shape === 'split-left-42' || $bg_shape === 'split-left' ) {
				$split_w = $g['trim_x0'] + ( $g['trim_w'] * 0.42 );
				$stream .= self::fill_rect( 0, 0, $split_w, $h, $rgb_accent );
			} elseif ( $bg_shape === 'split-right' ) {
				$sx0     = $g['trim_x0'] + ( $g['trim_w'] * 0.60 );
				$stream .= self::pdf_fill_color( $rgb_accent ) . sprintf( "%.3F 0 %.3F %.3F re f\n", $sx0, $w - $sx0, $h );
			} elseif ( $bg_shape === 'two-tone-card' ) {
				$sx0     = $g['trim_x0'] + ( $g['trim_w'] * 0.50 );
				$stream .= self::pdf_fill_color( $rgb_accent ) . sprintf( "%.3F 0 %.3F %.3F re f\n", $sx0, $w - $sx0, $h );
			} elseif ( $bg_shape === 'split-top-38' || $bg_shape === 'split-top' ) {
				$top_h   = ( $g['media_h'] - $g['trim_y1'] ) + ( $g['trim_h'] * 0.38 );
				$stream .= self::pdf_fill_color( $rgb_accent ) . sprintf( "0 %.3F %.3F %.3F re f\n", $h - $top_h, $w, $top_h );
			} elseif ( $bg_shape === 'split-bottom' ) {
				$bot_h   = $g['trim_y0'] + ( $g['trim_h'] * 0.36 );
				$stream .= self::pdf_fill_color( $rgb_accent ) . sprintf( "0 0 %.3F %.3F re f\n", $w, $bot_h );
			} elseif ( $bg_shape === 'geo-corner' ) {
				$gx0     = $g['trim_x0'] + ( $g['trim_w'] * 0.68 );
				$gy_bot  = $g['trim_y1'] - ( $g['trim_h'] * 0.38 );
				$stream .= self::pdf_fill_color( $rgb_accent );
				$stream .= sprintf( "%.3F %.3F m %.3F %.3F l %.3F %.3F l %.3F %.3F l h f\n", $gx0, $h, $w, $h, $w, $gy_bot, $gx0 + ( 10.0 * self::MM_TO_PT ), $gy_bot );
			} elseif ( $bg_shape === 'diagonal-split' ) {
				$dx0     = $g['trim_x0'] + ( $g['trim_w'] * 0.72 );
				$dx1     = $g['trim_x0'] + ( $g['trim_w'] * 0.48 );
				$stream .= self::pdf_fill_color( $rgb_accent );
				$stream .= sprintf( "%.3F %.3F m %.3F %.3F l %.3F 0 l %.3F 0 l h f\n", $dx0, $h, $w, $h, $w, $dx1 );
			} elseif ( $bg_shape === 'chevron-side' ) {
				$cx0     = $g['trim_x0'] + ( $g['trim_w'] * 0.76 );
				$cx1     = $g['trim_x0'] + ( $g['trim_w'] * 0.64 );
				$cy_mid  = $g['trim_y0'] + ( $g['trim_h'] * 0.50 );
				$stream .= self::pdf_fill_color( $rgb_accent );
				$stream .= sprintf( "%.3F %.3F m %.3F %.3F l %.3F 0 l %.3F 0 l %.3F %.3F l h f\n", $cx0, $h, $w, $h, $w, $cx0, $cx1, $cy_mid );
			} elseif ( $bg_shape === 'ribbon-corner' ) {
				$rx0     = $g['trim_x0'] + ( $g['trim_w'] * 0.70 );
				$rx1     = $g['trim_x0'] + ( $g['trim_w'] * 0.84 );
				$ry0     = $g['trim_y1'] - ( $g['trim_h'] * 0.44 );
				$ry1     = $g['trim_y1'] - ( $g['trim_h'] * 0.22 );
				$stream .= self::pdf_fill_color( $rgb_accent );
				$stream .= sprintf( "%.3F %.3F m %.3F %.3F l %.3F %.3F l %.3F %.3F l h f\n", $rx0, $h, $rx1, $h, $w, $ry1, $w, $ry0 );
			} elseif ( $bg_shape === 'side-arc' ) {
				$soft_rgb = iz_card_mix_rgb( $bg_hex, $accent_hex, 0.24 );
				$stream  .= self::pdf_fill_color( $soft_rgb );
				$stream  .= self::ellipse_path_pt( $g['trim_x1'] + ( 4.0 * self::MM_TO_PT ), $g['trim_y0'] + ( $g['trim_h'] * 0.50 ), 34.0 * self::MM_TO_PT, 34.0 * self::MM_TO_PT ) . "f\n";
			} elseif ( $bg_shape === 'corner-circle' ) {
				$soft_rgb = iz_card_mix_rgb( $bg_hex, $accent_hex, 0.28 );
				$stream  .= self::pdf_fill_color( $soft_rgb );
				$stream  .= self::ellipse_path_pt( $g['trim_x1'] - ( 6.0 * self::MM_TO_PT ), $g['trim_y1'] - ( 6.0 * self::MM_TO_PT ), 22.0 * self::MM_TO_PT, 22.0 * self::MM_TO_PT ) . "f\n";
			} elseif ( $bg_shape === 'center-badge' ) {
				$soft_rgb = iz_card_mix_rgb( $bg_hex, $accent_hex, 0.18 );
				$stream  .= self::pdf_fill_color( $soft_rgb );
				$stream  .= self::ellipse_path_pt( $g['trim_x0'] + ( $g['trim_w'] * 0.50 ), $g['trim_y0'] + ( $g['trim_h'] * 0.50 ), 18.0 * self::MM_TO_PT, 18.0 * self::MM_TO_PT ) . "f\n";
			} elseif ( $bg_shape === 'accent-pill' ) {
				$soft_rgb = iz_card_mix_rgb( $bg_hex, $accent_hex, 0.18 );
				$px0      = $g['trim_x0'] + ( $g['trim_w'] * 0.58 );
				$pw       = $g['trim_w'] * 0.36;
				$py0      = $g['trim_y0'] + ( 6.0 * self::MM_TO_PT );
				$ph       = $g['trim_h'] - ( 12.0 * self::MM_TO_PT );
				$stream  .= self::pdf_fill_color( $soft_rgb ) . sprintf( "%.3F %.3F %.3F %.3F re f\n", $px0, $py0, $pw, $ph );
			} elseif ( $bg_shape === 'soft-pill' ) {
				$soft_rgb = iz_card_mix_rgb( $bg_hex, $accent_hex, 0.16 );
				$px0      = $g['trim_x0'] + ( $g['trim_w'] * 0.62 );
				$py_top   = $g['trim_y1'] - ( $g['trim_h'] * 0.25 );
				$stream  .= self::pdf_fill_color( $soft_rgb ) . sprintf( "%.3F 0 %.3F %.3F re f\n", $px0, $w - $px0, $py_top );
			} elseif ( $bg_shape === 'left-pillar' || $bg_shape === 'left-strip' || $accent_bar === 'left-strip' ) {
				$strip_w = $g['trim_x0'] + ( ( $bg_shape === 'left-pillar' ? 10.0 : 4.2 ) * self::MM_TO_PT );
				$stream .= self::pdf_fill_color( $rgb_accent ) . sprintf( "0 0 %.3F %.3F re f\n", $strip_w, $h );
			} elseif ( $bg_shape === 'right-strip' ) {
				$rx0     = $g['trim_x1'] - ( 4.2 * self::MM_TO_PT );
				$stream .= self::pdf_fill_color( $rgb_accent ) . sprintf( "%.3F 0 %.3F %.3F re f\n", $rx0, $w - $rx0, $h );
			} elseif ( $bg_shape === 'bottom-strip' || $accent_bar === 'bottom-strip' ) {
				$strip_h = $g['trim_y0'] + ( 3.8 * self::MM_TO_PT );
				$stream .= self::pdf_fill_color( $rgb_accent ) . sprintf( "0 0 %.3F %.3F re f\n", $w, $strip_h );
			} elseif ( $bg_shape === 'top-strip' || $accent_bar === 'top-strip' ) {
				$strip_h = ( $g['media_h'] - $g['trim_y1'] ) + ( 6.0 * self::MM_TO_PT );
				$stream .= self::pdf_fill_color( $rgb_accent ) . sprintf( "0 %.3F %.3F %.3F re f\n", $h - $strip_h, $w, $strip_h );
			} elseif ( $bg_shape === 'double-frame' ) {
				$fi1 = 4.0 * self::MM_TO_PT;
				$fi2 = 5.3 * self::MM_TO_PT;
				$st  = self::pdf_stroke_color_vals( $rgb_accent );
				$stream .= "{$st} K 0.75 w " . sprintf( "%.3F %.3F %.3F %.3F re S\n", $g['trim_x0'] + $fi1, $g['trim_y0'] + $fi1, $g['trim_w'] - 2 * $fi1, $g['trim_h'] - 2 * $fi1 );
				$stream .= "{$st} K 0.45 w " . sprintf( "%.3F %.3F %.3F %.3F re S\n", $g['trim_x0'] + $fi2, $g['trim_y0'] + $fi2, $g['trim_w'] - 2 * $fi2, $g['trim_h'] - 2 * $fi2 );
			} elseif ( $bg_shape === 'corner-brackets' ) {
				$fi = 4.0 * self::MM_TO_PT;
				$bl = 7.5 * self::MM_TO_PT;
				$xL = $g['trim_x0'] + $fi;
				$xR = $g['trim_x1'] - $fi;
				$yB = $g['trim_y0'] + $fi;
				$yT = $g['trim_y1'] - $fi;
				$st = self::pdf_stroke_color_vals( $rgb_accent );
				$stream .= "{$st} K 0.90 w " . sprintf(
					"%.3F %.3F m %.3F %.3F l %.3F %.3F l S %.3F %.3F m %.3F %.3F l %.3F %.3F l S %.3F %.3F m %.3F %.3F l %.3F %.3F l S %.3F %.3F m %.3F %.3F l %.3F %.3F l S\n",
					$xL, $yT - $bl, $xL, $yT, $xL + $bl, $yT,
					$xR - $bl, $yT, $xR, $yT, $xR, $yT - $bl,
					$xL, $yB + $bl, $xL, $yB, $xL + $bl, $yB,
					$xR - $bl, $yB, $xR, $yB, $xR, $yB + $bl
				);
			}
		}

		// Cienka ramka wewnętrzna (np. Royal Frame 4 mm wewnątrz TrimBox)
		$frame_inset = isset( $data['frameInsetMm'] ) ? (float) $data['frameInsetMm'] : 0.0;
		if ( $frame_inset >= 2.0 && $frame_inset <= 10.0 ) {
			$fi_pt   = $frame_inset * self::MM_TO_PT;
			$fx      = $g['trim_x0'] + $fi_pt;
			$fy      = $g['trim_y0'] + $fi_pt;
			$fw      = $g['trim_w'] - ( 2.0 * $fi_pt );
			$fh      = $g['trim_h'] - ( 2.0 * $fi_pt );
			$stream .= self::pdf_stroke_color_vals( $rgb_accent ) . " K 0.60 w " . sprintf( "%.3F %.3F %.3F %.3F re S\n", $fx, $fy, $fw, $fh );
		}

		// Pionowy separator (np. Soft Editorial)
		$v_div_x = isset( $data['vDividerX'] ) ? (float) $data['vDividerX'] : 0.0;
		if ( $v_div_x > 0.0 ) {
			$vx_pt   = $g['trim_x0'] + ( $v_div_x * self::MM_TO_PT );
			$vy0     = $g['trim_y0'] + ( 6.0 * self::MM_TO_PT );
			$vy1     = $g['trim_y1'] - ( 6.0 * self::MM_TO_PT );
			$stream .= self::pdf_stroke_color_vals( $rgb_accent ) . " K 0.50 w " . sprintf( "%.3F %.3F m %.3F %.3F l S\n", $vx_pt, $vy0, $vx_pt, $vy1 );
		}

		// Pozioma linia podziału (opcjonalnie podwójna dla Botanical & Kraft)
		$divider_y_mm   = isset( $data['dividerY'] ) ? (float) $data['dividerY'] : 0.0;
		$double_divider = ! empty( $data['doubleDivider'] );
		if ( $divider_y_mm > 0.0 ) {
			$div_y_pt = $g['trim_y1'] - ( $divider_y_mm * self::MM_TO_PT );
			$div_x0   = $g['trim_x0'] + ( 6.0 * self::MM_TO_PT );
			$div_x1   = $g['trim_x0'] + $g['trim_w'] - ( 6.0 * self::MM_TO_PT );
			$stream  .= self::pdf_stroke_color_vals( $rgb_accent ) . " K 0.45 w " . sprintf( "%.3F %.3F m %.3F %.3F l S\n", $div_x0, $div_y_pt, $div_x1, $div_y_pt );
			if ( $double_divider ) {
				$div_y2  = $div_y_pt - ( 1.0 * self::MM_TO_PT );
				$stream .= self::pdf_stroke_color_vals( $rgb_accent ) . " K 0.35 w " . sprintf( "%.3F %.3F m %.3F %.3F l S\n", $div_x0, $div_y2, $div_x1, $div_y2 );
			}
		}

		// Tryb 2 (Etap 2): Renderowanie 1:1 dowolnych niezależnych linijek, ikon SVG, logo oraz kodu QR z edytora Konva.js (w mm względem TrimBox)
		$is_konva_mode = ! empty( $data['konvaMode'] )
			|| ( ! empty( $data['elements'] ) && is_array( $data['elements'] ) )
			|| ( ! empty( $data['qrBox'] ) && is_array( $data['qrBox'] ) && ! empty( $data['qrBox']['modules'] ) )
			|| ( $logo_gd && ! empty( $data['logoBox'] ) && is_array( $data['logoBox'] ) );

		if ( $is_konva_mode ) {
			$trim_x0 = $g['trim_x0'];
			$trim_y1 = $g['trim_y1']; // Góra TrimBox w układzie PDF (y rośnie w górę)

			// Bezstratne logo w dokładnej pozycji (xMm, yMm, wMm, hMm względem lewego górnego rogu TrimBox)
			if ( $logo_gd && ! empty( $data['logoBox'] ) && is_array( $data['logoBox'] ) ) {
				$lb   = $data['logoBox'];
				$lw_m = max( 2.0, (float) ( $lb['wMm'] ?? 20.0 ) );
				$lh_m = max( 2.0, (float) ( $lb['hMm'] ?? 12.0 ) );
				$lx_m = (float) ( $lb['xMm'] ?? 6.0 );
				$ly_m = (float) ( $lb['yMm'] ?? 6.0 );

				$logo_xobj = self::encode_lossless_cmyk_xobjects( $logo_gd );
				if ( is_array( $logo_xobj ) && ( ! empty( $logo_xobj['cmyk_zlib'] ) || ! empty( $logo_xobj['rgb_zlib'] ) ) ) {
					$pt_w    = $lw_m * self::MM_TO_PT;
					$pt_h    = $lh_m * self::MM_TO_PT;
					$pt_x    = $trim_x0 + ( $lx_m * self::MM_TO_PT );
					$pt_y    = $trim_y1 - ( ( $ly_m + $lh_m ) * self::MM_TO_PT );
					$stream .= sprintf( "q %.3F 0 0 %.3F %.3F %.3F cm /ImLogo Do Q\n", $pt_w, $pt_h, $pt_x, $pt_y );
				}
			}

			// Wszystkie niezależne linijki tekstu zamieniane na czyste krzywe wektorowe + ikony wektorowe
			$el_list = ( ! empty( $data['elements'] ) && is_array( $data['elements'] ) ) ? $data['elements'] : array();
			foreach ( $el_list as $el ) {
				if ( ! is_array( $el ) ) {
					continue;
				}
				$txt = trim( (string) ( $el['text'] ?? '' ) );
				if ( $txt === '' ) {
					continue;
				}
				$font_family = (string) ( $el['fontFamily'] ?? 'Montserrat' );
				$is_bold     = ! empty( $el['bold'] );
				$el_fonts    = iz_card_find_fonts( $font_family );
				$outliner    = IZ_TTF_Outliner::load( $is_bold ? $el_fonts['bold'] : $el_fonts['regular'] );
				if ( ! $outliner ) {
					$outliner = $is_bold ? $out_bold : $out_reg;
				}
				if ( ! $outliner ) {
					continue;
				}

				$font_pt  = max( 5.0, min( 42.0, (float) ( $el['fontSizePt'] ?? 9.0 ) ) );
				$x_mm     = (float) ( $el['xMm'] ?? 6.0 );
				$y_mm     = (float) ( $el['yMm'] ?? 6.0 );
				$max_w_mm = max( 10.0, (float) ( $el['maxWMm'] ?? 78.0 ) );
				$align    = in_array( (string) ( $el['align'] ?? 'left' ), array( 'left', 'center', 'right' ), true ) ? (string) $el['align'] : 'left';
				$el_rgb   = iz_card_hex_to_rgb( iz_card_sanitize_hex( $el['color'] ?? $tp_hex, $tp_hex ) );
				$icon_t   = (string) ( $el['iconType'] ?? 'none' );
				$icon_s   = (string) ( $el['iconStyle'] ?? 'none' );
				$has_icon = ( $icon_t !== 'none' && $icon_s !== 'none' && in_array( $icon_t, array( 'phone', 'email', 'website', 'address', 'social' ), true ) );

				// W trybie Konva.js (konvaMode) szerokość maxWMm jest już wyliczona przez walidator z buforem 4 mm
				// oraz odzwierciedla 1:1 ręczne przesunięcia tekstu/QR/logo. Dodatkowe zawężanie uruchamiamy tylko dla starszego payloadu.
				if ( empty( $data['konvaMode'] ) && empty( $el['customPosition'] ) ) {
					$obstacles = array();
					if ( $logo_gd && ! empty( $data['logoBox'] ) && is_array( $data['logoBox'] ) ) {
						$obstacles[] = array(
							'xMm' => (float) ( $data['logoBox']['xMm'] ?? 60.0 ),
							'yMm' => (float) ( $data['logoBox']['yMm'] ?? 6.0 ),
							'wMm' => (float) ( $data['logoBox']['wMm'] ?? 20.0 ),
							'hMm' => (float) ( $data['logoBox']['hMm'] ?? 12.0 ),
						);
					}
					if ( ! empty( $data['qrBox'] ) && is_array( $data['qrBox'] ) && ! empty( $data['qrBox']['modules'] ) ) {
						$qr_s        = max( 8.0, (float) ( $data['qrBox']['sizeMm'] ?? 16.0 ) );
						$obstacles[] = array(
							'xMm' => (float) ( $data['qrBox']['xMm'] ?? 66.0 ),
							'yMm' => (float) ( $data['qrBox']['yMm'] ?? 28.0 ),
							'wMm' => $qr_s,
							'hMm' => $qr_s,
						);
					}
					$gap_mm     = 3.5;
					$est_line_h = max( 4.5, ( $font_pt / self::MM_TO_PT ) * 2.2 );
					foreach ( $obstacles as $ob ) {
						if ( $ob['yMm'] < ( $y_mm + $est_line_h ) && ( $ob['yMm'] + $ob['hMm'] + $gap_mm ) > $y_mm ) {
							if ( $align === 'right' ) {
								if ( ( $ob['xMm'] + $ob['wMm'] ) < ( $x_mm + $max_w_mm - 8.0 ) && ( $ob['xMm'] + $ob['wMm'] + $gap_mm ) > $x_mm ) {
									$new_x    = $ob['xMm'] + $ob['wMm'] + $gap_mm;
									$max_w_mm = max( 14.0, ( $x_mm + $max_w_mm ) - $new_x );
									$x_mm     = $new_x;
								}
							} elseif ( $ob['xMm'] > ( $x_mm + 8.0 ) && ( $ob['xMm'] - $gap_mm ) < ( $x_mm + $max_w_mm ) ) {
								$max_w_mm = max( 14.0, $ob['xMm'] - $gap_mm - $x_mm );
							}
						}
					}
				}

				$base_x_pt   = $trim_x0 + ( $x_mm * self::MM_TO_PT );
				$base_y_pt   = $trim_y1 - ( $y_mm * self::MM_TO_PT ) - ( $font_pt * 0.82 );
				$max_w_pt    = $max_w_mm * self::MM_TO_PT;
				$icon_size_p = $font_pt * 0.82;
				$icon_gap_pt = $has_icon ? ( $icon_size_p + ( 1.6 * self::MM_TO_PT ) ) : 0.0;
				$avail_w_pt  = max( 14.0, $max_w_pt - $icon_gap_pt );

				// Zawijanie wyrazów z poszanowaniem ręcznych podziałów wiersza (Enter)
				$explicit_lines = preg_split( '/\r?\n/', $txt );
				$wrapped_lines  = array();
				foreach ( $explicit_lines as $exp_line ) {
					$exp_line = trim( (string) $exp_line );
					if ( $exp_line === '' ) {
						continue;
					}
					$words    = preg_split( '/\s+/u', $exp_line );
					$cur_line = '';
					foreach ( $words as $w ) {
						if ( $w === '' ) {
							continue;
						}
						$cand   = ( $cur_line === '' ) ? $w : ( $cur_line . ' ' . $w );
						$cand_w = $outliner->measure_width_pt( IZ_TTF_Outliner::utf8_to_codepoints( $cand ), $font_pt, 0.0 );
						if ( $cur_line !== '' && $cand_w > $avail_w_pt ) {
							$wrapped_lines[] = $cur_line;
							$cur_line        = $w;
						} else {
							$cur_line = $cand;
						}
					}
					if ( $cur_line !== '' ) {
						$wrapped_lines[] = $cur_line;
					}
				}
				if ( empty( $wrapped_lines ) ) {
					$wrapped_lines = array( $txt );
				}

				$first_w_pt = $outliner->measure_width_pt( IZ_TTF_Outliner::utf8_to_codepoints( $wrapped_lines[0] ), $font_pt, 0.0 );
				$draw_w     = min( $avail_w_pt, $first_w_pt );
				if ( $has_icon ) {
					if ( $align === 'center' ) {
						$center_x_pt = $base_x_pt + ( $max_w_pt / 2.0 );
						$icon_cx     = $center_x_pt - ( ( $draw_w + $icon_gap_pt ) / 2.0 ) + ( $icon_size_p * 0.5 );
					} elseif ( $align === 'right' ) {
						$right_x_pt = $base_x_pt + $max_w_pt;
						$icon_cx    = ( $right_x_pt - $draw_w ) - $icon_gap_pt + ( $icon_size_p * 0.5 );
					} else {
						$icon_cx = $base_x_pt + ( $icon_size_p * 0.5 );
					}
					$stream .= self::contact_icon_pt( $icon_t, $icon_s, $icon_cx, $base_y_pt + ( $font_pt * 0.32 ), $font_pt * 0.36, $el_rgb, $rgb_bg );
				}

				$line_step_pt = $font_pt * 1.22;
				foreach ( $wrapped_lines as $li => $line_str ) {
					$ly_pt     = $base_y_pt - ( $li * $line_step_pt );
					$lw_pt     = $outliner->measure_width_pt( IZ_TTF_Outliner::utf8_to_codepoints( $line_str ), $font_pt, 0.0 );
					$centered  = false;
					$text_x_pt = $base_x_pt;
					if ( $align === 'center' ) {
						$text_x_pt = $base_x_pt + ( $max_w_pt / 2.0 ) + ( $icon_gap_pt / 2.0 );
						$centered  = true;
					} elseif ( $align === 'right' ) {
						$text_x_pt = ( $base_x_pt + $max_w_pt ) - min( $avail_w_pt, $lw_pt );
					} elseif ( $has_icon ) {
						$text_x_pt = $base_x_pt + $icon_gap_pt;
					}

					$stream .= $outliner->render_outlined_text(
						$line_str,
						$text_x_pt,
						$ly_pt,
						$font_pt,
						$avail_w_pt,
						$el_rgb,
						$centered,
						0.0
					);
				}
			}

			// Wektorowy kod QR w CMYK (z opcją białego tła ze strefą ciszy)
			if ( ! empty( $data['qrBox'] ) && is_array( $data['qrBox'] ) && ! empty( $data['qrBox']['modules'] ) && is_array( $data['qrBox']['modules'] ) ) {
				$qb      = $data['qrBox'];
				$modules = $qb['modules'];
				$n_mod   = count( $modules );
				if ( $n_mod >= 11 && $n_mod <= 177 ) {
					$qr_x_pt   = $trim_x0 + ( (float) ( $qb['xMm'] ?? 66.0 ) * self::MM_TO_PT );
					$qr_size   = max( 8.0, min( 46.0, (float) ( $qb['sizeMm'] ?? 16.0 ) ) ) * self::MM_TO_PT;
					$qr_y_top  = $trim_y1 - ( (float) ( $qb['yMm'] ?? 28.0 ) * self::MM_TO_PT );
					$qr_y_bot  = $qr_y_top - $qr_size;
					$bg_type   = ( isset( $qb['bgType'] ) && $qb['bgType'] === 'transparent' ) ? 'transparent' : 'white';
					$qr_rgb    = iz_card_hex_to_rgb( iz_card_sanitize_hex( $qb['color'] ?? '#000000', '#000000' ) );
					$quiet     = 2.0; // Strefa ciszy 2 moduły z każdej strony
					$cell_pt   = $qr_size / ( $n_mod + ( 2.0 * $quiet ) );

					if ( $bg_type === 'white' ) {
						$stream .= sprintf( "0 0 0 0 k\n%.3F %.3F %.3F %.3F re f\n", $qr_x_pt, $qr_y_bot, $qr_size, $qr_size );
					}

					$stream .= self::pdf_fill_color( $qr_rgb );
					for ( $row = 0; $row < $n_mod; $row++ ) {
						$row_str = (string) $modules[ $row ];
						$col     = 0;
						while ( $col < $n_mod ) {
							if ( isset( $row_str[ $col ] ) && $row_str[ $col ] === '1' ) {
								$run = 1;
								while ( ( $col + $run ) < $n_mod && isset( $row_str[ $col + $run ] ) && $row_str[ $col + $run ] === '1' ) {
									$run++;
								}
								$mx      = $qr_x_pt + ( ( $quiet + $col ) * $cell_pt );
								$my      = $qr_y_top - ( ( $quiet + $row + 1 ) * $cell_pt );
								$mw      = $run * $cell_pt;
								$stream .= sprintf( "%.3F %.3F %.3F %.3F re ", $mx, $my, $mw, $cell_pt );
								$col    += $run;
							} else {
								$col++;
							}
						}
					}
					$stream .= "f\n";
				}
			}

			// Zamknij przycięcie do BleedBox, narysuj zewnętrzne znaczniki cięcia 0.25 pt 100% K i złóż PDF
			$stream .= "Q\n";
			$stream .= self::draw_trim_marks( $g );
			return self::assemble_pdf_document( $g, $stream, false, $shading_c0, $shading_c1, $bg_xobj, $logo_xobj );
		}

		// Pomocnicze funkcje rysowania tekstów w krzywych (proporcjonalnie bez zniekształceń glifów)
		$draw_text = function( $txt, $x300, $y300, $max_w300, $size300, $rgb, $is_bold = false, $centered = false, $tracking = 0.0 ) use ( $out_bold, $out_reg ) {
			$outliner = $is_bold ? $out_bold : $out_reg;
			if ( ! $outliner ) {
				return '';
			}
			$font_pt = $size300 * self::$geom['k_uni'] * 1.18;
			return $outliner->render_outlined_text(
				$txt,
				self::px( $x300 ),
				self::py( $y300 ),
				$font_pt,
				self::psx( $max_w300 ),
				$rgb,
				$centered,
				$tracking
			);
		};

		$draw_tracked = function( $txt, $x300, $y300, $max_w300, $size300, $rgb, $is_bold = false, $centered = false ) use ( $draw_text ) {
			$txt = trim( (string) $txt );
			if ( $txt === '' ) {
				return '';
			}
			$upper   = mb_strtoupper( $txt, 'UTF-8' );
			$char_ct = mb_strlen( $upper, 'UTF-8' );
			$track   = ( $char_ct <= 38 ) ? 0.14 : 0.0;
			return $draw_text( $upper, $x300, $y300, $max_w300, $size300, $rgb, $is_bold, $centered, $track );
		};

		$draw_contacts = function( $list, $x300, $y_start300, $max_w300, $line_h300, $pt300, $two_cols ) use ( $show_icons, $rgb_tp, $rgb_accent, $rgb_bg, $draw_text ) {
			if ( empty( $list ) ) {
				return '';
			}
			$s_out = '';
			if ( $two_cols && count( $list ) >= 2 ) {
				$col_gap = 30.0;
				$col_w   = ( $max_w300 - $col_gap ) / 2.0;
				$left    = array_slice( $list, 0, 2 );
				$right   = array_slice( $list, 2 );
				foreach ( $left as $idx => $item ) {
					$ly = $y_start300 + ( $idx * $line_h300 );
					if ( $show_icons ) {
						$s_out .= self::contact_icon( $item['type'], $x300 + 11, $ly - 8, $rgb_accent, $rgb_bg );
						$s_out .= $draw_text( $item['text'], $x300 + 36, $ly, $col_w - 36, $pt300, $rgb_tp, false, false );
					} else {
						$s_out .= $draw_text( $item['text'], $x300, $ly, $col_w, $pt300, $rgb_tp, false, false );
					}
				}
				$rx = $x300 + $col_w + $col_gap;
				foreach ( $right as $idx => $item ) {
					$ly = $y_start300 + ( $idx * $line_h300 );
					if ( $show_icons ) {
						$s_out .= self::contact_icon( $item['type'], $rx + 11, $ly - 8, $rgb_accent, $rgb_bg );
						$s_out .= $draw_text( $item['text'], $rx + 36, $ly, $col_w - 36, $pt300, $rgb_tp, false, false );
					} else {
						$s_out .= $draw_text( $item['text'], $rx, $ly, $col_w, $pt300, $rgb_tp, false, false );
					}
				}
				return $s_out;
			}

			foreach ( $list as $idx => $item ) {
				$ly = $y_start300 + ( $idx * $line_h300 );
				if ( $show_icons ) {
					$s_out .= self::contact_icon( $item['type'], $x300 + 11, $ly - 8, $rgb_accent, $rgb_bg );
					$s_out .= $draw_text( $item['text'], $x300 + 38, $ly, $max_w300 - 38, $pt300, $rgb_tp, false, false );
				} else {
					$s_out .= $draw_text( $item['text'], $x300, $ly, $max_w300, $pt300, $rgb_tp, false, false );
				}
			}
			return $s_out;
		};

		// Pomocnicze wstawianie logo z przycięciem do bezpiecznej strefy 130..1004 x 130..531
		$prepare_logo = function( $surface_hex, $box_x, $box_y, $max_w, $max_h, $align ) use ( $logo_gd, $logo_ox, $logo_oy, $w, $h, $safe, &$logo_xobj, &$logo_draw_op ) {
			if ( ! $logo_gd ) {
				return array( 'w' => 0.0, 'h' => 0.0, 'x' => $box_x, 'y' => $box_y );
			}
			$prep = iz_card_prepare_logo_for_bg_gd( $logo_gd, $surface_hex );
			$src  = $prep['img'];
			$lw   = imagesx( $src );
			$lh   = imagesy( $src );
			$dw   = 0.0;
			$dh   = 0.0;
			$dx   = $box_x;
			$dy   = $box_y;

			if ( $lw > 0 && $lh > 0 ) {
				$scale = min( $max_w / $lw, $max_h / $lh );
				$dw    = $lw * $scale;
				$dh    = $lh * $scale;
				if ( $align === 'right' ) {
					$dx = $box_x + $max_w - $dw;
				} elseif ( $align === 'left' ) {
					$dx = $box_x;
				} else {
					$dx = $box_x + ( $max_w - $dw ) / 2.0;
				}
				$dy = $box_y + ( $max_h - $dh ) / 2.0;

				// Zastosuj przesunięcie Drag & Drop przycięte do bezpiecznej strefy 8 mm od linii cięcia (safe=130)
				$dx = max( $safe, min( $w - $safe - $dw, $dx + $logo_ox ) );
				$dy = max( $safe, min( $h - $safe - $dh, $dy + $logo_oy ) );

				$logo_xobj    = self::encode_lossless_png_xobjects( $src );
				$pt_x         = self::px( $dx );
				$pt_y         = self::py( $dy + $dh );
				$pt_w         = self::ps( $dw );
				$pt_h         = self::ps( $dh );
				$logo_draw_op = sprintf( "q %.3F 0 0 %.3F %.3F %.3F cm /ImLogo Do Q\n", $pt_w, $pt_h, $pt_x, $pt_y );
			}

			if ( ! empty( $prep['owned'] ) && $src ) {
				imagedestroy( $src );
			}

			return array( 'w' => $dw, 'h' => $dh, 'x' => $dx, 'y' => $dy );
		};

		// Przycięcie przesunięcia bloku tekstów do bezpiecznego marginesu 8 mm (safe = 130)
		$clamp_tx = function( $base_x, $block_w, $min_x = 130.0, $max_right = 1004.0 ) use ( $text_ox ) {
			$avail_w = max( 80.0, $max_right - $min_x );
			$bw      = min( $block_w, $avail_w );
			return max( $min_x, min( $max_right - $bw, $base_x + $text_ox ) );
		};
		$clamp_ty = function( $base_top, $block_h, $min_top = 130.0, $max_bot = 531.0 ) use ( $text_oy ) {
			$bh = min( $block_h, $max_bot - $min_top );
			return max( $min_top, min( $max_bot - $bh, $base_top + $text_oy ) );
		};

		if ( $side === 'front' ) {
			if ( $layout === 'studio-editorial' ) {
				// 1. STUDIO EDITORIAL (wszystkie teksty i logo >= 130 px = 8 mm od linii cięcia)
				$x_base     = $safe;
				$right_lim  = $w - $safe;
				$header_max = $right_lim - $x_base;

				if ( $logo_gd ) {
					$placed     = $prepare_logo( $bg_hex, $right_lim - 265, $safe, 265, 190, 'right' );
					$stream    .= $logo_draw_op;
					if ( $placed['y'] < 310 ) {
						$header_max = max( 320, ( $placed['x'] - 28 ) - $x_base );
					}
				}

				$block_top = $clamp_ty( $safe, 392.0, $safe, $h - $safe );
				$dy_shift  = $block_top - $safe;
				$tx        = $clamp_tx( $x_base, $header_max, $safe, $right_lim );

				$stream .= self::fill_rect( $tx, $safe + 4 + $dy_shift, 68, 5, $rgb_accent );

				$y_cur = 172 + $dy_shift;
				if ( $company !== '' ) {
					$stream .= $draw_text( mb_strtoupper( $company, 'UTF-8' ), $tx, $y_cur, $header_max, 33, $rgb_accent, true, false );
					$y_cur  += ( $fullname !== '' ) ? 56 : 38;
				}
				if ( $fullname !== '' ) {
					$stream .= $draw_text( $fullname, $tx, $y_cur, $header_max, 40, $rgb_tp, true, false );
					$y_cur  += ( $role !== '' ) ? 40 : 32;
				}
				if ( $role !== '' ) {
					$stream .= $draw_tracked( $role, $tx, $y_cur, $header_max, 18, $rgb_ts, false, false );
					$y_cur  += 28;
				}

				$rows  = max( 1, (int) ceil( count( $contacts ) / 2 ) );
				$div_y = min( ( $h - $safe ) - ( $rows * 48 ) - 10, max( $y_cur + 36, 368 + $dy_shift ) );
				$stream .= self::fill_rect( $tx, $div_y, $right_lim - $tx, 2, $rgb_tp, $rgb_bg, 0.18 );

				$stream .= $draw_contacts( $contacts, $tx, $div_y + 44, $right_lim - $tx, 48, 22, true );
			} elseif ( $layout === 'split-left' ) {
				// 2. SPLIT LEFT (lewy panel 370 px pełnym spadem, zawartość wewnątrz bezpiecznego marginesu 130..1004 x 130..531)
				$panel_w = 370.0;
				$stream .= self::fill_rect( 0, 0, $panel_w, $h, $rgb_accent );

				if ( $logo_gd ) {
					$prepare_logo( $accent_hex, $safe, 180, $panel_w - $safe - 28, 300, 'center' );
					$stream .= $logo_draw_op;
				} else {
					$mono_cx = ( $safe + $panel_w - 20 ) / 2.0;
					$mono    = mb_strtoupper( mb_substr( $company !== '' ? $company : 'IZ', 0, 2, 'UTF-8' ), 'UTF-8' );
					$stream .= $draw_text( $mono, $mono_cx, 350, $panel_w - $safe - 24, 68, $rgb_on_acc, true, true );
				}

				$base_x   = $panel_w + 46.0;
				$right_lm = $w - $safe;
				$body_max = $right_lm - $base_x;

				$tx     = $clamp_tx( $base_x, $body_max, $panel_w + 24, $right_lm );
				$b_top  = $clamp_ty( $safe, 392.0, $safe, $h - $safe );
				$d_shft = $b_top - $safe;
				$b_max  = $right_lm - $tx;

				$y_cur = 166 + $d_shft;
				if ( $company !== '' ) {
					$stream .= $draw_text( mb_strtoupper( $company, 'UTF-8' ), $tx, $y_cur, $b_max, 31, $rgb_accent, true, false );
					$y_cur  += ( $fullname !== '' ) ? 54 : 36;
				}
				if ( $fullname !== '' ) {
					$stream .= $draw_text( $fullname, $tx, $y_cur, $b_max, 39, $rgb_tp, true, false );
					$y_cur  += ( $role !== '' ) ? 38 : 32;
				}
				if ( $role !== '' ) {
					$stream .= $draw_tracked( $role, $tx, $y_cur, $b_max, 17, $rgb_ts, false, false );
					$y_cur  += 26;
				}

				$rule_y  = max( 236 + $d_shft, min( 305 + $d_shft, $y_cur + 16 ) );
				$stream .= self::fill_rect( $tx, $rule_y, 84, 4, $rgb_accent );

				$line_h    = ( count( $contacts ) >= 4 ) ? 43.0 : 48.0;
				$y_contact = $rule_y + 44;
				$max_bot   = $h - $safe - 4;
				if ( count( $contacts ) > 0 && ( $y_contact + ( count( $contacts ) - 1 ) * $line_h ) > $max_bot ) {
					$y_contact = max( $rule_y + 32, $max_bot - ( count( $contacts ) - 1 ) * $line_h );
				}

				$stream .= $draw_contacts( $contacts, $tx, $y_contact, $b_max, $line_h, 21, false );
			} elseif ( $layout === 'dark-executive' ) {
				// 3. DARK EXECUTIVE (dolny pasek akcentu 44 px ze spadem, teksty w 130..1004 x 130..531)
				$stream .= self::fill_rect( 0, $h - 44, $w, 44, $rgb_accent );

				$x_base     = $safe;
				$right_lim  = $w - $safe;
				$header_max = $right_lim - $x_base;

				if ( $logo_gd ) {
					$placed     = $prepare_logo( $bg_hex, $right_lim - 265, $safe, 265, 195, 'right' );
					$stream    .= $logo_draw_op;
					if ( $placed['y'] < 310 ) {
						$header_max = max( 320, ( $placed['x'] - 28 ) - $x_base );
					}
				}

				$tx     = $clamp_tx( $x_base, $header_max, $safe, $right_lim );
				$b_top  = $clamp_ty( $safe, 392.0, $safe, $h - $safe );
				$d_shft = $b_top - $safe;

				$y_cur = 166 + $d_shft;
				if ( $company !== '' ) {
					$stream .= $draw_tracked( $company, $tx, $y_cur, $header_max, 22, $rgb_accent, true, false );
					$y_cur  += ( $fullname !== '' ) ? 56 : 38;
				}
				if ( $fullname !== '' ) {
					$stream .= $draw_text( $fullname, $tx, $y_cur, $header_max, 41, $rgb_tp, true, false );
					$y_cur  += ( $role !== '' ) ? 40 : 32;
				}
				if ( $role !== '' ) {
					$stream .= $draw_text( $role, $tx, $y_cur, $header_max, 22, $rgb_ts, false, false );
					$y_cur  += 28;
				}

				$rule_y  = max( 240 + $d_shft, min( 308 + $d_shft, $y_cur + 16 ) );
				$stream .= self::fill_rect( $tx, $rule_y, 96, 4, $rgb_accent );

				$line_h    = ( count( $contacts ) >= 4 ) ? 43.0 : 48.0;
				$y_contact = $rule_y + 44;
				$max_bot   = $h - $safe - 4;
				if ( count( $contacts ) > 0 && ( $y_contact + ( count( $contacts ) - 1 ) * $line_h ) > $max_bot ) {
					$y_contact = max( $rule_y + 32, $max_bot - ( count( $contacts ) - 1 ) * $line_h );
				}

				$stream .= $draw_contacts( $contacts, $tx, $y_contact, $right_lim - $tx, $line_h, 21, false );
			} elseif ( $layout === 'soft-organic' ) {
				// 4. SOFT ORGANIC (wektorowe łuki po prawej ze spadem 3 mm, teksty i logo w bezpiecznej strefie 8 mm)
				$org1    = iz_card_mix_rgb( $bg_hex, $accent_hex, 0.16 );
				$org2    = iz_card_mix_rgb( $bg_hex, $accent_hex, 0.28 );
				$stream .= self::fill_ellipse( $w + 40, $h * 0.46, 380, 430, $org1 );
				$stream .= self::fill_ellipse( $w + 115, $h * 0.62, 280, 310, $org2 );

				$x_base     = $safe;
				$right_lim  = $w - $safe;
				$header_max = 580.0;

				if ( $logo_gd ) {
					$placed     = $prepare_logo( $bg_hex, $right_lim - 265, 155, 265, 220, 'center' );
					$stream    .= $logo_draw_op;
					$header_max = max( 320, ( $placed['x'] - 28 ) - $x_base );
				}

				$tx     = $clamp_tx( $x_base, $header_max, $safe, $right_lim );
				$b_top  = $clamp_ty( $safe, 392.0, $safe, $h - $safe );
				$d_shft = $b_top - $safe;

				$y_cur = 168 + $d_shft;
				if ( $company !== '' ) {
					$stream .= $draw_text( $company, $tx, $y_cur, $header_max, 34, $rgb_accent, true, false );
					$y_cur  += ( $fullname !== '' ) ? 54 : 36;
				}
				if ( $fullname !== '' ) {
					$stream .= $draw_text( $fullname, $tx, $y_cur, $header_max, 39, $rgb_tp, true, false );
					$y_cur  += ( $role !== '' ) ? 38 : 32;
				}
				if ( $role !== '' ) {
					$stream .= $draw_tracked( $role, $tx, $y_cur, $header_max, 17, $rgb_ts, false, false );
					$y_cur  += 26;
				}

				$line_h    = ( count( $contacts ) >= 4 ) ? 43.0 : 48.0;
				$y_contact = max( 250 + $d_shft, min( 336 + $d_shft, $y_cur + 32 ) );
				$max_bot   = $h - $safe - 4;
				if ( count( $contacts ) > 0 && ( $y_contact + ( count( $contacts ) - 1 ) * $line_h ) > $max_bot ) {
					$y_contact = max( $y_cur + 24, $max_bot - ( count( $contacts ) - 1 ) * $line_h );
				}

				$contacts_max_w = min( $header_max + 30.0, $right_lim - $tx );
				$stream .= $draw_contacts( $contacts, $tx, $y_contact, $contacts_max_w, $line_h, 21, false );
			} elseif ( $layout === 'bold-brand' ) {
				// 5. BOLD BRAND (górny blok barwny 256 px ze spadem góra/lewo/prawo, teksty w 130..1004 x 130..531)
				$band_h  = 256.0;
				$stream .= self::fill_rect( 0, 0, $w, $band_h, $rgb_accent );

				$x_base    = $safe;
				$right_lim = $w - $safe;

				if ( $logo_gd ) {
					$placed      = $prepare_logo( $accent_hex, $x_base, $safe, 235, 112, 'left' );
					$stream     .= $logo_draw_op;
					$right_space = $right_lim - ( $placed['x'] + $placed['w'] + 30.0 );
					$left_space  = ( $placed['x'] - 30.0 ) - $x_base;
					$use_right   = ( $right_space >= $left_space );
					$hx          = $use_right ? ( $placed['x'] + $placed['w'] + 30.0 ) : $x_base;
					$hmax        = max( 0.0, $use_right ? $right_space : $left_space );
					if ( $hmax >= 80.0 ) {
						if ( $company !== '' ) {
							$stream .= $draw_text( mb_strtoupper( $company, 'UTF-8' ), $hx, $tagline !== '' ? 174 : 192, $hmax, 34, $rgb_on_acc, true, false );
						}
						if ( $tagline !== '' ) {
							$stream .= $draw_text( $tagline, $hx, 216, $hmax, 19, $rgb_on_acc, false, false );
						}
					}
				} else {
					if ( $company !== '' ) {
						$stream .= $draw_text( mb_strtoupper( $company, 'UTF-8' ), $x_base, $tagline !== '' ? 174 : 196, $right_lim - $x_base, 38, $rgb_on_acc, true, false );
					}
					if ( $tagline !== '' ) {
						$stream .= $draw_text( $tagline, $x_base, 218, $right_lim - $x_base, 19, $rgb_on_acc, false, false );
					}
				}

				$has_person   = ( $fullname !== '' || $role !== '' );
				$b_top        = $clamp_ty( $band_h + 36, 235.0, $band_h + 20, $h - $safe );
				$d_shft       = $b_top - ( $band_h + 36 );
				$block_span_w = $has_person ? min( $right_lim - $x_base, 740.0 ) : ( $right_lim - $x_base );
				$tx           = $clamp_tx( $x_base, $block_span_w, $safe, $right_lim );

				if ( $has_person ) {
					$col1_w  = 340.0;
					$div_x   = $tx + $col1_w + 22;
					$stream .= self::fill_rect( $div_x, $band_h + 36 + $d_shft, 2, ( $h - $safe ) - ( $band_h + 36 + $d_shft ), $rgb_tp, $rgb_bg, 0.18 );

					$py = $band_h + 90 + $d_shft;
					if ( $fullname !== '' ) {
						$stream .= $draw_text( $fullname, $tx, $py, $col1_w, 35, $rgb_tp, true, false );
						$py     += 44;
					}
					if ( $role !== '' ) {
						$stream .= $draw_tracked( $role, $tx, $py, $col1_w, 17, $rgb_ts, false, false );
					}

					$col2_x = $div_x + 28;
					$col2_w = max( 180.0, $right_lim - $col2_x );
					$line_h = ( count( $contacts ) >= 4 ) ? 45.0 : 52.0;
					$stream .= $draw_contacts( $contacts, $col2_x, $band_h + 78 + $d_shft, $col2_w, $line_h, 21, false );
				} else {
					$stream .= $draw_contacts( $contacts, $tx, $band_h + 96 + $d_shft, $right_lim - $tx, 56, 22, true );
				}
			} else {
				// 6. TECH & CLEAN (lewy pionowy pasek akcentu 52 px ze spadem, teksty i logo w 130..1004 x 130..531)
				$stream .= self::fill_rect( 0, 0, 52, $h, $rgb_accent );

				$dot_col = iz_card_mix_rgb( $bg_hex, $accent_hex, 0.22 );
				for ( $dx = 0; $dx < 4; $dx++ ) {
					for ( $dy = 0; $dy < 3; $dy++ ) {
						$stream .= self::fill_ellipse( $w - $safe - ( $dx * 26 ), $safe + ( $dy * 26 ), 3.5, 3.5, $dot_col );
					}
				}

				$x_base     = $safe;
				$right_lim  = $w - $safe;
				$header_max = $right_lim - $x_base;

				if ( $logo_gd ) {
					$placed     = $prepare_logo( $bg_hex, $right_lim - 260, $safe, 260, 190, 'right' );
					$stream    .= $logo_draw_op;
					if ( $placed['y'] < 310 ) {
						$header_max = max( 320, ( $placed['x'] - 28 ) - $x_base );
					}
				}

				$tx     = $clamp_tx( $x_base, $header_max, $safe, $right_lim );
				$b_top  = $clamp_ty( $safe, 392.0, $safe, $h - $safe );
				$d_shft = $b_top - $safe;

				$y_cur = 166 + $d_shft;
				if ( $company !== '' ) {
					$stream .= $draw_text( mb_strtoupper( $company, 'UTF-8' ), $tx, $y_cur, $header_max, 32, $rgb_accent, true, false );
					$y_cur  += ( $fullname !== '' ) ? 54 : 36;
				}
				if ( $fullname !== '' ) {
					$stream .= $draw_text( $fullname, $tx, $y_cur, $header_max, 40, $rgb_tp, true, false );
					$y_cur  += ( $role !== '' ) ? 38 : 32;
				}
				if ( $role !== '' ) {
					$stream .= $draw_tracked( $role, $tx, $y_cur, $header_max, 17, $rgb_ts, false, false );
					$y_cur  += 26;
				}

				$div_y   = max( 244 + $d_shft, min( 310 + $d_shft, $y_cur + 18 ) );
				$stream .= self::fill_rect( $tx, $div_y, $right_lim - $tx, 2, $rgb_tp, $rgb_bg, 0.18 );
				$stream .= self::fill_rect( $tx, $div_y, 108, 4, $rgb_accent );

				$line_h    = ( count( $contacts ) >= 4 ) ? 43.0 : 48.0;
				$y_contact = $div_y + 44;
				$max_bot   = $h - $safe - 4;
				if ( count( $contacts ) > 0 && ( $y_contact + ( count( $contacts ) - 1 ) * $line_h ) > $max_bot ) {
					$y_contact = max( $div_y + 32, $max_bot - ( count( $contacts ) - 1 ) * $line_h );
				}

				$stream .= $draw_contacts( $contacts, $tx, $y_contact, $right_lim - $tx, $line_h, 21, false );
			}
		} else {
			// REWERS (TYŁ) — wektorowy akcent przy 1 krawędzi + bezstratne logo + teksty w krzywych wewnątrz 130..1004 x 130..531
			if ( $layout === 'dark-executive' || $layout === 'split-left' ) {
				$stream .= self::fill_rect( 0, $h - 44, $w, 44, $rgb_accent );
			} elseif ( $layout === 'bold-brand' ) {
				$stream .= self::fill_rect( 0, 0, $w, 44, $rgb_accent );
			} elseif ( $layout === 'tech-clean' ) {
				$stream .= self::fill_rect( 0, 0, 52, $h, $rgb_accent );
			} elseif ( $layout === 'soft-organic' ) {
				$org     = iz_card_mix_rgb( $bg_hex, $accent_hex, 0.22 );
				$stream .= self::fill_ellipse( $w + 60, $h * 0.5, 320, 370, $org );
			} else {
				$stream .= self::fill_rect( 0, $h - 38, $w, 38, $rgb_accent );
			}

			$back_max = $w - ( $safe * 2 );
			$cy_base  = 330.0;
			if ( $logo_gd ) {
				$prepare_logo( $bg_hex, ( $w - 360 ) / 2.0, $safe, 360, 210, 'center' );
				$stream .= $logo_draw_op;
				$cy_base = 405.0;
			}

			$cx             = max( $safe + 160, min( $w - $safe - 160, ( $w / 2.0 ) + $text_ox ) );
			$cy             = max( $safe + 40, min( $h - $safe - ( $website !== '' ? 64 : 10 ), $cy_base + $text_oy ) );
			$avail_back_max = min( $back_max, max( 200.0, 2.0 * min( $cx - $safe, ( $w - $safe ) - $cx ) ) );

			if ( $company !== '' ) {
				$stream .= $draw_tracked( $company, $cx, $cy, $avail_back_max, $logo_gd ? 28 : 38, $rgb_tp, true, true );
			}
			if ( $tagline !== '' ) {
				$stream .= $draw_text( $tagline, $cx, min( $h - $safe - 36, $cy + 44 ), $avail_back_max, 20, $rgb_accent, false, true );
			}
			if ( $website !== '' ) {
				$stream .= $draw_text( $website, $cx, $h - $safe - 6, $avail_back_max, 22, $rgb_tp, false, true );
			}
		}

		// Zamknij przycięcie do BleedBox i narysuj zewnętrzne linie cięcia (0.25 pt, 100% K)
		$stream .= "Q\n";
		$stream .= self::draw_trim_marks( $g );
		return self::assemble_pdf_document( $g, $stream, $use_shading, $shading_c0, $shading_c1, $bg_xobj, $logo_xobj );
	}

	/**
	 * Składa końcowy binarny dokument PDF 1.4 z MediaBox, BleedBox, TrimBox i strumieniem FlateDecode.
	 */
	public static function assemble_pdf_document( $g, $stream, $use_shading, $shading_c0, $shading_c1, $bg_xobj, $logo_xobj ) {
		$media = sprintf( '0 0 %.3F %.3F', $g['media_w'], $g['media_h'] );
		$bleed = sprintf( '%.3F %.3F %.3F %.3F', $g['bleed_x0'], $g['bleed_y0'], $g['bleed_x1'], $g['bleed_y1'] );
		$trim  = sprintf( '%.3F %.3F %.3F %.3F', $g['trim_x0'], $g['trim_y0'], $g['trim_x1'], $g['trim_y1'] );

		$objects   = array();
		$next_id   = 4; // 1 = Catalog, 2 = Pages, 3 = Page
		$res_parts = array();
		$xobj_refs = array();

		if ( $use_shading ) {
			$sh_id             = $next_id++;
			$c0_str            = sprintf( '%.4F %.4F %.4F %.4F', $shading_c0[0], $shading_c0[1], $shading_c0[2], $shading_c0[3] );
			$c1_str            = sprintf( '%.4F %.4F %.4F %.4F', $shading_c1[0], $shading_c1[1], $shading_c1[2], $shading_c1[3] );
			$objects[ $sh_id ] = "<< /ShadingType 2 /ColorSpace /DeviceCMYK /Coords [{$g['bleed_x0']} {$g['bleed_y1']} {$g['bleed_x0']} {$g['bleed_y0']}] /Extend [true true] /Function << /FunctionType 2 /Domain [0 1] /C0 [{$c0_str}] /C1 [{$c1_str}] /N 1 >> >>";
			$res_parts[]       = "/Shading << /Sh1 {$sh_id} 0 R >>";
		}

		if ( is_array( $bg_xobj ) && ( ! empty( $bg_xobj['cmyk_zlib'] ) || ! empty( $bg_xobj['rgb_zlib'] ) ) ) {
			$bg_id             = $next_id++;
			$is_cmyk_bg        = ! empty( $bg_xobj['cmyk_zlib'] );
			$bg_bin            = $is_cmyk_bg ? $bg_xobj['cmyk_zlib'] : $bg_xobj['rgb_zlib'];
			$bg_cs             = $is_cmyk_bg ? '/DeviceCMYK' : '/DeviceRGB';
			$objects[ $bg_id ] = "<< /Type /XObject /Subtype /Image /Width {$bg_xobj['w']} /Height {$bg_xobj['h']} /ColorSpace {$bg_cs} /BitsPerComponent 8 /Filter /FlateDecode /Length " . strlen( $bg_bin ) . " >>\nstream\n" . $bg_bin . "\nendstream";
			$xobj_refs[]       = "/ImBg {$bg_id} 0 R";
		}

		if ( is_array( $logo_xobj ) && ( ! empty( $logo_xobj['cmyk_zlib'] ) || ! empty( $logo_xobj['rgb_zlib'] ) ) ) {
			$smask_ref = '';
			if ( ! empty( $logo_xobj['alp_zlib'] ) ) {
				$sm_id             = $next_id++;
				$alp_bin           = $logo_xobj['alp_zlib'];
				$objects[ $sm_id ] = "<< /Type /XObject /Subtype /Image /Width {$logo_xobj['w']} /Height {$logo_xobj['h']} /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length " . strlen( $alp_bin ) . " >>\nstream\n" . $alp_bin . "\nendstream";
				$smask_ref         = " /SMask {$sm_id} 0 R";
			}
			$im_id             = $next_id++;
			$is_cmyk_logo      = ! empty( $logo_xobj['cmyk_zlib'] );
			$logo_bin          = $is_cmyk_logo ? $logo_xobj['cmyk_zlib'] : $logo_xobj['rgb_zlib'];
			$logo_cs           = $is_cmyk_logo ? '/DeviceCMYK' : '/DeviceRGB';
			$objects[ $im_id ] = "<< /Type /XObject /Subtype /Image /Width {$logo_xobj['w']} /Height {$logo_xobj['h']} /ColorSpace {$logo_cs} /BitsPerComponent 8{$smask_ref} /Filter /FlateDecode /Length " . strlen( $logo_bin ) . " >>\nstream\n" . $logo_bin . "\nendstream";
			$xobj_refs[]       = "/ImLogo {$im_id} 0 R";
		}

		if ( ! empty( $xobj_refs ) ) {
			$res_parts[] = '/XObject << ' . implode( ' ', $xobj_refs ) . ' >>';
		}

		$content_id             = $next_id++;
		$stream_zlib            = gzcompress( $stream, 6 );
		$objects[ $content_id ] = "<< /Filter /FlateDecode /Length " . strlen( $stream_zlib ) . " >>\nstream\n" . $stream_zlib . "\nendstream";

		$objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
		$objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
		$objects[3] = "<< /Type /Page /Parent 2 0 R /MediaBox [{$media}] /BleedBox [{$bleed}] /TrimBox [{$trim}] /Resources << " . implode( ' ', $res_parts ) . " >> /Contents {$content_id} 0 R >>";
		ksort( $objects );

		$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = array( 0 => 0 );

		foreach ( $objects as $id => $body ) {
			$offsets[ $id ] = strlen( $pdf );
			$pdf           .= $id . " 0 obj\n" . $body . "\nendobj\n";
		}

		$xref_pos = strlen( $pdf );
		$count    = count( $objects ) + 1;
		$pdf     .= "xref\n0 {$count}\n0000000000 65535 f \n";
		for ( $i = 1; $i < $count; $i++ ) {
			$pdf .= sprintf( "%010d 00000 n \n", $offsets[ $i ] );
		}
		$pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref_pos}\n%%EOF\n";

		return $pdf;
	}
}
