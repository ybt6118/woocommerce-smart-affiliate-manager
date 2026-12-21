<?php
/**
 * Link generator template (form + link list).
 *
 * @package WSAM
 * @var object            $affiliate
 * @var WSAM_Settings     $settings
 * @var array             $links
 * @var WSAM_Link_Manager $link_manager
 * @var array|null        $notice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$allow_product  = $settings->is_enabled( 'allow_product_links' );
$allow_category = $settings->is_enabled( 'allow_category_links' );
$allow_discount = $settings->is_enabled( 'enable_discount_links' );
$allow_slug     = $settings->is_enabled( 'allow_custom_slugs' );

$affiliate_model = new WSAM_Affiliate();
$referral_code   = $affiliate_model->referral_code( $affiliate );
$max_links       = $affiliate_model->max_links( $affiliate );
$used_links      = $affiliate_model->link_count( $affiliate->id, true );
$can_create      = $affiliate_model->can_create_link( $affiliate );

// Per-affiliate product/category curation. When the admin has assigned
// specific products/categories to this affiliate, the link generator is
// restricted to those; otherwise all products/categories remain available.
$ap                 = new WSAM_Affiliate_Products();
$has_assignments    = $ap->has_assignments( $affiliate->id );
// Affiliates may ONLY build product/category links for the items the admin has
// assigned to them. If nothing is assigned, only store-wide links are offered.
$allowed_products   = $ap->allowed_ids( $affiliate->id, 'product' );
$allowed_categories = $ap->allowed_ids( $affiliate->id, 'category' );
$show_product       = $allow_product && ! empty( $allowed_products );
$show_category      = $allow_category && ! empty( $allowed_categories );
?>
<div class="wsam-portal wsam-link-generator">
	<?php if ( ! empty( $notice ) ) : ?>
		<div class="wsam-notice wsam-notice-<?php echo esc_attr( $notice['type'] ); ?>"><?php echo esc_html( $notice['message'] ); ?></div>
	<?php endif; ?>

	<h3><?php esc_html_e( 'Create a Link', 'woocommerce-smart-affiliate-manager' ); ?></h3>

	<?php if ( $max_links > 0 ) : ?>
		<p class="wsam-quota">
			<?php
			printf(
				/* translators: 1: used links, 2: max links */
				esc_html__( 'You have created %1$d of %2$d allowed links.', 'woocommerce-smart-affiliate-manager' ),
				(int) $used_links,
				(int) $max_links
			);
			?>
		</p>
	<?php endif; ?>

	<?php if ( ! $can_create ) : ?>
		<div class="wsam-notice wsam-notice-error"><?php esc_html_e( 'You cannot create more links right now. You may have reached your link limit — disable an existing link to free up a slot.', 'woocommerce-smart-affiliate-manager' ); ?></div>
	<?php else : ?>
	<form method="post" class="wsam-form wsam-linkform">
		<?php wp_nonce_field( 'wsam_generate_link', 'wsam_link_nonce' ); ?>

		<p><label><?php esc_html_e( 'Link type', 'woocommerce-smart-affiliate-manager' ); ?><br>
			<select name="link_type" class="wsam-link-type">
				<option value="store"><?php esc_html_e( 'Store-wide', 'woocommerce-smart-affiliate-manager' ); ?></option>
				<?php if ( $show_product ) : ?><option value="product"><?php esc_html_e( 'Specific product', 'woocommerce-smart-affiliate-manager' ); ?></option><?php endif; ?>
				<?php if ( $show_category ) : ?><option value="category"><?php esc_html_e( 'Product category', 'woocommerce-smart-affiliate-manager' ); ?></option><?php endif; ?>
			</select></label></p>

		<?php if ( $has_assignments ) : ?>
			<p class="wsam-assignment-note"><small><?php esc_html_e( 'You can create links for the products and categories assigned to you by the store, plus store-wide links.', 'woocommerce-smart-affiliate-manager' ); ?></small></p>
		<?php endif; ?>

		<?php if ( $show_product ) : ?>
		<p class="wsam-field-product" style="display:none;"><label><?php esc_html_e( 'Product', 'woocommerce-smart-affiliate-manager' ); ?><br>
			<select name="product_id">
				<option value=""><?php esc_html_e( '— Select product —', 'woocommerce-smart-affiliate-manager' ); ?></option>
				<?php
				foreach ( $allowed_products as $pid ) {
					$p = wc_get_product( $pid );
					if ( $p ) {
						printf( '<option value="%d">%s</option>', (int) $pid, esc_html( $p->get_name() ) );
					}
				}
				?>
			</select></label></p>
		<?php endif; ?>

		<?php if ( $show_category ) : ?>
		<p class="wsam-field-category" style="display:none;"><label><?php esc_html_e( 'Category', 'woocommerce-smart-affiliate-manager' ); ?><br>
			<select name="category_id">
				<option value=""><?php esc_html_e( '— Select category —', 'woocommerce-smart-affiliate-manager' ); ?></option>
				<?php
				foreach ( $allowed_categories as $cid ) {
					$term = get_term( $cid, 'product_cat' );
					if ( $term && ! is_wp_error( $term ) ) {
						printf( '<option value="%d">%s</option>', (int) $cid, esc_html( $term->name ) );
					}
				}
				?>
			</select>
		</label></p>
		<?php endif; ?>

		<?php // Customer discounts are configured by the store admin in the backend (Discount Rules), not by affiliates. ?>

		<?php if ( $allow_slug ) : ?>
		<p><label><?php esc_html_e( 'Custom link name (optional)', 'woocommerce-smart-affiliate-manager' ); ?><br>
			<input type="text" name="custom_slug" placeholder="<?php esc_attr_e( 'e.g. my-beverages', 'woocommerce-smart-affiliate-manager' ); ?>" />
			<small>
				<?php
				printf(
					/* translators: %s: the store URL prefix, e.g. yourstore.com/. */
					esc_html__( 'Your link will be %s followed by this name. Leave blank and we\'ll create a clean name for you. Letters, numbers and dashes only.', 'woocommerce-smart-affiliate-manager' ),
					esc_html( trailingslashit( home_url( '/' ) ) )
				);
				?>
			</small></label></p>
		<?php endif; ?>

		<p><button type="submit" name="wsam_generate_link" class="wsam-btn"><?php esc_html_e( 'Generate Link', 'woocommerce-smart-affiliate-manager' ); ?></button></p>
	</form>
	<?php endif; ?>

	<?php
	// Read-only view of the products/categories (and any discount) the store
	// has assigned to this affiliate.
	if ( $has_assignments ) :
		$assigned_rows = $ap->display_rows( $affiliate->id );
		?>
		<h3><?php esc_html_e( 'Products Assigned to You', 'woocommerce-smart-affiliate-manager' ); ?></h3>
		<p class="wsam-assigned-intro"><small><?php esc_html_e( 'The store has made these products and categories available for you to promote. Any customer discount shown is applied automatically when someone buys through your link.', 'woocommerce-smart-affiliate-manager' ); ?></small></p>
		<table class="wsam-table wsam-assigned-table">
			<thead><tr>
				<th class="wsam-col-type"><?php esc_html_e( 'Type', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Product / Category', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Customer discount', 'woocommerce-smart-affiliate-manager' ); ?></th>
			</tr></thead>
			<tbody>
				<?php if ( empty( $assigned_rows ) ) : ?>
					<tr><td colspan="3" class="wsam-empty-cell"><?php esc_html_e( 'No specific products assigned yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $assigned_rows as $ar ) : ?>
						<tr>
							<td class="wsam-col-type" data-label="<?php esc_attr_e( 'Type', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo esc_html( $ar['type'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'Product / Category', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo esc_html( $ar['label'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'Customer discount', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo esc_html( $ar['discount'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<h3><?php esc_html_e( 'Your Links', 'woocommerce-smart-affiliate-manager' ); ?></h3>

	<?php if ( $links ) : ?>
	<form method="post" class="wsam-links-form">
		<?php wp_nonce_field( 'wsam_link_action', 'wsam_link_nonce_action' ); ?>

		<div class="wsam-bulk-bar">
			<select name="bulk_action" class="wsam-bulk-action" aria-label="<?php esc_attr_e( 'Bulk action', 'woocommerce-smart-affiliate-manager' ); ?>">
				<option value=""><?php esc_html_e( 'Bulk actions', 'woocommerce-smart-affiliate-manager' ); ?></option>
				<option value="enable"><?php esc_html_e( 'Enable', 'woocommerce-smart-affiliate-manager' ); ?></option>
				<option value="disable"><?php esc_html_e( 'Disable', 'woocommerce-smart-affiliate-manager' ); ?></option>
				<option value="delete"><?php esc_html_e( 'Delete', 'woocommerce-smart-affiliate-manager' ); ?></option>
			</select>
			<button type="submit" name="wsam_bulk_apply" value="1" class="wsam-btn-mini wsam-bulk-apply"><?php esc_html_e( 'Apply', 'woocommerce-smart-affiliate-manager' ); ?></button>
			<span class="wsam-bulk-count" aria-live="polite"></span>
		</div>

		<table class="wsam-table wsam-links-table">
			<thead><tr>
				<th class="wsam-col-check"><label class="wsam-select-all-label"><input type="checkbox" class="wsam-select-all" aria-label="<?php esc_attr_e( 'Select all', 'woocommerce-smart-affiliate-manager' ); ?>" /><span class="wsam-mobile-only" aria-hidden="true"><?php esc_html_e( 'Select all', 'woocommerce-smart-affiliate-manager' ); ?></span></label></th>
				<th class="wsam-col-type"><?php esc_html_e( 'Type', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th class="wsam-col-url"><?php esc_html_e( 'URL', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Clicks', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Conv.', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th><?php esc_html_e( 'Status', 'woocommerce-smart-affiliate-manager' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $links as $link ) : ?>
				<?php $url = $link_manager->build_url( $link, $referral_code ); ?>
				<tr>
					<td class="wsam-col-check" data-label="<?php esc_attr_e( 'Select', 'woocommerce-smart-affiliate-manager' ); ?>"><input type="checkbox" class="wsam-row-check" name="link_ids[]" value="<?php echo (int) $link->id; ?>" aria-label="<?php esc_attr_e( 'Select link', 'woocommerce-smart-affiliate-manager' ); ?>" /></td>
					<td class="wsam-col-type" data-label="<?php esc_attr_e( 'Type', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo esc_html( ucfirst( $link->link_type ) ); ?></td>
					<td class="wsam-col-url" data-label="<?php esc_attr_e( 'URL', 'woocommerce-smart-affiliate-manager' ); ?>">
						<div class="wsam-link-row">
							<input type="text" class="wsam-copy-input" readonly value="<?php echo esc_attr( $url ); ?>" />
							<button type="button" class="wsam-copy-btn" data-clip="<?php echo esc_attr( $url ); ?>"><?php esc_html_e( 'Copy', 'woocommerce-smart-affiliate-manager' ); ?></button>
						</div>
					</td>
					<td data-label="<?php esc_attr_e( 'Clicks', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo (int) $link->clicks_count; ?></td>
					<td data-label="<?php esc_attr_e( 'Conversions', 'woocommerce-smart-affiliate-manager' ); ?>"><?php echo (int) $link->conversions_count; ?></td>
					<td data-label="<?php esc_attr_e( 'Status', 'woocommerce-smart-affiliate-manager' ); ?>">
						<span class="wsam-status wsam-status-<?php echo esc_attr( $link->status ); ?>"><?php echo esc_html( ucfirst( $link->status ) ); ?></span>
					</td>
					<td class="wsam-col-actions">
						<div class="wsam-link-actions">
							<?php if ( 'active' === $link->status ) : ?>
								<button type="submit" name="wsam_disable_link" value="<?php echo (int) $link->id; ?>" class="wsam-btn-mini"><?php esc_html_e( 'Disable', 'woocommerce-smart-affiliate-manager' ); ?></button>
							<?php else : ?>
								<button type="submit" name="wsam_enable_link" value="<?php echo (int) $link->id; ?>" class="wsam-btn-mini wsam-btn-mini-primary"><?php esc_html_e( 'Enable', 'woocommerce-smart-affiliate-manager' ); ?></button>
							<?php endif; ?>
							<button type="submit" name="wsam_delete_link" value="<?php echo (int) $link->id; ?>" class="wsam-btn-link wsam-row-delete"><?php esc_html_e( 'Delete', 'woocommerce-smart-affiliate-manager' ); ?></button>
						</div>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</form>
	<?php else : ?>
		<p class="wsam-empty"><?php esc_html_e( 'No links yet.', 'woocommerce-smart-affiliate-manager' ); ?></p>
	<?php endif; ?>
</div>
