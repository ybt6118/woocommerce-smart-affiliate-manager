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
			'auto_approve_referrals'   => 0,

			// Links.
			'allow_product_links'      => 1,
			'allow_category_links'     => 1,
			'allow_custom_slugs'       => 0, // Per-link custom slugs.
			'allow_affiliate_custom_slug' => 0, // Affiliate may personalize their own referral slug.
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

			// Lifetime & recurring commissions.
			'lifetime_commissions_enabled'  => 0,
			'recurring_commissions_enabled' => 0,

			// Admin discount rules (managed on the Discount Rules screen).
			'discount_rules'             => array(),

			// Emails.
			'emails_admin_enabled'     => 1,
			'emails_affiliate_enabled' => 1,
			'admin_email_recipient'    => '',

			// Privacy.
			'hash_ip'                  => 1,
			'data_retention_days'      => 0, // 0 = keep forever.
			'delete_data_on_uninstall' => 0,

			// Fraud.
			'allow_self_referral'      => 0,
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
