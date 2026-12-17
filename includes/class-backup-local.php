<?php
/**
 * Local database backups: "Back up now", the list of backups, download and delete.
 *
 * Backups are written to wp-content/morasdash-backups/, which is blocked from the web (Apache and
 * IIS rules, plus an index file). Files get random names. The MorasDashPro add-on adds schedules,
 * retention, off-site copies and restore through the morasdash_backup_created action and the
 * morasdash_backup_row_actions action.
 * The pure helper valid_name is unit tested in tests/run-backup.php.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- every handler checks the nonce and capability before any input is read.

class MorasDash_Backup_Local {

	const DIR_NAME     = 'morasdash-backups';
	const NAME_PATTERN = '/^morasdash-\d{8}-\d{6}-[a-f0-9]{12}\.sql(\.gz)?$/';

	/** Pure: a backup filename is only ever this shape. Anything else is refused. */
	public static function valid_name( $name ) {
		return is_string( $name ) && (bool) preg_match( self::NAME_PATTERN, $name );
	}

	public static function dir() {
		return trailingslashit( WP_CONTENT_DIR ) . self::DIR_NAME;
	}

	/** Creates the folder and the files that block direct web access. */
	public static function prepare_dir() {
		$dir = self::dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$files = array(
			'.htaccess'  => "Require all denied\nDeny from all\n",
			'web.config' => '<?xml version="1.0" encoding="UTF-8"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>',
			'index.php'  => "<?php\n// Silence is golden.\n",
		);
		foreach ( $files as $name => $content ) {
			if ( ! file_exists( $dir . '/' . $name ) ) {
				file_put_contents( $dir . '/' . $name, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
		return $dir;
	}

	public static function list_backups() {
		$dir = self::dir();
		$out = array();
		if ( ! is_dir( $dir ) ) {
			return $out;
		}
		foreach ( glob( $dir . '/*.sql*' ) ?: array() as $path ) {
			$name = basename( $path );
			if ( self::valid_name( $name ) ) {
				$out[ $name ] = (int) filemtime( $path );
			}
		}
		return $out;
	}

	public function init() {
		add_action( 'admin_post_morasdash_backup_delete', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_morasdash_backup_download', array( $this, 'handle_download' ) );
		add_action( 'admin_post_morasdash_backup_now', array( $this, 'handle_now' ) );
	}

	/** Writes one backup and returns its name, or null on failure. */
	public function create() {
		$dir      = self::prepare_dir();
		$name     = 'morasdash-' . gmdate( 'Ymd-His' ) . '-' . bin2hex( random_bytes( 6 ) ) . '.sql' . ( function_exists( 'gzopen' ) ? '.gz' : '' );
		$path     = $dir . '/' . $name;
		$exporter = new MorasDash_Backup_Restore();
		$gz       = function_exists( 'gzopen' ) ? gzopen( $path, 'wb9' ) : false;
		$handle   = $gz ?: fopen( $path, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $handle ) {
			return null;
		}
		$write = function ( $chunk ) use ( $handle, $gz ) {
			if ( $gz ) {
				gzwrite( $handle, $chunk );
			} else {
				fwrite( $handle, $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		};
		$exporter->dump( $write );
		if ( $gz ) {
			gzclose( $handle );
		} else {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return $name;
	}

	/** Takes the safety snapshot taken before every restore. Returns its name, or null. */
	public static function snapshot_before_restore() {
		$local = new self();
		return $local->create();
	}

	private function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage backups.', 'morasdash' ), 403 );
		}
		check_admin_referer( $action );
	}

	public function handle_now() {
		$this->guard( 'morasdash_backup_now' );
		$name = $this->create();
		/**
		 * Fires after a backup file is written. The add-on prunes old files and copies off-site here.
		 *
		 * @param string|null $name Backup filename, or null when the backup failed.
		 */
		do_action( 'morasdash_backup_created', $name );
		wp_safe_redirect( add_query_arg( 'morasdash_notice', $name ? 'created' : 'failed', admin_url( 'admin.php?page=morasdash-backup' ) ) );
		exit;
	}

	public function handle_delete() {
		$this->guard( 'morasdash_backup_delete' );
		$name = isset( $_GET['file'] ) ? sanitize_file_name( wp_unslash( $_GET['file'] ) ) : '';
		if ( self::valid_name( $name ) && file_exists( self::dir() . '/' . $name ) ) {
			wp_delete_file( self::dir() . '/' . $name );
		}
		wp_safe_redirect( add_query_arg( 'morasdash_notice', 'deleted', admin_url( 'admin.php?page=morasdash-backup' ) ) );
		exit;
	}

	public function handle_download() {
		$this->guard( 'morasdash_backup_download' );
		$name = isset( $_GET['file'] ) ? sanitize_file_name( wp_unslash( $_GET['file'] ) ) : '';
		$path = self::dir() . '/' . $name;
		if ( ! self::valid_name( $name ) || ! is_file( $path ) ) {
			wp_die( esc_html__( 'Backup not found.', 'morasdash' ), 404 );
		}
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}
