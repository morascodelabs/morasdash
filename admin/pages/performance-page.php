<?php
/**
 * Performance toggles. Each one changes real WordPress behaviour; see class-performance-optimizer.php.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$keys  = array( 'disable_emojis', 'disable_embeds', 'limit_heartbeat' );
$saved = MorasDash_Settings::handle_form( 'performance', $keys );

$toggles = array(
	'disable_emojis'  => array( __( 'Disable emoji scripts', 'morasdash' ), __( 'Removes the emoji detection script and styles WordPress loads on every page.', 'morasdash' ) ),
	'disable_embeds'  => array( __( 'Disable oEmbed discovery', 'morasdash' ), __( 'Stops other sites from embedding your posts and removes the oEmbed discovery links.', 'morasdash' ) ),
	'limit_heartbeat' => array( __( 'Slow the Heartbeat API', 'morasdash' ), __( 'Sets the autosave and session heartbeat to 60 seconds to reduce server load.', 'morasdash' ) ),
);
?>
<?php MorasDash_UI::head( __( 'Performance', 'morasdash' ) ); ?>

<?php if ( $saved ) : ?>
	<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Performance settings saved.', 'morasdash' ); ?></p></div>
<?php endif; ?>

<form method="post">
	<?php MorasDash_Settings::form_fields( 'performance' ); ?>

	<div class="morasdash-card">
		<?php foreach ( $toggles as $key => $meta ) : ?>
			<p>
				<label>
					<input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( 1, MorasDash_Settings::get( $key ) ); ?>>
					<strong><?php echo esc_html( $meta[0] ); ?></strong>
				</label><br>
				<span class="description"><?php echo esc_html( $meta[1] ); ?></span>
			</p>
		<?php endforeach; ?>
	</div>

	<p><button type="submit" name="morasdash_submit" value="1" class="button button-primary"><?php esc_html_e( 'Save performance settings', 'morasdash' ); ?></button></p>
</form>
