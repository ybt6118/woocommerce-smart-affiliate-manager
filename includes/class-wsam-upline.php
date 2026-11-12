<?php
/**
 * Upline (introducer) commission — one level.
 *
 * Every affiliate may have one upline: the affiliate who introduced them.
 * When the downline earns a commission on an order, the upline earns an
 * extra "upline bonus" of X% of the same commissionable order amount.
 * Only the direct upline is paid — nobody above them earns anything.
 *
 * The upline bonus is an ordinary referral row with referral_source
 * 'upline' on the same order, so approval, rejection, refunds, payouts and
 * store credit all follow the order exactly like the seller's commission.
 *
 * @package WSAM
 * @since   1.8.12
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Upline
 */
class WSAM_Upline {

	/**
	 * Referral source label used for upline bonus rows.
	 */
	const SOURCE = 'upline';

	/**
	 * Feature switch. The upline commission is built but parked as
	 * "Coming Soon": while false, no upline commission is created, no
	 * upline is linked at sign-up, and the admin / portal UI is hidden.
	 * Flip to true (or use the filter) to release it.
	 */
	const AVAILABLE = false;

	/**
	 * Whether the upline commission feature is released.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return (bool) apply_filters( 'wsam_upline_commission_available', self::AVAILABLE );
	}

	/**
	 * Settings.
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
	 * Upline bonus rate (% of order amount). 0 = feature off.
	 *
	 * @return float
	 */
	public function rate() {
		if ( ! self::is_available() ) {
			return 0.0;
		}
		return max( 0, min( 100, (float) $this->settings->get( 'upline_commission_rate', 0 ) ) );
	}

	/**
	 * Whether a referral row is an upline bonus.
	 *
	 * @param object $referral Referral row.
	 * @return bool
	 */
	public static function is_upline_referral( $referral ) {
		return $referral && self::SOURCE === $referral->referral_source;
	}

	/**
	 * The upline affiliate row of an affiliate (any status), or null.
	 *
	 * @param object $affiliate Affiliate row.
	 * @return object|null
	 */
	public function get_upline( $affiliate ) {
		if ( ! $affiliate || empty( $affiliate->upline_id ) ) {
			return null;
		}
		$upline_id = (int) $affiliate->upline_id;
		if ( $upline_id === (int) $affiliate->id ) {
			return null;
		}
		return ( new WSAM_Affiliate() )->get( $upline_id );
	}

	/**
	 * Direct downlines of an affiliate.
	 *
	 * @param int $affiliate_id Affiliate id.
	 * @return array Affiliate rows, newest first.
	 */
	public function get_downlines( $affiliate_id ) {
		global $wpdb;
		$table = WSAM_Database::affiliates();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE upline_id = %d AND id <> %d ORDER BY created_at DESC", absint( $affiliate_id ), absint( $affiliate_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Number of direct downlines.
	 *
	 * @param int $affiliate_id Affiliate id.
	 * @return int
	 */
	public function count_downlines( $affiliate_id ) {
		global $wpdb;
		$table = WSAM_Database::affiliates();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE upline_id = %d AND id <> %d", absint( $affiliate_id ), absint( $affiliate_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Total upline bonus earned by an affiliate (pending + approved + paid).
	 *
	 * @param int $affiliate_id Affiliate id.
	 * @return float
	 */
	public function sum_bonus( $affiliate_id ) {
		global $wpdb;
		$table = WSAM_Database::referrals();
		return (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(commission_amount),0) FROM {$table} WHERE affiliate_id = %d AND referral_source = %s AND status IN ('pending','approved','paid')", absint( $affiliate_id ), self::SOURCE ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * The downline (seller) affiliate behind an upline bonus row: the
	 * non-upline referral on the same order.
	 *
	 * @param object $referral Upline referral row.
	 * @return object|null Affiliate row.
	 */
	public function seller_for( $referral ) {
		if ( ! $referral || empty( $referral->order_id ) ) {
			return null;
		}
		foreach ( ( new WSAM_Referral() )->get_by_order( (int) $referral->order_id ) as $row ) {
			if ( ! self::is_upline_referral( $row ) ) {
				return ( new WSAM_Affiliate() )->get( (int) $row->affiliate_id );
			}
		}
		return null;
	}

	/**
	 * Display name for an affiliate (first + last name, else display name, else code).
	 *
	 * @param object|null $affiliate Affiliate row.
	 * @return string
	 */
	public static function display_name( $affiliate ) {
		if ( ! $affiliate ) {
			return '';
		}
		$user = ! empty( $affiliate->user_id ) ? get_userdata( (int) $affiliate->user_id ) : null;
		if ( $user ) {
			$name = trim( $user->first_name . ' ' . $user->last_name );
			return '' !== $name ? $name : $user->display_name;
		}
		return (string) $affiliate->affiliate_code;
	}

	/**
	 * Resolve an admin-typed upline (affiliate code, custom slug or #id).
	 *
	 * @param string $value Input.
	 * @return object|null Affiliate row.
	 */
	public function resolve_input( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return null;
		}
		$model = new WSAM_Affiliate();
		$id    = ltrim( $value, '#' );
		if ( ctype_digit( $id ) ) {
			$row = $model->get( (int) $id );
			if ( $row ) {
				return $row;
			}
		}
		return $model->get_by_code_or_slug( $value );
	}

	/**
	 * Set (or clear with 0) an affiliate's upline.
	 *
	 * @param int $affiliate_id Affiliate id.
	 * @param int $upline_id    Upline affiliate id, 0 for none.
	 * @return bool
	 */
	public function set_upline( $affiliate_id, $upline_id ) {
		$affiliate_id = absint( $affiliate_id );
		$upline_id    = absint( $upline_id );
		if ( $upline_id === $affiliate_id ) {
			return false;
		}
		return ( new WSAM_Affiliate() )->update( $affiliate_id, array( 'upline_id' => $upline_id ) );
	}

	/**
	 * Link a newly registered affiliate to whoever referred the visitor
	 * (referral link / cookie), if anyone.
	 *
	 * @param int $affiliate_id New affiliate id.
	 * @param int $user_id      New affiliate's user id.
	 * @return int Upline id linked, or 0.
	 */
	public function link_from_visitor( $affiliate_id, $user_id ) {
		if ( ! self::is_available() ) {
			return 0;
		}
		$referrer = ( new WSAM_Tracking() )->current_affiliate();
		if ( ! $referrer ) {
			return 0;
		}
		if ( (int) $referrer->id === (int) $affiliate_id ) {
			return 0;
		}
		if ( $user_id && ! empty( $referrer->user_id ) && (int) $referrer->user_id === (int) $user_id ) {
			return 0;
		}
		/**
		 * Filter the upline auto-assigned at affiliate registration.
		 *
		 * @param int $upline_id    Upline affiliate id (0 to skip).
		 * @param int $affiliate_id New affiliate id.
		 */
		$upline_id = (int) apply_filters( 'wsam_registration_upline_id', (int) $referrer->id, (int) $affiliate_id );
		if ( $upline_id && $this->set_upline( $affiliate_id, $upline_id ) ) {
			return $upline_id;
		}
		return 0;
	}

	/**
	 * Create the upline bonus for an order the downline was credited with.
	 *
	 * @param WC_Order $order      Order.
	 * @param object   $seller     Seller (downline) affiliate row.
	 * @param float    $base       Commissionable order amount used for the seller.
	 * @param string   $status     Referral status given to the seller's referral.
	 * @param bool     $flagged    Whether the seller's referral was flagged.
	 * @param bool     $self_check Whether the upline is the buyer (self-referral).
	 * @return int|false Referral id or false.
	 */
	public function record_for_order( $order, $seller, $base, $status, $flagged, $self_check ) {
		$rate = $this->rate();
		if ( $rate <= 0 || ! $order instanceof WC_Order ) {
			return false;
		}
		$upline = $this->get_upline( $seller );
		if ( ! $upline || 'approved' !== $upline->status ) {
			return false;
		}

		$order_id = $order->get_id();
		foreach ( ( new WSAM_Referral() )->get_by_order( $order_id ) as $row ) {
			if ( self::is_upline_referral( $row ) ) {
				return false; // Already recorded.
			}
		}

		if ( $self_check && ! $this->settings->is_enabled( 'allow_self_referral' ) ) {
			$order->add_order_note(
				sprintf(
					/* translators: %s: affiliate code. */
					__( 'WSAM: Upline %s placed this order — upline bonus not awarded.', 'woocommerce-smart-affiliate-manager' ),
					$upline->affiliate_code
				)
			);
			return false;
		}

		$amount = ( new WSAM_Commission() )->calculate_amount( (float) $base, 'percentage', $rate );

		/**
		 * Filter the upline bonus amount.
		 *
		 * @param float    $amount Bonus amount.
		 * @param object   $upline Upline affiliate row.
		 * @param object   $seller Seller (downline) affiliate row.
		 * @param WC_Order $order  Order.
		 * @param float    $base   Commissionable amount.
		 */
		$amount = (float) apply_filters( 'wsam_upline_commission_amount', $amount, $upline, $seller, $order, (float) $base );
		if ( $amount <= 0 ) {
			return false;
		}

		$referral_id = ( new WSAM_Referral() )->create(
			array(
				'affiliate_id'      => (int) $upline->id,
				'order_id'          => (int) $order_id,
				'customer_id'       => (int) $order->get_customer_id(),
				'link_id'           => null,
				'referral_source'   => self::SOURCE,
				'commission_amount' => $amount,
				'order_total'       => (float) $order->get_total(),
				'status'            => $status,
				'flagged'           => $flagged ? 1 : 0,
			)
		);

		if ( $referral_id ) {
			$order->add_order_note(
				sprintf(
					/* translators: 1: upline code, 2: downline code, 3: amount, 4: rate. */
					__( 'WSAM: Upline bonus for %1$s (upline of %2$s): %3$s (%4$s%%).', 'woocommerce-smart-affiliate-manager' ),
					$upline->affiliate_code,
					$seller->affiliate_code,
					wp_strip_all_tags( wc_price( $amount ) ),
					wc_format_localized_decimal( $rate )
				)
			);
		}

		return $referral_id ? (int) $referral_id : false;
	}
}
