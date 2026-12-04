# WooCommerce Smart Affiliate Manager

A full-featured affiliate management system for WooCommerce with product/category-specific affiliate links, dynamic discounts, commissions, payouts and Share & Earn store credit.

Developed by **[Uniczen](https://uniczen.com/)**.

![WordPress](https://img.shields.io/badge/WordPress-6.2%2B-21759b) ![PHP](https://img.shields.io/badge/PHP-7.4%2B-777bb4) ![WooCommerce](https://img.shields.io/badge/WooCommerce-7.0%2B-96588a) ![License](https://img.shields.io/badge/License-GPLv2%2B-blue)

## Features

**Affiliates**
- Sign-up form with compulsory full name, email, password, website / social link, mobile number, payment email and bank details
- Approval, rejection and suspension, with notification emails
- Affiliate details screen (Affiliates → **View details**) showing contact, payment and programme details, earnings and counts, with Approve / Reject / Suspend / Edit buttons
- Tiers (affiliate groups) with their own commission rates
- Unique affiliate codes and optional personal referral slugs

**Tracking & commission**
- Cookie-based referral tracking (privacy-friendly, hashed IPs)
- Store-wide, product-specific and category-specific affiliate links
- Dynamic per-product / per-category discounts applied at the cart (no coupon spam)
- Commission priority: link > product > category > affiliate > global
- Automatic referral creation from WooCommerce orders, affiliate coupon attribution
- Self-referral blocking and suspicious-activity flags

**Payouts & reports**
- Payout batches with CSV export
- Admin dashboard, reports and marketing assets
- Front-end affiliate portal with link generator and performance reports
- REST API endpoints

**Share & Earn**
- Logged-in customers share products via WhatsApp, email or copied link and earn store credit
- Store-credit ledger with expiry, clearing period and checkout redemption

## Shortcodes

| Shortcode | Shows |
|---|---|
| `[wsam_affiliate_registration]` | Affiliate sign-up form |
| `[wsam_affiliate_portal]` | Affiliate dashboard |
| `[wsam_affiliate_login]` | Login form |
| `[wsam_affiliate_links]` | Link generator only |
| `[wsam_affiliate_reports]` | Reports only |
| `[wsam_share_earn]` | Share & Earn box |
| `[wsam_store_credit]` | Customer's store-credit balance |

## Requirements

- WordPress 6.2+
- WooCommerce 7.0+
- PHP 7.4+

## Installation

1. **Plugins → Add New → Upload Plugin** → choose `woocommerce-smart-affiliate-manager_vX.Y.Z.zip` → **Install Now** → **Activate**.
2. Configure under **Smart Affiliate → Settings** (tabs: General, Links, Discounts, Commission, Share & Earn, Store Credit, Payouts, Emails, Privacy & Fraud).
3. Create pages with the shortcodes above for sign-up and the portal.

## Automatic updates

New versions appear on the Plugins page when a new GitHub release is published to `ybt6118/woocommerce-smart-affiliate-manager`. For a private repository add `define( 'WSAM_GITHUB_TOKEN', 'github_pat_...' );` to `wp-config.php`.

## Quick start

- **Beauty store in Puchong**: turn off auto-approve, set a 10% global commission, put `[wsam_affiliate_registration]` on a "Join our affiliate programme" page. New applicants appear as **Pending** — click **View details** to check their Instagram link, mobile number and payment email, then **Approve**.
- **Frozen food brand in KL**: create a "Mama Ambassadors" tier at 8%, move approved affiliates into it, and pay monthly via payout batches exported to CSV for bank transfer.

## Notes

- Updating from 1.8.14 or earlier automatically repairs affiliates that were saved with Status "0": they become **Pending** so you can review and approve them, and a broken payment email is reset to the affiliate's login email.

## Developer hooks (selection)

| Hook | Type | Purpose |
|---|---|---|
| `wsam_affiliate_created` | action | After an affiliate record is created |
| `wsam_affiliate_registered` | action | After a visitor signs up through the portal form |
| `wsam_affiliate_status_changed` | action | After an affiliate's status changes |
| `wsam_affiliate_edit_notices` | action | Notices at the top of the Edit Affiliate screen |
| `wsam_affiliate_view_after` | action | Extra sections at the bottom of the Affiliate Details screen |
| `wsam_referral_url` | filter | The affiliate's clean personal referral URL |
| `wsam_affiliate_max_links` | filter | Maximum links an affiliate may create |

## Changelog

### 1.18.0
- New: the Reports page has an **Affiliate** filter. It limits the cards, the affiliate table and the link table to one affiliate, and "Export Commission CSV" then exports that affiliate's commission.
- New: tick the affiliates you want in the Affiliate Performance list (or "select all") and click **Export selected to CSV**.
- New: when you export for one or more affiliates, the CSV starts with an "AFFILIATE BANK DETAILS" table (name, email, code, bank name, account name, account number, and their pending / approved / paid commission totals), then a blank row and the "COMMISSION DETAILS" table. Several affiliates = one bank-details row each, so the file can be used for payment. The export for "All affiliates" with nothing ticked keeps its original layout.
- New: the **Export CSV** button on the Affiliates page now includes each affiliate's bank details (Bank Name, Bank Account Name, Bank Account Number). Account numbers are written so Excel keeps leading zeros.

### 1.17.0
- New: the Reports page has a **Total Sales** card: the order amount (without shipping) of all referred orders in the chosen dates, not counting cancelled or refunded ones.
- New: the Commission CSV export has a **Remark** column. It says that commission excludes shipping (with the shipping amount) and, when an order has products that earn no commission (free gifts, products or categories excluded on the affiliate's tier, items outside the affiliate's product/category link), lists them so the admin can see why the commission is lower than the order total. The list is saved when the order is attributed; older referrals use the affiliate's current settings.

### 1.16.0
- New: the order list inside each affiliate on the Reports page now has a Commission column, showing the commission earned on each order.

### 1.15.0
- Change: a commission is now approved only when the order is marked **Completed**. Orders that are still Processing (or on hold) keep a pending commission, so they no longer count in the Reports earnings or become payable early. When the order is later set to Completed, the commission is approved automatically.
- Change: the affiliate is emailed only when the order is Completed ("Commission earned"). The "You earned a new referral" email that went out at checkout has been removed, and no email is sent if an admin approves a commission on an order that is not Completed yet.
- Change: the "Auto-approve referrals" setting is removed (it approved commissions at checkout, before the order was completed). Settings now explain the Completed-only rule.
- One-time clean-up: commissions that were already approved while their order was still Processing go back to Pending and are approved again when the order is Completed. Paid commissions and commissions already in a payout batch are not touched.

### 1.14.0
- New: Reports, Referrals, the affiliate portal and the commission CSV now show the order amount without shipping ("Order Sub-total (excl. shipping)") and the Shipping cost in separate columns, so affiliates can see commission never includes shipping.
- New: every order in the Reports page is a link that opens the order, so you can check it straight from the report. The Reports page also lists each order with its own sub-total and shipping, plus per-affiliate totals.
- New: the Affiliate column on the WooCommerce Orders list now shows the affiliate's name and email (with the affiliate code and commission).
- Fix: the order link on the Referrals page now also works on sites using WooCommerce high-performance order storage.

### 1.13.0
- New: "Reward sharers with" has a YITH Points and Rewards option. Share & Earn points are added to the customer's YITH points balance once the hold period ends, combining with purchase points. Customers spend the one combined balance with YITH's redeem box at checkout.
- With the YITH option, Share & Earn no longer shows points to customers (My Account Store Credit page and menu item, portal balance and history, balance widget, "credit earned" email). Admins still see everything under Store Credit.
- Existing balances here are moved to YITH too; refunded or cancelled referrals take the points back from YITH.
- Needs YITH WooCommerce Points and Rewards active. While inactive, rewards stay on this plugin's own balance and move over later.
- The Smart Loyalty points option stays available for when Smart Loyalty is switched on.

### 1.12.0
- New: A tier can now give more than one free gift. Use "Add another gift" on the tier's Edit form to add as many gift products as you like, each with its own quantity. All are added free once the cart reaches the tier's minimum spend. Existing single gifts keep working unchanged.

### 1.11.0
- New: "Reward sharers with" has a Smart Loyalty points option. Share & Earn points (worked out from your product, category and store-wide rules) are added to the customer's Smart Loyalty balance, e.g. Z-Coins, once the hold period ends, and are spent through Smart Loyalty at checkout. Smart Loyalty's points value, name and expiry are used.
- Balances customers already had in Smart Affiliate Manager are moved to Smart Loyalty too, so each customer has one points balance. The Store Credit screen shows what was moved.
- Refunded or cancelled referrals take the points back from the Smart Loyalty balance.
- Needs Smart Loyalty 1.0.1 or later. While Smart Loyalty is inactive, rewards stay on this plugin's own balance and move over later.

### 1.10.0
- New: Per-tier exclusions — pick products and product categories on a tier's Edit form. Excluded items earn no commission for that tier's affiliates and get no tier customer discount. Excluding a category also covers its sub-categories.

### 1.9.2
- New: The Affiliates CSV export now includes a "Tier" column (beside Status) and a "Phone" column (beside Affiliate Name).

### 1.9.1
- New: Affiliates CSV export now has an "Affiliate Name" column beside "Payment Email".

### 1.9.0
- New: Share & Earn points — reward sharers with points set store-wide, per category or per product (fixed points per item or % of price). Priority: product > category > store-wide.

### 1.8.15
- New: "View details" button on the Affiliates list opens a read-only details page with Approve / Reject / Suspend / Edit buttons.
- New: Payment email is compulsory on the sign-up form, the affiliate portal's "Save Details" form and the admin Edit Affiliate screen.
- Fix: New affiliates were saved with Status "0" (and a broken payment email) instead of "Pending". Existing records are repaired automatically on update.
- Dev: New action `wsam_affiliate_view_after`.

See `readme.txt` for earlier versions.

## License

GPLv2 or later. © Uniczen Creation Sdn. Bhd.
