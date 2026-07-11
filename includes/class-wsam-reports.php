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
			"SELECT a.id, a.affiliate_code, COALESCE(SUM(r.commission_amount),0) AS total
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
