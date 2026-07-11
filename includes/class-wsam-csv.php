<?php
/**
 * CSV export helper.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_CSV
 */
class WSAM_CSV {

	/**
	 * Stream an array of associative rows as a CSV download and exit.
	 *
	 * @param string $filename Filename.
	 * @param array  $headers  Column headers.
	 * @param array  $rows     Array of rows (each an ordered array).
	 */
	public static function output( $filename, array $headers, array $rows ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . sanitize_file_name( $filename ) );

		$fh = fopen( 'php://output', 'w' );
		fputcsv( $fh, $headers );
		foreach ( $rows as $row ) {
			fputcsv( $fh, $row );
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Build and stream a CSV for a given dataset type.
	 *
	 * @param string $type Dataset (affiliates|referrals|links|clicks|payouts).
	 * @param array  $args Query args (e.g. date range).
	 */
	public static function export( $type, array $args = array() ) {
		switch ( $type ) {
			case 'affiliates':
				self::export_affiliates();
				break;
			case 'referrals':
				self::export_referrals( $args );
				break;
			case 'links':
				self::export_links( $args );
				break;
			case 'clicks':
				self::export_clicks( $args );
				break;
			case 'payouts':
				self::export_payouts( $args );
				break;
		}
	}

	/**
	 * Export affiliates.
	 */
	private static function export_affiliates() {
		$rows      = ( new WSAM_Affiliate() )->query( array( 'per_page' => 100000 ) );
		$headers   = array( 'ID', 'Code', 'User ID', 'Status', 'Commission Type', 'Commission Rate', 'Payment Email', 'Created' );
		$data_rows = array();
		foreach ( $rows as $r ) {
			$data_rows[] = array( $r->id, $r->affiliate_code, $r->user_id, $r->status, $r->commission_type, $r->commission_rate, $r->payment_email, $r->created_at );
		}
		self::output( 'wsam-affiliates-' . gmdate( 'Ymd' ) . '.csv', $headers, $data_rows );
	}

	/**
	 * Export referrals.
	 *
	 * @param array $args Query args.
	 */
	private static function export_referrals( $args ) {
		$rows      = ( new WSAM_Referral() )->query( array_merge( array( 'per_page' => 100000 ), $args ) );
		$headers   = array( 'ID', 'Affiliate ID', 'Order ID', 'Source', 'Commission', 'Order Total', 'Status', 'Created' );
		$data_rows = array();
		foreach ( $rows as $r ) {
			$data_rows[] = array( $r->id, $r->affiliate_id, $r->order_id, $r->referral_source, $r->commission_amount, $r->order_total, $r->status, $r->created_at );
		}
		self::output( 'wsam-referrals-' . gmdate( 'Ymd' ) . '.csv', $headers, $data_rows );
	}

	/**
	 * Export links.
	 *
	 * @param array $args Query args.
	 */
	private static function export_links( $args ) {
		$rows      = ( new WSAM_Link_Manager() )->query( array_merge( array( 'per_page' => 100000 ), $args ) );
		$headers   = array( 'ID', 'Affiliate ID', 'Type', 'Slug', 'Product ID', 'Category ID', 'Discount Type', 'Discount', 'Clicks', 'Conversions', 'Status' );
		$data_rows = array();
		foreach ( $rows as $r ) {
			$data_rows[] = array( $r->id, $r->affiliate_id, $r->link_type, $r->link_slug, $r->product_id, $r->category_id, $r->discount_type, $r->discount_amount, $r->clicks_count, $r->conversions_count, $r->status );
		}
		self::output( 'wsam-links-' . gmdate( 'Ymd' ) . '.csv', $headers, $data_rows );
	}

	/**
	 * Export clicks.
	 *
	 * @param array $args Query args.
	 */
	private static function export_clicks( $args ) {
		global $wpdb;
		$table     = WSAM_Database::clicks();
		$rows      = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT 100000" ); // phpcs:ignore WordPress.DB.PreparedSQL
		$headers   = array( 'ID', 'Affiliate ID', 'Link ID', 'Referrer', 'Landing URL', 'Product ID', 'Category ID', 'Created' );
		$data_rows = array();
		foreach ( $rows as $r ) {
			$data_rows[] = array( $r->id, $r->affiliate_id, $r->link_id, $r->referrer, $r->landing_url, $r->product_id, $r->category_id, $r->created_at );
		}
		self::output( 'wsam-clicks-' . gmdate( 'Ymd' ) . '.csv', $headers, $data_rows );
	}

	/**
	 * Export payouts.
	 *
	 * @param array $args Query args.
	 */
	private static function export_payouts( $args ) {
		$rows      = ( new WSAM_Payout() )->query( array_merge( array( 'per_page' => 100000 ), $args ) );
		$headers   = array( 'ID', 'Affiliate ID', 'Amount', 'Method', 'Status', 'Reference', 'Created', 'Paid At' );
		$data_rows = array();
		foreach ( $rows as $r ) {
			$data_rows[] = array( $r->id, $r->affiliate_id, $r->payout_amount, $r->payout_method, $r->payout_status, $r->payout_reference, $r->created_at, $r->paid_at );
		}
		self::output( 'wsam-payouts-' . gmdate( 'Ymd' ) . '.csv', $headers, $data_rows );
	}
}
