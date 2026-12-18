<?php
/**
 * Setup wizard screen. Full-screen flow: step rail on the left, one step on the right.
 * Saving is handled by MorasDash_Setup::handle_save(). Secret fields are write-only.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- this template is included inside a function, so these are local variables.

$flow                     = 'MorasDash_Setup_Flow';
$steps                    = $flow::steps();
$step                     = $flow::valid( sanitize_key( wp_unslash( $_GET['step'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$state                    = MorasDash_Setup::state();
$detected                 = MorasDash_Setup::detected();
list( $done_n, $total_n ) = $flow::progress( $state, $detected );

$notice = sanitize_key( wp_unslash( $_GET['morasdash_notice'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$msg    = sanitize_text_field( wp_unslash( $_GET['morasdash_msg'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

$labels     = array(
	'welcome'   => __( 'Welcome', 'morasdash' ),
	'business'  => __( 'Business', 'morasdash' ),
	'email'     => __( 'Email', 'morasdash' ),
	'payments'  => __( 'Payments', 'morasdash' ),
	'customers' => __( 'Customers', 'morasdash' ),
	'protect'   => __( 'Protection', 'morasdash' ),
	'finish'    => __( 'Finish', 'morasdash' ),
);
$review     = array(
	'business'  => array( 'morasdash-billing', 'templates' ),
	'email'     => array( 'morasdash-billing-setup', '' ),
	'payments'  => array( 'morasdash-payment-history', '' ),
	'customers' => array( 'morasdash-billing-setup', '' ),
	'protect'   => array( 'morasdash-backup', '' ),
);
$labels     = apply_filters( 'morasdash_setup_labels', $labels );
$review     = apply_filters( 'morasdash_setup_review', $review );
$review_url = function ( $key ) use ( $review ) {
	$args = array( 'page' => $review[ $key ][0] );
	if ( $review[ $key ][1] !== '' ) {
		$args['tab'] = $review[ $key ][1];
	}
	return add_query_arg( $args, admin_url( 'admin.php' ) );
};

$post_url = admin_url( 'admin-post.php' );
$idx      = array_search( $step, $flow::keys(), true );
$pct      = (int) round( ( $idx / ( count( $flow::keys() ) - 1 ) ) * 100 );

/** Saved-secret hint: never the value. */
$saved_tag = function ( $has ) {
	return $has ? '<small class="mds-wiz__saved">' . esc_html__( 'Saved. Leave blank to keep it.', 'morasdash' ) . '</small>' : '';
};
?>
<div class="mds-wiz" data-step="<?php echo esc_attr( $step ); ?>">
	<aside class="mds-wiz__rail" aria-label="<?php esc_attr_e( 'Setup progress', 'morasdash' ); ?>">
		<div class="mds-wiz__brand">
			<span class="mds-wiz__mark" aria-hidden="true"></span>
			<span class="mds-wiz__name">MorasDash</span>
		</div>

		<ol class="mds-wiz__steps">
			<?php
			foreach ( $flow::work_keys() as $k ) :
				$st = $flow::status( $state, $k, ! empty( $detected[ $k ] ) );
				?>
				<li>
					<a class="mds-wiz__step<?php echo $k === $step ? ' is-current' : ''; ?>" data-state="<?php echo esc_attr( $st ); ?>" href="<?php echo esc_url( MorasDash_Setup::url( $k ) ); ?>"<?php echo $k === $step ? ' aria-current="step"' : ''; ?>>
						<span class="mds-wiz__dot" aria-hidden="true"></span>
						<span class="mds-wiz__step-label"><?php echo esc_html( $labels[ $k ] ); ?></span>
						<span class="mds-sr-only">
							<?php
							echo esc_html( $st === 'done' ? __( 'Done', 'morasdash' ) : ( $st === 'skipped' ? __( 'Skipped', 'morasdash' ) : __( 'Not started', 'morasdash' ) ) );
							?>
						</span>
					</a>
				</li>
			<?php endforeach; ?>
		</ol>

		<div class="mds-wiz__meter" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo esc_attr( $total_n ); ?>" aria-valuenow="<?php echo esc_attr( $done_n ); ?>">
			<span class="mds-wiz__meter-bar" style="--mds-wiz-pct:<?php echo esc_attr( (int) round( $done_n / max( 1, $total_n ) * 100 ) ); ?>%"></span>
		</div>
		<p class="mds-wiz__meter-label"><?php echo esc_html( sprintf( /* translators: 1: finished steps, 2: all steps */ __( '%1$d of %2$d complete', 'morasdash' ), $done_n, $total_n ) ); ?></p>

		<button type="button" class="button mds-theme-toggle mds-wiz__theme" data-mds-theme-toggle aria-pressed="false" data-label-light="<?php esc_attr_e( 'Light mode', 'morasdash' ); ?>" data-label-dark="<?php esc_attr_e( 'Dark mode', 'morasdash' ); ?>"><span data-mds-theme-label><?php esc_html_e( 'Light mode', 'morasdash' ); ?></span></button>
	</aside>

	<main class="mds-wiz__main" id="mds-wiz-main">
		<?php if ( $notice === 'invalid' || $notice === 'test_fail' ) : ?>
			<div class="notice notice-error"><p><?php echo esc_html( $msg !== '' ? $msg : __( 'Check the values and try again.', 'morasdash' ) ); ?></p></div>
		<?php elseif ( $notice === 'test_ok' ) : ?>
			<div class="notice notice-success"><p><?php esc_html_e( 'Test email sent to the site admin address. Check the inbox to confirm it arrived.', 'morasdash' ); ?></p></div>
		<?php elseif ( $notice === 'synced' ) : ?>
			<div class="notice notice-success"><p><?php echo esc_html( $msg ); ?></p></div>
		<?php endif; ?>

		<?php if ( $step === 'welcome' ) : ?>
			<section class="mds-wiz__panel">
				<h1><?php esc_html_e( 'Set up MorasDash', 'morasdash' ); ?></h1>
				<p class="mds-wiz__lead"><?php esc_html_e( 'Five short steps get invoicing, email, payments and protection working. Each step saves on its own, and you can skip any of them and return later.', 'morasdash' ); ?></p>

				<ul class="mds-list mds-wiz__intro">
					<li><div><div class="mds-list__name"><?php esc_html_e( 'Business', 'morasdash' ); ?></div><div class="mds-list__detail"><?php esc_html_e( 'The details printed on every invoice, with a live preview.', 'morasdash' ); ?></div></div></li>
					<li><div><div class="mds-list__name"><?php esc_html_e( 'Email', 'morasdash' ); ?></div><div class="mds-list__detail"><?php esc_html_e( 'How invoices and reminders are sent, with a test message.', 'morasdash' ); ?></div></div></li>
					<li><div><div class="mds-list__name"><?php esc_html_e( 'Payments', 'morasdash' ); ?></div><div class="mds-list__detail"><?php esc_html_e( 'PayPal.me and UPI links. Test keys are fine.', 'morasdash' ); ?></div></div></li>
					<li><div><div class="mds-list__name"><?php esc_html_e( 'Customers', 'morasdash' ); ?></div><div class="mds-list__detail"><?php esc_html_e( 'Bring in the people you bill.', 'morasdash' ); ?></div></div></li>
					<li><div><div class="mds-list__name"><?php esc_html_e( 'Protection', 'morasdash' ); ?></div><div class="mds-list__detail"><?php esc_html_e( 'Scheduled backups, two-factor sign-in and speed settings.', 'morasdash' ); ?></div></div></li>
				</ul>

				<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="mds-wiz__footer">
					<input type="hidden" name="action" value="morasdash_setup_save">
					<input type="hidden" name="step" value="welcome">
					<?php wp_nonce_field( MorasDash_Setup::NONCE ); ?>
					<button type="submit" name="op" value="save" class="button button-primary mds-wiz__go"><?php esc_html_e( 'Start setup', 'morasdash' ); ?></button>
					<button type="submit" name="op" value="hide" class="button"><?php esc_html_e( 'Not now', 'morasdash' ); ?></button>
				</form>
			</section>

		<?php elseif ( $step === 'finish' ) : ?>
			<section class="mds-wiz__panel">
				<h1><?php echo esc_html( $done_n >= $total_n ? __( 'Everything is set up', 'morasdash' ) : __( 'Setup summary', 'morasdash' ) ); ?></h1>
				<p class="mds-wiz__lead"><?php esc_html_e( 'Anything not finished stays on your Overview with a link back here.', 'morasdash' ); ?></p>

				<ul class="mds-list">
					<?php
					foreach ( $flow::work_keys() as $k ) :
						$st = $flow::status( $state, $k, ! empty( $detected[ $k ] ) );
						?>
						<li>
							<div>
								<div class="mds-list__name"><?php echo esc_html( $labels[ $k ] ); ?></div>
							</div>
							<div class="mds-wiz__sum">
								<?php
								if ( $st === 'done' ) {
									echo MorasDash_UI::status( __( 'Done', 'morasdash' ), 'success' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								} elseif ( $st === 'skipped' ) {
									echo MorasDash_UI::status( __( 'Skipped', 'morasdash' ), 'warning' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								} else {
									echo MorasDash_UI::status( __( 'Not started', 'morasdash' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								}
								?>
								<a href="<?php echo esc_url( MorasDash_Setup::url( $k ) ); ?>"><?php echo esc_html( $st === 'done' ? __( 'Edit', 'morasdash' ) : __( 'Set up', 'morasdash' ) ); ?></a>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>

				<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="mds-wiz__footer">
					<input type="hidden" name="action" value="morasdash_setup_save">
					<input type="hidden" name="step" value="finish">
					<?php wp_nonce_field( MorasDash_Setup::NONCE ); ?>
					<button type="submit" name="op" value="save" class="button button-primary mds-wiz__go"><?php esc_html_e( 'Open Overview', 'morasdash' ); ?></button>
					<a class="button" href="<?php echo esc_url( MorasDash_Setup::url( 'protect' ) ); ?>"><?php esc_html_e( 'Back', 'morasdash' ); ?></a>
				</form>
			</section>

		<?php else : ?>
			<?php
			$live = $step === 'business';
			?>
			<section class="mds-wiz__panel<?php echo $live ? ' mds-wiz__panel--wide' : ''; ?>">
				<p class="mds-wiz__count"><?php echo esc_html( sprintf( /* translators: 1: step number, 2: number of steps */ __( 'Step %1$d of %2$d', 'morasdash' ), array_search( $step, $flow::work_keys(), true ) + 1, $total_n ) ); ?></p>

				<div class="<?php echo $live ? 'mds-split mds-wiz__split' : ''; ?>">
				<div>
				<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="mds-wiz__form" data-mds-wiz-form
					<?php
					if ( $live ) :
						?>
						data-mds-preview-initial data-mds-live-preview="mds-wiz-preview" data-mds-preview-action="morasdash_template_live_preview" data-mds-action-field="action" data-mds-action-normal="morasdash_setup_save"<?php endif; ?>>
					<input type="hidden" name="action" value="morasdash_setup_save">
					<input type="hidden" name="step" value="<?php echo esc_attr( $step ); ?>">
					<?php wp_nonce_field( MorasDash_Setup::NONCE ); ?>
					<?php
					if ( $live ) :
						wp_nonce_field( 'morasdash_template_live_preview', 'mds_preview_nonce', false );
						?>
						<input type="hidden" name="name" value="Setup">
					<?php endif; ?>

					<?php
					if ( $step === 'business' ) :
						$tpl = MorasDash_Billing_Store::get_template( (string) get_option( MorasDash_Setup::TPL, '' ) ) + array(
							'company_name'    => '',
							'company_address' => '',
							'gstin'           => '',
							'seller_state'    => '',
							'tax_rate'        => 0,
							'accent'          => '',
							'upi_vpa'         => '',
							'bank_details'    => '',
						);
						?>
						<h1><?php esc_html_e( 'Your business', 'morasdash' ); ?></h1>
						<p class="mds-wiz__lead"><?php esc_html_e( 'These details are printed on every invoice. The preview updates as you type and nothing is saved until you continue.', 'morasdash' ); ?></p>
						<div class="mds-form-grid">
							<label class="mds-field mds-field--wide"><span><?php esc_html_e( 'Business name', 'morasdash' ); ?></span>
								<input type="text" name="company_name" required maxlength="120" value="<?php echo esc_attr( $tpl['company_name'] ); ?>" autocomplete="organization"></label>
							<label class="mds-field mds-field--wide"><span><?php esc_html_e( 'Address', 'morasdash' ); ?></span>
								<textarea name="company_address" rows="3" maxlength="400"><?php echo esc_textarea( $tpl['company_address'] ); ?></textarea></label>
							<label class="mds-field"><span><?php esc_html_e( 'GSTIN', 'morasdash' ); ?></span>
								<input type="text" name="gstin" maxlength="15" value="<?php echo esc_attr( $tpl['gstin'] ); ?>" placeholder="<?php esc_attr_e( 'Leave blank if not registered', 'morasdash' ); ?>"></label>
							<label class="mds-field"><span><?php esc_html_e( 'State', 'morasdash' ); ?></span>
								<?php echo MorasDash_UI::state_select( 'seller_state', $tpl['seller_state'], false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?></label>
							<label class="mds-field"><span><?php esc_html_e( 'GST rate (%)', 'morasdash' ); ?></span>
								<input type="number" name="tax_rate" min="0" max="40" step="0.01" value="<?php echo esc_attr( (float) $tpl['tax_rate'] > 0 ? $tpl['tax_rate'] : 18 ); ?>"></label>
							<label class="mds-field"><span><?php esc_html_e( 'Accent colour', 'morasdash' ); ?></span>
								<input type="color" class="mds-color" name="accent" value="<?php echo esc_attr( ! empty( $tpl['accent'] ) ? $tpl['accent'] : MorasDash_Invoice_Model::DEFAULT_ACCENT ); ?>"></label>
							<label class="mds-field"><span><?php esc_html_e( 'UPI ID', 'morasdash' ); ?></span>
								<input type="text" name="upi_vpa" maxlength="80" value="<?php echo esc_attr( $tpl['upi_vpa'] ); ?>" placeholder="name@bank"></label>
							<label class="mds-field mds-field--wide"><span><?php esc_html_e( 'Bank details', 'morasdash' ); ?></span>
								<textarea name="bank_details" rows="3" maxlength="400"><?php echo esc_textarea( $tpl['bank_details'] ); ?></textarea></label>
						</div>

						<?php
					elseif ( $step === 'email' ) :
						$cfg  = MorasDash_Mailer::config();
						$keys = MorasDash_Mailer::keys();
						$prov = in_array( $cfg['provider'], array( 'wordpress', 'smtp', 'sendgrid', 'mailgun', 'postmark', 'resend' ), true ) ? $cfg['provider'] : 'WordPress';
						$opts = array(
							'wordpress' => array( __( 'This site', 'morasdash' ), __( 'Uses WordPress mail. Simple, but messages can land in spam.', 'morasdash' ) ),
							'smtp'      => array( __( 'SMTP', 'morasdash' ), __( 'Your mail host or a service such as Zoho.', 'morasdash' ) ),
							'sendgrid'  => array( 'SendGrid', __( 'API key. Attaches the invoice PDF.', 'morasdash' ) ),
							'mailgun'   => array( 'Mailgun', __( 'API key and domain. Attaches the PDF.', 'morasdash' ) ),
							'postmark'  => array( 'Postmark', __( 'Server token. Attaches the PDF.', 'morasdash' ) ),
							'resend'    => array( 'Resend', __( 'API key. Attaches the PDF.', 'morasdash' ) ),
						);
						?>
						<h1><?php esc_html_e( 'Email sending', 'morasdash' ); ?></h1>
						<p class="mds-wiz__lead"><?php esc_html_e( 'Invoices, receipts and reminders go out through this. Gmail and Outlook sign-in are in Invoice setup.', 'morasdash' ); ?></p>

						<fieldset class="mds-choices" data-mds-choice>
							<legend class="mds-sr-only"><?php esc_html_e( 'Sending method', 'morasdash' ); ?></legend>
							<?php foreach ( $opts as $id => $o ) : ?>
								<label class="mds-choice">
									<input type="radio" name="provider" value="<?php echo esc_attr( $id ); ?>" <?php checked( $prov, $id ); ?>>
									<span class="mds-choice__body"><span class="mds-choice__title"><?php echo esc_html( $o[0] ); ?></span><span class="mds-choice__text"><?php echo esc_html( $o[1] ); ?></span></span>
								</label>
							<?php endforeach; ?>
						</fieldset>

						<div class="mds-form-grid mds-wiz__group">
							<label class="mds-field"><span><?php esc_html_e( 'From name', 'morasdash' ); ?></span>
								<input type="text" name="from_name" maxlength="120" value="<?php echo esc_attr( $cfg['from_name'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"></label>
							<label class="mds-field"><span><?php esc_html_e( 'From email', 'morasdash' ); ?></span>
								<input type="email" name="from_email" value="<?php echo esc_attr( $cfg['from_email'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>"></label>
						</div>

						<div class="mds-form-grid mds-wiz__group" data-mds-when="smtp" hidden>
							<label class="mds-field"><span><?php esc_html_e( 'Host', 'morasdash' ); ?></span><input type="text" name="smtp_host" value="<?php echo esc_attr( $cfg['smtp_host'] ); ?>" placeholder="smtp.example.com"></label>
							<label class="mds-field"><span><?php esc_html_e( 'Port', 'morasdash' ); ?></span><input type="number" name="smtp_port" min="1" max="65535" value="<?php echo esc_attr( $cfg['smtp_port'] ); ?>"></label>
							<label class="mds-field"><span><?php esc_html_e( 'Security', 'morasdash' ); ?></span>
								<select name="smtp_secure">
									<option value="tls" <?php selected( $cfg['smtp_secure'], 'tls' ); ?>>TLS (587)</option>
									<option value="ssl" <?php selected( $cfg['smtp_secure'], 'ssl' ); ?>>SSL (465)</option>
									<option value="none" <?php selected( $cfg['smtp_secure'], 'none' ); ?>><?php esc_html_e( 'None', 'morasdash' ); ?></option>
								</select></label>
							<label class="mds-field"><span><?php esc_html_e( 'User name', 'morasdash' ); ?></span><input type="text" name="smtp_user" value="<?php echo esc_attr( $cfg['smtp_user'] ); ?>" autocomplete="off"></label>
							<label class="mds-field mds-field--wide"><span><?php esc_html_e( 'Password', 'morasdash' ); ?></span><input type="password" name="smtp_password" autocomplete="new-password"><?php echo $saved_tag( $keys['smtp_password'] !== '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						</div>
						<div class="mds-form-grid mds-wiz__group" data-mds-when="sendgrid" hidden>
							<label class="mds-field mds-field--wide"><span><?php esc_html_e( 'SendGrid API key', 'morasdash' ); ?></span><input type="password" name="sendgrid_key" autocomplete="new-password"><?php echo $saved_tag( $keys['sendgrid_key'] !== '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						</div>
						<div class="mds-form-grid mds-wiz__group" data-mds-when="mailgun" hidden>
							<label class="mds-field"><span><?php esc_html_e( 'Mailgun domain', 'morasdash' ); ?></span><input type="text" name="mailgun_domain" value="<?php echo esc_attr( $cfg['mailgun_domain'] ); ?>" placeholder="mg.example.com"></label>
							<label class="mds-field"><span><?php esc_html_e( 'Mailgun API key', 'morasdash' ); ?></span><input type="password" name="mailgun_key" autocomplete="new-password"><?php echo $saved_tag( $keys['mailgun_key'] !== '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						</div>
						<div class="mds-form-grid mds-wiz__group" data-mds-when="postmark" hidden>
							<label class="mds-field mds-field--wide"><span><?php esc_html_e( 'Postmark server token', 'morasdash' ); ?></span><input type="password" name="postmark_token" autocomplete="new-password"><?php echo $saved_tag( $keys['postmark_token'] !== '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						</div>
						<div class="mds-form-grid mds-wiz__group" data-mds-when="resend" hidden>
							<label class="mds-field mds-field--wide"><span><?php esc_html_e( 'Resend API key', 'morasdash' ); ?></span><input type="password" name="resend_key" autocomplete="new-password"><?php echo $saved_tag( $keys['resend_key'] !== '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						</div>

						<p><button type="submit" name="op" value="test" class="button"><?php esc_html_e( 'Save and send a test email', 'morasdash' ); ?></button>
							<span class="description"><?php echo esc_html( sprintf( /* translators: %s: admin email */ __( 'Goes to %s.', 'morasdash' ), get_option( 'admin_email' ) ) ); ?></span></p>

						<?php
					elseif ( $step === 'payments' ) :
						?>
						<h1><?php esc_html_e( 'Payments', 'morasdash' ); ?></h1>
						<p class="mds-wiz__lead"><?php esc_html_e( 'Add what you accept. Everything here is optional. Use test keys first; keys are stored encrypted and never shown again.', 'morasdash' ); ?></p>

						<?php do_action( 'morasdash_setup_payments_fields' ); ?>
						<div class="mds-section mds-wiz__sub">
							<div class="mds-section__head"><h2><?php esc_html_e( 'Direct links', 'morasdash' ); ?></h2><p><?php esc_html_e( 'No account keys needed.', 'morasdash' ); ?></p></div>
							<div class="mds-section__body mds-stack">
								<label class="mds-field"><span><?php esc_html_e( 'PayPal.me username', 'morasdash' ); ?></span><input type="text" name="paypal_user" value="<?php echo esc_attr( MorasDash_Settings::get( 'paypal_user' ) ); ?>" placeholder="yourname"></label>
								<label class="mds-field"><span><?php esc_html_e( 'UPI ID', 'morasdash' ); ?></span><input type="text" name="upi_vpa" value="<?php echo esc_attr( MorasDash_Settings::get( 'upi_vpa' ) ); ?>" placeholder="name@bank"></label>
							</div>
						</div>

						<?php
					elseif ( $step === 'customers' ) :
						$count = count( MorasDash_Customers::list_customers( 5000 ) );
						?>
						<h1><?php esc_html_e( 'Customers', 'morasdash' ); ?></h1>
						<p class="mds-wiz__lead"><?php esc_html_e( 'Invoices can be addressed to anyone in your customer directory.', 'morasdash' ); ?></p>

						<ul class="mds-list">
							<li>
								<div><div class="mds-list__name"><?php esc_html_e( 'In your directory now', 'morasdash' ); ?></div><div class="mds-list__detail"><?php esc_html_e( 'You can also add or change customers from Invoice setup.', 'morasdash' ); ?></div></div>
								<strong class="mds-wiz__num"><?php echo esc_html( number_format_i18n( $count ) ); ?></strong>
							</li>
						</ul>

						<div class="mds-stack">
							<p><button type="submit" name="sync_wp" value="1" class="button"><?php esc_html_e( 'Import WordPress users', 'morasdash' ); ?></button>
								<span class="description"><?php esc_html_e( 'Customers and subscribers. Runs again every day.', 'morasdash' ); ?></span></p>
							<p class="description"><?php esc_html_e( 'Billing from another system? Connect a read-only database from Invoice setup after this step.', 'morasdash' ); ?></p>
						</div>

						<?php
					elseif ( $step === 'protect' ) :
						$twofa = in_array( 'administrator', (array) MorasDash_Two_Factor::required_roles(), true );
						?>
						<h1><?php esc_html_e( 'Protection and speed', 'morasdash' ); ?></h1>
						<p class="mds-wiz__lead"><?php esc_html_e( 'Sensible defaults for a site that handles money.', 'morasdash' ); ?></p>

						<?php do_action( 'morasdash_setup_protect_fields' ); ?>
						<div class="mds-rows">
							<?php
							MorasDash_UI::toggle_row( 'require_2fa_admins', $twofa, __( 'Require two-factor for administrators', 'morasdash' ), __( 'Administrators are asked to set it up on their next visit.', 'morasdash' ) );
							MorasDash_UI::toggle_row( 'disable_emojis', (bool) MorasDash_Settings::get( 'disable_emojis' ), __( 'Remove emoji scripts', 'morasdash' ), __( 'Fewer requests on every page.', 'morasdash' ) );
							MorasDash_UI::toggle_row( 'disable_embeds', (bool) MorasDash_Settings::get( 'disable_embeds' ), __( 'Turn off oEmbed discovery', 'morasdash' ), __( 'Stops other sites embedding your posts.', 'morasdash' ) );
							MorasDash_UI::toggle_row( 'limit_heartbeat', (bool) MorasDash_Settings::get( 'limit_heartbeat' ), __( 'Slow the Heartbeat API', 'morasdash' ), __( 'Lower server load while editing.', 'morasdash' ) );
							?>
						</div>
					<?php else : ?>
						<?php do_action( 'morasdash_setup_step_' . $step ); ?>
					<?php endif; ?>

					<div class="mds-wiz__footer">
						<button type="submit" name="op" value="save" class="button button-primary mds-wiz__go"><?php esc_html_e( 'Save and continue', 'morasdash' ); ?></button>
						<button type="submit" name="op" value="skip" class="button" formnovalidate><?php esc_html_e( 'Skip for now', 'morasdash' ); ?></button>
						<a class="mds-wiz__back" href="<?php echo esc_url( MorasDash_Setup::url( $flow::prev_of( $step ) ) ); ?>"><?php esc_html_e( 'Back', 'morasdash' ); ?></a>
					</div>
				</form>
				</div>

				<?php if ( $live ) : ?>
					<aside class="mds-preview-pane" aria-label="<?php esc_attr_e( 'Invoice preview', 'morasdash' ); ?>">
						<div class="mds-preview-pane__head">
							<span class="mds-preview-pane__title"><?php esc_html_e( 'Invoice preview', 'morasdash' ); ?></span>
							<span class="description" data-mds-preview-status aria-live="polite"></span>
						</div>
						<iframe name="mds-wiz-preview" title="<?php esc_attr_e( 'Sample invoice preview', 'morasdash' ); ?>" class="mds-preview-frame" src="about:blank"></iframe>
					</aside>
				<?php endif; ?>
				</div>
			</section>
		<?php endif; ?>
	</main>
</div>
