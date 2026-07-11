<?php
/**
 * Referrals list view.
 *
 * @package WSAM
 * @var WSAM_Referrals_List_Table $table
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$export_url = wp_nonce_url( add_query_arg( array( 'wsam_export' => 'referrals' ), admin_url( 'admin.php?page=wsam-referrals' ) ), 'wsam_export' );
?>
<div class="wrap wsam-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Referrals', 'woocommerce-smart-affiliate-manager' ); ?></h1>
	<a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action"><?php esc_html_e( 'Export CSV', 'woocommerce-smart-affiliate-manager' ); ?></a>
	<hr class="wp-header-end" />
	<form method="post">
		<?php
		wp_nonce_field( 'bulk-referrals' );
		$table->display();
		?>
	</form>
</div>
