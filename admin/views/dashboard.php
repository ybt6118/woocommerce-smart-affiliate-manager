<?php
/**
 * Dashboard view.
 *
 * @package WSAM
 * @var array $stats
 * @var array $top_affiliates
 * @var array $top_links
 * @var array $recent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap wsam-wrap">
	<h1><?php esc_html_e( 'Smart Affiliate Dashboard', 'woocommerce-smart-affiliate-manager' ); ?></h1>

	<div class="wsam-cards">
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Total Affiliates', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo esc_html( $stats['total_affiliates'] ); ?></span></div>
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Pending Affiliates', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo esc_html( $stats['pending_affiliates'] ); ?></span></div>
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Total Clicks', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo esc_html( $stats['total_clicks'] ); ?></span></div>
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Total Referrals', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo esc_html( $stats['total_referrals'] ); ?></span></div>
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Conversion Rate', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo esc_html( $stats['conversion_rate'] ); ?>%</span></div>
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Processing Commission', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo wp_kses_post( wc_price( $stats['pending_commission'] ) ); ?></span></div>
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Completed Commission', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo wp_kses_post( wc_price( $stats['approved_commission'] ) ); ?></span></div>
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Paid Commission', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo wp_kses_post( wc_price( $stats['paid_commission'] ) ); ?></span></div>
	</div>

	<div class="wsam-columns">
		<div class="wsam-col">
			<h2><?php esc_html_e( 'Top Affiliates', 'woocommerce-smart-affiliate-manager' ); ?></h2>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Affiliate', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Earnings', 'woocommerce-smart-affiliate-manager' ); ?></th></tr></thead>
				<tbody>
				<?php if ( $top_affiliates ) : ?>
					<?php foreach ( $top_affiliates as $a ) : ?>
						<tr><td><?php echo WSAM_Affiliate::admin_label( $a ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in admin_label(). ?></td><td><?php echo wp_kses_post( wc_price( (float) $a->total ) ); ?></td></tr>
					<?php endforeach; ?>
				<?php else : ?>
					<tr><td colspan="2"><?php esc_html_e( 'No data yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
				<?php endif; ?>
				</tbody>
			</table>
		</div>

		<div class="wsam-col">
			<h2><?php esc_html_e( 'Top Links', 'woocommerce-smart-affiliate-manager' ); ?></h2>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Slug', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Clicks', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Conv.', 'woocommerce-smart-affiliate-manager' ); ?></th></tr></thead>
				<tbody>
				<?php if ( $top_links ) : ?>
					<?php foreach ( $top_links as $l ) : ?>
						<tr><td><?php echo esc_html( $l->link_slug ); ?></td><td><?php echo (int) $l->clicks_count; ?></td><td><?php echo (int) $l->conversions_count; ?></td></tr>
					<?php endforeach; ?>
				<?php else : ?>
					<tr><td colspan="3"><?php esc_html_e( 'No data yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
				<?php endif; ?>
				</tbody>
			</table>
		</div>
	</div>

	<h2><?php esc_html_e( 'Recent Referrals', 'woocommerce-smart-affiliate-manager' ); ?></h2>
	<table class="widefat striped">
		<thead><tr><th><?php esc_html_e( 'ID', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Order', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Commission', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Status', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Date', 'woocommerce-smart-affiliate-manager' ); ?></th></tr></thead>
		<tbody>
		<?php if ( $recent ) : ?>
			<?php foreach ( $recent as $r ) : ?>
				<tr>
					<td>#<?php echo (int) $r->id; ?></td>
					<td>#<?php echo (int) $r->order_id; ?></td>
					<td><?php echo wp_kses_post( wc_price( (float) $r->commission_amount ) ); ?></td>
					<td><?php echo esc_html( WSAM_Referral::status_label( $r ) ); ?></td>
					<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $r->created_at ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		<?php else : ?>
			<tr><td colspan="5"><?php esc_html_e( 'No referrals yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
		<?php endif; ?>
		</tbody>
	</table>
</div>
