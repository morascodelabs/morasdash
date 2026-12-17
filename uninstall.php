<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Removes settings, saved keys, connection tokens, two-factor data and scheduled events.
 * Invoices, customers, coupons and the activity log are financial records,
 * so their tables are kept. Remove them manually if you no longer need them.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$morasdash_options = array(
	'morasdash_settings',
	'morasdash_db_version',
	'morasdash_setup',
	'morasdash_setup_template',
	'morasdash_setup_protect_seen',
	'morasdash_email_config',
	'morasdash_email_keys',
	'morasdash_email_templates',
	'morasdash_oauth_tokens',
	'morasdash_db_connector',
	'morasdash_db_secret',
	'morasdash_customers_last_run',
	'morasdash_invoice_templates',
	'morasdash_invoice_default_template',
	'morasdash_2fa_roles',
);
foreach ( $morasdash_options as $morasdash_option ) {
	delete_option( $morasdash_option );
	delete_site_option( $morasdash_option );
}

$morasdash_meta = array(
	'morasdash_totp_secret',
	'morasdash_totp_pending',
	'morasdash_totp_last',
	'morasdash_totp_backup',
	'morasdash_totp_show',
	'morasdash_setup_hidden',
);
foreach ( $morasdash_meta as $morasdash_key ) {
	delete_metadata( 'user', 0, $morasdash_key, '', true );
}

foreach ( array( 'morasdash_prune_logs', 'morasdash_customers_sync' ) as $morasdash_hook ) {
	wp_clear_scheduled_hook( $morasdash_hook );
}

delete_transient( 'morasdash_setup_redirect' );
