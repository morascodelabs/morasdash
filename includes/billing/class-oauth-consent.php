<?php
/**
 * The wording a site owner must accept before connecting Gmail or Outlook, and the record that they did.
 * Plain, specific, and matched to what the code really does: send-only permission, tokens stored on this site,
 * nothing sent to Morascode. Bump VERSION when the wording changes so owners are asked again.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

class MorasDash_OAuth_Consent {

	const VERSION = 1;
	const OPTION  = 'morasdash_oauth_consent';

	/** Pure: what the screen shows. Returns array( title, points[], policy_label, policy_url, checkbox ). */
	public static function text( $provider ) {
		if ( $provider === 'gmail' ) {
			return array(
				'title'        => __( 'Before you connect Google (Gmail)', 'morasdash' ),
				'points'       => array(
					__( 'MorasDash will send your invoices and payment reminders from your Gmail address, using Google\'s Gmail API.', 'morasdash' ),
					__( 'It asks for one permission only: to send email on your behalf. It cannot read, search, list or delete your email, and it cannot see your contacts.', 'morasdash' ),
					__( 'For each email you send from MorasDash, the recipient, subject, message and any attached invoice PDF are passed to Google so it can deliver the message.', 'morasdash' ),
					__( 'You use your own Google client ID and secret. Your sign-in tokens are stored encrypted in this site\'s database. Nothing is sent to Morascode or any other third party.', 'morasdash' ),
					__( 'You can disconnect at any time here, which deletes the tokens from this site. You can also remove access at myaccount.google.com/permissions.', 'morasdash' ),
					__( 'MorasDash\'s use of information received from Google APIs adheres to the Google API Services User Data Policy, including the Limited Use requirements.', 'morasdash' ),
					__( 'You are responsible for having the right to email your customers.', 'morasdash' ),
				),
				'policy_label' => __( 'Google Privacy Policy', 'morasdash' ),
				'policy_url'   => 'https://policies.google.com/privacy',
				'checkbox'     => __( 'I understand, and I agree to send my invoice emails through my Google account.', 'morasdash' ),
			);
		}
		return array(
			'title'        => __( 'Before you connect Microsoft (Outlook)', 'morasdash' ),
			'points'       => array(
				__( 'MorasDash will send your invoices and payment reminders from your Outlook or Microsoft 365 address, using the Microsoft Graph API.', 'morasdash' ),
				__( 'It asks to send email on your behalf, and to stay signed in so it can send later without asking you again. It cannot read, search, list or delete your email, and it cannot see your contacts.', 'morasdash' ),
				__( 'For each email you send from MorasDash, the recipient, subject, message and any attached invoice PDF are passed to Microsoft so it can deliver the message.', 'morasdash' ),
				__( 'You use your own Microsoft app client ID and secret. Your sign-in tokens are stored encrypted in this site\'s database. Nothing is sent to Morascode or any other third party.', 'morasdash' ),
				__( 'You can disconnect at any time here, which deletes the tokens from this site. You can also remove access at account.microsoft.com/privacy/app-access.', 'morasdash' ),
				__( 'You are responsible for having the right to email your customers.', 'morasdash' ),
			),
			'policy_label' => __( 'Microsoft Privacy Statement', 'morasdash' ),
			'policy_url'   => 'https://privacy.microsoft.com/privacystatement',
			'checkbox'     => __( 'I understand, and I agree to send my invoice emails through my Microsoft account.', 'morasdash' ),
		);
	}

	/** Pure: has this provider been agreed to at the current wording version? */
	public static function agreed( $record, $provider ) {
		return is_array( $record ) && isset( $record[ $provider ]['v'] ) && (int) $record[ $provider ]['v'] === self::VERSION;
	}

	public static function has( $provider ) {
		return self::agreed( get_option( self::OPTION, array() ), $provider );
	}

	public static function record( $provider ) {
		$all              = get_option( self::OPTION, array() );
		$all              = is_array( $all ) ? $all : array();
		$all[ $provider ] = array(
			'v' => self::VERSION,
			'user' => get_current_user_id(),
			'at' => time(),
		);
		update_option( self::OPTION, $all, false );
	}

	public static function clear( $provider ) {
		$all = get_option( self::OPTION, array() );
		if ( is_array( $all ) && isset( $all[ $provider ] ) ) {
			unset( $all[ $provider ] );
			update_option( self::OPTION, $all, false );
		}
	}
}
