<?php
/**
 * One-time backup codes for two-factor sign-in, for when the authenticator app is unavailable.
 * Codes are random, shown once, and stored only as password hashes. Each code works once.
 * Pure functions; no WordPress dependency.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

class MorasDash_Backup_Codes {

	const COUNT    = 10;
	const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'; // no 0/O or 1/I/L, so codes are easy to read
	const LENGTH   = 10;

	/** Returns COUNT display codes such as "K7P3Q-M2X9T". */
	public static function generate( $count = self::COUNT ) {
		$codes = array();
		$max   = strlen( self::ALPHABET ) - 1;
		for ( $i = 0; $i < $count; $i++ ) {
			$raw = '';
			for ( $j = 0; $j < self::LENGTH; $j++ ) {
				$raw .= self::ALPHABET[ random_int( 0, $max ) ];
			}
			$codes[] = substr( $raw, 0, 5 ) . '-' . substr( $raw, 5, 5 );
		}
		return $codes;
	}

	/** Removes spaces and hyphens and upper-cases, so "k7p3q m2x9t" matches "K7P3Q-M2X9T". */
	public static function normalise( $input ) {
		return strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $input ) );
	}

	public static function hashes( array $codes ) {
		$out = array();
		foreach ( $codes as $code ) {
			$out[] = password_hash( self::normalise( $code ), PASSWORD_DEFAULT );
		}
		return $out;
	}

	/**
	 * Tries a code against the stored hashes. On a match, returns the remaining hashes (the used
	 * one is removed). Returns null when nothing matches.
	 */
	public static function consume( array $hashes, $input ) {
		$code = self::normalise( $input );
		if ( strlen( $code ) !== self::LENGTH ) {
			return null;
		}
		foreach ( $hashes as $i => $hash ) {
			if ( is_string( $hash ) && password_verify( $code, $hash ) ) {
				unset( $hashes[ $i ] );
				return array_values( $hashes );
			}
		}
		return null;
	}
}
