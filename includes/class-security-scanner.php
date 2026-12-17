<?php
/**
 * Read-only configuration checks. It never changes files or options.
 * Each check returns id, label, status (pass|warn), and a plain-English detail.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MorasDash_Security_Scanner {

	public function init() {}

	/** @return array<int, array{id:string,label:string,status:string,detail:string}> */
	public static function scan() {
		global $wpdb;
		$results = array();

		$add = function ( $id, $label, $ok, $pass_detail, $warn_detail ) use ( &$results ) {
			$results[] = array(
				'id'     => $id,
				'label'  => $label,
				'status' => $ok ? 'pass' : 'warn',
				'detail' => $ok ? $pass_detail : $warn_detail,
			);
		};

		$add(
			'wp_debug',
			__( 'Debug mode', 'morasdash' ),
			! ( defined( 'WP_DEBUG' ) && WP_DEBUG ),
			__( 'WP_DEBUG is off.', 'morasdash' ),
			__( 'WP_DEBUG is on. Turn it off on production sites to avoid leaking errors.', 'morasdash' )
		);

		$add(
			'file_edit',
			__( 'Theme and plugin file editor', 'morasdash' ),
			defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT,
			__( 'The built-in file editor is disabled.', 'morasdash' ),
			__( 'Set DISALLOW_FILE_EDIT to true in wp-config.php.', 'morasdash' )
		);

		$add(
			'admin_user',
			__( 'Default "admin" username', 'morasdash' ),
			! username_exists( 'admin' ),
			__( 'No user named "admin" exists.', 'morasdash' ),
			__( 'A user named "admin" exists. It is a common brute-force target; rename or remove it.', 'morasdash' )
		);

		$add(
			'ssl',
			__( 'HTTPS', 'morasdash' ),
			is_ssl(),
			__( 'This request is served over HTTPS.', 'morasdash' ),
			__( 'This request is not HTTPS. Serve the site and admin over TLS.', 'morasdash' )
		);

		$add(
			'force_ssl_admin',
			__( 'Force SSL for admin', 'morasdash' ),
			defined( 'FORCE_SSL_ADMIN' ) && FORCE_SSL_ADMIN,
			__( 'Admin logins are forced over HTTPS.', 'morasdash' ),
			__( 'Set FORCE_SSL_ADMIN to true in wp-config.php.', 'morasdash' )
		);

		$add(
			'php_version',
			__( 'PHP version', 'morasdash' ),
			version_compare( PHP_VERSION, '8.1', '>=' ),
			/* translators: %s: PHP version */
			sprintf( __( 'PHP %s is supported.', 'morasdash' ), PHP_VERSION ),
			/* translators: %s: PHP version */
			sprintf( __( 'PHP %s is end-of-life or close to it. Upgrade to 8.1 or newer.', 'morasdash' ), PHP_VERSION )
		);

		$add(
			'db_prefix',
			__( 'Database table prefix', 'morasdash' ),
			$wpdb->prefix !== 'wp_',
			__( 'A custom table prefix is in use.', 'morasdash' ),
			__( 'The default "wp_" table prefix is in use. A custom prefix makes SQL injection attacks less effective.', 'morasdash' )
		);

		$config = ABSPATH . 'wp-config.php';
		$perms  = file_exists( $config ) ? substr( sprintf( '%o', fileperms( $config ) ), -3 ) : '';
		$add(
			'config_perms',
			__( 'wp-config.php permissions', 'morasdash' ),
			$perms !== '' && substr( $perms, -1 ) === '0',
			__( 'wp-config.php is not readable by other users on this server.', 'morasdash' ),
			$perms === ''
				? __( 'wp-config.php could not be found at the expected path.', 'morasdash' )
				: /* translators: %s: octal file mode */
					sprintf( __( 'wp-config.php mode is %s. Restrict it to 600 or 640.', 'morasdash' ), $perms )
		);

		$add(
			'auto_updates',
			__( 'Automatic updates', 'morasdash' ),
			! ( defined( 'AUTOMATIC_UPDATER_DISABLED' ) && AUTOMATIC_UPDATER_DISABLED ),
			__( 'Automatic updates are enabled.', 'morasdash' ),
			__( 'Automatic updates are disabled in wp-config.php. Security updates will need manual installation.', 'morasdash' )
		);

		return $results;
	}
}
