<?php
/**
 * Affiliates list table.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Class WSAM_Affiliates_List_Table
 */
class WSAM_Affiliates_List_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'affiliate',
				'plural'   => 'affiliates',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'              => '<input type="checkbox" />',
			'affiliate_code'  => __( 'Code', 'woocommerce-smart-affiliate-manager' ),
			'user'            => __( 'User', 'woocommerce-smart-affiliate-manager' ),
			'status'          => __( 'Status', 'woocommerce-smart-affiliate-manager' ),
			'commission'      => __( 'Commission', 'woocommerce-smart-affiliate-manager' ),
			'earnings'        => __( 'Approved Earnings', 'woocommerce-smart-affiliate-manager' ),
			'created_at'      => __( 'Registered', 'woocommerce-smart-affiliate-manager' ),
			'details'         => __( 'Details', 'woocommerce-smart-affiliate-manager' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'created_at' => array( 'created_at', true ),
			'status'     => array( 'status', false ),
		);
	}

	/**
	 * Checkbox column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="affiliate_ids[]" value="%d" />', (int) $item->id );
	}

	/**
	 * Code column with row actions.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_affiliate_code( $item ) {
		$base = admin_url( 'admin.php?page=wsam-affiliates' );
		$edit = add_query_arg(
			array(
				'action'  => 'edit',
				'id'      => $item->id,
			),
			$base
		);

		$view = add_query_arg(
			array(
				'action' => 'view',
				'id'     => $item->id,
			),
			$base
		);

		$actions = array(
			'view' => sprintf( '<a href="%s">%s</a>', esc_url( $view ), esc_html__( 'View', 'woocommerce-smart-affiliate-manager' ) ),
			'edit' => sprintf( '<a href="%s">%s</a>', esc_url( $edit ), esc_html__( 'Edit', 'woocommerce-smart-affiliate-manager' ) ),
		);

		if ( 'approved' === $item->status ) {
			$actions['resend_approval'] = $this->action_link( 'resend_approval', $item->id, __( 'Resend Approval Email', 'woocommerce-smart-affiliate-manager' ), true );
		}
		if ( 'approved' !== $item->status ) {
			$actions['approve'] = $this->action_link( 'approve', $item->id, __( 'Approve', 'woocommerce-smart-affiliate-manager' ) );
		}
		if ( 'rejected' !== $item->status ) {
			$actions['reject'] = $this->action_link( 'reject', $item->id, __( 'Reject', 'woocommerce-smart-affiliate-manager' ) );
		}
		if ( 'suspended' !== $item->status ) {
			$actions['suspend'] = $this->action_link( 'suspend', $item->id, __( 'Suspend', 'woocommerce-smart-affiliate-manager' ) );
		}
		$actions['delete'] = $this->action_link( 'delete', $item->id, __( 'Delete', 'woocommerce-smart-affiliate-manager' ), true );

		return sprintf( '<strong><a href="%s">%s</a></strong> %s', esc_url( $view ), esc_html( $item->affiliate_code ), $this->row_actions( $actions ) );
	}

	/**
	 * Build a nonce-protected action link.
	 *
	 * @param string $action  Action key.
	 * @param int    $id      Affiliate id.
	 * @param string $label   Link label.
	 * @param bool   $confirm Add JS confirm.
	 * @return string
	 */
	private function action_link( $action, $id, $label, $confirm = false ) {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'page'         => 'wsam-affiliates',
					'wsam_action'  => $action,
					'affiliate_id' => $id,
				),
				admin_url( 'admin.php' )
			),
			'wsam_affiliate_action_' . $id
		);
		$onclick = $confirm ? ' onclick="return confirm(\'' . esc_js( __( 'Are you sure?', 'woocommerce-smart-affiliate-manager' ) ) . '\');"' : '';
		return sprintf( '<a href="%s"%s>%s</a>', esc_url( $url ), $onclick, esc_html( $label ) );
	}

	/**
	 * User column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_user( $item ) {
		$user = get_userdata( $item->user_id );
		if ( ! $user ) {
			return '&mdash;';
		}
		return esc_html( $user->display_name ) . '<br><small>' . esc_html( $user->user_email ) . '</small>';
	}

	/**
	 * Status column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_status( $item ) {
		$colors = array(
			'approved'  => '#008a20',
			'pending'   => '#996800',
			'rejected'  => '#b32d2e',
			'suspended' => '#646970',
		);
		$color = isset( $colors[ $item->status ] ) ? $colors[ $item->status ] : '#646970';
		if ( ! in_array( $item->status, WSAM_Affiliate::statuses(), true ) ) {
			return sprintf( '<span style="color:%s;font-weight:600;">%s</span>', esc_attr( $colors['pending'] ), esc_html__( 'Pending', 'woocommerce-smart-affiliate-manager' ) );
		}
		return sprintf( '<span style="color:%s;font-weight:600;">%s</span>', esc_attr( $color ), esc_html( ucfirst( $item->status ) ) );
	}

	/**
	 * Commission column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_commission( $item ) {
		// Only show a rate once the affiliate is approved AND placed in a tier,
		// so the team is not misled by the default rate on pending records.
		if ( 'approved' !== $item->status || empty( $item->group_id ) || ! class_exists( 'WSAM_Affiliate_Groups' ) ) {
			return '<span style="color:#646970;">&mdash;</span>';
		}
		$tiers = new WSAM_Affiliate_Groups();
		$group = $tiers->effective_group( $tiers->get( (int) $item->group_id ) );
		if ( ! $group ) {
			return '<span style="color:#646970;">&mdash;</span>';
		}
		// Mirror WSAM_Affiliate_Groups::filter_rate(): a tier with no rate falls back to the affiliate's own rate.
		$type = (float) $group->commission_rate > 0 ? $group->commission_type : $item->commission_type;
		$rate = (float) $group->commission_rate > 0 ? (float) $group->commission_rate : (float) $item->commission_rate;
		if ( 'percentage' === $type ) {
			$value = esc_html( rtrim( rtrim( number_format( $rate, 2 ), '0' ), '.' ) ) . '%';
		} else {
			$value = wp_kses_post( wc_price( $rate ) );
		}
		$campaign = ( is_array( $group->active_campaign ) && '' !== $group->active_campaign['label'] ) ? ' &middot; ' . esc_html( $group->active_campaign['label'] ) : '';
		return $value . '<br><small>' . esc_html( $group->name ) . $campaign . '</small>';
	}

	/**
	 * Earnings column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_earnings( $item ) {
		$sum = ( new WSAM_Referral() )->sum_commission( $item->id, 'approved' );
		return wp_kses_post( wc_price( $sum ) );
	}

	/**
	 * Details column: a visible button to open the affiliate's details.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_details( $item ) {
		$url = add_query_arg(
			array(
				'page'   => 'wsam-affiliates',
				'action' => 'view',
				'id'     => (int) $item->id,
			),
			admin_url( 'admin.php' )
		);
		return sprintf(
			'<a href="%s" class="button button-small">%s</a>',
			esc_url( $url ),
			esc_html__( 'View details', 'woocommerce-smart-affiliate-manager' )
		);
	}

	/**
	 * Created column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_created_at( $item ) {
		return esc_html( mysql2date( get_option( 'date_format' ), $item->created_at ) );
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array(
			'approve' => __( 'Approve', 'woocommerce-smart-affiliate-manager' ),
			'reject'  => __( 'Reject', 'woocommerce-smart-affiliate-manager' ),
			'suspend' => __( 'Suspend', 'woocommerce-smart-affiliate-manager' ),
			'delete'  => __( 'Delete', 'woocommerce-smart-affiliate-manager' ),
			'resend_approval' => __( 'Resend Approval Email', 'woocommerce-smart-affiliate-manager' ),
		);
	}

	/**
	 * Prepare items.
	 */
	public function prepare_items() {
		$model    = new WSAM_Affiliate();
		$per_page = 20;
		$page     = $this->get_pagenum();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$status  = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : '';
		$search  = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
		$orderby = isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : 'created_at';
		$order   = isset( $_REQUEST['order'] ) ? sanitize_key( wp_unslash( $_REQUEST['order'] ) ) : 'desc';
		// phpcs:enable

		$items = $model->query(
			array(
				'status'   => $status,
				'search'   => $search,
				'orderby'  => $orderby,
				'order'    => $order,
				'per_page' => $per_page,
				'page'     => $page,
			)
		);
		$total = $model->count( $status );

		$this->items = $items;
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $total / $per_page ),
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
	}
}
