<?php
/**
 * Affiliate tiers / groups.
 *
 * Groups define a commission type + rate and an optional link limit. Affiliates
 * assigned to a group inherit those values when they have no per-affiliate
 * override, sitting between the affiliate-level and global-default commission.
 *
 * Since 1.7.3 a tier can also carry a customer discount: customers referred by
 * an affiliate in the tier get that discount on every cart item. If an item is
 * also discounted by a link discount or admin Discount Rule, the lowest price
 * wins — discounts never stack. Exception (since 1.8.10): items inside a
 * WooCommerce Product Bundle get the tier discount on top of the bundle price.
 *
 * Since 1.8.0 a tier can also give a free gift product (see WSAM_Tier_Gift).
 *
 * Since 1.21.0 a tier can have campaign periods: a start and end date with
 * their own commission and customer discount. While a campaign is active it
 * replaces the tier's normal commission and/or discount; outside every
 * campaign the tier's normal values apply.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Affiliate_Groups
 */
class WSAM_Affiliate_Groups {

	const MENU_SLUG    = 'wsam-tiers';
	const SAVE_ACTION  = 'wsam_save_group';
	const DELETE_ACTION = 'wsam_delete_group';
	const ASSIGN_ACTION = 'wsam_assign_groups';
	const CAP          = 'wsam_manage_affiliates';

	/**
	 * Name of the campaign that set the commission rate resolved last (empty
	 * when the rate did not come from a tier campaign). WSAM_Tracking resets it
	 * before each rate lookup and reads it to record the campaign on the order.
	 *
	 * @since 1.22.0
	 * @var string
	 */
	public static $last_campaign = '';

	/**
	 * Register hooks.
	 */
	public function init() {
		add_filter( 'wsam_resolve_commission_rate', array( $this, 'filter_rate' ), 10, 4 );
		add_filter( 'wsam_affiliate_max_links', array( $this, 'filter_max_links' ), 10, 2 );

		// Customer discount — runs after link discounts (20) and admin rules (25).
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_customer_discount' ), 30, 1 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'cart_item_label' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'save_line_item_meta' ), 20, 4 );

		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ), 20 );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::DELETE_ACTION, array( $this, 'handle_delete' ) );
		add_action( 'admin_post_' . self::ASSIGN_ACTION, array( $this, 'handle_assign' ) );
	}

	/* --------------------------------------------------------------------- *
	 *  CRUD
	 * --------------------------------------------------------------------- */

	/**
	 * @param int $id Group id.
	 * @return object|null
	 */
	public function get( $id ) {
		global $wpdb;
		$table = WSAM_Database::groups();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Clean up a raw list of gifts. Rows without a product are dropped, quantity
	 * is at least 1 and the same product listed twice is merged.
	 *
	 * @param mixed $raw Array of array( product_id, qty ).
	 * @return array List of array( 'product_id' => int, 'qty' => int ).
	 */
	public static function sanitize_gifts( $raw ) {
		$out = array();
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$pid = isset( $row['product_id'] ) ? absint( $row['product_id'] ) : 0;
			if ( ! $pid ) {
				continue;
			}
			$qty = isset( $row['qty'] ) ? max( 1, (int) $row['qty'] ) : 1;
			if ( isset( $out[ $pid ] ) ) {
				$out[ $pid ]['qty'] += $qty;
			} else {
				$out[ $pid ] = array(
					'product_id' => $pid,
					'qty'        => $qty,
				);
			}
		}
		return array_values( $out );
	}

	/**
	 * The free gifts of a tier (several since 1.12.0; older tiers have one).
	 *
	 * @param object|null $group Group row.
	 * @return array List of array( 'product_id' => int, 'qty' => int ).
	 */
	public static function get_gifts( $group ) {
		if ( ! $group ) {
			return array();
		}
		if ( ! empty( $group->gifts ) ) {
			$decoded = json_decode( (string) $group->gifts, true );
			if ( is_array( $decoded ) ) {
				return self::sanitize_gifts( $decoded );
			}
		}
		if ( ! empty( $group->gift_product_id ) ) {
			return self::sanitize_gifts( array( array( 'product_id' => $group->gift_product_id, 'qty' => isset( $group->gift_qty ) ? $group->gift_qty : 1 ) ) );
		}
		return array();
	}

	/**
	 * @return array
	 */
	public function all() {
		global $wpdb;
		$table = WSAM_Database::groups();
		return $wpdb->get_results( "SELECT * FROM {$table} ORDER BY name ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Create or update a group.
	 *
	 * @param array $data Group data (may include id).
	 * @return int Group id.
	 */
	public function save( array $data ) {
		global $wpdb;
		$table = WSAM_Database::groups();
		$now   = current_time( 'mysql' );

		// Several gifts: stored as JSON in `gifts`; the first one is mirrored into
		// the legacy gift_product_id / gift_qty columns for backward compatibility.
		if ( array_key_exists( 'gifts', $data ) ) {
			$gifts                   = self::sanitize_gifts( $data['gifts'] );
			$data['gifts']           = $gifts ? wp_json_encode( $gifts ) : '';
			$data['gift_product_id'] = $gifts ? $gifts[0]['product_id'] : 0;
			$data['gift_qty']        = $gifts ? $gifts[0]['qty'] : 1;
		} elseif ( array_key_exists( 'gift_product_id', $data ) ) {
			$gifts         = self::sanitize_gifts( array( array( 'product_id' => $data['gift_product_id'], 'qty' => isset( $data['gift_qty'] ) ? $data['gift_qty'] : 1 ) ) );
			$data['gifts'] = $gifts ? wp_json_encode( $gifts ) : '';
		}

		// Campaign periods: stored as JSON in `campaigns`.
		if ( array_key_exists( 'campaigns', $data ) ) {
			$campaigns         = self::sanitize_campaigns( $data['campaigns'] );
			$data['campaigns'] = $campaigns ? wp_json_encode( $campaigns ) : '';
		}

		$fields = array(
			'name'            => isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '',
			'commission_type' => ( isset( $data['commission_type'] ) && 'fixed' === $data['commission_type'] ) ? 'fixed' : 'percentage',
			'commission_rate' => isset( $data['commission_rate'] ) ? (float) $data['commission_rate'] : 0,
			'max_links'       => isset( $data['max_links'] ) ? (int) $data['max_links'] : -1,
			'customer_discount_type'  => ( isset( $data['customer_discount_type'] ) && 'fixed' === $data['customer_discount_type'] ) ? 'fixed' : 'percentage',
			'customer_discount_value' => isset( $data['customer_discount_value'] ) ? max( 0.0, (float) $data['customer_discount_value'] ) : 0,
			'gift_product_id' => isset( $data['gift_product_id'] ) ? absint( $data['gift_product_id'] ) : 0,
			'gift_qty'        => isset( $data['gift_qty'] ) ? max( 1, (int) $data['gift_qty'] ) : 1,
			'gift_min_spend'  => isset( $data['gift_min_spend'] ) ? max( 0.0, (float) $data['gift_min_spend'] ) : 0,
			'gifts'           => isset( $data['gifts'] ) ? (string) $data['gifts'] : '',
			'excluded_products'   => self::ids_to_string( isset( $data['excluded_products'] ) ? $data['excluded_products'] : array() ),
			'excluded_categories' => self::ids_to_string( isset( $data['excluded_categories'] ) ? $data['excluded_categories'] : array() ),
			'campaigns'       => isset( $data['campaigns'] ) ? (string) $data['campaigns'] : '',
			'updated_at'      => $now,
		);
		if ( 'percentage' === $fields['customer_discount_type'] && $fields['customer_discount_value'] > 100 ) {
			$fields['customer_discount_value'] = 100;
		}
		$formats = array( '%s', '%s', '%f', '%d', '%s', '%f', '%d', '%d', '%f', '%s', '%s', '%s', '%s', '%s' );

		if ( ! empty( $data['id'] ) ) {
			// Partial update: only touch the columns the caller supplied, so e.g.
			// Share & Earn re-saving its group's rate keeps the tier's discount and gift.
			$upd_fields  = array();
			$upd_formats = array();
			$i           = 0;
			foreach ( $fields as $col => $val ) {
				if ( 'updated_at' === $col || array_key_exists( $col, $data ) ) {
					$upd_fields[ $col ] = $val;
					$upd_formats[]      = $formats[ $i ];
				}
				++$i;
			}
			$wpdb->update( $table, $upd_fields, array( 'id' => absint( $data['id'] ) ), $upd_formats, array( '%d' ) );
			return (int) $data['id'];
		}

		$fields['created_at'] = $now;
		$formats[]            = '%s';
		$wpdb->insert( $table, $fields, $formats );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete a group and unassign its affiliates.
	 *
	 * @param int $id Group id.
	 */
	public function delete( $id ) {
		global $wpdb;
		$id = absint( $id );
		$wpdb->delete( WSAM_Database::groups(), array( 'id' => $id ), array( '%d' ) );
		// Detach affiliates from the deleted group.
		$wpdb->update( WSAM_Database::affiliates(), array( 'group_id' => 0 ), array( 'group_id' => $id ), array( '%d' ), array( '%d' ) );
	}

	/* --------------------------------------------------------------------- *
	 *  Campaign periods (since 1.21.0)
	 * --------------------------------------------------------------------- */

	/**
	 * A valid Y-m-d date, or an empty string.
	 *
	 * @param mixed $date Raw value.
	 * @return string
	 */
	private static function clean_date( $date ) {
		$date = is_scalar( $date ) ? trim( (string) $date ) : '';
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return $date;
		}
		return '';
	}

	/**
	 * A non-negative number, or null when the value is empty / not numeric.
	 *
	 * @param mixed $value Raw value.
	 * @return float|null
	 */
	private static function clean_number( $value ) {
		if ( is_null( $value ) || ! is_scalar( $value ) ) {
			return null;
		}
		$value = trim( (string) $value );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return null;
		}
		return max( 0.0, (float) $value );
	}

	/**
	 * Clean up a raw list of campaign periods.
	 *
	 * A campaign needs at least one date and at least one value (commission
	 * rate or customer discount). An empty value means "keep the tier's normal
	 * value"; 0 means "none". Start and end dates are inclusive.
	 *
	 * @param mixed $raw List of rows (label, start, end, commission_type, commission_rate, discount_type, discount_value).
	 * @return array Clean list, sorted by start date.
	 */
	public static function sanitize_campaigns( $raw ) {
		$out = array();
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$start = self::clean_date( isset( $row['start'] ) ? $row['start'] : '' );
			$end   = self::clean_date( isset( $row['end'] ) ? $row['end'] : '' );
			if ( '' === $start && '' === $end ) {
				continue;
			}
			if ( '' !== $start && '' !== $end && $end < $start ) {
				$swap  = $start;
				$start = $end;
				$end   = $swap;
			}
			$c_rate = self::clean_number( isset( $row['commission_rate'] ) ? $row['commission_rate'] : null );
			$d_val  = self::clean_number( isset( $row['discount_value'] ) ? $row['discount_value'] : null );
			if ( null === $c_rate && null === $d_val ) {
				continue;
			}
			$c_type = ( isset( $row['commission_type'] ) && 'fixed' === $row['commission_type'] ) ? 'fixed' : 'percentage';
			$d_type = ( isset( $row['discount_type'] ) && 'fixed' === $row['discount_type'] ) ? 'fixed' : 'percentage';
			if ( null !== $c_rate && 'percentage' === $c_type ) {
				$c_rate = min( 100.0, $c_rate );
			}
			if ( null !== $d_val && 'percentage' === $d_type ) {
				$d_val = min( 100.0, $d_val );
			}
			$out[] = array(
				'label'           => wp_html_excerpt( sanitize_text_field( isset( $row['label'] ) ? (string) $row['label'] : '' ), 100 ),
				'start'           => $start,
				'end'             => $end,
				'commission_type' => $c_type,
				'commission_rate' => $c_rate,
				'discount_type'   => $d_type,
				'discount_value'  => $d_val,
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				return strcmp( $a['start'], $b['start'] );
			}
		);
		return $out;
	}

	/**
	 * The campaign periods of a tier.
	 *
	 * @param object|null $group Group row.
	 * @return array
	 */
	public static function get_campaigns( $group ) {
		if ( ! $group || empty( $group->campaigns ) ) {
			return array();
		}
		$decoded = json_decode( (string) $group->campaigns, true );
		return is_array( $decoded ) ? self::sanitize_campaigns( $decoded ) : array();
	}

	/**
	 * The campaign running today (site time zone) for a tier, if any. When
	 * campaigns overlap, the one that starts latest is used.
	 *
	 * @param object|null $group Group row.
	 * @param string      $today Optional Y-m-d date to check instead of today.
	 * @return array|null Campaign row.
	 */
	public function active_campaign( $group, $today = '' ) {
		$today = self::clean_date( $today );
		if ( '' === $today ) {
			$today = current_time( 'Y-m-d' );
		}
		$best = null;
		foreach ( self::get_campaigns( $group ) as $c ) {
			if ( '' !== $c['start'] && $today < $c['start'] ) {
				continue;
			}
			if ( '' !== $c['end'] && $today > $c['end'] ) {
				continue;
			}
			if ( null === $best || $c['start'] >= $best['start'] ) {
				$best = $c;
			}
		}

		/**
		 * Filter the active campaign of a tier.
		 *
		 * @since 1.21.0
		 *
		 * @param array|null  $best  Campaign row or null.
		 * @param object|null $group Group row.
		 * @param string      $today Y-m-d date checked.
		 */
		return apply_filters( 'wsam_tier_active_campaign', $best, $group, $today );
	}

	/**
	 * The tier as it applies today: a copy of the group row whose commission
	 * and customer discount are replaced by the active campaign's values.
	 * The copy has an `active_campaign` property (array or null).
	 *
	 * @param object|null $group Group row.
	 * @return object|null
	 */
	public function effective_group( $group ) {
		if ( ! $group ) {
			return $group;
		}
		$eff                  = clone $group;
		$eff->active_campaign = $this->active_campaign( $group );
		$c                    = $eff->active_campaign;
		if ( is_array( $c ) ) {
			if ( isset( $c['commission_rate'] ) && null !== $c['commission_rate'] ) {
				$eff->commission_type = $c['commission_type'];
				$eff->commission_rate = (float) $c['commission_rate'];
			}
			if ( isset( $c['discount_value'] ) && null !== $c['discount_value'] ) {
				$eff->customer_discount_type  = $c['discount_type'];
				$eff->customer_discount_value = (float) $c['discount_value'];
			}
		}
		return $eff;
	}

	/**
	 * Display name of a campaign: its label, or its dates when it has none.
	 *
	 * @since 1.22.0
	 * @param array $c Campaign row.
	 * @return string
	 */
	public static function campaign_name( $c ) {
		if ( ! empty( $c['label'] ) ) {
			return (string) $c['label'];
		}
		$start = isset( $c['start'] ) ? (string) $c['start'] : '';
		$end   = isset( $c['end'] ) ? (string) $c['end'] : '';
		return trim( $start . ' to ' . $end );
	}

	/**
	 * "10%" or "RM5.00".
	 *
	 * @param string $type     percentage|fixed.
	 * @param float  $value    Value.
	 * @param string $currency Currency symbol.
	 * @return string
	 */
	private function format_value( $type, $value, $currency ) {
		return 'fixed' === $type ? $currency . number_format_i18n( (float) $value, 2 ) : number_format_i18n( (float) $value, 2 ) . '%';
	}

	/**
	 * Human summary of a tier's campaigns for the tiers table (HTML, escaped).
	 *
	 * @param object $g        Group row.
	 * @param string $currency Currency symbol.
	 * @return string
	 */
	private function campaign_summary( $g, $currency ) {
		$campaigns = self::get_campaigns( $g );
		if ( ! $campaigns ) {
			return '';
		}
		$active = $this->active_campaign( $g );
		$lines  = array();
		foreach ( $campaigns as $c ) {
			$parts = array();
			if ( null !== $c['commission_rate'] ) {
				/* translators: %s commission value */
				$parts[] = sprintf( __( 'commission %s', 'woocommerce-smart-affiliate-manager' ), $this->format_value( $c['commission_type'], $c['commission_rate'], $currency ) );
			}
			if ( null !== $c['discount_value'] ) {
				/* translators: %s discount value */
				$parts[] = sprintf( __( 'customer discount %s', 'woocommerce-smart-affiliate-manager' ), $this->format_value( $c['discount_type'], $c['discount_value'], $currency ) );
			}
			$range = ( '' !== $c['start'] ? $c['start'] : '…' ) . ' → ' . ( '' !== $c['end'] ? $c['end'] : '…' );
			$line  = esc_html( ( '' !== $c['label'] ? $c['label'] . ': ' : '' ) . $range . ' — ' . implode( ', ', $parts ) );
			if ( $active && $active === $c ) {
				$line = '<strong>' . $line . ' (' . esc_html__( 'active now', 'woocommerce-smart-affiliate-manager' ) . ')</strong>';
			}
			$lines[] = $line;
		}
		return implode( '<br>', $lines );
	}

	/* --------------------------------------------------------------------- *
	 *  Per-tier exclusions (since 1.10.0)
	 * --------------------------------------------------------------------- */

	/**
	 * Normalise a list of ids (array or comma-separated string) to "1,2,3".
	 *
	 * @param mixed $ids Ids.
	 * @return string
	 */
	public static function ids_to_string( $ids ) {
		return implode( ',', self::parse_ids( $ids ) );
	}

	/**
	 * Parse stored ids (array or comma-separated string) to unique positive ints.
	 *
	 * @param mixed $ids Ids.
	 * @return int[]
	 */
	public static function parse_ids( $ids ) {
		if ( ! is_array( $ids ) ) {
			$ids = explode( ',', (string) $ids );
		}
		return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	}

	/**
	 * Whether a product is excluded by a tier's product / category exclusions.
	 *
	 * Matches the product, its variation parent, any of the product's
	 * categories, and the parents of those categories (so excluding a
	 * category also excludes its sub-categories).
	 *
	 * @param object|null $group      Group row.
	 * @param int         $product_id Product or variation id.
	 * @return bool
	 */
	public function is_excluded_for_group( $group, $product_id ) {
		$excluded = false;
		$product_id = absint( $product_id );
		if ( $group && $product_id ) {
			$ex_products = self::parse_ids( isset( $group->excluded_products ) ? $group->excluded_products : '' );
			$ex_cats     = self::parse_ids( isset( $group->excluded_categories ) ? $group->excluded_categories : '' );
			if ( $ex_products || $ex_cats ) {
				$product   = wc_get_product( $product_id );
				$parent_id = $product ? (int) $product->get_parent_id() : 0;
				if ( in_array( $product_id, $ex_products, true ) || ( $parent_id && in_array( $parent_id, $ex_products, true ) ) ) {
					$excluded = true;
				} elseif ( $ex_cats ) {
					$cats = array_map( 'intval', wc_get_product_cat_ids( $parent_id ? $parent_id : $product_id ) );
					$all  = $cats;
					foreach ( $cats as $cat_id ) {
						$all = array_merge( $all, array_map( 'intval', get_ancestors( $cat_id, 'product_cat', 'taxonomy' ) ) );
					}
					$excluded = (bool) array_intersect( $ex_cats, $all );
				}
			}
		}

		/**
		 * Filter whether a product is excluded for a tier.
		 *
		 * @since 1.10.0
		 *
		 * @param bool        $excluded   Excluded.
		 * @param object|null $group      Group row.
		 * @param int         $product_id Product or variation id.
		 */
		return (bool) apply_filters( 'wsam_tier_product_excluded', $excluded, $group, $product_id );
	}

	/**
	 * Whether a product is excluded for an affiliate's tier.
	 *
	 * @param object|null $affiliate  Affiliate row.
	 * @param int         $product_id Product or variation id.
	 * @return bool
	 */
	public function is_excluded_for_affiliate( $affiliate, $product_id ) {
		if ( ! $affiliate || empty( $affiliate->group_id ) ) {
			return false;
		}
		return $this->is_excluded_for_group( $this->get( (int) $affiliate->group_id ), $product_id );
	}

	/* --------------------------------------------------------------------- *
	 *  Commission / limit resolution
	 * --------------------------------------------------------------------- */

	/**
	 * Supply the group's commission when no higher-priority rate resolved.
	 *
	 * @param mixed       $result     Prior resolution (array or null).
	 * @param object      $affiliate  Affiliate row.
	 * @param int         $product_id Product id.
	 * @param object|null $link       Link row.
	 * @return mixed
	 */
	public function filter_rate( $result, $affiliate, $product_id, $link ) {
		if ( is_array( $result ) ) {
			return $result;
		}
		if ( ! $affiliate || empty( $affiliate->group_id ) ) {
			return $result;
		}
		$group = $this->effective_group( $this->get( (int) $affiliate->group_id ) );
		// An active campaign with its own commission always wins, even at 0.
		if ( $group && is_array( $group->active_campaign ) && null !== $group->active_campaign['commission_rate'] ) {
			self::$last_campaign = self::campaign_name( $group->active_campaign );
			return array(
				'type' => $group->commission_type,
				'rate' => (float) $group->commission_rate,
			);
		}
		if ( $group && (float) $group->commission_rate > 0 ) {
			return array(
				'type' => $group->commission_type,
				'rate' => (float) $group->commission_rate,
			);
		}
		return $result;
	}

	/**
	 * Apply a group-level link limit.
	 *
	 * @param int    $max       Global max links.
	 * @param object $affiliate Affiliate row.
	 * @return int
	 */
	public function filter_max_links( $max, $affiliate ) {
		if ( ! $affiliate || empty( $affiliate->group_id ) ) {
			return $max;
		}
		$group = $this->get( (int) $affiliate->group_id );
		if ( $group && (int) $group->max_links >= 0 ) {
			return (int) $group->max_links;
		}
		return $max;
	}

	/* --------------------------------------------------------------------- *
	 *  Customer discount (frontend)
	 * --------------------------------------------------------------------- */

	/**
	 * Tier of the affiliate who referred the current visitor, if it carries a
	 * customer discount.
	 *
	 * @return object|null Group row.
	 */
	public function current_discount_group() {
		static $cache = array();

		$tracking = WSAM_Plugin::instance()->module( 'tracking' );
		if ( ! $tracking ) {
			return null;
		}
		$affiliate = $tracking->discount_affiliate();
		if ( ! $affiliate || empty( $affiliate->group_id ) ) {
			return null;
		}
		$gid = (int) $affiliate->group_id;
		// The campaign running today (if any) decides the discount.
		$key = $gid . '|' . current_time( 'Y-m-d' );
		if ( ! array_key_exists( $key, $cache ) ) {
			$group         = $this->effective_group( $this->get( $gid ) );
			$cache[ $key ] = ( $group && isset( $group->customer_discount_value ) && (float) $group->customer_discount_value > 0 ) ? $group : null;
		}
		return apply_filters( 'wsam_tier_discount_group', $cache[ $key ], $affiliate );
	}

	/**
	 * Tier-discounted unit price for a product, or null when not applicable.
	 *
	 * @param int    $product_id Product / variation id.
	 * @param object $group      Group row.
	 * @return array|null { original: float, price: float }
	 */
	private function tier_price( $product_id, $group ) {
		$base = wc_get_product( $product_id );
		if ( ! $base instanceof WC_Product ) {
			return null;
		}
		$original = (float) $base->get_price();
		if ( $original <= 0 ) {
			return null;
		}
		$value = (float) $group->customer_discount_value;
		if ( 'fixed' === $group->customer_discount_type ) {
			$new = $original - $value;
		} else {
			$new = $original - ( $original * ( min( $value, 100 ) / 100 ) );
		}
		$new = max( 0.0, round( $new, wc_get_price_decimals() ) );

		/** Filter the tier-discounted unit price. Return the original price to skip an item. */
		$new = (float) apply_filters( 'wsam_tier_discount_price', $new, $original, $product_id, $group );

		return ( $new < $original ) ? array( 'original' => $original, 'price' => $new ) : null;
	}

	/**
	 * Apply the tier discount to cart items, keeping any lower price already
	 * set by a link discount or admin rule.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public function apply_customer_discount( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}
		$group = $this->current_discount_group();
		if ( ! $group ) {
			return;
		}

		foreach ( $cart->get_cart() as $key => $cart_item ) {
			if ( empty( $cart_item['data'] ) || ! ( $cart_item['data'] instanceof WC_Product ) ) {
				continue;
			}
			$product = $cart_item['data'];
			if ( ! $this->tier_eligible( $cart_item, $group ) ) {
				continue;
			}
			if ( ! empty( $cart_item['bundled_by'] ) ) {
				$this->apply_to_bundled_item( $product, $group );
				continue;
			}
			$tier    = $this->tier_price( (int) $product->get_id(), $group );
			if ( ! $tier ) {
				continue;
			}
			// Best price for the customer wins; repeated recalcs stay stable
			// because the tier price is always computed from the catalog price.
			if ( $tier['price'] < (float) $product->get_price() ) {
				$product->set_price( $tier['price'] );
			}
		}
	}

	/**
	 * Whether a cart item may receive the tier customer discount.
	 *
	 * Skips anything listed under Settings > Discounts > Excluded product /
	 * category IDs. Items inside a product bundle stay eligible; their discount
	 * is applied on top of the bundle price via apply_to_bundled_item().
	 *
	 * Also skips products / categories excluded on the tier itself.
	 *
	 * @param array       $cart_item Cart item.
	 * @param object|null $group     Tier group being applied.
	 * @return bool
	 */
	private function tier_eligible( $cart_item, $group = null ) {
		if ( empty( $cart_item['data'] ) || ! ( $cart_item['data'] instanceof WC_Product ) ) {
			return false;
		}
		$product    = $cart_item['data'];
		$product_id = (int) $product->get_id();
		$parent_id  = (int) $product->get_parent_id();
		$eligible   = true;

		if ( $eligible ) {
			$settings     = new WSAM_Settings();
			$excluded_ids = array_map( 'intval', (array) $settings->get( 'excluded_products', array() ) );
			$excluded_cat = array_map( 'intval', (array) $settings->get( 'excluded_categories', array() ) );
			if ( in_array( $product_id, $excluded_ids, true ) || ( $parent_id && in_array( $parent_id, $excluded_ids, true ) ) ) {
				$eligible = false;
			} elseif ( ! empty( $excluded_cat ) ) {
				$cats = wc_get_product_cat_ids( $parent_id ? $parent_id : $product_id );
				if ( array_intersect( $excluded_cat, array_map( 'intval', $cats ) ) ) {
					$eligible = false;
				}
			}
		}
		if ( $eligible && $group && $this->is_excluded_for_group( $group, $product_id ) ) {
			$eligible = false;
		}

		/** Filter whether a cart item gets the tier customer discount. */
		return (bool) apply_filters( 'wsam_tier_discount_eligible', $eligible, $cart_item );
	}

	/**
	 * Tier groups applied to bundled cart items this request, keyed by product object.
	 *
	 * @var array
	 */
	private $bundled_tier = array();

	/**
	 * Whether the bundled-item price filters are registered.
	 *
	 * @var bool
	 */
	private $bundled_filters_added = false;

	/**
	 * Mark an item inside a WooCommerce Product Bundle for the tier discount.
	 *
	 * Product Bundles recomputes bundled item prices through price filters
	 * (priority 99) every time the price is read, so a set_price() call would
	 * be overwritten. Instead the tier discount is applied in a later price
	 * filter (priority 100), on top of the bundle price. Because the bundle
	 * price is recomputed on every read, the discount never compounds.
	 *
	 * @param WC_Product $product Cart item product.
	 * @param object     $group   Group row.
	 */
	private function apply_to_bundled_item( $product, $group ) {
		$this->bundled_tier[ spl_object_hash( $product ) ] = $group;
		if ( ! $this->bundled_filters_added ) {
			add_filter( 'woocommerce_product_get_price', array( $this, 'filter_bundled_price' ), 100, 2 );
			add_filter( 'woocommerce_product_variation_get_price', array( $this, 'filter_bundled_price' ), 100, 2 );
			$this->bundled_filters_added = true;
		}
	}

	/**
	 * Take the tier discount off a bundled cart item's bundle price.
	 *
	 * @param mixed      $price   Price after Product Bundles' own filters.
	 * @param WC_Product $product Product.
	 * @return mixed
	 */
	public function filter_bundled_price( $price, $product ) {
		if ( '' === $price || null === $price || ! is_object( $product ) ) {
			return $price;
		}
		$key = spl_object_hash( $product );
		if ( empty( $this->bundled_tier[ $key ] ) ) {
			return $price;
		}
		$group = $this->bundled_tier[ $key ];
		$base  = (float) $price;
		if ( $base <= 0 ) {
			return $price;
		}
		$value = (float) $group->customer_discount_value;
		if ( 'fixed' === $group->customer_discount_type ) {
			$new = $base - $value;
		} else {
			$new = $base - ( $base * ( min( $value, 100 ) / 100 ) );
		}
		$new = max( 0.0, round( $new, wc_get_price_decimals() ) );
		$new = (float) apply_filters( 'wsam_tier_discount_price', $new, $base, (int) $product->get_id(), $group );
		return ( $new < $base ) ? $new : $price;
	}

	/**
	 * Whether the tier discount is what currently sets this item's price.
	 *
	 * @param array $cart_item Cart item.
	 * @return bool
	 */
	private function item_uses_tier_price( $cart_item ) {
		if ( empty( $cart_item['data'] ) || ! ( $cart_item['data'] instanceof WC_Product ) ) {
			return false;
		}
		$group = $this->current_discount_group();
		if ( ! $group ) {
			return false;
		}
		if ( ! $this->tier_eligible( $cart_item, $group ) ) {
			return false;
		}
		if ( ! empty( $cart_item['bundled_by'] ) ) {
			$key = spl_object_hash( $cart_item['data'] );
			return ! empty( $this->bundled_tier[ $key ] );
		}
		$tier = $this->tier_price( (int) $cart_item['data']->get_id(), $group );
		return $tier && abs( (float) $cart_item['data']->get_price() - $tier['price'] ) < 0.00001;
	}

	/**
	 * Show a "Tier discount" note under discounted cart items.
	 *
	 * @param array $item_data Item data.
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public function cart_item_label( $item_data, $cart_item ) {
		if ( ! $this->item_uses_tier_price( $cart_item ) ) {
			return $item_data;
		}
		$group = $this->current_discount_group();
		$value = 'fixed' === $group->customer_discount_type
			? wp_strip_all_tags( wc_price( (float) $group->customer_discount_value ) ) . ' ' . __( 'off', 'woocommerce-smart-affiliate-manager' )
			: wc_format_decimal( (float) $group->customer_discount_value, 2, true ) . '% ' . __( 'off', 'woocommerce-smart-affiliate-manager' );

		$item_data[] = array(
			'key'     => __( 'Tier discount', 'woocommerce-smart-affiliate-manager' ),
			'value'   => $value,
			'display' => '',
		);
		return $item_data;
	}

	/**
	 * Record the tier discount on order line items.
	 *
	 * @param WC_Order_Item_Product $item          Line item.
	 * @param string                $cart_item_key Key.
	 * @param array                 $values        Cart item values.
	 * @param WC_Order              $order         Order.
	 */
	public function save_line_item_meta( $item, $cart_item_key, $values, $order ) {
		if ( ! $this->item_uses_tier_price( $values ) ) {
			return;
		}
		$group = $this->current_discount_group();
		$item->add_meta_data( '_wsam_tier_discount', $group->customer_discount_type . ':' . (float) $group->customer_discount_value, true );
		$item->add_meta_data( '_wsam_tier_id', (int) $group->id, true );
	}

	/* --------------------------------------------------------------------- *
	 *  Admin
	 * --------------------------------------------------------------------- */

	/**
	 * Register the submenu page.
	 */
	public function register_menu() {
		add_submenu_page(
			'wsam-dashboard',
			__( 'Affiliate Tiers', 'woocommerce-smart-affiliate-manager' ),
			__( 'Affiliate Tiers', 'woocommerce-smart-affiliate-manager' ),
			self::CAP,
			self::MENU_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Load WooCommerce's product search box on the tiers page.
	 *
	 * @param string $hook Admin page hook suffix.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( false === strpos( (string) $hook, self::MENU_SLUG ) ) {
			return;
		}
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'woocommerce_admin_styles' );
	}

	/**
	 * Category name with its parents, e.g. "Frozen Food > Dumplings".
	 *
	 * @param WP_Term $term Category term.
	 * @return string
	 */
	private function category_label( $term ) {
		$names = array( $term->name );
		foreach ( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) as $ancestor_id ) {
			$ancestor = get_term( $ancestor_id, 'product_cat' );
			if ( $ancestor && ! is_wp_error( $ancestor ) ) {
				array_unshift( $names, $ancestor->name );
			}
		}
		return implode( ' > ', $names );
	}

	/**
	 * Short description of a tier's exclusions for the tiers table.
	 *
	 * @param object $g Group row.
	 * @return string Plain text.
	 */
	private function exclusion_summary( $g ) {
		$parts = array();
		$pids  = self::parse_ids( isset( $g->excluded_products ) ? $g->excluded_products : '' );
		$cids  = self::parse_ids( isset( $g->excluded_categories ) ? $g->excluded_categories : '' );
		if ( $cids ) {
			$names = array();
			foreach ( $cids as $cid ) {
				$term    = get_term( $cid, 'product_cat' );
				$names[] = ( $term && ! is_wp_error( $term ) ) ? $term->name : sprintf( '#%d', $cid );
			}
			/* translators: %s: category names */
			$parts[] = sprintf( __( 'Categories: %s', 'woocommerce-smart-affiliate-manager' ), implode( ', ', $names ) );
		}
		if ( $pids ) {
			/* translators: %d: number of products */
			$parts[] = sprintf( _n( '%d product', '%d products', count( $pids ), 'woocommerce-smart-affiliate-manager' ), count( $pids ) );
		}
		return implode( '; ', $parts );
	}

	/**
	 * Short description of a tier's free gift for the tiers table.
	 *
	 * @param object $g        Group row.
	 * @param string $currency Currency symbol.
	 * @return string Plain text.
	 */
	private function gift_summary( $g, $currency ) {
		$gifts = self::get_gifts( $g );
		if ( ! $gifts ) {
			return '';
		}
		$parts = array();
		$oos   = false;
		foreach ( $gifts as $gift ) {
			$product = wc_get_product( (int) $gift['product_id'] );
			$name    = $product ? wp_strip_all_tags( $product->get_formatted_name() ) : sprintf( '#%d', (int) $gift['product_id'] );
			$parts[] = sprintf( '%s × %d', $name, (int) $gift['qty'] );
			if ( $product && ! $product->is_in_stock() ) {
				$oos = true;
			}
		}
		$text = implode( '; ', $parts );
		if ( (float) $g->gift_min_spend > 0 ) {
			/* translators: %s: minimum spend amount. */
			$text .= ' — ' . sprintf( __( 'min. spend %s', 'woocommerce-smart-affiliate-manager' ), $currency . number_format_i18n( (float) $g->gift_min_spend, 2 ) );
		}
		if ( $oos ) {
			$text .= ' — ' . __( 'OUT OF STOCK', 'woocommerce-smart-affiliate-manager' );
		}
		return $text;
	}

	/**
	 * Save (create/update) a group.
	 */
	public function handle_save() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'woocommerce-smart-affiliate-manager' ) );
		}
		check_admin_referer( self::SAVE_ACTION );

		$this->save(
			array(
				'id'              => isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0,
				'name'            => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
				'commission_type' => isset( $_POST['commission_type'] ) ? sanitize_key( wp_unslash( $_POST['commission_type'] ) ) : 'percentage',
				'commission_rate' => isset( $_POST['commission_rate'] ) ? (float) $_POST['commission_rate'] : 0,
				'max_links'       => isset( $_POST['max_links'] ) && '' !== $_POST['max_links'] ? (int) $_POST['max_links'] : -1,
				'customer_discount_type'  => isset( $_POST['customer_discount_type'] ) ? sanitize_key( wp_unslash( $_POST['customer_discount_type'] ) ) : 'percentage',
				'customer_discount_value' => isset( $_POST['customer_discount_value'] ) ? (float) $_POST['customer_discount_value'] : 0,
				'gifts'                   => isset( $_POST['gifts'] ) ? (array) wp_unslash( $_POST['gifts'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in sanitize_gifts().
				'gift_min_spend'          => isset( $_POST['gift_min_spend'] ) ? (float) $_POST['gift_min_spend'] : 0,
				'excluded_products'       => isset( $_POST['excluded_products'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['excluded_products'] ) ) : array(),
				'excluded_categories'     => isset( $_POST['excluded_categories'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['excluded_categories'] ) ) : array(),
				'campaigns'               => isset( $_POST['campaigns'] ) ? (array) wp_unslash( $_POST['campaigns'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in sanitize_campaigns().
			)
		);

		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'updated' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Delete a group.
	 */
	public function handle_delete() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'woocommerce-smart-affiliate-manager' ) );
		}
		check_admin_referer( self::DELETE_ACTION );

		if ( isset( $_POST['group_id'] ) ) {
			$this->delete( absint( $_POST['group_id'] ) );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'deleted' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Bulk-assign affiliates to groups.
	 */
	public function handle_assign() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'woocommerce-smart-affiliate-manager' ) );
		}
		check_admin_referer( self::ASSIGN_ACTION );

		$assign = isset( $_POST['assign'] ) && is_array( $_POST['assign'] ) ? wp_unslash( $_POST['assign'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint'd below.
		$model  = new WSAM_Affiliate();
		foreach ( $assign as $affiliate_id => $group_id ) {
			$group_id = absint( $group_id );
			// Only assign to 0 (none) or a group that actually exists.
			if ( 0 !== $group_id && ! $this->get( $group_id ) ) {
				continue;
			}
			$model->update( absint( $affiliate_id ), array( 'group_id' => $group_id ) );
		}

		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'assigned' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Render the tiers management page.
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$groups   = $this->all();
		$currency = get_woocommerce_currency_symbol();
		$editing  = isset( $_GET['edit'] ) ? $this->get( absint( $_GET['edit'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$form     = $editing ? $editing : (object) array(
			'id'                      => 0,
			'name'                    => '',
			'commission_type'         => 'percentage',
			'commission_rate'         => 0,
			'max_links'               => -1,
			'customer_discount_type'  => 'percentage',
			'customer_discount_value' => 0,
			'gift_product_id'         => 0,
			'gift_qty'                => 1,
			'gift_min_spend'          => 0,
			'gifts'                   => '',
			'excluded_products'       => '',
			'excluded_categories'     => '',
			'campaigns'               => '',
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Affiliate Tiers', 'woocommerce-smart-affiliate-manager' ); ?></h1>

			<?php foreach ( array( 'updated' => __( 'Tier saved.', 'woocommerce-smart-affiliate-manager' ), 'deleted' => __( 'Tier deleted.', 'woocommerce-smart-affiliate-manager' ), 'assigned' => __( 'Affiliates assigned.', 'woocommerce-smart-affiliate-manager' ) ) as $flag => $msg ) : ?>
				<?php if ( isset( $_GET[ $flag ] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
					<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $msg ); ?></p></div>
				<?php endif; ?>
			<?php endforeach; ?>

			<h2><?php esc_html_e( 'Existing tiers', 'woocommerce-smart-affiliate-manager' ); ?></h2>
			<table class="widefat striped" style="max-width:1100px">
				<thead><tr>
					<th><?php esc_html_e( 'Name', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Commission', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Max links', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Customer discount', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Free gift', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Excluded', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Campaigns', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th></th>
				</tr></thead>
				<tbody>
					<?php if ( empty( $groups ) ) : ?>
						<tr><td colspan="8"><?php esc_html_e( 'No tiers yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $groups as $g ) : ?>
							<tr>
								<td><?php echo esc_html( $g->name ); ?></td>
								<td><?php echo 'fixed' === $g->commission_type ? esc_html( $currency . number_format_i18n( $g->commission_rate, 2 ) ) : esc_html( number_format_i18n( $g->commission_rate, 2 ) . '%' ); ?></td>
								<td><?php echo ( (int) $g->max_links < 0 ) ? esc_html__( 'Inherit', 'woocommerce-smart-affiliate-manager' ) : ( 0 === (int) $g->max_links ? esc_html__( 'Unlimited', 'woocommerce-smart-affiliate-manager' ) : (int) $g->max_links ); ?></td>
								<td>
									<?php
									$cd = isset( $g->customer_discount_value ) ? (float) $g->customer_discount_value : 0;
									if ( $cd <= 0 ) {
										echo '&mdash;';
									} elseif ( 'fixed' === $g->customer_discount_type ) {
										echo esc_html( $currency . number_format_i18n( $cd, 2 ) );
									} else {
										echo esc_html( number_format_i18n( $cd, 2 ) . '%' );
									}
									?>
								</td>
								<td>
									<?php
									$wsam_gift = $this->gift_summary( $g, $currency );
									echo '' !== $wsam_gift ? esc_html( $wsam_gift ) : '&mdash;';
									?>
								</td>
								<td>
									<?php
									$wsam_ex = $this->exclusion_summary( $g );
									echo '' !== $wsam_ex ? esc_html( $wsam_ex ) : '&mdash;';
									?>
								</td>
								<td>
									<?php
									$wsam_camp = $this->campaign_summary( $g, $currency );
									echo '' !== $wsam_camp ? wp_kses( $wsam_camp, array( 'br' => array(), 'strong' => array() ) ) : '&mdash;';
									?>
								</td>
								<td>
									<a href="<?php echo esc_url( add_query_arg( array( 'page' => self::MENU_SLUG, 'edit' => (int) $g->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Edit', 'woocommerce-smart-affiliate-manager' ); ?></a> |
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this tier?', 'woocommerce-smart-affiliate-manager' ) ); ?>');">
										<input type="hidden" name="action" value="<?php echo esc_attr( self::DELETE_ACTION ); ?>">
										<input type="hidden" name="group_id" value="<?php echo esc_attr( $g->id ); ?>">
										<?php wp_nonce_field( self::DELETE_ACTION ); ?>
										<button class="button-link delete"><?php esc_html_e( 'Delete', 'woocommerce-smart-affiliate-manager' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<h2 id="wsam-tier-form"><?php echo $editing ? esc_html( sprintf( /* translators: %s tier name */ __( 'Edit tier: %s', 'woocommerce-smart-affiliate-manager' ), $editing->name ) ) : esc_html__( 'Add a tier', 'woocommerce-smart-affiliate-manager' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>">
				<input type="hidden" name="group_id" value="<?php echo esc_attr( (int) $form->id ); ?>">
				<?php wp_nonce_field( self::SAVE_ACTION ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Name', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td><input type="text" name="name" value="<?php echo esc_attr( $form->name ); ?>" required></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Commission type', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td>
							<select name="commission_type">
								<option value="percentage" <?php selected( 'percentage', $form->commission_type ); ?>><?php esc_html_e( 'Percentage', 'woocommerce-smart-affiliate-manager' ); ?></option>
								<option value="fixed" <?php selected( 'fixed', $form->commission_type ); ?>><?php esc_html_e( 'Fixed amount', 'woocommerce-smart-affiliate-manager' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Commission rate', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td><input type="number" step="0.01" min="0" name="commission_rate" value="<?php echo esc_attr( (float) $form->commission_rate ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Max links', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td><input type="number" step="1" name="max_links" value="<?php echo esc_attr( (int) $form->max_links ); ?>"> <p class="description"><?php esc_html_e( '-1 = inherit global, 0 = unlimited, or a specific number.', 'woocommerce-smart-affiliate-manager' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Customer discount', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td>
							<input type="number" step="0.01" min="0" name="customer_discount_value" value="<?php echo esc_attr( (float) $form->customer_discount_value ); ?>" style="width:100px">
							<select name="customer_discount_type">
								<option value="percentage" <?php selected( 'percentage', $form->customer_discount_type ); ?>><?php esc_html_e( 'Percentage (%)', 'woocommerce-smart-affiliate-manager' ); ?></option>
								<option value="fixed" <?php selected( 'fixed', $form->customer_discount_type ); ?>><?php echo esc_html( sprintf( /* translators: %s currency symbol */ __( 'Fixed per unit (%s)', 'woocommerce-smart-affiliate-manager' ), $currency ) ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Automatic discount on every cart item for customers referred by an affiliate in this tier. 0 = no discount. If a link discount or Discount Rule gives a lower price, that price is used instead — discounts never stack. Items inside a product bundle get this discount on top of the bundle price.', 'woocommerce-smart-affiliate-manager' ); ?></p>
						</td>
					</tr>
					<?php
					$wsam_campaigns = self::get_campaigns( $form );
					$wsam_active    = ! empty( $form->id ) ? $this->active_campaign( $form ) : null;
					$wsam_camp_row  = function ( $i, $c ) {
						$c = wp_parse_args(
							(array) $c,
							array(
								'label'           => '',
								'start'           => '',
								'end'             => '',
								'commission_type' => 'percentage',
								'commission_rate' => null,
								'discount_type'   => 'percentage',
								'discount_value'  => null,
							)
						);
						$n = 'campaigns[' . $i . ']';
						ob_start();
						?>
						<tr class="wsam-campaign-row">
							<td><input type="text" name="<?php echo esc_attr( $n ); ?>[label]" value="<?php echo esc_attr( $c['label'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. 11.11 Sale', 'woocommerce-smart-affiliate-manager' ); ?>" style="width:140px"></td>
							<td><input type="date" name="<?php echo esc_attr( $n ); ?>[start]" value="<?php echo esc_attr( $c['start'] ); ?>"></td>
							<td><input type="date" name="<?php echo esc_attr( $n ); ?>[end]" value="<?php echo esc_attr( $c['end'] ); ?>"></td>
							<td>
								<input type="number" step="0.01" min="0" name="<?php echo esc_attr( $n ); ?>[commission_rate]" value="<?php echo null === $c['commission_rate'] ? '' : esc_attr( (float) $c['commission_rate'] ); ?>" style="width:80px" placeholder="<?php esc_attr_e( 'tier rate', 'woocommerce-smart-affiliate-manager' ); ?>">
								<select name="<?php echo esc_attr( $n ); ?>[commission_type]">
									<option value="percentage" <?php selected( 'percentage', $c['commission_type'] ); ?>>%</option>
									<option value="fixed" <?php selected( 'fixed', $c['commission_type'] ); ?>><?php echo esc_html( get_woocommerce_currency_symbol() ); ?></option>
								</select>
							</td>
							<td>
								<input type="number" step="0.01" min="0" name="<?php echo esc_attr( $n ); ?>[discount_value]" value="<?php echo null === $c['discount_value'] ? '' : esc_attr( (float) $c['discount_value'] ); ?>" style="width:80px" placeholder="<?php esc_attr_e( 'tier discount', 'woocommerce-smart-affiliate-manager' ); ?>">
								<select name="<?php echo esc_attr( $n ); ?>[discount_type]">
									<option value="percentage" <?php selected( 'percentage', $c['discount_type'] ); ?>>%</option>
									<option value="fixed" <?php selected( 'fixed', $c['discount_type'] ); ?>><?php echo esc_html( get_woocommerce_currency_symbol() ); ?></option>
								</select>
							</td>
							<td><button type="button" class="button wsam-campaign-remove"><?php esc_html_e( 'Remove', 'woocommerce-smart-affiliate-manager' ); ?></button></td>
						</tr>
						<?php
						return ob_get_clean();
					};
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Campaign dates', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td>
							<table class="widefat striped" style="max-width:900px">
								<thead><tr>
									<th><?php esc_html_e( 'Campaign name', 'woocommerce-smart-affiliate-manager' ); ?></th>
									<th><?php esc_html_e( 'Start date', 'woocommerce-smart-affiliate-manager' ); ?></th>
									<th><?php esc_html_e( 'End date', 'woocommerce-smart-affiliate-manager' ); ?></th>
									<th><?php esc_html_e( 'Affiliate commission', 'woocommerce-smart-affiliate-manager' ); ?></th>
									<th><?php esc_html_e( 'Customer discount', 'woocommerce-smart-affiliate-manager' ); ?></th>
									<th></th>
								</tr></thead>
								<tbody id="wsam-campaign-rows" data-next="<?php echo esc_attr( count( $wsam_campaigns ) ); ?>">
									<?php
									foreach ( array_values( $wsam_campaigns ) as $wsam_ci => $wsam_c ) {
										echo $wsam_camp_row( $wsam_ci, $wsam_c ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaped values above.
									}
									?>
								</tbody>
							</table>
							<script type="text/template" id="wsam-campaign-row-template"><?php echo $wsam_camp_row( '__i__', array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
							<p><button type="button" class="button" id="wsam-campaign-add"><?php esc_html_e( '+ Add campaign dates', 'woocommerce-smart-affiliate-manager' ); ?></button></p>
							<?php if ( $wsam_active ) : ?>
								<p><strong><?php echo esc_html( sprintf( /* translators: %s campaign name */ __( 'Active now: %s', 'woocommerce-smart-affiliate-manager' ), '' !== $wsam_active['label'] ? $wsam_active['label'] : $wsam_active['start'] . ' → ' . $wsam_active['end'] ) ); ?></strong></p>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'Use different dates for different campaigns. From the start date to the end date (both included, site time zone) affiliates in this tier earn the campaign commission and customers they refer get the campaign discount, instead of this tier\'s normal rates above. Leave a rate empty to keep the tier\'s normal value for it; enter 0 for none. Outside every campaign the normal rates apply. If two campaigns overlap, the one that starts later is used. The commission is fixed when the order is placed, so earlier orders are not changed. Remove a row to delete a campaign.', 'woocommerce-smart-affiliate-manager' ); ?></p>
						</td>
					</tr>
					<?php
					$wsam_gifts = self::get_gifts( $form );
					if ( ! $wsam_gifts ) {
						$wsam_gifts = array( array( 'product_id' => 0, 'qty' => 1 ) );
					}
					$wsam_gift_row = function ( $i, $pid, $qty ) {
						$product = $pid ? wc_get_product( (int) $pid ) : null;
						ob_start();
						?>
						<div class="wsam-gift-row" style="margin-bottom:8px">
							<select class="wc-product-search" name="gifts[<?php echo esc_attr( $i ); ?>][product_id]" style="width:350px" data-placeholder="<?php esc_attr_e( 'Search for a product…', 'woocommerce-smart-affiliate-manager' ); ?>" data-action="woocommerce_json_search_products_and_variations" data-allow_clear="true">
								<?php if ( $product ) : ?>
									<option value="<?php echo esc_attr( (int) $pid ); ?>" selected="selected"><?php echo esc_html( wp_strip_all_tags( $product->get_formatted_name() ) ); ?></option>
								<?php endif; ?>
							</select>
							&times; <input type="number" step="1" min="1" name="gifts[<?php echo esc_attr( $i ); ?>][qty]" value="<?php echo esc_attr( max( 1, (int) $qty ) ); ?>" style="width:70px" title="<?php esc_attr_e( 'Quantity', 'woocommerce-smart-affiliate-manager' ); ?>">
							<button type="button" class="button wsam-gift-remove"><?php esc_html_e( 'Remove', 'woocommerce-smart-affiliate-manager' ); ?></button>
						</div>
						<?php
						return ob_get_clean();
					};
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Free gifts', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td>
							<div id="wsam-gift-rows" data-next="<?php echo esc_attr( count( $wsam_gifts ) ); ?>">
								<?php
								foreach ( array_values( $wsam_gifts ) as $wsam_i => $wsam_g ) {
									echo $wsam_gift_row( $wsam_i, $wsam_g['product_id'], $wsam_g['qty'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaped values above.
								}
								?>
							</div>
							<script type="text/template" id="wsam-gift-row-template"><?php echo $wsam_gift_row( '__i__', 0, 1 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
							<p><button type="button" class="button" id="wsam-gift-add"><?php esc_html_e( '+ Add another gift', 'woocommerce-smart-affiliate-manager' ); ?></button></p>
							<p class="description"><?php esc_html_e( 'Each gift is added to the cart free of charge for customers referred by an affiliate in this tier, with the quantity shown beside it. The customer cannot remove them. Stock is reduced when the order is placed (and restored if the order is cancelled or refunded). If a gift is out of stock, that gift is skipped and the customer is told. Gift items never earn commission. Leave empty for no gift. For a variable product, choose a specific variation.', 'woocommerce-smart-affiliate-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Gift minimum spend', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td>
							<?php echo esc_html( $currency ); ?> <input type="number" step="0.01" min="0" name="gift_min_spend" value="<?php echo esc_attr( (float) ( isset( $form->gift_min_spend ) ? $form->gift_min_spend : 0 ) ); ?>" style="width:120px">
							<p class="description"><?php esc_html_e( 'Cart subtotal (not counting the gift, before coupons) the customer must reach to get the gift. 0 = any order.', 'woocommerce-smart-affiliate-manager' ); ?></p>
						</td>
					</tr>
					<?php
					$wsam_ex_products = self::parse_ids( isset( $form->excluded_products ) ? $form->excluded_products : '' );
					$wsam_ex_cats     = self::parse_ids( isset( $form->excluded_categories ) ? $form->excluded_categories : '' );
					$wsam_all_cats    = get_terms(
						array(
							'taxonomy'   => 'product_cat',
							'hide_empty' => false,
							'orderby'    => 'name',
						)
					);
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Excluded products', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td>
							<select class="wc-product-search" multiple="multiple" name="excluded_products[]" style="width:350px" data-placeholder="<?php esc_attr_e( 'Search for products…', 'woocommerce-smart-affiliate-manager' ); ?>" data-action="woocommerce_json_search_products_and_variations">
								<?php foreach ( $wsam_ex_products as $wsam_pid ) : ?>
									<?php $wsam_p = wc_get_product( $wsam_pid ); ?>
									<option value="<?php echo esc_attr( $wsam_pid ); ?>" selected="selected"><?php echo esc_html( $wsam_p ? wp_strip_all_tags( $wsam_p->get_formatted_name() ) : sprintf( '#%d', $wsam_pid ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Referred customers do not get the tier discount on these products. This does not affect commission: affiliates still earn commission on them. Choosing a variable product excludes all its variations.', 'woocommerce-smart-affiliate-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Excluded product categories', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td>
							<select class="wc-enhanced-select" multiple="multiple" name="excluded_categories[]" style="width:350px" data-placeholder="<?php esc_attr_e( 'Choose categories…', 'woocommerce-smart-affiliate-manager' ); ?>">
								<?php if ( ! is_wp_error( $wsam_all_cats ) ) : ?>
									<?php foreach ( $wsam_all_cats as $wsam_cat ) : ?>
										<option value="<?php echo esc_attr( $wsam_cat->term_id ); ?>" <?php selected( in_array( (int) $wsam_cat->term_id, $wsam_ex_cats, true ) ); ?>><?php echo esc_html( $this->category_label( $wsam_cat ) ); ?></option>
									<?php endforeach; ?>
								<?php endif; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Referred customers get no tier discount on products in these categories (including their sub-categories). This does not affect commission. Other tiers are not affected.', 'woocommerce-smart-affiliate-manager' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( $editing ? __( 'Update tier', 'woocommerce-smart-affiliate-manager' ) : __( 'Save tier', 'woocommerce-smart-affiliate-manager' ) ); ?>
				<?php if ( $editing ) : ?>
					<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => self::MENU_SLUG ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Cancel', 'woocommerce-smart-affiliate-manager' ); ?></a>
				<?php endif; ?>
			</form>

			<?php if ( ! empty( $groups ) ) : ?>
				<hr>
				<h2><?php esc_html_e( 'Assign affiliates to tiers', 'woocommerce-smart-affiliate-manager' ); ?></h2>
				<?php
				$affiliates = ( new WSAM_Affiliate() )->query( array( 'per_page' => 200 ) );
				?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ASSIGN_ACTION ); ?>">
					<?php wp_nonce_field( self::ASSIGN_ACTION ); ?>
					<table class="widefat striped" style="max-width:820px">
						<thead><tr>
							<th><?php esc_html_e( 'Affiliate', 'woocommerce-smart-affiliate-manager' ); ?></th>
							<th><?php esc_html_e( 'Code', 'woocommerce-smart-affiliate-manager' ); ?></th>
							<th><?php esc_html_e( 'Tier', 'woocommerce-smart-affiliate-manager' ); ?></th>
						</tr></thead>
						<tbody>
							<?php foreach ( $affiliates as $a ) : ?>
								<?php
								$wsam_user = $a->user_id ? get_userdata( (int) $a->user_id ) : false;
								?>
								<tr>
									<td>
										<?php if ( $wsam_user ) : ?>
											<strong><?php echo esc_html( $wsam_user->display_name ? $wsam_user->display_name : $wsam_user->user_login ); ?></strong>
											<br><small><?php echo esc_html( $wsam_user->user_email ); ?></small>
										<?php else : ?>
											<strong>&mdash;</strong>
										<?php endif; ?>
									</td>
									<td><code><?php echo esc_html( $a->affiliate_code ); ?></code></td>
									<td>
										<select name="assign[<?php echo esc_attr( $a->id ); ?>]">
											<option value="0"><?php esc_html_e( '— None —', 'woocommerce-smart-affiliate-manager' ); ?></option>
											<?php foreach ( $groups as $g ) : ?>
												<option value="<?php echo esc_attr( $g->id ); ?>" <?php selected( (int) $a->group_id, (int) $g->id ); ?>><?php echo esc_html( $g->name ); ?></option>
											<?php endforeach; ?>
										</select>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<?php submit_button( __( 'Save assignments', 'woocommerce-smart-affiliate-manager' ) ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
