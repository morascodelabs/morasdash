<?php
/**
 * Branding: admin-bar logo and login page redirect.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$keys  = array( 'custom_logo_url', 'custom_login_url' );
$saved = MorasDash_Settings::handle_form( 'branding', $keys );
?>
<?php MorasDash_UI::head( __( 'Branding & login', 'morasdash' ) ); ?>

<?php if ( $saved ) : ?>
	<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Branding saved.', 'morasdash' ); ?></p></div>
<?php endif; ?>

<form method="post">
	<?php MorasDash_Settings::form_fields( 'branding' ); ?>

	<div class="morasdash-card">
		<h2><?php esc_html_e( 'Admin bar logo', 'morasdash' ); ?></h2>
		<input type="url" class="regular-text" name="custom_logo_url" value="<?php echo esc_attr( MorasDash_Settings::get( 'custom_logo_url' ) ); ?>" placeholder="https://yoursite.com/logo.png">
		<p class="description"><?php esc_html_e( 'Must be https. Shown in the top-left of the admin bar, height about 24px.', 'morasdash' ); ?></p>
	</div>

	<div class="morasdash-card">
		<h2><?php esc_html_e( 'Login page', 'morasdash' ); ?></h2>
		<input type="url" class="regular-text" name="custom_login_url" value="<?php echo esc_attr( MorasDash_Settings::get( 'custom_login_url' ) ); ?>" placeholder="https://yoursite.com/login">
		<p class="description">
			<?php esc_html_e( 'Visitors who open wp-login.php are redirected here. Make sure the page contains a working login form first. Administrators can bypass the redirect with ?wp_native=1.', 'morasdash' ); ?>
		</p>
	</div>

	<p><button type="submit" name="morasdash_submit" value="1" class="button button-primary"><?php esc_html_e( 'Save branding', 'morasdash' ); ?></button></p>
</form>
