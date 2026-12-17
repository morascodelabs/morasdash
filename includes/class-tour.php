<?php
/**
 * Product tour: a short checklist card on the Overview screen for first-time users. Each person can
 * dismiss it; it never appears again for them. No scripts, no tracking.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MorasDash_Tour {

	const META = 'morasdash_tour_done';

	public function init() {
		add_action( 'morasdash_dashboard_cards', array( $this, 'card' ), 5 );
		add_action( 'admin_post_morasdash_tour_done', array( $this, 'done' ) );
	}

	/** Pure: the tour steps as slug => title. */
	public static function steps() {
		return array(
			'morasdash-setup'         => 'Finish the guided setup',
			'morasdash-billing-setup' => 'Add your business details for invoices',
			'morasdash-billing'       => 'Create your first invoice',
			'morasdash-payments-india' => 'Add a UPI or payment link',
			'morasdash-security'      => 'Turn on two-factor sign-in',
			'morasdash-backup'        => 'Take your first backup',
		);
	}

	public function card() {
		if ( ! current_user_can( 'manage_options' ) || get_user_meta( get_current_user_id(), self::META, true ) ) {
			return;
		}
		?>
		<div class="morasdash-card">
			<h3><?php esc_html_e( 'Quick tour', 'morasdash' ); ?></h3>
			<p><?php esc_html_e( 'Six steps to get the most from MorasDash.', 'morasdash' ); ?></p>
			<ol>
				<?php foreach ( self::steps() as $slug => $title ) : ?>
					<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>"><?php echo esc_html( $title ); ?></a></li>
				<?php endforeach; ?>
			</ol>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="morasdash_tour_done">
				<?php wp_nonce_field( 'morasdash_tour_done' ); ?>
				<button class="button"><?php esc_html_e( 'Hide this tour', 'morasdash' ); ?></button>
			</form>
		</div>
		<?php
	}

	public function done() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'morasdash' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'morasdash_tour_done' );
		update_user_meta( get_current_user_id(), self::META, 1 );
		wp_safe_redirect( admin_url( 'admin.php?page=morasdash-dashboard' ) );
		exit;
	}
}
