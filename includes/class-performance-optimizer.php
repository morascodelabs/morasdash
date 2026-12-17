<?php
/**
 * Applies the performance toggles from Performance settings.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MorasDash_Performance_Optimizer {

	public function init() {
		if ( MorasDash_Settings::get( 'disable_emojis' ) ) {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
			remove_action( 'admin_print_styles', 'print_emoji_styles' );
			remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
			remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
			add_filter( 'emoji_svg_url', '__return_false' );
		}

		if ( MorasDash_Settings::get( 'disable_embeds' ) ) {
			remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
			remove_action( 'wp_head', 'wp_oembed_add_host_js' );
			remove_action( 'rest_api_init', 'wp_oembed_register_route' );
			add_filter( 'embed_oembed_discover', '__return_false' );
			add_filter( 'tiny_mce_plugins', array( $this, 'drop_embed_plugin' ) );
		}

		if ( MorasDash_Settings::get( 'limit_heartbeat' ) ) {
			add_filter( 'heartbeat_settings', array( $this, 'slow_heartbeat' ) );
		}
	}

	public function drop_embed_plugin( $plugins ) {
		return array_diff( $plugins, array( 'wpembed' ) );
	}

	public function slow_heartbeat( $settings ) {
		$settings['interval'] = 60;
		return $settings;
	}
}
