<?php
/**
 * Store Credit admin report.
 *
 * @package WSAM
 * @var WSAM_Credit   $module
 * @var WSAM_Settings $settings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wsam_totals    = $module->totals();
$wsam_customers = $module->per_customer( 100 );
$wsam_ledger    = $module->ledger( array( 'per_page' => 40 ) );
$wsam_held      = $module->held_referrals( 50 );
$wsam_labels    = WSAM_Credit::entry_labels();
$wsam_lots      = WSAM_Credit::lot_types();

$wsam_added   = $wsam_totals['rewards'] + $wsam_totals['restored'] + $wsam_totals['manual_add'];
$wsam_removed = $wsam_totals['redeemed'] + $wsam_totals['reversed'] + $wsam_totals['expired'] + $wsam_totals['deducted'] + $wsam_totals['transferred'];

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flash.
$wsam_flash = isset( $_GET['wsam_credit'] ) ? sanitize_key( wp_unslash( $_GET['wsam_credit'] ) ) : '';
$wsam_notices = array(
	'added'    => __( 'Credit added.', 'woocommerce-smart-affiliate-manager' ),
	'deducted' => __( 'Credit deducted.', 'woocommerce-smart-affiliate-manager' ),
	'partial'  => __( 'Credit deducted, but the balance was smaller than the amount you entered — only what was available has been removed.', 'woocommerce-smart-affiliate-manager' ),
	'released' => __( 'Reward released to the customer.', 'woocommerce-smart-affiliate-manager' ),
	'rejected' => __( 'Referral rejected. No credit was granted.', 'woocommerce-smart-affiliate-manager' ),
	'notnew'   => __( 'That buyer has ordered here before, so no reward was granted — rewards are limited to first-time customers. The referral has been rejected.', 'woocommerce-smart-affiliate-manager' ),
);
?>
<div class="wrap wsam-wrap">
	<h1><?php esc_html_e( 'Store Credit', 'woocommerce-smart-affiliate-manager' ); ?></h1>

	<?php if ( isset( $wsam_notices[ $wsam_flash ] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $wsam_notices[ $wsam_flash ] ); ?></p></div>
	<?php elseif ( 'nobalance' === $wsam_flash ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Nothing was deducted — that customer has no credit left to take.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
	<?php elseif ( 'error' === $wsam_flash ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'That action could not be completed. Please check your input and try again.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
	<?php endif; ?>

	<?php if ( ! $module->rewards_enabled() ) : ?>
		<div class="notice notice-warning">
			<p>
				<?php esc_html_e( 'Sharers are currently rewarded in cash commission, not store credit.', 'woocommerce-smart-affiliate-manager' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsam-settings&tab=share-earn' ) ); ?>"><?php esc_html_e( 'Change this in Settings', 'woocommerce-smart-affiliate-manager' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<p class="description" style="max-width:860px;">
		<?php
		if ( $module->hold_days() > 0 ) {
			printf(
				/* translators: 1: hold days, 2: expiry days. */
				esc_html__( 'Credit is granted automatically when a referred order is completed, becomes spendable after %1$d day(s), and expires %2$d day(s) later.', 'woocommerce-smart-affiliate-manager' ),
				(int) $module->hold_days(),
				(int) $module->expiry_days()
			);
		} else {
			printf(
				/* translators: %d: expiry days. */
				esc_html__( 'Credit is granted and becomes spendable the moment a referred order is completed, and expires %d day(s) later.', 'woocommerce-smart-affiliate-manager' ),
				(int) $module->expiry_days()
			);
		}
		echo ' ';
		esc_html_e( 'It is drawn down when the customer spends it, always using the credit closest to expiry first. Every line below is a permanent ledger entry.', 'woocommerce-smart-affiliate-manager' );

		if ( $module->rewards_enabled() && $module->new_customers_only() ) {
			echo ' <strong>';
			esc_html_e( 'Rewards are limited to purchases by first-time customers.', 'woocommerce-smart-affiliate-manager' );
			echo '</strong>';
		}
		?>
	</p>

	<?php if ( $module->rewards_enabled() && $module->hold_days() > 0 ) : ?>
		<div class="notice notice-info inline">
			<p>
				<?php
				printf(
					/* translators: %d: hold days. */
					esc_html__( 'Rewards are held for %d day(s) before customers can spend them. Set "Hold new rewards for" to 0 in Settings to make them spendable the moment a referred order completes.', 'woocommerce-smart-affiliate-manager' ),
					(int) $module->hold_days()
				);
				?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsam-settings&tab=store-credit' ) ); ?>"><?php esc_html_e( 'Open Settings', 'woocommerce-smart-affiliate-manager' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $wsam_held ) ) : ?>
		<h2><?php esc_html_e( 'Waiting for your review', 'woocommerce-smart-affiliate-manager' ); ?></h2>
		<div class="notice notice-warning inline"><p>
			<?php esc_html_e( 'These referrals were flagged as possibly suspicious, so no credit was granted automatically. Release the reward if the sale looks genuine.', 'woocommerce-smart-affiliate-manager' ); ?>
		</p></div>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Date', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Sharer', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Order', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Reward', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Action', 'woocommerce-smart-affiliate-manager' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $wsam_held as $wsam_ref ) : ?>
				<?php
				$wsam_user  = ( $wsam_ref->affiliate && $wsam_ref->affiliate->user_id ) ? get_userdata( (int) $wsam_ref->affiliate->user_id ) : null;
				$wsam_order = $wsam_ref->order_id ? wc_get_order( (int) $wsam_ref->order_id ) : null;
				?>
				<tr>
					<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $wsam_ref->created_at ) ); ?></td>
					<td>
						<?php if ( $wsam_user ) : ?>
							<a href="<?php echo esc_url( get_edit_user_link( (int) $wsam_user->ID ) ); ?>"><?php echo esc_html( $wsam_user->display_name ); ?></a>
							<br><small><?php echo esc_html( $wsam_user->user_email ); ?></small>
						<?php else : ?>
							<?php echo esc_html( $wsam_ref->affiliate ? $wsam_ref->affiliate->affiliate_code : '—' ); ?>
						<?php endif; ?>
					</td>
					<td>
						<?php if ( $wsam_order ) : ?>
							<a href="<?php echo esc_url( (string) $wsam_order->get_edit_order_url() ); ?>">#<?php echo esc_html( $wsam_order->get_order_number() ); ?></a>
						<?php else : ?>
							&mdash;
						<?php endif; ?>
					</td>
					<td><?php echo wp_kses_post( WSAM_Points::price( (float) $wsam_ref->commission_amount ) ); ?></td>
					<td>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
							<input type="hidden" name="action" value="wsam_release_credit" />
							<input type="hidden" name="referral_id" value="<?php echo esc_attr( $wsam_ref->id ); ?>" />
							<?php wp_nonce_field( 'wsam_release_credit' ); ?>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Release reward', 'woocommerce-smart-affiliate-manager' ); ?></button>
							<button type="submit" name="reject" value="1" class="button"><?php esc_html_e( 'Reject', 'woocommerce-smart-affiliate-manager' ); ?></button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Credits granted — overall', 'woocommerce-smart-affiliate-manager' ); ?></h2>
	<table class="widefat striped" style="max-width:680px;">
		<tbody>
			<tr>
				<td><strong><?php esc_html_e( 'Share &amp; Earn rewards granted', 'woocommerce-smart-affiliate-manager' ); ?></strong></td>
				<td><strong><?php echo wp_kses_post( WSAM_Points::price( $wsam_totals['rewards'] ) ); ?></strong></td>
			</tr>
			<tr>
				<td><?php esc_html_e( 'Added by the store (manual)', 'woocommerce-smart-affiliate-manager' ); ?></td>
				<td><?php echo wp_kses_post( WSAM_Points::price( $wsam_totals['manual_add'] ) ); ?></td>
			</tr>
			<tr>
				<td><?php esc_html_e( 'Returned after refunds / failed payments', 'woocommerce-smart-affiliate-manager' ); ?></td>
				<td><?php echo wp_kses_post( WSAM_Points::price( $wsam_totals['restored'] ) ); ?></td>
			</tr>
			<tr style="background:#f6f7f7;">
				<td><?php esc_html_e( 'Total added', 'woocommerce-smart-affiliate-manager' ); ?></td>
				<td><?php echo wp_kses_post( WSAM_Points::price( $wsam_added ) ); ?></td>
			</tr>
			<tr>
				<td><?php esc_html_e( 'Spent by customers', 'woocommerce-smart-affiliate-manager' ); ?></td>
				<td>&minus; <?php echo wp_kses_post( WSAM_Points::price( $wsam_totals['redeemed'] ) ); ?></td>
			</tr>
			<tr>
				<td><?php esc_html_e( 'Reversed (refunded / cancelled referrals)', 'woocommerce-smart-affiliate-manager' ); ?></td>
				<td>&minus; <?php echo wp_kses_post( WSAM_Points::price( $wsam_totals['reversed'] ) ); ?></td>
			</tr>
			<tr>
				<td><?php esc_html_e( 'Expired unused', 'woocommerce-smart-affiliate-manager' ); ?></td>
				<td>&minus; <?php echo wp_kses_post( WSAM_Points::price( $wsam_totals['expired'] ) ); ?></td>
			</tr>
			<tr>
				<td><?php esc_html_e( 'Deducted by the store (manual)', 'woocommerce-smart-affiliate-manager' ); ?></td>
				<td>&minus; <?php echo wp_kses_post( WSAM_Points::price( $wsam_totals['deducted'] ) ); ?></td>
			</tr>
			<?php if ( $wsam_totals['transferred'] > 0 ) : ?>
			<tr>
				<td><?php esc_html_e( 'Moved to Smart Loyalty points', 'woocommerce-smart-affiliate-manager' ); ?></td>
				<td>&minus; <?php echo wp_kses_post( WSAM_Points::price( $wsam_totals['transferred'] ) ); ?></td>
			</tr>
			<?php endif; ?>
			<tr style="background:#f6f7f7;">
				<td><strong><?php esc_html_e( 'Outstanding liability', 'woocommerce-smart-affiliate-manager' ); ?></strong></td>
				<td><strong><?php echo wp_kses_post( WSAM_Points::price( $wsam_totals['outstanding'] ) ); ?></strong></td>
			</tr>
			<tr>
				<td><?php esc_html_e( '— of which spendable now', 'woocommerce-smart-affiliate-manager' ); ?></td>
				<td><?php echo wp_kses_post( WSAM_Points::price( $wsam_totals['available'] ) ); ?></td>
			</tr>
			<tr>
				<td><?php esc_html_e( '— of which still clearing', 'woocommerce-smart-affiliate-manager' ); ?></td>
				<td><?php echo wp_kses_post( WSAM_Points::price( $wsam_totals['held'] ) ); ?></td>
			</tr>
			<tr>
				<td><?php esc_html_e( 'Customers with credit history', 'woocommerce-smart-affiliate-manager' ); ?></td>
				<td><?php echo esc_html( number_format_i18n( $wsam_totals['customers'] ) ); ?></td>
			</tr>
		</tbody>
	</table>

	<?php
	$wsam_check = round( $wsam_added - $wsam_removed, 4 );
	$wsam_book  = round( $wsam_totals['outstanding'] + $wsam_totals['lapsed'], 4 );
	if ( abs( $wsam_check - $wsam_book ) > 0.01 ) :
		?>
		<div class="notice notice-error inline"><p>
			<?php
			printf(
				/* translators: 1: computed balance, 2: ledger balance. */
				esc_html__( 'Ledger check: additions minus deductions is %1$s but the outstanding lots total %2$s. Please export the ledger and review.', 'woocommerce-smart-affiliate-manager' ),
				wp_kses_post( WSAM_Points::price( $wsam_check ) ),
				wp_kses_post( WSAM_Points::price( $wsam_book ) )
			);
			?>
		</p></div>
	<?php endif; ?>

	<?php if ( $wsam_totals['lapsed'] > 0 ) : ?>
		<p class="description">
			<?php
			printf(
				/* translators: %s: amount. */
				esc_html__( '%s of credit has passed its expiry date and will be written off at the next daily cleanup. It is already excluded from customer balances.', 'woocommerce-smart-affiliate-manager' ),
				wp_kses_post( WSAM_Points::price( $wsam_totals['lapsed'] ) )
			);
			?>
		</p>
	<?php endif; ?>

	<p>
		<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wsam_export_credits' ), 'wsam_export_credits' ) ); ?>">
			<?php esc_html_e( 'Export ledger CSV', 'woocommerce-smart-affiliate-manager' ); ?>
		</a>
	</p>

	<h2><?php esc_html_e( 'By customer', 'woocommerce-smart-affiliate-manager' ); ?></h2>
	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Customer', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Rewards', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Other additions', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Spent', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Reversed', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Expired', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Deducted', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Spendable', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Clearing', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Last activity', 'woocommerce-smart-affiliate-manager' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( $wsam_customers ) : ?>
			<?php foreach ( $wsam_customers as $wsam_row ) : ?>
				<?php $wsam_user = $wsam_row->user_id ? get_userdata( (int) $wsam_row->user_id ) : null; ?>
				<tr>
					<td>
						<?php if ( $wsam_user ) : ?>
							<a href="<?php echo esc_url( get_edit_user_link( (int) $wsam_row->user_id ) ); ?>">
								<?php echo esc_html( $wsam_user->display_name ? $wsam_user->display_name : $wsam_user->user_login ); ?>
							</a>
							<br><small><?php echo esc_html( $wsam_user->user_email ); ?></small>
						<?php else : ?>
							<?php esc_html_e( 'Unknown', 'woocommerce-smart-affiliate-manager' ); ?>
						<?php endif; ?>
					</td>
					<td><?php echo wp_kses_post( WSAM_Points::price( (float) $wsam_row->rewards ) ); ?></td>
					<td><?php echo wp_kses_post( WSAM_Points::price( (float) $wsam_row->added ) ); ?></td>
					<td><?php echo wp_kses_post( WSAM_Points::price( (float) $wsam_row->redeemed ) ); ?></td>
					<td><?php echo wp_kses_post( WSAM_Points::price( (float) $wsam_row->reversed ) ); ?></td>
					<td><?php echo wp_kses_post( WSAM_Points::price( (float) $wsam_row->expired ) ); ?></td>
					<td><?php echo wp_kses_post( WSAM_Points::price( (float) $wsam_row->deducted ) ); ?></td>
					<td><strong><?php echo wp_kses_post( WSAM_Points::price( (float) $wsam_row->balance ) ); ?></strong></td>
					<td><?php echo wp_kses_post( WSAM_Points::price( (float) $wsam_row->held ) ); ?></td>
					<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $wsam_row->last_activity ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		<?php else : ?>
			<tr><td colspan="10"><?php esc_html_e( 'No store credit has been granted yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
		<?php endif; ?>
		</tbody>
	</table>

	<h2><?php esc_html_e( 'Recent ledger entries', 'woocommerce-smart-affiliate-manager' ); ?></h2>
	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Date', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Customer', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Type', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Amount', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Unspent', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Available from', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Expires', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Order', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Note', 'woocommerce-smart-affiliate-manager' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( $wsam_ledger ) : ?>
			<?php foreach ( $wsam_ledger as $wsam_entry ) : ?>
				<?php
				$wsam_user = $wsam_entry->user_id ? get_userdata( (int) $wsam_entry->user_id ) : null;
				$wsam_is_lot = in_array( $wsam_entry->entry_type, $wsam_lots, true );
				?>
				<tr>
					<td><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' H:i', $wsam_entry->created_at ) ); ?></td>
					<td><?php echo $wsam_user ? esc_html( $wsam_user->display_name ) : esc_html__( 'Unknown', 'woocommerce-smart-affiliate-manager' ); ?></td>
					<td><?php echo esc_html( isset( $wsam_labels[ $wsam_entry->entry_type ] ) ? $wsam_labels[ $wsam_entry->entry_type ] : $wsam_entry->entry_type ); ?></td>
					<td><?php echo wp_kses_post( ( $wsam_is_lot ? '+ ' : '&minus; ' ) . WSAM_Points::price( (float) $wsam_entry->amount ) ); ?></td>
					<td><?php echo $wsam_is_lot ? wp_kses_post( WSAM_Points::price( (float) $wsam_entry->remaining ) ) : '&mdash;'; ?></td>
					<td><?php echo $wsam_entry->available_at ? esc_html( mysql2date( get_option( 'date_format' ), $wsam_entry->available_at ) ) : '&mdash;'; ?></td>
					<td><?php echo $wsam_entry->expires_at ? esc_html( mysql2date( get_option( 'date_format' ), $wsam_entry->expires_at ) ) : '&mdash;'; ?></td>
					<td>
						<?php
						if ( $wsam_entry->order_id ) {
							$wsam_order = wc_get_order( (int) $wsam_entry->order_id );
							if ( $wsam_order ) {
								printf(
									'<a href="%s">#%s</a>',
									esc_url( (string) $wsam_order->get_edit_order_url() ),
									esc_html( $wsam_order->get_order_number() )
								);
							} else {
								echo '#' . (int) $wsam_entry->order_id;
							}
						} else {
							echo '&mdash;';
						}
						?>
					</td>
					<td><?php echo esc_html( $wsam_entry->note ); ?></td>
				</tr>
			<?php endforeach; ?>
		<?php else : ?>
			<tr><td colspan="9"><?php esc_html_e( 'Nothing here yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
		<?php endif; ?>
		</tbody>
	</table>

	<h2><?php esc_html_e( 'Manual adjustment', 'woocommerce-smart-affiliate-manager' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="wsam_adjust_credit" />
		<?php wp_nonce_field( 'wsam_adjust_credit' ); ?>
		<table class="form-table" style="max-width:660px;">
			<tr>
				<th><?php esc_html_e( 'Customer', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td>
					<?php
					wp_dropdown_users(
						array(
							'name'              => 'user_id',
							'show_option_none'  => __( '— Select a customer —', 'woocommerce-smart-affiliate-manager' ),
							'option_none_value' => 0,
							'number'            => 200,
						)
					);
					?>
					<p class="description"><?php esc_html_e( 'The 200 most recent users are listed.', 'woocommerce-smart-affiliate-manager' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Amount', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td>
					<input type="number" step="0.01" name="amount" class="regular-text" placeholder="10.00" />
					<p class="description"><?php esc_html_e( 'Positive adds credit (spendable at once, no hold). Negative deducts it, taking the credit closest to expiry first.', 'woocommerce-smart-affiliate-manager' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Note', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td><input type="text" name="note" class="large-text" placeholder="<?php esc_attr_e( 'Goodwill gesture', 'woocommerce-smart-affiliate-manager' ); ?>" /></td>
			</tr>
		</table>
		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Apply adjustment', 'woocommerce-smart-affiliate-manager' ); ?></button></p>
	</form>
</div>
