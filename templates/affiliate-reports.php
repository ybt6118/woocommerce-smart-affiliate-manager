<?php
/**
 * Affiliate reports template (referrals + payouts).
 *
 * @package WSAM
 * @var object $affiliate
 * @var array  $referrals
 * @var array  $payouts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wsam-portal wsam-reports">
	<h3><?php esc_html_e( 'Your Referrals', 'woocommerce-smart-affiliate-manager' ); ?></h3>
	<table class="wsam-table">
		<thead><tr>
			<th><?php esc_html_e( 'Order', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Order Amount', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Commission', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Status', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Date', 'woocommerce-smart-affiliate-manager' ); ?></th>
		</tr></thead>
		<tbody>
		<?php if ( $referrals ) : ?>
			<?php foreach ( $referrals as $r ) : ?>
				<tr>
					<td>#<?php echo (int) $r->order_id; ?></td>
					<td><?php echo wp_kses_post( wc_price( (float) $r->order_total ) ); ?></td>
					<td><?php echo wp_kses_post( wc_price( (float) $r->commission_amount ) ); ?>
						<?php if ( WSAM_Upline::is_upline_referral( $r ) ) : ?>
							<?php $wsam_seller = ( new WSAM_Upline() )->seller_for( $r ); ?>
							<br><small><?php
							echo $wsam_seller
								/* translators: %s: team member name. */
								? esc_html( sprintf( __( 'Team commission — sale by %s', 'woocommerce-smart-affiliate-manager' ), WSAM_Upline::display_name( $wsam_seller ) ) )
								: esc_html__( 'Team commission', 'woocommerce-smart-affiliate-manager' );
							?></small>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( ucfirst( $r->status ) ); ?></td>
					<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $r->created_at ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		<?php else : ?>
			<tr><td colspan="5"><?php esc_html_e( 'No referrals yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
		<?php endif; ?>
		</tbody>
	</table>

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
					<td><?php echo wp_kses_post( wc_price( (float) $p->payout_amount ) ); ?></td>
					<td><?php echo esc_html( ucwords( str_replace( '_', ' ', $p->payout_method ) ) ); ?></td>
					<td><?php echo esc_html( ucfirst( $p->payout_status ) ); ?></td>
					<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $p->created_at ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		<?php else : ?>
			<tr><td colspan="4"><?php esc_html_e( 'No payouts yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
		<?php endif; ?>
		</tbody>
	</table>
</div>
