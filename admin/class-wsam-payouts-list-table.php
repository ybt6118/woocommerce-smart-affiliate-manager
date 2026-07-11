<?php
/**
 * Payouts list table.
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
 * Class WSAM_Payouts_List_Table
 */
class WSAM_Payouts_List_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'payout',
				'plural'   => 'payouts',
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
			'id'        => __( 'ID', 'woocommerce-smart-affiliate-manager' ),
			'affiliate' => __( 'Affiliate', 'woocommerce-smart-affiliate-manager' ),
			'amount'    => __( 'Amount', 'woocommerce-smart-affiliate-manager' ),
			'method'    => __( 'Method', 'woocommerce-smart-affiliate-manager' ),
			'status'    => __( 'Status', 'woocommerce-smart-affiliate-manager' ),
			'reference' => __( 'Reference', 'woocommerce-smart-affiliate-manager' ),
			'created_at'=> __( 'Created', 'woocommerce-smart-affiliate-manager' ),
		);
	}

	/**
	 * ID column with actions.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_id( $item ) {
		$actions = array();
		if ( 'paid' !== $item->payout_status ) {
			$actions['mark_paid'] = $this->action_link( 'mark_paid', $item->id, __( 'Mark as Paid', 'woocommerce-smart-affiliate-manager' ) );
		}
		return '#' . (int) $item->id . $this->row_actions( $actions );
	}

	/**
	 * Nonce-protected action link.
	 *
	 * @param string $action Action.
	 * @param int    $id     Payout id.
	 * @param string $label  Label.
	 * @return string
	 */
	private function action_link( $action, $id, $label ) {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'page'        => 'wsam-payouts',
					'wsam_action' => $action,
					'payout_id'   => $id,
				),
				admin_url( 'admin.php' )
			),
			'wsam_payout_action_' . $id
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
		return $a ? esc_html( $a->affiliate_code ) : '&mdash;';
	}

	/**
	 * Amount column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_amount( $item ) {
		return wp_kses_post( wc_price( (float) $item->payout_amount ) );
	}

	/**
	 * Method column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_method( $item ) {
		return esc_html( ucwords( str_replace( '_', ' ', $item->payout_method ) ) );
	}

	/**
	 * Status column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_status( $item ) {
		return esc_html( ucfirst( $item->payout_status ) );
	}

	/**
	 * Reference column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_reference( $item ) {
		return esc_html( $item->payout_reference ? $item->payout_reference : '—' );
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
	 * Prepare items.
	 */
	public function prepare_items() {
		$model    = new WSAM_Payout();
		$per_page = 20;
		$page     = $this->get_pagenum();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$args = array(
			'affiliate_id' => isset( $_REQUEST['affiliate_id'] ) ? absint( wp_unslash( $_REQUEST['affiliate_id'] ) ) : 0,
			'status'       => isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : '',
			'per_page'     => $per_page,
			'page'         => $page,
		);
		// phpcs:enable

		$this->items           = $model->query( $args );
		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$this->set_pagination_args(
			array(
				'total_items' => count( $this->items ) + ( ( $page - 1 ) * $per_page ),
				'per_page'    => $per_page,
			)
		);
	}
}
