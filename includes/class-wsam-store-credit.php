<?php
/**
 * Store-credit payouts.
 *
 * When a payout is created with the "store_credit" method and then marked paid,
 * a fixed-cart WooCommerce coupon for the payout amount is issued to the
 * affiliate (restricted to their email), giving them store credit to spend.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Store_Credit
 */
class WSAM_Store_Credit {

	const METHOD = 'store_credit';

	/**
	 * Register hooks.
	 */
	public function init() {
		// Issue credit when a store-credit payout is marked paid.
		add_action( 'wsam_payout_paid', array( $this, 'on_payout_paid' ), 10, 2 );

		// Advertise the store-credit method to any UI that reads this filter.
		add_filter( 'wsam_payout_methods', array( $this, 'register_method' ) );
	}

	/**
	 * Add the store-credit method to a list of methods.
	 *
	 * @param array $methods Methods.
	 * @return array
	 */
	public function register_method( $methods ) {
		if ( is_array( $methods ) && ! in_array( self::METHOD, $methods, true ) ) {
			$methods[] = self::METHOD;
		}
		return $methods;
	}

	/**
	 * Handle a paid payout.
	 *
	 * @param int    $payout_id Payout id.
	 * @param object $payout    Payout row (pre-update snapshot).
	 */
	public function on_payout_paid( $payout_id, $payout ) {
		// Re-fetch so we use the reconciled amount/method after mark_paid ran.
		$fresh = ( new WSAM_Payout() )->get( $payout_id );
		if ( ! $fresh || self::METHOD !== $fresh->payout_method ) {
			return;
		}
		$amount = (float) $fresh->payout_amount;
		if ( $amount <= 0 ) {
			return;
		}
		$affiliate = ( new WSAM_Affiliate() )->get( $fresh->affiliate_id );
		if ( ! $affiliate ) {
			return;
		}

		// Idempotency: never issue two credit coupons for the same payout.
		$existing = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_wsam_store_credit_payout', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => (int) $payout_id, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		if ( ! empty( $existing ) ) {
			return;
		}

		$this->issue( $affiliate, $amount, (int) $payout_id );
	}

	/**
	 * Issue a store-credit coupon to an affiliate.
	 *
	 * @param object $affiliate Affiliate row.
	 * @param float  $amount    Credit amount.
	 * @param int    $payout_id Originating payout id.
	 * @return int|false Coupon id or false.
	 */
	public function issue( $affiliate, $amount, $payout_id = 0 ) {
		if ( ! class_exists( 'WC_Coupon' ) || ! $affiliate ) {
			return false;
		}

		// Resolve an email to restrict the credit to.
		$email = $affiliate->payment_email;
		if ( ! $email && $affiliate->user_id ) {
			$user = get_userdata( $affiliate->user_id );
			if ( $user ) {
				$email = $user->user_email;
			}
		}

		$base = 'SC-' . ( new WSAM_Affiliate() )->referral_code( $affiliate );
		$code = $base . '-' . strtoupper( wp_generate_password( 5, false, false ) );
		while ( wc_get_coupon_id_by_code( $code ) ) {
			$code = $base . '-' . strtoupper( wp_generate_password( 8, false, false ) );
		}

		try {
			$coupon = new WC_Coupon();
			$coupon->set_code( $code );
			$coupon->set_discount_type( 'fixed_cart' );
			$coupon->set_amount( round( $amount, wc_get_price_decimals() ) );
			$coupon->set_individual_use( false );
			$sc_days = absint( ( new WSAM_Settings() )->get( 'store_credit_coupon_expiry_days', 0 ) );
			if ( $sc_days ) {
				$expires = ( new DateTime( 'now', wp_timezone() ) )->modify( '+' . $sc_days . ' days' )->setTime( 23, 59, 59 );
				$coupon->set_date_expires( $expires->getTimestamp() );
			}
			if ( $email ) {
				$coupon->set_email_restrictions( array( $email ) );
			}
			$coupon->set_description( sprintf( /* translators: %d: payout id */ __( 'Affiliate store-credit payout #%d. Do not delete.', 'woocommerce-smart-affiliate-manager' ), $payout_id ) );
			$coupon->add_meta_data( '_wsam_store_credit', 'yes', true );
			$coupon->add_meta_data( '_wsam_affiliate_id', (int) $affiliate->id, true );
			$coupon->add_meta_data( '_wsam_store_credit_payout', (int) $payout_id, true );
			$coupon_id = $coupon->save();
		} catch ( Exception $e ) {
			return false;
		}

		if ( ! $coupon_id ) {
			return false;
		}

		// Record a reference on the payout for traceability.
		if ( $payout_id ) {
			global $wpdb;
			$wpdb->update(
				WSAM_Database::payouts(),
				array( 'payout_reference' => $code ),
				array( 'id' => $payout_id ),
				array( '%s' ),
				array( '%d' )
			);
		}

		/**
		 * Fires after store credit is issued.
		 *
		 * @param int    $coupon_id Coupon id.
		 * @param object $affiliate Affiliate row.
		 * @param float  $amount    Amount.
		 */
		do_action( 'wsam_store_credit_issued', $coupon_id, $affiliate, $amount );

		return (int) $coupon_id;
	}
}
