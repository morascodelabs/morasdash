<?php
/**
 * Creates and upgrades the activity-log, invoice, coupon and customer tables. Runs on activation and whenever
 * the stored schema version differs from MORASDASH_DB_VERSION.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MorasDash_Migration {

	const VERSION = '11';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'morasdash_activity_logs';
	}

	public static function run() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			action varchar(255) NOT NULL,
			details text NULL,
			ip_address varchar(100) NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY created_at (created_at)
		) $charset;";

		dbDelta( $sql );

		$coupons = $wpdb->prefix . 'morasdash_coupons';
		$sql     = "CREATE TABLE $coupons (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			code varchar(32) NOT NULL,
			type varchar(10) NOT NULL,
			value bigint(20) unsigned NOT NULL DEFAULT 0,
			expires_at bigint(20) unsigned NOT NULL DEFAULT 0,
			max_uses int(10) unsigned NOT NULL DEFAULT 0,
			uses int(10) unsigned NOT NULL DEFAULT 0,
			min_amount bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY code (code)
		) $charset;";
		dbDelta( $sql );

		$invoices = $wpdb->prefix . 'morasdash_invoices';
		$sql      = "CREATE TABLE $invoices (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			invoice_no varchar(40) NOT NULL,
			customer_name varchar(120) NOT NULL,
			customer_email varchar(190) NOT NULL,
			description varchar(255) NOT NULL DEFAULT '',
			amount bigint(20) unsigned NOT NULL DEFAULT 0,
			currency varchar(3) NOT NULL,
			due_date bigint(20) unsigned NOT NULL DEFAULT 0,
			paid_at bigint(20) unsigned NOT NULL DEFAULT 0,
			last_reminder varchar(20) NOT NULL DEFAULT '',
			created_at bigint(20) unsigned NOT NULL DEFAULT 0,
			subtotal bigint(20) unsigned NOT NULL DEFAULT 0,
			tax bigint(20) unsigned NOT NULL DEFAULT 0,
			customer_address varchar(400) NOT NULL DEFAULT '',
			customer_state varchar(40) NOT NULL DEFAULT '',
			customer_gstin varchar(15) NOT NULL DEFAULT '',
			customer_country varchar(60) NOT NULL DEFAULT '',
			template_id varchar(40) NOT NULL DEFAULT '',
			items longtext NULL,
			tax_rate decimal(5,2) NOT NULL DEFAULT 0,
			inter_state tinyint(1) unsigned NOT NULL DEFAULT 0,
			export_type varchar(5) NOT NULL DEFAULT '',
			round_off int(11) NOT NULL DEFAULT 0,
			fx_rate decimal(12,4) NOT NULL DEFAULT 0,
			reverse_charge tinyint(1) unsigned NOT NULL DEFAULT 0,
			cancelled_at bigint(20) unsigned NOT NULL DEFAULT 0,
			received bigint(20) unsigned NOT NULL DEFAULT 0,
			cancel_reason varchar(255) NOT NULL DEFAULT '',
			payment_link varchar(255) NOT NULL DEFAULT '',
			payment_link_provider varchar(20) NOT NULL DEFAULT '',
			payment_link_id varchar(64) NOT NULL DEFAULT '',
			irn varchar(64) NOT NULL DEFAULT '',
			irn_ack_no varchar(20) NOT NULL DEFAULT '',
			irn_ack_date varchar(30) NOT NULL DEFAULT '',
			irn_qr text NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY invoice_no (invoice_no),
			KEY due_date (due_date)
		) $charset;";
		dbDelta( $sql );

		$customers = $wpdb->prefix . 'morasdash_customers';
		$sql       = "CREATE TABLE $customers (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source varchar(20) NOT NULL,
			external_key varchar(150) NOT NULL,
			name varchar(120) NOT NULL,
			email varchar(190) NOT NULL,
			address varchar(400) NOT NULL DEFAULT '',
			state varchar(40) NOT NULL DEFAULT '',
			gstin varchar(15) NOT NULL DEFAULT '',
			synced_at bigint(20) unsigned NOT NULL DEFAULT 0,
			template_id varchar(40) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			UNIQUE KEY source_key (source, external_key),
			KEY email (email)
		) $charset;";
		dbDelta( $sql );

		// One row per payment (manual, gateway or bank), with any TDS the customer deducted.
		$payments = $wpdb->prefix . 'morasdash_invoice_payments';
		$sql      = "CREATE TABLE $payments (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			invoice_id bigint(20) unsigned NOT NULL,
			amount bigint(20) unsigned NOT NULL DEFAULT 0,
			tds bigint(20) unsigned NOT NULL DEFAULT 0,
			tds_section varchar(10) NOT NULL DEFAULT '',
			tan varchar(10) NOT NULL DEFAULT '',
			method varchar(12) NOT NULL DEFAULT 'other',
			reference varchar(64) NOT NULL DEFAULT '',
			paid_on bigint(20) unsigned NOT NULL DEFAULT 0,
			note varchar(255) NOT NULL DEFAULT '',
			source varchar(20) NOT NULL DEFAULT 'manual',
			external_id varchar(64) NOT NULL,
			created_at bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY source_external (source, external_id),
			KEY invoice_id (invoice_id),
			KEY paid_on (paid_on)
		) $charset;";
		dbDelta( $sql );
		// Invoices paid before payments were recorded count as fully received.
		$wpdb->query( "UPDATE $invoices SET received = amount WHERE paid_at > 0 AND received = 0" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.

		update_option( 'morasdash_db_version', self::VERSION, false );
	}
}
