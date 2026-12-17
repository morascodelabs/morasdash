<?php
/**
 * Builds UPI payment deep links (upi://pay) and their QR codes. The link opens in GPay, PhonePe,
 * Paytm and BHIM on phones. The QR code is rendered on this server (no third-party service).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/payments/class-qr.php';

class MorasDash_Payment_India {

	const MIN_AMOUNT = 1;
	const MAX_AMOUNT = 100000;

	public function init() {
		add_action( 'wp_ajax_morasdash_india_pay', array( $this, 'create_upi_link' ) );
	}

	public function create_upi_link() {
		check_ajax_referer( 'morasdash-nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'morasdash' ) ), 403 );
		}

		$override = isset( $_POST['upi_id'] ) ? sanitize_text_field( wp_unslash( $_POST['upi_id'] ) ) : '';
		$vpa      = $override !== '' ? $override : MorasDash_Settings::get( 'upi_vpa' );
		if ( ! preg_match( '/^[A-Za-z0-9._-]{2,256}@[A-Za-z]{2,64}$/', $vpa ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a valid UPI ID (for example name@bank).', 'morasdash' ) ), 400 );
		}

		$amount = isset( $_POST['amount'] ) ? round( (float) wp_unslash( $_POST['amount'] ), 2 ) : 0.0;
		if ( $amount < self::MIN_AMOUNT || $amount > self::MAX_AMOUNT ) {
			wp_send_json_error( array( 'message' => __( 'Amount must be between ₹1 and ₹1,00,000.', 'morasdash' ) ), 400 );
		}

		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$name = $name !== '' ? $name : 'MorasCode';
		$name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 40 ) : substr( $name, 0, 40 );

		$link = MorasDash_QR::upi_string( $vpa, $name, $amount );
		$png  = MorasDash_QR::png( $link, 8 );
		$out  = array( 'link' => $link );
		if ( $png !== null ) {
			$out['qr'] = 'data:image/png;base64,' . base64_encode( $png ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		}
		wp_send_json_success( $out );
	}
}
