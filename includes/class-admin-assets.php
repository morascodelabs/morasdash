<?php
/**
 * Enqueues admin styles and scripts.
 *
 * Everything loads only on MorasDash screens. WordPress core screens (Plugins, Users, Login
 * and the rest) receive no styles or scripts from this plugin, and no external requests are made.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MorasDash_Admin_Assets {

	/** Body class that scopes the design system to MorasDash screens. */
	const BODY_CLASS = 'mds-ui';

	public function init() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 999 );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
	}

	/**
	 * Whether the current admin request is one of this plugin's screens.
	 *
	 * @return bool
	 */
	public static function is_plugin_screen() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return strpos( $page, 'morasdash' ) === 0;
	}

	/**
	 * Adds the design-system class to the admin body on plugin screens only.
	 *
	 * @param string $classes Existing body classes.
	 * @return string
	 */
	public function body_class( $classes ) {
		if ( self::is_plugin_screen() ) {
			$classes .= ' ' . self::BODY_CLASS;
		}
		return $classes;
	}

	public function enqueue( $hook ) {
		if ( ! self::is_plugin_screen() ) {
			return;
		}

		$url     = MORASDASH_URL . 'admin/';
		$version = MORASDASH_VERSION;

		wp_enqueue_style( 'morasdash-ui', $url . 'css/mds-ui.css', array(), $version );
		wp_enqueue_style( 'morasdash-app', $url . 'css/app.css', array( 'morasdash-ui' ), $version );

		wp_enqueue_script( 'morasdash-main', $url . 'js/dashboard-admin.js', array(), $version, true );
		wp_localize_script(
			'morasdash-main',
			'morasDash',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'morasdash-nonce' ),
			)
		);
		wp_enqueue_script( 'morasdash-payments', $url . 'js/payments.js', array( 'jquery', 'morasdash-main' ), $version, true );
	}
}
