<?php
/**
 * Block-based email builder. A template is a list of blocks. Each block renders to HTML with table layout,
 * so it works in most mail clients. Text is plain text (no raw HTML is stored), so the builder cannot
 * introduce markup. Placeholders such as {{customer_name}} are filled and escaped when the email is sent.
 * Pure functions, unit tested.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

require_once __DIR__ . '/class-email-templates.php';

class MorasDash_Email_Blocks {

	const MAX_BLOCKS = 40;
	const TYPES      = array( 'heading', 'text', 'button', 'details', 'image', 'divider', 'spacer' );
	const ACCENT     = '#1F6FEB';
	const INK        = '#1f2933';
	const MUTED      = '#6b7280';
	const LINE       = '#e5e7eb';

	/** Pure: keeps only valid blocks, with lengths and URLs limited. Returns a list of blocks. */
	public static function clean( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( array_slice( $raw, 0, self::MAX_BLOCKS ) as $b ) {
			if ( ! is_array( $b ) || ! in_array( $b['type'] ?? '', self::TYPES, true ) ) {
				continue;
			}
			$c    = array( 'type' => $b['type'] );
			$only = trim( (string) ( $b['only_if'] ?? '' ) );
			if ( $only !== '' && preg_match( '/^\w{1,40}$/', $only ) ) {
				$c['only_if'] = $only;
			}
			switch ( $b['type'] ) {
				case 'heading':
					$c['level'] = in_array( (int) ( $b['level'] ?? 2 ), array( 1, 2, 3 ), true ) ? (int) $b['level'] : 2;
					$c['text']  = self::text( $b['text'] ?? '', 200 );
					break;
				case 'text':
					$c['text'] = self::text( $b['text'] ?? '', 2000 );
					break;
				case 'button':
					$c['label'] = self::text( $b['label'] ?? '', 60 );
					$c['url']   = self::url( $b['url'] ?? '', false );
					break;
				case 'details':
					$rows = array();
					foreach ( array_slice( is_array( $b['rows'] ?? null ) ? $b['rows'] : array(), 0, 20 ) as $r ) {
						if ( is_array( $r ) ) {
							$rows[] = array(
								'label' => self::text( $r['label'] ?? '', 80 ),
								'value' => self::text( $r['value'] ?? '', 200 ),
							);
						}
					}
					$c['rows'] = $rows;
					break;
				case 'image':
					$c['src']   = self::url( $b['src'] ?? '', true );
					$c['alt']   = self::text( $b['alt'] ?? '', 150 );
					$c['width'] = max( 40, min( 600, (int) ( $b['width'] ?? 200 ) ) );
					break;
				case 'spacer':
					$c['height'] = max( 4, min( 120, (int) ( $b['height'] ?? 16 ) ) );
					break;
			}
			$out[] = $c;
		}
		return $out;
	}

	/** Pure: plain text, control characters removed, length limited. */
	private static function text( $v, $max ) {
		$t = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', (string) $v );
		return mb_substr( str_replace( "\r", '', trim( (string) $t ) ), 0, $max );
	}

	/** Pure: a URL, a placeholder such as {{payment_link}}, or ''. Images must be https. */
	private static function url( $v, $https_only ) {
		$u = trim( (string) $v );
		if ( preg_match( '/^\{\{\w+\}\}$/', $u ) && ! $https_only ) {
			return $u;
		}
		if ( $https_only ) {
			return preg_match( '#^https://[^\s"<>]+$#i', $u ) ? $u : '';
		}
		return MorasDash_Email_Templates::safe_url( $u );
	}

	/** Pure: fills placeholders in the blocks' HTML, escaping every value. */
	public static function render( array $blocks, array $vars = array() ) {
		return MorasDash_Email_Templates::fill( self::html( $blocks ), $vars, true );
	}

	/** Pure: the blocks as HTML with placeholders left in place (for storing and previewing). */
	public static function html( array $blocks ) {
		$body = '';
		foreach ( self::clean( $blocks ) as $b ) {
			$html = self::block( $b );
			if ( isset( $b['only_if'] ) ) {
				$html = '{{#' . $b['only_if'] . '}}' . $html . '{{/' . $b['only_if'] . '}}';
			}
			$body .= $html;
		}
		$wrapped = '<table width="100%" cellpadding="0" cellspacing="0" style="font-family:Arial,Helvetica,sans-serif;color:' . self::INK . ';font-size:15px;line-height:1.5"><tr><td style="padding:24px">' . $body . '</td></tr></table>';
		return $wrapped;
	}

	/** Pure: one block as HTML (literal text escaped, placeholders left for fill()). */
	public static function block( array $b ) {
		$e = function ( $s ) {
			return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
		};
		switch ( $b['type'] ?? '' ) {
			case 'heading':
				$n    = (int) ( $b['level'] ?? 2 );
				$size = array(
					1 => 26,
					2 => 20,
					3 => 17,
				)[ $n ];
				return '<h' . $n . ' style="margin:0 0 12px;font-size:' . $size . 'px;color:' . self::INK . '">' . $e( $b['text'] ?? '' ) . '</h' . $n . '>';
			case 'text':
				$paras = preg_split( '/\n\s*\n/', (string) ( $b['text'] ?? '' ) );
				$out   = '';
				foreach ( $paras as $p ) {
					if ( trim( $p ) === '' ) {
						continue;
					}
					$out .= '<p style="margin:0 0 12px">' . str_replace( "\n", '<br />', $e( trim( $p ) ) ) . '</p>';
				}
				return $out;
			case 'button':
				$href = (string) ( $b['url'] ?? '' );
				return '<p style="margin:20px 0"><a href="' . $e( $href ) . '" style="background:' . self::ACCENT . ';color:#ffffff;padding:12px 20px;border-radius:6px;text-decoration:none;display:inline-block">' . $e( $b['label'] ?? '' ) . '</a></p>';
			case 'details':
				$rows = '';
				foreach ( $b['rows'] ?? array() as $r ) {
					$rows .= '<tr><td style="color:' . self::MUTED . ';padding:8px 0;border-bottom:1px solid ' . self::LINE . '">' . $e( $r['label'] ) . '</td>'
						. '<td style="text-align:right;padding:8px 0;border-bottom:1px solid ' . self::LINE . '">' . $e( $r['value'] ) . '</td></tr>';
				}
				return '<table width="100%" cellpadding="0" cellspacing="0" style="margin:12px 0">' . $rows . '</table>';
			case 'image':
				if ( empty( $b['src'] ) ) {
					return '';
				}
				return '<p style="margin:12px 0"><img src="' . $e( $b['src'] ) . '" alt="' . $e( $b['alt'] ?? '' ) . '" width="' . (int) $b['width'] . '" style="max-width:100%;height:auto;display:block" /></p>';
			case 'divider':
				return '<hr style="border:0;border-top:1px solid ' . self::LINE . ';margin:20px 0" />';
			case 'spacer':
				$h = (int) $b['height'];
				return '<div style="height:' . $h . 'px;line-height:' . $h . 'px">&nbsp;</div>';
		}
		return '';
	}

	/** Built-in block lists for each template type. The builder starts from these. */
	public static function defaults( $type ) {
		$hi  = array(
			'type' => 'text',
			'text' => 'Hello {{customer_name}},',
		);
		$pay = array(
			'type'    => 'button',
			'label'   => 'Pay {{amount}} now',
			'url'     => '{{payment_link}}',
			'only_if' => 'payment_link',
		);
		$end = array(
			'type' => 'text',
			'text' => "Thank you,\n{{company_name}}",
		);
		$due = array(
			'type' => 'details',
			'rows' => array(
				array(
					'label' => 'Invoice',
					'value' => '{{invoice_no}}',
				),
				array(
					'label' => 'Amount',
					'value' => '{{amount}}',
				),
				array(
					'label' => 'Due date',
					'value' => '{{due_date}}',
				),
			),
		);
		switch ( $type ) {
			case 'invoice_sent':
				return array(
					$hi,
					array(
						'type' => 'text',
						'text' => 'Please find your invoice below. The PDF is attached.',
					),
					$due,
					$pay,
					$end,
				);
			case 'receipt':
				return array(
					$hi,
					array(
						'type' => 'text',
						'text' => 'We have received your payment of {{amount}} for invoice {{invoice_no}}. Thank you.',
					),
					$end,
				);
			case 'reminder_before_3_days':
				return array(
					$hi,
					array(
						'type' => 'text',
						'text' => 'This is a reminder that invoice {{invoice_no}} for {{amount}} is due on {{due_date}}.',
					),
					$due,
					$pay,
					$end,
				);
			case 'reminder_due_today':
				return array(
					$hi,
					array(
						'type' => 'text',
						'text' => 'Invoice {{invoice_no}} for {{amount}} is due today.',
					),
					$pay,
					$end,
				);
			case 'reminder_overdue_3_days':
				return array(
					$hi,
					array(
						'type' => 'text',
						'text' => 'Invoice {{invoice_no}} for {{amount}} was due on {{due_date}} and is still unpaid.',
					),
					$pay,
					$end,
				);
			case 'reminder_overdue_7_days':
				return array(
					$hi,
					array(
						'type' => 'text',
						'text' => 'Invoice {{invoice_no}} for {{amount}} was due on {{due_date}}. Please pay as soon as you can.',
					),
					$pay,
					$end,
				);
		}
		return array( $hi, $end );
	}
}
