<?php
/**
 * Affiliate details view (read-only).
 *
 * @package WSAM
 * @since 1.8.15
 * @var object|null $affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! $affiliate ) {
	echo '<div class="wrap"><p>' . esc_html__( 'Affiliate not found.', 'woocommerce-smart-affiliate-manager' ) . '</p></div>';
	return;
}

$wsam_model    = new WSAM_Affiliate();
$wsam_referral = new WSAM_Referral();
$wsam_user     = get_userdata( (int) $affiliate->user_id );
$wsam_website  = $wsam_user ? (string) get_user_meta( $wsam_user->ID, WSAM_Affiliate::META_WEBSITE, true ) : '';
$wsam_phone    = $wsam_user ? (string) get_user_meta( $wsam_user->ID, WSAM_Affiliate::META_PHONE, true ) : '';
$wsam_status   = in_array( $affiliate->status, WSAM_Affiliate::statuses(), true ) ? $affiliate->status : 'pending';
$wsam_ref_url  = $wsam_model->referral_url( $wsam_model->referral_code( $affiliate ) );

$wsam_group = null;
if ( ! empty( $affiliate->group_id ) && class_exists( 'WSAM_Affiliate_Groups' ) ) {
	$wsam_tiers = new WSAM_Affiliate_Groups();
	$wsam_group = $wsam_tiers->effective_group( $wsam_tiers->get( (int) $affiliate->group_id ) );
}
$wsam_type = ( $wsam_group && (float) $wsam_group->commission_rate > 0 ) ? $wsam_group->commission_type : $affiliate->commission_type;
$wsam_rate = ( $wsam_group && (float) $wsam_group->commission_rate > 0 ) ? (float) $wsam_group->commission_rate : (float) $affiliate->commission_rate;
$wsam_rate_text = 'percentage' === $wsam_type
	? esc_html( rtrim( rtrim( number_format( $wsam_rate, 2 ), '0' ), '.' ) ) . '%'
	: wp_kses_post( wc_price( $wsam_rate ) );

$wsam_is_sharer = class_exists( 'WSAM_Share_Earn' ) && ( new WSAM_Share_Earn() )->is_sharer( $affiliate );

$wsam_base     = admin_url( 'admin.php?page=wsam-affiliates' );
$wsam_edit_url = add_query_arg( array( 'action' => 'edit', 'id' => (int) $affiliate->id ), $wsam_base );

/**
 * Build a nonce-protected status action URL that returns to this screen.
 *
 * @param string $action Action key.
 * @return string
 */
$wsam_action_url = static function ( $action ) use ( $affiliate ) {
	return wp_nonce_url(
		add_query_arg(
			array(
				'page'         => 'wsam-affiliates',
				'wsam_action'  => $action,
				'affiliate_id' => (int) $affiliate->id,
				'return'       => 'view',
			),
			admin_url( 'admin.php' )
		),
		'wsam_affiliate_action_' . (int) $affiliate->id
	);
};

$wsam_status_colors = array(
	'approved'  => '#008a20',
	'pending'   => '#996800',
	'rejected'  => '#b32d2e',
	'suspended' => '#646970',
);
$wsam_dash = '<span style="color:#646970;">&mdash;</span>';

/**
 * Print one label/value row.
 *
 * @param string $label Label (plain text).
 * @param string $value Already-escaped HTML value.
 */
$wsam_row = static function ( $label, $value ) use ( $wsam_dash ) {
	echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . ( '' !== $value ? $value : $wsam_dash ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- values are escaped by the caller.
};
?>
<div class="wrap wsam-wrap wsam-affiliate-view">
	<h1 class="wp-heading-inline">
		<?php
		/* translators: %s: affiliate code */
		printf( esc_html__( 'Affiliate Details: %s', 'woocommerce-smart-affiliate-manager' ), esc_html( $affiliate->affiliate_code ) );
		?>
	</h1>
	<a href="<?php echo esc_url( $wsam_edit_url ); ?>" class="page-title-action"><?php esc_html_e( 'Edit', 'woocommerce-smart-affiliate-manager' ); ?></a>
	<a href="<?php echo esc_url( $wsam_base ); ?>" class="page-title-action"><?php esc_html_e( '← Back to Affiliates', 'woocommerce-smart-affiliate-manager' ); ?></a>
	<hr class="wp-header-end" />

	<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Affiliate updated.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
	<?php endif; ?>
	<?php include __DIR__ . '/partial-resend-notice.php'; ?>

	<p class="wsam-view-status">
		<?php esc_html_e( 'Status:', 'woocommerce-smart-affiliate-manager' ); ?>
		<strong style="color:<?php echo esc_attr( $wsam_status_colors[ $wsam_status ] ); ?>;"><?php echo esc_html( ucfirst( $wsam_status ) ); ?></strong>
		&nbsp;
		<?php if ( 'approved' !== $wsam_status ) : ?>
			<a href="<?php echo esc_url( $wsam_action_url( 'approve' ) ); ?>" class="button button-primary"><?php esc_html_e( 'Approve', 'woocommerce-smart-affiliate-manager' ); ?></a>
		<?php endif; ?>
		<?php if ( 'rejected' !== $wsam_status ) : ?>
			<a href="<?php echo esc_url( $wsam_action_url( 'reject' ) ); ?>" class="button"><?php esc_html_e( 'Reject', 'woocommerce-smart-affiliate-manager' ); ?></a>
		<?php endif; ?>
		<?php if ( 'suspended' !== $wsam_status ) : ?>
			<a href="<?php echo esc_url( $wsam_action_url( 'suspend' ) ); ?>" class="button"><?php esc_html_e( 'Suspend', 'woocommerce-smart-affiliate-manager' ); ?></a>
		<?php endif; ?>
		<?php if ( 'approved' === $wsam_status ) : ?>
			<a href="<?php echo esc_url( $wsam_action_url( 'resend_approval' ) ); ?>" class="button" onclick="return confirm('<?php echo esc_js( __( 'Are you sure?', 'woocommerce-smart-affiliate-manager' ) ); ?>');"><?php esc_html_e( 'Resend Approval Email', 'woocommerce-smart-affiliate-manager' ); ?></a>
		<?php endif; ?>
	</p>

	<div class="wsam-cards">
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Processing', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo wp_kses_post( wc_price( $wsam_referral->sum_commission( $affiliate->id, 'pending' ) ) ); ?></span></div>
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Completed', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo wp_kses_post( wc_price( $wsam_referral->sum_commission( $affiliate->id, 'approved' ) ) ); ?></span></div>
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Paid', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo wp_kses_post( wc_price( $wsam_referral->sum_commission( $affiliate->id, 'paid' ) ) ); ?></span></div>
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Referrals', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo esc_html( number_format_i18n( $wsam_referral->count( (int) $affiliate->id ) ) ); ?></span></div>
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Links', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo esc_html( number_format_i18n( $wsam_model->link_count( (int) $affiliate->id ) ) ); ?></span></div>
	</div>

	<div class="wsam-view-grid">
		<div class="wsam-view-box">
			<h2><?php esc_html_e( 'Personal & Contact', 'woocommerce-smart-affiliate-manager' ); ?></h2>
			<table class="widefat striped"><tbody>
				<?php
				$wsam_row( __( 'Full name', 'woocommerce-smart-affiliate-manager' ), $wsam_user ? esc_html( $wsam_user->display_name ) : '' );
				$wsam_row( __( 'Login email', 'woocommerce-smart-affiliate-manager' ), $wsam_user ? '<a href="mailto:' . esc_attr( $wsam_user->user_email ) . '">' . esc_html( $wsam_user->user_email ) . '</a>' : '' );
				$wsam_row( __( 'Mobile number', 'woocommerce-smart-affiliate-manager' ), '' !== $wsam_phone ? '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $wsam_phone ) ) . '">' . esc_html( $wsam_phone ) . '</a>' : '' );
				$wsam_row( __( 'Website / Social media', 'woocommerce-smart-affiliate-manager' ), '' !== $wsam_website ? '<a href="' . esc_url( $wsam_website ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $wsam_website ) . '</a>' : '' );
				$wsam_row( __( 'WordPress user', 'woocommerce-smart-affiliate-manager' ), $wsam_user ? '<a href="' . esc_url( get_edit_user_link( $wsam_user->ID ) ) . '">#' . (int) $wsam_user->ID . ' &middot; ' . esc_html( $wsam_user->user_login ) . '</a>' : '' );
				$wsam_row( __( 'Registered', 'woocommerce-smart-affiliate-manager' ), esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $affiliate->created_at ) ) );
				?>
			</tbody></table>
		</div>

		<div class="wsam-view-box">
			<h2><?php esc_html_e( 'Payment Details', 'woocommerce-smart-affiliate-manager' ); ?></h2>
			<table class="widefat striped"><tbody>
				<?php
				$wsam_row( __( 'Payment email', 'woocommerce-smart-affiliate-manager' ), $affiliate->payment_email ? '<a href="mailto:' . esc_attr( $affiliate->payment_email ) . '">' . esc_html( $affiliate->payment_email ) . '</a>' : '' );
				$wsam_row( __( 'Bank name', 'woocommerce-smart-affiliate-manager' ), esc_html( $affiliate->bank_name ) );
				$wsam_row( __( 'Bank account name', 'woocommerce-smart-affiliate-manager' ), esc_html( $affiliate->bank_account_name ) );
				$wsam_row( __( 'Bank account number', 'woocommerce-smart-affiliate-manager' ), '' !== (string) $affiliate->bank_account_number ? '<code>' . esc_html( $affiliate->bank_account_number ) . '</code>' : '' );
				$wsam_row( __( 'Paid as', 'woocommerce-smart-affiliate-manager' ), $wsam_is_sharer ? esc_html__( 'Store credit (Share & Earn)', 'woocommerce-smart-affiliate-manager' ) : esc_html__( 'Cash payout', 'woocommerce-smart-affiliate-manager' ) );
				?>
			</tbody></table>
		</div>

		<div class="wsam-view-box">
			<h2><?php esc_html_e( 'Affiliate Program', 'woocommerce-smart-affiliate-manager' ); ?></h2>
			<table class="widefat striped"><tbody>
				<?php
				$wsam_row( __( 'Referral code', 'woocommerce-smart-affiliate-manager' ), '<code>' . esc_html( $affiliate->affiliate_code ) . '</code>' );
				$wsam_row( __( 'Custom slug', 'woocommerce-smart-affiliate-manager' ), esc_html( $affiliate->custom_slug ) );
				$wsam_row( __( 'Referral link', 'woocommerce-smart-affiliate-manager' ), '<a href="' . esc_url( $wsam_ref_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $wsam_ref_url ) . '</a>' );
				$wsam_row( __( 'Tier', 'woocommerce-smart-affiliate-manager' ), $wsam_group ? esc_html( $wsam_group->name ) : '' );
				$wsam_row( __( 'Commission', 'woocommerce-smart-affiliate-manager' ), $wsam_rate_text );
				$wsam_row( __( 'Max links', 'woocommerce-smart-affiliate-manager' ), (int) $affiliate->max_links < 0 ? esc_html__( 'Global default', 'woocommerce-smart-affiliate-manager' ) : esc_html( (string) (int) $affiliate->max_links ) );
				?>
			</tbody></table>
		</div>

		<div class="wsam-view-box">
			<h2><?php esc_html_e( 'Notes', 'woocommerce-smart-affiliate-manager' ); ?></h2>
			<div class="wsam-view-notes"><?php echo '' !== (string) $affiliate->notes ? nl2br( esc_html( $affiliate->notes ) ) : wp_kses_post( $wsam_dash ); ?></div>
		</div>
	</div>

	<?php
	/**
	 * Print extra sections at the bottom of the affiliate details screen (used by add-ons).
	 *
	 * @since 1.8.15
	 * @param object $affiliate Affiliate row.
	 */
	do_action( 'wsam_affiliate_view_after', $affiliate );
	?>
</div>
