<?php
/**
 * Lifetime & recurring commissions.
 *
 * Lifetime commissions: the first affiliate to refer a customer is bound to
 * that customer, so future orders by the same customer (even with no fresh
 * referral cookie) are attributed to that affiliate.
 *
 * Recurring commissions: WooCommerce Subscriptions renewal orders generate a
 * fresh commission for the original / bound affiliate.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Lifetime_Commissions
 */
class WSAM_Lifetime_Commissions {

	const USER_META   = '_wsam_lifetime_affiliate_id';
	const MENU_SLUG   = 'wsam-lifetime';
	const SAVE_ACTION = 'wsam_save_lifetime';
	const CAP         = 'wsam_manage_affiliates';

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
		// Bind the customer to the first affiliate that refers them.
		add_action( 'wsam_referral_created', array( $this, 'store_customer_mapping' ), 20, 2 );

		// Inject the bound affiliate when an order has no other attribution.
		add_filter( 'wsam_order_attribution', array( $this, 'maybe_inject_lifetime_affiliate' ), 20, 2 );

		// Recurring commissions on subscription renewals.
		add_action( 'wcs_renewal_order_created', array( $this, 'on_renewal_order' ), 20, 2 );

		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( $this, 'handle_save' ) );
	}

	/* --------------------------------------------------------------------- *
	 *  Lifetime binding
	 * --------------------------------------------------------------------- */

	/**
	 * Bind a customer to the affiliate on their first referral (first-touch).
	 *
	 * @param int   $referral_id Referral id.
	 * @param array $data        Referral data.
	 */
	public function store_customer_mapping( $referral_id, $data ) {
		if ( ! $this->settings->is_enabled( 'lifetime_commissions_enabled' ) ) {
			return;
		}
		// An upline bonus never binds the customer to the upline.
		if ( isset( $data['referral_source'] ) && WSAM_Upline::SOURCE === $data['referral_source'] ) {
			return;
		}
		$customer_id  = isset( $data['customer_id'] ) ? (int) $data['customer_id'] : 0;
		$affiliate_id = isset( $data['affiliate_id'] ) ? (int) $data['affiliate_id'] : 0;
		if ( ! $customer_id || ! $affiliate_id ) {
			return;
		}
		// First-touch: do not overwrite an existing binding.
		if ( ! get_user_meta( $customer_id, self::USER_META, true ) ) {
			update_user_meta( $customer_id, self::USER_META, $affiliate_id );
		}
	}

	/**
	 * When an order has no cookie/coupon attribution, fall back to the
	 * customer's bound lifetime affiliate.
	 *
	 * @param array    $result Attribution result.
	 * @param WC_Order $order  Order.
	 * @return array
	 */
	public function maybe_inject_lifetime_affiliate( $result, $order ) {
		if ( ! $this->settings->is_enabled( 'lifetime_commissions_enabled' ) ) {
			return $result;
		}
		if ( ! empty( $result['affiliate'] ) ) {
			return $result;
		}
		if ( ! $order instanceof WC_Order ) {
			return $result;
		}
		$customer_id = (int) $order->get_customer_id();
		if ( ! $customer_id ) {
			return $result;
		}
		$affiliate_id = (int) get_user_meta( $customer_id, self::USER_META, true );
		if ( ! $affiliate_id ) {
			return $result;
		}
		$affiliate = ( new WSAM_Affiliate() )->get( $affiliate_id );
		if ( $affiliate && 'approved' === $affiliate->status ) {
			$result['affiliate'] = $affiliate;
			$result['link']      = null;
			$result['source']    = 'lifetime';
		}
		return $result;
	}

	/* --------------------------------------------------------------------- *
	 *  Recurring (WooCommerce Subscriptions)
	 * --------------------------------------------------------------------- */

	/**
	 * Attribute a subscription renewal order to the original / bound affiliate.
	 *
	 * @param WC_Order $renewal_order Renewal order.
	 * @param mixed    $subscription  Subscription object.
	 */
	public function on_renewal_order( $renewal_order, $subscription ) {
		if ( ! $this->settings->is_enabled( 'recurring_commissions_enabled' ) ) {
			return;
		}
		if ( ! $renewal_order instanceof WC_Order ) {
			return;
		}

		$affiliate_model = new WSAM_Affiliate();
		$affiliate       = null;

		// 1. From the subscription's parent (original) order.
		if ( $subscription && is_callable( array( $subscription, 'get_parent' ) ) ) {
			$parent = $subscription->get_parent();
			if ( $parent instanceof WC_Order ) {
				$aff_id = (int) $parent->get_meta( '_wsam_affiliate_id' );
				if ( $aff_id ) {
					$affiliate = $affiliate_model->get( $aff_id );
				}
			}
		}

		// 2. Fall back to the customer's lifetime binding.
		if ( ! $affiliate ) {
			$customer_id = (int) $renewal_order->get_customer_id();
			if ( $customer_id ) {
				$aff_id = (int) get_user_meta( $customer_id, self::USER_META, true );
				if ( $aff_id ) {
					$affiliate = $affiliate_model->get( $aff_id );
				}
			}
		}

		if ( ! $affiliate || 'approved' !== $affiliate->status ) {
			return;
		}

		$tracking = WSAM_Plugin::instance()->module( 'tracking' );
		if ( $tracking ) {
			$tracking->record_referral( $renewal_order, $affiliate, null, 'recurring' );
		}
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
			__( 'Lifetime & Recurring', 'woocommerce-smart-affiliate-manager' ),
			__( 'Lifetime & Recurring', 'woocommerce-smart-affiliate-manager' ),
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

		$this->settings->set( 'lifetime_commissions_enabled', isset( $_POST['lifetime_commissions_enabled'] ) ? 1 : 0 );
		$this->settings->set( 'recurring_commissions_enabled', isset( $_POST['recurring_commissions_enabled'] ) ? 1 : 0 );

		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'updated' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Render the settings page.
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$lifetime  = $this->settings->is_enabled( 'lifetime_commissions_enabled' );
		$recurring = $this->settings->is_enabled( 'recurring_commissions_enabled' );
		$has_subs  = class_exists( 'WC_Subscriptions' ) || function_exists( 'wcs_get_subscription' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Lifetime & Recurring Commissions', 'woocommerce-smart-affiliate-manager' ); ?></h1>

			<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>">
				<?php wp_nonce_field( self::SAVE_ACTION ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Lifetime commissions', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td>
							<label><input type="checkbox" name="lifetime_commissions_enabled" value="1" <?php checked( $lifetime ); ?>> <?php esc_html_e( 'Permanently bind a customer to the first affiliate who refers them.', 'woocommerce-smart-affiliate-manager' ); ?></label>
							<p class="description"><?php esc_html_e( 'Future orders by that customer are credited to the affiliate even without a fresh referral cookie. Applies to logged-in customers.', 'woocommerce-smart-affiliate-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Recurring commissions', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td>
							<label><input type="checkbox" name="recurring_commissions_enabled" value="1" <?php checked( $recurring ); ?>> <?php esc_html_e( 'Pay commission on WooCommerce Subscriptions renewal orders.', 'woocommerce-smart-affiliate-manager' ); ?></label>
							<?php if ( ! $has_subs ) : ?>
								<p class="description" style="color:#b32d2e;"><?php esc_html_e( 'WooCommerce Subscriptions is not active — this setting has no effect until it is installed.', 'woocommerce-smart-affiliate-manager' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save settings', 'woocommerce-smart-affiliate-manager' ) ); ?>
			</form>
		</div>
		<?php
	}
}
