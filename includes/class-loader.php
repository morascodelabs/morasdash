<?php
/**
 * Loads every module, then registers the admin menu. Each page declares the capability
 * it needs, so WordPress itself enforces access.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MorasDash_Loader {

	/** File => class. Classes with an init() method are instantiated and initialised. */
	private static $modules = array(
		'includes/class-ui.php'                      => null,
		'includes/class-admin-assets.php'            => 'MorasDash_Admin_Assets',
		'includes/class-theme-manager.php'           => 'MorasDash_Theme_Manager',
		'includes/class-white-label.php'             => 'MorasDash_White_Label',
		'includes/class-login-customizer.php'        => 'MorasDash_Login_Customizer',
		'includes/class-widgets.php'                 => 'MorasDash_Widgets',
		'includes/class-performance-optimizer.php'   => 'MorasDash_Performance_Optimizer',
		'includes/class-activity-logger.php'         => 'MorasDash_Activity_Logger',
		'includes/class-security-scanner.php'        => null,
		'includes/security/class-totp.php'           => null,
		'includes/security/class-login-guard.php'    => 'MorasDash_Login_Guard',
		'includes/security/class-two-factor.php'     => 'MorasDash_Two_Factor',
		'includes/security/class-backup-codes.php'   => null,
		'includes/payments/class-money.php'          => null,
		'includes/class-payment-global.php'          => 'MorasDash_Payment_Global',
		'includes/class-payment-india.php'           => 'MorasDash_Payment_India',
		'includes/billing/class-billing-admin.php'   => 'MorasDash_Billing_Admin',
		'includes/billing/class-email-templates.php' => null,
		'includes/billing/class-mailer.php'          => 'MorasDash_Mailer',
		'includes/billing/class-customers.php'       => 'MorasDash_Customers',
		'includes/billing/class-billing-setup.php'   => 'MorasDash_Billing_Setup',
		'includes/billing/class-oauth-consent.php'   => null,
		'includes/billing/class-oauth-mail.php'      => 'MorasDash_OAuth_Mail',
		'includes/class-setup.php'                   => 'MorasDash_Setup',
		'includes/class-tour.php'                    => 'MorasDash_Tour',
		'includes/class-backup-restore.php'          => 'MorasDash_Backup_Restore',
		'includes/class-backup-local.php'            => 'MorasDash_Backup_Local',
		'includes/class-language-india.php'          => 'MorasDash_Language_India',
		'includes/class-rest.php'                    => 'MorasDash_REST',
		'includes/payments/class-qr.php'             => null,
		'includes/class-app.php'                     => 'MorasDash_App',
	);

	/**
	 * slug => array( page title, menu title, capability, view file ). The view file is relative to
	 * admin/pages/ in this plugin, or an absolute path supplied by an add-on through the
	 * morasdash_pages filter.
	 */
	private static function pages() {
		// Order is the sidebar order: money first, then site and system.
		$pages = array(
			'morasdash-dashboard'      => array( 'Overview', 'Overview', 'manage_options', 'dashboard-page.php' ),
			'morasdash-billing'        => array( 'Invoices', 'Invoices', 'manage_options', 'billing-page.php' ),
			'morasdash-billing-setup'  => array( 'Invoice setup', 'Invoice setup', 'manage_options', 'billing-setup-page.php' ),
			'morasdash-payments'       => array( 'PayPal.me', 'PayPal.me', 'manage_options', 'payments-global-page.php' ),
			'morasdash-payments-india' => array( 'UPI', 'UPI', 'manage_options', 'payments-india-page.php' ),
			'morasdash-activity'       => array( 'Activity', 'Activity', 'manage_options', 'activity-log-page.php' ),
			'morasdash-security'       => array( 'Security', 'Security', 'manage_options', 'security-page.php' ),
			'morasdash-performance'    => array( 'Performance', 'Performance', 'manage_options', 'performance-page.php' ),
			'morasdash-backup'         => array( 'Backup', 'Backup', 'manage_options', 'backup-page.php' ),
			'morasdash-whitelabel'     => array( 'Branding', 'Branding', 'manage_options', 'white-label-page.php' ),
			'morasdash-design'         => array( 'Interface', 'Interface', 'manage_options', 'design-customizer-page.php' ),
			'morasdash-widgets'        => array( 'Widgets', 'Widgets', 'manage_options', 'widgets-page.php' ),
			'morasdash-app'            => array( 'App', 'App', 'manage_options', 'app-page.php' ),
			'morasdash-settings'       => array( 'Settings', 'Settings', 'manage_options', 'settings-page.php' ),
			'morasdash-setup'          => array( 'Setup', 'Setup', 'manage_options', 'setup-page.php' ),
		);
		$filtered = apply_filters( 'morasdash_pages', $pages );
		return is_array( $filtered ) ? $filtered : $pages;
	}

	public function init() {
		foreach ( self::$modules as $file => $class ) {
			$path = MORASDASH_DIR . $file;
			if ( ! file_exists( $path ) ) {
				continue;
			}
			require_once $path;
			if ( $class && class_exists( $class ) ) {
				$module = new $class();
				if ( method_exists( $module, 'init' ) ) {
					$module->init();
				}
			}
		}

		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		do_action( 'morasdash_modules_loaded' );
	}

	public function register_menus() {
		$pages = self::pages();
		$first = 'morasdash-dashboard';

		add_menu_page(
			'MorasDash',
			'MorasDash',
			$pages[ $first ][2],
			$first,
			$this->callback( $pages[ $first ][3] ),
			'dashicons-superhero',
			2
		);

		foreach ( $pages as $slug => $page ) {
			add_submenu_page(
				$first,
				'MorasDash — ' . $page[0],
				$page[1],
				$page[2],
				$slug,
				$this->callback( $page[3] )
			);
		}
	}

	private function callback( $file ) {
		return function () use ( $file ) {
			$absolute = strpos( $file, '/' ) === 0 || (bool) preg_match( '#^[A-Za-z]:[\\\\/]#', $file );
			$path     = $absolute ? $file : MORASDASH_DIR . 'admin/pages/' . $file;
			if ( basename( $file ) === 'setup-page.php' ) {
				// The wizard is a full-screen flow with its own chrome.
				include $path;
				return;
			}
			echo '<div class="wrap">';
			if ( file_exists( $path ) ) {
				include $path;
			} else {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'This page is missing from the plugin.', 'morasdash' ) . '</p></div>';
			}
			echo '</div>';
		};
	}
}
