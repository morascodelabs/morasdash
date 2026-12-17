<?php
/**
 * GST state codes and GSTIN checks. Pure functions, no WordPress calls, so they are unit tested.
 *
 * - Whether a sale is inter-state (IGST) or intra-state (CGST + SGST) is decided by comparing state
 *   codes, never typed text, so "KA", "karnataka", "29" and a Karnataka GSTIN all mean the same state.
 * - Code 96 is a buyer outside India (export). It is always treated as inter-state.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

class MorasDash_GST_States {

	const OUTSIDE_INDIA = '96';
	const GSTIN_PATTERN = '/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/';

	/** GST state code => official name. Codes 25 and 28 are retired and not offered. */
	public static function all() {
		return array(
			'01' => 'Jammu and Kashmir',
			'02' => 'Himachal Pradesh',
			'03' => 'Punjab',
			'04' => 'Chandigarh',
			'05' => 'Uttarakhand',
			'06' => 'Haryana',
			'07' => 'Delhi',
			'08' => 'Rajasthan',
			'09' => 'Uttar Pradesh',
			'10' => 'Bihar',
			'11' => 'Sikkim',
			'12' => 'Arunachal Pradesh',
			'13' => 'Nagaland',
			'14' => 'Manipur',
			'15' => 'Mizoram',
			'16' => 'Tripura',
			'17' => 'Meghalaya',
			'18' => 'Assam',
			'19' => 'West Bengal',
			'20' => 'Jharkhand',
			'21' => 'Odisha',
			'22' => 'Chhattisgarh',
			'23' => 'Madhya Pradesh',
			'24' => 'Gujarat',
			'26' => 'Dadra and Nagar Haveli and Daman and Diu',
			'27' => 'Maharashtra',
			'29' => 'Karnataka',
			'30' => 'Goa',
			'31' => 'Lakshadweep',
			'32' => 'Kerala',
			'33' => 'Tamil Nadu',
			'34' => 'Puducherry',
			'35' => 'Andaman and Nicobar Islands',
			'36' => 'Telangana',
			'37' => 'Andhra Pradesh',
			'38' => 'Ladakh',
			'97' => 'Other Territory',
			'96' => 'Outside India (export)',
		);
	}

	/** Other spellings and two-letter abbreviations people type, normalised as in key(). */
	private static function aliases() {
		return array(
			'jk'                  => '01',
			'jandk'               => '01',
			'jammuandkashmir'     => '01',
			'hp'                  => '02',
			'pb'                  => '03',
			'ch'                  => '04',
			'uk'                  => '05',
			'ut'                  => '05',
			'uttaranchal'         => '05',
			'hr'                  => '06',
			'dl'                  => '07',
			'newdelhi'            => '07',
			'nctofdelhi'          => '07',
			'rj'                  => '08',
			'up'                  => '09',
			'br'                  => '10',
			'sk'                  => '11',
			'ar'                  => '12',
			'nl'                  => '13',
			'mn'                  => '14',
			'mz'                  => '15',
			'tr'                  => '16',
			'ml'                  => '17',
			'as'                  => '18',
			'wb'                  => '19',
			'jh'                  => '20',
			'or'                  => '21',
			'od'                  => '21',
			'orissa'              => '21',
			'ct'                  => '22',
			'cg'                  => '22',
			'chattisgarh'         => '22',
			'mp'                  => '23',
			'gj'                  => '24',
			'dn'                  => '26',
			'dd'                  => '26',
			'dh'                  => '26',
			'damananddiu'         => '26',
			'dadraandnagarhaveli' => '26',
			'mh'                  => '27',
			'ka'                  => '29',
			'ga'                  => '30',
			'ld'                  => '31',
			'kl'                  => '32',
			'tn'                  => '33',
			'py'                  => '34',
			'pondicherry'         => '34',
			'an'                  => '35',
			'andamanandnicobar'   => '35',
			'ts'                  => '36',
			'tg'                  => '36',
			'ap'                  => '37',
			'la'                  => '38',
			'export'              => '96',
			'outsideindia'        => '96',
			'overseas'            => '96',
			'foreign'             => '96',
		);
	}

	private static function key( $text ) {
		return preg_replace( '/[^a-z]/', '', str_replace( '&', 'and', strtolower( (string) $text ) ) );
	}

	/**
	 * Pure: the GST state code for a code ("29", "9"), a name or abbreviation ("Karnataka", "KA"),
	 * a label such as "Karnataka (29)", or a GSTIN. Returns '' when it cannot tell.
	 */
	public static function code( $value ) {
		$v   = trim( (string) $value );
		$all = self::all();
		if ( $v === '' ) {
			return '';
		}
		if ( preg_match( '/^\d{1,2}$/', $v ) ) {
			$c = str_pad( $v, 2, '0', STR_PAD_LEFT );
			return isset( $all[ $c ] ) ? $c : '';
		}
		if ( preg_match( self::GSTIN_PATTERN, strtoupper( $v ) ) ) {
			$c = substr( $v, 0, 2 );
			return isset( $all[ $c ] ) ? $c : '';
		}
		if ( preg_match( '/\((\d{2})\)\s*$/', $v, $m ) && isset( $all[ $m[1] ] ) ) {
			return $m[1];
		}
		$k = self::key( $v );
		foreach ( $all as $c => $name ) {
			if ( self::key( $name ) === $k ) {
				return $c;
			}
		}
		$aliases = self::aliases();
		return isset( $aliases[ $k ] ) ? $aliases[ $k ] : '';
	}

	/** Pure: the official name for any value code() understands, or '' when unknown. */
	public static function name( $value ) {
		$c = self::code( $value );
		return $c === '' ? '' : self::all()[ $c ];
	}

	/** Pure: "Karnataka (29)", the form invoices print for place of supply. '' when unknown. */
	public static function label( $value ) {
		$c = self::code( $value );
		if ( $c === '' ) {
			return '';
		}
		return $c === self::OUTSIDE_INDIA ? self::all()[ $c ] : self::all()[ $c ] . ' (' . $c . ')';
	}

	/**
	 * Pure: true when the sale is inter-state (IGST). Both sides are resolved to codes. A buyer outside
	 * India is always inter-state. When either side is unknown it counts as same-state, as before; the
	 * invoice form requires a known buyer state whenever the seller's state is set.
	 */
	public static function is_inter_state( $buyer, $seller ) {
		$b = self::code( $buyer );
		$s = self::code( $seller );
		if ( $b === '' || $s === '' ) {
			return false;
		}
		return $b === self::OUTSIDE_INDIA || $b !== $s;
	}

	/** Pure: true for a 15-character GSTIN with a known state code and a correct check character. */
	public static function gstin_valid( $gstin ) {
		$g = strtoupper( trim( (string) $gstin ) );
		if ( ! preg_match( self::GSTIN_PATTERN, $g ) || ! isset( self::all()[ substr( $g, 0, 2 ) ] ) ) {
			return false;
		}
		return $g[14] === self::gstin_check_char( substr( $g, 0, 14 ) );
	}

	/** Pure: the GSTIN check character for the first 14 characters (base-36 weighted sum, weights 1 and 2). */
	public static function gstin_check_char( $first14 ) {
		$chars = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
		$sum   = 0;
		for ( $i = 0; $i < 14; $i++ ) {
			$p    = strpos( $chars, $first14[ $i ] ) * ( $i % 2 === 0 ? 1 : 2 );
			$sum += intdiv( $p, 36 ) + $p % 36;
		}
		return $chars[ ( 36 - $sum % 36 ) % 36 ];
	}
}
