<?php
/**
 * Overview: setup progress, money position, shortcuts and recent activity.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- this template is included inside a function, so these are local variables.

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table names come from $wpdb->prefix and plugin constants, never from request data; values are passed through prepare() or format arrays.

$user      = wp_get_current_user();

global $wpdb;
$recent = $wpdb->get_results( 'SELECT user_id, action, created_at FROM ' . MorasDash_Migration::table() . ' ORDER BY id DESC LIMIT 6' );

$now      = time();
$invoices = MorasDash_Billing_Store::list_invoices();
$totals   = MorasDash_Invoice_Summary::totals( $invoices, $now );
$overdue  = 0;
foreach ( $totals as $row ) {
	$overdue += (int) $row['overdue_count'];
}
$customers = count( MorasDash_Customers::list_customers( 5000 ) );

$flow                     = 'MorasDash_Setup_Flow';
$state                    = MorasDash_Setup::state();
$detected                 = MorasDash_Setup::detected();
list( $done_n, $total_n ) = $flow::progress( $state, $detected );
$open                     = $flow::first_open( $state, $detected );

$setup_names = array(
	'business'  => __( 'Business details', 'morasdash' ),
	'email'     => __( 'Email sending', 'morasdash' ),
	'payments'  => __( 'Payments', 'morasdash' ),
	'customers' => __( 'Customers', 'morasdash' ),
	'protect'   => __( 'Protection and speed', 'morasdash' ),
);

$setup_names = apply_filters( 'morasdash_setup_labels', $setup_names );

$actions = '<a class="button" href="' . esc_url( MorasDash_Setup::url() ) . '">' . esc_html__( 'Run setup', 'morasdash' ) . '</a>'
	. '<a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=morasdash-billing' ) ) . '">' . esc_html__( 'New invoice', 'morasdash' ) . '</a>';

/* translators: %s: user display name */
MorasDash_UI::head( __( 'Overview', 'morasdash' ), sprintf( /* translators: %s: user display name */ __( 'Welcome back, %s.', 'morasdash' ), $user->display_name ), $actions );
$pct     = $total_n > 0 ? (int) round( $done_n / $total_n * 100 ) : 0;
$ico     = function ( $path ) {
	return '<svg class="mds-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>'; // phpcs:ignore
};
$allowed = array(
	'svg'    => array(
		'class'           => true,
		'viewbox'         => true,
		'fill'            => true,
		'stroke'          => true,
		'stroke-width'    => true,
		'stroke-linecap'  => true,
		'stroke-linejoin' => true,
		'aria-hidden'     => true,
	),
	'path'   => array( 'd' => true ),
	'circle' => array(
		'cx' => true,
		'cy' => true,
		'r'  => true,
	),
	'rect'   => array(
		'x'      => true,
		'y'      => true,
		'width'  => true,
		'height' => true,
		'rx'     => true,
	),
);
?>

<section class="mds-hero">
	<div>
		<h2><?php echo $open !== '' ? esc_html__( 'Finish setting up', 'morasdash' ) : esc_html__( 'Everything is set up', 'morasdash' ); ?></h2>
		<p><?php echo esc_html( sprintf( /* translators: 1: finished steps, 2: all steps */ __( '%1$d of %2$d steps complete.', 'morasdash' ), $done_n, $total_n ) ); ?></p>
		<?php if ( $open !== '' ) : ?>
			<p class="mds-hero__cta"><a class="button button-primary" href="<?php echo esc_url( MorasDash_Setup::url( $open ) ); ?>"><?php esc_html_e( 'Continue setup', 'morasdash' ); ?></a></p>
		<?php endif; ?>
	</div>
	<div class="mds-hero__side">
		<div class="mds-ring" data-mds-ring="<?php echo esc_attr( $pct ); ?>" role="img" aria-label="<?php echo esc_attr( $pct . '%' ); ?>"><span><?php echo esc_html( $pct ); ?>%</span></div>
		<ul class="mds-list mds-hero__list">
			<?php
			foreach ( $setup_names as $k => $name ) :
				$st = $flow::status( $state, $k, ! empty( $detected[ $k ] ) );
				?>
				<li>
					<span class="mds-list__name"><?php echo esc_html( $name ); ?></span>
					<span class="mds-wiz__sum">
						<?php echo MorasDash_UI::status( $st === 'done' ? __( 'Done', 'morasdash' ) : ( $st === 'skipped' ? __( 'Skipped', 'morasdash' ) : __( 'Not started', 'morasdash' ) ), $st === 'done' ? 'success' : ( $st === 'skipped' ? 'warning' : 'muted' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php
						if ( $st !== 'done' ) :
							?>
							<a href="<?php echo esc_url( MorasDash_Setup::url( $k ) ); ?>"><?php esc_html_e( 'Set up', 'morasdash' ); ?></a><?php endif; ?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</section>

<div class="mds-summary">
	<div class="mds-summary__item"><div class="mds-summary__label"><?php esc_html_e( 'Outstanding', 'morasdash' ); ?></div><div class="mds-summary__value"><?php echo esc_html( MorasDash_UI::money_lines( $totals, 'outstanding' ) ); ?></div></div>
	<div class="mds-summary__item"><div class="mds-summary__label"><?php esc_html_e( 'Overdue invoices', 'morasdash' ); ?></div><div class="mds-summary__value" data-mds-count="<?php echo esc_attr( $overdue ); ?>"><?php echo esc_html( number_format_i18n( $overdue ) ); ?></div></div>
	<div class="mds-summary__item"><div class="mds-summary__label"><?php esc_html_e( 'Customers', 'morasdash' ); ?></div><div class="mds-summary__value" data-mds-count="<?php echo esc_attr( $customers ); ?>"><?php echo esc_html( number_format_i18n( $customers ) ); ?></div></div>
</div>

<div class="morasdash-dashboard-grid">
	<?php do_action( 'morasdash_dashboard_cards' ); ?>
	<div class="morasdash-card">
		<h3><?php echo wp_kses( $ico( '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>' ), $allowed ); ?><?php esc_html_e( 'Security checks', 'morasdash' ); ?></h3>
		<p><?php esc_html_e( 'Read-only checks of your WordPress configuration.', 'morasdash' ); ?></p>
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=morasdash-security' ) ); ?>"><?php esc_html_e( 'View', 'morasdash' ); ?></a>
	</div>
</div>

<div class="morasdash-card">
	<h3><?php esc_html_e( 'Recent activity', 'morasdash' ); ?></h3>
	<?php if ( $recent ) : ?>
		<ul class="mds-list">
			<?php foreach ( $recent as $row ) : ?>
				<li><span class="mds-list__name"><?php echo esc_html( $row->action ); ?></span><span class="description"><?php echo esc_html( $row->created_at . ' UTC' ); ?></span></li>
			<?php endforeach; ?>
		</ul>
	<?php else : ?>
		<p class="description"><?php esc_html_e( 'No activity recorded yet.', 'morasdash' ); ?></p>
	<?php endif; ?>
</div>

<?php do_action( 'morasdash_dashboard_after' ); ?>
