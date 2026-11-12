<?php
/**
 * Affiliate tiers / groups.
 *
 * Groups define a commission type + rate and an optional link limit. Affiliates
 * assigned to a group inherit those values when they have no per-affiliate
 * override, sitting between the affiliate-level and global-default commission.
 *
 * Since 1.7.3 a tier can also carry a customer discount: customers referred by
 * an affiliate in the tier get that discount on every cart item. If an item is
 * also discounted by a link discount or admin Discount Rule, the lowest price
 * wins — discounts never stack. Exception (since 1.8.10): items inside a
 * WooCommerce Product Bundle get the tier discount on top of the bundle price.
 *
 * Since 1.8.0 a tier can also give a free gift product (see WSAM_Tier_Gift).
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Affiliate_Groups
 */
class WSAM_Affiliate_Groups {

	const MENU_SLUG    = 'wsam-tiers';
	const SAVE_ACTION  = 'wsam_save_group';
	const DELETE_ACTION = 'wsam_delete_group';
	const ASSIGN_ACTION = 'wsam_assign_groups';
	const CAP          = 'wsam_manage_affiliates';

	/**
	 * Register hooks.
	 */
	public function init() {
		add_filter( 'wsam_resolve_commission_rate', array( $this, 'filter_rate' ), 10, 4 );
		add_filter( 'wsam_affiliate_max_links', array( $this, 'filter_max_links' ), 10, 2 );

		// Customer discount — runs after link discounts (20) and admin rules (25).
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_customer_discount' ), 30, 1 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'cart_item_label' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'save_line_item_meta' ), 20, 4 );

		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ), 20 );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::DELETE_ACTION, array( $this, 'handle_delete' ) );
		add_action( 'admin_post_' . self::ASSIGN_ACTION, array( $this, 'handle_assign' ) );
	}

	/* --------------------------------------------------------------------- *
	 *  CRUD
	 * --------------------------------------------------------------------- */

	/**
	 * @param int $id Group id.
	 * @return object|null
	 */
	public function get( $id ) {
		global $wpdb;
		$table = WSAM_Database::groups();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * @return array
	 */
	public function all() {
		global $wpdb;
		$table = WSAM_Database::groups();
		return $wpdb->get_results( "SELECT * FROM {$table} ORDER BY name ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Create or update a group.
	 *
	 * @param array $data Group data (may include id).
	 * @return int Group id.
	 */
	public function save( array $data ) {
		global $wpdb;
		$table = WSAM_Database::groups();
		$now   = current_time( 'mysql' );

		$fields = array(
			'name'            => isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '',
			'commission_type' => ( isset( $data['commission_type'] ) && 'fixed' === $data['commission_type'] ) ? 'fixed' : 'percentage',
			'commission_rate' => isset( $data['commission_rate'] ) ? (float) $data['commission_rate'] : 0,
			'max_links'       => isset( $data['max_links'] ) ? (int) $data['max_links'] : -1,
			'customer_discount_type'  => ( isset( $data['customer_discount_type'] ) && 'fixed' === $data['customer_discount_type'] ) ? 'fixed' : 'percentage',
			'customer_discount_value' => isset( $data['customer_discount_value'] ) ? max( 0.0, (float) $data['customer_discount_value'] ) : 0,
			'gift_product_id' => isset( $data['gift_product_id'] ) ? absint( $data['gift_product_id'] ) : 0,
			'gift_qty'        => isset( $data['gift_qty'] ) ? max( 1, (int) $data['gift_qty'] ) : 1,
			'gift_min_spend'  => isset( $data['gift_min_spend'] ) ? max( 0.0, (float) $data['gift_min_spend'] ) : 0,
			'updated_at'      => $now,
		);
		if ( 'percentage' === $fields['customer_discount_type'] && $fields['customer_discount_value'] > 100 ) {
			$fields['customer_discount_value'] = 100;
		}
		$formats = array( '%s', '%s', '%f', '%d', '%s', '%f', '%d', '%d', '%f', '%s' );

		if ( ! empty( $data['id'] ) ) {
			// Partial update: only touch the columns the caller supplied, so e.g.
			// Share & Earn re-saving its group's rate keeps the tier's discount and gift.
			$upd_fields  = array();
			$upd_formats = array();
			$i           = 0;
			foreach ( $fields as $col => $val ) {
				if ( 'updated_at' === $col || array_key_exists( $col, $data ) ) {
					$upd_fields[ $col ] = $val;
					$upd_formats[]      = $formats[ $i ];
				}
				++$i;
			}
			$wpdb->update( $table, $upd_fields, array( 'id' => absint( $data['id'] ) ), $upd_formats, array( '%d' ) );
			return (int) $data['id'];
		}

		$fields['created_at'] = $now;
		$formats[]            = '%s';
		$wpdb->insert( $table, $fields, $formats );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete a group and unassign its affiliates.
	 *
	 * @param int $id Group id.
	 */
	public function delete( $id ) {
		global $wpdb;
		$id = absint( $id );
		$wpdb->delete( WSAM_Database::groups(), array( 'id' => $id ), array( '%d' ) );
		// Detach affiliates from the deleted group.
		$wpdb->update( WSAM_Database::affiliates(), array( 'group_id' => 0 ), array( 'group_id' => $id ), array( '%d' ), array( '%d' ) );
	}

	/* --------------------------------------------------------------------- *
	 *  Commission / limit resolution
	 * --------------------------------------------------------------------- */

	/**
	 * Supply the group's commission when no higher-priority rate resolved.
	 *
	 * @param mixed       $result     Prior resolution (array or null).
	 * @param object      $affiliate  Affiliate row.
	 * @param int         $product_id Product id.
	 * @param object|null $link       Link row.
	 * @return mixed
	 */
	public function filter_rate( $result, $affiliate, $product_id, $link ) {
		if ( is_array( $result ) ) {
			return $result;
		}
		if ( ! $affiliate || empty( $affiliate->group_id ) ) {
			return $result;
		}
		$group = $this->get( (int) $affiliate->group_id );
		if ( $group && (float) $group->commission_rate > 0 ) {
			return array(
				'type' => $group->commission_type,
				'rate' => (float) $group->commission_rate,
			);
		}
		return $result;
	}

	/**
	 * Apply a group-level link limit.
	 *
	 * @param int    $max       Global max links.
	 * @param object $affiliate Affiliate row.
	 * @return int
	 */
	public function filter_max_links( $max, $affiliate ) {
		if ( ! $affiliate || empty( $affiliate->group_id ) ) {
			return $max;
		}
		$group = $this->get( (int) $affiliate->group_id );
		if ( $group && (int) $group->max_links >= 0 ) {
			return (int) $group->max_links;
		}
		return $max;
	}

	/* --------------------------------------------------------------------- *
	 *  Customer discount (frontend)
	 * --------------------------------------------------------------------- */

	/**
	 * Tier of the affiliate who referred the current visitor, if it carries a
	 * customer discount.
	 *
	 * @return object|null Group row.
	 */
	public function current_discount_group() {
		static $cache = array();

		$tracking = WSAM_Plugin::instance()->module( 'tracking' );
		if ( ! $tracking ) {
			return null;
		}
		$affiliate = $tracking->discount_affiliate();
		if ( ! $affiliate || empty( $affiliate->group_id ) ) {
			return null;
		}
		$gid = (int) $affiliate->group_id;
		if ( ! array_key_exists( $gid, $cache ) ) {
			$group         = $this->get( $gid );
			$cache[ $gid ] = ( $group && isset( $group->customer_discount_value ) && (float) $group->customer_discount_value > 0 ) ? $group : null;
		}
		return apply_filters( 'wsam_tier_discount_group', $cache[ $gid ], $affiliate );
	}

	/**
	 * Tier-discounted unit price for a product, or null when not applicable.
	 *
	 * @param int    $product_id Product / variation id.
	 * @param object $group      Group row.
	 * @return array|null { original: float, price: float }
	 */
	private function tier_price( $product_id, $group ) {
		$base = wc_get_product( $product_id );
		if ( ! $base instanceof WC_Product ) {
			return null;
		}
		$original = (float) $base->get_price();
		if ( $original <= 0 ) {
			return null;
		}
		$value = (float) $group->customer_discount_value;
		if ( 'fixed' === $group->customer_discount_type ) {
			$new = $original - $value;
		} else {
			$new = $original - ( $original * ( min( $value, 100 ) / 100 ) );
		}
		$new = max( 0.0, round( $new, wc_get_price_decimals() ) );

		/** Filter the tier-discounted unit price. Return the original price to skip an item. */
		$new = (float) apply_filters( 'wsam_tier_discount_price', $new, $original, $product_id, $group );

		return ( $new < $original ) ? array( 'original' => $original, 'price' => $new ) : null;
	}

	/**
	 * Apply the tier discount to cart items, keeping any lower price already
	 * set by a link discount or admin rule.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public function apply_customer_discount( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}
		$group = $this->current_discount_group();
		if ( ! $group ) {
			return;
		}

		foreach ( $cart->get_cart() as $key => $cart_item ) {
			if ( empty( $cart_item['data'] ) || ! ( $cart_item['data'] instanceof WC_Product ) ) {
				continue;
			}
			$product = $cart_item['data'];
			if ( ! $this->tier_eligible( $cart_item ) ) {
				continue;
			}
			if ( ! empty( $cart_item['bundled_by'] ) ) {
				$this->apply_to_bundled_item( $product, $group );
				continue;
			}
			$tier    = $this->tier_price( (int) $product->get_id(), $group );
			if ( ! $tier ) {
				continue;
			}
			// Best price for the customer wins; repeated recalcs stay stable
			// because the tier price is always computed from the catalog price.
			if ( $tier['price'] < (float) $product->get_price() ) {
				$product->set_price( $tier['price'] );
			}
		}
	}

	/**
	 * Whether a cart item may receive the tier customer discount.
	 *
	 * Skips anything listed under Settings > Discounts > Excluded product /
	 * category IDs. Items inside a product bundle stay eligible; their discount
	 * is applied on top of the bundle price via apply_to_bundled_item().
	 *
	 * @param array $cart_item Cart item.
	 * @return bool
	 */
	private function tier_eligible( $cart_item ) {
		if ( empty( $cart_item['data'] ) || ! ( $cart_item['data'] instanceof WC_Product ) ) {
			return false;
		}
		$product    = $cart_item['data'];
		$product_id = (int) $product->get_id();
		$parent_id  = (int) $product->get_parent_id();
		$eligible   = true;

		if ( $eligible ) {
			$settings     = new WSAM_Settings();
			$excluded_ids = array_map( 'intval', (array) $settings->get( 'excluded_products', array() ) );
			$excluded_cat = array_map( 'intval', (array) $settings->get( 'excluded_categories', array() ) );
			if ( in_array( $product_id, $excluded_ids, true ) || ( $parent_id && in_array( $parent_id, $excluded_ids, true ) ) ) {
				$eligible = false;
			} elseif ( ! empty( $excluded_cat ) ) {
				$cats = wc_get_product_cat_ids( $parent_id ? $parent_id : $product_id );
				if ( array_intersect( $excluded_cat, array_map( 'intval', $cats ) ) ) {
					$eligible = false;
				}
			}
		}

		/** Filter whether a cart item gets the tier customer discount. */
		return (bool) apply_filters( 'wsam_tier_discount_eligible', $eligible, $cart_item );
	}

	/**
	 * Tier groups applied to bundled cart items this request, keyed by product object.
	 *
	 * @var array
	 */
	private $bundled_tier = array();

	/**
	 * Whether the bundled-item price filters are registered.
	 *
	 * @var bool
	 */
	private $bundled_filters_added = false;

	/**
	 * Mark an item inside a WooCommerce Product Bundle for the tier discount.
	 *
	 * Product Bundles recomputes bundled item prices through price filters
	 * (priority 99) every time the price is read, so a set_price() call would
	 * be overwritten. Instead the tier discount is applied in a later price
	 * filter (priority 100), on top of the bundle price. Because the bundle
	 * price is recomputed on every read, the discount never compounds.
	 *
	 * @param WC_Product $product Cart item product.
	 * @param object     $group   Group row.
	 */
	private function apply_to_bundled_item( $product, $group ) {
		$this->bundled_tier[ spl_object_hash( $product ) ] = $group;
		if ( ! $this->bundled_filters_added ) {
			add_filter( 'woocommerce_product_get_price', array( $this, 'filter_bundled_price' ), 100, 2 );
			add_filter( 'woocommerce_product_variation_get_price', array( $this, 'filter_bundled_price' ), 100, 2 );
			$this->bundled_filters_added = true;
		}
	}

	/**
	 * Take the tier discount off a bundled cart item's bundle price.
	 *
	 * @param mixed      $price   Price after Product Bundles' own filters.
	 * @param WC_Product $product Product.
	 * @return mixed
	 */
	public function filter_bundled_price( $price, $product ) {
		if ( '' === $price || null === $price || ! is_object( $product ) ) {
			return $price;
		}
		$key = spl_object_hash( $product );
		if ( empty( $this->bundled_tier[ $key ] ) ) {
			return $price;
		}
		$group = $this->bundled_tier[ $key ];
		$base  = (float) $price;
		if ( $base <= 0 ) {
			return $price;
		}
		$value = (float) $group->customer_discount_value;
		if ( 'fixed' === $group->customer_discount_type ) {
			$new = $base - $value;
		} else {
			$new = $base - ( $base * ( min( $value, 100 ) / 100 ) );
		}
		$new = max( 0.0, round( $new, wc_get_price_decimals() ) );
		$new = (float) apply_filters( 'wsam_tier_discount_price', $new, $base, (int) $product->get_id(), $group );
		return ( $new < $base ) ? $new : $price;
	}

	/**
	 * Whether the tier discount is what currently sets this item's price.
	 *
	 * @param array $cart_item Cart item.
	 * @return bool
	 */
	private function item_uses_tier_price( $cart_item ) {
		if ( empty( $cart_item['data'] ) || ! ( $cart_item['data'] instanceof WC_Product ) ) {
			return false;
		}
		$group = $this->current_discount_group();
		if ( ! $group ) {
			return false;
		}
		if ( ! $this->tier_eligible( $cart_item ) ) {
			return false;
		}
		if ( ! empty( $cart_item['bundled_by'] ) ) {
			$key = spl_object_hash( $cart_item['data'] );
			return ! empty( $this->bundled_tier[ $key ] );
		}
		$tier = $this->tier_price( (int) $cart_item['data']->get_id(), $group );
		return $tier && abs( (float) $cart_item['data']->get_price() - $tier['price'] ) < 0.00001;
	}

	/**
	 * Show a "Tier discount" note under discounted cart items.
	 *
	 * @param array $item_data Item data.
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public function cart_item_label( $item_data, $cart_item ) {
		if ( ! $this->item_uses_tier_price( $cart_item ) ) {
			return $item_data;
		}
		$group = $this->current_discount_group();
		$value = 'fixed' === $group->customer_discount_type
			? wp_strip_all_tags( wc_price( (float) $group->customer_discount_value ) ) . ' ' . __( 'off', 'woocommerce-smart-affiliate-manager' )
			: wc_format_decimal( (float) $group->customer_discount_value, 2, true ) . '% ' . __( 'off', 'woocommerce-smart-affiliate-manager' );

		$item_data[] = array(
			'key'     => __( 'Tier discount', 'woocommerce-smart-affiliate-manager' ),
			'value'   => $value,
			'display' => '',
		);
		return $item_data;
	}

	/**
	 * Record the tier discount on order line items.
	 *
	 * @param WC_Order_Item_Product $item          Line item.
	 * @param string                $cart_item_key Key.
	 * @param array                 $values        Cart item values.
	 * @param WC_Order              $order         Order.
	 */
	public function save_line_item_meta( $item, $cart_item_key, $values, $order ) {
		if ( ! $this->item_uses_tier_price( $values ) ) {
			return;
		}
		$group = $this->current_discount_group();
		$item->add_meta_data( '_wsam_tier_discount', $group->customer_discount_type . ':' . (float) $group->customer_discount_value, true );
		$item->add_meta_data( '_wsam_tier_id', (int) $group->id, true );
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
			__( 'Affiliate Tiers', 'woocommerce-smart-affiliate-manager' ),
			__( 'Affiliate Tiers', 'woocommerce-smart-affiliate-manager' ),
			self::CAP,
			self::MENU_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Load WooCommerce's product search box on the tiers page.
	 *
	 * @param string $hook Admin page hook suffix.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( false === strpos( (string) $hook, self::MENU_SLUG ) ) {
			return;
		}
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'woocommerce_admin_styles' );
	}

	/**
	 * Short description of a tier's free gift for the tiers table.
	 *
	 * @param object $g        Group row.
	 * @param string $currency Currency symbol.
	 * @return string Plain text.
	 */
	private function gift_summary( $g, $currency ) {
		if ( empty( $g->gift_product_id ) ) {
			return '';
		}
		$product = wc_get_product( (int) $g->gift_product_id );
		$name    = $product ? wp_strip_all_tags( $product->get_formatted_name() ) : sprintf( '#%d', (int) $g->gift_product_id );
		$text    = sprintf( '%s × %d', $name, max( 1, (int) $g->gift_qty ) );
		if ( (float) $g->gift_min_spend > 0 ) {
			/* translators: %s: minimum spend amount. */
			$text .= ' — ' . sprintf( __( 'min. spend %s', 'woocommerce-smart-affiliate-manager' ), $currency . number_format_i18n( (float) $g->gift_min_spend, 2 ) );
		}
		if ( $product && ! $product->is_in_stock() ) {
			$text .= ' — ' . __( 'OUT OF STOCK', 'woocommerce-smart-affiliate-manager' );
		}
		return $text;
	}

	/**
	 * Save (create/update) a group.
	 */
	public function handle_save() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'woocommerce-smart-affiliate-manager' ) );
		}
		check_admin_referer( self::SAVE_ACTION );

		$this->save(
			array(
				'id'              => isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0,
				'name'            => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
				'commission_type' => isset( $_POST['commission_type'] ) ? sanitize_key( wp_unslash( $_POST['commission_type'] ) ) : 'percentage',
				'commission_rate' => isset( $_POST['commission_rate'] ) ? (float) $_POST['commission_rate'] : 0,
				'max_links'       => isset( $_POST['max_links'] ) && '' !== $_POST['max_links'] ? (int) $_POST['max_links'] : -1,
				'customer_discount_type'  => isset( $_POST['customer_discount_type'] ) ? sanitize_key( wp_unslash( $_POST['customer_discount_type'] ) ) : 'percentage',
				'customer_discount_value' => isset( $_POST['customer_discount_value'] ) ? (float) $_POST['customer_discount_value'] : 0,
				'gift_product_id'         => isset( $_POST['gift_product_id'] ) ? absint( $_POST['gift_product_id'] ) : 0,
				'gift_qty'                => isset( $_POST['gift_qty'] ) ? (int) $_POST['gift_qty'] : 1,
				'gift_min_spend'          => isset( $_POST['gift_min_spend'] ) ? (float) $_POST['gift_min_spend'] : 0,
			)
		);

		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'updated' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Delete a group.
	 */
	public function handle_delete() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'woocommerce-smart-affiliate-manager' ) );
		}
		check_admin_referer( self::DELETE_ACTION );

		if ( isset( $_POST['group_id'] ) ) {
			$this->delete( absint( $_POST['group_id'] ) );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'deleted' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Bulk-assign affiliates to groups.
	 */
	public function handle_assign() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'woocommerce-smart-affiliate-manager' ) );
		}
		check_admin_referer( self::ASSIGN_ACTION );

		$assign = isset( $_POST['assign'] ) && is_array( $_POST['assign'] ) ? wp_unslash( $_POST['assign'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint'd below.
		$model  = new WSAM_Affiliate();
		foreach ( $assign as $affiliate_id => $group_id ) {
			$group_id = absint( $group_id );
			// Only assign to 0 (none) or a group that actually exists.
			if ( 0 !== $group_id && ! $this->get( $group_id ) ) {
				continue;
			}
			$model->update( absint( $affiliate_id ), array( 'group_id' => $group_id ) );
		}

		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'assigned' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Render the tiers management page.
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$groups   = $this->all();
		$currency = get_woocommerce_currency_symbol();
		$editing  = isset( $_GET['edit'] ) ? $this->get( absint( $_GET['edit'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$form     = $editing ? $editing : (object) array(
			'id'                      => 0,
			'name'                    => '',
			'commission_type'         => 'percentage',
			'commission_rate'         => 0,
			'max_links'               => -1,
			'customer_discount_type'  => 'percentage',
			'customer_discount_value' => 0,
			'gift_product_id'         => 0,
			'gift_qty'                => 1,
			'gift_min_spend'          => 0,
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Affiliate Tiers', 'woocommerce-smart-affiliate-manager' ); ?></h1>

			<?php foreach ( array( 'updated' => __( 'Tier saved.', 'woocommerce-smart-affiliate-manager' ), 'deleted' => __( 'Tier deleted.', 'woocommerce-smart-affiliate-manager' ), 'assigned' => __( 'Affiliates assigned.', 'woocommerce-smart-affiliate-manager' ) ) as $flag => $msg ) : ?>
				<?php if ( isset( $_GET[ $flag ] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
					<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $msg ); ?></p></div>
				<?php endif; ?>
			<?php endforeach; ?>

			<h2><?php esc_html_e( 'Existing tiers', 'woocommerce-smart-affiliate-manager' ); ?></h2>
			<table class="widefat striped" style="max-width:1100px">
				<thead><tr>
					<th><?php esc_html_e( 'Name', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Commission', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Max links', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Customer discount', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Free gift', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th></th>
				</tr></thead>
				<tbody>
					<?php if ( empty( $groups ) ) : ?>
						<tr><td colspan="6"><?php esc_html_e( 'No tiers yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $groups as $g ) : ?>
							<tr>
								<td><?php echo esc_html( $g->name ); ?></td>
								<td><?php echo 'fixed' === $g->commission_type ? esc_html( $currency . number_format_i18n( $g->commission_rate, 2 ) ) : esc_html( number_format_i18n( $g->commission_rate, 2 ) . '%' ); ?></td>
								<td><?php echo ( (int) $g->max_links < 0 ) ? esc_html__( 'Inherit', 'woocommerce-smart-affiliate-manager' ) : ( 0 === (int) $g->max_links ? esc_html__( 'Unlimited', 'woocommerce-smart-affiliate-manager' ) : (int) $g->max_links ); ?></td>
								<td>
									<?php
									$cd = isset( $g->customer_discount_value ) ? (float) $g->customer_discount_value : 0;
									if ( $cd <= 0 ) {
										echo '&mdash;';
									} elseif ( 'fixed' === $g->customer_discount_type ) {
										echo esc_html( $currency . number_format_i18n( $cd, 2 ) );
									} else {
										echo esc_html( number_format_i18n( $cd, 2 ) . '%' );
									}
									?>
								</td>
								<td>
									<?php
									$wsam_gift = $this->gift_summary( $g, $currency );
									echo '' !== $wsam_gift ? esc_html( $wsam_gift ) : '&mdash;';
									?>
								</td>
								<td>
									<a href="<?php echo esc_url( add_query_arg( array( 'page' => self::MENU_SLUG, 'edit' => (int) $g->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Edit', 'woocommerce-smart-affiliate-manager' ); ?></a> |
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this tier?', 'woocommerce-smart-affiliate-manager' ) ); ?>');">
										<input type="hidden" name="action" value="<?php echo esc_attr( self::DELETE_ACTION ); ?>">
										<input type="hidden" name="group_id" value="<?php echo esc_attr( $g->id ); ?>">
										<?php wp_nonce_field( self::DELETE_ACTION ); ?>
										<button class="button-link delete"><?php esc_html_e( 'Delete', 'woocommerce-smart-affiliate-manager' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<h2 id="wsam-tier-form"><?php echo $editing ? esc_html( sprintf( /* translators: %s tier name */ __( 'Edit tier: %s', 'woocommerce-smart-affiliate-manager' ), $editing->name ) ) : esc_html__( 'Add a tier', 'woocommerce-smart-affiliate-manager' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>">
				<input type="hidden" name="group_id" value="<?php echo esc_attr( (int) $form->id ); ?>">
				<?php wp_nonce_field( self::SAVE_ACTION ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Name', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td><input type="text" name="name" value="<?php echo esc_attr( $form->name ); ?>" required></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Commission type', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td>
							<select name="commission_type">
								<option value="percentage" <?php selected( 'percentage', $form->commission_type ); ?>><?php esc_html_e( 'Percentage', 'woocommerce-smart-affiliate-manager' ); ?></option>
								<option value="fixed" <?php selected( 'fixed', $form->commission_type ); ?>><?php esc_html_e( 'Fixed amount', 'woocommerce-smart-affiliate-manager' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Commission rate', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td><input type="number" step="0.01" min="0" name="commission_rate" value="<?php echo esc_attr( (float) $form->commission_rate ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Max links', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td><input type="number" step="1" name="max_links" value="<?php echo esc_attr( (int) $form->max_links ); ?>"> <p class="description"><?php esc_html_e( '-1 = inherit global, 0 = unlimited, or a specific number.', 'woocommerce-smart-affiliate-manager' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Customer discount', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td>
							<input type="number" step="0.01" min="0" name="customer_discount_value" value="<?php echo esc_attr( (float) $form->customer_discount_value ); ?>" style="width:100px">
							<select name="customer_discount_type">
								<option value="percentage" <?php selected( 'percentage', $form->customer_discount_type ); ?>><?php esc_html_e( 'Percentage (%)', 'woocommerce-smart-affiliate-manager' ); ?></option>
								<option value="fixed" <?php selected( 'fixed', $form->customer_discount_type ); ?>><?php echo esc_html( sprintf( /* translators: %s currency symbol */ __( 'Fixed per unit (%s)', 'woocommerce-smart-affiliate-manager' ), $currency ) ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Automatic discount on every cart item for customers referred by an affiliate in this tier. 0 = no discount. If a link discount or Discount Rule gives a lower price, that price is used instead — discounts never stack. Items inside a product bundle get this discount on top of the bundle price.', 'woocommerce-smart-affiliate-manager' ); ?></p>
						</td>
					</tr>
					<?php
					$wsam_gift_id      = isset( $form->gift_product_id ) ? (int) $form->gift_product_id : 0;
					$wsam_gift_product = $wsam_gift_id ? wc_get_product( $wsam_gift_id ) : null;
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Free gift product', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td>
							<select class="wc-product-search" name="gift_product_id" style="width:350px" data-placeholder="<?php esc_attr_e( 'Search for a product…', 'woocommerce-smart-affiliate-manager' ); ?>" data-action="woocommerce_json_search_products_and_variations" data-allow_clear="true">
								<?php if ( $wsam_gift_product ) : ?>
									<option value="<?php echo esc_attr( $wsam_gift_id ); ?>" selected="selected"><?php echo esc_html( wp_strip_all_tags( $wsam_gift_product->get_formatted_name() ) ); ?></option>
								<?php endif; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Added to the cart free of charge for customers referred by an affiliate in this tier. The customer cannot remove it. Stock is reduced when the order is placed (and restored if the order is cancelled or refunded). If there is not enough stock, the gift is skipped and the customer is told. Gift items never earn commission. Leave empty for no gift. For a variable product, choose a specific variation.', 'woocommerce-smart-affiliate-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Gift quantity', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td><input type="number" step="1" min="1" name="gift_qty" value="<?php echo esc_attr( max( 1, (int) ( isset( $form->gift_qty ) ? $form->gift_qty : 1 ) ) ); ?>" style="width:100px"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Gift minimum spend', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td>
							<?php echo esc_html( $currency ); ?> <input type="number" step="0.01" min="0" name="gift_min_spend" value="<?php echo esc_attr( (float) ( isset( $form->gift_min_spend ) ? $form->gift_min_spend : 0 ) ); ?>" style="width:120px">
							<p class="description"><?php esc_html_e( 'Cart subtotal (not counting the gift, before coupons) the customer must reach to get the gift. 0 = any order.', 'woocommerce-smart-affiliate-manager' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( $editing ? __( 'Update tier', 'woocommerce-smart-affiliate-manager' ) : __( 'Save tier', 'woocommerce-smart-affiliate-manager' ) ); ?>
				<?php if ( $editing ) : ?>
					<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => self::MENU_SLUG ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Cancel', 'woocommerce-smart-affiliate-manager' ); ?></a>
				<?php endif; ?>
			</form>

			<?php if ( ! empty( $groups ) ) : ?>
				<hr>
				<h2><?php esc_html_e( 'Assign affiliates to tiers', 'woocommerce-smart-affiliate-manager' ); ?></h2>
				<?php
				$affiliates = ( new WSAM_Affiliate() )->query( array( 'per_page' => 200 ) );
				?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ASSIGN_ACTION ); ?>">
					<?php wp_nonce_field( self::ASSIGN_ACTION ); ?>
					<table class="widefat striped" style="max-width:820px">
						<thead><tr>
							<th><?php esc_html_e( 'Affiliate', 'woocommerce-smart-affiliate-manager' ); ?></th>
							<th><?php esc_html_e( 'Code', 'woocommerce-smart-affiliate-manager' ); ?></th>
							<th><?php esc_html_e( 'Tier', 'woocommerce-smart-affiliate-manager' ); ?></th>
						</tr></thead>
						<tbody>
							<?php foreach ( $affiliates as $a ) : ?>
								<?php
								$wsam_user = $a->user_id ? get_userdata( (int) $a->user_id ) : false;
								?>
								<tr>
									<td>
										<?php if ( $wsam_user ) : ?>
											<strong><?php echo esc_html( $wsam_user->display_name ? $wsam_user->display_name : $wsam_user->user_login ); ?></strong>
											<br><small><?php echo esc_html( $wsam_user->user_email ); ?></small>
										<?php else : ?>
											<strong>&mdash;</strong>
										<?php endif; ?>
									</td>
									<td><code><?php echo esc_html( $a->affiliate_code ); ?></code></td>
									<td>
										<select name="assign[<?php echo esc_attr( $a->id ); ?>]">
											<option value="0"><?php esc_html_e( '— None —', 'woocommerce-smart-affiliate-manager' ); ?></option>
											<?php foreach ( $groups as $g ) : ?>
												<option value="<?php echo esc_attr( $g->id ); ?>" <?php selected( (int) $a->group_id, (int) $g->id ); ?>><?php echo esc_html( $g->name ); ?></option>
											<?php endforeach; ?>
										</select>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<?php submit_button( __( 'Save assignments', 'woocommerce-smart-affiliate-manager' ) ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
