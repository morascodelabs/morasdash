<?php
/**
 * Minimal PDF writer for invoices, with no third-party dependency.
 *
 * - Any number of A4 pages. Helvetica and Helvetica-Bold, WinAnsi text.
 * - Drawing: text, filled rectangles, lines, and colours (RGB, 0 to 1).
 * - Text width is estimated (about half the font size per character), so wrapping and right
 *   alignment are approximate. Keep a margin when laying out.
 * - The cross-reference table and startxref offsets are computed from the real byte positions.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

class MorasDash_PDF {

	const PAGE_W = 595;
	const PAGE_H = 842;

	/**
	 * Converts text to the single-byte WinAnsi (Windows-1252) encoding the PDF fonts use, then escapes it for
	 * a PDF string literal. Accented letters (such as "Ã©") are kept; characters outside the font become "?".
	 */
	public static function escape( $text ) {
		$bytes = self::to_winansi( $text );
		return str_replace( array( '\\', '(', ')' ), array( '\\\\', '\\(', '\\)' ), $bytes );
	}

	/** Pure: UTF-8 text as WinAnsi bytes. Without mbstring, only ASCII survives. */
	public static function to_winansi( $text ) {
		$t = (string) $text;
		if ( function_exists( 'mb_convert_encoding' ) ) {
			$out = @mb_convert_encoding( $t, 'Windows-1252', 'UTF-8' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( is_string( $out ) ) {
				return preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '?', $out );
			}
		}
		return preg_replace( '/[^\x20-\x7E]/', '?', $t );
	}

	/** Pure: "#RRGGBB" to [r, g, b] in 0..1. Anything invalid falls back to black. */
	public static function rgb( $hex ) {
		if ( ! preg_match( '/^#([0-9A-Fa-f]{6})$/', (string) $hex, $m ) ) {
			return array( 0, 0, 0 );
		}
		$v = hexdec( $m[1] );
		return array( ( $v >> 16 & 255 ) / 255, ( $v >> 8 & 255 ) / 255, ( $v & 255 ) / 255 );
	}

	/** Standard Helvetica character widths (1/1000 em) for codes 32 to 126. */
	const W_REGULAR = array(
		278,
		278,
		355,
		556,
		556,
		889,
		667,
		191,
		333,
		333,
		389,
		584,
		278,
		333,
		278,
		278,
		556,
		556,
		556,
		556,
		556,
		556,
		556,
		556,
		556,
		556,
		278,
		278,
		584,
		584,
		584,
		556,
		1015,
		667,
		667,
		722,
		722,
		667,
		611,
		778,
		722,
		278,
		500,
		667,
		556,
		833,
		722,
		778,
		667,
		778,
		722,
		667,
		611,
		722,
		667,
		944,
		667,
		667,
		611,
		278,
		278,
		278,
		469,
		556,
		333,
		556,
		556,
		500,
		556,
		556,
		278,
		556,
		556,
		222,
		222,
		500,
		222,
		833,
		556,
		556,
		556,
		556,
		333,
		500,
		278,
		556,
		500,
		722,
		500,
		500,
		500,
		334,
		260,
		334,
		584,
	);

	/** Standard Helvetica-Bold character widths (1/1000 em) for codes 32 to 126. */
	const W_BOLD = array(
		278,
		333,
		474,
		556,
		556,
		889,
		722,
		238,
		333,
		333,
		389,
		584,
		278,
		333,
		278,
		278,
		556,
		556,
		556,
		556,
		556,
		556,
		556,
		556,
		556,
		556,
		333,
		333,
		584,
		584,
		584,
		611,
		975,
		722,
		722,
		722,
		722,
		667,
		611,
		778,
		722,
		278,
		556,
		722,
		611,
		833,
		722,
		778,
		667,
		778,
		722,
		667,
		611,
		722,
		667,
		944,
		667,
		667,
		611,
		333,
		278,
		333,
		584,
		556,
		333,
		556,
		611,
		556,
		611,
		556,
		333,
		611,
		611,
		278,
		278,
		556,
		278,
		889,
		611,
		611,
		611,
		611,
		389,
		556,
		333,
		611,
		556,
		778,
		556,
		556,
		500,
		389,
		280,
		389,
		584,
	);

	/** Pure: width of one WinAnsi byte in points at a font size. Unknown bytes use the average width. */
	public static function glyph_width( $byte, $size, $bold = false ) {
		$code  = ord( $byte );
		$table = $bold ? self::W_BOLD : self::W_REGULAR;
		$w     = ( $code >= 32 && $code <= 126 ) ? $table[ $code - 32 ] : 556;
		return $w * $size / 1000;
	}

	/** Pure: estimated width of a string in points, from the font metrics. */
	public static function text_width( $text, $size, $bold = false ) {
		$bytes = self::to_winansi( $text );
		$w     = 0;
		for ( $i = 0, $n = strlen( $bytes ); $i < $n; $i++ ) {
			$w += self::glyph_width( $bytes[ $i ], $size, $bold );
		}
		return $w;
	}

	/** Pure: splits text into lines no wider than $max_width points. Words longer than a line are cut. */
	public static function wrap( $text, $size, $max_width, $bold = false ) {
		$out = array();
		foreach ( preg_split( '/\R/', (string) $text ) as $para ) {
			$words = preg_split( '/\s+/', trim( $para ), -1, PREG_SPLIT_NO_EMPTY );
			if ( ! $words ) {
				$out[] = '';
				continue;
			}
			$cur = '';
			foreach ( $words as $w ) {
				// Cut any single word that is wider than the column on its own.
				while ( self::text_width( $w, $size, $bold ) > $max_width && strlen( $w ) > 1 ) {
					$cut = 1;
					while ( $cut < strlen( $w ) && self::text_width( substr( $w, 0, $cut + 1 ), $size, $bold ) <= $max_width ) {
						++$cut;
					}
					if ( $cur !== '' ) {
						$out[] = $cur;
						$cur   = '';
					}
					$out[] = substr( $w, 0, $cut );
					$w     = substr( $w, $cut );
				}
				$try = $cur === '' ? $w : $cur . ' ' . $w;
				if ( $cur !== '' && self::text_width( $try, $size, $bold ) > $max_width ) {
					$out[] = $cur;
					$cur   = $w;
				} else {
					$cur = $try;
				}
			}
			if ( $cur !== '' ) {
				$out[] = $cur;
			}
		}
		return $out;
	}

	/** Builds the drawing operators for one page. */
	public static function page() {
		return new MorasDash_PDF_Page();
	}

	/**
	 * Builds a PDF from pages. Each page is a content string (from MorasDash_PDF_Page::ops()).
	 * Returns the PDF bytes.
	 */
	public static function build( array $pages ) {
		$n = max( 1, count( $pages ) );
		if ( empty( $pages ) ) {
			$pages = array( '' );
		}
		$kids = array();
		for ( $k = 0; $k < $n; $k++ ) {
			$kids[] = ( 5 + 2 * $k ) . ' 0 R';
		}
		$objects = array(
			1 => '<< /Type /Catalog /Pages 2 0 R >>',
			2 => '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . $n . ' >>',
			3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
			4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
		);
		foreach ( array_values( $pages ) as $k => $content ) {
			$objects[ 5 + 2 * $k ] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::PAGE_W . ' ' . self::PAGE_H
				. '] /Contents ' . ( 6 + 2 * $k ) . ' 0 R /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> >>';
			$objects[ 6 + 2 * $k ] = '<< /Length ' . strlen( $content ) . " >>\nstream\n" . $content . 'endstream';
		}
		ksort( $objects );

		$pdf     = "%PDF-1.4\n";
		$offsets = array();
		foreach ( $objects as $num => $body ) {
			$offsets[ $num ] = strlen( $pdf );
			$pdf            .= "$num 0 obj\n$body\nendobj\n";
		}
		$count = count( $objects ) + 1;
		$xref  = strlen( $pdf );
		$pdf  .= "xref\n0 $count\n";
		$pdf  .= sprintf( "%010d %05d f \n", 0, 65535 );
		for ( $i = 1; $i < $count; $i++ ) {
			$pdf .= sprintf( "%010d 00000 n \n", $offsets[ $i ] );
		}
		$pdf .= "trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
		return $pdf;
	}

	/**
	 * Builds a PDF from simple text lines, starting a new page when the text runs off the bottom.
	 * Each line: [ 'text' => string, 'size' => int ].
	 */
	public static function document( array $lines ) {
		$pages = array();
		$page  = self::page();
		$y     = 800;
		foreach ( $lines as $line ) {
			$size = (int) ( $line['size'] ?? 11 );
			if ( $y < 40 ) {
				$pages[] = $page->ops();
				$page    = self::page();
				$y       = 800;
			}
			$page->text( 50, $y, $size, (string) ( $line['text'] ?? '' ) );
			$y -= $size + 6;
		}
		$pages[] = $page->ops();
		return self::build( $pages );
	}
}

/** Collects drawing operators for one page. Coordinates are points from the bottom-left corner. */
class MorasDash_PDF_Page {

	private $ops = array();

	public function text( $x, $y, $size, $text, $bold = false, $rgb = array( 0, 0, 0 ) ) {
		$this->ops[] = sprintf( '%.3F %.3F %.3F rg', $rgb[0], $rgb[1], $rgb[2] );
		$this->ops[] = 'BT /' . ( $bold ? 'F2' : 'F1' ) . ' ' . (int) $size . ' Tf 1 0 0 1 ' . sprintf( '%.2F %.2F', $x, $y ) . ' Tm (' . MorasDash_PDF::escape( $text ) . ') Tj ET';
		return $this;
	}

	/** Text aligned to the right edge at $x. */
	public function text_right( $x, $y, $size, $text, $bold = false, $rgb = array( 0, 0, 0 ) ) {
		return $this->text( $x - MorasDash_PDF::text_width( $text, $size, $bold ), $y, $size, $text, $bold, $rgb );
	}

	public function rect( $x, $y, $w, $h, $rgb ) {
		$this->ops[] = sprintf( '%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f', $rgb[0], $rgb[1], $rgb[2], $x, $y, $w, $h );
		return $this;
	}

	public function line( $x1, $y1, $x2, $y2, $width, $rgb ) {
		$this->ops[] = sprintf( '%.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S', $rgb[0], $rgb[1], $rgb[2], $width, $x1, $y1, $x2, $y2 );
		return $this;
	}

	public function ops() {
		return implode( "\n", $this->ops ) . "\n";
	}
}
