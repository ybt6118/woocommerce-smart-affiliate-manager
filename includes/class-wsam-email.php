<?php
/**
 * Email notifications.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Email
 *
 * Hooks into affiliate/referral/payout lifecycle actions to send notifications.
 */
class WSAM_Email {

	/**
	 * Settings instance.
	 *
	 * @var WSAM_Settings
	 */
	private $settings;

	/**
	 * Constructor: wire lifecycle hooks.
	 */
	public function __construct() {
		$this->settings = new WSAM_Settings();

		add_action( 'wsam_affiliate_created', array( $this, 'on_affiliate_created' ), 10, 2 );
		add_action( 'wsam_affiliate_status_changed', array( $this, 'on_affiliate_status' ), 10, 2 );
		add_action( 'wsam_referral_created', array( $this, 'on_referral_created' ), 10, 2 );
		add_action( 'wsam_referral_status_changed', array( $this, 'on_referral_status' ), 10, 2 );
		add_action( 'wsam_payout_paid', array( $this, 'on_payout_paid' ), 10, 2 );
		add_action( 'wsam_link_status_changed', array( $this, 'on_link_status' ), 10, 2 );
	}

	/**
	 * Whether admin emails are enabled.
	 *
	 * @return bool
	 */
	private function admin_enabled() {
		return $this->settings->is_enabled( 'emails_admin_enabled' );
	}

	/**
	 * Whether affiliate emails are enabled.
	 *
	 * @return bool
	 */
	private function affiliate_enabled() {
		return $this->settings->is_enabled( 'emails_affiliate_enabled' );
	}

	/**
	 * Admin recipient address.
	 *
	 * @return string
	 */
	private function admin_recipient() {
		$to = $this->settings->get( 'admin_email_recipient' );
		return $to ? $to : get_option( 'admin_email' );
	}

	/**
	 * Resolve an affiliate's email address.
	 *
	 * @param object $affiliate Affiliate row.
	 * @return string
	 */
	private function affiliate_email( $affiliate ) {
		if ( ! $affiliate ) {
			return '';
		}
		if ( $affiliate->payment_email ) {
			return $affiliate->payment_email;
		}
		$user = get_userdata( $affiliate->user_id );
		return $user ? $user->user_email : '';
	}

	/**
	 * Send a wrapped HTML email.
	 *
	 * @param string $to      Recipient.
	 * @param string $subject Subject.
	 * @param string $body    HTML body.
	 * @return bool
	 */
	private function send( $to, $subject, $body ) {
		if ( ! is_email( $to ) ) {
			return false;
		}
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );

		$html  = '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;">';
		$html .= '<h2 style="color:#2271b1;">' . esc_html( get_bloginfo( 'name' ) ) . '</h2>';
		$html .= wpautop( wp_kses_post( $body ) );
		$html .= '<hr><p style="font-size:12px;color:#888;">' . esc_html__( 'Affiliate Program Notification', 'woocommerce-smart-affiliate-manager' ) . '</p></div>';

		/**
		 * Filter the outgoing email body.
		 *
		 * @param string $html    Body.
		 * @param string $subject Subject.
		 * @param string $to      Recipient.
		 */
		$html = apply_filters( 'wsam_email_body', $html, $subject, $to );

		return wp_mail( $to, $subject, $html, $headers );
	}

	/**
	 * New affiliate registered -> notify admin.
	 *
	 * @param int   $affiliate_id Affiliate id.
	 * @param array $data         Data.
	 */
	public function on_affiliate_created( $affiliate_id, $data ) {
		if ( ! $this->admin_enabled() ) {
			return;
		}
		$subject = __( 'New affiliate registration', 'woocommerce-smart-affiliate-manager' );
		$body    = sprintf(
			/* translators: %d: affiliate ID */
			__( 'A new affiliate (ID #%d) has registered and is awaiting review.', 'woocommerce-smart-affiliate-manager' ),
			$affiliate_id
		);
		$this->send( $this->admin_recipient(), $subject, $body );
	}

	/**
	 * Affiliate approved / rejected -> notify affiliate.
	 *
	 * @param int    $affiliate_id Affiliate id.
	 * @param string $status       New status.
	 */
	public function on_affiliate_status( $affiliate_id, $status ) {
		if ( ! $this->affiliate_enabled() ) {
			return;
		}
		$affiliate = ( new WSAM_Affiliate() )->get( $affiliate_id );
		$to        = $this->affiliate_email( $affiliate );
		if ( ! $to ) {
			return;
		}

		if ( 'approved' === $status ) {
			$subject = __( 'Your affiliate application was approved', 'woocommerce-smart-affiliate-manager' );
			$body    = __( 'Congratulations! Your affiliate account has been approved. You can now log in to your portal and start generating links.', 'woocommerce-smart-affiliate-manager' );
		} elseif ( 'rejected' === $status ) {
			$subject = __( 'Your affiliate application was not approved', 'woocommerce-smart-affiliate-manager' );
			$body    = __( 'Thank you for your interest. Unfortunately your affiliate application was not approved at this time.', 'woocommerce-smart-affiliate-manager' );
		} else {
			return;
		}
		$this->send( $to, $subject, $body );
	}

	/**
	 * New referral generated -> notify affiliate.
	 *
	 * @param int   $referral_id Referral id.
	 * @param array $data        Data.
	 */
	public function on_referral_created( $referral_id, $data ) {
		if ( ! $this->affiliate_enabled() ) {
			return;
		}
		$affiliate = ( new WSAM_Affiliate() )->get( $data['affiliate_id'] );
		$to        = $this->affiliate_email( $affiliate );
		if ( ! $to ) {
			return;
		}
		$subject = __( 'You earned a new referral', 'woocommerce-smart-affiliate-manager' );
		$body    = sprintf(
			/* translators: %s: commission amount */
			__( 'Good news! You have a new referral with a pending commission of %s.', 'woocommerce-smart-affiliate-manager' ),
			wc_price( (float) $data['commission_amount'] )
		);
		$this->send( $to, $subject, $body );
	}

	/**
	 * Referral status changed -> notify affiliate on approval.
	 *
	 * @param int    $referral_id Referral id.
	 * @param string $status      Status.
	 */
	public function on_referral_status( $referral_id, $status ) {
		if ( 'approved' !== $status || ! $this->affiliate_enabled() ) {
			return;
		}
		$referral  = ( new WSAM_Referral() )->get( $referral_id );
		$affiliate = $referral ? ( new WSAM_Affiliate() )->get( $referral->affiliate_id ) : null;
		$to        = $this->affiliate_email( $affiliate );
		if ( ! $to ) {
			return;
		}
		$subject = __( 'A commission was approved', 'woocommerce-smart-affiliate-manager' );
		$body    = sprintf(
			/* translators: %s: commission amount */
			__( 'A commission of %s has been approved and is now eligible for payout.', 'woocommerce-smart-affiliate-manager' ),
			wc_price( (float) $referral->commission_amount )
		);
		$this->send( $to, $subject, $body );
	}

	/**
	 * Payout marked paid -> notify affiliate.
	 *
	 * @param int    $payout_id Payout id.
	 * @param object $payout    Payout row (pre-update).
	 */
	public function on_payout_paid( $payout_id, $payout ) {
		if ( ! $this->affiliate_enabled() ) {
			return;
		}
		$affiliate = ( new WSAM_Affiliate() )->get( $payout->affiliate_id );
		$to        = $this->affiliate_email( $affiliate );
		if ( ! $to ) {
			return;
		}
		$subject = __( 'You have been paid', 'woocommerce-smart-affiliate-manager' );
		$body    = sprintf(
			/* translators: %s: payout amount */
			__( 'A payout of %s has been sent to you. Thank you for your partnership!', 'woocommerce-smart-affiliate-manager' ),
			wc_price( (float) $payout->payout_amount )
		);
		$this->send( $to, $subject, $body );
	}

	/**
	 * Link approved / rejected -> notify affiliate.
	 *
	 * @param int    $link_id Link id.
	 * @param string $status  Status.
	 */
	public function on_link_status( $link_id, $status ) {
		if ( ! $this->affiliate_enabled() ) {
			return;
		}
		$link      = ( new WSAM_Link_Manager() )->get( $link_id );
		$affiliate = $link ? ( new WSAM_Affiliate() )->get( $link->affiliate_id ) : null;
		$to        = $this->affiliate_email( $affiliate );
		if ( ! $to ) {
			return;
		}
		if ( 'active' === $status ) {
			$subject = __( 'Your affiliate link was approved', 'woocommerce-smart-affiliate-manager' );
			$body    = __( 'Your affiliate link has been approved and is now active.', 'woocommerce-smart-affiliate-manager' );
		} else {
			$subject = __( 'Your affiliate link was rejected', 'woocommerce-smart-affiliate-manager' );
			$body    = __( 'Your affiliate link request was not approved.', 'woocommerce-smart-affiliate-manager' );
		}
		$this->send( $to, $subject, $body );
	}
}
