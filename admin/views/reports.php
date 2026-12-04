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
$sel_aff   = isset( $_GET['affiliate_id'] ) ? absint( wp_unslash( $_GET['affiliate_id'] ) ) : 0;
// phpcs:enable

$referral    = new WSAM_Referral();
$aff_options = $reports->affiliate_options();
?>
<div class="wrap wsam-wrap">
	<h1><?php esc_html_e( 'Reports', 'woocommerce-smart-affiliate-manager' ); ?></h1>

	<form method="get" class="wsam-report-filters">
		<input type="hidden" name="page" value="wsam-reports" />
		<label><?php esc_html_e( 'From', 'woocommerce-smart-affiliate-manager' ); ?> <input type="date" name="date_from" value="<?php echo esc_attr( $date_from ); ?>" /></label>
		<label><?php esc_html_e( 'To', 'woocommerce-smart-affiliate-manager' ); ?> <input type="date" name="date_to" value="<?php echo esc_attr( $date_to ); ?>" /></label>
		<label><?php esc_html_e( 'Affiliate', 'woocommerce-smart-affiliate-manager' ); ?>
			<select name="affiliate_id">
				<option value="0"><?php esc_html_e( 'All affiliates', 'woocommerce-smart-affiliate-manager' ); ?></option>
				<?php foreach ( $aff_options as $aff_opt_id => $aff_opt_label ) : ?>
					<option value="<?php echo (int) $aff_opt_id; ?>" <?php selected( $sel_aff, $aff_opt_id ); ?>><?php echo esc_html( $aff_opt_label ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<button type="submit" class="button"><?php esc_html_e( 'Filter', 'woocommerce-smart-affiliate-manager' ); ?></button>
		<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'wsam_export' => 'referrals', 'date_from' => $date_from, 'date_to' => $date_to, 'affiliate_id' => $sel_aff ), admin_url( 'admin.php?page=wsam-reports' ) ), 'wsam_export' ) ); ?>"><?php echo esc_html( $sel_aff ? __( 'Export Commission CSV (this affiliate)', 'woocommerce-smart-affiliate-manager' ) : __( 'Export Commission CSV', 'woocommerce-smart-affiliate-manager' ) ); ?></a>
	</form>

	<div class="wsam-cards">
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Clicks', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo esc_html( $reports->count_clicks( $sel_aff, $date_from, $date_to ) ); ?></span></div>
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Referrals', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo esc_html( count( $referral->query( array( 'affiliate_id' => $sel_aff, 'date_from' => $date_from, 'date_to' => $date_to, 'per_page' => 100000 ) ) ) ); ?></span></div>
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Total Sales', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo wp_kses_post( wc_price( $reports->total_sales( $date_from, $date_to, $sel_aff ) ) ); ?></span><span class="description"><?php esc_html_e( 'Referred orders, excl. shipping and cancelled/refunded', 'woocommerce-smart-affiliate-manager' ); ?></span></div>
		<div class="wsam-card"><span class="wsam-card-label"><?php esc_html_e( 'Conversion Rate', 'woocommerce-smart-affiliate-manager' ); ?></span><span class="wsam-card-value"><?php echo esc_html( $reports->conversion_rate( $sel_aff ) ); ?>%</span></div>
	</div>

	<h2><?php esc_html_e( 'Affiliate Performance', 'woocommerce-smart-affiliate-manager' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Commission is calculated on the product amount only. Shipping is shown separately and is never included in commission.', 'woocommerce-smart-affiliate-manager' ); ?></p>
	<form method="post" id="wsam-affiliate-export" action="<?php echo esc_url( admin_url( 'admin.php?page=wsam-reports' ) ); ?>">
	<?php wp_nonce_field( 'wsam_export' ); ?>
	<input type="hidden" name="wsam_export_selected" value="1" />
	<input type="hidden" name="date_from" value="<?php echo esc_attr( $date_from ); ?>" />
	<input type="hidden" name="date_to" value="<?php echo esc_attr( $date_to ); ?>" />
	<p>
		<button type="submit" class="button button-primary" id="wsam-export-selected" disabled><?php esc_html_e( 'Export selected to CSV', 'woocommerce-smart-affiliate-manager' ); ?></button>
		<span class="description wsam-selected-count" id="wsam-selected-count"><?php esc_html_e( 'Tick the affiliates you want. Their bank details are put at the top of the file.', 'woocommerce-smart-affiliate-manager' ); ?></span>
	</p>
	<table class="widefat striped">
		<thead><tr>
			<td class="check-column"><input type="checkbox" id="wsam-aff-check-all" aria-label="<?php esc_attr_e( 'Select all affiliates', 'woocommerce-smart-affiliate-manager' ); ?>" /></td>
			<th><?php esc_html_e( 'Affiliate', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Customers / Orders', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Order Sub-total (excl. shipping)', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Shipping', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Approved + Paid Earnings', 'woocommerce-smart-affiliate-manager' ); ?></th>
		</tr></thead>
		<tbody>
		<?php
		$tops      = $reports->top_affiliates( 20, $sel_aff );
		$customers = $tops ? $reports->affiliate_customers( wp_list_pluck( $tops, 'id' ) ) : array();
		?>
		<?php if ( $tops ) : ?>
			<?php foreach ( $tops as $a ) : ?>
				<?php
				$list           = isset( $customers[ (int) $a->id ] ) ? $customers[ (int) $a->id ] : array();
				$sum_subtotal   = 0.0;
				$sum_shipping   = 0.0;
				foreach ( $list as $c ) {
					foreach ( $c['order_rows'] as $o ) {
						$sum_subtotal += $o['subtotal'];
						$sum_shipping += $o['shipping'];
					}
				}
				?>
				<tr>
					<th scope="row" class="check-column"><input type="checkbox" class="wsam-aff-check" name="affiliate_ids[]" value="<?php echo (int) $a->id; ?>" aria-label="<?php esc_attr_e( 'Select this affiliate', 'woocommerce-smart-affiliate-manager' ); ?>" /></th>
					<td><?php echo WSAM_Affiliate::admin_label( $a ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in admin_label(). ?></td>
					<td class="wsam-customers-cell">
						<?php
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
									<thead>
										<tr>
											<th><?php esc_html_e( 'Customer', 'woocommerce-smart-affiliate-manager' ); ?></th>
											<th><?php esc_html_e( 'Phone', 'woocommerce-smart-affiliate-manager' ); ?></th>
											<th><?php esc_html_e( 'Order', 'woocommerce-smart-affiliate-manager' ); ?></th>
											<th><?php esc_html_e( 'Sub-total', 'woocommerce-smart-affiliate-manager' ); ?></th>
											<th><?php esc_html_e( 'Shipping', 'woocommerce-smart-affiliate-manager' ); ?></th>
											<th><?php esc_html_e( 'Commission', 'woocommerce-smart-affiliate-manager' ); ?></th>
										</tr>
									</thead>
									<?php foreach ( $list as $c ) : ?>
										<?php foreach ( $c['order_rows'] as $o ) : ?>
											<?php $order_url = WSAM_Reports::order_edit_url( $o['order_id'] ); ?>
											<tr>
												<td><?php echo esc_html( $c['name'] ); ?></td>
												<td><?php echo '' !== $c['phone'] ? esc_html( $c['phone'] ) : '&mdash;'; ?></td>
												<td class="wsam-customers-orders">
													<?php if ( '' !== $order_url ) : ?>
														<a href="<?php echo esc_url( $order_url ); ?>" target="_blank" rel="noopener">#<?php echo (int) $o['order_id']; ?></a>
													<?php else : ?>
														&mdash;
													<?php endif; ?>
												</td>
												<td><?php echo wp_kses_post( wc_price( $o['subtotal'] ) ); ?></td>
												<td><?php echo wp_kses_post( wc_price( $o['shipping'] ) ); ?></td>
												<td><?php echo wp_kses_post( wc_price( $o['commission'] ) ); ?></td>
											</tr>
										<?php endforeach; ?>
									<?php endforeach; ?>
								</table>
							</details>
						<?php endif; ?>
					</td>
					<td><?php echo wp_kses_post( wc_price( $sum_subtotal ) ); ?></td>
					<td><?php echo wp_kses_post( wc_price( $sum_shipping ) ); ?></td>
					<td><?php echo wp_kses_post( wc_price( (float) $a->total ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		<?php else : ?>
			<tr><td colspan="6"><?php esc_html_e( 'No data.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
		<?php endif; ?>
		</tbody>
	</table>
	</form>

	<h2><?php esc_html_e( 'Link Performance', 'woocommerce-smart-affiliate-manager' ); ?></h2>
	<table class="widefat striped">
		<thead><tr><th><?php esc_html_e( 'Affiliate', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Slug', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Type', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Clicks', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Conversions', 'woocommerce-smart-affiliate-manager' ); ?></th></tr></thead>
		<tbody>
		<?php $links = $reports->top_links( 20, $sel_aff ); ?>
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
