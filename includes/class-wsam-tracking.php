<?php
/**
 * Front-of-site tracking, cart discounts and order commission engine.
 *
 * This class is the heart of the plugin. It:
 *  - Detects referral (?ref=CODE) and link (?wsam_link=slug) parameters.
 *  - Stores privacy-friendly (hashed) click records and attribution cookies/session.
 *  - Applies dynamic per-product / per-category discounts in the cart.
 *  - Attributes orders to affiliates and calculates commissions with priority rules.
 *  - Maps WooCommerce order status changes to referral statuses.
 *  - Provides basic fraud prevention (self-referral, suspicious clicks).
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Tracking
 */
class WSAM_Tracking {

	const COOKIE_REF  = 'wsam_ref';
	const COOKIE_LINK = 'wsam_link';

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
	 * Register hooks.
	 */
	public function init() {
		if ( ! $this->settings->is_enabled( 'program_enabled' ) ) {
			return;
		}

		// Capture referral parameters early, before output.
		add_action( 'template_redirect', array( $this, 'capture_referral' ), 5 );
		add_action( 'wp_loaded', array( $this, 'maybe_store_link_in_session' ), 20 );

		// Cart discounts.
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_cart_discounts' ), 20 );
		add_filter( 'woocommerce_cart_item_price', array( $this, 'discounted_item_price_html' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_subtotal', array( $this, 'discounted_item_subtotal_html' ), 10, 3 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'cart_item_discount_label' ), 10, 2 );

		// Persist discount + affiliate metadata onto order line items and order.
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'save_line_item_meta' ), 10, 4 );

		// Attribute order + create referral.
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'process_order' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'process_order' ), 20, 1 );

		// Referral status mapping on order status changes.
		add_action( 'woocommerce_order_status_completed', array( $this, 'on_order_completed' ), 10, 1 );
		add_action( 'woocommerce_order_status_processing', array( $this, 'on_order_completed' ), 10, 1 );
		add_action( 'woocommerce_order_status_refunded', array( $this, 'on_order_rejected' ), 10, 1 );
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'on_order_rejected' ), 10, 1 );
		add_action( 'woocommerce_order_status_failed', array( $this, 'on_order_rejected' ), 10, 1 );
	}

	/* --------------------------------------------------------------------- *
	 *  Referral capture + click tracking
	 * --------------------------------------------------------------------- */

	/**
	 * Read ?ref= (and optional ?wsam_link=) and set cookies + record a click.
	 */
	public function capture_referral() {
		$param = $this->settings->get( 'referral_param', 'ref' );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public referral link, no form submission.
		$code = isset( $_GET[ $param ] ) ? sanitize_text_field( wp_unslash( $_GET[ $param ] ) ) : '';
		$slug = isset( $_GET['wsam_link'] ) ? sanitize_title( wp_unslash( $_GET['wsam_link'] ) ) : '';
		// phpcs:enable

		if ( ! $code && ! $slug ) {
			return;
		}

		$affiliate_model = new WSAM_Affiliate();
		$link_model      = new WSAM_Link_Manager();

		$link = $slug ? $link_model->get_by_slug( $slug ) : null;

		// Resolve affiliate: prefer code or personalized custom slug, else derive from link.
		$affiliate = null;
		if ( $code ) {
			$affiliate = $affiliate_model->get_by_code_or_slug( $code );
		}
		if ( ! $affiliate && $link ) {
			$affiliate = $affiliate_model->get( $link->affiliate_id );
		}

		// Drop the link if it is inactive or past its expiry window. If the
		// visitor arrived only via an (expired) link and gave no ?ref= code,
		// there is nothing to attribute.
		if ( $link && ( 'active' !== $link->status || $link_model->is_expired( $link ) ) ) {
			$link = null;
			if ( ! $code ) {
				$affiliate = null;
			}
		}

		if ( ! $affiliate || 'approved' !== $affiliate->status ) {
			return;
		}

		$duration = (int) $this->settings->get( 'cookie_duration_days', 30 );
		$expiry   = time() + ( $duration * DAY_IN_SECONDS );

		// Set attribution cookies (WooCommerce-safe cookie helper).
		wc_setcookie( self::COOKIE_REF, $affiliate->affiliate_code, $expiry );
		if ( $link ) {
			wc_setcookie( self::COOKIE_LINK, $link->link_slug, $expiry );
		}

		$this->record_click( $affiliate, $link );
	}

	/**
	 * Record a click with hashed IP / UA and optional per-link data.
	 *
	 * @param object      $affiliate Affiliate row.
	 * @param object|null $link      Link row.
	 */
	private function record_click( $affiliate, $link ) {
		global $wpdb;
		$table = WSAM_Database::clicks();

		$ip_hash = $this->settings->is_enabled( 'hash_ip' ) ? $this->hash( $this->get_ip() ) : '';
		$ua_hash = $this->hash( isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '' );

		// Basic click-flood guard: ignore identical IP+affiliate within 10s.
		if ( $ip_hash ) {
			$recent = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE affiliate_id = %d AND ip_hash = %s AND created_at > %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL
					$affiliate->id,
					$ip_hash,
					gmdate( 'Y-m-d H:i:s', time() - 10 )
				)
			);
			if ( $recent ) {
				if ( $link ) {
					( new WSAM_Link_Manager() )->increment_clicks( $link->id );
				}
				return;
			}
		}

		$referrer    = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$landing_url = home_url( add_query_arg( array() ) );

		$wpdb->insert(
			$table,
			array(
				'affiliate_id'    => (int) $affiliate->id,
				'link_id'         => $link ? (int) $link->id : null,
				'ip_hash'         => $ip_hash,
				'user_agent_hash' => $ua_hash,
				'referrer'        => $referrer,
				'landing_url'     => $landing_url,
				'product_id'      => $link ? $link->product_id : null,
				'category_id'     => $link ? $link->category_id : null,
				'created_at'      => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%s' )
		);

		if ( $link ) {
			( new WSAM_Link_Manager() )->increment_clicks( $link->id );
		}
	}

	/**
	 * Copy referral cookie data into the WC session so cart hooks can use it.
	 */
	public function maybe_store_link_in_session() {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		if ( isset( $_COOKIE[ self::COOKIE_LINK ] ) ) {
			$slug = sanitize_title( wp_unslash( $_COOKIE[ self::COOKIE_LINK ] ) );
			WC()->session->set( 'wsam_link_slug', $slug );
		}
		if ( isset( $_COOKIE[ self::COOKIE_REF ] ) ) {
			$code = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE_REF ] ) );
			WC()->session->set( 'wsam_ref_code', $code );
		}
	}

	/* --------------------------------------------------------------------- *
	 *  Cart discounts
	 * --------------------------------------------------------------------- */

	/**
	 * Get the active discount link from session, if any and if discounts enabled.
	 *
	 * @return object|null
	 */
	private function get_active_discount_link() {
		if ( ! $this->settings->is_enabled( 'enable_discount_links' ) ) {
			return null;
		}
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return null;
		}
		$slug = WC()->session->get( 'wsam_link_slug' );
		if ( ! $slug ) {
			return null;
		}
		$link_model = new WSAM_Link_Manager();
		$link       = $link_model->get_by_slug( $slug );
		if ( ! $link || 'active' !== $link->status || $link_model->is_expired( $link ) || 'none' === $link->discount_type || (float) $link->discount_amount <= 0 ) {
			return null;
		}
		return $link;
	}

	/**
	 * Determine whether a product is eligible for a link's discount/commission.
	 *
	 * @param int    $product_id Product id (variation resolves to parent for matching).
	 * @param object $link       Link row.
	 * @return bool
	 */
	public function is_item_eligible( $product_id, $link ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return false;
		}
		// Resolve variation to its parent for matching.
		$match_id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product_id;

		// Global exclusions.
		$excluded_products   = (array) $this->settings->get( 'excluded_products', array() );
		$excluded_categories = (array) $this->settings->get( 'excluded_categories', array() );
		if ( in_array( (int) $match_id, array_map( 'intval', $excluded_products ), true ) ) {
			return false;
		}

		$item_cats = wc_get_product_term_ids( $match_id, 'product_cat' );
		if ( array_intersect( array_map( 'intval', $excluded_categories ), array_map( 'intval', $item_cats ) ) ) {
			return false;
		}

		if ( 'product' === $link->link_type ) {
			return (int) $match_id === (int) $link->product_id;
		}

		if ( 'category' === $link->link_type ) {
			$target = (int) $link->category_id;
			if ( in_array( $target, array_map( 'intval', $item_cats ), true ) ) {
				return true;
			}
			// Optionally include child categories.
			if ( $this->settings->is_enabled( 'include_child_categories' ) ) {
				$children = get_term_children( $target, 'product_cat' );
				if ( ! is_wp_error( $children ) && array_intersect( array_map( 'intval', $children ), array_map( 'intval', $item_cats ) ) ) {
					return true;
				}
			}
			return false;
		}

		// Store-wide / custom links: all products eligible.
		return true;
	}

	/**
	 * Compute the per-unit discounted price for an eligible item.
	 *
	 * @param float  $price Original price.
	 * @param object $link  Link row.
	 * @return float
	 */
	private function discounted_price( $price, $link ) {
		$min_price = (float) $this->settings->get( 'discount_min_price', 0 );
		if ( $min_price > 0 && $price < $min_price ) {
			return $price;
		}

		$max_pct   = (float) $this->settings->get( 'max_discount_percentage', 100 );
		$max_fixed = (float) $this->settings->get( 'max_discount_fixed', PHP_INT_MAX );

		if ( 'percentage' === $link->discount_type ) {
			$pct   = min( (float) $link->discount_amount, $max_pct );
			$price = $price - ( $price * ( $pct / 100 ) );
		} elseif ( 'fixed' === $link->discount_type ) {
			$amount = min( (float) $link->discount_amount, $max_fixed );
			$price  = $price - $amount;
		}

		return max( 0, round( $price, wc_get_price_decimals() ) );
	}

	/**
	 * Apply discounts to eligible cart items via price override.
	 *
	 * @param WC_Cart $cart Cart object.
	 */
	public function apply_cart_discounts( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		$link = $this->get_active_discount_link();
		if ( ! $link ) {
			return;
		}

		foreach ( $cart->get_cart() as $cart_item ) {
			$product = $cart_item['data'];
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			$product_id = $product->get_id();

			if ( ! $this->is_item_eligible( $product_id, $link ) ) {
				continue;
			}

			// Read a fresh product as the base price so repeated firings of
			// woocommerce_before_calculate_totals never compound the discount.
			$base_product = wc_get_product( $product_id );
			if ( ! $base_product instanceof WC_Product ) {
				continue;
			}
			$original = (float) $base_product->get_price();
			$new      = $this->discounted_price( $original, $link );
			if ( $new < $original ) {
				$product->set_price( $new );
			}
		}
	}

	/**
	 * Show original (struck-through) unit price when discounted.
	 *
	 * @param string $price_html Price HTML.
	 * @param array  $cart_item  Cart item.
	 * @param string $cart_item_key Key.
	 * @return string
	 */
	public function discounted_item_price_html( $price_html, $cart_item, $cart_item_key ) {
		$link = $this->get_active_discount_link();
		if ( ! $link ) {
			return $price_html;
		}
		$product = $cart_item['data'];
		if ( ! $product instanceof WC_Product || ! $this->is_item_eligible( $product->get_id(), $link ) ) {
			return $price_html;
		}
		return $price_html;
	}

	/**
	 * Show discount label on the cart item subtotal.
	 *
	 * @param string $subtotal  Subtotal HTML.
	 * @param array  $cart_item Cart item.
	 * @param string $cart_item_key Key.
	 * @return string
	 */
	public function discounted_item_subtotal_html( $subtotal, $cart_item, $cart_item_key ) {
		$link = $this->get_active_discount_link();
		if ( ! $link ) {
			return $subtotal;
		}
		$product = $cart_item['data'];
		if ( ! $product instanceof WC_Product || ! $this->is_item_eligible( $product->get_id(), $link ) ) {
			return $subtotal;
		}
		$label = '<br><small class="wsam-discount-label">' . esc_html__( 'Affiliate Link Discount applied', 'woocommerce-smart-affiliate-manager' ) . '</small>';
		return $subtotal . $label;
	}

	/**
	 * Add an itemized note under eligible cart items.
	 *
	 * @param array $item_data Existing item data.
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public function cart_item_discount_label( $item_data, $cart_item ) {
		$link = $this->get_active_discount_link();
		if ( ! $link ) {
			return $item_data;
		}
		$product = $cart_item['data'];
		if ( ! $product instanceof WC_Product || ! $this->is_item_eligible( $product->get_id(), $link ) ) {
			return $item_data;
		}
		$item_data[] = array(
			'key'     => __( 'Discount', 'woocommerce-smart-affiliate-manager' ),
			'value'   => __( 'Affiliate Link Discount', 'woocommerce-smart-affiliate-manager' ),
			'display' => '',
		);
		return $item_data;
	}

	/**
	 * Persist affiliate + link + discount data onto each order line item.
	 *
	 * @param WC_Order_Item_Product $item          Line item.
	 * @param string                $cart_item_key Cart item key.
	 * @param array                 $values        Cart item values.
	 * @param WC_Order              $order         Order.
	 */
	public function save_line_item_meta( $item, $cart_item_key, $values, $order ) {
		$link = $this->get_active_discount_link();
		if ( ! $link ) {
			return;
		}
		$product = isset( $values['data'] ) ? $values['data'] : null;
		if ( ! $product instanceof WC_Product || ! $this->is_item_eligible( $product->get_id(), $link ) ) {
			return;
		}
		$item->add_meta_data( '_wsam_link_id', (int) $link->id, true );
		$item->add_meta_data( '_wsam_affiliate_id', (int) $link->affiliate_id, true );
		$item->add_meta_data( '_wsam_discount_applied', 'yes', true );
	}

	/* --------------------------------------------------------------------- *
	 *  Order attribution & commission
	 * --------------------------------------------------------------------- */

	/**
	 * Process a newly placed order: determine attribution and create a referral.
	 *
	 * @param int $order_id Order id.
	 */
	public function process_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// Avoid duplicates.
		if ( ( new WSAM_Referral() )->get_by_order( $order_id ) ) {
			return;
		}

		$attribution = $this->resolve_attribution( $order );
		if ( ! $attribution['affiliate'] ) {
			return;
		}

		$affiliate = $attribution['affiliate'];
		$link      = $attribution['link'];
		$source    = $attribution['source'];

		// Fraud: self-referral check.
		if ( $this->is_self_referral( $affiliate, $order ) && ! $this->settings->is_enabled( 'allow_self_referral' ) ) {
			$order->add_order_note( __( 'WSAM: Self-referral detected — commission not awarded.', 'woocommerce-smart-affiliate-manager' ) );
			return;
		}

		$this->record_referral( $order, $affiliate, $link, $source );
	}

	/**
	 * Build the commission for an order and create a referral record, storing
	 * attribution metadata on the order.
	 *
	 * Extracted from process_order() so recurring / lifetime attribution can
	 * reuse the exact same commission logic.
	 *
	 * @param WC_Order    $order     Order.
	 * @param object      $affiliate Affiliate row.
	 * @param object|null $link      Link row (nullable).
	 * @param string      $source    Attribution source label.
	 * @return int|false Referral id or false.
	 */
	public function record_referral( $order, $affiliate, $link = null, $source = 'cookie' ) {
		if ( ! $order instanceof WC_Order || ! $affiliate ) {
			return false;
		}

		$order_id = $order->get_id();

		// Never create two referrals for the same order.
		if ( ( new WSAM_Referral() )->get_by_order( $order_id ) ) {
			return false;
		}

		$commission = new WSAM_Commission();
		$total_base = 0;
		$total_comm = 0;

		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product_id = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
			$match_id   = $item->get_product_id();

			// If link is product/category specific, only its eligible items earn commission.
			if ( $link && in_array( $link->link_type, array( 'product', 'category' ), true ) ) {
				if ( ! $this->is_item_eligible( $product_id, $link ) ) {
					continue;
				}
			}

			$base = $commission->line_item_base( $item, $order );
			$rate = $commission->resolve_rate( $affiliate, $match_id, $link );
			$amt  = $commission->calculate_amount( $base, $rate['type'], $rate['rate'] );

			$total_base += $base;
			$total_comm += $amt;
		}

		if ( $this->settings->is_enabled( 'commission_include_shipping' ) && ( ! $link || 'store' === $link->link_type || 'custom' === $link->link_type ) ) {
			// Shipping only added for store-wide attribution to avoid mis-attributing shipping to a single product.
			$total_base += (float) $order->get_shipping_total();
		}

		$flagged = $this->is_suspicious( $affiliate, $order );

		$auto_approve = $this->settings->is_enabled( 'auto_approve_referrals' );
		$status       = $auto_approve ? 'approved' : 'pending';

		$referral_id = ( new WSAM_Referral() )->create(
			array(
				'affiliate_id'      => (int) $affiliate->id,
				'order_id'          => (int) $order_id,
				'customer_id'       => (int) $order->get_customer_id(),
				'link_id'           => $link ? (int) $link->id : null,
				'referral_source'   => $source,
				'referral_url'      => $link ? ( new WSAM_Link_Manager() )->build_url( $link, ( new WSAM_Affiliate() )->referral_code( $affiliate ) ) : '',
				'landing_page'      => '',
				'product_id'        => ( $link && 'product' === $link->link_type ) ? $link->product_id : null,
				'category_id'       => ( $link && 'category' === $link->link_type ) ? $link->category_id : null,
				'commission_amount' => $total_comm,
				'order_total'       => (float) $order->get_total(),
				'status'            => $status,
				'flagged'           => $flagged ? 1 : 0,
			)
		);

		if ( ! $referral_id ) {
			return false;
		}

		// Store attribution on the order for admin visibility.
		$order->update_meta_data( '_wsam_affiliate_id', (int) $affiliate->id );
		$order->update_meta_data( '_wsam_referral_id', (int) $referral_id );
		$order->update_meta_data( '_wsam_referral_source', $source );
		if ( $link ) {
			$order->update_meta_data( '_wsam_link_id', (int) $link->id );
		}
		$order->add_order_note(
			sprintf(
				/* translators: 1: affiliate code, 2: source, 3: commission */
				__( 'WSAM: Order attributed to affiliate %1$s via %2$s. Pending commission: %3$s.', 'woocommerce-smart-affiliate-manager' ),
				esc_html( $affiliate->affiliate_code ),
				esc_html( $source ),
				wp_strip_all_tags( wc_price( $total_comm ) )
			)
		);
		if ( $flagged ) {
			$order->add_order_note( __( 'WSAM: This referral was flagged as potentially suspicious. Please review before approving.', 'woocommerce-smart-affiliate-manager' ) );
		}
		$order->save();

		if ( $link ) {
			( new WSAM_Link_Manager() )->increment_conversions( $link->id );
		}

		return (int) $referral_id;
	}

	/**
	 * Resolve the current visitor's approved affiliate from the referral
	 * cookie / WC session (no order context). Used by discount rules and
	 * lifetime commissions.
	 *
	 * @return object|null
	 */
	public function current_affiliate() {
		$affiliate_model = new WSAM_Affiliate();
		$link_model      = new WSAM_Link_Manager();

		$ref_code  = ( function_exists( 'WC' ) && WC()->session ) ? WC()->session->get( 'wsam_ref_code' ) : '';
		$link_slug = ( function_exists( 'WC' ) && WC()->session ) ? WC()->session->get( 'wsam_link_slug' ) : '';

		if ( ! $ref_code && isset( $_COOKIE[ self::COOKIE_REF ] ) ) {
			$ref_code = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE_REF ] ) );
		}
		if ( ! $link_slug && isset( $_COOKIE[ self::COOKIE_LINK ] ) ) {
			$link_slug = sanitize_title( wp_unslash( $_COOKIE[ self::COOKIE_LINK ] ) );
		}

		$affiliate = null;
		if ( $link_slug ) {
			$link = $link_model->get_by_slug( $link_slug );
			if ( $link && 'active' === $link->status && ! $link_model->is_expired( $link ) ) {
				$affiliate = $affiliate_model->get( $link->affiliate_id );
			}
		}
		if ( ! $affiliate && $ref_code ) {
			$affiliate = $affiliate_model->get_by_code_or_slug( $ref_code );
		}

		return ( $affiliate && 'approved' === $affiliate->status ) ? $affiliate : null;
	}

	/**
	 * Resolve which affiliate (and link/source) an order should be attributed to.
	 *
	 * Honors the configured attribution rule between cookie and coupon.
	 *
	 * @param WC_Order $order Order.
	 * @return array { affiliate: object|null, link: object|null, source: string }
	 */
	private function resolve_attribution( $order ) {
		$affiliate_model = new WSAM_Affiliate();
		$link_model      = new WSAM_Link_Manager();
		$coupon_model    = new WSAM_Coupon_Manager();

		// Cookie/session based.
		$cookie_affiliate = null;
		$cookie_link      = null;
		$ref_code         = ( function_exists( 'WC' ) && WC()->session ) ? WC()->session->get( 'wsam_ref_code' ) : '';
		$link_slug        = ( function_exists( 'WC' ) && WC()->session ) ? WC()->session->get( 'wsam_link_slug' ) : '';

		if ( ! $ref_code && isset( $_COOKIE[ self::COOKIE_REF ] ) ) {
			$ref_code = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE_REF ] ) );
		}
		if ( ! $link_slug && isset( $_COOKIE[ self::COOKIE_LINK ] ) ) {
			$link_slug = sanitize_title( wp_unslash( $_COOKIE[ self::COOKIE_LINK ] ) );
		}

		if ( $link_slug ) {
			$cookie_link = $link_model->get_by_slug( $link_slug );
			if ( $cookie_link && 'active' === $cookie_link->status && ! $link_model->is_expired( $cookie_link ) ) {
				$cookie_affiliate = $affiliate_model->get( $cookie_link->affiliate_id );
			} else {
				$cookie_link = null;
			}
		}
		if ( ! $cookie_affiliate && $ref_code ) {
			$cookie_affiliate = $affiliate_model->get_by_code_or_slug( $ref_code );
		}
		if ( $cookie_affiliate && 'approved' !== $cookie_affiliate->status ) {
			$cookie_affiliate = null;
			$cookie_link      = null;
		}

		// Coupon based.
		$coupon_affiliate_id = $coupon_model->get_affiliate_from_order( $order );
		$coupon_affiliate    = $coupon_affiliate_id ? $affiliate_model->get( $coupon_affiliate_id ) : null;
		if ( $coupon_affiliate && 'approved' !== $coupon_affiliate->status ) {
			$coupon_affiliate = null;
		}

		$rule = $this->settings->get( 'attribution_rule', 'last' );

		// Decide winner.
		$winner_affiliate = null;
		$winner_link      = null;
		$source           = '';

		$has_cookie = (bool) $cookie_affiliate;
		$has_coupon = (bool) $coupon_affiliate;

		if ( $has_cookie && $has_coupon ) {
			switch ( $rule ) {
				case 'coupon_wins':
				case 'last':
					$winner_affiliate = $coupon_affiliate;
					$source           = 'coupon';
					break;
				case 'cookie_wins':
				case 'first':
				default:
					$winner_affiliate = $cookie_affiliate;
					$winner_link      = $cookie_link;
					$source           = $cookie_link ? 'link' : 'cookie';
					break;
			}
		} elseif ( $has_cookie ) {
			$winner_affiliate = $cookie_affiliate;
			$winner_link      = $cookie_link;
			$source           = $cookie_link ? 'link' : 'cookie';
		} elseif ( $has_coupon ) {
			$winner_affiliate = $coupon_affiliate;
			$source           = 'coupon';
		}

		/**
		 * Filter resolved order attribution.
		 *
		 * @param array    $result Attribution result.
		 * @param WC_Order $order  Order.
		 */
		return apply_filters(
			'wsam_order_attribution',
			array(
				'affiliate' => $winner_affiliate,
				'link'      => $winner_link,
				'source'    => $source,
			),
			$order
		);
	}

	/**
	 * Detect self-referral (affiliate buying via own link).
	 *
	 * @param object   $affiliate Affiliate row.
	 * @param WC_Order $order     Order.
	 * @return bool
	 */
	private function is_self_referral( $affiliate, $order ) {
		// Same user id.
		if ( $affiliate->user_id && (int) $affiliate->user_id === (int) $order->get_customer_id() ) {
			return true;
		}
		// Same email (affiliate payment email or WP user email vs billing email).
		$billing_email = $this->normalize_email( $order->get_billing_email() );
		if ( $billing_email ) {
			if ( $affiliate->payment_email && $this->normalize_email( $affiliate->payment_email ) === $billing_email ) {
				return true;
			}
			$user = get_userdata( $affiliate->user_id );
			if ( $user && $this->normalize_email( $user->user_email ) === $billing_email ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Normalize an email for comparison (trim + lowercase).
	 *
	 * @param string $email Email address.
	 * @return string
	 */
	private function normalize_email( $email ) {
		return strtolower( trim( (string) $email ) );
	}

	/**
	 * Lightweight suspicious-activity heuristic (repeated same-IP clicks).
	 *
	 * @param object   $affiliate Affiliate row.
	 * @param WC_Order $order     Order.
	 * @return bool
	 */
	private function is_suspicious( $affiliate, $order ) {
		global $wpdb;
		if ( ! $this->settings->is_enabled( 'hash_ip' ) ) {
			return false;
		}
		$table   = WSAM_Database::clicks();
		$ip_hash = $this->hash( $this->get_ip() );
		$count   = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE affiliate_id = %d AND ip_hash = %s AND created_at > %s", // phpcs:ignore WordPress.DB.PreparedSQL
				$affiliate->id,
				$ip_hash,
				gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS )
			)
		);
		return $count > 20;
	}

	/* --------------------------------------------------------------------- *
	 *  Order status -> referral status mapping
	 * --------------------------------------------------------------------- */

	/**
	 * On order completed/processing: approve pending referrals (unless auto rules already set).
	 *
	 * @param int $order_id Order id.
	 */
	public function on_order_completed( $order_id ) {
		// Do not approve commissions for an order that has been (partially or
		// fully) refunded — the reversal path owns those referrals.
		$order = wc_get_order( $order_id );
		if ( $order && (float) $order->get_total_refunded() > 0 ) {
			return;
		}

		$referrals = ( new WSAM_Referral() )->get_by_order( $order_id );
		$model     = new WSAM_Referral();
		foreach ( $referrals as $ref ) {
			if ( in_array( $ref->status, array( 'pending' ), true ) ) {
				$model->set_status( $ref->id, 'approved' );
			}
		}
	}

	/**
	 * On refund/cancel/fail: reject referrals not yet paid.
	 *
	 * @param int $order_id Order id.
	 */
	public function on_order_rejected( $order_id ) {
		$referrals = ( new WSAM_Referral() )->get_by_order( $order_id );
		$model     = new WSAM_Referral();
		$payout    = new WSAM_Payout();
		$order     = wc_get_order( $order_id );

		foreach ( $referrals as $ref ) {
			if ( 'paid' === $ref->status ) {
				// Already paid out — we cannot silently claw this back. Flag it
				// so the store owner can reconcile manually.
				if ( $order ) {
					$order->add_order_note( __( 'WSAM: A commission for this order was already PAID to an affiliate. A manual clawback may be required.', 'woocommerce-smart-affiliate-manager' ) );
				}
				continue;
			}

			$model->set_status( $ref->id, 'rejected' );

			// Pull the reversed referral out of any unpaid payout batch and
			// re-total that batch so it never gets paid.
			$payout->remove_referral( $ref->id );
		}
	}

	/* --------------------------------------------------------------------- *
	 *  Helpers
	 * --------------------------------------------------------------------- */

	/**
	 * Salted hash helper.
	 *
	 * @param string $value Value to hash.
	 * @return string
	 */
	private function hash( $value ) {
		return hash_hmac( 'sha256', (string) $value, wp_salt( 'auth' ) );
	}

	/**
	 * Best-effort client IP.
	 *
	 * @return string
	 */
	private function get_ip() {
		if ( function_exists( 'WC_Geolocation' ) || class_exists( 'WC_Geolocation' ) ) {
			return WC_Geolocation::get_ip_address();
		}
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}
}
