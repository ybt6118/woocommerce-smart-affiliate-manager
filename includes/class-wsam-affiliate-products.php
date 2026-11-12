<?php
/**
 * Per-affiliate product / category assignments.
 *
 * The admin curates exactly which products or product categories a given
 * affiliate may build links for, and presets a discount rate (per assignment)
 * that is applied automatically when a customer arrives through that
 * affiliate's link and buys the assigned product / category.
 *
 * When an affiliate has one or more assignments, the portal link generator only
 * offers those products / categories (store-wide links remain available).
 *
 * Table: wsam_affiliate_products
 *   { affiliate_id, target_type: product|category, target_id,
 *     discount_type: none|percentage|fixed, discount_value }
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Affiliate_Products
 */
class WSAM_Affiliate_Products {

	const MENU_SLUG     = 'wsam-affiliate-products';
	const ADD_ACTION    = 'wsam_ap_add';
	const DELETE_ACTION = 'wsam_ap_delete';
	const CAP           = 'wsam_manage_affiliates';

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_action( 'admin_post_' . self::ADD_ACTION, array( $this, 'handle_add' ) );
		add_action( 'admin_post_' . self::DELETE_ACTION, array( $this, 'handle_delete' ) );

		// Per-affiliate discounts run AFTER the global discount rules (priority
		// 25) so an affiliate-specific rate takes precedence for its items.
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_to_cart' ), 26, 1 );
	}

	/* --------------------------------------------------------------------- *
	 *  Data access
	 * --------------------------------------------------------------------- */

	/**
	 * All assignments for an affiliate.
	 *
	 * @param int $affiliate_id Affiliate id.
	 * @return array
	 */
	public function get_for_affiliate( $affiliate_id ) {
		global $wpdb;
		$table = WSAM_Database::affiliate_products();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE affiliate_id = %d ORDER BY id DESC", absint( $affiliate_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Whether an affiliate has any assignments (curated program).
	 *
	 * @param int $affiliate_id Affiliate id.
	 * @return bool
	 */
	public function has_assignments( $affiliate_id ) {
		global $wpdb;
		$table = WSAM_Database::affiliate_products();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE affiliate_id = %d", absint( $affiliate_id ) ) ) > 0; // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Allowed target ids of a type for an affiliate.
	 *
	 * @param int    $affiliate_id Affiliate id.
	 * @param string $type         product|category.
	 * @return int[]
	 */
	public function allowed_ids( $affiliate_id, $type ) {
		$type = ( 'category' === $type ) ? 'category' : 'product';
		$ids  = array();
		foreach ( $this->get_for_affiliate( $affiliate_id ) as $row ) {
			if ( $row->target_type === $type ) {
				$ids[] = (int) $row->target_id;
			}
		}
		return $ids;
	}

	/**
	 * Whether a target is allowed for an affiliate.
	 *
	 * @param int    $affiliate_id Affiliate id.
	 * @param string $type         product|category.
	 * @param int    $target_id    Target id.
	 * @return bool
	 */
	public function is_allowed( $affiliate_id, $type, $target_id ) {
		return in_array( (int) $target_id, $this->allowed_ids( $affiliate_id, $type ), true );
	}

	/**
	 * Create an assignment.
	 *
	 * @param array $data Data.
	 * @return int|false
	 */
	public function add( array $data ) {
		global $wpdb;
		$table = WSAM_Database::affiliate_products();
		$now   = current_time( 'mysql' );

		$type          = ( isset( $data['target_type'] ) && 'category' === $data['target_type'] ) ? 'category' : 'product';
		$target_id     = isset( $data['target_id'] ) ? absint( $data['target_id'] ) : 0;
		$discount_type = in_array( ( $data['discount_type'] ?? 'none' ), array( 'none', 'percentage', 'fixed' ), true ) ? $data['discount_type'] : 'none';
		$discount_val  = isset( $data['discount_value'] ) ? (float) $data['discount_value'] : 0;
		if ( 'none' === $discount_type ) {
			$discount_val = 0;
		}
		if ( 'percentage' === $discount_type && $discount_val > 100 ) {
			$discount_val = 100;
		}

		if ( ! $data['affiliate_id'] || $target_id <= 0 ) {
			return false;
		}

		// Avoid duplicate (affiliate, type, target).
		$exists = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE affiliate_id = %d AND target_type = %s AND target_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL
				absint( $data['affiliate_id'] ),
				$type,
				$target_id
			)
		);
		if ( $exists ) {
			// Update the discount on the existing row instead.
			$wpdb->update(
				$table,
				array(
					'discount_type'  => $discount_type,
					'discount_value' => $discount_val,
					'updated_at'     => $now,
				),
				array( 'id' => (int) $exists ),
				array( '%s', '%f', '%s' ),
				array( '%d' )
			);
			return (int) $exists;
		}

		$wpdb->insert(
			$table,
			array(
				'affiliate_id'   => absint( $data['affiliate_id'] ),
				'target_type'    => $type,
				'target_id'      => $target_id,
				'discount_type'  => $discount_type,
				'discount_value' => $discount_val,
				'created_at'     => $now,
				'updated_at'     => $now,
			),
			array( '%d', '%s', '%d', '%s', '%f', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete an assignment.
	 *
	 * @param int $id Assignment id.
	 */
	public function delete( $id ) {
		global $wpdb;
		$wpdb->delete( WSAM_Database::affiliate_products(), array( 'id' => absint( $id ) ), array( '%d' ) );
	}

	/* --------------------------------------------------------------------- *
	 *  Front-end discount application
	 * --------------------------------------------------------------------- */

	/**
	 * Apply the affiliate-specific preset discount to matching cart items.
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
		$affiliate = $tracking ? $tracking->discount_affiliate() : null;
		if ( ! $affiliate ) {
			return;
		}

		$assignments = $this->get_for_affiliate( $affiliate->id );
		if ( empty( $assignments ) ) {
			return;
		}

		$done = true;

		foreach ( $cart->get_cart() as $cart_item ) {
			if ( empty( $cart_item['data'] ) || ! ( $cart_item['data'] instanceof WC_Product ) ) {
				continue;
			}
			$product    = $cart_item['data'];
			$product_id = (int) $product->get_id();
			$parent_id  = (int) $product->get_parent_id();

			$rule = $this->match( $assignments, $product_id, $parent_id );
			if ( ! $rule || 'none' === $rule->discount_type || (float) $rule->discount_value <= 0 ) {
				continue;
			}

			$base_product = wc_get_product( $product_id );
			if ( ! $base_product instanceof WC_Product ) {
				continue;
			}
			$original = (float) $base_product->get_price();
			if ( $original <= 0 ) {
				continue;
			}

			if ( 'fixed' === $rule->discount_type ) {
				$new = $original - (float) $rule->discount_value;
			} else {
				$new = $original - ( $original * ( (float) $rule->discount_value / 100 ) );
			}
			$new = max( 0.0, round( $new, wc_get_price_decimals() ) );

			if ( $new < $original ) {
				$product->set_price( $new );
			}
		}
	}

	/**
	 * Find the assignment matching a product / parent (product match wins over category).
	 *
	 * @param array $assignments Assignment rows.
	 * @param int   $product_id  Product id.
	 * @param int   $parent_id   Parent id.
	 * @return object|null
	 */
	private function match( $assignments, $product_id, $parent_id ) {
		$category_match = null;
		foreach ( $assignments as $row ) {
			if ( 'product' === $row->target_type ) {
				if ( (int) $row->target_id === $product_id || ( $parent_id && (int) $row->target_id === $parent_id ) ) {
					return $row; // Most specific.
				}
			} elseif ( 'category' === $row->target_type && null === $category_match ) {
				foreach ( array_filter( array( $product_id, $parent_id ) ) as $id ) {
					if ( has_term( (int) $row->target_id, 'product_cat', $id ) ) {
						$category_match = $row;
						break;
					}
				}
			}
		}
		return $category_match;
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
			__( 'Affiliate Products', 'woocommerce-smart-affiliate-manager' ),
			__( 'Affiliate Products', 'woocommerce-smart-affiliate-manager' ),
			self::CAP,
			self::MENU_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Add / update an assignment.
	 */
	public function handle_add() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'woocommerce-smart-affiliate-manager' ) );
		}
		check_admin_referer( self::ADD_ACTION );

		$affiliate_id = isset( $_POST['affiliate_id'] ) ? absint( $_POST['affiliate_id'] ) : 0;
		$type         = ( isset( $_POST['target_type'] ) && 'category' === $_POST['target_type'] ) ? 'category' : 'product';
		$target_id    = ( 'category' === $type )
			? ( isset( $_POST['target_id_category'] ) ? absint( $_POST['target_id_category'] ) : 0 )
			: ( isset( $_POST['target_id_product'] ) ? absint( $_POST['target_id_product'] ) : 0 );

		$this->add(
			array(
				'affiliate_id'   => $affiliate_id,
				'target_type'    => $type,
				'target_id'      => $target_id,
				'discount_type'  => isset( $_POST['discount_type'] ) ? sanitize_key( wp_unslash( $_POST['discount_type'] ) ) : 'none',
				'discount_value' => isset( $_POST['discount_value'] ) ? (float) $_POST['discount_value'] : 0,
			)
		);

		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'aff' => $affiliate_id, 'added' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Delete an assignment.
	 */
	public function handle_delete() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'woocommerce-smart-affiliate-manager' ) );
		}
		check_admin_referer( self::DELETE_ACTION );

		$affiliate_id = isset( $_POST['affiliate_id'] ) ? absint( $_POST['affiliate_id'] ) : 0;
		if ( isset( $_POST['assignment_id'] ) ) {
			$this->delete( absint( $_POST['assignment_id'] ) );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'aff' => $affiliate_id, 'deleted' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Render the admin page.
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}

		$affiliate_model = new WSAM_Affiliate();
		$affiliates      = $affiliate_model->query( array( 'per_page' => 500 ) );
		$selected        = isset( $_GET['aff'] ) ? absint( $_GET['aff'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$currency        = get_woocommerce_currency_symbol();
		?>
		<div class="wrap wsam-affiliate-products">
			<h1><?php esc_html_e( 'Affiliate Products & Discounts', 'woocommerce-smart-affiliate-manager' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Choose which products or categories each affiliate may build links for, and preset a discount for that affiliate. When an affiliate has assignments, their portal link generator only offers those products/categories (store-wide links remain available).', 'woocommerce-smart-affiliate-manager' ); ?></p>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>">
				<label><strong><?php esc_html_e( 'Affiliate:', 'woocommerce-smart-affiliate-manager' ); ?></strong>
					<select name="aff" onchange="this.form.submit()">
						<option value="0"><?php esc_html_e( '— Select an affiliate —', 'woocommerce-smart-affiliate-manager' ); ?></option>
						<?php foreach ( $affiliates as $a ) : ?>
							<option value="<?php echo esc_attr( $a->id ); ?>" <?php selected( $selected, (int) $a->id ); ?>>
								<?php echo esc_html( $this->affiliate_email( $a ) . ' — ' . $a->status ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</label>
			</form>

			<?php if ( $selected ) : ?>
				<?php
				$assignments = $this->get_for_affiliate( $selected );
				$products    = $this->product_options();
				$categories  = $this->category_options();
				?>

				<?php if ( isset( $_GET['added'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
					<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Assignment saved.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
				<?php endif; ?>
				<?php if ( isset( $_GET['deleted'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
					<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Assignment removed.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
				<?php endif; ?>

				<?php $sel_aff = $affiliate_model->get( $selected ); ?>
				<p><a href="<?php echo esc_url( add_query_arg( array( 'page' => self::MENU_SLUG ), admin_url( 'admin.php' ) ) ); ?>">&larr; <?php esc_html_e( 'Back to all affiliates', 'woocommerce-smart-affiliate-manager' ); ?></a></p>
				<?php if ( $sel_aff ) : ?>
					<div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #2271b1;padding:10px 14px;max-width:1000px;margin:10px 0 0;">
						<?php esc_html_e( 'Managing:', 'woocommerce-smart-affiliate-manager' ); ?>
						<?php echo WSAM_Affiliate::admin_label( $sel_aff, $selected ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in admin_label(). ?>
						<br><span class="description"><?php echo esc_html( ucfirst( $sel_aff->status ) ); ?></span>
					</div>
				<?php else : ?>
					<div class="notice notice-error"><p><?php esc_html_e( 'Affiliate not found.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
				<?php endif; ?>

				<h2><?php esc_html_e( 'Current assignments', 'woocommerce-smart-affiliate-manager' ); ?></h2>
				<table class="widefat striped" style="max-width:820px">
					<thead><tr>
						<th><?php esc_html_e( 'Type', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<th><?php esc_html_e( 'Target', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<th><?php esc_html_e( 'Discount', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<th></th>
					</tr></thead>
					<tbody>
						<?php if ( empty( $assignments ) ) : ?>
							<tr><td colspan="4"><?php esc_html_e( 'No assignments yet. Until you assign products/categories, this affiliate can only create store-wide links.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( $assignments as $row ) : ?>
								<tr>
									<td><?php echo esc_html( ucfirst( $row->target_type ) ); ?></td>
									<td><?php echo esc_html( $this->target_label( $row->target_type, (int) $row->target_id ) ); ?></td>
									<td>
										<?php
										if ( 'none' === $row->discount_type || (float) $row->discount_value <= 0 ) {
											esc_html_e( 'No discount', 'woocommerce-smart-affiliate-manager' );
										} elseif ( 'fixed' === $row->discount_type ) {
											echo esc_html( $currency . number_format_i18n( $row->discount_value, 2 ) );
										} else {
											echo esc_html( number_format_i18n( $row->discount_value, 2 ) . '%' );
										}
										?>
									</td>
									<td>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
											<input type="hidden" name="action" value="<?php echo esc_attr( self::DELETE_ACTION ); ?>">
											<input type="hidden" name="assignment_id" value="<?php echo esc_attr( $row->id ); ?>">
											<input type="hidden" name="affiliate_id" value="<?php echo esc_attr( $selected ); ?>">
											<?php wp_nonce_field( self::DELETE_ACTION ); ?>
											<button class="button-link delete"><?php esc_html_e( 'Remove', 'woocommerce-smart-affiliate-manager' ); ?></button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>

				<h2><?php esc_html_e( 'Add an assignment', 'woocommerce-smart-affiliate-manager' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="wsam-ap-form">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ADD_ACTION ); ?>">
					<input type="hidden" name="affiliate_id" value="<?php echo esc_attr( $selected ); ?>">
					<?php wp_nonce_field( self::ADD_ACTION ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Applies to', 'woocommerce-smart-affiliate-manager' ); ?></th>
							<td>
								<select name="target_type" id="wsam-ap-type">
									<option value="product"><?php esc_html_e( 'Product', 'woocommerce-smart-affiliate-manager' ); ?></option>
									<option value="category"><?php esc_html_e( 'Category', 'woocommerce-smart-affiliate-manager' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Target', 'woocommerce-smart-affiliate-manager' ); ?></th>
							<td>
								<select name="target_id_product" id="wsam-ap-prod" style="min-width:280px">
									<option value="0"><?php esc_html_e( '— Select a product —', 'woocommerce-smart-affiliate-manager' ); ?></option>
									<?php foreach ( $products as $opt ) : ?>
										<option value="<?php echo esc_attr( $opt[0] ); ?>"><?php echo esc_html( $opt[1] ); ?></option>
									<?php endforeach; ?>
								</select>
								<select name="target_id_category" id="wsam-ap-cat" style="min-width:280px;display:none">
									<option value="0"><?php esc_html_e( '— Select a category —', 'woocommerce-smart-affiliate-manager' ); ?></option>
									<?php foreach ( $categories as $opt ) : ?>
										<option value="<?php echo esc_attr( $opt[0] ); ?>"><?php echo esc_html( $opt[1] ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Discount type', 'woocommerce-smart-affiliate-manager' ); ?></th>
							<td>
								<select name="discount_type">
									<option value="none"><?php esc_html_e( 'No discount (just allow linking)', 'woocommerce-smart-affiliate-manager' ); ?></option>
									<option value="percentage"><?php esc_html_e( 'Percentage (%)', 'woocommerce-smart-affiliate-manager' ); ?></option>
									<option value="fixed"><?php echo esc_html( sprintf( /* translators: %s currency */ __( 'Fixed (%s)', 'woocommerce-smart-affiliate-manager' ), $currency ) ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Discount value', 'woocommerce-smart-affiliate-manager' ); ?></th>
							<td><input type="number" step="0.01" min="0" name="discount_value" value="0"></td>
						</tr>
					</table>
					<?php submit_button( __( 'Add assignment', 'woocommerce-smart-affiliate-manager' ) ); ?>
				</form>

				<script>
				(function(){
					var t = document.getElementById('wsam-ap-type');
					var p = document.getElementById('wsam-ap-prod');
					var c = document.getElementById('wsam-ap-cat');
					function sync(){ if(t.value==='category'){p.style.display='none';p.disabled=true;c.style.display='';c.disabled=false;} else {p.style.display='';p.disabled=false;c.style.display='none';c.disabled=true;} }
					t.addEventListener('change', sync); sync();
				})();
				</script>
			<?php else : ?>
			<h2><?php esc_html_e( 'All affiliates', 'woocommerce-smart-affiliate-manager' ); ?></h2>
			<table class="widefat striped" style="max-width:1000px">
				<thead><tr>
					<th style="width:220px"><?php esc_html_e( 'Affiliate', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Assigned products / categories (customer discount)', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th style="width:90px"></th>
				</tr></thead>
				<tbody>
					<?php if ( empty( $affiliates ) ) : ?>
						<tr><td colspan="3"><?php esc_html_e( 'No affiliates found.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $affiliates as $a ) : ?>
							<?php $rows = $this->display_rows( $a->id ); ?>
							<tr>
								<td>
									<strong><?php echo esc_html( $this->affiliate_email( $a ) ); ?></strong>
									<?php $a_name = $this->affiliate_name( $a ); ?>
									<?php if ( $a_name ) : ?><br><span class="description"><?php echo esc_html( $a_name ); ?></span><?php endif; ?>
									<br><span class="description"><?php echo esc_html( __( 'Code:', 'woocommerce-smart-affiliate-manager' ) . ' ' . $a->affiliate_code . ' · ' . ucfirst( $a->status ) ); ?></span>
								</td>
								<td>
									<?php if ( empty( $rows ) ) : ?>
										<span class="description"><?php esc_html_e( 'Store-wide links only (no products assigned)', 'woocommerce-smart-affiliate-manager' ); ?></span>
									<?php else : ?>
										<ul style="margin:0;list-style:disc;padding-left:18px;">
											<?php foreach ( $rows as $r ) : ?>
												<li><?php echo esc_html( $r['type'] . ': ' . $r['label'] . ' — ' . $r['discount'] ); ?></li>
											<?php endforeach; ?>
										</ul>
									<?php endif; ?>
								</td>
								<td>
									<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => self::MENU_SLUG, 'aff' => (int) $a->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Manage', 'woocommerce-smart-affiliate-manager' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Display-friendly assignment rows for the affiliate portal (read-only).
	 *
	 * @param int $affiliate_id Affiliate id.
	 * @return array<int, array{type:string,label:string,discount:string}>
	 */
	public function display_rows( $affiliate_id ) {
		$currency = get_woocommerce_currency_symbol();
		$rows     = array();
		foreach ( $this->get_for_affiliate( $affiliate_id ) as $r ) {
			if ( 'none' === $r->discount_type || (float) $r->discount_value <= 0 ) {
				$discount = __( 'No discount', 'woocommerce-smart-affiliate-manager' );
			} elseif ( 'fixed' === $r->discount_type ) {
				$discount = $currency . number_format_i18n( $r->discount_value, 2 );
			} else {
				$discount = number_format_i18n( $r->discount_value, 2 ) . '%';
			}
			$rows[] = array(
				'type'     => ucfirst( $r->target_type ),
				'label'    => $this->target_label( $r->target_type, (int) $r->target_id ),
				'discount' => $discount,
			);
		}
		return $rows;
	}

	/**
	 * The affiliate's email — the WordPress user email, falling back to the
	 * payment email, then the affiliate code. Lets the admin recognise who
	 * they're assigning products to.
	 *
	 * @param object $affiliate Affiliate row.
	 * @return string
	 */
	private function affiliate_email( $affiliate ) {
		if ( $affiliate && ! empty( $affiliate->user_id ) ) {
			$user = get_userdata( (int) $affiliate->user_id );
			if ( $user && ! empty( $user->user_email ) ) {
				return $user->user_email;
			}
		}
		if ( $affiliate && ! empty( $affiliate->payment_email ) ) {
			return $affiliate->payment_email;
		}
		return $affiliate ? $affiliate->affiliate_code : '';
	}

	/**
	 * The affiliate's display name, if their WordPress user has one.
	 *
	 * @param object $affiliate Affiliate row.
	 * @return string
	 */
	private function affiliate_name( $affiliate ) {
		if ( $affiliate && ! empty( $affiliate->user_id ) ) {
			$user = get_userdata( (int) $affiliate->user_id );
			if ( $user && ! empty( $user->display_name ) ) {
				return $user->display_name;
			}
		}
		return '';
	}

	/**
	 * Human label for a target.
	 *
	 * @param string $type      product|category.
	 * @param int    $target_id Target id.
	 * @return string
	 */
	private function target_label( $type, $target_id ) {
		if ( 'category' === $type ) {
			$term = get_term( $target_id, 'product_cat' );
			return ( $term && ! is_wp_error( $term ) ) ? $term->name : ( '#' . $target_id );
		}
		$product = wc_get_product( $target_id );
		return $product ? ( '#' . $target_id . ' – ' . $product->get_name() ) : ( '#' . $target_id );
	}

	/**
	 * Product options for the admin dropdown.
	 *
	 * @return array
	 */
	private function product_options() {
		$options = array();
		if ( ! function_exists( 'wc_get_products' ) ) {
			return $options;
		}
		$products = wc_get_products( array( 'status' => 'publish', 'limit' => 500, 'orderby' => 'title', 'order' => 'ASC', 'return' => 'objects' ) );
		foreach ( $products as $product ) {
			if ( $product instanceof WC_Product ) {
				$options[] = array( (int) $product->get_id(), '#' . $product->get_id() . ' – ' . $product->get_name() );
			}
		}
		return $options;
	}

	/**
	 * Category options for the admin dropdown.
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
}
