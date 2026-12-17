<?php
/**
 * Global payments: PayPal.me payment-link generator.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<?php MorasDash_UI::head( __( 'Global payments', 'morasdash' ) ); ?>

<div class="morasdash-dashboard-grid">
	<div class="morasdash-card">
		<h2>PayPal.me</h2>
		<p class="description">
			<?php
			echo esc_html(
				MorasDash_Settings::get( 'paypal_user' ) !== ''
					? sprintf( /* translators: %s: PayPal.me username */ __( 'Links are built for paypal.me/%s', 'morasdash' ), MorasDash_Settings::get( 'paypal_user' ) )
					: __( 'Set your PayPal.me username in Integrations first.', 'morasdash' )
			);
			?>
		</p>
		<label for="morasdash-pay-amount"><?php esc_html_e( 'Amount', 'morasdash' ); ?></label>
		<input type="number" id="morasdash-pay-amount" min="1" max="100000" step="0.01" class="widefat">
		<label for="morasdash-pay-currency" class="mds-block"><?php esc_html_e( 'Currency', 'morasdash' ); ?></label>
		<select id="morasdash-pay-currency" class="widefat">
			<option value="USD">USD</option>
			<option value="EUR">EUR</option>
			<option value="GBP">GBP</option>
		</select>
		<p><button type="button" class="button button-primary mds-full" id="morasdash-pay-global-go" data-provider="paypal"><?php esc_html_e( 'Create PayPal link', 'morasdash' ); ?></button></p>
		<div id="morasdash-pay-global-out" class="morasdash-pay-output" aria-live="polite"></div>
	</div>

	<?php do_action( 'morasdash_payments_global_cards' ); ?>
</div>
