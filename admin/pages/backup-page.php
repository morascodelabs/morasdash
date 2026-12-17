<?php
/**
 * Backup: back up now, download and delete database backups kept on the server, and stream a full SQL export.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- reads a display-only notice code.

$notice   = isset( $_GET['morasdash_notice'] ) ? sanitize_key( wp_unslash( $_GET['morasdash_notice'] ) ) : '';
$backups  = MorasDash_Backup_Local::list_backups();
arsort( $backups );
$messages = apply_filters(
	'morasdash_backup_messages',
	array(
		'created' => __( 'Backup created.', 'morasdash' ),
		'failed'  => __( 'The backup could not be written. Check that wp-content is writable.', 'morasdash' ),
		'deleted' => __( 'Backup deleted.', 'morasdash' ),
	)
);
?>
<?php MorasDash_UI::head( __( 'Backup', 'morasdash' ) ); ?>

<?php if ( isset( $messages[ $notice ] ) ) : ?>
	<div class="notice notice-<?php echo $notice === 'failed' || $notice === 'restore_failed' || $notice === 'restore_refused' || $notice === 'offsite_fail' ? 'error' : 'success'; ?> is-dismissible"><p><?php echo esc_html( $messages[ $notice ] ); ?></p></div>
<?php endif; ?>

<div class="morasdash-card">
	<h2><?php esc_html_e( 'Backups on this server', 'morasdash' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Backups are stored in a folder the web server does not serve. They contain personal data and password hashes. Download them to a secure place, and delete them when you no longer need them. To restore, use the Restore button on a backup below. A safety snapshot is saved first.', 'morasdash' ); ?></p>
	<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="mds-gap-b">
		<input type="hidden" name="action" value="morasdash_backup_now">
		<?php wp_nonce_field( 'morasdash_backup_now' ); ?>
		<button type="submit" class="button"><?php esc_html_e( 'Back up now', 'morasdash' ); ?></button>
	</form>
	<?php if ( empty( $backups ) ) : ?>
		<p><?php esc_html_e( 'No backups yet.', 'morasdash' ); ?></p>
	<?php else : ?>
		<div class="mds-scroll"><table class="widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'File', 'morasdash' ); ?></th>
				<th><?php esc_html_e( 'Created', 'morasdash' ); ?></th>
				<th><?php esc_html_e( 'Size', 'morasdash' ); ?></th>
				<th><?php esc_html_e( 'Actions', 'morasdash' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $backups as $name => $time ) : ?>
				<?php $size = (int) @filesize( MorasDash_Backup_Local::dir() . '/' . $name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors ?>
				<tr>
					<td><code><?php echo esc_html( $name ); ?></code></td>
					<td><?php echo esc_html( wp_date( 'Y-m-d H:i', $time ) ); ?></td>
					<td><?php echo esc_html( size_format( $size ) ); ?></td>
					<td>
						<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=morasdash_backup_download&file=' . rawurlencode( $name ) ), 'morasdash_backup_download' ) ); ?>"><?php esc_html_e( 'Download', 'morasdash' ); ?></a>
						<?php do_action( 'morasdash_backup_row_actions', $name ); ?>
						<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=morasdash_backup_delete&file=' . rawurlencode( $name ) ), 'morasdash_backup_delete' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this backup?', 'morasdash' ) ); ?>');"><?php esc_html_e( 'Delete', 'morasdash' ); ?></a>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
	<?php endif; ?>
</div>

<div class="morasdash-card">
	<h2><?php esc_html_e( 'Download a full SQL export', 'morasdash' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Streams the whole database to your browser. Large sites may time out; use scheduled backups for those. API keys are excluded.', 'morasdash' ); ?></p>
	<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
		<input type="hidden" name="action" value="<?php echo esc_attr( MorasDash_Backup_Restore::ACTION ); ?>">
		<?php wp_nonce_field( 'morasdash_backup' ); ?>
		<button type="submit" class="button"><?php esc_html_e( 'Download .sql', 'morasdash' ); ?></button>
	</form>
</div>
