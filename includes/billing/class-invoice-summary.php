<?php
/**
 * Invoice status, totals and list filters for the Invoices screen.
 *
 * Pure functions with no WordPress calls, so they are unit tested directly. Amounts are integer
 * minor units. Totals are kept per currency, because amounts in different currencies cannot be added.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

class MorasDash_Invoice_Summary {

	const STATUS_ALL     = 'all';
	const STATUS_UNPAID  = 'unpaid';
	const STATUS_OVERDUE = 'overdue';
	const STATUS_PAID      = 'paid';
	const STATUS_CANCELLED = 'cancelled';

	/** Filter values accepted from the query string. Anything else falls back to all. */
	const FILTERS = array( self::STATUS_ALL, self::STATUS_UNPAID, self::STATUS_OVERDUE, self::STATUS_PAID, self::STATUS_CANCELLED );

	/**
	 * Status of one invoice: paid, overdue (unpaid and past its due date), or unpaid.
	 *
	 * @param array $inv Invoice row with paid_at and due_date.
	 * @param int   $now Current timestamp.
	 * @return string One of 'paid', 'overdue' or 'unpaid'.
	 */
	public static function status( array $inv, $now ) {
		if ( (int) ( $inv['cancelled_at'] ?? 0 ) > 0 ) {
			return self::STATUS_CANCELLED; // kept for its number; counts nowhere
		}
		if ( (int) ( $inv['paid_at'] ?? 0 ) > 0 ) {
			return self::STATUS_PAID;
		}
		$due = (int) ( $inv['due_date'] ?? 0 );
		return $due > 0 && $due < (int) $now ? self::STATUS_OVERDUE : self::STATUS_UNPAID;
	}

	/**
	 * Totals for every currency that appears in the list.
	 *
	 * @param array[] $invoices Invoice rows.
	 * @param int     $now      Current timestamp.
	 * @return array Keyed by currency code. Each entry holds outstanding, overdue and paid amounts in
	 *               minor units, plus open_count and overdue_count.
	 */
	public static function totals( array $invoices, $now ) {
		$out = array();
		foreach ( $invoices as $inv ) {
			$cur = strtoupper( (string) ( $inv['currency'] ?? 'INR' ) );
			if ( ! isset( $out[ $cur ] ) ) {
				$out[ $cur ] = array(
					'outstanding'   => 0,
					'overdue'       => 0,
					'paid'          => 0,
					'open_count'    => 0,
					'overdue_count' => 0,
				);
			}
			$amount = (int) ( $inv['amount'] ?? 0 );
			$status = self::status( $inv, $now );
			if ( $status === self::STATUS_CANCELLED ) {
				continue;
			}

			if ( $status === self::STATUS_PAID ) {
				$out[ $cur ]['paid'] += $amount;
				continue;
			}
			$amount                      = max( 0, $amount - (int) ( $inv['received'] ?? 0 ) ); // part payments reduce what is owed
			$out[ $cur ]['outstanding'] += $amount;
			++$out[ $cur ]['open_count'];
			if ( $status === self::STATUS_OVERDUE ) {
				$out[ $cur ]['overdue'] += $amount;
				++$out[ $cur ]['overdue_count'];
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Sanitises the status filter from the query string.
	 *
	 * @param mixed $value Raw value.
	 * @return string One of the FILTERS values.
	 */
	public static function filter_value( $value ) {
		$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';
		return in_array( $value, self::FILTERS, true ) ? $value : self::STATUS_ALL;
	}

	/**
	 * Invoices matching a status filter and a search string.
	 *
	 * The search checks the invoice number, customer name and customer email, ignoring case.
	 *
	 * @param array[] $invoices Invoice rows.
	 * @param string  $status   Filter value (see filter_value).
	 * @param string  $query    Search text. Empty matches everything.
	 * @param int     $now      Current timestamp.
	 * @return array[] Matching rows, in their original order.
	 */
	public static function filter( array $invoices, $status, $query, $now ) {
		$status = self::filter_value( $status );
		$needle = self::lower( trim( (string) $query ) );

		$out = array();
		foreach ( $invoices as $inv ) {
			if ( $status !== self::STATUS_ALL ) {
				$s = self::status( $inv, $now );
				if ( $status === self::STATUS_UNPAID && in_array( $s, array( self::STATUS_PAID, self::STATUS_CANCELLED ), true ) ) {
					continue;
				}
				if ( $status !== self::STATUS_UNPAID && $s !== $status ) {
					continue;
				}
			}
			if ( $needle !== '' ) {
				$haystack = self::lower(
					( $inv['invoice_no'] ?? '' ) . ' ' . ( $inv['customer_name'] ?? '' ) . ' ' . ( $inv['customer_email'] ?? '' )
				);
				if ( strpos( $haystack, $needle ) === false ) {
					continue;
				}
			}
			$out[] = $inv;
		}
		return $out;
	}

	/**
	 * Counts per filter, so each filter tab can show how many invoices it holds.
	 *
	 * @param array[] $invoices Invoice rows.
	 * @param int     $now      Current timestamp.
	 * @return array Keyed by filter value.
	 */
	public static function counts( array $invoices, $now ) {
		$counts = array(
			self::STATUS_ALL     => count( $invoices ),
			self::STATUS_UNPAID  => 0,
			self::STATUS_OVERDUE => 0,
			self::STATUS_PAID    => 0,
			self::STATUS_CANCELLED => 0,
		);
		foreach ( $invoices as $inv ) {
			$s = self::status( $inv, $now );
			if ( $s === self::STATUS_CANCELLED ) {
				++$counts[ self::STATUS_CANCELLED ];
				continue;
			}
			if ( $s === self::STATUS_PAID ) {
				++$counts[ self::STATUS_PAID ];
				continue;
			}
			++$counts[ self::STATUS_UNPAID ];
			if ( $s === self::STATUS_OVERDUE ) {
				++$counts[ self::STATUS_OVERDUE ];
			}
		}
		return $counts;
	}

	private static function lower( $s ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
	}
}
