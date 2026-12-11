<?php
/**
 * Front-end affiliate portal: shortcodes and form handling.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Affiliate_Portal
 */
class WSAM_Affiliate_Portal {

	/**
	 * Settings.
	 *
	 * @var WSAM_Settings
	 */
	private $settings;

	/**
	 * Register shortcodes and form handlers.
	 */
	public function init() {
		$this->settings = new WSAM_Settings();

		add_shortcode( 'wsam_affiliate_registration', array( $this, 'shortcode_registration' ) );
		add_shortcode( 'wsam_affiliate_portal', array( $this, 'shortcode_portal' ) );
		add_shortcode( 'wsam_affiliate_login', array( $this, 'shortcode_login' ) );
		add_shortcode( 'wsam_affiliate_links', array( $this, 'shortcode_links' ) );
		add_shortcode( 'wsam_affiliate_reports', array( $this, 'shortcode_reports' ) );

		// Handle POST submissions early.
		add_action( 'template_redirect', array( $this, 'handle_submissions' ), 20 );
	}

	/**
	 * Load a template from templates/ and return its output.
	 *
	 * @param string $template Template name (without extension).
	 * @param array  $data     Data to expose.
	 * @return string
	 */
	private function template( $template, $data = array() ) {
		$file = WSAM_PLUGIN_DIR . 'templates/' . $template . '.php';
		if ( ! file_exists( $file ) ) {
			return '';
		}
		wp_enqueue_style( 'wsam-public' );
		wp_enqueue_script( 'wsam-public' );

		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- controlled data.
		extract( $data );
		ob_start();
		include $file;
		return ob_get_clean();
	}

	/* --------------------------------------------------------------------- *
	 *  Shortcodes
	 * --------------------------------------------------------------------- */

	/**
	 * Registration form shortcode.
	 *
	 * @return string
	 */
	public function shortcode_registration() {
		if ( ! $this->settings->is_enabled( 'program_enabled' ) ) {
			return '<p>' . esc_html__( 'The affiliate program is currently unavailable.', 'woocommerce-smart-affiliate-manager' ) . '</p>';
		}

		$current = ( new WSAM_Affiliate() )->current();
		if ( $current ) {
			$notice = $this->flash();
			if ( $notice ) {
				return '<div class="wsam-portal wsam-registration"><div class="wsam-notice wsam-notice-' . esc_attr( $notice['type'] ) . '">' . esc_html( $notice['message'] ) . '</div></div>';
			}
			return '<p>' . esc_html__( 'You are already registered as an affiliate.', 'woocommerce-smart-affiliate-manager' ) . '</p>';
		}

		return $this->template( 'registration-form', array( 'notice' => $this->flash() ) );
	}

	/**
	 * Portal dashboard shortcode.
	 *
	 * @return string
	 */
	public function shortcode_portal() {
		if ( ! is_user_logged_in() ) {
			return $this->shortcode_login();
		}
		$affiliate = ( new WSAM_Affiliate() )->current();
		if ( ! $affiliate ) {
			return '<p>' . esc_html__( 'You are not registered as an affiliate.', 'woocommerce-smart-affiliate-manager' ) . '</p>';
		}
		if ( 'approved' !== $affiliate->status ) {
			return '<p>' . sprintf(
				/* translators: %s: status */
				esc_html__( 'Your affiliate account status is: %s. You will gain full access once approved.', 'woocommerce-smart-affiliate-manager' ),
				esc_html( ucfirst( $affiliate->status ) )
			) . '</p>';
		}

		$referral = new WSAM_Referral();
		$reports  = new WSAM_Reports();
		$lm       = new WSAM_Link_Manager();

		$history = $this->history( $affiliate->id );

		return $this->template(
			'portal-dashboard',
			$history + array(
				'affiliate' => $affiliate,
				'notice'    => $this->flash(),
				'settings'  => $this->settings,
				'stats'     => array(
					'clicks'              => $reports->count_clicks( $affiliate->id ),
					'referrals'           => $referral->count( $affiliate->id ),
					'pending_commission'  => $referral->sum_commission( $affiliate->id, 'pending' ),
					'approved_commission' => $referral->sum_commission( $affiliate->id, 'approved' ),
					'paid_commission'     => $referral->sum_commission( $affiliate->id, 'paid' ),
					'conversion_rate'     => $reports->conversion_rate( $affiliate->id ),
				),
				'links'     => $lm->query( array( 'affiliate_id' => $affiliate->id, 'per_page' => 100 ) ),
				'top_links' => $reports->top_links( 5, $affiliate->id ),
				'assets'    => get_option( 'wsam_marketing_assets', array() ),
				'link_manager' => $lm,
			)
		);
	}

	/**
	 * Login form shortcode.
	 *
	 * @return string
	 */
	public function shortcode_login() {
		if ( is_user_logged_in() ) {
			return $this->shortcode_portal();
		}
		ob_start();
		wp_enqueue_style( 'wsam-public' );
		echo '<div class="wsam-portal wsam-login">';
		echo '<h3>' . esc_html__( 'Affiliate Login', 'woocommerce-smart-affiliate-manager' ) . '</h3>';
		wp_login_form( array( 'redirect' => ( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) : home_url() ) ) );
		echo '</div>';
		return ob_get_clean();
	}

	/**
	 * Links-only shortcode.
	 *
	 * @return string
	 */
	public function shortcode_links() {
		$affiliate = ( new WSAM_Affiliate() )->current();
		if ( ! $affiliate || 'approved' !== $affiliate->status ) {
			return '<p>' . esc_html__( 'Affiliate access required.', 'woocommerce-smart-affiliate-manager' ) . '</p>';
		}
		$lm = new WSAM_Link_Manager();
		return $this->template(
			'link-generator',
			array(
				'affiliate'    => $affiliate,
				'settings'     => $this->settings,
				'links'        => $lm->query( array( 'affiliate_id' => $affiliate->id, 'per_page' => 100 ) ),
				'link_manager' => $lm,
				'notice'       => $this->flash(),
			)
		);
	}

	/**
	 * Reports-only shortcode.
	 *
	 * @return string
	 */
	public function shortcode_reports() {
		$affiliate = ( new WSAM_Affiliate() )->current();
		if ( ! $affiliate || 'approved' !== $affiliate->status ) {
			return '<p>' . esc_html__( 'Affiliate access required.', 'woocommerce-smart-affiliate-manager' ) . '</p>';
		}
		return $this->template(
			'affiliate-reports',
			$this->history( $affiliate->id ) + array( 'affiliate' => $affiliate )
		);
	}

	/**
	 * One page of the affiliate's referrals and payouts.
	 *
	 * @since 1.24.0
	 *
	 * @param int $affiliate_id Affiliate id.
	 * @return array Template variables.
	 */
	private function history( $affiliate_id ) {
		$referral = new WSAM_Referral();
		$payout   = new WSAM_Payout();

		/**
		 * Filters how many rows the affiliate sees per page.
		 *
		 * @since 1.24.0
		 *
		 * @param int $per_page Rows per page.
		 */
		$per_page = max( 1, absint( apply_filters( 'wsam_portal_rows_per_page', 20 ) ) );

		$data   = array();
		$tables = array(
			'referrals' => array( $referral, $referral->count_rows( $affiliate_id ), 'wsam_rpage' ),
			'payouts'   => array( $payout, $payout->count_filtered( array( 'affiliate_id' => $affiliate_id ) ), 'wsam_ppage' ),
		);

		foreach ( $tables as $key => $table ) {
			list( $model, $total, $param ) = $table;

			$pages = max( 1, (int) ceil( $total / $per_page ) );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page number.
			$page = isset( $_GET[ $param ] ) ? absint( wp_unslash( $_GET[ $param ] ) ) : 1;
			$page = min( $pages, max( 1, $page ) );

			$data[ $key ]            = $model->query(
				array(
					'affiliate_id' => $affiliate_id,
					'per_page'     => $per_page,
					'page'         => $page,
				)
			);
			$data[ $key . '_pager' ] = array(
				'param' => $param,
				'page'  => $page,
				'pages' => $pages,
				'total' => (int) $total,
			);
		}

		return $data;
	}

	/* --------------------------------------------------------------------- *
	 *  Form handling
	 * --------------------------------------------------------------------- */

	/**
	 * Route POST submissions from portal forms.
	 */
	public function handle_submissions() {
		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) ) {
			return;
		}

		if ( isset( $_POST['wsam_register'] ) ) {
			$this->process_registration();
		} elseif ( isset( $_POST['wsam_generate_link'] ) ) {
			$this->process_generate_link();
		} elseif ( isset( $_POST['wsam_update_profile'] ) ) {
			$this->process_update_profile();
		} elseif ( isset( $_POST['wsam_bulk_apply'] ) ) {
			$this->process_bulk_links();
		} elseif ( isset( $_POST['wsam_disable_link'] ) ) {
			$this->process_link_status( 'disabled' );
		} elseif ( isset( $_POST['wsam_enable_link'] ) ) {
			$this->process_link_status( 'active' );
		} elseif ( isset( $_POST['wsam_delete_link'] ) ) {
			$this->process_delete_link();
		}
	}

	/**
	 * Handle affiliate registration.
	 */
	private function process_registration() {
		if ( ! isset( $_POST['wsam_registration_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['wsam_registration_nonce'] ) ), 'wsam_registration' ) ) {
			$this->set_flash( 'error', __( 'Security check failed. Please try again.', 'woocommerce-smart-affiliate-manager' ) );
			return;
		}

		$raw = wp_unslash( $_POST );

		// Honeypot: real users never fill this hidden field; bots do. Bail
		// silently so automated submissions get no useful feedback.
		if ( ! empty( $raw['wsam_hp'] ) ) {
			return;
		}

		// Simple per-IP throttle to blunt bulk/bot signups.
		$ip           = $this->client_ip();
		$throttle_key = 'wsam_reg_' . md5( $ip );
		$attempts     = (int) get_transient( $throttle_key );
		if ( $attempts >= 5 ) {
			$this->set_flash( 'error', __( 'Too many registration attempts. Please try again later.', 'woocommerce-smart-affiliate-manager' ) );
			return;
		}
		set_transient( $throttle_key, $attempts + 1, HOUR_IN_SECONDS );

		if ( empty( $raw['agree_terms'] ) ) {
			$this->set_flash( 'error', __( 'You must agree to the terms.', 'woocommerce-smart-affiliate-manager' ) );
			return;
		}

		$email = isset( $raw['email'] ) ? sanitize_email( $raw['email'] ) : '';
		$name  = isset( $raw['full_name'] ) ? sanitize_text_field( $raw['full_name'] ) : '';
		if ( ! is_email( $email ) || '' === $name ) {
			$this->set_flash( 'error', __( 'Please provide a valid name and email.', 'woocommerce-smart-affiliate-manager' ) );
			return;
		}

		// Website / social link and bank details are compulsory (since 1.8.8).
		// Checked before any account is created so a rejected form leaves nothing behind.
		$website = isset( $raw['website'] ) ? trim( sanitize_text_field( $raw['website'] ) ) : '';
		if ( '' !== $website && ! preg_match( '#^https?://#i', $website ) ) {
			$website = 'https://' . ltrim( $website, '/' );
		}
		$website = esc_url_raw( $website, array( 'http', 'https' ) );
		if ( '' === $website || ! wp_http_validate_url( $website ) ) {
			$this->set_flash( 'error', __( 'Please enter your website or social media link.', 'woocommerce-smart-affiliate-manager' ) );
			return;
		}

		$bank_name           = isset( $raw['bank_name'] ) ? trim( sanitize_text_field( $raw['bank_name'] ) ) : '';
		$bank_account_name   = isset( $raw['bank_account_name'] ) ? trim( sanitize_text_field( $raw['bank_account_name'] ) ) : '';
		$bank_account_number = isset( $raw['bank_account_number'] ) ? trim( sanitize_text_field( $raw['bank_account_number'] ) ) : '';
		if ( '' === $bank_name || '' === $bank_account_name || '' === $bank_account_number ) {
			$this->set_flash( 'error', __( 'Please fill in your bank name, bank account name and bank account number.', 'woocommerce-smart-affiliate-manager' ) );
			return;
		}
		if ( ! preg_match( '/^[0-9 \-]{6,30}$/', $bank_account_number ) ) {
			$this->set_flash( 'error', __( 'Bank account number should contain numbers only.', 'woocommerce-smart-affiliate-manager' ) );
			return;
		}

		$phone = isset( $raw['phone'] ) ? trim( sanitize_text_field( $raw['phone'] ) ) : '';
		if ( '' === $phone ) {
			$this->set_flash( 'error', __( 'Please fill in your mobile number.', 'woocommerce-smart-affiliate-manager' ) );
			return;
		}
		$phone_digits = strlen( preg_replace( '/\D+/', '', $phone ) );
		if ( ! preg_match( '/^[0-9+ \-]+$/', $phone ) || $phone_digits < 8 || $phone_digits > 15 ) {
			$this->set_flash( 'error', __( 'Please enter a valid mobile number.', 'woocommerce-smart-affiliate-manager' ) );
			return;
		}

		// Payment email is compulsory (since 1.8.15).
		$payment_email = isset( $raw['payment_email'] ) ? sanitize_email( trim( $raw['payment_email'] ) ) : '';
		if ( '' === $payment_email || ! is_email( $payment_email ) ) {
			$this->set_flash( 'error', __( 'Please enter a valid payment email.', 'woocommerce-smart-affiliate-manager' ) );
			return;
		}

		// Resolve or create the user account.
		$new_account = false;
		if ( is_user_logged_in() ) {
			$user_id = get_current_user_id();
		} else {
			// Existing accounts must log in first; never attach an application
			// to an account the visitor has not proven they own.
			if ( email_exists( $email ) ) {
				$this->set_flash( 'error', __( 'An account with this email already exists. Please log in first, then come back to this page to apply.', 'woocommerce-smart-affiliate-manager' ) );
				return;
			}

			$password = isset( $_POST['wsam_password'] ) ? (string) $_POST['wsam_password'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- passwords are not sanitised.
			$confirm  = isset( $_POST['wsam_password_confirm'] ) ? (string) $_POST['wsam_password_confirm'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			if ( strlen( $password ) < 8 ) {
				$this->set_flash( 'error', __( 'Please choose a password of at least 8 characters.', 'woocommerce-smart-affiliate-manager' ) );
				return;
			}
			if ( $password !== $confirm ) {
				$this->set_flash( 'error', __( 'The two passwords do not match.', 'woocommerce-smart-affiliate-manager' ) );
				return;
			}

			$name_parts = preg_split( '/\s+/', $name, 2 );
			$user_id    = wp_insert_user(
				array(
					'user_login'   => $email,
					'user_email'   => $email,
					'user_pass'    => $password,
					'display_name' => $name,
					'first_name'   => $name_parts[0],
					'last_name'    => isset( $name_parts[1] ) ? $name_parts[1] : '',
					'role'         => 'wsam_affiliate',
				)
			);
			if ( is_wp_error( $user_id ) ) {
				$this->set_flash( 'error', $user_id->get_error_message() );
				return;
			}
			$new_account = true;
			// No "set your password" email: the user chose their password above.
		}

		// Prevent duplicate affiliate.
		if ( ( new WSAM_Affiliate() )->get_by_user( $user_id ) ) {
			$this->set_flash( 'error', __( 'This account is already an affiliate.', 'woocommerce-smart-affiliate-manager' ) );
			return;
		}

		$id = ( new WSAM_Affiliate() )->create(
			array(
				'user_id'             => $user_id,
				'payment_email'       => $payment_email,
				'bank_name'           => $bank_name,
				'bank_account_name'   => $bank_account_name,
				'bank_account_number' => $bank_account_number,
				'notes'               => isset( $raw['reason'] ) ? sanitize_textarea_field( $raw['reason'] ) : '',
			)
		);

		if ( $id ) {
			if ( '' !== $website ) {
				update_user_meta( $user_id, WSAM_Affiliate::META_WEBSITE, $website );
			}
			if ( '' !== $phone ) {
				update_user_meta( $user_id, WSAM_Affiliate::META_PHONE, $phone );
			}
			/**
			 * Fires when a visitor registers as an affiliate through the
			 * portal sign-up form (not admin-created or Share & Earn).
			 *
			 * @since 1.8.14
			 * @param int $id      New affiliate id.
			 * @param int $user_id New affiliate's user id.
			 */
			do_action( 'wsam_affiliate_registered', (int) $id, (int) $user_id );
			if ( $new_account ) {
				// Log the new user straight in.
				wp_set_current_user( $user_id );
				wp_set_auth_cookie( $user_id, true, is_ssl() );
				do_action( 'wp_login', $email, get_user_by( 'id', $user_id ) );
			}

			$created = ( new WSAM_Affiliate() )->get( $id );
			if ( $created && 'approved' === $created->status ) {
				$message = $new_account
					? __( 'Welcome! Your account has been created and you are now logged in. Your affiliate account is active.', 'woocommerce-smart-affiliate-manager' )
					: __( 'Thank you! Your affiliate account is active.', 'woocommerce-smart-affiliate-manager' );
			} else {
				$message = $new_account
					? __( 'Thank you! Your account has been created and you are now logged in. Your affiliate application is pending review; you will receive an email once it is approved.', 'woocommerce-smart-affiliate-manager' )
					: __( 'Thank you! Your affiliate application has been received and is pending review.', 'woocommerce-smart-affiliate-manager' );
			}
			$this->set_flash( 'success', $message );
		} else {
			$this->set_flash( 'error', __( 'Something went wrong. Please try again.', 'woocommerce-smart-affiliate-manager' ) );
		}
	}

	/**
	 * Handle link generation from the portal.
	 */
	private function process_generate_link() {
		if ( ! isset( $_POST['wsam_link_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['wsam_link_nonce'] ) ), 'wsam_generate_link' ) ) {
			return;
		}
		$affiliate_model = new WSAM_Affiliate();
		$affiliate       = $affiliate_model->current();
		if ( ! $affiliate || 'approved' !== $affiliate->status ) {
			return;
		}

		// Quota gate (governed by affiliate status + admin link limit).
		if ( ! $affiliate_model->can_create_link( $affiliate ) ) {
			$this->set_flash(
				'error',
				sprintf(
					/* translators: %d: max links */
					__( 'You have reached your link limit of %d. Disable an existing link or contact the store.', 'woocommerce-smart-affiliate-manager' ),
					$affiliate_model->max_links( $affiliate )
				)
			);
			return;
		}

		$raw  = wp_unslash( $_POST );
		$type = isset( $raw['link_type'] ) ? sanitize_key( $raw['link_type'] ) : 'store';

		// Enforce admin permissions.
		if ( 'product' === $type && ! $this->settings->is_enabled( 'allow_product_links' ) ) {
			$this->set_flash( 'error', __( 'Product links are not allowed.', 'woocommerce-smart-affiliate-manager' ) );
			return;
		}
		if ( 'category' === $type && ! $this->settings->is_enabled( 'allow_category_links' ) ) {
			$this->set_flash( 'error', __( 'Category links are not allowed.', 'woocommerce-smart-affiliate-manager' ) );
			return;
		}

		$product_id  = isset( $raw['product_id'] ) ? absint( $raw['product_id'] ) : 0;
		$category_id = isset( $raw['category_id'] ) ? absint( $raw['category_id'] ) : 0;

		// Product/category links are limited to the products/categories the
		// admin has assigned to this affiliate (server-side enforcement — the
		// restricted dropdown alone is not trusted). With no assignments, only
		// store-wide links are permitted.
		$ap = new WSAM_Affiliate_Products();
		if ( 'product' === $type && ! $ap->is_allowed( $affiliate->id, 'product', $product_id ) ) {
			$this->set_flash( 'error', __( 'That product is not available for you to link to.', 'woocommerce-smart-affiliate-manager' ) );
			return;
		}
		if ( 'category' === $type && ! $ap->is_allowed( $affiliate->id, 'category', $category_id ) ) {
			$this->set_flash( 'error', __( 'That category is not available for you to link to.', 'woocommerce-smart-affiliate-manager' ) );
			return;
		}

		// Customer discounts are controlled by the store admin in the backend,
		// never by affiliates. Any discount value posted from the portal is
		// ignored.
		$discount_type   = 'none';
		$discount_amount = 0;

		$slug = '';
		if ( $this->settings->is_enabled( 'allow_custom_slugs' ) && ! empty( $raw['custom_slug'] ) ) {
			$slug = sanitize_title( $raw['custom_slug'] );
		}

		// When the affiliate doesn't name the link, build a clean, readable slug
		// from their name + what the link points to (e.g. "drchris-2-beverages")
		// instead of a random hash, so the shareable link stays easy to read.
		if ( '' === $slug ) {
			$slug = ( new WSAM_Link_Manager() )->generate_slug(
				$this->default_link_slug_base( $affiliate, $type, $product_id, $category_id )
			);
		} else {
			$slug = ( new WSAM_Link_Manager() )->generate_slug( $slug );
		}

		$id = ( new WSAM_Link_Manager() )->create(
			array(
				'affiliate_id'    => $affiliate->id,
				'link_type'       => $type,
				'product_id'      => $product_id ? $product_id : null,
				'category_id'     => $category_id ? $category_id : null,
				'link_slug'       => $slug,
				'discount_type'   => $discount_type,
				'discount_amount' => $discount_amount,
			)
		);

		if ( $id ) {
			$this->set_flash( 'success', __( 'Your link was created.', 'woocommerce-smart-affiliate-manager' ) );
		}
	}

	/**
	 * Build a readable base slug for a new link from the affiliate's name and
	 * what the link points to, e.g. "drchris-2-beverages" or "drchris-2-store".
	 *
	 * @param object $affiliate   Affiliate row.
	 * @param string $type        store|product|category.
	 * @param int    $product_id  Product id (product links).
	 * @param int    $category_id Category id (category links).
	 * @return string
	 */
	private function default_link_slug_base( $affiliate, $type, $product_id, $category_id ) {
		$base  = strtolower( ( new WSAM_Affiliate() )->referral_code( $affiliate ) );
		$label = 'store';

		if ( 'product' === $type && $product_id ) {
			$p = wc_get_product( $product_id );
			if ( $p ) {
				$label = $p->get_name();
			}
		} elseif ( 'category' === $type && $category_id ) {
			$term = get_term( $category_id, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$label = $term->name;
			}
		}

		$slug = sanitize_title( $base . '-' . $label );
		return $slug ? $slug : $base;
	}

	/**
	 * Handle profile/payment update.
	 */
	private function process_update_profile() {
		if ( ! isset( $_POST['wsam_profile_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['wsam_profile_nonce'] ) ), 'wsam_update_profile' ) ) {
			return;
		}
		$affiliate_model = new WSAM_Affiliate();
		$affiliate       = $affiliate_model->current();
		if ( ! $affiliate ) {
			return;
		}
		$raw = wp_unslash( $_POST );

		/*
		 * Only touch fields the form actually submitted. Store-credit sharers
		 * see a form without the bank / PayPal inputs, and blanking their saved
		 * details on every profile save would break payout and self-referral
		 * email matching.
		 */
		$fields = array();
		if ( isset( $raw['payment_email'] ) ) {
			$payment_email = sanitize_email( trim( $raw['payment_email'] ) );
			if ( '' === $payment_email || ! is_email( $payment_email ) ) {
				$this->set_flash( 'error', __( 'Please enter a valid payment email. Your details were not saved.', 'woocommerce-smart-affiliate-manager' ) );
				return;
			}
			$fields['payment_email'] = $payment_email;
		}
		if ( isset( $raw['bank_name'] ) ) {
			$fields['bank_name'] = sanitize_text_field( $raw['bank_name'] );
		}
		if ( isset( $raw['bank_account_name'] ) ) {
			$fields['bank_account_name'] = sanitize_text_field( $raw['bank_account_name'] );
		}
		if ( isset( $raw['bank_account_number'] ) ) {
			$fields['bank_account_number'] = sanitize_text_field( $raw['bank_account_number'] );
		}

		// Custom referral slug — only when permitted for this affiliate.
		if ( isset( $raw['custom_slug'] ) && $affiliate_model->can_set_own_slug( $affiliate ) ) {
			$desired = $affiliate_model->sanitize_slug( $raw['custom_slug'] );
			if ( '' === $desired ) {
				// Allow clearing the custom slug (falls back to the code).
				$fields['custom_slug'] = '';
			} elseif ( $desired === $affiliate->custom_slug ) {
				// No change.
				$fields['custom_slug'] = $desired;
			} elseif ( $affiliate_model->is_slug_available( $desired, $affiliate->id ) ) {
				$fields['custom_slug'] = $desired;
			} else {
				$this->set_flash( 'error', __( 'That referral slug is unavailable. Please choose another.', 'woocommerce-smart-affiliate-manager' ) );
				// Save the other fields but skip the slug.
				$affiliate_model->update( $affiliate->id, $fields );
				return;
			}
		}

		$affiliate_model->update( $affiliate->id, $fields );
		$this->set_flash( 'success', __( 'Your details were updated.', 'woocommerce-smart-affiliate-manager' ) );
	}

	/**
	 * Enable or disable an affiliate's own link, then return to the Links tab.
	 *
	 * @param string $status 'active' or 'disabled'.
	 */
	private function process_link_status( $status ) {
		if ( ! $this->verify_link_action_nonce() ) {
			return;
		}
		$key  = ( 'active' === $status ) ? 'wsam_enable_link' : 'wsam_disable_link';
		$id   = isset( $_POST[ $key ] ) ? absint( wp_unslash( $_POST[ $key ] ) ) : 0;
		$link = $this->owned_link( $id );
		if ( $link ) {
			( new WSAM_Link_Manager() )->update( (int) $link->id, array( 'status' => ( 'active' === $status ? 'active' : 'disabled' ) ) );
			$this->set_flash( 'success', 'active' === $status ? __( 'Link enabled.', 'woocommerce-smart-affiliate-manager' ) : __( 'Link disabled.', 'woocommerce-smart-affiliate-manager' ) );
		}
		$this->redirect_to_links();
	}

	/**
	 * Delete an affiliate's own link, then return to the Links tab.
	 */
	private function process_delete_link() {
		if ( ! $this->verify_link_action_nonce() ) {
			return;
		}
		$id   = isset( $_POST['wsam_delete_link'] ) ? absint( wp_unslash( $_POST['wsam_delete_link'] ) ) : 0;
		$link = $this->owned_link( $id );
		if ( $link ) {
			( new WSAM_Link_Manager() )->delete( (int) $link->id );
			$this->set_flash( 'success', __( 'Link deleted.', 'woocommerce-smart-affiliate-manager' ) );
		}
		$this->redirect_to_links();
	}

	/**
	 * Apply a bulk action (enable / disable / delete) to selected links.
	 */
	private function process_bulk_links() {
		if ( ! $this->verify_link_action_nonce() ) {
			return;
		}
		$action = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';
		$ids    = ( isset( $_POST['link_ids'] ) && is_array( $_POST['link_ids'] ) ) ? array_map( 'absint', wp_unslash( $_POST['link_ids'] ) ) : array();

		if ( empty( $ids ) || ! in_array( $action, array( 'enable', 'disable', 'delete' ), true ) ) {
			$this->set_flash( 'error', __( 'Please select at least one link and an action.', 'woocommerce-smart-affiliate-manager' ) );
			$this->redirect_to_links();
		}

		$lm    = new WSAM_Link_Manager();
		$count = 0;
		foreach ( $ids as $id ) {
			if ( ! $this->owned_link( $id ) ) {
				continue;
			}
			if ( 'delete' === $action ) {
				$lm->delete( $id );
			} elseif ( 'enable' === $action ) {
				$lm->update( $id, array( 'status' => 'active' ) );
			} else {
				$lm->update( $id, array( 'status' => 'disabled' ) );
			}
			$count++;
		}

		$this->set_flash(
			'success',
			sprintf(
				/* translators: %d: number of links */
				_n( '%d link updated.', '%d links updated.', $count, 'woocommerce-smart-affiliate-manager' ),
				$count
			)
		);
		$this->redirect_to_links();
	}

	/**
	 * Verify the shared nonce used by all link row/bulk actions.
	 *
	 * @return bool
	 */
	private function verify_link_action_nonce() {
		return isset( $_POST['wsam_link_nonce_action'] )
			&& wp_verify_nonce( sanitize_key( wp_unslash( $_POST['wsam_link_nonce_action'] ) ), 'wsam_link_action' );
	}

	/**
	 * Fetch a link by id and confirm the current affiliate owns it.
	 *
	 * @param int $id Link id.
	 * @return object|null
	 */
	private function owned_link( $id ) {
		$affiliate = ( new WSAM_Affiliate() )->current();
		if ( ! $affiliate || $id <= 0 ) {
			return null;
		}
		$link = ( new WSAM_Link_Manager() )->get( $id );
		if ( $link && (int) $link->affiliate_id === (int) $affiliate->id ) {
			return $link;
		}
		return null;
	}

	/**
	 * Redirect back to the current portal page on the Links tab (Post/Redirect/
	 * Get). We rebuild the current request URI rather than using
	 * wp_get_referer(), which returns false when a form posts to its own page.
	 */
	private function redirect_to_links() {
		$target = remove_query_arg( array( '_wp_http_referer', '_wpnonce' ), add_query_arg( array() ) );
		wp_safe_redirect( $target . '#links' );
		exit;
	}

	/* --------------------------------------------------------------------- *
	 *  Flash messages (stored in a transient keyed by user/session)
	 * --------------------------------------------------------------------- */

	/**
	 * Best-effort client IP for throttling.
	 *
	 * @return string
	 */
	private function client_ip() {
		if ( class_exists( 'WC_Geolocation' ) ) {
			return WC_Geolocation::get_ip_address();
		}
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/**
	 * Set a flash message.
	 *
	 * @param string $type    success|error.
	 * @param string $message Message.
	 */
	private function set_flash( $type, $message ) {
		set_transient( $this->flash_key(), array( 'type' => $type, 'message' => $message ), 60 );
	}

	/**
	 * Get and clear the flash message.
	 *
	 * @return array|null
	 */
	private function flash() {
		$key  = $this->flash_key();
		$data = get_transient( $key );
		if ( $data ) {
			delete_transient( $key );
		}
		return $data ?: null;
	}

	/**
	 * Build the flash transient key.
	 *
	 * @return string
	 */
	private function flash_key() {
		$id = is_user_logged_in() ? get_current_user_id() : ( isset( $_COOKIE[ COOKIEHASH ] ) ? md5( wp_unslash( $_COOKIE[ COOKIEHASH ] ) ) : 'guest' );
		return 'wsam_flash_' . $id;
	}
}
