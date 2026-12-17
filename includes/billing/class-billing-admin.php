<?php
/**
 * Billing screens and actions: coupons, invoices and invoice templates.
 *
 * - Every action checks the manage_options capability and a nonce.
 * - Each invoice stores its own GST rate and inter-state flag, so a later template change never alters
 *   an issued invoice's tax.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- every handler calls guard(), which checks the nonce and capability before any input is read.

require_once __DIR__ . '/class-billing-store.php';
require_once __DIR__ . '/class-billing-log.php';
require_once __DIR__ . '/class-invoice-summary.php';
require_once __DIR__ . '/class-customers.php';
require_once dirname( __DIR__ ) . '/payments/class-money.php';

class MorasDash_Billing_Admin {

	const NONCE     = 'morasdash_billing_action';

	public function init() {
		add_action( 'admin_post_morasdash_billing_coupon', array( $this, 'handle_coupon' ) );
		add_action( 'admin_post_morasdash_billing_invoice', array( $this, 'handle_invoice' ) );
		add_action( 'admin_post_morasdash_billing_template', array( $this, 'handle_template' ) );
		add_action( 'admin_post_morasdash_billing_action', array( $this, 'handle_action' ) );
		add_action( 'admin_post_morasdash_invoice_pdf', array( $this, 'handle_invoice_pdf' ) );
		add_action( 'admin_post_morasdash_template_preview', array( $this, 'handle_template_preview' ) );
		add_action( 'admin_post_morasdash_template_live_preview', array( $this, 'handle_template_live_preview' ) );
		add_action( 'admin_post_morasdash_email_live_preview', array( $this, 'handle_email_live_preview' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	private function guard( $nonce ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'morasdash' ), 403 );
		}
		check_admin_referer( $nonce );
	}

	private function back( $notice, $msg = '' ) {
		$args = array(
			'page'             => 'morasdash-billing',
			'morasdash_notice' => $notice,
		);
		if ( $msg !== '' ) {
			$args['morasdash_msg'] = $msg; // add_query_arg encodes it once
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	public function handle_coupon() {
		$this->guard( 'morasdash_billing_coupon' );
		$r = MorasDash_Billing_Store::coupon_input( wp_unslash( $_POST ), time() );
		if ( ! $r['ok'] ) {
			$this->back( 'invalid', $r['error'] );
		}
		if ( ! MorasDash_Billing_Store::add_coupon( $r['data'], time() ) ) {
			$this->back( 'duplicate', __( 'That coupon code already exists.', 'morasdash' ) );
		}
		$this->back( 'coupon_saved' );
	}

	public function handle_invoice() {
		$this->guard( 'morasdash_billing_invoice' );
		$in       = wp_unslash( $_POST );
		$in       = MorasDash_Customers::apply_to_invoice( $in, absint( $in['customer_id'] ?? 0 ) ); // blank fields come from the directory
		$template = MorasDash_Billing_Store::get_template( sanitize_text_field( $in['template_id'] ?? '' ) );
		$r        = MorasDash_Billing_Store::invoice_input( $in, $template );
		if ( ! $r['ok'] ) {
			$this->back( 'invalid', $r['error'] );
		}
		MorasDash_Billing_Store::add_invoice( $r['data'], time() );
		MorasDash_Billing_Log::add( 'Invoice created', (string) $r['data']['invoice_no'] );
		$this->back( 'invoice_saved' );
	}

	public function handle_template() {
		$this->guard( 'morasdash_billing_template' );
		$in = wp_unslash( $_POST );
		$r  = MorasDash_Invoice_Model::template_input( $in );
		if ( ! $r['ok'] ) {
			$this->back( 'invalid', $r['error'] );
		}
		MorasDash_Billing_Store::save_template( $r['data'], ! empty( $in['make_default'] ) );
		$this->back( 'template_saved' );
	}

	/** Loads the drag-and-drop builder script on the billing pages only. */
	public function enqueue() {
		$page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $page, array( 'morasdash-billing', 'morasdash-billing-setup' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'morasdash-billing', MORASDASH_URL . 'admin/css/billing.css', array( 'morasdash-ui' ), '1.3.0' );
		wp_enqueue_script( 'morasdash-live-preview', MORASDASH_URL . 'admin/js/live-preview.js', array(), '1.0.0', true );
		wp_enqueue_script( 'morasdash-billing-builder', MORASDASH_URL . 'admin/js/billing-builder.js', array(), '1.3.0', true );
	}

	/** Dispatches the per-row buttons: mark_paid, cancel_invoice, email_invoice, tpl_default, tpl_delete. */
	public function handle_action() {
		$this->guard( self::NONCE );
		$op  = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
		$id  = absint( $_POST['id'] ?? 0 );
		$tid = sanitize_text_field( wp_unslash( $_POST['template_id'] ?? '' ) );
		$now = time();

		if ( $op === 'mark_paid' ) {
			$ok = MorasDash_Billing_Store::mark_invoice_paid( $id, $now );
			if ( $ok ) {
				MorasDash_Billing_Log::add( 'Invoice marked paid', 'invoice id ' . $id );
				$inv = MorasDash_Billing_Store::find_invoice( $id );
				$r   = $inv ? self::send_template_email( 'receipt', $inv ) : array( false, __( 'Invoice not found.', 'morasdash' ) );
				if ( $r[0] ) {
					$this->back( 'receipt_sent' );
				}
				$this->back( 'paid_no_receipt', $r[1] ?: __( 'The receipt could not be sent.', 'morasdash' ) );
			}
			$this->back( 'invalid', __( 'That invoice is already paid or does not exist.', 'morasdash' ) );
		}
		if ( $op === 'record_payment' ) {
			$inv = MorasDash_Billing_Store::find_invoice( $id );
			if ( ! $inv ) {
				$this->back( 'invalid', __( 'Invoice not found.', 'morasdash' ) );
			}
			$r = MorasDash_Payments::input( wp_unslash( $_POST ), $inv, $now );
			if ( ! $r['ok'] ) {
				$this->back( 'invalid', $r['error'] );
			}
			if ( ! MorasDash_Payments::add( $id, $r['data'], $now ) ) {
				$this->back( 'invalid', __( 'The payment could not be saved.', 'morasdash' ) );
			}
			MorasDash_Billing_Log::add( 'Payment recorded', (string) $inv['invoice_no'] );
			$inv = MorasDash_Billing_Store::find_invoice( $id );
			if ( $inv && (int) $inv['paid_at'] > 0 ) {
				$mail = self::send_template_email( 'receipt', $inv );
				$this->back( $mail[0] ? 'receipt_sent' : 'paid_no_receipt', $mail[0] ? '' : ( $mail[1] ?: __( 'The receipt could not be sent.', 'morasdash' ) ) );
			}
			$this->back( 'payment_saved' );
		}
		if ( $op === 'set_irn' ) {
			$r = MorasDash_Invoice_Model::irn_input( wp_unslash( $_POST ) );
			if ( ! $r['ok'] ) {
				$this->back( 'invalid', $r['error'] );
			}
			if ( $r['data']['irn'] === '' || ! MorasDash_Billing_Store::set_irn( $id, $r['data'] ) ) {
				$this->back( 'invalid', __( 'Enter the IRN. A cancelled invoice cannot be changed.', 'morasdash' ) );
			}
			MorasDash_Billing_Log::add( 'E-invoice details saved', 'invoice id ' . $id );
			$this->back( 'irn_saved' );
		}
		if ( $op === 'cancel_invoice' ) {
			$reason = sanitize_text_field( wp_unslash( $_POST['reason'] ?? '' ) );
			if ( $reason === '' ) {
				$this->back( 'invalid', __( 'Give a reason for cancelling the invoice.', 'morasdash' ) );
			}
			if ( ! MorasDash_Billing_Store::cancel_invoice( $id, $now, $reason ) ) {
				$this->back( 'invalid', __( 'Only an unpaid invoice can be cancelled. For a paid invoice, issue a credit note.', 'morasdash' ) );
			}
			MorasDash_Billing_Log::add( 'Invoice cancelled', 'invoice id ' . $id . ': ' . $reason );
			$this->back( 'invoice_cancelled' );
		}
		if ( $op === 'email_invoice' ) {
			$inv = MorasDash_Billing_Store::find_invoice( $id );
			if ( ! $inv || (int) $inv['cancelled_at'] > 0 || ! is_email( $inv['customer_email'] ) ) {
				$this->back( 'invalid', __( 'That invoice has no valid customer email.', 'morasdash' ) );
			}
			$r = self::send_template_email( 'invoice_sent', $inv, true );
			if ( ! $r[0] ) {
				$this->back( 'invalid', $r[1] );
			}
			$this->back( $r[2] ? 'email_sent' : 'email_sent_no_pdf' );
		}
		if ( $op === 'tpl_default' ) {
			$ok = MorasDash_Billing_Store::set_default_template( $tid );
			$this->back( $ok ? 'template_default' : 'invalid', $ok ? '' : __( 'That template does not exist.', 'morasdash' ) );
		}
		if ( $op === 'tpl_delete' ) {
			$ok = MorasDash_Billing_Store::delete_template( $tid );
			$this->back( $ok ? 'template_deleted' : 'invalid', $ok ? '' : __( 'That template does not exist.', 'morasdash' ) );
		}
		$this->back( 'invalid', __( 'Unknown action.', 'morasdash' ) );
	}

	/**
	 * Renders an invoice to PDF bytes. Used for downloads and for template previews, so both look the same.
	 * Totals come from the invoice's stored tax rate and inter-state flag.
	 */
	public static function render_invoice_pdf( array $inv, array $items, array $tpl ) {
		$totals = MorasDash_Invoice_Model::invoice_totals( $inv, $items );
		$fmt    = function ( $minor, $currency ) {
			return MorasDash_Money::format( (int) $minor, $currency );
		};
		return MorasDash_PDF::build( MorasDash_Invoice_Layout::pages( $inv, $items, $totals, $tpl, $fmt ) );
	}

	/** A sample invoice for previews. The tax rate comes from the template being previewed. */
	public static function sample_invoice( array $tpl ) {
		$now = time();
		return array(
			'customer_name'    => 'Sample Customer Pvt Ltd',
			'customer_email'   => 'billing@example.com',
			'customer_address' => "22 Sample Road\nIndiranagar, Bengaluru 560038",
			'customer_state'   => 'Karnataka',
			'customer_gstin'   => '29ABCDE1234F1ZW', // fictitious, with a valid check character
			'created_at'       => $now,
			'due_date'         => $now + 14 * DAY_IN_SECONDS,
			'paid_at'          => 0,
			'currency'         => 'INR',
			'tax_rate'         => (float) ( $tpl['tax_rate'] ?? 0 ),
			'inter_state'      => 0,
			'invoice_no'       => 'PREVIEW/0001',
		);
	}

	/** Sample line items for previews. */
	public static function sample_items() {
		return array(
			array(
				'description' => 'Website design and build',
				'qty'         => 1,
				'rate'        => 5000000,
			),
			array(
				'description' => 'Monthly hosting and care plan (12 months)',
				'qty'         => 12,
				'rate'        => 99900,
			),
		);
	}

	/**
	 * Live preview of the template form: renders a sample invoice from the values on screen.
	 * Nothing is saved. Errors are shown in the preview frame in plain words.
	 */
	public function handle_template_live_preview() {
		$this->guard_preview( 'morasdash_template_live_preview', 'mds_preview_nonce' );
		$r = MorasDash_Invoice_Model::template_input( wp_unslash( $_POST ) );
		if ( ! $r['ok'] ) {
			$this->preview_message( $r['error'] );
		}
		$this->stream_pdf( self::render_invoice_pdf( self::sample_invoice( $r['data'] ), self::sample_items(), $r['data'] ), 'template-preview.pdf' );
	}

	/**
	 * Live preview of an email template: fills the sample values into the subject and body, as typed.
	 * Nothing is saved. The page is served sandboxed, with no scripts.
	 */
	public function handle_email_live_preview() {
		$this->guard_preview( 'morasdash_email_live_preview', 'mds_preview_nonce' );
		$type = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) );
		if ( ! array_key_exists( $type, MorasDash_Email_Templates::types() ) ) {
			$this->preview_message( __( 'Choose an email type to preview.', 'morasdash' ) );
		}
		$subject = sanitize_text_field( wp_unslash( $_POST['subject'] ?? '' ) );
		if ( sanitize_key( wp_unslash( $_POST['mode'] ?? '' ) ) === 'blocks' ) {
			$blocks = MorasDash_Email_Blocks::clean( json_decode( wp_unslash( $_POST['blocks_json'] ?? '[]' ), true ) );
			$html   = MorasDash_Email_Blocks::html( $blocks );
		} else {
			$html = wp_unslash( $_POST['html'] ?? '' );
		}
		$out = MorasDash_Email_Templates::render(
			array(
				'subject' => $subject,
				'html'    => $html,
			),
			self::sample_vars()
		);

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Content-Security-Policy: sandbox' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		echo '<!doctype html><html><head><meta charset="utf-8"><title>' . esc_html( $out['subject'] ) . '</title></head>'
			. '<body style="margin:0;padding:20px;background:#f4f5f7;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif">'
			. '<p style="margin:0 0 12px;font:600 13px/1.4 -apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#555">Subject: ' . esc_html( $out['subject'] ) . '</p>'
			. '<div style="background:#fff;max-width:640px;margin:0 auto;padding:24px;border-radius:8px">' . $out['html'] . '</div></body></html>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html() output is sanitised by the template class
		exit;
	}

	/** Sample values for email previews, one per placeholder. */
	public static function sample_vars() {
		return array(
			'customer_name' => 'Asha Rao',
			'company_name'  => 'Sample Studio',
			'invoice_no'    => 'INV-2026-0042',
			'amount'        => 'INR 12,500.00',
			'due_date'      => '15 Nov 2026',
			'payment_link'  => 'https://example.com/pay/sample',
			'description'   => 'Website design, November',
		);
	}

	/** Checks the capability and the preview nonce. Preview actions are read-only. */
	private function guard_preview( $action, $nonce_field ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'morasdash' ), 403 );
		}
		check_admin_referer( $action, $nonce_field );
	}

	/** Shows a short plain message inside the preview frame, sandboxed. */
	private function preview_message( $text ) {
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Content-Security-Policy: sandbox' );
		echo '<!doctype html><html><head><meta charset="utf-8"></head><body style="font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;padding:20px;color:#b91c1c">'
			. '<p>' . esc_html( $text ) . '</p></body></html>';
		exit;
	}

	private function stream_pdf( $bytes, $filename ) {
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Content-Length: ' . strlen( $bytes ) );
		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF bytes
		exit;
	}

	/** Streams one invoice as a PDF. The nonce is tied to the invoice id. */
	public function handle_invoice_pdf() {
		$id = absint( $_GET['id'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'morasdash' ), 403 );
		}
		check_admin_referer( 'morasdash_invoice_pdf_' . $id );
		$inv = MorasDash_Billing_Store::find_invoice( $id );
		if ( ! $inv ) {
			wp_die( esc_html__( 'Invoice not found.', 'morasdash' ), 404 );
		}
		$items = json_decode( (string) $inv['items'], true );
		if ( ! is_array( $items ) || ! $items ) {
			$items = array(
				array(
					'description' => 'Services',
					'qty'         => 1,
					'rate'        => (int) $inv['amount'],
				),
			);
		}
		$tpl = MorasDash_Billing_Store::get_template( (string) $inv['template_id'] );
		$this->stream_pdf( self::render_invoice_pdf( $inv, $items, $tpl ), $inv['invoice_no'] . '.pdf' );
	}

	/** Streams a sample invoice rendered with a template, so the layout can be checked before use. */
	public function handle_template_preview() {
		$id = sanitize_text_field( wp_unslash( $_GET['id'] ?? '' ) );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'morasdash' ), 403 );
		}
		check_admin_referer( 'morasdash_template_preview_' . $id );
		$tpl = MorasDash_Billing_Store::get_template( $id );
		$this->stream_pdf( self::render_invoice_pdf( self::sample_invoice( $tpl ), self::sample_items(), $tpl ), 'template-preview.pdf' );
	}

	/**
	 * Renders one email template for an invoice and sends it through the configured provider.
	 * Returns [ ok, error, pdf_attached ]. The PDF is attached when $attach is true and the provider supports it.
	 */
	public static function send_template_email( $type, array $inv, $attach = false ) {
		$tpl  = MorasDash_Email_Templates::get( $type );
		$vars = array(
			'customer_name' => (string) $inv['customer_name'],
			'company_name'  => (string) get_bloginfo( 'name' ),
			'invoice_no'    => (string) $inv['invoice_no'],
			'amount'        => MorasDash_Money::format( (int) $inv['amount'], $inv['currency'] ),
			'due_date'      => gmdate( 'j M Y', (int) $inv['due_date'] ),
			'payment_link'  => (string) ( $inv['payment_link'] ?? '' ),
			'description'   => (string) $inv['description'],
		);
		$out  = MorasDash_Email_Templates::render( $tpl, $vars );
		$msg  = array(
			'to'      => (string) $inv['customer_email'],
			'subject' => $out['subject'],
			'html'    => $out['html'],
			'text'    => MorasDash_Email_Templates::to_text( $out['html'] ),
		);
		if ( $attach ) {
			$items              = json_decode( (string) ( $inv['items'] ?? '' ), true ) ?: array();
			$tpl_obj            = MorasDash_Billing_Store::get_template( $inv['template_id'] ?? '' );
			$pdf                = self::render_invoice_pdf( $inv, $items, $tpl_obj );
			$msg['attachments'] = array(
				array(
					'name'    => 'invoice-' . sanitize_file_name( $inv['invoice_no'] ) . '.pdf',
					'type'    => 'application/pdf',
					'content' => $pdf,
				),
			);
		}
		$res = MorasDash_Mailer::deliver( $msg );
		MorasDash_Billing_Log::add( ( $res[0] ? 'Email sent: ' : 'Email failed: ' ) . $type, (string) $inv['invoice_no'] . ( $res[0] ? '' : ' - ' . $res[1] ) );
		return array( $res[0], $res[1], $res[2] );
	}
}
