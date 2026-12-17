<?php
/**
 * Customer directory. Customers come from three places: WordPress users, an external MySQL or PostgreSQL
 * database, and manual entry on an invoice. Each row keeps its source, so an import can refresh its own rows.
 *
 * External database safety:
 * - The connector only builds one SELECT. Table and column names must match a strict identifier pattern and
 *   are quoted for the driver. Admins never enter raw SQL.
 * - Use a read-only database user. The connector has no write code path.
 * - The password is encrypted at rest and is never shown again.
 * The SQL builder and validation are pure functions, unit tested.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.RestrictedClasses.mysql__PDO,WordPress.DB.DirectDatabaseQuery -- the optional external customer database is not the WordPress database, so $wpdb cannot be used. It is read-only and set up by an administrator.

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names come from $wpdb->prefix and plugin constants, never from request data; values are passed through prepare() or format arrays.

require_once __DIR__ . '/class-invoice-model.php';
require_once __DIR__ . '/class-billing-log.php';

class MorasDash_Customers {

	const OPTION_CONNECTOR = 'morasdash_db_connector'; // plain settings
	const OPTION_SECRET    = 'morasdash_db_secret';    // encrypted password
	const OPTION_LAST      = 'morasdash_customers_last_run';
	const CRON_SYNC        = 'morasdash_customers_sync';
	const MAX_IMPORT       = 5000; // rows per import run; the admin is told when the table has more
	const IDENT            = '/^[A-Za-z_][A-Za-z0-9_\-]{0,63}$/'; // letters, digits, _ and -; always quoted before use
	const FIELDS           = array( 'id', 'name', 'email', 'address', 'state', 'gstin' );

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'morasdash_customers';
	}

	/* ---------- Pure: connector rules ---------- */

	/** Pure: quotes a validated identifier for the driver. Returns null when the name is not allowed. */
	public static function quote( $driver, $name ) {
		if ( ! preg_match( self::IDENT, (string) $name ) ) {
			return null;
		}
		return $driver === 'pgsql' ? '"' . $name . '"' : '`' . $name . '`';
	}

	/**
	 * Pure: the single SELECT used for an import. $cols maps the fields (id, name, email, address, state) to
	 * column names. The name and email columns are required. Returns [ sql, error ].
	 */
	public static function select_sql( $driver, $table, array $cols, $limit ) {
		if ( ! in_array( $driver, array( 'mysql', 'pgsql' ), true ) ) {
			return array( null, 'Choose MySQL or PostgreSQL.' );
		}
		$t = self::quote( $driver, $table );
		if ( $t === null ) {
			return array( null, 'The table name may only contain letters, digits and underscores.' );
		}
		if ( empty( $cols['name'] ) || empty( $cols['email'] ) ) {
			return array( null, 'Map the name and email columns.' );
		}
		$parts = array();
		foreach ( self::FIELDS as $field ) {
			if ( empty( $cols[ $field ] ) ) {
				continue;
			}
			$c = self::quote( $driver, $cols[ $field ] );
			if ( $c === null ) {
				return array( null, "The column for '$field' may only contain letters, digits and underscores." );
			}
			$parts[] = $c . ' AS ' . $field;
		}
		$lim = max( 1, min( self::MAX_IMPORT, (int) $limit ) );
		return array( 'SELECT ' . implode( ', ', $parts ) . ' FROM ' . $t . ' LIMIT ' . $lim, '' );
	}

	/** Pure: validates the connector form. Returns [ ok, data | error ]. The password is not included. */
	public static function connector_input( array $in ) {
		$driver = (string) ( $in['driver'] ?? '' );
		if ( ! in_array( $driver, array( 'mysql', 'pgsql' ), true ) ) {
			return array(
				'ok'    => false,
				'error' => 'Choose MySQL or PostgreSQL.',
			);
		}
		$host = trim( (string) ( $in['host'] ?? '' ) );
		if ( ! preg_match( '/^[A-Za-z0-9.\-]{1,190}$/', $host ) ) {
			return array(
				'ok'    => false,
				'error' => 'Enter the database host name or IP address.',
			);
		}
		$raw_port = trim( (string) ( $in['port'] ?? '' ) );
		if ( $raw_port === '' ) {
			$raw_port = (string) ( $driver === 'pgsql' ? 5432 : 3306 );
		}
		$port = filter_var(
			$raw_port,
			FILTER_VALIDATE_INT,
			array(
				'options' => array(
					'min_range' => 1,
					'max_range' => 65535,
				),
			)
		);
		if ( $port === false ) {
			return array(
				'ok'    => false,
				'error' => 'The port must be a number from 1 to 65535.',
			);
		}
		$data = array(
			'driver' => $driver,
			'host'   => $host,
			'port'   => (int) $port,
		);
		foreach ( array( 'database', 'table' ) as $k ) {
			$v = trim( (string) ( $in[ $k ] ?? '' ) );
			if ( ! preg_match( self::IDENT, $v ) ) {
				return array(
					'ok'    => false,
					'error' => "The $k name may only contain letters, digits and underscores.",
				);
			}
			$data[ $k ] = $v;
		}
		$user = trim( (string) ( $in['username'] ?? '' ) );
		if ( $user === '' || mb_strlen( $user ) > 100 ) {
			return array(
				'ok'    => false,
				'error' => 'Enter the database user name. Use a read-only user.',
			);
		}
		$data['username'] = $user;
		$map              = array();
		foreach ( self::FIELDS as $f ) {
			$v = trim( (string) ( $in[ 'col_' . $f ] ?? '' ) );
			if ( $v !== '' && ! preg_match( self::IDENT, $v ) ) {
				return array(
					'ok'    => false,
					'error' => "The column for '$f' may only contain letters, digits and underscores.",
				);
			}
			$map[ $f ] = $v;
		}
		if ( $map['name'] === '' || $map['email'] === '' ) {
			return array(
				'ok'    => false,
				'error' => 'Map the name and email columns.',
			);
		}
		$data['cols'] = $map;
		return array(
			'ok'   => true,
			'data' => $data,
		);
	}

	/** Pure: a state as its official GST name, or the original text (40 characters) when it is not recognised. */
	public static function state( $value ) {
		$name = MorasDash_GST_States::name( $value );
		return $name !== '' ? $name : mb_substr( trim( (string) $value ), 0, 40 );
	}

	/** Pure: a valid GSTIN in capitals, or '' (an invalid one is dropped rather than blocking the import). */
	public static function gstin( $value ) {
		$g = strtoupper( preg_replace( '/\s+/', '', (string) $value ) );
		return MorasDash_GST_States::gstin_valid( $g ) ? $g : '';
	}

	/** Pure: a lowercased, validated email, or null. */
	public static function clean_email( $value ) {
		$email = strtolower( trim( (string) $value ) );
		if ( strlen( $email ) > 190 || filter_var( $email, FILTER_VALIDATE_EMAIL ) === false ) {
			return null;
		}
		return $email;
	}

	/** Pure: one fetched row to a customer row, or null when the email is not valid. */
	public static function from_external_row( array $row ) {
		$email = self::clean_email( $row['email'] ?? '' );
		$name  = mb_substr( trim( (string) ( $row['name'] ?? '' ) ), 0, 120 );
		if ( $email === null || $name === '' ) {
			return null;
		}
		return array(
			'external_key' => mb_substr( (string) ( $row['id'] ?? $email ), 0, 150 ),
			'name'         => $name,
			'email'        => $email,
			'address'      => MorasDash_Invoice_Model::text_block( $row['address'] ?? '', 400 ),
			'state'        => self::state( $row['state'] ?? '' ),
			'gstin'        => self::gstin( $row['gstin'] ?? '' ),
		);
	}

	/** Pure: write privileges granted on one table, from MySQL SHOW GRANTS lines. An empty list means read-only. */
	public static function mysql_write_privileges( array $grant_lines, $db, $table ) {
		$write = array( 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'DROP', 'ALTER', 'REPLACE', 'TRUNCATE' );
		$found = array();
		foreach ( $grant_lines as $line ) {
			if ( ! preg_match( '/^GRANT (.+?) ON (.+?) TO /i', (string) $line, $m ) ) {
				continue;
			}
			$scope   = $m[2];
			$applies = $scope === '*.*' || $scope === '`' . $db . '`.*' || $scope === '`' . $db . '`.`' . $table . '`';
			if ( ! $applies ) {
				continue;
			}
			foreach ( preg_split( '/\s*,\s*/', $m[1] ) as $priv ) {
				$p = strtoupper( trim( $priv ) );
				if ( $p === 'ALL PRIVILEGES' || in_array( $p, $write, true ) ) {
					$found[] = $p;
				}
			}
		}
		return array_values( array_unique( $found ) );
	}

	/* ---------- WordPress side ---------- */

	public function init() {
		add_action( self::CRON_SYNC, array( __CLASS__, 'scheduled_run' ) );
		if ( ! wp_next_scheduled( self::CRON_SYNC ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_SYNC );
		}
	}

	/** Daily: WordPress users, then the external import when a connector is saved. */
	public static function scheduled_run() {
		self::sync_wordpress();
		if ( self::connector() ) {
			self::import_external();
		}
	}

	/**
	 * Copies every customer and subscriber into the directory (paged). Customers removed from WordPress are
	 * removed here too, but only after a run that found users. Returns the number synced.
	 */
	public static function sync_wordpress() {
		$started = time();
		$rows    = array();
		for ( $page = 1; ; $page++ ) {
			$users = get_users(
				array(
					'role__in' => array( 'customer', 'subscriber' ),
					'number'   => 500,
					'paged'    => $page,
					'fields'   => 'all',
				)
			);
			foreach ( $users as $u ) {
				$rows[] = self::wp_row( $u );
			}
			if ( count( $users ) < 500 ) {
				break;
			}
		}
		$rows = array_values( array_filter( $rows ) );
		self::upsert( $rows );
		$removed = count( $rows ) > 0 ? self::sweep( 'WordPress', $started ) : 0;
		self::record_run( 'WordPress users', count( $rows ), 0, $removed, 'ok' );
		return count( $rows );
	}

	/** Maps one WordPress user to a directory row, or null when the email or name is not usable. */
	private static function wp_row( $u ) {
		$name  = trim( $u->display_name ?: ( $u->first_name . ' ' . $u->last_name ) );
		$addr  = trim(
			implode(
				', ',
				array_filter(
					array(
						get_user_meta( $u->ID, 'billing_address_1', true ),
						get_user_meta( $u->ID, 'billing_city', true ),
						get_user_meta( $u->ID, 'billing_postcode', true ),
					)
				)
			)
		);
		$email = self::clean_email( $u->user_email );
		if ( $email === null || $name === '' ) {
			return null;
		}
		return array(
			'source'       => 'wordpress',
			'external_key' => (string) $u->ID,
			'name'         => mb_substr( $name, 0, 120 ),
			'email'        => $email,
			'address'      => MorasDash_Invoice_Model::text_block( $addr, 400 ),
			'state'        => self::state( get_user_meta( $u->ID, 'billing_state', true ) ),
			'gstin'        => '',
		);
	}

	/** Upserts rows keyed by (source, external_key). Stamps synced_at so stale rows can be found. */
	public static function upsert( array $rows ) {
		global $wpdb;
		$t   = self::table();
		$now = time();
		foreach ( $rows as $r ) {
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO $t (source, external_key, name, email, address, state, gstin, synced_at) VALUES (%s, %s, %s, %s, %s, %s, %s, %d)
				 ON DUPLICATE KEY UPDATE name = VALUES(name), email = VALUES(email), address = VALUES(address), state = VALUES(state), gstin = VALUES(gstin), synced_at = VALUES(synced_at)",
					$r['source'],
					$r['external_key'],
					$r['name'],
					$r['email'],
					$r['address'],
					$r['state'],
					$r['gstin'] ?? '',
					$now
				)
			);
		}
	}

	/** Deletes rows from one source that a run did not see (synced before $started). Returns the count. */
	private static function sweep( $source, $started ) {
		global $wpdb;
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE source = %s AND synced_at < %d', $source, $started ) );
	}

	/** Remembers the last run for the setup screen and the activity log. */
	private static function record_run( $source, $imported, $skipped, $removed, $status ) {
		update_option(
			self::OPTION_LAST,
			array(
				'source'   => $source,
				'at'       => time(),
				'imported' => (int) $imported,
				'skipped'  => (int) $skipped,
				'removed'  => (int) $removed,
				'status'   => $status,
			),
			false
		);
		MorasDash_Billing_Log::add( 'Customers synced from ' . $source, sprintf( '%d imported, %d skipped, %d removed (%s)', $imported, $skipped, $removed, $status ) );
	}

	public static function last_run() {
		$r = get_option( self::OPTION_LAST, array() );
		return is_array( $r ) ? $r : array();
	}

	public static function list_customers( $limit = 300 ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' ORDER BY name ASC LIMIT %d', (int) $limit ), ARRAY_A ) ?: array();
	}

	/** Is there a customer record with this email? */
	public static function has_email( $email ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . self::table() . ' WHERE email = %s LIMIT 1', (string) $email ) );
	}

	public static function find( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', (int) $id ), ARRAY_A );
	}

	/** Sets the invoice template a customer gets by default. An empty id clears it. */
	public static function set_template( $customer_id, $template_id ) {
		global $wpdb;
		$tid = preg_match( '/^[A-Za-z0-9_\-]{0,40}$/', (string) $template_id ) ? (string) $template_id : '';
		return false !== $wpdb->update( self::table(), array( 'template_id' => $tid ), array( 'id' => (int) $customer_id ), array( '%s' ), array( '%d' ) );
	}

	/**
	 * Fills blank invoice fields from a saved customer, and the customer's default template when the form
	 * did not pick one. Fields the admin typed are kept.
	 */
	public static function apply_to_invoice( array $in, $customer_id ) {
		if ( (int) $customer_id <= 0 ) {
			return $in;
		}
		$c = self::find( $customer_id );
		if ( ! $c ) {
			return $in;
		}
		foreach ( array(
			'customer_name'    => 'name',
			'customer_email'   => 'email',
			'customer_address' => 'address',
			'customer_state'   => 'state',
			'customer_gstin'   => 'gstin',
		) as $field => $col ) {
			if ( trim( (string) ( $in[ $field ] ?? '' ) ) === '' ) {
				$in[ $field ] = $c[ $col ];
			}
		}
		if ( trim( (string) ( $in['template_id'] ?? '' ) ) === '' && ! empty( $c['template_id'] ) ) {
			$in['template_id'] = $c['template_id'];
		}
		return $in;
	}

	/* ---------- External database ---------- */

	public static function connector() {
		$c = get_option( self::OPTION_CONNECTOR, array() );
		return is_array( $c ) ? $c : array();
	}

	public static function save_connector( array $in ) {
		$r = self::connector_input( $in );
		if ( ! $r['ok'] ) {
			return $r;
		}
		update_option( self::OPTION_CONNECTOR, $r['data'], false );
		$pw = (string) ( $in['password'] ?? '' );
		if ( $pw !== '' ) {
			update_option( self::OPTION_SECRET, MorasDash_Crypto::encrypt( $pw ), false );
		}
		MorasDash_Billing_Log::add( 'Customer database settings saved', $r['data']['driver'] . ' ' . $r['data']['database'] . '.' . $r['data']['table'] );
		return array( 'ok' => true );
	}

	private static function pdo_connect( array $c ) {
		if ( ! class_exists( 'PDO' ) || ! in_array( $c['driver'], PDO::getAvailableDrivers(), true ) ) {
			throw new RuntimeException( 'The PHP ' . $c['driver'] . ' PDO driver is not installed on this server.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- message is escaped where it is shown.
		}
		$dsn = $c['driver'] === 'pgsql'
			? sprintf( 'pgsql:host=%s;port=%d;dbname=%s', $c['host'], $c['port'], $c['database'] )
			: sprintf( 'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], $c['port'], $c['database'] );
		$pw  = get_option( self::OPTION_SECRET, '' );
		return new PDO(
			$dsn,
			$c['username'],
			MorasDash_Crypto::decrypt( (string) $pw ),
			array(
				PDO::ATTR_ERRMODE          => PDO::ERRMODE_EXCEPTION,
				PDO::ATTR_EMULATE_PREPARES => false,
				PDO::ATTR_TIMEOUT          => 5,
			)
		);
	}

	/**
	 * Checks the connection, that the table and mapped columns can be read, and whether the database user can
	 * write to the table (a warning, since the import itself never writes). Returns [ ok, error, warnings ].
	 */
	public static function test_connection() {
		$c = self::connector();
		if ( ! $c ) {
			return array( false, 'Save the database settings first.', array() );
		}
		try {
			$pdo               = self::pdo_connect( $c );
			list( $sql, $err ) = self::select_sql( $c['driver'], $c['table'], $c['cols'], 1 );
			if ( $sql === null ) {
				return array( false, $err, array() );
			}
			$pdo->query( $sql )->fetchAll();
		} catch ( Throwable $e ) {
			return array( false, 'Could not connect or read the table. Check the names and the user\'s SELECT permission. (' . mb_substr( $e->getMessage(), 0, 160 ) . ')', array() );
		}
		return array( true, '', self::write_warnings( $c ) );
	}

	/** Lists write privileges the database user has on the table. Returns warning strings (empty when read-only). */
	private static function write_warnings( array $c ) {
		try {
			$pdo = self::pdo_connect( $c );
			if ( $c['driver'] === 'mysql' ) {
				$found = self::mysql_write_privileges( $pdo->query( 'SHOW GRANTS FOR CURRENT_USER()' )->fetchAll( PDO::FETCH_COLUMN ), $c['database'], $c['table'] );
			} else {
				$st = $pdo->prepare( "SELECT CASE WHEN has_table_privilege(?, 'INSERT') OR has_table_privilege(?, 'UPDATE') OR has_table_privilege(?, 'DELETE') THEN 1 ELSE 0 END AS w" );
				$st->execute( array( $c['table'], $c['table'], $c['table'] ) );
				$found = (string) $st->fetchColumn() === '1' ? array( 'INSERT/UPDATE/DELETE' ) : array();
			}
		} catch ( Throwable $e ) {
			return array( 'Could not check the database user\'s permissions. Make sure it is read-only.' );
		}
		if ( ! $found ) {
			return array();
		}
		return array( 'This database user can change the table (' . implode( ', ', $found ) . '). The import only reads, but use a user with SELECT permission alone.' );
	}

	/**
	 * Imports customers from the external table, then removes external customers that are no longer there
	 * (only after a complete run with at least one row). Returns [ imported, skipped, error ].
	 */
	public static function import_external() {
		$c = self::connector();
		if ( ! $c ) {
			return array( 0, 0, 'Save the database settings first.' );
		}
		list( $sql, $err ) = self::select_sql( $c['driver'], $c['table'], $c['cols'], self::MAX_IMPORT );
		if ( $sql === null ) {
			return array( 0, 0, $err );
		}
		$started = time();
		try {
			$rows = self::pdo_connect( $c )->query( $sql )->fetchAll( PDO::FETCH_ASSOC );
		} catch ( Throwable $e ) {
			self::record_run( 'external database', 0, 0, 0, 'failed' );
			return array( 0, 0, 'Import failed: ' . mb_substr( $e->getMessage(), 0, 200 ) );
		}
		$out     = array();
		$skipped = 0;
		foreach ( $rows as $row ) {
			$m = self::from_external_row( $row );
			if ( $m === null ) {
				++$skipped;
				continue;
			}
			$out[] = array_merge( array( 'source' => 'external' ), $m );
		}
		self::upsert( $out );
		$truncated = count( $rows ) >= self::MAX_IMPORT;
		$removed   = ( ! $truncated && count( $rows ) > 0 ) ? self::sweep( 'external', $started ) : 0;
		self::record_run( 'external database', count( $out ), $skipped, $removed, $truncated ? 'partial' : 'ok' );
		return array( count( $out ), $skipped, '' );
	}
}
