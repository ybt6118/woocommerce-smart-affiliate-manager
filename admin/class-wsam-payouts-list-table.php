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
			'cb'        => '<input type="checkbox" />',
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
	 * Checkbox column (since 1.8.7).
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="payout_ids[]" value="%d" />', (int) $item->id );
	}

	/**
	 * Bulk actions (since 1.8.7).
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array(
			'export_xlsx' => __( 'Export selected to Excel', 'woocommerce-smart-affiliate-manager' ),
			'mark_paid'   => __( 'Mark as Paid', 'woocommerce-smart-affiliate-manager' ),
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
		return WSAM_Affiliate::admin_label( $a, (int) $item->affiliate_id );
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
	 * Filters from the request: affiliate_id, status, date_from, date_to.
	 *
	 * @since 1.8.7
	 * @return array
	 */
	public static function current_filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$date = function ( $key ) {
			$v = isset( $_REQUEST[ $key ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) ) : '';
			return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : '';
		};
		$status = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : '';
		$filters = array(
			'affiliate_id' => isset( $_REQUEST['filter_affiliate'] ) ? absint( wp_unslash( $_REQUEST['filter_affiliate'] ) ) : 0,
			'status'       => in_array( $status, WSAM_Payout::statuses(), true ) ? $status : '',
			'date_from'    => $date( 'date_from' ),
			'date_to'      => $date( 'date_to' ),
		);
		// phpcs:enable
		return $filters;
	}

	/**
	 * Prepare items.
	 */
	public function prepare_items() {
		$model    = new WSAM_Payout();
		$per_page = 20;
		$page     = $this->get_pagenum();

		$args = self::current_filters();
		$total = $model->count_filtered( $args );

		$this->items           = $model->query( array_merge( $args, array( 'per_page' => $per_page, 'page' => $page ) ) );
		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}
}
