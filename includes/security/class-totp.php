<?php
/**
 * RFC 6238 time-based one-time passwords (the scheme used by common authenticator apps).
 * Pure functions, no WordPress dependency, so they can be unit tested directly.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

class MorasDash_TOTP {

	const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
	const STEP     = 30;
	const DIGITS   = 6;

	public static function generate_secret() {
		return self::base32_encode( random_bytes( 20 ) );
	}

	public static function base32_encode( $bin ) {
		$out  = '';
		$bits = 0;
		$val  = 0;
		for ( $i = 0, $n = strlen( $bin ); $i < $n; $i++ ) {
			$val   = ( $val << 8 ) | ord( $bin[ $i ] );
			$bits += 8;
			while ( $bits >= 5 ) {
				$out  .= self::ALPHABET[ ( $val >> ( $bits - 5 ) ) & 31 ];
				$bits -= 5;
			}
		}
		if ( $bits > 0 ) {
			$out .= self::ALPHABET[ ( $val << ( 5 - $bits ) ) & 31 ];
		}
		return $out;
	}

	public static function base32_decode( $str ) {
		$str  = strtoupper( preg_replace( '/[^A-Za-z2-7]/', '', (string) $str ) );
		$out  = '';
		$bits = 0;
		$val  = 0;
		for ( $i = 0, $n = strlen( $str ); $i < $n; $i++ ) {
			$pos = strpos( self::ALPHABET, $str[ $i ] );
			if ( $pos === false ) {
				continue;
			}
			$val   = ( $val << 5 ) | $pos;
			$bits += 5;
			if ( $bits >= 8 ) {
				$out  .= chr( ( $val >> ( $bits - 8 ) ) & 255 );
				$bits -= 8;
			}
		}
		return $out;
	}

	/** The code for one time step (counter) of a secret. */
	public static function code_for_counter( $secret, $counter ) {
		$key  = self::base32_decode( $secret );
		$hash = hash_hmac( 'sha1', pack( 'J', $counter ), $key, true );
		$off  = ord( $hash[19] ) & 0x0F;
		$bin  = ( ( ord( $hash[ $off ] ) & 0x7F ) << 24 )
			| ( ( ord( $hash[ $off + 1 ] ) & 0xFF ) << 16 )
			| ( ( ord( $hash[ $off + 2 ] ) & 0xFF ) << 8 )
			| ( ord( $hash[ $off + 3 ] ) & 0xFF );
		return str_pad( (string) ( $bin % pow( 10, self::DIGITS ) ), self::DIGITS, '0', STR_PAD_LEFT );
	}

	/**
	 * Checks a submitted code against the window around $time.
	 * Returns the matched counter, or null. The caller must reject counters already used (replay).
	 */
	public static function match( $secret, $code, $time, $window = 1 ) {
		$code = preg_replace( '/\s+/', '', (string) $code );
		if ( ! preg_match( '/^\d{' . self::DIGITS . '}$/', $code ) ) {
			return null;
		}
		$now = intdiv( (int) $time, self::STEP );
		for ( $d = -$window; $d <= $window; $d++ ) {
			$counter = $now + $d;
			if ( $counter < 0 ) {
				continue;
			}
			if ( hash_equals( self::code_for_counter( $secret, $counter ), $code ) ) {
				return $counter;
			}
		}
		return null;
	}

	public static function otpauth_uri( $secret, $account, $issuer ) {
		return 'otpauth://totp/' . rawurlencode( $issuer . ':' . $account )
			. '?secret=' . $secret . '&issuer=' . rawurlencode( $issuer )
			. '&algorithm=SHA1&digits=' . self::DIGITS . '&period=' . self::STEP;
	}
}
