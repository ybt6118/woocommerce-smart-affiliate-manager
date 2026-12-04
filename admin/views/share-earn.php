<?php
/**
 * Share & Earn admin overview.
 *
 * @package WSAM
 * @var WSAM_Share_Earn $module
 * @var WSAM_Settings   $settings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wsam_by_channel = $module->shares_by_channel();
$wsam_labels     = WSAM_Share_Earn::channel_labels();
$wsam_totals     = $module->sharer_totals();
$wsam_shares     = $module->query_shares( array( 'per_page' => 30 ) );
$wsam_top        = $module->top_shared_products( 10 );
$wsam_group_id   = (int) $settings->get( 'share_earn_group_id', 0 );
$wsam_rate       = (float) $settings->get( 'share_earn_commission_rate', 5 );
$wsam_is_percent = 'fixed' !== $settings->get( 'share_earn_commission_type', 'percentage' );
?>
<div class="wrap wsam-wrap">
	<h1><?php esc_html_e( 'Share &amp; Earn', 'woocommerce-smart-affiliate-manager' ); ?></h1>

	<?php if ( ! $module->is_active() ) : ?>
		<div class="notice notice-warning">
			<p>
				<?php esc_html_e( 'Share &amp; Earn is currently switched off.', 'woocommerce-smart-affiliate-manager' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsam-settings&tab=share-earn' ) ); ?>"><?php esc_html_e( 'Enable it in Settings', 'woocommerce-smart-affiliate-manager' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<p class="description" style="max-width:820px;">
		<?php esc_html_e( 'Customers who share a product link by WhatsApp, email or copy are auto-enrolled as approved affiliates in a dedicated group and earn commission on purchases made through their link. Their referrals, commissions and payouts appear on the normal Referrals and Payouts screens.', 'woocommerce-smart-affiliate-manager' ); ?>
	</p>

	<h2><?php esc_html_e( 'At a glance', 'woocommerce-smart-affiliate-manager' ); ?></h2>
	<table class="widefat striped" style="max-width:720px;">
		<tbody>
			<tr>
				<td><strong><?php esc_html_e( 'Enrolled customer sharers', 'woocommerce-smart-affiliate-manager' ); ?></strong></td>
				<td>
					<?php echo esc_html( number_format_i18n( $module->count_sharers() ) ); ?>
					<?php if ( $wsam_group_id ) : ?>
						&nbsp;<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsam-tiers' ) ); ?>"><?php esc_html_e( 'Manage group', 'woocommerce-smart-affiliate-manager' ); ?></a>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<td><strong><?php esc_html_e( 'Commission rate for sharers', 'woocommerce-smart-affiliate-manager' ); ?></strong></td>
				<td>
					<?php
					if ( WSAM_Points::enabled() ) {
						echo esc_html( ( new WSAM_Points() )->earn_text( 0 ) . ' ' . __( '(store-wide; categories and products can override)', 'woocommerce-smart-affiliate-manager' ) );
					} else {
						echo $wsam_is_percent
							? esc_html( wsam_share_format_rate( $wsam_rate ) . '%' )
							: wp_kses_post( wc_price( $wsam_rate ) );
					}
					?>
				</td>
			</tr>
			<tr>
				<td><strong><?php esc_html_e( 'Total shares', 'woocommerce-smart-affiliate-manager' ); ?></strong></td>
				<td><?php echo esc_html( number_format_i18n( $module->count_shares() ) ); ?></td>
			</tr>
			<?php foreach ( $wsam_labels as $wsam_ch => $wsam_label ) : ?>
				<tr>
					<td><?php echo esc_html( $wsam_label ); ?></td>
					<td><?php echo esc_html( number_format_i18n( isset( $wsam_by_channel[ $wsam_ch ] ) ? $wsam_by_channel[ $wsam_ch ] : 0 ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			<tr>
				<td><strong><?php esc_html_e( 'Referrals from sharers', 'woocommerce-smart-affiliate-manager' ); ?></strong></td>
				<td><?php echo esc_html( number_format_i18n( $wsam_totals['referrals'] ) ); ?></td>
			</tr>
			<tr>
				<td><strong><?php esc_html_e( 'Commission earned by sharers', 'woocommerce-smart-affiliate-manager' ); ?></strong></td>
				<td><?php echo wp_kses_post( WSAM_Points::price( $wsam_totals['commission'] ) ); ?></td>
			</tr>
		</tbody>
	</table>

	<h2><?php esc_html_e( 'Most shared products', 'woocommerce-smart-affiliate-manager' ); ?></h2>
	<table class="widefat striped" style="max-width:720px;">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Product', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Shares', 'woocommerce-smart-affiliate-manager' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( $wsam_top ) : ?>
			<?php foreach ( $wsam_top as $wsam_row ) : ?>
				<tr>
					<td>
						<?php
						$wsam_title = get_the_title( (int) $wsam_row->product_id );
						if ( $wsam_title ) {
							printf(
								'<a href="%s">%s</a>',
								esc_url( (string) get_edit_post_link( (int) $wsam_row->product_id ) ),
								esc_html( $wsam_title )
							);
						} else {
							printf( '#%d', (int) $wsam_row->product_id );
						}
						?>
					</td>
					<td><?php echo esc_html( number_format_i18n( (int) $wsam_row->shares ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		<?php else : ?>
			<tr><td colspan="2"><?php esc_html_e( 'No shares recorded yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
		<?php endif; ?>
		</tbody>
	</table>

	<h2><?php esc_html_e( 'Recent shares', 'woocommerce-smart-affiliate-manager' ); ?></h2>
	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Date', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Customer', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Product', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Channel', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Recipients', 'woocommerce-smart-affiliate-manager' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( $wsam_shares ) : ?>
			<?php foreach ( $wsam_shares as $wsam_share ) : ?>
				<tr>
					<td><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' H:i', $wsam_share->created_at ) ); ?></td>
					<td>
						<?php
						$wsam_user = $wsam_share->user_id ? get_userdata( (int) $wsam_share->user_id ) : null;
						if ( $wsam_user ) {
							printf(
								'<a href="%s">%s</a>',
								esc_url( get_edit_user_link( (int) $wsam_share->user_id ) ),
								esc_html( $wsam_user->display_name ? $wsam_user->display_name : $wsam_user->user_login )
							);
						} else {
							esc_html_e( 'Unknown', 'woocommerce-smart-affiliate-manager' );
						}
						?>
					</td>
					<td>
						<?php
						$wsam_name = $wsam_share->product_id ? get_the_title( (int) $wsam_share->product_id ) : '';
						echo $wsam_name ? esc_html( $wsam_name ) : esc_html__( 'Store-wide', 'woocommerce-smart-affiliate-manager' );
						?>
					</td>
					<td><?php echo esc_html( isset( $wsam_labels[ $wsam_share->channel ] ) ? $wsam_labels[ $wsam_share->channel ] : $wsam_share->channel ); ?></td>
					<td><?php echo (int) $wsam_share->recipients ? esc_html( number_format_i18n( (int) $wsam_share->recipients ) ) : '&mdash;'; ?></td>
				</tr>
			<?php endforeach; ?>
		<?php else : ?>
			<tr><td colspan="5"><?php esc_html_e( 'No shares recorded yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
		<?php endif; ?>
		</tbody>
	</table>
</div>
