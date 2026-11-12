<?php
/**
 * Notice shown after "Resend Approval Email".
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
if ( ! isset( $_GET['wsam_resend'] ) ) {
	return;
}
$wsam_resend = sanitize_key( wp_unslash( $_GET['wsam_resend'] ) );
$wsam_class  = 'notice-error';
$wsam_msg    = '';
switch ( $wsam_resend ) {
	case 'sent':
		$wsam_class = 'notice-success';
		$wsam_msg   = __( 'Approval email resent to the affiliate.', 'woocommerce-smart-affiliate-manager' );
		break;
	case 'failed':
		$wsam_msg = __( 'The approval email could not be sent. Please check your site\'s mail settings (e.g. SMTP plugin) and try again.', 'woocommerce-smart-affiliate-manager' );
		break;
	case 'not_approved':
		$wsam_class = 'notice-warning';
		$wsam_msg   = __( 'The approval email was not sent because this affiliate is not approved.', 'woocommerce-smart-affiliate-manager' );
		break;
	case 'no_email':
		$wsam_class = 'notice-warning';
		$wsam_msg   = __( 'The approval email was not sent because this affiliate has no valid email address.', 'woocommerce-smart-affiliate-manager' );
		break;
	case 'bulk':
		$wsam_sent    = isset( $_GET['wsam_resend_sent'] ) ? absint( $_GET['wsam_resend_sent'] ) : 0;
		$wsam_failed  = isset( $_GET['wsam_resend_failed'] ) ? absint( $_GET['wsam_resend_failed'] ) : 0;
		$wsam_skipped = isset( $_GET['wsam_resend_skipped'] ) ? absint( $_GET['wsam_resend_skipped'] ) : 0;
		$wsam_class   = $wsam_failed ? 'notice-warning' : 'notice-success';
		/* translators: 1: sent count, 2: failed count, 3: skipped count */
		$wsam_msg = sprintf( __( 'Approval emails resent: %1$d sent, %2$d failed, %3$d skipped (not approved or no email address).', 'woocommerce-smart-affiliate-manager' ), $wsam_sent, $wsam_failed, $wsam_skipped );
		break;
}
// phpcs:enable
if ( $wsam_msg ) :
	?>
	<div class="notice <?php echo esc_attr( $wsam_class ); ?> is-dismissible"><p><?php echo esc_html( $wsam_msg ); ?></p></div>
	<?php
endif;
