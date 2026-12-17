<?php
/**
 * The MorasDash app for this site: an installable web app (PWA) for administrators.
 *
 * Served from the site's own address so it can be installed on a phone or desktop:
 *   /?morasdash-app=1         the app (sign-in required, administrators only)
 *   /?morasdash-app=manifest  web app manifest
 *   /?morasdash-app=sw        service worker (caches only the app's own files; no site data)
 * The app reads and writes through the morasdash/v1 REST API with the signed-in user's cookie.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

class MorasDash_App {

	const QUERY = 'morasdash-app';

	public function init() {
		add_action( 'template_redirect', array( $this, 'serve' ), 0 );
	}

	public static function url( $what = '1' ) {
		return add_query_arg( self::QUERY, $what, home_url( '/' ) );
	}

	/** Files the service worker keeps for offline start. */
	public static function shell() {
		$base = MORASDASH_URL . 'admin/app/';
		$v    = '?v=' . rawurlencode( MORASDASH_VERSION );
		return array( $base . 'app.css' . $v, $base . 'app.js' . $v, $base . 'icon-192.png' );
	}

	public function serve() {
		$what = isset( $_GET[ self::QUERY ] ) ? sanitize_key( wp_unslash( $_GET[ self::QUERY ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		if ( $what === '' ) {
			return;
		}
		if ( $what === 'manifest' ) {
			$this->manifest();
		} elseif ( $what === 'sw' ) {
			$this->service_worker();
		} else {
			$this->page();
		}
		exit;
	}

	private function manifest() {
		$name  = wp_strip_all_tags( get_bloginfo( 'name' ) ) ?: 'MorasDash';
		$icons = array();
		$site  = array( get_site_icon_url( 192 ), get_site_icon_url( 512 ) );
		if ( $site[0] && $site[1] ) {
			$icons[] = array(
				'src'   => $site[0],
				'sizes' => '192x192',
			);
			$icons[] = array(
				'src'   => $site[1],
				'sizes' => '512x512',
			);
		} else {
			foreach ( array( 192, 512 ) as $s ) {
				$icons[] = array(
					'src'     => MORASDASH_URL . 'admin/app/icon-' . $s . '.png',
					'sizes'   => $s . 'x' . $s,
					'type'    => 'image/png',
					'purpose' => 'any maskable',
				);
			}
		}
		$path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		header( 'Cache-Control: public, max-age=3600' );
		echo wp_json_encode(
			array(
				'id'               => $path . '?' . self::QUERY . '=1',
				'name'             => $name,
				'short_name'       => mb_substr( $name, 0, 12 ),
				'description'      => __( 'Your site, invoices and payments, from MorasDash.', 'morasdash' ),
				'start_url'        => self::url(),
				'scope'            => $path ?: '/',
				'display'          => 'standalone',
				'background_color' => '#07090b',
				'theme_color'      => '#0b2a2c',
				'icons'            => $icons,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
	}

	private function service_worker() {
		$src = (string) file_get_contents( MORASDASH_DIR . 'admin/app/sw.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- plugin file.
		$cfg = array(
			'version' => MORASDASH_VERSION,
			'shell'   => self::shell(),
			'offline' => __( 'You are offline. The app will work again when you reconnect.', 'morasdash' ),
		);
		header( 'Content-Type: text/javascript; charset=utf-8' );
		header( 'Cache-Control: no-cache' );
		echo 'self.MORASDASH = ' . wp_json_encode( $cfg, JSON_UNESCAPED_SLASHES ) . ";\n" . $src; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON and a plugin JavaScript file.
	}

	private function page() {
		if ( ! is_user_logged_in() ) {
			auth_redirect(); // back here after signing in
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'The MorasDash app is for site administrators.', 'morasdash' ), 403 );
		}
		if ( ! MorasDash_REST::enabled() ) {
			wp_die( esc_html__( 'App access is turned off. Turn it on under MorasDash, Settings.', 'morasdash' ), 403 );
		}
		$nonce  = base64_encode( random_bytes( 16 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- CSP nonce.
		$plugin = wp_parse_url( MORASDASH_URL );
		$assets = $plugin['scheme'] . '://' . $plugin['host'] . ( isset( $plugin['port'] ) ? ':' . $plugin['port'] : '' );
		$rest   = wp_parse_url( rest_url() );
		$api    = $rest['scheme'] . '://' . $rest['host'] . ( isset( $rest['port'] ) ? ':' . $rest['port'] : '' );
		nocache_headers();
		header( 'Cache-Control: no-store' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'Referrer-Policy: same-origin' );
		header( "Content-Security-Policy: default-src 'self'; script-src 'self' $assets 'nonce-$nonce'; style-src 'self' $assets; img-src 'self' $assets data: https:; connect-src 'self' $api; manifest-src 'self'; worker-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'self'" );
		$user = wp_get_current_user();
		$cfg  = array(
			'root'     => esc_url_raw( rest_url( MorasDash_REST::NS . '/' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'site'     => get_bloginfo( 'name' ),
			'home'     => home_url( '/' ),
			'admin'    => admin_url(),
			'user'     => $user->display_name,
			'sw'       => self::url( 'sw' ),
			'methods'  => MorasDash_Payments::METHODS,
			'sections' => MorasDash_Payments::TDS_SECTIONS,
			'locale'   => str_replace( '_', '-', get_user_locale() ),
			't'        => self::strings(),
		);
		$v    = rawurlencode( MORASDASH_VERSION );
		$base = MORASDASH_URL . 'admin/app/';
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0b2a2c">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( get_bloginfo( 'name' ) ); ?></title>
<link rel="manifest" href="<?php echo esc_url( self::url( 'manifest' ) ); ?>">
<link rel="apple-touch-icon" href="<?php echo esc_url( get_site_icon_url( 180 ) ?: $base . 'icon-192.png' ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( $base . 'app.css?v=' . $v ); ?>">
</head>
<body>
<div id="app" aria-live="polite"><p class="boot"><?php esc_html_e( 'Loading…', 'morasdash' ); ?></p></div>
<script nonce="<?php echo esc_attr( $nonce ); ?>">window.MDS = <?php echo wp_json_encode( $cfg, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ); ?>;</script>
<script src="<?php echo esc_url( $base . 'app.js?v=' . $v ); ?>" defer></script>
</body>
</html>
		<?php
	}

	/** Interface text, translated here so the app needs no translation files of its own. */
	private static function strings() {
		return array(
			'home'           => __( 'Home', 'morasdash' ),
			'invoices'       => __( 'Invoices', 'morasdash' ),
			'site'           => __( 'Site', 'morasdash' ),
			'activity'       => __( 'Activity', 'morasdash' ),
			'owed'           => __( 'Owed to you', 'morasdash' ),
			'overdue'        => __( 'Overdue', 'morasdash' ),
			'paid'           => __( 'Paid', 'morasdash' ),
			'unpaid'         => __( 'Unpaid', 'morasdash' ),
			'cancelled'      => __( 'Cancelled', 'morasdash' ),
			'all'            => __( 'All', 'morasdash' ),
			'updates'        => __( 'Updates', 'morasdash' ),
			'no_updates'     => __( 'Everything is up to date.', 'morasdash' ),
			'core_update'    => __( 'WordPress %s is available.', 'morasdash' ),
			'update_now'     => __( 'Update in WordPress', 'morasdash' ),
			'backups'        => __( 'Backups', 'morasdash' ),
			'last_backup'    => __( 'Last backup', 'morasdash' ),
			'never'          => __( 'Never', 'morasdash' ),
			'backup_now'     => __( 'Take a backup now', 'morasdash' ),
			'backup_done'    => __( 'Backup saved.', 'morasdash' ),
			'security'       => __( 'Security', 'morasdash' ),
			'warnings'       => __( 'Security warnings', 'morasdash' ),
			'all_good'       => __( 'All checks pass.', 'morasdash' ),
			'search'         => __( 'Search invoices', 'morasdash' ),
			'none'           => __( 'Nothing here yet.', 'morasdash' ),
			'more'           => __( 'Load more', 'morasdash' ),
			'due_label'      => __( 'Due date', 'morasdash' ),
			'total'          => __( 'Amount', 'morasdash' ),
			'balance'        => __( 'Still owed', 'morasdash' ),
			'payments'       => __( 'Payments', 'morasdash' ),
			'record'         => __( 'Record payment', 'morasdash' ),
			'amount'         => __( 'Amount received', 'morasdash' ),
			'date'           => __( 'Date received', 'morasdash' ),
			'method'         => __( 'Method', 'morasdash' ),
			'reference'      => __( 'UTR or reference', 'morasdash' ),
			'tds'            => __( 'TDS deducted (optional)', 'morasdash' ),
			'tds_section'    => __( 'TDS section', 'morasdash' ),
			'save'           => __( 'Save payment', 'morasdash' ),
			'saved'          => __( 'Payment recorded.', 'morasdash' ),
			'back'           => __( 'Back', 'morasdash' ),
			'open_admin'     => __( 'Open in WordPress', 'morasdash' ),
			'error'          => __( 'Something went wrong. Pull to refresh or try again.', 'morasdash' ),
			'offline'        => __( 'You are offline. Showing nothing new until you reconnect.', 'morasdash' ),
			'retry'          => __( 'Try again', 'morasdash' ),
			'hello'          => __( 'Hello, %s', 'morasdash' ),
			'open_invoices'  => __( '%d open', 'morasdash' ),
			'plugins_themes' => __( 'Plugins %1$d, themes %2$d', 'morasdash' ),
		);
	}
}
