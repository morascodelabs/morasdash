<?php
/**
 * Settings: interface language.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- this template is included inside a function, so these are local variables.

$keys  = array( 'indian_lang' );
$saved = MorasDash_Settings::handle_form( 'settings', $keys );
$langs     = array(
	'en_US' => 'English',
	'hi_IN' => 'हिन्दी (Hindi)',
	'ta_IN' => 'தமிழ் (Tamil)',
	'te_IN' => 'తెలుగు (Telugu)',
	'kn_IN' => 'ಕನ್ನಡ (Kannada)',
	'ml_IN' => 'മലയാളം (Malayalam)',
	'mr_IN' => 'मराठी (Marathi)',
	'bn_IN' => 'বাংলা (Bengali)',
	'gu_IN' => 'ગુજરાતી (Gujarati)',
);
?>
<?php MorasDash_UI::head( __( 'Settings', 'morasdash' ) ); ?>

<?php if ( $saved ) : ?>
	<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'morasdash' ); ?></p></div>
<?php endif; ?>

<form method="post">
	<?php MorasDash_Settings::form_fields( 'settings' ); ?>

	<div class="morasdash-card">
		<h2><?php esc_html_e( 'Interface language', 'morasdash' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Applies to the WordPress admin for your account on this site when translations are installed.', 'morasdash' ); ?></p>
		<select name="indian_lang">
			<?php foreach ( $langs as $code => $label ) : ?>
				<option value="<?php echo esc_attr( $code ); ?>" <?php selected( MorasDash_Settings::get( 'indian_lang' ), $code ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<p><button type="submit" name="morasdash_submit" value="1" class="button button-primary"><?php esc_html_e( 'Save settings', 'morasdash' ); ?></button></p>
</form>
