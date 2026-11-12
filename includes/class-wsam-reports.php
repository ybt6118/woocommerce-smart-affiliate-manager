<?php
/**
 * Reporting / aggregation helpers.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Reports
 */
class WSAM_Reports {

	/**
	 * Total click count, optionally per affiliate / date range.
	 *
	 * @param int    $affiliate_id Affiliate id (0 = all).
	 * @param string $date_from    Y-m-d.
	 * @param string $date_to      Y-m-d.
	 * @return int
	 */
	public function count_clicks( $affiliate_id = 0, $date_from = '', $date_to = '' ) {
		global $wpdb;
		$table  = WSAM_Database::clicks();
		$where  = 'WHERE 1=1';
		$params = array();
		if ( $affiliate_id ) {
			$where   .= ' AND affiliate_id = %d';
			$params[] = absint( $affiliate_id );
		}
		if ( $date_from ) {
			$where   .= ' AND created_at >= %s';
			$params[] = $date_from . ' 00:00:00';
		}
		if ( $date_to ) {
			$where   .= ' AND created_at <= %s';
			$params[] = $date_to . ' 23:59:59';
		}
		$sql = "SELECT COUNT(*) FROM {$table} {$where}";
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Conversion rate as a percentage (referrals / clicks).
	 *
	 * @param int $affiliate_id Affiliate id (0 = all).
	 * @return float
	 */
	public function conversion_rate( $affiliate_id = 0 ) {
		$clicks = $this->count_clicks( $affiliate_id );
		if ( $clicks < 1 ) {
			return 0.0;
		}
		$referral = new WSAM_Referral();
		$conv     = $referral->count( $affiliate_id );
		return round( ( $conv / $clicks ) * 100, 2 );
	}

	/**
	 * Top affiliates by approved commission.
	 *
	 * @param int $limit Number of rows.
	 * @return array
	 */
	public function top_affiliates( $limit = 5 ) {
		global $wpdb;
		$ref = WSAM_Database::referrals();
		$aff = WSAM_Database::affiliates();
		$sql = $wpdb->prepare(
			"SELECT a.id, a.user_id, a.affiliate_code, a.payment_email, COALESCE(SUM(r.commission_amount),0) AS total
			 FROM {$aff} a
			 LEFT JOIN {$ref} r ON r.affiliate_id = a.id AND r.status IN ('approved','paid')
			 GROUP BY a.id
			 ORDER BY total DESC
			 LIMIT %d",
			absint( $limit )
		); // phpcs:ignore WordPress.DB.PreparedSQL
		return $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Customer name and phone for a WooCommerce order (billing first, then
	 * shipping, then the customer's account name). Cached per request.
	 *
	 * @since 1.8.7
	 * @param int $order_id Order ID.
	 * @return array { 0: customer name, 1: phone }
	 */
	public static function order_customer( $order_id ) {
		static $cache = array();
		$order_id = (int) $order_id;
		if ( isset( $cache[ $order_id ] ) ) {
			return $cache[ $order_id ];
		}
		$name  = '';
		$phone = '';
		$order = ( $order_id && function_exists( 'wc_get_order' ) ) ? wc_get_order( $order_id ) : false;
		if ( $order instanceof WC_Order ) {
			$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
			if ( '' === $name ) {
				$name = trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() );
			}
			if ( '' === $name && $order->get_customer_id() ) {
				$user = get_userdata( (int) $order->get_customer_id() );
				$name = $user ? (string) $user->display_name : '';
			}
			$phone = (string) $order->get_billing_phone();
			if ( '' === $phone && method_exists( $order, 'get_shipping_phone' ) ) {
				$phone = (string) $order->get_shipping_phone();
			}
		}
		$cache[ $order_id ] = array( $name, $phone );
		return $cache[ $order_id ];
	}

	/**
	 * Unique customers referred by each affiliate (approved + paid referrals,
	 * matching the "Approved + Paid Earnings" column). Customers are grouped
	 * by phone number (or name when there is no phone).
	 *
	 * @since 1.8.7
	 * @param int[] $affiliate_ids Affiliate IDs.
	 * @return array affiliate_id => list of array( name, phone, orders ), most orders first.
	 */
	public function affiliate_customers( array $affiliate_ids ) {
		global $wpdb;
		$affiliate_ids = array_filter( array_map( 'absint', $affiliate_ids ) );
		if ( ! $affiliate_ids ) {
			return array();
		}
		$ref          = WSAM_Database::referrals();
		$placeholders = implode( ',', array_fill( 0, count( $affiliate_ids ), '%d' ) );
		$rows         = $wpdb->get_results( // phpcs:ignore WordPress.DB.PreparedSQL
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL
				"SELECT affiliate_id, order_id FROM {$ref} WHERE affiliate_id IN ({$placeholders}) AND status IN ('approved','paid') ORDER BY created_at DESC",
				$affiliate_ids
			)
		);

		$out = array();
		foreach ( (array) $rows as $row ) {
			list( $name, $phone ) = self::order_customer( $row->order_id );
			if ( '' === $name && '' === $phone ) {
				$name = sprintf( '#%d', (int) $row->order_id );
			}
			$key = '' !== $phone ? 'p:' . preg_replace( '/\D+/', '', $phone ) : 'n:' . strtolower( $name );
			$aid = (int) $row->affiliate_id;
			if ( ! isset( $out[ $aid ][ $key ] ) ) {
				$out[ $aid ][ $key ] = array(
					'name'   => $name,
					'phone'  => $phone,
					'orders' => 0,
				);
			}
			++$out[ $aid ][ $key ]['orders'];
		}
		foreach ( $out as $aid => $list ) {
			$list = array_values( $list );
			usort(
				$list,
				function ( $a, $b ) {
					return $b['orders'] - $a['orders'];
				}
			);
			$out[ $aid ] = $list;
		}
		return $out;
	}

	/**
	 * Top links by conversions.
	 *
	 * @param int $limit        Rows.
	 * @param int $affiliate_id Optional affiliate filter.
	 * @return array
	 */
	public function top_links( $limit = 5, $affiliate_id = 0 ) {
		global $wpdb;
		$table  = WSAM_Database::links();
		$where  = '';
		$params = array();
		if ( $affiliate_id ) {
			$where    = 'WHERE affiliate_id = %d';
			$params[] = absint( $affiliate_id );
		}
		$params[] = absint( $limit );
		$sql = "SELECT * FROM {$table} {$where} ORDER BY conversions_count DESC, clicks_count DESC LIMIT %d";
		return $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Recent referrals.
	 *
	 * @param int $limit        Rows.
	 * @param int $affiliate_id Optional affiliate filter.
	 * @return array
	 */
	public function recent_referrals( $limit = 10, $affiliate_id = 0 ) {
		$referral = new WSAM_Referral();
		return $referral->query(
			array(
				'affiliate_id' => $affiliate_id,
				'per_page'     => $limit,
				'page'         => 1,
			)
		);
	}
}
