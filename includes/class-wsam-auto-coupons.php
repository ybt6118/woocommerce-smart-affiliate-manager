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
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Auto-Create Affiliate Coupons', 'woocommerce-smart-affiliate-manager' ); ?></h1>

			<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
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
				<?php submit_button( __( 'Save settings', 'woocommerce-smart-affiliate-manager' ) ); ?>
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
