<?php
/**
 * Settings view.
 *
 * @package WSAM
 * @var WSAM_Settings $settings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wsam_checkbox_row' ) ) :
/**
 * Helper: render a checkbox row.
 *
 * @param WSAM_Settings $settings Settings.
 * @param string        $key      Key.
 * @param string        $label    Label.
 */
function wsam_checkbox_row( $settings, $key, $label ) {
	printf(
		'<tr><th>%s</th><td><label><input type="checkbox" name="%s" value="1" %s /> %s</label></td></tr>',
		esc_html( $label ),
		esc_attr( $key ),
		checked( $settings->is_enabled( $key ), true, false ),
		esc_html__( 'Enable', 'woocommerce-smart-affiliate-manager' )
	);
}

/**
 * Helper: render a number/text input row.
 *
 * @param WSAM_Settings $settings Settings.
 * @param string        $key      Key.
 * @param string        $label    Label.
 * @param string        $type     Input type.
 */
function wsam_input_row( $settings, $key, $label, $type = 'number' ) {
	printf(
		'<tr><th>%s</th><td><input type="%s" step="0.01" name="%s" value="%s" class="regular-text" /></td></tr>',
		esc_html( $label ),
		esc_attr( $type ),
		esc_attr( $key ),
		esc_attr( $settings->get( $key ) )
	);
}
endif;
?>
<div class="wrap wsam-wrap">
	<h1><?php esc_html_e( 'Smart Affiliate Settings', 'woocommerce-smart-affiliate-manager' ); ?></h1>

	<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
	<?php endif; ?>

	<?php
	$wsam_tabs = array(
		'general' => __( 'General', 'woocommerce-smart-affiliate-manager' ),
		'links' => __( 'Links', 'woocommerce-smart-affiliate-manager' ),
		'discounts' => __( 'Discounts', 'woocommerce-smart-affiliate-manager' ),
		'commission' => __( 'Commission', 'woocommerce-smart-affiliate-manager' ),
		'share-earn' => __( 'Share &amp; Earn', 'woocommerce-smart-affiliate-manager' ),
		'store-credit' => __( 'Store Credit', 'woocommerce-smart-affiliate-manager' ),
		'payouts' => __( 'Payouts', 'woocommerce-smart-affiliate-manager' ),
		'emails' => __( 'Emails', 'woocommerce-smart-affiliate-manager' ),
		'privacy' => __( 'Privacy &amp; Fraud', 'woocommerce-smart-affiliate-manager' ),
	);
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$wsam_active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
	if ( ! isset( $wsam_tabs[ $wsam_active_tab ] ) ) {
		$wsam_active_tab = 'general';
	}
	?>
	<nav class="nav-tab-wrapper wsam-settings-tabs">
		<?php foreach ( $wsam_tabs as $wsam_tab_key => $wsam_tab_label ) : ?>
			<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'wsam-settings', 'tab' => $wsam_tab_key ), admin_url( 'admin.php' ) ) ); ?>" class="nav-tab<?php echo $wsam_tab_key === $wsam_active_tab ? ' nav-tab-active' : ''; ?>" data-tab="<?php echo esc_attr( $wsam_tab_key ); ?>"><?php echo esc_html( $wsam_tab_label ); ?></a>
		<?php endforeach; ?>
	</nav>

	<form method="post" class="wsam-settings-form" data-active-tab="<?php echo esc_attr( $wsam_active_tab ); ?>">
		<?php wp_nonce_field( 'wsam_settings' ); ?>
		<input type="hidden" name="wsam_tab" id="wsam-active-tab" value="<?php echo esc_attr( $wsam_active_tab ); ?>" />

		<div class="wsam-settings-panel" id="wsam-tab-general" data-tab="general">
		<h2><?php esc_html_e( 'General', 'woocommerce-smart-affiliate-manager' ); ?></h2>
		<table class="form-table">
			<?php
			wsam_checkbox_row( $settings, 'program_enabled', __( 'Affiliate program', 'woocommerce-smart-affiliate-manager' ) );
			wsam_input_row( $settings, 'cookie_duration_days', __( 'Cookie duration (days)', 'woocommerce-smart-affiliate-manager' ) );
			?>
			<tr>
				<th><?php esc_html_e( 'Default commission type', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td>
					<select name="default_commission_type">
						<option value="percentage" <?php selected( $settings->get( 'default_commission_type' ), 'percentage' ); ?>><?php esc_html_e( 'Percentage', 'woocommerce-smart-affiliate-manager' ); ?></option>
						<option value="fixed" <?php selected( $settings->get( 'default_commission_type' ), 'fixed' ); ?>><?php esc_html_e( 'Fixed', 'woocommerce-smart-affiliate-manager' ); ?></option>
					</select>
				</td>
			</tr>
			<?php
			wsam_input_row( $settings, 'default_commission_rate', __( 'Default commission rate', 'woocommerce-smart-affiliate-manager' ) );
			wsam_input_row( $settings, 'referral_param', __( 'Referral URL parameter', 'woocommerce-smart-affiliate-manager' ), 'text' );
			?>
			<tr>
				<th><?php esc_html_e( 'Attribution rule', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td>
					<select name="attribution_rule">
						<?php
						$rules = array(
							'last'        => __( 'Last touch wins', 'woocommerce-smart-affiliate-manager' ),
							'first'       => __( 'First touch wins', 'woocommerce-smart-affiliate-manager' ),
							'cookie_wins' => __( 'Cookie overrides coupon', 'woocommerce-smart-affiliate-manager' ),
							'coupon_wins' => __( 'Coupon overrides cookie', 'woocommerce-smart-affiliate-manager' ),
						);
						foreach ( $rules as $val => $label ) {
							printf( '<option value="%s" %s>%s</option>', esc_attr( $val ), selected( $settings->get( 'attribution_rule' ), $val, false ), esc_html( $label ) );
						}
						?>
					</select>
				</td>
			</tr>
			<?php
			wsam_checkbox_row( $settings, 'auto_approve_affiliates', __( 'Auto-approve affiliates', 'woocommerce-smart-affiliate-manager' ) );
			?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Commission approval', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td><p class="description"><?php esc_html_e( 'A commission is approved automatically, and the affiliate is emailed, only when the order is marked Completed. Orders that are still Processing stay pending.', 'woocommerce-smart-affiliate-manager' ); ?></p></td>
			</tr>
		</table>

		</div>

		<div class="wsam-settings-panel" id="wsam-tab-links" data-tab="links">
		<h2><?php esc_html_e( 'Links', 'woocommerce-smart-affiliate-manager' ); ?></h2>
		<table class="form-table">
			<?php
			wsam_checkbox_row( $settings, 'allow_product_links', __( 'Allow product-specific links', 'woocommerce-smart-affiliate-manager' ) );
			wsam_checkbox_row( $settings, 'allow_category_links', __( 'Allow category-specific links', 'woocommerce-smart-affiliate-manager' ) );
			wsam_checkbox_row( $settings, 'allow_custom_slugs', __( 'Allow custom per-link slugs', 'woocommerce-smart-affiliate-manager' ) );
			wsam_checkbox_row( $settings, 'allow_affiliate_custom_slug', __( 'Allow affiliates to set their own referral slug', 'woocommerce-smart-affiliate-manager' ) );
			wsam_input_row( $settings, 'max_links_per_affiliate', __( 'Max links per affiliate (0 = unlimited)', 'woocommerce-smart-affiliate-manager' ) );
			wsam_checkbox_row( $settings, 'require_link_approval', __( 'Require admin approval for links', 'woocommerce-smart-affiliate-manager' ) );
			wsam_checkbox_row( $settings, 'include_child_categories', __( 'Include child categories', 'woocommerce-smart-affiliate-manager' ) );
			wsam_input_row( $settings, 'link_expiry_days', __( 'Link expiry (days, 0 = never)', 'woocommerce-smart-affiliate-manager' ) );
			?>
		</table>

		</div>

		<div class="wsam-settings-panel" id="wsam-tab-discounts" data-tab="discounts">
		<h2><?php esc_html_e( 'Discounts', 'woocommerce-smart-affiliate-manager' ); ?></h2>
		<table class="form-table">
			<?php
			wsam_checkbox_row( $settings, 'enable_discount_links', __( 'Enable affiliate discount links', 'woocommerce-smart-affiliate-manager' ) );
			wsam_input_row( $settings, 'max_discount_percentage', __( 'Max percentage discount', 'woocommerce-smart-affiliate-manager' ) );
			wsam_input_row( $settings, 'max_discount_fixed', __( 'Max fixed discount', 'woocommerce-smart-affiliate-manager' ) );
			wsam_input_row( $settings, 'discount_expiry_days', __( 'Discount expiry (days, 0 = never)', 'woocommerce-smart-affiliate-manager' ) );
			wsam_input_row( $settings, 'discount_max_usage', __( 'Max usage per link (0 = unlimited)', 'woocommerce-smart-affiliate-manager' ) );
			wsam_input_row( $settings, 'discount_min_price', __( 'Minimum product price for discount', 'woocommerce-smart-affiliate-manager' ) );
			wsam_checkbox_row( $settings, 'discount_combine_coupons', __( 'Allow combining with WooCommerce coupons', 'woocommerce-smart-affiliate-manager' ) );
			wsam_checkbox_row( $settings, 'discount_reduces_commission', __( 'Discount reduces affiliate commission', 'woocommerce-smart-affiliate-manager' ) );
			?>
			<tr><th><?php esc_html_e( 'Excluded product IDs', 'woocommerce-smart-affiliate-manager' ); ?></th><td><input type="text" name="excluded_products" value="<?php echo esc_attr( implode( ',', (array) $settings->get( 'excluded_products', array() ) ) ); ?>" class="regular-text" placeholder="12, 34, 56" /></td></tr>
			<tr><th><?php esc_html_e( 'Excluded category IDs', 'woocommerce-smart-affiliate-manager' ); ?></th><td><input type="text" name="excluded_categories" value="<?php echo esc_attr( implode( ',', (array) $settings->get( 'excluded_categories', array() ) ) ); ?>" class="regular-text" placeholder="7, 8" /></td></tr>
		</table>

		</div>

		<div class="wsam-settings-panel" id="wsam-tab-commission" data-tab="commission">
		<h2><?php esc_html_e( 'Commission', 'woocommerce-smart-affiliate-manager' ); ?></h2>
		<table class="form-table">
			<tr>
				<th><?php esc_html_e( 'Commission basis', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td>
					<select name="commission_basis">
						<option value="after_discount" <?php selected( $settings->get( 'commission_basis' ), 'after_discount' ); ?>><?php esc_html_e( 'Subtotal after discount', 'woocommerce-smart-affiliate-manager' ); ?></option>
						<option value="before_discount" <?php selected( $settings->get( 'commission_basis' ), 'before_discount' ); ?>><?php esc_html_e( 'Subtotal before discount', 'woocommerce-smart-affiliate-manager' ); ?></option>
					</select>
				</td>
			</tr>
			<?php
			wsam_checkbox_row( $settings, 'commission_include_tax', __( 'Include tax in commission base', 'woocommerce-smart-affiliate-manager' ) );
			wsam_checkbox_row( $settings, 'commission_include_shipping', __( 'Include shipping in commission base (store-wide only)', 'woocommerce-smart-affiliate-manager' ) );
			?>
			<?php
			/**
			 * Add extra rows to Settings > Commission (used by add-ons).
			 *
			 * @since 1.8.14
			 * @param WSAM_Settings $settings Settings.
			 */
			do_action( 'wsam_settings_commission_rows', $settings );
			?>
		</table>

		</div>

		<div class="wsam-settings-panel" id="wsam-tab-share-earn" data-tab="share-earn">
		<h2><?php esc_html_e( 'Share &amp; Earn (Customer Referrals)', 'woocommerce-smart-affiliate-manager' ); ?></h2>
		<p class="description" style="max-width:760px;">
			<?php esc_html_e( 'Lets any logged-in store customer share a product by WhatsApp, email or a copied link and earn commission when someone buys through their link. Sharers are auto-enrolled as approved affiliates inside a dedicated group, so their commission rate stays separate from your regular affiliates.', 'woocommerce-smart-affiliate-manager' ); ?>
		</p>
		<table class="form-table">
			<?php
			wsam_checkbox_row( $settings, 'share_earn_enabled', __( 'Enable Share &amp; Earn', 'woocommerce-smart-affiliate-manager' ) );
			wsam_checkbox_row( $settings, 'share_earn_show_on_product', __( 'Show the share box on product pages', 'woocommerce-smart-affiliate-manager' ) );
			?>
			<tr>
				<th><?php esc_html_e( 'Reward new customers only', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="share_earn_new_customers_only" value="1" <?php checked( $settings->is_enabled( 'share_earn_new_customers_only' ), true ); ?> />
						<?php esc_html_e( 'Enable', 'woocommerce-smart-affiliate-manager' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'Only pay the sharer when their link brings in a first-time customer. A buyer counts as returning if they have any earlier order in a paid state under the same account or the same billing email, so ordering as a guest does not reset it. Repeat purchases still record a referral, visible on the Referrals screen and marked rejected with the reason noted on the order. Applies to store-credit rewards; lifetime and recurring commissions are exempt.', 'woocommerce-smart-affiliate-manager' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Reward sharers with', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td>
					<select name="share_earn_reward" id="wsam_share_earn_reward">
						<option value="store_credit" <?php selected( $settings->get( 'share_earn_reward' ), 'store_credit' ); ?>><?php esc_html_e( 'Store credit (no cash payouts)', 'woocommerce-smart-affiliate-manager' ); ?></option>
						<option value="points" <?php selected( $settings->get( 'share_earn_reward' ), 'points' ); ?>><?php esc_html_e( 'Points (set per product, category or store-wide)', 'woocommerce-smart-affiliate-manager' ); ?></option>
						<option value="loyalty" <?php selected( $settings->get( 'share_earn_reward' ), 'loyalty' ); ?>>
							<?php
							echo esc_html(
								WSAM_Points::loyalty_available()
									/* translators: %s: Smart Loyalty points name, e.g. Z-Coins. */
									? sprintf( __( 'Smart Loyalty points – %s (set per product, category or store-wide)', 'woocommerce-smart-affiliate-manager' ), WSAM_Points::loyalty_label() )
									: __( 'Smart Loyalty points (Smart Loyalty plugin not active)', 'woocommerce-smart-affiliate-manager' )
							);
							?>
						</option>
						<option value="yith" <?php selected( $settings->get( 'share_earn_reward' ), 'yith' ); ?>>
							<?php
							echo esc_html(
								WSAM_Points::yith_available()
									? __( 'YITH Points and Rewards (set per product, category or store-wide)', 'woocommerce-smart-affiliate-manager' )
									: __( 'YITH Points and Rewards (YITH plugin not active)', 'woocommerce-smart-affiliate-manager' )
							);
							?>
						</option>
						<option value="cash" <?php selected( $settings->get( 'share_earn_reward' ), 'cash' ); ?>><?php esc_html_e( 'Cash commission (normal affiliate payouts)', 'woocommerce-smart-affiliate-manager' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'With store credit, a sharer\'s reward is added to their spendable balance when the referred order is completed, and they are excluded from payout batches entirely. Your regular affiliates are unaffected either way.', 'woocommerce-smart-affiliate-manager' ); ?></p>
					<p class="description"><?php esc_html_e( 'With points, the sharer earns points worked out from the rules below. Points work like store credit (same hold, expiry and checkout redemption under the Store Credit tab) but customers see them as points.', 'woocommerce-smart-affiliate-manager' ); ?></p>
					<p class="description"><?php esc_html_e( 'With Smart Loyalty points, the points from the rules below are added to the customer\'s Smart Loyalty balance (the same points they earn on orders) once the hold period ends, and are spent through Smart Loyalty at checkout. Smart Loyalty\'s points value, label and expiry apply. Balances customers already have here are moved over too, so everyone has one balance. Refunded or cancelled referrals take the points back.', 'woocommerce-smart-affiliate-manager' ); ?></p>
					<p class="description"><?php esc_html_e( 'With YITH Points and Rewards, the points from the rules below are added to the customer\'s YITH points balance once the hold period ends, combining with the points they earn from purchases. Customers spend the one combined balance with YITH\'s redeem box at checkout. Share & Earn then shows customers no points of its own (My Account credit page, portal balance and history, balance widget and the "credit earned" email are hidden); you still see everything under Store Credit. Set "Points value" below to match YITH\'s own conversion rate. Balances customers already have here are moved to YITH too, and refunded or cancelled referrals take the points back.', 'woocommerce-smart-affiliate-manager' ); ?></p>
					<?php if ( WSAM_Points::yith_selected() && ! WSAM_Points::yith_available() ) : ?>
						<p class="description" style="color:#b32d2e;"><?php esc_html_e( 'YITH Points and Rewards is not active, so rewards are kept on this plugin\'s own balance (hidden from customers) for now. They move over once YITH is active.', 'woocommerce-smart-affiliate-manager' ); ?></p>
					<?php endif; ?>
					<?php if ( WSAM_Points::loyalty_selected() && ! WSAM_Points::loyalty_available() ) : ?>
						<p class="description" style="color:#b32d2e;"><?php esc_html_e( 'Smart Loyalty is not active, so rewards are kept on this plugin\'s own balance for now. They move over once Smart Loyalty is active again.', 'woocommerce-smart-affiliate-manager' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr class="wsam-points-row wsam-ppc-row">
				<th><?php esc_html_e( 'Points value', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td>
					<input type="number" min="1" step="1" name="points_per_currency" value="<?php echo esc_attr( WSAM_Points::per_currency() ); ?>" style="width:90px;" />
					<?php
					/* translators: %s: one unit of store currency, e.g. RM1.00. */
					printf( esc_html__( 'points = %s', 'woocommerce-smart-affiliate-manager' ), wp_kses_post( wc_price( 1 ) ) );
					?>
					<p class="description">
						<?php
						printf(
							/* translators: %d: maximum points per currency unit. */
							esc_html__( 'How many points equal one unit of your currency when spent at checkout. Maximum %d (so one point is never worth less than the smallest coin).', 'woocommerce-smart-affiliate-manager' ),
							(int) pow( 10, max( 0, (int) wc_get_price_decimals() ) )
						);
						?>
					</p>
				</td>
			</tr>
			<tr class="wsam-points-row">
				<th><?php esc_html_e( 'Store-wide points rule', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td>
					<select name="points_store_type">
						<?php foreach ( WSAM_Points::types( false ) as $wsam_pt => $wsam_pt_label ) : ?>
							<option value="<?php echo esc_attr( $wsam_pt ); ?>" <?php selected( $settings->get( 'points_store_type', 'percentage' ), $wsam_pt ); ?>><?php echo esc_html( $wsam_pt_label ); ?></option>
						<?php endforeach; ?>
					</select>
					<input type="number" min="0" step="0.01" name="points_store_value" value="<?php echo esc_attr( $settings->get( 'points_store_value', 5 ) ); ?>" style="width:90px;" />
					<p class="description"><?php esc_html_e( 'Applies to every product unless its category or the product itself has its own rule. Fixed = points per item sold (e.g. 50). Percentage = % of the item price given back as points (e.g. 5% of a RM100 item = RM5 worth of points).', 'woocommerce-smart-affiliate-manager' ); ?></p>
					<p class="description"><?php esc_html_e( 'Category rule: Products > Categories > edit a category > "Share & Earn points". Single product rule: edit the product > Product data > General > "Share & Earn points". Priority: product, then category, then store-wide.', 'woocommerce-smart-affiliate-manager' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Sharing channels', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td>
					<input type="hidden" name="wsam_share_channels_present" value="1" />
					<?php
					$wsam_share_channels = (array) $settings->get( 'share_earn_channels', array( 'whatsapp', 'email', 'copy' ) );
					foreach ( WSAM_Share_Earn::channel_labels() as $wsam_ch => $wsam_label ) {
						printf(
							'<label style="margin-right:18px;"><input type="checkbox" name="share_earn_channels[]" value="%s" %s /> %s</label>',
							esc_attr( $wsam_ch ),
							checked( in_array( $wsam_ch, $wsam_share_channels, true ), true, false ),
							esc_html( $wsam_label )
						);
					}
					?>
				</td>
			</tr>
			<tr class="wsam-cash-rate-row">
				<th><?php esc_html_e( 'Sharer commission type', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td>
					<select name="share_earn_commission_type">
						<option value="percentage" <?php selected( $settings->get( 'share_earn_commission_type' ), 'percentage' ); ?>><?php esc_html_e( 'Percentage', 'woocommerce-smart-affiliate-manager' ); ?></option>
						<option value="fixed" <?php selected( $settings->get( 'share_earn_commission_type' ), 'fixed' ); ?>><?php esc_html_e( 'Fixed', 'woocommerce-smart-affiliate-manager' ); ?></option>
					</select>
				</td>
			</tr>
			<?php
			?>
			<tr class="wsam-cash-rate-row"><th><?php esc_html_e( 'Sharer commission rate', 'woocommerce-smart-affiliate-manager' ); ?></th><td><input type="number" step="0.01" name="share_earn_commission_rate" value="<?php echo esc_attr( $settings->get( 'share_earn_commission_rate' ) ); ?>" class="regular-text" /></td></tr>
			<?php
			wsam_input_row( $settings, 'share_earn_group_name', __( 'Affiliate group name for sharers', 'woocommerce-smart-affiliate-manager' ), 'text' );
			wsam_input_row( $settings, 'share_earn_max_recipients', __( 'Max email recipients per send', 'woocommerce-smart-affiliate-manager' ) );
			wsam_input_row( $settings, 'share_earn_max_emails_per_day', __( 'Max share emails per customer per day (0 = unlimited)', 'woocommerce-smart-affiliate-manager' ) );
			wsam_input_row( $settings, 'share_earn_heading', __( 'Box heading (blank = "Share &amp; Earn")', 'woocommerce-smart-affiliate-manager' ), 'text' );
			wsam_input_row( $settings, 'share_earn_terms_url', __( 'Programme terms URL (optional)', 'woocommerce-smart-affiliate-manager' ), 'url' );
			?>
			<tr>
				<th><?php esc_html_e( 'Box intro text', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td>
					<textarea name="share_earn_intro" rows="2" class="large-text"><?php echo esc_textarea( $settings->get( 'share_earn_intro' ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Blank uses an automatic sentence that states the current commission rate (or, in points mode, the points the product earns).', 'woocommerce-smart-affiliate-manager' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Share message template', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td>
					<textarea name="share_earn_message_template" rows="2" class="large-text" placeholder="Hi! I thought you might like {product_name} at {store_name}: {link}"><?php echo esc_textarea( $settings->get( 'share_earn_message_template' ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Used for WhatsApp. Placeholders: {product_name}, {product_price}, {store_name}, {link}', 'woocommerce-smart-affiliate-manager' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Share email subject', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td>
					<textarea name="share_earn_email_subject" rows="1" class="large-text" placeholder="{sender} thought you would like {product_name}"><?php echo esc_textarea( $settings->get( 'share_earn_email_subject' ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Placeholders: {sender}, {product_name}, {store_name}', 'woocommerce-smart-affiliate-manager' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Share email intro', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td>
					<textarea name="share_earn_email_intro" rows="2" class="large-text" placeholder="{sender} shared this with you from {store_name}."><?php echo esc_textarea( $settings->get( 'share_earn_email_intro' ) ); ?></textarea>
				</td>
			</tr>
		</table>
		<p class="description" style="max-width:760px;">
			<?php
			printf(
				/* translators: %s: shortcode. */
				esc_html__( 'Place the share box anywhere with the shortcode %s. Customers cannot email a share to their own address, and the self-referral check below blocks commission when the order is placed on their own account or with an email matching their account or payout address. An order placed with a completely different account and email cannot be detected automatically, so review flagged referrals before approving.', 'woocommerce-smart-affiliate-manager' ),
				'<code>[wsam_share_earn]</code>'
			);
			?>
		</p>
		<script>
		( function () {
			var sel = document.getElementById( 'wsam_share_earn_reward' );
			if ( ! sel ) { return; }
			function sync() {
				var pts = 'points' === sel.value || 'loyalty' === sel.value || 'yith' === sel.value;
				document.querySelectorAll( '.wsam-points-row' ).forEach( function ( r ) { r.style.display = pts ? '' : 'none'; } );
				// Smart Loyalty points use Smart Loyalty's own points value.
				document.querySelectorAll( '.wsam-ppc-row' ).forEach( function ( r ) { r.style.display = ( 'points' === sel.value || 'yith' === sel.value ) ? '' : 'none'; } );
				document.querySelectorAll( '.wsam-cash-rate-row' ).forEach( function ( r ) { r.style.display = pts ? 'none' : ''; } );
			}
			sel.addEventListener( 'change', sync );
			sync();
		} )();
		</script>

		</div>

		<div class="wsam-settings-panel" id="wsam-tab-store-credit" data-tab="store-credit">
		<h2><?php esc_html_e( 'Store Credit', 'woocommerce-smart-affiliate-manager' ); ?></h2>
		<p class="description" style="max-width:760px;">
			<?php
			printf(
				/* translators: %s: link to the Store Credit screen. */
				esc_html__( 'Controls the credit balance sharers earn and spend. See totals and the full ledger on the %s screen.', 'woocommerce-smart-affiliate-manager' ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=wsam-credits' ) ) . '">' . esc_html__( 'Store Credit', 'woocommerce-smart-affiliate-manager' ) . '</a>'
			);
			?>
		</p>
		<table class="form-table">
			<?php
			wsam_checkbox_row( $settings, 'credit_allow_redemption', __( 'Let customers spend credit at checkout', 'woocommerce-smart-affiliate-manager' ) );
			wsam_checkbox_row( $settings, 'credit_auto_apply', __( 'Apply credit automatically at the cart', 'woocommerce-smart-affiliate-manager' ) );
			wsam_input_row( $settings, 'credit_hold_days', __( 'Hold new rewards for (days, 0 = spendable immediately)', 'woocommerce-smart-affiliate-manager' ) );
			wsam_input_row( $settings, 'credit_expiry_days', __( 'Credit expires after (days, 0 = never)', 'woocommerce-smart-affiliate-manager' ) );
			wsam_input_row( $settings, 'credit_label', __( 'Label shown to customers (blank = "Store credit")', 'woocommerce-smart-affiliate-manager' ), 'text' );
			wsam_checkbox_row( $settings, 'credit_hide_bank_fields', __( 'Hide bank / PayPal fields from credit-only sharers', 'woocommerce-smart-affiliate-manager' ) );
			?>
		</table>
		<p class="description" style="max-width:760px;">
			<?php
			printf(
				/* translators: %s: shortcode. */
				esc_html__( 'Credit is applied at the cart and checkout as a reduction of the order total, capped at what is owed. Leave "Apply credit automatically" on if you use the block-based cart or checkout — those templates have no place for an Apply button, so automatic is the only way credit can be spent there. Customers see their balance in My Account > Store credit, and %s shows it on any page. Expiry runs from the moment each reward is granted; changing the window only affects new rewards.', 'woocommerce-smart-affiliate-manager' ),
				'<code>[wsam_store_credit]</code>'
			);
			?>
		</p>

		</div>

		<div class="wsam-settings-panel" id="wsam-tab-payouts" data-tab="payouts">
		<h2><?php esc_html_e( 'Payouts', 'woocommerce-smart-affiliate-manager' ); ?></h2>
		<table class="form-table">
			<?php wsam_input_row( $settings, 'minimum_payout', __( 'Minimum payout amount', 'woocommerce-smart-affiliate-manager' ) ); ?>
			<tr><th><?php esc_html_e( 'Payout instructions', 'woocommerce-smart-affiliate-manager' ); ?></th><td><textarea name="payout_instructions" rows="3" class="large-text"><?php echo esc_textarea( $settings->get( 'payout_instructions' ) ); ?></textarea></td></tr>
		</table>

		</div>

		<div class="wsam-settings-panel" id="wsam-tab-emails" data-tab="emails">
		<h2 id="wsam-emails"><?php esc_html_e( 'Emails', 'woocommerce-smart-affiliate-manager' ); ?></h2>
		<?php
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['wsam_test'] ) ) :
			$wsam_test_ok = 'sent' === sanitize_key( wp_unslash( $_GET['wsam_test'] ) );
			$wsam_test_to = isset( $_GET['wsam_to'] ) ? sanitize_email( rawurldecode( wp_unslash( $_GET['wsam_to'] ) ) ) : '';
			?>
			<div class="notice <?php echo $wsam_test_ok ? 'notice-success' : 'notice-error'; ?> inline"><p>
				<?php
				echo $wsam_test_ok
					/* translators: %s: email address. */
					? esc_html( sprintf( __( 'Test email sent to %s. Save your changes first if you edited the template — tests use the saved version.', 'woocommerce-smart-affiliate-manager' ), $wsam_test_to ) )
					: esc_html__( 'The test email could not be sent. Check that this site can send mail (an SMTP plugin is recommended).', 'woocommerce-smart-affiliate-manager' );
				?>
			</p></div>
			<?php
		endif;
		// phpcs:enable
		?>
		<table class="form-table">
			<?php
			wsam_checkbox_row( $settings, 'emails_admin_enabled', __( 'Admin notification emails', 'woocommerce-smart-affiliate-manager' ) );
			wsam_checkbox_row( $settings, 'emails_affiliate_enabled', __( 'Affiliate & sharer notification emails', 'woocommerce-smart-affiliate-manager' ) );
			wsam_input_row( $settings, 'admin_email_recipient', __( 'Admin email recipient (blank = site admin)', 'woocommerce-smart-affiliate-manager' ), 'email' );
			?>
			<tr>
				<th><?php esc_html_e( '"From" name', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td>
					<input type="text" name="emails_from_name" value="<?php echo esc_attr( $settings->get( 'emails_from_name' ) ); ?>" class="regular-text" placeholder="<?php echo esc_attr( WSAM_Email::store_name() ); ?>" />
					<p class="description"><?php esc_html_e( 'Shown as the sender in the inbox. Blank = WooCommerce\'s "From" name, else your store name.', 'woocommerce-smart-affiliate-manager' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( '"From" address', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td>
					<input type="email" name="emails_from_address" value="<?php echo esc_attr( $settings->get( 'emails_from_address' ) ); ?>" class="regular-text" placeholder="<?php echo esc_attr( get_option( 'woocommerce_email_from_address', '' ) ); ?>" />
					<p class="description"><?php esc_html_e( 'Use an address on your own domain that your mail server / SMTP plugin is allowed to send from, or messages may go to spam. Blank = WooCommerce\'s "From" address.', 'woocommerce-smart-affiliate-manager' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Footer text', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<td><input type="text" name="emails_footer_text" value="<?php echo esc_attr( $settings->get( 'emails_footer_text' ) ); ?>" class="large-text" placeholder="<?php esc_attr_e( 'Affiliate Program Notification', 'woocommerce-smart-affiliate-manager' ); ?>" /></td>
			</tr>
		</table>

		<h3><?php esc_html_e( 'Email templates', 'woocommerce-smart-affiliate-manager' ); ?></h3>
		<p class="description" style="max-width:760px;">
			<?php esc_html_e( 'Edit the subject and message of each notification. Leave a field blank to use the default (shown greyed out). Messages accept basic HTML; a blank line starts a new paragraph. Placeholders in {curly braces} are replaced when the email is sent.', 'woocommerce-smart-affiliate-manager' ); ?>
		</p>
		<input type="hidden" name="wsam_email_templates_present" value="1" />
		<div class="wsam-email-templates" style="max-width:900px;">
			<?php
			$wsam_common = WSAM_Email::common_placeholders();
			foreach ( WSAM_Email::templates() as $wsam_id => $wsam_tpl ) :
				$wsam_key     = WSAM_Email::PREFIX . $wsam_id;
				$wsam_on      = WSAM_Email::is_template_enabled( $wsam_id );
				$wsam_subject = (string) $settings->get( $wsam_key . '_subject', '' );
				$wsam_body    = (string) $settings->get( $wsam_key . '_body', '' );
				$wsam_custom  = ( '' !== trim( $wsam_subject ) || '' !== trim( $wsam_body ) );
				$wsam_test    = wp_nonce_url( add_query_arg( array( 'action' => 'wsam_test_email', 'tpl' => $wsam_id ), admin_url( 'admin-post.php' ) ), 'wsam_test_email' );
				$wsam_ph      = array_merge( $wsam_common, (array) $wsam_tpl['placeholders'] );
				?>
				<details style="background:#fff;border:1px solid #dcdcde;border-radius:4px;margin:0 0 8px;padding:0 14px;">
					<summary style="cursor:pointer;padding:12px 0;font-weight:600;">
						<?php echo esc_html( $wsam_tpl['label'] ); ?>
						<span style="font-weight:400;color:#646970;">
							&mdash; <?php echo 'admin' === $wsam_tpl['audience'] ? esc_html__( 'to admin', 'woocommerce-smart-affiliate-manager' ) : esc_html__( 'to affiliate / sharer', 'woocommerce-smart-affiliate-manager' ); ?>
							<?php if ( ! $wsam_on ) : ?> &middot; <em><?php esc_html_e( 'off', 'woocommerce-smart-affiliate-manager' ); ?></em><?php endif; ?>
							<?php if ( $wsam_custom ) : ?> &middot; <em><?php esc_html_e( 'customised', 'woocommerce-smart-affiliate-manager' ); ?></em><?php endif; ?>
						</span>
					</summary>
					<table class="form-table" style="margin-top:0;">
						<tr>
							<th><?php esc_html_e( 'Send this email', 'woocommerce-smart-affiliate-manager' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $wsam_key . '_enabled' ); ?>" value="1" <?php checked( $wsam_on ); ?> /> <?php esc_html_e( 'Enable', 'woocommerce-smart-affiliate-manager' ); ?></label>
								<?php if ( ! empty( $wsam_tpl['note'] ) ) : ?>
									<p class="description"><?php echo esc_html( $wsam_tpl['note'] ); ?></p>
								<?php endif; ?>
							</td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Subject', 'woocommerce-smart-affiliate-manager' ); ?></th>
							<td><input type="text" name="<?php echo esc_attr( $wsam_key . '_subject' ); ?>" value="<?php echo esc_attr( $wsam_subject ); ?>" class="large-text" placeholder="<?php echo esc_attr( $wsam_tpl['subject'] ); ?>" /></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Message', 'woocommerce-smart-affiliate-manager' ); ?></th>
							<td>
								<textarea name="<?php echo esc_attr( $wsam_key . '_body' ); ?>" rows="7" class="large-text code" placeholder="<?php echo esc_attr( $wsam_tpl['body'] ); ?>"><?php echo esc_textarea( $wsam_body ); ?></textarea>
								<p class="description">
									<strong><?php esc_html_e( 'Placeholders:', 'woocommerce-smart-affiliate-manager' ); ?></strong>
									<?php
									$wsam_bits = array();
									foreach ( $wsam_ph as $wsam_tag => $wsam_desc ) {
										$wsam_bits[] = '<code>' . esc_html( $wsam_tag ) . '</code> ' . esc_html( $wsam_desc );
									}
									echo wp_kses_post( implode( ' &middot; ', $wsam_bits ) );
									?>
								</p>
								<p>
									<a class="button" href="<?php echo esc_url( $wsam_test ); ?>"><?php esc_html_e( 'Send me a test', 'woocommerce-smart-affiliate-manager' ); ?></a>
									<?php if ( $wsam_custom ) : ?>
										<span class="description" style="margin-left:8px;"><?php esc_html_e( 'To restore the default, clear both fields and save.', 'woocommerce-smart-affiliate-manager' ); ?></span>
									<?php endif; ?>
								</p>
							</td>
						</tr>
					</table>
				</details>
			<?php endforeach; ?>
		</div>

		</div>

		<div class="wsam-settings-panel" id="wsam-tab-privacy" data-tab="privacy">
		<h2><?php esc_html_e( 'Privacy & Fraud', 'woocommerce-smart-affiliate-manager' ); ?></h2>
		<table class="form-table">
			<?php
			wsam_checkbox_row( $settings, 'hash_ip', __( 'Hash IP addresses (recommended)', 'woocommerce-smart-affiliate-manager' ) );
			wsam_input_row( $settings, 'data_retention_days', __( 'Data retention (days, 0 = forever)', 'woocommerce-smart-affiliate-manager' ) );
			wsam_checkbox_row( $settings, 'allow_self_referral', __( 'Allow self-referrals', 'woocommerce-smart-affiliate-manager' ) );
			wsam_checkbox_row( $settings, 'allow_self_discount', __( 'Allow affiliates to get the customer discount on their own link or coupon', 'woocommerce-smart-affiliate-manager' ) );
			?>
			<tr><th></th><td><p class="description"><?php esc_html_e( 'When unticked, an affiliate who shops through their own link (or uses their own affiliate coupon) pays the normal price: link discounts, discount rules, tier discounts, affiliate-product prices and tier gifts are not applied. The affiliate is recognised by their logged-in account or by a billing email matching their account or payout email. "Allow self-referrals" above controls commission separately.', 'woocommerce-smart-affiliate-manager' ); ?></p></td></tr>
			<?php
			wsam_checkbox_row( $settings, 'delete_data_on_uninstall', __( 'Delete all plugin data on uninstall', 'woocommerce-smart-affiliate-manager' ) );
			?>
		</table>

		</div>

		<p><button type="submit" name="wsam_save_settings" class="button button-primary"><?php esc_html_e( 'Save Settings', 'woocommerce-smart-affiliate-manager' ); ?></button></p>
	</form>
</div>
<style>
	.wsam-settings-tabs { margin-bottom: 0; }
	.wsam-settings-form .wsam-settings-panel > h2:first-child { margin-top: 1.5em; }
	.wsam-settings-form.wsam-tabs-ready .wsam-settings-panel { display: none; }
	.wsam-settings-form.wsam-tabs-ready .wsam-settings-panel.is-active { display: block; }
</style>
<script>
( function () {
	var form = document.querySelector( '.wsam-settings-form' );
	if ( ! form ) { return; }
	var links  = document.querySelectorAll( '.wsam-settings-tabs .nav-tab' );
	var panels = form.querySelectorAll( '.wsam-settings-panel' );
	var field  = document.getElementById( 'wsam-active-tab' );

	function show( tab, push ) {
		var found = false;
		panels.forEach( function ( p ) {
			var on = p.getAttribute( 'data-tab' ) === tab;
			p.classList.toggle( 'is-active', on );
			found = found || on;
		} );
		if ( ! found ) { return show( 'general', push ); }
		links.forEach( function ( a ) {
			a.classList.toggle( 'nav-tab-active', a.getAttribute( 'data-tab' ) === tab );
		} );
		field.value = tab;
		if ( push && window.history && history.replaceState ) {
			var url = new URL( window.location.href );
			url.searchParams.set( 'tab', tab );
			url.searchParams.delete( 'updated' );
			url.hash = '';
			history.replaceState( null, '', url.toString() );
		}
	}

	links.forEach( function ( a ) {
		a.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			show( a.getAttribute( 'data-tab' ), true );
		} );
	} );

	// A field that fails browser validation in a hidden tab: open that tab.
	form.addEventListener( 'invalid', function ( e ) {
		var panel = e.target.closest( '.wsam-settings-panel' );
		if ( panel && ! panel.classList.contains( 'is-active' ) ) {
			show( panel.getAttribute( 'data-tab' ), true );
		}
	}, true );

	var start = form.getAttribute( 'data-active-tab' ) || 'general';
	if ( '#wsam-emails' === window.location.hash ) { start = 'emails'; }
	form.classList.add( 'wsam-tabs-ready' );
	show( start, false );
} )();
</script>
