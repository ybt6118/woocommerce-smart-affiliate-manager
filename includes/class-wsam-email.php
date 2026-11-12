<?php
/**
 * Email notifications.
 *
 * Every notification the plugin sends is a named template with a default
 * subject and message. Store owners can override the subject/message, switch
 * any single notification off, and set the sender name/address under
 * Smart Affiliate > Settings > Emails. Blank fields fall back to the defaults.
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
 *
 * NOTE: instantiate this class only once (WSAM_Plugin does) — the constructor
 * registers the lifecycle hooks. Other modules send mail through the static
 * WSAM_Email::send_template() instead.
 */
class WSAM_Email {

	/**
	 * Settings key prefix for per-template overrides.
	 */
	const PREFIX = 'email_tpl_';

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

		// "Send me a test" links on the settings screen.
		add_action( 'admin_post_wsam_test_email', array( $this, 'handle_test_email' ) );
	}

	/* --------------------------------------------------------------------- *
	 *  Template registry
	 * --------------------------------------------------------------------- */

	/**
	 * Placeholders available in every template.
	 *
	 * @return array
	 */
	public static function common_placeholders() {
		return array(
			'{store_name}' => __( 'Store name', 'woocommerce-smart-affiliate-manager' ),
			'{site_url}'   => __( 'Store home page URL', 'woocommerce-smart-affiliate-manager' ),
			'{name}'       => __( 'Recipient name', 'woocommerce-smart-affiliate-manager' ),
		);
	}

	/**
	 * Every notification, with its defaults.
	 *
	 * Bodies may contain basic HTML. Blank lines become paragraphs, and a
	 * paragraph that ends up empty (e.g. an optional {hold_notice}) is dropped.
	 *
	 * @return array id => array( label, audience, subject, body, placeholders )
	 */
	public static function templates() {
		$templates = array(
			'admin_new_affiliate' => array(
				'label'        => __( 'New affiliate registration (to admin)', 'woocommerce-smart-affiliate-manager' ),
				'audience'     => 'admin',
				'subject'      => __( 'New affiliate registration', 'woocommerce-smart-affiliate-manager' ),
				'body'         => __( "A new affiliate, {affiliate_name} ({affiliate_email}), has registered.\n\nStatus: {affiliate_status}\n\n<a href=\"{admin_url}\">Review affiliates</a>", 'woocommerce-smart-affiliate-manager' ),
				'placeholders' => array(
					'{affiliate_name}'   => __( 'Affiliate name', 'woocommerce-smart-affiliate-manager' ),
					'{affiliate_email}'  => __( 'Affiliate email', 'woocommerce-smart-affiliate-manager' ),
					'{affiliate_id}'     => __( 'Affiliate ID', 'woocommerce-smart-affiliate-manager' ),
					'{affiliate_status}' => __( 'Status (Pending / Approved)', 'woocommerce-smart-affiliate-manager' ),
					'{admin_url}'        => __( 'Link to the Affiliates screen', 'woocommerce-smart-affiliate-manager' ),
				),
				'note'         => __( 'Not sent for customers who join through Share & Earn.', 'woocommerce-smart-affiliate-manager' ),
			),
			'affiliate_approved' => array(
				'label'        => __( 'Affiliate application approved', 'woocommerce-smart-affiliate-manager' ),
				'audience'     => 'affiliate',
				'subject'      => __( 'Your affiliate application was approved', 'woocommerce-smart-affiliate-manager' ),
				'body'         => __( "Hi {name},\n\nCongratulations! Your affiliate account has been approved. You can now log in to your portal and start generating links.", 'woocommerce-smart-affiliate-manager' ),
				'placeholders' => array(
					'{affiliate_code}' => __( 'Referral code', 'woocommerce-smart-affiliate-manager' ),
				),
			),
			'affiliate_rejected' => array(
				'label'        => __( 'Affiliate application not approved', 'woocommerce-smart-affiliate-manager' ),
				'audience'     => 'affiliate',
				'subject'      => __( 'Your affiliate application was not approved', 'woocommerce-smart-affiliate-manager' ),
				'body'         => __( "Hi {name},\n\nThank you for your interest. Unfortunately your affiliate application was not approved at this time.", 'woocommerce-smart-affiliate-manager' ),
				'placeholders' => array(),
			),
			'referral_new' => array(
				'label'        => __( 'New referral', 'woocommerce-smart-affiliate-manager' ),
				'audience'     => 'affiliate',
				'subject'      => __( 'You earned a new referral', 'woocommerce-smart-affiliate-manager' ),
				'body'         => __( "Hi {name},\n\nGood news! You have a new referral with a pending commission of {amount}.", 'woocommerce-smart-affiliate-manager' ),
				'placeholders' => array(
					'{amount}'       => __( 'Commission amount', 'woocommerce-smart-affiliate-manager' ),
					'{order_number}' => __( 'Order number', 'woocommerce-smart-affiliate-manager' ),
				),
				'note'         => __( 'Not sent to Share & Earn sharers paid in store credit — they get the "Store credit earned" email instead.', 'woocommerce-smart-affiliate-manager' ),
			),
			'referral_approved' => array(
				'label'        => __( 'Commission approved', 'woocommerce-smart-affiliate-manager' ),
				'audience'     => 'affiliate',
				'subject'      => __( 'A commission was approved', 'woocommerce-smart-affiliate-manager' ),
				'body'         => __( "Hi {name},\n\nA commission of {amount} has been approved and is now eligible for payout.", 'woocommerce-smart-affiliate-manager' ),
				'placeholders' => array(
					'{amount}'       => __( 'Commission amount', 'woocommerce-smart-affiliate-manager' ),
					'{order_number}' => __( 'Order number', 'woocommerce-smart-affiliate-manager' ),
				),
				'note'         => __( 'Not sent to Share & Earn sharers paid in store credit.', 'woocommerce-smart-affiliate-manager' ),
			),
			'payout_paid' => array(
				'label'        => __( 'Payout sent', 'woocommerce-smart-affiliate-manager' ),
				'audience'     => 'affiliate',
				'subject'      => __( 'You have been paid', 'woocommerce-smart-affiliate-manager' ),
				'body'         => __( "Hi {name},\n\nA payout of {amount} has been sent to you. Thank you for your partnership!", 'woocommerce-smart-affiliate-manager' ),
				'placeholders' => array(
					'{amount}'    => __( 'Payout amount', 'woocommerce-smart-affiliate-manager' ),
					'{reference}' => __( 'Payout reference', 'woocommerce-smart-affiliate-manager' ),
				),
			),
			'link_approved' => array(
				'label'        => __( 'Affiliate link approved', 'woocommerce-smart-affiliate-manager' ),
				'audience'     => 'affiliate',
				'subject'      => __( 'Your affiliate link was approved', 'woocommerce-smart-affiliate-manager' ),
				'body'         => __( "Hi {name},\n\nYour affiliate link has been approved and is now active:\n\n{link_url}", 'woocommerce-smart-affiliate-manager' ),
				'placeholders' => array(
					'{link_url}' => __( 'The link', 'woocommerce-smart-affiliate-manager' ),
				),
			),
			'link_rejected' => array(
				'label'        => __( 'Affiliate link rejected', 'woocommerce-smart-affiliate-manager' ),
				'audience'     => 'affiliate',
				'subject'      => __( 'Your affiliate link was rejected', 'woocommerce-smart-affiliate-manager' ),
				'body'         => __( "Hi {name},\n\nYour affiliate link request was not approved.", 'woocommerce-smart-affiliate-manager' ),
				'placeholders' => array(
					'{link_url}' => __( 'The link', 'woocommerce-smart-affiliate-manager' ),
				),
			),
			'credit_earned' => array(
				'label'        => __( 'Store credit earned (Share & Earn)', 'woocommerce-smart-affiliate-manager' ),
				'audience'     => 'affiliate',
				'subject'      => __( 'You earned {amount} in credit at {store_name}', 'woocommerce-smart-affiliate-manager' ),
				'body'         => __( "Hi {name}, someone bought through a product you shared — {amount} has been added to your account.\n\n{hold_notice}\n\nYour available {credit_label} balance is {balance}.\n\n{expiry_notice}\n\n<a href=\"{shop_url}\">Start shopping</a> &middot; <a href=\"{account_url}\">View my credit</a>", 'woocommerce-smart-affiliate-manager' ),
				'placeholders' => array(
					'{amount}'        => __( 'Credit just earned', 'woocommerce-smart-affiliate-manager' ),
					'{balance}'       => __( 'Available balance', 'woocommerce-smart-affiliate-manager' ),
					'{credit_label}'  => __( 'Your credit label, e.g. "store credit"', 'woocommerce-smart-affiliate-manager' ),
					'{order_number}'  => __( 'Referred order number', 'woocommerce-smart-affiliate-manager' ),
					'{hold_notice}'   => __( '"It becomes available in N days…" (empty when there is no hold)', 'woocommerce-smart-affiliate-manager' ),
					'{expiry_notice}' => __( '"Use it before {date}." (empty when credit never expires)', 'woocommerce-smart-affiliate-manager' ),
					'{expiry_date}'   => __( 'Earliest expiry date', 'woocommerce-smart-affiliate-manager' ),
					'{shop_url}'      => __( 'Shop page URL', 'woocommerce-smart-affiliate-manager' ),
					'{account_url}'   => __( 'My Account > Store credit URL', 'woocommerce-smart-affiliate-manager' ),
				),
			),
		);

		/**
		 * Filter the email template registry (add or adjust notifications).
		 *
		 * @param array $templates Templates.
		 */
		return (array) apply_filters( 'wsam_email_templates', $templates );
	}

	/**
	 * Whether a single notification is switched on.
	 *
	 * @param string $id Template id.
	 * @return bool
	 */
	public static function is_template_enabled( $id ) {
		$settings = new WSAM_Settings();
		return (bool) intval( $settings->get( self::PREFIX . $id . '_enabled', 1 ) );
	}

	/**
	 * The subject/body in force for a template (override, else default).
	 *
	 * @param string $id Template id.
	 * @return array|null array( 'subject' => ..., 'body' => ... )
	 */
	public static function get_template( $id ) {
		$all = self::templates();
		if ( ! isset( $all[ $id ] ) ) {
			return null;
		}
		$settings = new WSAM_Settings();
		$subject  = trim( (string) $settings->get( self::PREFIX . $id . '_subject', '' ) );
		$body     = trim( (string) $settings->get( self::PREFIX . $id . '_body', '' ) );

		return array(
			'subject' => '' !== $subject ? $subject : $all[ $id ]['subject'],
			'body'    => '' !== $body ? $body : $all[ $id ]['body'],
		);
	}

	/* --------------------------------------------------------------------- *
	 *  Rendering + sending
	 * --------------------------------------------------------------------- */

	/**
	 * Plain-text store name (get_bloginfo() returns it HTML-encoded, which is
	 * how "Zoey&#039;s" ended up in subject lines).
	 *
	 * @return string
	 */
	public static function store_name() {
		return self::plain( get_bloginfo( 'name' ) );
	}

	/**
	 * Decode entities and strip tags — for subjects and sender names, which
	 * are plain text and must never contain &#82; style codes.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function plain( $text ) {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * A price as plain text, e.g. "RM6.40".
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function money( $amount ) {
		if ( ! function_exists( 'wc_price' ) ) {
			return number_format_i18n( (float) $amount, 2 );
		}
		return self::plain( wc_price( (float) $amount ) );
	}

	/**
	 * Build the full placeholder map for a send.
	 *
	 * @param array $vars Template-specific values (keys without braces).
	 * @return array
	 */
	private static function placeholder_map( array $vars ) {
		$vars = array_merge(
			array(
				'store_name' => self::store_name(),
				'site_url'   => home_url( '/' ),
				'name'       => '',
			),
			$vars
		);
		$map = array();
		foreach ( $vars as $key => $value ) {
			$map[ '{' . $key . '}' ] = self::plain( $value );
		}
		return $map;
	}

	/**
	 * Render a template to a subject + HTML body.
	 *
	 * @param string $id   Template id.
	 * @param array  $vars Values.
	 * @return array|null array( 'subject', 'body' )
	 */
	public static function render( $id, array $vars = array() ) {
		$tpl = self::get_template( $id );
		if ( ! $tpl ) {
			return null;
		}
		$map = self::placeholder_map( $vars );

		// Subject: plain text all the way through.
		$subject = self::plain( strtr( $tpl['subject'], $map ) );

		// Body: escape each value for the context it lands in. Values inside an
		// href="..." attribute are URL-escaped; everywhere else HTML-escaped.
		$body = (string) $tpl['body'];
		$body = preg_replace_callback(
			'/href=(["\'])(\{[a-z0-9_]+\})\1/i',
			function ( $m ) use ( $map ) {
				$url = isset( $map[ $m[2] ] ) ? $map[ $m[2] ] : '';
				return 'href=' . $m[1] . esc_url( $url ) . $m[1];
			},
			$body
		);
		$escaped = array();
		foreach ( $map as $key => $value ) {
			$escaped[ $key ] = esc_html( $value );
		}
		$body = strtr( $body, $escaped );

		$body = wpautop( wp_kses_post( $body ) );
		// Drop paragraphs left empty by optional placeholders.
		$body = preg_replace( '#<p>(\s|&nbsp;|<br\s*/?>)*</p>\s*#i', '', $body );

		return array(
			'subject' => $subject,
			'body'    => $body,
		);
	}

	/**
	 * Render and send a named template, if it is switched on.
	 *
	 * @param string $id   Template id.
	 * @param string $to   Recipient.
	 * @param array  $vars Values.
	 * @param bool   $force Send even when the template is switched off (tests).
	 * @return bool
	 */
	public static function send_template( $id, $to, array $vars = array(), $force = false ) {
		if ( ! is_email( $to ) ) {
			return false;
		}
		if ( ! $force && ! self::is_template_enabled( $id ) ) {
			return false;
		}
		$out = self::render( $id, $vars );
		if ( ! $out ) {
			return false;
		}
		return self::send_html( $to, $out['subject'], $out['body'], $id );
	}

	/**
	 * Wrap a body in the email layout and send it with the configured sender.
	 *
	 * @param string $to      Recipient.
	 * @param string $subject Subject (plain text).
	 * @param string $body    HTML body.
	 * @param string $id      Template id (for filters).
	 * @return bool
	 */
	public static function send_html( $to, $subject, $body, $id = '' ) {
		$settings = new WSAM_Settings();
		$store    = self::store_name();
		$footer   = trim( (string) $settings->get( 'emails_footer_text', '' ) );
		if ( '' === $footer ) {
			$footer = __( 'Affiliate Program Notification', 'woocommerce-smart-affiliate-manager' );
		}

		$html  = '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;">';
		$html .= '<h2 style="color:#2271b1;">' . esc_html( $store ) . '</h2>';
		$html .= $body;
		$html .= '<hr><p style="font-size:12px;color:#888;">' . esc_html( $footer ) . '</p></div>';

		/**
		 * Filter the outgoing email body.
		 *
		 * @param string $html    Body.
		 * @param string $subject Subject.
		 * @param string $to      Recipient.
		 * @param string $id      Template id.
		 */
		$html = apply_filters( 'wsam_email_body', $html, $subject, $to, $id );

		/**
		 * Filter the outgoing email subject.
		 *
		 * @param string $subject Subject.
		 * @param string $to      Recipient.
		 * @param string $id      Template id.
		 */
		$subject = self::plain( apply_filters( 'wsam_email_subject', $subject, $to, $id ) );

		// Sender: our setting, else WooCommerce's "From" settings, else the
		// store name — never WordPress's default "WordPress <wordpress@…>".
		$from_name = self::plain( $settings->get( 'emails_from_name', '' ) );
		if ( '' === $from_name ) {
			$from_name = self::plain( get_option( 'woocommerce_email_from_name', '' ) );
		}
		if ( '' === $from_name ) {
			$from_name = $store;
		}
		$from_email = sanitize_email( (string) $settings->get( 'emails_from_address', '' ) );
		if ( ! is_email( $from_email ) ) {
			$from_email = sanitize_email( (string) get_option( 'woocommerce_email_from_address', '' ) );
		}

		$name_cb  = function () use ( $from_name ) {
			return $from_name;
		};
		$email_cb = function ( $current ) use ( $from_email ) {
			return is_email( $from_email ) ? $from_email : $current;
		};
		add_filter( 'wp_mail_from_name', $name_cb, 99 );
		add_filter( 'wp_mail_from', $email_cb, 99 );

		$sent = wp_mail( $to, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );

		remove_filter( 'wp_mail_from_name', $name_cb, 99 );
		remove_filter( 'wp_mail_from', $email_cb, 99 );

		return (bool) $sent;
	}

	/* --------------------------------------------------------------------- *
	 *  Helpers
	 * --------------------------------------------------------------------- */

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
	 * Display name for an affiliate.
	 *
	 * @param object $affiliate Affiliate row.
	 * @return string
	 */
	private function affiliate_name( $affiliate ) {
		if ( $affiliate && ! empty( $affiliate->user_id ) ) {
			$user = get_userdata( (int) $affiliate->user_id );
			if ( $user ) {
				$name = trim( $user->first_name ) ? $user->first_name : $user->display_name;
				return (string) $name;
			}
		}
		return __( 'there', 'woocommerce-smart-affiliate-manager' );
	}

	/**
	 * Whether this affiliate is a Share & Earn sharer paid in store credit
	 * (they get the credit email, not the cash-commission ones).
	 *
	 * @param object $affiliate Affiliate row.
	 * @return bool
	 */
	private function is_credit_sharer( $affiliate ) {
		if ( ! $affiliate || ! class_exists( 'WSAM_Credit' ) ) {
			return false;
		}
		return ( new WSAM_Credit() )->is_credit_affiliate( $affiliate );
	}

	/**
	 * Order number for a referral, or ''.
	 *
	 * @param object $referral Referral row.
	 * @return string
	 */
	private function order_number( $referral ) {
		if ( $referral && ! empty( $referral->order_id ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( (int) $referral->order_id );
			if ( $order ) {
				return (string) $order->get_order_number();
			}
		}
		return '';
	}

	/* --------------------------------------------------------------------- *
	 *  Lifecycle handlers
	 * --------------------------------------------------------------------- */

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

		// Share & Earn auto-enrolments are ordinary customers, already
		// approved; an "awaiting review" email for each one is just noise.
		$share_group = (int) $this->settings->get( 'share_earn_group_id', 0 );
		if ( $share_group > 0 && isset( $data['group_id'] ) && (int) $data['group_id'] === $share_group ) {
			return;
		}

		$affiliate = ( new WSAM_Affiliate() )->get( $affiliate_id );
		$user      = $affiliate && $affiliate->user_id ? get_userdata( (int) $affiliate->user_id ) : null;
		$status    = $affiliate ? $affiliate->status : ( isset( $data['status'] ) ? $data['status'] : 'pending' );

		self::send_template(
			'admin_new_affiliate',
			$this->admin_recipient(),
			array(
				'name'             => __( 'admin', 'woocommerce-smart-affiliate-manager' ),
				'affiliate_id'     => (int) $affiliate_id,
				'affiliate_name'   => $user ? $user->display_name : '#' . (int) $affiliate_id,
				'affiliate_email'  => $this->affiliate_email( $affiliate ),
				'affiliate_status' => ucfirst( (string) $status ),
				'admin_url'        => admin_url( 'admin.php?page=wsam-affiliates' ),
			)
		);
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
		if ( 'approved' === $status ) {
			$id = 'affiliate_approved';
		} elseif ( 'rejected' === $status ) {
			$id = 'affiliate_rejected';
		} else {
			return;
		}
		$affiliate = ( new WSAM_Affiliate() )->get( $affiliate_id );
		$to        = $this->affiliate_email( $affiliate );
		if ( ! $to ) {
			return;
		}
		self::send_template(
			$id,
			$to,
			array(
				'name'           => $this->affiliate_name( $affiliate ),
				'affiliate_code' => ( new WSAM_Affiliate() )->referral_code( $affiliate ),
			)
		);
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
		if ( $this->is_credit_sharer( $affiliate ) ) {
			return; // Rewarded in credit — the credit_earned email covers it.
		}
		$to = $this->affiliate_email( $affiliate );
		if ( ! $to ) {
			return;
		}
		$referral = ( new WSAM_Referral() )->get( $referral_id );
		self::send_template(
			'referral_new',
			$to,
			array(
				'name'         => $this->affiliate_name( $affiliate ),
				'amount'       => self::money( (float) $data['commission_amount'] ),
				'order_number' => $this->order_number( $referral ),
			)
		);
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
		if ( ! $referral || $this->is_credit_sharer( $affiliate ) ) {
			return;
		}
		$to = $this->affiliate_email( $affiliate );
		if ( ! $to ) {
			return;
		}
		self::send_template(
			'referral_approved',
			$to,
			array(
				'name'         => $this->affiliate_name( $affiliate ),
				'amount'       => self::money( (float) $referral->commission_amount ),
				'order_number' => $this->order_number( $referral ),
			)
		);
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
		self::send_template(
			'payout_paid',
			$to,
			array(
				'name'      => $this->affiliate_name( $affiliate ),
				'amount'    => self::money( (float) $payout->payout_amount ),
				'reference' => isset( $payout->payout_reference ) ? (string) $payout->payout_reference : '',
			)
		);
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
		$link_model = new WSAM_Link_Manager();
		$link       = $link_model->get( $link_id );
		$affiliate  = $link ? ( new WSAM_Affiliate() )->get( $link->affiliate_id ) : null;
		$to         = $this->affiliate_email( $affiliate );
		if ( ! $to ) {
			return;
		}
		$url = '';
		if ( $link && method_exists( $link_model, 'build_url' ) ) {
			$url = (string) $link_model->build_url( $link, ( new WSAM_Affiliate() )->referral_code( $affiliate ) );
		}
		self::send_template(
			'active' === $status ? 'link_approved' : 'link_rejected',
			$to,
			array(
				'name'     => $this->affiliate_name( $affiliate ),
				'link_url' => $url,
			)
		);
	}

	/* --------------------------------------------------------------------- *
	 *  Test sends
	 * --------------------------------------------------------------------- */

	/**
	 * Sample values used for a test send.
	 *
	 * @return array
	 */
	public static function sample_vars() {
		$user = wp_get_current_user();
		return array(
			'name'             => $user && $user->exists() ? ( $user->first_name ? $user->first_name : $user->display_name ) : 'Alex',
			'amount'           => self::money( 6.40 ),
			'balance'          => self::money( 26.40 ),
			'credit_label'     => __( 'store credit', 'woocommerce-smart-affiliate-manager' ),
			'order_number'     => '1234',
			'hold_notice'      => '',
			'expiry_date'      => date_i18n( get_option( 'date_format' ), strtotime( '+1 year' ) ),
			'expiry_notice'    => sprintf(
				/* translators: %s: date. */
				__( 'Use it before %s.', 'woocommerce-smart-affiliate-manager' ),
				date_i18n( get_option( 'date_format' ), strtotime( '+1 year' ) )
			),
			'shop_url'         => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ),
			'account_url'      => function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'store-credit' ) : home_url( '/' ),
			'affiliate_id'     => 42,
			'affiliate_name'   => 'Alex Tan',
			'affiliate_email'  => 'alex@example.com',
			'affiliate_status' => 'Pending',
			'affiliate_code'   => 'ALEX',
			'admin_url'        => admin_url( 'admin.php?page=wsam-affiliates' ),
			'link_url'         => home_url( '/alex' ),
			'reference'        => 'TXN-1001',
		);
	}

	/**
	 * Manually (re)send the "application approved" email to an approved
	 * affiliate. Used by the admin "Resend approval email" action. Sends even
	 * when notification toggles are off, because the admin asked for it.
	 *
	 * @param int $affiliate_id Affiliate id.
	 * @return string 'sent', 'failed', 'not_approved' or 'no_email'.
	 */
	public static function resend_affiliate_approved( $affiliate_id ) {
		$model     = new WSAM_Affiliate();
		$affiliate = $model->get( absint( $affiliate_id ) );
		if ( ! $affiliate || 'approved' !== $affiliate->status ) {
			return 'not_approved';
		}
		$user = ! empty( $affiliate->user_id ) ? get_userdata( (int) $affiliate->user_id ) : null;
		$to   = $affiliate->payment_email ? $affiliate->payment_email : ( $user ? $user->user_email : '' );
		if ( ! $to || ! is_email( $to ) ) {
			return 'no_email';
		}
		$name = __( 'there', 'woocommerce-smart-affiliate-manager' );
		if ( $user ) {
			$name = trim( $user->first_name ) ? $user->first_name : $user->display_name;
		}
		$ok = self::send_template(
			'affiliate_approved',
			$to,
			array(
				'name'           => (string) $name,
				'affiliate_code' => $model->referral_code( $affiliate ),
			),
			true
		);
		return $ok ? 'sent' : 'failed';
	}

	/**
	 * Send a test of one template to the logged-in admin.
	 */
	public function handle_test_email() {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'wsam_manage_affiliates' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'woocommerce-smart-affiliate-manager' ) );
		}
		check_admin_referer( 'wsam_test_email' );

		$id   = isset( $_GET['tpl'] ) ? sanitize_key( wp_unslash( $_GET['tpl'] ) ) : '';
		$user = wp_get_current_user();
		$ok   = false;
		if ( $id && $user && is_email( $user->user_email ) ) {
			$ok = self::send_template( $id, $user->user_email, self::sample_vars(), true );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'wsam-settings',
					'tab'        => 'emails',
					'wsam_test'  => $ok ? 'sent' : 'failed',
					'wsam_to'    => rawurlencode( $user ? $user->user_email : '' ),
				),
				admin_url( 'admin.php' )
			) . '#wsam-emails'
		);
		exit;
	}
}
