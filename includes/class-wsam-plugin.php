<?php
/**
 * Core plugin orchestrator.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Plugin
 *
 * Singleton that wires up every module of the plugin.
 */
final class WSAM_Plugin {

	/**
	 * Single instance.
	 *
	 * @var WSAM_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Loaded module objects, keyed by name.
	 *
	 * @var array
	 */
	private $modules = array();

	/**
	 * Get the singleton instance.
	 *
	 * @return WSAM_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Retrieve a loaded module by key.
	 *
	 * @param string $key Module key.
	 * @return object|null
	 */
	public function module( $key ) {
		return isset( $this->modules[ $key ] ) ? $this->modules[ $key ] : null;
	}

	/**
	 * Instantiate modules and register hooks.
	 */
	public function run() {
		// Ensure database schema is current (handles updates without reactivation).
		WSAM_Database::maybe_upgrade();

		// Shared model/service modules.
		$this->modules['settings']  = new WSAM_Settings();
		$this->modules['affiliate'] = new WSAM_Affiliate();
		$this->modules['referral']  = new WSAM_Referral();
		$this->modules['commission'] = new WSAM_Commission();
		$this->modules['links']     = new WSAM_Link_Manager();
		$this->modules['coupons']   = new WSAM_Coupon_Manager();
		$this->modules['payout']    = new WSAM_Payout();
		$this->modules['email']     = new WSAM_Email();
		$this->modules['reports']   = new WSAM_Reports();

		// Front-of-site tracking + cart/order integration.
		$this->modules['tracking'] = new WSAM_Tracking();
		$this->modules['tracking']->init();

		// Feature modules (admin screens + front-end behaviour).
		$this->modules['discount_rules'] = new WSAM_Discount_Rules();
		$this->modules['discount_rules']->init();

		$this->modules['auto_coupons'] = new WSAM_Auto_Coupons();
		$this->modules['auto_coupons']->init();

		$this->modules['lifetime'] = new WSAM_Lifetime_Commissions();
		$this->modules['lifetime']->init();

		$this->modules['groups'] = new WSAM_Affiliate_Groups();
		$this->modules['groups']->init();

		$this->modules['tier_gift'] = new WSAM_Tier_Gift();
		$this->modules['tier_gift']->init();

		$this->modules['store_credit'] = new WSAM_Store_Credit();
		$this->modules['store_credit']->init();

		$this->modules['affiliate_products'] = new WSAM_Affiliate_Products();
		$this->modules['affiliate_products']->init();

		// Share & Earn: customers share product links and earn commission.
		$this->modules['share_earn'] = new WSAM_Share_Earn();
		$this->modules['share_earn']->init();

		// Store-credit ledger: rewards sharers in credit and handles redemption.
		$this->modules['credit'] = new WSAM_Credit();
		$this->modules['credit']->init();

		// Share & Earn points: product / category / store-wide point rules.
		$this->modules['points'] = new WSAM_Points();
		$this->modules['points']->init();

		// Register REST API routes.
		$this->modules['rest'] = new WSAM_REST_API();
		add_action( 'rest_api_init', array( $this->modules['rest'], 'register_routes' ) );

		// Admin area.
		if ( is_admin() ) {
			$this->modules['admin'] = new WSAM_Admin();
			$this->modules['admin']->init();
		}

		// Front-end portal + shortcodes.
		$this->modules['portal'] = new WSAM_Affiliate_Portal();
		$this->modules['portal']->init();

		// Register public assets.
		add_action( 'wp_enqueue_scripts', array( $this, 'register_public_assets' ) );

		// Daily maintenance (data retention cleanup). Self-heals the schedule
		// so it works even for sites that activated before this version.
		add_action( 'wsam_daily_cleanup', array( $this, 'run_daily_cleanup' ) );
		if ( ! wp_next_scheduled( 'wsam_daily_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wsam_daily_cleanup' );
		}

		// Custom roles/caps are added on activation; ensure the capability filter exists.
		add_action( 'init', array( $this, 'maybe_register_endpoints' ) );

		/**
		 * Fires after the plugin is fully loaded.
		 *
		 * @param WSAM_Plugin $plugin The plugin instance.
		 */
		do_action( 'wsam_loaded', $this );
	}

	/**
	 * Daily cleanup: delete click rows older than the configured retention
	 * window. Honors the `data_retention_days` setting (0 = keep forever).
	 */
	public function run_daily_cleanup() {
		global $wpdb;
		$days = (int) ( new WSAM_Settings() )->get( 'data_retention_days', 0 );
		if ( $days <= 0 ) {
			return;
		}
		$table  = WSAM_Database::clicks();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL,WordPress.DB.DirectDatabaseQuery

		/**
		 * Fires after the daily retention cleanup runs, so other modules can
		 * prune their own old data.
		 *
		 * @param int $days Retention window in days.
		 */
		do_action( 'wsam_daily_cleanup_ran', $days );
	}

	/**
	 * Register a rewrite endpoint hook placeholder (kept for extensibility).
	 */
	public function maybe_register_endpoints() {
		// Reserved for future pretty-permalink endpoints (e.g. /affiliate/).
		do_action( 'wsam_register_endpoints' );
	}

	/**
	 * Register + enqueue public CSS/JS only where needed.
	 */
	public function register_public_assets() {
		wp_register_style(
			'wsam-public',
			WSAM_PLUGIN_URL . 'assets/css/public.css',
			array(),
			WSAM_VERSION
		);
		wp_register_script(
			'wsam-public',
			WSAM_PLUGIN_URL . 'assets/js/public.js',
			array( 'jquery' ),
			WSAM_VERSION,
			true
		);
		wp_localize_script(
			'wsam-public',
			'wsamPublic',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'wsam_public_nonce' ),
				'restUrl'  => esc_url_raw( rest_url( 'wsam/v1/' ) ),
				'restNonce'=> wp_create_nonce( 'wp_rest' ),
				'copied'   => __( 'Copied!', 'woocommerce-smart-affiliate-manager' ),
				'copy'     => __( 'Copy', 'woocommerce-smart-affiliate-manager' ),
				'confirmDelete' => __( 'Delete this link? This cannot be undone.', 'woocommerce-smart-affiliate-manager' ),
				'confirmBulkDelete' => __( 'Delete the selected links? This cannot be undone.', 'woocommerce-smart-affiliate-manager' ),
				'pickAction' => __( 'Please choose a bulk action.', 'woocommerce-smart-affiliate-manager' ),
				'pickLinks' => __( 'Please select at least one link.', 'woocommerce-smart-affiliate-manager' ),
				'selected' => __( 'selected', 'woocommerce-smart-affiliate-manager' ),
			)
		);
	}
}
