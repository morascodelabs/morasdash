<?php
/**
 * Storage for coupons and invoices, plus the input rules that guard them.
 *
 * - Money is entered in major units ("1234.50") and stored as integer minor units (paise, cents).
 *   Parsing is integer-only, so there is no floating point rounding.
 * - Dates are stored as Unix timestamps, so no nullable datetime columns are needed.
 * - A coupon is redeemed with one conditional UPDATE, so two checkouts cannot both take the last use.
 * The input rules (parse_amount, coupon_input, invoice_input) are pure and unit tested.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names come from $wpdb->prefix and plugin constants, never from request data; values are passed through prepare() or format arrays.

require_once __DIR__ . '/class-payments.php';
require_once __DIR__ . '/class-coupons.php';
require_once __DIR__ . '/class-pdf.php';
require_once __DIR__ . '/class-invoice-model.php';
require_once __DIR__ . '/class-invoice-layout.php';

class MorasDash_Billing_Store {

	const MAX_AMOUNT_MINOR = 100000000000000; // 1e14 minor units, far beyond any real invoice

	public static function coupons_table() {
		global $wpdb;
		return $wpdb->prefix . 'morasdash_coupons';
	}

	public static function invoices_table() {
		global $wpdb;
		return $wpdb->prefix . 'morasdash_invoices';
	}

	/* ---------- Pure input rules ---------- */

	/** Pure: major units to minor units. Delegates to the invoice model. */
	public static function parse_amount( $text ) {
		return MorasDash_Invoice_Model::parse_amount( $text );
	}

	/** Pure: "Y-m-d" to the start of that day (UTC) as a timestamp, or null. */
	public static function date_start( $ymd ) {
		$p = self::split_date( $ymd );
		return $p ? gmmktime( 0, 0, 0, $p[1], $p[2], $p[0] ) : null;
	}

	/** Pure: "Y-m-d" to the last second of that day (UTC) as a timestamp, or null. */
	public static function date_end( $ymd ) {
		$p = self::split_date( $ymd );
		return $p ? gmmktime( 23, 59, 59, $p[1], $p[2], $p[0] ) : null;
	}

	private static function split_date( $ymd ) {
		$s = (string) $ymd;
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m ) ) {
			return null;
		}
		$y  = (int) $m[1];
		$mo = (int) $m[2];
		$d  = (int) $m[3];
		return checkdate( $mo, $d, $y ) ? array( $y, $mo, $d ) : null;
	}

	/** Pure: validates a coupon form. Returns [ok, data | error]. Expiry must be in the future. */
	public static function coupon_input( array $in, $now ) {
		$code = strtoupper( trim( (string) ( $in['code'] ?? '' ) ) );
		if ( ! MorasDash_Coupons::valid_code( $code ) ) {
			return self::err( 'Coupon codes use 3 to 32 letters, digits, dashes or underscores.' );
		}
		$type = (string) ( $in['type'] ?? '' );
		if ( $type === 'percent' ) {
			$value = filter_var(
				$in['value'] ?? '',
				FILTER_VALIDATE_INT,
				array(
					'options' => array(
						'min_range' => 1,
						'max_range' => 100,
					),
				)
			);
			if ( $value === false ) {
				return self::err( 'A percentage coupon needs a whole number from 1 to 100.' );
			}
		} elseif ( $type === 'fixed' ) {
			$value = self::parse_amount( $in['value'] ?? '' );
			if ( $value === null || $value < 1 ) {
				return self::err( 'A fixed coupon needs an amount above zero, such as 500 or 499.50.' );
			}
		} else {
			return self::err( 'Choose percentage or fixed amount.' );
		}

		$expires = 0;
		if ( ! empty( $in['expires'] ) ) {
			$end = self::date_end( $in['expires'] );
			if ( $end === null ) {
				return self::err( 'The expiry date is not a valid date.' );
			}
			if ( $end <= $now ) {
				return self::err( 'The expiry date must be in the future.' );
			}
			$expires = $end;
		}

		$max = 0;
		if ( isset( $in['max_uses'] ) && $in['max_uses'] !== '' ) {
			$max = filter_var(
				$in['max_uses'],
				FILTER_VALIDATE_INT,
				array(
					'options' => array(
						'min_range' => 0,
						'max_range' => 1000000,
					),
				)
			);
			if ( $max === false ) {
				return self::err( 'Maximum uses must be a whole number, or blank for unlimited.' );
			}
		}

		$min = 0;
		if ( isset( $in['min_amount'] ) && trim( (string) $in['min_amount'] ) !== '' ) {
			$min = self::parse_amount( $in['min_amount'] );
			if ( $min === null ) {
				return self::err( 'The minimum order amount is not a valid amount.' );
			}
		}

		return array(
			'ok'   => true,
			'data' => array(
				'code'       => $code,
				'type'       => $type,
				'value'      => (int) $value,
				'expires_at' => $expires,
				'max_uses'   => (int) $max,
				'min_amount' => (int) $min,
			),
		);
	}

	/**
	 * Pure: validates an invoice form and computes its totals. Line items come from the items text
	 * ("description | qty | rate"). Without items, the amount becomes one line. The template supplies
	 * the GST rate and the seller state. Returns [ok, data | error]. Amounts are minor units.
	 */
	public static function invoice_input( array $in, $template = null, $now = null ) {
		$now  = $now === null ? time() : (int) $now;
		$name = trim( (string) ( $in['customer_name'] ?? '' ) );
		if ( $name === '' || mb_strlen( $name ) > 120 ) {
			return self::err( 'Enter the customer name (up to 120 characters).' );
		}
		$email = self::clean_email( $in['customer_email'] ?? '' );
		if ( $email === null ) {
			return self::err( 'Enter a valid customer email address.' );
		}
		$currency = strtoupper( trim( (string) ( $in['currency'] ?? '' ) ) );
		if ( ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
			return self::err( 'Currency must be a three-letter code, such as INR or USD.' );
		}
		// Rule 34: a foreign-currency invoice also needs its value in rupees, at a rate you enter.
		$fx_text = trim( (string) ( $in['fx_rate'] ?? '' ) );
		$fx      = 0.0;
		if ( $currency !== 'INR' ) {
			if ( $fx_text !== '' && ( ! preg_match( '/^\d{1,6}(\.\d{1,4})?$/', $fx_text ) || (float) $fx_text <= 0 ) ) {
				return self::err( 'Enter the exchange rate as rupees per one ' . $currency . ', such as 83.25.' );
			}
			$fx = (float) $fx_text;
			if ( $fx <= 0 && ! empty( $template['gstin'] ) ) {
				return self::err( 'Enter the exchange rate (rupees per one ' . $currency . '). GST is reported in rupees.' );
			}
		}
		$due = self::date_start( $in['due_date'] ?? '' );
		if ( $due === null ) {
			return self::err( 'Enter a valid due date.' );
		}

		$irn = MorasDash_Invoice_Model::irn_input( $in );
		if ( ! $irn['ok'] ) {
			return self::err( $irn['error'] );
		}
		$parsed = MorasDash_Invoice_Model::parse_items( $in['items'] ?? '', (int) ( $template['hsn_digits'] ?? 4 ) );
		if ( $parsed !== null && empty( $parsed['ok'] ) ) {
			return self::err( $parsed['error'] );
		}
		if ( $parsed === null ) {
			$amount = self::parse_amount( $in['amount'] ?? '' );
			if ( $amount === null || $amount < 1 ) {
				return self::err( 'Enter an amount above zero, or add line items.' );
			}
			$desc  = trim( (string) ( $in['description'] ?? '' ) );
			$items = array(
				array(
					'description' => $desc !== '' ? $desc : 'Services',
					'qty'         => 1,
					'rate'        => $amount,
				),
			);
		} else {
			$items = $parsed['data'];
		}

		$gstin = MorasDash_Invoice_Model::gstin_input( $in['customer_gstin'] ?? '', 'The customer GSTIN' );
		if ( ! $gstin['ok'] ) {
			return self::err( $gstin['error'] );
		}
		$gstin = $gstin['data'];

		// CGST + SGST or IGST is decided from GST state codes. The buyer's state comes from the dropdown,
		// or from their GSTIN when left blank. It may differ from the GSTIN state when goods ship elsewhere.
		$seller_text = trim( (string) ( $template['seller_state'] ?? '' ) );
		$seller      = MorasDash_GST_States::code( $seller_text );
		if ( $seller_text !== '' && $seller === '' ) {
			return self::err( 'The invoice template\'s state "' . $seller_text . '" is not a state we recognise. Edit the template and choose its state from the list.' );
		}
		$state_in = trim( (string) ( $in['customer_state'] ?? '' ) );
		$state    = MorasDash_GST_States::name( $state_in !== '' ? $state_in : $gstin );
		if ( $state_in !== '' && $state === '' ) {
			return self::err( 'Choose the customer state from the list.' );
		}
		if ( $seller !== '' && $state === '' ) {
			return self::err( 'Choose the customer state (place of supply). It decides whether CGST and SGST or IGST applies. Choose "Outside India" for exports.' );
		}

		$tpl_rate   = $template ? (float) $template['tax_rate'] : 0.0;
		$inter      = MorasDash_GST_States::is_inter_state( $state, $seller );
		$mode       = (string) ( $in['export_mode'] ?? 'auto' );
		$export     = MorasDash_Invoice_Model::export_type( $state, $template, $now, in_array( $mode, array( 'lut', 'igst' ), true ) ? $mode : 'auto' );
		if ( ! $export['ok'] ) {
			return self::err( $export['error'] );
		}
		$export     = $export['data'];
		$compo      = ! empty( $template['composition'] );
		if ( $compo && ( $inter || MorasDash_GST_States::code( $state ) === MorasDash_GST_States::OUTSIDE_INDIA ) ) {
			return self::err( 'Under the composition scheme you can only sell within your own state. Change the customer state, or the template.' );
		}
		// Rule 46: an export invoice names the country of destination.
		$country = mb_substr( trim( (string) ( $in['customer_country'] ?? '' ) ), 0, 60 );
		if ( MorasDash_GST_States::code( $state ) === MorasDash_GST_States::OUTSIDE_INDIA ) {
			if ( $country === '' ) {
				return self::err( 'Enter the customer\'s country. Export invoices must show the country of destination.' );
			}
		} else {
			$country = '';
		}
		$totals     = MorasDash_Invoice_Model::totals( $items, $tpl_rate, $inter, $export === 'WOPAY' || $compo ); // no GST under composition
		// Reverse charge: the buyer pays the GST to the government, so it is shown but not collected.
		$rcm = ! empty( $in['reverse_charge'] );
		if ( $rcm && ( $gstin === '' || $export !== '' || $compo || empty( $template['gstin'] ) ) ) {
			return self::err( 'Reverse charge applies only to a registered seller billing a customer with a GSTIN in India.' );
		}
		if ( $rcm ) {
			$totals['total'] = $totals['subtotal'];
		}
		$round      = ( ! empty( $template['round_off'] ) && $currency === 'INR' ) ? MorasDash_Invoice_Model::round_off_for( $totals['total'] ) : 0;
		$totals['total'] += $round;
		$address    = MorasDash_Invoice_Model::text_block( $in['customer_address'] ?? '', 400 );
		$desc_first = count( $items ) === 1 ? $items[0]['description'] : '';

		return array(
			'ok'   => true,
			'data' => array(
				'customer_name'    => $name,
				'customer_email'   => $email,
				'customer_address' => $address,
				'customer_state'   => $state,
				'customer_gstin'   => $gstin,
				'customer_country' => $country,
				'description'      => mb_substr( $desc_first, 0, 255 ),
				'amount'           => $totals['total'],
				'subtotal'         => $totals['subtotal'],
				'tax'              => $totals['tax'],
				'currency'         => $currency,
				'due_date'         => $due,
				'template_id'      => $template ? (string) $template['id'] : '',
				'items'            => wp_json_encode( $items ),
				'tax_rate'         => $tpl_rate,
				'inter_state'      => $inter ? 1 : 0,
				'export_type'      => $export,
				'round_off'        => $round,
				'reverse_charge'   => $rcm ? 1 : 0,
				'fx_rate'          => $fx,
				'irn'              => $irn['data']['irn'],
				'irn_ack_no'       => $irn['data']['irn_ack_no'],
				'irn_ack_date'     => $irn['data']['irn_ack_date'],
				'irn_qr'           => $irn['data']['irn_qr'],
			),
		);
	}

	/** Pure: a plain email address, or null. Strips nothing silently: invalid input is rejected. */
	public static function clean_email( $value ) {
		$e = strtolower( trim( (string) $value ) );
		return ( strlen( $e ) <= 190 && filter_var( $e, FILTER_VALIDATE_EMAIL ) ) ? $e : null;
	}

	public static function err( $msg ) {
		return array(
			'ok'    => false,
			'error' => $msg,
		);
	}

	/* ---------- Coupons ---------- */

	public static function add_coupon( array $d, $now ) {
		global $wpdb;
		$ok = $wpdb->insert(
			self::coupons_table(),
			array_merge(
				$d,
				array(
					'uses'       => 0,
					'created_at' => $now,
				)
			),
			array( '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%d' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	public static function find_coupon( $code ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::coupons_table() . ' WHERE code = %s', strtoupper( (string) $code ) ), ARRAY_A );
	}

	public static function list_coupons() {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . self::coupons_table() . ' ORDER BY created_at DESC LIMIT 200', ARRAY_A );
	}

	/**
	 * Checks a code against an amount without spending a use. Returns the coupon rules result plus the coupon id.
	 * A checkout calls redeem() after the payment succeeds.
	 */
	public static function check_coupon( $code, $amount, $now ) {
		$row = self::find_coupon( $code );
		if ( ! $row ) {
			return array(
				'ok'       => false,
				'amount'   => 0,
				'discount' => 0,
				'error'    => 'That coupon code does not exist.',
				'id'       => 0,
			);
		}
		$rule    = array(
			'type'       => $row['type'],
			'value'      => (int) $row['value'],
			'expires'    => (int) $row['expires_at'],
			'max_uses'   => (int) $row['max_uses'],
			'min_amount' => (int) $row['min_amount'],
		);
		$r       = MorasDash_Coupons::apply( $amount, $rule, $now, (int) $row['uses'] );
		$r['id'] = (int) $row['id'];
		return $r;
	}

	/** Spends one use atomically. Returns true only if a use was available and is now taken. */
	public static function redeem_coupon( $id ) {
		global $wpdb;
		$n = $wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::coupons_table() . ' SET uses = uses + 1 WHERE id = %d AND (max_uses = 0 OR uses < max_uses)',
				(int) $id
			)
		);
		return $n === 1;
	}

	/* ---------- Invoices ---------- */

	public static function add_invoice( array $d, $now, $prefix = 'INV' ) {
		global $wpdb;
		// The number needs the row id, so insert under a unique placeholder and then set the real number.
		$wpdb->insert(
			self::invoices_table(),
			array_merge(
				$d,
				array(
					'invoice_no'    => 'pending-' . bin2hex( random_bytes( 8 ) ),
					'paid_at'       => 0,
					'last_reminder' => '',
					'created_at'    => $now,
				)
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( $id === 0 ) {
			return 0;
		}
		$no = MorasDash_GST::invoice_number( $prefix, $now, MorasDash_GST::next_sequence( self::invoices_table(), 'invoice_no', $prefix, $now ) );
		$wpdb->update( self::invoices_table(), array( 'invoice_no' => $no ), array( 'id' => $id ) );
		return $id;
	}

	public static function find_invoice( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::invoices_table() . ' WHERE id = %d', (int) $id ), ARRAY_A );
	}

	public static function find_invoice_by_number( $invoice_no ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::invoices_table() . ' WHERE invoice_no = %s', (string) $invoice_no ), ARRAY_A );
	}

	public static function save_payment_link( $id, $provider, $url, $link_id ) {
		global $wpdb;
		$wpdb->update(
			self::invoices_table(),
			array(
				'payment_link'          => substr( (string) $url, 0, 255 ),
				'payment_link_provider' => substr( (string) $provider, 0, 20 ),
				'payment_link_id'       => substr( (string) $link_id, 0, 64 ),
			),
			array( 'id' => (int) $id )
		);
	}

	public static function clear_payment_link( $id ) {
		global $wpdb;
		$wpdb->update(
			self::invoices_table(),
			array(
				'payment_link'          => '',
				'payment_link_provider' => '',
				'payment_link_id'       => '',
			),
			array( 'id' => (int) $id )
		);
	}

	public static function list_invoices() {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . self::invoices_table() . ' ORDER BY due_date DESC LIMIT 200', ARRAY_A );
	}

	/**
	 * Every invoice, with only the columns that totals, counts and status need. Not capped: these rows
	 * are small, and figures must cover all invoices, not just the latest page.
	 */
	public static function invoice_totals_rows() {
		global $wpdb;
		return $wpdb->get_results( 'SELECT currency, amount, paid_at, due_date, cancelled_at, received FROM ' . self::invoices_table(), ARRAY_A ) ?: array();
	}

	/** Every invoice created in [from, to], oldest first. For reports such as GST, so not capped. */
	public static function invoices_created_between( $from, $to ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM ' . self::invoices_table() . ' WHERE created_at BETWEEN %d AND %d ORDER BY created_at ASC, id ASC', (int) $from, (int) $to ),
			ARRAY_A
		) ?: array();
	}

	/** Every invoice for one customer email, newest due date first. */
	public static function invoices_for_email( $email ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM ' . self::invoices_table() . ' WHERE customer_email = %s AND cancelled_at = 0 ORDER BY due_date DESC', (string) $email ),
			ARRAY_A
		) ?: array();
	}

	public static function unpaid_invoices() {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . self::invoices_table() . ' WHERE paid_at = 0 AND cancelled_at = 0', ARRAY_A );
	}

	/**
	 * Marks an invoice paid by recording a payment for whatever is still owed. $source and
	 * $external_id identify a gateway or order event, so a repeated event does nothing.
	 * Returns true when the invoice became paid now.
	 */
	public static function mark_invoice_paid( $id, $now, $method = 'other', $source = 'manual', $external_id = '', $reference = '' ) {
		$inv = self::find_invoice( $id );
		if ( ! $inv ) {
			return false;
		}
		$owed = MorasDash_Payments::balance( $inv );
		if ( $owed <= 0 ) {
			return false;
		}
		$pid = MorasDash_Payments::add(
			(int) $id,
			array(
				'amount'    => $owed,
				'method'    => $method,
				'reference' => $reference,
				'paid_on'   => (int) $now,
			),
			$now,
			$source,
			$external_id
		);
		return $pid > 0;
	}

	/** Saves e-invoice details (IRN, acknowledgement, signed QR) entered after the invoice was made. */
	public static function set_irn( $id, array $irn ) {
		global $wpdb;
		return false !== $wpdb->update(
			self::invoices_table(),
			array(
				'irn'          => $irn['irn'],
				'irn_ack_no'   => $irn['irn_ack_no'],
				'irn_ack_date' => $irn['irn_ack_date'],
				'irn_qr'       => $irn['irn_qr'],
			),
			array(
				'id'           => (int) $id,
				'cancelled_at' => 0,
			)
		);
	}

	/**
	 * Cancels an unpaid invoice. The number stays used (GST numbering must not have gaps) and the
	 * invoice drops out of totals, reminders and the GST summary. A paid invoice needs a credit note.
	 */
	public static function cancel_invoice( $id, $now, $reason ) {
		global $wpdb;
		return (bool) $wpdb->update(
			self::invoices_table(),
			array(
				'cancelled_at'  => (int) $now,
				'cancel_reason' => mb_substr( trim( (string) $reason ), 0, 255 ),
			),
			array(
				'id'           => (int) $id,
				'paid_at'      => 0,
				'cancelled_at' => 0,
			)
		);
	}

	public static function set_last_reminder( $id, $kind ) {
		global $wpdb;
		$wpdb->update( self::invoices_table(), array( 'last_reminder' => (string) $kind ), array( 'id' => (int) $id ) );
	}

	/* ---------- Invoice templates (stored as an option: id => template) ---------- */

	const OPTION_TEMPLATES = 'morasdash_invoice_templates';
	const OPTION_DEFAULT   = 'morasdash_invoice_default_template';

	public static function templates() {
		$t = get_option( self::OPTION_TEMPLATES, array() );
		return is_array( $t ) ? $t : array();
	}

	public static function default_template_id() {
		return (string) get_option( self::OPTION_DEFAULT, '' );
	}

	/**
	 * The template to use: the one asked for, else the default, else a plain template built from the site name.
	 * Always returns an array with an 'id' key.
	 */
	public static function get_template( $id = '' ) {
		$all = self::templates();
		if ( $id !== '' && isset( $all[ $id ] ) ) {
			return $all[ $id ] + array( 'id' => $id );
		}
		$def = self::default_template_id();
		if ( $def !== '' && isset( $all[ $def ] ) ) {
			return $all[ $def ] + array( 'id' => $def );
		}
		return array(
			'id'              => '',
			'name'            => 'Default',
			'company_name'    => (string) get_bloginfo( 'name' ),
			'company_address' => '',
			'gstin'           => '',
			'seller_state'    => '',
			'accent'          => MorasDash_Invoice_Model::DEFAULT_ACCENT,
			'tax_rate'        => 0.0,
			'bank_details'    => '',
			'upi_vpa'         => '',
			'show_upi_qr'     => false,
			'terms'           => '',
			'footer'          => '',
		);
	}

	/** Saves a validated template. The first template saved becomes the default. Returns the id. */
	public static function save_template( array $data, $make_default = false ) {
		$all = self::templates();
		$id  = 'tpl_' . bin2hex( random_bytes( 6 ) );
		while ( isset( $all[ $id ] ) ) {
			$id = 'tpl_' . bin2hex( random_bytes( 6 ) );
		}
		$all[ $id ] = $data;
		update_option( self::OPTION_TEMPLATES, $all, false );
		if ( $make_default || self::default_template_id() === '' ) {
			update_option( self::OPTION_DEFAULT, $id, false );
		}
		return $id;
	}

	public static function set_default_template( $id ) {
		if ( ! isset( self::templates()[ $id ] ) ) {
			return false;
		}
		return update_option( self::OPTION_DEFAULT, (string) $id, false );
	}

	public static function delete_template( $id ) {
		$all = self::templates();
		if ( ! isset( $all[ $id ] ) ) {
			return false;
		}
		unset( $all[ $id ] );
		update_option( self::OPTION_TEMPLATES, $all, false );
		if ( self::default_template_id() === $id ) {
			delete_option( self::OPTION_DEFAULT );
			if ( $all ) {
				update_option( self::OPTION_DEFAULT, (string) array_key_first( $all ), false );
			}
		}
		return true;
	}
}
