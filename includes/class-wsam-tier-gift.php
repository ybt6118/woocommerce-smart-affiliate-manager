<?php
/**
 * Tier free gift.
 *
 * Since 1.8.0 a tier can carry a free gift; since 1.12.0 it can carry several
 * (each a product with a quantity). They are added to the cart at no charge for
 * customers referred by an affiliate in that tier, once the cart reaches the
 * tier's minimum spend.
 *
 * The gift is a normal order line priced at 0, so WooCommerce reduces (and on
 * cancel/refund restores) its stock exactly as for any other product. Gift
 * lines never earn commission. If there is not enough stock that gift is
 * skipped and the customer sees a notice. The gift cannot be removed or have
 * its quantity changed by the customer.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Tier_Gift
 */
class WSAM_Tier_Gift {

	/** Cart item data key marking a gift line (value = tier id). */
	const ITEM_KEY = 'wsam_tier_gift';

	/** Hidden order line item meta marking a gift line (value = tier id). */
	const ORDER_META = '_wsam_tier_gift';

	/**
	 * Re-entrancy guard for cart syncing.
	 *
	 * @var bool
	 */
	private $syncing = false;

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'zero_gift_price' ), 999, 1 );
		add_action( 'woocommerce_after_calculate_totals', array( $this, 'sync_gift' ), 20, 1 );

		// Lock the gift line.
		add_filter( 'woocommerce_cart_item_remove_link', array( $this, 'remove_link' ), 20, 2 );
		add_filter( 'woocommerce_cart_item_quantity', array( $this, 'quantity_html' ), 20, 3 );
		add_filter( 'woocommerce_store_api_product_quantity_editable', array( $this, 'store_api_editable' ), 20, 3 );

		// Presentation.
		add_filter( 'woocommerce_cart_item_price', array( $this, 'price_html' ), 20, 3 );
		add_filter( 'woocommerce_cart_item_subtotal', array( $this, 'price_html' ), 20, 3 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'item_label' ), 25, 2 );

		// Order line meta.
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'save_line_item_meta' ), 25, 4 );
	}

	/**
	 * Whether a cart item is a tier gift.
	 *
	 * @param array $cart_item Cart item.
	 * @return bool
	 */
	public static function is_gift_item( $cart_item ) {
		return is_array( $cart_item ) && ! empty( $cart_item[ self::ITEM_KEY ] );
	}

	/**
	 * Tier (with a gift configured) of the affiliate who referred the visitor.
	 *
	 * @return object|null Group row.
	 */
	public function current_gift_group() {
		$tracking = WSAM_Plugin::instance()->module( 'tracking' );
		if ( ! $tracking ) {
			return null;
		}
		$affiliate = $tracking->discount_affiliate();
		if ( ! $affiliate || empty( $affiliate->group_id ) ) {
			return null;
		}
		$group = ( new WSAM_Affiliate_Groups() )->get( (int) $affiliate->group_id );
		if ( ! $group || ! WSAM_Affiliate_Groups::get_gifts( $group ) ) {
			$group = null;
		}
		/**
		 * Filter the tier whose free gift applies to the current visitor.
		 *
		 * @param object|null $group     Group row or null.
		 * @param object      $affiliate Referring affiliate.
		 */
		return apply_filters( 'wsam_tier_gift_group', $group, $affiliate );
	}

	/**
	 * Set gift lines to a price of 0. Runs last so no other discount changes it.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public function zero_gift_price( $cart ) {
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}
		foreach ( $cart->get_cart() as $cart_item ) {
			if ( self::is_gift_item( $cart_item ) && ! empty( $cart_item['data'] ) && $cart_item['data'] instanceof WC_Product ) {
				$cart_item['data']->set_price( 0 );
			}
		}
	}

	/**
	 * Add, adjust or remove the gift line so the cart matches the rules.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public function sync_gift( $cart ) {
		if ( $this->syncing || ! $cart instanceof WC_Cart ) {
			return;
		}
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		$this->syncing = true;

		$group      = $this->current_gift_group();
		$gift_lines = array();
		$paid_total = 0.0;
		$incl_tax   = $cart->display_prices_including_tax();

		foreach ( $cart->get_cart() as $key => $cart_item ) {
			if ( self::is_gift_item( $cart_item ) ) {
				$gift_lines[ $key ] = $cart_item;
				continue;
			}
			$paid_total += (float) ( isset( $cart_item['line_subtotal'] ) ? $cart_item['line_subtotal'] : 0 );
			if ( $incl_tax ) {
				$paid_total += (float) ( isset( $cart_item['line_subtotal_tax'] ) ? $cart_item['line_subtotal_tax'] : 0 );
			}
		}

		// Gifts that should be in the cart: product id => array( product, qty ).
		$want = array();
		if ( $group && $paid_total > 0 ) {
			$min = (float) ( isset( $group->gift_min_spend ) ? $group->gift_min_spend : 0 );
			if ( ( $paid_total + 0.00001 ) >= $min ) {
				foreach ( WSAM_Affiliate_Groups::get_gifts( $group ) as $gift ) {
					$product = wc_get_product( (int) $gift['product_id'] );
					if ( ! $product instanceof WC_Product || ! $product->exists() ) {
						continue;
					}
					$qty = max( 1, (int) $gift['qty'] );
					if ( $this->has_stock_for_gift( $cart, $product, $qty ) ) {
						$want[ (int) $product->get_id() ] = array(
							'product' => $product,
							'qty'     => $qty,
						);
					} else {
						$this->notice(
							sprintf(
								/* translators: %s: gift product name. */
								__( 'Sorry, your free gift (%s) is out of stock, so it could not be added to this order.', 'woocommerce-smart-affiliate-manager' ),
								$product->get_name()
							)
						);
					}
				}
			}
		}

		$changed = false;
		$kept    = array();

		foreach ( $gift_lines as $key => $cart_item ) {
			$line_id = ! empty( $cart_item['variation_id'] ) ? (int) $cart_item['variation_id'] : (int) $cart_item['product_id'];
			$keep    = $group && isset( $want[ $line_id ] ) && ! isset( $kept[ $line_id ] ) && (int) $cart_item[ self::ITEM_KEY ] === (int) $group->id;
			if ( ! $keep ) {
				$cart->remove_cart_item( $key );
				$changed = true;
				continue;
			}
			$kept[ $line_id ] = true;
			if ( (int) $cart_item['quantity'] !== $want[ $line_id ]['qty'] ) {
				$cart->set_quantity( $key, $want[ $line_id ]['qty'], false );
				$changed = true;
			}
		}

		foreach ( $want as $line_id => $w ) {
			if ( ! isset( $kept[ $line_id ] ) && $this->add_gift( $cart, $w['product'], $w['qty'], (int) $group->id ) ) {
				$changed = true;
			}
		}

		if ( $changed ) {
			$cart->calculate_totals();
		}

		$this->syncing = false;
	}

	/**
	 * Whether there is enough stock for the gift on top of any paid units of
	 * the same product already in the cart.
	 *
	 * @param WC_Cart    $cart    Cart.
	 * @param WC_Product $product Gift product.
	 * @param int        $qty     Gift quantity.
	 * @return bool
	 */
	private function has_stock_for_gift( $cart, $product, $qty ) {
		if ( ! $product->is_in_stock() ) {
			return false;
		}
		if ( ! $product->managing_stock() || $product->backorders_allowed() ) {
			return true;
		}
		$pid        = (int) $product->get_id();
		$stock_id   = (int) $product->get_stock_managed_by_id();
		$paid_units = 0;
		foreach ( $cart->get_cart() as $cart_item ) {
			if ( self::is_gift_item( $cart_item ) || empty( $cart_item['data'] ) || ! $cart_item['data'] instanceof WC_Product ) {
				continue;
			}
			if ( (int) $cart_item['data']->get_stock_managed_by_id() === $stock_id || (int) $cart_item['data']->get_id() === $pid ) {
				$paid_units += (int) $cart_item['quantity'];
			}
		}
		return (int) $product->get_stock_quantity() >= ( $paid_units + $qty );
	}

	/**
	 * Add the gift line to the cart.
	 *
	 * @param WC_Cart    $cart     Cart.
	 * @param WC_Product $product  Gift product.
	 * @param int        $qty      Quantity.
	 * @param int        $group_id Tier id.
	 * @return bool
	 */
	private function add_gift( $cart, $product, $qty, $group_id ) {
		$gift_id = (int) $product->get_id();

		// A gift-only product may have no price; allow it to be added anyway.
		$allow = function ( $purchasable, $p ) use ( $gift_id ) {
			return ( $p instanceof WC_Product && (int) $p->get_id() === $gift_id ) ? true : $purchasable;
		};
		add_filter( 'woocommerce_is_purchasable', $allow, 999, 2 );
		add_filter( 'woocommerce_variation_is_purchasable', $allow, 999, 2 );

		try {
			if ( $product->is_type( 'variation' ) ) {
				$key = $cart->add_to_cart( $product->get_parent_id(), $qty, $gift_id, $product->get_variation_attributes(), array( self::ITEM_KEY => $group_id ) );
			} else {
				$key = $cart->add_to_cart( $gift_id, $qty, 0, array(), array( self::ITEM_KEY => $group_id ) );
			}
		} catch ( Exception $e ) {
			$key = false;
		}

		remove_filter( 'woocommerce_is_purchasable', $allow, 999 );
		remove_filter( 'woocommerce_variation_is_purchasable', $allow, 999 );

		return (bool) $key;
	}

	/**
	 * Add a one-off notice for the shopper (not duplicated across recalcs).
	 *
	 * @param string $message Message.
	 */
	private function notice( $message ) {
		if ( ! function_exists( 'wc_add_notice' ) || ! function_exists( 'wc_has_notice' ) || ! WC()->session ) {
			return;
		}
		if ( ! wc_has_notice( $message, 'notice' ) ) {
			wc_add_notice( $message, 'notice' );
		}
	}

	/* --------------------------------------------------------------------- *
	 *  Lock + presentation
	 * --------------------------------------------------------------------- */

	/**
	 * Hide the remove link on gift lines.
	 *
	 * @param string $link          Remove link HTML.
	 * @param string $cart_item_key Key.
	 * @return string
	 */
	public function remove_link( $link, $cart_item_key ) {
		if ( function_exists( 'WC' ) && WC()->cart && self::is_gift_item( WC()->cart->get_cart_item( $cart_item_key ) ) ) {
			return '';
		}
		return $link;
	}

	/**
	 * Show the gift quantity as plain text instead of an input.
	 *
	 * @param string $html          Quantity HTML.
	 * @param string $cart_item_key Key.
	 * @param array  $cart_item     Cart item.
	 * @return string
	 */
	public function quantity_html( $html, $cart_item_key, $cart_item = array() ) {
		if ( ! self::is_gift_item( $cart_item ) ) {
			return $html;
		}
		return sprintf(
			'%1$d <input type="hidden" name="cart[%2$s][qty]" value="%1$d" />',
			(int) $cart_item['quantity'],
			esc_attr( $cart_item_key )
		);
	}

	/**
	 * Block-based cart: gift quantity is not editable.
	 *
	 * @param bool       $editable  Editable.
	 * @param WC_Product $product   Product.
	 * @param array      $cart_item Cart item.
	 * @return bool
	 */
	public function store_api_editable( $editable, $product = null, $cart_item = array() ) {
		return self::is_gift_item( $cart_item ) ? false : $editable;
	}

	/**
	 * Show "Free" as the price of gift lines.
	 *
	 * @param string $html          Price HTML.
	 * @param array  $cart_item     Cart item.
	 * @param string $cart_item_key Key.
	 * @return string
	 */
	public function price_html( $html, $cart_item, $cart_item_key = '' ) {
		if ( ! self::is_gift_item( $cart_item ) ) {
			return $html;
		}
		return '<span class="wsam-free-gift">' . esc_html__( 'Free', 'woocommerce-smart-affiliate-manager' ) . '</span>';
	}

	/**
	 * Label gift lines in the cart.
	 *
	 * @param array $item_data Item data.
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public function item_label( $item_data, $cart_item ) {
		if ( self::is_gift_item( $cart_item ) ) {
			$item_data[] = array(
				'key'     => __( 'Free gift', 'woocommerce-smart-affiliate-manager' ),
				'value'   => __( 'Yes', 'woocommerce-smart-affiliate-manager' ),
				'display' => '',
			);
		}
		return $item_data;
	}

	/**
	 * Mark gift lines on the order.
	 *
	 * @param WC_Order_Item_Product $item          Line item.
	 * @param string                $cart_item_key Key.
	 * @param array                 $values        Cart item values.
	 * @param WC_Order              $order         Order.
	 */
	public function save_line_item_meta( $item, $cart_item_key, $values, $order ) {
		if ( ! self::is_gift_item( $values ) ) {
			return;
		}
		$item->add_meta_data( self::ORDER_META, (int) $values[ self::ITEM_KEY ], true );
		$item->add_meta_data( __( 'Free gift', 'woocommerce-smart-affiliate-manager' ), __( 'Yes', 'woocommerce-smart-affiliate-manager' ), true );
	}
}
