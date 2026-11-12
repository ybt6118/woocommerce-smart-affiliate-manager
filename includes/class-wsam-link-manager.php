<?php
/**
 * Affiliate link model & CRUD.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Link_Manager
 */
class WSAM_Link_Manager {

	/**
	 * Valid link types.
	 *
	 * @return array
	 */
	public static function types() {
		return array( 'store', 'product', 'category', 'custom' );
	}

	/**
	 * Generate a unique link slug.
	 *
	 * @param string $preferred Optional preferred slug.
	 * @return string
	 */
	public function generate_slug( $preferred = '' ) {
		global $wpdb;
		$table = WSAM_Database::links();

		$base = $preferred ? sanitize_title( $preferred ) : substr( md5( uniqid( '', true ) ), 0, 10 );
		$slug = $base;
		$i    = 1;
		while ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE link_slug = %s", $slug ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL
			$slug = $base . '-' . $i;
			$i++;
		}
		return $slug;
	}

	/**
	 * Create a link.
	 *
	 * @param array $data Link fields.
	 * @return int|false
	 */
	public function create( array $data ) {
		global $wpdb;
		$table    = WSAM_Database::links();
		$settings = new WSAM_Settings();
		$now      = current_time( 'mysql' );

		$status = $settings->is_enabled( 'require_link_approval' ) ? 'pending' : 'active';

		$defaults = array(
			'affiliate_id'    => 0,
			'link_type'       => 'store',
			'target_url'      => '',
			'product_id'      => null,
			'category_id'     => null,
			'link_slug'       => $this->generate_slug(),
			'discount_type'   => 'none',
			'discount_amount' => 0,
			'commission_type' => 'default',
			'commission_rate' => null,
			'status'          => $status,
			'created_at'      => $now,
			'updated_at'      => $now,
		);
		$data = wp_parse_args( $data, $defaults );

		$type = in_array( $data['link_type'], self::types(), true ) ? $data['link_type'] : 'store';

		$result = $wpdb->insert(
			$table,
			array(
				'affiliate_id'    => absint( $data['affiliate_id'] ),
				'link_type'       => $type,
				'target_url'      => esc_url_raw( $data['target_url'] ),
				'product_id'      => $data['product_id'] ? absint( $data['product_id'] ) : null,
				'category_id'     => $data['category_id'] ? absint( $data['category_id'] ) : null,
				'link_slug'       => sanitize_title( $data['link_slug'] ),
				'discount_type'   => sanitize_key( $data['discount_type'] ),
				'discount_amount' => (float) $data['discount_amount'],
				'commission_type' => sanitize_key( $data['commission_type'] ),
				'commission_rate' => is_null( $data['commission_rate'] ) ? null : (float) $data['commission_rate'],
				'status'          => sanitize_key( $data['status'] ),
				'created_at'      => $data['created_at'],
				'updated_at'      => $data['updated_at'],
			),
			array( '%d', '%s', '%s', '%d', '%d', '%s', '%s', '%f', '%s', '%f', '%s', '%s', '%s' )
		);

		if ( ! $result ) {
			return false;
		}
		$id = (int) $wpdb->insert_id;
		do_action( 'wsam_link_created', $id, $data );
		return $id;
	}

	/**
	 * Update a link.
	 *
	 * @param int   $id   Link id.
	 * @param array $data Fields.
	 * @return bool
	 */
	public function update( $id, array $data ) {
		global $wpdb;
		$table   = WSAM_Database::links();
		$fields  = array();
		$formats = array();

		$map = array(
			'link_type'       => '%s',
			'target_url'      => '%s',
			'discount_type'   => '%s',
			'discount_amount' => '%f',
			'commission_type' => '%s',
			'commission_rate' => '%f',
			'status'          => '%s',
		);
		foreach ( $map as $key => $format ) {
			if ( ! array_key_exists( $key, $data ) ) {
				continue;
			}
			if ( in_array( $key, array( 'discount_amount', 'commission_rate' ), true ) ) {
				$fields[ $key ] = (float) $data[ $key ];
			} elseif ( 'target_url' === $key ) {
				$fields[ $key ] = esc_url_raw( $data[ $key ] );
			} else {
				$fields[ $key ] = sanitize_key( $data[ $key ] );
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
	 * Get a link by id.
	 *
	 * @param int $id Link id.
	 * @return object|null
	 */
	public function get( $id ) {
		global $wpdb;
		$table = WSAM_Database::links();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Whether a link has passed the admin-configured expiry window.
	 *
	 * Honors the `link_expiry_days` setting (0 = links never expire). Expired
	 * links are treated as inactive for tracking, discounts and attribution.
	 *
	 * @param object $link Link row.
	 * @return bool
	 */
	public function is_expired( $link ) {
		if ( ! is_object( $link ) || empty( $link->created_at ) ) {
			return false;
		}
		$days = (int) ( new WSAM_Settings() )->get( 'link_expiry_days', 0 );
		if ( $days <= 0 ) {
			return false;
		}
		$created = strtotime( $link->created_at );
		if ( ! $created ) {
			return false;
		}
		return time() > ( $created + ( $days * DAY_IN_SECONDS ) );
	}

	/**
	 * Get a link by slug.
	 *
	 * @param string $slug Link slug.
	 * @return object|null
	 */
	public function get_by_slug( $slug ) {
		global $wpdb;
		$table = WSAM_Database::links();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE link_slug = %s", sanitize_title( $slug ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Query links with filters.
	 *
	 * @param array $args Query args.
	 * @return array
	 */
	public function query( array $args = array() ) {
		global $wpdb;
		$table = WSAM_Database::links();

		$args = wp_parse_args(
			$args,
			array(
				'affiliate_id' => 0,
				'link_type'    => '',
				'status'       => '',
				'product_id'   => 0,
				'category_id'  => 0,
				'orderby'      => 'created_at',
				'order'        => 'DESC',
				'per_page'     => 20,
				'page'         => 1,
			)
		);

		$where  = 'WHERE 1=1';
		$params = array();
		if ( $args['affiliate_id'] ) {
			$where   .= ' AND affiliate_id = %d';
			$params[] = absint( $args['affiliate_id'] );
		}
		if ( $args['link_type'] && in_array( $args['link_type'], self::types(), true ) ) {
			$where   .= ' AND link_type = %s';
			$params[] = $args['link_type'];
		}
		if ( $args['status'] ) {
			$where   .= ' AND status = %s';
			$params[] = sanitize_key( $args['status'] );
		}
		if ( $args['product_id'] ) {
			$where   .= ' AND product_id = %d';
			$params[] = absint( $args['product_id'] );
		}
		if ( $args['category_id'] ) {
			$where   .= ' AND category_id = %d';
			$params[] = absint( $args['category_id'] );
		}

		$allowed = array( 'id', 'created_at', 'clicks_count', 'conversions_count' );
		$orderby = in_array( $args['orderby'], $allowed, true ) ? $args['orderby'] : 'created_at';
		$order   = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';

		$per_page = max( 1, absint( $args['per_page'] ) );
		$offset   = ( max( 1, absint( $args['page'] ) ) - 1 ) * $per_page;

		$sql   = "SELECT * FROM {$table} {$where} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
		$params[] = $per_page;
		$params[] = $offset;

		return $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Increment the click counter for a link.
	 *
	 * @param int $id Link id.
	 */
	public function increment_clicks( $id ) {
		global $wpdb;
		$table = WSAM_Database::links();
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET clicks_count = clicks_count + 1 WHERE id = %d", absint( $id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Increment the conversion counter for a link.
	 *
	 * @param int $id Link id.
	 */
	public function increment_conversions( $id ) {
		global $wpdb;
		$table = WSAM_Database::links();
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET conversions_count = conversions_count + 1 WHERE id = %d", absint( $id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Delete a link.
	 *
	 * @param int $id Link id.
	 * @return bool
	 */
	public function delete( $id ) {
		global $wpdb;
		$table = WSAM_Database::links();
		return false !== $wpdb->delete( $table, array( 'id' => absint( $id ) ), array( '%d' ) );
	}

	/**
	 * Build the clean shareable URL for a link row.
	 *
	 * Every generated link is now a clean text link — home_url('/its-slug') —
	 * instead of a target URL with a ?ref=&wsam_link= query string. Visiting it
	 * sets attribution and forwards the visitor to the link's real destination
	 * (see build_target_url() and WSAM_Tracking::capture_pretty_referral()).
	 *
	 * @param object $link           Link row.
	 * @param string $affiliate_code Affiliate code (unused; kept for compat).
	 * @return string
	 */
	public function build_url( $link, $affiliate_code = '' ) {
		unset( $affiliate_code );
		return home_url( '/' . rawurlencode( $link->link_slug ) );
	}

	/**
	 * The real destination a link forwards to (product / category / store).
	 *
	 * @param object $link Link row.
	 * @return string
	 */
	public function build_target_url( $link ) {
		$target = $link->target_url;
		if ( ! $target ) {
			if ( 'product' === $link->link_type && $link->product_id ) {
				$target = get_permalink( $link->product_id );
			} elseif ( 'category' === $link->link_type && $link->category_id ) {
				$target = get_term_link( (int) $link->category_id, 'product_cat' );
				if ( is_wp_error( $target ) ) {
					$target = home_url( '/' );
				}
			} else {
				$target = home_url( '/' );
			}
		}
		return $target ? $target : home_url( '/' );
	}
}
