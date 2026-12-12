<?php
/**
 * Payout model & CRUD.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Payout
 */
class WSAM_Payout {

	/**
	 * Valid payout statuses.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array( 'pending', 'processing', 'paid', 'failed' );
	}

	/**
	 * Create a payout record.
	 *
	 * @param array $data Payout fields.
	 * @return int|false
	 */
	public function create( array $data ) {
		// Hard gate: an affiliate paid in store credit can never have a cash
		// payout batch created for them, however the batch was requested.
		if ( ! empty( $data['affiliate_id'] ) ) {
			$method = isset( $data['payout_method'] ) ? $data['payout_method'] : '';
			if ( ! apply_filters( 'wsam_affiliate_payout_eligible', true, absint( $data['affiliate_id'] ), $method ) ) {
				return false;
			}
		}

		global $wpdb;
		$table = WSAM_Database::payouts();
		$now   = current_time( 'mysql' );

		$defaults = array(
			'affiliate_id'     => 0,
			'payout_amount'    => 0,
			'payout_method'    => 'bank_transfer',
			'payout_status'    => 'pending',
			'payout_reference' => '',
			'referral_ids'     => array(),
			'notes'            => '',
			'created_at'       => $now,
			'paid_at'          => null,
		);
		$data = wp_parse_args( $data, $defaults );

		$referral_ids = is_array( $data['referral_ids'] ) ? array_map( 'absint', $data['referral_ids'] ) : array();

		$result = $wpdb->insert(
			$table,
			array(
				'affiliate_id'     => absint( $data['affiliate_id'] ),
				'payout_amount'    => (float) $data['payout_amount'],
				'payout_method'    => sanitize_key( $data['payout_method'] ),
				'payout_status'    => sanitize_key( $data['payout_status'] ),
				'payout_reference' => sanitize_text_field( $data['payout_reference'] ),
				'referral_ids'     => wp_json_encode( $referral_ids ),
				'notes'            => sanitize_textarea_field( $data['notes'] ),
				'created_at'       => $data['created_at'],
				'paid_at'          => $data['paid_at'],
			),
			array( '%d', '%f', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $result ) {
			return false;
		}
		$id = (int) $wpdb->insert_id;
		do_action( 'wsam_payout_created', $id, $data );
		return $id;
	}

	/**
	 * Mark a payout as paid, update its referrals to "paid".
	 *
	 * @param int    $id        Payout id.
	 * @param string $reference Payment reference.
	 * @return bool
	 */
	public function mark_paid( $id, $reference = '' ) {
		global $wpdb;
		$table  = WSAM_Database::payouts();
		$payout = $this->get( $id );
		if ( ! $payout ) {
			return false;
		}

		// Idempotency guard: never process an already-paid payout twice
		// (would otherwise re-fire wsam_payout_paid and, e.g., re-issue store
		// credit).
		if ( 'paid' === $payout->payout_status ) {
			return true;
		}

		$result = $wpdb->update(
			$table,
			array(
				'payout_status'    => 'paid',
				'payout_reference' => sanitize_text_field( $reference ),
				'paid_at'          => current_time( 'mysql' ),
			),
			array( 'id' => absint( $id ) ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);

		// Flip ONLY still-approved referrals to paid. Referrals that were
		// reversed (e.g. the order was refunded after the batch was created)
		// are skipped so we never record paying for a reversed sale. Each flip
		// is an atomic status-guarded UPDATE so a concurrent reversal cannot be
		// paid. The payout is then reconciled to what was actually paid.
		$referral_ids = json_decode( $payout->referral_ids, true );
		if ( is_array( $referral_ids ) && $referral_ids ) {
			$ref_table  = WSAM_Database::referrals();
			$referral   = new WSAM_Referral();
			$paid_ids   = array();
			$paid_total = 0.0;
			foreach ( $referral_ids as $rid ) {
				$ref = $referral->get( $rid );
				if ( ! $ref ) {
					continue;
				}
				$affected = $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$ref_table} SET status = 'paid', updated_at = %s WHERE id = %d AND status = 'approved'", // phpcs:ignore WordPress.DB.PreparedSQL
						current_time( 'mysql' ),
						absint( $rid )
					)
				);
				if ( $affected ) {
					$paid_ids[]  = (int) $rid;
					$paid_total += (float) $ref->commission_amount;
					do_action( 'wsam_referral_status_changed', absint( $rid ), 'paid' );
				}
			}

			$wpdb->update(
				$table,
				array(
					'payout_amount' => $paid_total,
					'referral_ids'  => wp_json_encode( $paid_ids ),
				),
				array( 'id' => absint( $id ) ),
				array( '%f', '%s' ),
				array( '%d' )
			);
		}

		if ( false !== $result ) {
			do_action( 'wsam_payout_paid', absint( $id ), $payout );
		}
		return false !== $result;
	}

	/**
	 * Sum the commission of a set of referral ids.
	 *
	 * @param array $ids Referral ids.
	 * @return float
	 */
	private function sum_referrals( array $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( empty( $ids ) ) {
			return 0.0;
		}
		$ref_table    = WSAM_Database::referrals();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$sql          = "SELECT COALESCE(SUM(commission_amount),0) FROM {$ref_table} WHERE id IN ({$placeholders})";
		return (float) $wpdb->get_var( $wpdb->prepare( $sql, $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Referral ids that are already attached to an open (unpaid) payout batch.
	 * Used to prevent the same referral being batched into two payouts.
	 *
	 * @return int[]
	 */
	public function open_payout_referral_ids() {
		global $wpdb;
		$table = WSAM_Database::payouts();
		$rows  = $wpdb->get_results( "SELECT referral_ids FROM {$table} WHERE payout_status IN ('pending','processing')" ); // phpcs:ignore WordPress.DB.PreparedSQL,WordPress.DB.DirectDatabaseQuery
		$ids   = array();
		foreach ( (array) $rows as $row ) {
			$decoded = json_decode( $row->referral_ids, true );
			if ( is_array( $decoded ) ) {
				foreach ( $decoded as $rid ) {
					$ids[] = (int) $rid;
				}
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Remove a referral from any open (pending/processing) payout batch and
	 * re-total that payout. Called when a referral is reversed after a batch
	 * has already been generated but not yet paid.
	 *
	 * @param int $referral_id Referral id.
	 * @return void
	 */
	public function remove_referral( $referral_id ) {
		global $wpdb;
		$table       = WSAM_Database::payouts();
		$referral_id = absint( $referral_id );
		if ( ! $referral_id ) {
			return;
		}

		$rows = $wpdb->get_results( "SELECT * FROM {$table} WHERE payout_status IN ('pending','processing')" ); // phpcs:ignore WordPress.DB.PreparedSQL,WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $rows as $payout ) {
			$ids = json_decode( $payout->referral_ids, true );
			if ( ! is_array( $ids ) ) {
				continue;
			}
			$ids = array_map( 'absint', $ids );
			if ( ! in_array( $referral_id, $ids, true ) ) {
				continue;
			}

			$ids        = array_values( array_diff( $ids, array( $referral_id ) ) );
			$new_amount = $this->sum_referrals( $ids );

			$wpdb->update(
				$table,
				array(
					'payout_amount' => $new_amount,
					'referral_ids'  => wp_json_encode( $ids ),
				),
				array( 'id' => (int) $payout->id ),
				array( '%f', '%s' ),
				array( '%d' )
			);

			do_action( 'wsam_payout_referral_removed', (int) $payout->id, $referral_id );
		}
	}

	/**
	 * Update payout status.
	 *
	 * @param int    $id     Payout id.
	 * @param string $status Status.
	 * @return bool
	 */
	public function set_status( $id, $status ) {
		global $wpdb;
		if ( ! in_array( $status, self::statuses(), true ) ) {
			return false;
		}
		if ( 'paid' === $status ) {
			return $this->mark_paid( $id );
		}
		$table = WSAM_Database::payouts();
		return false !== $wpdb->update( $table, array( 'payout_status' => $status ), array( 'id' => absint( $id ) ), array( '%s' ), array( '%d' ) );
	}

	/**
	 * Get a payout by id.
	 *
	 * @param int $id Payout id.
	 * @return object|null
	 */
	public function get( $id ) {
		global $wpdb;
		$table = WSAM_Database::payouts();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Query payouts.
	 *
	 * @param array $args Query args.
	 * @return array
	 */
	public function query( array $args = array() ) {
		global $wpdb;
		$table = WSAM_Database::payouts();

		$args = wp_parse_args(
			$args,
			array(
				'per_page' => 20,
				'page'     => 1,
			)
		);
		list( $where, $params ) = $this->build_where( $args );

		$per_page = max( 1, absint( $args['per_page'] ) );
		$offset   = ( max( 1, absint( $args['page'] ) ) - 1 ) * $per_page;

		$sql   = "SELECT * FROM {$table} {$where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";
		$params[] = $per_page;
		$params[] = $offset;

		return $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Count payouts matching the same filters as query().
	 *
	 * @since 1.8.7
	 * @param array $args Filters.
	 * @return int
	 */
	public function count_filtered( array $args = array() ) {
		global $wpdb;
		$table                  = WSAM_Database::payouts();
		list( $where, $params ) = $this->build_where( $args );
		$sql                    = "SELECT COUNT(*) FROM {$table} {$where}";
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * WHERE clause for payout filters: affiliate_id, status, date_from,
	 * date_to (Y-m-d, on the created date) and ids (array of payout IDs).
	 *
	 * @since 1.8.7
	 * @param array $args Filters.
	 * @return array { 0: where SQL, 1: params }
	 */
	private function build_where( array $args ) {
		$args   = wp_parse_args(
			$args,
			array(
				'affiliate_id' => 0,
				'status'       => '',
				'date_from'    => '',
				'date_to'      => '',
				'ids'          => array(),
			)
		);
		$where  = 'WHERE 1=1';
		$params = array();
		if ( $args['affiliate_id'] ) {
			$where   .= ' AND affiliate_id = %d';
			$params[] = absint( $args['affiliate_id'] );
		}
		if ( $args['status'] && in_array( $args['status'], self::statuses(), true ) ) {
			$where   .= ' AND payout_status = %s';
			$params[] = $args['status'];
		}
		if ( $args['date_from'] && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $args['date_from'] ) ) {
			$where   .= ' AND created_at >= %s';
			$params[] = $args['date_from'] . ' 00:00:00';
		}
		if ( $args['date_to'] && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $args['date_to'] ) ) {
			$where   .= ' AND created_at <= %s';
			$params[] = $args['date_to'] . ' 23:59:59';
		}
		$ids = array_filter( array_map( 'absint', (array) $args['ids'] ) );
		if ( $ids ) {
			$where .= ' AND id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
			$params = array_merge( $params, $ids );
		}
		return array( $where, $params );
	}

	/**
	 * Generate a payout batch for an affiliate from approved (unpaid) referrals.
	 *
	 * @param int    $affiliate_id Affiliate id.
	 * @param string $method       Payout method.
	 * @return int|false Payout id or false when nothing to pay.
	 */
	public function generate_batch( $affiliate_id, $method = 'bank_transfer' ) {
		global $wpdb;
		$ref_table = WSAM_Database::referrals();

		/**
		 * Whether this affiliate may be paid in a cash payout batch at all.
		 * Store-credit programmes (e.g. Share & Earn customer sharers) return
		 * false here so their commission is never also paid out as money.
		 *
		 * @param bool   $eligible     Whether a batch may be generated.
		 * @param int    $affiliate_id Affiliate id.
		 * @param string $method       Requested payout method.
		 */
		if ( ! apply_filters( 'wsam_affiliate_payout_eligible', true, absint( $affiliate_id ), $method ) ) {
			return false;
		}

		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, commission_amount FROM {$ref_table} WHERE affiliate_id = %d AND status = 'approved'" . WSAM_Referral::listed_sql( $ref_table ), absint( $affiliate_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $rows ) {
			return false;
		}

		// Exclude referrals already sitting in an unpaid payout batch so the
		// same commission can never be batched (and paid) twice.
		$already_batched = $this->open_payout_referral_ids();

		$total = 0;
		$ids   = array();
		foreach ( $rows as $row ) {
			if ( in_array( (int) $row->id, $already_batched, true ) ) {
				continue;
			}
			$total += (float) $row->commission_amount;
			$ids[]  = (int) $row->id;
		}

		if ( empty( $ids ) ) {
			return false;
		}

		return $this->create(
			array(
				'affiliate_id'  => $affiliate_id,
				'payout_amount' => $total,
				'payout_method' => $method,
				'payout_status' => 'pending',
				'referral_ids'  => $ids,
			)
		);
	}
}
