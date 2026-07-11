=== WooCommerce Smart Affiliate Manager ===
Contributors: uniczencreation
Author: Uniczen Creation
Author URI: https://uniczen.com
Tags: woocommerce, affiliate, affiliates, referral, commission, payouts
Requires at least: 6.2
Tested up to: 6.6
Requires PHP: 7.4
WC requires at least: 7.0
WC tested up to: 9.0
Stable tag: 1.4.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Copyright: © 2026 Uniczen Creation Sdn. Bhd. All rights reserved.

A full-featured affiliate management system for WooCommerce with product/category-specific affiliate links, dynamic discounts, commissions, and payouts.

== Description ==

WooCommerce Smart Affiliate Manager lets store owners run a complete affiliate program:

* Affiliate registration, approval, suspension and management
* Unique affiliate codes and cookie-based referral tracking (privacy-friendly, hashed IPs)
* Store-wide, product-specific and category-specific affiliate links
* Dynamic per-product / per-category discounts applied at the cart (no coupon spam)
* Flexible commission rules with a clear priority: link > product > category > affiliate > global
* WooCommerce order integration with automatic referral creation and status mapping
* Affiliate coupon attribution
* Payout batches with CSV export
* Admin dashboard, reports and marketing assets
* Front-end affiliate portal with link generators and performance reports
* REST API endpoints for future app integrations
* Basic fraud prevention (self-referral blocking, suspicious activity flags)

= Shortcodes =

* `[wsam_affiliate_registration]` - Affiliate signup form
* `[wsam_affiliate_portal]` - Affiliate dashboard
* `[wsam_affiliate_login]` - Login form
* `[wsam_affiliate_links]` - Link generator only
* `[wsam_affiliate_reports]` - Reports only

== Installation ==

1. Upload the `woocommerce-smart-affiliate-manager` folder to `/wp-content/plugins/`.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Ensure WooCommerce is installed and active.
4. Go to **Smart Affiliate > Settings** to configure the program.
5. Create pages containing the shortcodes above for registration and the portal.

== Frequently Asked Questions ==

= Does this create thousands of WooCommerce coupons? =

No. Discounts are applied dynamically at cart calculation time using WooCommerce hooks and are stored in order meta.

= Is customer IP data stored? =

Only a salted hash of the IP is stored (configurable), never the raw IP.

== Changelog ==
= 1.4.4 =
* Added affiliate column on orders list.
* Show affiliate email on Affiliate Products screen.
* Updated to NovaSpark UI.

= 1.1.0 =
* Added personalized affiliate custom slugs (e.g. ?ref=your-name) with uniqueness and reserved-word validation.
* Added admin control over affiliate link creation: global "Max links per affiliate" plus per-affiliate override.
* Added per-affiliate override for "Can set own slug".
* Added capabilities wsam_create_links and wsam_set_own_slug to the Affiliate role; enforced in portal and REST API.

= 1.0.0 =
* Initial release.
