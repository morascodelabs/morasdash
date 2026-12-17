<?php
/**
 * Limits failed logins per IP and username. After MAX_FAILURES failures inside WINDOW seconds,
 * the pair is locked for LOCK seconds. The decision logic is pure (decide / record_failure) so it
 * can be tested without WordPress; the hooks only store state in transients.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

class MorasDash_Login_Guard {

	const MAX_FAILURES = 5;
	const WINDOW       = 900;  // seconds in which failures are counted
	const LOCK         = 900;  // seconds a locked pair stays blocked

	/** Pure: returns the new state after one failed attempt at $now. */
	public static function record_failure( array $state, $now ) {
		$recent = array();
		foreach ( (array) ( isset( $state['failures'] ) ? $state['failures'] : array() ) as $t ) {
			if ( $now - $t < self::WINDOW ) {
				$recent[] = $t;
			}
		}
		$recent[]          = $now;
		$state['failures'] = $recent;
		if ( count( $recent ) >= self::MAX_FAILURES ) {
			$state['locked_until'] = $now + self::LOCK;
			$state['failures']     = array();
		}
		return $state;
	}

	/** Pure: is this pair blocked at $now? */
	public static function decide( array $state, $now ) {
		$until = isset( $state['locked_until'] ) ? (int) $state['locked_until'] : 0;
		if ( $until > $now ) {
			return array(
				'blocked'     => true,
				'retry_after' => $until - $now,
			);
		}
		return array(
			'blocked'     => false,
			'retry_after' => 0,
		);
	}

	/** Key for the transient: never store the raw username or IP. */
	public static function key( $ip, $username ) {
		return 'morasdash_lg_' . md5( strtolower( (string) $ip ) . '|' . strtolower( (string) $username ) );
	}

	private static function ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
	}

	public function init() {
		add_action( 'wp_login_failed', array( $this, 'on_failed' ) );
		add_action( 'wp_login', array( $this, 'on_success' ), 10, 2 );
		// wp_authenticate_user runs after the password check and can veto it. The 'authenticate'
		// filter cannot: core's password check overwrites an earlier WP_Error.
		add_filter( 'wp_authenticate_user', array( $this, 'block_locked' ), 5, 2 );
	}

	public function on_failed( $username ) {
		$key   = self::key( self::ip(), $username );
		$state = get_transient( $key );
		$state = self::record_failure( is_array( $state ) ? $state : array(), time() );
		set_transient( $key, $state, self::LOCK + self::WINDOW );
	}

	public function on_success( $login, $user = null ) {
		delete_transient( self::key( self::ip(), $login ) );
	}

	/** Vetoes a correct password while the pair is locked. */
	public function block_locked( $user, $password = '' ) {
		if ( ! ( $user instanceof WP_User ) ) {
			return $user;
		}
		$state = get_transient( self::key( self::ip(), $user->user_login ) );
		$d     = self::decide( is_array( $state ) ? $state : array(), time() );
		if ( $d['blocked'] ) {
			return new WP_Error(
				'morasdash_locked',
				sprintf(
					/* translators: %d: minutes until the lock lifts */
					__( 'Too many failed sign-in attempts. Try again in %d minutes.', 'morasdash' ),
					(int) ceil( $d['retry_after'] / 60 )
				)
			);
		}
		return $user;
	}
}
