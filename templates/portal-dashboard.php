<?php
/**
 * Affiliate portal dashboard with tabbed sections.
 *
 * @package WSAM
 * @var object            $affiliate
 * @var array|null        $notice
 * @var WSAM_Settings     $settings
 * @var array             $stats
 * @var array             $links
 * @var array             $referrals
 * @var array             $payouts
 * @var array             $top_links
 * @var array             $assets
 * @var WSAM_Link_Manager $link_manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$affiliate_model = new WSAM_Affiliate();
$referral_code   = $affiliate_model->referral_code( $affiliate );
$store_url       = $affiliate_model->referral_url( $referral_code );
$can_set_slug    = $affiliate_model->can_set_own_slug( $affiliate );
$share_module    = new WSAM_Share_Earn();
$share_active    = $share_module->is_active();
$credit_module   = new WSAM_Credit();
// Credit-rewarded sharers are never paid in cash, so the bank / PayPal fields
// are hidden for them — nobody should be left waiting for a transfer.
$credit_reward   = $credit_module->is_credit_affiliate( $affiliate );
$hide_bank       = $credit_reward && $settings->is_enabled( 'credit_hide_bank_fields' );
?>
<div class="wsam-portal wsam-dashboard">
	<?php if ( $notice ) : ?>
		<div class="wsam-notice wsam-notice-<?php echo esc_attr( $notice['type'] ); ?>"><?php echo esc_html( $notice['message'] ); ?></div>
	<?php endif; ?>

	<div class="wsam-tabs">
		<a href="#overview" class="wsam-tab active" data-tab="overview"><?php esc_html_e( 'Overview', 'woocommerce-smart-affiliate-manager' ); ?></a>
		<a href="#links" class="wsam-tab" data-tab="links"><?php esc_html_e( 'Links', 'woocommerce-smart-affiliate-manager' ); ?></a>
		<?php if ( $share_active ) : ?>
			<a href="#shares" class="wsam-tab" data-tab="shares"><?php esc_html_e( 'Shares', 'woocommerce-smart-affiliate-manager' ); ?></a>
		<?php endif; ?>
		<a href="#reports" class="wsam-tab" data-tab="reports"><?php esc_html_e( 'Reports', 'woocommerce-smart-affiliate-manager' ); ?></a>
		<a href="#assets" class="wsam-tab" data-tab="assets"><?php esc_html_e( 'Marketing', 'woocommerce-smart-affiliate-manager' ); ?></a>
		<a href="#profile" class="wsam-tab" data-tab="profile"><?php esc_html_e( 'Profile', 'woocommerce-smart-affiliate-manager' ); ?></a>
	</div>

	<div class="wsam-panel active" data-panel="overview">
		<h3><?php esc_html_e( 'Overview', 'woocommerce-smart-affiliate-manager' ); ?></h3>

		<div class="wsam-your-link">
			<label><?php esc_html_e( 'Your referral link', 'woocommerce-smart-affiliate-manager' ); ?></label>
			<div>
				<input type="text" class="wsam-copy-input" readonly value="<?php echo esc_attr( $store_url ); ?>" />
				<button type="button" class="wsam-copy-btn" data-clip="<?php echo esc_attr( $store_url ); ?>"><?php esc_html_e( 'Copy', 'woocommerce-smart-affiliate-manager' ); ?></button>
			</div>
			<p><?php esc_html_e( 'Your code:', 'woocommerce-smart-affiliate-manager' ); ?> <strong><?php echo esc_html( $affiliate->affiliate_code ); ?></strong>
			<?php if ( ! empty( $affiliate->custom_slug ) ) : ?>
				&nbsp;&middot;&nbsp; <?php esc_html_e( 'Custom slug:', 'woocommerce-smart-affiliate-manager' ); ?> <strong><?php echo esc_html( $affiliate->custom_slug ); ?></strong>
			<?php endif; ?>
			</p>
		</div>

		<div class="wsam-stats">
			<div class="wsam-stat"><span><?php echo esc_html( $stats['clicks'] ); ?></span><?php esc_html_e( 'Clicks', 'woocommerce-smart-affiliate-manager' ); ?></div>
			<div class="wsam-stat"><span><?php echo esc_html( $stats['referrals'] ); ?></span><?php esc_html_e( 'Referrals', 'woocommerce-smart-affiliate-manager' ); ?></div>
			<div class="wsam-stat"><span><?php echo esc_html( $stats['conversion_rate'] ); ?>%</span><?php esc_html_e( 'Conversion', 'woocommerce-smart-affiliate-manager' ); ?></div>
			<?php if ( $credit_reward ) : ?>
				<div class="wsam-stat"><span><?php echo wp_kses_post( wc_price( $credit_module->balance( (int) $affiliate->user_id ) ) ); ?></span><?php echo esc_html( $credit_module->label() ); ?></div>
				<div class="wsam-stat"><span><?php echo wp_kses_post( wc_price( $stats['pending_commission'] + $stats['approved_commission'] ) ); ?></span><?php esc_html_e( 'Awaiting completion', 'woocommerce-smart-affiliate-manager' ); ?></div>
				<div class="wsam-stat"><span><?php echo wp_kses_post( wc_price( $stats['paid_commission'] ) ); ?></span><?php esc_html_e( 'Total earned', 'woocommerce-smart-affiliate-manager' ); ?></div>
			<?php else : ?>
				<div class="wsam-stat"><span><?php echo wp_kses_post( wc_price( $stats['pending_commission'] ) ); ?></span><?php esc_html_e( 'Pending', 'woocommerce-smart-affiliate-manager' ); ?></div>
				<div class="wsam-stat"><span><?php echo wp_kses_post( wc_price( $stats['approved_commission'] ) ); ?></span><?php esc_html_e( 'Approved', 'woocommerce-smart-affiliate-manager' ); ?></div>
				<div class="wsam-stat"><span><?php echo wp_kses_post( wc_price( $stats['paid_commission'] ) ); ?></span><?php esc_html_e( 'Paid', 'woocommerce-smart-affiliate-manager' ); ?></div>
			<?php endif; ?>
		</div>

		<?php
		$wsam_team_mod   = isset( $upline_module ) ? $upline_module : new WSAM_Upline();
		$wsam_team_rate  = $wsam_team_mod->rate();
		$wsam_team       = $wsam_team_mod->get_downlines( (int) $affiliate->id );
		?>
		<?php if ( WSAM_Upline::is_available() && ( $wsam_team_rate > 0 || $wsam_team ) ) : ?>
			<h4><?php esc_html_e( 'My Team', 'woocommerce-smart-affiliate-manager' ); ?></h4>
			<?php if ( $wsam_team_rate > 0 ) : ?>
				<p><?php
				printf(
					/* translators: %s: percentage. */
					esc_html__( 'Invite others to join as affiliates using your referral link. You earn %s%% of the order amount on every sale your team members make.', 'woocommerce-smart-affiliate-manager' ),
					esc_html( wc_format_localized_decimal( $wsam_team_rate ) )
				);
				?></p>
			<?php endif; ?>
			<div class="wsam-stats">
				<div class="wsam-stat"><span><?php echo (int) count( $wsam_team ); ?></span><?php esc_html_e( 'Team members', 'woocommerce-smart-affiliate-manager' ); ?></div>
				<div class="wsam-stat"><span><?php echo wp_kses_post( wc_price( $wsam_team_mod->sum_bonus( (int) $affiliate->id ) ) ); ?></span><?php esc_html_e( 'Team commission earned', 'woocommerce-smart-affiliate-manager' ); ?></div>
			</div>
			<?php if ( $wsam_team ) : ?>
				<table class="wsam-table">
					<thead><tr><th><?php esc_html_e( 'Team member', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Status', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Joined', 'woocommerce-smart-affiliate-manager' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $wsam_team as $wsam_member ) : ?>
						<tr>
							<td><?php echo esc_html( WSAM_Upline::display_name( $wsam_member ) ); ?></td>
							<td><?php echo esc_html( ucfirst( $wsam_member->status ) ); ?></td>
							<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $wsam_member->created_at ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		<?php endif; ?>

		<h4><?php esc_html_e( 'Top Performing Links', 'woocommerce-smart-affiliate-manager' ); ?></h4>
		<table class="wsam-table">
			<thead><tr><th><?php esc_html_e( 'Slug', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Clicks', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Conversions', 'woocommerce-smart-affiliate-manager' ); ?></th></tr></thead>
			<tbody>
			<?php if ( $top_links ) : ?>
				<?php foreach ( $top_links as $l ) : ?>
					<tr><td><?php echo esc_html( $l->link_slug ); ?></td><td><?php echo (int) $l->clicks_count; ?></td><td><?php echo (int) $l->conversions_count; ?></td></tr>
				<?php endforeach; ?>
			<?php else : ?>
				<tr><td colspan="3"><?php esc_html_e( 'No link activity yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
			<?php endif; ?>
			</tbody>
		</table>
	</div>

	<div class="wsam-panel" data-panel="links">
		<?php
		include WSAM_PLUGIN_DIR . 'templates/link-generator.php';
		?>
	</div>

	<?php if ( $share_active ) : ?>
	<div class="wsam-panel" data-panel="shares">
		<?php include WSAM_PLUGIN_DIR . 'templates/portal-shares.php'; ?>
	</div>
	<?php endif; ?>

	<div class="wsam-panel" data-panel="reports">
		<?php
		include WSAM_PLUGIN_DIR . 'templates/affiliate-reports.php';
		?>
	</div>

	<div class="wsam-panel" data-panel="assets">
		<h3><?php esc_html_e( 'Marketing Assets', 'woocommerce-smart-affiliate-manager' ); ?></h3>
		<?php if ( $assets ) : ?>
			<div class="wsam-assets">
			<?php foreach ( $assets as $asset ) : ?>
				<div class="wsam-asset">
					<h4><?php echo esc_html( $asset['title'] ); ?></h4>
					<?php if ( ! empty( $asset['image'] ) ) : ?>
						<img src="<?php echo esc_url( $asset['image'] ); ?>" alt="" style="max-width:100%;height:auto;" />
					<?php endif; ?>
					<?php if ( ! empty( $asset['content'] ) ) : ?>
						<textarea readonly rows="3" class="wsam-asset-content"><?php echo esc_textarea( $asset['content'] ); ?></textarea>
						<button type="button" class="wsam-copy-btn" data-clip="<?php echo esc_attr( $asset['content'] ); ?>"><?php esc_html_e( 'Copy', 'woocommerce-smart-affiliate-manager' ); ?></button>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			</div>
		<?php else : ?>
			<p><?php esc_html_e( 'No marketing assets are available yet.', 'woocommerce-smart-affiliate-manager' ); ?></p>
		<?php endif; ?>
	</div>

	<div class="wsam-panel" data-panel="profile">
		<h3><?php echo $hide_bank ? esc_html__( 'My Details', 'woocommerce-smart-affiliate-manager' ) : esc_html__( 'Payment Details', 'woocommerce-smart-affiliate-manager' ); ?></h3>

		<?php if ( $hide_bank ) : ?>
			<p><?php
			printf(
				/* translators: %s: credit label, e.g. "store credit". */
				esc_html__( 'Your rewards are paid as %s, added automatically once a referred order is completed and applied to your total at checkout — so no bank or PayPal details are needed.', 'woocommerce-smart-affiliate-manager' ),
				esc_html( strtolower( $credit_module->label() ) )
			);
			?></p>
		<?php endif; ?>

		<form method="post" class="wsam-form">
			<?php wp_nonce_field( 'wsam_update_profile', 'wsam_profile_nonce' ); ?>

			<?php if ( $can_set_slug ) : ?>
			<p><label><?php esc_html_e( 'Custom link name', 'woocommerce-smart-affiliate-manager' ); ?><br>
				<input type="text" name="custom_slug" value="<?php echo esc_attr( $affiliate->custom_slug ); ?>" placeholder="<?php echo esc_attr( strtolower( $affiliate->affiliate_code ) ); ?>" />
				<small><?php esc_html_e( 'Personalize your referral link — it becomes yourstore.com/your-name. Letters, numbers and dashes only. Leave blank to use your code.', 'woocommerce-smart-affiliate-manager' ); ?></small></label></p>
			<?php endif; ?>

			<?php if ( ! $hide_bank ) : ?>
			<p><label><?php esc_html_e( 'Bank name', 'woocommerce-smart-affiliate-manager' ); ?><br>
				<input type="text" name="bank_name" value="<?php echo esc_attr( $affiliate->bank_name ); ?>" /></label></p>
			<p><label><?php esc_html_e( 'Bank account name', 'woocommerce-smart-affiliate-manager' ); ?><br>
				<input type="text" name="bank_account_name" value="<?php echo esc_attr( $affiliate->bank_account_name ); ?>" /></label></p>
			<p><label><?php esc_html_e( 'Bank account number', 'woocommerce-smart-affiliate-manager' ); ?><br>
				<input type="text" name="bank_account_number" value="<?php echo esc_attr( $affiliate->bank_account_number ); ?>" /></label></p>
			<?php endif; ?>
			<p><button type="submit" name="wsam_update_profile" class="wsam-btn"><?php esc_html_e( 'Save Details', 'woocommerce-smart-affiliate-manager' ); ?></button></p>
		</form>
	</div>
</div>
