<?php
/**
 * Payments against invoices: partial payments, payment method and reference (UTR), and TDS the
 * customer deducted. An invoice is paid when payments plus TDS reach its amount.
 *
 * Every payment, manual or from a gateway or bank statement, is one row here. Gateway and bank rows
 * carry an external id, so the same event never posts twice.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

require_once __DIR__ . '/class-invoice-model.php';

class MorasDash_Payments {

	const METHODS = array(
		'upi'     => 'UPI',
		'neft'    => 'NEFT / RTGS',
		'imps'    => 'IMPS',
		'card'    => 'Card',
		'cash'    => 'Cash',
		'cheque'  => 'Cheque',
		'gateway' => 'Payment gateway',
		'other'   => 'Other',
	);

	// Income-tax sections a customer commonly deducts TDS under when paying a business.
	const TDS_SECTIONS = array( '194C', '194H', '194I', '194J', '194O', '194Q', '194R', 'other' );

	const TAN_PATTERN = '/^[A-Z]{4}\d{5}[A-Z]$/';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'morasdash_invoice_payments';
	}

	/** Pure: what is still owed on an invoice, in minor units. A paid or cancelled invoice owes nothing. */
	public static function balance( array $inv ) {
		if ( (int) ( $inv['cancelled_at'] ?? 0 ) > 0 || (int) ( $inv['paid_at'] ?? 0 ) > 0 ) {
			return 0;
		}
		return max( 0, (int) $inv['amount'] - (int) ( $inv['received'] ?? 0 ) );
	}

	/**
	 * Pure: validates a payment form for an invoice. Amount and TDS are in major units ("1500.00").
	 * Amount + TDS may not exceed what is owed. Returns [ok, data | error].
	 */
	public static function input( array $in, array $inv, $now ) {
		$owed = self::balance( $inv );
		if ( $owed <= 0 ) {
			return self::err( 'This invoice has nothing left to pay.' );
		}
		$amount = MorasDash_Invoice_Model::parse_amount( $in['amount'] ?? '' );
		$tds    = trim( (string) ( $in['tds'] ?? '' ) ) === '' ? 0 : MorasDash_Invoice_Model::parse_amount( $in['tds'] );
		if ( $amount === null || $tds === null || $amount + $tds < 1 ) {
			return self::err( 'Enter the amount received, such as 1500 or 1500.50.' );
		}
		if ( $amount + $tds > $owed ) {
			return self::err( 'The amount and TDS together are more than what is owed (' . MorasDash_Money::format( $owed, (string) $inv['currency'] ) . ').' );
		}
		$date = trim( (string) ( $in['paid_on'] ?? '' ) );
		$on   = $date === '' ? (int) $now : MorasDash_Billing_Store::date_start( $date );
		if ( $on === null || $on > (int) $now + 86400 ) {
			return self::err( 'Enter the date the money arrived. It cannot be in the future.' );
		}
		$method = (string) ( $in['method'] ?? 'other' );
		if ( ! isset( self::METHODS[ $method ] ) ) {
			return self::err( 'Choose how the money was paid.' );
		}
		$section = '';
		$tan     = '';
		if ( $tds > 0 ) {
			$section = (string) ( $in['tds_section'] ?? '' );
			if ( ! in_array( $section, self::TDS_SECTIONS, true ) ) {
				return self::err( 'Choose the TDS section the customer deducted under, such as 194J.' );
			}
			$tan = strtoupper( preg_replace( '/\s+/', '', (string) ( $in['tan'] ?? '' ) ) );
			if ( $tan !== '' && ! preg_match( self::TAN_PATTERN, $tan ) ) {
				return self::err( "The customer's TAN should look like ABCD12345E." );
			}
		}
		return array(
			'ok'   => true,
			'data' => array(
				'amount'      => $amount,
				'tds'         => $tds,
				'tds_section' => $section,
				'tan'         => $tan,
				'method'      => $method,
				'reference'   => mb_substr( trim( (string) ( $in['reference'] ?? '' ) ), 0, 64 ),
				'paid_on'     => (int) $on,
				'note'        => mb_substr( trim( (string) ( $in['note'] ?? '' ) ), 0, 255 ),
			),
		);
	}

	/**
	 * Records a payment and updates the invoice in one statement: received grows, and paid_at is set
	 * when the full amount is in. $source is manual, razorpay, stripe, woocommerce or bank; with an
	 * $external_id, a second post of the same event is ignored. Returns the payment id, or 0.
	 */
	public static function add( $invoice_id, array $d, $now, $source = 'manual', $external_id = '' ) {
		global $wpdb;
		$ok = $wpdb->insert(
			self::table(),
			array(
				'invoice_id'  => (int) $invoice_id,
				'amount'      => (int) $d['amount'],
				'tds'         => (int) ( $d['tds'] ?? 0 ),
				'tds_section' => (string) ( $d['tds_section'] ?? '' ),
				'tan'         => (string) ( $d['tan'] ?? '' ),
				'method'      => (string) ( $d['method'] ?? 'other' ),
				'reference'   => (string) ( $d['reference'] ?? '' ),
				'paid_on'     => (int) ( $d['paid_on'] ?? $now ),
				'note'        => (string) ( $d['note'] ?? '' ),
				'source'      => (string) $source,
				// Manual rows get a unique id so the (source, external_id) key never blocks them.
				'external_id' => $external_id !== '' ? mb_substr( (string) $external_id, 0, 64 ) : 'm-' . bin2hex( random_bytes( 8 ) ),
				'created_at'  => (int) $now,
			)
		);
		if ( ! $ok ) {
			return 0; // includes the duplicate external id case
		}
		$id = (int) $wpdb->insert_id;
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . MorasDash_Billing_Store::invoices_table() . ' SET received = received + %d, paid_at = IF( paid_at = 0 AND received >= amount, %d, paid_at ) WHERE id = %d AND cancelled_at = 0',
				(int) $d['amount'] + (int) ( $d['tds'] ?? 0 ),
				(int) $now,
				(int) $invoice_id
			)
		);
		return $id;
	}

	public static function for_invoice( $invoice_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE invoice_id = %d ORDER BY paid_on ASC, id ASC', (int) $invoice_id ), ARRAY_A ) ?: array();
	}

	/** Payments with TDS, received in [from, to], with the invoice number and customer. */
	public static function tds_between( $from, $to ) {
		global $wpdb;
		$p = self::table();
		$i = MorasDash_Billing_Store::invoices_table();
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.*, i.invoice_no, i.customer_name, i.currency FROM $p p JOIN $i i ON i.id = p.invoice_id WHERE p.tds > 0 AND p.paid_on BETWEEN %d AND %d ORDER BY p.paid_on ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names.
				(int) $from,
				(int) $to
			),
			ARRAY_A
		) ?: array();
	}

	/** Pure: "Q3 (Oct-Dec)" for a timestamp, in India time. Quarters follow the financial year. */
	public static function quarter_of( $ts ) {
		$m = (int) gmdate( 'n', (int) $ts + 19800 );
		$q = array( 4, 4, 4, 1, 1, 1, 2, 2, 2, 3, 3, 3 );
		$n = array(
			1 => 'Q1 (Apr-Jun)',
			2 => 'Q2 (Jul-Sep)',
			3 => 'Q3 (Oct-Dec)',
			4 => 'Q4 (Jan-Mar)',
		);
		return $n[ $q[ $m - 1 ] ];
	}

	/**
	 * Pure: TDS receivable by quarter, to check against Form 26AS / AIS. Rows need paid_on, tds,
	 * tds_section and tan. Returns [quarter => [tds, count, sections => [section => tds]]], in order.
	 */
	public static function tds_by_quarter( array $rows ) {
		$out = array();
		foreach ( array( 'Q1 (Apr-Jun)', 'Q2 (Jul-Sep)', 'Q3 (Oct-Dec)', 'Q4 (Jan-Mar)' ) as $q ) {
			$out[ $q ] = array(
				'tds'      => 0,
				'count'    => 0,
				'sections' => array(),
			);
		}
		foreach ( $rows as $r ) {
			$q                     = self::quarter_of( $r['paid_on'] );
			$s                     = (string) ( $r['tds_section'] ?? 'other' );
			$out[ $q ]['tds']     += (int) $r['tds'];
			$out[ $q ]['count']   += 1;
			$out[ $q ]['sections'][ $s ] = ( $out[ $q ]['sections'][ $s ] ?? 0 ) + (int) $r['tds'];
		}
		return $out;
	}

	private static function err( $msg ) {
		return array(
			'ok'    => false,
			'error' => $msg,
		);
	}
}
