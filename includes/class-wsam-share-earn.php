<?php
/**
 * Share & Earn — customer product sharing with commission.
 *
 * Lets any logged-in store customer share a product by WhatsApp, email or a
 * copied link and earn commission when a purchase is made through that share.
 *
 * Design notes:
 *  - Sharers are auto-enrolled as *approved* affiliate records on their first
 *    share, so every existing mechanism (click tracking, cookie attribution,
 *    referral creation, commission calculation, payouts, reports) is reused
 *    without duplication.
 *  - Enrolled sharers are placed in a dedicated affiliate group ("Customer
 *    Sharers") whose commission rate is configured separately from real
 *    affiliates. Their per-affiliate rate is stored as 0 so the group rate is
 *    the one that resolves (see WSAM_Commission::resolve_rate priority list).
 *  - Each customer gets one reusable product link per product, so repeat
 *    shares of the same product aggregate their clicks and conversions.
 *  - Self-referral is blocked by the existing fraud check in WSAM_Tracking
 *    (unless the store explicitly allows it), and a sharer cannot email a
 *    share to their own address.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Share_Earn
 */
class WSAM_Share_Earn {

	const MENU_SLUG = 'wsam-share-earn';
	const CAP       = 'wsam_manage_affiliates';
	const NONCE     = 'wsam_share_earn';
	const USER_META = 'wsam_share_earn_member';

	/**
	 * Settings.
	 *
	 * @var WSAM_Settings
	 */
	private $settings;

	/**
	 * Runtime cache of the resolved sharer affiliate row per user.
	 *
	 * @var array
	 */
	private $sharer_cache = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->settings = new WSAM_Settings();
	}

	/**
	 * Register hooks.
	 */
	public function init() {
		/*
		 * Commission rate for customer sharers. Hooked on the pre-resolution
		 * filter so the Share & Earn rate wins over product- and category-level
		 * overrides, which are intended for real affiliates. Also hooked on the
		 * normal filter as a belt-and-braces fallback.
		 */
		add_filter( 'wsam_pre_resolve_commission_rate', array( $this, 'filter_rate' ), 10, 4 );
		add_filter( 'wsam_resolve_commission_rate', array( $this, 'filter_rate' ), 5, 4 );

		// Keep the Customer Sharers group in step with the saved settings.
		add_action( 'wsam_settings_saved', array( $this, 'sync_group' ) );

		// Admin screen.
		add_action( 'admin_menu', array( $this, 'register_menu' ), 21 );

		// Honour the store's data-retention window for the share log too.
		add_action( 'wsam_daily_cleanup_ran', array( $this, 'prune_shares' ) );

		/*
		 * Assets are registered even when sharing is switched off: the store
		 * credit UI reuses this stylesheet, and customers must always be able to
		 * spend a balance they have already earned.
		 */
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );

		if ( ! $this->is_active() ) {
			return;
		}

		// Front-end output.
		add_shortcode( 'wsam_share_earn', array( $this, 'shortcode' ) );
		if ( $this->settings->is_enabled( 'share_earn_show_on_product' ) ) {
			add_action(
				(string) apply_filters( 'wsam_share_earn_hook', 'woocommerce_single_product_summary' ),
				array( $this, 'render_product_box' ),
				(int) apply_filters( 'wsam_share_earn_hook_priority', 45 )
			);
		}

		// AJAX endpoints.
		add_action( 'wp_ajax_wsam_share_activate', array( $this, 'ajax_activate' ) );
		add_action( 'wp_ajax_wsam_share_log', array( $this, 'ajax_log' ) );
		add_action( 'wp_ajax_wsam_share_email', array( $this, 'ajax_email' ) );

		// Logged-out visitors get a clear "please log in" answer rather than 0.
		add_action( 'wp_ajax_nopriv_wsam_share_activate', array( $this, 'ajax_denied' ) );
		add_action( 'wp_ajax_nopriv_wsam_share_log', array( $this, 'ajax_denied' ) );
		add_action( 'wp_ajax_nopriv_wsam_share_email', array( $this, 'ajax_denied' ) );
	}

	/* --------------------------------------------------------------------- *
	 *  Configuration helpers
	 * --------------------------------------------------------------------- */

	/**
	 * Whether Share & Earn is switched on (and the program itself is running).
	 *
	 * @return bool
	 */
	public function is_active() {
		return $this->settings->is_enabled( 'program_enabled' )
			&& $this->settings->is_enabled( 'share_earn_enabled' );
	}

	/**
	 * Channels the store has enabled, in display order.
	 *
	 * @return array
	 */
	public function channels() {
		$saved     = (array) $this->settings->get( 'share_earn_channels', array( 'whatsapp', 'email', 'copy' ) );
		$supported = array( 'whatsapp', 'email', 'copy' );
		$channels  = array_values( array_intersect( $supported, array_map( 'sanitize_key', $saved ) ) );
		if ( empty( $channels ) ) {
			$channels = array( 'copy' );
		}
		return $channels;
	}

	/**
	 * Human labels for channels.
	 *
	 * @return array
	 */
	public static function channel_labels() {
		return array(
			'whatsapp' => __( 'WhatsApp', 'woocommerce-smart-affiliate-manager' ),
			'email'    => __( 'Email', 'woocommerce-smart-affiliate-manager' ),
			'copy'     => __( 'Copy link', 'woocommerce-smart-affiliate-manager' ),
		);
	}

	/**
	 * The heading shown above the share box.
	 *
	 * @return string
	 */
	public function heading() {
		$value = trim( (string) $this->settings->get( 'share_earn_heading', '' ) );
		return '' !== $value ? $value : __( 'Share & Earn', 'woocommerce-smart-affiliate-manager' );
	}

	/**
	 * Intro copy shown under the heading.
	 *
	 * @return string
	 */
	public function intro( $product_id = 0 ) {
		$value = trim( (string) $this->settings->get( 'share_earn_intro', '' ) );
		if ( '' !== $value ) {
			return $value;
		}
		$rate   = (float) $this->settings->get( 'share_earn_commission_rate', 5 );
		$credit = new WSAM_Credit();

		// Be upfront about the first-time-buyer rule, so nobody shares expecting
		// a reward for an order placed by an existing customer.
		$caveat = $credit->new_customers_only()
			? ' ' . __( 'Rewards apply to purchases by people who are new to the store.', 'woocommerce-smart-affiliate-manager' )
			: '';

		if ( WSAM_Points::enabled() ) {
			return ( new WSAM_Points() )->intro( $product_id ) . $caveat;
		}

		if ( $credit->rewards_enabled() ) {
			$label = strtolower( $credit->label() );
			if ( 'fixed' === $this->settings->get( 'share_earn_commission_type', 'percentage' ) ) {
				/* translators: 1: fixed amount, 2: credit label e.g. "store credit". */
				return sprintf( __( 'Share this product with friends and earn %1$s in %2$s every time someone buys through your link.', 'woocommerce-smart-affiliate-manager' ), wsam_share_plain_price( $rate ), $label ) . $caveat;
			}
			/* translators: 1: percentage, 2: credit label e.g. "store credit". */
			return sprintf( __( 'Share this product with friends and earn %1$s%% of every purchase made through your link as %2$s to spend here.', 'woocommerce-smart-affiliate-manager' ), wsam_share_format_rate( $rate ), $label ) . $caveat;
		}

		if ( 'fixed' === $this->settings->get( 'share_earn_commission_type', 'percentage' ) ) {
			/* translators: %s: formatted fixed commission amount. */
			return sprintf( __( 'Share this product with friends and earn %s commission on every successful purchase made through your link.', 'woocommerce-smart-affiliate-manager' ), wsam_share_plain_price( $rate ) );
		}
		/* translators: %s: commission percentage. */
		return sprintf( __( 'Share this product with friends and earn %s%% commission on every successful purchase made through your link.', 'woocommerce-smart-affiliate-manager' ), wsam_share_format_rate( $rate ) );
	}

	/* --------------------------------------------------------------------- *
	 *  Group + commission rate
	 * --------------------------------------------------------------------- */

	/**
	 * Get the Customer Sharers group id, creating the group if needed.
	 *
	 * Creation is guarded by a site-wide lock: two different customers
	 * enrolling at the same moment must not each create their own group, or the
	 * reports (which filter on the stored group id) would miss one of them.
	 *
	 * @return int
	 */
	public function group_id() {
		$id = $this->locate_group();
		if ( $id > 0 ) {
			return $id;
		}

		$lock = 'wsam_share_group_lock';
		if ( get_transient( $lock ) ) {
			// Another request is mid-creation; give it a moment, then re-look.
			usleep( 250000 );
			$id = $this->locate_group( true );
			if ( $id > 0 ) {
				return $id;
			}
		}
		set_transient( $lock, 1, 30 );

		// Final re-check with fresh settings now that we hold the lock.
		$id = $this->locate_group( true );
		if ( $id > 0 ) {
			delete_transient( $lock );
			return $id;
		}

		$id = (int) ( new WSAM_Affiliate_Groups() )->save(
			array(
				'name'            => $this->group_name(),
				'commission_type' => $this->settings->get( 'share_earn_commission_type', 'percentage' ),
				'commission_rate' => (float) $this->settings->get( 'share_earn_commission_rate', 5 ),
				'max_links'       => -1,
			)
		);
		$this->settings->set( 'share_earn_group_id', $id );
		delete_transient( $lock );
		return $id;
	}

	/**
	 * Find the sharer group without creating it: by stored id, then by name.
	 *
	 * @param bool $fresh Re-read the stored id through a fresh Settings object.
	 * @return int Group id, or 0 when it does not exist yet.
	 */
	private function locate_group( $fresh = false ) {
		$groups   = new WSAM_Affiliate_Groups();
		$settings = $fresh ? new WSAM_Settings() : $this->settings;
		$id       = (int) $settings->get( 'share_earn_group_id', 0 );

		if ( $id > 0 && $groups->get( $id ) ) {
			if ( $fresh ) {
				// Keep our own cached copy in step.
				$this->settings->set( 'share_earn_group_id', $id );
			}
			return $id;
		}

		// Reuse an existing group with the same name before creating a new one.
		$name = $this->group_name();
		foreach ( (array) $groups->all() as $group ) {
			if ( strtolower( $group->name ) === strtolower( $name ) ) {
				$this->settings->set( 'share_earn_group_id', (int) $group->id );
				return (int) $group->id;
			}
		}

		return 0;
	}

	/**
	 * Configured group name.
	 *
	 * @return string
	 */
	public function group_name() {
		$name = trim( (string) $this->settings->get( 'share_earn_group_name', '' ) );
		return '' !== $name ? $name : __( 'Customer Sharers', 'woocommerce-smart-affiliate-manager' );
	}

	/**
	 * Push the configured name/rate onto the group record. Runs after the
	 * settings screen is saved so the two never drift apart.
	 */
	public function sync_group() {
		/*
		 * Read through a *fresh* Settings instance: this runs right after the
		 * settings screen saved, and each WSAM_Settings object caches the whole
		 * table for the life of the request, so our own cached copy still holds
		 * the pre-save values.
		 */
		$settings = new WSAM_Settings();

		$id = (int) $settings->get( 'share_earn_group_id', 0 );
		if ( $id <= 0 ) {
			// Nothing enrolled yet — the group is created on first enrolment.
			return;
		}
		$groups = new WSAM_Affiliate_Groups();
		if ( ! $groups->get( $id ) ) {
			return;
		}

		$name = trim( (string) $settings->get( 'share_earn_group_name', '' ) );

		$groups->save(
			array(
				'id'              => $id,
				'name'            => '' !== $name ? $name : __( 'Customer Sharers', 'woocommerce-smart-affiliate-manager' ),
				'commission_type' => $settings->get( 'share_earn_commission_type', 'percentage' ),
				'commission_rate' => (float) $settings->get( 'share_earn_commission_rate', 5 ),
				'max_links'       => -1,
			)
		);
	}

	/**
	 * Resolve the commission rate for a customer sharer.
	 *
	 * The Customer Sharers group record is authoritative when it exists (so an
	 * admin editing the group on the Tiers screen takes effect), otherwise the
	 * Share & Earn setting is used. Answering unconditionally for sharers means
	 * a rate of 0 really pays 0, instead of falling through to the global
	 * affiliate default.
	 *
	 * Hooked on the pre-resolution filter, so for sharers this runs ahead of
	 * every other rule: the link-, product- and category-level affiliate
	 * overrides are deliberately bypassed (they are set for real affiliates). A
	 * rate typed onto the affiliate record by hand is re-checked here first, so
	 * a manual override still wins.
	 *
	 * @param mixed       $result     Prior resolution.
	 * @param object      $affiliate  Affiliate row.
	 * @param int         $product_id Product id.
	 * @param object|null $link       Link row.
	 * @return mixed
	 */
	public function filter_rate( $result, $affiliate, $product_id, $link ) {
		if ( is_array( $result ) || ! $affiliate ) {
			return $result;
		}
		if ( ! $this->is_sharer( $affiliate ) ) {
			return $result;
		}

		// A rate set by hand on the affiliate record itself always wins.
		if ( ! empty( $affiliate->commission_type ) && (float) $affiliate->commission_rate > 0 ) {
			return array(
				'type' => $affiliate->commission_type,
				'rate' => (float) $affiliate->commission_rate,
			);
		}

		$group_id = (int) $this->settings->get( 'share_earn_group_id', 0 );

		// Promoted out of the sharer group by an admin? That tier decides.
		if ( ! empty( $affiliate->group_id ) && (int) $affiliate->group_id !== $group_id ) {
			return $result;
		}

		if ( $group_id > 0 ) {
			$group = ( new WSAM_Affiliate_Groups() )->get( $group_id );
			if ( $group ) {
				return array(
					'type' => $group->commission_type,
					'rate' => (float) $group->commission_rate,
				);
			}
		}

		return array(
			'type' => $this->settings->get( 'share_earn_commission_type', 'percentage' ),
			'rate' => (float) $this->settings->get( 'share_earn_commission_rate', 5 ),
		);
	}

	/**
	 * Whether an affiliate row belongs to the Share & Earn programme.
	 *
	 * @param object $affiliate Affiliate row.
	 * @return bool
	 */
	public function is_sharer( $affiliate ) {
		if ( ! $affiliate ) {
			return false;
		}
		$group_id = (int) $this->settings->get( 'share_earn_group_id', 0 );
		if ( $group_id > 0 && (int) $affiliate->group_id === $group_id ) {
			return true;
		}
		return ! empty( $affiliate->user_id ) && get_user_meta( (int) $affiliate->user_id, self::USER_META, true );
	}

	/* --------------------------------------------------------------------- *
	 *  Enrolment
	 * --------------------------------------------------------------------- */

	/**
	 * The affiliate row for the current user, if they already have one.
	 *
	 * @return object|null
	 */
	public function current_affiliate() {
		if ( ! is_user_logged_in() ) {
			return null;
		}
		$user_id = get_current_user_id();
		if ( ! array_key_exists( $user_id, $this->sharer_cache ) ) {
			$this->sharer_cache[ $user_id ] = ( new WSAM_Affiliate() )->get_by_user( $user_id );
		}
		return $this->sharer_cache[ $user_id ];
	}

	/**
	 * Enrol a user into Share & Earn, creating an approved affiliate record if
	 * they do not already have one. Existing affiliates are returned untouched
	 * so a real affiliate's rate or group is never overwritten.
	 *
	 * @param int $user_id User id.
	 * @return object|WP_Error Affiliate row or error.
	 */
	public function enroll( $user_id ) {
		$user_id = absint( $user_id );
		if ( $user_id <= 0 ) {
			return new WP_Error( 'wsam_no_user', __( 'Please log in to your account first.', 'woocommerce-smart-affiliate-manager' ) );
		}

		$model     = new WSAM_Affiliate();
		$affiliate = $model->get_by_user( $user_id );

		if ( $affiliate ) {
			if ( 'approved' !== $affiliate->status ) {
				return new WP_Error(
					'wsam_not_approved',
					sprintf(
						/* translators: %s: affiliate account status. */
						__( 'Your affiliate account is %s, so sharing is paused. Please contact the store.', 'woocommerce-smart-affiliate-manager' ),
						ucfirst( $affiliate->status )
					)
				);
			}
			return $affiliate;
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return new WP_Error( 'wsam_no_user', __( 'We could not find your account.', 'woocommerce-smart-affiliate-manager' ) );
		}

		/*
		 * Two tabs (or a double-click) can reach this point at the same time and
		 * both insert an affiliate row for the same user, splitting the person's
		 * commission across two records. Take a short lock and re-check.
		 */
		$lock = 'wsam_share_enroll_' . $user_id;
		if ( get_transient( $lock ) ) {
			$affiliate = $model->get_by_user( $user_id );
			if ( $affiliate ) {
				return $affiliate;
			}
			return new WP_Error( 'wsam_enroll_busy', __( 'Setting up your sharing account — please try again in a moment.', 'woocommerce-smart-affiliate-manager' ) );
		}
		set_transient( $lock, 1, 30 );

		// Re-check after taking the lock, in case a parallel request just won.
		$affiliate = $model->get_by_user( $user_id );
		if ( $affiliate ) {
			delete_transient( $lock );
			return $affiliate;
		}

		$id = $model->create(
			array(
				'user_id'         => $user_id,
				'group_id'        => $this->group_id(),
				'status'          => 'approved',
				// Rate 0 keeps the per-affiliate override out of the way so the
				// Customer Sharers group rate is the one that applies.
				'commission_type' => $this->settings->get( 'share_earn_commission_type', 'percentage' ),
				'commission_rate' => 0,
				'payment_email'   => $user->user_email,
				'notes'           => __( 'Auto-enrolled via Share & Earn (customer sharing).', 'woocommerce-smart-affiliate-manager' ),
			)
		);

		delete_transient( $lock );

		if ( ! $id ) {
			return new WP_Error( 'wsam_enroll_failed', __( 'We could not activate sharing right now. Please try again.', 'woocommerce-smart-affiliate-manager' ) );
		}

		update_user_meta( $user_id, self::USER_META, 1 );
		unset( $this->sharer_cache[ $user_id ] );

		$affiliate = $model->get( $id );

		/**
		 * Fires after a customer is auto-enrolled into Share & Earn.
		 *
		 * @param int    $id        Affiliate id.
		 * @param int    $user_id   User id.
		 * @param object $affiliate Affiliate row.
		 */
		do_action( 'wsam_share_earn_enrolled', $id, $user_id, $affiliate );

		return $affiliate;
	}

	/* --------------------------------------------------------------------- *
	 *  Links
	 * --------------------------------------------------------------------- */

	/**
	 * Look up an existing, active share link without creating one.
	 *
	 * Used when rendering the box, so simply browsing a product page never
	 * writes a link row — links are only created when a customer actually
	 * asks to share.
	 *
	 * @param object $affiliate  Affiliate row.
	 * @param int    $product_id Product id (0 for store-wide).
	 * @return object|null
	 */
	public function find_link( $affiliate, $product_id = 0 ) {
		if ( ! $affiliate ) {
			return null;
		}
		$product_id = absint( $product_id );
		$rows       = ( new WSAM_Link_Manager() )->query(
			array(
				'affiliate_id' => (int) $affiliate->id,
				'link_type'    => $product_id ? 'product' : 'store',
				'product_id'   => $product_id,
				'status'       => 'active',
				'per_page'     => 1,
			)
		);
		return empty( $rows ) ? null : $rows[0];
	}

	/**
	 * Get (or create) the reusable share link for an affiliate + product.
	 *
	 * Share links deliberately ignore the per-affiliate link quota and the
	 * "require link approval" setting: a share that cannot be tracked would
	 * silently lose the customer their commission.
	 *
	 * @param object $affiliate  Affiliate row.
	 * @param int    $product_id Product id (0 for a store-wide share).
	 * @return object|null Link row.
	 */
	public function get_or_create_link( $affiliate, $product_id = 0 ) {
		if ( ! $affiliate ) {
			return null;
		}
		$lm         = new WSAM_Link_Manager();
		$product_id = absint( $product_id );

		$existing = $lm->query(
			array(
				'affiliate_id' => (int) $affiliate->id,
				'link_type'    => $product_id ? 'product' : 'store',
				'product_id'   => $product_id,
				'per_page'     => 1,
			)
		);

		if ( ! empty( $existing ) ) {
			$link = $existing[0];
			// Re-arm a link the customer (or an admin) previously disabled.
			if ( 'active' !== $link->status ) {
				$lm->update( (int) $link->id, array( 'status' => 'active' ) );
				$link = $lm->get( (int) $link->id );
			}
			return $link;
		}

		$id = $lm->create(
			array(
				'affiliate_id' => (int) $affiliate->id,
				'link_type'    => $product_id ? 'product' : 'store',
				'product_id'   => $product_id ? $product_id : null,
				'link_slug'    => $lm->generate_slug(),
				'status'       => 'active',
			)
		);

		if ( ! $id ) {
			return null;
		}

		// create() honours the "require approval" setting; force active so the
		// share works immediately.
		$link = $lm->get( $id );
		if ( $link && 'active' !== $link->status ) {
			$lm->update( $id, array( 'status' => 'active' ) );
			$link = $lm->get( $id );
		}
		return $link;
	}

	/**
	 * Build the trackable share URL for an affiliate + product.
	 *
	 * @param object $affiliate  Affiliate row.
	 * @param int    $product_id Product id.
	 * @param bool   $create     Create the link row when missing.
	 * @return array { url: string, link: object|null }
	 */
	public function share_target( $affiliate, $product_id = 0, $create = true ) {
		$link = $create
			? $this->get_or_create_link( $affiliate, $product_id )
			: $this->find_link( $affiliate, $product_id );
		$code = ( new WSAM_Affiliate() )->referral_code( $affiliate );

		if ( $link ) {
			$url = ( new WSAM_Link_Manager() )->build_url( $link, $code );
		} else {
			$target = $product_id ? get_permalink( $product_id ) : home_url( '/' );
			$url    = ( new WSAM_Affiliate() )->referral_url( $code, $target );
		}

		return array(
			'url'  => $url,
			'link' => $link,
		);
	}

	/**
	 * The pre-filled share message.
	 *
	 * @param int    $product_id Product id.
	 * @param string $url        Share URL.
	 * @return string
	 */
	public function message( $product_id, $url ) {
		$template = trim( (string) $this->settings->get( 'share_earn_message_template', '' ) );
		if ( '' === $template ) {
			$template = __( 'Hi! I thought you might like {product_name} at {store_name}: {link}', 'woocommerce-smart-affiliate-manager' );
		}

		$product = $product_id ? wc_get_product( $product_id ) : null;

		$replacements = array(
			'{product_name}'  => $product ? $product->get_name() : get_bloginfo( 'name' ),
			'{product_price}' => $product ? wsam_share_plain_price( wc_get_price_to_display( $product ) ) : '',
			'{store_name}'    => get_bloginfo( 'name' ),
			'{link}'          => $url,
		);

		$message = str_replace( array_keys( $replacements ), array_values( $replacements ), $template );

		// Guarantee the link is present even if the template omitted it.
		if ( false === strpos( $message, $url ) ) {
			$message .= ' ' . $url;
		}

		return wp_strip_all_tags( $message );
	}

	/* --------------------------------------------------------------------- *
	 *  Share logging
	 * --------------------------------------------------------------------- */

	/**
	 * Record a share action.
	 *
	 * @param object $affiliate  Affiliate row.
	 * @param int    $product_id Product id.
	 * @param string $channel    whatsapp|email|copy.
	 * @param object $link       Link row or null.
	 * @param int    $recipients Number of recipients (email only).
	 * @return int Inserted id.
	 */
	public function log_share( $affiliate, $product_id, $channel, $link = null, $recipients = 0 ) {
		global $wpdb;
		if ( ! $affiliate ) {
			return 0;
		}
		$channel = sanitize_key( $channel );
		if ( ! in_array( $channel, array( 'whatsapp', 'email', 'copy' ), true ) ) {
			return 0;
		}

		$wpdb->insert(
			WSAM_Database::shares(),
			array(
				'affiliate_id' => (int) $affiliate->id,
				'user_id'      => (int) $affiliate->user_id,
				'link_id'      => $link ? (int) $link->id : null,
				'product_id'   => $product_id ? absint( $product_id ) : null,
				'channel'      => $channel,
				'recipients'   => absint( $recipients ),
				'created_at'   => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%d', '%s', '%d', '%s' )
		);

		$id = (int) $wpdb->insert_id;

		/**
		 * Fires after a share is logged.
		 *
		 * @param int    $id         Share row id.
		 * @param object $affiliate  Affiliate row.
		 * @param string $channel    Channel.
		 * @param int    $product_id Product id.
		 */
		do_action( 'wsam_share_logged', $id, $affiliate, $channel, $product_id );

		return $id;
	}

	/**
	 * Count shares, optionally filtered.
	 *
	 * @param array $args affiliate_id, channel, product_id, since.
	 * @return int
	 */
	public function count_shares( array $args = array() ) {
		global $wpdb;
		$table  = WSAM_Database::shares();
		$where  = 'WHERE 1=1';
		$params = array();

		if ( ! empty( $args['affiliate_id'] ) ) {
			$where   .= ' AND affiliate_id = %d';
			$params[] = absint( $args['affiliate_id'] );
		}
		if ( ! empty( $args['channel'] ) ) {
			$where   .= ' AND channel = %s';
			$params[] = sanitize_key( $args['channel'] );
		}
		if ( ! empty( $args['product_id'] ) ) {
			$where   .= ' AND product_id = %d';
			$params[] = absint( $args['product_id'] );
		}
		if ( ! empty( $args['since'] ) ) {
			$where   .= ' AND created_at >= %s';
			$params[] = $args['since'];
		}

		$sql = "SELECT COUNT(*) FROM {$table} {$where}";
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Query share rows.
	 *
	 * @param array $args affiliate_id, channel, per_page, page.
	 * @return array
	 */
	public function query_shares( array $args = array() ) {
		global $wpdb;
		$table = WSAM_Database::shares();

		$args = wp_parse_args(
			$args,
			array(
				'affiliate_id' => 0,
				'channel'      => '',
				'per_page'     => 20,
				'page'         => 1,
			)
		);

		$where  = 'WHERE 1=1';
		$params = array();
		if ( $args['affiliate_id'] ) {
			$where   .= ' AND affiliate_id = %d';
			$params[] = absint( $args['affiliate_id'] );
		}
		if ( $args['channel'] ) {
			$where   .= ' AND channel = %s';
			$params[] = sanitize_key( $args['channel'] );
		}

		$per_page = max( 1, absint( $args['per_page'] ) );
		$offset   = ( max( 1, absint( $args['page'] ) ) - 1 ) * $per_page;

		$params[] = $per_page;
		$params[] = $offset;

		$sql = "SELECT * FROM {$table} {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d";
		return $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Share counts grouped by channel.
	 *
	 * @return array channel => count.
	 */
	public function shares_by_channel() {
		global $wpdb;
		$table = WSAM_Database::shares();
		$rows  = $wpdb->get_results( "SELECT channel, COUNT(*) AS total FROM {$table} GROUP BY channel" ); // phpcs:ignore WordPress.DB.PreparedSQL,WordPress.DB.DirectDatabaseQuery
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row->channel ] = (int) $row->total;
		}
		return $out;
	}

	/**
	 * Most shared products.
	 *
	 * @param int $limit Row limit.
	 * @return array
	 */
	public function top_shared_products( $limit = 10 ) {
		global $wpdb;
		$table = WSAM_Database::shares();
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT product_id, COUNT(*) AS shares FROM {$table} WHERE product_id IS NOT NULL GROUP BY product_id ORDER BY shares DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL
				absint( $limit )
			)
		);
	}

	/**
	 * Number of enrolled customer sharers.
	 *
	 * @return int
	 */
	public function count_sharers() {
		global $wpdb;
		$group_id = (int) $this->settings->get( 'share_earn_group_id', 0 );
		if ( $group_id <= 0 ) {
			return 0;
		}
		$table = WSAM_Database::affiliates();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE group_id = %d", $group_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Referral + commission totals earned by customer sharers.
	 *
	 * @return array { referrals: int, commission: float }
	 */
	public function sharer_totals() {
		global $wpdb;
		$group_id = (int) $this->settings->get( 'share_earn_group_id', 0 );
		if ( $group_id <= 0 ) {
			return array(
				'referrals'  => 0,
				'commission' => 0.0,
			);
		}
		$referrals  = WSAM_Database::referrals();
		$affiliates = WSAM_Database::affiliates();

		$listed = WSAM_Referral::listed_sql( 'r' );

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(r.id) AS total, COALESCE(SUM(r.commission_amount),0) AS commission
				 FROM {$referrals} r
				 INNER JOIN {$affiliates} a ON a.id = r.affiliate_id
				 WHERE a.group_id = %d{$listed}", // phpcs:ignore WordPress.DB.PreparedSQL
				$group_id
			)
		);

		return array(
			'referrals'  => $row ? (int) $row->total : 0,
			'commission' => $row ? (float) $row->commission : 0.0,
		);
	}

	/**
	 * Delete share-log rows older than the configured retention window.
	 * Referrals and commissions are never touched — only the share log.
	 *
	 * @param int $days Retention window in days.
	 */
	public function prune_shares( $days ) {
		global $wpdb;
		$days = (int) $days;
		if ( $days <= 0 ) {
			return;
		}
		$table  = WSAM_Database::shares();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL,WordPress.DB.DirectDatabaseQuery
	}

	/* --------------------------------------------------------------------- *
	 *  Front-end rendering
	 * --------------------------------------------------------------------- */

	/**
	 * Register + enqueue the share widget assets.
	 */
	public function register_assets() {
		wp_register_style( 'wsam-share-earn', WSAM_PLUGIN_URL . 'assets/css/share-earn.css', array(), WSAM_VERSION );
		wp_register_script( 'wsam-share-earn', WSAM_PLUGIN_URL . 'assets/js/share-earn.js', array( 'jquery' ), WSAM_VERSION, true );
		wp_localize_script(
			'wsam-share-earn',
			'wsamShare',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( self::NONCE ),
				'i18n'     => array(
					'working'    => __( 'Working…', 'woocommerce-smart-affiliate-manager' ),
					'copied'     => __( 'Link copied!', 'woocommerce-smart-affiliate-manager' ),
					'copyFailed' => __( 'Press Ctrl/Cmd + C to copy the selected link.', 'woocommerce-smart-affiliate-manager' ),
					'error'      => __( 'Something went wrong. Please try again.', 'woocommerce-smart-affiliate-manager' ),
					'sending'    => __( 'Sending…', 'woocommerce-smart-affiliate-manager' ),
					'noEmail'    => __( 'Please enter at least one email address.', 'woocommerce-smart-affiliate-manager' ),
				),
			)
		);
	}

	/**
	 * Product-page hook callback.
	 */
	public function render_product_box() {
		if ( ! is_product() ) {
			return;
		}
		global $product;
		$product_id = ( $product instanceof WC_Product ) ? $product->get_id() : get_the_ID();
		echo $this->render( array( 'product_id' => $product_id ) ); // phpcs:ignore WordPress.Security.EscapingOutput -- escaped in template.
	}

	/**
	 * Shortcode: [wsam_share_earn product_id="123"].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'product_id' => 0,
			),
			$atts,
			'wsam_share_earn'
		);

		$product_id = absint( $atts['product_id'] );
		if ( ! $product_id && function_exists( 'is_product' ) && is_product() ) {
			$product_id = get_the_ID();
		}

		return $this->render( array( 'product_id' => $product_id ) );
	}

	/**
	 * Render the share box.
	 *
	 * @param array $args product_id.
	 * @return string
	 */
	public function render( array $args = array() ) {
		if ( ! $this->is_active() ) {
			return '';
		}

		$product_id = isset( $args['product_id'] ) ? absint( $args['product_id'] ) : 0;
		$affiliate  = $this->current_affiliate();
		$url        = '';
		$message    = '';
		$status     = 'guest';

		if ( is_user_logged_in() ) {
			if ( $affiliate && 'approved' === $affiliate->status ) {
				/*
				 * Enrolled already (or a full affiliate). Show the ready link
				 * only when one exists — a lookup, never a write, so browsing
				 * product pages does not create link rows. Otherwise the
				 * customer gets the one-click "Get my share link" button.
				 */
				$link = $this->find_link( $affiliate, $product_id );
				if ( $link ) {
					$url     = ( new WSAM_Link_Manager() )->build_url( $link, ( new WSAM_Affiliate() )->referral_code( $affiliate ) );
					$message = $this->message( $product_id, $url );
					$status  = 'ready';
				} else {
					$status = 'activate';
				}
			} elseif ( $affiliate ) {
				$status = 'pending';
			} else {
				$status = 'activate';
			}
		}

		/*
		 * A registered affiliate (not a Share & Earn sharer) who uses the share
		 * box keeps their normal cash commission — they are not moved to store
		 * credit behind their back. Say so, instead of promising credit that
		 * will never appear in their account.
		 */
		$cash_affiliate = false;
		if ( $affiliate && 'approved' === $affiliate->status ) {
			$credit         = new WSAM_Credit();
			$cash_affiliate = $credit->rewards_enabled() && ! $credit->is_credit_affiliate( $affiliate );
		}

		$file = WSAM_PLUGIN_DIR . 'templates/share-earn-box.php';
		if ( ! file_exists( $file ) ) {
			return '';
		}

		wp_enqueue_style( 'wsam-share-earn' );
		wp_enqueue_script( 'wsam-share-earn' );

		$module     = $this;
		$channels   = $this->channels();
		$labels     = self::channel_labels();
		$settings   = $this->settings;
		$terms_url  = (string) $this->settings->get( 'share_earn_terms_url', '' );
		$login_url  = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url();
		$portal_url = $this->portal_url();

		ob_start();
		include $file;
		return ob_get_clean();
	}

	/**
	 * Best-effort URL of the page holding the affiliate portal shortcode, so
	 * sharers can find their earnings. Empty when no such page exists.
	 *
	 * @return string
	 */
	public function portal_url() {
		$cached = get_transient( 'wsam_share_portal_url' );
		if ( false !== $cached ) {
			return (string) $cached;
		}

		$url   = '';
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				's'              => 'wsam_affiliate_portal',
				'fields'         => 'ids',
			)
		);
		if ( ! empty( $pages ) ) {
			$url = (string) get_permalink( $pages[0] );
		}

		set_transient( 'wsam_share_portal_url', $url, DAY_IN_SECONDS );
		return $url;
	}

	/* --------------------------------------------------------------------- *
	 *  AJAX
	 * --------------------------------------------------------------------- */

	/**
	 * Response for logged-out visitors.
	 */
	public function ajax_denied() {
		wp_send_json_error(
			array(
				'message'  => __( 'Please log in to your account to share and earn.', 'woocommerce-smart-affiliate-manager' ),
				'loginUrl' => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url(),
			),
			403
		);
	}

	/**
	 * Shared guard for logged-in AJAX calls: verifies nonce + programme state.
	 *
	 * @return object|void Affiliate row, or exits with a JSON error.
	 */
	private function guard() {
		check_ajax_referer( self::NONCE, 'nonce' );

		if ( ! $this->is_active() ) {
			wp_send_json_error( array( 'message' => __( 'Sharing is currently unavailable.', 'woocommerce-smart-affiliate-manager' ) ), 403 );
		}
		if ( ! is_user_logged_in() ) {
			$this->ajax_denied();
		}

		$affiliate = $this->enroll( get_current_user_id() );
		if ( is_wp_error( $affiliate ) ) {
			wp_send_json_error( array( 'message' => $affiliate->get_error_message() ), 403 );
		}
		return $affiliate;
	}

	/**
	 * Read and validate the posted product id. Rejects ids that are not real
	 * products so a crafted request cannot spawn link rows for arbitrary posts.
	 *
	 * @return int Product id, or 0 for a store-wide share.
	 */
	private function posted_product_id() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in guard().
		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		if ( $product_id && ! wc_get_product( $product_id ) ) {
			wp_send_json_error( array( 'message' => __( 'That product could not be found.', 'woocommerce-smart-affiliate-manager' ) ), 400 );
		}
		return $product_id;
	}

	/**
	 * Guard against a scripted client creating link rows in bulk. Only counts
	 * requests that would create a *new* link; re-sharing known products is
	 * unlimited.
	 *
	 * @param object $affiliate  Affiliate row.
	 * @param int    $product_id Product id.
	 */
	private function throttle_new_link( $affiliate, $product_id ) {
		// Status-agnostic on purpose: get_or_create_link() reuses (and re-arms)
		// a disabled link, so nothing new is created for it either.
		$existing = ( new WSAM_Link_Manager() )->query(
			array(
				'affiliate_id' => (int) $affiliate->id,
				'link_type'    => absint( $product_id ) ? 'product' : 'store',
				'product_id'   => absint( $product_id ),
				'per_page'     => 1,
			)
		);
		if ( ! empty( $existing ) ) {
			return;
		}

		/**
		 * Filter the number of new share links one customer may create per day.
		 *
		 * @param int $cap Daily cap (0 disables the check).
		 */
		$cap = (int) apply_filters( 'wsam_share_new_links_per_day', 40 );
		if ( $cap <= 0 ) {
			return;
		}

		$key   = 'wsam_share_links_' . (int) $affiliate->id . '_' . gmdate( 'Ymd' );
		$count = (int) get_transient( $key );
		if ( $count >= $cap ) {
			wp_send_json_error(
				array( 'message' => __( 'You have created a lot of share links today. Please try again tomorrow.', 'woocommerce-smart-affiliate-manager' ) ),
				429
			);
		}
		set_transient( $key, $count + 1, DAY_IN_SECONDS );
	}

	/**
	 * Enrol the customer and hand back their trackable link.
	 */
	public function ajax_activate() {
		$affiliate  = $this->guard();
		$product_id = $this->posted_product_id();
		$this->throttle_new_link( $affiliate, $product_id );

		$target = $this->share_target( $affiliate, $product_id );
		$url    = $target['url'];

		wp_send_json_success(
			array(
				'url'        => $url,
				'message'    => $this->message( $product_id, $url ),
				'whatsapp'   => 'https://wa.me/?text=' . rawurlencode( $this->message( $product_id, $url ) ),
				'code'       => ( new WSAM_Affiliate() )->referral_code( $affiliate ),
				'portalUrl'  => $this->portal_url(),
				'activated'  => ( new WSAM_Credit() )->rewards_enabled()
					? __( 'Your share link is ready. Every purchase made through it earns you store credit.', 'woocommerce-smart-affiliate-manager' )
					: __( 'Your share link is ready. Every purchase made through it earns you commission.', 'woocommerce-smart-affiliate-manager' ),
			)
		);
	}

	/**
	 * Log a WhatsApp / copy share.
	 */
	public function ajax_log() {
		$affiliate  = $this->guard();
		$product_id = $this->posted_product_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in guard().
		$channel = isset( $_POST['channel'] ) ? sanitize_key( wp_unslash( $_POST['channel'] ) ) : '';

		if ( ! in_array( $channel, $this->channels(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'That sharing channel is not enabled.', 'woocommerce-smart-affiliate-manager' ) ), 400 );
		}

		$this->throttle_new_link( $affiliate, $product_id );

		$target = $this->share_target( $affiliate, $product_id );
		$this->log_share( $affiliate, $product_id, $channel, $target['link'] );

		wp_send_json_success( array( 'url' => $target['url'] ) );
	}

	/**
	 * Send the share by email on the customer's behalf.
	 */
	public function ajax_email() {
		$affiliate = $this->guard();

		if ( ! in_array( 'email', $this->channels(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Email sharing is not enabled.', 'woocommerce-smart-affiliate-manager' ) ), 400 );
		}

		$product_id = $this->posted_product_id();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified in guard().
		$raw_to = isset( $_POST['recipients'] ) ? sanitize_textarea_field( wp_unslash( $_POST['recipients'] ) ) : '';
		$note   = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		// phpcs:enable

		$user = wp_get_current_user();
		$max  = max( 1, (int) $this->settings->get( 'share_earn_max_recipients', 5 ) );

		// Addresses that belong to the sharer themselves.
		$own_emails = array( strtolower( trim( $user->user_email ) ) );
		if ( ! empty( $affiliate->payment_email ) ) {
			$own_emails[] = strtolower( trim( $affiliate->payment_email ) );
		}

		$recipients = array();
		foreach ( preg_split( '/[,;\s]+/', $raw_to ) as $candidate ) {
			$candidate = sanitize_email( trim( $candidate ) );
			if ( '' === $candidate || ! is_email( $candidate ) ) {
				continue;
			}
			// A customer cannot email a share to themselves (self-referral).
			if ( in_array( strtolower( $candidate ), $own_emails, true ) ) {
				continue;
			}
			$recipients[ strtolower( $candidate ) ] = $candidate;
		}
		$recipients = array_slice( array_values( $recipients ), 0, $max );

		if ( empty( $recipients ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter at least one valid email address (other than your own).', 'woocommerce-smart-affiliate-manager' ) ), 400 );
		}

		$this->throttle_new_link( $affiliate, $product_id );

		// Daily cap per customer, to keep the store off spam blocklists. The
		// counter is only debited once mail has actually gone out.
		$daily_cap  = (int) $this->settings->get( 'share_earn_max_emails_per_day', 20 );
		$daily_key  = 'wsam_share_mail_' . get_current_user_id() . '_' . gmdate( 'Ymd' );
		$sent_today = $daily_cap > 0 ? (int) get_transient( $daily_key ) : 0;

		if ( $daily_cap > 0 && $sent_today + count( $recipients ) > $daily_cap ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %d: daily email limit. */
						__( 'You have reached the daily limit of %d share emails. Please try again tomorrow.', 'woocommerce-smart-affiliate-manager' ),
						$daily_cap
					),
				),
				429
			);
		}

		$target = $this->share_target( $affiliate, $product_id );
		$url    = $target['url'];
		$sent   = $this->send_share_emails( $recipients, $product_id, $url, $note, $user );

		if ( $sent <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'The email could not be sent. Please try another channel.', 'woocommerce-smart-affiliate-manager' ) ), 500 );
		}

		if ( $daily_cap > 0 ) {
			set_transient( $daily_key, $sent_today + $sent, DAY_IN_SECONDS );
		}

		$this->log_share( $affiliate, $product_id, 'email', $target['link'], $sent );

		wp_send_json_success(
			array(
				'sent'    => $sent,
				'message' => ( new WSAM_Credit() )->rewards_enabled()
					? sprintf(
						/* translators: %d: number of recipients. */
						_n( 'Sent to %d recipient. You earn credit on any purchase made through your link.', 'Sent to %d recipients. You earn credit on any purchase made through your link.', $sent, 'woocommerce-smart-affiliate-manager' ),
						$sent
					)
					: sprintf(
						/* translators: %d: number of recipients. */
						_n( 'Sent to %d recipient. You earn commission on any purchase made through your link.', 'Sent to %d recipients. You earn commission on any purchase made through your link.', $sent, 'woocommerce-smart-affiliate-manager' ),
						$sent
					),
			)
		);
	}

	/**
	 * Send the share email to each recipient.
	 *
	 * @param array   $recipients Email addresses.
	 * @param int     $product_id Product id.
	 * @param string  $url        Share URL.
	 * @param string  $note       Personal note.
	 * @param WP_User $user       Sending customer.
	 * @return int Number sent.
	 */
	private function send_share_emails( array $recipients, $product_id, $url, $note, $user ) {
		$product    = $product_id ? wc_get_product( $product_id ) : null;
		$store      = get_bloginfo( 'name' );
		$sender     = $user->display_name ? $user->display_name : $user->user_login;
		$item_name  = $product ? $product->get_name() : $store;

		$subject = trim( (string) $this->settings->get( 'share_earn_email_subject', '' ) );
		if ( '' === $subject ) {
			/* translators: 1: sender name, 2: product name. */
			$subject = sprintf( __( '%1$s thought you would like %2$s', 'woocommerce-smart-affiliate-manager' ), $sender, $item_name );
		} else {
			$subject = str_replace(
				array( '{sender}', '{product_name}', '{store_name}' ),
				array( $sender, $item_name, $store ),
				$subject
			);
		}

		$intro = trim( (string) $this->settings->get( 'share_earn_email_intro', '' ) );
		if ( '' === $intro ) {
			/* translators: 1: sender name, 2: store name. */
			$intro = sprintf( __( '%1$s shared this with you from %2$s.', 'woocommerce-smart-affiliate-manager' ), $sender, $store );
		} else {
			$intro = str_replace(
				array( '{sender}', '{product_name}', '{store_name}' ),
				array( $sender, $item_name, $store ),
				$intro
			);
		}

		$image = '';
		if ( $product ) {
			$image_id = $product->get_image_id();
			if ( $image_id ) {
				$src = wp_get_attachment_image_url( $image_id, 'medium' );
				if ( $src ) {
					$image = '<p><img src="' . esc_url( $src ) . '" alt="" style="max-width:280px;height:auto;border-radius:8px;" /></p>';
				}
			}
		}

		$price = ( $product && '' !== $product->get_price() ) ? '<p style="font-size:18px;font-weight:600;margin:0 0 16px;">' . wp_kses_post( wc_price( wc_get_price_to_display( $product ) ) ) . '</p>' : '';

		$body  = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#111;">';
		$body .= '<p>' . esc_html( $intro ) . '</p>';
		if ( '' !== $note ) {
			$body .= '<blockquote style="margin:0 0 16px;padding:12px 16px;background:#f6f7f9;border-left:3px solid #ccc;">' . nl2br( esc_html( $note ) ) . '</blockquote>';
		}
		$body .= '<h2 style="font-size:20px;margin:0 0 8px;">' . esc_html( $item_name ) . '</h2>';
		$body .= $price;
		$body .= $image;
		$body .= '<p><a href="' . esc_url( $url ) . '" style="display:inline-block;background:#111;color:#fff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:600;">' . esc_html__( 'View product', 'woocommerce-smart-affiliate-manager' ) . '</a></p>';
		$body .= '<p style="font-size:13px;color:#666;word-break:break-all;">' . esc_html__( 'Or copy this link:', 'woocommerce-smart-affiliate-manager' ) . ' ' . esc_html( $url ) . '</p>';
		$body .= '<p style="font-size:12px;color:#888;">' . esc_html( sprintf( /* translators: %s: store name. */ __( 'Sent via the %s share feature. You received this because a customer chose to share this product with you.', 'woocommerce-smart-affiliate-manager' ), $store ) ) . '</p>';
		$body .= '</div>';

		/**
		 * Filter the Share & Earn email body.
		 *
		 * @param string $body       HTML body.
		 * @param int    $product_id Product id.
		 * @param string $url        Share URL.
		 */
		$body = apply_filters( 'wsam_share_email_body', $body, $product_id, $url );

		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			'Reply-To: ' . $sender . ' <' . $user->user_email . '>',
		);

		$sent = 0;
		foreach ( $recipients as $to ) {
			if ( wp_mail( $to, $subject, $body, $headers ) ) {
				$sent++;
			}
		}
		return $sent;
	}

	/* --------------------------------------------------------------------- *
	 *  Admin screen
	 * --------------------------------------------------------------------- */

	/**
	 * Add the Share & Earn submenu.
	 */
	public function register_menu() {
		add_submenu_page(
			'wsam-dashboard',
			__( 'Share & Earn', 'woocommerce-smart-affiliate-manager' ),
			__( 'Share & Earn', 'woocommerce-smart-affiliate-manager' ),
			self::CAP,
			self::MENU_SLUG,
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Render the admin report.
	 */
	public function render_admin_page() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'woocommerce-smart-affiliate-manager' ) );
		}
		$file = WSAM_PLUGIN_DIR . 'admin/views/share-earn.php';
		if ( ! file_exists( $file ) ) {
			return;
		}
		$module   = $this;
		$settings = $this->settings;
		include $file;
	}
}

if ( ! function_exists( 'wsam_share_format_rate' ) ) {
	/**
	 * Format a commission rate without trailing zeros (5.00 -> 5).
	 *
	 * @param float $rate Rate.
	 * @return string
	 */
	function wsam_share_format_rate( $rate ) {
		$rate = (float) $rate;
		return rtrim( rtrim( number_format( $rate, 2, '.', '' ), '0' ), '.' );
	}
}

if ( ! function_exists( 'wsam_share_plain_price' ) ) {
	/**
	 * A price as plain text — wc_price() emits the currency symbol as an HTML
	 * entity, which would show up literally in an escaped page or in a
	 * WhatsApp message, so decode it here.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	function wsam_share_plain_price( $amount ) {
		$html = wc_price( (float) $amount );
		return html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, get_bloginfo( 'charset' ) );
	}
}
