<?php
/**
 * Sending through a Google (Gmail API) or Microsoft 365 (Graph) account with OAuth 2.0.
 *
 * Pure builders (URLs, token requests, MIME message, API bodies) are unit tested. The WordPress part keeps
 * the refresh token encrypted, refreshes access tokens when they expire, and handles the connect redirect.
 * Redirect URI to register with the provider:  admin-post.php?action=morasdash_oauth_callback
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- the OAuth state token is validated against a stored transient, which is the CSRF check here.

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode,WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- MIME and mail API encoding, not obfuscation.

class MorasDash_OAuth_Mail {

	const OPTION    = 'morasdash_oauth_tokens';  // provider => encrypted JSON {refresh, access, expires}
	const STATE_TTL = 600;

	/** Pure: the provider's login page for this request. */
	public static function authorize_url( $provider, $client_id, $redirect, $state ) {
		if ( $provider === 'gmail' ) {
			return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query(
				array(
					'client_id'     => $client_id,
					'redirect_uri'  => $redirect,
					'response_type' => 'code',
					'scope'         => 'https://www.googleapis.com/auth/gmail.send',
					'access_type'   => 'offline',
					'prompt'        => 'consent',
					'state'         => $state,
				),
				'',
				'&',
				PHP_QUERY_RFC3986
			);
		}
		return 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize?' . http_build_query(
			array(
				'client_id'     => $client_id,
				'redirect_uri'  => $redirect,
				'response_type' => 'code',
				'response_mode' => 'query',
				'scope'         => 'https://graph.microsoft.com/Mail.Send offline_access',
				'state'         => $state,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	/** Pure: the token endpoint request. $fields has either 'code' (exchange) or 'refresh_token' (refresh). */
	public static function token_request( $provider, $client_id, $client_secret, $redirect, array $fields ) {
		$url  = $provider === 'gmail' ? 'https://oauth2.googleapis.com/token' : 'https://login.microsoftonline.com/common/oauth2/v2.0/token';
		$body = array(
			'client_id'     => $client_id,
			'client_secret' => $client_secret,
		);
		if ( isset( $fields['code'] ) ) {
			$body += array(
				'grant_type'   => 'authorization_code',
				'code'         => $fields['code'],
				'redirect_uri' => $redirect,
			);
		} else {
			$body += array(
				'grant_type'    => 'refresh_token',
				'refresh_token' => $fields['refresh_token'],
			);
		}
		return array(
			'url'  => $url,
			'body' => http_build_query( $body, '', '&' ),
		);
	}

	/** Pure: reads a token response. Returns [ ok, data | null, error ]. */
	public static function parse_token( $status, $body, $now ) {
		$d = json_decode( (string) $body, true );
		if ( (int) $status === 200 && is_array( $d ) && ! empty( $d['access_token'] ) ) {
			return array(
				true,
				array(
					'access'  => (string) $d['access_token'],
					'refresh' => isset( $d['refresh_token'] ) ? (string) $d['refresh_token'] : '',
					'expires' => (int) $now + max( 60, (int) ( $d['expires_in'] ?? 3600 ) ),
				),
				'',
			);
		}
		$err = is_array( $d ) ? ( $d['error_description'] ?? $d['error'] ?? '' ) : '';
		if ( is_array( $err ) ) {
			$err = $err['message'] ?? '';
		}
		return array( false, null, is_string( $err ) && $err !== '' ? mb_substr( $err, 0, 200 ) : 'HTTP ' . (int) $status );
	}

	/** Pure: a header-safe display name, encoded when it is not ASCII. */
	private static function from_header( $email, $name ) {
		$n = trim( preg_replace( '/[\r\n"<>]+/', '', (string) $name ) );
		if ( $n === '' ) {
			return $email;
		}
		$enc = preg_match( '/[^\x20-\x7E]/', $n ) ? '=?UTF-8?B?' . base64_encode( $n ) . '?=' : '"' . $n . '"';
		return $enc . ' <' . $email . '>';
	}

	/** Pure: a subject header value, RFC 2047 encoded when it is not ASCII. Line breaks are removed. */
	private static function subject_header( $s ) {
		$s = trim( preg_replace( '/[\r\n]+/', ' ', (string) $s ) );
		return preg_match( '/[^\x20-\x7E]/', $s ) ? '=?UTF-8?B?' . base64_encode( $s ) . '?=' : $s;
	}

	/** Pure: a file name for Content-Disposition, without quotes or line breaks. */
	private static function file_name( $n ) {
		return preg_replace( '/[\r\n"\\\\]+/', '_', (string) $n );
	}

	/** Pure: the raw RFC 5322 message (multipart: text and HTML alternatives, then attachments). */
	public static function mime( array $m ) {
		$mixed = 'mds-' . md5( $m['subject'] . '|' . $m['to'] . '|' . $m['html'] );
		$alt   = 'alt-' . md5( $mixed );
		$lines = array(
			'From: ' . self::from_header( $m['from_email'], $m['from_name'] ?? '' ),
			'To: ' . $m['to'],
			'Subject: ' . self::subject_header( $m['subject'] ),
			'MIME-Version: 1.0',
			'Content-Type: multipart/mixed; boundary="' . $mixed . '"',
			'',
			'--' . $mixed,
			'Content-Type: multipart/alternative; boundary="' . $alt . '"',
			'',
			'--' . $alt,
			'Content-Type: text/plain; charset=UTF-8',
			'Content-Transfer-Encoding: base64',
			'',
			rtrim( chunk_split( base64_encode( (string) ( $m['text'] ?? '' ) ), 76, "\r\n" ) ),
			'--' . $alt,
			'Content-Type: text/html; charset=UTF-8',
			'Content-Transfer-Encoding: base64',
			'',
			rtrim( chunk_split( base64_encode( (string) $m['html'] ), 76, "\r\n" ) ),
			'--' . $alt . '--',
		);
		foreach ( $m['attachments'] ?? array() as $a ) {
			$name    = self::file_name( $a['name'] );
			$lines[] = '--' . $mixed;
			$lines[] = 'Content-Type: ' . ( $a['type'] ?? 'application/octet-stream' ) . '; name="' . $name . '"';
			$lines[] = 'Content-Disposition: attachment; filename="' . $name . '"';
			$lines[] = 'Content-Transfer-Encoding: base64';
			$lines[] = '';
			$lines[] = rtrim( chunk_split( base64_encode( (string) $a['content'] ), 76, "\r\n" ) );
		}
		$lines[] = '--' . $mixed . '--';
		return implode( "\r\n", $lines ) . "\r\n";
	}

	/** Pure: the Gmail API body: the raw message, base64url encoded. */
	public static function gmail_body( $raw ) {
		return array( 'raw' => rtrim( strtr( base64_encode( (string) $raw ), '+/', '-_' ), '=' ) );
	}

	/** Pure: the Microsoft Graph sendMail body. */
	public static function outlook_body( array $m ) {
		$atts = array();
		foreach ( $m['attachments'] ?? array() as $a ) {
			$atts[] = array(
				'@odata.type'  => '#microsoft.graph.fileAttachment',
				'name'         => self::file_name( $a['name'] ),
				'contentType'  => $a['type'] ?? 'application/octet-stream',
				'contentBytes' => base64_encode( (string) $a['content'] ),
			);
		}
		$message = array(
			'subject'      => self::subject_header_plain( $m['subject'] ),
			'body'         => array(
				'contentType' => 'HTML',
				'content'     => (string) $m['html'],
			),
			'toRecipients' => array( array( 'emailAddress' => array( 'address' => $m['to'] ) ) ),
		);
		if ( $atts ) {
			$message['attachments'] = $atts;
		}
		return array(
			'message'         => $message,
			'saveToSentItems' => false,
		);
	}

	private static function subject_header_plain( $s ) {
		return trim( preg_replace( '/[\r\n]+/', ' ', (string) $s ) );
	}

	/* ---------- WordPress: connect, store, refresh ---------- */

	public static function init() {
		add_action( 'admin_post_morasdash_oauth_start', array( __CLASS__, 'handle_start' ) );
		add_action( 'admin_post_morasdash_oauth_callback', array( __CLASS__, 'handle_callback' ) );
		add_action( 'admin_post_morasdash_oauth_disconnect', array( __CLASS__, 'handle_disconnect' ) );
	}

	public static function callback_url() {
		return admin_url( 'admin-post.php?action=morasdash_oauth_callback' );
	}

	/** Connect link for the setup screen (nonce-protected). */
	public static function start_url( $provider ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=morasdash_oauth_start&provider=' . rawurlencode( $provider ) ), 'morasdash_oauth_start_' . $provider );
	}

	private static function fail( $msg ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'             => 'morasdash-billing-setup',
					'morasdash_notice' => 'invalid',
					'morasdash_msg'    => $msg,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public static function handle_start() {
		$provider = sanitize_key( wp_unslash( $_GET['provider'] ?? '' ) );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to connect accounts.', 'morasdash' ), 403 );
		}
		check_admin_referer( 'morasdash_oauth_start_' . $provider );
		$needs_consent = in_array( $provider, array( 'gmail', 'outlook' ), true ) && ! MorasDash_OAuth_Consent::has( $provider );
		if ( $needs_consent && ( isset( $_GET['consent'] ) ? sanitize_key( wp_unslash( $_GET['consent'] ) ) : '' ) !== '1' ) {
			self::fail( __( 'Please read and tick the agreement before connecting.', 'morasdash' ) );
		}
		$keys = MorasDash_Mailer::keys();
		$id   = $keys[ $provider . '_client_id' ] ?? '';
		if ( ! in_array( $provider, array( 'gmail', 'outlook' ), true ) || $id === '' ) {
			self::fail( __( 'Save the client ID and secret for this provider first.', 'morasdash' ) );
		}
		if ( $needs_consent ) {
			MorasDash_OAuth_Consent::record( $provider );
		}
		$state = wp_generate_password( 32, false );
		set_transient(
			'morasdash_oauth_' . md5( $state ),
			array(
				'provider' => $provider,
				'user'     => get_current_user_id(),
			),
			self::STATE_TTL
		);
		wp_redirect( self::authorize_url( $provider, $id, self::callback_url(), $state ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the provider sign-in page is an external host by design.
		exit;
	}

	public static function handle_callback() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to connect accounts.', 'morasdash' ), 403 );
		}
		if ( isset( $_GET['error'] ) ) {
			self::fail( __( 'The account connection was cancelled or refused.', 'morasdash' ) );
		}
		$state = sanitize_text_field( wp_unslash( $_GET['state'] ?? '' ) );
		$code  = sanitize_text_field( wp_unslash( $_GET['code'] ?? '' ) );
		$saved = $state !== '' ? get_transient( 'morasdash_oauth_' . md5( $state ) ) : false;
		delete_transient( 'morasdash_oauth_' . md5( $state ) );
		if ( ! is_array( $saved ) || (int) $saved['user'] !== get_current_user_id() || $code === '' ) {
			self::fail( __( 'The connection link expired. Start again.', 'morasdash' ) );
		}
		$provider = $saved['provider'];
		$keys     = MorasDash_Mailer::keys();
		$req      = self::token_request( $provider, $keys[ $provider . '_client_id' ], $keys[ $provider . '_client_secret' ], self::callback_url(), array( 'code' => $code ) );
		$res      = wp_remote_post(
			$req['url'],
			array(
				'body'        => $req['body'],
				'timeout'     => 20,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
			)
		);
		if ( is_wp_error( $res ) ) {
			self::fail( __( 'Could not reach the sign-in service. Try again.', 'morasdash' ) );
		}
		list( $ok, $data, $err ) = self::parse_token( wp_remote_retrieve_response_code( $res ), wp_remote_retrieve_body( $res ), time() );
		if ( ! $ok || $data['refresh'] === '' ) {
			self::fail( sprintf( /* translators: %s: reason */ __( 'Account not connected: %s. Make sure offline access is allowed.', 'morasdash' ), $err ) );
		}
		self::store( $provider, $data );
		MorasDash_Billing_Log::add( 'Email account connected', $provider );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'             => 'morasdash-billing-setup',
					'morasdash_notice' => 'oauth_connected',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public static function handle_disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to disconnect accounts.', 'morasdash' ), 403 );
		}
		$provider = sanitize_key( wp_unslash( $_POST['provider'] ?? '' ) );
		check_admin_referer( 'morasdash_oauth_disconnect_' . $provider );
		self::forget( $provider );
		MorasDash_OAuth_Consent::clear( $provider );
		MorasDash_Billing_Log::add( 'Email account disconnected', $provider );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'             => 'morasdash-billing-setup',
					'morasdash_notice' => 'oauth_disconnected',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	private static function all() {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	private static function store( $provider, array $data ) {
		$all              = self::all();
		$old              = self::read( $provider );
		$all[ $provider ] = MorasDash_Crypto::encrypt(
			wp_json_encode(
				array(
					'access'  => $data['access'],
					'refresh' => $data['refresh'] !== '' ? $data['refresh'] : ( $old['refresh'] ?? '' ),
					'expires' => (int) $data['expires'],
				)
			)
		);
		update_option( self::OPTION, $all, false );
	}

	private static function forget( $provider ) {
		$all = self::all();
		unset( $all[ $provider ] );
		update_option( self::OPTION, $all, false );
	}

	private static function read( $provider ) {
		$all = self::all();
		if ( empty( $all[ $provider ] ) ) {
			return null;
		}
		$d = json_decode( MorasDash_Crypto::decrypt( $all[ $provider ] ), true );
		return is_array( $d ) ? $d : null;
	}

	public static function connected( $provider ) {
		$d = self::read( $provider );
		return is_array( $d ) && ! empty( $d['refresh'] );
	}

	/** Returns a valid access token, refreshing it when it is close to expiry. Returns [ token | null, error ]. */
	public static function access_token( $provider ) {
		$d = self::read( $provider );
		if ( ! $d || empty( $d['refresh'] ) ) {
			return array( null, __( 'This email account is not connected. Connect it on the Billing setup screen.', 'morasdash' ) );
		}
		if ( ! empty( $d['access'] ) && (int) ( $d['expires'] ?? 0 ) > time() + 60 ) {
			return array( $d['access'], '' );
		}
		$keys = MorasDash_Mailer::keys();
		$req  = self::token_request( $provider, $keys[ $provider . '_client_id' ] ?? '', $keys[ $provider . '_client_secret' ] ?? '', self::callback_url(), array( 'refresh_token' => $d['refresh'] ) );
		$res  = wp_remote_post(
			$req['url'],
			array(
				'body'        => $req['body'],
				'timeout'     => 20,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return array( null, __( 'Could not reach the sign-in service to refresh the account.', 'morasdash' ) );
		}
		list( $ok, $fresh, $err ) = self::parse_token( wp_remote_retrieve_response_code( $res ), wp_remote_retrieve_body( $res ), time() );
		if ( ! $ok ) {
			return array( null, sprintf( /* translators: %s: reason */ __( 'The account needs to be reconnected (%s).', 'morasdash' ), $err ) );
		}
		self::store( $provider, $fresh );
		return array( $fresh['access'], '' );
	}
}
