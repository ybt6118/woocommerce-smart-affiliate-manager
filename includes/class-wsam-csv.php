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
	 * @param array  $preamble Optional rows written above the header row (since 1.18.0).
	 */
	public static function output( $filename, array $headers, array $rows, array $preamble = array() ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . sanitize_file_name( $filename ) );

		$fh = fopen( 'php://output', 'w' );
		foreach ( $preamble as $row ) {
			fputcsv( $fh, $row );
		}
		fputcsv( $fh, $headers );
		foreach ( $rows as $row ) {
			fputcsv( $fh, $row );
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Name and email for an affiliate, cached per request.
	 *
	 * @param int $affiliate_id Affiliate ID.
	 * @return array { 0: name, 1: email }
	 */
	private static function affiliate_contact( $affiliate_id ) {
		static $cache = array();
		$affiliate_id = (int) $affiliate_id;
		if ( isset( $cache[ $affiliate_id ] ) ) {
			return $cache[ $affiliate_id ];
		}
		$name      = '';
		$email     = '';
		$affiliate = $affiliate_id ? ( new WSAM_Affiliate() )->get( $affiliate_id ) : null;
		if ( $affiliate ) {
			$user = ! empty( $affiliate->user_id ) ? get_userdata( (int) $affiliate->user_id ) : false;
			if ( $user ) {
				$full  = trim( $user->first_name . ' ' . $user->last_name );
				$name  = '' !== $full ? $full : $user->display_name;
				$email = $user->user_email;
			}
			if ( '' === $email ) {
				$email = (string) $affiliate->payment_email;
			}
			if ( '' === $name ) {
				$name = (string) $affiliate->affiliate_code;
			}
		}
		$cache[ $affiliate_id ] = array( $name, $email );
		return $cache[ $affiliate_id ];
	}

	/**
	 * Customer name and billing phone for a WooCommerce order, cached per request.
	 *
	 * @since 1.8.7
	 * @param int $order_id Order ID.
	 * @return array { 0: customer name, 1: billing phone }
	 */
	private static function order_customer( $order_id ) {
		static $cache = array();
		$order_id = (int) $order_id;
		if ( isset( $cache[ $order_id ] ) ) {
			return $cache[ $order_id ];
		}
		list( $name, $phone ) = WSAM_Reports::order_customer( $order_id );
		$cache[ $order_id ] = array( self::safe_cell( $name ), self::safe_cell( $phone ) );
		return $cache[ $order_id ];
	}

	/**
	 * Format an amount with exactly 2 decimal places (no thousands separator,
	 * so spreadsheets still read it as a number).
	 *
	 * @since 1.8.7
	 * @param mixed $amount Amount.
	 * @return string
	 */
	private static function money( $amount ) {
		return number_format( (float) $amount, 2, '.', '' );
	}

	/**
	 * Stop customer-typed text being run as a spreadsheet formula
	 * (e.g. a name beginning with "="). Phone numbers starting with "+"
	 * followed by digits are left untouched.
	 *
	 * @since 1.8.7
	 * @param string $value Cell value.
	 * @return string
	 */
	private static function safe_cell( $value ) {
		$value = (string) $value;
		if ( '' === $value || preg_match( '/^\+?[0-9][0-9 ()\-]*$/', $value ) ) {
			return $value;
		}
		if ( in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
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
			case 'payouts_xlsx':
				self::export_payouts_xlsx( $args );
				break;
		}
	}

	/**
	 * Bank account number cell. Digits are written as ="digits" so Excel keeps
	 * long numbers and leading zeros as text.
	 *
	 * @since 1.18.0
	 * @param mixed $account Account number.
	 * @return string
	 */
	private static function account_cell( $account ) {
		$account = trim( (string) $account );
		return preg_match( '/^[0-9]+$/', $account ) ? '="' . $account . '"' : self::safe_cell( $account );
	}

	/**
	 * Export affiliates.
	 */
	private static function export_affiliates() {
		$rows      = ( new WSAM_Affiliate() )->query( array( 'per_page' => 100000 ) );
		$headers   = array( 'ID', 'Code', 'User ID', 'Status', 'Tier', 'Commission Type', 'Commission Rate', 'Affiliate Name', 'Phone', 'Payment Email', 'Bank Name', 'Bank Account Name', 'Bank Account Number', 'Created' );
		$data_rows = array();
		$groups    = class_exists( 'WSAM_Affiliate_Groups' ) ? new WSAM_Affiliate_Groups() : null;
		$tiers     = array();
		foreach ( $rows as $r ) {
			$tier     = '';
			$group_id = isset( $r->group_id ) ? (int) $r->group_id : 0;
			if ( $groups && $group_id ) {
				if ( ! array_key_exists( $group_id, $tiers ) ) {
					$group               = $groups->get( $group_id );
					$tiers[ $group_id ] = $group ? (string) $group->name : '';
				}
				$tier = $tiers[ $group_id ];
			}
			$phone = ! empty( $r->user_id ) ? (string) get_user_meta( (int) $r->user_id, WSAM_Affiliate::META_PHONE, true ) : '';

			$data_rows[] = array( $r->id, $r->affiliate_code, $r->user_id, $r->status, self::safe_cell( $tier ), $r->commission_type, $r->commission_rate, self::safe_cell( self::affiliate_contact( $r->id )[0] ), self::safe_cell( $phone ), $r->payment_email, self::safe_cell( $r->bank_name ), self::safe_cell( $r->bank_account_name ), self::account_cell( $r->bank_account_number ), $r->created_at );
		}
		self::output( 'wsam-affiliates-' . gmdate( 'Ymd' ) . '.csv', $headers, $data_rows );
	}

	/**
	 * Remark for a referral row: what was left out of the commission.
	 * Shipping is never commissionable; products excluded from commission
	 * (free gifts, tier exclusions, items outside the referral link) are listed.
	 * Uses the list saved when the referral was created; older referrals fall
	 * back to the affiliate's current settings.
	 *
	 * @since 1.17.0
	 * @param object $r        Referral row.
	 * @param float  $shipping Order shipping (incl. shipping tax).
	 * @return string
	 */
	private static function commission_remark( $r, $shipping ) {
		$labels = array(
			'gift' => __( 'free gift', 'woocommerce-smart-affiliate-manager' ),
			'tier' => __( 'excluded product/category for the affiliate tier', 'woocommerce-smart-affiliate-manager' ),
			'link' => __( 'not eligible for the affiliate link', 'woocommerce-smart-affiliate-manager' ),
		);

		$items = null;
		$order = ( $r->order_id && function_exists( 'wc_get_order' ) ) ? wc_get_order( (int) $r->order_id ) : false;
		if ( $order instanceof WC_Order ) {
			$saved = (string) $order->get_meta( WSAM_Tracking::EXCLUSIONS_META );
			if ( '' !== $saved ) {
				$decoded = json_decode( $saved, true );
				$items   = is_array( $decoded ) ? $decoded : null;
			}
			if ( null === $items ) {
				$affiliate = ( new WSAM_Affiliate() )->get( (int) $r->affiliate_id );
				$link      = $r->link_id ? ( new WSAM_Link_Manager() )->get( (int) $r->link_id ) : null;
				$items     = $affiliate ? ( new WSAM_Tracking() )->commission_exclusions( $order, $affiliate, $link ) : array();
			}
		}

		$parts = array();
		if ( isset( $r->referral_source ) && 'upline' === $r->referral_source ) {
			$parts[] = __( 'Upline bonus on the referred order.', 'woocommerce-smart-affiliate-manager' );
		}
		$parts[] = $shipping > 0
			/* translators: %s: shipping amount */
			? sprintf( __( 'Commission excludes shipping (%s).', 'woocommerce-smart-affiliate-manager' ), self::money( $shipping ) )
			: __( 'Commission excludes shipping.', 'woocommerce-smart-affiliate-manager' );

		if ( $items ) {
			$list = array();
			foreach ( $items as $it ) {
				$reason = isset( $labels[ $it['reason'] ] ) ? $labels[ $it['reason'] ] : $it['reason'];
				$list[] = sprintf( '%s x%d (%s)', $it['name'], (int) $it['qty'], $reason );
			}
			/* translators: %s: list of excluded items */
			$parts[] = sprintf( __( 'This order has products excluded from commission: %s.', 'woocommerce-smart-affiliate-manager' ), implode( '; ', $list ) );
		}
		return implode( ' ', $parts );
	}

	/**
	 * Export referrals.
	 *
	 * With `affiliate_ids` (an affiliate chosen in the Reports filter, or
	 * several ticked in the Reports list) the file starts with an
	 * "AFFILIATE BANK DETAILS" table, one row per affiliate with their bank
	 * details and commission totals, followed by a blank row and the
	 * "COMMISSION DETAILS" table. Without it the file is the plain list.
	 *
	 * @param array $args Query args.
	 */
	private static function export_referrals( $args ) {
		$ids = isset( $args['affiliate_ids'] ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) $args['affiliate_ids'] ) ) ) ) : array();
		unset( $args['affiliate_ids'] );

		$model = new WSAM_Referral();
		if ( $ids ) {
			$rows = array();
			foreach ( $ids as $aid ) {
				$rows = array_merge( $rows, $model->query( array_merge( array( 'per_page' => 100000 ), $args, array( 'affiliate_id' => $aid ) ) ) );
			}
		} else {
			$rows = $model->query( array_merge( array( 'per_page' => 100000 ), $args ) );
		}

		$headers   = array( 'ID', 'Affiliate Name', 'Affiliate Email', 'Order ID', 'Customer Name', 'Billing Phone', 'Source', 'Commission', 'Order Sub-total (excl. shipping)', 'Shipping', 'Order Total', 'Status', 'Created', 'Remark' );
		$data_rows = array();
		$totals    = array();
		foreach ( $rows as $r ) {
			$amounts     = WSAM_Reports::order_amounts( $r->order_id, (float) $r->order_total );
			$data_rows[] = array( $r->id, ...self::affiliate_contact( $r->affiliate_id ), $r->order_id, ...self::order_customer( $r->order_id ), $r->referral_source, self::money( $r->commission_amount ), self::money( $amounts['subtotal'] ), self::money( $amounts['shipping'] ), self::money( $amounts['total'] ), $r->status, $r->created_at, self::commission_remark( $r, $amounts['shipping'] ) );
			$aid = (int) $r->affiliate_id;
			if ( ! isset( $totals[ $aid ][ $r->status ] ) ) {
				$totals[ $aid ][ $r->status ] = 0.0;
			}
			$totals[ $aid ][ $r->status ] += (float) $r->commission_amount;
		}

		$preamble = array();
		$filename = 'wsam-referrals-' . gmdate( 'Ymd' ) . '.csv';
		if ( $ids ) {
			$preamble[] = array( 'AFFILIATE BANK DETAILS' );
			$preamble[] = array( 'Affiliate Name', 'Affiliate Email', 'Affiliate Code', 'Bank Name', 'Bank Account Name', 'Bank Account Number', 'Pending Commission', 'Approved Commission (to pay)', 'Paid Commission' );
			$codes      = array();
			foreach ( $ids as $aid ) {
				$affiliate = ( new WSAM_Affiliate() )->get( $aid );
				if ( ! $affiliate ) {
					continue;
				}
				$codes[]    = sanitize_file_name( (string) $affiliate->affiliate_code );
				$account    = $affiliate->bank_account_number;
				$preamble[] = array(
					...self::affiliate_contact( $aid ),
					self::safe_cell( $affiliate->affiliate_code ),
					self::safe_cell( $affiliate->bank_name ),
					self::safe_cell( $affiliate->bank_account_name ),
					self::account_cell( $account ),
					self::money( isset( $totals[ $aid ]['pending'] ) ? $totals[ $aid ]['pending'] : 0 ),
					self::money( isset( $totals[ $aid ]['approved'] ) ? $totals[ $aid ]['approved'] : 0 ),
					self::money( isset( $totals[ $aid ]['paid'] ) ? $totals[ $aid ]['paid'] : 0 ),
				);
			}
			$preamble[] = array( '' );
			$preamble[] = array( 'COMMISSION DETAILS' );
			$filename   = 'wsam-commission-' . ( 1 === count( $codes ) ? $codes[0] : 'selected-affiliates' ) . '-' . gmdate( 'Ymd' ) . '.csv';
		}
		self::output( $filename, $headers, $data_rows, $preamble );
	}

	/**
	 * Export links.
	 *
	 * @param array $args Query args.
	 */
	private static function export_links( $args ) {
		$rows      = ( new WSAM_Link_Manager() )->query( array_merge( array( 'per_page' => 100000 ), $args ) );
		$headers   = array( 'ID', 'Affiliate Name', 'Affiliate Email', 'Type', 'Slug', 'Product ID', 'Category ID', 'Discount Type', 'Discount', 'Clicks', 'Conversions', 'Status' );
		$data_rows = array();
		foreach ( $rows as $r ) {
			$data_rows[] = array( $r->id, ...self::affiliate_contact( $r->affiliate_id ), $r->link_type, $r->link_slug, $r->product_id, $r->category_id, $r->discount_type, $r->discount_amount, $r->clicks_count, $r->conversions_count, $r->status );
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
		$headers   = array( 'ID', 'Affiliate Name', 'Affiliate Email', 'Link ID', 'Referrer', 'Landing URL', 'Product ID', 'Category ID', 'Created' );
		$data_rows = array();
		foreach ( $rows as $r ) {
			$data_rows[] = array( $r->id, ...self::affiliate_contact( $r->affiliate_id ), $r->link_id, $r->referrer, $r->landing_url, $r->product_id, $r->category_id, $r->created_at );
		}
		self::output( 'wsam-clicks-' . gmdate( 'Ymd' ) . '.csv', $headers, $data_rows );
	}

	/**
	 * Export payouts.
	 *
	 * @param array $args Query args.
	 */
	private static function export_payouts( $args ) {
		list( $headers, $data_rows ) = self::payout_table( $args );
		self::output( 'wsam-payouts-' . gmdate( 'Ymd' ) . '.csv', $headers, $data_rows );
	}

	/**
	 * Export payouts as an Excel (.xlsx) file.
	 *
	 * @since 1.8.7
	 * @param array $args Query args (affiliate_id, status, date_from, date_to, ids).
	 */
	public static function export_payouts_xlsx( $args ) {
		list( $headers, $data_rows ) = self::payout_table( $args, false );
		WSAM_XLSX::output( 'wsam-payouts-' . gmdate( 'Ymd' ) . '.xlsx', $headers, $data_rows, array( 7 ), 'Payouts' );
	}

	/**
	 * Headers and rows for the payouts export.
	 *
	 * @since 1.8.7
	 * @param array $args     Query args.
	 * @param bool  $for_csv  Format amounts as text (CSV) rather than numbers (Excel).
	 * @return array { 0: headers, 1: rows }
	 */
	private static function payout_table( $args, $for_csv = true ) {
		$rows      = ( new WSAM_Payout() )->query( array_merge( array( 'per_page' => 100000 ), $args ) );
		$headers   = array( 'ID', 'Affiliate Name', 'Affiliate Email', 'Affiliate Code', 'Bank Name', 'Bank Account Name', 'Bank Account Number', 'Amount', 'Method', 'Status', 'Reference', 'Created', 'Paid At' );
		$data_rows = array();
		$model     = new WSAM_Affiliate();
		foreach ( $rows as $r ) {
			$a           = $model->get( $r->affiliate_id );
			$data_rows[] = array(
				(int) $r->id,
				...self::affiliate_contact( $r->affiliate_id ),
				$a ? $a->affiliate_code : '',
				$a ? $a->bank_name : '',
				$a ? $a->bank_account_name : '',
				$a ? $a->bank_account_number : '',
				$for_csv ? self::money( $r->payout_amount ) : round( (float) $r->payout_amount, 2 ),
				ucwords( str_replace( '_', ' ', (string) $r->payout_method ) ),
				ucfirst( (string) $r->payout_status ),
				(string) $r->payout_reference,
				$r->created_at,
				(string) $r->paid_at,
			);
		}
		return array( $headers, $data_rows );
	}
}
