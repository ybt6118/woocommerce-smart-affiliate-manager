<?php
/**
 * Auto-create a unique WooCommerce coupon per approved affiliate.
 *
 * When enabled, each affiliate that reaches "approved" status automatically
 * receives their own WooCommerce coupon (built from configurable template
 * settings) and it is linked to them via WSAM_Coupon_Manager so that any order
 * using it is attributed to the affiliate.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Auto_Coupons
 */
class WSAM_Auto_Coupons {

	const MENU_SLUG        = 'wsam-auto-coupons';
	const SAVE_ACTION      = 'wsam_save_auto_coupons';
	const GENERATE_ACTION  = 'wsam_generate_all_coupons';
	const APPLY_ACTION     = 'wsam_apply_coupon_restrictions';
	const CAP              = 'wsam_manage_affiliates';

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
	 * Register hooks.
	 */
	public function init() {
		// Create a coupon when an affiliate becomes approved.
		add_action( 'wsam_affiliate_status_changed', array( $this, 'on_status_changed' ), 10, 2 );
		// Also handle auto-approved affiliates created via the portal/admin.
		add_action( 'wsam_affiliate_created', array( $this, 'on_affiliate_created' ), 20, 1 );

		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::GENERATE_ACTION, array( $this, 'handle_generate_all' ) );
		add_action( 'admin_post_' . self::APPLY_ACTION, array( $this, 'handle_apply_existing' ) );
	}

	/**
	 * Whether the feature is enabled.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return $this->settings->is_enabled( 'auto_coupons_enabled' );
	}

	/* --------------------------------------------------------------------- *
	 *  Triggers
	 * --------------------------------------------------------------------- */

	/**
	 * @param int    $affiliate_id Affiliate id.
	 * @param string $status       New status.
	 */
	public function on_status_changed( $affiliate_id, $status ) {
		if ( 'approved' !== $status ) {
			return;
		}
		$affiliate = ( new WSAM_Affiliate() )->get( $affiliate_id );
		if ( $affiliate ) {
			$this->create_for_affiliate( $affiliate );
		}
	}

	/**
	 * @param int $affiliate_id Affiliate id.
	 */
	public function on_affiliate_created( $affiliate_id ) {
		$affiliate = ( new WSAM_Affiliate() )->get( $affiliate_id );
		if ( $affiliate && 'approved' === $affiliate->status ) {
			$this->create_for_affiliate( $affiliate );
		}
	}

	/* --------------------------------------------------------------------- *
	 *  Coupon creation
	 * --------------------------------------------------------------------- */

	/**
	 * Create (if needed) and link a coupon for an affiliate.
	 *
	 * @param object $affiliate Affiliate row.
	 * @return int|false Coupon id or false.
	 */
	public function create_for_affiliate( $affiliate ) {
		if ( ! $this->is_enabled() || ! $affiliate || ! class_exists( 'WC_Coupon' ) ) {
			return false;
		}

		$coupon_manager = new WSAM_Coupon_Manager();

		// Skip if this affiliate already has a linked coupon.
		$existing = $coupon_manager->get_affiliate_coupons( $affiliate->id );
		if ( ! empty( $existing ) ) {
			return false;
		}

		$code = $this->generate_code( $affiliate );

		try {
			$coupon = new WC_Coupon();
			$coupon->set_code( $code );
			$coupon->set_discount_type( 'fixed' === $this->settings->get( 'auto_coupon_discount_type', 'percent' ) ? 'fixed_cart' : 'percent' );
			$coupon->set_amount( (float) $this->settings->get( 'auto_coupon_amount', 10 ) );
			$coupon->set_individual_use( (bool) $this->settings->is_enabled( 'auto_coupon_individual_use' ) );
			$coupon->set_exclude_sale_items( (bool) $this->settings->is_enabled( 'auto_coupon_exclude_sale' ) );
			$this->apply_restrictions( $coupon, time() );
			$coupon->set_description( sprintf( /* translators: %s: affiliate code */ __( 'Auto-generated affiliate coupon for %s. Do not delete.', 'woocommerce-smart-affiliate-manager' ), $affiliate->affiliate_code ) );
			$coupon_id = $coupon->save();
		} catch ( Exception $e ) {
			return false;
		}

		if ( ! $coupon_id ) {
			return false;
		}

		$coupon_manager->assign( $coupon_id, $affiliate->id );

		/**
		 * Fires after an affiliate coupon is auto-created.
		 *
		 * @param int    $coupon_id Coupon id.
		 * @param object $affiliate Affiliate row.
		 */
		do_action( 'wsam_auto_coupon_created', $coupon_id, $affiliate );

		return (int) $coupon_id;
	}

	/* --------------------------------------------------------------------- *
	 *  Expiry & usage restrictions (since 1.8.9)
	 * --------------------------------------------------------------------- */

	/**
	 * Expiry timestamp for a coupon created at $created_ts, per the settings.
	 *
	 * Coupons expire at the end of the day (23:59:59, site time zone) so
	 * "30 days" and "until 31 Dec" both include that final day.
	 *
	 * @param int $created_ts Unix timestamp the coupon was created.
	 * @return int|null Timestamp, or null for "never expires".
	 */
	public function expiry_timestamp( $created_ts ) {
		$mode = (string) $this->settings->get( 'auto_coupon_expiry_mode', 'none' );
		$tz   = wp_timezone();

		if ( 'days' === $mode ) {
			$days = absint( $this->settings->get( 'auto_coupon_expiry_days', 0 ) );
			if ( ! $days ) {
				return null;
			}
			$dt = ( new DateTime( '@' . (int) $created_ts ) )->setTimezone( $tz );
			$dt->modify( '+' . $days . ' days' )->setTime( 23, 59, 59 );
			return $dt->getTimestamp();
		}

		if ( 'date' === $mode ) {
			$date = (string) $this->settings->get( 'auto_coupon_expiry_date', '' );
			$dt   = DateTime::createFromFormat( 'Y-m-d H:i:s', $date . ' 23:59:59', $tz );
			return $dt ? $dt->getTimestamp() : null;
		}

		return null;
	}

	/**
	 * Apply the expiry, minimum spend and usage-limit settings to a coupon.
	 * Does not save the coupon.
	 *
	 * @param WC_Coupon $coupon     Coupon.
	 * @param int       $created_ts When the coupon was created (for "days" mode).
	 */
	public function apply_restrictions( $coupon, $created_ts ) {
		$coupon->set_date_expires( $this->expiry_timestamp( $created_ts ) );

		$min = (float) $this->settings->get( 'auto_coupon_min_spend', 0 );
		$coupon->set_minimum_amount( $min > 0 ? wc_format_decimal( $min ) : '' );

		$coupon->set_usage_limit( absint( $this->settings->get( 'auto_coupon_usage_limit', 0 ) ) );
		$coupon->set_usage_limit_per_user( absint( $this->settings->get( 'auto_coupon_usage_limit_per_user', 0 ) ) );
	}

	/**
	 * Affiliate discount coupons (assigned to an affiliate), excluding
	 * store-credit payout coupons.
	 *
	 * @return int[] Coupon ids.
	 */
	public function affiliate_coupon_ids() {
		return get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'AND',
					array(
						'key'     => WSAM_Coupon_Manager::COUPON_META,
						'compare' => 'EXISTS',
					),
					array(
						'key'     => '_wsam_store_credit',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
	}

	/**
	 * Push the current restriction settings to every existing affiliate coupon.
	 *
	 * @return int Number of coupons updated.
	 */
	public function apply_to_existing() {
		if ( ! class_exists( 'WC_Coupon' ) ) {
			return 0;
		}
		$count = 0;
		foreach ( $this->affiliate_coupon_ids() as $coupon_id ) {
			try {
				$coupon  = new WC_Coupon( $coupon_id );
				$created = $coupon->get_date_created();
				$coupon->set_individual_use( (bool) $this->settings->is_enabled( 'auto_coupon_individual_use' ) );
				$coupon->set_exclude_sale_items( (bool) $this->settings->is_enabled( 'auto_coupon_exclude_sale' ) );
				$this->apply_restrictions( $coupon, $created ? $created->getTimestamp() : time() );
				$coupon->save();
				$count++;
			} catch ( Exception $e ) {
				continue;
			}
		}
		return $count;
	}

	/**
	 * Build a unique coupon code for an affiliate.
	 *
	 * @param object $affiliate Affiliate row.
	 * @return string
	 */
	private function generate_code( $affiliate ) {
		$prefix = (string) $this->settings->get( 'auto_coupon_prefix', '' );
		$base   = $prefix . ( new WSAM_Affiliate() )->referral_code( $affiliate );
		$base   = sanitize_text_field( $base );
		$code   = $base;

		// Ensure uniqueness against existing coupons.
		while ( wc_get_coupon_id_by_code( $code ) ) {
			$code = $base . '-' . strtoupper( wp_generate_password( 4, false, false ) );
		}
		return $code;
	}

	/**
	 * Create coupons for every existing approved affiliate that lacks one.
	 *
	 * @return int Number of coupons created.
	 */
	public function generate_for_all() {
		if ( ! $this->is_enabled() ) {
			return 0;
		}
		$affiliates = ( new WSAM_Affiliate() )->query(
			array(
				'status'   => 'approved',
				'per_page' => 1000,
			)
		);
		$created = 0;
		foreach ( $affiliates as $affiliate ) {
			if ( $this->create_for_affiliate( $affiliate ) ) {
				$created++;
			}
		}
		return $created;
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
			__( 'Affiliate Coupons', 'woocommerce-smart-affiliate-manager' ),
			__( 'Affiliate Coupons', 'woocommerce-smart-affiliate-manager' ),
			self::CAP,
			self::MENU_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Save settings.
	 */
	public function handle_save() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'woocommerce-smart-affiliate-manager' ) );
		}
		check_admin_referer( self::SAVE_ACTION );

		$this->settings->set( 'auto_coupons_enabled', isset( $_POST['auto_coupons_enabled'] ) ? 1 : 0 );
		$this->settings->set( 'auto_coupon_discount_type', ( isset( $_POST['auto_coupon_discount_type'] ) && 'fixed' === $_POST['auto_coupon_discount_type'] ) ? 'fixed' : 'percent' );
		$this->settings->set( 'auto_coupon_amount', isset( $_POST['auto_coupon_amount'] ) ? (float) $_POST['auto_coupon_amount'] : 0 );
		$this->settings->set( 'auto_coupon_prefix', isset( $_POST['auto_coupon_prefix'] ) ? sanitize_text_field( wp_unslash( $_POST['auto_coupon_prefix'] ) ) : '' );
		$this->settings->set( 'auto_coupon_individual_use', isset( $_POST['auto_coupon_individual_use'] ) ? 1 : 0 );
		$this->settings->set( 'auto_coupon_exclude_sale', isset( $_POST['auto_coupon_exclude_sale'] ) ? 1 : 0 );

		$mode = isset( $_POST['auto_coupon_expiry_mode'] ) ? sanitize_key( wp_unslash( $_POST['auto_coupon_expiry_mode'] ) ) : 'none';
		$mode = in_array( $mode, array( 'none', 'days', 'date' ), true ) ? $mode : 'none';
		$date = isset( $_POST['auto_coupon_expiry_date'] ) ? sanitize_text_field( wp_unslash( $_POST['auto_coupon_expiry_date'] ) ) : '';
		$date = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '';
		if ( 'date' === $mode && '' === $date ) {
			$mode = 'none';
		}
		$this->settings->set( 'auto_coupon_expiry_mode', $mode );
		$this->settings->set( 'auto_coupon_expiry_days', isset( $_POST['auto_coupon_expiry_days'] ) ? absint( $_POST['auto_coupon_expiry_days'] ) : 0 );
		$this->settings->set( 'auto_coupon_expiry_date', $date );
		$this->settings->set( 'auto_coupon_min_spend', isset( $_POST['auto_coupon_min_spend'] ) ? max( 0, (float) wc_format_decimal( wp_unslash( $_POST['auto_coupon_min_spend'] ) ) ) : 0 );
		$this->settings->set( 'auto_coupon_usage_limit', isset( $_POST['auto_coupon_usage_limit'] ) ? absint( $_POST['auto_coupon_usage_limit'] ) : 0 );
		$this->settings->set( 'auto_coupon_usage_limit_per_user', isset( $_POST['auto_coupon_usage_limit_per_user'] ) ? absint( $_POST['auto_coupon_usage_limit_per_user'] ) : 0 );
		$this->settings->set( 'store_credit_coupon_expiry_days', isset( $_POST['store_credit_coupon_expiry_days'] ) ? absint( $_POST['store_credit_coupon_expiry_days'] ) : 0 );

		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'updated' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Generate for all approved affiliates.
	 */
	public function handle_generate_all() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'woocommerce-smart-affiliate-manager' ) );
		}
		check_admin_referer( self::GENERATE_ACTION );

		$count = $this->generate_for_all();

		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'generated' => (int) $count ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Apply restriction settings to all existing affiliate coupons.
	 */
	public function handle_apply_existing() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'woocommerce-smart-affiliate-manager' ) );
		}
		check_admin_referer( self::APPLY_ACTION );

		$count = $this->apply_to_existing();

		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'applied' => (int) $count ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Render the settings + actions page.
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$enabled   = $this->is_enabled();
		$dtype     = $this->settings->get( 'auto_coupon_discount_type', 'percent' );
		$amount    = (float) $this->settings->get( 'auto_coupon_amount', 10 );
		$prefix    = (string) $this->settings->get( 'auto_coupon_prefix', '' );
		$indiv     = $this->settings->is_enabled( 'auto_coupon_individual_use' );
		$excl_sale = $this->settings->is_enabled( 'auto_coupon_exclude_sale' );
		$exp_mode  = (string) $this->settings->get( 'auto_coupon_expiry_mode', 'none' );
		$exp_days  = absint( $this->settings->get( 'auto_coupon_expiry_days', 30 ) );
		$exp_date  = (string) $this->settings->get( 'auto_coupon_expiry_date', '' );
		$min_spend = (float) $this->settings->get( 'auto_coupon_min_spend', 0 );
		$use_limit = absint( $this->settings->get( 'auto_coupon_usage_limit', 0 ) );
		$use_user  = absint( $this->settings->get( 'auto_coupon_usage_limit_per_user', 0 ) );
		$sc_days   = absint( $this->settings->get( 'store_credit_coupon_expiry_days', 0 ) );
		$currency  = get_woocommerce_currency_symbol();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Auto-Create Affiliate Coupons', 'woocommerce-smart-affiliate-manager' ); ?></h1>

			<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['applied'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( sprintf( /* translators: %d count */ __( 'Updated expiry and restrictions on %d existing affiliate coupon(s).', 'woocommerce-smart-affiliate-manager' ), absint( $_GET['applied'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['generated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( sprintf( /* translators: %d count */ __( 'Created %d coupon(s).', 'woocommerce-smart-affiliate-manager' ), absint( $_GET['generated'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>">
				<?php wp_nonce_field( self::SAVE_ACTION ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable auto coupons', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td><label><input type="checkbox" name="auto_coupons_enabled" value="1" <?php checked( $enabled ); ?>> <?php esc_html_e( 'Automatically create a coupon for each approved affiliate.', 'woocommerce-smart-affiliate-manager' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Discount type', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td>
							<select name="auto_coupon_discount_type">
								<option value="percent" <?php selected( 'percent', $dtype ); ?>><?php esc_html_e( 'Percentage discount', 'woocommerce-smart-affiliate-manager' ); ?></option>
								<option value="fixed" <?php selected( 'fixed', $dtype ); ?>><?php esc_html_e( 'Fixed cart discount', 'woocommerce-smart-affiliate-manager' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Amount', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td><input type="number" step="0.01" min="0" name="auto_coupon_amount" value="<?php echo esc_attr( $amount ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Coupon code prefix', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td><input type="text" name="auto_coupon_prefix" value="<?php echo esc_attr( $prefix ); ?>" placeholder="<?php esc_attr_e( 'e.g. AFF-', 'woocommerce-smart-affiliate-manager' ); ?>"> <p class="description"><?php esc_html_e( 'The affiliate\'s code (or custom slug) is appended to this prefix.', 'woocommerce-smart-affiliate-manager' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Options', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td>
							<label><input type="checkbox" name="auto_coupon_individual_use" value="1" <?php checked( $indiv ); ?>> <?php esc_html_e( 'Individual use only (cannot combine with other coupons).', 'woocommerce-smart-affiliate-manager' ); ?></label><br>
							<label><input type="checkbox" name="auto_coupon_exclude_sale" value="1" <?php checked( $excl_sale ); ?>> <?php esc_html_e( 'Exclude sale items.', 'woocommerce-smart-affiliate-manager' ); ?></label>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Expiry & usage restrictions', 'woocommerce-smart-affiliate-manager' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Applied to every new affiliate coupon. Use the "Apply to existing coupons" button below to update coupons that already exist.', 'woocommerce-smart-affiliate-manager' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Coupon expiry', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td>
							<fieldset>
								<label><input type="radio" name="auto_coupon_expiry_mode" value="none" <?php checked( 'none', $exp_mode ); ?>> <?php esc_html_e( 'Never expires', 'woocommerce-smart-affiliate-manager' ); ?></label><br>
								<label><input type="radio" name="auto_coupon_expiry_mode" value="days" <?php checked( 'days', $exp_mode ); ?>> <?php esc_html_e( 'Expires', 'woocommerce-smart-affiliate-manager' ); ?></label>
									<input type="number" min="1" step="1" class="small-text" name="auto_coupon_expiry_days" value="<?php echo esc_attr( $exp_days ); ?>">
									<?php esc_html_e( 'days after the coupon is created', 'woocommerce-smart-affiliate-manager' ); ?><br>
								<label><input type="radio" name="auto_coupon_expiry_mode" value="date" <?php checked( 'date', $exp_mode ); ?>> <?php esc_html_e( 'Expires on a fixed date', 'woocommerce-smart-affiliate-manager' ); ?></label>
									<input type="date" name="auto_coupon_expiry_date" value="<?php echo esc_attr( $exp_date ); ?>">
							</fieldset>
							<p class="description"><?php esc_html_e( 'Coupons stay valid until 23:59 on the last day (store time zone).', 'woocommerce-smart-affiliate-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wsam-min-spend"><?php esc_html_e( 'Minimum spend', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
						<td><?php echo esc_html( $currency ); ?> <input id="wsam-min-spend" type="number" step="0.01" min="0" class="small-text" style="width:7em" name="auto_coupon_min_spend" value="<?php echo esc_attr( $min_spend > 0 ? $min_spend : '' ); ?>" placeholder="0">
							<p class="description"><?php esc_html_e( 'Cart subtotal needed before the coupon can be used. Leave blank or 0 for no minimum.', 'woocommerce-smart-affiliate-manager' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="wsam-usage-limit"><?php esc_html_e( 'Usage limit per coupon', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
						<td><input id="wsam-usage-limit" type="number" step="1" min="0" class="small-text" name="auto_coupon_usage_limit" value="<?php echo esc_attr( $use_limit ? $use_limit : '' ); ?>" placeholder="<?php esc_attr_e( 'Unlimited', 'woocommerce-smart-affiliate-manager' ); ?>" style="width:7em">
							<p class="description"><?php esc_html_e( 'How many times each affiliate coupon can be used in total. Leave blank for unlimited.', 'woocommerce-smart-affiliate-manager' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="wsam-usage-user"><?php esc_html_e( 'Usage limit per customer', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
						<td><input id="wsam-usage-user" type="number" step="1" min="0" class="small-text" name="auto_coupon_usage_limit_per_user" value="<?php echo esc_attr( $use_user ? $use_user : '' ); ?>" placeholder="<?php esc_attr_e( 'Unlimited', 'woocommerce-smart-affiliate-manager' ); ?>" style="width:7em">
							<p class="description"><?php esc_html_e( 'How many times one customer can use the same coupon (e.g. 1 = first order only). Leave blank for unlimited.', 'woocommerce-smart-affiliate-manager' ); ?></p></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Store-credit payout coupons', 'woocommerce-smart-affiliate-manager' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="wsam-sc-days"><?php esc_html_e( 'Store credit expiry', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
						<td><input id="wsam-sc-days" type="number" step="1" min="0" class="small-text" name="store_credit_coupon_expiry_days" value="<?php echo esc_attr( $sc_days ? $sc_days : '' ); ?>" placeholder="<?php esc_attr_e( 'Never', 'woocommerce-smart-affiliate-manager' ); ?>" style="width:7em"> <?php esc_html_e( 'days after the payout', 'woocommerce-smart-affiliate-manager' ); ?>
							<p class="description"><?php esc_html_e( 'For the SC-... coupons issued when an affiliate is paid in store credit. Applies to new store-credit payouts only; leave blank so store credit never expires.', 'woocommerce-smart-affiliate-manager' ); ?></p></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save settings', 'woocommerce-smart-affiliate-manager' ) ); ?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Apply to existing coupons', 'woocommerce-smart-affiliate-manager' ); ?></h2>
			<p><?php
			printf(
				/* translators: %d: number of coupons */
				esc_html__( 'Update the %d coupon(s) already assigned to affiliates with the saved expiry, minimum spend, usage limits, "individual use" and "exclude sale items" settings. Discount type, amount and coupon codes are not changed. Store-credit coupons are not affected.', 'woocommerce-smart-affiliate-manager' ),
				count( $this->affiliate_coupon_ids() )
			);
			?></p>
			<p class="description"><?php esc_html_e( 'With "days after created", each coupon counts from its own creation date, so older coupons may become expired immediately. Save your settings first.', 'woocommerce-smart-affiliate-manager' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Apply the saved expiry and restriction settings to all existing affiliate coupons?', 'woocommerce-smart-affiliate-manager' ) ); ?>');">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::APPLY_ACTION ); ?>">
				<?php wp_nonce_field( self::APPLY_ACTION ); ?>
				<?php submit_button( __( 'Apply to existing coupons', 'woocommerce-smart-affiliate-manager' ), 'secondary', 'submit', false ); ?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Backfill existing affiliates', 'woocommerce-smart-affiliate-manager' ); ?></h2>
			<p><?php esc_html_e( 'Create coupons for all existing approved affiliates that do not yet have one. This action is not reversible.', 'woocommerce-smart-affiliate-manager' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Create coupons for all approved affiliates?', 'woocommerce-smart-affiliate-manager' ) ); ?>');">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::GENERATE_ACTION ); ?>">
				<?php wp_nonce_field( self::GENERATE_ACTION ); ?>
				<?php submit_button( __( 'Generate coupons for all approved affiliates', 'woocommerce-smart-affiliate-manager' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}
}
