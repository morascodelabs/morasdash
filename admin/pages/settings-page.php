<?php
/**
 * Settings: interface language.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- this template is included inside a function, so these are local variables.

$keys  = array( 'indian_lang', 'app_access', 'app_origins' );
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
	<div class="morasdash-card" id="app-access">
		<h2><?php esc_html_e( 'App access', 'morasdash' ); ?></h2>
		<p class="description"><?php esc_html_e( 'The MorasDash app (phone, desktop or browser) connects to this site with an application password that you approve. The password is kept on your device only. Disconnect a device here at any time.', 'morasdash' ); ?></p>
		<?php if ( ! wp_is_application_passwords_available() ) : ?>
			<p class="notice notice-warning inline"><?php esc_html_e( 'Application passwords are not available on this site. WordPress needs HTTPS for them (or a local development site), and no plugin may turn them off.', 'morasdash' ); ?></p>
		<?php endif; ?>
		<label><input type="checkbox" name="app_access" value="1" <?php checked( (int) MorasDash_Settings::get( 'app_access', 1 ), 1 ); ?>> <?php esc_html_e( 'Allow the MorasDash app to connect', 'morasdash' ); ?></label>
		<p><label for="mds-app-origins"><strong><?php esc_html_e( 'Allowed web app addresses', 'morasdash' ); ?></strong></label><br>
		<textarea id="mds-app-origins" name="app_origins" rows="3" class="large-text code" placeholder="https://hub.example.com"><?php echo esc_textarea( MorasDash_Settings::get( 'app_origins', '' ) ); ?></textarea>
		<span class="description"><?php esc_html_e( 'One per line, https only. Needed only for the app running in a browser; phone and desktop apps need none. This site itself is always allowed.', 'morasdash' ); ?></span></p>
		<?php
		$mds_apps = array();
		foreach ( WP_Application_Passwords::get_user_application_passwords( get_current_user_id() ) as $mds_p ) {
			if ( ( $mds_p['app_id'] ?? '' ) === MorasDash_REST::APP_ID ) {
				$mds_apps[] = $mds_p;
			}
		}
		?>
		<?php if ( $mds_apps ) : ?>
			<h3><?php esc_html_e( 'Connected devices', 'morasdash' ); ?></h3>
			<ul class="morasdash-status-list">
				<?php foreach ( $mds_apps as $mds_p ) : ?>
					<li><strong><?php echo esc_html( $mds_p['name'] ); ?></strong> <span class="description"><?php echo esc_html( $mds_p['last_used'] ? sprintf( /* translators: %s: date */ __( 'last used %s', 'morasdash' ), wp_date( get_option( 'date_format' ), (int) $mds_p['last_used'] ) ) : __( 'not used yet', 'morasdash' ) ); ?></span></li>
				<?php endforeach; ?>
			</ul>
			<p><a href="<?php echo esc_url( admin_url( 'profile.php#application-passwords-section' ) ); ?>"><?php esc_html_e( 'Disconnect a device (Application passwords in your profile)', 'morasdash' ); ?></a></p>
		<?php endif; ?>
	</div>
	<p><button type="submit" name="morasdash_submit" value="1" class="button button-primary"><?php esc_html_e( 'Save settings', 'morasdash' ); ?></button></p>
</form>
