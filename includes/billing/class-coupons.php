<?php
/**
 * Coupon rules. Amounts are integer paise (or cents). Pure functions, unit tested.
 * A coupon is either a percentage (1-100) or a fixed amount. It can have an expiry, a minimum
 * order amount and a maximum number of uses.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

class MorasDash_Coupons {

	/** Pure: returns [ 'ok' => bool, 'amount' => final amount, 'discount' => amount off, 'error' => string ]. */
	public static function apply( $amount, array $coupon, $now, $uses = 0 ) {
		$amount = (int) $amount;
		if ( $amount <= 0 ) {
			return self::fail( 'Nothing to discount.' );
		}
		if ( ! empty( $coupon['expires'] ) && $now > (int) $coupon['expires'] ) {
			return self::fail( 'This coupon has expired.' );
		}
		if ( ! empty( $coupon['max_uses'] ) && $uses >= (int) $coupon['max_uses'] ) {
			return self::fail( 'This coupon has been fully used.' );
		}
		if ( ! empty( $coupon['min_amount'] ) && $amount < (int) $coupon['min_amount'] ) {
			return self::fail( 'Your order is below the minimum for this coupon.' );
		}
		$discount = 0;
		if ( ( $coupon['type'] ?? '' ) === 'percent' ) {
			$pct = (int) ( $coupon['value'] ?? 0 );
			if ( $pct < 1 || $pct > 100 ) {
				return self::fail( 'This coupon is not valid.' );
			}
			$discount = intdiv( $amount * $pct * 2 + 100, 200 ); // half up
		} elseif ( ( $coupon['type'] ?? '' ) === 'fixed' ) {
			$fixed = (int) ( $coupon['value'] ?? 0 );
			if ( $fixed < 1 ) {
				return self::fail( 'This coupon is not valid.' );
			}
			$discount = min( $amount, $fixed );
		} else {
			return self::fail( 'This coupon is not valid.' );
		}
		return array(
			'ok'       => true,
			'amount'   => $amount - $discount,
			'discount' => $discount,
			'error'    => '',
		);
	}

	/** Pure: codes are short, upper-case and easy to type. */
	public static function valid_code( $code ) {
		return (bool) preg_match( '/^[A-Z0-9_-]{3,32}$/', (string) $code );
	}

	private static function fail( $msg ) {
		return array(
			'ok'       => false,
			'amount'   => 0,
			'discount' => 0,
			'error'    => $msg,
		);
	}
}
