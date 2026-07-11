<?php
/**
 * Uninstall handler.
 *
 * Only removes data when the admin enabled "Delete plugin data on uninstall".
 *
 * @package WSAM
 */

// Exit if uninstall not called from WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

define( 'WSAM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once WSAM_PLUGIN_DIR . 'includes/class-wsam-database.php';

global $wpdb;

$settings_table = WSAM_Database::settings();
$delete         = 0;

// The settings table may still exist; read the flag directly and safely.
$table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $settings_table ) );
if ( $table_exists === $settings_table ) {
	$value  = $wpdb->get_var( $wpdb->prepare( "SELECT setting_value FROM {$settings_table} WHERE setting_key = %s", 'delete_data_on_uninstall' ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	$delete = intval( maybe_unserialize( $value ) );
}

if ( $delete ) {
	WSAM_Database::drop_tables();

	// Remove any options we created.
	delete_option( 'wsam_db_version' );
	delete_option( 'wsam_flushed_rewrites' );

	// Remove the custom role.
	if ( function_exists( 'remove_role' ) ) {
		remove_role( 'wsam_affiliate' );
	}
}
