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
$filters     = WSAM_Payouts_List_Table::current_filters();
$export_args = array_filter(
	array(
		'date_from'    => $filters['date_from'],
		'date_to'      => $filters['date_to'],
		'status'       => $filters['status'],
		'affiliate_id' => $filters['affiliate_id'],
	)
);
$export_url  = wp_nonce_url( add_query_arg( array_merge( array( 'wsam_export' => 'payouts' ), $export_args ), admin_url( 'admin.php?page=wsam-payouts' ) ), 'wsam_export' );
$xlsx_url    = wp_nonce_url( add_query_arg( array_merge( array( 'wsam_export' => 'payouts_xlsx' ), $export_args ), admin_url( 'admin.php?page=wsam-payouts' ) ), 'wsam_export' );

/**
 * Email for an affiliate (account email, else payout email).
 *
 * @param object $a Affiliate row.
 * @return string
 */
$wsam_affiliate_email = function ( $a ) {
	$user = ! empty( $a->user_id ) ? get_userdata( (int) $a->user_id ) : false;
	if ( $user && $user->user_email ) {
		return $user->user_email;
	}
	return (string) $a->payment_email;
};
?>
<div class="wrap wsam-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Payouts', 'woocommerce-smart-affiliate-manager' ); ?></h1>
	<a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action"><?php esc_html_e( 'Export CSV', 'woocommerce-smart-affiliate-manager' ); ?></a>
	<a href="<?php echo esc_url( $xlsx_url ); ?>" class="page-title-action"><?php esc_html_e( 'Export Excel', 'woocommerce-smart-affiliate-manager' ); ?></a>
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
					<?php $wsam_email = $wsam_affiliate_email( $a ); ?>
					<option value="<?php echo (int) $a->id; ?>"><?php echo esc_html( $a->affiliate_code . ( '' !== $wsam_email ? ' — ' . $wsam_email : '' ) ); ?></option>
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

	<form method="get" class="wsam-report-filters">
		<input type="hidden" name="page" value="wsam-payouts" />
		<?php if ( $filters['affiliate_id'] ) : ?>
			<input type="hidden" name="filter_affiliate" value="<?php echo (int) $filters['affiliate_id']; ?>" />
		<?php endif; ?>
		<label><?php esc_html_e( 'From', 'woocommerce-smart-affiliate-manager' ); ?> <input type="date" name="date_from" value="<?php echo esc_attr( $filters['date_from'] ); ?>" /></label>
		<label><?php esc_html_e( 'To', 'woocommerce-smart-affiliate-manager' ); ?> <input type="date" name="date_to" value="<?php echo esc_attr( $filters['date_to'] ); ?>" /></label>
		<label><?php esc_html_e( 'Status', 'woocommerce-smart-affiliate-manager' ); ?>
			<select name="status">
				<option value=""><?php esc_html_e( 'All statuses', 'woocommerce-smart-affiliate-manager' ); ?></option>
				<?php foreach ( WSAM_Payout::statuses() as $wsam_status ) : ?>
					<option value="<?php echo esc_attr( $wsam_status ); ?>" <?php selected( $filters['status'], $wsam_status ); ?>><?php echo esc_html( ucfirst( $wsam_status ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<button type="submit" class="button"><?php esc_html_e( 'Filter', 'woocommerce-smart-affiliate-manager' ); ?></button>
		<?php if ( array_filter( $filters ) ) : ?>
			<a class="button-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wsam-payouts' ) ); ?>"><?php esc_html_e( 'Clear filters', 'woocommerce-smart-affiliate-manager' ); ?></a>
		<?php endif; ?>
	</form>

	<form method="post">
		<?php $table->display(); ?>
	</form>
</div>
