<?php
/**
 * My Account → Store Credit endpoint.
 *
 * @package WSAM
 * @var WSAM_Credit $module
 * @var int         $user_id
 * @var float       $balance
 * @var float       $pending
 * @var string      $expiry
 * @var array       $rows
 * @var array       $labels
 * @var array       $lots
 * @var int         $page
 * @var int         $pages
 * @var int         $total
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wsam_can_spend = $module->redeem_enabled();
$wsam_now       = current_time( 'mysql' );
?>
<div class="wsam-credit-account">

	<div class="wsam-credit-summary">
		<div class="wsam-credit-summary-main">
			<span class="wsam-credit-summary-label"><?php esc_html_e( 'Available to spend', 'woocommerce-smart-affiliate-manager' ); ?></span>
			<span class="wsam-credit-summary-amount"><?php echo wp_kses_post( WSAM_Points::price( $balance ) ); ?></span>
		</div>
		<?php if ( $pending > 0 ) : ?>
			<div class="wsam-credit-summary-side">
				<span class="wsam-credit-summary-label"><?php esc_html_e( 'Still clearing', 'woocommerce-smart-affiliate-manager' ); ?></span>
				<span class="wsam-credit-summary-sub"><?php echo wp_kses_post( WSAM_Points::price( $pending ) ); ?></span>
			</div>
		<?php endif; ?>
		<?php if ( $expiry ) : ?>
			<div class="wsam-credit-summary-side">
				<span class="wsam-credit-summary-label"><?php esc_html_e( 'Earliest expiry', 'woocommerce-smart-affiliate-manager' ); ?></span>
				<span class="wsam-credit-summary-sub"><?php echo esc_html( mysql2date( get_option( 'date_format' ), $expiry ) ); ?></span>
			</div>
		<?php endif; ?>
	</div>

	<?php if ( $balance > 0 && $wsam_can_spend ) : ?>
		<p>
			<?php if ( $module->auto_apply() ) : ?>
				<?php esc_html_e( 'Your credit comes off your next order automatically — you will see it in the totals at the cart and checkout. If it is more than the order is worth, only what is needed is used and the rest stays here.', 'woocommerce-smart-affiliate-manager' ); ?>
			<?php else : ?>
				<?php esc_html_e( 'Your credit is applied at the cart or checkout — look for the row under the order total and choose "Apply to this order". You can use part of it and keep the rest for next time.', 'woocommerce-smart-affiliate-manager' ); ?>
			<?php endif; ?>
		</p>
		<p>
			<a class="button" href="<?php echo esc_url( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ) ); ?>">
				<?php esc_html_e( 'Start shopping', 'woocommerce-smart-affiliate-manager' ); ?>
			</a>
		</p>
		<?php if ( $module->auto_apply() ) : ?>
			<form method="post" class="wsam-credit-pref">
				<?php wp_nonce_field( 'wsam_credit_pref', 'wsam_credit_pref_nonce' ); ?>
				<label>
					<input type="checkbox" name="wsam_credit_auto" value="1" <?php checked( ! $module->has_opted_out( $user_id ) ); ?> />
					<?php esc_html_e( 'Use my credit automatically on my next order', 'woocommerce-smart-affiliate-manager' ); ?>
				</label>
				<button type="submit" class="button"><?php esc_html_e( 'Save preference', 'woocommerce-smart-affiliate-manager' ); ?></button>
			</form>
		<?php endif; ?>

	<?php elseif ( $balance > 0 ) : ?>
		<p><?php esc_html_e( 'Your balance is on record. Spending credit at checkout is currently switched off — please contact us to use it.', 'woocommerce-smart-affiliate-manager' ); ?></p>
	<?php elseif ( $pending > 0 ) : ?>
		<p><?php esc_html_e( 'Your reward is clearing. Once the order it came from has settled, the amount above becomes available to spend at checkout.', 'woocommerce-smart-affiliate-manager' ); ?></p>
	<?php else : ?>
		<p><?php esc_html_e( 'You have no credit yet. Share a product you like — when someone buys through your link, your reward is added here.', 'woocommerce-smart-affiliate-manager' ); ?></p>
	<?php endif; ?>

	<h3><?php esc_html_e( 'History', 'woocommerce-smart-affiliate-manager' ); ?></h3>

	<?php if ( ! empty( $rows ) ) : ?>
		<table class="woocommerce-orders-table shop_table shop_table_responsive wsam-credit-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Date', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Activity', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Amount', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Unspent', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Status', 'woocommerce-smart-affiliate-manager' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $rows as $row ) : ?>
				<?php
				$is_lot = in_array( $row->entry_type, $lots, true );
				// A lot past its expiry is spent as far as the customer is
				// concerned, even if the nightly write-off has not run yet.
				$lapsed   = $is_lot && $row->expires_at && $row->expires_at <= $wsam_now;
				$clearing = $is_lot && ! $lapsed && $row->available_at && $row->available_at > $wsam_now;
				?>
				<tr>
					<td data-title="<?php esc_attr_e( 'Date', 'woocommerce-smart-affiliate-manager' ); ?>">
						<?php echo esc_html( mysql2date( get_option( 'date_format' ), $row->created_at ) ); ?>
					</td>
					<td data-title="<?php esc_attr_e( 'Activity', 'woocommerce-smart-affiliate-manager' ); ?>">
						<span class="wsam-credit-tag wsam-credit-type-<?php echo esc_attr( $row->entry_type ); ?>">
							<?php echo esc_html( isset( $labels[ $row->entry_type ] ) ? $labels[ $row->entry_type ] : $row->entry_type ); ?>
						</span>
						<?php if ( $row->note ) : ?>
							<br><small><?php echo esc_html( $row->note ); ?></small>
						<?php endif; ?>
					</td>
					<td data-title="<?php esc_attr_e( 'Amount', 'woocommerce-smart-affiliate-manager' ); ?>">
						<?php echo wp_kses_post( ( $is_lot ? '+ ' : '&minus; ' ) . WSAM_Points::price( (float) $row->amount ) ); ?>
					</td>
					<td data-title="<?php esc_attr_e( 'Unspent', 'woocommerce-smart-affiliate-manager' ); ?>">
						<?php echo ( $is_lot && ! $lapsed ) ? wp_kses_post( WSAM_Points::price( (float) $row->remaining ) ) : '&mdash;'; ?>
					</td>
					<td data-title="<?php esc_attr_e( 'Status', 'woocommerce-smart-affiliate-manager' ); ?>">
						<?php
						if ( $lapsed ) {
							esc_html_e( 'Expired', 'woocommerce-smart-affiliate-manager' );
						} elseif ( $clearing ) {
							printf(
								/* translators: %s: date the credit becomes spendable. */
								esc_html__( 'Clearing until %s', 'woocommerce-smart-affiliate-manager' ),
								esc_html( mysql2date( get_option( 'date_format' ), $row->available_at ) )
							);
						} elseif ( $is_lot && 'expired' === $row->status ) {
							esc_html_e( 'Expired', 'woocommerce-smart-affiliate-manager' );
						} elseif ( $is_lot && 'reversed' === $row->status ) {
							esc_html_e( 'Reversed', 'woocommerce-smart-affiliate-manager' );
						} elseif ( $is_lot && 'spent' === $row->status ) {
							esc_html_e( 'Fully used', 'woocommerce-smart-affiliate-manager' );
						} elseif ( $is_lot && $row->expires_at ) {
							printf(
								/* translators: %s: expiry date. */
								esc_html__( 'Use before %s', 'woocommerce-smart-affiliate-manager' ),
								esc_html( mysql2date( get_option( 'date_format' ), $row->expires_at ) )
							);
						} else {
							echo '&mdash;';
						}
						?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $pages > 1 ) : ?>
			<div class="woocommerce-pagination wsam-credit-pagination">
				<?php if ( $page > 1 ) : ?>
					<a class="button" href="<?php echo esc_url( wc_get_endpoint_url( 'store-credit', $page - 1, wc_get_page_permalink( 'myaccount' ) ) ); ?>">
						<?php esc_html_e( 'Previous', 'woocommerce-smart-affiliate-manager' ); ?>
					</a>
				<?php endif; ?>
				<span class="wsam-credit-pageinfo">
					<?php
					printf(
						/* translators: 1: current page, 2: total pages, 3: total entries. */
						esc_html__( 'Page %1$d of %2$d (%3$d entries)', 'woocommerce-smart-affiliate-manager' ),
						(int) $page,
						(int) $pages,
						(int) $total
					);
					?>
				</span>
				<?php if ( $page < $pages ) : ?>
					<a class="button" href="<?php echo esc_url( wc_get_endpoint_url( 'store-credit', $page + 1, wc_get_page_permalink( 'myaccount' ) ) ); ?>">
						<?php esc_html_e( 'Next', 'woocommerce-smart-affiliate-manager' ); ?>
					</a>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	<?php else : ?>
		<p><?php esc_html_e( 'Nothing here yet.', 'woocommerce-smart-affiliate-manager' ); ?></p>
	<?php endif; ?>
</div>
