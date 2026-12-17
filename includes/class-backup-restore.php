<?php
/**
 * Streams a full SQL export of the WordPress database. Requires administrator rights and a
 * nonce. The MorasDash settings row is excluded so API keys never leave the site in a dump.
 * The export still contains password hashes and other personal data: store it securely.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names come from $wpdb->prefix and plugin constants, never from request data; values are passed through prepare() or format arrays.

class MorasDash_Backup_Restore {

	const ACTION = 'morasdash_backup';
	const BATCH  = 500;

	/** Written in the dump header. Dumps without it came from 4.0.0 or earlier and may hold % placeholders. */
	const FORMAT_MARKER = 'morasdash-dump-format: 2';

	public function init() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_export' ) );
	}

	public function handle_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to export the database.', 'morasdash' ), 403 );
		}
		check_admin_referer( 'morasdash_backup' );

		nocache_headers();
		header( 'Content-Type: application/sql; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="backup-' . gmdate( 'Y-m-d-His' ) . '.sql"' );
		$this->dump(
			function ( $chunk ) {
				echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SQL dump streamed as a file download, not HTML.
			}
		); // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	/** Writes the SQL dump in chunks through $write. Used for downloads and scheduled files. */
	public function dump( $write ) {
		global $wpdb;
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$write( "-- MorasDash database export\n" );
		$write( '-- Generated: ' . gmdate( 'c' ) . "\n" );
		$write( '-- ' . self::FORMAT_MARKER . "\n" );
		$write( "-- morasdash_settings (API keys) is excluded.\n" );

		$tables = $wpdb->get_col( 'SHOW TABLES' );
		foreach ( $tables as $table ) {
			if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
				continue;
			}
			$create = $wpdb->get_row( "SHOW CREATE TABLE `$table`", ARRAY_N );
			if ( ! $create ) {
				continue;
			}
			$write( "\n\nDROP TABLE IF EXISTS `$table`;\n" . $create[1] . ";\n" );

			$offset = 0;
			do {
				$rows = $wpdb->get_results(
					$wpdb->prepare( "SELECT * FROM `$table` LIMIT %d OFFSET %d", self::BATCH, $offset ),
					ARRAY_N
				);
				foreach ( $rows as $row ) {
					if ( $table === $wpdb->options && isset( $row[1] ) && $row[1] === MorasDash_Settings::OPTION ) {
						continue;
					}
					$values = array_map( array( $this, 'sql_value' ), $row );
					$write( 'INSERT INTO `' . $table . '` VALUES(' . implode( ',', $values ) . ");\n" );
				}
				$offset += self::BATCH;
			} while ( count( $rows ) === self::BATCH );
		}
	}

	/** @param mixed $value Raw column value. @return string SQL literal. */
	public function sql_value( $value ) {
		global $wpdb;
		if ( $value === null ) {
			return 'NULL';
		}
		// _real_escape() swaps every % for a per-request placeholder that wpdb only strips from queries it
		// runs in this request. This text goes to a file, so put the real % back.
		return "'" . $wpdb->remove_placeholder_escape( $wpdb->_real_escape( (string) $value ) ) . "'";
	}
}
