<?php
/**
 * Share & Earn box (product page + [wsam_share_earn] shortcode).
 *
 * @package WSAM
 * @var WSAM_Share_Earn $module
 * @var WSAM_Settings   $settings
 * @var int             $product_id
 * @var string          $status     guest|activate|pending|ready
 * @var string          $url        Trackable share URL (when ready).
 * @var string          $message    Pre-filled share message (when ready).
 * @var array           $channels   Enabled channels.
 * @var array           $labels     Channel labels.
 * @var string          $terms_url
 * @var string          $login_url
 * @var string          $portal_url
 * @var bool            $cash_affiliate Registered affiliate paid in cash, not credit.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wsam-share-earn" data-product="<?php echo esc_attr( $product_id ); ?>" data-status="<?php echo esc_attr( $status ); ?>">

	<div class="wsam-share-head">
		<span class="wsam-share-icon" aria-hidden="true">
			<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.6" y1="10.5" x2="15.4" y2="6.5"/><line x1="8.6" y1="13.5" x2="15.4" y2="17.5"/></svg>
		</span>
		<h3><?php echo esc_html( $module->heading() ); ?></h3>
	</div>

	<?php if ( ! empty( $cash_affiliate ) ) : ?>
		<p class="wsam-share-intro"><?php esc_html_e( 'You are a registered affiliate, so sales through this link earn your usual affiliate commission, paid out through your affiliate account rather than as store credit.', 'woocommerce-smart-affiliate-manager' ); ?></p>
	<?php else : ?>
		<p class="wsam-share-intro"><?php echo esc_html( $module->intro( $product_id ) ); ?></p>
	<?php endif; ?>

	<?php if ( 'guest' === $status ) : ?>

		<p class="wsam-share-guest">
			<a class="wsam-share-btn wsam-share-btn-primary" href="<?php echo esc_url( $login_url ); ?>">
				<?php esc_html_e( 'Log in to share &amp; earn', 'woocommerce-smart-affiliate-manager' ); ?>
			</a>
			<small><?php esc_html_e( 'A free store account is all you need.', 'woocommerce-smart-affiliate-manager' ); ?></small>
		</p>

	<?php elseif ( 'pending' === $status ) : ?>

		<p class="wsam-share-notice"><?php esc_html_e( 'Your affiliate account is not approved yet, so sharing is paused. Please contact the store.', 'woocommerce-smart-affiliate-manager' ); ?></p>

	<?php else : ?>

		<?php if ( 'activate' === $status ) : ?>
			<p class="wsam-share-activate">
				<button type="button" class="wsam-share-btn wsam-share-btn-primary wsam-share-activate-btn">
					<?php esc_html_e( 'Get my share link', 'woocommerce-smart-affiliate-manager' ); ?>
				</button>
			</p>
		<?php endif; ?>

		<div class="wsam-share-body" <?php echo ( 'ready' === $status ) ? '' : 'hidden'; ?>>

			<div class="wsam-share-actions">
				<?php foreach ( $channels as $channel ) : ?>
					<?php if ( 'whatsapp' === $channel ) : ?>
						<a class="wsam-share-btn wsam-share-whatsapp"
							data-channel="whatsapp"
							target="_blank"
							rel="noopener noreferrer"
							href="<?php echo esc_url( 'ready' === $status ? 'https://wa.me/?text=' . rawurlencode( $message ) : '#' ); ?>">
							<svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true"><path d="M17.47 14.38c-.3-.15-1.75-.86-2.02-.96-.27-.1-.47-.15-.67.15-.2.3-.77.96-.95 1.16-.17.2-.35.22-.65.07-.3-.15-1.13-.42-2.15-1.33-.79-.71-1.33-1.58-1.48-1.88-.15-.3-.02-.46.13-.61.15-.15.3-.35.45-.53.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.07-.15-.67-1.6-.92-2.19-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.01-1.04 2.47s1.06 2.87 1.21 3.07c.15.2 2.09 3.2 5.07 4.37 2.98 1.16 2.98.77 3.52.72.54-.05 1.75-.71 2-1.41.25-.7.25-1.28.17-1.41-.07-.12-.27-.2-.57-.35zM12.05 21.5h-.01a9.4 9.4 0 0 1-4.79-1.31l-.34-.2-3.56.93.95-3.47-.22-.36a9.38 9.38 0 0 1-1.44-5.01c0-5.18 4.22-9.4 9.42-9.4 2.51 0 4.87.98 6.64 2.76a9.33 9.33 0 0 1 2.75 6.65c-.01 5.18-4.23 9.41-9.4 9.41zm8-17.42A11.34 11.34 0 0 0 12.05.75C5.79.75.7 5.84.7 12.09c0 2 .52 3.95 1.52 5.67L.6 23.25l5.63-1.47a11.3 11.3 0 0 0 5.81 1.57h.01c6.25 0 11.34-5.09 11.35-11.34 0-3.03-1.18-5.88-3.32-8.02z"/></svg>
							<?php echo esc_html( $labels['whatsapp'] ); ?>
						</a>
					<?php elseif ( 'email' === $channel ) : ?>
						<button type="button" class="wsam-share-btn wsam-share-email-toggle" data-channel="email">
							<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m2 7 10 6 10-6"/></svg>
							<?php echo esc_html( $labels['email'] ); ?>
						</button>
					<?php elseif ( 'copy' === $channel ) : ?>
						<button type="button" class="wsam-share-btn wsam-share-copy" data-channel="copy">
							<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
							<?php echo esc_html( $labels['copy'] ); ?>
						</button>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>

			<div class="wsam-share-linkrow">
				<input type="text" class="wsam-share-url" readonly value="<?php echo esc_attr( $url ); ?>" aria-label="<?php esc_attr_e( 'Your share link', 'woocommerce-smart-affiliate-manager' ); ?>" />
			</div>

			<?php if ( in_array( 'email', $channels, true ) ) : ?>
				<div class="wsam-share-email-form" hidden>
					<label>
						<?php esc_html_e( 'Send to (separate several addresses with commas)', 'woocommerce-smart-affiliate-manager' ); ?>
						<input type="text" class="wsam-share-recipients" placeholder="friend@example.com, another@example.com" />
					</label>
					<label>
						<?php esc_html_e( 'Add a personal note (optional)', 'woocommerce-smart-affiliate-manager' ); ?>
						<textarea class="wsam-share-note" rows="3" maxlength="500"></textarea>
					</label>
					<button type="button" class="wsam-share-btn wsam-share-btn-primary wsam-share-send">
						<?php esc_html_e( 'Send email', 'woocommerce-smart-affiliate-manager' ); ?>
					</button>
				</div>
			<?php endif; ?>

			<p class="wsam-share-feedback" role="status" aria-live="polite"></p>

			<p class="wsam-share-foot">
				<?php if ( $portal_url ) : ?>
					<a href="<?php echo esc_url( $portal_url ); ?>"><?php esc_html_e( 'Track your earnings', 'woocommerce-smart-affiliate-manager' ); ?></a>
				<?php endif; ?>
				<?php if ( $terms_url ) : ?>
					<?php if ( $portal_url ) : ?><span class="wsam-share-sep">&middot;</span><?php endif; ?>
					<a href="<?php echo esc_url( $terms_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Programme terms', 'woocommerce-smart-affiliate-manager' ); ?></a>
				<?php endif; ?>
			</p>
		</div>

	<?php endif; ?>
</div>
