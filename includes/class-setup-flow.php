<?php
/**
 * Setup wizard flow: the ordered steps and the saved progress. Pure logic, no WordPress calls,
 * so it can be tested on its own. Saving and screens live in class-setup.php.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MorasDash_Setup_Flow {

	/** Ordered steps. "work" steps count toward progress; welcome and finish do not. */
	public static function steps() {
		$steps = array(
			'welcome'   => array(
				'label' => 'Welcome',
				'work'  => false,
			),
			'business'  => array(
				'label' => 'Business',
				'work'  => true,
			),
			'email'     => array(
				'label' => 'Email',
				'work'  => true,
			),
			'payments'  => array(
				'label' => 'Payments',
				'work'  => true,
			),
			'customers' => array(
				'label' => 'Customers',
				'work'  => true,
			),
			'protect'   => array(
				'label' => 'Protection',
				'work'  => true,
			),
			'finish'    => array(
				'label' => 'Finish',
				'work'  => false,
			),
		);
		return function_exists( 'apply_filters' ) ? apply_filters( 'morasdash_setup_steps', $steps ) : $steps;
	}

	public static function keys() {
		return array_keys( self::steps() );
	}

	public static function work_keys() {
		$out = array();
		foreach ( self::steps() as $k => $s ) {
			if ( $s['work'] ) {
				$out[] = $k;
			}
		}
		return $out;
	}

	/** Any unknown value falls back to the first step. */
	public static function valid( $step ) {
		return is_string( $step ) && in_array( $step, self::keys(), true ) ? $step : 'welcome';
	}

	public static function next_of( $step ) {
		$keys = self::keys();
		$i    = array_search( self::valid( $step ), $keys, true );
		return $keys[ min( count( $keys ) - 1, $i + 1 ) ];
	}

	public static function prev_of( $step ) {
		$keys = self::keys();
		$i    = array_search( self::valid( $step ), $keys, true );
		return $keys[ max( 0, $i - 1 ) ];
	}

	/** Clean saved state: only known steps, only the two outcomes. */
	public static function clean( $state ) {
		$state = is_array( $state ) ? $state : array();
		$out   = array(
			'steps'    => array(),
			'finished' => ! empty( $state['finished'] ),
		);
		$known = self::work_keys();
		foreach ( (array) ( $state['steps'] ?? array() ) as $k => $v ) {
			if ( in_array( $k, $known, true ) && in_array( $v, array( 'done', 'skipped' ), true ) ) {
				$out['steps'][ $k ] = $v;
			}
		}
		return $out;
	}

	/** Records a step as done or skipped. A step that is done is never downgraded to skipped. */
	public static function mark( $state, $step, $how ) {
		$state = self::clean( $state );
		if ( ! in_array( $step, self::work_keys(), true ) || ! in_array( $how, array( 'done', 'skipped' ), true ) ) {
			return $state;
		}
		if ( $how === 'skipped' && ( $state['steps'][ $step ] ?? '' ) === 'done' ) {
			return $state;
		}
		$state['steps'][ $step ] = $how;
		return $state;
	}

	public static function finish( $state ) {
		$state             = self::clean( $state );
		$state['finished'] = true;
		return $state;
	}

	/** done | skipped | todo. $detected is true when real settings show the step is already configured. */
	public static function status( $state, $step, $detected = false ) {
		$state = self::clean( $state );
		$saved = $state['steps'][ $step ] ?? '';
		if ( $saved === 'done' || $detected ) {
			return 'done';
		}
		return $saved === 'skipped' ? 'skipped' : 'todo';
	}

	/** array( done, total ) over the work steps. */
	public static function progress( $state, array $detected = array() ) {
		$done = 0;
		foreach ( self::work_keys() as $k ) {
			if ( self::status( $state, $k, ! empty( $detected[ $k ] ) ) === 'done' ) {
				++$done;
			}
		}
		return array( $done, count( self::work_keys() ) );
	}

	/** First work step that is not done, or '' when all are. */
	public static function first_open( $state, array $detected = array() ) {
		foreach ( self::work_keys() as $k ) {
			if ( self::status( $state, $k, ! empty( $detected[ $k ] ) ) !== 'done' ) {
				return $k;
			}
		}
		return '';
	}
}
