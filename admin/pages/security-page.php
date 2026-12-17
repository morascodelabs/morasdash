<?php
/**
 * Security: read-only configuration checks.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$results = MorasDash_Security_Scanner::scan();
$passed  = count(
	array_filter(
		$results,
		function ( $r ) {
			return $r['status'] === 'pass';
		}
	)
);
$total   = count( $results );
?>
<?php MorasDash_UI::head( __( 'Security checks', 'morasdash' ) ); ?>

<div class="morasdash-card">
	<p>
		<strong><?php echo esc_html( sprintf( /* translators: 1: passed checks, 2: total checks */ __( '%1$d of %2$d checks passed.', 'morasdash' ), $passed, $total ) ); ?></strong>
		<?php esc_html_e( 'These checks only read settings; they never change your site. Fix warnings in wp-config.php or with your host.', 'morasdash' ); ?>
	</p>
	<div class="mds-scroll"><table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Check', 'morasdash' ); ?></th>
				<th><?php esc_html_e( 'Status', 'morasdash' ); ?></th>
				<th><?php esc_html_e( 'Details', 'morasdash' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $results as $row ) : ?>
				<tr>
					<td><?php echo esc_html( $row['label'] ); ?></td>
					<td><?php echo MorasDash_UI::status( $row['status'] === 'pass' ? __( 'Pass', 'morasdash' ) : __( 'Warning', 'morasdash' ), $row['status'] === 'pass' ? 'success' : 'warning' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<td><?php echo esc_html( $row['detail'] ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table></div>
</div>

<?php
// Two-factor sign-in settings: which roles must use it.
if ( isset( $_POST['morasdash_2fa_save'] ) && current_user_can( 'manage_options' ) ) {
	check_admin_referer( 'morasdash_save_2fa' );
	$allowed = array_keys( wp_roles()->get_names() );
	$picked  = isset( $_POST['morasdash_2fa_roles'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['morasdash_2fa_roles'] ) ) : array();
	update_option( MorasDash_Two_Factor::OPTION_ROLES, array_values( array_intersect( $picked, $allowed ) ) );
	echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Two-factor settings saved.', 'morasdash' ) . '</p></div>';
}
$required = MorasDash_Two_Factor::required_roles();
?>
<div class="morasdash-card">
	<h2><?php esc_html_e( 'Two-factor sign-in', 'morasdash' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Users turn on two-factor sign-in from their own profile. Choose roles that must use it. Users in those roles are sent to set it up on their next visit.', 'morasdash' ); ?></p>
	<form method="post">
		<?php wp_nonce_field( 'morasdash_save_2fa' ); ?>
		<?php foreach ( wp_roles()->get_names() as $slug => $name ) : ?>
			<label class="mds-block">
				<input type="checkbox" name="morasdash_2fa_roles[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $required, true ) ); ?> />
				<?php echo esc_html( translate_user_role( $name ) ); ?>
			</label>
		<?php endforeach; ?>
		<p><button type="submit" name="morasdash_2fa_save" value="1" class="button button-primary"><?php esc_html_e( 'Save', 'morasdash' ); ?></button></p>
	</form>
</div>
