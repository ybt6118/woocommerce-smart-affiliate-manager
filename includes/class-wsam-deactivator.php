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

		flush_rewrite_rules();
	}
}
