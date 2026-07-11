<?php
/**
 * Coupons view: list coupons assigned to affiliates.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$coupons = get_posts(
	array(
		'post_type'      => 'shop_coupon',
		'posts_per_page' => 200,
		'meta_key'       => WSAM_Coupon_Manager::COUPON_META, // phpcs:ignore WordPress.DB.SlowDBQuery
		'meta_compare'   => 'EXISTS',
	)
);
?>
<div class="wrap wsam-wrap">
	<h1><?php esc_html_e( 'Affiliate Coupons', 'woocommerce-smart-affiliate-manager' ); ?></h1>
	<p class="description">
		<?php esc_html_e( 'Assign a coupon to an affiliate by editing the coupon and setting the "Assign to affiliate (ID)" field under the coupon options. Orders using that coupon are attributed to the affiliate.', 'woocommerce-smart-affiliate-manager' ); ?>
		<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=shop_coupon' ) ); ?>"><?php esc_html_e( 'Manage coupons', 'woocommerce-smart-affiliate-manager' ); ?></a>
	</p>

	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Coupon', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Assigned Affiliate', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Actions', 'woocommerce-smart-affiliate-manager' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( $coupons ) : ?>
			<?php foreach ( $coupons as $coupon ) : ?>
				<?php
				$affiliate_id = (int) get_post_meta( $coupon->ID, WSAM_Coupon_Manager::COUPON_META, true );
				if ( ! $affiliate_id ) {
					continue;
				}
				$affiliate = ( new WSAM_Affiliate() )->get( $affiliate_id );
				?>
				<tr>
					<td><code><?php echo esc_html( $coupon->post_title ); ?></code></td>
					<td><?php echo esc_html( $affiliate ? $affiliate->affiliate_code : '#' . $affiliate_id ); ?></td>
					<td><a href="<?php echo esc_url( get_edit_post_link( $coupon->ID ) ); ?>"><?php esc_html_e( 'Edit', 'woocommerce-smart-affiliate-manager' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
		<?php else : ?>
			<tr><td colspan="3"><?php esc_html_e( 'No affiliate coupons assigned yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
		<?php endif; ?>
		</tbody>
	</table>
</div>
