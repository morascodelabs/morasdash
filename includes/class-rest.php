<?php
/**
 * REST API for the MorasDash app (namespace morasdash/v1).
 *
 * The app connects with a WordPress Application Password that the site owner approves at
 * wp-admin/authorize-application.php; the password stays on the owner's device. Every route needs a
 * user who can manage_options. Browser apps must also come from an allowed origin (Settings); native
 * apps send no Origin header. The owner can turn app access off.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names come from $wpdb->prefix; values go through prepare().

class MorasDash_REST {

	const NS = 'morasdash/v1';

	/** Identifies application passwords made for the MorasDash app (passed as app_id when connecting). */
	const APP_ID = '2a82827d-1f25-4e20-936b-4358a22d239f';

	const RATE_PER_MINUTE = 120;
	const MAX_ORIGINS     = 20;

	public function init() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_filter(
			'rest_allowed_cors_headers',
			function ( $headers ) {
				$headers[] = 'Idempotency-Key';
				return $headers;
			}
		);
	}

	/* ---------- Pure helpers ---------- */

	/** Pure: allowed origins from text (one per line or comma separated). https only, except localhost. */
	public static function parse_origins( $text ) {
		$out = array();
		foreach ( preg_split( '/[\s,]+/', strtolower( (string) $text ) ) as $o ) {
			$o = rtrim( $o, '/' );
			if ( preg_match( '#^https://[a-z0-9.-]+(:\d{1,5})?$#', $o ) || preg_match( '#^http://(localhost|127\.0\.0\.1)(:\d{1,5})?$#', $o ) ) {
				$out[ $o ] = true;
			}
		}
		return array_slice( array_keys( $out ), 0, self::MAX_ORIGINS );
	}

	/** Pure: true when a request's Origin may use the API. No Origin (native app, server) is allowed. */
	public static function origin_allowed( $origin, array $allowed, $home ) {
		$origin = rtrim( strtolower( trim( (string) $origin ) ), '/' );
		if ( $origin === '' ) {
			return true;
		}
		$p    = parse_url( strtolower( (string) $home ) );
		$self = isset( $p['scheme'], $p['host'] ) ? $p['scheme'] . '://' . $p['host'] . ( isset( $p['port'] ) ? ':' . $p['port'] : '' ) : '';
		return $origin === $self || in_array( $origin, $allowed, true );
	}

	/** Pure: [page, per_page, offset] clamped to 1..100 per page. */
	public static function paging( $page, $per_page, $default = 25 ) {
		$per  = (int) $per_page > 0 ? min( 100, (int) $per_page ) : $default;
		$page = max( 1, (int) $page );
		return array( $page, $per, ( $page - 1 ) * $per );
	}

	/** Pure: an Idempotency-Key header value, or '' when missing or malformed. */
	public static function idempotency_key( $value ) {
		$v = trim( (string) $value );
		return preg_match( '/^[A-Za-z0-9_-]{8,64}$/', $v ) ? $v : '';
	}

	/** Pure: SQL condition for an invoice status filter (see MorasDash_Invoice_Summary::status). */
	public static function status_sql( $status ) {
		switch ( $status ) {
			case 'paid':
				return 'cancelled_at = 0 AND paid_at > 0';
			case 'cancelled':
				return 'cancelled_at > 0';
			case 'unpaid':
				return 'cancelled_at = 0 AND paid_at = 0';
			case 'overdue':
				return 'cancelled_at = 0 AND paid_at = 0 AND due_date > 0 AND due_date < %d';
		}
		return '1=1';
	}

	/* ---------- Access ---------- */

	public static function enabled() {
		return (bool) MorasDash_Settings::get( 'app_access', 1 );
	}

	/** Permission check for every route: app access on, allowed origin, admin user, rate limit. */
	public static function permission( WP_REST_Request $req ) {
		if ( ! self::enabled() ) {
			return new WP_Error( 'morasdash_app_off', __( 'App access is turned off on this site.', 'morasdash' ), array( 'status' => 403 ) );
		}
		$allowed = self::parse_origins( MorasDash_Settings::get( 'app_origins', '' ) );
		if ( ! self::origin_allowed( (string) $req->get_header( 'origin' ), $allowed, home_url() ) ) {
			return new WP_Error( 'morasdash_origin', __( 'This app address is not allowed. Add it under MorasDash Settings, App access.', 'morasdash' ), array( 'status' => 403 ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Sign in as a site administrator.', 'morasdash' ), array( 'status' => rest_authorization_required_code() ) );
		}
		$key   = 'morasdash_rl_' . get_current_user_id() . '_' . (int) floor( time() / 60 );
		$count = (int) get_transient( $key ) + 1;
		set_transient( $key, $count, 2 * MINUTE_IN_SECONDS );
		if ( $count > self::RATE_PER_MINUTE ) {
			return new WP_Error( 'morasdash_rate', __( 'Too many requests. Try again in a minute.', 'morasdash' ), array( 'status' => 429 ) );
		}
		return true;
	}

	/* ---------- Routes ---------- */

	public function routes() {
		$perm  = array( __CLASS__, 'permission' );
		$paged = array(
			'page'     => array(
				'type'    => 'integer',
				'default' => 1,
			),
			'per_page' => array(
				'type'    => 'integer',
				'default' => 25,
			),
		);
		$get   = array(
			'hello'    => 'hello',
			'summary'  => 'summary',
			'updates'  => 'updates',
			'security' => 'security',
		);
		foreach ( $get as $path => $cb ) {
			register_rest_route(
				self::NS,
				'/' . $path,
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, $cb ),
					'permission_callback' => $perm,
				)
			);
		}
		register_rest_route(
			self::NS,
			'/backups',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'backups' ),
					'permission_callback' => $perm,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'backup_now' ),
					'permission_callback' => $perm,
				),
			)
		);
		register_rest_route(
			self::NS,
			'/activity',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'activity' ),
				'permission_callback' => $perm,
				'args'                => $paged,
			)
		);
		register_rest_route(
			self::NS,
			'/invoices',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'invoices' ),
				'permission_callback' => $perm,
				'args'                => $paged + array(
					'status' => array(
						'type'    => 'string',
						'enum'    => array( 'all', 'unpaid', 'overdue', 'paid', 'cancelled' ),
						'default' => 'all',
					),
					'search' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/invoices/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'invoice' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/invoices/(?P<id>\d+)/payments',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'add_payment' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/customers',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'customers' ),
				'permission_callback' => $perm,
				'args'                => $paged + array(
					'search' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/connected-apps',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'connected_apps' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/connected-apps/(?P<uuid>[a-f0-9-]{36})',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( __CLASS__, 'disconnect_app' ),
				'permission_callback' => $perm,
			)
		);
		do_action( 'morasdash_rest_routes', self::NS, $perm ); // the paid add-on adds its routes here
	}

	/* ---------- Handlers ---------- */

	/** Site identity and what the app may show. The app calls this right after connecting. */
	public static function hello() {
		$user     = wp_get_current_user();
		$features = array( 'summary', 'updates', 'backups', 'security', 'activity', 'invoices', 'payments', 'customers' );
		return array(
			'site'     => array(
				'name' => get_bloginfo( 'name' ),
				'url'  => home_url(),
				'icon' => get_site_icon_url( 192 ),
			),
			'versions' => array(
				'wordpress' => get_bloginfo( 'version' ),
				'morasdash' => MORASDASH_VERSION,
				'pro'       => defined( 'MORASDASHPRO_VERSION' ) ? MORASDASHPRO_VERSION : null,
			),
			'user'     => array(
				'id'   => (int) $user->ID,
				'name' => $user->display_name,
			),
			'features' => apply_filters( 'morasdash_rest_features', $features ),
			'time'     => time(),
		);
	}

	public static function summary() {
		$now      = time();
		$rows     = MorasDash_Billing_Store::invoice_totals_rows();
		$backups  = MorasDash_Backup_Local::list_backups();
		$warnings = 0;
		foreach ( MorasDash_Security_Scanner::scan() as $check ) {
			$warnings += $check['status'] === 'pass' ? 0 : 1;
		}
		$updates = self::update_list();
		return array(
			'invoices'    => array(
				'totals' => MorasDash_Invoice_Summary::totals( $rows, $now ),
				'counts' => MorasDash_Invoice_Summary::counts( $rows, $now ),
			),
			'updates'     => array(
				'plugins' => count( $updates['plugins'] ),
				'themes'  => count( $updates['themes'] ),
				'core'    => $updates['core'] !== null,
			),
			'last_backup' => $backups ? max( $backups ) : null,
			'security'    => array( 'warnings' => $warnings ),
			'time'        => $now,
		);
	}

	/** Pending updates, read from WordPress's own update checks (no new network calls). */
	private static function update_list() {
		$out     = array(
			'plugins' => array(),
			'themes'  => array(),
			'core'    => null,
		);
		$plugins = get_site_transient( 'update_plugins' );
		foreach ( (array) ( $plugins->response ?? array() ) as $file => $u ) {
			$out['plugins'][] = array(
				'file'        => (string) $file,
				'slug'        => (string) ( $u->slug ?? '' ),
				'new_version' => (string) ( $u->new_version ?? '' ),
			);
		}
		$themes = get_site_transient( 'update_themes' );
		foreach ( (array) ( $themes->response ?? array() ) as $slug => $u ) {
			$out['themes'][] = array(
				'slug'        => (string) $slug,
				'new_version' => (string) ( $u['new_version'] ?? '' ),
			);
		}
		$core = get_site_transient( 'update_core' );
		foreach ( (array) ( $core->updates ?? array() ) as $u ) {
			if ( ( $u->response ?? '' ) === 'upgrade' ) {
				$out['core'] = (string) $u->current;
				break;
			}
		}
		return $out;
	}

	public static function updates() {
		return self::update_list();
	}

	public static function security() {
		return array( 'checks' => MorasDash_Security_Scanner::scan() );
	}

	public static function backups() {
		$list = MorasDash_Backup_Local::list_backups();
		arsort( $list );
		$out = array();
		foreach ( $list as $name => $time ) {
			$out[] = array(
				'name' => $name,
				'time' => $time,
				'size' => (int) filesize( MorasDash_Backup_Local::dir() . '/' . $name ),
			);
		}
		return array( 'backups' => $out );
	}

	/** Takes a backup now. At most one every 10 minutes per site. */
	public static function backup_now() {
		if ( get_transient( 'morasdash_app_backup_lock' ) ) {
			return new WP_Error( 'morasdash_backup_busy', __( 'A backup was taken in the last 10 minutes. Try again later.', 'morasdash' ), array( 'status' => 429 ) );
		}
		set_transient( 'morasdash_app_backup_lock', 1, 10 * MINUTE_IN_SECONDS );
		$name = ( new MorasDash_Backup_Local() )->create();
		if ( ! $name ) {
			return new WP_Error( 'morasdash_backup_failed', __( 'The backup could not be written.', 'morasdash' ), array( 'status' => 500 ) );
		}
		MorasDash_Billing_Log::add( 'Backup taken from the app', $name, 'App: ' );
		return array(
			'name' => $name,
			'time' => time(),
		);
	}

	public static function activity( WP_REST_Request $req ) {
		global $wpdb;
		list( $page, $per, $offset ) = self::paging( $req['page'], $req['per_page'] );
		$table                       = MorasDash_Migration::table();
		$rows                        = $wpdb->get_results( $wpdb->prepare( "SELECT id, user_id, action, details, ip_address, created_at FROM $table ORDER BY id DESC LIMIT %d OFFSET %d", $per, $offset ), ARRAY_A ) ?: array();
		return array(
			'items' => $rows,
			'page'  => $page,
			'total' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" ),
		);
	}

	/** Fields of an invoice the app needs. */
	private static function invoice_out( array $inv, $now ) {
		return array(
			'id'           => (int) $inv['id'],
			'invoice_no'   => $inv['invoice_no'],
			'customer'     => array(
				'name'  => $inv['customer_name'],
				'email' => $inv['customer_email'],
				'gstin' => $inv['customer_gstin'] ?? '',
			),
			'description'  => $inv['description'],
			'currency'     => $inv['currency'],
			'amount'       => (int) $inv['amount'],
			'received'     => (int) ( $inv['received'] ?? 0 ),
			'balance'      => MorasDash_Payments::balance( $inv ),
			'status'       => MorasDash_Invoice_Summary::status( $inv, $now ),
			'created_at'   => (int) $inv['created_at'],
			'due_date'     => (int) $inv['due_date'],
			'paid_at'      => (int) $inv['paid_at'],
			'payment_link' => $inv['payment_link'] ?? '',
			'irn'          => $inv['irn'] ?? '',
		);
	}

	public static function invoices( WP_REST_Request $req ) {
		global $wpdb;
		$now                         = time();
		list( $page, $per, $offset ) = self::paging( $req['page'], $req['per_page'] );
		$table                       = MorasDash_Billing_Store::invoices_table();
		$where                       = self::status_sql( (string) $req['status'] );
		$args                        = strpos( $where, '%d' ) !== false ? array( $now ) : array();
		$search                      = trim( (string) $req['search'] );
		if ( $search !== '' ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$where .= ' AND ( invoice_no LIKE %s OR customer_name LIKE %s OR customer_email LIKE %s )';
			$args   = array_merge( $args, array( $like, $like, $like ) );
		}
		$count_sql = "SELECT COUNT(*) FROM $table WHERE $where";
		$total     = (int) $wpdb->get_var( $args ? $wpdb->prepare( $count_sql, $args ) : $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared when it has placeholders.
		$rows      = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE $where ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $per, $offset ) ) ), ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $where holds only fixed SQL and placeholders.
		return array(
			'items' => array_map(
				function ( $inv ) use ( $now ) {
					return self::invoice_out( $inv, $now );
				},
				$rows
			),
			'page'  => $page,
			'total' => $total,
		);
	}

	public static function invoice( WP_REST_Request $req ) {
		$inv = MorasDash_Billing_Store::find_invoice( (int) $req['id'] );
		if ( ! $inv ) {
			return new WP_Error( 'morasdash_not_found', __( 'Invoice not found.', 'morasdash' ), array( 'status' => 404 ) );
		}
		$out             = self::invoice_out( $inv, time() );
		$out['payments'] = MorasDash_Payments::for_invoice( (int) $inv['id'] );
		return $out;
	}

	/**
	 * Records a payment. Body as the Record payment form (amount, paid_on, method, reference, tds,
	 * tds_section, tan). Needs an Idempotency-Key header: a retried request records nothing twice.
	 */
	public static function add_payment( WP_REST_Request $req ) {
		$key = self::idempotency_key( $req->get_header( 'idempotency_key' ) );
		if ( $key === '' ) {
			return new WP_Error( 'morasdash_idempotency', __( 'Send an Idempotency-Key header (8 to 64 letters, digits, - or _).', 'morasdash' ), array( 'status' => 400 ) );
		}
		$inv = MorasDash_Billing_Store::find_invoice( (int) $req['id'] );
		if ( ! $inv ) {
			return new WP_Error( 'morasdash_not_found', __( 'Invoice not found.', 'morasdash' ), array( 'status' => 404 ) );
		}
		$ext  = 'app-' . get_current_user_id() . '-' . $key;
		$done = self::payment_by_external( $ext );
		if ( $done ) {
			return self::invoice( $req ); // already recorded by an earlier try
		}
		$now = time();
		$r   = MorasDash_Payments::input( (array) $req->get_json_params() + (array) $req->get_body_params(), $inv, $now );
		if ( ! $r['ok'] ) {
			return new WP_Error( 'morasdash_invalid', $r['error'], array( 'status' => 422 ) );
		}
		if ( ! MorasDash_Payments::add( (int) $inv['id'], $r['data'], $now, 'app', $ext ) && ! self::payment_by_external( $ext ) ) {
			return new WP_Error( 'morasdash_failed', __( 'The payment could not be saved.', 'morasdash' ), array( 'status' => 500 ) );
		}
		MorasDash_Billing_Log::add( 'Payment recorded from the app', (string) $inv['invoice_no'] );
		$res = rest_ensure_response( self::invoice( $req ) );
		$res->set_status( 201 );
		return $res;
	}

	private static function payment_by_external( $ext ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . MorasDash_Payments::table() . " WHERE source = 'app' AND external_id = %s", $ext ) );
	}

	public static function customers( WP_REST_Request $req ) {
		global $wpdb;
		list( $page, $per, $offset ) = self::paging( $req['page'], $req['per_page'] );
		$table                       = MorasDash_Customers::table();
		$search                      = trim( (string) $req['search'] );
		$where                       = '1=1';
		$args                        = array();
		if ( $search !== '' ) {
			$like  = '%' . $wpdb->esc_like( $search ) . '%';
			$where = '( name LIKE %s OR email LIKE %s )';
			$args  = array( $like, $like );
		}
		$count_sql = "SELECT COUNT(*) FROM $table WHERE $where";
		return array(
			'items' => $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE $where ORDER BY name ASC LIMIT %d OFFSET %d", array_merge( $args, array( $per, $offset ) ) ), ARRAY_A ) ?: array(), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL and placeholders.
			'page'  => $page,
			'total' => (int) $wpdb->get_var( $args ? $wpdb->prepare( $count_sql, $args ) : $count_sql ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared when it has placeholders.
		);
	}

	/** The current user's devices connected through the MorasDash app. */
	public static function connected_apps() {
		$out = array();
		foreach ( WP_Application_Passwords::get_user_application_passwords( get_current_user_id() ) as $p ) {
			if ( ( $p['app_id'] ?? '' ) === self::APP_ID ) {
				$out[] = array(
					'uuid'      => $p['uuid'],
					'name'      => $p['name'],
					'created'   => (int) $p['created'],
					'last_used' => $p['last_used'] ? (int) $p['last_used'] : null,
				);
			}
		}
		return array( 'apps' => $out );
	}

	/** Disconnects one device (deletes its application password). */
	public static function disconnect_app( WP_REST_Request $req ) {
		$uid  = get_current_user_id();
		$uuid = (string) $req['uuid'];
		$p    = WP_Application_Passwords::get_user_application_password( $uid, $uuid );
		if ( ! $p || ( $p['app_id'] ?? '' ) !== self::APP_ID ) {
			return new WP_Error( 'morasdash_not_found', __( 'No connected app with that id.', 'morasdash' ), array( 'status' => 404 ) );
		}
		WP_Application_Passwords::delete_application_password( $uid, $uuid );
		MorasDash_Billing_Log::add( 'App disconnected', $p['name'], 'App: ' );
		return array( 'deleted' => true );
	}
}
