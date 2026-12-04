<?php
/**
 * Settings storage & access.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Settings
 *
 * Stores settings in the custom wp_wsam_settings table with an in-request cache.
 */
class WSAM_Settings {

	/**
	 * Runtime cache of all settings.
	 *
	 * @var array|null
	 */
	private $cache = null;

	/**
	 * Default settings map.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// General.
			'program_enabled'          => 1,
			'cookie_duration_days'     => 30,
			'default_commission_type'  => 'percentage',
			'default_commission_rate'  => 10,
			'referral_param'           => 'ref',
			'attribution_rule'         => 'last', // first|last|cookie_wins|coupon_wins.
			'auto_approve_affiliates'  => 0,

			// Links.
			'allow_product_links'      => 1,
			'allow_category_links'     => 1,
			'allow_custom_slugs'       => 1, // Per-link custom slugs (clean link names, e.g. yourstore.com/my-name).
			'allow_affiliate_custom_slug' => 1, // Affiliate may personalize their own clean referral link (abc.com/name).
			'max_links_per_affiliate'  => 0, // 0 = unlimited.
			'require_link_approval'    => 0,
			'include_child_categories' => 1,
			'link_expiry_days'         => 0, // 0 = never.

			// Discounts.
			'enable_discount_links'    => 1,
			'max_discount_percentage'  => 20,
			'max_discount_fixed'       => 50,
			'discount_expiry_days'     => 0,
			'discount_max_usage'       => 0, // 0 = unlimited.
			'discount_combine_coupons' => 0,
			'discount_reduces_commission' => 0,
			'discount_min_price'       => 0,
			'excluded_products'        => array(),
			'excluded_categories'      => array(),

			// Commission.
			'commission_basis'         => 'after_discount', // before_discount|after_discount.
			'commission_include_tax'   => 0,
			'commission_include_shipping' => 0,

			// Payout.
			'minimum_payout'           => 50,
			'payout_methods'           => array( 'bank_transfer', 'paypal', 'store_credit', 'other' ),
			'payout_instructions'      => '',

			// Auto-create affiliate coupons.
			'auto_coupons_enabled'        => 0,
			'auto_coupon_discount_type'   => 'percent', // percent|fixed.
			'auto_coupon_amount'          => 10,
			'auto_coupon_prefix'          => '',
			'auto_coupon_individual_use'  => 0,
			'auto_coupon_exclude_sale'    => 0,
			// Expiry & usage restrictions for affiliate coupons (since 1.8.9).
			'auto_coupon_expiry_mode'     => 'none', // none|days|date.
			'auto_coupon_expiry_days'     => 30,
			'auto_coupon_expiry_date'     => '', // Y-m-d.
			'auto_coupon_min_spend'       => 0, // 0 = no minimum.
			'auto_coupon_usage_limit'     => 0, // 0 = unlimited.
			'auto_coupon_usage_limit_per_user' => 0, // 0 = unlimited.
			// Store-credit payout coupons (SC-...). 0 = never expire.
			'store_credit_coupon_expiry_days' => 0,

			// Lifetime & recurring commissions.
			'lifetime_commissions_enabled'  => 0,
			'recurring_commissions_enabled' => 0,

			// Admin discount rules (managed on the Discount Rules screen).
			'discount_rules'             => array(),

			// Emails.
			'emails_admin_enabled'     => 1,
			'emails_affiliate_enabled' => 1,
			'admin_email_recipient'    => '',
			// Sender for every plugin email. Blank = WooCommerce's "From"
			// settings, then the store name (never "WordPress").
			'emails_from_name'         => '',
			'emails_from_address'      => '',
			// Small print at the bottom of each email.
			'emails_footer_text'       => '',
			// Per-notification overrides live under email_tpl_{id}_enabled /
			// _subject / _body; see WSAM_Email::templates().

			// Privacy.
			'hash_ip'                  => 1,
			'data_retention_days'      => 0, // 0 = keep forever.
			'delete_data_on_uninstall' => 0,

			// Fraud.
			'allow_self_referral'      => 0,
			// Since 1.8.6: may an affiliate get the customer discount on their
			// own link / coupon? On by default = same behaviour as before.
			'allow_self_discount'      => 1,

			/*
			 * Share & Earn (customer referrals).
			 *
			 * Lets any logged-in store customer share a product link by
			 * WhatsApp / email / copy and earn commission when someone buys
			 * through it. Sharers are auto-enrolled as affiliates inside a
			 * dedicated group so their rate stays separate from real affiliates.
			 */
			'share_earn_enabled'            => 1,
			'share_earn_show_on_product'    => 1,
			'share_earn_channels'           => array( 'whatsapp', 'email', 'copy' ),
			'share_earn_commission_type'    => 'percentage',
			'share_earn_commission_rate'    => 5,
			'share_earn_group_name'         => 'Customer Sharers',
			'share_earn_group_id'           => 0,
			'share_earn_heading'            => '',
			'share_earn_intro'              => '',
			'share_earn_terms_url'          => '',
			'share_earn_message_template'   => '',
			'share_earn_email_subject'      => '',
			'share_earn_email_intro'        => '',
			'share_earn_max_emails_per_day' => 20,
			'share_earn_max_recipients'     => 5,

			/*
			 * How sharers are rewarded. 'store_credit' (default) keeps them out
			 * of cash payouts entirely and credits a spendable balance instead;
			 * 'cash' falls back to the normal affiliate commission/payout flow.
			 */
			'share_earn_reward'        => 'store_credit',
			/*
			 * Pay the sharer only when their link brings in a first-time
			 * customer. A repeat purchase by someone who has bought here before
			 * earns nothing.
			 *
			 * Off by default since 1.7.2: in 1.7.0 it was on by default, which
			 * silently switched it on for every store upgrading from 1.6.x and
			 * left sharers wondering where their credit went. Stores that want
			 * it tick the box under Settings > Share & Earn.
			 */
			'share_earn_new_customers_only' => 0,
			/*
			 * Points mode (share_earn_reward = 'points'). Points sit on the
			 * store-credit ledger: points_per_currency points = 1 unit of
			 * store currency. The store-wide rule applies when neither the
			 * product nor its category has its own rule.
			 */
			'points_per_currency'      => 100,
			'points_store_type'        => 'percentage',
			'points_store_value'       => 5,
			'credit_allow_redemption'  => 1,
			// Apply a customer's balance automatically at the cart. Required
			// for the block cart/checkout, which has no place for our button.
			'credit_auto_apply'        => 1,
			'credit_expiry_days'       => 365,
			/*
			 * Days a reward is held before it can be spent. 0 (the default)
			 * makes it spendable the moment the referred order completes.
			 * Raising it gives you a window in which a refund can still claw
			 * the reward back before the customer has a chance to spend it.
			 */
			'credit_hold_days'         => 0,
			'credit_label'             => '',
			'credit_hide_bank_fields'  => 1,
		);
	}

	/**
	 * Load all settings from the DB into cache.
	 */
	private function load() {
		if ( null !== $this->cache ) {
			return;
		}
		global $wpdb;
		$table = WSAM_Database::settings();
		$rows  = $wpdb->get_results( "SELECT setting_key, setting_value FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL

		$this->cache = array();
		if ( $rows ) {
			foreach ( $rows as $row ) {
				$this->cache[ $row['setting_key'] ] = maybe_unserialize( $row['setting_value'] );
			}
		}
	}

	/**
	 * Get a setting value, falling back to default then the provided default.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		$this->load();
		if ( array_key_exists( $key, $this->cache ) ) {
			return $this->cache[ $key ];
		}
		$defaults = self::defaults();
		if ( array_key_exists( $key, $defaults ) ) {
			return $defaults[ $key ];
		}
		return $default;
	}

	/**
	 * Persist a setting value.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Value to store.
	 * @return bool
	 */
	public function set( $key, $value ) {
		global $wpdb;
		$this->load();
		$table  = WSAM_Database::settings();
		$stored = maybe_serialize( $value );

		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE setting_key = %s", $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL

		if ( $exists ) {
			$result = $wpdb->update(
				$table,
				array( 'setting_value' => $stored ),
				array( 'setting_key' => $key ),
				array( '%s' ),
				array( '%s' )
			);
		} else {
			$result = $wpdb->insert(
				$table,
				array(
					'setting_key'   => $key,
					'setting_value' => $stored,
				),
				array( '%s', '%s' )
			);
		}

		$this->cache[ $key ] = $value;
		return false !== $result;
	}

	/**
	 * Return a boolean setting.
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	public function is_enabled( $key ) {
		return (bool) intval( $this->get( $key ) );
	}
}
