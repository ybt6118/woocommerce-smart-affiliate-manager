<?php
/**
 * REST API endpoints.
 *
 * Namespace: wsam/v1
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_REST_API
 */
class WSAM_REST_API {

	const NS = 'wsam/v1';

	/**
	 * Register all routes.
	 */
	public function register_routes() {
		register_rest_route(
			self::NS,
			'/profile',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_profile' ),
				'permission_callback' => array( $this, 'require_affiliate' ),
			)
		);

		register_rest_route(
			self::NS,
			'/stats',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_stats' ),
				'permission_callback' => array( $this, 'require_affiliate' ),
			)
		);

		register_rest_route(
			self::NS,
			'/links',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_links' ),
					'permission_callback' => array( $this, 'require_affiliate' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_link' ),
					'permission_callback' => array( $this, 'require_affiliate' ),
					'args'                => array(
						'link_type'   => array( 'required' => true ),
						'product_id'  => array( 'sanitize_callback' => 'absint' ),
						'category_id' => array( 'sanitize_callback' => 'absint' ),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/referrals',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_referrals' ),
				'permission_callback' => array( $this, 'require_affiliate' ),
			)
		);

		register_rest_route(
			self::NS,
			'/payouts',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_payouts' ),
				'permission_callback' => array( $this, 'require_affiliate' ),
			)
		);
	}

	/**
	 * Permission check: current user must be an approved affiliate.
	 *
	 * @return bool|WP_Error
	 */
	public function require_affiliate() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'wsam_unauthorized', __( 'Authentication required.', 'woocommerce-smart-affiliate-manager' ), array( 'status' => 401 ) );
		}
		$affiliate = ( new WSAM_Affiliate() )->current();
		if ( ! $affiliate || 'approved' !== $affiliate->status ) {
			return new WP_Error( 'wsam_forbidden', __( 'You are not an approved affiliate.', 'woocommerce-smart-affiliate-manager' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Helper to get the current affiliate row.
	 *
	 * @return object|null
	 */
	private function affiliate() {
		return ( new WSAM_Affiliate() )->current();
	}

	/**
	 * GET /profile
	 *
	 * @return WP_REST_Response
	 */
	public function get_profile() {
		$a     = $this->affiliate();
		$model = new WSAM_Affiliate();
		return rest_ensure_response(
			array(
				'id'              => (int) $a->id,
				'affiliate_code'  => $a->affiliate_code,
				'custom_slug'     => $a->custom_slug,
				'referral_code'   => $model->referral_code( $a ),
				'can_set_own_slug'=> $model->can_set_own_slug( $a ),
				'max_links'       => $model->max_links( $a ),
				'links_used'      => $model->link_count( $a->id ),
				'status'          => $a->status,
				'commission_type' => $a->commission_type,
				'commission_rate' => (float) $a->commission_rate,
				'payment_email'   => $a->payment_email,
			)
		);
	}

	/**
	 * GET /stats
	 *
	 * @return WP_REST_Response
	 */
	public function get_stats() {
		$a        = $this->affiliate();
		$referral = new WSAM_Referral();
		$reports  = new WSAM_Reports();
		return rest_ensure_response(
			array(
				'clicks'             => $reports->count_clicks( $a->id ),
				'referrals'          => $referral->count( $a->id ),
				'pending_commission' => $referral->sum_commission( $a->id, 'pending' ),
				'approved_commission'=> $referral->sum_commission( $a->id, 'approved' ),
				'paid_commission'    => $referral->sum_commission( $a->id, 'paid' ),
				'conversion_rate'    => $reports->conversion_rate( $a->id ),
			)
		);
	}

	/**
	 * GET /links
	 *
	 * @return WP_REST_Response
	 */
	public function get_links() {
		$a     = $this->affiliate();
		$links = ( new WSAM_Link_Manager() )->query(
			array(
				'affiliate_id' => $a->id,
				'per_page'     => 100,
			)
		);
		$lm   = new WSAM_Link_Manager();
		$code = ( new WSAM_Affiliate() )->referral_code( $a );
		$data = array();
		foreach ( $links as $link ) {
			$data[] = array(
				'id'                => (int) $link->id,
				'link_type'         => $link->link_type,
				'slug'              => $link->link_slug,
				'url'               => $lm->build_url( $link, $code ),
				'clicks'            => (int) $link->clicks_count,
				'conversions'       => (int) $link->conversions_count,
				'discount_type'     => $link->discount_type,
				'discount_amount'   => (float) $link->discount_amount,
				'status'            => $link->status,
			);
		}
		return rest_ensure_response( $data );
	}

	/**
	 * POST /links
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_link( WP_REST_Request $request ) {
		$a        = $this->affiliate();
		$settings = new WSAM_Settings();
		$type     = sanitize_key( $request->get_param( 'link_type' ) );

		// Explicit capability check (defence in depth on top of the affiliate
		// permission callback).
		if ( ! current_user_can( 'wsam_create_links' ) ) {
			return new WP_Error( 'wsam_forbidden', __( 'You are not allowed to create links.', 'woocommerce-smart-affiliate-manager' ), array( 'status' => 403 ) );
		}

		// Quota gate (governed by affiliate status + admin link limit).
		if ( ! ( new WSAM_Affiliate() )->can_create_link( $a ) ) {
			return new WP_Error( 'wsam_limit', __( 'You have reached your link limit.', 'woocommerce-smart-affiliate-manager' ), array( 'status' => 403 ) );
		}

		if ( 'product' === $type && ! $settings->is_enabled( 'allow_product_links' ) ) {
			return new WP_Error( 'wsam_disabled', __( 'Product links are disabled.', 'woocommerce-smart-affiliate-manager' ), array( 'status' => 403 ) );
		}
		if ( 'category' === $type && ! $settings->is_enabled( 'allow_category_links' ) ) {
			return new WP_Error( 'wsam_disabled', __( 'Category links are disabled.', 'woocommerce-smart-affiliate-manager' ), array( 'status' => 403 ) );
		}

		$product_id  = absint( $request->get_param( 'product_id' ) );
		$category_id = absint( $request->get_param( 'category_id' ) );

		// Product/category links are limited to the admin's assignments for this
		// affiliate. With no assignments, only store-wide links are permitted.
		$ap = new WSAM_Affiliate_Products();
		if ( 'product' === $type && ! $ap->is_allowed( $a->id, 'product', $product_id ) ) {
			return new WP_Error( 'wsam_forbidden', __( 'That product is not available for you to link to.', 'woocommerce-smart-affiliate-manager' ), array( 'status' => 403 ) );
		}
		if ( 'category' === $type && ! $ap->is_allowed( $a->id, 'category', $category_id ) ) {
			return new WP_Error( 'wsam_forbidden', __( 'That category is not available for you to link to.', 'woocommerce-smart-affiliate-manager' ), array( 'status' => 403 ) );
		}

		$id = ( new WSAM_Link_Manager() )->create(
			array(
				'affiliate_id'    => $a->id,
				'link_type'       => $type,
				'product_id'      => $product_id,
				'category_id'     => $category_id,
				// Discounts are admin-only (Discount Rules); affiliates cannot set them.
				'discount_type'   => 'none',
				'discount_amount' => 0,
			)
		);
		if ( ! $id ) {
			return new WP_Error( 'wsam_error', __( 'Could not create link.', 'woocommerce-smart-affiliate-manager' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response( array( 'id' => $id ) );
	}

	/**
	 * GET /referrals
	 *
	 * @return WP_REST_Response
	 */
	public function get_referrals() {
		$a         = $this->affiliate();
		$referrals = ( new WSAM_Referral() )->query(
			array(
				'affiliate_id' => $a->id,
				'per_page'     => 100,
			)
		);
		return rest_ensure_response( $referrals );
	}

	/**
	 * GET /payouts
	 *
	 * @return WP_REST_Response
	 */
	public function get_payouts() {
		$a       = $this->affiliate();
		$payouts = ( new WSAM_Payout() )->query(
			array(
				'affiliate_id' => $a->id,
				'per_page'     => 100,
			)
		);
		return rest_ensure_response( $payouts );
	}
}
