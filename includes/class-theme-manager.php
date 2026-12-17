<?php
/**
 * Injects the chosen accent colour as a CSS variable on MorasDash screens.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MorasDash_Theme_Manager {

	public function init() {
		// Runs after Admin Assets (priority 999) so the stylesheet is already registered.
		add_action( 'admin_enqueue_scripts', array( $this, 'inject_css_variables' ), 1000 );
	}

	public function inject_css_variables( $hook ) {
		if ( strpos( (string) $hook, 'morasdash' ) === false || ! wp_style_is( 'morasdash-core', 'registered' ) ) {
			return;
		}
		$accent = sanitize_hex_color( MorasDash_Settings::get( 'accent_color' ) );
		if ( ! $accent ) {
			$accent = '#60a5fa';
		}
		$glow = $accent . '4d'; // ~30% opacity

		wp_add_inline_style(
			'morasdash-core',
			':root { --morasdash-accent: ' . $accent . '; --morasdash-accent-glow: ' . $glow . '; }'
		);
	}
}
