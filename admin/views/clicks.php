<?php
/**
 * Clicks list view.
 *
 * @package WSAM
 * @var WSAM_Clicks_List_Table $table
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$export_url = wp_nonce_url( add_query_arg( array( 'wsam_export' => 'clicks' ), admin_url( 'admin.php?page=wsam-clicks' ) ), 'wsam_export' );
?>
<div class="wrap wsam-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Clicks', 'woocommerce-smart-affiliate-manager' ); ?></h1>
	<a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action"><?php esc_html_e( 'Export CSV', 'woocommerce-smart-affiliate-manager' ); ?></a>
	<hr class="wp-header-end" />
	<form method="get">
		<input type="hidden" name="page" value="wsam-clicks" />
		<?php $table->display(); ?>
	</form>
</div>
