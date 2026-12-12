<?php
/**
 * Referrals list table.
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
 * Class WSAM_Referrals_List_Table
 */
class WSAM_Referrals_List_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'referral',
				'plural'   => 'referrals',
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
			'cb'         => '<input type="checkbox" />',
			'id'         => __( 'ID', 'woocommerce-smart-affiliate-manager' ),
			'affiliate'  => __( 'Affiliate', 'woocommerce-smart-affiliate-manager' ),
			'order'      => __( 'Order', 'woocommerce-smart-affiliate-manager' ),
			'customer'   => __( 'Customer', 'woocommerce-smart-affiliate-manager' ),
			'subtotal'   => __( 'Order Sub-total (excl. shipping)', 'woocommerce-smart-affiliate-manager' ),
			'shipping'   => __( 'Shipping', 'woocommerce-smart-affiliate-manager' ),
			'commission' => __( 'Commission', 'woocommerce-smart-affiliate-manager' ),
			'status'     => __( 'Status', 'woocommerce-smart-affiliate-manager' ),
			'created_at' => __( 'Date', 'woocommerce-smart-affiliate-manager' ),
		);
	}

	/**
	 * Checkbox column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="referral_ids[]" value="%d" />', (int) $item->id );
	}

	/**
	 * ID column with row actions.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_id( $item ) {
		$actions = array();
		if ( 'approved' !== $item->status ) {
			$actions['approve'] = $this->action_link( 'approve', $item->id, __( 'Approve', 'woocommerce-smart-affiliate-manager' ) );
		}
		if ( 'rejected' !== $item->status ) {
			$actions['reject'] = $this->action_link( 'reject', $item->id, __( 'Reject', 'woocommerce-smart-affiliate-manager' ) );
		}
		$prefix = $item->flagged ? '<span title="' . esc_attr__( 'Flagged as suspicious', 'woocommerce-smart-affiliate-manager' ) . '" style="color:#b32d2e;">&#9873;</span> ' : '';
		return $prefix . '#' . (int) $item->id . $this->row_actions( $actions );
	}

	/**
	 * Build a nonce-protected action link.
	 *
	 * @param string $action Action.
	 * @param int    $id     Referral id.
	 * @param string $label  Label.
	 * @return string
	 */
	private function action_link( $action, $id, $label ) {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'page'        => 'wsam-referrals',
					'wsam_action' => $action,
					'referral_id' => $id,
				),
				admin_url( 'admin.php' )
			),
			'wsam_referral_action_' . $id
		);
		return sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( $label ) );
	}

	/**
	 * Affiliate column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_affiliate( $item ) {
		$a = ( new WSAM_Affiliate() )->get( $item->affiliate_id );
		return WSAM_Affiliate::admin_label( $a, (int) $item->affiliate_id );
	}

	/**
	 * Order column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_order( $item ) {
		if ( ! $item->order_id ) {
			return '&mdash;';
		}
		$url = WSAM_Reports::order_edit_url( $item->order_id );
		return sprintf( '<a href="%s">#%d</a>', esc_url( $url ), (int) $item->order_id );
	}

	/**
	 * Customer column: the order's customer name (since 1.8.7, replaces Source).
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_customer( $item ) {
		if ( ! $item->order_id ) {
			return '&mdash;';
		}
		list( $name ) = WSAM_Reports::order_customer( $item->order_id );
		return '' !== $name ? esc_html( $name ) : '&mdash;';
	}

	/**
	 * Order sub-total column: the order amount without shipping (since 1.14.0).
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_subtotal( $item ) {
		$amounts = WSAM_Reports::order_amounts( $item->order_id, (float) $item->order_total );
		return wp_kses_post( wc_price( $amounts['subtotal'] ) );
	}

	/**
	 * Shipping column (since 1.14.0).
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_shipping( $item ) {
		$amounts = WSAM_Reports::order_amounts( $item->order_id, (float) $item->order_total );
		return wp_kses_post( wc_price( $amounts['shipping'] ) );
	}

	/**
	 * Commission column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_commission( $item ) {
		$out = wp_kses_post( wc_price( (float) $item->commission_amount ) );
		$note = WSAM_Referral::commission_note( $item, 'admin' );
		if ( '' !== $note ) {
			$out .= '<br><small>' . esc_html( $note ) . '</small>';
		}
		return $out;
	}

	/**
	 * Status column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_status( $item ) {
		return esc_html( WSAM_Referral::status_label( $item ) );
	}

	/**
	 * Date column.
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
		);
	}

	/**
	 * Prepare items.
	 */
	public function prepare_items() {
		$model    = new WSAM_Referral();
		$per_page = 20;
		$page     = $this->get_pagenum();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$status       = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : '';
		$affiliate_id = isset( $_REQUEST['affiliate_id'] ) ? absint( wp_unslash( $_REQUEST['affiliate_id'] ) ) : 0;
		// phpcs:enable

		$this->items = $model->query(
			array(
				'status'       => $status,
				'affiliate_id' => $affiliate_id,
				'per_page'     => $per_page,
				'page'         => $page,
			)
		);
		$total = $model->count( $affiliate_id, $status );

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), array() );
	}
}
