<?php
/**
 * HTML email templates for invoices and payment reminders.
 *
 * - Placeholders: {{name}} is replaced with the escaped value. {{#name}}...{{/name}} keeps the block only
 *   when that value is not empty, so a "pay now" button disappears when there is no payment link.
 * - Template HTML is cleaned with an allowlist (tags, attributes, safe URL schemes). Scripts, event handlers,
 *   javascript: and data: links, and CSS that loads URLs are removed. Pure functions, unit tested.
 * - The site can override any template. Reset returns to the built-in version.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

require_once __DIR__ . '/class-email-blocks.php';

class MorasDash_Email_Templates {

	const OPTION = 'morasdash_email_templates';

	/** Template type => label. */
	public static function types() {
		return array(
			'invoice_sent'            => 'Invoice sent',
			'receipt'                 => 'Payment received (receipt)',
			'reminder_before_3_days'  => 'Reminder: 3 days before due',
			'reminder_due_today'      => 'Reminder: due today',
			'reminder_overdue_3_days' => 'Reminder: 3 days overdue',
			'reminder_overdue_7_days' => 'Reminder: 7 days overdue',
		);
	}

	/** Placeholders every template can use. */
	public static function placeholders() {
		return array(
			'customer_name' => 'Customer name',
			'company_name'  => 'Your business name',
			'invoice_no'    => 'Invoice number',
			'amount'        => 'Amount with currency',
			'due_date'      => 'Due date',
			'payment_link'  => 'Payment link (block hidden when empty)',
			'description'   => 'Invoice description',
		);
	}

	/** Built-in templates: subject and HTML body. The HTML is generated from the default block lists. */
	public static function defaults() {
		$subjects = array(
			'invoice_sent'            => 'Invoice {{invoice_no}} from {{company_name}}',
			'receipt'                 => 'Payment received for invoice {{invoice_no}}',
			'reminder_before_3_days'  => 'Reminder: invoice {{invoice_no}} is due {{due_date}}',
			'reminder_due_today'      => 'Invoice {{invoice_no}} is due today',
			'reminder_overdue_3_days' => 'Invoice {{invoice_no}} is overdue',
			'reminder_overdue_7_days' => 'Invoice {{invoice_no}} is a week overdue',
		);
		$out      = array();
		foreach ( $subjects as $type => $subject ) {
			$out[ $type ] = array(
				'subject' => $subject,
				'html'    => MorasDash_Email_Blocks::html( MorasDash_Email_Blocks::defaults( $type ) ),
			);
		}
		return $out;
	}

	/** Saved block list for a type, or the built-in one. */
	public static function blocks( $type ) {
		$saved = get_option( self::OPTION, array() );
		if ( is_array( $saved ) && isset( $saved[ $type ]['blocks'] ) && is_array( $saved[ $type ]['blocks'] ) ) {
			return MorasDash_Email_Blocks::clean( $saved[ $type ]['blocks'] );
		}
		return MorasDash_Email_Blocks::defaults( $type );
	}

	/** Whether the type is edited with the block builder (true) or as raw HTML (false). */
	public static function uses_blocks( $type ) {
		$saved = get_option( self::OPTION, array() );
		return is_array( $saved ) && isset( $saved[ $type ]['blocks'] ) && is_array( $saved[ $type ]['blocks'] );
	}

	/** Stored overrides merged over the defaults. Returns [ subject, html ] for a type. */
	public static function get( $type ) {
		$def   = self::defaults();
		$base  = $def[ $type ] ?? $def['receipt'];
		$saved = get_option( self::OPTION, array() );
		if ( is_array( $saved ) && isset( $saved[ $type ] ) && is_array( $saved[ $type ] ) ) {
			$o = array_filter(
				array(
					'subject' => $saved[ $type ]['subject'] ?? null,
					'html'    => $saved[ $type ]['html'] ?? null,
				),
				'is_string'
			);
			return array_merge( $base, $o );
		}
		return $base;
	}

	/**
	 * Saves a template. Pass $blocks to save from the builder (the HTML is generated from them), or leave
	 * it null to save raw HTML (code mode), which turns the builder off for this type.
	 */
	public static function save( $type, $subject, $html, $blocks = null ) {
		if ( ! isset( self::defaults()[ $type ] ) ) {
			return false;
		}
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		if ( is_array( $blocks ) ) {
			$clean = MorasDash_Email_Blocks::clean( $blocks );
			$entry = array(
				'subject' => self::clean_subject( $subject ),
				'html'    => self::sanitize_html( MorasDash_Email_Blocks::html( $clean ) ),
				'blocks'  => $clean,
			);
		} else {
			$entry = array(
				'subject' => self::clean_subject( $subject ),
				'html'    => self::sanitize_html( $html ),
			);
		}
		$saved[ $type ] = $entry;
		return update_option( self::OPTION, $saved, false );
	}

	public static function reset( $type ) {
		$saved = get_option( self::OPTION, array() );
		if ( is_array( $saved ) && isset( $saved[ $type ] ) ) {
			unset( $saved[ $type ] );
			return update_option( self::OPTION, $saved, false );
		}
		return true;
	}

	/** Pure: renders a subject and HTML body from a template and values. */
	public static function render( array $tpl, array $vars ) {
		return array(
			'subject' => self::clean_subject( self::fill( $tpl['subject'], $vars, false ) ),
			'html'    => self::sanitize_html( self::fill( $tpl['html'], $vars, true ) ),
		);
	}

	/** Pure: placeholder replacement with conditional blocks. HTML values are escaped; subjects are plain. */
	public static function fill( $text, array $vars, $html ) {
		$text = preg_replace_callback(
			'/\{\{#(\w+)\}\}(.*?)\{\{\/\1\}\}/s',
			function ( $m ) use ( $vars ) {
				return trim( (string) ( $vars[ $m[1] ] ?? '' ) ) !== '' ? $m[2] : '';
			},
			(string) $text
		);
		return preg_replace_callback(
			'/\{\{(\w+)\}\}/',
			function ( $m ) use ( $vars, $html ) {
				$v = (string) ( $vars[ $m[1] ] ?? '' );
				return $html ? htmlspecialchars( $v, ENT_QUOTES, 'UTF-8' ) : $v;
			},
			$text
		);
	}

	/** Pure: a link value that is safe to put in an href, or ''. */
	public static function safe_url( $url ) {
		$u = trim( (string) $url );
		return preg_match( '#^https?://[^\s"<>]+$#i', $u ) ? $u : '';
	}

	/** Pure: a plain-text version of an HTML body for the text part of an email. */
	public static function to_text( $html ) {
		$t = preg_replace( '#<(br|/p|/div|/h[1-3]|/li|/tr)\b[^>]*>#i', "\n", (string) $html );
		$t = html_entity_decode( wp_strip_all_tags( $t ), ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( "/\n{3,}/", "\n\n", $t ) );
	}

	/** Pure: a subject line with no line breaks, which would let headers be injected. */
	public static function clean_subject( $s ) {
		return trim( mb_substr( preg_replace( '/[\r\n\t]+/', ' ', (string) $s ), 0, 255 ) );
	}

	const ALLOWED_TAGS = array(
		'p',
		'br',
		'strong',
		'b',
		'em',
		'i',
		'u',
		'small',
		'span',
		'div',
		'a',
		'h1',
		'h2',
		'h3',
		'ul',
		'ol',
		'li',
		'table',
		'thead',
		'tbody',
		'tr',
		'td',
		'th',
		'img',
		'hr',
		'blockquote',
	);

	/** Pure: attributes allowed per tag. Everything else is dropped. */
	const ALLOWED_ATTRS = array(
		'a'     => array( 'href', 'title', 'style' ),
		'img'   => array( 'src', 'alt', 'width', 'height', 'style' ),
		'td'    => array( 'colspan', 'rowspan', 'width', 'align', 'valign', 'style' ),
		'th'    => array( 'colspan', 'rowspan', 'width', 'align', 'valign', 'style' ),
		'table' => array( 'width', 'cellpadding', 'cellspacing', 'border', 'align', 'style' ),
	);

	/** Pure: cleans email HTML to the allowlist. Returns clean HTML. */
	public static function sanitize_html( $html ) {
		$h = (string) $html;
		// Remove whole elements whose content must never be shown or run.
		$h = preg_replace( '#<!--.*?-->#s', '', $h );
		$h = preg_replace( '#<(script|style|iframe|object|embed|form|svg|math|noscript|template|head|title|textarea|select|button|input|meta|link|base|frame|frameset)\b[^>]*>.*?</\1\s*>#is', '', $h );
		$h = preg_replace( '#<(script|style|iframe|object|embed|form|svg|math|noscript|template|head|meta|link|base|input|frame)\b[^>]*/?>#is', '', $h );

		return preg_replace_callback(
			'#<(/?)([a-zA-Z][a-zA-Z0-9]*)\b([^>]*)>#s',
			function ( $m ) {
				$closing = $m[1] === '/';
				$tag     = strtolower( $m[2] );
				if ( ! in_array( $tag, self::ALLOWED_TAGS, true ) ) {
					return '';
				}
				if ( $closing ) {
					return '</' . $tag . '>';
				}
				$attrs = '';
				// style is allowed on every tag; self::safe_attr removes CSS that loads URLs or runs code.
				$allow = array_merge( self::ALLOWED_ATTRS[ $tag ] ?? array(), array( 'style' ) );
				if ( preg_match_all( '/([a-zA-Z][a-zA-Z0-9\-:]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/', $m[3], $am, PREG_SET_ORDER ) ) {
					foreach ( $am as $a ) {
						$name = strtolower( $a[1] );
						$val  = $a[2] !== '' ? $a[2] : ( $a[3] ?? $a[4] ?? '' );
						if ( ! in_array( $name, $allow, true ) ) {
							continue;
						}
						if ( ! self::safe_attr( $tag, $name, $val ) ) {
							continue;
						}
						$attrs .= ' ' . $name . '="' . htmlspecialchars( $val, ENT_QUOTES, 'UTF-8' ) . '"';
					}
				}
				$self = in_array( $tag, array( 'br', 'img', 'hr' ), true ) ? ' /' : '';
				return '<' . $tag . $attrs . $self . '>';
			},
			$h
		);
	}

	/** Pure: whether one attribute value is safe. Links must be http, https or mailto. */
	public static function safe_attr( $tag, $name, $value ) {
		// Browsers ignore spaces and control characters inside a scheme, so remove them before checking.
		$norm = strtolower( preg_replace( '/[\x00-\x20]+/', '', (string) $value ) );
		if ( $name === 'href' ) {
			return (bool) preg_match( '#^(https?:|mailto:|\#|/[^/]|[^:]*$)#', $norm ) && strpos( $norm, 'javascript:' ) === false;
		}
		if ( $name === 'src' ) {
			return (bool) preg_match( '#^https://#', $norm );
		}
		if ( $name === 'style' ) {
			return ! preg_match( '/(url\(|expression\(|javascript:|behavior|@import|-moz-binding)/', $norm );
		}
		return true;
	}
}
