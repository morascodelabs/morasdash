<?php
/**
 * Admin handlers for the billing setup screen: email provider, email templates (with a test send),
 * the customer directory (WordPress sync and the external database connector).
 * Every handler checks the capability and a nonce, and redirects back with a notice.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- every handler checks the nonce and capability before any input is read.

class MorasDash_Billing_Setup {

	const PAGE = 'morasdash-billing-setup';

	public function init() {
		add_action( 'admin_post_morasdash_email_settings', array( $this, 'save_email_settings' ) );
		add_action( 'admin_post_morasdash_email_template', array( $this, 'save_email_template' ) );
		add_action( 'admin_post_morasdash_email_test', array( $this, 'send_test' ) );
		add_action( 'admin_post_morasdash_db_connector', array( $this, 'save_connector' ) );
		add_action( 'admin_post_morasdash_db_action', array( $this, 'connector_action' ) );
		add_action( 'admin_post_morasdash_customers_sync', array( $this, 'sync_customers' ) );
		add_action( 'admin_post_morasdash_customer_template', array( $this, 'save_customer_template' ) );
	}

	private function guard( $nonce ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'morasdash' ), 403 );
		}
		check_admin_referer( $nonce );
	}

	private function back( $notice, $msg = '' ) {
		$args = array(
			'page'             => self::PAGE,
			'morasdash_notice' => $notice,
		);
		if ( $msg !== '' ) {
			$args['morasdash_msg'] = $msg;
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	public function save_email_settings() {
		$this->guard( 'morasdash_email_settings' );
		$in = array_map(
			function ( $v ) {
				return is_string( $v ) ? wp_unslash( $v ) : $v;
			},
			$_POST
		);
		MorasDash_Mailer::save_settings( $in );
		$this->back( 'email_saved' );
	}

	public function save_email_template() {
		$this->guard( 'morasdash_email_template' );
		$type = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) );
		if ( ! array_key_exists( $type, MorasDash_Email_Templates::types() ) ) {
			$this->back( 'invalid', __( 'Unknown email type.', 'morasdash' ) );
		}
		if ( ! empty( $_POST['reset'] ) ) {
			MorasDash_Email_Templates::reset( $type );
			$this->back( 'template_reset' );
		}
		$subject = wp_unslash( $_POST['subject'] ?? '' );
		if ( sanitize_key( wp_unslash( $_POST['mode'] ?? '' ) ) === 'blocks' ) {
			$blocks = json_decode( wp_unslash( $_POST['blocks_json'] ?? '[]' ), true ); // cleaned by the template class
			MorasDash_Email_Templates::save( $type, $subject, '', is_array( $blocks ) ? $blocks : array() );
		} else {
			MorasDash_Email_Templates::save( $type, $subject, wp_unslash( $_POST['html'] ?? '' ) );
		}
		$this->back( 'template_saved' );
	}

	/** Sends a sample of a template to the site admin, so the admin can see how it looks. */
	public function send_test() {
		$this->guard( 'morasdash_email_test' );
		$type = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) );
		if ( ! array_key_exists( $type, MorasDash_Email_Templates::types() ) ) {
			$this->back( 'invalid', __( 'Unknown email type.', 'morasdash' ) );
		}
		$out = MorasDash_Email_Templates::render(
			MorasDash_Email_Templates::get( $type ),
			array(
				'customer_name' => 'Sample Customer',
				'company_name'  => (string) get_bloginfo( 'name' ),
				'invoice_no'    => 'INV-2026-0001',
				'amount'        => 'Rs 59,000.00',
				'due_date'      => gmdate( 'j M Y' ),
				'payment_link'  => 'https://example.com/pay',
				'description'   => 'Sample description',
			)
		);
		$res = MorasDash_Mailer::deliver(
			array(
				'to'      => (string) get_option( 'admin_email' ),
				'subject' => '[Test] ' . $out['subject'],
				'html'    => $out['html'],
				'text'    => MorasDash_Email_Templates::to_text( $out['html'] ),
			)
		);
		if ( $res[0] ) {
			$this->back( 'test_sent' );
		}
		$this->back( 'invalid', $res[1] ?: __( 'The test email could not be sent.', 'morasdash' ) );
	}

	public function save_connector() {
		$this->guard( 'morasdash_db_connector' );
		$in = array_map(
			function ( $v ) {
				return is_string( $v ) ? wp_unslash( $v ) : $v;
			},
			$_POST
		);
		$r  = MorasDash_Customers::save_connector( $in );
		if ( ! $r['ok'] ) {
			$this->back( 'invalid', $r['error'] );
		}
		$this->back( 'connector_saved' );
	}

	public function connector_action() {
		$this->guard( 'morasdash_db_action' );
		$op = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
		if ( $op === 'test' ) {
			list( $ok, $err, $warnings ) = MorasDash_Customers::test_connection();
			if ( ! $ok ) {
				$this->back( 'invalid', $err );
			}
			if ( $warnings ) {
				$this->back( 'connection_warn', implode( ' ', $warnings ) );
			}
			$this->back( 'connection_ok' );
		}
		if ( $op === 'import' ) {
			list( $n, $skipped, $err ) = MorasDash_Customers::import_external();
			if ( $err !== '' ) {
				$this->back( 'invalid', $err );
			}
			if ( $n + $skipped >= MorasDash_Customers::MAX_IMPORT ) {
				/* translators: 1: imported count, 2: row cap */
				$this->back( 'imported', sprintf( __( '%1$d customers imported. This run stopped at the %2$d-row limit, so run the import again after reviewing these, or split the table.', 'morasdash' ), $n, MorasDash_Customers::MAX_IMPORT ) );
			}
			/* translators: 1: imported count, 2: skipped count */
			$this->back( 'imported', sprintf( __( '%1$d customers imported, %2$d rows skipped (no valid email or name).', 'morasdash' ), $n, $skipped ) );
		}
		$this->back( 'invalid', __( 'Unknown action.', 'morasdash' ) );
	}

	/** Sets (or clears) the default invoice template for one customer. */
	public function save_customer_template() {
		$this->guard( 'morasdash_customer_template' );
		$id  = absint( $_POST['customer_id'] ?? 0 );
		$tid = sanitize_text_field( wp_unslash( $_POST['template_id'] ?? '' ) );
		if ( $id <= 0 || ! MorasDash_Customers::set_template( $id, $tid ) ) {
			$this->back( 'invalid', __( 'Could not save the customer template.', 'morasdash' ) );
		}
		$this->back( 'customer_template_saved' );
	}

	public function sync_customers() {
		$this->guard( 'morasdash_customers_sync' );
		$n = MorasDash_Customers::sync_wordpress();
		/* translators: %d: number of WordPress users */
		$this->back( 'synced', sprintf( __( '%d WordPress users synced to the customer directory.', 'morasdash' ), $n ) );
	}
}
