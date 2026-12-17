<?php
/**
 * Styles the wp-login.php screen and, if configured, redirects it to a custom login page.
 * Admins can still reach the native form with ?wp_native=1 in case the custom page breaks.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- read-only flags on the public login page; nothing is changed.

class MorasDash_Login_Customizer {

	public function init() {
		add_action( 'login_enqueue_scripts', array( $this, 'custom_login_css' ) );
		add_filter( 'login_headerurl', array( $this, 'header_url' ) );
		add_filter( 'login_headertext', array( $this, 'header_text' ) );
		add_action( 'login_init', array( $this, 'maybe_redirect' ) );
	}

	public function header_url() {
		return home_url();
	}

	public function header_text() {
		return 'MorasCode';
	}

	public function custom_login_css() {
		$logo      = MorasDash_Settings::get( 'custom_logo_url' );
		$logo_rule = $logo !== ''
			? "background-image:url('" . esc_url( $logo ) . "') !important;background-size:contain !important;width:300px !important;height:80px !important;"
			: '';
		?>
		<style type="text/css">
			body.login { background-color: #0f172a !important; font-family: 'Inter', sans-serif; }
			.login h1 a { <?php echo $logo_rule; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_url above ?> }
			.login form { background: #1e293b !important; border: 1px solid #334155 !important; border-radius: 12px; }
			.login label { color: #cbd5e1 !important; }
			.login input[type=text], .login input[type=password] { background: #020617 !important; border: 1px solid #334155 !important; color: #fff !important; border-radius: 6px !important; }
			.wp-core-ui .button-primary { background: #3b82f6 !important; border: none; border-radius: 6px; font-weight: 600; }
		</style>
		<?php
	}

	public function maybe_redirect() {
		$target = MorasDash_Settings::get( 'custom_login_url' );
		if ( $target === '' || is_user_logged_in() ) {
			return;
		}
		if ( ! empty( $_GET['wp_native'] ) || ! empty( $_GET['action'] ) || ( isset( $_SERVER['REQUEST_METHOD'] ) && $_SERVER['REQUEST_METHOD'] !== 'GET' ) ) {
			return;
		}
		if ( strpos( $target, 'wp-login.php' ) !== false ) {
			return;
		}
		$args = array();
		if ( ! empty( $_GET['redirect_to'] ) ) {
			$args['redirect_to'] = esc_url_raw( wp_unslash( $_GET['redirect_to'] ) );
		}
		wp_redirect( add_query_arg( $args, $target ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- admin-configured https target
		exit;
	}
}
