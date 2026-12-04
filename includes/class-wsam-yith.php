<?php
/**
 * YITH WooCommerce Points and Rewards bridge.
 *
 * Share & Earn rewards can be paid into the customer's YITH points balance, so
 * the points a customer earns from sharing and the points they earn from
 * purchases are one balance, spent through YITH's own redeem box at checkout.
 *
 * @package WooCommerce_Smart_Affiliate_Manager
 * @since   1.13.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Yith
 */
class WSAM_Yith {

	/**
	 * Whether YITH Points and Rewards is active and exposes a way to add points.
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'ywpar_get_customer' ) || function_exists( 'YITH_WC_Points_Rewards' );
	}

	/**
	 * A customer's current YITH balance (whole points).
	 *
	 * @param int $user_id User id.
	 * @return int
	 */
	public static function balance( $user_id ) {
		return (int) get_user_meta( absint( $user_id ), '_ywpar_user_total_points', true );
	}

	/**
	 * Add (or, with a negative number, take back) YITH points.
	 *
	 * @param int    $user_id  User id.
	 * @param int    $points   Points; negative to deduct.
	 * @param string $note     Text shown in YITH's points history.
	 * @param int    $order_id Related order id (0 for none).
	 * @return bool Whether YITH accepted the change.
	 */
	public static function add( $user_id, $points, $note = '', $order_id = 0 ) {
		$user_id  = absint( $user_id );
		$points   = (int) $points;
		$order_id = absint( $order_id );
		if ( ! $user_id || 0 === $points || ! self::available() ) {
			return false;
		}
		$args = array(
			'order_id'    => $order_id,
			'description' => $note,
		);

		try {
			if ( function_exists( 'ywpar_get_customer' ) ) {
				$customer = ywpar_get_customer( $user_id );
				if ( $customer && method_exists( $customer, 'update_points' ) ) {
					$customer->update_points( $points, 'admin_action', $args );
					return true;
				}
			}
			if ( function_exists( 'YITH_WC_Points_Rewards' ) ) {
				$yith = YITH_WC_Points_Rewards();
				if ( is_object( $yith ) && method_exists( $yith, 'add_point_to_customer' ) ) {
					$yith->add_point_to_customer( $user_id, $points, 'admin_action', $order_id, $args );
					return true;
				}
			}
		} catch ( Exception $e ) {
			return false;
		}
		return false;
	}
}
