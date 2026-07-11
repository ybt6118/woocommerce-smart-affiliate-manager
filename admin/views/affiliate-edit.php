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
			<tr>
				<th><label><?php esc_html_e( 'Commission', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
				<td>
					<select name="commission_type">
						<option value="percentage" <?php selected( $affiliate->commission_type, 'percentage' ); ?>><?php esc_html_e( 'Percentage', 'woocommerce-smart-affiliate-manager' ); ?></option>
						<option value="fixed" <?php selected( $affiliate->commission_type, 'fixed' ); ?>><?php esc_html_e( 'Fixed', 'woocommerce-smart-affiliate-manager' ); ?></option>
					</select>
					<input type="number" step="0.01" min="0" name="commission_rate" value="<?php echo esc_attr( $affiliate->commission_rate ); ?>" />
				</td>
			</tr>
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
		</p>
	</form>
</div>
