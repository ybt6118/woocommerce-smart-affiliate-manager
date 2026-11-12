<?php
/**
 * Plugin deactivation routines.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Deactivator
 */
class WSAM_Deactivator {

	/**
	 * Run on deactivation. We intentionally do NOT delete data here;
	 * data removal happens in uninstall.php when the admin opts in.
	 */
	public static function deactivate() {
		// Clear scheduled maintenance so no orphaned cron event remains.
		$timestamp = wp_next_scheduled( 'wsam_daily_cleanup' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'wsam_daily_cleanup' );
		}
		wp_clear_scheduled_hook( 'wsam_daily_cleanup' );

		/*
		 * Drop the rewrite rules. flush_rewrite_rules() would be useless here —
		 * the plugin is still loaded at this point, so our My Account endpoint
		 * would simply be written back in. Deleting the option makes WordPress
		 * rebuild them lazily on the next front-end request, by which time the
		 * plugin is gone.
		 */
		delete_option( 'wsam_credit_endpoint_version' );
		delete_option( 'rewrite_rules' );
	}
}
