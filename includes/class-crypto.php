<?php
/**
 * Encrypts secrets (API keys, bot tokens) at rest using AES-256-GCM.
 * The key is derived from WordPress's AUTH_KEY/AUTH_SALT via wp_salt().
 * Rotating those salts makes stored secrets unreadable; users must re-enter them.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode,WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- encoding ciphertext for storage, not obfuscation.

class MorasDash_Crypto {

	const PREFIX = 'enc:';
	const CIPHER = 'aes-256-gcm';

	private static function key() {
		return hash( 'sha256', 'morasdash|' . wp_salt( 'auth' ), true );
	}

	public static function available() {
		return function_exists( 'openssl_encrypt' ) && in_array( self::CIPHER, openssl_get_cipher_methods(), true );
	}

	public static function encrypt( $plain ) {
		$plain = (string) $plain;
		if ( $plain === '' || ! self::available() ) {
			return '';
		}
		$iv  = random_bytes( 12 );
		$tag = '';
		$ct  = openssl_encrypt( $plain, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag, '', 16 );
		if ( $ct === false ) {
			return '';
		}
		return self::PREFIX . base64_encode( $iv . $tag . $ct );
	}

	public static function decrypt( $value ) {
		$value = (string) $value;
		if ( strpos( $value, self::PREFIX ) !== 0 ) {
			// Legacy plaintext value from an earlier version.
			return $value;
		}
		$raw = base64_decode( substr( $value, strlen( self::PREFIX ) ), true );
		if ( $raw === false || strlen( $raw ) < 29 ) {
			return '';
		}
		$iv  = substr( $raw, 0, 12 );
		$tag = substr( $raw, 12, 16 );
		$ct  = substr( $raw, 28 );
		$pt  = openssl_decrypt( $ct, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag );
		return $pt === false ? '' : $pt;
	}
}
