<?php
/**
 * Affiliate edit view.
 *
 * @package WSAM
 * @var object $affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! $affiliate ) {
	echo '<div class="wrap"><p>' . esc_html__( 'Affiliate not found.', 'woocommerce-smart-affiliate-manager' ) . '</p></div>';
	return;
}
$referral = new WSAM_Referral();
?>
<div class="wrap wsam-wrap">
	<h1><?php printf( esc_html__( 'Edit Affiliate: %s', 'woocommerce-smart-affiliate-manager' ), esc_html( $affiliate->affiliate_code ) ); ?></h1>

	<?php if ( isset( $_GET['slug_taken'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'That custom slug is already in use. Other changes were not saved — please choose a different slug.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
	<?php endif; ?>

	<?php if ( isset( $_GET['upline_invalid'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Upline not changed: no other affiliate matches that code / ID. Other changes were saved.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
	<?php endif; ?>

	<?php include __DIR__ . '/partial-resend-notice.php'; ?>

	<div class="wsam-cards">
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Pending', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo wp_kses_post( wc_price( $referral->sum_commission( $affiliate->id, 'pending' ) ) ); ?></span></div>
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Approved', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo wp_kses_post( wc_price( $referral->sum_commission( $affiliate->id, 'approved' ) ) ); ?></span></div>
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Paid', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo wp_kses_post( wc_price( $referral->sum_commission( $affiliate->id, 'paid' ) ) ); ?></span></div>
	</div>

	<form method="post">
		<?php wp_nonce_field( 'wsam_update_affiliate' ); ?>
		<input type="hidden" name="affiliate_id" value="<?php echo (int) $affiliate->id; ?>" />
		<table class="form-table">
			<tr>
				<th><label><?php esc_html_e( 'Referral code', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
				<td><code><?php echo esc_html( $affiliate->affiliate_code ); ?></code></td>
			</tr>
			<tr>
				<th><label><?php esc_html_e( 'Custom slug', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
				<td>
					<input type="text" name="custom_slug" value="<?php echo esc_attr( $affiliate->custom_slug ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $affiliate->affiliate_code ); ?>" />
					<p class="description"><?php esc_html_e( 'Personalized referral slug used in links (e.g. ?ref=your-name). Leave blank to use the code.', 'woocommerce-smart-affiliate-manager' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label><?php esc_html_e( 'Can set own slug', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
				<td>
					<select name="can_set_own_slug">
						<option value="-1" <?php selected( (int) $affiliate->can_set_own_slug, -1 ); ?>><?php esc_html_e( 'Use global setting', 'woocommerce-smart-affiliate-manager' ); ?></option>
						<option value="1" <?php selected( (int) $affiliate->can_set_own_slug, 1 ); ?>><?php esc_html_e( 'Allow', 'woocommerce-smart-affiliate-manager' ); ?></option>
						<option value="0" <?php selected( (int) $affiliate->can_set_own_slug, 0 ); ?>><?php esc_html_e( 'Disallow', 'woocommerce-smart-affiliate-manager' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th><label><?php esc_html_e( 'Max links', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
				<td>
					<input type="number" step="1" min="-1" name="max_links" value="<?php echo esc_attr( $affiliate->max_links ); ?>" />
					<p class="description"><?php esc_html_e( 'Maximum links this affiliate may create. Use -1 to inherit the global setting, or 0 for unlimited.', 'woocommerce-smart-affiliate-manager' ); ?></p>
				</td>
			</tr>
			<?php if ( WSAM_Upline::is_available() ) : ?>
			<?php
			$wsam_upline_mod = new WSAM_Upline();
			$wsam_upline     = $wsam_upline_mod->get_upline( $affiliate );
			$wsam_downlines  = $wsam_upline_mod->get_downlines( (int) $affiliate->id );
			?>
			<tr>
				<th><label><?php esc_html_e( 'Upline (introducer)', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
				<td>
					<input type="text" name="wsam_upline" value="<?php echo $wsam_upline ? esc_attr( $wsam_upline->affiliate_code ) : ''; ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Affiliate code, custom slug or ID', 'woocommerce-smart-affiliate-manager' ); ?>" />
					<?php if ( $wsam_upline ) : ?>
						<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=wsam-affiliates&action=edit&id=' . (int) $wsam_upline->id ) ); ?>"><?php echo esc_html( WSAM_Upline::display_name( $wsam_upline ) ); ?></a>
						<?php if ( 'approved' !== $wsam_upline->status ) : ?>
							&mdash; <em><?php esc_html_e( 'not approved, so no upline commission is paid', 'woocommerce-smart-affiliate-manager' ); ?></em>
						<?php endif; ?></p>
					<?php endif; ?>
					<p class="description"><?php esc_html_e( 'The affiliate who introduced this one. They earn the upline commission % (Settings > Commission) on this affiliate\'s orders. Leave blank for none.', 'woocommerce-smart-affiliate-manager' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label><?php esc_html_e( 'Downlines', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
				<td>
					<?php if ( $wsam_downlines ) : ?>
						<?php
						$wsam_dl_links = array();
						foreach ( $wsam_downlines as $wsam_dl ) {
							$wsam_dl_links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=wsam-affiliates&action=edit&id=' . (int) $wsam_dl->id ) ) . '">' . esc_html( WSAM_Upline::display_name( $wsam_dl ) ) . '</a> <small>(' . esc_html( $wsam_dl->affiliate_code ) . ')</small>';
						}
						echo wp_kses_post( implode( ', ', $wsam_dl_links ) );
						?>
						<p class="description"><?php printf( esc_html__( 'Total upline commission earned: %s', 'woocommerce-smart-affiliate-manager' ), wp_kses_post( wc_price( $wsam_upline_mod->sum_bonus( (int) $affiliate->id ) ) ) ); ?></p>
					<?php else : ?>
						<span class="description"><?php esc_html_e( 'None yet.', 'woocommerce-smart-affiliate-manager' ); ?></span>
					<?php endif; ?>
				</td>
			</tr>
			<?php endif; ?>
			<tr>
				<th><label><?php esc_html_e( 'Status', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
				<td>
					<select name="status">
						<?php foreach ( WSAM_Affiliate::statuses() as $status ) : ?>
							<option value="<?php echo esc_attr( $status ); ?>" <?php selected( $affiliate->status, $status ); ?>><?php echo esc_html( ucfirst( $status ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<?php
			$wsam_se         = new WSAM_Share_Earn();
			$wsam_share_grp  = (int) ( new WSAM_Settings() )->get( 'share_earn_group_id', 0 );
			$wsam_by_group   = $wsam_share_grp > 0 && (int) $affiliate->group_id === $wsam_share_grp;
			$wsam_is_sharer  = $wsam_se->is_sharer( $affiliate );
			$wsam_credit_on  = ( new WSAM_Credit() )->rewards_enabled();
			?>
			<tr>
				<th><label><?php esc_html_e( 'Share & Earn reward', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
				<td>
					<?php if ( empty( $affiliate->user_id ) ) : ?>
						<p class="description"><?php esc_html_e( 'This affiliate has no store account, so they cannot be paid in store credit.', 'woocommerce-smart-affiliate-manager' ); ?></p>
					<?php elseif ( $wsam_by_group ) : ?>
						<label><input type="checkbox" checked disabled /> <?php esc_html_e( 'Paid in store credit', 'woocommerce-smart-affiliate-manager' ); ?></label>
						<p class="description"><?php esc_html_e( 'Set by membership of the Share & Earn group. Move them to another group to pay them in cash instead.', 'woocommerce-smart-affiliate-manager' ); ?></p>
					<?php else : ?>
						<input type="hidden" name="wsam_share_credit_present" value="1" />
						<label><input type="checkbox" name="wsam_share_credit" value="1" <?php checked( $wsam_is_sharer ); ?> /> <?php esc_html_e( 'Paid in store credit', 'woocommerce-smart-affiliate-manager' ); ?></label>
						<p class="description">
							<?php esc_html_e( 'Tick to treat this affiliate as a Share & Earn sharer: ALL their future commission is added to their store credit (shown under My Account) and they are left out of cash payout batches. Untick to pay them cash through normal payouts.', 'woocommerce-smart-affiliate-manager' ); ?>
							<?php if ( ! $wsam_credit_on ) : ?>
								<br /><em><?php esc_html_e( 'Sharers are currently rewarded in cash (Settings > Share & Earn), so this has no effect until store credit is selected there.', 'woocommerce-smart-affiliate-manager' ); ?></em>
							<?php endif; ?>
						</p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th><label><?php esc_html_e( 'Commission', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
				<td>
					<select name="commission_type">
						<option value="percentage" <?php selected( $affiliate->commission_type, 'percentage' ); ?>><?php esc_html_e( 'Percentage', 'woocommerce-smart-affiliate-manager' ); ?></option>
						<option value="fixed" <?php selected( $affiliate->commission_type, 'fixed' ); ?>><?php esc_html_e( 'Fixed', 'woocommerce-smart-affiliate-manager' ); ?></option>
					</select>
					<input type="number" step="0.01" min="0" name="commission_rate" value="<?php echo esc_attr( $affiliate->commission_rate ); ?>" />
					<p class="description"><?php esc_html_e( 'Used only when this affiliate is not assigned to a tier. If the affiliate is in a tier, the tier\'s commission applies instead.', 'woocommerce-smart-affiliate-manager' ); ?></p>
				</td>
			</tr>
			<?php if ( ! empty( $affiliate->user_id ) ) : ?>
			<?php
			$wsam_website = (string) get_user_meta( (int) $affiliate->user_id, WSAM_Affiliate::META_WEBSITE, true );
			$wsam_phone   = (string) get_user_meta( (int) $affiliate->user_id, WSAM_Affiliate::META_PHONE, true );
			?>
			<tr>
				<th><label><?php esc_html_e( 'Website / Social Media', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
				<td>
					<input type="url" name="wsam_website" value="<?php echo esc_attr( $wsam_website ); ?>" class="regular-text" />
					<?php if ( $wsam_website ) : ?>
						<a href="<?php echo esc_url( $wsam_website ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Visit', 'woocommerce-smart-affiliate-manager' ); ?></a>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th><label><?php esc_html_e( 'Phone Number', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
				<td><input type="text" name="wsam_phone" value="<?php echo esc_attr( $wsam_phone ); ?>" class="regular-text" /></td>
			</tr>
			<?php endif; ?>
			<tr>
				<th><label><?php esc_html_e( 'Payment Email', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
				<td><input type="email" name="payment_email" value="<?php echo esc_attr( $affiliate->payment_email ); ?>" class="regular-text" /></td>
			</tr>
			<tr>
				<th><label><?php esc_html_e( 'Bank Name', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
				<td><input type="text" name="bank_name" value="<?php echo esc_attr( $affiliate->bank_name ); ?>" class="regular-text" /></td>
			</tr>
			<tr>
				<th><label><?php esc_html_e( 'Bank Account Name', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
				<td><input type="text" name="bank_account_name" value="<?php echo esc_attr( $affiliate->bank_account_name ); ?>" class="regular-text" /></td>
			</tr>
			<tr>
				<th><label><?php esc_html_e( 'Bank Account Number', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
				<td><input type="text" name="bank_account_number" value="<?php echo esc_attr( $affiliate->bank_account_number ); ?>" class="regular-text" /></td>
			</tr>
			<tr>
				<th><label><?php esc_html_e( 'Notes', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
				<td><textarea name="notes" rows="4" class="large-text"><?php echo esc_textarea( $affiliate->notes ); ?></textarea></td>
			</tr>
		</table>
		<p>
			<button type="submit" name="wsam_update_affiliate" class="button button-primary"><?php esc_html_e( 'Save Changes', 'woocommerce-smart-affiliate-manager' ); ?></button>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsam-affiliates' ) ); ?>" class="button"><?php esc_html_e( 'Back', 'woocommerce-smart-affiliate-manager' ); ?></a>
			<?php if ( 'approved' === $affiliate->status ) : ?>
				<?php
				$wsam_resend_url = wp_nonce_url(
					add_query_arg(
						array(
							'page'         => 'wsam-affiliates',
							'wsam_action'  => 'resend_approval',
							'affiliate_id' => (int) $affiliate->id,
							'return'       => 'edit',
						),
						admin_url( 'admin.php' )
					),
					'wsam_affiliate_action_' . (int) $affiliate->id
				);
				?>
				<a href="<?php echo esc_url( $wsam_resend_url ); ?>" class="button" onclick="return confirm('<?php echo esc_js( __( 'Resend the approval email to this affiliate?', 'woocommerce-smart-affiliate-manager' ) ); ?>');"><?php esc_html_e( 'Resend Approval Email', 'woocommerce-smart-affiliate-manager' ); ?></a>
			<?php endif; ?>
		</p>
	</form>
</div>
