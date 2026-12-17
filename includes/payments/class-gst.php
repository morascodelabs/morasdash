<?php
/**
 * GST (India) invoice arithmetic. Amounts are integers in paise, so there is no float rounding.
 * Intra-state supply: CGST + SGST (each half the rate). Inter-state supply: IGST (full rate).
 * Pure functions; the invoice number scheme follows the Indian financial year (April to March).
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

class MorasDash_GST {

	/** Pure: GST on a taxable amount, rounded to the nearest paisa (half up). */
	public static function tax_paise( $taxable_paise, $rate_percent ) {
		$num = (int) $taxable_paise * (int) round( $rate_percent * 100 );
		return intdiv( $num + 5000, 10000 ); // +5000 rounds half up before dividing by 10000
	}

	/**
	 * Pure: the tax breakdown for one invoice.
	 *
	 * @param int    $taxable_paise  Amount before tax, in paise.
	 * @param float  $rate           Total GST rate in percent, such as 18.
	 * @param bool   $inter_state    True when the buyer is in another state.
	 */
	public static function breakdown( $taxable_paise, $rate, $inter_state ) {
		if ( $inter_state ) {
			$igst = self::tax_paise( $taxable_paise, $rate );
			return array(
				'cgst'  => 0,
				'sgst'  => 0,
				'igst'  => $igst,
				'total' => $taxable_paise + $igst,
			);
		}
		$half = $rate / 2;
		$cgst = self::tax_paise( $taxable_paise, $half );
		$sgst = self::tax_paise( $taxable_paise, $half );
		return array(
			'cgst'  => $cgst,
			'sgst'  => $sgst,
			'igst'  => 0,
			'total' => $taxable_paise + $cgst + $sgst,
		);
	}

	/** Pure: Indian financial year label for a date, such as 2026-27 for dates from April 2026 to March 2027. */
	public static function financial_year( $timestamp ) {
		$t     = (int) $timestamp + 19800; // India time, so 31 March evening stays in the old year
		$y     = (int) gmdate( 'Y', $t );
		$m     = (int) gmdate( 'n', $t );
		$start = $m >= 4 ? $y : $y - 1;
		return $start . '-' . substr( (string) ( $start + 1 ), -2 );
	}

	/** Pure: formats an invoice number such as INV/2026-27/0001. */
	/**
	 * Pure: a document number such as INV/2026-27/0001. Rule 46 allows 16 characters, so a longer
	 * number uses the short year (INV/26-27/10000).
	 */
	public static function invoice_number( $prefix, $timestamp, $sequence ) {
		$fy  = self::financial_year( $timestamp );
		$seq = str_pad( (string) (int) $sequence, 4, '0', STR_PAD_LEFT );
		$no  = $prefix . '/' . $fy . '/' . $seq;
		return strlen( $no ) > 16 ? $prefix . '/' . substr( $fy, 2 ) . '/' . $seq : $no;
	}

	/**
	 * The next number in a series that restarts every financial year, taken atomically so two requests
	 * never get the same number. A new year's counter starts after the highest number already issued
	 * in that year (older versions numbered by row id).
	 */
	public static function next_sequence( $table, $column, $prefix, $timestamp ) {
		global $wpdb;
		$fy  = self::financial_year( $timestamp );
		$opt = 'morasdash_seq_' . md5( $table . '|' . $column . '|' . $prefix . '|' . $fy );
		if ( get_option( $opt, null ) === null ) {
			$max  = 0;
			$like = $wpdb->esc_like( $prefix . '/' ) . '%';
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT $column FROM $table WHERE $column LIKE %s", $like ) ) as $no ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table and column are fixed by callers.
				if ( preg_match( '#/(\d{2}(\d{2})?-\d{2})/(\d+)$#', (string) $no, $m ) && in_array( $m[1], array( $fy, substr( $fy, 2 ) ), true ) ) {
					$max = max( $max, (int) $m[3] );
				}
			}
			add_option( $opt, (string) $max, '', false ); // does nothing if another request seeded it first
		}
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = LAST_INSERT_ID(option_value + 1) WHERE option_name = %s", $opt ) );
		$n = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' );
		wp_cache_delete( $opt, 'options' );
		return $n;
	}

	/** Formats paise as rupees with Indian digit grouping, such as Rs 1,23,456.78. */
	public static function format_inr( $paise ) {
		$neg    = $paise < 0;
		$paise  = abs( (int) $paise );
		$rupees = intdiv( $paise, 100 );
		$frac   = str_pad( (string) ( $paise % 100 ), 2, '0', STR_PAD_LEFT );
		$s      = (string) $rupees;
		if ( strlen( $s ) > 3 ) {
			$last3 = substr( $s, -3 );
			$rest  = substr( $s, 0, -3 );
			// Groups of two, counted from the right: 1234567 -> 12,34,567.
			$rest = strrev( implode( ',', str_split( strrev( $rest ), 2 ) ) );
			$s    = $rest . ',' . $last3;
		}
		return ( $neg ? '-' : '' ) . $s . '.' . $frac;
	}
}
