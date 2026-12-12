<?php
/**
 * Store-credit ledger, rewards and checkout redemption.
 *
 * This is the reward engine for Share & Earn: customer sharers are paid in
 * store credit instead of cash, and never enter a payout batch.
 *
 * How the ledger works
 * --------------------
 * Every movement is an immutable row in wp_wsam_credits. Rows that ADD credit
 * are "lots" carrying a `remaining` balance that is drawn down as the customer
 * spends:
 *
 *   earn    — a Share & Earn reward for a referred order.
 *   restore — credit returned because an order it paid for was refunded.
 *   grant   — credit added by hand in the admin.
 *
 * Rows that REMOVE credit are records only (`remaining` is always 0):
 *
 *   redeem  — spent on an order. Draws lots down oldest-expiry-first, so credit
 *             that is about to lapse is always used before credit that is not.
 *   reverse — a reward clawed back because its order was refunded/cancelled.
 *   expire  — a lot that ran out of time with credit still on it.
 *   deduct  — a manual deduction in the admin.
 *
 * A customer's spendable balance is therefore always SUM(remaining) over their
 * available, unexpired lots — there is no running total to drift out of sync,
 * and the identity
 *
 *   (earn + restore + grant) − redeem − reverse − expire − deduct = outstanding
 *
 * holds at all times, which is what the admin report reconciles against.
 *
 * Money-safety notes
 * ------------------
 *  - Credit is applied at the cart as a NEGATIVE FEE, i.e. it behaves like a
 *    payment towards the order rather than a discount, so item taxes are
 *    untouched. It is capped at the post-discount items subtotal so it can
 *    never exceed what is owed or be destroyed by a coupon.
 *  - The draw-down reads the applied amount from the SAVED ORDER (not the cart
 *    session), so classic checkout, the Store API / block checkout and the
 *    order-pay page all settle through exactly one code path.
 *  - Draw-down is atomic (conditional UPDATE + per-user lock), so the same
 *    balance cannot be spent twice from two devices, and the order's fee line
 *    is corrected downwards if the balance moved underneath it.
 *  - Rewards are held for a configurable number of days before they become
 *    spendable, and referrals flagged as suspicious are never auto-granted.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Credit
 */
class WSAM_Credit {

	const MENU_SLUG   = 'wsam-credits';
	const CAP         = 'wsam_manage_affiliates';
	const NONCE       = 'wsam_credit';

	/**
	 * My Account endpoint slug, e.g. /my-account/store-credit/.
	 */
	const ENDPOINT = 'store-credit';

	/**
	 * Option holding the version the endpoint rewrite rules were flushed for.
	 */
	const FLUSH_OPTION = 'wsam_credit_endpoint_version';

	const SESSION_KEY  = 'wsam_apply_credit';
	const SKIP_KEY     = 'wsam_skip_credit';
	const OPT_OUT_META = 'wsam_credit_opt_out';
	const FEE_META    = '_wsam_credit_applied';
	const DONE_META   = '_wsam_credit_redeemed';
	const RESTORE_META = '_wsam_credit_restored';

	/**
	 * Entry types that ADD credit (lots).
	 */
	const EARN    = 'earn';
	const RESTORE = 'restore';
	const GRANT   = 'grant';

	/**
	 * Entry types that REMOVE credit (records).
	 */
	const REDEEM  = 'redeem';
	const REVERSE = 'reverse';
	const EXPIRE  = 'expire';
	const DEDUCT  = 'deduct';

	/**
	 * Credit moved to the Smart Loyalty points balance (record only).
	 */
	const TRANSFER = 'transfer';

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
	 * Entry types that carry a spendable balance.
	 *
	 * @return array
	 */
	public static function lot_types() {
		return array( self::EARN, self::RESTORE, self::GRANT );
	}

	/**
	 * Human labels for every entry type.
	 *
	 * @return array
	 */
	public static function entry_labels() {
		return array(
			self::EARN    => __( 'Reward', 'woocommerce-smart-affiliate-manager' ),
			self::RESTORE => __( 'Returned', 'woocommerce-smart-affiliate-manager' ),
			self::GRANT   => __( 'Added by store', 'woocommerce-smart-affiliate-manager' ),
			self::REDEEM  => __( 'Spent', 'woocommerce-smart-affiliate-manager' ),
			self::REVERSE => __( 'Reversed', 'woocommerce-smart-affiliate-manager' ),
			self::EXPIRE  => __( 'Expired', 'woocommerce-smart-affiliate-manager' ),
			self::DEDUCT  => __( 'Deducted by store', 'woocommerce-smart-affiliate-manager' ),
			self::TRANSFER => sprintf( /* translators: %s: destination, e.g. YITH points. */ __( 'Moved to %s', 'woocommerce-smart-affiliate-manager' ), WSAM_Points::destination_name() ),
		);
	}

	/**
	 * Register hooks.
	 */
	public function init() {
		// Admin report, export and manual adjustments.
		add_action( 'admin_menu', array( $this, 'register_menu' ), 22 );
		add_action( 'admin_post_wsam_export_credits', array( $this, 'handle_export' ) );
		add_action( 'admin_post_wsam_adjust_credit', array( $this, 'handle_adjustment' ) );
		add_action( 'admin_post_wsam_release_credit', array( $this, 'handle_release' ) );

		// Daily maintenance: write off lapsed lots, and hand back credit that is
		// sitting on orders which were never paid for.
		add_action( 'wsam_daily_cleanup', array( $this, 'expire_lots' ) );
		add_action( 'wsam_daily_cleanup', array( $this, 'sweep_unpaid_orders' ) );

		// "Smart Loyalty points" reward: move spendable credit to the Smart Loyalty balance.
		add_action( 'wsam_credit_granted', array( $this, 'transfer_new_lot' ), 5, 1 );
		add_action( 'wsam_daily_cleanup', array( $this, 'transfer_to_loyalty' ) );
		add_action( 'init', array( $this, 'maybe_transfer_to_loyalty' ), 30 );

		// Retry a settlement that lost the per-customer lock.
		add_action( 'wsam_credit_settle_order', array( $this, 'redeem_for_order' ) );

		// Keep credit-rewarded sharers out of cash payout batches.
		add_filter( 'wsam_affiliate_payout_eligible', array( $this, 'filter_payout_eligible' ), 10, 2 );

		/*
		 * Customer-facing balance display. Deliberately NOT gated on the reward
		 * mode or on redemption being enabled: whatever the store does next, a
		 * customer must always be able to see credit they have already earned.
		 */
		add_filter( 'woocommerce_get_query_vars', array( $this, 'add_account_query_var' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'add_account_menu_item' ), 20 );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( $this, 'account_endpoint_title' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( $this, 'render_account_page' ) );
		add_action( 'init', array( $this, 'maybe_flush_rewrites' ), 20 );

		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'template_redirect', array( $this, 'handle_preference_form' ) );
		// A fresh cart means a fresh decision about using credit.
		add_action( 'woocommerce_cart_emptied', array( $this, 'clear_cart_flags' ) );
		add_shortcode( 'wsam_store_credit', array( $this, 'shortcode_balance' ) );
		// account_content (not the deprecated before_my_account, which renders
		// below the greeting) so the balance is the first thing they see, on
		// every account page.
		add_action( 'woocommerce_account_content', array( $this, 'my_account_notice' ), 5 );

		/*
		 * Granting — only while store credit is the chosen reward.
		 */
		if ( $this->rewards_enabled() ) {
			add_action( 'woocommerce_order_status_completed', array( $this, 'maybe_grant_for_order' ), 30, 1 );

			// Claw rewards back when the sale is undone. NOT on 'failed': a
			// declined payment is retryable, and voiding the reward there would
			// permanently lose the sharer a sale that later goes through.
			add_action( 'woocommerce_order_status_refunded', array( $this, 'maybe_reverse_for_order' ), 30, 1 );
			add_action( 'woocommerce_order_status_cancelled', array( $this, 'maybe_reverse_for_order' ), 30, 1 );

			// Take ownership of clawing back referrals we already rewarded, so
			// core does not log a misleading "manual clawback" note.
			add_filter( 'wsam_paid_referral_reversal_handled', array( $this, 'handle_paid_reversal' ), 10, 3 );
		}

		/*
		 * Redemption — registered whenever spending is allowed, independently of
		 * the reward mode, so balances already granted never become stranded if
		 * the store switches sharers back to cash.
		 */
		if ( $this->redeem_enabled() ) {
			add_action( 'woocommerce_cart_calculate_fees', array( $this, 'apply_credit_fee' ), 20 );

			/*
			 * WooCommerce treats ANY negative fee as a discount and spreads tax
			 * relief across the items, ignoring the fee's own taxable flag (see
			 * WC_Cart_Totals::get_fees_from_cart). For store credit that is
			 * wrong: it is a payment towards the order, not a price reduction,
			 * so the store would give away credit + the tax on it. Strip the tax
			 * off our fee and leave item taxes alone.
			 */
			add_filter( 'woocommerce_cart_totals_get_fees_from_cart_taxes', array( $this, 'zero_credit_fee_taxes' ), 10, 2 );

			// Toggle UI on the classic cart + checkout.
			add_action( 'woocommerce_cart_totals_after_order_total', array( $this, 'render_toggle_row' ) );
			add_action( 'woocommerce_review_order_after_order_total', array( $this, 'render_toggle_row' ) );
			add_action( 'wp_ajax_wsam_toggle_credit', array( $this, 'ajax_toggle' ) );

			/*
			 * Settle against the saved order. Every checkout flow lands on one
			 * of these, and the handler is idempotent, so it does not matter if
			 * more than one fires.
			 */
			add_action( 'woocommerce_checkout_order_processed', array( $this, 'redeem_for_order' ), 30, 1 );
			add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'redeem_for_order' ), 30, 1 );
			add_action( 'woocommerce_order_status_processing', array( $this, 'redeem_for_order' ), 30, 1 );
			add_action( 'woocommerce_order_status_completed', array( $this, 'redeem_for_order' ), 20, 1 );

			// Give spent credit back if the order is refunded or cancelled.
			add_action( 'woocommerce_order_status_refunded', array( $this, 'restore_for_order' ), 40, 1 );
			add_action( 'woocommerce_order_status_cancelled', array( $this, 'restore_for_order' ), 40, 1 );

			// A failed payment releases the credit AND strips the fee, so the
			// order can be retried at full price with the balance intact.
			add_action( 'woocommerce_order_status_failed', array( $this, 'release_for_order' ), 40, 1 );
		}
	}

	/* --------------------------------------------------------------------- *
	 *  Configuration
	 * --------------------------------------------------------------------- */

	/**
	 * Whether sharers are rewarded in store credit (rather than cash).
	 *
	 * @return bool
	 */
	public function rewards_enabled() {
		return 'cash' !== $this->settings->get( 'share_earn_reward', 'store_credit' );
	}

	/**
	 * Whether customers may spend credit at checkout.
	 *
	 * @return bool
	 */
	public function redeem_enabled() {
		return (bool) $this->settings->is_enabled( 'credit_allow_redemption' );
	}

	/**
	 * Label used for the credit throughout the UI.
	 *
	 * @return string
	 */
	public function label() {
		$label = trim( (string) $this->settings->get( 'credit_label', '' ) );
		if ( '' !== $label ) {
			return $label;
		}
		return WSAM_Points::enabled() ? __( 'Points', 'woocommerce-smart-affiliate-manager' ) : __( 'Store credit', 'woocommerce-smart-affiliate-manager' );
	}

	/**
	 * Expiry window in days (0 = never expires).
	 *
	 * @return int
	 */
	public function expiry_days() {
		return max( 0, (int) $this->settings->get( 'credit_expiry_days', 365 ) );
	}

	/**
	 * Days a reward is held before it becomes spendable (0 = immediately).
	 *
	 * @return int
	 */
	public function hold_days() {
		return max( 0, (int) $this->settings->get( 'credit_hold_days', 0 ) );
	}

	/**
	 * Whether rewards are limited to purchases by first-time customers.
	 *
	 * @return bool
	 */
	public function new_customers_only() {
		return (bool) $this->settings->is_enabled( 'share_earn_new_customers_only' );
	}

	/**
	 * Whether an order is a customer's first purchase at this store.
	 *
	 * "First" means no earlier order in a paid state — processing, completed,
	 * on-hold or refunded — under either their account or their billing email.
	 * Matching on the email as well is what stops someone qualifying again by
	 * checking out as a guest, or by registering a second account.
	 *
	 * @param WC_Order $order Order being evaluated.
	 * @return bool
	 */
	public function is_new_customer_order( $order ) {
		if ( ! $order || ! function_exists( 'wc_get_orders' ) ) {
			return true;
		}

		/**
		 * Order statuses that count as "this person has bought here before".
		 *
		 * @param array $statuses Status slugs (without the wc- prefix).
		 */
		$statuses = (array) apply_filters(
			'wsam_prior_purchase_statuses',
			array( 'processing', 'completed', 'on-hold', 'refunded' )
		);

		$order_id    = (int) $order->get_id();
		$customer_id = (int) $order->get_customer_id();
		$email       = strtolower( trim( (string) $order->get_billing_email() ) );

		$args = array(
			'status'  => $statuses,
			'limit'   => 5,
			'return'  => 'ids',
			'exclude' => array( $order_id ),
		);

		/*
		 * Anything placed after this order is irrelevant to whether the buyer
		 * was new AT THE TIME, which matters when an old order is completed
		 * late. get_date_created() can be null on imported orders, so only
		 * constrain the window when we actually have a date.
		 */
		$created = $order->get_date_created();
		if ( $created ) {
			$args['date_created'] = '<=' . $created->getTimestamp();
		}

		$found = array();

		if ( $customer_id > 0 ) {
			$by_account = wc_get_orders( array_merge( $args, array( 'customer_id' => $customer_id ) ) );
			$found      = array_merge( $found, (array) $by_account );
		}

		if ( '' !== $email && is_email( $email ) ) {
			// 'customer' matches the billing email (and user id) in WooCommerce.
			$by_email = wc_get_orders( array_merge( $args, array( 'customer' => $email ) ) );
			$found    = array_merge( $found, (array) $by_email );
		}

		/*
		 * Keep only orders that genuinely precede this one. The date filter is
		 * second-precision, so a split cart placed in the same second would
		 * otherwise disqualify a customer from their own first order; order ids
		 * increment, so they are the reliable tie-break.
		 */
		$prior = array();
		foreach ( array_unique( array_map( 'absint', $found ) ) as $found_id ) {
			if ( $found_id > 0 && $found_id < $order_id ) {
				$prior[] = $found_id;
			}
		}
		$found = $prior;

		/**
		 * Filter whether an order counts as a first purchase.
		 *
		 * @param bool     $is_new Whether this is the customer's first order.
		 * @param WC_Order $order  Order.
		 * @param array    $found  Prior order ids that were found.
		 */
		return (bool) apply_filters( 'wsam_is_new_customer_order', empty( $found ), $order, $found );
	}

	/**
	 * Whether an affiliate is rewarded with credit instead of cash.
	 *
	 * @param object $affiliate Affiliate row.
	 * @return bool
	 */
	public function is_credit_affiliate( $affiliate ) {
		if ( ! $affiliate || ! $this->rewards_enabled() ) {
			return false;
		}
		$is = ( new WSAM_Share_Earn() )->is_sharer( $affiliate );

		/**
		 * Filter whether an affiliate is paid in store credit.
		 *
		 * @param bool   $is        Whether credit applies.
		 * @param object $affiliate Affiliate row.
		 */
		return (bool) apply_filters( 'wsam_affiliate_paid_in_credit', $is, $affiliate );
	}

	/**
	 * Block payout batches for credit-rewarded affiliates.
	 *
	 * @param bool $eligible     Whether a batch may be created.
	 * @param int  $affiliate_id Affiliate id.
	 * @return bool
	 */
	public function filter_payout_eligible( $eligible, $affiliate_id ) {
		if ( ! $eligible ) {
			return $eligible;
		}
		$affiliate = ( new WSAM_Affiliate() )->get( $affiliate_id );
		return $this->is_credit_affiliate( $affiliate ) ? false : $eligible;
	}

	/* --------------------------------------------------------------------- *
	 *  Ledger primitives
	 * --------------------------------------------------------------------- */

	/**
	 * Round to the store's currency precision.
	 *
	 * @param float $amount Amount.
	 * @return float
	 */
	private function round( $amount ) {
		return round( (float) $amount, wc_get_price_decimals() );
	}

	/**
	 * SQL fragment listing the lot entry types, safe to interpolate.
	 *
	 * @return string
	 */
	private function lot_types_sql() {
		$types = array_map( 'sanitize_key', self::lot_types() );
		return "'" . implode( "','", $types ) . "'";
	}

	/**
	 * Insert a ledger row.
	 *
	 * @param array $data Row fields.
	 * @return int Inserted id.
	 */
	private function insert( array $data ) {
		global $wpdb;

		$defaults = array(
			'user_id'      => 0,
			'affiliate_id' => 0,
			'entry_type'   => self::EARN,
			'amount'       => 0,
			'remaining'    => 0,
			'referral_id'  => null,
			'order_id'     => null,
			'status'       => 'active',
			'available_at' => null,
			'expires_at'   => null,
			'note'         => '',
			'created_at'   => current_time( 'mysql' ),
		);
		$data = wp_parse_args( $data, $defaults );

		$wpdb->insert(
			WSAM_Database::credits(),
			array(
				'user_id'      => absint( $data['user_id'] ),
				'affiliate_id' => absint( $data['affiliate_id'] ),
				'entry_type'   => sanitize_key( $data['entry_type'] ),
				'amount'       => $this->round( $data['amount'] ),
				'remaining'    => $this->round( $data['remaining'] ),
				'referral_id'  => $data['referral_id'] ? absint( $data['referral_id'] ) : null,
				'order_id'     => $data['order_id'] ? absint( $data['order_id'] ) : null,
				'status'       => sanitize_key( $data['status'] ),
				'available_at' => $data['available_at'] ? $data['available_at'] : null,
				'expires_at'   => $data['expires_at'] ? $data['expires_at'] : null,
				'note'         => sanitize_text_field( $data['note'] ),
				'created_at'   => $data['created_at'],
			),
			array( '%d', '%d', '%s', '%f', '%f', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Spendable balance: lots that are available now and not yet expired.
	 *
	 * @param int $user_id User id.
	 * @return float
	 */
	public function balance( $user_id ) {
		global $wpdb;
		$user_id = absint( $user_id );
		if ( $user_id <= 0 ) {
			return 0.0;
		}
		$table = WSAM_Database::credits();
		$types = $this->lot_types_sql();
		$now   = current_time( 'mysql' );

		$sum = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(remaining),0) FROM {$table}
				 WHERE user_id = %d AND entry_type IN ({$types}) AND remaining > 0
				 AND ( available_at IS NULL OR available_at <= %s )
				 AND ( expires_at IS NULL OR expires_at > %s )", // phpcs:ignore WordPress.DB.PreparedSQL
				$user_id,
				$now,
				$now
			)
		);
		return $this->round( $sum );
	}

	/**
	 * Credit that is granted but still inside its hold period.
	 *
	 * @param int $user_id User id.
	 * @return float
	 */
	public function pending_balance( $user_id ) {
		global $wpdb;
		$table = WSAM_Database::credits();
		$types = $this->lot_types_sql();
		$now   = current_time( 'mysql' );

		$sum = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(remaining),0) FROM {$table}
				 WHERE user_id = %d AND entry_type IN ({$types}) AND remaining > 0
				 AND available_at IS NOT NULL AND available_at > %s
				 AND ( expires_at IS NULL OR expires_at > %s )", // phpcs:ignore WordPress.DB.PreparedSQL
				absint( $user_id ),
				$now,
				$now
			)
		);
		return $this->round( $sum );
	}

	/**
	 * The soonest expiry among a user's unspent lots, or '' when none.
	 *
	 * @param int $user_id User id.
	 * @return string
	 */
	public function next_expiry( $user_id ) {
		global $wpdb;
		$table = WSAM_Database::credits();
		$types = $this->lot_types_sql();

		$date = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MIN(expires_at) FROM {$table}
				 WHERE user_id = %d AND entry_type IN ({$types}) AND remaining > 0
				 AND expires_at IS NOT NULL AND expires_at > %s", // phpcs:ignore WordPress.DB.PreparedSQL
				absint( $user_id ),
				current_time( 'mysql' )
			)
		);
		return $date ? $date : '';
	}

	/**
	 * Add credit to a user's balance.
	 *
	 * @param int   $user_id User id.
	 * @param float $amount  Amount (> 0).
	 * @param array $args    entry_type, affiliate_id, referral_id, order_id,
	 *                       note, expiry_days, hold_days.
	 * @return int Ledger row id, or 0 on failure.
	 */
	public function grant( $user_id, $amount, array $args = array() ) {
		$user_id = absint( $user_id );
		$amount  = $this->round( $amount );
		if ( $user_id <= 0 || $amount <= 0 ) {
			return 0;
		}

		$type = isset( $args['entry_type'] ) ? sanitize_key( $args['entry_type'] ) : self::EARN;
		if ( ! in_array( $type, self::lot_types(), true ) ) {
			$type = self::EARN;
		}

		$now  = strtotime( current_time( 'mysql' ) );
		$days = array_key_exists( 'expiry_days', $args ) ? (int) $args['expiry_days'] : $this->expiry_days();
		$hold = array_key_exists( 'hold_days', $args ) ? (int) $args['hold_days'] : 0;

		$id = $this->insert(
			array(
				'user_id'      => $user_id,
				'affiliate_id' => isset( $args['affiliate_id'] ) ? (int) $args['affiliate_id'] : 0,
				'entry_type'   => $type,
				'amount'       => $amount,
				'remaining'    => $amount,
				'referral_id'  => isset( $args['referral_id'] ) ? (int) $args['referral_id'] : null,
				'order_id'     => isset( $args['order_id'] ) ? (int) $args['order_id'] : null,
				'status'       => 'active',
				'available_at' => $hold > 0 ? gmdate( 'Y-m-d H:i:s', $now + ( $hold * DAY_IN_SECONDS ) ) : null,
				'expires_at'   => $days > 0 ? gmdate( 'Y-m-d H:i:s', $now + ( ( $days + $hold ) * DAY_IN_SECONDS ) ) : null,
				'note'         => isset( $args['note'] ) ? $args['note'] : '',
			)
		);

		if ( $id ) {
			/**
			 * Fires after store credit is added to a balance.
			 *
			 * @param int   $id      Ledger row id.
			 * @param int   $user_id User id.
			 * @param float $amount  Amount.
			 * @param array $args    Context.
			 */
			do_action( 'wsam_credit_granted', $id, $user_id, $amount, $args );
		}

		return $id;
	}

	/**
	 * Draw down a user's lots, soonest expiry first.
	 *
	 * Each lot is decremented with a conditional UPDATE, so two concurrent
	 * requests can never both spend the same lot: whichever loses the race sees
	 * rows_affected = 0 and moves on to the next lot.
	 *
	 * @param int   $user_id       User id.
	 * @param float $amount        Amount to consume.
	 * @param bool  $include_held  Also draw on credit still inside its hold
	 *                             period (used by admin deductions, never by
	 *                             customer checkout).
	 * @return float Amount actually consumed.
	 */
	private function consume( $user_id, $amount, $include_held = false ) {
		global $wpdb;
		$table = WSAM_Database::credits();
		$types = $this->lot_types_sql();
		$left  = $this->round( $amount );
		$taken = 0.0;

		if ( $left <= 0 ) {
			return 0.0;
		}

		$guard = 0;
		while ( $left > 0 && $guard < 200 ) {
			$guard++;
			$now = current_time( 'mysql' );

			$hold_clause = $include_held ? '' : ' AND ( available_at IS NULL OR available_at <= %s )';
			$params      = $include_held
				? array( absint( $user_id ), $now )
				: array( absint( $user_id ), $now, $now );

			$lot = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT id, remaining FROM {$table}
					 WHERE user_id = %d AND entry_type IN ({$types}) AND remaining > 0
					 {$hold_clause}
					 AND ( expires_at IS NULL OR expires_at > %s )
					 ORDER BY ( expires_at IS NULL ) ASC, expires_at ASC, id ASC
					 LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL
					$params
				)
			);

			if ( ! $lot ) {
				break;
			}

			// Raw (not re-rounded) so a sub-precision remainder can never ask
			// for more than the lot holds, which would spin this loop.
			$take = min( (float) $lot->remaining, $left );
			if ( $take <= 0 ) {
				break;
			}

			// Atomic: only succeeds while the lot still holds at least $take.
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table}
					 SET remaining = remaining - %f,
						 status = CASE WHEN remaining - %f > 0 THEN 'active' ELSE 'spent' END
					 WHERE id = %d AND remaining >= %f", // phpcs:ignore WordPress.DB.PreparedSQL
					$take,
					$take,
					(int) $lot->id,
					$take
				)
			);

			if ( false === $updated ) {
				break; // Database error — stop rather than spin.
			}
			if ( 0 === (int) $updated ) {
				continue; // Lost the race on this lot; try the next one.
			}

			$taken = $this->round( $taken + $take );
			$left  = $this->round( $left - $take );
		}

		return $taken;
	}

	/**
	 * Ledger rows.
	 *
	 * @param array $args user_id, entry_type, per_page, page.
	 * @return array
	 */
	public function ledger( array $args = array() ) {
		global $wpdb;
		$table = WSAM_Database::credits();

		$args = wp_parse_args(
			$args,
			array(
				'user_id'    => 0,
				'entry_type' => '',
				'per_page'   => 30,
				'page'       => 1,
			)
		);

		$where  = 'WHERE 1=1';
		$params = array();
		if ( $args['user_id'] ) {
			$where   .= ' AND user_id = %d';
			$params[] = absint( $args['user_id'] );
		}
		if ( $args['entry_type'] ) {
			$where   .= ' AND entry_type = %s';
			$params[] = sanitize_key( $args['entry_type'] );
		}

		$per_page = max( 1, absint( $args['per_page'] ) );
		$offset   = ( max( 1, absint( $args['page'] ) ) - 1 ) * $per_page;
		$params[] = $per_page;
		$params[] = $offset;

		$sql = "SELECT * FROM {$table} {$where} ORDER BY id DESC LIMIT %d OFFSET %d";
		return $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Store-wide totals. The additions and deductions reconcile exactly against
	 * `outstanding` + `held`.
	 *
	 * @return array
	 */
	public function totals() {
		global $wpdb;
		$table = WSAM_Database::credits();
		$types = $this->lot_types_sql();
		$now   = current_time( 'mysql' );

		$rows = $wpdb->get_results( "SELECT entry_type, COALESCE(SUM(amount),0) AS total FROM {$table} GROUP BY entry_type" ); // phpcs:ignore WordPress.DB.PreparedSQL,WordPress.DB.DirectDatabaseQuery
		$by   = array();
		foreach ( (array) $rows as $row ) {
			$by[ $row->entry_type ] = (float) $row->total;
		}
		$get = function ( $key ) use ( $by ) {
			return isset( $by[ $key ] ) ? (float) $by[ $key ] : 0.0;
		};

		$available = (float) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(remaining),0) FROM {$table}
				 WHERE entry_type IN ({$types}) AND remaining > 0
				 AND ( available_at IS NULL OR available_at <= %s )
				 AND ( expires_at IS NULL OR expires_at > %s )", // phpcs:ignore WordPress.DB.PreparedSQL
				$now,
				$now
			)
		);

		$held = (float) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(remaining),0) FROM {$table}
				 WHERE entry_type IN ({$types}) AND remaining > 0
				 AND available_at IS NOT NULL AND available_at > %s
				 AND ( expires_at IS NULL OR expires_at > %s )", // phpcs:ignore WordPress.DB.PreparedSQL
				$now,
				$now
			)
		);

		// Lots past their expiry that the daily job has not written off yet.
		$lapsed = (float) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(remaining),0) FROM {$table}
				 WHERE entry_type IN ({$types}) AND remaining > 0
				 AND expires_at IS NOT NULL AND expires_at <= %s", // phpcs:ignore WordPress.DB.PreparedSQL
				$now
			)
		);

		$customers = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT user_id) FROM {$table} WHERE entry_type IN ({$types})" ); // phpcs:ignore WordPress.DB.PreparedSQL,WordPress.DB.DirectDatabaseQuery

		return array(
			'rewards'     => $get( self::EARN ),
			'restored'    => $get( self::RESTORE ),
			'manual_add'  => $get( self::GRANT ),
			'redeemed'    => $get( self::REDEEM ),
			'reversed'    => $get( self::REVERSE ),
			'expired'     => $get( self::EXPIRE ),
			'deducted'    => $get( self::DEDUCT ),
			'transferred' => $get( self::TRANSFER ),
			'available'   => $this->round( $available ),
			'held'        => $this->round( $held ),
			'lapsed'      => $this->round( $lapsed ),
			'outstanding' => $this->round( $available + $held ),
			'customers'   => $customers,
		);
	}

	/**
	 * Per-customer summary.
	 *
	 * @param int $limit Row limit.
	 * @return array
	 */
	public function per_customer( $limit = 100 ) {
		global $wpdb;
		$table = WSAM_Database::credits();
		$types = $this->lot_types_sql();
		$now   = current_time( 'mysql' );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT user_id,
					COALESCE(SUM(CASE WHEN entry_type = 'earn' THEN amount ELSE 0 END),0) AS rewards,
					COALESCE(SUM(CASE WHEN entry_type IN ('restore','grant') THEN amount ELSE 0 END),0) AS added,
					COALESCE(SUM(CASE WHEN entry_type = 'redeem' THEN amount ELSE 0 END),0) AS redeemed,
					COALESCE(SUM(CASE WHEN entry_type = 'reverse' THEN amount ELSE 0 END),0) AS reversed,
					COALESCE(SUM(CASE WHEN entry_type = 'expire' THEN amount ELSE 0 END),0) AS expired,
					COALESCE(SUM(CASE WHEN entry_type = 'deduct' THEN amount ELSE 0 END),0) AS deducted,
					COALESCE(SUM(CASE WHEN entry_type IN ({$types}) AND remaining > 0 AND ( available_at IS NULL OR available_at <= %s ) AND ( expires_at IS NULL OR expires_at > %s ) THEN remaining ELSE 0 END),0) AS balance,
					COALESCE(SUM(CASE WHEN entry_type IN ({$types}) AND remaining > 0 AND available_at IS NOT NULL AND available_at > %s AND ( expires_at IS NULL OR expires_at > %s ) THEN remaining ELSE 0 END),0) AS held,
					MAX(created_at) AS last_activity
				 FROM {$table}
				 GROUP BY user_id
				 ORDER BY rewards DESC, added DESC
				 LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL
				$now,
				$now,
				$now,
				$now,
				absint( $limit )
			)
		);
	}

	/**
	 * Write off lots whose window has passed. Balances already exclude them, so
	 * this is bookkeeping — it keeps the report reconciling.
	 */
	public function expire_lots() {
		global $wpdb;
		$table = WSAM_Database::credits();
		$types = $this->lot_types_sql();
		$loops = 0;

		do {
			$loops++;
			$now = current_time( 'mysql' );

			$lots = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table}
					 WHERE entry_type IN ({$types}) AND remaining > 0
					 AND expires_at IS NOT NULL AND expires_at <= %s
					 LIMIT 200", // phpcs:ignore WordPress.DB.PreparedSQL
					$now
				)
			);

			foreach ( (array) $lots as $lot ) {
				$amount = $this->round( $lot->remaining );

				$updated = $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$table} SET remaining = 0, status = 'expired' WHERE id = %d AND remaining > 0", // phpcs:ignore WordPress.DB.PreparedSQL
						(int) $lot->id
					)
				);
				if ( ! $updated ) {
					continue;
				}

				$this->insert(
					array(
						'user_id'      => (int) $lot->user_id,
						'affiliate_id' => (int) $lot->affiliate_id,
						'entry_type'   => self::EXPIRE,
						'amount'       => $amount,
						'remaining'    => 0,
						'referral_id'  => $lot->referral_id,
						'order_id'     => $lot->order_id,
						'status'       => 'done',
						'note'         => sprintf(
							/* translators: %d: ledger row id. */
							__( 'Expired credit from entry #%d.', 'woocommerce-smart-affiliate-manager' ),
							(int) $lot->id
						),
					)
				);
			}
		} while ( ! empty( $lots ) && $loops < 25 );
	}

	/**
	 * Hand credit back when an order was never paid for.
	 *
	 * Credit is drawn down as soon as the order is created, which is what keeps
	 * two devices from spending the same balance twice. The cost of that is an
	 * order abandoned at the payment step holding the customer's credit
	 * hostage, so anything still awaiting payment after the grace window is
	 * released and the discount removed.
	 */
	public function sweep_unpaid_orders() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return;
		}

		/**
		 * Hours an unpaid order may hold credit before it is released.
		 *
		 * @param int $hours Grace window (0 disables the sweep).
		 */
		$hours = (int) apply_filters( 'wsam_credit_unpaid_release_hours', 24 );
		if ( $hours <= 0 ) {
			return;
		}

		$orders = wc_get_orders(
			array(
				'status'       => array( 'pending', 'checkout-draft' ),
				'date_created' => '<' . ( time() - ( $hours * HOUR_IN_SECONDS ) ),
				'limit'        => 100,
				'return'       => 'ids',
			)
		);

		foreach ( (array) $orders as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order || 'yes' !== $order->get_meta( self::DONE_META ) ) {
				continue;
			}
			$this->release_for_order( $order_id );
		}
	}

	/* --------------------------------------------------------------------- *
	 *  Rewarding sharers
	 * --------------------------------------------------------------------- */

	/**
	 * Grant credit for every credit-rewarded referral on a completed order.
	 *
	 * @param int $order_id Order id.
	 */
	public function maybe_grant_for_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		// A refunded order is handled by the reversal path.
		if ( (float) $order->get_total_refunded() > 0 ) {
			return;
		}

		$referrals = ( new WSAM_Referral() )->get_by_order( $order_id );
		if ( empty( $referrals ) ) {
			return;
		}

		$affiliate_model = new WSAM_Affiliate();
		$referral_model  = new WSAM_Referral();
		$payout_model    = new WSAM_Payout();

		/*
		 * First-time-buyer rule. Evaluated once per order: the programme pays
		 * for bringing in NEW customers, so a repeat purchase earns nothing.
		 */
		$new_customer = ! $this->new_customers_only() || $this->is_new_customer_order( $order );

		foreach ( $referrals as $referral ) {
			if ( in_array( $referral->status, array( 'rejected', 'paid' ), true ) ) {
				continue;
			}

			$affiliate = $affiliate_model->get( $referral->affiliate_id );
			if ( ! $this->is_credit_affiliate( $affiliate ) ) {
				continue; // Cash affiliate — normal payout flow.
			}
			if ( empty( $affiliate->user_id ) ) {
				continue; // No account to credit.
			}

			/*
			 * Repeat buyer: record the referral as rejected and say why, so the
			 * sharer's portal does not show a reward that will never arrive.
			 *
			 * Lifetime and recurring commissions are exempt by definition —
			 * those programmes exist to pay on repeat business from a customer
			 * the affiliate already introduced, so the first-purchase rule must
			 * not silently switch them off.
			 */
			$exempt_source = in_array( $referral->referral_source, array( 'lifetime', 'recurring' ), true );
			// A bonus row (e.g. upline commission) follows the seller's referral on the same order.
			if ( WSAM_Referral::is_bonus_referral( $referral ) ) {
				foreach ( $referrals as $seller_ref ) {
					if ( ! WSAM_Referral::is_bonus_referral( $seller_ref ) ) {
						$exempt_source = in_array( $seller_ref->referral_source, array( 'lifetime', 'recurring' ), true );
						break;
					}
				}
			}

			if ( ! $new_customer && ! $exempt_source ) {
				$referral_model->update( (int) $referral->id, array( 'status' => 'rejected' ) );
				// Do not leave it inflating an unpaid cash batch either.
				$payout_model->remove_referral( (int) $referral->id );
				$order->add_order_note(
					sprintf(
						/* translators: %s: affiliate code. */
						__( 'WSAM: no Share & Earn reward for %s — this buyer has purchased here before, and rewards are limited to first-time customers.', 'woocommerce-smart-affiliate-manager' ),
						$affiliate->affiliate_code
					)
				);
				$order->save();
				continue;
			}

			$amount = $this->round( $referral->commission_amount );
			if ( $amount <= 0 ) {
				// Nothing payable — settle it so it stops being re-examined.
				$referral_model->update( (int) $referral->id, array( 'status' => 'paid' ) );
				continue;
			}

			// Suspicious referrals are never auto-rewarded. They wait on the
			// Store Credit screen for the store owner to release or reject.
			if ( ! empty( $referral->flagged ) ) {
				continue;
			}

			// One grant per referral, ever — guarded by a lock as well as the
			// lookup, so two concurrent status transitions cannot both pass.
			$lock = 'wsam_credit_grant_' . (int) $referral->id;
			if ( get_transient( $lock ) ) {
				continue;
			}
			set_transient( $lock, 1, 30 );

			if ( $this->grant_for_referral( (int) $referral->id ) ) {
				delete_transient( $lock );
				continue;
			}

			$id = $this->grant(
				(int) $affiliate->user_id,
				$amount,
				array(
					'entry_type'   => self::EARN,
					'affiliate_id' => (int) $affiliate->id,
					'referral_id'  => (int) $referral->id,
					'order_id'     => (int) $order_id,
					'hold_days'    => $this->hold_days(),
					'note'         => sprintf(
						/* translators: %s: order number. */
						__( 'Share & Earn reward for order %s.', 'woocommerce-smart-affiliate-manager' ),
						$order->get_order_number()
					),
				)
			);

			delete_transient( $lock );

			if ( ! $id ) {
				continue;
			}

			/*
			 * If this referral was already sitting in an unpaid cash payout
			 * batch (e.g. created before the store switched sharers to credit),
			 * pull it out and re-total that batch so it can never be paid twice.
			 */
			$payout_model->remove_referral( (int) $referral->id );

			// Settled in credit — mark paid so it never enters a payout batch.
			$referral_model->update( (int) $referral->id, array( 'status' => 'paid' ) );

			$order->add_order_note(
				WSAM_Points::external()
					? sprintf(
						/* translators: 1: points, 2: affiliate code, 3: destination e.g. YITH points. */
						__( 'WSAM: Share & Earn reward of %1$s for %2$s. It goes to their %3$s balance once the hold period ends (straight away when there is no hold).', 'woocommerce-smart-affiliate-manager' ),
						WSAM_Points::plain( $amount, false ),
						$affiliate->affiliate_code,
						WSAM_Points::destination_name()
					)
					: sprintf(
						/* translators: 1: amount, 2: affiliate code. */
						__( 'WSAM: %1$s store credit granted to %2$s for this referral.', 'woocommerce-smart-affiliate-manager' ),
						WSAM_Points::plain( ( $amount ) ),
						$affiliate->affiliate_code
					)
			);
			$order->save();

			$this->notify_grant( (int) $affiliate->user_id, $amount, $order );
		}
	}

	/**
	 * The reward row for a referral, if one exists.
	 *
	 * @param int $referral_id Referral id.
	 * @return object|null
	 */
	public function grant_for_referral( $referral_id ) {
		global $wpdb;
		$table = WSAM_Database::credits();
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE entry_type = %s AND referral_id = %d ORDER BY id ASC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL
				self::EARN,
				absint( $referral_id )
			)
		);
	}

	/**
	 * Referrals belonging to credit-rewarded affiliates that were flagged as
	 * suspicious and therefore never auto-rewarded.
	 *
	 * @param int $limit Row limit.
	 * @return array
	 */
	public function held_referrals( $limit = 50 ) {
		global $wpdb;
		$referrals = WSAM_Database::referrals();
		$credits   = WSAM_Database::credits();

		$listed = WSAM_Referral::listed_sql( 'r' );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.* FROM {$referrals} r
				 WHERE r.flagged = 1
				 AND r.status IN ('pending','approved'){$listed}
				 AND NOT EXISTS (
					SELECT 1 FROM {$credits} c WHERE c.entry_type = 'earn' AND c.referral_id = r.id
				 )
				 ORDER BY r.id DESC
				 LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL
				absint( $limit )
			)
		);

		$model = new WSAM_Affiliate();
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$affiliate = $model->get( $row->affiliate_id );
			if ( $this->is_credit_affiliate( $affiliate ) ) {
				$row->affiliate = $affiliate;
				$out[]          = $row;
			}
		}
		return $out;
	}

	/**
	 * Claw back rewards when an order is refunded or cancelled.
	 *
	 * @param int $order_id Order id.
	 */
	public function maybe_reverse_for_order( $order_id ) {
		$referrals = ( new WSAM_Referral() )->get_by_order( $order_id );
		foreach ( (array) $referrals as $referral ) {
			$this->reverse_referral( (int) $referral->id, $order_id );
		}
	}

	/**
	 * Reverse the reward for one referral.
	 *
	 * @param int $referral_id Referral id.
	 * @param int $order_id    Order id (for the note).
	 * @return bool Whether a reward was found and handled.
	 */
	public function reverse_referral( $referral_id, $order_id = 0 ) {
		global $wpdb;
		$lot = $this->grant_for_referral( $referral_id );
		if ( ! $lot ) {
			return false;
		}
		if ( 'reversed' === $lot->status ) {
			return true; // Already clawed back.
		}
		if ( 'transferred' === $lot->status ) {
			return $this->reverse_transferred( $lot, $referral_id, $order_id );
		}

		$table     = WSAM_Database::credits();
		$reclaimed = $this->round( $lot->remaining );
		$granted   = $this->round( $lot->amount );
		$spent     = $this->round( $granted - $reclaimed );

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET remaining = 0, status = 'reversed' WHERE id = %d AND status <> 'reversed'", // phpcs:ignore WordPress.DB.PreparedSQL
				(int) $lot->id
			)
		);
		if ( false === $updated ) {
			return false; // Database error — do not claim this was handled.
		}
		if ( 0 === (int) $updated ) {
			return true; // A parallel request already reversed it.
		}

		$note = $spent > 0
			? sprintf(
				/* translators: %s: amount already spent. */
				__( 'Reward reversed after the order was refunded or cancelled. %s had already been spent and cannot be reclaimed.', 'woocommerce-smart-affiliate-manager' ),
				WSAM_Points::plain( ( $spent ) )
			)
			: __( 'Reward reversed after the order was refunded or cancelled.', 'woocommerce-smart-affiliate-manager' );

		$this->insert(
			array(
				'user_id'      => (int) $lot->user_id,
				'affiliate_id' => (int) $lot->affiliate_id,
				'entry_type'   => self::REVERSE,
				'amount'       => $reclaimed,
				'remaining'    => 0,
				'referral_id'  => (int) $referral_id,
				'order_id'     => $order_id ? (int) $order_id : $lot->order_id,
				'status'       => 'done',
				'note'         => $note,
			)
		);

		$order = $order_id ? wc_get_order( $order_id ) : null;
		if ( $order ) {
			$order->add_order_note(
				sprintf(
					/* translators: 1: reclaimed amount, 2: spent amount. */
					__( 'WSAM: Store-credit reward reversed. %1$s reclaimed, %2$s already spent.', 'woocommerce-smart-affiliate-manager' ),
					WSAM_Points::plain( ( $reclaimed ) ),
					WSAM_Points::plain( ( $spent ) )
				)
			);
			$order->save();
		}

		do_action( 'wsam_credit_reversed', (int) $lot->id, (int) $lot->user_id, $reclaimed, $spent );

		return true;
	}

	/* --------------------------------------------------------------------- *
	 *  Smart Loyalty points (e.g. Z-Coins)
	 * --------------------------------------------------------------------- */

	/**
	 * Move a lot that was just added (reward, refund return or manual grant) straight away when it is spendable now.
	 *
	 * @param int $lot_id Ledger row id.
	 */
	public function transfer_new_lot( $lot_id ) {
		if ( ! WSAM_Points::external() ) {
			return;
		}
		global $wpdb;
		$table = WSAM_Database::credits();
		$lot   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $lot_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$this->transfer_lot( $lot );
	}

	/**
	 * Hourly check (on page loads) for credit whose hold has ended.
	 */
	public function maybe_transfer_to_loyalty() {
		if ( ! WSAM_Points::external() || get_transient( 'wsam_loyalty_transfer_check' ) ) {
			return;
		}
		set_transient( 'wsam_loyalty_transfer_check', 1, HOUR_IN_SECONDS );
		$this->transfer_to_loyalty();
	}

	/**
	 * Move every spendable lot to Smart Loyalty: new rewards once their hold ends, and balances
	 * customers already had here, so each customer ends up with one points balance.
	 *
	 * @param int $limit Max lots per run.
	 * @return int Lots moved.
	 */
	public function transfer_to_loyalty( $limit = 300 ) {
		if ( ! WSAM_Points::external() ) {
			return 0;
		}
		global $wpdb;
		$table = WSAM_Database::credits();
		$types = $this->lot_types_sql();
		$now   = current_time( 'mysql' );
		$lots  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table}
				 WHERE entry_type IN ({$types}) AND status = 'active' AND remaining > 0
				 AND ( available_at IS NULL OR available_at <= %s )
				 AND ( expires_at IS NULL OR expires_at > %s )
				 ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL
				$now,
				$now,
				absint( $limit )
			)
		);
		$moved = 0;
		foreach ( (array) $lots as $lot ) {
			if ( $this->transfer_lot( $lot ) ) {
				++$moved;
			}
		}
		return $moved;
	}

	/**
	 * Move one lot's remaining credit to the customer's Smart Loyalty balance.
	 *
	 * @param object|null $lot Ledger row.
	 * @return bool
	 */
	public function transfer_lot( $lot ) {
		if ( ! WSAM_Points::external() || ! $lot || 'active' !== $lot->status || ! in_array( $lot->entry_type, self::lot_types(), true ) ) {
			return false;
		}
		$now = current_time( 'mysql' );
		if ( ( $lot->available_at && $lot->available_at > $now ) || ( $lot->expires_at && $lot->expires_at <= $now ) ) {
			return false;
		}
		$amount = $this->round( $lot->remaining );
		$points = WSAM_Points::to_points( $amount );
		if ( $amount <= 0 || $points <= 0 ) {
			return false;
		}

		global $wpdb;
		$table = WSAM_Database::credits();
		// Claim the lot first, so two requests can never move the same credit twice.
		$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET remaining = 0, status = 'transferred' WHERE id = %d AND status = 'active' AND remaining > 0", (int) $lot->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( 1 !== (int) $claimed ) {
			return false;
		}

		$ref      = 'wsam_lot:' . (int) $lot->id;
		$order    = $lot->order_id ? wc_get_order( (int) $lot->order_id ) : null;
		$sly_note = $lot->note ? $lot->note : __( 'Share & Earn reward', 'woocommerce-smart-affiliate-manager' );
		$use_yith = WSAM_Points::yith();
		$dest     = WSAM_Points::destination_name();
		if ( $use_yith ) {
			$added  = WSAM_Yith::add( (int) $lot->user_id, $points, $sly_note, (int) $lot->order_id );
			$exists = false;
			if ( $added ) {
				// Remember how many points this lot gave, so a refund can take exactly that back.
				update_user_meta( (int) $lot->user_id, '_wsam_yith_pts_' . (int) $lot->id, $points );
			}
		} else {
			$added  = SLY_Points::add(
				(int) $lot->user_id,
				$points,
				'referral',
				array(
					'ref'        => $ref,
					'order_id'   => (int) $lot->order_id,
					'note'       => $sly_note,
					'unique'     => true,
					'created_by' => 0,
				)
			);
			$exists = ! $added && SLY_Points::exists( (int) $lot->user_id, 'referral', $ref );
		}
		if ( ! $added && ! $exists ) {
			// The points plugin refused it: put the credit back where it was.
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET remaining = %f, status = 'active' WHERE id = %d AND status = 'transferred'", $amount, (int) $lot->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			return false;
		}

		$label = WSAM_Points::points_text( $points );
		$this->insert(
			array(
				'user_id'      => (int) $lot->user_id,
				'affiliate_id' => (int) $lot->affiliate_id,
				'entry_type'   => self::TRANSFER,
				'amount'       => $amount,
				'remaining'    => 0,
				'referral_id'  => $lot->referral_id ? (int) $lot->referral_id : null,
				'order_id'     => $lot->order_id ? (int) $lot->order_id : null,
				'status'       => 'done',
				/* translators: 1: points, e.g. "250 points". 2: destination, e.g. YITH points. */
				'note'         => sprintf( __( 'Moved to the %2$s balance as %1$s.', 'woocommerce-smart-affiliate-manager' ), $label, $dest ),
			)
		);
		if ( $order && self::EARN === $lot->entry_type ) {
			/* translators: 1: points, e.g. "250 points". 2: destination, e.g. YITH points. */
			$order->add_order_note( sprintf( __( 'WSAM: Share & Earn reward of %1$s added to the sharer\'s %2$s balance.', 'woocommerce-smart-affiliate-manager' ), $label, $dest ) );
		}

		/**
		 * Fires after credit was moved to Smart Loyalty.
		 *
		 * @param object $lot    Ledger row (before the move).
		 * @param int    $points Points added.
		 */
		do_action( 'wsam_credit_transferred_to_loyalty', $lot, $points );
		return true;
	}

	/**
	 * Take a Share & Earn reward back from the Smart Loyalty balance after a refund or cancellation.
	 *
	 * @param object $lot         Ledger row (status "transferred").
	 * @param int    $referral_id Referral id.
	 * @param int    $order_id    Order id.
	 * @return bool Whether it was handled.
	 */
	private function reverse_transferred( $lot, $referral_id, $order_id ) {
		global $wpdb;
		$order    = $order_id ? wc_get_order( $order_id ) : null;
		$ref      = 'wsam_lot:' . (int) $lot->id;
		$yith_pts = get_user_meta( (int) $lot->user_id, '_wsam_yith_pts_' . (int) $lot->id, true );
		$use_yith = '' !== (string) $yith_pts; // This lot was paid into YITH.
		$dest     = $use_yith ? __( 'YITH points', 'woocommerce-smart-affiliate-manager' ) : __( 'Smart Loyalty', 'woocommerce-smart-affiliate-manager' );

		if ( ( $use_yith && ! WSAM_Points::yith_available() ) || ( ! $use_yith && ! WSAM_Points::loyalty_available() ) ) {
			if ( $order ) {
				/* translators: %s: destination, e.g. YITH points. */
				$order->add_order_note( sprintf( __( 'WSAM: this Share & Earn reward was already moved to %s, but that plugin is not active, so it could not be taken back. Deduct it by hand.', 'woocommerce-smart-affiliate-manager' ), $dest ) );
				$order->save();
			}
			return false;
		}

		if ( $use_yith ) {
			$points = (int) $yith_pts;
		} else {
			$sly    = SLY_Points::table();
			$points = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(points),0) FROM {$sly} WHERE user_id = %d AND type = 'referral' AND ref = %s", (int) $lot->user_id, $ref ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		}

		$table   = WSAM_Database::credits();
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'reversed' WHERE id = %d AND status = 'transferred'", (int) $lot->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( 1 !== (int) $updated ) {
			return true; // A parallel request already handled it.
		}

		if ( $points > 0 ) {
			/* translators: %s: order number. */
			$rev_note = $order ? sprintf( __( 'Share & Earn reward reversed (order #%s refunded or cancelled).', 'woocommerce-smart-affiliate-manager' ), $order->get_order_number() ) : __( 'Share & Earn reward reversed.', 'woocommerce-smart-affiliate-manager' );
			if ( $use_yith ) {
				WSAM_Yith::add( (int) $lot->user_id, -$points, $rev_note, $order_id ? (int) $order_id : (int) $lot->order_id );
				delete_user_meta( (int) $lot->user_id, '_wsam_yith_pts_' . (int) $lot->id );
			} else {
				SLY_Points::add(
					(int) $lot->user_id,
					-$points,
					'referral_reverse',
					array(
						'ref'        => $ref,
						'order_id'   => $order_id ? (int) $order_id : (int) $lot->order_id,
						'note'       => $rev_note,
						'unique'     => true,
						'created_by' => 0,
					)
				);
			}
		}

		$label = WSAM_Points::points_text( $points );
		$this->insert(
			array(
				'user_id'      => (int) $lot->user_id,
				'affiliate_id' => (int) $lot->affiliate_id,
				'entry_type'   => self::REVERSE,
				'amount'       => 0,
				'remaining'    => 0,
				'referral_id'  => (int) $referral_id,
				'order_id'     => $order_id ? (int) $order_id : $lot->order_id,
				'status'       => 'done',
				/* translators: 1: points. 2: destination, e.g. YITH points. */
				'note'         => sprintf( __( 'Reward reversed after the order was refunded or cancelled: %1$s taken back from the %2$s balance.', 'woocommerce-smart-affiliate-manager' ), $label, $dest ),
			)
		);
		if ( $order ) {
			/* translators: 1: points. 2: destination, e.g. YITH points. */
			$order->add_order_note( sprintf( __( 'WSAM: Share & Earn reward reversed. %1$s taken back from the sharer\'s %2$s balance.', 'woocommerce-smart-affiliate-manager' ), $label, $dest ) );
			$order->save();
		}
		do_action( 'wsam_credit_reversed', (int) $lot->id, (int) $lot->user_id, 0, 0 );
		return true;
	}

	/**
	 * Tell the core reversal path that we own clawing back this referral.
	 *
	 * @param bool     $handled  Whether someone handled it.
	 * @param object   $referral Referral row.
	 * @param WC_Order $order    Order (may be null).
	 * @return bool
	 */
	public function handle_paid_reversal( $handled, $referral, $order ) {
		if ( $handled ) {
			return $handled;
		}
		if ( ! $this->grant_for_referral( (int) $referral->id ) ) {
			return $handled; // Not a credit reward — leave it to the core note.
		}

		$order_id = $order ? $order->get_id() : (int) $referral->order_id;
		$this->reverse_referral( (int) $referral->id, (int) $order_id );

		// The commission itself is void now.
		( new WSAM_Referral() )->update( (int) $referral->id, array( 'status' => 'rejected' ) );

		return true;
	}

	/**
	 * Email the customer that they earned credit.
	 *
	 * @param int      $user_id User id.
	 * @param float    $amount  Amount.
	 * @param WC_Order $order   Order.
	 */
	private function notify_grant( $user_id, $amount, $order ) {
		if ( ! $this->settings->is_enabled( 'emails_affiliate_enabled' ) || WSAM_Points::hide_customer_points() ) {
			return;
		}
		$user = get_userdata( $user_id );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return;
		}

		$loyalty = WSAM_Points::loyalty();
		$hold    = $this->hold_days();
		$expiry  = $this->next_expiry( $user_id );
		$date   = $expiry ? mysql2date( get_option( 'date_format' ), $expiry ) : '';

		$hold_notice = $hold > 0
			? sprintf(
				/* translators: %d: number of days. */
				_n( 'It becomes available to spend in %d day, once the sale has settled.', 'It becomes available to spend in %d days, once the sale has settled.', $hold, 'woocommerce-smart-affiliate-manager' ),
				(int) $hold
			)
			: '';

		$expiry_notice = $date
			? sprintf(
				/* translators: %s: date. */
				__( 'Use it before %s.', 'woocommerce-smart-affiliate-manager' ),
				$date
			)
			: '';

		WSAM_Email::send_template(
			'credit_earned',
			$user->user_email,
			array(
				'name'          => trim( $user->first_name ) ? $user->first_name : $user->display_name,
				'amount'        => WSAM_Points::plain( $amount, false ),
				'balance'       => $loyalty ? SLY_Points::format( SLY_Points::balance( $user_id ) ) : WSAM_Points::plain( $this->balance( $user_id ) ),
				'credit_label'  => $loyalty ? WSAM_Points::loyalty_label() : strtolower( $this->label() ),
				'order_number'  => $order ? $order->get_order_number() : '',
				'hold_notice'   => $hold_notice,
				'expiry_notice' => $loyalty ? '' : $expiry_notice,
				'expiry_date'   => $loyalty ? '' : $date,
				'shop_url'      => wc_get_page_permalink( 'shop' ),
				'account_url'   => $loyalty && class_exists( 'SLY_Account' ) && function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( SLY_Account::endpoint() ) : $this->account_url(),
			)
		);
	}

	/* --------------------------------------------------------------------- *
	 *  Redemption at checkout
	 * --------------------------------------------------------------------- */

	/**
	 * Whether the current visitor has asked to spend their credit.
	 *
	 * @return bool
	 */
	private function is_applied() {
		if ( ! is_user_logged_in() || ! function_exists( 'WC' ) || ! WC()->session ) {
			return false;
		}

		/*
		 * Auto-apply is the default because it is the only approach that works
		 * everywhere: the fee is added server-side during cart calculation, so
		 * the block cart/checkout and the Store API get it too — neither of
		 * which fires the classic totals hooks our Apply button renders on.
		 * A customer can still opt out per cart where that button exists.
		 */
		if ( $this->auto_apply() ) {
			// A standing "don't use my credit" preference wins. It lives in user
			// meta rather than the session so it is honoured on a block
			// checkout, where there is no Apply/Remove control to click.
			if ( get_user_meta( get_current_user_id(), self::OPT_OUT_META, true ) ) {
				return false;
			}
			return ! WC()->session->get( self::SKIP_KEY );
		}

		return (bool) WC()->session->get( self::SESSION_KEY );
	}

	/**
	 * Whether credit is applied to eligible carts without the customer asking.
	 *
	 * @return bool
	 */
	public function auto_apply() {
		return (bool) $this->settings->is_enabled( 'credit_auto_apply' );
	}

	/**
	 * The internal fee name. Used for matching on the saved order; the customer
	 * sees label() via the same string, and matching also accepts the slugged
	 * form so a renamed label cannot orphan an applied fee.
	 *
	 * @return string
	 */
	private function fee_name() {
		return $this->label();
	}

	/**
	 * How much credit applies to the current cart.
	 *
	 * Capped at the POST-discount items subtotal: tax and shipping only ever add
	 * to what is owed, and using the post-coupon figure means credit can never
	 * be burned against an amount the customer no longer has to pay.
	 *
	 * @param WC_Cart|null $cart Cart.
	 * @return float
	 */
	public function applicable_amount( $cart = null ) {
		if ( ! is_user_logged_in() || ! $this->redeem_enabled() ) {
			return 0.0;
		}
		$cart = $cart ? $cart : ( function_exists( 'WC' ) ? WC()->cart : null );
		if ( ! $cart ) {
			return 0.0;
		}

		$balance = $this->balance( get_current_user_id() );
		if ( $balance <= 0 ) {
			return 0.0;
		}

		$payable = (float) $cart->get_subtotal() - (float) $cart->get_discount_total();
		$cap     = $this->round( max( 0, $payable ) );

		return $this->round( min( $balance, $cap ) );
	}

	/**
	 * Apply the credit as a negative fee.
	 *
	 * @param WC_Cart|null $cart Cart.
	 */
	public function apply_credit_fee( $cart = null ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		// With YITH the customer spends one combined balance through YITH's own redeem box.
		if ( WSAM_Points::hide_customer_points() ) {
			return;
		}
		if ( ! $this->is_applied() ) {
			return;
		}
		$cart = $cart ? $cart : WC()->cart;

		/*
		 * Only ever touch the shopper's own live cart. This hook also fires for
		 * cloned carts — most importantly WooCommerce Subscriptions' recurring
		 * cart, whose fees are copied onto the subscription and then onto every
		 * renewal order. A credit fee there would discount renewals forever with
		 * no ledger behind it.
		 */
		if ( function_exists( 'WC' ) && WC()->cart && $cart !== WC()->cart ) {
			return;
		}
		if ( class_exists( 'WC_Subscriptions_Cart' ) && method_exists( 'WC_Subscriptions_Cart', 'get_calculation_type' ) && 'none' !== WC_Subscriptions_Cart::get_calculation_type() ) {
			return;
		}

		$amount = $this->applicable_amount( $cart );
		if ( $amount <= 0 ) {
			return;
		}
		$cart->add_fee( $this->fee_name(), -$amount, false );
	}

	/**
	 * Remove the tax WooCommerce would spread across items for our negative
	 * fee, so store credit reduces the total by exactly its face value.
	 *
	 * @param array  $taxes Calculated fee taxes.
	 * @param object $fee   Fee props (->object is the WC fee).
	 * @return array
	 */
	public function zero_credit_fee_taxes( $taxes, $fee ) {
		if ( isset( $fee->object->id ) && sanitize_title( $this->fee_name() ) === $fee->object->id ) {
			return array();
		}
		return $taxes;
	}

	/**
	 * Total credit applied to a saved order, read from its fee lines.
	 *
	 * @param WC_Order $order Order.
	 * @return array List of matching fee items.
	 */
	private function credit_fee_items( $order ) {
		$name  = $this->fee_name();
		$slug  = sanitize_title( $name );
		$items = array();

		foreach ( $order->get_items( 'fee' ) as $item_id => $fee ) {
			if ( (float) $fee->get_total() >= 0 ) {
				continue;
			}
			$fee_name = (string) $fee->get_name();
			if ( $fee_name === $name || sanitize_title( $fee_name ) === $slug ) {
				$items[ $item_id ] = $fee;
			}
		}
		return $items;
	}

	/**
	 * Render the "apply credit" row inside the cart / checkout totals.
	 */
	public function render_toggle_row() {
		if ( ! is_user_logged_in() || WSAM_Points::hide_customer_points() ) {
			return;
		}
		$user_id = get_current_user_id();
		$balance = $this->balance( $user_id );
		$pending = $this->pending_balance( $user_id );

		if ( $balance <= 0 && $pending <= 0 ) {
			return;
		}

		wp_enqueue_style( 'wsam-credit' );
		wp_enqueue_script( 'wsam-credit' );

		// "Remove" must only offer to remove something that is really there: a
		// fully discounted cart owes nothing, so no credit is applied to it.
		$applied = $this->is_applied() && $this->applicable_amount() > 0;
		$expiry  = $this->next_available( $user_id );
		?>
		<tr class="wsam-credit-row">
			<th><?php echo esc_html( $this->label() ); ?></th>
			<td data-title="<?php echo esc_attr( $this->label() ); ?>">
				<?php if ( $balance > 0 ) : ?>
					<span class="wsam-credit-balance"><?php echo wp_kses_post( WSAM_Points::price( $balance ) ); ?></span>
					<button type="button"
						class="wsam-credit-toggle"
						data-apply="<?php echo $applied ? '0' : '1'; ?>"
						data-nonce="<?php echo esc_attr( wp_create_nonce( self::NONCE ) ); ?>">
						<?php echo $applied ? esc_html__( 'Remove', 'woocommerce-smart-affiliate-manager' ) : esc_html__( 'Apply to this order', 'woocommerce-smart-affiliate-manager' ); ?>
					</button>
				<?php endif; ?>

				<?php if ( $pending > 0 ) : ?>
					<small class="wsam-credit-clearing">
						<?php
						if ( $expiry ) {
							printf(
								/* translators: 1: amount, 2: date it becomes available. */
								esc_html__( '%1$s more available from %2$s', 'woocommerce-smart-affiliate-manager' ),
								wp_kses_post( WSAM_Points::price( $pending ) ),
								esc_html( mysql2date( get_option( 'date_format' ), $expiry ) )
							);
						} else {
							printf(
								/* translators: %s: amount. */
								esc_html__( '%s still clearing', 'woocommerce-smart-affiliate-manager' ),
								wp_kses_post( WSAM_Points::price( $pending ) )
							);
						}
						?>
					</small>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * The date the customer's next clearing credit becomes spendable.
	 *
	 * @param int $user_id User id.
	 * @return string MySQL datetime, or ''.
	 */
	public function next_available( $user_id ) {
		global $wpdb;
		$table = WSAM_Database::credits();
		$types = $this->lot_types_sql();
		$now   = current_time( 'mysql' );

		$date = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MIN(available_at) FROM {$table}
				 WHERE user_id = %d AND entry_type IN ({$types}) AND remaining > 0
				 AND available_at IS NOT NULL AND available_at > %s
				 AND ( expires_at IS NULL OR expires_at > %s )", // phpcs:ignore WordPress.DB.PreparedSQL
				absint( $user_id ),
				$now,
				$now
			)
		);
		return $date ? $date : '';
	}

	/**
	 * Register the credit assets under their own handles, so redemption works
	 * even when Share & Earn itself is switched off.
	 */
	public function register_assets() {
		wp_register_style( 'wsam-credit', WSAM_PLUGIN_URL . 'assets/css/share-earn.css', array(), WSAM_VERSION );

		// On our own account page, enqueue now so the stylesheet lands in the
		// head rather than the footer (which would flash unstyled content).
		if ( function_exists( 'is_account_page' ) && is_account_page() ) {
			wp_enqueue_style( 'wsam-credit' );
		}
		wp_register_script( 'wsam-credit', WSAM_PLUGIN_URL . 'assets/js/credit.js', array( 'jquery' ), WSAM_VERSION, true );
		wp_localize_script(
			'wsam-credit',
			'wsamCredit',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'i18n'    => array(
					'working' => __( 'Working…', 'woocommerce-smart-affiliate-manager' ),
					'error'   => __( 'Something went wrong. Please reload and try again.', 'woocommerce-smart-affiliate-manager' ),
				),
			)
		);
	}

	/**
	 * AJAX: switch credit redemption on/off for this cart.
	 */
	public function ajax_toggle() {
		check_ajax_referer( self::NONCE, 'nonce' );

		if ( ! is_user_logged_in() || ! $this->redeem_enabled() ) {
			wp_send_json_error( array( 'message' => __( 'Store credit is unavailable.', 'woocommerce-smart-affiliate-manager' ) ), 403 );
		}
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please reload the page.', 'woocommerce-smart-affiliate-manager' ) ), 400 );
		}

		$apply = isset( $_POST['apply'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['apply'] ) );

		if ( $this->auto_apply() ) {
			// Auto-apply mode stores the opt-OUT, so a fresh cart still applies.
			WC()->session->set( self::SKIP_KEY, $apply ? 0 : 1 );
		} else {
			WC()->session->set( self::SESSION_KEY, $apply ? 1 : 0 );
		}

		if ( WC()->cart ) {
			WC()->cart->calculate_totals();
		}

		wp_send_json_success(
			array(
				'applied' => $apply,
				'amount'  => $this->applicable_amount(),
			)
		);
	}

	/**
	 * Settle applied credit against the ledger.
	 *
	 * Reads the amount from the SAVED order rather than the session, so classic
	 * checkout, the Store API and the order-pay page all behave identically. If
	 * the balance moved underneath the order (a second device, an expiry) the
	 * fee line is corrected downwards so the store never gives away credit the
	 * customer did not have.
	 *
	 * @param int|WC_Order $order_id Order id or object.
	 */
	public function redeem_for_order( $order_id ) {
		$order = is_a( $order_id, 'WC_Order' ) ? $order_id : wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		if ( 'yes' === $order->get_meta( self::DONE_META ) ) {
			return; // Already settled.
		}

		$fees = $this->credit_fee_items( $order );
		if ( empty( $fees ) ) {
			return; // No credit on this order.
		}

		$user_id = (int) $order->get_customer_id();
		if ( $user_id <= 0 ) {
			return;
		}

		/*
		 * Count the tax line too. It should be zero (see
		 * zero_credit_fee_taxes), but if another extension re-taxes the fee the
		 * ledger must still record the full value the customer received.
		 */
		$applied = 0.0;
		foreach ( $fees as $fee ) {
			$applied += abs( (float) $fee->get_total() + (float) $fee->get_total_tax() );
		}
		$applied = $this->round( $applied );
		if ( $applied <= 0 ) {
			return;
		}

		// One settlement at a time per customer. If another request holds the
		// lock, come back shortly — dropping it here would leave the order
		// discounted with nothing taken off the ledger.
		$lock = 'wsam_credit_redeem_' . $user_id;
		if ( get_transient( $lock ) ) {
			if ( ! wp_next_scheduled( 'wsam_credit_settle_order', array( (int) $order->get_id() ) ) ) {
				wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'wsam_credit_settle_order', array( (int) $order->get_id() ) );
			}
			return;
		}
		set_transient( $lock, 1, 30 );

		// Re-check under the lock — another hook may have just settled this.
		$fresh = wc_get_order( $order->get_id() );
		if ( $fresh && 'yes' === $fresh->get_meta( self::DONE_META ) ) {
			delete_transient( $lock );
			return;
		}

		$taken = $this->consume( $user_id, $applied );

		if ( $taken > 0 ) {
			$this->insert(
				array(
					'user_id'    => $user_id,
					'entry_type' => self::REDEEM,
					'amount'     => $taken,
					'remaining'  => 0,
					'order_id'   => (int) $order->get_id(),
					'status'     => 'done',
					'note'       => sprintf(
						/* translators: %s: order number. */
						__( 'Spent on order %s.', 'woocommerce-smart-affiliate-manager' ),
						$order->get_order_number()
					),
				)
			);
		}

		$order->update_meta_data( self::DONE_META, 'yes' );
		$order->update_meta_data( self::FEE_META, $taken );

		// Shortfall: correct the order so the discount matches what was spent.
		if ( $taken + 0.0001 < $applied ) {
			$this->rewrite_fee( $order, $taken );
			$order->add_order_note(
				sprintf(
					/* translators: 1: applied amount, 2: available amount. */
					__( 'WSAM: %1$s store credit was applied at checkout but only %2$s was available, so the order total has been corrected. Please review the payment taken.', 'woocommerce-smart-affiliate-manager' ),
					WSAM_Points::plain( ( $applied ) ),
					WSAM_Points::plain( ( $taken ) )
				)
			);
		}

		$order->save();

		// Clear the flags so the next cart starts clean.
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( self::SESSION_KEY, 0 );
			WC()->session->set( self::SKIP_KEY, 0 );
		}

		delete_transient( $lock );

		do_action( 'wsam_credit_redeemed', $user_id, $taken, $order->get_id() );
	}

	/**
	 * Set the credit fee on an order to a new (smaller) amount, or remove it.
	 *
	 * @param WC_Order $order  Order.
	 * @param float    $amount New credit amount (0 removes the fee).
	 */
	private function rewrite_fee( $order, $amount ) {
		$amount = $this->round( $amount );
		$fees   = $this->credit_fee_items( $order );
		$first  = true;

		foreach ( $fees as $item_id => $fee ) {
			if ( $first && $amount > 0 ) {
				$fee->set_total( -$amount );
				$fee->set_total_tax( 0 );
				$fee->save();
				$first = false;
				continue;
			}
			$order->remove_item( $item_id );
		}

		$order->calculate_totals( false );
	}

	/**
	 * Put spent credit back when an order is refunded or cancelled.
	 *
	 * @param int $order_id Order id.
	 */
	public function restore_for_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		if ( 'yes' !== $order->get_meta( self::DONE_META ) ) {
			return;
		}
		if ( 'yes' === $order->get_meta( self::RESTORE_META ) ) {
			return;
		}
		$amount = $this->round( $order->get_meta( self::FEE_META ) );
		if ( $amount <= 0 ) {
			return;
		}
		$user_id = (int) $order->get_customer_id();
		if ( $user_id <= 0 ) {
			return;
		}

		$this->grant(
			$user_id,
			$amount,
			array(
				'entry_type' => self::RESTORE,
				'order_id'   => (int) $order->get_id(),
				'note'       => sprintf(
					/* translators: %s: order number. */
					__( 'Credit returned after order %s was refunded or cancelled.', 'woocommerce-smart-affiliate-manager' ),
					$order->get_order_number()
				),
			)
		);

		$order->update_meta_data( self::RESTORE_META, 'yes' );
		$order->add_order_note(
			sprintf(
				/* translators: %s: amount. */
				__( 'WSAM: %s store credit returned to the customer.', 'woocommerce-smart-affiliate-manager' ),
				WSAM_Points::plain( ( $amount ) )
			)
		);
		$order->save();
	}

	/**
	 * A failed payment: hand the credit back AND strip the discount, so the
	 * order can be retried at full price without the credit being spent twice.
	 *
	 * @param int $order_id Order id.
	 */
	public function release_for_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		if ( 'yes' !== $order->get_meta( self::DONE_META ) ) {
			return;
		}
		// Never hand the same credit back twice: an order that was already
		// refunded (or released) must not release again on a later status flip.
		if ( 'yes' === $order->get_meta( self::RESTORE_META ) ) {
			return;
		}
		$amount = $this->round( $order->get_meta( self::FEE_META ) );
		if ( $amount <= 0 ) {
			return;
		}
		$user_id = (int) $order->get_customer_id();
		if ( $user_id <= 0 ) {
			return;
		}

		$this->grant(
			$user_id,
			$amount,
			array(
				'entry_type' => self::RESTORE,
				'order_id'   => (int) $order->get_id(),
				'note'       => sprintf(
					/* translators: %s: order number. */
					__( 'Credit released after payment failed for order %s.', 'woocommerce-smart-affiliate-manager' ),
					$order->get_order_number()
				),
			)
		);

		// Remove the discount and reset the flags so a retry starts clean.
		$this->rewrite_fee( $order, 0 );
		$order->delete_meta_data( self::DONE_META );
		$order->update_meta_data( self::FEE_META, 0 );
		$order->update_meta_data( self::RESTORE_META, 'yes' );
		$order->add_order_note(
			sprintf(
				/* translators: %s: amount. */
				__( 'WSAM: payment failed — %s store credit returned and removed from this order. The customer can re-apply it at the cart.', 'woocommerce-smart-affiliate-manager' ),
				WSAM_Points::plain( ( $amount ) )
			)
		);
		$order->save();
	}

	/* --------------------------------------------------------------------- *
	 *  Customer-facing display
	 * --------------------------------------------------------------------- */

	/* --------------------------------------------------------------------- *
	 *  My Account endpoint  (/my-account/store-credit/)
	 * --------------------------------------------------------------------- */

	/**
	 * Register our endpoint with WooCommerce. Adding it to WC's own query vars
	 * means WooCommerce creates the rewrite endpoint and routes the template
	 * for us, exactly as it does for Orders or Downloads.
	 *
	 * @param array $vars WC query vars.
	 * @return array
	 */
	public function add_account_query_var( $vars ) {
		if ( is_array( $vars ) && ! isset( $vars[ self::ENDPOINT ] ) ) {
			$vars[ self::ENDPOINT ] = self::ENDPOINT;
		}
		return $vars;
	}

	/**
	 * Flush rewrite rules once per plugin version, so the new account URL works
	 * without the store owner having to re-save permalinks.
	 */
	public function maybe_flush_rewrites() {
		if ( get_option( self::FLUSH_OPTION ) === WSAM_VERSION ) {
			return;
		}
		flush_rewrite_rules( false );
		update_option( self::FLUSH_OPTION, WSAM_VERSION );
	}

	/**
	 * Add the menu item, just above Log out.
	 *
	 * Hidden for customers with no credit history at all, so the account menu
	 * stays clean for ordinary shoppers.
	 *
	 * @param array $items Menu items.
	 * @return array
	 */
	public function add_account_menu_item( $items ) {
		if ( ! is_array( $items ) || ! is_user_logged_in() || WSAM_Points::hide_customer_points() ) {
			return $items;
		}
		if ( ! $this->show_account_tab( get_current_user_id() ) ) {
			return $items;
		}

		$label = $this->label();
		$new   = array();

		foreach ( $items as $key => $value ) {
			if ( 'customer-logout' === $key ) {
				$new[ self::ENDPOINT ] = $label;
			}
			$new[ $key ] = $value;
		}

		// No logout item in this theme's menu — append instead.
		if ( ! isset( $new[ self::ENDPOINT ] ) ) {
			$new[ self::ENDPOINT ] = $label;
		}

		return $new;
	}

	/**
	 * Whether to show the account tab for a user.
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	public function show_account_tab( $user_id ) {
		$user_id = absint( $user_id );
		if ( $user_id <= 0 ) {
			return false;
		}
		if ( $this->has_history( $user_id ) ) {
			return true;
		}
		// Enrolled sharers see it immediately, so they know where to look.
		$affiliate = ( new WSAM_Affiliate() )->get_by_user( $user_id );
		return $this->is_credit_affiliate( $affiliate );
	}

	/**
	 * Whether a user has any ledger entries.
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	public function has_history( $user_id ) {
		global $wpdb;
		$table = WSAM_Database::credits();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE user_id = %d LIMIT 1", absint( $user_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Endpoint page title.
	 *
	 * @return string
	 */
	public function account_endpoint_title() {
		return $this->label();
	}

	/**
	 * Render the account page.
	 *
	 * @param string|int $page Page number from the endpoint URL, e.g.
	 *                         /my-account/store-credit/2/.
	 */
	public function render_account_page( $page = 1 ) {
		$file = WSAM_PLUGIN_DIR . 'templates/my-account-credit.php';
		if ( ! file_exists( $file ) || ! is_user_logged_in() || WSAM_Points::hide_customer_points() ) {
			return;
		}

		wp_enqueue_style( 'wsam-credit' );

		$per_page = 25;
		$page     = max( 1, absint( $page ) );

		$module  = $this;
		$user_id = get_current_user_id();
		$balance = $this->balance( $user_id );
		$pending = $this->pending_balance( $user_id );
		$expiry  = $this->next_expiry( $user_id );
		$total   = $this->count_ledger( $user_id );
		$pages   = max( 1, (int) ceil( $total / $per_page ) );
		$page    = min( $page, $pages );
		$rows    = $this->ledger(
			array(
				'user_id'  => $user_id,
				'per_page' => $per_page,
				'page'     => $page,
			)
		);
		$labels  = self::entry_labels();
		$lots    = self::lot_types();

		include $file;
	}

	/**
	 * Count a user's ledger entries.
	 *
	 * @param int $user_id User id.
	 * @return int
	 */
	public function count_ledger( $user_id ) {
		global $wpdb;
		$table = WSAM_Database::credits();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d", absint( $user_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Clear the per-cart credit flags. Called when the cart is emptied (which
	 * includes right after an order is placed) so an opt-out never silently
	 * carries over into the customer's next order.
	 */
	public function clear_cart_flags() {
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( self::SESSION_KEY, 0 );
			WC()->session->set( self::SKIP_KEY, 0 );
		}
	}

	/**
	 * Whether the customer has asked never to have credit applied for them.
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	public function has_opted_out( $user_id ) {
		return (bool) get_user_meta( absint( $user_id ), self::OPT_OUT_META, true );
	}

	/**
	 * Save the "use my credit automatically" preference from the account page.
	 */
	public function handle_preference_form() {
		if ( ! isset( $_POST['wsam_credit_pref_nonce'] ) || ! is_user_logged_in() ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['wsam_credit_pref_nonce'] ) ), 'wsam_credit_pref' ) ) {
			return;
		}

		$user_id = get_current_user_id();

		if ( empty( $_POST['wsam_credit_auto'] ) ) {
			update_user_meta( $user_id, self::OPT_OUT_META, 1 );
		} else {
			delete_user_meta( $user_id, self::OPT_OUT_META );
			// A standing "yes" also clears any per-cart opt-out.
			if ( function_exists( 'WC' ) && WC()->session ) {
				WC()->session->set( self::SKIP_KEY, 0 );
			}
		}

		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->calculate_totals();
		}
		if ( function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( __( 'Your preference was saved.', 'woocommerce-smart-affiliate-manager' ), 'success' );
		}

		wp_safe_redirect( $this->account_url() ? $this->account_url() : home_url( '/' ) );
		exit;
	}

	/**
	 * Link to the account credit page.
	 *
	 * @return string
	 */
	public function account_url() {
		if ( ! function_exists( 'wc_get_account_endpoint_url' ) ) {
			return '';
		}
		return wc_get_account_endpoint_url( self::ENDPOINT );
	}

	/**
	 * Shortcode: [wsam_store_credit].
	 *
	 * @return string
	 */
	public function shortcode_balance() {
		if ( ! is_user_logged_in() || WSAM_Points::hide_customer_points() ) {
			return '';
		}
		$user_id = get_current_user_id();
		$balance = $this->balance( $user_id );
		$pending = $this->pending_balance( $user_id );
		$expiry  = $this->next_expiry( $user_id );

		wp_enqueue_style( 'wsam-credit' );

		ob_start();
		?>
		<div class="wsam-credit-widget">
			<span class="wsam-credit-widget-label"><?php echo esc_html( $this->label() ); ?></span>
			<span class="wsam-credit-widget-amount"><?php echo wp_kses_post( WSAM_Points::price( $balance ) ); ?></span>
			<?php if ( $pending > 0 ) : ?>
				<small><?php
					printf(
						/* translators: %s: amount. */
						esc_html__( '%s more clearing', 'woocommerce-smart-affiliate-manager' ),
						wp_kses_post( WSAM_Points::price( $pending ) )
					);
				?></small>
			<?php endif; ?>
			<?php if ( $balance > 0 && $expiry ) : ?>
				<small><?php
					printf(
						/* translators: %s: date. */
						esc_html__( 'Earliest expiry: %s', 'woocommerce-smart-affiliate-manager' ),
						esc_html( mysql2date( get_option( 'date_format' ), $expiry ) )
					);
				?></small>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Show the balance at the top of the WooCommerce My Account dashboard.
	 */
	public function my_account_notice() {
		if ( ! is_user_logged_in() || WSAM_Points::hide_customer_points() ) {
			return;
		}
		$user_id = get_current_user_id();
		$balance = $this->balance( $user_id );
		$pending = $this->pending_balance( $user_id );

		// Show while credit is still clearing too, otherwise a customer who has
		// just earned a reward sees nothing at all and assumes it failed.
		if ( $balance <= 0 && $pending <= 0 ) {
			return;
		}

		$url = $this->account_url();

		echo '<div class="woocommerce-info wsam-credit-account-notice">';

		if ( $balance > 0 ) {
			if ( $this->redeem_enabled() ) {
				printf(
					/* translators: 1: amount, 2: credit label. */
					esc_html__( 'You have %1$s of %2$s to spend on your next order.', 'woocommerce-smart-affiliate-manager' ),
					wp_kses_post( WSAM_Points::price( $balance ) ),
					esc_html( strtolower( $this->label() ) )
				);
			} else {
				printf(
					/* translators: 1: amount, 2: credit label. */
					esc_html__( 'You have %1$s of %2$s on your account.', 'woocommerce-smart-affiliate-manager' ),
					wp_kses_post( WSAM_Points::price( $balance ) ),
					esc_html( strtolower( $this->label() ) )
				);
			}
		}

		if ( $pending > 0 ) {
			echo $balance > 0 ? ' ' : '';
			printf(
				/* translators: 1: amount, 2: credit label. */
				esc_html__( 'A further %1$s of %2$s is clearing and will be available shortly.', 'woocommerce-smart-affiliate-manager' ),
				wp_kses_post( WSAM_Points::price( $pending ) ),
				esc_html( strtolower( $this->label() ) )
			);
		}

		if ( $url ) {
			printf(
				' <a href="%s">%s</a>',
				esc_url( $url ),
				esc_html__( 'View details', 'woocommerce-smart-affiliate-manager' )
			);
		}

		echo '</div>';
	}

	/* --------------------------------------------------------------------- *
	 *  Admin
	 * --------------------------------------------------------------------- */

	/**
	 * Register the Store Credit submenu.
	 */
	public function register_menu() {
		add_submenu_page(
			'wsam-dashboard',
			__( 'Store Credit', 'woocommerce-smart-affiliate-manager' ),
			__( 'Store Credit', 'woocommerce-smart-affiliate-manager' ),
			self::CAP,
			self::MENU_SLUG,
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Render the credits report.
	 */
	public function render_admin_page() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'woocommerce-smart-affiliate-manager' ) );
		}
		$file = WSAM_PLUGIN_DIR . 'admin/views/credits.php';
		if ( ! file_exists( $file ) ) {
			return;
		}
		$module   = $this;
		$settings = $this->settings;
		include $file;
	}

	/**
	 * CSV export of the whole ledger.
	 */
	public function handle_export() {
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'wsam_export_credits' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'woocommerce-smart-affiliate-manager' ) );
		}

		global $wpdb;
		$table = WSAM_Database::credits();
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL,WordPress.DB.DirectDatabaseQuery

		$labels = self::entry_labels();
		$out    = array();
		foreach ( (array) $rows as $row ) {
			$user  = $row->user_id ? get_userdata( (int) $row->user_id ) : null;
			$out[] = array(
				(int) $row->id,
				$row->created_at,
				$user ? $user->user_email : '',
				$user ? $user->display_name : '',
				isset( $labels[ $row->entry_type ] ) ? $labels[ $row->entry_type ] : $row->entry_type,
				in_array( $row->entry_type, self::lot_types(), true ) ? $row->amount : '-' . $row->amount,
				$row->remaining,
				$row->status,
				$row->available_at,
				$row->expires_at,
				(int) $row->referral_id,
				(int) $row->order_id,
				$row->note,
			);
		}

		WSAM_CSV::output(
			'wsam-store-credit-' . gmdate( 'Ymd' ) . '.csv',
			array( 'ID', 'Date', 'Customer email', 'Customer', 'Type', 'Amount', 'Unspent', 'Status', 'Available from', 'Expires', 'Referral ID', 'Order ID', 'Note' ),
			$out
		);
	}

	/**
	 * Manual grant / deduction from the admin screen.
	 */
	public function handle_adjustment() {
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'wsam_adjust_credit' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'woocommerce-smart-affiliate-manager' ) );
		}

		$raw     = wp_unslash( $_POST );
		$user_id = isset( $raw['user_id'] ) ? absint( $raw['user_id'] ) : 0;
		$amount  = isset( $raw['amount'] ) ? (float) $raw['amount'] : 0;
		$note    = isset( $raw['note'] ) ? sanitize_text_field( $raw['note'] ) : '';
		$user    = $user_id ? get_userdata( $user_id ) : null;

		$result = 'error';
		if ( $user && 0.0 !== $amount ) {
			if ( $amount > 0 ) {
				$this->grant(
					$user_id,
					$amount,
					array(
						'entry_type' => self::GRANT,
						'note'       => '' !== $note ? $note : __( 'Credit added by the store.', 'woocommerce-smart-affiliate-manager' ),
					)
				);
				$result = 'added';
			} else {
				// Admin deductions may reach credit that is still clearing.
				$taken = $this->consume( $user_id, abs( $amount ), true );
				if ( $taken > 0 ) {
					$this->insert(
						array(
							'user_id'    => $user_id,
							'entry_type' => self::DEDUCT,
							'amount'     => $taken,
							'remaining'  => 0,
							'status'     => 'done',
							'note'       => '' !== $note ? $note : __( 'Credit deducted by the store.', 'woocommerce-smart-affiliate-manager' ),
						)
					);
					// Tell the truth when the balance could not cover it all.
					$result = ( $taken + 0.0001 < abs( $amount ) ) ? 'partial' : 'deducted';
				} else {
					$result = 'nobalance';
				}
			}
		}

		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'wsam_credit' => $result ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Release (or reject) a reward that was held because the referral was
	 * flagged as suspicious.
	 */
	public function handle_release() {
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'wsam_release_credit' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'woocommerce-smart-affiliate-manager' ) );
		}

		$raw         = wp_unslash( $_POST );
		$referral_id = isset( $raw['referral_id'] ) ? absint( $raw['referral_id'] ) : 0;
		$reject      = isset( $raw['reject'] );

		$referral_model = new WSAM_Referral();
		$referral       = $referral_id ? $referral_model->get( $referral_id ) : null;
		$result         = 'error';

		if ( $referral ) {
			if ( $reject ) {
				$referral_model->update( $referral_id, array( 'status' => 'rejected' ) );
				$result = 'rejected';
			} else {
				$affiliate  = ( new WSAM_Affiliate() )->get( $referral->affiliate_id );
				$ref_order  = $referral->order_id ? wc_get_order( (int) $referral->order_id ) : null;
				$exempt_src = in_array( $referral->referral_source, array( 'lifetime', 'recurring' ), true );

				// Releasing by hand must not bypass the first-purchase rule.
				if ( $this->new_customers_only() && ! $exempt_src && $ref_order && ! $this->is_new_customer_order( $ref_order ) ) {
					$referral_model->update( $referral_id, array( 'status' => 'rejected' ) );
					wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'wsam_credit' => 'notnew' ), admin_url( 'admin.php' ) ) );
					exit;
				}

				if ( $affiliate && ! empty( $affiliate->user_id ) && ! $this->grant_for_referral( $referral_id ) ) {
					$id = $this->grant(
						(int) $affiliate->user_id,
						(float) $referral->commission_amount,
						array(
							'entry_type'   => self::EARN,
							'affiliate_id' => (int) $affiliate->id,
							'referral_id'  => $referral_id,
							'order_id'     => (int) $referral->order_id,
							'hold_days'    => $this->hold_days(),
							'note'         => __( 'Share & Earn reward released after review.', 'woocommerce-smart-affiliate-manager' ),
						)
					);
					if ( $id ) {
						// Same safeguard as the automatic path: never leave the
						// referral inside an unpaid cash batch as well.
						( new WSAM_Payout() )->remove_referral( $referral_id );
						$referral_model->update( $referral_id, array( 'status' => 'paid', 'flagged' => 0 ) );
						$result = 'released';
					}
				}
			}
		}

		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'wsam_credit' => $result ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
