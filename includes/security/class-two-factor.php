<?php
/**
 * Two-factor sign-in with an authenticator app (TOTP), with backup codes.
 *
 * - Users turn it on from their own profile. The secret is encrypted at rest.
 * - Codes are single-use (replay protection). Backup codes cover a lost phone.
 * - Administrators can reset another user's 2FA, and can require it for chosen roles.
 * Accounts without 2FA sign in exactly as before, unless their role is required to use it.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- the sign-in form has no WordPress nonce; the code is verified server-side, and profile actions check their own nonce.

class MorasDash_Two_Factor {

	const META_SECRET  = 'morasdash_totp_secret';   // encrypted, active secret
	const META_PENDING = 'morasdash_totp_pending';  // encrypted, awaiting confirmation
	const META_LAST    = 'morasdash_totp_last';     // last accepted counter (replay guard)
	const META_BACKUP  = 'morasdash_totp_backup';   // array of password hashes, one per backup code
	const META_SHOW    = 'morasdash_totp_show';     // encrypted backup codes shown once after setup
	const OPTION_ROLES = 'morasdash_2fa_roles';     // roles that must enable 2FA
	const FIELD        = 'morasdash_otp';

	public static function is_enabled( $user_id ) {
		return get_user_meta( (int) $user_id, self::META_SECRET, true ) !== '';
	}

	private static function secret_of( $user_id, $meta ) {
		return MorasDash_Crypto::decrypt( get_user_meta( (int) $user_id, $meta, true ) );
	}

	/** Checks a TOTP code against the ACTIVE secret and records its counter (replay guard). */
	public static function verify_and_consume( $user_id, $code, $time = null ) {
		$user_id = (int) $user_id;
		$secret  = self::secret_of( $user_id, self::META_SECRET );
		if ( $secret === '' ) {
			return false;
		}
		$counter = MorasDash_TOTP::match( $secret, $code, $time !== null ? $time : time() );
		if ( $counter === null ) {
			return false;
		}
		$last = (int) get_user_meta( $user_id, self::META_LAST, true );
		if ( $counter <= $last ) {
			return false;
		}
		update_user_meta( $user_id, self::META_LAST, $counter );
		return true;
	}

	/** Uses one backup code. Returns true when it matched and was removed. */
	public static function consume_backup_code( $user_id, $code ) {
		$hashes = get_user_meta( (int) $user_id, self::META_BACKUP, true );
		$left   = MorasDash_Backup_Codes::consume( is_array( $hashes ) ? $hashes : array(), $code );
		if ( $left === null ) {
			return false;
		}
		update_user_meta( (int) $user_id, self::META_BACKUP, $left );
		return true;
	}

	/** Roles that must use 2FA. */
	public static function required_roles() {
		$roles = get_option( self::OPTION_ROLES, array() );
		return is_array( $roles ) ? array_values( array_filter( $roles, 'is_string' ) ) : array();
	}

	/** Removes all 2FA data for a user. */
	public static function reset( $user_id ) {
		foreach ( array( self::META_SECRET, self::META_PENDING, self::META_LAST, self::META_BACKUP, self::META_SHOW ) as $meta ) {
			delete_user_meta( (int) $user_id, $meta );
		}
	}

	public function init() {
		add_filter( 'wp_authenticate_user', array( $this, 'check_code' ), 20, 2 );
		add_action( 'login_form', array( $this, 'login_field' ) );
		add_action( 'show_user_profile', array( $this, 'profile_section' ) );
		add_action( 'edit_user_profile', array( $this, 'admin_reset_section' ) );
		add_action( 'personal_options_update', array( $this, 'profile_save' ) );
		add_action( 'edit_user_profile_update', array( $this, 'admin_reset_save' ) );
		add_action( 'admin_init', array( $this, 'enforce_required' ) );
	}

	public function login_field() {
		echo '<p><label for="morasdash_otp">' . esc_html__( 'Authenticator or backup code (if enabled on your account)', 'morasdash' ) . '<br />';
		echo '<input type="text" name="' . esc_attr( self::FIELD ) . '" id="morasdash_otp" class="input" value="" size="20" autocomplete="one-time-code" /></label></p>';
	}

	/** Runs after the password check. */
	public function check_code( $user, $password = '' ) {
		if ( ! ( $user instanceof WP_User ) || ! self::is_enabled( $user->ID ) ) {
			return $user;
		}
		$code = isset( $_POST[ self::FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::FIELD ] ) ) : '';
		if ( $code === '' ) {
			return new WP_Error( 'morasdash_otp_required', __( 'Enter the 6-digit code from your authenticator app, or a backup code.', 'morasdash' ) );
		}
		$digits = preg_replace( '/\s+/', '', $code );
		if ( preg_match( '/^\d{6}$/', $digits ) ? self::verify_and_consume( $user->ID, $digits ) : self::consume_backup_code( $user->ID, $code ) ) {
			return $user;
		}
		return new WP_Error( 'morasdash_otp_invalid', __( 'That code is not valid. Codes can be used only once, so wait for the next authenticator code or use a backup code.', 'morasdash' ) );
	}

	public function profile_section( $user ) {
		if ( (int) $user->ID !== get_current_user_id() ) {
			return; // each user manages only their own 2FA here; admins use the reset below
		}
		echo '<h2>' . esc_html__( 'Two-factor sign-in', 'morasdash' ) . '</h2><table class="form-table"><tr><th>' . esc_html__( 'Authenticator app', 'morasdash' ) . '</th><td>';
		if ( isset( $_GET['morasdash_2fa'] ) && $_GET['morasdash_2fa'] === 'required' ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Your role requires two-factor sign-in. Set it up below to continue.', 'morasdash' ) . '</p></div>';
		}
		$show = MorasDash_Crypto::decrypt( get_user_meta( $user->ID, self::META_SHOW, true ) );
		if ( $show !== '' ) {
			echo '<p><strong>' . esc_html__( 'Backup codes. Save them now. They are shown only once.', 'morasdash' ) . '</strong></p><pre>' . esc_html( $show ) . '</pre>';
			delete_user_meta( $user->ID, self::META_SHOW );
		}
		if ( self::is_enabled( $user->ID ) ) {
			echo '<p>' . esc_html__( 'Enabled. Sign-in asks for a code from your app or a backup code.', 'morasdash' ) . '</p>';
			echo '<label><input type="checkbox" name="morasdash_totp_disable" value="1" /> ' . esc_html__( 'Turn off two-factor sign-in', 'morasdash' ) . '</label><br />';
			echo '<label>' . esc_html__( 'Current code (required to turn off)', 'morasdash' ) . ' <input type="text" name="morasdash_totp_disable_code" size="8" inputmode="numeric" autocomplete="one-time-code" /></label>';
		} else {
			$pending = self::secret_of( $user->ID, self::META_PENDING );
			if ( $pending === '' ) {
				$pending = MorasDash_TOTP::generate_secret();
				update_user_meta( $user->ID, self::META_PENDING, MorasDash_Crypto::encrypt( $pending ) );
			}
			$uri = MorasDash_TOTP::otpauth_uri( $pending, $user->user_login, get_bloginfo( 'name' ) );
			echo '<p>' . esc_html__( 'Add this key to an authenticator app, then enter the 6-digit code it shows to turn sign-in protection on.', 'morasdash' ) . '</p>';
			echo '<p><code>' . esc_html( $pending ) . '</code></p>';
			echo '<p class="description">' . esc_html( $uri ) . '</p>';
			echo '<label>' . esc_html__( 'Code from your app', 'morasdash' ) . ' <input type="text" name="morasdash_totp_confirm" size="8" inputmode="numeric" autocomplete="one-time-code" /></label>';
		}
		echo '</td></tr></table>';
	}

	public function profile_save( $user_id ) {
		if ( (int) $user_id !== get_current_user_id() || ! current_user_can( 'read' ) ) {
			return;
		}
		if ( self::is_enabled( $user_id ) ) {
			if ( ! empty( $_POST['morasdash_totp_disable'] ) ) {
				$code = isset( $_POST['morasdash_totp_disable_code'] ) ? sanitize_text_field( wp_unslash( $_POST['morasdash_totp_disable_code'] ) ) : '';
				if ( self::verify_and_consume( $user_id, $code ) ) {
					self::reset( $user_id );
				}
			}
			return;
		}
		$pending = self::secret_of( $user_id, self::META_PENDING );
		$code    = isset( $_POST['morasdash_totp_confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['morasdash_totp_confirm'] ) ) : '';
		if ( $pending === '' || $code === '' ) {
			return;
		}
		$counter = MorasDash_TOTP::match( $pending, $code, time() );
		if ( $counter === null ) {
			return;
		}
		$codes = MorasDash_Backup_Codes::generate();
		update_user_meta( $user_id, self::META_SECRET, MorasDash_Crypto::encrypt( $pending ) );
		update_user_meta( $user_id, self::META_LAST, $counter );
		update_user_meta( $user_id, self::META_BACKUP, MorasDash_Backup_Codes::hashes( $codes ) );
		update_user_meta( $user_id, self::META_SHOW, MorasDash_Crypto::encrypt( implode( "\n", $codes ) ) );
		delete_user_meta( $user_id, self::META_PENDING );
	}

	/** Administrators can reset another user's 2FA (for example, a lost phone). */
	public function admin_reset_section( $user ) {
		if ( (int) $user->ID === get_current_user_id() || ! current_user_can( 'edit_users' ) || ! self::is_enabled( $user->ID ) ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Two-factor sign-in', 'morasdash' ) . '</h2><table class="form-table"><tr><th>' . esc_html__( 'Reset', 'morasdash' ) . '</th><td>';
		echo '<label><input type="checkbox" name="morasdash_2fa_admin_reset" value="1" /> ' . esc_html__( 'Turn off two-factor sign-in for this user', 'morasdash' ) . '</label>';
		echo '</td></tr></table>';
	}

	public function admin_reset_save( $user_id ) {
		if ( (int) $user_id === get_current_user_id() || ! current_user_can( 'edit_users' ) ) {
			return;
		}
		if ( ! empty( $_POST['morasdash_2fa_admin_reset'] ) ) {
			self::reset( $user_id );
			do_action( 'morasdash_2fa_reset', (int) $user_id, get_current_user_id() );
		}
	}

	/** Sends users in a required role to set up 2FA before they use the dashboard. */
	public function enforce_required() {
		global $pagenow;
		if ( ! is_user_logged_in() || defined( 'DOING_AJAX' ) || defined( 'DOING_CRON' ) || $pagenow === 'profile.php' ) {
			return;
		}
		$user = wp_get_current_user();
		if ( self::is_enabled( $user->ID ) || empty( $user->roles ) ) {
			return;
		}
		if ( array_intersect( $user->roles, self::required_roles() ) ) {
			wp_safe_redirect( add_query_arg( 'morasdash_2fa', 'required', admin_url( 'profile.php' ) ) );
			exit;
		}
	}
}
