<?php
/**
 * Builds PayPal.me payment links.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MorasDash_Payment_Global {

	const CURRENCIES = array( 'USD', 'EUR', 'GBP' );

	public function init() {
		add_action( 'wp_ajax_morasdash_global_pay', array( $this, 'create_link' ) );
	}

	public function create_link() {
		check_ajax_referer( 'morasdash-nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'morasdash' ) ), 403 );
		}

		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
		$amount   = isset( $_POST['amount'] ) ? round( (float) wp_unslash( $_POST['amount'] ), 2 ) : 0.0;
		$currency = isset( $_POST['currency'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['currency'] ) ) ) : 'USD';

		if ( ! in_array( $currency, self::CURRENCIES, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose USD, EUR or GBP.', 'morasdash' ) ), 400 );
		}
		if ( $amount < 1 || $amount > 100000 ) {
			wp_send_json_error( array( 'message' => __( 'Amount must be between 1 and 100,000.', 'morasdash' ) ), 400 );
		}
		if ( $provider !== 'paypal' ) {
			wp_send_json_error( array( 'message' => __( 'Only PayPal.me links are available here.', 'morasdash' ) ), 400 );
		}

		$user = MorasDash_Settings::get( 'paypal_user' );
		if ( $user === '' ) {
			wp_send_json_error( array( 'message' => __( 'Set your PayPal.me username in Settings → Integrations first.', 'morasdash' ) ), 400 );
		}

		$link = 'https://paypal.me/' . rawurlencode( $user ) . '/' . number_format( $amount, 2, '.', '' ) . $currency;
		wp_send_json_success( array( 'link' => esc_url_raw( $link ) ) );
	}
}
