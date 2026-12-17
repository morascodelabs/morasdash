<?php
/**
 * Tabs shared by the Invoices and Invoice setup screens.
 * Tabs for Invoices, Templates and Coupons are sub-views of one page.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mds_page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$mds_tab  = sanitize_key( wp_unslash( $_GET['tab'] ?? 'invoices' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$mds_tabs = array(
	'invoices'      => array( __( 'Invoices', 'morasdash' ), 'morasdash-billing' ),
	'templates'     => array( __( 'Templates', 'morasdash' ), 'morasdash-billing' ),
	'coupons'       => array( __( 'Coupons', 'morasdash' ), 'morasdash-billing' ),
	'setup'         => array( __( 'Setup', 'morasdash' ), 'morasdash-billing-setup' ),
);
?>
<nav class="nav-tab-wrapper mds-tabs" aria-label="<?php esc_attr_e( 'Invoice sections', 'morasdash' ); ?>">
	<?php
	foreach ( $mds_tabs as $mds_key => $mds_def ) :
		$mds_is_setup = $mds_key === 'setup';
		$mds_active   = $mds_is_setup ? $mds_page === 'morasdash-billing-setup' : ( $mds_page === 'morasdash-billing' && $mds_tab === $mds_key );
		$mds_args     = $mds_is_setup ? array( 'page' => $mds_def[1] ) : array(
			'page' => $mds_def[1],
			'tab'  => $mds_key,
		);
		?>
		<a class="nav-tab<?php echo $mds_active ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( $mds_args, admin_url( 'admin.php' ) ) ); ?>"<?php echo $mds_active ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $mds_def[0] ); ?></a>
	<?php endforeach; ?>
</nav>
