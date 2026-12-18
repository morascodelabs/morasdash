<?php
/**
 * Invoices: the invoice list with totals and filters, plus templates and coupons.
 * Each section is a tab. The active tab comes from a fixed allowlist, so unknown values fall back to Invoices.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- this template is included inside a function, so these are local variables.

$notice = isset( $_GET['morasdash_notice'] ) ? sanitize_key( wp_unslash( $_GET['morasdash_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$msg    = isset( $_GET['morasdash_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['morasdash_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

$messages = array(
	'coupon_saved'       => array( 'success', __( 'Coupon saved.', 'morasdash' ) ),
	'invoice_saved'      => array( 'success', __( 'Invoice created.', 'morasdash' ) ),
	'invoice_cancelled'  => array( 'success', __( 'Invoice cancelled. Its number stays used.', 'morasdash' ) ),
	'irn_saved'          => array( 'success', __( 'E-invoice details saved. The PDF now shows the IRN and its QR.', 'morasdash' ) ),
	'payment_saved'      => array( 'success', __( 'Payment recorded. The invoice is part paid.', 'morasdash' ) ),
	'template_saved'     => array( 'success', __( 'Template saved.', 'morasdash' ) ),
	'template_default'   => array( 'success', __( 'Default template updated.', 'morasdash' ) ),
	'template_deleted'   => array( 'success', __( 'Template deleted. Invoices already issued keep their own tax and totals.', 'morasdash' ) ),
	'paid'               => array( 'success', __( 'Invoice marked as paid. No more reminders will be sent for it.', 'morasdash' ) ),
	'receipt_sent'       => array( 'success', __( 'Invoice marked as paid and a receipt was emailed.', 'morasdash' ) ),
	'paid_no_receipt'    => array( 'warning', __( 'Invoice marked as paid, but the receipt email could not be sent.', 'morasdash' ) ),
	'email_sent'         => array( 'success', __( 'Invoice emailed with its PDF attached.', 'morasdash' ) ),
	'email_sent_no_pdf'  => array( 'warning', __( 'Invoice emailed. Your email provider does not attach PDFs, so the customer gets the payment link and details without the PDF.', 'morasdash' ) ),
	'invalid'            => array( 'error', $msg ?: __( 'Check the values and try again.', 'morasdash' ) ),
	'duplicate'          => array( 'error', $msg ),
);

$tabs = array(
	'invoices'      => __( 'Invoices', 'morasdash' ),
	'templates'     => __( 'Templates', 'morasdash' ),
	'coupons'       => __( 'Coupons', 'morasdash' ),
);
$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'invoices'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( ! isset( $tabs[ $tab ] ) ) {
	$tab = 'invoices';
}

$now           = time();
$status_filter = MorasDash_Invoice_Summary::filter_value( isset( $_GET['status'] ) ? wp_unslash( $_GET['status'] ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$search        = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

$templates     = MorasDash_Billing_Store::templates();
$default_id    = MorasDash_Billing_Store::default_template_id();
$coupons       = MorasDash_Billing_Store::list_coupons();
$invoices      = MorasDash_Billing_Store::list_invoices();
$all_rows      = MorasDash_Billing_Store::invoice_totals_rows(); // figures cover every invoice; the list below shows the latest 200
$totals        = MorasDash_Invoice_Summary::totals( $all_rows, $now );
$counts        = MorasDash_Invoice_Summary::counts( $all_rows, $now );
$visible       = MorasDash_Invoice_Summary::filter( $invoices, $status_filter, $search, $now );
$nonce         = wp_create_nonce( MorasDash_Billing_Admin::NONCE );
$post_url      = esc_url( admin_url( 'admin-post.php' ) );

/** Money for the summary: one line per currency, never added across currencies. */
$money_lines   = function ( $field ) use ( $totals ) {
	$lines = array();
	foreach ( $totals as $cur => $row ) {
		if ( (int) $row[ $field ] > 0 ) {
			$lines[] = MorasDash_Money::format( (int) $row[ $field ], (string) $cur );
		}
	}
	return $lines ? implode( ' · ', $lines ) : '—';
};
$overdue_count = 0;
$open_count    = 0;
foreach ( $totals as $row ) {
	$overdue_count += (int) $row['overdue_count'];
	$open_count    += (int) $row['open_count'];
}

/** Link to this screen with a filter applied. */
$tab_url = function ( $args = array() ) {
	return esc_url( add_query_arg( array_merge( array( 'page' => 'morasdash-billing' ), $args ), admin_url( 'admin.php' ) ) );
};
?>
<div class="mds-billing">
	<?php MorasDash_UI::head( __( 'Invoices', 'morasdash' ), __( 'Create invoices, email them with their PDF, and see what is paid and what is overdue.', 'morasdash' ) ); ?>

	<?php require __DIR__ . '/partials/billing-tabs.php'; ?>

	<?php if ( isset( $messages[ $notice ] ) ) : ?>
		<div class="notice notice-<?php echo esc_attr( $messages[ $notice ][0] ); ?> is-dismissible"><p><?php echo esc_html( $messages[ $notice ][1] ); ?></p></div>
	<?php endif; ?>

	<?php if ( $tab === 'invoices' ) : ?>

		<section class="mds-summary" aria-label="<?php esc_attr_e( 'Totals', 'morasdash' ); ?>">
			<div class="mds-summary__item">
				<div class="mds-summary__label"><?php esc_html_e( 'Outstanding', 'morasdash' ); ?></div>
				<div class="mds-summary__value"><?php echo esc_html( $money_lines( 'outstanding' ) ); ?></div>
				<div class="mds-summary__sub"><?php echo esc_html( sprintf( /* translators: %d: number of unpaid invoices */ _n( '%d unpaid invoice', '%d unpaid invoices', $open_count, 'morasdash' ), $open_count ) ); ?></div>
			</div>
			<div class="mds-summary__item mds-summary__item--danger">
				<div class="mds-summary__label"><?php esc_html_e( 'Overdue', 'morasdash' ); ?></div>
				<div class="mds-summary__value"><?php echo esc_html( $money_lines( 'overdue' ) ); ?></div>
				<div class="mds-summary__sub"><?php echo esc_html( sprintf( /* translators: %d: number of overdue invoices */ _n( '%d past due', '%d past due', $overdue_count, 'morasdash' ), $overdue_count ) ); ?></div>
			</div>
			<div class="mds-summary__item mds-summary__item--success">
				<div class="mds-summary__label"><?php esc_html_e( 'Paid', 'morasdash' ); ?></div>
				<div class="mds-summary__value"><?php echo esc_html( $money_lines( 'paid' ) ); ?></div>
				<div class="mds-summary__sub"><?php echo esc_html( sprintf( /* translators: %d: number of paid invoices */ _n( '%d paid invoice', '%d paid invoices', $counts['paid'], 'morasdash' ), $counts['paid'] ) ); ?></div>
			</div>
		</section>

		<details class="morasdash-card" <?php echo $invoices ? '' : 'open'; ?>>
			<summary class="morasdash-card-title"><?php esc_html_e( 'Create an invoice', 'morasdash' ); ?></summary>
			<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="mds-form-grid">
				<input type="hidden" name="action" value="morasdash_billing_invoice">
				<?php wp_nonce_field( 'morasdash_billing_invoice' ); ?>

				<label class="mds-field mds-field--wide"><span><?php esc_html_e( 'Customer from directory', 'morasdash' ); ?></span>
					<select name="customer_id">
						<option value="0"><?php esc_html_e( 'Type the details below', 'morasdash' ); ?></option>
						<?php foreach ( MorasDash_Customers::list_customers( 500 ) as $cust ) : ?>
							<option value="<?php echo (int) $cust['id']; ?>"><?php echo esc_html( $cust['name'] . ' <' . $cust['email'] . '>' ); ?></option>
						<?php endforeach; ?>
					</select></label>
				<label class="mds-field"><span><?php esc_html_e( 'Customer name', 'morasdash' ); ?></span><input type="text" name="customer_name"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Email', 'morasdash' ); ?></span><input type="email" name="customer_email"></label>
				<label class="mds-field mds-field--wide"><span><?php esc_html_e( 'Customer address', 'morasdash' ); ?></span><textarea name="customer_address" rows="2"></textarea></label>
				<label class="mds-field"><span><?php esc_html_e( 'Customer state (place of supply)', 'morasdash' ); ?></span><?php echo MorasDash_UI::state_select( 'customer_state' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?>
					<small class="description"><?php esc_html_e( 'Decides CGST and SGST or IGST. Leave blank to use the state in the customer GSTIN.', 'morasdash' ); ?></small></label>
				<label class="mds-field"><span><?php esc_html_e( 'Customer GSTIN (B2B, optional)', 'morasdash' ); ?></span><input type="text" name="customer_gstin" maxlength="15" autocapitalize="characters" spellcheck="false" pattern="[0-9]{2}[A-Za-z]{5}[0-9]{4}[A-Za-z][1-9A-Za-z][Zz][0-9A-Za-z]" placeholder="29ABCDE1234F1ZW"></label>
				<label class="mds-check"><input type="checkbox" name="reverse_charge" value="1"> <span><?php esc_html_e( 'Reverse charge: the customer pays the GST (B2B only)', 'morasdash' ); ?></span></label>
				<label class="mds-field"><span><?php esc_html_e( 'Exchange rate (₹ per 1 unit, foreign currency only)', 'morasdash' ); ?></span><input type="text" name="fx_rate" inputmode="decimal" placeholder="83.25"></label>
				<label class="mds-field" data-mds-export><span><?php esc_html_e( 'Country (exports only)', 'morasdash' ); ?></span><input type="text" name="customer_country" maxlength="60" autocomplete="country-name" placeholder="<?php esc_attr_e( 'United States', 'morasdash' ); ?>"></label>
				<label class="mds-field" data-mds-export><span><?php esc_html_e( 'Export tax', 'morasdash' ); ?></span>
					<select name="export_mode">
						<option value="auto"><?php esc_html_e( 'Automatic: under LUT if the template has one for this year', 'morasdash' ); ?></option>
						<option value="lut"><?php esc_html_e( 'Under LUT, without IGST', 'morasdash' ); ?></option>
						<option value="igst"><?php esc_html_e( 'With IGST', 'morasdash' ); ?></option>
					</select></label>
				<label class="mds-field"><span><?php esc_html_e( 'Template', 'morasdash' ); ?></span>
					<select name="template_id">
						<?php
						if ( ! $templates ) :
							?>
							<option value=""><?php esc_html_e( 'Default (site name, no GST)', 'morasdash' ); ?></option><?php endif; ?>
						<?php foreach ( $templates as $tid => $t ) : ?>
							<option value="<?php echo esc_attr( $tid ); ?>" <?php selected( $tid, $default_id ); ?>><?php echo esc_html( $t['name'] ); ?></option>
						<?php endforeach; ?>
					</select></label>

				<label class="mds-field mds-field--wide"><span><?php esc_html_e( 'Line items', 'morasdash' ); ?></span>
					<textarea name="items" rows="4" placeholder="Website design | 1 | 50000&#10;Hosting | 12 | 999"></textarea>
					<small class="description"><?php esc_html_e( 'One line per item: description | quantity | rate, optionally | GST % | HSN/SAC. Quantity may have decimals and a unit, such as 2.5 hrs. Rates are in major units, such as 999.50. Tax is added from the template.', 'morasdash' ); ?></small></label>
				<label class="mds-field"><span><?php esc_html_e( 'Or a single amount', 'morasdash' ); ?></span><input type="text" name="amount" placeholder="1500.00"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Description (single amount)', 'morasdash' ); ?></span><input type="text" name="description" maxlength="255"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Currency', 'morasdash' ); ?></span><input type="text" name="currency" value="INR" maxlength="3" required></label>
				<label class="mds-field"><span><?php esc_html_e( 'Due date', 'morasdash' ); ?></span><input type="date" name="due_date" required></label>

				<?php do_action( 'morasdash_invoice_form_fields' ); ?>

				<div class="mds-form-actions mds-field--wide">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Create invoice', 'morasdash' ); ?></button>
				</div>
			</form>
		</details>

		<div class="morasdash-card">
			<div class="morasdash-card-header">
				<h2 class="morasdash-card-title"><?php esc_html_e( 'Invoices', 'morasdash' ); ?></h2>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="mds-search" role="search">
					<input type="hidden" name="page" value="morasdash-billing">
					<input type="hidden" name="tab" value="invoices">
					<input type="hidden" name="status" value="<?php echo esc_attr( $status_filter ); ?>">
					<label class="mds-sr-only" for="mds-invoice-search"><?php esc_html_e( 'Search invoices', 'morasdash' ); ?></label>
					<input type="search" id="mds-invoice-search" name="q" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search number, customer or email', 'morasdash' ); ?>">
					<button type="submit" class="button"><?php esc_html_e( 'Search', 'morasdash' ); ?></button>
				</form>
			</div>

			<nav class="mds-filters" aria-label="<?php esc_attr_e( 'Filter invoices by status', 'morasdash' ); ?>">
				<?php
				$filter_labels = array(
					'all'     => __( 'All', 'morasdash' ),
					'unpaid'  => __( 'Unpaid', 'morasdash' ),
					'overdue' => __( 'Overdue', 'morasdash' ),
					'paid'    => __( 'Paid', 'morasdash' ),
					'cancelled' => __( 'Cancelled', 'morasdash' ),
				);
				foreach ( $filter_labels as $value => $label ) :
					$url_args = array(
						'tab'    => 'invoices',
						'status' => $value,
					);
					if ( $search !== '' ) {
						$url_args['q'] = $search;
					}
					?>
					<a class="mds-filter<?php echo $status_filter === $value ? ' is-active' : ''; ?>" href="<?php echo esc_url( $tab_url( $url_args ) ); ?>"<?php echo $status_filter === $value ? ' aria-current="page"' : ''; ?>>
						<?php echo esc_html( $label ); ?> <span class="mds-filter__count"><?php echo (int) $counts[ $value ]; ?></span>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php if ( $visible ) : ?>
				<div class="mds-scroll mds-scroll--cards"><table class="widefat striped mds-cards">
					<thead><tr><th><?php esc_html_e( 'Invoice', 'morasdash' ); ?></th><th><?php esc_html_e( 'Customer', 'morasdash' ); ?></th><th><?php esc_html_e( 'Amount', 'morasdash' ); ?></th><th><?php esc_html_e( 'Due', 'morasdash' ); ?></th><th><?php esc_html_e( 'Status', 'morasdash' ); ?></th><th><span class="mds-sr-only"><?php esc_html_e( 'Actions', 'morasdash' ); ?></span></th></tr></thead>
					<tbody>
					<?php
					foreach ( $visible as $inv ) :
						$id    = (int) $inv['id'];
						$state = MorasDash_Invoice_Summary::status( $inv, $now );
						$pills = array(
							'paid'    => array( 'mds-pill-success', __( 'Paid', 'morasdash' ) ),
							'overdue' => array( 'mds-pill-danger', __( 'Overdue', 'morasdash' ) ),
							'unpaid'  => array( 'mds-pill-warning', __( 'Unpaid', 'morasdash' ) ),
							'cancelled' => array( 'mds-pill-muted', __( 'Cancelled', 'morasdash' ) ),
						);
						?>
						<tr>
							<td data-label="<?php esc_attr_e( 'Invoice', 'morasdash' ); ?>"><code><?php echo esc_html( $inv['invoice_no'] ); ?></code></td>
							<td data-label="<?php esc_attr_e( 'Customer', 'morasdash' ); ?>"><?php echo esc_html( $inv['customer_name'] ); ?><br><span class="description"><?php echo esc_html( $inv['customer_email'] ); ?></span></td>
							<td data-label="<?php esc_attr_e( 'Amount', 'morasdash' ); ?>" class="mds-amount"><?php echo esc_html( MorasDash_Money::format( (int) $inv['amount'], $inv['currency'] ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Due', 'morasdash' ); ?>"><?php echo esc_html( gmdate( 'j M Y', (int) $inv['due_date'] ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Status', 'morasdash' ); ?>"><span class="mds-pill <?php echo esc_attr( $pills[ $state ][0] ); ?>"><?php echo esc_html( $pills[ $state ][1] ); ?></span>
								<?php $mds_irn = MorasDash_Invoice_Model::irn_status( $inv, MorasDash_Billing_Store::get_template( (string) $inv['template_id'] ), $now ); ?>
								<?php if ( $mds_irn !== '' ) : ?>
									<br><span class="mds-pill <?php echo $mds_irn === 'late' ? 'mds-pill-danger' : 'mds-pill-warning'; ?>"><?php echo esc_html( $mds_irn === 'late' ? __( 'IRN due: 30-day limit', 'morasdash' ) : __( 'IRN missing', 'morasdash' ) ); ?></span>
								<?php endif; ?>
								<?php if ( in_array( $state, array( 'unpaid', 'overdue' ), true ) && (int) ( $inv['received'] ?? 0 ) > 0 ) : ?>
									<br><span class="description"><?php echo esc_html( sprintf( /* translators: %s: amount still owed */ __( 'Part paid, %s owed', 'morasdash' ), MorasDash_Money::format( MorasDash_Payments::balance( $inv ), $inv['currency'] ) ) ); ?></span>
								<?php endif; ?>
							</td>
							<td class="mds-row-actions">
								<a class="button button-small" target="_blank" rel="noopener" href="
								<?php
								echo esc_url(
									wp_nonce_url(
										add_query_arg(
											array(
												'action' => 'morasdash_invoice_pdf',
												'id'     => $id,
											),
											admin_url( 'admin-post.php' )
										),
										'morasdash_invoice_pdf_' . $id
									)
								);
								?>
																									"><?php esc_html_e( 'PDF', 'morasdash' ); ?></a>
								<?php do_action( 'morasdash_invoice_row_actions', $inv ); ?>
								<?php if ( ! (int) $inv['paid_at'] && ! (int) ( $inv['cancelled_at'] ?? 0 ) ) : ?>
									<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="mds-inline">
										<input type="hidden" name="action" value="morasdash_billing_action">
										<input type="hidden" name="op" value="email_invoice">
										<input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>">
										<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>">
										<button type="submit" class="button button-small"><?php esc_html_e( 'Email', 'morasdash' ); ?></button>
									</form>
									<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="mds-inline">
										<input type="hidden" name="action" value="morasdash_billing_action">
										<input type="hidden" name="op" value="mark_paid">
										<input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>">
										<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>">
										<button type="submit" class="button button-small"><?php esc_html_e( 'Mark paid', 'morasdash' ); ?></button>
									</form>
									<details class="mds-inline mds-pay">
										<summary class="button button-small"><?php esc_html_e( 'Record payment', 'morasdash' ); ?></summary>
										<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="mds-form-grid">
											<input type="hidden" name="action" value="morasdash_billing_action">
											<input type="hidden" name="op" value="record_payment">
											<input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>">
											<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>">
											<label class="mds-field"><span><?php esc_html_e( 'Amount received', 'morasdash' ); ?></span><input type="text" name="amount" inputmode="decimal" required value="<?php echo esc_attr( number_format( MorasDash_Payments::balance( $inv ) / 100, 2, '.', '' ) ); ?>"></label>
											<label class="mds-field"><span><?php esc_html_e( 'Date received', 'morasdash' ); ?></span><input type="date" name="paid_on" value="<?php echo esc_attr( gmdate( 'Y-m-d', $now + 19800 ) ); ?>"></label>
											<label class="mds-field"><span><?php esc_html_e( 'Method', 'morasdash' ); ?></span><select name="method">
												<?php foreach ( MorasDash_Payments::METHODS as $mv => $ml ) : ?>
													<option value="<?php echo esc_attr( $mv ); ?>"><?php echo esc_html( $ml ); ?></option>
												<?php endforeach; ?>
											</select></label>
											<label class="mds-field"><span><?php esc_html_e( 'UTR or reference', 'morasdash' ); ?></span><input type="text" name="reference" maxlength="64"></label>
											<label class="mds-field"><span><?php esc_html_e( 'TDS deducted by customer', 'morasdash' ); ?></span><input type="text" name="tds" inputmode="decimal" placeholder="0"></label>
											<label class="mds-field"><span><?php esc_html_e( 'TDS section', 'morasdash' ); ?></span><select name="tds_section">
												<?php foreach ( MorasDash_Payments::TDS_SECTIONS as $sec ) : ?>
													<option value="<?php echo esc_attr( $sec ); ?>" <?php selected( $sec, '194J' ); ?>><?php echo esc_html( $sec === 'other' ? __( 'Other', 'morasdash' ) : $sec ); ?></option>
												<?php endforeach; ?>
											</select></label>
											<label class="mds-field"><span><?php esc_html_e( "Customer's TAN (optional)", 'morasdash' ); ?></span><input type="text" name="tan" maxlength="10" autocapitalize="characters"></label>
											<button type="submit" class="button button-small button-primary"><?php esc_html_e( 'Save payment', 'morasdash' ); ?></button>
										</form>
									</details>
									<details class="mds-inline mds-irn">
										<summary class="button button-small"><?php esc_html_e( 'E-invoice', 'morasdash' ); ?></summary>
										<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="mds-form-grid">
											<input type="hidden" name="action" value="morasdash_billing_action">
											<input type="hidden" name="op" value="set_irn">
											<input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>">
											<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>">
											<label class="mds-field mds-field--wide"><span><?php esc_html_e( 'IRN (64 characters, from the IRP)', 'morasdash' ); ?></span><input type="text" name="irn" maxlength="64" required spellcheck="false" value="<?php echo esc_attr( $inv['irn'] ?? '' ); ?>"></label>
											<label class="mds-field"><span><?php esc_html_e( 'Ack no', 'morasdash' ); ?></span><input type="text" name="irn_ack_no" maxlength="20" inputmode="numeric" value="<?php echo esc_attr( $inv['irn_ack_no'] ?? '' ); ?>"></label>
											<label class="mds-field"><span><?php esc_html_e( 'Ack date', 'morasdash' ); ?></span><input type="text" name="irn_ack_date" maxlength="30" placeholder="2026-12-17 14:05" value="<?php echo esc_attr( $inv['irn_ack_date'] ?? '' ); ?>"></label>
											<label class="mds-field mds-field--wide"><span><?php esc_html_e( 'Signed QR text (SignedQRCode)', 'morasdash' ); ?></span><textarea name="irn_qr" rows="3" spellcheck="false"><?php echo esc_textarea( $inv['irn_qr'] ?? '' ); ?></textarea></label>
											<button type="submit" class="button button-small button-primary"><?php esc_html_e( 'Save e-invoice details', 'morasdash' ); ?></button>
										</form>
									</details>
									<details class="mds-inline mds-cancel">
										<summary class="button button-small button-link-delete"><?php esc_html_e( 'Cancel', 'morasdash' ); ?></summary>
										<form method="post" action="<?php echo esc_url( $post_url ); ?>">
											<input type="hidden" name="action" value="morasdash_billing_action">
											<input type="hidden" name="op" value="cancel_invoice">
											<input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>">
											<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>">
											<label class="mds-field"><span><?php esc_html_e( 'Reason', 'morasdash' ); ?></span><input type="text" name="reason" required maxlength="255" placeholder="<?php esc_attr_e( 'Wrong amount; reissued as a new invoice', 'morasdash' ); ?>"></label>
											<button type="submit" class="button button-small"><?php esc_html_e( 'Cancel invoice', 'morasdash' ); ?></button>
											<p class="description"><?php esc_html_e( 'The number stays used. The invoice leaves totals, reminders and the GST summary. This cannot be undone.', 'morasdash' ); ?></p>
										</form>
									</details>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table></div>

			<?php elseif ( $invoices ) : ?>
				<p class="mds-empty"><?php esc_html_e( 'No invoices match this filter or search. Clear the search or choose All.', 'morasdash' ); ?></p>
			<?php else : ?>
				<p class="mds-empty"><?php esc_html_e( 'No invoices yet. Create one above, and it will appear here.', 'morasdash' ); ?></p>
			<?php endif; ?>
		</div>

		<?php
		$mds_fy     = MorasDash_Invoice_Model::fy_of( $now );
		$mds_from   = gmmktime( 0, 0, 0, 4, 1, $mds_fy ) - 19800;
		$mds_tds    = MorasDash_Payments::tds_by_quarter( MorasDash_Payments::tds_between( $mds_from, $now ) );
		$mds_tdsany = array_sum( array_column( $mds_tds, 'count' ) ) > 0;
		?>
		<?php if ( $mds_tdsany ) : ?>
			<div class="morasdash-card">
				<h2><?php echo esc_html( sprintf( /* translators: %s: financial year such as 2026-27 */ __( 'TDS deducted by customers, FY %s', 'morasdash' ), MorasDash_Invoice_Model::fy_label( $mds_fy ) ) ); ?></h2>
				<div class="mds-scroll"><table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Quarter', 'morasdash' ); ?></th><th><?php esc_html_e( 'Payments', 'morasdash' ); ?></th><th><?php esc_html_e( 'TDS', 'morasdash' ); ?></th><th><?php esc_html_e( 'By section', 'morasdash' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $mds_tds as $q => $row ) : ?>
						<tr><td><?php echo esc_html( $q ); ?></td><td><?php echo (int) $row['count']; ?></td><td><?php echo esc_html( MorasDash_GST::format_inr( $row['tds'] ) ); ?></td><td>
							<?php
							$mds_parts = array();
							foreach ( $row['sections'] as $sec => $amt ) {
								$mds_parts[] = $sec . ': ' . MorasDash_GST::format_inr( $amt );
							}
							echo esc_html( implode( ', ', $mds_parts ) );
							?>
						</td></tr>
					<?php endforeach; ?>
					</tbody>
				</table></div>
				<p class="description"><?php esc_html_e( 'Check these against Form 26AS or AIS each quarter, and ask customers for Form 16A. TDS counts as received on the invoice.', 'morasdash' ); ?></p>
			</div>
		<?php endif; ?>
	<?php elseif ( $tab === 'templates' ) : ?>

		<div class="morasdash-card">
			<h2><?php esc_html_e( 'Invoice templates', 'morasdash' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Each invoice uses one template: your business details, GST number, tax rate, bank or UPI payment details, a payment QR code, terms and footer. Keep one per business or per client. The default is used when none is chosen.', 'morasdash' ); ?></p>

			<?php if ( $templates ) : ?>
				<div class="mds-scroll mds-scroll--cards"><table class="widefat striped mds-cards">
					<thead><tr><th><?php esc_html_e( 'Template', 'morasdash' ); ?></th><th><?php esc_html_e( 'Business', 'morasdash' ); ?></th><th><?php esc_html_e( 'GST', 'morasdash' ); ?></th><th><?php esc_html_e( 'Payment', 'morasdash' ); ?></th><th><span class="mds-sr-only"><?php esc_html_e( 'Actions', 'morasdash' ); ?></span></th></tr></thead>
					<tbody>
					<?php foreach ( $templates as $tid => $t ) : ?>
						<tr>
							<td data-label="<?php esc_attr_e( 'Template', 'morasdash' ); ?>"><span class="mds-swatch" style="--mds-swatch:<?php echo esc_attr( $t['accent'] ); ?>"></span>
								<strong><?php echo esc_html( $t['name'] ); ?></strong>
								<?php
								if ( $tid === $default_id ) :
									?>
									<span class="mds-pill mds-pill-info"><?php esc_html_e( 'Default', 'morasdash' ); ?></span><?php endif; ?></td>
							<td data-label="<?php esc_attr_e( 'Business', 'morasdash' ); ?>"><?php echo esc_html( $t['company_name'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'GST', 'morasdash' ); ?>"><?php echo $t['gstin'] !== '' ? esc_html( $t['gstin'] . ' · ' . rtrim( rtrim( number_format( (float) $t['tax_rate'], 2, '.', '' ), '0' ), '.' ) . '%' ) : '—'; ?></td>
							<td data-label="<?php esc_attr_e( 'Payment', 'morasdash' ); ?>"><?php echo esc_html( $t['upi_vpa'] !== '' ? $t['upi_vpa'] . ( $t['show_upi_qr'] ? ' (QR)' : '' ) : '—' ); ?></td>
							<td class="mds-row-actions">
								<a class="button button-small" target="_blank" rel="noopener" href="
								<?php
								echo esc_url(
									wp_nonce_url(
										add_query_arg(
											array(
												'action' => 'morasdash_template_preview',
												'id'     => $tid,
											),
											admin_url( 'admin-post.php' )
										),
										'morasdash_template_preview_' . $tid
									)
								);
								?>
																									"><?php esc_html_e( 'Preview PDF', 'morasdash' ); ?></a>
								<?php if ( $tid !== $default_id ) : ?>
								<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="mds-inline">
									<input type="hidden" name="action" value="morasdash_billing_action"><input type="hidden" name="op" value="tpl_default">
									<input type="hidden" name="template_id" value="<?php echo esc_attr( $tid ); ?>"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>">
									<button type="submit" class="button button-small"><?php esc_html_e( 'Make default', 'morasdash' ); ?></button>
								</form>
								<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="mds-inline" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this template?', 'morasdash' ) ); ?>');">
									<input type="hidden" name="action" value="morasdash_billing_action"><input type="hidden" name="op" value="tpl_delete">
									<input type="hidden" name="template_id" value="<?php echo esc_attr( $tid ); ?>"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>">
									<button type="submit" class="button button-small button-link-delete"><?php esc_html_e( 'Delete', 'morasdash' ); ?></button>
								</form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table></div>
			<?php else : ?>
				<p class="mds-empty"><?php esc_html_e( 'No templates yet. Until you add one, invoices use your site name and no GST.', 'morasdash' ); ?></p>
			<?php endif; ?>
		</div>

		<div class="morasdash-card">
			<h2><?php esc_html_e( 'Add a template', 'morasdash' ); ?></h2>
			<p class="description"><?php esc_html_e( 'The preview on the right updates as you type. It uses a sample invoice and does not save anything.', 'morasdash' ); ?></p>

			<div class="mds-split">
				<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="mds-live-form" data-mds-live-preview="mds-template-preview" data-mds-preview-action="morasdash_template_live_preview" data-mds-action-field="action" data-mds-action-normal="morasdash_billing_template">
					<input type="hidden" name="action" value="morasdash_billing_template">
					<?php wp_nonce_field( 'morasdash_billing_template' ); ?>
					<?php wp_nonce_field( 'morasdash_template_live_preview', 'mds_preview_nonce', false ); ?>

					<div class="mds-form-grid">
						<label class="mds-field"><span><?php esc_html_e( 'Template name', 'morasdash' ); ?></span><input type="text" name="name" maxlength="60" required placeholder="<?php esc_attr_e( 'Client A, or Main business', 'morasdash' ); ?>"></label>
						<label class="mds-field"><span><?php esc_html_e( 'Accent colour', 'morasdash' ); ?></span><input type="color" name="accent" value="#0F766E" class="mds-color"></label>
						<label class="mds-field mds-field--wide"><span><?php esc_html_e( 'Business name on invoices', 'morasdash' ); ?></span><input type="text" name="company_name" maxlength="120" required></label>
						<label class="mds-field mds-field--wide"><span><?php esc_html_e( 'Business address', 'morasdash' ); ?></span><textarea name="company_address" rows="3"></textarea></label>
						<label class="mds-field"><span><?php esc_html_e( 'GSTIN (optional)', 'morasdash' ); ?></span><input type="text" name="gstin" maxlength="15" placeholder="29ABCDE1234F1ZW"></label>
						<label class="mds-field"><span><?php esc_html_e( 'Your state', 'morasdash' ); ?></span><?php echo MorasDash_UI::state_select( 'seller_state', '', false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?></label>
						<label class="mds-check mds-field--wide"><input type="checkbox" name="composition" value="1"> <span><?php esc_html_e( 'I am under the GST composition scheme (bill of supply, no GST charged, sales within my state only)', 'morasdash' ); ?></span></label>
						<label class="mds-field"><span><?php esc_html_e( 'LUT ARN (exports, optional)', 'morasdash' ); ?></span><input type="text" name="lut_arn" maxlength="20" spellcheck="false" autocapitalize="characters"></label>
						<label class="mds-field"><span><?php esc_html_e( 'LUT financial year', 'morasdash' ); ?></span>
							<select name="lut_fy">
								<?php $mds_fy = MorasDash_Invoice_Model::fy_of( time() ); ?>
								<?php foreach ( array( $mds_fy, $mds_fy + 1, $mds_fy - 1 ) as $mds_y ) : ?>
									<option value="<?php echo (int) $mds_y; ?>"><?php echo esc_html( MorasDash_Invoice_Model::fy_label( $mds_y ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<small class="description"><?php esc_html_e( 'With a Letter of Undertaking, invoices to customers outside India carry no IGST. An LUT is valid for one financial year.', 'morasdash' ); ?></small></label>
						<label class="mds-field"><span><?php esc_html_e( 'GST rate %', 'morasdash' ); ?></span><input type="text" name="tax_rate" value="0" placeholder="18"></label>
						<label class="mds-field"><span><?php esc_html_e( 'Turnover last year (for e-invoicing)', 'morasdash' ); ?></span>
							<select name="aato"><option value=""><?php esc_html_e( 'Not set', 'morasdash' ); ?></option><option value="upto5"><?php esc_html_e( 'Up to ₹5 crore', 'morasdash' ); ?></option><option value="5to10"><?php esc_html_e( '₹5 to 10 crore: IRN needed for B2B and exports', 'morasdash' ); ?></option><option value="above10"><?php esc_html_e( 'Above ₹10 crore: IRN within 30 days', 'morasdash' ); ?></option></select></label>
						<label class="mds-field"><span><?php esc_html_e( 'HSN/SAC digits required', 'morasdash' ); ?></span>
							<select name="hsn_digits"><option value="4">4</option><option value="6">6</option><option value="8">8</option></select>
							<small class="description"><?php esc_html_e( 'GST rules set how many digits you must show for your turnover. Items with fewer digits are rejected.', 'morasdash' ); ?></small></label>
						<label class="mds-field mds-field--wide"><span><?php esc_html_e( 'Bank details', 'morasdash' ); ?></span><textarea name="bank_details" rows="3" placeholder="<?php esc_attr_e( 'Bank, account name, account number, IFSC', 'morasdash' ); ?>"></textarea></label>
						<label class="mds-field"><span><?php esc_html_e( 'UPI ID (optional)', 'morasdash' ); ?></span><input type="text" name="upi_vpa" placeholder="name@bank"></label>
						<label class="mds-check"><input type="checkbox" name="show_upi_qr" value="1"> <span><?php esc_html_e( 'Show a UPI payment QR code (needs a UPI ID)', 'morasdash' ); ?></span></label>
						<label class="mds-field mds-field--wide"><span><?php esc_html_e( 'Terms', 'morasdash' ); ?></span><textarea name="terms" rows="3"></textarea></label>
						<label class="mds-field mds-field--wide"><span><?php esc_html_e( 'Additional information (shown when its section is on)', 'morasdash' ); ?></span><textarea name="custom_block" rows="3"></textarea></label>
						<label class="mds-field mds-field--wide"><span><?php esc_html_e( 'Footer line', 'morasdash' ); ?></span><input type="text" name="footer" maxlength="200"></label>
						<div class="mds-field mds-field--wide mds-checks">
							<label class="mds-check"><input type="checkbox" name="show_hsn" value="1"> <span><?php esc_html_e( 'Show the HSN/SAC column', 'morasdash' ); ?></span></label>
							<label class="mds-check"><input type="checkbox" name="show_words" value="1" checked> <span><?php esc_html_e( 'Show the amount in words', 'morasdash' ); ?></span></label>
							<label class="mds-check"><input type="checkbox" name="round_off" value="1"> <span><?php esc_html_e( 'Round INR totals to the nearest rupee (shows a round-off line)', 'morasdash' ); ?></span></label>
							<label class="mds-check"><input type="checkbox" name="make_default" value="1"> <span><?php esc_html_e( 'Make this the default template', 'morasdash' ); ?></span></label>
						</div>
					</div>

					<fieldset data-mds-order class="mds-order-box mds-field--wide">
						<legend><?php esc_html_e( 'Sections after the totals (drag to reorder, untick to hide)', 'morasdash' ); ?></legend>
						<ol class="mds-order">
							<?php
							$sections = array(
								'payment' => __( 'Payment details and UPI QR', 'morasdash' ),
								'notes'   => __( 'Notes', 'morasdash' ),
								'terms'   => __( 'Terms', 'morasdash' ),
								'custom'  => __( 'Additional information', 'morasdash' ),
							);
							foreach ( $sections as $key => $label ) :
								?>
								<li draggable="true" class="mds-order-item" data-key="<?php echo esc_attr( $key ); ?>">
									<label><input type="checkbox" <?php checked( in_array( $key, MorasDash_Invoice_Model::DEFAULT_BOTTOM, true ) ); ?>> <span class="mds-grip" aria-hidden="true">&#x2630;</span> <?php echo esc_html( $label ); ?></label>
								</li>
							<?php endforeach; ?>
						</ol>
						<input type="hidden" name="bottom_order" value="<?php echo esc_attr( implode( ',', MorasDash_Invoice_Model::DEFAULT_BOTTOM ) ); ?>" data-order-value>
					</fieldset>

					<div class="mds-form-actions">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Save template', 'morasdash' ); ?></button>
					</div>
				</form>

				<aside class="mds-preview-pane" aria-label="<?php esc_attr_e( 'Invoice preview', 'morasdash' ); ?>">
					<div class="mds-preview-pane__head">
						<span class="mds-preview-pane__title"><?php esc_html_e( 'Live preview', 'morasdash' ); ?></span>
						<span class="description" data-mds-preview-status aria-live="polite"></span>
					</div>
					<iframe name="mds-template-preview" title="<?php esc_attr_e( 'Sample invoice preview', 'morasdash' ); ?>" class="mds-preview-frame" src="about:blank" loading="lazy"></iframe>
				</aside>
			</div>
		</div>

	<?php elseif ( $tab === 'coupons' ) : ?>

		<div class="morasdash-card">
			<h2><?php esc_html_e( 'Coupons', 'morasdash' ); ?></h2>
			<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="mds-form-grid">
				<input type="hidden" name="action" value="morasdash_billing_coupon">
				<?php wp_nonce_field( 'morasdash_billing_coupon' ); ?>
				<label class="mds-field"><span><?php esc_html_e( 'Code', 'morasdash' ); ?></span><input type="text" name="code" maxlength="32" placeholder="DIWALI25" required></label>
				<label class="mds-field"><span><?php esc_html_e( 'Type', 'morasdash' ); ?></span><select name="type"><option value="percent"><?php esc_html_e( 'Percentage', 'morasdash' ); ?></option><option value="fixed"><?php esc_html_e( 'Fixed amount', 'morasdash' ); ?></option></select></label>
				<label class="mds-field"><span><?php esc_html_e( 'Value', 'morasdash' ); ?></span><input type="text" name="value" required placeholder="10 or 500"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Expires (optional)', 'morasdash' ); ?></span><input type="date" name="expires"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Max uses (blank = unlimited)', 'morasdash' ); ?></span><input type="number" name="max_uses" min="0"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Minimum order (optional)', 'morasdash' ); ?></span><input type="text" name="min_amount" placeholder="2000"></label>
				<div class="mds-form-actions mds-field--wide"><button type="submit" class="button button-primary"><?php esc_html_e( 'Add coupon', 'morasdash' ); ?></button></div>
			</form>

			<?php if ( $coupons ) : ?>
				<div class="mds-scroll mds-scroll--cards"><table class="widefat striped mds-cards">
					<thead><tr><th><?php esc_html_e( 'Code', 'morasdash' ); ?></th><th><?php esc_html_e( 'Discount', 'morasdash' ); ?></th><th><?php esc_html_e( 'Used', 'morasdash' ); ?></th><th><?php esc_html_e( 'Expires', 'morasdash' ); ?></th><th><?php esc_html_e( 'Minimum', 'morasdash' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $coupons as $c ) : ?>
						<tr>
							<td data-label="<?php esc_attr_e( 'Code', 'morasdash' ); ?>"><code><?php echo esc_html( $c['code'] ); ?></code></td>
							<td data-label="<?php esc_attr_e( 'Discount', 'morasdash' ); ?>"><?php echo $c['type'] === 'percent' ? esc_html( (int) $c['value'] . '%' ) : esc_html( MorasDash_Money::format( (int) $c['value'], 'INR' ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Used', 'morasdash' ); ?>"><?php echo esc_html( (int) $c['uses'] . ' / ' . ( (int) $c['max_uses'] ?: '∞' ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Expires', 'morasdash' ); ?>"><?php echo (int) $c['expires_at'] ? esc_html( gmdate( 'j M Y', (int) $c['expires_at'] ) ) : esc_html__( 'Never', 'morasdash' ); ?></td>
							<td data-label="<?php esc_attr_e( 'Minimum', 'morasdash' ); ?>"><?php echo (int) $c['min_amount'] ? esc_html( MorasDash_Money::format( (int) $c['min_amount'], 'INR' ) ) : '—'; ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table></div>
			<?php else : ?>
				<p class="mds-empty"><?php esc_html_e( 'No coupons yet.', 'morasdash' ); ?></p>
			<?php endif; ?>
		</div>

	<?php endif; ?>
</div>
