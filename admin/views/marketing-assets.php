<?php
/**
 * Marketing assets view.
 *
 * @package WSAM
 * @var array $assets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap wsam-wrap">
	<h1><?php esc_html_e( 'Marketing Assets', 'woocommerce-smart-affiliate-manager' ); ?></h1>

	<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Asset saved.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
	<?php endif; ?>

	<div class="wsam-add-affiliate">
		<h2><?php esc_html_e( 'Add Asset', 'woocommerce-smart-affiliate-manager' ); ?></h2>
		<form method="post">
			<?php wp_nonce_field( 'wsam_save_asset' ); ?>
			<table class="form-table">
				<tr><th><label><?php esc_html_e( 'Title', 'woocommerce-smart-affiliate-manager' ); ?></label></th><td><input type="text" name="asset_title" class="regular-text" required /></td></tr>
				<tr>
					<th><label><?php esc_html_e( 'Type', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
					<td>
						<select name="asset_type">
							<option value="banner"><?php esc_html_e( 'Banner Image', 'woocommerce-smart-affiliate-manager' ); ?></option>
							<option value="text"><?php esc_html_e( 'Text Link', 'woocommerce-smart-affiliate-manager' ); ?></option>
							<option value="html"><?php esc_html_e( 'HTML Snippet', 'woocommerce-smart-affiliate-manager' ); ?></option>
							<option value="copy"><?php esc_html_e( 'Promotion Copy', 'woocommerce-smart-affiliate-manager' ); ?></option>
							<option value="social"><?php esc_html_e( 'Social Caption', 'woocommerce-smart-affiliate-manager' ); ?></option>
						</select>
					</td>
				</tr>
				<tr><th><label><?php esc_html_e( 'Image URL', 'woocommerce-smart-affiliate-manager' ); ?></label></th><td><input type="url" name="asset_image" class="regular-text" /></td></tr>
				<tr><th><label><?php esc_html_e( 'Content', 'woocommerce-smart-affiliate-manager' ); ?></label></th><td><textarea name="asset_content" rows="4" class="large-text"></textarea></td></tr>
			</table>
			<p><button type="submit" name="wsam_save_asset" class="button button-primary"><?php esc_html_e( 'Save Asset', 'woocommerce-smart-affiliate-manager' ); ?></button></p>
		</form>
	</div>

	<h2><?php esc_html_e( 'Existing Assets', 'woocommerce-smart-affiliate-manager' ); ?></h2>
	<table class="widefat striped">
		<thead><tr><th><?php esc_html_e( 'Title', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Type', 'woocommerce-smart-affiliate-manager' ); ?></th><th><?php esc_html_e( 'Preview', 'woocommerce-smart-affiliate-manager' ); ?></th></tr></thead>
		<tbody>
		<?php if ( $assets ) : ?>
			<?php foreach ( $assets as $asset ) : ?>
				<tr>
					<td><?php echo esc_html( $asset['title'] ); ?></td>
					<td><?php echo esc_html( ucfirst( $asset['type'] ) ); ?></td>
					<td>
						<?php if ( ! empty( $asset['image'] ) ) : ?>
							<img src="<?php echo esc_url( $asset['image'] ); ?>" style="max-width:120px;height:auto;" alt="" />
						<?php else : ?>
							<code><?php echo esc_html( wp_trim_words( $asset['content'], 12 ) ); ?></code>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		<?php else : ?>
			<tr><td colspan="3"><?php esc_html_e( 'No assets yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
		<?php endif; ?>
		</tbody>
	</table>
</div>
