<?php
/**
 * Affiliate registration form template.
 *
 * @package WSAM
 * @var array|null $notice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wsam-portal wsam-registration">
	<h3><?php esc_html_e( 'Become an Affiliate', 'woocommerce-smart-affiliate-manager' ); ?></h3>

	<?php if ( $notice ) : ?>
		<div class="wsam-notice wsam-notice-<?php echo esc_attr( $notice['type'] ); ?>"><?php echo esc_html( $notice['message'] ); ?></div>
	<?php endif; ?>

	<form method="post" class="wsam-form">
		<?php wp_nonce_field( 'wsam_registration', 'wsam_registration_nonce' ); ?>

		<?php // Honeypot: hidden from real users; bots that fill it are rejected. ?>
		<div class="wsam-hp" aria-hidden="true" style="position:absolute;left:-9999px;top:-9999px;height:0;overflow:hidden;">
			<label><?php esc_html_e( 'Leave this field empty', 'woocommerce-smart-affiliate-manager' ); ?>
				<input type="text" name="wsam_hp" tabindex="-1" autocomplete="off" value="" /></label>
		</div>

		<p><label><?php esc_html_e( 'Full name', 'woocommerce-smart-affiliate-manager' ); ?> *<br>
			<input type="text" name="full_name" required /></label></p>

		<p><label><?php esc_html_e( 'Email', 'woocommerce-smart-affiliate-manager' ); ?> *<br>
			<input type="email" name="email" required /></label></p>

		<p><label><?php esc_html_e( 'Website / Social media URL', 'woocommerce-smart-affiliate-manager' ); ?><br>
			<input type="url" name="website" /></label></p>

		<p><label><?php esc_html_e( 'Phone number', 'woocommerce-smart-affiliate-manager' ); ?><br>
			<input type="text" name="phone" /></label></p>

		<p><label><?php esc_html_e( 'Payment email (PayPal)', 'woocommerce-smart-affiliate-manager' ); ?><br>
			<input type="email" name="payment_email" /></label></p>

		<p><label><?php esc_html_e( 'Bank name', 'woocommerce-smart-affiliate-manager' ); ?><br>
			<input type="text" name="bank_name" /></label></p>

		<p><label><?php esc_html_e( 'Bank account name', 'woocommerce-smart-affiliate-manager' ); ?><br>
			<input type="text" name="bank_account_name" /></label></p>

		<p><label><?php esc_html_e( 'Bank account number', 'woocommerce-smart-affiliate-manager' ); ?><br>
			<input type="text" name="bank_account_number" /></label></p>

		<p><label><?php esc_html_e( 'Reason for joining', 'woocommerce-smart-affiliate-manager' ); ?><br>
			<textarea name="reason" rows="3"></textarea></label></p>

		<p><label><input type="checkbox" name="agree_terms" value="1" required /> <?php esc_html_e( 'I agree to the affiliate program terms.', 'woocommerce-smart-affiliate-manager' ); ?></label></p>

		<p><button type="submit" name="wsam_register" class="wsam-btn"><?php esc_html_e( 'Submit Application', 'woocommerce-smart-affiliate-manager' ); ?></button></p>
	</form>
</div>
