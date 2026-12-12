<?php
/**
 * Referral model & CRUD.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Referral
 */
class WSAM_Referral {

	/**
	 * Valid referral statuses.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array( 'pending', 'approved', 'rejected', 'paid' );
	}

	/**
	 * Create a referral record.
	 *
	 * @param array $data Referral fields.
	 * @return int|false
	 */
	public function create( array $data ) {
		global $wpdb;
		$table = WSAM_Database::referrals();
		$now   = current_time( 'mysql' );

		$defaults = array(
			'affiliate_id'      => 0,
			'order_id'          => 0,
			'customer_id'       => 0,
			'link_id'           => null,
			'referral_source'   => 'cookie',
			'referral_url'      => '',
			'landing_page'      => '',
			'product_id'        => null,
			'category_id'       => null,
			'commission_amount' => 0,
			'order_total'       => 0,
			'status'            => 'pending',
			'flagged'           => 0,
			'created_at'        => $now,
			'updated_at'        => $now,
		);
		$data = wp_parse_args( $data, $defaults );

		$result = $wpdb->insert(
			$table,
			array(
				'affiliate_id'      => absint( $data['affiliate_id'] ),
				'order_id'          => absint( $data['order_id'] ),
				'customer_id'       => absint( $data['customer_id'] ),
				'link_id'           => $data['link_id'] ? absint( $data['link_id'] ) : null,
				'referral_source'   => sanitize_key( $data['referral_source'] ),
				'referral_url'      => esc_url_raw( $data['referral_url'] ),
				'landing_page'      => esc_url_raw( $data['landing_page'] ),
				'product_id'        => $data['product_id'] ? absint( $data['product_id'] ) : null,
				'category_id'       => $data['category_id'] ? absint( $data['category_id'] ) : null,
				'commission_amount' => (float) $data['commission_amount'],
				'order_total'       => (float) $data['order_total'],
				'status'            => sanitize_key( $data['status'] ),
				'flagged'           => $data['flagged'] ? 1 : 0,
				'created_at'        => $data['created_at'],
				'updated_at'        => $data['updated_at'],
			),
			array( '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%d', '%f', '%f', '%s', '%d', '%s', '%s' )
		);

		if ( ! $result ) {
			return false;
		}
		$id = (int) $wpdb->insert_id;

		do_action( 'wsam_referral_created', $id, $data );
		return $id;
	}

	/**
	 * Update a referral.
	 *
	 * @param int   $id   Referral id.
	 * @param array $data Fields.
	 * @return bool
	 */
	public function update( $id, array $data ) {
		global $wpdb;
		$table   = WSAM_Database::referrals();
		$fields  = array();
		$formats = array();

		$map = array(
			'commission_amount' => '%f',
			'order_total'       => '%f',
			'status'            => '%s',
			'flagged'           => '%d',
		);
		foreach ( $map as $key => $format ) {
			if ( ! array_key_exists( $key, $data ) ) {
				continue;
			}
			if ( 'status' === $key ) {
				$fields[ $key ] = sanitize_key( $data[ $key ] );
			} elseif ( 'flagged' === $key ) {
				$fields[ $key ] = $data[ $key ] ? 1 : 0;
			} else {
				$fields[ $key ] = (float) $data[ $key ];
			}
			$formats[] = $format;
		}
		if ( empty( $fields ) ) {
			return false;
		}
		$fields['updated_at'] = current_time( 'mysql' );
		$formats[]            = '%s';

		$result = $wpdb->update( $table, $fields, array( 'id' => absint( $id ) ), $formats, array( '%d' ) );
		return false !== $result;
	}

	/**
	 * Set referral status (and fire hook for notifications).
	 *
	 * @param int    $id     Referral id.
	 * @param string $status New status.
	 * @return bool
	 */
	public function set_status( $id, $status ) {
		if ( ! in_array( $status, self::statuses(), true ) ) {
			return false;
		}
		$ok = $this->update( $id, array( 'status' => $status ) );
		if ( $ok ) {
			do_action( 'wsam_referral_status_changed', absint( $id ), $status );
		}
		return $ok;
	}

	/**
	 * Get referral by id.
	 *
	 * @param int $id Referral id.
	 * @return object|null
	 */
	public function get( $id ) {
		global $wpdb;
		$table = WSAM_Database::referrals();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Get all referrals for an order.
	 *
	 * @param int $order_id Order id.
	 * @return array
	 */
	public function get_by_order( $order_id ) {
		global $wpdb;
		$table = WSAM_Database::referrals();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE order_id = %d", absint( $order_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Query referrals with filters.
	 *
	 * @param array $args Query args.
	 * @return array
	 */
	public function query( array $args = array() ) {
		global $wpdb;
		$table = WSAM_Database::referrals();

		$args = wp_parse_args(
			$args,
			array(
				'affiliate_id' => 0,
				'status'       => '',
				'date_from'    => '',
				'date_to'      => '',
				'orderby'      => 'created_at',
				'order'        => 'DESC',
				'per_page'     => 20,
				'page'         => 1,
				'ids_only'     => false,
			)
		);

		$where  = 'WHERE 1=1';
		$params = array();

		if ( $args['affiliate_id'] ) {
			$where   .= ' AND affiliate_id = %d';
			$params[] = absint( $args['affiliate_id'] );
		}
		if ( $args['status'] && in_array( $args['status'], self::statuses(), true ) ) {
			$where   .= ' AND status = %s';
			$params[] = $args['status'];
		}
		if ( $args['date_from'] ) {
			$where   .= ' AND created_at >= %s';
			$params[] = $args['date_from'] . ' 00:00:00';
		}
		if ( $args['date_to'] ) {
			$where   .= ' AND created_at <= %s';
			$params[] = $args['date_to'] . ' 23:59:59';
		}

		$where .= self::listed_sql( $table );

		$allowed = array( 'id', 'created_at', 'commission_amount', 'order_total', 'status' );
		$orderby = in_array( $args['orderby'], $allowed, true ) ? $args['orderby'] : 'created_at';
		$order   = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';

		$per_page = max( 1, absint( $args['per_page'] ) );
		$offset   = ( max( 1, absint( $args['page'] ) ) - 1 ) * $per_page;

		$select = $args['ids_only'] ? 'id' : '*';
		$sql    = "SELECT {$select} FROM {$table} {$where} ORDER BY {$orderby} {$order}, id {$order} LIMIT %d OFFSET %d";
		$params[] = $per_page;
		$params[] = $offset;

		$prepared = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $wpdb->get_results( $prepared );
	}

	/**
	 * WooCommerce order statuses that are entitled to commission.
	 *
	 * @since 1.24.1
	 *
	 * @return string[] Status slugs without the "wc-" prefix.
	 */
	public static function commission_order_statuses() {
		/**
		 * Filters the order statuses whose referrals appear in commission lists and totals.
		 *
		 * @since 1.24.1
		 *
		 * @param string[] $statuses Status slugs without the "wc-" prefix.
		 */
		return array_map( 'sanitize_key', (array) apply_filters( 'wsam_commission_order_statuses', array( 'processing', 'completed' ) ) );
	}

	/**
	 * SQL condition keeping only referrals that belong in the commission list:
	 * the order is Processing or Completed. Failed, cancelled and refunded
	 * orders are never listed, even if the commission was already paid.
	 *
	 * @since 1.24.1
	 *
	 * @param string $ref Referrals table name or alias.
	 * @return string SQL starting with " AND", safe to pass through $wpdb->prepare().
	 */
	public static function listed_sql( $ref ) {
		global $wpdb;
		if ( ! function_exists( 'wc_get_order' ) ) {
			return '';
		}
		$statuses = array();
		foreach ( self::commission_order_statuses() as $status ) {
			$statuses[] = "'" . esc_sql( 'wc-' . $status ) . "'";
		}
		$in   = $statuses ? implode( ',', $statuses ) : "''";
		$util = 'Automattic\\WooCommerce\\Utilities\\OrderUtil';
		if ( class_exists( $util ) && $util::custom_orders_table_usage_is_enabled() ) {
			$exists = "SELECT 1 FROM {$wpdb->prefix}wc_orders o WHERE o.id = {$ref}.order_id AND o.status IN ({$in})";
		} else {
			$exists = "SELECT 1 FROM {$wpdb->posts} o WHERE o.ID = {$ref}.order_id AND o.post_status IN ({$in})";
		}
		return " AND EXISTS ( {$exists} )";
	}

	/**
	 * Whether a referral belongs in the commission list (see listed_sql()).
	 *
	 * @since 1.24.1
	 *
	 * @param object $referral Referral row.
	 * @return bool
	 */
	public static function is_listed( $referral ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return true;
		}
		$order = $referral->order_id ? wc_get_order( (int) $referral->order_id ) : false;
		return $order && $order->has_status( self::commission_order_statuses() );
	}

	/**
	 * Status text to show for a referral: the WooCommerce order status, with
	 * the commission state added only when it is not the normal one
	 * (Processing = waiting, Completed = approved).
	 *
	 * @since 1.24.1
	 *
	 * @param object $referral Referral row.
	 * @return string
	 */
	public static function status_label( $referral ) {
		$order = ( $referral->order_id && function_exists( 'wc_get_order' ) ) ? wc_get_order( (int) $referral->order_id ) : false;
		if ( ! $order ) {
			return ucfirst( $referral->status );
		}
		$label  = wc_get_order_status_name( $order->get_status() );
		$normal = 'completed' === $order->get_status() ? 'approved' : 'pending';
		$extra  = array(
			'paid'     => __( 'Paid', 'woocommerce-smart-affiliate-manager' ),
			'rejected' => __( 'Rejected', 'woocommerce-smart-affiliate-manager' ),
			'approved' => __( 'Approved', 'woocommerce-smart-affiliate-manager' ),
			'pending'  => __( 'Not approved', 'woocommerce-smart-affiliate-manager' ),
		);
		if ( $referral->status !== $normal && isset( $extra[ $referral->status ] ) ) {
			$label .= ' (' . $extra[ $referral->status ] . ')';
		}
		return $label;
	}

	/**
	 * Sum commission amounts for an affiliate filtered by status.
	 *
	 * @param int    $affiliate_id Affiliate id (0 for all).
	 * @param string $status       Status filter ('' for all).
	 * @return float
	 */
	public function sum_commission( $affiliate_id = 0, $status = '' ) {
		global $wpdb;
		$table  = WSAM_Database::referrals();
		$where  = 'WHERE 1=1';
		$params = array();
		if ( $affiliate_id ) {
			$where   .= ' AND affiliate_id = %d';
			$params[] = absint( $affiliate_id );
		}
		if ( $status && in_array( $status, self::statuses(), true ) ) {
			$where   .= ' AND status = %s';
			$params[] = $status;
		}
		$where .= self::listed_sql( $table );
		$sql = "SELECT COALESCE(SUM(commission_amount),0) FROM {$table} {$where}";
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		return (float) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Count every row listed for an affiliate, bonus rows included, so that
	 * paging matches what query() returns.
	 *
	 * @since 1.24.0
	 *
	 * @param int $affiliate_id Affiliate id.
	 * @return int
	 */
	public function count_rows( $affiliate_id ) {
		global $wpdb;
		$table = WSAM_Database::referrals();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE affiliate_id = %d" . self::listed_sql( $table ), absint( $affiliate_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Count referrals.
	 *
	 * @param int    $affiliate_id Affiliate id (0 for all).
	 * @param string $status       Status filter.
	 * @return int
	 */
	public function count( $affiliate_id = 0, $status = '' ) {
		global $wpdb;
		$table  = WSAM_Database::referrals();
		$where  = 'WHERE 1=1';
		$params = array();
		if ( $affiliate_id ) {
			$where   .= ' AND affiliate_id = %d';
			$params[] = absint( $affiliate_id );
		}
		if ( $status && in_array( $status, self::statuses(), true ) ) {
			$where   .= ' AND status = %s';
			$params[] = $status;
		}
		$where .= self::listed_sql( $table );
		// Bonus rows (e.g. add-on upline commission) are not orders the
		// affiliate referred themselves.
		$bonus = self::bonus_sources();
		if ( $bonus ) {
			$where .= ' AND referral_source NOT IN (' . implode( ',', array_fill( 0, count( $bonus ), '%s' ) ) . ')';
			$params = array_merge( $params, $bonus );
		}
		$sql = "SELECT COUNT(*) FROM {$table} {$where}";
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Referral sources that are "bonus" rows riding on another affiliate's
	 * sale (not orders the affiliate referred themselves). Empty in core;
	 * add-ons register their own source via the filter.
	 *
	 * @since 1.8.14
	 * @return string[]
	 */
	public static function bonus_sources() {
		/**
		 * Filter the bonus referral sources.
		 *
		 * @param string[] $sources Sources, e.g. array( 'upline' ).
		 */
		return array_values( array_filter( array_map( 'strval', (array) apply_filters( 'wsam_bonus_referral_sources', array() ) ) ) );
	}

	/**
	 * Whether a referral row (or referral data array) is a bonus row.
	 *
	 * @since 1.8.14
	 * @param object|array $referral Referral row or data.
	 * @return bool
	 */
	public static function is_bonus_referral( $referral ) {
		$source = is_array( $referral ) ? ( isset( $referral['referral_source'] ) ? $referral['referral_source'] : '' ) : ( isset( $referral->referral_source ) ? $referral->referral_source : '' );
		return '' !== (string) $source && in_array( (string) $source, self::bonus_sources(), true );
	}

	/**
	 * Small note shown under a referral's commission (admin list, order box,
	 * affiliate portal). Empty in core; add-ons describe their bonus rows.
	 *
	 * @since 1.8.14
	 * @param object $referral Referral row.
	 * @param string $context  'admin' or 'portal'.
	 * @return string Plain text.
	 */
	public static function commission_note( $referral, $context = 'admin' ) {
		/**
		 * Filter the note shown under a referral's commission.
		 *
		 * @param string $note     Plain-text note ('' for none).
		 * @param object $referral Referral row.
		 * @param string $context  'admin' or 'portal'.
		 */
		return (string) apply_filters( 'wsam_referral_commission_note', '', $referral, $context );
	}
}
