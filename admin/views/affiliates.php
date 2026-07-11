<?php
/**
 * Affiliates list view.
 *
 * @package WSAM
 * @var WSAM_Affiliates_List_Table $table
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$export_url = wp_nonce_url( add_query_arg( array( 'wsam_export' => 'affiliates' ), admin_url( 'admin.php?page=wsam-affiliates' ) ), 'wsam_export' );
?>
<div class="wrap wsam-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Affiliates', 'woocommerce-smart-affiliate-manager' ); ?></h1>
	<a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action"><?php esc_html_e( 'Export CSV', 'woocommerce-smart-affiliate-manager' ); ?></a>
	<hr class="wp-header-end" />

	<?php if ( isset( $_GET['created'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Affiliate created.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Affiliate updated.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
	<?php endif; ?>

	<div class="wsam-add-affiliate">
		<h2><?php esc_html_e( 'Add / Convert Affiliate', 'woocommerce-smart-affiliate-manager' ); ?></h2>
		<form method="post">
			<?php wp_nonce_field( 'wsam_add_affiliate' ); ?>
			<table class="form-table">
				<tr>
					<th><label for="wsam_user_id"><?php esc_html_e( 'WordPress User', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
					<td>
						<?php
						wp_dropdown_users(
							array(
								'name'             => 'user_id',
								'id'               => 'wsam_user_id',
								'show_option_none' => __( '— Select user —', 'woocommerce-smart-affiliate-manager' ),
								'option_none_value'=> 0,
							)
						);
						?>
					</td>
				</tr>
				<tr>
					<th><label><?php esc_html_e( 'Commission', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
					<td>
						<select name="commission_type">
							<option value="percentage"><?php esc_html_e( 'Percentage', 'woocommerce-smart-affiliate-manager' ); ?></option>
							<option value="fixed"><?php esc_html_e( 'Fixed', 'woocommerce-smart-affiliate-manager' ); ?></option>
						</select>
						<input type="number" step="0.01" min="0" name="commission_rate" value="10" />
					</td>
				</tr>
			</table>
			<p><button type="submit" name="wsam_add_affiliate" class="button button-primary"><?php esc_html_e( 'Add Affiliate', 'woocommerce-smart-affiliate-manager' ); ?></button></p>
		</form>
	</div>

	<form method="get">
		<input type="hidden" name="page" value="wsam-affiliates" />
		<?php
		$table->search_box( __( 'Search affiliates', 'woocommerce-smart-affiliate-manager' ), 'wsam-affiliate' );
		?>
	</form>
	<form method="post">
		<?php
		wp_nonce_field( 'bulk-affiliates' );
		$table->display();
		?>
	</form>
</div>
