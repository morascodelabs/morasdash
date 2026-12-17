<?php
/**
 * Admin bar logo and footer text. Login-page branding lives in class-login-customizer.php.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MorasDash_White_Label {

	public function init() {
		add_action( 'admin_bar_menu', array( $this, 'update_admin_bar' ), 999 );
		add_filter( 'admin_footer_text', array( $this, 'custom_footer' ) );
		add_filter( 'update_footer', '__return_empty_string', 11 );
	}

	public function update_admin_bar( $wp_admin_bar ) {
		$wp_admin_bar->remove_node( 'wp-logo' );

		$logo  = MorasDash_Settings::get( 'custom_logo_url' );
		$title = $logo !== ''
			? '<img src="' . esc_url( $logo ) . '" alt="" style="height:24px;width:auto;vertical-align:middle;">'
			: esc_html__( 'MorasCode', 'morasdash' );

		$wp_admin_bar->add_node(
			array(
				'id'    => 'morascode-brand',
				'title' => $title,
				'href'  => admin_url( 'admin.php?page=morasdash-dashboard' ),
			)
		);
	}

	public function custom_footer() {
		return '<span style="color:#64748b;">' . esc_html__( 'Powered by MorasCode', 'morasdash' ) . '</span>';
	}
}
