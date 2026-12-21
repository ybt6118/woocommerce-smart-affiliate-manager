<?php
/**
 * Affiliate portal — "Shares" tab (Share & Earn history).
 *
 * @package WSAM
 * @var object $affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The Share & Earn stylesheet carries the channel badge styles used below.
if ( wp_style_is( 'wsam-share-earn', 'registered' ) ) {
	wp_enqueue_style( 'wsam-share-earn' );
}

$wsam_share_module = new WSAM_Share_Earn();
$wsam_share_labels = WSAM_Share_Earn::channel_labels();
$wsam_share_rows   = $wsam_share_module->query_shares(
	array(
		'affiliate_id' => (int) $affiliate->id,
		'per_page'     => 50,
	)
);
$wsam_share_total  = $wsam_share_module->count_shares( array( 'affiliate_id' => (int) $affiliate->id ) );

$wsam_credit        = new WSAM_Credit();
$wsam_credit_reward = $wsam_credit->is_credit_affiliate( $affiliate ) && ! WSAM_Points::hide_customer_points();
$wsam_credit_bal    = $wsam_credit_reward ? $wsam_credit->balance( (int) $affiliate->user_id ) : 0.0;
$wsam_credit_hold   = $wsam_credit_reward ? $wsam_credit->pending_balance( (int) $affiliate->user_id ) : 0.0;
$wsam_credit_expiry = $wsam_credit_reward ? $wsam_credit->next_expiry( (int) $affiliate->user_id ) : '';
$wsam_credit_rows   = $wsam_credit_reward ? $wsam_credit->ledger( array( 'user_id' => (int) $affiliate->user_id, 'per_page' => 30 ) ) : array();
$wsam_credit_labels = WSAM_Credit::entry_labels();
?>
<h3><?php esc_html_e( 'My Shares', 'woocommerce-smart-affiliate-manager' ); ?></h3>

<?php if ( $wsam_credit_reward ) : ?>

	<div class="wsam-credit-panel">
		<span class="wsam-credit-panel-label"><?php echo esc_html( $wsam_credit->label() ); ?></span>
		<span class="wsam-credit-panel-amount"><?php echo wp_kses_post( WSAM_Points::price( $wsam_credit_bal ) ); ?></span>
		<?php if ( $wsam_credit_hold > 0 ) : ?>
			<small>
				<?php
				printf(
					/* translators: %s: amount still clearing. */
					esc_html__( '%s is still clearing and will become spendable shortly.', 'woocommerce-smart-affiliate-manager' ),
					wp_kses_post( WSAM_Points::price( $wsam_credit_hold ) )
				);
				?>
			</small>
		<?php endif; ?>
		<?php if ( $wsam_credit_bal > 0 ) : ?>
			<small>
				<?php if ( $wsam_credit_expiry ) : ?>
					<?php
					printf(
						/* translators: %s: date. */
						esc_html__( 'Use it before %s — it comes off your total at checkout.', 'woocommerce-smart-affiliate-manager' ),
						esc_html( mysql2date( get_option( 'date_format' ), $wsam_credit_expiry ) )
					);
					?>
				<?php else : ?>
					<?php esc_html_e( 'Apply it to your total at checkout.', 'woocommerce-smart-affiliate-manager' ); ?>
				<?php endif; ?>
			</small>
		<?php endif; ?>
	</div>

	<p>
		<?php esc_html_e( 'Every product you share creates a personal tracking link. When someone buys through it, your reward is added to your store credit as soon as the order is completed — there is no cash payout.', 'woocommerce-smart-affiliate-manager' ); ?>
		<?php if ( $wsam_credit->new_customers_only() ) : ?>
			<?php esc_html_e( 'Rewards are for bringing in new customers, so purchases by people who have bought here before do not earn credit.', 'woocommerce-smart-affiliate-manager' ); ?>
		<?php endif; ?>
	</p>

<?php else : ?>

	<p><?php esc_html_e( 'Every product you share creates a personal tracking link. When someone buys through it, the commission is credited to you and appears under Reports.', 'woocommerce-smart-affiliate-manager' ); ?></p>

<?php endif; ?>

<div class="wsam-stats">
	<div class="wsam-stat"><span><?php echo esc_html( number_format_i18n( $wsam_share_total ) ); ?></span><?php esc_html_e( 'Total shares', 'woocommerce-smart-affiliate-manager' ); ?></div>
	<?php foreach ( $wsam_share_labels as $wsam_ch => $wsam_label ) : ?>
		<div class="wsam-stat">
			<span><?php echo esc_html( number_format_i18n( $wsam_share_module->count_shares( array( 'affiliate_id' => (int) $affiliate->id, 'channel' => $wsam_ch ) ) ) ); ?></span>
			<?php echo esc_html( $wsam_label ); ?>
		</div>
	<?php endforeach; ?>
</div>

<table class="wsam-table">
	<thead>
		<tr>
			<th><?php esc_html_e( 'Date', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Product', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Channel', 'woocommerce-smart-affiliate-manager' ); ?></th>
			<th><?php esc_html_e( 'Link', 'woocommerce-smart-affiliate-manager' ); ?></th>
		</tr>
	</thead>
	<tbody>
	<?php if ( $wsam_share_rows ) : ?>
		<?php foreach ( $wsam_share_rows as $wsam_row ) : ?>
			<?php
			$wsam_product_name = $wsam_row->product_id ? get_the_title( (int) $wsam_row->product_id ) : '';
			$wsam_row_url      = '';
			if ( $wsam_row->link_id ) {
				$wsam_link = ( new WSAM_Link_Manager() )->get( (int) $wsam_row->link_id );
				if ( $wsam_link ) {
					$wsam_row_url = ( new WSAM_Link_Manager() )->build_url( $wsam_link, ( new WSAM_Affiliate() )->referral_code( $affiliate ) );
				}
			}
			?>
			<tr>
				<td data-label="<?php esc_attr_e( 'Date', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' H:i', $wsam_row->created_at ) ); ?></td>
				<td data-label="<?php esc_attr_e( 'Product', 'woocommerce-smart-affiliate-manager' ); ?>">
					<?php if ( $wsam_product_name && $wsam_row->product_id ) : ?>
						<a href="<?php echo esc_url( (string) get_permalink( (int) $wsam_row->product_id ) ); ?>"><?php echo esc_html( $wsam_product_name ); ?></a>
					<?php else : ?>
						<?php esc_html_e( 'Store-wide', 'woocommerce-smart-affiliate-manager' ); ?>
					<?php endif; ?>
				</td>
				<td data-label="<?php esc_attr_e( 'Channel', 'woocommerce-smart-affiliate-manager' ); ?>">
					<span class="wsam-share-channel wsam-share-channel-<?php echo esc_attr( $wsam_row->channel ); ?>">
						<?php echo esc_html( isset( $wsam_share_labels[ $wsam_row->channel ] ) ? $wsam_share_labels[ $wsam_row->channel ] : $wsam_row->channel ); ?>
					</span>
				</td>
				<td data-label="<?php esc_attr_e( 'Link', 'woocommerce-smart-affiliate-manager' ); ?>">
					<?php if ( $wsam_row_url ) : ?>
						<button type="button" class="wsam-copy-btn" data-clip="<?php echo esc_attr( $wsam_row_url ); ?>"><?php esc_html_e( 'Copy', 'woocommerce-smart-affiliate-manager' ); ?></button>
					<?php else : ?>
						&mdash;
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
	<?php else : ?>
		<tr><td colspan="4" class="wsam-empty-cell"><?php esc_html_e( 'You have not shared any products yet. Open any product page and use the Share &amp; Earn box.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
	<?php endif; ?>
	</tbody>
</table>

<?php if ( $wsam_credit_reward ) : ?>
	<h4><?php echo esc_html( sprintf( /* translators: %s: credit label. */ __( '%s history', 'woocommerce-smart-affiliate-manager' ), $wsam_credit->label() ) ); ?></h4>
	<table class="wsam-table">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Date', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Type', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Amount', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Remaining', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Expires', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Details', 'woocommerce-smart-affiliate-manager' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( $wsam_credit_rows ) : ?>
			<?php foreach ( $wsam_credit_rows as $wsam_entry ) : ?>
				<tr>
					<td data-label="<?php esc_attr_e( 'Date', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo esc_html( mysql2date( get_option( 'date_format' ), $wsam_entry->created_at ) ); ?></td>
					<td data-label="<?php esc_attr_e( 'Type', 'woocommerce-smart-affiliate-manager' ); ?>">
						<span class="wsam-share-channel wsam-credit-type-<?php echo esc_attr( $wsam_entry->entry_type ); ?>">
							<?php echo esc_html( isset( $wsam_credit_labels[ $wsam_entry->entry_type ] ) ? $wsam_credit_labels[ $wsam_entry->entry_type ] : $wsam_entry->entry_type ); ?>
						</span>
					</td>
					<?php $wsam_is_lot = in_array( $wsam_entry->entry_type, WSAM_Credit::lot_types(), true ); ?>
					<td data-label="<?php esc_attr_e( 'Amount', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo wp_kses_post( ( $wsam_is_lot ? '+ ' : '&minus; ' ) . WSAM_Points::price( (float) $wsam_entry->amount ) ); ?></td>
					<td data-label="<?php esc_attr_e( 'Remaining', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo $wsam_is_lot ? wp_kses_post( WSAM_Points::price( (float) $wsam_entry->remaining ) ) : '&mdash;'; ?></td>
					<td data-label="<?php esc_attr_e( 'Expires', 'woocommerce-smart-affiliate-manager' ); ?>">
						<?php
						if ( $wsam_is_lot && $wsam_entry->available_at && $wsam_entry->available_at > current_time( 'mysql' ) ) {
							printf(
								/* translators: %s: date the credit becomes spendable. */
								esc_html__( 'Clearing until %s', 'woocommerce-smart-affiliate-manager' ),
								esc_html( mysql2date( get_option( 'date_format' ), $wsam_entry->available_at ) )
							);
						} elseif ( $wsam_entry->expires_at ) {
							echo esc_html( mysql2date( get_option( 'date_format' ), $wsam_entry->expires_at ) );
						} else {
							echo '&mdash;';
						}
						?>
					</td>
					<td data-label="<?php esc_attr_e( 'Details', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo esc_html( $wsam_entry->note ); ?></td>
				</tr>
			<?php endforeach; ?>
		<?php else : ?>
			<tr><td colspan="6" class="wsam-empty-cell"><?php esc_html_e( 'No credit activity yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
		<?php endif; ?>
		</tbody>
	</table>
<?php endif; ?>
