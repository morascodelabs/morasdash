<?php
/**
 * India payments: UPI payment links.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$default_vpa = MorasDash_Settings::get( 'upi_vpa' );
?>
<?php MorasDash_UI::head( __( 'India payments', 'morasdash' ) ); ?>

<div class="morasdash-dashboard-grid">
	<div class="morasdash-card">
		<h2><?php esc_html_e( 'UPI payment link', 'morasdash' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Opens the payment app on a phone (GPay, PhonePe, Paytm, BHIM). A QR code appears after you create the link.', 'morasdash' ); ?></p>

		<label for="morasdash-upi-name"><?php esc_html_e( 'Payee name', 'morasdash' ); ?></label>
		<input type="text" id="morasdash-upi-name" class="widefat" maxlength="40" placeholder="MorasCode">

		<label for="morasdash-upi-id" class="mds-block"><?php esc_html_e( 'UPI ID', 'morasdash' ); ?></label>
		<input type="text" id="morasdash-upi-id" class="widefat" placeholder="<?php echo esc_attr( $default_vpa !== '' ? $default_vpa : 'name@bank' ); ?>">

		<label for="morasdash-upi-amount" class="mds-block"><?php esc_html_e( 'Amount (₹)', 'morasdash' ); ?></label>
		<input type="number" id="morasdash-upi-amount" min="1" max="100000" step="0.01" class="widefat">

		<p><button type="button" class="button button-primary mds-full" id="morasdash-upi-go"><?php esc_html_e( 'Create UPI link', 'morasdash' ); ?></button></p>
		<div id="morasdash-upi-out" class="morasdash-pay-output" aria-live="polite"></div>
	</div>

	<?php do_action( 'morasdash_payments_india_cards' ); ?>
</div>
