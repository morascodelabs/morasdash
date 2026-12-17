<?php
/**
 * QR code encoder (ISO/IEC 18004), written for this plugin. Byte mode, error correction level M,
 * versions 1 to 10. Used for UPI payment QR codes, so it is self-hosted and sends no data out.
 *
 * Correctness is checked in CI: every generated code is decoded with a real QR reader (zbarimg)
 * and must return the exact input text. See tests/qr-render.php and .github/workflows/ci.yml.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

class MorasDash_QR {

	/**
	 * Error correction level M, versions 1-30 (30 holds about 1,370 bytes, enough for an e-invoice signed QR): [total codewords, ec codewords per block,
	 * [ [block count, data codewords per block], ... ], alignment pattern centres]
	 */
	private static $table = array(
		1  => array( 26, 10, array( array( 1, 16 ) ), array() ),
		2  => array( 44, 16, array( array( 1, 28 ) ), array( 6, 18 ) ),
		3  => array( 70, 26, array( array( 1, 44 ) ), array( 6, 22 ) ),
		4  => array( 100, 18, array( array( 2, 32 ) ), array( 6, 26 ) ),
		5  => array( 134, 24, array( array( 2, 43 ) ), array( 6, 30 ) ),
		6  => array( 172, 16, array( array( 4, 27 ) ), array( 6, 34 ) ),
		7  => array( 196, 18, array( array( 4, 31 ) ), array( 6, 22, 38 ) ),
		8  => array( 242, 22, array( array( 2, 38 ), array( 2, 39 ) ), array( 6, 24, 42 ) ),
		9  => array( 292, 22, array( array( 3, 36 ), array( 2, 37 ) ), array( 6, 26, 46 ) ),
		10 => array( 346, 26, array( array( 4, 43 ), array( 1, 44 ) ), array( 6, 28, 50 ) ),
		11 => array( 404, 30, array( array( 1, 50 ), array( 4, 51 ) ), array( 6, 30, 54 ) ),
		12 => array( 466, 22, array( array( 6, 36 ), array( 2, 37 ) ), array( 6, 32, 58 ) ),
		13 => array( 532, 22, array( array( 8, 37 ), array( 1, 38 ) ), array( 6, 34, 62 ) ),
		14 => array( 581, 24, array( array( 4, 40 ), array( 5, 41 ) ), array( 6, 26, 46, 66 ) ),
		15 => array( 655, 24, array( array( 5, 41 ), array( 5, 42 ) ), array( 6, 26, 48, 70 ) ),
		16 => array( 733, 28, array( array( 7, 45 ), array( 3, 46 ) ), array( 6, 26, 50, 74 ) ),
		17 => array( 815, 28, array( array( 10, 46 ), array( 1, 47 ) ), array( 6, 30, 54, 78 ) ),
		18 => array( 901, 26, array( array( 9, 43 ), array( 4, 44 ) ), array( 6, 30, 56, 82 ) ),
		19 => array( 991, 26, array( array( 3, 44 ), array( 11, 45 ) ), array( 6, 30, 58, 86 ) ),
		20 => array( 1085, 26, array( array( 3, 41 ), array( 13, 42 ) ), array( 6, 34, 62, 90 ) ),
		21 => array( 1156, 26, array( array( 17, 42 ) ), array( 6, 28, 50, 72, 94 ) ),
		22 => array( 1258, 28, array( array( 17, 46 ) ), array( 6, 26, 50, 74, 98 ) ),
		23 => array( 1364, 28, array( array( 4, 47 ), array( 14, 48 ) ), array( 6, 30, 54, 78, 102 ) ),
		24 => array( 1474, 28, array( array( 6, 45 ), array( 14, 46 ) ), array( 6, 28, 54, 80, 106 ) ),
		25 => array( 1588, 28, array( array( 8, 47 ), array( 13, 48 ) ), array( 6, 32, 58, 84, 110 ) ),
		26 => array( 1706, 28, array( array( 19, 46 ), array( 4, 47 ) ), array( 6, 30, 58, 86, 114 ) ),
		27 => array( 1828, 28, array( array( 22, 45 ), array( 3, 46 ) ), array( 6, 34, 62, 90, 118 ) ),
		28 => array( 1921, 28, array( array( 3, 45 ), array( 23, 46 ) ), array( 6, 26, 50, 74, 98, 122 ) ),
		29 => array( 2051, 28, array( array( 21, 45 ), array( 7, 46 ) ), array( 6, 30, 54, 78, 102, 126 ) ),
		30 => array( 2185, 28, array( array( 19, 47 ), array( 10, 48 ) ), array( 6, 26, 52, 78, 104, 130 ) ),
	);

	private static $exp = null;
	private static $log = null;

	/** Largest number of bytes that fits each version at level M, byte mode. */
	public static function capacity( $version ) {
		$t    = self::$table[ $version ];
		$data = 0;
		foreach ( $t[2] as $group ) {
			$data += $group[0] * $group[1];
		}
		$count_bits = $version <= 9 ? 8 : 16;
		return (int) floor( ( $data * 8 - 4 - $count_bits ) / 8 );
	}

	private static function init_gf() {
		if ( self::$exp !== null ) {
			return;
		}
		self::$exp = array_fill( 0, 512, 0 );
		self::$log = array_fill( 0, 256, 0 );
		$x         = 1;
		for ( $i = 0; $i < 255; $i++ ) {
			self::$exp[ $i ] = $x;
			self::$log[ $x ] = $i;
			$x             <<= 1;
			if ( $x & 0x100 ) {
				$x ^= 0x11D;
			}
		}
		for ( $i = 255; $i < 512; $i++ ) {
			self::$exp[ $i ] = self::$exp[ $i - 255 ];
		}
	}

	private static function gf_mul( $a, $b ) {
		if ( $a === 0 || $b === 0 ) {
			return 0;
		}
		return self::$exp[ self::$log[ $a ] + self::$log[ $b ] ];
	}

	/** Reed-Solomon error correction codewords for $data. */
	public static function ec_codewords( array $data, $degree ) {
		self::init_gf();
		$gen = array( 1 );
		for ( $i = 0; $i < $degree; $i++ ) {
			$next = array_fill( 0, count( $gen ) + 1, 0 );
			foreach ( $gen as $j => $g ) {
				$next[ $j ]     ^= $g;
				$next[ $j + 1 ] ^= self::gf_mul( $g, self::$exp[ $i ] );
			}
			$gen = $next;
		}
		$msg = array_merge( $data, array_fill( 0, $degree, 0 ) );
		for ( $i = 0, $n = count( $data ); $i < $n; $i++ ) {
			$coef = $msg[ $i ];
			if ( $coef !== 0 ) {
				for ( $j = 1, $m = count( $gen ); $j < $m; $j++ ) {
					$msg[ $i + $j ] ^= self::gf_mul( $gen[ $j ], $coef );
				}
			}
		}
		return array_slice( $msg, count( $data ) );
	}

	/** Builds the codeword stream (data and error correction, interleaved) for a text. */
	public static function codewords( $text, $version ) {
		$bytes    = array_values( unpack( 'C*', (string) $text ) );
		$t        = self::$table[ $version ];
		$cap_bits = 0;
		foreach ( $t[2] as $g ) {
			$cap_bits += $g[0] * $g[1] * 8;
		}
		$count_bits = $version <= 9 ? 8 : 16;

		$bits = array();
		$push = function ( $value, $n ) use ( &$bits ) {
			for ( $i = $n - 1; $i >= 0; $i-- ) {
				$bits[] = ( $value >> $i ) & 1;
			}
		};
		$push( 4, 4 );                       // byte mode indicator 0100
		$push( count( $bytes ), $count_bits );
		foreach ( $bytes as $b ) {
			$push( $b, 8 );
		}
		$terminator = min( 4, $cap_bits - count( $bits ) );
		$push( 0, max( 0, $terminator ) );
		while ( count( $bits ) % 8 !== 0 ) {
			$bits[] = 0;
		}
		$data = array();
		for ( $i = 0; $i < count( $bits ); $i += 8 ) {
			$v = 0;
			for ( $k = 0; $k < 8; $k++ ) {
				$v = ( $v << 1 ) | $bits[ $i + $k ];
			}
			$data[] = $v;
		}
		$pad = 0;
		while ( count( $data ) < $cap_bits / 8 ) {
			$data[] = ( $pad % 2 === 0 ) ? 0xEC : 0x11;
			++$pad;
		}

		// Split into blocks, compute error correction per block, then interleave.
		$blocks = array();
		$ec_len = $t[1];
		$offset = 0;
		foreach ( $t[2] as $group ) {
			for ( $b = 0; $b < $group[0]; $b++ ) {
				$chunk    = array_slice( $data, $offset, $group[1] );
				$offset  += $group[1];
				$blocks[] = array(
					'data' => $chunk,
					'ec'   => self::ec_codewords( $chunk, $ec_len ),
				);
			}
		}
		$out     = array();
		$maxdata = max(
			array_map(
				function ( $b ) {
					return count( $b['data'] );
				},
				$blocks
			)
		);
		for ( $i = 0; $i < $maxdata; $i++ ) {
			foreach ( $blocks as $b ) {
				if ( $i < count( $b['data'] ) ) {
					$out[] = $b['data'][ $i ];
				}
			}
		}
		for ( $i = 0; $i < $ec_len; $i++ ) {
			foreach ( $blocks as $b ) {
				$out[] = $b['ec'][ $i ];
			}
		}
		return $out;
	}

	/** Smallest version that holds $text at level M, or 0 when it is too long. */
	public static function version_for( $text ) {
		$len = strlen( (string) $text );
		for ( $v = 1; $v <= 30; $v++ ) {
			if ( $len <= self::capacity( $v ) ) {
				return $v;
			}
		}
		return 0;
	}

	/** Returns the module matrix (true = dark), with the best mask applied. */
	public static function matrix( $text ) {
		$version = self::version_for( $text );
		if ( $version === 0 ) {
			return null;
		}
		$size      = 17 + 4 * $version;
		$codewords = self::codewords( $text, $version );

		$best         = null;
		$best_penalty = PHP_INT_MAX;
		for ( $mask = 0; $mask < 8; $mask++ ) {
			$grid = self::build( $version, $size, $codewords, $mask );
			$p    = self::penalty( $grid, $size );
			if ( $p < $best_penalty ) {
				$best_penalty = $p;
				$best         = $grid;
			}
		}
		return $best;
	}

	private static function build( $version, $size, array $codewords, $mask ) {
		$dark = array_fill( 0, $size, array_fill( 0, $size, false ) );
		$fn   = array_fill( 0, $size, array_fill( 0, $size, false ) );
		$set  = function ( $x, $y, $v ) use ( &$dark, &$fn ) {
			$dark[ $y ][ $x ] = (bool) $v;
			$fn[ $y ][ $x ]   = true;
		};

		// Finder patterns and separators.
		foreach ( array( array( 3, 3 ), array( $size - 4, 3 ), array( 3, $size - 4 ) ) as $c ) {
			for ( $dy = -4; $dy <= 4; $dy++ ) {
				for ( $dx = -4; $dx <= 4; $dx++ ) {
					$x = $c[0] + $dx;
					$y = $c[1] + $dy;
					if ( $x < 0 || $y < 0 || $x >= $size || $y >= $size ) {
						continue;
					}
					$d = max( abs( $dx ), abs( $dy ) );
					$set( $x, $y, $d !== 2 && $d !== 4 );
				}
			}
		}
		// Timing patterns.
		for ( $i = 8; $i < $size - 8; $i++ ) {
			$set( $i, 6, $i % 2 === 0 );
			$set( 6, $i, $i % 2 === 0 );
		}
		// Alignment patterns.
		$centres = self::$table[ $version ][3];
		foreach ( $centres as $ax ) {
			foreach ( $centres as $ay ) {
				if ( ( $ax === 6 && $ay === 6 ) || ( $ax === 6 && $ay === end( $centres ) ) || ( $ay === 6 && $ax === end( $centres ) ) ) {
					continue;
				}
				for ( $dy = -2; $dy <= 2; $dy++ ) {
					for ( $dx = -2; $dx <= 2; $dx++ ) {
						$set( $ax + $dx, $ay + $dy, max( abs( $dx ), abs( $dy ) ) !== 1 );
					}
				}
			}
		}
		// Reserve format information and set the dark module.
		self::place_format( $size, $fn, $dark, 0, $mask );
		$set( 8, $size - 8, true );
		// Version information (version 7 and up).
		if ( $version >= 7 ) {
			$rem = $version;
			for ( $i = 0; $i < 12; $i++ ) {
				$rem = ( $rem << 1 ) ^ ( ( $rem >> 11 ) * 0x1F25 );
			}
			$bits = ( $version << 12 ) | $rem;
			for ( $i = 0; $i < 18; $i++ ) {
				$bit = ( $bits >> $i ) & 1;
				$a   = $size - 11 + $i % 3;
				$b   = (int) floor( $i / 3 );
				$set( $a, $b, $bit );
				$set( $b, $a, $bit );
			}
		}

		// Place data codewords in the zig-zag order.
		$total_bits = count( $codewords ) * 8;
		$idx        = 0;
		for ( $right = $size - 1; $right >= 1; $right -= 2 ) {
			if ( $right === 6 ) {
				$right = 5;
			}
			for ( $vert = 0; $vert < $size; $vert++ ) {
				for ( $j = 0; $j < 2; $j++ ) {
					$x      = $right - $j;
					$upward = ( ( $right + 1 ) & 2 ) === 0;
					$y      = $upward ? $size - 1 - $vert : $vert;
					if ( ! $fn[ $y ][ $x ] && $idx < $total_bits ) {
						$bit              = ( $codewords[ (int) floor( $idx / 8 ) ] >> ( 7 - $idx % 8 ) ) & 1;
						$dark[ $y ][ $x ] = (bool) $bit;
						++$idx;
					}
				}
			}
		}

		// Apply the mask to data modules only.
		for ( $y = 0; $y < $size; $y++ ) {
			for ( $x = 0; $x < $size; $x++ ) {
				if ( ! $fn[ $y ][ $x ] && self::mask_bit( $mask, $x, $y ) ) {
					$dark[ $y ][ $x ] = ! $dark[ $y ][ $x ];
				}
			}
		}
		// Write the final format information for this mask.
		self::place_format( $size, $fn, $dark, 0, $mask, true );
		return $dark;
	}

	private static function mask_bit( $m, $x, $y ) {
		switch ( $m ) {
			case 0:
				return ( $x + $y ) % 2 === 0;
			case 1:
				return $y % 2 === 0;
			case 2:
				return $x % 3 === 0;
			case 3:
				return ( $x + $y ) % 3 === 0;
			case 4:
				return ( intdiv( $y, 2 ) + intdiv( $x, 3 ) ) % 2 === 0;
			case 5:
				return ( ( $x * $y ) % 2 + ( $x * $y ) % 3 ) === 0;
			case 6:
				return ( ( ( $x * $y ) % 2 + ( $x * $y ) % 3 ) % 2 ) === 0;
			default:
				return ( ( ( $x + $y ) % 2 + ( $x * $y ) % 3 ) % 2 ) === 0;
		}
	}

	/**
	 * Format information for level M (bits 00) and the mask. Written twice, as the standard requires.
	 * $final=false reserves the cells (the mask value is not yet known to the caller).
	 */
	private static function place_format( $size, array &$fn, array &$dark, $unused, $mask, $final = false ) {
		$data = ( 0b00 << 3 ) | $mask;
		$rem  = $data << 10;
		for ( $i = 14; $i >= 10; $i-- ) {
			if ( ( $rem >> $i ) & 1 ) {
				$rem ^= 0x537 << ( $i - 10 );
			}
		}
		$bits = ( ( $data << 10 ) | $rem ) ^ 0x5412;

		$put = function ( $x, $y, $bit ) use ( &$fn, &$dark, $final ) {
			$fn[ $y ][ $x ] = true;
			if ( $final ) {
				$dark[ $y ][ $x ] = (bool) $bit;
			}
		};
		$b   = function ( $i ) use ( $bits ) {
			return ( $bits >> $i ) & 1;
		};
		for ( $i = 0; $i <= 5; $i++ ) {
			$put( 8, $i, $b( $i ) ); }
		$put( 8, 7, $b( 6 ) );
		$put( 8, 8, $b( 7 ) );
		$put( 7, 8, $b( 8 ) );
		for ( $i = 9; $i < 15; $i++ ) {
			$put( 14 - $i, 8, $b( $i ) ); }
		for ( $i = 0; $i < 8; $i++ ) {
			$put( $size - 1 - $i, 8, $b( $i ) ); }
		for ( $i = 8; $i < 15; $i++ ) {
			$put( 8, $size - 15 + $i, $b( $i ) ); }
	}

	/** Penalty score used to choose the mask (rules N1 to N4). */
	private static function penalty( array $g, $size ) {
		$score = 0;
		// N1 and N2 on rows and columns, N3 finder-like patterns.
		for ( $pass = 0; $pass < 2; $pass++ ) {
			for ( $a = 0; $a < $size; $a++ ) {
				$run  = 0;
				$prev = null;
				for ( $b = 0; $b < $size; $b++ ) {
					$v = $pass === 0 ? $g[ $a ][ $b ] : $g[ $b ][ $a ];
					if ( $v === $prev ) {
						++$run;
					} else {
						if ( $run >= 5 ) {
							$score += 3 + ( $run - 5 ); }
						$run  = 1;
						$prev = $v;
					}
				}
				if ( $run >= 5 ) {
					$score += 3 + ( $run - 5 ); }
			}
		}
		for ( $y = 0; $y < $size - 1; $y++ ) {
			for ( $x = 0; $x < $size - 1; $x++ ) {
				$v = $g[ $y ][ $x ];
				if ( $v === $g[ $y ][ $x + 1 ] && $v === $g[ $y + 1 ][ $x ] && $v === $g[ $y + 1 ][ $x + 1 ] ) {
					$score += 3;
				}
			}
		}
		$pat1 = array( 1, 0, 1, 1, 1, 0, 1, 0, 0, 0, 0 );
		$pat2 = array( 0, 0, 0, 0, 1, 0, 1, 1, 1, 0, 1 );
		for ( $a = 0; $a < $size; $a++ ) {
			for ( $b = 0; $b + 11 <= $size; $b++ ) {
				$row = array();
				$col = array();
				for ( $k = 0; $k < 11; $k++ ) {
					$row[] = $g[ $a ][ $b + $k ] ? 1 : 0;
					$col[] = $g[ $b + $k ][ $a ] ? 1 : 0;
				}
				if ( $row === $pat1 || $row === $pat2 ) {
					$score += 40; }
				if ( $col === $pat1 || $col === $pat2 ) {
					$score += 40; }
			}
		}
		$dark = 0;
		foreach ( $g as $row ) {
			foreach ( $row as $v ) {
				if ( $v ) {
					++$dark; }
			}
		}
		$pct    = $dark * 100 / ( $size * $size );
		$score += (int) floor( abs( $pct - 50 ) / 5 ) * 10;
		return $score;
	}

	/** Renders a PNG (base64 data URI-ready bytes) using GD. Returns the raw PNG bytes or null. */
	public static function png( $text, $scale = 8, $quiet = 4 ) {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			return null;
		}
		$m = self::matrix( $text );
		if ( $m === null ) {
			return null;
		}
		$n     = count( $m );
		$px    = ( $n + 2 * $quiet ) * $scale;
		$img   = imagecreatetruecolor( $px, $px );
		$white = imagecolorallocate( $img, 255, 255, 255 );
		$black = imagecolorallocate( $img, 0, 0, 0 );
		imagefilledrectangle( $img, 0, 0, $px, $px, $white );
		for ( $y = 0; $y < $n; $y++ ) {
			for ( $x = 0; $x < $n; $x++ ) {
				if ( $m[ $y ][ $x ] ) {
					$x0 = ( $x + $quiet ) * $scale;
					$y0 = ( $y + $quiet ) * $scale;
					imagefilledrectangle( $img, $x0, $y0, $x0 + $scale - 1, $y0 + $scale - 1, $black );
				}
			}
		}
		ob_start();
		imagepng( $img );
		$png = ob_get_clean();
		imagedestroy( $img );
		return $png;
	}

	/** UPI payment string for a deep link (the same text the UPI apps read from the QR code). */
	public static function upi_string( $vpa, $name, $amount_rupees, $note = '' ) {
		// Keep "@" readable in the payee address, as UPI apps write it.
		$enc = function ( $v ) {
			return str_replace( '%40', '@', rawurlencode( (string) $v ) );
		};
		$q   = 'pa=' . $enc( $vpa ) . '&pn=' . $enc( $name ) . '&am=' . number_format( (float) $amount_rupees, 2, '.', '' ) . '&cu=INR';
		if ( $note !== '' ) {
			$q .= '&tn=' . $enc( $note );
		}
		return 'upi://pay?' . $q;
	}
}
