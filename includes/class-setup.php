<?php
/**
 * Setup wizard: first-run redirect, step saving, and "already configured" detection.
 * The flow itself is in class-setup-flow.php. The screen is admin/pages/setup-page.php.
 *
 * Every step saves through the same code the normal screens use, so nothing is stored twice.
 * No keys are ever printed back: secret fields are write-only.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-setup-flow.php';

class MorasDash_Setup {

	const PAGE     = 'morasdash-setup';
	const OPTION   = 'morasdash_setup';
	const TPL      = 'morasdash_setup_template';   // id of the invoice template the wizard created
	const REDIRECT = 'morasdash_setup_redirect';   // short-lived flag set on activation
	const NONCE    = 'morasdash_setup';

	public function init() {
		add_action( 'admin_post_morasdash_setup_save', array( $this, 'handle_save' ) );
		add_action( 'admin_init', array( $this, 'maybe_redirect' ) );
		add_action( 'admin_notices', array( $this, 'resume_notice' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 1000 );
	}

	/** Wizard styles and script. Only on the Setup screen. */
	public function enqueue() {
		$page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $page !== self::PAGE ) {
			return;
		}
		wp_enqueue_style( 'morasdash-setup', MORASDASH_URL . 'admin/css/setup.css', array( 'morasdash-ui' ), MORASDASH_VERSION );
		wp_enqueue_script( 'morasdash-setup', MORASDASH_URL . 'admin/js/setup.js', array(), MORASDASH_VERSION, true );
		wp_enqueue_script( 'morasdash-live-preview', MORASDASH_URL . 'admin/js/live-preview.js', array(), '1.0.0', true );
	}

	/** Called from the activation hook. */
	public static function flag_redirect() {
		set_transient( self::REDIRECT, 1, 5 * MINUTE_IN_SECONDS );
	}

	public static function state() {
		return MorasDash_Setup_Flow::clean( get_option( self::OPTION, array() ) );
	}

	public static function url( $step = '' ) {
		$args = array( 'page' => self::PAGE );
		if ( $step !== '' ) {
			$args['step'] = MorasDash_Setup_Flow::valid( $step );
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/** Opens the wizard once, right after activation, for administrators. */
	public function maybe_redirect() {
		if ( ! get_transient( self::REDIRECT ) ) {
			return;
		}
		delete_transient( self::REDIRECT );
		if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( self::state()['finished'] ) {
			return;
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/** A quiet reminder on plugin screens while setup is unfinished. */
	public function resume_notice() {
		if ( ! MorasDash_Admin_Assets::is_plugin_screen() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $page === self::PAGE || self::state()['finished'] || get_user_meta( get_current_user_id(), 'morasdash_setup_hidden', true ) ) {
			return;
		}
		list( $done, $total ) = MorasDash_Setup_Flow::progress( self::state(), self::detected() );
		if ( $done >= $total ) {
			return;
		}
		echo '<div class="notice notice-info"><p>' . esc_html(
			sprintf(
			/* translators: 1: finished steps, 2: all steps */
				__( 'Setup is %1$d of %2$d steps complete.', 'morasdash' ),
				$done,
				$total
			)
		) . ' <a href="' . esc_url( self::url( MorasDash_Setup_Flow::first_open( self::state(), self::detected() ) ) ) . '">' . esc_html__( 'Continue setup', 'morasdash' ) . '</a></p></div>';
	}

	/** Which steps already look configured from real settings. */
	public static function detected() {
		$out = array_fill_keys( MorasDash_Setup_Flow::work_keys(), false );

		foreach ( MorasDash_Billing_Store::templates() as $t ) {
			if ( ! empty( $t['company_name'] ) ) {
				$out['business'] = true;
				break;
			}
		}
		$out['email']     = MorasDash_Mailer::config()['provider'] !== 'WordPress';
		$out['payments']  = MorasDash_Settings::get( 'paypal_user' ) !== '' || MorasDash_Settings::get( 'upi_vpa' ) !== '';
		$out['customers'] = (bool) MorasDash_Customers::list_customers( 1 );
		$out['protect']   = (bool) get_option( 'morasdash_setup_protect_seen', false ) || MorasDash_Settings::get( 'disable_emojis' ) || MorasDash_Settings::get( 'limit_heartbeat' );
		/** Lets the add-on report its own steps as configured. */
		return apply_filters( 'morasdash_setup_detected', $out );
	}

	private function back( $step, $notice = '', $msg = '' ) {
		$args = array(
			'page' => self::PAGE,
			'step' => MorasDash_Setup_Flow::valid( $step ),
		);
		if ( $notice !== '' ) {
			$args['morasdash_notice'] = $notice;
		}
		if ( $msg !== '' ) {
			$args['morasdash_msg'] = $msg;
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	private function mark( $step, $how ) {
		update_option( self::OPTION, MorasDash_Setup_Flow::mark( self::state(), $step, $how ), false );
	}

	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'morasdash' ), 403 );
		}
		check_admin_referer( self::NONCE );

		$step = MorasDash_Setup_Flow::valid( sanitize_key( wp_unslash( $_POST['step'] ?? '' ) ) );
		$op   = sanitize_key( wp_unslash( $_POST['op'] ?? 'save' ) );
		$in   = wp_unslash( $_POST );

		if ( $op === 'hide' ) {
			update_user_meta( get_current_user_id(), 'morasdash_setup_hidden', 1 );
			wp_safe_redirect( admin_url( 'admin.php?page=morasdash-dashboard' ) );
			exit;
		}
		if ( $step === 'finish' ) {
			update_option( self::OPTION, MorasDash_Setup_Flow::finish( self::state() ), false );
			delete_user_meta( get_current_user_id(), 'morasdash_setup_hidden' );
			wp_safe_redirect( admin_url( 'admin.php?page=morasdash-dashboard' ) );
			exit;
		}
		if ( $step === 'welcome' ) {
			$this->back( 'business' );
		}
		if ( $op === 'skip' ) {
			$this->mark( $step, 'skipped' );
			$this->back( MorasDash_Setup_Flow::next_of( $step ) );
		}

		switch ( $step ) {
			case 'business':
				$this->save_business( $in );
				break;
			case 'email':
				$this->save_email( $in, $op );
				break;
			case 'payments':
				$this->save_payments( $in );
				break;
			case 'customers':
				$this->save_customers( $in );
				break;
			case 'protect':
				$this->save_protect( $in );
				break;
			default:
				do_action( 'morasdash_setup_save_' . $step, $in );
		}
		$this->mark( $step, 'done' );
		$this->back( MorasDash_Setup_Flow::next_of( $step ) );
	}

	private function save_business( array $in ) {
		$company = trim( (string) ( $in['company_name'] ?? '' ) );
		$in      = array(
			'name'            => $company !== '' ? mb_substr( $company, 0, 60 ) : '',
			'company_name'    => $company,
			'company_address' => $in['company_address'] ?? '',
			'gstin'           => $in['gstin'] ?? '',
			'seller_state'    => $in['seller_state'] ?? '',
			'tax_rate'        => $in['tax_rate'] ?? '0',
			'upi_vpa'         => $in['upi_vpa'] ?? '',
			'bank_details'    => $in['bank_details'] ?? '',
			'accent'          => $in['accent'] ?? '',
			'show_words'      => 1,
			'make_default'    => 1,
		);
		// The wizard has no LUT fields: keep the LUT of the template it made before.
		$prev = MorasDash_Billing_Store::templates()[ (string) get_option( self::TPL, '' ) ] ?? array();
		$in['lut_arn'] = $prev['lut_arn'] ?? '';
		$in['lut_fy']  = $prev['lut_fy'] ?? 0;
		$in['composition'] = $prev['composition'] ?? 0;
		$r       = MorasDash_Invoice_Model::template_input( $in );
		if ( ! $r['ok'] ) {
			$this->back( 'business', 'invalid', $r['error'] );
		}
		// Running the wizard again replaces the template it made before, instead of adding another.
		$old = (string) get_option( self::TPL, '' );
		if ( $old !== '' && isset( MorasDash_Billing_Store::templates()[ $old ] ) ) {
			MorasDash_Billing_Store::delete_template( $old );
		}
		$id = MorasDash_Billing_Store::save_template( $r['data'], true );
		update_option( self::TPL, $id, false );
	}

	private function save_email( array $in, $op ) {
		$cfg      = MorasDash_Mailer::config();
		$provider = in_array( $in['provider'] ?? '', array( 'wordpress', 'smtp', 'sendgrid', 'mailgun', 'postmark', 'resend' ), true ) ? $in['provider'] : 'WordPress';
		$merged   = array_merge(
			$cfg,
			array(
				'provider'   => $provider,
				'from_email' => $in['from_email'] ?? $cfg['from_email'],
				'from_name'  => $in['from_name'] ?? $cfg['from_name'],
			)
		);
		if ( $provider === 'smtp' ) {
			foreach ( array( 'smtp_host', 'smtp_port', 'smtp_user', 'smtp_secure' ) as $k ) {
				if ( isset( $in[ $k ] ) ) {
					$merged[ $k ] = $in[ $k ];
				}
			}
		}
		if ( $provider === 'mailgun' && isset( $in['mailgun_domain'] ) ) {
			$merged['mailgun_domain'] = $in['mailgun_domain'];
		}
		foreach ( array( 'smtp_password', 'sendgrid_key', 'mailgun_key', 'postmark_token', 'resend_key' ) as $k ) {
			if ( isset( $in[ $k ] ) && trim( (string) $in[ $k ] ) !== '' ) {
				$merged[ $k ] = $in[ $k ];
			}
		}
		MorasDash_Mailer::save_settings( $merged );

		if ( $op === 'test' ) {
			$res = MorasDash_Mailer::deliver(
				array(
					'to'      => (string) get_option( 'admin_email' ),
					'subject' => sprintf( /* translators: %s: site name */ __( 'Test email from %s', 'morasdash' ), get_bloginfo( 'name' ) ),
					'html'    => '<p>' . esc_html__( 'This is a test email from MorasDash. If you can read it, sending works.', 'morasdash' ) . '</p>',
					'text'    => __( 'This is a test email from MorasDash. If you can read it, sending works.', 'morasdash' ),
				)
			);
			if ( $res[0] ) {
				$this->mark( 'email', 'done' );
				$this->back( 'email', 'test_ok' );
			}
			$this->back( 'email', 'test_fail', $res[1] ?: __( 'The test email could not be sent.', 'morasdash' ) );
		}
	}

	private function save_payments( array $in ) {
		do_action( 'morasdash_setup_save_payments', $in );
		$keys = array();
		foreach ( array( 'paypal_user', 'upi_vpa' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$keys[] = $k;
			}
		}
		MorasDash_Settings::update( $in, $keys );
	}

	private function save_customers( array $in ) {
		if ( ! empty( $in['sync_wp'] ) ) {
			$n = MorasDash_Customers::sync_wordpress();
			$this->mark( 'customers', 'done' );
			/* translators: %d: number of customers */
			$this->back( 'customers', 'synced', sprintf( _n( '%d customer imported from your WordPress users.', '%d customers imported from your WordPress users.', $n, 'morasdash' ), $n ) );
		}
	}

	private function save_protect( array $in ) {
		update_option( 'morasdash_setup_protect_seen', 1, false );
		do_action( 'morasdash_setup_save_protect', $in );

		MorasDash_Settings::update( $in, array( 'disable_emojis', 'disable_embeds', 'limit_heartbeat' ) );

		if ( ! empty( $in['require_2fa_admins'] ) ) {
			$roles = (array) get_option( MorasDash_Two_Factor::OPTION_ROLES, array() );
			if ( ! in_array( 'administrator', $roles, true ) ) {
				$roles[] = 'administrator';
			}
			update_option( MorasDash_Two_Factor::OPTION_ROLES, array_values( $roles ) );
		}
	}
}
