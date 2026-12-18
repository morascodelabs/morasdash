<?php
/**
 * Invoice setup: how emails are sent, the email templates with live previews, and the customer directory.
 * Secrets are write-only. The page shows only whether each one is saved.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- this template is included inside a function, so these are local variables.

$notice = isset( $_GET['morasdash_notice'] ) ? sanitize_key( wp_unslash( $_GET['morasdash_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$msg    = isset( $_GET['morasdash_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['morasdash_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

$messages = array(
	'email_saved'             => array( 'success', __( 'Email settings saved.', 'morasdash' ) ),
	'template_saved'          => array( 'success', __( 'Email template saved.', 'morasdash' ) ),
	'template_reset'          => array( 'success', __( 'Email template reset to the built-in version.', 'morasdash' ) ),
	'test_sent'               => array( 'success', __( 'Test email sent to the site admin address.', 'morasdash' ) ),
	'connector_saved'         => array( 'success', __( 'Database settings saved.', 'morasdash' ) ),
	'connection_ok'           => array( 'success', __( 'Connected to the database and the table can be read.', 'morasdash' ) ),
	'connection_warn'         => array( 'warning', $msg ),
	'oauth_connected'         => array( 'success', __( 'Email account connected.', 'morasdash' ) ),
	'oauth_disconnected'      => array( 'success', __( 'Email account disconnected.', 'morasdash' ) ),
	'customer_template_saved' => array( 'success', __( 'Customer template saved.', 'morasdash' ) ),
	'imported'                => array( 'success', $msg ),
	'synced'                  => array( 'success', $msg ),
	'invalid'                 => array( 'error', $msg !== '' ? $msg : __( 'That did not work. Check the details and try again.', 'morasdash' ) ),
);
$cfg      = MorasDash_Mailer::config();
$conn     = MorasDash_Customers::connector();
$keys_set = get_option( MorasDash_Mailer::OPTION_KEYS, array() );
$keys_set = is_array( $keys_set ) ? $keys_set : array();
$post     = admin_url( 'admin-post.php' );
$types    = MorasDash_Email_Templates::types();
$ph       = MorasDash_Email_Templates::placeholders();
$label    = array(
	'wordpress' => 'WordPress (wp_mail)',
	'smtp'      => 'SMTP server',
	'sendgrid'  => 'SendGrid',
	'mailgun'   => 'Mailgun',
	'postmark'  => 'Postmark',
	'resend'    => 'Resend',
	'ses'       => 'Amazon SES',
	'gmail'     => 'Gmail (Google account)',
	'outlook'   => 'Outlook / Microsoft 365',
);

/** Placeholder text for a saved secret: shows that a value exists without showing it. */
$saved_hint = function ( $key ) use ( $keys_set ) {
	return isset( $keys_set[ $key ] ) ? esc_attr__( 'Saved. Leave empty to keep it.', 'morasdash' ) : '';
};
?>
<div class="mds-billing">
	<?php MorasDash_UI::head( __( 'Invoice setup', 'morasdash' ), __( 'Choose how invoices are emailed, edit the messages customers receive, and manage your customer list.', 'morasdash' ) ); ?>

	<?php require __DIR__ . '/partials/billing-tabs.php'; ?>

	<?php if ( isset( $messages[ $notice ] ) ) : ?>
		<div class="notice notice-<?php echo esc_attr( $messages[ $notice ][0] ); ?> is-dismissible"><p><?php echo esc_html( $messages[ $notice ][1] ); ?></p></div>
	<?php endif; ?>

	<!-- Email provider -->
	<div class="morasdash-card">
		<h2><?php esc_html_e( 'Email provider', 'morasdash' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Keys are stored encrypted and are never shown again. Mailgun and Amazon SES do not attach the invoice PDF.', 'morasdash' ); ?></p>

		<form method="post" action="<?php echo esc_url( $post ); ?>" class="mds-mt">
			<input type="hidden" name="action" value="morasdash_email_settings">
			<?php wp_nonce_field( 'morasdash_email_settings' ); ?>

			<h3><?php esc_html_e( 'Sending', 'morasdash' ); ?></h3>
			<div class="mds-form-grid">
				<label class="mds-field"><span><?php esc_html_e( 'Send with', 'morasdash' ); ?></span>
					<select name="provider"><?php foreach ( $label as $k => $v ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $cfg['provider'], $k ); ?>><?php echo esc_html( $v ); ?></option>
					<?php endforeach; ?></select></label>
				<label class="mds-field"><span><?php esc_html_e( 'From name', 'morasdash' ); ?></span><input name="from_name" value="<?php echo esc_attr( $cfg['from_name'] ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'From email', 'morasdash' ); ?></span><input type="email" name="from_email" value="<?php echo esc_attr( $cfg['from_email'] ); ?>"></label>
			</div>

			<h3><?php esc_html_e( 'SMTP server', 'morasdash' ); ?></h3>
			<div class="mds-form-grid">
				<label class="mds-field"><span><?php esc_html_e( 'Host', 'morasdash' ); ?></span><input name="smtp_host" value="<?php echo esc_attr( $cfg['smtp_host'] ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Port', 'morasdash' ); ?></span><input type="number" name="smtp_port" value="<?php echo (int) $cfg['smtp_port']; ?>" class="mds-port"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Encryption', 'morasdash' ); ?></span><select name="smtp_secure">
					<?php
					foreach ( array(
						'tls'  => 'TLS (STARTTLS)',
						'ssl'  => 'SSL',
						'none' => 'None',
					) as $k => $v ) :
						?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $cfg['smtp_secure'], $k ); ?>><?php echo esc_html( $v ); ?></option>
					<?php endforeach; ?></select></label>
				<label class="mds-field"><span><?php esc_html_e( 'User', 'morasdash' ); ?></span><input name="smtp_user" value="<?php echo esc_attr( $cfg['smtp_user'] ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Password', 'morasdash' ); ?></span><input type="password" name="smtp_password" autocomplete="new-password" placeholder="<?php echo esc_attr( $saved_hint( 'smtp_password' ) ); ?>"></label>
			</div>

			<h3><?php esc_html_e( 'Transactional email services', 'morasdash' ); ?></h3>
			<div class="mds-form-grid">
				<label class="mds-field"><span><?php esc_html_e( 'Mailgun domain', 'morasdash' ); ?></span><input name="mailgun_domain" value="<?php echo esc_attr( $cfg['mailgun_domain'] ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Mailgun API key', 'morasdash' ); ?></span><input type="password" name="mailgun_key" autocomplete="new-password" placeholder="<?php echo esc_attr( $saved_hint( 'mailgun_key' ) ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'SendGrid key', 'morasdash' ); ?></span><input type="password" name="sendgrid_key" autocomplete="new-password" placeholder="<?php echo esc_attr( $saved_hint( 'sendgrid_key' ) ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Postmark token', 'morasdash' ); ?></span><input type="password" name="postmark_token" autocomplete="new-password" placeholder="<?php echo esc_attr( $saved_hint( 'postmark_token' ) ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Resend key', 'morasdash' ); ?></span><input type="password" name="resend_key" autocomplete="new-password" placeholder="<?php echo esc_attr( $saved_hint( 'resend_key' ) ); ?>"></label>
			</div>

			<h3><?php esc_html_e( 'Amazon SES', 'morasdash' ); ?></h3>
			<div class="mds-form-grid">
				<label class="mds-field"><span><?php esc_html_e( 'Region', 'morasdash' ); ?></span><input name="ses_region" value="<?php echo esc_attr( $cfg['ses_region'] ); ?>" placeholder="ap-south-1"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Access key ID', 'morasdash' ); ?></span><input type="password" name="ses_key_id" autocomplete="new-password" placeholder="<?php echo esc_attr( $saved_hint( 'ses_key_id' ) ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Secret', 'morasdash' ); ?></span><input type="password" name="ses_secret" autocomplete="new-password" placeholder="<?php echo esc_attr( $saved_hint( 'ses_secret' ) ); ?>"></label>
			</div>

			<h3><?php esc_html_e( 'Google and Microsoft client keys (for sign in)', 'morasdash' ); ?></h3>
			<div class="mds-form-grid">
				<label class="mds-field"><span><?php esc_html_e( 'Google client ID', 'morasdash' ); ?></span><input name="gmail_client_id" autocomplete="off" placeholder="<?php echo esc_attr( $saved_hint( 'gmail_client_id' ) ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Google client secret', 'morasdash' ); ?></span><input type="password" name="gmail_client_secret" autocomplete="new-password" placeholder="<?php echo esc_attr( $saved_hint( 'gmail_client_secret' ) ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Microsoft client ID', 'morasdash' ); ?></span><input name="outlook_client_id" autocomplete="off" placeholder="<?php echo esc_attr( $saved_hint( 'outlook_client_id' ) ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Microsoft client secret', 'morasdash' ); ?></span><input type="password" name="outlook_client_secret" autocomplete="new-password" placeholder="<?php echo esc_attr( $saved_hint( 'outlook_client_secret' ) ); ?>"></label>
			</div>
			<p class="description mds-mt"><?php esc_html_e( 'Save the client keys first, then connect below.', 'morasdash' ); ?></p>

			<div class="mds-form-actions mds-mt">
				<button class="button button-primary" type="submit"><?php esc_html_e( 'Save email settings', 'morasdash' ); ?></button>
			</div>
		</form>

		<h3><?php esc_html_e( 'Sign in to Google or Microsoft', 'morasdash' ); ?></h3>
		<p class="description"><?php printf( /* translators: %s: redirect URI */ esc_html__( 'Register this redirect URI with each provider: %s', 'morasdash' ), '<code>' . esc_html( MorasDash_OAuth_Mail::callback_url() ) . '</code>' ); ?>
			<?php esc_html_e( 'Save the client ID and secret first, then connect. Disconnect removes the stored tokens.', 'morasdash' ); ?></p>

		<div class="mds-oauth-grid">
			<?php
			foreach ( array(
				'gmail'   => __( 'Google', 'morasdash' ),
				'outlook' => __( 'Microsoft', 'morasdash' ),
			) as $prov => $prov_name ) :
				?>
				<div class="mds-oauth-card">
					<h4><?php echo esc_html( $prov_name ); ?></h4>
					<div class="mds-form-actions">
						<?php if ( MorasDash_OAuth_Mail::connected( $prov ) ) : ?>
							<span class="mds-pill mds-pill-success"><?php esc_html_e( 'Connected', 'morasdash' ); ?></span>
							<a class="button" href="<?php echo esc_url( MorasDash_OAuth_Mail::start_url( $prov ) ); ?>"><?php esc_html_e( 'Reconnect', 'morasdash' ); ?></a>
							<form method="post" action="<?php echo esc_url( $post ); ?>" class="mds-inline">
								<input type="hidden" name="action" value="morasdash_oauth_disconnect"><input type="hidden" name="provider" value="<?php echo esc_attr( $prov ); ?>">
								<?php wp_nonce_field( 'morasdash_oauth_disconnect_' . $prov ); ?>
								<button class="button" type="submit"><?php esc_html_e( 'Disconnect', 'morasdash' ); ?></button>
							</form>
						<?php else : ?>
							<span class="mds-pill mds-pill-muted"><?php esc_html_e( 'Not connected', 'morasdash' ); ?></span>
							<?php $consent = MorasDash_OAuth_Consent::text( $prov ); ?>
							<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mds-consent">
								<input type="hidden" name="action" value="morasdash_oauth_start">
								<input type="hidden" name="provider" value="<?php echo esc_attr( $prov ); ?>">
								<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'morasdash_oauth_start_' . $prov ) ); ?>">
								<h5><?php echo esc_html( $consent['title'] ); ?></h5>
								<ul>
									<?php foreach ( $consent['points'] as $point ) : ?>
										<li><?php echo esc_html( $point ); ?></li>
									<?php endforeach; ?>
								</ul>
								<p><a href="<?php echo esc_url( $consent['policy_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $consent['policy_label'] ); ?></a></p>
								<label><input type="checkbox" name="consent" value="1" required> <?php echo esc_html( $consent['checkbox'] ); ?></label>
								<p><button class="button button-primary" type="submit"><?php echo esc_html( sprintf( /* translators: %s: provider name */ __( 'Connect %s', 'morasdash' ), $prov_name ) ); ?></button></p>
							</form>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	</div>

	<!-- Email templates -->
	<div class="morasdash-card">
		<h2><?php esc_html_e( 'Email templates', 'morasdash' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Placeholders:', 'morasdash' ); ?>
			<?php
			foreach ( array_keys( $ph ) as $k ) :
				?>
				<code>{{<?php echo esc_html( $k ); ?>}}</code> <?php endforeach; ?>
			<?php esc_html_e( 'Conditional block: {{#payment_link}}…{{/payment_link}}. HTML is cleaned on save; scripts, event handlers and unsafe links are removed.', 'morasdash' ); ?>
		</p>
		<?php
		$saved_opts   = get_option( MorasDash_Email_Templates::OPTION, array() );
		$saved_opts   = is_array( $saved_opts ) ? $saved_opts : array();
		$block_labels = array(
			'heading' => __( 'Heading', 'morasdash' ),
			'text'    => __( 'Text', 'morasdash' ),
			'button'  => __( 'Button', 'morasdash' ),
			'details' => __( 'Details table', 'morasdash' ),
			'image'   => __( 'Image', 'morasdash' ),
			'divider' => __( 'Divider', 'morasdash' ),
			'spacer'  => __( 'Spacer', 'morasdash' ),
		);
		?>
		<?php
		foreach ( $types as $type => $title ) :
			$tpl    = MorasDash_Email_Templates::get( $type );
			$custom = isset( $saved_opts[ $type ] ) && ! isset( $saved_opts[ $type ]['blocks'] );
			$mode   = $custom ? 'code' : 'blocks';
			$blocks = MorasDash_Email_Templates::blocks( $type );
			$frame  = 'mds-email-preview-' . sanitize_html_class( $type );
			?>
			<details class="mds-template">
				<summary>
					<span class="mds-template__title"><?php echo esc_html( $title ); ?></span>
					<span class="mds-template__meta"><?php echo esc_html( $custom ? __( 'HTML code', 'morasdash' ) : __( 'Visual builder', 'morasdash' ) ); ?></span>
				</summary>

				<div class="mds-split mds-mt">
					<div>
						<form method="post" action="<?php echo esc_url( $post ); ?>" class="mds-live-form" data-mds-live-preview="<?php echo esc_attr( $frame ); ?>" data-mds-preview-action="morasdash_email_live_preview" data-mds-action-field="action" data-mds-action-normal="morasdash_email_template">
							<input type="hidden" name="action" value="morasdash_email_template">
							<input type="hidden" name="type" value="<?php echo esc_attr( $type ); ?>">
							<?php wp_nonce_field( 'morasdash_email_template' ); ?>
							<?php wp_nonce_field( 'morasdash_email_live_preview', 'mds_preview_nonce', false ); ?>

							<div class="mds-field mds-mb">
								<label><span><?php esc_html_e( 'Subject', 'morasdash' ); ?></span><input name="subject" value="<?php echo esc_attr( $tpl['subject'] ); ?>"></label>
							</div>

							<fieldset class="mds-mode" data-mds-mode>
								<legend class="mds-sr-only"><?php esc_html_e( 'Editor', 'morasdash' ); ?></legend>
								<label class="mds-check"><input type="radio" name="mode" value="blocks" <?php checked( $mode, 'blocks' ); ?>> <span><?php esc_html_e( 'Visual builder (drag and drop)', 'morasdash' ); ?></span></label>
								<label class="mds-check"><input type="radio" name="mode" value="code" <?php checked( $mode, 'code' ); ?>> <span><?php esc_html_e( 'HTML code', 'morasdash' ); ?></span></label>

								<div data-mds-panel="blocks" data-mds-email-builder data-blocks="<?php echo esc_attr( wp_json_encode( $blocks ) ); ?>" class="mds-mt">
									<div class="mds-form-actions mds-mb">
										<?php foreach ( $block_labels as $k => $lab ) : ?>
											<button type="button" class="button button-small" data-add="<?php echo esc_attr( $k ); ?>">+ <?php echo esc_html( $lab ); ?></button>
										<?php endforeach; ?>
									</div>
									<div class="mds-blocks"></div>
									<input type="hidden" name="blocks_json" value="" data-blocks-json>
									<p class="description"><?php esc_html_e( 'Drag the handle to reorder. Use {{placeholders}} in text. Links must be https or a placeholder such as {{payment_link}}.', 'morasdash' ); ?></p>
								</div>

								<div data-mds-panel="code" class="mds-mt">
									<label class="mds-field"><span><?php esc_html_e( 'HTML body (advanced)', 'morasdash' ); ?></span><textarea name="html" rows="12" class="code"><?php echo esc_textarea( $tpl['html'] ); ?></textarea></label>
								</div>
							</fieldset>

							<div class="mds-form-actions mds-mt">
								<button class="button button-primary" type="submit"><?php esc_html_e( 'Save template', 'morasdash' ); ?></button>
							</div>
						</form>

						<div class="mds-form-actions mds-mt">
							<form method="post" action="<?php echo esc_url( $post ); ?>" class="mds-inline">
								<input type="hidden" name="action" value="morasdash_email_template">
								<input type="hidden" name="type" value="<?php echo esc_attr( $type ); ?>">
								<input type="hidden" name="reset" value="1">
								<?php wp_nonce_field( 'morasdash_email_template' ); ?>
								<button class="button" type="submit"><?php esc_html_e( 'Reset to built-in', 'morasdash' ); ?></button>
							</form>
							<form method="post" action="<?php echo esc_url( $post ); ?>" class="mds-inline">
								<input type="hidden" name="action" value="morasdash_email_test">
								<input type="hidden" name="type" value="<?php echo esc_attr( $type ); ?>">
								<?php wp_nonce_field( 'morasdash_email_test' ); ?>
								<button class="button" type="submit"><?php esc_html_e( 'Send test to admin email', 'morasdash' ); ?></button>
							</form>
						</div>
					</div>

					<aside class="mds-preview-pane" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: email type name */ __( 'Preview of %s', 'morasdash' ), $title ) ); ?>">
						<div class="mds-preview-pane__head">
							<span class="mds-preview-pane__title"><?php esc_html_e( 'Live preview', 'morasdash' ); ?></span>
							<span class="description" data-mds-preview-status aria-live="polite"></span>
						</div>
						<iframe name="<?php echo esc_attr( $frame ); ?>" title="<?php echo esc_attr( sprintf( /* translators: %s: email type name */ __( 'Preview of %s', 'morasdash' ), $title ) ); ?>" class="mds-preview-frame" src="about:blank" loading="lazy"></iframe>
					</aside>
				</div>
			</details>
		<?php endforeach; ?>
	</div>

	<!-- Customers -->
	<div class="morasdash-card">
		<h2><?php esc_html_e( 'Customers', 'morasdash' ); ?></h2>
		<div class="mds-form-actions">
			<form method="post" action="<?php echo esc_url( $post ); ?>" class="mds-inline">
				<input type="hidden" name="action" value="morasdash_customers_sync">
				<?php wp_nonce_field( 'morasdash_customers_sync' ); ?>
				<button class="button" type="submit"><?php esc_html_e( 'Sync WordPress users', 'morasdash' ); ?></button>
			</form>
			<span class="description"><?php esc_html_e( 'Copies customer and subscriber accounts (name, email, billing address) into the directory.', 'morasdash' ); ?></span>
		</div>

		<?php $last = MorasDash_Customers::last_run(); ?>
		<p class="description mds-mt">
			<?php if ( $last ) : ?>
				<?php
				printf(
					/* translators: 1: source, 2: date, 3: imported, 4: skipped, 5: removed, 6: status */
					esc_html__( 'Last sync: %1$s on %2$s. %3$d imported, %4$d skipped, %5$d removed. Status: %6$s. Syncs also run daily.', 'morasdash' ),
					esc_html( (string) ( $last['source'] ?? '' ) ),
					esc_html( wp_date( 'j M Y, H:i', (int) ( $last['at'] ?? 0 ) ) ),
					(int) ( $last['imported'] ?? 0 ),
					(int) ( $last['skipped'] ?? 0 ),
					(int) ( $last['removed'] ?? 0 ),
					esc_html( (string) ( $last['status'] ?? '' ) )
				);
				?>
			<?php else : ?>
				<?php esc_html_e( 'No sync has run yet. Syncs also run daily.', 'morasdash' ); ?>
			<?php endif; ?>
		</p>

		<h3><?php esc_html_e( 'External database (read-only)', 'morasdash' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Use a database user that can only read. Admins never enter SQL: the plugin builds one SELECT from the names below, which may only contain letters, digits, underscores and hyphens.', 'morasdash' ); ?></p>
		<form method="post" action="<?php echo esc_url( $post ); ?>" class="mds-mt">
			<input type="hidden" name="action" value="morasdash_db_connector">
			<?php wp_nonce_field( 'morasdash_db_connector' ); ?>
			<div class="mds-form-grid">
				<label class="mds-field"><span><?php esc_html_e( 'Database type', 'morasdash' ); ?></span><select name="driver">
					<option value="mysql" <?php selected( $conn['driver'] ?? '', 'mysql' ); ?>>MySQL / MariaDB</option>
					<option value="pgsql" <?php selected( $conn['driver'] ?? '', 'pgsql' ); ?>>PostgreSQL</option>
				</select></label>
				<label class="mds-field"><span><?php esc_html_e( 'Host', 'morasdash' ); ?></span><input name="host" value="<?php echo esc_attr( $conn['host'] ?? '' ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Port', 'morasdash' ); ?></span><input name="port" value="<?php echo esc_attr( $conn['port'] ?? '' ); ?>" class="mds-port" placeholder="3306 / 5432"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Database', 'morasdash' ); ?></span><input name="database" value="<?php echo esc_attr( $conn['database'] ?? '' ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Table', 'morasdash' ); ?></span><input name="table" value="<?php echo esc_attr( $conn['table'] ?? '' ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Read-only user', 'morasdash' ); ?></span><input name="username" value="<?php echo esc_attr( $conn['username'] ?? '' ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Password', 'morasdash' ); ?></span><input type="password" name="password" autocomplete="new-password" placeholder="<?php echo ! empty( get_option( MorasDash_Customers::OPTION_SECRET ) ) ? esc_attr__( 'Saved. Leave empty to keep it.', 'morasdash' ) : ''; ?>"></label>
			</div>
			<h4 class="mds-mt"><?php esc_html_e( 'Column names in that table', 'morasdash' ); ?></h4>
			<div class="mds-form-grid">
				<label class="mds-field"><span>ID</span><input name="col_id" value="<?php echo esc_attr( $conn['cols']['id'] ?? '' ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Name (required)', 'morasdash' ); ?></span><input name="col_name" value="<?php echo esc_attr( $conn['cols']['name'] ?? '' ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Email (required)', 'morasdash' ); ?></span><input name="col_email" value="<?php echo esc_attr( $conn['cols']['email'] ?? '' ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'Address', 'morasdash' ); ?></span><input name="col_address" value="<?php echo esc_attr( $conn['cols']['address'] ?? '' ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'State', 'morasdash' ); ?></span><input name="col_state" value="<?php echo esc_attr( $conn['cols']['state'] ?? '' ); ?>"></label>
				<label class="mds-field"><span><?php esc_html_e( 'GSTIN (optional)', 'morasdash' ); ?></span><input name="col_gstin" value="<?php echo esc_attr( $conn['cols']['gstin'] ?? '' ); ?>"></label>
			</div>
			<div class="mds-form-actions mds-mt">
				<button class="button button-primary" type="submit"><?php esc_html_e( 'Save database settings', 'morasdash' ); ?></button>
			</div>
		</form>
		<?php if ( $conn ) : ?>
			<div class="mds-form-actions mds-mt">
				<form method="post" action="<?php echo esc_url( $post ); ?>" class="mds-inline">
					<input type="hidden" name="action" value="morasdash_db_action"><input type="hidden" name="op" value="test">
					<?php wp_nonce_field( 'morasdash_db_action' ); ?>
					<button class="button" type="submit"><?php esc_html_e( 'Test connection', 'morasdash' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( $post ); ?>" class="mds-inline">
					<input type="hidden" name="action" value="morasdash_db_action"><input type="hidden" name="op" value="import">
					<?php wp_nonce_field( 'morasdash_db_action' ); ?>
					<button class="button" type="submit"><?php esc_html_e( 'Import customers', 'morasdash' ); ?></button>
				</form>
			</div>
		<?php endif; ?>

		<h3 class="mds-mt"><?php esc_html_e( 'Customer directory', 'morasdash' ); ?></h3>
		<?php $customers = MorasDash_Customers::list_customers( 200 ); ?>
		<?php if ( $customers ) : ?>
			<div class="mds-scroll mds-scroll--cards"><table class="widefat striped mds-cards">
				<thead><tr><th><?php esc_html_e( 'Name', 'morasdash' ); ?></th><th><?php esc_html_e( 'Email', 'morasdash' ); ?></th><th><?php esc_html_e( 'State', 'morasdash' ); ?></th><th><?php esc_html_e( 'GSTIN', 'morasdash' ); ?></th><th><?php esc_html_e( 'Source', 'morasdash' ); ?></th></tr></thead>
				<tbody><?php foreach ( $customers as $c ) : ?>
					<tr>
						<td data-label="<?php esc_attr_e( 'Name', 'morasdash' ); ?>"><?php echo esc_html( $c['name'] ); ?></td>
						<td data-label="<?php esc_attr_e( 'Email', 'morasdash' ); ?>"><?php echo esc_html( $c['email'] ); ?></td>
						<td data-label="<?php esc_attr_e( 'State', 'morasdash' ); ?>"><?php echo esc_html( $c['state'] ); ?></td>
						<td data-label="<?php esc_attr_e( 'GSTIN', 'morasdash' ); ?>"><?php echo esc_html( $c['gstin'] ?? '' ); ?></td>
						<td data-label="<?php esc_attr_e( 'Source', 'morasdash' ); ?>"><?php echo esc_html( $c['source'] ); ?></td>
					</tr>
				<?php endforeach; ?></tbody>
			</table></div>

			<h4 class="mds-mt"><?php esc_html_e( 'Default invoice template per customer', 'morasdash' ); ?></h4>
			<form method="post" action="<?php echo esc_url( $post ); ?>" class="mds-form-grid">
				<input type="hidden" name="action" value="morasdash_customer_template">
				<?php wp_nonce_field( 'morasdash_customer_template' ); ?>
				<label class="mds-field"><span><?php esc_html_e( 'Customer', 'morasdash' ); ?></span><select name="customer_id">
					<?php foreach ( $customers as $c ) : ?>
						<option value="<?php echo (int) $c['id']; ?>"><?php echo esc_html( $c['name'] . ' <' . $c['email'] . '>' . ( $c['template_id'] ? ' - ' . $c['template_id'] : '' ) ); ?></option>
					<?php endforeach; ?></select></label>
				<label class="mds-field"><span><?php esc_html_e( 'Template', 'morasdash' ); ?></span><select name="template_id">
					<option value=""><?php esc_html_e( 'Use the default template', 'morasdash' ); ?></option>
					<?php
					foreach ( MorasDash_Billing_Store::templates() as $key => $t ) :
						$tid  = is_array( $t ) && isset( $t['id'] ) ? (string) $t['id'] : (string) $key;
						$name = is_array( $t ) && isset( $t['name'] ) ? (string) $t['name'] : $tid;
						?>
						<option value="<?php echo esc_attr( $tid ); ?>"><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?></select></label>
				<div class="mds-form-actions mds-field--wide">
					<button class="button" type="submit"><?php esc_html_e( 'Save', 'morasdash' ); ?></button>
					<span class="description"><?php esc_html_e( 'Used when an invoice is created for this customer without picking a template.', 'morasdash' ); ?></span>
				</div>
			</form>
		<?php else : ?>
			<p class="mds-empty"><?php esc_html_e( 'No customers yet. Sync WordPress users or import from the database.', 'morasdash' ); ?></p>
		<?php endif; ?>
	</div>
</div>
