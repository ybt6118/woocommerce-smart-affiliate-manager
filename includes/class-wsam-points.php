<?php
/**
 * Share & Earn points.
 *
 * When Settings > Share & Earn > "Reward sharers with" is set to Points, a
 * sharer's reward is worked out in points from rules the admin keys in at
 * three levels, most specific first:
 *
 *   1. Single product   (Product data > General > "Share & Earn points")
 *   2. Product category (Products > Categories > edit a category)
 *   3. Store-wide       (Settings > Share & Earn)
 *
 * Each rule is either a fixed number of points per unit sold, or a
 * percentage of the item price given back as points. A product or category
 * can also be set to "No points" to exclude it.
 *
 * Points ride on the existing store-credit ledger: the ledger keeps the
 * money value (points / points-per-currency-unit) so holds, expiry, refunds
 * and checkout redemption all keep working unchanged, and every place a
 * customer sees their balance shows it as points.
 *
 * @package WooCommerce_Smart_Affiliate_Manager
 * @since   1.9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Points
 */
class WSAM_Points {

	const PRODUCT_TYPE_META = '_wsam_se_points_type';
	const PRODUCT_VALUE_META = '_wsam_se_points_value';
	const TERM_TYPE_META    = '_wsam_se_points_type';
	const TERM_VALUE_META   = '_wsam_se_points_value';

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
		add_filter( 'wsam_line_item_commission', array( $this, 'filter_line_commission' ), 10, 7 );

		if ( is_admin() ) {
			add_action( 'woocommerce_product_options_general_product_data', array( $this, 'product_fields' ), 20 );
			add_action( 'woocommerce_process_product_meta', array( $this, 'save_product_fields' ) );
			add_action( 'product_cat_add_form_fields', array( $this, 'category_add_fields' ), 20 );
			add_action( 'product_cat_edit_form_fields', array( $this, 'category_edit_fields' ), 20 );
			add_action( 'created_product_cat', array( $this, 'save_category_fields' ) );
			add_action( 'edited_product_cat', array( $this, 'save_category_fields' ) );
		}
	}

	/* --------------------------------------------------------------------- *
	 *  Configuration + conversion
	 * --------------------------------------------------------------------- */

	/**
	 * Whether sharers are rewarded in points.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return in_array( ( new WSAM_Settings() )->get( 'share_earn_reward', 'store_credit' ), array( 'points', 'loyalty', 'yith' ), true );
	}

	/**
	 * Whether Share & Earn points go to the Smart Loyalty balance (e.g. Z-Coins).
	 * Needs the Smart Loyalty plugin; while it is inactive, points stay on this plugin's own balance.
	 *
	 * @return bool
	 */
	public static function loyalty() {
		return self::loyalty_selected() && self::loyalty_available();
	}

	/**
	 * Whether "Smart Loyalty points" is the chosen reward.
	 *
	 * @return bool
	 */
	public static function loyalty_selected() {
		return 'loyalty' === ( new WSAM_Settings() )->get( 'share_earn_reward', 'store_credit' );
	}

	/**
	 * Whether "YITH Points and Rewards" is the chosen reward.
	 *
	 * @return bool
	 */
	public static function yith_selected() {
		return 'yith' === ( new WSAM_Settings() )->get( 'share_earn_reward', 'store_credit' );
	}

	/**
	 * Whether YITH Points and Rewards is active.
	 *
	 * @return bool
	 */
	public static function yith_available() {
		return WSAM_Yith::available();
	}

	/**
	 * Whether Share & Earn points are being paid into YITH right now.
	 *
	 * @return bool
	 */
	public static function yith() {
		return self::yith_selected() && self::yith_available();
	}

	/**
	 * Whether points are handed to another plugin's balance (YITH or Smart Loyalty).
	 *
	 * @return bool
	 */
	public static function external() {
		return self::yith() || self::loyalty();
	}

	/**
	 * Customers should not see Share & Earn points: with YITH selected they only
	 * see the combined YITH balance, in YITH's own checkout redeem box.
	 *
	 * @return bool
	 */
	public static function hide_customer_points() {
		return self::yith_selected();
	}

	/**
	 * Name of the plugin balance rewards are moved to.
	 *
	 * @return string
	 */
	public static function destination_name() {
		return self::yith_selected() ? __( 'YITH points', 'woocommerce-smart-affiliate-manager' ) : __( 'Smart Loyalty', 'woocommerce-smart-affiliate-manager' );
	}

	/**
	 * Whether the Smart Loyalty plugin is active.
	 *
	 * @return bool
	 */
	public static function loyalty_available() {
		return class_exists( 'SLY_Points' ) && method_exists( 'SLY_Points', 'add' );
	}

	/**
	 * Smart Loyalty's points name, e.g. "Z-Coins".
	 *
	 * @return string
	 */
	public static function loyalty_label() {
		return self::loyalty_available() ? (string) SLY_Points::label() : __( 'points', 'woocommerce-smart-affiliate-manager' );
	}

	/**
	 * Points worth one unit of store currency (e.g. 100 points = RM1).
	 *
	 * Capped so one point is never worth less than the smallest coin
	 * (RM0.01 for a 2-decimal currency), which keeps every balance exact.
	 *
	 * @return int
	 */
	public static function per_currency() {
		$max = (int) pow( 10, max( 0, (int) wc_get_price_decimals() ) );
		$ppc = (int) ( new WSAM_Settings() )->get( 'points_per_currency', 100 );
		if ( self::loyalty() && class_exists( 'SLY_Settings' ) ) {
			// Use Smart Loyalty's redeem rate, so a point is worth the same in both plugins.
			$ppc = (int) round( (float) SLY_Settings::get( 'redeem_rate' ) );
		}
		return max( 1, min( $max, $ppc ) );
	}

	/**
	 * Money value → whole points.
	 *
	 * @param float $amount Money amount.
	 * @return int
	 */
	public static function to_points( $amount ) {
		return (int) round( (float) $amount * self::per_currency() );
	}

	/**
	 * Points → money value.
	 *
	 * @param float $points Points.
	 * @return float
	 */
	public static function to_money( $points ) {
		return round( (float) $points / self::per_currency(), 4 );
	}

	/**
	 * Plural/singular label, e.g. "1 point", "250 points".
	 *
	 * @param int $points Points.
	 * @return string
	 */
	public static function points_text( $points ) {
		$points = (int) $points;
		if ( self::loyalty() ) {
			return number_format_i18n( $points ) . ' ' . self::loyalty_label();
		}
		return sprintf(
			/* translators: %s: number of points. */
			_n( '%s point', '%s points', abs( $points ), 'woocommerce-smart-affiliate-manager' ),
			number_format_i18n( $points )
		);
	}

	/**
	 * Format a credit amount for display. In points mode this reads e.g.
	 * "1,250 points (RM12.50)"; otherwise it is a normal wc_price().
	 *
	 * @param float $amount     Money amount from the ledger.
	 * @param bool  $show_value Append the money value in brackets.
	 * @return string HTML.
	 */
	public static function price( $amount, $show_value = true ) {
		if ( ! self::enabled() ) {
			return wc_price( (float) $amount );
		}
		$out = esc_html( self::points_text( self::to_points( $amount ) ) );
		if ( $show_value ) {
			$out .= ' <small class="wsam-points-value">(' . wc_price( (float) $amount ) . ')</small>';
		}
		return '<span class="wsam-points">' . $out . '</span>';
	}

	/**
	 * Plain-text version of price(), for order notes, emails and messages.
	 *
	 * @param float $amount     Money amount.
	 * @param bool  $show_value Append the money value.
	 * @return string
	 */
	public static function plain( $amount, $show_value = true ) {
		$html = self::price( $amount, $show_value );
		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, get_bloginfo( 'charset' ) ) );
	}

	/* --------------------------------------------------------------------- *
	 *  Rules
	 * --------------------------------------------------------------------- */

	/**
	 * Allowed rule types.
	 *
	 * @param bool $with_inherit Include the "use the next level" choice.
	 * @return array
	 */
	public static function types( $with_inherit = true ) {
		$types = array();
		if ( $with_inherit ) {
			$types[''] = __( 'Use category / store-wide rule', 'woocommerce-smart-affiliate-manager' );
		}
		$types['fixed']      = __( 'Fixed points per item sold', 'woocommerce-smart-affiliate-manager' );
		$types['percentage'] = __( '% of item price as points', 'woocommerce-smart-affiliate-manager' );
		$types['none']       = __( 'No points', 'woocommerce-smart-affiliate-manager' );
		return $types;
	}

	/**
	 * Resolve the points rule for a product: product > category > store-wide.
	 *
	 * @param int $product_id Product id (parent id for variations).
	 * @return array { type: fixed|percentage|none, value: float, source: product|category|store, source_name: string }
	 */
	public function resolve_rule( $product_id ) {
		$product_id = absint( $product_id );

		// 1. Single product.
		if ( $product_id ) {
			$type = (string) get_post_meta( $product_id, self::PRODUCT_TYPE_META, true );
			if ( isset( self::types( false )[ $type ] ) ) {
				return array(
					'type'        => $type,
					'value'       => (float) get_post_meta( $product_id, self::PRODUCT_VALUE_META, true ),
					'source'      => 'product',
					'source_name' => get_the_title( $product_id ),
				);
			}

			// 2. Category. Deepest category first, so a sub-category's rule
			// beats its parent's; ties go to the higher reward.
			$best = null;
			$terms = wc_get_product_term_ids( $product_id, 'product_cat' );
			foreach ( (array) $terms as $term_id ) {
				$found = $this->category_rule( (int) $term_id );
				if ( ! $found ) {
					continue;
				}
				if ( ! $best
					|| $found['depth'] > $best['depth']
					|| ( $found['depth'] === $best['depth'] && $this->rank( $found ) > $this->rank( $best ) ) ) {
					$best = $found;
				}
			}
			if ( $best ) {
				unset( $best['depth'] );
				return $best;
			}
		}

		// 3. Store-wide.
		$type = (string) $this->settings->get( 'points_store_type', 'percentage' );
		return array(
			'type'        => isset( self::types( false )[ $type ] ) ? $type : 'percentage',
			'value'       => (float) $this->settings->get( 'points_store_value', 5 ),
			'source'      => 'store',
			'source_name' => __( 'Store-wide', 'woocommerce-smart-affiliate-manager' ),
		);
	}

	/**
	 * Rule set on a category, or inherited from its nearest parent.
	 *
	 * @param int $term_id Term id.
	 * @return array|null
	 */
	private function category_rule( $term_id ) {
		$chain = array_merge( array( $term_id ), get_ancestors( $term_id, 'product_cat', 'taxonomy' ) );
		$depth = count( $chain );
		foreach ( $chain as $i => $id ) {
			$type = (string) get_term_meta( $id, self::TERM_TYPE_META, true );
			if ( isset( self::types( false )[ $type ] ) ) {
				$term = get_term( $id, 'product_cat' );
				return array(
					'type'        => $type,
					'value'       => (float) get_term_meta( $id, self::TERM_VALUE_META, true ),
					'source'      => 'category',
					'source_name' => ( $term && ! is_wp_error( $term ) ) ? $term->name : '',
					'depth'       => $depth - $i,
				);
			}
		}
		return null;
	}

	/**
	 * Rough ordering of two category rules (used only to break ties).
	 *
	 * @param array $rule Rule.
	 * @return float
	 */
	private function rank( $rule ) {
		if ( 'none' === $rule['type'] ) {
			return -1;
		}
		return 'fixed' === $rule['type'] ? (float) $rule['value'] * 1000 : (float) $rule['value'];
	}

	/**
	 * Points a rule gives for a line.
	 *
	 * @param array $rule Rule.
	 * @param float $base Line amount the reward is based on (money).
	 * @param int   $qty  Quantity.
	 * @return int
	 */
	public function points_for( $rule, $base, $qty ) {
		$value = max( 0, (float) $rule['value'] );
		if ( 'none' === $rule['type'] || $value <= 0 ) {
			return 0;
		}
		if ( 'fixed' === $rule['type'] ) {
			return (int) floor( $value * max( 1, (int) $qty ) );
		}
		return (int) floor( (float) $base * ( $value / 100 ) * self::per_currency() + 1e-6 );
	}

	/**
	 * Whether points apply to this affiliate (a store-credit sharer still on
	 * the sharer rate — a hand-typed rate or a promotion out of the sharer
	 * group still wins, just as it does for the cash commission).
	 *
	 * @param object $affiliate Affiliate row.
	 * @return bool
	 */
	public function applies_to( $affiliate ) {
		if ( ! $affiliate || ! self::enabled() ) {
			return false;
		}
		if ( ! ( new WSAM_Credit() )->is_credit_affiliate( $affiliate ) ) {
			return false;
		}
		if ( ! empty( $affiliate->commission_type ) && (float) $affiliate->commission_rate > 0 ) {
			return false;
		}
		$group_id = (int) $this->settings->get( 'share_earn_group_id', 0 );
		if ( ! empty( $affiliate->group_id ) && $group_id > 0 && (int) $affiliate->group_id !== $group_id ) {
			return false;
		}
		return true;
	}

	/**
	 * Replace a sharer's per-line commission with the points rule.
	 *
	 * @param float                 $amount     Commission worked out the usual way.
	 * @param WC_Order_Item_Product $item       Line item.
	 * @param WC_Order              $order      Order.
	 * @param object                $affiliate  Affiliate row.
	 * @param object|null           $link       Link row.
	 * @param float                 $base       Commissionable line amount.
	 * @param int                   $product_id Parent product id.
	 * @return float
	 */
	public function filter_line_commission( $amount, $item, $order, $affiliate, $link, $base, $product_id ) {
		if ( ! $this->applies_to( $affiliate ) ) {
			return $amount;
		}
		$rule   = $this->resolve_rule( $product_id );
		$points = $this->points_for( $rule, $base, $item->get_quantity() );

		// Keep a record on the line so admins can see where the points came from.
		if ( $item instanceof WC_Order_Item_Product ) {
			$item->update_meta_data( '_wsam_se_points', $points );
			$item->update_meta_data( '_wsam_se_points_rule', $rule['source'] );
			$item->save_meta_data();
		}

		return self::to_money( $points );
	}

	/**
	 * Short text a customer sees for a product, e.g. "50 points for every
	 * one your friends buy" or "5% back as points".
	 *
	 * @param int $product_id Product id (0 = store-wide rule).
	 * @return string Empty when the product earns nothing.
	 */
	public function earn_text( $product_id = 0 ) {
		$rule = $this->resolve_rule( $product_id );
		if ( 'none' === $rule['type'] || (float) $rule['value'] <= 0 ) {
			return '';
		}
		if ( 'fixed' === $rule['type'] ) {
			return sprintf(
				/* translators: %s: e.g. "50 points". */
				__( '%s for every one your friends buy', 'woocommerce-smart-affiliate-manager' ),
				self::points_text( (int) $rule['value'] )
			);
		}
		$pct = rtrim( rtrim( number_format( (float) $rule['value'], 2, '.', '' ), '0' ), '.' );
		if ( $product_id && ( $product = wc_get_product( $product_id ) ) && (float) $product->get_price() > 0 ) {
			$pts = $this->points_for( $rule, (float) wc_get_price_to_display( $product ), 1 );
			if ( $pts > 0 ) {
				return sprintf(
					/* translators: 1: percentage, 2: e.g. "about 25 points". */
					__( '%1$s%% of the price back as points (about %2$s per item)', 'woocommerce-smart-affiliate-manager' ),
					$pct,
					self::points_text( $pts )
				);
			}
		}
		/* translators: %s: percentage. */
		return sprintf( __( '%s%% of every purchase back as points', 'woocommerce-smart-affiliate-manager' ), $pct );
	}

	/**
	 * Intro sentence for the share box in points mode.
	 *
	 * @param int $product_id Product id.
	 * @return string
	 */
	public function intro( $product_id = 0 ) {
		$earn = $this->earn_text( $product_id );
		if ( '' === $earn ) {
			return __( 'Share this product with friends. This item does not earn points, but other products in the store do.', 'woocommerce-smart-affiliate-manager' );
		}
		$ppc = self::per_currency();
		return sprintf(
			/* translators: 1: e.g. "50 points for every one your friends buy", 2: e.g. "100 points", 3: money e.g. RM1.00. */
			__( 'Share with friends and earn %1$s when they buy through your link. %2$s = %3$s off your next order.', 'woocommerce-smart-affiliate-manager' ),
			$earn,
			self::points_text( $ppc ),
			wsam_share_plain_price( 1 )
		);
	}

	/* --------------------------------------------------------------------- *
	 *  Admin fields
	 * --------------------------------------------------------------------- */

	/**
	 * Fields on Product data > General.
	 */
	public function product_fields() {
		echo '<div class="options_group wsam-se-points-fields">';
		woocommerce_wp_select(
			array(
				'id'          => self::PRODUCT_TYPE_META,
				'label'       => __( 'Share &amp; Earn points', 'woocommerce-smart-affiliate-manager' ),
				'options'     => self::types( true ),
				'desc_tip'    => true,
				'description' => __( 'Points the customer who shared this product earns when a friend buys it. Overrides the category and store-wide rules. Used only when Share & Earn rewards are set to Points.', 'woocommerce-smart-affiliate-manager' ),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'                => self::PRODUCT_VALUE_META,
				'label'             => __( 'Points / %', 'woocommerce-smart-affiliate-manager' ),
				'desc_tip'          => true,
				'description'       => __( 'Fixed: points per item sold (e.g. 50). Percentage: % of the item price given as points (e.g. 5).', 'woocommerce-smart-affiliate-manager' ),
				'type'              => 'number',
				'custom_attributes' => array( 'step' => '0.01', 'min' => '0' ),
			)
		);
		echo '</div>';
	}

	/**
	 * Save product fields.
	 *
	 * @param int $post_id Product id.
	 */
	public function save_product_fields( $post_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce product save nonce.
		if ( ! isset( $_POST[ self::PRODUCT_TYPE_META ] ) ) {
			return;
		}
		$type  = sanitize_key( wp_unslash( $_POST[ self::PRODUCT_TYPE_META ] ) );
		$value = isset( $_POST[ self::PRODUCT_VALUE_META ] ) ? wc_clean( wp_unslash( $_POST[ self::PRODUCT_VALUE_META ] ) ) : '';
		// phpcs:enable
		$type = isset( self::types( false )[ $type ] ) ? $type : '';
		update_post_meta( $post_id, self::PRODUCT_TYPE_META, $type );
		update_post_meta( $post_id, self::PRODUCT_VALUE_META, '' === $value ? '' : max( 0, (float) $value ) );
	}

	/**
	 * Select options HTML.
	 *
	 * @param string $current Current value.
	 * @return string
	 */
	private function type_options( $current ) {
		$html = '';
		foreach ( self::types( true ) as $key => $label ) {
			if ( '' === $key ) {
				$label = __( 'Use parent category / store-wide rule', 'woocommerce-smart-affiliate-manager' );
			}
			$html .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $current, $key, false ), esc_html( $label ) );
		}
		return $html;
	}

	/**
	 * Fields on Products > Categories > Add new.
	 */
	public function category_add_fields() {
		?>
		<div class="form-field">
			<label for="wsam_se_points_type"><?php esc_html_e( 'Share & Earn points', 'woocommerce-smart-affiliate-manager' ); ?></label>
			<select name="<?php echo esc_attr( self::TERM_TYPE_META ); ?>" id="wsam_se_points_type"><?php echo $this->type_options( '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in type_options(). ?></select>
		</div>
		<div class="form-field">
			<label for="wsam_se_points_value"><?php esc_html_e( 'Points / %', 'woocommerce-smart-affiliate-manager' ); ?></label>
			<input type="number" step="0.01" min="0" name="<?php echo esc_attr( self::TERM_VALUE_META ); ?>" id="wsam_se_points_value" value="" />
			<p><?php esc_html_e( 'Points a sharer earns for products in this category. Fixed = points per item sold; Percentage = % of the item price as points. A product\'s own setting overrides this.', 'woocommerce-smart-affiliate-manager' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Fields on Products > Categories > Edit.
	 *
	 * @param WP_Term $term Term.
	 */
	public function category_edit_fields( $term ) {
		$type  = (string) get_term_meta( $term->term_id, self::TERM_TYPE_META, true );
		$value = get_term_meta( $term->term_id, self::TERM_VALUE_META, true );
		?>
		<tr class="form-field">
			<th><label for="wsam_se_points_type"><?php esc_html_e( 'Share & Earn points', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
			<td>
				<select name="<?php echo esc_attr( self::TERM_TYPE_META ); ?>" id="wsam_se_points_type"><?php echo $this->type_options( $type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in type_options(). ?></select>
			</td>
		</tr>
		<tr class="form-field">
			<th><label for="wsam_se_points_value"><?php esc_html_e( 'Points / %', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
			<td>
				<input type="number" step="0.01" min="0" name="<?php echo esc_attr( self::TERM_VALUE_META ); ?>" id="wsam_se_points_value" value="<?php echo esc_attr( $value ); ?>" />
				<p class="description"><?php esc_html_e( 'Points a sharer earns for products in this category (and its sub-categories, unless they have their own rule). Fixed = points per item sold; Percentage = % of the item price as points. A product\'s own setting overrides this.', 'woocommerce-smart-affiliate-manager' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Save category fields.
	 *
	 * @param int $term_id Term id.
	 */
	public function save_category_fields( $term_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WordPress term nonce.
		if ( ! isset( $_POST[ self::TERM_TYPE_META ] ) ) {
			return;
		}
		$type  = sanitize_key( wp_unslash( $_POST[ self::TERM_TYPE_META ] ) );
		$value = isset( $_POST[ self::TERM_VALUE_META ] ) ? wc_clean( wp_unslash( $_POST[ self::TERM_VALUE_META ] ) ) : '';
		// phpcs:enable
		$type = isset( self::types( false )[ $type ] ) ? $type : '';
		update_term_meta( $term_id, self::TERM_TYPE_META, $type );
		update_term_meta( $term_id, self::TERM_VALUE_META, '' === $value ? '' : max( 0, (float) $value ) );
	}
}
