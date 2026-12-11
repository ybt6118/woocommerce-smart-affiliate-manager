<?php
/**
 * Previous / Next buttons for the affiliate's history tables.
 *
 * @package WSAM
 * @var array $wsam_pager param, page, pages, total.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( $wsam_pager['pages'] < 2 ) {
	return;
}
?>
<div class="wsam-pager">
	<?php if ( $wsam_pager['page'] > 1 ) : ?>
		<a class="wsam-pager-link" href="<?php echo esc_url( add_query_arg( $wsam_pager['param'], $wsam_pager['page'] - 1 ) . '#reports' ); ?>">&laquo; <?php esc_html_e( 'Previous', 'woocommerce-smart-affiliate-manager' ); ?></a>
	<?php endif; ?>
	<span class="wsam-pager-info">
		<?php
		/* translators: 1: current page, 2: number of pages, 3: number of records */
		echo esc_html( sprintf( __( 'Page %1$d of %2$d (%3$d records)', 'woocommerce-smart-affiliate-manager' ), $wsam_pager['page'], $wsam_pager['pages'], $wsam_pager['total'] ) );
		?>
	</span>
	<?php if ( $wsam_pager['page'] < $wsam_pager['pages'] ) : ?>
		<a class="wsam-pager-link" href="<?php echo esc_url( add_query_arg( $wsam_pager['param'], $wsam_pager['page'] + 1 ) . '#reports' ); ?>"><?php esc_html_e( 'Next', 'woocommerce-smart-affiliate-manager' ); ?> &raquo;</a>
	<?php endif; ?>
</div>
