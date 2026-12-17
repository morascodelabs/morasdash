<?php
/**
 * Plugin Name: MorasDash
 * Plugin URI:  https://morascode.in
 * Description: Invoicing and payments dashboard for WordPress. Unlimited GST invoices with PDF, UPI QR and PayPal.me links, email templates, customers, login protection, two-factor sign-in and backups.
 * Version:     4.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author:      Morascode Vision Labs
 * Author URI:  https://morascode.in
 * Text Domain: morasdash
 * Domain Path: /languages
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MORASDASH_VERSION', '4.0.0' );
define( 'MORASDASH_DB_VERSION', '10' );
define( 'MORASDASH_FILE', __FILE__ );
define( 'MORASDASH_DIR', plugin_dir_path( __FILE__ ) );
define( 'MORASDASH_URL', plugin_dir_url( __FILE__ ) );

/**
 * Load core classes and start the loader. Runs early so every module, and the MorasDashPro
 * add-on when it is installed, can use settings.
 */
function morasdash_boot() {
	load_plugin_textdomain( 'morasdash', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

	$core = array(
		'includes/class-crypto.php',
		'includes/class-settings.php',
		'database/migrations.php',
		'includes/class-loader.php',
	);
	foreach ( $core as $file ) {
		require_once MORASDASH_DIR . $file;
	}

	$loader = new MorasDash_Loader();
	$loader->init();
}
add_action( 'plugins_loaded', 'morasdash_boot', 5 );

/**
 * Create or upgrade the activity-log table when the schema version changes.
 */
function morasdash_maybe_migrate() {
	if ( get_option( 'morasdash_db_version' ) === MORASDASH_DB_VERSION ) {
		return;
	}
	require_once MORASDASH_DIR . 'database/migrations.php';
	MorasDash_Migration::run();
}
add_action( 'plugins_loaded', 'morasdash_maybe_migrate', 6 );
register_activation_hook( __FILE__, 'morasdash_maybe_migrate' );
register_activation_hook(
	__FILE__,
	function () {
		// Opens the setup wizard once. Needs only a short-lived flag, so no classes are loaded here.
		set_transient( 'morasdash_setup_redirect', 1, 5 * MINUTE_IN_SECONDS );
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'morasdash_prune_logs' );
		wp_clear_scheduled_hook( 'morasdash_customers_sync' );
	}
);
