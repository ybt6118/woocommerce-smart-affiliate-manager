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

	<form method="post">
		<?php wp_nonce_field( 'wsam_settings' ); ?>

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
			wsam_checkbox_row( $settings, 'auto_approve_referrals', __( 'Auto-approve referrals', 'woocommerce-smart-affiliate-manager' ) );
			?>
		</table>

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
		</table>

		<h2><?php esc_html_e( 'Payouts', 'woocommerce-smart-affiliate-manager' ); ?></h2>
		<table class="form-table">
			<?php wsam_input_row( $settings, 'minimum_payout', __( 'Minimum payout amount', 'woocommerce-smart-affiliate-manager' ) ); ?>
			<tr><th><?php esc_html_e( 'Payout instructions', 'woocommerce-smart-affiliate-manager' ); ?></th><td><textarea name="payout_instructions" rows="3" class="large-text"><?php echo esc_textarea( $settings->get( 'payout_instructions' ) ); ?></textarea></td></tr>
		</table>

		<h2><?php esc_html_e( 'Emails', 'woocommerce-smart-affiliate-manager' ); ?></h2>
		<table class="form-table">
			<?php
			wsam_checkbox_row( $settings, 'emails_admin_enabled', __( 'Admin notification emails', 'woocommerce-smart-affiliate-manager' ) );
			wsam_checkbox_row( $settings, 'emails_affiliate_enabled', __( 'Affiliate notification emails', 'woocommerce-smart-affiliate-manager' ) );
			wsam_input_row( $settings, 'admin_email_recipient', __( 'Admin email recipient (blank = site admin)', 'woocommerce-smart-affiliate-manager' ), 'email' );
			?>
		</table>

		<h2><?php esc_html_e( 'Privacy & Fraud', 'woocommerce-smart-affiliate-manager' ); ?></h2>
		<table class="form-table">
			<?php
			wsam_checkbox_row( $settings, 'hash_ip', __( 'Hash IP addresses (recommended)', 'woocommerce-smart-affiliate-manager' ) );
			wsam_input_row( $settings, 'data_retention_days', __( 'Data retention (days, 0 = forever)', 'woocommerce-smart-affiliate-manager' ) );
			wsam_checkbox_row( $settings, 'allow_self_referral', __( 'Allow self-referrals', 'woocommerce-smart-affiliate-manager' ) );
			wsam_checkbox_row( $settings, 'delete_data_on_uninstall', __( 'Delete all plugin data on uninstall', 'woocommerce-smart-affiliate-manager' ) );
			?>
		</table>

		<p><button type="submit" name="wsam_save_settings" class="button button-primary"><?php esc_html_e( 'Save Settings', 'woocommerce-smart-affiliate-manager' ); ?></button></p>
	</form>
</div>
