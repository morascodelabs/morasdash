<?php
/**
 * Location: includes/class-language-india.php
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit; }

class MorasDash_Language_India {
	public function init() {
		add_filter( 'locale', array( $this, 'set_locale' ) );
	}
	public function set_locale( $locale ) {
		if ( is_admin() && class_exists( 'MorasDash_Settings' ) ) {
			$lang = MorasDash_Settings::get( 'indian_lang' );
			if ( $lang && $lang !== 'en_US' ) {
				return $lang;
			}
		}
		return $locale;
	}
}
