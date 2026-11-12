<?php
/**
 * Links list table.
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
 * Class WSAM_Links_List_Table
 */
class WSAM_Links_List_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'link',
				'plural'   => 'links',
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
			'id'          => __( 'ID', 'woocommerce-smart-affiliate-manager' ),
			'affiliate'   => __( 'Affiliate', 'woocommerce-smart-affiliate-manager' ),
			'type'        => __( 'Type', 'woocommerce-smart-affiliate-manager' ),
			'target'      => __( 'Target', 'woocommerce-smart-affiliate-manager' ),
			'discount'    => __( 'Discount', 'woocommerce-smart-affiliate-manager' ),
			'clicks'      => __( 'Clicks', 'woocommerce-smart-affiliate-manager' ),
			'conversions' => __( 'Conversions', 'woocommerce-smart-affiliate-manager' ),
			'status'      => __( 'Status', 'woocommerce-smart-affiliate-manager' ),
		);
	}

	/**
	 * ID column with row actions.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_id( $item ) {
		$actions = array();
		if ( 'pending' === $item->status ) {
			$actions['approve'] = $this->action_link( 'approve', $item->id, __( 'Approve', 'woocommerce-smart-affiliate-manager' ) );
			$actions['reject']  = $this->action_link( 'reject', $item->id, __( 'Reject', 'woocommerce-smart-affiliate-manager' ) );
		} elseif ( 'active' === $item->status ) {
			$actions['disable'] = $this->action_link( 'disable', $item->id, __( 'Disable', 'woocommerce-smart-affiliate-manager' ) );
		} else {
			$actions['enable'] = $this->action_link( 'enable', $item->id, __( 'Enable', 'woocommerce-smart-affiliate-manager' ) );
		}
		$actions['delete'] = $this->action_link( 'delete', $item->id, __( 'Delete', 'woocommerce-smart-affiliate-manager' ) );
		return '#' . (int) $item->id . $this->row_actions( $actions );
	}

	/**
	 * Nonce-protected action link.
	 *
	 * @param string $action Action.
	 * @param int    $id     Link id.
	 * @param string $label  Label.
	 * @return string
	 */
	private function action_link( $action, $id, $label ) {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'page'        => 'wsam-links',
					'wsam_action' => $action,
					'link_id'     => $id,
				),
				admin_url( 'admin.php' )
			),
			'wsam_link_action_' . $id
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
	 * Type column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_type( $item ) {
		return esc_html( ucfirst( $item->link_type ) );
	}

	/**
	 * Target column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_target( $item ) {
		if ( 'product' === $item->link_type && $item->product_id ) {
			return esc_html( get_the_title( $item->product_id ) );
		}
		if ( 'category' === $item->link_type && $item->category_id ) {
			$term = get_term( $item->category_id, 'product_cat' );
			return $term && ! is_wp_error( $term ) ? esc_html( $term->name ) : '&mdash;';
		}
		return esc_html( $item->link_slug );
	}

	/**
	 * Discount column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_discount( $item ) {
		if ( 'none' === $item->discount_type || (float) $item->discount_amount <= 0 ) {
			return '&mdash;';
		}
		if ( 'percentage' === $item->discount_type ) {
			return esc_html( $item->discount_amount ) . '%';
		}
		return wp_kses_post( wc_price( (float) $item->discount_amount ) );
	}

	/**
	 * Clicks column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_clicks( $item ) {
		return (int) $item->clicks_count;
	}

	/**
	 * Conversions column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_conversions( $item ) {
		return (int) $item->conversions_count;
	}

	/**
	 * Status column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_status( $item ) {
		return esc_html( ucfirst( $item->status ) );
	}

	/**
	 * Prepare items.
	 */
	public function prepare_items() {
		$model    = new WSAM_Link_Manager();
		$per_page = 20;
		$page     = $this->get_pagenum();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$args = array(
			'affiliate_id' => isset( $_REQUEST['affiliate_id'] ) ? absint( wp_unslash( $_REQUEST['affiliate_id'] ) ) : 0,
			'link_type'    => isset( $_REQUEST['link_type'] ) ? sanitize_key( wp_unslash( $_REQUEST['link_type'] ) ) : '',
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
