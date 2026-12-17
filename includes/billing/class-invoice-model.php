<?php
/**
 * Invoice rules: line items, totals with GST, and invoice template validation.
 * Amounts are integer minor units (paise, cents). Pure functions, unit tested.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/payments/class-gst.php';
require_once dirname( __DIR__ ) . '/payments/class-gst-states.php';

class MorasDash_Invoice_Model {

	const MAX_ITEMS        = 50;
	const MAX_QTY          = 100000;
	const MAX_AMOUNT_MINOR = 100000000000000;
	const DEFAULT_ACCENT   = '#1F6FEB';
	const GSTIN_PATTERN    = '/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/';
	const UPI_PATTERN      = '/^[A-Za-z0-9.\-_]{2,256}@[A-Za-z][A-Za-z0-9]{1,63}$/';
	const BOTTOM_SECTIONS  = array( 'payment', 'notes', 'terms', 'custom' ); // sections after the totals
	const DEFAULT_BOTTOM   = array( 'payment', 'notes', 'terms' );
	const ARN_PATTERN      = '/^[A-Z0-9]{8,20}$/'; // LUT acknowledgement (ARN) from the GST portal
	// Rule 46 endorsements printed on export invoices, by GSTR-1 export type.
	const EXPORT_ENDORSEMENT = array(
		// Verbatim CGST Rule 46 proviso wording, which also covers SEZ supplies.
		'WOPAY' => 'SUPPLY MEANT FOR EXPORT/SUPPLY TO SEZ UNIT OR SEZ DEVELOPER FOR AUTHORISED OPERATIONS UNDER BOND OR LETTER OF UNDERTAKING WITHOUT PAYMENT OF INTEGRATED TAX',
		'WPAY'  => 'SUPPLY MEANT FOR EXPORT/SUPPLY TO SEZ UNIT OR SEZ DEVELOPER FOR AUTHORISED OPERATIONS ON PAYMENT OF INTEGRATED TAX',
	);

	/** Pure: "1234", "1234.5" or "1234.50" (major units) to integer minor units, or null. */
	public static function parse_amount( $text ) {
		$t = trim( (string) $text );
		if ( ! preg_match( '/^(\d{1,12})(?:\.(\d{1,2}))?$/', $t, $m ) ) {
			return null;
		}
		$frac  = isset( $m[2] ) ? str_pad( $m[2], 2, '0' ) : '00';
		$minor = (int) $m[1] * 100 + (int) $frac;
		return $minor <= self::MAX_AMOUNT_MINOR ? $minor : null;
	}

	/** Pure: an HSN/SAC code: 4, 6 or 8 digits, at least $min digits, not starting with 00. */
	public static function hsn_ok( $code, $min = 4 ) {
		$code = (string) $code;
		return (bool) preg_match( '/^\d{4,8}$/', $code ) && strlen( $code ) % 2 === 0 && strlen( $code ) >= (int) $min && substr( $code, 0, 2 ) !== '00';
	}

	/**
	 * Pure: e-invoice reference fields. The IRN (64 hex characters) comes from the government IRP portal;
	 * this plugin stores and prints it but does not generate it. Returns [ ok, data | error ].
	 */
	public static function irn_input( array $in ) {
		$irn = strtolower( trim( (string) ( $in['irn'] ?? '' ) ) );
		if ( $irn === '' ) {
			return array(
				'ok'   => true,
				'data' => array(
					'irn'          => '',
					'irn_ack_no'   => '',
					'irn_ack_date' => '',
					'irn_qr'       => '',
				),
			);
		}
		if ( ! preg_match( '/^[0-9a-f]{64}$/', $irn ) ) {
			return array(
				'ok'    => false,
				'error' => 'The IRN must be 64 letters and digits, exactly as shown on the IRP portal.',
			);
		}
		// The signed QR code text from the IRP (a long token). It is printed as the e-invoice QR.
		$qr = preg_replace( '/\s+/', '', (string) ( $in['irn_qr'] ?? '' ) );
		if ( strlen( $qr ) > 1400 || ( $qr !== '' && ! preg_match( '/^[A-Za-z0-9._\-+\/=]+$/', $qr ) ) ) {
			return array(
				'ok'    => false,
				'error' => 'The signed QR should be the text from the IRP response (SignedQRCode), up to 1,400 characters.',
			);
		}
		$ack = trim( (string) ( $in['irn_ack_no'] ?? '' ) );
		if ( $ack !== '' && ! preg_match( '/^\d{1,20}$/', $ack ) ) {
			return array(
				'ok'    => false,
				'error' => 'The acknowledgement number should contain digits only.',
			);
		}
		return array(
			'ok'   => true,
			'data' => array(
				'irn'          => $irn,
				'irn_ack_no'   => $ack,
				'irn_ack_date' => mb_substr( trim( (string) ( $in['irn_ack_date'] ?? '' ) ), 0, 30 ),
				'irn_qr'       => $qr,
			),
		);
	}

	// E-invoicing turnover bands (aggregate annual turnover). Above Rs 5 crore, B2B and export invoices
	// need an IRN from the IRP; above Rs 10 crore they must be reported within 30 days of the invoice date.
	const AATO_BANDS = array( '', 'upto5', '5to10', 'above10' );

	/**
	 * Pure: e-invoice reminder for an invoice. '' when none is needed, 'missing' when a B2B or export
	 * invoice has no IRN, 'late' when the 30-day reporting limit (turnover above Rs 10 crore) is near.
	 */
	public static function irn_status( array $inv, $tpl, $now ) {
		$band = (string) ( $tpl['aato'] ?? '' );
		if ( ! in_array( $band, array( '5to10', 'above10' ), true ) || ! empty( $inv['irn'] ) || (int) ( $inv['cancelled_at'] ?? 0 ) > 0 ) {
			return '';
		}
		if ( trim( (string) ( $inv['customer_gstin'] ?? '' ) ) === '' && empty( $inv['export_type'] ) ) {
			return ''; // B2C invoices are outside e-invoicing
		}
		return ( $band === 'above10' && (int) $now - (int) $inv['created_at'] > 25 * 86400 ) ? 'late' : 'missing';
	}

	/**
	 * Pure: parses item lines "description | quantity | rate | gst% | hsn" (the last two optional).
	 * Returns null when there are no lines, otherwise [ok, data | error]. Each item:
	 * [ description, qty, rate (minor units), gst (float or null = template default), hsn (string) ].
	 */
	public static function parse_items( $text, $min_digits = 4 ) {
		$lines = array_values( array_filter( array_map( 'trim', preg_split( '/\R/', (string) $text ) ), 'strlen' ) );
		if ( ! $lines ) {
			return null;
		}
		if ( count( $lines ) > self::MAX_ITEMS ) {
			return array(
				'ok'    => false,
				'error' => 'An invoice can have up to ' . self::MAX_ITEMS . ' line items.',
			);
		}
		$items = array();
		foreach ( $lines as $i => $line ) {
			$n     = $i + 1;
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( count( $parts ) < 3 || count( $parts ) > 5 ) {
				return array(
					'ok'    => false,
					'error' => "Line $n must read: description | quantity | rate, with optional | GST % | HSN/SAC",
				);
			}
			$desc = $parts[0];
			if ( $desc === '' || mb_strlen( $desc ) > 200 ) {
				return array(
					'ok'    => false,
					'error' => "Line $n: the description is required (up to 200 characters).",
				);
			}
			// Quantity with up to 3 decimals and an optional unit: "2", "2.5 hrs", "1.25 kg".
			if ( ! preg_match( '/^(\d{1,6}(?:\.\d{1,3})?)\s*([A-Za-z]{1,8})?$/', $parts[1], $qm ) || (float) $qm[1] <= 0 || (float) $qm[1] > self::MAX_QTY ) {
				return array(
					'ok'    => false,
					'error' => "Line $n: the quantity must be a number above 0 and up to " . self::MAX_QTY . ', with an optional unit, such as 2, 2.5 hrs or 1.25 kg.',
				);
			}
			$qty  = strpos( $qm[1], '.' ) !== false ? (float) $qm[1] : (int) $qm[1];
			$unit = strtoupper( $qm[2] ?? '' );
			$rate = self::parse_amount( $parts[2] );
			if ( $rate === null || $rate < 1 ) {
				return array(
					'ok'    => false,
					'error' => "Line $n: enter a rate above zero.",
				);
			}
			$gst = null;
			if ( isset( $parts[3] ) && $parts[3] !== '' ) {
				if ( ! preg_match( '/^\d{1,2}(\.\d{1,2})?$/', $parts[3] ) || (float) $parts[3] > 40 ) {
					return array(
						'ok'    => false,
						'error' => "Line $n: the GST % must be from 0 to 40.",
					);
				}
				$gst = (float) $parts[3];
			}
			$hsn = $parts[4] ?? '';
			if ( $hsn !== '' && ! self::hsn_ok( $hsn, $min_digits ) ) {
				return array(
					'ok'    => false,
					'error' => "Line $n: the HSN/SAC code must be 4, 6 or 8 digits, at least $min_digits long, and not start with 00.",
				);
			}
			$items[] = array(
				'description' => $desc,
				'qty'         => $qty,
				'unit'        => $unit,
				'rate'        => $rate,
				'gst'         => $gst,
				'hsn'         => $hsn,
			);
		}
		return array(
			'ok'   => true,
			'data' => $items,
		);
	}

	/**
	 * Pure: totals for line items. Each item uses its own GST rate, or the default (template) rate when it has none.
	 * A buyer in another state pays IGST, otherwise CGST and SGST (each half the rate). "groups" gives the tax
	 * summary per rate, which is what an Indian GST invoice shows.
	 */
	public static function totals( array $items, $rate, $inter_state, $zero_rated = false ) {
		$lines    = array();
		$subtotal = 0;
		$sum      = array(
			'cgst' => 0,
			'sgst' => 0,
			'igst' => 0,
		);
		$groups   = array();
		$default  = (float) $rate;
		foreach ( $items as $it ) {
			$amount    = self::line_amount( $it );
			$lines[]   = $amount;
			$subtotal += $amount;
			$r         = isset( $it['gst'] ) && $it['gst'] !== null ? (float) $it['gst'] : $default;
			if ( $r <= 0 || $zero_rated ) { // an export under LUT carries no tax
				continue;
			}
			$t = MorasDash_GST::breakdown( $amount, $r, (bool) $inter_state );
			foreach ( array( 'cgst', 'sgst', 'igst' ) as $k ) {
				$sum[ $k ] += $t[ $k ];
			}
			$key = number_format( $r, 2, '.', '' );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'rate'    => $r,
					'cgst'    => 0,
					'sgst'    => 0,
					'igst'    => 0,
					'taxable' => 0,
				);
			}
			$groups[ $key ]['taxable'] += $amount;
			foreach ( array( 'cgst', 'sgst', 'igst' ) as $k ) {
				$groups[ $key ][ $k ] += $t[ $k ];
			}
		}
		ksort( $groups );
		$tax = $sum['cgst'] + $sum['sgst'] + $sum['igst'];
		return array(
			'lines'    => $lines,
			'subtotal' => $subtotal,
			'rate'     => $default,
			'cgst'     => $sum['cgst'],
			'sgst'     => $sum['sgst'],
			'igst'     => $sum['igst'],
			'tax'      => $tax,
			'total'    => $subtotal + $tax,
			'groups'   => array_values( $groups ),
		);
	}

	/** Pure: the amount in words in Indian style (lakh, crore), such as "Rupees One Lakh Only". */
	public static function amount_in_words( $minor, $currency = 'INR' ) {
		$minor = max( 0, (int) $minor );
		$major = intdiv( $minor, 100 );
		$paise = $minor % 100;
		// [ main singular, main plural, minor singular, minor plural ]
		$names = array(
			'INR' => array( 'Rupee', 'Rupees', 'Paise', 'Paise' ),
			'USD' => array( 'Dollar', 'Dollars', 'Cent', 'Cents' ),
			'EUR' => array( 'Euro', 'Euros', 'Cent', 'Cents' ),
			'GBP' => array( 'Pound', 'Pounds', 'Penny', 'Pence' ),
			'SGD' => array( 'Dollar', 'Dollars', 'Cent', 'Cents' ),
			'AUD' => array( 'Dollar', 'Dollars', 'Cent', 'Cents' ),
			'CAD' => array( 'Dollar', 'Dollars', 'Cent', 'Cents' ),
			'NZD' => array( 'Dollar', 'Dollars', 'Cent', 'Cents' ),
			'AED' => array( 'Dirham', 'Dirhams', 'Fils', 'Fils' ),
		);
		$cur   = strtoupper( (string) $currency );
		$n     = $names[ $cur ] ?? array( $cur, $cur, 'Minor units', 'Minor units' );
		$unit  = $major === 1 ? $n[0] : $n[1];
		$words = self::int_words( $major );
		// Indian invoices put the unit first ("Rupees Ten Only"); other currencies read as English ("Ten Dollars").
		$out = $cur === 'INR' ? $unit . ' ' . $words : $words . ' ' . $unit;
		if ( $paise > 0 ) {
			$out .= ' and ' . self::int_words( $paise ) . ' ' . ( $paise === 1 ? $n[2] : $n[3] );
		}
		return $out . ' Only';
	}

	private static function int_words( $n ) {
		$n = (int) $n;
		if ( $n === 0 ) {
			return 'Zero';
		}
		$crore = intdiv( $n, 10000000 );
		$lakh  = intdiv( $n % 10000000, 100000 );
		$thou  = intdiv( $n % 100000, 1000 );
		$rest  = $n % 1000;
		$parts = array();
		if ( $crore ) {
			$parts[] = self::int_words( $crore ) . ' Crore';
		}
		if ( $lakh ) {
			$parts[] = self::below_1000( $lakh ) . ' Lakh';
		}
		if ( $thou ) {
			$parts[] = self::below_1000( $thou ) . ' Thousand';
		}
		if ( $rest ) {
			$parts[] = self::below_1000( $rest );
		}
		return implode( ' ', $parts );
	}

	private static function below_1000( $n ) {
		$ones = array( '', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen' );
		$tens = array( '', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety' );
		$h    = intdiv( $n, 100 );
		$t    = $n % 100;
		$out  = array();
		if ( $h ) {
			$out[] = $ones[ $h ] . ' Hundred';
		}
		if ( $t ) {
			$out[] = $t < 20 ? $ones[ $t ] : trim( $tens[ intdiv( $t, 10 ) ] . ' ' . $ones[ $t % 10 ] );
		}
		return implode( ' ', $out );
	}

	/** Pure: a line's amount in minor units: quantity (may have decimals) times rate, rounded. */
	public static function line_amount( array $it ) {
		return (int) round( (float) ( $it['qty'] ?? 1 ) * (int) ( $it['rate'] ?? 0 ) );
	}

	/** Pure: "2.5 HRS", "3", "1.25 KGS" for a line. */
	public static function qty_label( array $it ) {
		$q = rtrim( rtrim( number_format( (float) ( $it['qty'] ?? 1 ), 3, '.', '' ), '0' ), '.' );
		return trim( $q . ' ' . (string) ( $it['unit'] ?? '' ) );
	}

	/** Pure: the round-off that brings a total to the nearest rupee (minor units, may be negative). */
	public static function round_off_for( $total ) {
		return (int) ( round( (int) $total / 100 ) * 100 ) - (int) $total;
	}

	/**
	 * Pure: totals for a stored invoice (or quote) row, matching what was charged when it was made. No GST
	 * is recomputed on an invoice that charged none (export under LUT, composition, unregistered seller).
	 */
	public static function invoice_totals( array $inv, array $items ) {
		$zero              = ( $inv['export_type'] ?? '' ) === 'WOPAY' || ( isset( $inv['tax'] ) && (int) $inv['tax'] === 0 );
		$t                 = self::totals( $items, (float) ( $inv['tax_rate'] ?? 0 ), ! empty( $inv['inter_state'] ), $zero );
		$t['round_off']    = (int) ( $inv['round_off'] ?? 0 );
		$t['reverse']      = ! empty( $inv['reverse_charge'] );
		$t['total']        = ( $t['reverse'] ? $t['subtotal'] : $t['total'] ) + $t['round_off']; // reverse charge: GST is paid by the buyer
		return $t;
	}

	/** Pure: the Indian financial year (its starting year, 2026 for 2026-27) of a timestamp, in IST. */
	public static function fy_of( $ts ) {
		$t = (int) $ts + 19800;
		$y = (int) gmdate( 'Y', $t );
		return (int) gmdate( 'n', $t ) >= 4 ? $y : $y - 1;
	}

	/** Pure: true when the template has an LUT for the financial year that $ts falls in. */
	public static function lut_valid( $tpl, $ts ) {
		return is_array( $tpl ) && ! empty( $tpl['lut_arn'] ) && (int) ( $tpl['lut_fy'] ?? 0 ) === self::fy_of( $ts );
	}

	/**
	 * Pure: how an invoice to $state is reported. '' for a sale within India (or by an unregistered
	 * seller). For a buyer outside India: 'WOPAY' (zero-rated under LUT, no IGST) or 'WPAY' (IGST paid).
	 * $mode is 'auto' (LUT when the template has one for this year), 'lut' or 'igst'.
	 * Returns [ok, data => type | error].
	 */
	public static function export_type( $state, $tpl, $ts, $mode = 'auto' ) {
		$ok = function ( $type ) {
			return array(
				'ok'   => true,
				'data' => $type,
			);
		};
		if ( MorasDash_GST_States::code( $state ) !== MorasDash_GST_States::OUTSIDE_INDIA || empty( $tpl['gstin'] ) || ! empty( $tpl['composition'] ) ) {
			return $ok( '' );
		}
		$lut = self::lut_valid( $tpl, $ts );
		if ( $mode === 'igst' ) {
			return $ok( 'WPAY' );
		}
		if ( $mode === 'lut' && ! $lut ) {
			return self::err( 'To export without IGST, add your Letter of Undertaking (ARN) for financial year ' . self::fy_label( self::fy_of( $ts ) ) . ' to the invoice template, or choose "With IGST".' );
		}
		return $ok( $lut ? 'WOPAY' : 'WPAY' );
	}

	/** Pure: "2026-27" for 2026. */
	public static function fy_label( $start_year ) {
		return (int) $start_year . '-' . substr( (string) ( (int) $start_year + 1 ), -2 );
	}

	/** Pure: true when the sale is inter-state (IGST). Compares GST state codes; see MorasDash_GST_States. */
	public static function is_inter_state( $buyer_state, $seller_state ) {
		return MorasDash_GST_States::is_inter_state( $buyer_state, $seller_state );
	}

	/**
	 * Pure: validates an optional GSTIN. Returns [ok, data => normalised GSTIN or '' | error].
	 * $who names the party in the message, such as "The customer GSTIN".
	 */
	public static function gstin_input( $value, $who ) {
		$g = strtoupper( preg_replace( '/\s+/', '', (string) $value ) );
		if ( $g === '' ) {
			return array(
				'ok'   => true,
				'data' => '',
			);
		}
		if ( ! preg_match( self::GSTIN_PATTERN, $g ) ) {
			return self::err( $who . ' is not in the 15-character GSTIN format.' );
		}
		if ( ! MorasDash_GST_States::gstin_valid( $g ) ) {
			return self::err( $who . ' has a typo: its last character does not match the rest. Check it against the GST certificate.' );
		}
		return array(
			'ok'   => true,
			'data' => $g,
		);
	}

	/** Pure: validates an invoice template form. Returns [ok, data | error]. */
	public static function template_input( array $in ) {
		$name = trim( (string) ( $in['name'] ?? '' ) );
		if ( $name === '' || mb_strlen( $name ) > 60 ) {
			return self::err( 'Give the template a name (up to 60 characters).' );
		}
		$company = trim( (string) ( $in['company_name'] ?? '' ) );
		if ( $company === '' || mb_strlen( $company ) > 120 ) {
			return self::err( 'Enter the business name shown on invoices (up to 120 characters).' );
		}
		$g = self::gstin_input( $in['gstin'] ?? '', 'Your GSTIN' );
		if ( ! $g['ok'] ) {
			return self::err( $g['error'] . ' Leave it blank if you are not registered.' );
		}
		$gstin = $g['data'];
		// Your state decides CGST + SGST or IGST. It comes from the dropdown, or from the GSTIN when left blank.
		$state_in = trim( (string) ( $in['seller_state'] ?? '' ) );
		$seller   = MorasDash_GST_States::name( $state_in !== '' ? $state_in : $gstin );
		if ( $state_in !== '' && ( $seller === '' || MorasDash_GST_States::code( $seller ) === MorasDash_GST_States::OUTSIDE_INDIA ) ) {
			return self::err( 'Choose your state from the list.' );
		}
		if ( $gstin !== '' && MorasDash_GST_States::code( $seller ) !== substr( $gstin, 0, 2 ) ) {
			return self::err( 'Your state does not match your GSTIN, which starts with ' . substr( $gstin, 0, 2 ) . ' (' . MorasDash_GST_States::name( $gstin ) . ').' );
		}
		// Letter of Undertaking for exports without IGST. It is filed for one financial year at a time.
		$arn = strtoupper( preg_replace( '/[\s\-\/]+/', '', (string) ( $in['lut_arn'] ?? '' ) ) );
		$fy  = (int) ( $in['lut_fy'] ?? 0 );
		if ( $arn !== '' ) {
			if ( $gstin === '' ) {
				return self::err( 'An LUT needs your GSTIN. Add the GSTIN or clear the LUT number.' );
			}
			if ( ! preg_match( self::ARN_PATTERN, $arn ) ) {
				return self::err( 'The LUT number should be the ARN from the GST portal: 8 to 20 letters and digits.' );
			}
			if ( $fy < 2017 || $fy > 2100 ) {
				return self::err( 'Choose the financial year the LUT is for.' );
			}
		} else {
			$fy = 0;
		}
		// Composition taxpayers issue a bill of supply, charge no GST and cannot sell to other states or export.
		$composition = ! empty( $in['composition'] );
		if ( $composition ) {
			if ( $gstin === '' ) {
				return self::err( 'The composition scheme needs your GSTIN.' );
			}
			if ( $arn !== '' ) {
				return self::err( 'Composition taxpayers cannot export under an LUT. Clear the LUT number.' );
			}
		}
		$accent = trim( (string) ( $in['accent'] ?? '' ) );
		if ( $accent === '' ) {
			$accent = self::DEFAULT_ACCENT;
		}
		if ( ! preg_match( '/^#[0-9A-Fa-f]{6}$/', $accent ) ) {
			return self::err( 'The accent colour must be a hex colour such as #1F6FEB.' );
		}
		$rate_text = trim( (string) ( $in['tax_rate'] ?? '0' ) );
		if ( ! preg_match( '/^\d{1,2}(\.\d{1,2})?$/', $rate_text ) || (float) $rate_text > 40 ) {
			return self::err( 'The GST rate must be a number from 0 to 40, such as 18 or 5.' );
		}
		$upi = trim( (string) ( $in['upi_vpa'] ?? '' ) );
		if ( $upi !== '' && ! preg_match( self::UPI_PATTERN, $upi ) ) {
			return self::err( 'The UPI ID does not look right. It should look like name@bank.' );
		}
		$hsn_digits = (int) ( $in['hsn_digits'] ?? 4 );
		if ( ! in_array( $hsn_digits, array( 4, 6, 8 ), true ) ) {
			return self::err( 'The HSN digits must be 4, 6 or 8.' );
		}
		$show_qr = ! empty( $in['show_upi_qr'] );
		if ( $show_qr && $upi === '' ) {
			return self::err( 'Add a UPI ID to show a payment QR code.' );
		}
		return array(
			'ok'   => true,
			'data' => array(
				'name'            => $name,
				'company_name'    => $company,
				'company_address' => self::text_block( $in['company_address'] ?? '', 400 ),
				'gstin'           => $gstin,
				'seller_state'    => $seller,
				'accent'          => strtoupper( $accent ),
				'tax_rate'        => $composition ? 0.0 : (float) $rate_text,
				'bank_details'    => self::text_block( $in['bank_details'] ?? '', 400 ),
				'upi_vpa'         => $upi,
				'show_upi_qr'     => $show_qr,
				'terms'           => self::text_block( $in['terms'] ?? '', 600 ),
				'footer'          => self::text_block( $in['footer'] ?? '', 200 ),
				'signature_name'  => mb_substr( trim( (string) ( $in['signature_name'] ?? '' ) ), 0, 80 ),
				'notes'           => self::text_block( $in['notes'] ?? '', 400 ),
				'show_hsn'        => ! empty( $in['show_hsn'] ),
				'hsn_digits'      => $hsn_digits,
				'show_words'      => ! empty( $in['show_words'] ),
				'aato'            => in_array( (string) ( $in['aato'] ?? '' ), self::AATO_BANDS, true ) ? (string) $in['aato'] : '',
				'round_off'       => ! empty( $in['round_off'] ),
				'bottom_order'    => self::bottom_order( $in ),
				'custom_block'    => self::text_block( $in['custom_block'] ?? '', 800 ),
				'composition'     => $composition,
				'lut_arn'         => $arn,
				'lut_fy'          => $fy,
			),
		);
	}

	/**
	 * Pure: the order of the sections after the totals, from a comma list such as "terms,payment".
	 * Sections not listed are hidden. A missing field (an older form) keeps the default order.
	 */
	public static function bottom_order( array $in ) {
		if ( ! array_key_exists( 'bottom_order', $in ) ) {
			return self::DEFAULT_BOTTOM;
		}
		$out = array();
		foreach ( explode( ',', (string) $in['bottom_order'] ) as $key ) {
			$key = trim( $key );
			if ( in_array( $key, self::BOTTOM_SECTIONS, true ) && ! in_array( $key, $out, true ) ) {
				$out[] = $key;
			}
		}
		return $out;
	}

	/** Pure: keeps line breaks, removes other control characters, and caps the length. */
	public static function text_block( $value, $max ) {
		$t = preg_replace( '/[^\P{C}\n\r\t]/u', '', (string) $value );
		$t = str_replace( "\r\n", "\n", trim( (string) $t ) );
		return mb_substr( $t, 0, $max );
	}

	private static function err( $msg ) {
		return array(
			'ok'    => false,
			'error' => $msg,
		);
	}
}
