<?php
/**
 * Records logins, failed logins and settings changes to the activity-log table.
 * Rows older than RETENTION_DAYS are pruned daily. Passwords are never logged.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names come from $wpdb->prefix and plugin constants, never from request data; values are passed through prepare() or format arrays.

class MorasDash_Activity_Logger {

	const RETENTION_DAYS = 30;
	const CRON_HOOK      = 'morasdash_prune_logs';

	public function init() {
		add_action( 'wp_login', array( $this, 'log_login' ), 10, 2 );
		add_action( 'wp_login_failed', array( $this, 'log_failed_login' ) );
		add_action( 'updated_option', array( $this, 'log_settings_change' ), 10, 3 );
		add_action( self::CRON_HOOK, array( $this, 'prune' ) );

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public function log_login( $user_login, $user ) {
		$this->write( (int) $user->ID, 'Login', 'User logged in' );
	}

	public function log_failed_login( $username ) {
		$this->write( 0, 'Failed login', 'Username attempted: ' . sanitize_user( (string) $username, true ) );
	}

	public function log_settings_change( $option, $old_value, $value ) {
		if ( $option !== MorasDash_Settings::OPTION ) {
			return;
		}
		$this->write( get_current_user_id(), 'Settings updated', 'MorasDash settings were changed' );
	}

	private function write( $user_id, $action, $details ) {
		global $wpdb;
		$wpdb->insert(
			MorasDash_Migration::table(),
			array(
				'user_id'    => (int) $user_id,
				'action'     => substr( $action, 0, 255 ),
				'details'    => substr( $details, 0, 2000 ),
				'ip_address' => $this->client_ip(),
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%s' )
		);
	}

	public function prune() {
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::RETENTION_DAYS * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . MorasDash_Migration::table() . ' WHERE created_at < %s', $cutoff ) );
	}

	/**
	 * REMOTE_ADDR only. If the site sits behind a proxy or CDN this will be the proxy address;
	 * trusted-proxy header support is a deliberate follow-up (see ROADMAP.md).
	 */
	private function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}
}
