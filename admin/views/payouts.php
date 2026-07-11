<?php
/**
 * Payouts view.
 *
 * @package WSAM
 * @var WSAM_Payouts_List_Table $table
 * @var array $affiliates
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$export_url = wp_nonce_url( add_query_arg( array( 'wsam_export' => 'payouts' ), admin_url( 'admin.php?page=wsam-payouts' ) ), 'wsam_export' );
?>
<div class="wrap wsam-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Payouts', 'woocommerce-smart-affiliate-manager' ); ?></h1>
	<a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action"><?php esc_html_e( 'Export CSV', 'woocommerce-smart-affiliate-manager' ); ?></a>
	<hr class="wp-header-end" />

	<?php if ( isset( $_GET['batch'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Payout batch generated from approved commissions.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
	<?php endif; ?>

	<div class="wsam-add-affiliate">
		<h2><?php esc_html_e( 'Generate Payout Batch', 'woocommerce-smart-affiliate-manager' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Creates a payout from all approved (unpaid) commissions for the selected affiliate.', 'woocommerce-smart-affiliate-manager' ); ?></p>
		<form method="post">
			<?php wp_nonce_field( 'wsam_generate_payout' ); ?>
			<select name="affiliate_id">
				<option value="0"><?php esc_html_e( '— Select affiliate —', 'woocommerce-smart-affiliate-manager' ); ?></option>
				<?php foreach ( $affiliates as $a ) : ?>
					<option value="<?php echo (int) $a->id; ?>"><?php echo esc_html( $a->affiliate_code ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="payout_method">
				<option value="bank_transfer"><?php esc_html_e( 'Bank Transfer', 'woocommerce-smart-affiliate-manager' ); ?></option>
				<option value="paypal"><?php esc_html_e( 'PayPal', 'woocommerce-smart-affiliate-manager' ); ?></option>
				<option value="other"><?php esc_html_e( 'Other', 'woocommerce-smart-affiliate-manager' ); ?></option>
			</select>
			<button type="submit" name="wsam_generate_payout" class="button button-primary"><?php esc_html_e( 'Generate', 'woocommerce-smart-affiliate-manager' ); ?></button>
		</form>
	</div>

	<form method="get">
		<input type="hidden" name="page" value="wsam-payouts" />
		<?php $table->display(); ?>
	</form>
</div>
