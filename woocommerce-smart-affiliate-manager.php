<?php
/**
 * Plugin Name:       WooCommerce Smart Affiliate Manager
 * Plugin URI:        https://uniczen.com
 * Description:       A full-featured affiliate management system for WooCommerce: affiliates, referrals, commissions, payouts, product/category-specific affiliate links, dynamic discounts, admin discount rules, auto-created affiliate coupons, lifetime & recurring commissions, store-credit payouts, affiliate tiers, reports and more.
 * Version:           1.22.0
 * Author:            Uniczen
 * Author URI:        https://www.uniczen.com
 * Update URI:        https://github.com/ybt6118/woocommerce-smart-affiliate-manager
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       woocommerce-smart-affiliate-manager
 * Domain Path:       /languages
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * WC requires at least: 7.0
 * WC tested up to:   9.0
 * Copyright:         © 2026 Uniczen Creation Sdn. Bhd. 201501023514 (1148843-X)
 *
 * @package WSAM
 */

/*
 * WooCommerce Smart Affiliate Manager
 * Copyright © 2026 Uniczen Creation Sdn. Bhd. 201501023514 (1148843-X). All rights reserved.
 *
 * This program is free software: you can redistribute it and/or modify it under
 * the terms of the GNU General Public License as published by the Free Software
 * Foundation, either version 2 of the License, or (at your option) any later version.
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core plugin constants.
 */
define( 'WSAM_VERSION', '1.22.0' );
define( 'WSAM_PLUGIN_FILE', __FILE__ );
define( 'WSAM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WSAM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WSAM_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'WSAM_TEXT_DOMAIN', 'woocommerce-smart-affiliate-manager' );

/**
 * Simple PSR-style autoloader for WSAM_* classes.
 *
 * Maps class names like WSAM_Affiliate to includes/class-wsam-affiliate.php,
 * WSAM_Admin to admin/class-wsam-admin.php, etc.
 */
spl_autoload_register(
	function ( $class ) {
		if ( 0 !== strpos( $class, 'WSAM_' ) ) {
			return;
		}

		$file_name = 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';

		$paths = array(
			WSAM_PLUGIN_DIR . 'includes/' . $file_name,
			WSAM_PLUGIN_DIR . 'admin/' . $file_name,
			WSAM_PLUGIN_DIR . 'public/' . $file_name,
		);

		foreach ( $paths as $path ) {
			if ( file_exists( $path ) ) {
				require_once $path;
				return;
			}
		}
	}
);

/**
 * Activation hook.
 */
function wsam_activate() {
	require_once WSAM_PLUGIN_DIR . 'includes/class-wsam-activator.php';
	WSAM_Activator::activate();
}
register_activation_hook( __FILE__, 'wsam_activate' );

/**
 * Deactivation hook.
 */
function wsam_deactivate() {
	require_once WSAM_PLUGIN_DIR . 'includes/class-wsam-deactivator.php';
	WSAM_Deactivator::deactivate();
}
register_deactivation_hook( __FILE__, 'wsam_deactivate' );

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage (HPOS).
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

/**
 * Bootstrap the plugin once all plugins are loaded (so we can check WooCommerce).
 */
function wsam_bootstrap() {
	// Load translations.
	load_plugin_textdomain( WSAM_TEXT_DOMAIN, false, dirname( WSAM_PLUGIN_BASENAME ) . '/languages' );

	// Require WooCommerce to be active.
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'wsam_woocommerce_missing_notice' );
		return;
	}

	// Initialize the core plugin.
	$plugin = WSAM_Plugin::instance();
	$plugin->run();
}
add_action( 'plugins_loaded', 'wsam_bootstrap', 20 );

/**
 * Automatic updates from GitHub Releases.
 *
 * Change WSAM_GITHUB_REPO to your own GitHub "username/repository". For a
 * PRIVATE repository, also add  define( 'WSAM_GITHUB_TOKEN', 'ghp_xxx' );  to
 * wp-config.php. This runs on every context (admin + cron) so update checks
 * work regardless of whether WooCommerce is active; it only calls GitHub during
 * WordPress's periodic update checks and caches the result.
 */
if ( ! defined( 'WSAM_GITHUB_REPO' ) ) {
	define( 'WSAM_GITHUB_REPO', 'ybt6118/woocommerce-smart-affiliate-manager' );
}
new WSAM_Updater( __FILE__, WSAM_GITHUB_REPO, defined( 'WSAM_GITHUB_TOKEN' ) ? WSAM_GITHUB_TOKEN : '' );

/**
 * Admin notice shown when WooCommerce is not active.
 */
function wsam_woocommerce_missing_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'WooCommerce Smart Affiliate Manager requires WooCommerce to be installed and active.', 'woocommerce-smart-affiliate-manager' );
	echo '</p></div>';
}
