<?php
/**
 * Single source of truth for plugin options: schema, sanitisation, encrypted secrets.
 * Every form and module reads and writes settings through this class.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MorasDash_Settings {

	const OPTION = 'morasdash_settings';

	/**
	 * Field schema: key => [type, default, extra].
	 * Types: text, textarea, base_url, https_url, secret, bool, int, hex, choice, paypal_user, upi.
	 */
	public static function schema() {
		$core = array(
			'paypal_user'      => array( 'paypal_user', '' ),
			'upi_vpa'          => array( 'upi', '' ),
			'custom_logo_url'  => array( 'https_url', '' ),
			'custom_login_url' => array( 'https_url', '' ),
			'accent_color'     => array( 'hex', '#2dd4bf' ),
			'indian_lang'      => array( 'choice', 'en_US', array( 'en_US', 'hi_IN', 'ta_IN', 'te_IN', 'kn_IN', 'ml_IN', 'mr_IN', 'bn_IN', 'gu_IN' ) ),
			'hide_welcome'     => array( 'bool', 0 ),
			'hide_site_health' => array( 'bool', 0 ),
			'disable_emojis'   => array( 'bool', 0 ),
			'disable_embeds'   => array( 'bool', 0 ),
			'limit_heartbeat'  => array( 'bool', 0 ),
			'app_access'       => array( 'bool', 1 ),
			'app_origins'      => array( 'textarea', '' ),
		);
		// The paid add-on registers its own fields (AI, webhooks) through this filter.
		$extra = function_exists( 'apply_filters' ) ? apply_filters( 'morasdash_settings_schema', array() ) : array();
		return is_array( $extra ) ? array_merge( $core, $extra ) : $core;
	}

	public static function raw() {
		$opts = get_option( self::OPTION, array() );
		return is_array( $opts ) ? $opts : array();
	}

	public static function is_secret( $key ) {
		$schema = self::schema();
		return isset( $schema[ $key ] ) && $schema[ $key ][0] === 'secret';
	}

	public static function get( $key, $default = null ) {
		$schema = self::schema();
		$opts   = self::raw();

		if ( self::is_secret( $key ) ) {
			if ( ! empty( $opts[ $key ] ) ) {
				return MorasDash_Crypto::decrypt( $opts[ $key ] );
			}
			return $default !== null ? $default : '';
		}

		if ( array_key_exists( $key, $opts ) ) {
			return $opts[ $key ];
		}
		if ( isset( $schema[ $key ] ) ) {
			return $schema[ $key ][1];
		}
		return $default;
	}

	/** Masked hint for a saved secret, e.g. "••••••wxyz". Never returns the full value. */
	public static function secret_hint( $key ) {
		$value = self::get( $key );
		if ( $value === '' ) {
			return '';
		}
		return '••••••' . substr( $value, -4 );
	}

	/**
	 * Sanitise and store the listed keys from raw input.
	 * Blank secret = keep existing; tick "clear_<key>" to remove. Unlisted keys are untouched.
	 */
	public static function update( array $input, array $keys ) {
		$schema  = self::schema();
		$current = self::raw();

		foreach ( $keys as $key ) {
			if ( ! isset( $schema[ $key ] ) ) {
				continue;
			}
			$def  = $schema[ $key ];
			$type = $def[0];

			if ( $type === 'secret' ) {
				if ( ! empty( $input[ 'clear_' . $key ] ) ) {
					unset( $current[ $key ] );
					continue;
				}
				$value = isset( $input[ $key ] ) ? trim( sanitize_text_field( (string) $input[ $key ] ) ) : '';
				if ( $value !== '' ) {
					$current[ $key ] = MorasDash_Crypto::encrypt( $value );
				}
				continue;
			}

			$raw = isset( $input[ $key ] ) ? $input[ $key ] : null;
			if ( $type === 'bool' ) {
				$current[ $key ] = empty( $raw ) ? 0 : 1;
				continue;
			}
			$current[ $key ] = self::sanitize_value( $type, $raw, $def );
		}

		update_option( self::OPTION, $current, false );
	}

	private static function sanitize_value( $type, $raw, $def ) {
		$raw = is_scalar( $raw ) ? (string) $raw : '';

		switch ( $type ) {
			case 'text':
				return sanitize_text_field( $raw );

			case 'textarea':
				return self::cut( sanitize_textarea_field( $raw ), 2000 );

			case 'https_url':
				$url = esc_url_raw( trim( $raw ) );
				return strpos( $url, 'https://' ) === 0 ? $url : '';

			case 'base_url':
				// https everywhere; plain http only for a local server on this machine.
				$url = esc_url_raw( trim( $raw ) );
				if ( $url === '' ) {
					return '';
				}
				$parts  = wp_parse_url( $url );
				$scheme = isset( $parts['scheme'] ) ? $parts['scheme'] : '';
				$host   = isset( $parts['host'] ) ? $parts['host'] : '';
				if ( $scheme === 'https' || ( $scheme === 'http' && in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true ) ) ) {
					return rtrim( $url, '/' );
				}
				return '';

			case 'hex':
				$color = sanitize_hex_color( $raw );
				return $color ? $color : $def[1];

			case 'int':
				return max( $def[2], min( $def[3], (int) $raw ) );

			case 'choice':
				return in_array( $raw, $def[2], true ) ? $raw : $def[1];

			case 'paypal_user':
				return preg_match( '/^[A-Za-z0-9._-]{1,64}$/', $raw ) ? $raw : '';

			case 'upi':
				return preg_match( '/^[A-Za-z0-9._-]{2,256}@[A-Za-z]{2,64}$/', $raw ) ? $raw : '';
		}
		return '';
	}

	private static function cut( $text, $max ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}

	/**
	 * Handle a settings form submit for one group. Returns true when something was saved.
	 */
	public static function handle_form( $group, array $keys ) {
		if ( empty( $_POST['morasdash_submit'] ) || ! isset( $_POST['morasdash_group'] ) || $_POST['morasdash_group'] !== $group ) {
			return false;
		}
		check_admin_referer( 'morasdash_save_' . $group );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'morasdash' ), 403 );
		}
		self::update( wp_unslash( $_POST ), $keys );
		return true;
	}

	/** Hidden fields for a settings form: nonce plus group marker. */
	public static function form_fields( $group ) {
		wp_nonce_field( 'morasdash_save_' . $group );
		echo '<input type="hidden" name="morasdash_group" value="' . esc_attr( $group ) . '">';
	}
}
