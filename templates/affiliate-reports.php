<?php
/**
 * Affiliate reports template (referrals + payouts).
 *
 * @package WSAM
 * @var object $affiliate
 * @var array  $referrals
 * @var array  $payouts
 * @var array  $referrals_pager
 * @var array  $payouts_pager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wsam-portal wsam-reports">
	<h3><?php esc_html_e( 'Your Referrals', 'woocommerce-smart-affiliate-manager' ); ?></h3>
	<p><small><?php esc_html_e( 'Commission is calculated on the product amount only. Shipping is shown separately and is not included in your commission.', 'woocommerce-smart-affiliate-manager' ); ?></small></p>
	<table class="wsam-table">
		<thead><tr>
			<th><?php esc_html_e( 'Order', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Order Sub-total (excl. shipping)', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Shipping', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Commission', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Status', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Date', 'woocommerce-smart-affiliate-manager' ); ?></th>
		</tr></thead>
		<tbody>
		<?php if ( $referrals ) : ?>
			<?php foreach ( $referrals as $r ) : ?>
				<?php $wsam_amounts = WSAM_Reports::order_amounts( $r->order_id, (float) $r->order_total ); ?>
				<tr>
					<td data-label="<?php esc_attr_e( 'Order', 'woocommerce-smart-affiliate-manager' ); ?>">#<?php echo (int) $r->order_id; ?></td>
					<td data-label="<?php esc_attr_e( 'Order Sub-total (excl. shipping)', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo wp_kses_post( wc_price( $wsam_amounts['subtotal'] ) ); ?></td>
					<td data-label="<?php esc_attr_e( 'Shipping', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo wp_kses_post( wc_price( $wsam_amounts['shipping'] ) ); ?></td>
					<td data-label="<?php esc_attr_e( 'Commission', 'woocommerce-smart-affiliate-manager' ); ?>"><div class="wsam-cell-value"><?php echo wp_kses_post( wc_price( (float) $r->commission_amount ) ); ?>
						<?php $wsam_note = WSAM_Referral::commission_note( $r, 'portal' ); ?>
						<?php if ( '' !== $wsam_note ) : ?>
							<br><small><?php echo esc_html( $wsam_note ); ?></small>
						<?php endif; ?>
					</div></td>
					<td data-label="<?php esc_attr_e( 'Status', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo esc_html( WSAM_Referral::status_label( $r ) ); ?></td>
					<td data-label="<?php esc_attr_e( 'Date', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo esc_html( mysql2date( get_option( 'date_format' ), $r->created_at ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		<?php else : ?>
			<tr><td colspan="6" class="wsam-empty-cell"><?php esc_html_e( 'No referrals yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
		<?php endif; ?>
		</tbody>
	</table>
	<?php
	$wsam_pager = $referrals_pager;
	include WSAM_PLUGIN_DIR . 'templates/pager.php';
	?>

	<h3><?php esc_html_e( 'Payout History', 'woocommerce-smart-affiliate-manager' ); ?></h3>
	<table class="wsam-table">
		<thead><tr>
			<th><?php esc_html_e( 'Amount', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Method', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Status', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Date', 'woocommerce-smart-affiliate-manager' ); ?></th>
		</tr></thead>
		<tbody>
		<?php if ( $payouts ) : ?>
			<?php foreach ( $payouts as $p ) : ?>
				<tr>
					<td data-label="<?php esc_attr_e( 'Amount', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo wp_kses_post( wc_price( (float) $p->payout_amount ) ); ?></td>
					<td data-label="<?php esc_attr_e( 'Method', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo esc_html( ucwords( str_replace( '_', ' ', $p->payout_method ) ) ); ?></td>
					<td data-label="<?php esc_attr_e( 'Status', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo esc_html( ucfirst( $p->payout_status ) ); ?></td>
					<td data-label="<?php esc_attr_e( 'Date', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo esc_html( mysql2date( get_option( 'date_format' ), $p->created_at ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		<?php else : ?>
			<tr><td colspan="4" class="wsam-empty-cell"><?php esc_html_e( 'No payouts yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
		<?php endif; ?>
		</tbody>
	</table>
	<?php
	$wsam_pager = $payouts_pager;
	include WSAM_PLUGIN_DIR . 'templates/pager.php';
	?>
</div>
