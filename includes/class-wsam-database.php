<?php
/**
 * Database schema management.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Database
 *
 * Creates and upgrades the plugin's custom tables and exposes table-name helpers.
 */
class WSAM_Database {

	/**
	 * DB schema version option key.
	 */
	const DB_VERSION_OPTION = 'wsam_db_version';

	/**
	 * Current schema version. Bump when tables change.
	 */
	const DB_VERSION = '1.8.12';

	/**
	 * Get a fully-qualified table name with prefix.
	 *
	 * @param string $name Base table key (e.g. 'affiliates').
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'wsam_' . $name;
	}

	/**
	 * Convenience accessors.
	 */
	public static function affiliates() {
		return self::table( 'affiliates' );
	}
	public static function referrals() {
		return self::table( 'referrals' );
	}
	public static function clicks() {
		return self::table( 'clicks' );
	}
	public static function links() {
		return self::table( 'links' );
	}
	public static function payouts() {
		return self::table( 'payouts' );
	}
	public static function settings() {
		return self::table( 'settings' );
	}
	public static function groups() {
		return self::table( 'groups' );
	}
	public static function affiliate_products() {
		return self::table( 'affiliate_products' );
	}
	public static function shares() {
		return self::table( 'shares' );
	}
	public static function credits() {
		return self::table( 'credits' );
	}

	/**
	 * Run dbDelta to create/upgrade all tables.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$affiliates      = self::affiliates();
		$referrals       = self::referrals();
		$clicks          = self::clicks();
		$links           = self::links();
		$payouts         = self::payouts();
		$settings        = self::settings();

		$sql = array();

		$sql[] = "CREATE TABLE {$affiliates} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			affiliate_code VARCHAR(60) NOT NULL DEFAULT '',
			custom_slug VARCHAR(120) NOT NULL DEFAULT '',
			group_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			upline_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			max_links BIGINT NOT NULL DEFAULT -1,
			can_set_own_slug TINYINT NOT NULL DEFAULT -1,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			commission_type VARCHAR(20) NOT NULL DEFAULT 'percentage',
			commission_rate DECIMAL(15,4) NOT NULL DEFAULT 0,
			payment_email VARCHAR(190) NOT NULL DEFAULT '',
			bank_name VARCHAR(190) NOT NULL DEFAULT '',
			bank_account_name VARCHAR(190) NOT NULL DEFAULT '',
			bank_account_number VARCHAR(190) NOT NULL DEFAULT '',
			notes TEXT NULL,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY affiliate_code (affiliate_code),
			KEY custom_slug (custom_slug),
			KEY user_id (user_id),
			KEY upline_id (upline_id),
			KEY status (status)
		) {$charset_collate};";

		$sql[] = "CREATE TABLE {$referrals} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			affiliate_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			order_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			customer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			link_id BIGINT UNSIGNED NULL,
			referral_source VARCHAR(40) NOT NULL DEFAULT '',
			referral_url TEXT NULL,
			landing_page TEXT NULL,
			product_id BIGINT UNSIGNED NULL,
			category_id BIGINT UNSIGNED NULL,
			commission_amount DECIMAL(15,4) NOT NULL DEFAULT 0,
			order_total DECIMAL(15,4) NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			flagged TINYINT(1) NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY affiliate_id (affiliate_id),
			KEY order_id (order_id),
			KEY status (status)
		) {$charset_collate};";

		$sql[] = "CREATE TABLE {$clicks} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			affiliate_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			link_id BIGINT UNSIGNED NULL,
			ip_hash CHAR(64) NOT NULL DEFAULT '',
			user_agent_hash CHAR(64) NOT NULL DEFAULT '',
			referrer TEXT NULL,
			landing_url TEXT NULL,
			product_id BIGINT UNSIGNED NULL,
			category_id BIGINT UNSIGNED NULL,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY affiliate_id (affiliate_id),
			KEY link_id (link_id),
			KEY ip_hash (ip_hash)
		) {$charset_collate};";

		$sql[] = "CREATE TABLE {$links} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			affiliate_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			link_type VARCHAR(20) NOT NULL DEFAULT 'store',
			target_url TEXT NULL,
			product_id BIGINT UNSIGNED NULL,
			category_id BIGINT UNSIGNED NULL,
			link_slug VARCHAR(60) NOT NULL DEFAULT '',
			discount_type VARCHAR(20) NOT NULL DEFAULT 'none',
			discount_amount DECIMAL(15,4) NOT NULL DEFAULT 0,
			commission_type VARCHAR(20) NOT NULL DEFAULT 'default',
			commission_rate DECIMAL(15,4) NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			clicks_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
			conversions_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY link_slug (link_slug),
			KEY affiliate_id (affiliate_id),
			KEY link_type (link_type),
			KEY status (status)
		) {$charset_collate};";

		$sql[] = "CREATE TABLE {$payouts} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			affiliate_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			payout_amount DECIMAL(15,4) NOT NULL DEFAULT 0,
			payout_method VARCHAR(40) NOT NULL DEFAULT '',
			payout_status VARCHAR(20) NOT NULL DEFAULT 'pending',
			payout_reference VARCHAR(190) NOT NULL DEFAULT '',
			referral_ids TEXT NULL,
			notes TEXT NULL,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			paid_at DATETIME NULL,
			PRIMARY KEY  (id),
			KEY affiliate_id (affiliate_id),
			KEY payout_status (payout_status)
		) {$charset_collate};";

		$sql[] = "CREATE TABLE {$settings} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			setting_key VARCHAR(190) NOT NULL DEFAULT '',
			setting_value LONGTEXT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY setting_key (setting_key)
		) {$charset_collate};";

		$groups = self::groups();
		$sql[]  = "CREATE TABLE {$groups} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(190) NOT NULL DEFAULT '',
			commission_type VARCHAR(20) NOT NULL DEFAULT 'percentage',
			commission_rate DECIMAL(15,4) NOT NULL DEFAULT 0,
			max_links BIGINT NOT NULL DEFAULT -1,
			customer_discount_type VARCHAR(20) NOT NULL DEFAULT 'percentage',
			customer_discount_value DECIMAL(15,4) NOT NULL DEFAULT 0,
			gift_product_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			gift_qty INT NOT NULL DEFAULT 1,
			gift_min_spend DECIMAL(15,4) NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id)
		) {$charset_collate};";

		$affiliate_products = self::affiliate_products();
		$sql[]              = "CREATE TABLE {$affiliate_products} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			affiliate_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			target_type VARCHAR(20) NOT NULL DEFAULT 'product',
			target_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			discount_type VARCHAR(20) NOT NULL DEFAULT 'none',
			discount_value DECIMAL(15,4) NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY affiliate_id (affiliate_id),
			KEY target (target_type,target_id)
		) {$charset_collate};";

		// Share & Earn: one row per share action performed by a customer.
		$shares = self::shares();
		$sql[]  = "CREATE TABLE {$shares} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			affiliate_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			link_id BIGINT UNSIGNED NULL,
			product_id BIGINT UNSIGNED NULL,
			channel VARCHAR(20) NOT NULL DEFAULT '',
			recipients SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY affiliate_id (affiliate_id),
			KEY user_id (user_id),
			KEY product_id (product_id),
			KEY channel (channel),
			KEY created_at (created_at)
		) {$charset_collate};";

		/*
		 * Store-credit ledger. Every row is an immutable entry; 'earn' rows are
		 * credit "lots" whose `remaining` is drawn down (oldest expiry first)
		 * as the customer spends, so a balance is always
		 * SUM(remaining) over unexpired earn rows.
		 */
		$credits = self::credits();
		$sql[]   = "CREATE TABLE {$credits} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			affiliate_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			entry_type VARCHAR(20) NOT NULL DEFAULT 'earn',
			amount DECIMAL(15,4) NOT NULL DEFAULT 0,
			remaining DECIMAL(15,4) NOT NULL DEFAULT 0,
			referral_id BIGINT UNSIGNED NULL,
			order_id BIGINT UNSIGNED NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			available_at DATETIME NULL,
			expires_at DATETIME NULL,
			note VARCHAR(255) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY affiliate_id (affiliate_id),
			KEY entry_type (entry_type),
			KEY referral_id (referral_id),
			KEY order_id (order_id),
			KEY available_at (available_at),
			KEY expires_at (expires_at),
			KEY created_at (created_at)
		) {$charset_collate};";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Upgrade tables if the stored version is behind.
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::create_tables();
		}
	}

	/**
	 * Drop all custom tables (used by uninstall when opted in).
	 */
	public static function drop_tables() {
		global $wpdb;
		$tables = array(
			self::affiliates(),
			self::referrals(),
			self::clicks(),
			self::links(),
			self::payouts(),
			self::settings(),
			self::groups(),
			self::affiliate_products(),
			self::shares(),
			self::credits(),
		);
		foreach ( $tables as $table ) {
			// Table names are internally generated, not user input.
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		delete_option( self::DB_VERSION_OPTION );
	}
}
