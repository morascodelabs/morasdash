<?php
/**
 * Email delivery for invoices and reminders, through the provider the site chooses:
 * WordPress mail (wp_mail), SMTP, SendGrid, Mailgun, Postmark, Resend or Amazon SES.
 *
 * - Request builders and response parsers are pure (unit tested). Sending goes through one transport
 *   function, so tests never touch the network.
 * - API keys are encrypted at rest. Non-secret settings (sender, host, region) are stored plainly.
 * - PDF attachments: WordPress mail, SMTP, SendGrid, Postmark and Resend. Mailgun and SES send the email
 *   without the PDF (the template links to the invoice instead). Reported in the result.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode,WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- HTTP Basic auth and attachment encoding, not obfuscation.

require_once dirname( __DIR__ ) . '/backup/class-sigv4.php';
require_once __DIR__ . '/class-oauth-mail.php';

class MorasDash_Mailer {

	const OPTION_CONFIG = 'morasdash_email_config'; // plain settings
	const OPTION_KEYS   = 'morasdash_email_keys';   // encrypted secrets
	const PROVIDERS     = array( 'wordpress', 'smtp', 'sendgrid', 'mailgun', 'postmark', 'resend', 'ses', 'gmail', 'outlook' );
	const SECRETS       = array( 'smtp_password', 'sendgrid_key', 'mailgun_key', 'postmark_token', 'resend_key', 'ses_key_id', 'ses_secret', 'gmail_client_id', 'gmail_client_secret', 'outlook_client_id', 'outlook_client_secret' );

	/* ---------- Pure request builders ---------- */

	/** Pure: "Name <email>" with the name stripped of characters that break headers. */
	public static function address( $email, $name = '' ) {
		$n = trim( preg_replace( '/[\r\n"<>,;]+/', '', (string) $name ) );
		return $n === '' ? (string) $email : $n . ' <' . $email . '>';
	}

	/**
	 * Pure: the HTTP request for an API provider. $msg keys: from_email, from_name, to, subject, html, text,
	 * attachments (list of [ name, content (bytes), type ]). $keys holds the secrets and $cfg the settings.
	 * Returns [ 'request' => array, 'attachments' => bool ] or [ 'error' => string ].
	 */
	public static function build( $provider, array $cfg, array $keys, array $msg, $now ) {
		$atts = $msg['attachments'] ?? array();
		switch ( $provider ) {
			case 'gmail':
				return self::req(
					'POST',
					'https://gmail.googleapis.com/gmail/v1/users/me/messages/send',
					array(
						'Authorization' => 'Bearer ' . ( $keys['access_token'] ?? '' ),
						'Content-Type'  => 'application/json',
					),
					wp_json_encode( MorasDash_OAuth_Mail::gmail_body( MorasDash_OAuth_Mail::mime( $msg ) ) ),
					true
				);

			case 'outlook':
				return self::req(
					'POST',
					'https://graph.microsoft.com/v1.0/me/sendMail',
					array(
						'Authorization' => 'Bearer ' . ( $keys['access_token'] ?? '' ),
						'Content-Type'  => 'application/json',
					),
					wp_json_encode( MorasDash_OAuth_Mail::outlook_body( $msg ) ),
					true
				);

			case 'sendgrid':
				$body = array(
					'personalizations' => array( array( 'to' => array( array( 'email' => $msg['to'] ) ) ) ),
					'from'             => array(
						'email' => $msg['from_email'],
						'name'  => $msg['from_name'],
					),
					'subject'          => $msg['subject'],
					'content'          => array(
						array(
							'type'  => 'text/plain',
							'value' => $msg['text'],
						),
						array(
							'type'  => 'text/html',
							'value' => $msg['html'],
						),
					),
				);
				if ( $atts ) {
					$body['attachments'] = array_map(
						function ( $a ) {
							return array(
								'content'     => base64_encode( $a['content'] ),
								'filename'    => $a['name'],
								'type'        => $a['type'],
								'disposition' => 'attachment',
							);
						},
						$atts
					);
				}
				return self::req(
					'POST',
					'https://api.sendgrid.com/v3/mail/send',
					array(
						'Authorization' => 'Bearer ' . ( $keys['sendgrid_key'] ?? '' ),
						'Content-Type'  => 'application/json',
					),
					wp_json_encode( $body ),
					(bool) $atts
				);

			case 'postmark':
				$body = array(
					'From'     => self::address( $msg['from_email'], $msg['from_name'] ),
					'To'       => $msg['to'],
					'Subject'  => $msg['subject'],
					'HtmlBody' => $msg['html'],
					'TextBody' => $msg['text'],
				);
				if ( $atts ) {
					$body['Attachments'] = array_map(
						function ( $a ) {
							return array(
								'Name'        => $a['name'],
								'Content'     => base64_encode( $a['content'] ),
								'ContentType' => $a['type'],
							);
						},
						$atts
					);
				}
				return self::req(
					'POST',
					'https://api.postmarkapp.com/email',
					array(
						'X-Postmark-Server-Token' => $keys['postmark_token'] ?? '',
						'Accept'                  => 'application/json',
						'Content-Type'            => 'application/json',
					),
					wp_json_encode( $body ),
					(bool) $atts
				);

			case 'resend':
				$body = array(
					'from'    => self::address( $msg['from_email'], $msg['from_name'] ),
					'to'      => array( $msg['to'] ),
					'subject' => $msg['subject'],
					'html'    => $msg['html'],
					'text'    => $msg['text'],
				);
				if ( $atts ) {
					$body['attachments'] = array_map(
						function ( $a ) {
							return array(
								'filename' => $a['name'],
								'content'  => base64_encode( $a['content'] ),
							);
						},
						$atts
					);
				}
				return self::req(
					'POST',
					'https://api.resend.com/emails',
					array(
						'Authorization' => 'Bearer ' . ( $keys['resend_key'] ?? '' ),
						'Content-Type'  => 'application/json',
					),
					wp_json_encode( $body ),
					(bool) $atts
				);

			case 'mailgun':
				$domain = trim( (string) ( $cfg['mailgun_domain'] ?? '' ) );
				if ( ! preg_match( '/^[A-Za-z0-9.\-]+$/', $domain ) ) {
					return array( 'error' => 'Enter the Mailgun sending domain, such as mg.example.com.' );
				}
				$fields = array(
					'from'    => self::address( $msg['from_email'], $msg['from_name'] ),
					'to'      => $msg['to'],
					'subject' => $msg['subject'],
					'html'    => $msg['html'],
					'text'    => $msg['text'],
				);
				$files  = array();
				foreach ( $atts as $a ) {
					$files[] = array(
						'field'   => 'attachment',
						'name'    => $a['name'],
						'type'    => $a['type'],
						'content' => $a['content'],
					);
				}
				$mp = self::multipart( $fields, $files, 'mds' . md5( $msg['subject'] . $msg['to'] . $msg['html'] ) );
				return self::req(
					'POST',
					'https://api.mailgun.net/v3/' . $domain . '/messages',
					array(
						'Authorization' => 'Basic ' . base64_encode( 'api:' . ( $keys['mailgun_key'] ?? '' ) ),
						'Content-Type'  => $mp['type'],
					),
					$mp['body'],
					(bool) $atts
				);

			case 'ses':
				$region = trim( (string) ( $cfg['ses_region'] ?? '' ) );
				if ( ! preg_match( '/^[a-z]{2}(-[a-z]+)+-\d$/', $region ) ) {
					return array( 'error' => 'Enter the SES region, such as ap-south-1.' );
				}
				$host = 'email.' . $region . '.amazonaws.com';
				$path = '/v2/email/outbound-emails';
				// With attachments, SES needs the whole MIME message (Raw). Without, the simple structured form is used.
				$content = $atts
					? array( 'Raw' => array( 'Data' => base64_encode( MorasDash_OAuth_Mail::mime( $msg ) ) ) )
					: array(
						'Simple' => array(
							'Subject' => array(
								'Data'    => $msg['subject'],
								'Charset' => 'UTF-8',
							),
							'Body'    => array(
								'Html' => array(
									'Data'    => $msg['html'],
									'Charset' => 'UTF-8',
								),
								'Text' => array(
									'Data'    => $msg['text'],
									'Charset' => 'UTF-8',
								),
							),
						),
					);
				$body    = wp_json_encode(
					array(
						'FromEmailAddress' => self::address( $msg['from_email'], $msg['from_name'] ),
						'Destination'      => array( 'ToAddresses' => array( $msg['to'] ) ),
						'Content'          => $content,
					)
				);
				$amz     = gmdate( 'Ymd\THis\Z', (int) $now );
				$hash    = hash( 'sha256', $body );
				$auth    = MorasDash_SigV4::authorization(
					'POST',
					$path,
					'',
					array(
						'host'         => $host,
						'content-type' => 'application/json',
					),
					$hash,
					$amz,
					$region,
					'ses',
					(string) ( $keys['ses_key_id'] ?? '' ),
					(string) ( $keys['ses_secret'] ?? '' )
				);
				return self::req(
					'POST',
					'https://' . $host . $path,
					array(
						'Authorization'        => $auth,
						'Content-Type'         => 'application/json',
						'X-Amz-Date'           => $amz,
						'X-Amz-Content-Sha256' => $hash,
					),
					$body,
					(bool) $atts
				);
		}
		return array( 'error' => 'This provider is not an API provider.' );
	}

	private static function req( $method, $url, array $headers, $body, $attachments ) {
		return array(
			'request'     => array(
				'method'  => $method,
				'url'     => $url,
				'headers' => $headers,
				'body'    => $body,
			),
			'attachments' => $attachments,
		);
	}

	/** Pure: a multipart/form-data body. $fields are name => value; $files are [ field, name, type, content ]. */
	public static function multipart( array $fields, array $files, $boundary ) {
		$out = '';
		foreach ( $fields as $k => $v ) {
			$out .= "--$boundary\r\nContent-Disposition: form-data; name=\"" . $k . "\"\r\n\r\n" . $v . "\r\n";
		}
		foreach ( $files as $f ) {
			$name = preg_replace( '/[\r\n"\\\\]+/', '_', (string) $f['name'] );
			$out .= "--$boundary\r\nContent-Disposition: form-data; name=\"" . $f['field'] . '"; filename="' . $name . "\"\r\n"
				. 'Content-Type: ' . ( $f['type'] ?? 'application/octet-stream' ) . "\r\n\r\n" . $f['content'] . "\r\n";
		}
		$out .= "--$boundary--\r\n";
		return array(
			'type' => 'multipart/form-data; boundary=' . $boundary,
			'body' => $out,
		);
	}

	/** Pure: whether a provider response means the email was accepted. Returns [ ok, error ]. */
	public static function parse( $provider, $status, $body ) {
		$data = json_decode( (string) $body, true );
		$data = is_array( $data ) ? $data : array();
		$ok   = false;
		switch ( $provider ) {
			case 'sendgrid':
				$ok = (int) $status === 202;
				break;
			case 'gmail':
				$ok = (int) $status === 200;
				break;
			case 'outlook':
				$ok = (int) $status === 202;
				break;
			case 'postmark':
				$ok = (int) $status === 200 && ( $data['ErrorCode'] ?? 1 ) === 0;
				break;
			case 'resend':
			case 'mailgun':
			case 'ses':
				$ok = (int) $status >= 200 && (int) $status < 300;
				break;
		}
		if ( $ok ) {
			return array( true, '' );
		}
		$msg = $data['errors'][0]['message'] ?? $data['Message'] ?? $data['message'] ?? $data['error']['message'] ?? '';
		$msg = is_string( $msg ) && $msg !== '' ? mb_substr( $msg, 0, 200 ) : 'HTTP ' . (int) $status;
		return array( false, $msg );
	}

	/* ---------- Settings ---------- */

	public static function config() {
		$c = get_option( self::OPTION_CONFIG, array() );
		$c = is_array( $c ) ? $c : array();
		return array_merge(
			array(
				'provider'       => 'wordpress',
				'from_email'     => '',
				'from_name'      => '',
				'smtp_host'      => '',
				'smtp_port'      => 587,
				'smtp_user'      => '',
				'smtp_secure'    => 'tls',
				'mailgun_domain' => '',
				'ses_region'     => '',
			),
			$c
		);
	}

	public static function keys() {
		$all = get_option( self::OPTION_KEYS, array() );
		$out = array();
		foreach ( self::SECRETS as $name ) {
			$out[ $name ] = is_array( $all ) && isset( $all[ $name ] ) ? MorasDash_Crypto::decrypt( $all[ $name ] ) : '';
		}
		return $out;
	}

	public static function save_settings( array $in ) {
		$provider = in_array( $in['provider'] ?? '', self::PROVIDERS, true ) ? $in['provider'] : 'WordPress';
		$secure   = in_array( $in['smtp_secure'] ?? '', array( 'tls', 'ssl', 'none' ), true ) ? $in['smtp_secure'] : 'tls';
		$port     = max( 1, min( 65535, (int) ( $in['smtp_port'] ?? 587 ) ) );
		$from     = sanitize_email( (string) ( $in['from_email'] ?? '' ) );
		update_option(
			self::OPTION_CONFIG,
			array(
				'provider'       => $provider,
				'from_email'     => $from,
				'from_name'      => mb_substr( trim( preg_replace( '/[\r\n"<>]+/', '', (string) ( $in['from_name'] ?? '' ) ) ), 0, 120 ),
				'smtp_host'      => mb_substr( trim( (string) ( $in['smtp_host'] ?? '' ) ), 0, 190 ),
				'smtp_port'      => $port,
				'smtp_user'      => mb_substr( trim( (string) ( $in['smtp_user'] ?? '' ) ), 0, 190 ),
				'smtp_secure'    => $secure,
				'mailgun_domain' => mb_substr( trim( (string) ( $in['mailgun_domain'] ?? '' ) ), 0, 190 ),
				'ses_region'     => mb_substr( trim( (string) ( $in['ses_region'] ?? '' ) ), 0, 40 ),
			),
			false
		);

		$all = get_option( self::OPTION_KEYS, array() );
		$all = is_array( $all ) ? $all : array();
		foreach ( self::SECRETS as $name ) {
			$v = trim( (string) ( $in[ $name ] ?? '' ) );
			if ( $v !== '' ) {
				$all[ $name ] = MorasDash_Crypto::encrypt( $v );
			}
		}
		update_option( self::OPTION_KEYS, $all, false );
	}

	/* ---------- Sending ---------- */

	/**
	 * Sends one email. $msg: to, subject, html, text, attachments (optional). Returns [ ok, error, attachments_sent ].
	 * $transport replaces the HTTP call in tests.
	 */
	public static function deliver( array $msg, $transport = null, $now = null ) {
		$cfg               = self::config();
		$msg               = array_merge( array( 'attachments' => array() ), $msg );
		$msg['from_email'] = $cfg['from_email'] !== '' ? $cfg['from_email'] : (string) get_option( 'admin_email' );
		$msg['from_name']  = $cfg['from_name'] !== '' ? $cfg['from_name'] : (string) get_bloginfo( 'name' );
		if ( ! is_email( $msg['to'] ) ) {
			return array( false, 'The recipient address is not valid.', false );
		}

		if ( in_array( $cfg['provider'], array( 'wordpress', 'smtp' ), true ) ) {
			return self::send_wp( $msg );
		}

		$keys = self::keys();
		if ( in_array( $cfg['provider'], array( 'gmail', 'outlook' ), true ) ) {
			list( $token, $terr ) = MorasDash_OAuth_Mail::access_token( $cfg['provider'] );
			if ( $token === null ) {
				return array( false, $terr, false );
			}
			$keys['access_token'] = $token;
		}
		$built = self::build( $cfg['provider'], $cfg, $keys, $msg, $now ?? time() );
		if ( isset( $built['error'] ) ) {
			return array( false, $built['error'], false );
		}
		$res              = is_callable( $transport ) ? call_user_func( $transport, $built['request'] ) : self::http( $built['request'] );
		list( $ok, $err ) = self::parse( $cfg['provider'], $res['status'], $res['body'] );
		return array( $ok, $err, $ok && $built['attachments'] );
	}

	private static function http( array $req ) {
		$res = wp_remote_request(
			$req['url'],
			array(
				'method'      => $req['method'],
				'headers'     => $req['headers'],
				'body'        => $req['body'],
				'timeout'     => 20,
				'redirection' => 0,
			)
		);
		if ( is_wp_error( $res ) ) {
			return array(
				'status' => 0,
				'body'   => $res->get_error_message(),
			);
		}
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $res ),
			'body'   => (string) wp_remote_retrieve_body( $res ),
		);
	}

	private static function send_wp( array $msg ) {
		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . self::address( $msg['from_email'], $msg['from_name'] ),
		);
		$files   = array();
		foreach ( $msg['attachments'] as $a ) {
			$path = trailingslashit( get_temp_dir() ) . 'morasdash-' . wp_generate_password( 12, false ) . '-' . sanitize_file_name( $a['name'] );
			if ( file_put_contents( $path, $a['content'] ) !== false ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				$files[] = $path;
			}
		}
		$ok = wp_mail( $msg['to'], $msg['subject'], $msg['html'], $headers, $files );
		foreach ( $files as $f ) {
			wp_delete_file( $f );
		}
		return array( (bool) $ok, $ok ? '' : 'WordPress could not send the email. Check your mail setup or the SMTP settings.', (bool) $files && $ok );
	}

	/** Configures PHPMailer for SMTP when that provider is chosen. */
	public function init() {
		add_action( 'phpmailer_init', array( __CLASS__, 'configure_smtp' ) );
	}

	public static function configure_smtp( $phpmailer ) {
		$cfg = self::config();
		if ( $cfg['provider'] !== 'smtp' || $cfg['smtp_host'] === '' ) {
			return;
		}
		$keys = self::keys();
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- these are PHPMailer's own property names.
		$phpmailer->isSMTP();
		$phpmailer->Host       = $cfg['smtp_host'];
		$phpmailer->Port       = (int) $cfg['smtp_port'];
		$phpmailer->SMTPSecure = $cfg['smtp_secure'] === 'none' ? '' : $cfg['smtp_secure'];
		$phpmailer->SMTPAuth   = $cfg['smtp_user'] !== '';
		$phpmailer->Username   = $cfg['smtp_user'];
		$phpmailer->Password   = $keys['smtp_password'];
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	}
}
