<?php
/**
 * Clicks list table.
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
 * Class WSAM_Clicks_List_Table
 */
class WSAM_Clicks_List_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'click',
				'plural'   => 'clicks',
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
			'id'         => __( 'ID', 'woocommerce-smart-affiliate-manager' ),
			'affiliate'  => __( 'Affiliate', 'woocommerce-smart-affiliate-manager' ),
			'link_id'    => __( 'Link', 'woocommerce-smart-affiliate-manager' ),
			'referrer'   => __( 'Referrer', 'woocommerce-smart-affiliate-manager' ),
			'landing'    => __( 'Landing URL', 'woocommerce-smart-affiliate-manager' ),
			'created_at' => __( 'Date', 'woocommerce-smart-affiliate-manager' ),
		);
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
	 * Default column renderer.
	 *
	 * @param object $item        Row.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'id':
				return '#' . (int) $item->id;
			case 'link_id':
				return $item->link_id ? '#' . (int) $item->link_id : '&mdash;';
			case 'referrer':
				return $item->referrer ? esc_html( wp_parse_url( $item->referrer, PHP_URL_HOST ) ) : '&mdash;';
			case 'landing':
				return esc_html( wp_trim_words( $item->landing_url, 8, '…' ) );
			case 'created_at':
				return esc_html( mysql2date( get_option( 'date_format' ) . ' H:i', $item->created_at ) );
		}
		return '';
	}

	/**
	 * Prepare items.
	 */
	public function prepare_items() {
		global $wpdb;
		$table    = WSAM_Database::clicks();
		$per_page = 30;
		$page     = $this->get_pagenum();
		$offset   = ( $page - 1 ) * $per_page;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$affiliate_id = isset( $_REQUEST['affiliate_id'] ) ? absint( wp_unslash( $_REQUEST['affiliate_id'] ) ) : 0;
		// phpcs:enable

		if ( $affiliate_id ) {
			$this->items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE affiliate_id = %d ORDER BY created_at DESC LIMIT %d OFFSET %d", $affiliate_id, $per_page, $offset ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			$total       = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE affiliate_id = %d", $affiliate_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		} else {
			$this->items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d OFFSET %d", $per_page, $offset ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			$total       = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL
		}

		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}
}
