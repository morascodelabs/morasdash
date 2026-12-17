<?php
/**
 * Billing activity: invoices, payments, emails, customer syncs. Written to the activity-log table so it shows
 * on the Activity Log page and is pruned with the rest of the log after RETENTION_DAYS.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

class MorasDash_Billing_Log {

	/** Writes one row. Cron and webhook events have user 0. $prefix names the area (Billing, App). */
	public static function add( $action, $details = '', $prefix = 'Billing: ' ) {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return;
		}
		$wpdb->insert(
			$wpdb->prefix . 'morasdash_activity_logs',
			array(
				'user_id'    => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
				'action'     => substr( $prefix . $action, 0, 255 ),
				'details'    => substr( (string) $details, 0, 2000 ),
				'ip_address' => '',
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}
}
