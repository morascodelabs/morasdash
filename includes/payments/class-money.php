<?php
/**
 * Formats a money amount for display. Amounts are integer minor units (paise, cents).
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

require_once __DIR__ . '/class-gst.php';

class MorasDash_Money {

	/** Pure: INR uses Indian digit grouping; other currencies use plain decimals. */
	public static function format( $minor, $currency ) {
		if ( strtoupper( $currency ) === 'INR' ) {
			return 'Rs ' . MorasDash_GST::format_inr( $minor );
		}
		return number_format( $minor / 100, 2, '.', ',' ) . ' ' . strtoupper( $currency );
	}
}
