<?php
/**
 * Dashboard tweaks (hide Welcome panel and Site Health) and a live system-status widget.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MorasDash_Widgets {

	public function init() {
		add_action( 'wp_dashboard_setup', array( $this, 'tweak_dashboard' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'register_status_widget' ) );
		add_action( 'admin_head-index.php', array( $this, 'hide_welcome_css' ) );
	}

	public function tweak_dashboard() {
		if ( MorasDash_Settings::get( 'hide_site_health' ) ) {
			remove_meta_box( 'dashboard_site_health', 'dashboard', 'normal' );
		}
	}

	public function hide_welcome_css() {
		if ( MorasDash_Settings::get( 'hide_welcome' ) ) {
			echo '<style>#welcome-panel{display:none!important}</style>';
		}
	}

	public function register_status_widget() {
		wp_add_dashboard_widget( 'morasdash_status', 'MorasDash system status', array( $this, 'render_status_widget' ) );
	}

	public function render_status_widget() {
		global $wp_version;
		$rows = array(
			__( 'WordPress', 'morasdash' )      => $wp_version,
			__( 'PHP', 'morasdash' )            => PHP_VERSION,
			__( 'Memory in use', 'morasdash' )  => size_format( memory_get_usage() ),
			__( 'Plugin version', 'morasdash' ) => MORASDASH_VERSION,
		);
		echo '<ul class="morasdash-status-list">';
		foreach ( $rows as $label => $value ) {
			echo '<li><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( (string) $value ) . '</li>';
		}
		echo '</ul>';
	}
}
