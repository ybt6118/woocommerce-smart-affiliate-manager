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
* Maintenance/packaging release for GitHub distribution. No functional changes.

= 1.4.3 =
* Added an "Affiliate" column to the WooCommerce Orders list (HPOS and legacy)
  showing the attributed affiliate, commission amount and status at a glance.

= 1.4.2 =
* Affiliate Products screen now identifies affiliates by email (and name)
  instead of the affiliate code — in both the selector and the list.

= 1.4.1 =
* Affiliate portal restyled to the "NovaSpark" design system
  (Nova Blue, Inter typeface, clean SaaS surfaces). Current design.

= 1.3.4 =
* Registration form: wider centred card, full-width fields and reduced top
  spacing for a cleaner look on desktop and mobile.

= 1.3.3 =
* Added bulk actions (enable / disable / delete selected, with select-all)
  to the portal "Your Links" list.
* Fixed link actions redirecting to the home page — they now stay on the
  Links tab (Post/Redirect/Get), with a confirmation on delete.

= 1.3.2 =
* Portal link list: added per-link Enable/Disable and Delete, moved the URL
  and Copy button onto one line, and show status as a coloured pill.

= 1.3.1 =
* Affiliate portal restyled to the "Ember Studio" design system (interim).

= 1.3.0 =
* New: per-affiliate product/category assignments ("Affiliate Products") with
  a preset customer discount. The portal link generator is restricted to a
  affiliate's assigned items (enforced in the portal and REST API), and the
  affiliate sees a read-only "Products Assigned to You" list.
* Customer discounts are now admin-only (removed the per-link discount control
  from the affiliate portal).
* Branding: author set to Uniczen Creation; copyright notice added.
* Added optional self-hosted automatic updates via GitHub Releases.

= 1.2.0 =
Fixes:
* Refund/payout integrity: reversed referrals are removed from unpaid payout
  batches; "mark paid" is idempotent and only pays still-approved referrals
  (atomic); prevented the same referral being batched twice; refunded orders
  no longer auto-approve commissions.
* Enforced link expiry (Link expiry days setting).
* Added a daily cleanup task to prune old click rows (Data retention setting).
* Fixed a per-link cart discount that could compound on recalculation.
* Security: registration honeypot + per-IP throttle; escaped order notes;
  explicit capability check on the REST link-creation endpoint; normalised
  self-referral email matching.

New features:
* Admin product/category Discount Rules — auto-applied for customers who arrive
  through any affiliate link.
* Auto-create a WooCommerce coupon for each approved affiliate.
* Lifetime commissions, plus recurring commissions on WooCommerce Subscriptions
  renewals.
* Store-credit payouts.
* Affiliate tiers / groups with their own commission rate and link limits.

= 1.1.0 =
* Added personalized affiliate custom slugs (e.g. ?ref=your-name) with uniqueness and reserved-word validation.
* Added admin control over affiliate link creation: global "Max links per affiliate" plus per-affiliate override.
* Added per-affiliate override for "Can set own slug".
* Added capabilities wsam_create_links and wsam_set_own_slug to the Affiliate role; enforced in portal and REST API.

= 1.0.0 =
* Initial release.
