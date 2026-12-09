<?php
/**
 * Commission calculation engine.
 *
 * Priority (highest first):
 *   1. Link-level commission
 *   2. Product-level commission (product meta)
 *   3. Category-level commission (term meta)
 *   4. Affiliate-level commission
 *   5. Global commission (settings)
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Commission
 */
class WSAM_Commission {

	/**
	 * Product meta keys for per-product commission.
	 */
	const PRODUCT_TYPE_META = '_wsam_commission_type';
	const PRODUCT_RATE_META = '_wsam_commission_rate';

	/**
	 * Term meta keys for per-category commission.
	 */
	const TERM_TYPE_META = 'wsam_commission_type';
	const TERM_RATE_META = 'wsam_commission_rate';

	/**
	 * Settings instance.
	 *
	 * @var WSAM_Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->settings = new WSAM_Settings();
	}

	/**
	 * Resolve the applicable commission (type + rate) for a line item.
	 *
	 * @param object      $affiliate Affiliate row.
	 * @param int         $product_id Product id.
	 * @param object|null $link       Link row (nullable).
	 * @return array { type: percentage|fixed, rate: float }
	 */
	public function resolve_rate( $affiliate, $product_id, $link = null ) {
		/*
		 * 0. Pre-resolution override. Runs ahead of every other rule so a
		 * programme with its own fixed economics (e.g. Share & Earn customer
		 * sharers) is never paid a product- or category-level affiliate rate
		 * that was meant for real affiliates.
		 *
		 * @param mixed       $rate       Null, or array{type,rate} to short-circuit.
		 * @param object      $affiliate  Affiliate row.
		 * @param int         $product_id Product id.
		 * @param object|null $link       Link row.
		 */
		$pre = apply_filters( 'wsam_pre_resolve_commission_rate', null, $affiliate, $product_id, $link );
		if ( is_array( $pre ) && isset( $pre['type'], $pre['rate'] ) ) {
			return array(
				'type' => sanitize_key( $pre['type'] ),
				'rate' => (float) $pre['rate'],
			);
		}

		// 1. Link-level.
		if ( $link && isset( $link->commission_type ) && 'default' !== $link->commission_type && ! is_null( $link->commission_rate ) ) {
			return array(
				'type' => $link->commission_type,
				'rate' => (float) $link->commission_rate,
			);
		}

		// 2. Product-level.
		$p_type = get_post_meta( $product_id, self::PRODUCT_TYPE_META, true );
		$p_rate = get_post_meta( $product_id, self::PRODUCT_RATE_META, true );
		if ( $p_type && '' !== $p_rate ) {
			return array(
				'type' => sanitize_key( $p_type ),
				'rate' => (float) $p_rate,
			);
		}

		// 3. Category-level (first matching category with an override).
		$terms = wc_get_product_term_ids( $product_id, 'product_cat' );
		if ( ! empty( $terms ) ) {
			foreach ( $terms as $term_id ) {
				$c_type = get_term_meta( $term_id, self::TERM_TYPE_META, true );
				$c_rate = get_term_meta( $term_id, self::TERM_RATE_META, true );
				if ( $c_type && '' !== $c_rate ) {
					return array(
						'type' => sanitize_key( $c_type ),
						'rate' => (float) $c_rate,
					);
				}
			}
		}

		// 4. Tier / group level (via filter, e.g. WSAM_Affiliate_Groups).
		// Checked before the affiliate's own rate: every affiliate record is
		// created with the global default rate, so if the affiliate rate came
		// first a tier's commission would never be used.
		$filtered = apply_filters( 'wsam_resolve_commission_rate', null, $affiliate, $product_id, $link );
		if ( is_array( $filtered ) && isset( $filtered['type'], $filtered['rate'] ) ) {
			return array(
				'type' => sanitize_key( $filtered['type'] ),
				'rate' => (float) $filtered['rate'],
			);
		}

		// 4.5 Affiliate-level (used when the affiliate is not in a tier, or the tier has no rate).
		if ( $affiliate && ! empty( $affiliate->commission_type ) && (float) $affiliate->commission_rate > 0 ) {
			return array(
				'type' => $affiliate->commission_type,
				'rate' => (float) $affiliate->commission_rate,
			);
		}

		// 5. Global default.
		return array(
			'type' => $this->settings->get( 'default_commission_type' ),
			'rate' => (float) $this->settings->get( 'default_commission_rate' ),
		);
	}

	/**
	 * Calculate commission on a base amount using type + rate.
	 *
	 * @param float  $base  Base amount.
	 * @param string $type  percentage|fixed.
	 * @param float  $rate  Rate value.
	 * @param bool   $round Round to the shop's price decimals (default). Order
	 *                      commission passes false so each line keeps its full
	 *                      precision and only the order total is rounded (1.23.0).
	 * @return float
	 */
	public function calculate_amount( $base, $type, $rate, $round = true ) {
		if ( 'fixed' === $type ) {
			$amount = (float) $rate;
		} else {
			$amount = ( (float) $base ) * ( (float) $rate / 100 );
		}
		$amount = max( 0, $amount );
		if ( $round ) {
			$amount = round( $amount, wc_get_price_decimals() );
		}

		/**
		 * Filter the calculated commission amount.
		 *
		 * @param float  $amount Amount.
		 * @param float  $base   Base amount.
		 * @param string $type   Commission type.
		 * @param float  $rate   Rate.
		 */
		return (float) apply_filters( 'wsam_commission_amount', $amount, $base, $type, $rate );
	}

	/**
	 * Determine the commissionable base for a WC order line item,
	 * honoring the "commission basis" settings.
	 *
	 * @param WC_Order_Item_Product $item  Order line item.
	 * @param WC_Order              $order Order.
	 * @return float
	 */
	public function line_item_base( $item, $order ) {
		$basis = $this->settings->get( 'commission_basis', 'after_discount' );

		if ( 'before_discount' === $basis ) {
			$base = (float) $item->get_subtotal(); // Pre-discount line subtotal.
		} else {
			$base = (float) $item->get_total(); // Post-discount line total.
		}

		if ( $this->settings->is_enabled( 'commission_include_tax' ) ) {
			$base += 'before_discount' === $basis ? (float) $item->get_subtotal_tax() : (float) $item->get_total_tax();
		}

		return max( 0, $base );
	}
}
