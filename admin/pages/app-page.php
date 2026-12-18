<?php
/**
 * App: open and install the MorasDash app for this site, on this computer or a phone.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mds_url  = MorasDash_App::url();
$mds_grid = MorasDash_QR::matrix( $mds_url );
$mds_path = '';
if ( $mds_grid ) {
	foreach ( $mds_grid as $mds_r => $mds_row ) {
		foreach ( $mds_row as $mds_c => $mds_on ) {
			if ( $mds_on ) {
				$mds_path .= 'M' . ( $mds_c + 4 ) . ' ' . ( $mds_r + 4 ) . 'h1v1h-1z';
			}
		}
	}
	$mds_size = count( $mds_grid ) + 8;
}
?>
<?php MorasDash_UI::head( __( 'App', 'morasdash' ) ); ?>

<?php if ( ! MorasDash_REST::enabled() ) : ?>
	<div class="notice notice-warning"><p>
		<?php esc_html_e( 'App access is turned off.', 'morasdash' ); ?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=morasdash-settings#app-access' ) ); ?>"><?php esc_html_e( 'Turn it on in Settings', 'morasdash' ); ?></a>
	</p></div>
<?php endif; ?>

<div class="morasdash-card">
	<h2><?php esc_html_e( 'Your site in an app', 'morasdash' ); ?></h2>
	<p><?php esc_html_e( 'See what you are owed, record payments, take backups and check updates and security from your phone or desktop. The app signs in with your WordPress account and is only for administrators.', 'morasdash' ); ?></p>
	<p><a class="button button-primary" href="<?php echo esc_url( $mds_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the app', 'morasdash' ); ?></a></p>
</div>

<div class="morasdash-card">
	<h2><?php esc_html_e( 'Install it', 'morasdash' ); ?></h2>
	<div class="mds-app-install">
		<?php if ( $mds_path ) : ?>
			<svg class="mds-app-qr" viewBox="0 0 <?php echo (int) $mds_size; ?> <?php echo (int) $mds_size; ?>" width="180" height="180" role="img" aria-label="<?php esc_attr_e( 'QR code to open the app on your phone', 'morasdash' ); ?>" shape-rendering="crispEdges" style="background:#fff;border-radius:8px">
				<path d="<?php echo esc_attr( $mds_path ); ?>" fill="#000"/>
			</svg>
		<?php endif; ?>
		<ul class="morasdash-status-list">
			<li><strong><?php esc_html_e( 'Phone:', 'morasdash' ); ?></strong> <?php esc_html_e( 'scan the code, sign in, then add it to your home screen. Android Chrome: menu, Install app. iPhone Safari: Share, Add to Home Screen.', 'morasdash' ); ?></li>
			<li><strong><?php esc_html_e( 'Computer:', 'morasdash' ); ?></strong> <?php esc_html_e( 'open the app in Chrome or Edge and choose the install icon in the address bar.', 'morasdash' ); ?></li>
			<li><?php esc_html_e( 'The app keeps only its own files offline. Your invoices and site data stay on this site.', 'morasdash' ); ?></li>
		</ul>
	</div>
	<?php if ( ! is_ssl() && strpos( home_url(), 'https://' ) !== 0 ) : ?>
		<p class="description"><?php esc_html_e( 'Browsers install apps only from https sites (or localhost). Serve this site over https to install it.', 'morasdash' ); ?></p>
	<?php endif; ?>
</div>
