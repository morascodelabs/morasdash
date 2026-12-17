<?php
/**
 * Dashboard widget controls.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$keys  = array( 'hide_welcome', 'hide_site_health' );
$saved = MorasDash_Settings::handle_form( 'widgets', $keys );
?>
<?php MorasDash_UI::head( __( 'Dashboard widgets', 'morasdash' ) ); ?>

<?php if ( $saved ) : ?>
	<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Widget settings saved.', 'morasdash' ); ?></p></div>
<?php endif; ?>

<form method="post">
	<?php MorasDash_Settings::form_fields( 'widgets' ); ?>

	<div class="morasdash-card">
		<label><input type="checkbox" name="hide_welcome" value="1" <?php checked( 1, MorasDash_Settings::get( 'hide_welcome' ) ); ?>> <?php esc_html_e( 'Hide the "Welcome to WordPress" panel', 'morasdash' ); ?></label>
		<br><br>
		<label><input type="checkbox" name="hide_site_health" value="1" <?php checked( 1, MorasDash_Settings::get( 'hide_site_health' ) ); ?>> <?php esc_html_e( 'Hide the Site Health widget', 'morasdash' ); ?></label>
	</div>

	<p><button type="submit" name="morasdash_submit" value="1" class="button button-primary"><?php esc_html_e( 'Save widgets', 'morasdash' ); ?></button></p>
</form>
