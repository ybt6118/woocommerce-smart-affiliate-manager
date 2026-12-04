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

		<?php
		$wsam_logged_in = is_user_logged_in();
		$wsam_user      = $wsam_logged_in ? wp_get_current_user() : null;
		?>

		<?php if ( ! $wsam_logged_in ) : ?>
			<p class="wsam-login-hint"><?php esc_html_e( 'Already have an account on this store?', 'woocommerce-smart-affiliate-manager' ); ?>
				<a href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>"><?php esc_html_e( 'Log in first', 'woocommerce-smart-affiliate-manager' ); ?></a></p>
		<?php endif; ?>

		<p><label><?php esc_html_e( 'Full name', 'woocommerce-smart-affiliate-manager' ); ?> *<br>
			<input type="text" name="full_name" required autocomplete="name" value="<?php echo $wsam_user ? esc_attr( $wsam_user->display_name ) : ''; ?>" /></label></p>

		<p><label><?php esc_html_e( 'Email', 'woocommerce-smart-affiliate-manager' ); ?> *<br>
			<input type="email" name="email" required autocomplete="email" value="<?php echo $wsam_user ? esc_attr( $wsam_user->user_email ) : ''; ?>" <?php echo $wsam_user ? 'readonly' : ''; ?> /></label></p>

		<?php if ( ! $wsam_logged_in ) : ?>
			<p><label><?php esc_html_e( 'Password', 'woocommerce-smart-affiliate-manager' ); ?> *<br>
				<input type="password" name="wsam_password" required minlength="8" autocomplete="new-password" /></label>
				<small><?php esc_html_e( 'At least 8 characters. You will use your email and this password to log in.', 'woocommerce-smart-affiliate-manager' ); ?></small></p>

			<p><label><?php esc_html_e( 'Confirm password', 'woocommerce-smart-affiliate-manager' ); ?> *<br>
				<input type="password" name="wsam_password_confirm" required minlength="8" autocomplete="new-password" /></label></p>
		<?php endif; ?>

		<p><label><?php esc_html_e( 'Website / Social media link', 'woocommerce-smart-affiliate-manager' ); ?> *<br>
			<input type="text" name="website" required inputmode="url" autocomplete="url" placeholder="<?php esc_attr_e( 'e.g. instagram.com/yourname', 'woocommerce-smart-affiliate-manager' ); ?>" value="<?php echo isset( $_POST['website'] ) ? esc_attr( sanitize_text_field( wp_unslash( $_POST['website'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification ?>" /></label></p>

		<p><label><?php esc_html_e( 'Mobile number', 'woocommerce-smart-affiliate-manager' ); ?> *<br>
			<input type="tel" name="phone" required inputmode="tel" autocomplete="tel" pattern="[0-9+ \-]{8,20}" title="<?php esc_attr_e( 'Please enter a valid mobile number (e.g. 012-345 6789).', 'woocommerce-smart-affiliate-manager' ); ?>" placeholder="<?php esc_attr_e( 'e.g. 012-345 6789', 'woocommerce-smart-affiliate-manager' ); ?>" value="<?php echo isset( $_POST['phone'] ) ? esc_attr( sanitize_text_field( wp_unslash( $_POST['phone'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification ?>" /></label></p>

		<?php
		// phpcs:ignore WordPress.Security.NonceVerification -- re-filling the form after an error.
		$wsam_payment_email = isset( $_POST['payment_email'] ) ? sanitize_email( wp_unslash( $_POST['payment_email'] ) ) : ( $wsam_user ? $wsam_user->user_email : '' );
		?>
		<p><label><?php esc_html_e( 'Payment email', 'woocommerce-smart-affiliate-manager' ); ?> *<br>
			<input type="email" name="payment_email" required autocomplete="email" value="<?php echo esc_attr( $wsam_payment_email ); ?>" /></label>
			<small><?php esc_html_e( 'We send commission and payout notices to this email. It can be the same as your login email.', 'woocommerce-smart-affiliate-manager' ); ?></small></p>

		<p><label><?php esc_html_e( 'Bank name', 'woocommerce-smart-affiliate-manager' ); ?> *<br>
			<input type="text" name="bank_name" required value="<?php echo isset( $_POST['bank_name'] ) ? esc_attr( sanitize_text_field( wp_unslash( $_POST['bank_name'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification ?>" /></label></p>

		<p><label><?php esc_html_e( 'Bank account name', 'woocommerce-smart-affiliate-manager' ); ?> *<br>
			<input type="text" name="bank_account_name" required value="<?php echo isset( $_POST['bank_account_name'] ) ? esc_attr( sanitize_text_field( wp_unslash( $_POST['bank_account_name'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification ?>" /></label></p>

		<p><label><?php esc_html_e( 'Bank account number', 'woocommerce-smart-affiliate-manager' ); ?> *<br>
			<input type="text" name="bank_account_number" required inputmode="numeric" pattern="[0-9 \-]{6,30}" title="<?php esc_attr_e( 'Numbers only (spaces and dashes are allowed).', 'woocommerce-smart-affiliate-manager' ); ?>" value="<?php echo isset( $_POST['bank_account_number'] ) ? esc_attr( sanitize_text_field( wp_unslash( $_POST['bank_account_number'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification ?>" /></label></p>

		<p><label><input type="checkbox" name="agree_terms" value="1" required /> <?php esc_html_e( 'I agree to the affiliate program terms.', 'woocommerce-smart-affiliate-manager' ); ?></label></p>

		<p><button type="submit" name="wsam_register" class="wsam-btn"><?php esc_html_e( 'Submit Application', 'woocommerce-smart-affiliate-manager' ); ?></button></p>
	</form>
</div>
