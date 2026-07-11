<?php
/**
 * Affiliate coupon attribution.
 *
 * Links WooCommerce coupons to affiliates so that using a coupon attributes
 * the order to that affiliate even without a referral cookie.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Coupon_Manager
 */
class WSAM_Coupon_Manager {

	/**
	 * Coupon meta key storing the linked affiliate id.
	 */
	const COUPON_META = '_wsam_affiliate_id';

	/**
	 * Assign a coupon to an affiliate.
	 *
	 * @param int $coupon_id    Coupon post id.
	 * @param int $affiliate_id Affiliate id.
	 * @return bool
	 */
	public function assign( $coupon_id, $affiliate_id ) {
		if ( 'shop_coupon' !== get_post_type( $coupon_id ) ) {
			return false;
		}
		update_post_meta( $coupon_id, self::COUPON_META, absint( $affiliate_id ) );
		return true;
	}

	/**
	 * Remove an affiliate assignment from a coupon.
	 *
	 * @param int $coupon_id Coupon id.
	 * @return bool
	 */
	public function unassign( $coupon_id ) {
		return delete_post_meta( $coupon_id, self::COUPON_META );
	}

	/**
	 * Get the affiliate id assigned to a coupon code.
	 *
	 * @param string $code Coupon code.
	 * @return int Affiliate id or 0.
	 */
	public function get_affiliate_for_code( $code ) {
		$coupon_id = wc_get_coupon_id_by_code( $code );
		if ( ! $coupon_id ) {
			return 0;
		}
		return (int) get_post_meta( $coupon_id, self::COUPON_META, true );
	}

	/**
	 * Scan an order's coupons and return the first affiliate id found.
	 *
	 * @param WC_Order $order Order.
	 * @return int Affiliate id or 0.
	 */
	public function get_affiliate_from_order( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return 0;
		}
		foreach ( $order->get_coupon_codes() as $code ) {
			$affiliate_id = $this->get_affiliate_for_code( $code );
			if ( $affiliate_id ) {
				return $affiliate_id;
			}
		}
		return 0;
	}

	/**
	 * Get all coupons assigned to an affiliate.
	 *
	 * @param int $affiliate_id Affiliate id.
	 * @return array Array of coupon post objects.
	 */
	public function get_affiliate_coupons( $affiliate_id ) {
		return get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'posts_per_page' => -1,
				'meta_key'       => self::COUPON_META, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => absint( $affiliate_id ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
	}
}
