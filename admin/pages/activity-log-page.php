<?php
/**
 * Activity log: last 100 recorded events.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names come from $wpdb->prefix and plugin constants, never from request data; values are passed through prepare() or format arrays.

global $wpdb;
$logs = $wpdb->get_results( 'SELECT * FROM ' . MorasDash_Migration::table() . ' ORDER BY id DESC LIMIT 100' );
?>
<?php MorasDash_UI::head( __( 'Activity log', 'morasdash' ) ); ?>

<div class="morasdash-card">
	<div class="mds-scroll"><table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Time (UTC)', 'morasdash' ); ?></th>
				<th><?php esc_html_e( 'User', 'morasdash' ); ?></th>
				<th><?php esc_html_e( 'Event', 'morasdash' ); ?></th>
				<th><?php esc_html_e( 'Details', 'morasdash' ); ?></th>
				<th><?php esc_html_e( 'IP', 'morasdash' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( $logs ) : ?>
				<?php foreach ( $logs as $log ) : ?>
					<?php
					$user = $log->user_id ? get_userdata( (int) $log->user_id ) : false;
					$name = $user ? $user->display_name : '—';
					?>
					<tr>
						<td><?php echo esc_html( $log->created_at ); ?></td>
						<td><?php echo esc_html( $name ); ?></td>
						<td><?php echo esc_html( $log->action ); ?></td>
						<td><?php echo esc_html( (string) $log->details ); ?></td>
						<td><code><?php echo esc_html( (string) $log->ip_address ); ?></code></td>
					</tr>
				<?php endforeach; ?>
			<?php else : ?>
				<tr><td colspan="5"><?php esc_html_e( 'No activity recorded yet.', 'morasdash' ); ?></td></tr>
			<?php endif; ?>
		</tbody>
	</table></div>
	<p class="description"><?php esc_html_e( 'Events older than 30 days are removed automatically each day.', 'morasdash' ); ?></p>
</div>
