<?php
/**
 * Admin controller: menus, actions, pages, settings, order integration.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Admin
 */
class WSAM_Admin {

	const CAP = 'wsam_manage_affiliates';

	/**
	 * Settings instance.
	 *
	 * @var WSAM_Settings
	 */
	private $settings;

	/**
	 * Register admin hooks.
	 */
	public function init() {
		$this->settings = new WSAM_Settings();

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_init', array( $this, 'handle_csv_export' ) );

		// Keep our admin screens clutter-free: suppress unrelated third-party
		// admin notices on Smart Affiliate pages (our own notices are rendered
		// inline within the page, so they are unaffected).
		add_action( 'in_admin_header', array( $this, 'suppress_foreign_notices' ), 1000 );

		// Order meta box (affiliate info).
		add_action( 'add_meta_boxes', array( $this, 'add_order_meta_box' ) );

		// "Affiliate" column on the Orders list (legacy posts + HPOS).
		add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_order_list_column' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_order_list_column_legacy' ), 10, 2 );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'add_order_list_column' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'render_order_list_column_hpos' ), 10, 2 );

		// Product commission fields.
		add_action( 'woocommerce_product_options_general_product_data', array( $this, 'product_commission_fields' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_product_commission_fields' ) );

		// Coupon affiliate assignment field.
		add_action( 'woocommerce_coupon_options', array( $this, 'coupon_affiliate_field' ) );
		add_action( 'woocommerce_coupon_options_save', array( $this, 'save_coupon_affiliate_field' ) );

		// Category commission fields.
		add_action( 'product_cat_edit_form_fields', array( $this, 'category_commission_fields' ) );
		add_action( 'edited_product_cat', array( $this, 'save_category_commission_fields' ) );
	}

	/**
	 * Remove admin notices registered by other plugins/themes on our own
	 * Smart Affiliate screens. Runs late (priority 1000) on in_admin_header so
	 * every notice is already registered by the time we strip them.
	 */
	public function suppress_foreign_notices() {
		if ( ! $this->is_wsam_screen() ) {
			return;
		}
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
	}

	/**
	 * Whether the current admin screen belongs to this plugin.
	 *
	 * @return bool
	 */
	private function is_wsam_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection, no state change.
		if ( isset( $_GET['page'] ) && 0 === strpos( sanitize_key( wp_unslash( $_GET['page'] ) ), 'wsam' ) ) {
			return true;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return ( $screen && false !== strpos( (string) $screen->id, 'wsam' ) );
	}

	/**
	 * Register the admin menu and submenus.
	 */
	public function register_menu() {
		$cap = self::CAP;

		add_menu_page(
			__( 'Smart Affiliate', 'woocommerce-smart-affiliate-manager' ),
			__( 'Smart Affiliate', 'woocommerce-smart-affiliate-manager' ),
			$cap,
			'wsam-dashboard',
			array( $this, 'render_dashboard' ),
			'dashicons-networking',
			56
		);

		$pages = array(
			'wsam-dashboard'        => array( __( 'Dashboard', 'woocommerce-smart-affiliate-manager' ), 'render_dashboard' ),
			'wsam-affiliates'       => array( __( 'Affiliates', 'woocommerce-smart-affiliate-manager' ), 'render_affiliates' ),
			'wsam-referrals'        => array( __( 'Referrals', 'woocommerce-smart-affiliate-manager' ), 'render_referrals' ),
			'wsam-links'            => array( __( 'Links', 'woocommerce-smart-affiliate-manager' ), 'render_links' ),
			'wsam-clicks'           => array( __( 'Clicks', 'woocommerce-smart-affiliate-manager' ), 'render_clicks' ),
			'wsam-payouts'          => array( __( 'Payouts', 'woocommerce-smart-affiliate-manager' ), 'render_payouts' ),
			'wsam-coupons'          => array( __( 'Coupons', 'woocommerce-smart-affiliate-manager' ), 'render_coupons' ),
			'wsam-reports'          => array( __( 'Reports', 'woocommerce-smart-affiliate-manager' ), 'render_reports' ),
			'wsam-marketing-assets' => array( __( 'Marketing Assets', 'woocommerce-smart-affiliate-manager' ), 'render_marketing_assets' ),
			'wsam-settings'         => array( __( 'Settings', 'woocommerce-smart-affiliate-manager' ), 'render_settings' ),
		);

		foreach ( $pages as $slug => $data ) {
			add_submenu_page( 'wsam-dashboard', $data[0], $data[0], $cap, $slug, array( $this, $data[1] ) );
		}
	}

	/**
	 * Enqueue admin CSS/JS on plugin pages.
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue_assets( $hook ) {
		if ( false === strpos( $hook, 'wsam' ) ) {
			return;
		}
		wp_enqueue_style( 'wsam-admin', WSAM_PLUGIN_URL . 'assets/css/admin.css', array(), WSAM_VERSION );
		wp_enqueue_script( 'wsam-admin', WSAM_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery' ), WSAM_VERSION, true );
	}

	/* --------------------------------------------------------------------- *
	 *  Action handlers
	 * --------------------------------------------------------------------- */

	/**
	 * Handle row/bulk actions from list tables and forms.
	 */
	public function handle_actions() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- individual nonce checks below.
		$action = isset( $_REQUEST['wsam_action'] ) ? sanitize_key( wp_unslash( $_REQUEST['wsam_action'] ) ) : '';
		// phpcs:enable
		if ( ! $action ) {
			$this->handle_bulk_actions();
			$this->handle_forms();
			return;
		}

		// Affiliate actions.
		if ( isset( $_GET['affiliate_id'] ) ) {
			$id = absint( wp_unslash( $_GET['affiliate_id'] ) );
			check_admin_referer( 'wsam_affiliate_action_' . $id );
			$model = new WSAM_Affiliate();
			switch ( $action ) {
				case 'approve':
					$model->set_status( $id, 'approved' );
					break;
				case 'reject':
					$model->set_status( $id, 'rejected' );
					break;
				case 'suspend':
					$model->set_status( $id, 'suspended' );
					break;
				case 'delete':
					$model->delete( $id );
					break;
				case 'resend_approval':
					$result = WSAM_Email::resend_affiliate_approved( $id );
					$extra  = array( 'wsam_resend' => $result );
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked above.
					$return = isset( $_GET['return'] ) ? sanitize_key( wp_unslash( $_GET['return'] ) ) : '';
					if ( in_array( $return, array( 'edit', 'view' ), true ) ) {
						$extra['action'] = $return;
						$extra['id']     = $id;
					}
					$this->redirect_clean( 'wsam-affiliates', $extra );
					break;
			}
			// Return to the details screen when the action was taken from there.
			$return = isset( $_GET['return'] ) ? sanitize_key( wp_unslash( $_GET['return'] ) ) : '';
			if ( 'view' === $return && 'delete' !== $action ) {
				$this->redirect_clean( 'wsam-affiliates', array( 'action' => 'view', 'id' => $id, 'updated' => 1 ) );
			}
			$this->redirect_clean( 'wsam-affiliates' );
		}

		// Referral actions.
		if ( isset( $_GET['referral_id'] ) ) {
			$id = absint( wp_unslash( $_GET['referral_id'] ) );
			check_admin_referer( 'wsam_referral_action_' . $id );
			$model = new WSAM_Referral();
			if ( in_array( $action, array( 'approve', 'reject' ), true ) ) {
				$model->set_status( $id, 'approve' === $action ? 'approved' : 'rejected' );
			}
			$this->redirect_clean( 'wsam-referrals' );
		}

		// Link actions.
		if ( isset( $_GET['link_id'] ) ) {
			$id = absint( wp_unslash( $_GET['link_id'] ) );
			check_admin_referer( 'wsam_link_action_' . $id );
			$model = new WSAM_Link_Manager();
			switch ( $action ) {
				case 'approve':
				case 'enable':
					$model->update( $id, array( 'status' => 'active' ) );
					do_action( 'wsam_link_status_changed', $id, 'active' );
					break;
				case 'reject':
				case 'disable':
					$model->update( $id, array( 'status' => 'disabled' ) );
					do_action( 'wsam_link_status_changed', $id, 'disabled' );
					break;
				case 'delete':
					$model->delete( $id );
					break;
			}
			$this->redirect_clean( 'wsam-links' );
		}

		// Payout actions.
		if ( isset( $_GET['payout_id'] ) ) {
			$id = absint( wp_unslash( $_GET['payout_id'] ) );
			check_admin_referer( 'wsam_payout_action_' . $id );
			if ( 'mark_paid' === $action ) {
				( new WSAM_Payout() )->mark_paid( $id );
			}
			$this->redirect_clean( 'wsam-payouts' );
		}
	}

	/**
	 * Handle bulk actions posted from list tables.
	 */
	private function handle_bulk_actions() {
		// Affiliates bulk.
		if ( isset( $_POST['affiliate_ids'] ) && check_admin_referer( 'bulk-affiliates' ) ) {
			$bulk  = $this->current_bulk_action();
			$ids   = array_map( 'absint', (array) wp_unslash( $_POST['affiliate_ids'] ) );
			$model = new WSAM_Affiliate();
			if ( 'resend_approval' === $bulk ) {
				$counts = array( 'sent' => 0, 'failed' => 0, 'skipped' => 0 );
				foreach ( $ids as $id ) {
					$result = WSAM_Email::resend_affiliate_approved( $id );
					if ( 'sent' === $result ) {
						++$counts['sent'];
					} elseif ( 'failed' === $result ) {
						++$counts['failed'];
					} else {
						++$counts['skipped'];
					}
				}
				$this->redirect_clean(
					'wsam-affiliates',
					array(
						'wsam_resend'         => 'bulk',
						'wsam_resend_sent'    => $counts['sent'],
						'wsam_resend_failed'  => $counts['failed'],
						'wsam_resend_skipped' => $counts['skipped'],
					)
				);
			}
			foreach ( $ids as $id ) {
				switch ( $bulk ) {
					case 'approve':
						$model->set_status( $id, 'approved' );
						break;
					case 'reject':
						$model->set_status( $id, 'rejected' );
						break;
					case 'suspend':
						$model->set_status( $id, 'suspended' );
						break;
					case 'delete':
						$model->delete( $id );
						break;
				}
			}
			$this->redirect_clean( 'wsam-affiliates' );
		}

		// Referrals bulk.
		if ( isset( $_POST['referral_ids'] ) && check_admin_referer( 'bulk-referrals' ) ) {
			$bulk  = $this->current_bulk_action();
			$ids   = array_map( 'absint', (array) wp_unslash( $_POST['referral_ids'] ) );
			$model = new WSAM_Referral();
			foreach ( $ids as $id ) {
				if ( in_array( $bulk, array( 'approve', 'reject' ), true ) ) {
					$model->set_status( $id, 'approve' === $bulk ? 'approved' : 'rejected' );
				}
			}
			$this->redirect_clean( 'wsam-referrals' );
		}

		// Payouts bulk (since 1.8.7).
		if ( isset( $_POST['payout_ids'] ) && check_admin_referer( 'bulk-payouts' ) ) {
			$bulk = $this->current_bulk_action();
			$ids  = array_filter( array_map( 'absint', (array) wp_unslash( $_POST['payout_ids'] ) ) );
			if ( $ids && 'export_xlsx' === $bulk ) {
				WSAM_CSV::export_payouts_xlsx( array( 'ids' => $ids ) );
			}
			if ( $ids && 'mark_paid' === $bulk ) {
				$model = new WSAM_Payout();
				foreach ( $ids as $id ) {
					$model->mark_paid( $id );
				}
			}
			$back = wp_get_referer();
			if ( $back ) {
				wp_safe_redirect( $back );
				exit;
			}
			$this->redirect_clean( 'wsam-payouts' );
		}
	}

	/**
	 * Read the selected bulk action from either dropdown.
	 *
	 * @return string
	 */
	private function current_bulk_action() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- caller verifies nonce.
		$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
		if ( '-1' === $action || '' === $action ) {
			$action = isset( $_POST['action2'] ) ? sanitize_key( wp_unslash( $_POST['action2'] ) ) : '';
		}
		// phpcs:enable
		return $action;
	}

	/**
	 * Handle plugin form submissions (settings, add affiliate, generate payout, etc.).
	 */
	private function handle_forms() {
		// Save settings.
		if ( isset( $_POST['wsam_save_settings'] ) && check_admin_referer( 'wsam_settings' ) ) {
			$this->save_settings();
			$tab = isset( $_POST['wsam_tab'] ) ? sanitize_key( wp_unslash( $_POST['wsam_tab'] ) ) : '';
			$this->redirect_clean( 'wsam-settings', array_filter( array( 'updated' => 1, 'tab' => $tab ) ) );
		}

		// Manual add affiliate.
		if ( isset( $_POST['wsam_add_affiliate'] ) && check_admin_referer( 'wsam_add_affiliate' ) ) {
			$this->create_affiliate_from_post();
			$this->redirect_clean( 'wsam-affiliates', array( 'created' => 1 ) );
		}

		// Update affiliate (edit screen).
		if ( isset( $_POST['wsam_update_affiliate'] ) && check_admin_referer( 'wsam_update_affiliate' ) ) {
			$id    = isset( $_POST['affiliate_id'] ) ? absint( wp_unslash( $_POST['affiliate_id'] ) ) : 0;
			$model = new WSAM_Affiliate();

			$fields = array(
				'status'          => isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'pending',
				'commission_type' => isset( $_POST['commission_type'] ) ? sanitize_key( wp_unslash( $_POST['commission_type'] ) ) : 'percentage',
				'commission_rate' => isset( $_POST['commission_rate'] ) ? (float) wp_unslash( $_POST['commission_rate'] ) : 0,
				'payment_email'   => isset( $_POST['payment_email'] ) ? sanitize_email( wp_unslash( $_POST['payment_email'] ) ) : '',
				'bank_name'       => isset( $_POST['bank_name'] ) ? sanitize_text_field( wp_unslash( $_POST['bank_name'] ) ) : '',
				'bank_account_name'   => isset( $_POST['bank_account_name'] ) ? sanitize_text_field( wp_unslash( $_POST['bank_account_name'] ) ) : '',
				'bank_account_number' => isset( $_POST['bank_account_number'] ) ? sanitize_text_field( wp_unslash( $_POST['bank_account_number'] ) ) : '',
				'notes'           => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
				'max_links'       => isset( $_POST['max_links'] ) ? (int) wp_unslash( $_POST['max_links'] ) : -1,
				'can_set_own_slug'=> isset( $_POST['can_set_own_slug'] ) ? (int) wp_unslash( $_POST['can_set_own_slug'] ) : -1,
			);

			// Payment email is compulsory: a blank or invalid entry keeps the saved one.
			if ( '' === $fields['payment_email'] || ! is_email( $fields['payment_email'] ) ) {
				unset( $fields['payment_email'] );
			}

			// Custom slug with uniqueness validation.
			if ( isset( $_POST['custom_slug'] ) ) {
				$slug = $model->sanitize_slug( wp_unslash( $_POST['custom_slug'] ) );
				if ( '' === $slug || $model->is_slug_available( $slug, $id ) ) {
					$fields['custom_slug'] = $slug;
				} else {
					$this->redirect_clean( 'wsam-affiliates', array( 'action' => 'edit', 'id' => $id, 'slug_taken' => 1 ) );
				}
			}

			// Remember the current status so a change made here fires the same
			// notification hooks (approval/rejection email, auto-coupon) as the
			// Approve/Reject links on the Affiliates list.
			$before     = $model->get( $id );
			$old_status = $before ? (string) $before->status : '';
			$new_status = $fields['status'];
			if ( ! in_array( $new_status, WSAM_Affiliate::statuses(), true ) ) {
				$new_status       = $old_status ? $old_status : 'pending';
				$fields['status'] = $new_status;
			}

			$updated = $model->update( $id, $fields );

			if ( $updated && $old_status !== $new_status ) {
				/** This action is documented in includes/class-wsam-affiliate.php */
				do_action( 'wsam_affiliate_status_changed', absint( $id ), $new_status );
			}

			// Contact details (stored as user meta on the affiliate's account).
			$contact_row = $model->get( $id );
			if ( $contact_row && ! empty( $contact_row->user_id ) ) {
				$contact_uid = (int) $contact_row->user_id;
				if ( isset( $_POST['wsam_website'] ) ) {
					$website = esc_url_raw( trim( wp_unslash( $_POST['wsam_website'] ) ) );
					'' === $website ? delete_user_meta( $contact_uid, WSAM_Affiliate::META_WEBSITE ) : update_user_meta( $contact_uid, WSAM_Affiliate::META_WEBSITE, $website );
				}
				if ( isset( $_POST['wsam_phone'] ) ) {
					$phone = sanitize_text_field( wp_unslash( $_POST['wsam_phone'] ) );
					'' === $phone ? delete_user_meta( $contact_uid, WSAM_Affiliate::META_PHONE ) : update_user_meta( $contact_uid, WSAM_Affiliate::META_PHONE, $phone );
				}
			}

			// Share & Earn: pay this affiliate in store credit (or back to cash).
			if ( isset( $_POST['wsam_share_credit_present'] ) ) {
				$row = $model->get( $id );
				if ( $row && ! empty( $row->user_id ) ) {
					if ( ! empty( $_POST['wsam_share_credit'] ) ) {
						update_user_meta( (int) $row->user_id, WSAM_Share_Earn::USER_META, 1 );
					} else {
						delete_user_meta( (int) $row->user_id, WSAM_Share_Earn::USER_META );
					}
				}
			}

			/**
			 * Fires after the affiliate edit screen is saved (nonce already
			 * verified), so add-ons can save their own fields.
			 *
			 * @since 1.8.14
			 * @param int $id Affiliate id.
			 */
			do_action( 'wsam_admin_affiliate_saved', $id );

			/**
			 * Filter where the admin lands after saving an affiliate.
			 *
			 * @since 1.8.14
			 * @param array $args Query args for the Affiliates page.
			 * @param int   $id   Affiliate id.
			 */
			$this->redirect_clean( 'wsam-affiliates', (array) apply_filters( 'wsam_admin_affiliate_saved_redirect_args', array( 'updated' => 1 ), $id ) );
		}

		// Generate payout batch.
		if ( isset( $_POST['wsam_generate_payout'] ) && check_admin_referer( 'wsam_generate_payout' ) ) {
			$affiliate_id = isset( $_POST['affiliate_id'] ) ? absint( wp_unslash( $_POST['affiliate_id'] ) ) : 0;
			$method       = isset( $_POST['payout_method'] ) ? sanitize_key( wp_unslash( $_POST['payout_method'] ) ) : 'bank_transfer';
			if ( $affiliate_id ) {
				( new WSAM_Payout() )->generate_batch( $affiliate_id, $method );
			}
			$this->redirect_clean( 'wsam-payouts', array( 'batch' => 1 ) );
		}

		// Save marketing asset.
		if ( isset( $_POST['wsam_save_asset'] ) && check_admin_referer( 'wsam_save_asset' ) ) {
			$this->save_marketing_asset();
			$this->redirect_clean( 'wsam-marketing-assets', array( 'saved' => 1 ) );
		}
	}

	/**
	 * Persist settings from the settings form.
	 */
	private function save_settings() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified by caller.
		$raw = wp_unslash( $_POST );
		// phpcs:enable

		$checkboxes = array(
			'program_enabled', 'auto_approve_affiliates',
			'allow_product_links', 'allow_category_links', 'allow_custom_slugs',
			'allow_affiliate_custom_slug',
			'require_link_approval', 'include_child_categories', 'enable_discount_links',
			'discount_combine_coupons', 'discount_reduces_commission',
			'commission_include_tax', 'commission_include_shipping',
			'emails_admin_enabled', 'emails_affiliate_enabled',
			'hash_ip', 'delete_data_on_uninstall', 'allow_self_referral', 'allow_self_discount',
			'share_earn_enabled', 'share_earn_show_on_product', 'share_earn_new_customers_only',
			'credit_allow_redemption', 'credit_auto_apply', 'credit_hide_bank_fields',
		);
		foreach ( $checkboxes as $key ) {
			$this->settings->set( $key, isset( $raw[ $key ] ) ? 1 : 0 );
		}

		$ints = array(
			'cookie_duration_days', 'default_commission_rate', 'link_expiry_days',
			'max_links_per_affiliate',
			'max_discount_percentage', 'max_discount_fixed', 'discount_expiry_days',
			'discount_max_usage', 'discount_min_price', 'minimum_payout', 'data_retention_days',
			'share_earn_commission_rate', 'share_earn_max_emails_per_day', 'share_earn_max_recipients',
			'credit_expiry_days', 'credit_hold_days',
			'points_per_currency', 'points_store_value',
		);
		foreach ( $ints as $key ) {
			if ( isset( $raw[ $key ] ) ) {
				$this->settings->set( $key, (float) $raw[ $key ] );
			}
		}

		$strings = array(
			'referral_param', 'attribution_rule', 'default_commission_type', 'commission_basis',
			'share_earn_commission_type', 'share_earn_group_name', 'share_earn_heading',
			'credit_label',
		);
		foreach ( $strings as $key ) {
			if ( isset( $raw[ $key ] ) ) {
				$this->settings->set( $key, sanitize_text_field( $raw[ $key ] ) );
			}
		}

		// Reward mode is a fixed choice — never trust an arbitrary value here,
		// since anything unrecognised would silently mean "pay cash".
		if ( isset( $raw['share_earn_reward'] ) ) {
			$reward = sanitize_key( $raw['share_earn_reward'] );
			$reward = in_array( $reward, array( 'cash', 'points', 'loyalty', 'yith' ), true ) ? $reward : 'store_credit';
			$this->settings->set( 'share_earn_reward', $reward );
			delete_transient( 'wsam_loyalty_transfer_check' ); // Move balances on the next page load.
		}
		if ( isset( $raw['points_store_type'] ) ) {
			$ptype = sanitize_key( $raw['points_store_type'] );
			$this->settings->set( 'points_store_type', in_array( $ptype, array( 'fixed', 'percentage', 'none' ), true ) ? $ptype : 'percentage' );
		}
		if ( isset( $raw['points_per_currency'] ) ) {
			$this->settings->set( 'points_per_currency', max( 1, (int) $raw['points_per_currency'] ) );
		}
		if ( isset( $raw['points_store_value'] ) ) {
			$this->settings->set( 'points_store_value', max( 0, (float) $raw['points_store_value'] ) );
		}

		// Share & Earn: URL, free-text templates and the channel list.
		if ( isset( $raw['share_earn_terms_url'] ) ) {
			$this->settings->set( 'share_earn_terms_url', esc_url_raw( $raw['share_earn_terms_url'] ) );
		}
		foreach ( array( 'share_earn_intro', 'share_earn_message_template', 'share_earn_email_subject', 'share_earn_email_intro' ) as $key ) {
			if ( isset( $raw[ $key ] ) ) {
				$this->settings->set( $key, sanitize_textarea_field( $raw[ $key ] ) );
			}
		}
		if ( isset( $raw['wsam_share_channels_present'] ) ) {
			$allowed  = array( 'whatsapp', 'email', 'copy' );
			$selected = isset( $raw['share_earn_channels'] ) ? array_map( 'sanitize_key', (array) $raw['share_earn_channels'] ) : array();
			$this->settings->set( 'share_earn_channels', array_values( array_intersect( $allowed, $selected ) ) );
		}

		if ( isset( $raw['admin_email_recipient'] ) ) {
			$this->settings->set( 'admin_email_recipient', sanitize_email( $raw['admin_email_recipient'] ) );
		}

		// Email sender + footer.
		if ( isset( $raw['emails_from_name'] ) ) {
			$this->settings->set( 'emails_from_name', sanitize_text_field( $raw['emails_from_name'] ) );
		}
		if ( isset( $raw['emails_from_address'] ) ) {
			$this->settings->set( 'emails_from_address', sanitize_email( $raw['emails_from_address'] ) );
		}
		if ( isset( $raw['emails_footer_text'] ) ) {
			$this->settings->set( 'emails_footer_text', sanitize_text_field( $raw['emails_footer_text'] ) );
		}

		// Per-notification templates. Only when the template section was on the
		// submitted form, so a checkbox that simply was not rendered is never
		// mistaken for "switched off".
		if ( isset( $raw['wsam_email_templates_present'] ) ) {
			foreach ( array_keys( WSAM_Email::templates() ) as $tpl_id ) {
				$key = WSAM_Email::PREFIX . sanitize_key( $tpl_id );
				$this->settings->set( $key . '_enabled', isset( $raw[ $key . '_enabled' ] ) ? 1 : 0 );
				if ( isset( $raw[ $key . '_subject' ] ) ) {
					$this->settings->set( $key . '_subject', sanitize_text_field( $raw[ $key . '_subject' ] ) );
				}
				if ( isset( $raw[ $key . '_body' ] ) ) {
					$this->settings->set( $key . '_body', wp_kses_post( $raw[ $key . '_body' ] ) );
				}
			}
		}
		if ( isset( $raw['payout_instructions'] ) ) {
			$this->settings->set( 'payout_instructions', sanitize_textarea_field( $raw['payout_instructions'] ) );
		}

		// Excluded products / categories (comma-separated IDs).
		foreach ( array( 'excluded_products', 'excluded_categories' ) as $key ) {
			if ( isset( $raw[ $key ] ) ) {
				$ids = array_filter( array_map( 'absint', array_map( 'trim', explode( ',', $raw[ $key ] ) ) ) );
				$this->settings->set( $key, array_values( $ids ) );
			}
		}

		/**
		 * Fires after the settings screen is saved, so modules can react (e.g.
		 * Share & Earn keeps its affiliate group in step with the saved rate).
		 */
		do_action( 'wsam_settings_saved' );
	}

	/**
	 * Create an affiliate from the manual add form.
	 */
	private function create_affiliate_from_post() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified by caller.
		$raw = wp_unslash( $_POST );
		// phpcs:enable
		$user_id = isset( $raw['user_id'] ) ? absint( $raw['user_id'] ) : 0;

		( new WSAM_Affiliate() )->create(
			array(
				'user_id'         => $user_id,
				'status'          => isset( $raw['status'] ) ? sanitize_key( $raw['status'] ) : 'approved',
				'commission_type' => isset( $raw['commission_type'] ) ? sanitize_key( $raw['commission_type'] ) : 'percentage',
				'commission_rate' => isset( $raw['commission_rate'] ) ? (float) $raw['commission_rate'] : 0,
				'payment_email'   => isset( $raw['payment_email'] ) ? sanitize_email( $raw['payment_email'] ) : '',
			)
		);
	}

	/**
	 * Save a marketing asset (stored as options for simplicity).
	 */
	private function save_marketing_asset() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified by caller.
		$raw = wp_unslash( $_POST );
		// phpcs:enable
		$assets   = get_option( 'wsam_marketing_assets', array() );
		$assets[] = array(
			'title'   => isset( $raw['asset_title'] ) ? sanitize_text_field( $raw['asset_title'] ) : '',
			'type'    => isset( $raw['asset_type'] ) ? sanitize_key( $raw['asset_type'] ) : 'text',
			'content' => isset( $raw['asset_content'] ) ? wp_kses_post( $raw['asset_content'] ) : '',
			'image'   => isset( $raw['asset_image'] ) ? esc_url_raw( $raw['asset_image'] ) : '',
		);
		update_option( 'wsam_marketing_assets', $assets );
	}

	/**
	 * Redirect to a clean plugin page URL.
	 *
	 * @param string $page  Page slug.
	 * @param array  $extra Extra query args.
	 */
	private function redirect_clean( $page, $extra = array() ) {
		$url = add_query_arg( array_merge( array( 'page' => $page ), $extra ), admin_url( 'admin.php' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Handle CSV export requests.
	 */
	public function handle_csv_export() {
		// Reports page: "Export selected to CSV" (tick affiliates, since 1.17.0).
		if ( isset( $_POST['wsam_export_selected'] ) ) {
			if ( ! current_user_can( self::CAP ) ) {
				return;
			}
			check_admin_referer( 'wsam_export' );
			$ids = isset( $_POST['affiliate_ids'] ) ? array_values( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['affiliate_ids'] ) ) ) ) : array();
			if ( ! $ids ) {
				wp_safe_redirect( admin_url( 'admin.php?page=wsam-reports' ) );
				exit;
			}
			$args = array( 'affiliate_ids' => $ids );
			if ( ! empty( $_POST['date_from'] ) ) {
				$args['date_from'] = sanitize_text_field( wp_unslash( $_POST['date_from'] ) );
			}
			if ( ! empty( $_POST['date_to'] ) ) {
				$args['date_to'] = sanitize_text_field( wp_unslash( $_POST['date_to'] ) );
			}
			WSAM_CSV::export( 'referrals', $args );
			return;
		}

		if ( ! isset( $_GET['wsam_export'] ) ) {
			return;
		}
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		check_admin_referer( 'wsam_export' );
		$type = sanitize_key( wp_unslash( $_GET['wsam_export'] ) );
		$args = array();
		if ( isset( $_GET['date_from'] ) ) {
			$args['date_from'] = sanitize_text_field( wp_unslash( $_GET['date_from'] ) );
		}
		if ( isset( $_GET['date_to'] ) ) {
			$args['date_to'] = sanitize_text_field( wp_unslash( $_GET['date_to'] ) );
		}
		if ( 'referrals' === $type && ! empty( $_GET['affiliate_id'] ) ) {
			$args['affiliate_ids'] = array( absint( wp_unslash( $_GET['affiliate_id'] ) ) );
		}
		if ( in_array( $type, array( 'payouts', 'payouts_xlsx' ), true ) ) {
			if ( ! empty( $_GET['status'] ) ) {
				$args['status'] = sanitize_key( wp_unslash( $_GET['status'] ) );
			}
			if ( ! empty( $_GET['affiliate_id'] ) ) {
				$args['affiliate_id'] = absint( wp_unslash( $_GET['affiliate_id'] ) );
			}
		}
		WSAM_CSV::export( $type, $args );
	}

	/* --------------------------------------------------------------------- *
	 *  Page renderers
	 * --------------------------------------------------------------------- */

	/**
	 * Render a template from admin/views.
	 *
	 * @param string $view View file (without extension).
	 * @param array  $data Data to extract.
	 */
	private function view( $view, $data = array() ) {
		$file = WSAM_PLUGIN_DIR . 'admin/views/' . $view . '.php';
		if ( ! file_exists( $file ) ) {
			echo '<div class="wrap"><p>' . esc_html__( 'View not found.', 'woocommerce-smart-affiliate-manager' ) . '</p></div>';
			return;
		}
		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- controlled data.
		extract( $data );
		include $file;
	}

	/**
	 * Dashboard page.
	 */
	public function render_dashboard() {
		$affiliate = new WSAM_Affiliate();
		$referral  = new WSAM_Referral();
		$reports   = new WSAM_Reports();
		$this->view(
			'dashboard',
			array(
				'stats' => array(
					'total_affiliates'    => $affiliate->count(),
					'pending_affiliates'  => $affiliate->count( 'pending' ),
					'total_clicks'        => $reports->count_clicks(),
					'total_referrals'     => $referral->count(),
					'pending_commission'  => $referral->sum_commission( 0, 'pending' ),
					'approved_commission' => $referral->sum_commission( 0, 'approved' ),
					'paid_commission'     => $referral->sum_commission( 0, 'paid' ),
					'conversion_rate'     => $reports->conversion_rate(),
				),
				'top_affiliates' => $reports->top_affiliates( 5 ),
				'top_links'      => $reports->top_links( 5 ),
				'recent'         => $reports->recent_referrals( 8 ),
			)
		);
	}

	/**
	 * Affiliates page (list + edit + add).
	 */
	public function render_affiliates() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- view routing only.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$id     = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		// phpcs:enable
		if ( 'edit' === $action && $id ) {
			$this->view( 'affiliate-edit', array( 'affiliate' => ( new WSAM_Affiliate() )->get( $id ) ) );
			return;
		}
		if ( 'view' === $action && $id ) {
			$this->view( 'affiliate-view', array( 'affiliate' => ( new WSAM_Affiliate() )->get( $id ) ) );
			return;
		}
		$table = new WSAM_Affiliates_List_Table();
		$table->prepare_items();
		$this->view( 'affiliates', array( 'table' => $table ) );
	}

	/**
	 * Referrals page.
	 */
	public function render_referrals() {
		$table = new WSAM_Referrals_List_Table();
		$table->prepare_items();
		$this->view( 'referrals', array( 'table' => $table ) );
	}

	/**
	 * Links page.
	 */
	public function render_links() {
		$table = new WSAM_Links_List_Table();
		$table->prepare_items();
		$this->view( 'links', array( 'table' => $table ) );
	}

	/**
	 * Clicks page.
	 */
	public function render_clicks() {
		$table = new WSAM_Clicks_List_Table();
		$table->prepare_items();
		$this->view( 'clicks', array( 'table' => $table ) );
	}

	/**
	 * Payouts page.
	 */
	public function render_payouts() {
		$table = new WSAM_Payouts_List_Table();
		$table->prepare_items();
		$affiliates = ( new WSAM_Affiliate() )->query( array( 'status' => 'approved', 'per_page' => 500 ) );
		$this->view( 'payouts', array( 'table' => $table, 'affiliates' => $affiliates ) );
	}

	/**
	 * Coupons page.
	 */
	public function render_coupons() {
		$this->view( 'coupons' );
	}

	/**
	 * Reports page.
	 */
	public function render_reports() {
		$this->view( 'reports', array( 'reports' => new WSAM_Reports() ) );
	}

	/**
	 * Marketing assets page.
	 */
	public function render_marketing_assets() {
		$this->view( 'marketing-assets', array( 'assets' => get_option( 'wsam_marketing_assets', array() ) ) );
	}

	/**
	 * Settings page.
	 */
	public function render_settings() {
		$this->view( 'settings', array( 'settings' => $this->settings ) );
	}

	/* --------------------------------------------------------------------- *
	 *  WooCommerce integration UI
	 * --------------------------------------------------------------------- */

	/**
	 * Register the order meta box (supports both post and HPOS screens).
	 */
	public function add_order_meta_box() {
		$screens = array( 'shop_order', 'woocommerce_page_wc-orders' );
		foreach ( $screens as $screen ) {
			add_meta_box(
				'wsam_order_affiliate',
				__( 'Affiliate Attribution', 'woocommerce-smart-affiliate-manager' ),
				array( $this, 'render_order_meta_box' ),
				$screen,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render the order meta box content.
	 *
	 * @param mixed $post_or_order Post or order object.
	 */
	public function render_order_meta_box( $post_or_order ) {
		$order = ( $post_or_order instanceof WC_Order ) ? $post_or_order : wc_get_order( is_object( $post_or_order ) ? $post_or_order->ID : $post_or_order );
		if ( ! $order ) {
			echo '<p>' . esc_html__( 'No order.', 'woocommerce-smart-affiliate-manager' ) . '</p>';
			return;
		}
		$affiliate_id = $order->get_meta( '_wsam_affiliate_id' );
		if ( ! $affiliate_id ) {
			echo '<p>' . esc_html__( 'No affiliate attribution for this order.', 'woocommerce-smart-affiliate-manager' ) . '</p>';
			return;
		}
		$affiliate = ( new WSAM_Affiliate() )->get( $affiliate_id );
		$source    = $order->get_meta( '_wsam_referral_source' );
		echo '<p><strong>' . esc_html__( 'Affiliate:', 'woocommerce-smart-affiliate-manager' ) . '</strong> ' . esc_html( $affiliate ? $affiliate->affiliate_code : $affiliate_id ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Source:', 'woocommerce-smart-affiliate-manager' ) . '</strong> ' . esc_html( ucfirst( $source ) ) . '</p>';
		$referrals = ( new WSAM_Referral() )->get_by_order( $order->get_id() );
		if ( $referrals ) {
			foreach ( $referrals as $ref ) {
				$note  = WSAM_Referral::commission_note( $ref, 'admin' );
				$label = '' !== $note ? $note . ':' : __( 'Commission:', 'woocommerce-smart-affiliate-manager' );
				$owner = WSAM_Referral::is_bonus_referral( $ref ) ? ( new WSAM_Affiliate() )->get( (int) $ref->affiliate_id ) : null;
				echo '<p><strong>' . esc_html( $label ) . '</strong> ' . wp_kses_post( wc_price( (float) $ref->commission_amount ) ) . ' (' . esc_html( $ref->status ) . ')' . ( $owner ? ' &mdash; ' . esc_html( $owner->affiliate_code ) : '' ) . '</p>';
			}
		}
	}

	/**
	 * Add an "Affiliate" column to the Orders list (before the Total column).
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public function add_order_list_column( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			if ( in_array( $key, array( 'order_total', 'total' ), true ) && ! isset( $new['wsam_affiliate'] ) ) {
				$new['wsam_affiliate'] = __( 'Affiliate', 'woocommerce-smart-affiliate-manager' );
			}
			$new[ $key ] = $label;
		}
		if ( ! isset( $new['wsam_affiliate'] ) ) {
			$new['wsam_affiliate'] = __( 'Affiliate', 'woocommerce-smart-affiliate-manager' );
		}
		return $new;
	}

	/**
	 * Render the Affiliate column on the HPOS orders screen.
	 *
	 * @param string   $column Column key.
	 * @param WC_Order $order  Order.
	 */
	public function render_order_list_column_hpos( $column, $order ) {
		if ( 'wsam_affiliate' !== $column ) {
			return;
		}
		$this->order_affiliate_cell( $order instanceof WC_Order ? $order : wc_get_order( $order ) );
	}

	/**
	 * Render the Affiliate column on the legacy (post-based) orders screen.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Order post id.
	 */
	public function render_order_list_column_legacy( $column, $post_id ) {
		if ( 'wsam_affiliate' !== $column ) {
			return;
		}
		$this->order_affiliate_cell( wc_get_order( $post_id ) );
	}

	/**
	 * Output the affiliate + commission summary for an order in the list.
	 *
	 * @param WC_Order|false $order Order.
	 */
	private function order_affiliate_cell( $order ) {
		if ( ! $order instanceof WC_Order ) {
			echo '<span style="color:#94A3B8">&mdash;</span>';
			return;
		}
		$affiliate_id = (int) $order->get_meta( '_wsam_affiliate_id' );
		if ( ! $affiliate_id ) {
			echo '<span style="color:#94A3B8">&mdash;</span>';
			return;
		}

		$affiliate = ( new WSAM_Affiliate() )->get( $affiliate_id );

		// Name, email and code (admin_label() escapes everything it returns).
		echo WSAM_Affiliate::admin_label( $affiliate, $affiliate_id ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in admin_label().

		$referrals = ( new WSAM_Referral() )->get_by_order( $order->get_id() );
		if ( $referrals ) {
			$ref = $referrals[0];
			echo '<br><small>' . wp_kses_post( wc_price( (float) $ref->commission_amount ) ) . ' (' . esc_html( $ref->status ) . ')</small>';
		}
	}

	/**
	 * Product-level commission fields on the product edit screen.
	 */
	public function product_commission_fields() {
		global $post;
		echo '<div class="options_group">';
		woocommerce_wp_select(
			array(
				'id'      => WSAM_Commission::PRODUCT_TYPE_META,
				'label'   => __( 'Affiliate commission type', 'woocommerce-smart-affiliate-manager' ),
				'options' => array(
					''           => __( 'Use default', 'woocommerce-smart-affiliate-manager' ),
					'percentage' => __( 'Percentage', 'woocommerce-smart-affiliate-manager' ),
					'fixed'      => __( 'Fixed', 'woocommerce-smart-affiliate-manager' ),
				),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'          => WSAM_Commission::PRODUCT_RATE_META,
				'label'       => __( 'Affiliate commission rate', 'woocommerce-smart-affiliate-manager' ),
				'desc_tip'    => true,
				'description' => __( 'Percentage (e.g. 15) or fixed amount. Leave blank to use defaults.', 'woocommerce-smart-affiliate-manager' ),
				'type'        => 'number',
				'custom_attributes' => array( 'step' => '0.01', 'min' => '0' ),
			)
		);
		echo '</div>';
	}

	/**
	 * Save product commission fields.
	 *
	 * @param int $post_id Product id.
	 */
	public function save_product_commission_fields( $post_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- handled by WooCommerce product save nonce.
		$type = isset( $_POST[ WSAM_Commission::PRODUCT_TYPE_META ] ) ? sanitize_key( wp_unslash( $_POST[ WSAM_Commission::PRODUCT_TYPE_META ] ) ) : '';
		$rate = isset( $_POST[ WSAM_Commission::PRODUCT_RATE_META ] ) ? wc_clean( wp_unslash( $_POST[ WSAM_Commission::PRODUCT_RATE_META ] ) ) : '';
		// phpcs:enable
		update_post_meta( $post_id, WSAM_Commission::PRODUCT_TYPE_META, $type );
		update_post_meta( $post_id, WSAM_Commission::PRODUCT_RATE_META, '' === $rate ? '' : (float) $rate );
	}

	/**
	 * Coupon affiliate assignment field.
	 */
	public function coupon_affiliate_field() {
		woocommerce_wp_text_input(
			array(
				'id'          => WSAM_Coupon_Manager::COUPON_META,
				'label'       => __( 'Assign to affiliate (ID)', 'woocommerce-smart-affiliate-manager' ),
				'desc_tip'    => true,
				'description' => __( 'Enter an affiliate ID to attribute orders using this coupon to that affiliate.', 'woocommerce-smart-affiliate-manager' ),
				'type'        => 'number',
				'custom_attributes' => array( 'min' => '0', 'step' => '1' ),
			)
		);
	}

	/**
	 * Save coupon affiliate field.
	 *
	 * @param int $post_id Coupon id.
	 */
	public function save_coupon_affiliate_field( $post_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- handled by WooCommerce coupon save nonce.
		$affiliate_id = isset( $_POST[ WSAM_Coupon_Manager::COUPON_META ] ) ? absint( wp_unslash( $_POST[ WSAM_Coupon_Manager::COUPON_META ] ) ) : 0;
		// phpcs:enable
		update_post_meta( $post_id, WSAM_Coupon_Manager::COUPON_META, $affiliate_id );
	}

	/**
	 * Category commission fields on the term edit screen.
	 *
	 * @param WP_Term $term Term.
	 */
	public function category_commission_fields( $term ) {
		$type = get_term_meta( $term->term_id, WSAM_Commission::TERM_TYPE_META, true );
		$rate = get_term_meta( $term->term_id, WSAM_Commission::TERM_RATE_META, true );
		?>
		<tr class="form-field">
			<th><label for="wsam_commission_type"><?php esc_html_e( 'Affiliate commission type', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
			<td>
				<select name="<?php echo esc_attr( WSAM_Commission::TERM_TYPE_META ); ?>" id="wsam_commission_type">
					<option value="" <?php selected( $type, '' ); ?>><?php esc_html_e( 'Use default', 'woocommerce-smart-affiliate-manager' ); ?></option>
					<option value="percentage" <?php selected( $type, 'percentage' ); ?>><?php esc_html_e( 'Percentage', 'woocommerce-smart-affiliate-manager' ); ?></option>
					<option value="fixed" <?php selected( $type, 'fixed' ); ?>><?php esc_html_e( 'Fixed', 'woocommerce-smart-affiliate-manager' ); ?></option>
				</select>
			</td>
		</tr>
		<tr class="form-field">
			<th><label for="wsam_commission_rate"><?php esc_html_e( 'Affiliate commission rate', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
			<td><input type="number" step="0.01" min="0" name="<?php echo esc_attr( WSAM_Commission::TERM_RATE_META ); ?>" id="wsam_commission_rate" value="<?php echo esc_attr( $rate ); ?>" /></td>
		</tr>
		<?php
	}

	/**
	 * Save category commission fields.
	 *
	 * @param int $term_id Term id.
	 */
	public function save_category_commission_fields( $term_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- handled by WordPress term edit nonce.
		$type = isset( $_POST[ WSAM_Commission::TERM_TYPE_META ] ) ? sanitize_key( wp_unslash( $_POST[ WSAM_Commission::TERM_TYPE_META ] ) ) : '';
		$rate = isset( $_POST[ WSAM_Commission::TERM_RATE_META ] ) ? (float) wp_unslash( $_POST[ WSAM_Commission::TERM_RATE_META ] ) : '';
		// phpcs:enable
		update_term_meta( $term_id, WSAM_Commission::TERM_TYPE_META, $type );
		update_term_meta( $term_id, WSAM_Commission::TERM_RATE_META, '' === $rate ? '' : $rate );
	}
}
