<?php
/**
 * Plugin activation routines.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Activator
 */
class WSAM_Activator {

	/**
	 * Run on activation: create tables, roles, default settings, and flush rewrites.
	 */
	public static function activate() {
		require_once WSAM_PLUGIN_DIR . 'includes/class-wsam-database.php';
		require_once WSAM_PLUGIN_DIR . 'includes/class-wsam-settings.php';

		WSAM_Database::create_tables();
		self::add_roles_and_caps();
		self::set_default_settings();

		flush_rewrite_rules();
	}

	/**
	 * Register the affiliate role and admin management capability.
	 */
	private static function add_roles_and_caps() {
		// Dedicated affiliate role with front-end portal access and the
		// ability to create their own links / set their own slug (subject to
		// the admin's global and per-affiliate settings at runtime).
		$affiliate_caps = array(
			'read'              => true,
			'wsam_view_portal'  => true,
			'wsam_create_links' => true,
			'wsam_set_own_slug' => true,
		);
		if ( ! get_role( 'wsam_affiliate' ) ) {
			add_role( 'wsam_affiliate', __( 'Affiliate', 'woocommerce-smart-affiliate-manager' ), $affiliate_caps );
		} else {
			$role = get_role( 'wsam_affiliate' );
			foreach ( array_keys( $affiliate_caps ) as $cap ) {
				$role->add_cap( $cap );
			}
		}

		// Give administrators (network Super Admins on multisite) and shop
		// managers the management capability plus all affiliate capabilities.
		foreach ( array( 'administrator', 'shop_manager' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				$role->add_cap( 'wsam_manage_affiliates' );
				$role->add_cap( 'wsam_view_portal' );
				$role->add_cap( 'wsam_create_links' );
				$role->add_cap( 'wsam_set_own_slug' );
			}
		}
	}

	/**
	 * Seed default settings on first activation only.
	 */
	private static function set_default_settings() {
		$settings = new WSAM_Settings();
		if ( ! $settings->get( 'installed', false ) ) {
			foreach ( WSAM_Settings::defaults() as $key => $value ) {
				$settings->set( $key, $value );
			}
			$settings->set( 'installed', 1 );
		}
	}
}
