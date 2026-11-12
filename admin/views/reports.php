<?php
/**
 * Reports view.
 *
 * @package WSAM
 * @var WSAM_Reports $reports
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only report filters.
$date_from = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '';
$date_to   = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '';
// phpcs:enable

$referral = new WSAM_Referral();
?>
<div class="wrap wsam-wrap">
	<h1><?php esc_html_e( 'Reports', 'woocommerce-smart-affiliate-manager' ); ?></h1>

	<form method="get" class="wsam-report-filters">
		<input type="hidden" name="page" value="wsam-reports" />
		<label><?php esc_html_e( 'From', 'woocommerce-smart-affiliate-manager' ); ?> <input type="date" name="date_from" value="<?php echo esc_attr( $date_from ); ?>" /></label>
		<label><?php esc_html_e( 'To', 'woocommerce-smart-affiliate-manager' ); ?> <input type="date" name="date_to" value="<?php echo esc_attr( $date_to ); ?>" /></label>
		<button type="submit" class="button"><?php esc_html_e( 'Filter', 'woocommerce-smart-affiliate-manager' ); ?></button>
		<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'wsam_export' => 'referrals', 'date_from' => $date_from, 'date_to' => $date_to ), admin_url( 'admin.php?page=wsam-reports' ) ), 'wsam_export' ) ); ?>"><?php esc_html_e( 'Export Commission CSV', 'woocommerce-smart-affiliate-manager' ); ?></a>
	</form>

	<div class="wsam-cards">
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Clicks', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo esc_html( $reports->count_clicks( 0, $date_from, $date_to ) ); ?></span></div>
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Referrals', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo esc_html( count( $referral->query( array( 'date_from' => $date_from, 'date_to' => $date_to, 'per_page' => 100000 ) ) ) ); ?></span></div>
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Conversion Rate', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo esc_html( $reports->conversion_rate() ); ?>%</span></div>
	</div>

	<h2><?php esc_html_e( 'Affiliate Performance', 'woocommerce-smart-affiliate-manager' ); ?></h2>
	<table class="widefat striped">
		<thead><tr><th><?php esc_html_e( 'Affiliate', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Customers (Name / Phone)', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Approved + Paid Earnings', 'woocommerce-smart-affiliate-manager' ); ?></th></tr></thead>
		<tbody>
		<?php
		$tops      = $reports->top_affiliates( 20 );
		$customers = $tops ? $reports->affiliate_customers( wp_list_pluck( $tops, 'id' ) ) : array();
		?>
		<?php if ( $tops ) : ?>
			<?php foreach ( $tops as $a ) : ?>
				<tr>
					<td><?php echo WSAM_Affiliate::admin_label( $a ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in admin_label(). ?></td>
					<td class="wsam-customers-cell">
						<?php
						$list = isset( $customers[ (int) $a->id ] ) ? $customers[ (int) $a->id ] : array();
						if ( ! $list ) :
							echo '&mdash;';
						else :
							$order_count = array_sum( wp_list_pluck( $list, 'orders' ) );
							?>
							<details class="wsam-customers">
								<summary>
									<?php
									printf(
										/* translators: 1: number of customers, 2: number of orders */
										esc_html__( '%1$s customers (%2$s orders)', 'woocommerce-smart-affiliate-manager' ),
										esc_html( number_format_i18n( count( $list ) ) ),
										esc_html( number_format_i18n( $order_count ) )
									);
									?>
								</summary>
								<table class="wsam-customers-table">
									<?php foreach ( $list as $c ) : ?>
										<tr>
											<td><?php echo esc_html( $c['name'] ); ?></td>
											<td><?php echo '' !== $c['phone'] ? esc_html( $c['phone'] ) : '&mdash;'; ?></td>
											<td class="wsam-customers-orders">
												<?php
												/* translators: %s: number of orders */
												echo esc_html( sprintf( _n( '%s order', '%s orders', $c['orders'], 'woocommerce-smart-affiliate-manager' ), number_format_i18n( $c['orders'] ) ) );
												?>
											</td>
										</tr>
									<?php endforeach; ?>
								</table>
							</details>
						<?php endif; ?>
					</td>
					<td><?php echo wp_kses_post( wc_price( (float) $a->total ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		<?php else : ?>
			<tr><td colspan="3"><?php esc_html_e( 'No data.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
		<?php endif; ?>
		</tbody>
	</table>

	<h2><?php esc_html_e( 'Link Performance', 'woocommerce-smart-affiliate-manager' ); ?></h2>
	<table class="widefat striped">
		<thead><tr><th><?php esc_html_e( 'Affiliate', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Slug', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Type', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Clicks', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Conversions', 'woocommerce-smart-affiliate-manager' ); ?></th></tr></thead>
		<tbody>
		<?php $links = $reports->top_links( 20 ); ?>
		<?php if ( $links ) : ?>
			<?php foreach ( $links as $l ) : ?>
				<tr><td><?php echo WSAM_Affiliate::admin_label( ( new WSAM_Affiliate() )->get( $l->affiliate_id ), (int) $l->affiliate_id ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in admin_label(). ?></td><td><?php echo esc_html( $l->link_slug ); ?></td><td><?php echo esc_html( ucfirst( $l->link_type ) ); ?></td><td><?php echo (int) $l->clicks_count; ?></td><td><?php echo (int) $l->conversions_count; ?></td></tr>
			<?php endforeach; ?>
		<?php else : ?>
			<tr><td colspan="5"><?php esc_html_e( 'No data.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
		<?php endif; ?>
		</tbody>
	</table>
</div>
