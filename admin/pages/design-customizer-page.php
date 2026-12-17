<?php
/**
 * Interface: accent colour for MorasDash screens.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$keys  = array( 'accent_color' );
$saved = MorasDash_Settings::handle_form( 'design', $keys );
?>
<?php MorasDash_UI::head( __( 'Interface', 'morasdash' ) ); ?>

<?php if ( $saved ) : ?>
	<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Accent colour saved.', 'morasdash' ); ?></p></div>
<?php endif; ?>

<form method="post">
	<?php MorasDash_Settings::form_fields( 'design' ); ?>
	<div class="morasdash-card">
		<h2><?php esc_html_e( 'Accent colour', 'morasdash' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Used for buttons, highlights and glows on MorasDash screens.', 'morasdash' ); ?></p>
		<input type="color" name="accent_color" value="<?php echo esc_attr( MorasDash_Settings::get( 'accent_color' ) ); ?>">
	</div>
	<p><button type="submit" name="morasdash_submit" value="1" class="button button-primary"><?php esc_html_e( 'Save', 'morasdash' ); ?></button></p>
</form>
