<?php
/**
 * Admin-defined affiliate discount rules.
 *
 * Lets the store owner define discounts on a specific product OR a product
 * category. When a customer arrives through ANY approved affiliate's referral
 * link (tracked via the standard WSAM cookie/session), the matching discount is
 * applied automatically to that product / category in the cart — no coupon code
 * and no per-affiliate link discount required.
 *
 * Rules are stored in the settings table under the `discount_rules` key.
 * Each rule: { target_type: product|category, target_id, discount_type:
 *              percentage|fixed, discount_value }.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Discount_Rules
 */
class WSAM_Discount_Rules {

	const SETTING_KEY   = 'discount_rules';
	const SAVE_ACTION   = 'wsam_save_discount_rules';
	const MENU_SLUG     = 'wsam-discount-rules';
	const CAP           = 'wsam_manage_affiliates';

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
		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( $this, 'handle_save' ) );

		// Apply after per-link discounts (priority 20). Both read the catalog
		// price as their base, so for an item matched by both an admin rule and
		// a link discount the admin rule (running last) takes precedence rather
		// than compounding.
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_to_cart' ), 25, 1 );
	}

	/* --------------------------------------------------------------------- *
	 *  Storage
	 * --------------------------------------------------------------------- */

	/**
	 * Get the stored rules.
	 *
	 * @return array
	 */
	public function get_rules() {
		$rules = $this->settings->get( self::SETTING_KEY, array() );
		return is_array( $rules ) ? $rules : array();
	}

	/**
	 * Persist rules.
	 *
	 * @param array $rules Rules.
	 * @return bool
	 */
	public function set_rules( $rules ) {
		return $this->settings->set( self::SETTING_KEY, array_values( $rules ) );
	}

	/* --------------------------------------------------------------------- *
	 *  Admin
	 * --------------------------------------------------------------------- */

	/**
	 * Register the submenu page under the WSAM menu.
	 */
	public function register_menu() {
		add_submenu_page(
			'wsam-dashboard',
			__( 'Discount Rules', 'woocommerce-smart-affiliate-manager' ),
			__( 'Discount Rules', 'woocommerce-smart-affiliate-manager' ),
			self::CAP,
			self::MENU_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Handle the settings form submission.
	 */
	public function handle_save() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'woocommerce-smart-affiliate-manager' ) );
		}
		check_admin_referer( self::SAVE_ACTION );

		$raw   = isset( $_POST['rules'] ) && is_array( $_POST['rules'] ) ? wp_unslash( $_POST['rules'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per-field below.
		$clean = array();

		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$target_type = ( isset( $row['target_type'] ) && 'category' === $row['target_type'] ) ? 'category' : 'product';
			$target_id   = ( 'category' === $target_type )
				? ( isset( $row['target_id_category'] ) ? absint( $row['target_id_category'] ) : 0 )
				: ( isset( $row['target_id_product'] ) ? absint( $row['target_id_product'] ) : 0 );

			$discount_type  = ( isset( $row['discount_type'] ) && 'fixed' === $row['discount_type'] ) ? 'fixed' : 'percentage';
			$discount_value = isset( $row['discount_value'] ) ? (float) $row['discount_value'] : 0;

			if ( $target_id <= 0 || $discount_value <= 0 ) {
				continue;
			}
			if ( 'percentage' === $discount_type && $discount_value > 100 ) {
				$discount_value = 100;
			}

			$clean[] = array(
				'target_type'    => $target_type,
				'target_id'      => $target_id,
				'discount_type'  => $discount_type,
				'discount_value' => $discount_value,
			);
		}

		$this->set_rules( $clean );

		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'updated' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Render the admin page.
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}

		$rules      = $this->get_rules();
		$rows       = empty( $rules ) ? array( $this->blank_rule() ) : $rules;
		$products   = $this->product_options();
		$categories = $this->category_options();
		$currency   = get_woocommerce_currency_symbol();
		?>
		<div class="wrap wsam-discount-rules">
			<h1><?php esc_html_e( 'Affiliate Discount Rules', 'woocommerce-smart-affiliate-manager' ); ?></h1>

			<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Discount rules saved.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
			<?php endif; ?>

			<p class="description">
				<?php esc_html_e( 'Each rule targets one product or one product category. When a customer arrives through any affiliate\'s referral link, the discount below is applied automatically to matching cart items. A fixed discount is applied per unit.', 'woocommerce-smart-affiliate-manager' ); ?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="wsam-dr-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>">
				<?php wp_nonce_field( self::SAVE_ACTION ); ?>

				<table class="widefat striped" id="wsam-dr-table" style="max-width:900px;margin:12px 0;">
					<thead>
						<tr>
							<th style="width:120px"><?php esc_html_e( 'Applies to', 'woocommerce-smart-affiliate-manager' ); ?></th>
							<th><?php esc_html_e( 'Target', 'woocommerce-smart-affiliate-manager' ); ?></th>
							<th style="width:150px"><?php esc_html_e( 'Discount type', 'woocommerce-smart-affiliate-manager' ); ?></th>
							<th style="width:120px"><?php esc_html_e( 'Value', 'woocommerce-smart-affiliate-manager' ); ?></th>
							<th style="width:60px"></th>
						</tr>
					</thead>
					<tbody id="wsam-dr-rows">
						<?php foreach ( $rows as $i => $rule ) {
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup escaped within helper.
							echo $this->render_row( (int) $i, $rule, $products, $categories, $currency );
						} ?>
					</tbody>
				</table>

				<p>
					<button type="button" class="button" id="wsam-dr-add">+ <?php esc_html_e( 'Add rule', 'woocommerce-smart-affiliate-manager' ); ?></button>
				</p>
				<?php submit_button( __( 'Save discount rules', 'woocommerce-smart-affiliate-manager' ) ); ?>
			</form>
		</div>

		<script type="text/template" id="wsam-dr-tpl">
			<?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php echo $this->render_row( 0, $this->blank_rule(), $products, $categories, $currency, true ); ?>
		</script>

		<script>
		(function(){
			var wrap = document.querySelector('.wsam-discount-rules');
			if(!wrap) return;
			function reindex(){
				wrap.querySelectorAll('#wsam-dr-rows tr').forEach(function(row,idx){
					row.querySelectorAll('[name]').forEach(function(el){
						el.name = el.name.replace(/rules\[\d*\]/, 'rules['+idx+']');
					});
				});
			}
			function sync(row){
				var t = row.querySelector('.wsam-dr-type').value;
				var p = row.querySelector('.wsam-dr-prod');
				var c = row.querySelector('.wsam-dr-cat');
				if(t==='category'){ p.style.display='none'; p.disabled=true; c.style.display=''; c.disabled=false; }
				else { p.style.display=''; p.disabled=false; c.style.display='none'; c.disabled=true; }
			}
			wrap.addEventListener('change', function(e){ if(e.target.classList.contains('wsam-dr-type')) sync(e.target.closest('tr')); });
			wrap.addEventListener('click', function(e){
				if(e.target.classList.contains('wsam-dr-remove')){
					e.preventDefault();
					var rows = wrap.querySelectorAll('#wsam-dr-rows tr');
					if(rows.length>1){ e.target.closest('tr').remove(); }
					else { e.target.closest('tr').querySelectorAll('input,select').forEach(function(el){ if(el.tagName==='SELECT') el.selectedIndex=0; else el.value=''; }); }
					reindex();
				}
			});
			document.getElementById('wsam-dr-add').addEventListener('click', function(){
				var tbody = document.getElementById('wsam-dr-rows');
				tbody.insertAdjacentHTML('beforeend', document.getElementById('wsam-dr-tpl').innerHTML);
				var row = tbody.lastElementChild;
				sync(row); reindex();
			});
			wrap.querySelectorAll('#wsam-dr-rows tr').forEach(sync);
		})();
		</script>
		<?php
	}

	/**
	 * Render a single rule row.
	 *
	 * @param int    $index       Row index.
	 * @param array  $rule        Rule data.
	 * @param array  $products    Product options.
	 * @param array  $categories  Category options.
	 * @param string $currency    Currency symbol.
	 * @param bool   $is_template  Whether this is the JS template row.
	 * @return string
	 */
	private function render_row( $index, $rule, $products, $categories, $currency, $is_template = false ) {
		$name_index     = $is_template ? '' : (string) $index;
		$target_type    = isset( $rule['target_type'] ) ? $rule['target_type'] : 'product';
		$target_id      = isset( $rule['target_id'] ) ? (int) $rule['target_id'] : 0;
		$discount_type  = isset( $rule['discount_type'] ) ? $rule['discount_type'] : 'percentage';
		$discount_value = isset( $rule['discount_value'] ) ? (float) $rule['discount_value'] : 0;
		$base           = 'rules[' . $name_index . ']';

		$product_opts = '<option value="0">' . esc_html__( '— Select a product —', 'woocommerce-smart-affiliate-manager' ) . '</option>';
		foreach ( $products as $opt ) {
			$sel           = ( 'product' === $target_type && (int) $opt[0] === $target_id ) ? ' selected' : '';
			$product_opts .= '<option value="' . esc_attr( $opt[0] ) . '"' . $sel . '>' . esc_html( $opt[1] ) . '</option>';
		}
		$cat_opts = '<option value="0">' . esc_html__( '— Select a category —', 'woocommerce-smart-affiliate-manager' ) . '</option>';
		foreach ( $categories as $opt ) {
			$sel       = ( 'category' === $target_type && (int) $opt[0] === $target_id ) ? ' selected' : '';
			$cat_opts .= '<option value="' . esc_attr( $opt[0] ) . '"' . $sel . '>' . esc_html( $opt[1] ) . '</option>';
		}

		ob_start();
		?>
		<tr>
			<td>
				<select class="wsam-dr-type" name="<?php echo esc_attr( $base ); ?>[target_type]">
					<option value="product" <?php selected( 'product', $target_type ); ?>><?php esc_html_e( 'Product', 'woocommerce-smart-affiliate-manager' ); ?></option>
					<option value="category" <?php selected( 'category', $target_type ); ?>><?php esc_html_e( 'Category', 'woocommerce-smart-affiliate-manager' ); ?></option>
				</select>
			</td>
			<td>
				<select class="wsam-dr-prod" name="<?php echo esc_attr( $base ); ?>[target_id_product]" style="min-width:260px"><?php echo $product_opts; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></select>
				<select class="wsam-dr-cat" name="<?php echo esc_attr( $base ); ?>[target_id_category]" style="min-width:260px;display:none"><?php echo $cat_opts; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></select>
			</td>
			<td>
				<select name="<?php echo esc_attr( $base ); ?>[discount_type]">
					<option value="percentage" <?php selected( 'percentage', $discount_type ); ?>><?php esc_html_e( 'Percentage (%)', 'woocommerce-smart-affiliate-manager' ); ?></option>
					<option value="fixed" <?php selected( 'fixed', $discount_type ); ?>><?php echo esc_html( sprintf( /* translators: %s currency symbol */ __( 'Fixed (%s)', 'woocommerce-smart-affiliate-manager' ), $currency ) ); ?></option>
				</select>
			</td>
			<td><input type="number" step="0.01" min="0" name="<?php echo esc_attr( $base ); ?>[discount_value]" value="<?php echo esc_attr( $discount_value ?: '' ); ?>" style="width:100px"></td>
			<td><button type="button" class="button wsam-dr-remove" title="<?php esc_attr_e( 'Remove', 'woocommerce-smart-affiliate-manager' ); ?>">&times;</button></td>
		</tr>
		<?php
		return ob_get_clean();
	}

	/**
	 * @return array
	 */
	private function blank_rule() {
		return array(
			'target_type'    => 'product',
			'target_id'      => 0,
			'discount_type'  => 'percentage',
			'discount_value' => 0,
		);
	}

	/**
	 * Product options for the dropdown (capped for performance).
	 *
	 * @return array
	 */
	private function product_options() {
		$options = array();
		if ( ! function_exists( 'wc_get_products' ) ) {
			return $options;
		}
		$products = wc_get_products(
			array(
				'status'  => 'publish',
				'limit'   => 500,
				'orderby' => 'title',
				'order'   => 'ASC',
				'return'  => 'objects',
			)
		);
		foreach ( $products as $product ) {
			if ( $product instanceof WC_Product ) {
				$options[] = array( (int) $product->get_id(), '#' . $product->get_id() . ' – ' . $product->get_name() );
			}
		}
		return $options;
	}

	/**
	 * Product category options.
	 *
	 * @return array
	 */
	private function category_options() {
		$options = array();
		$terms   = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( $term instanceof WP_Term ) {
					$options[] = array( (int) $term->term_id, $term->name . ' (' . $term->count . ')' );
				}
			}
		}
		return $options;
	}

	/* --------------------------------------------------------------------- *
	 *  Frontend
	 * --------------------------------------------------------------------- */

	/**
	 * Apply matching discounts to the cart when the visitor has an affiliate.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public function apply_to_cart( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}

		static $done = false;
		if ( $done ) {
			return;
		}

		$tracking = WSAM_Plugin::instance()->module( 'tracking' );
		if ( ! $tracking || ! $tracking->discount_affiliate() ) {
			return;
		}

		$rules = $this->get_rules();
		if ( empty( $rules ) ) {
			return;
		}

		// Latch only once we actually have an affiliate + rules to apply, so an
		// early bootstrap call cannot permanently suppress the discount.
		$done = true;

		foreach ( $cart->get_cart() as $cart_item ) {
			if ( empty( $cart_item['data'] ) || ! ( $cart_item['data'] instanceof WC_Product ) ) {
				continue;
			}
			$product    = $cart_item['data'];
			$product_id = (int) $product->get_id();
			$parent_id  = (int) $product->get_parent_id();

			$rule = $this->match( $rules, $product_id, $parent_id );
			if ( ! $rule ) {
				continue;
			}

			// Fresh read = stable base price, so repeated recalcs never compound.
			$base_product = wc_get_product( $product_id );
			if ( ! $base_product instanceof WC_Product ) {
				continue;
			}
			$original = (float) $base_product->get_price();
			if ( $original <= 0 ) {
				continue;
			}
			$new = $this->discounted( $original, $rule );
			if ( $new < $original ) {
				$product->set_price( $new );
			}
		}
	}

	/**
	 * Find a matching rule for a product / parent.
	 *
	 * @param array $rules      Rules.
	 * @param int   $product_id Product id.
	 * @param int   $parent_id  Parent id (for variations).
	 * @return array|null
	 */
	private function match( $rules, $product_id, $parent_id ) {
		foreach ( $rules as $rule ) {
			$type      = isset( $rule['target_type'] ) ? $rule['target_type'] : 'product';
			$target_id = isset( $rule['target_id'] ) ? (int) $rule['target_id'] : 0;
			if ( $target_id <= 0 ) {
				continue;
			}
			if ( 'product' === $type ) {
				if ( $product_id === $target_id || $parent_id === $target_id ) {
					return $rule;
				}
			} else {
				foreach ( array_filter( array( $product_id, $parent_id ) ) as $id ) {
					if ( has_term( $target_id, 'product_cat', $id ) ) {
						return $rule;
					}
				}
			}
		}
		return null;
	}

	/**
	 * Compute the discounted unit price.
	 *
	 * @param float $original Original price.
	 * @param array $rule     Rule.
	 * @return float
	 */
	private function discounted( $original, $rule ) {
		$type  = isset( $rule['discount_type'] ) ? $rule['discount_type'] : 'percentage';
		$value = isset( $rule['discount_value'] ) ? (float) $rule['discount_value'] : 0;
		if ( 'fixed' === $type ) {
			$new = $original - $value;
		} else {
			$new = $original - ( $original * ( $value / 100 ) );
		}
		return max( 0.0, round( $new, wc_get_price_decimals() ) );
	}
}
