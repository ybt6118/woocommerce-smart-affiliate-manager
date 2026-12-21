=== WooCommerce Smart Affiliate Manager ===
Contributors: uniczencreation
Author: Uniczen Creation
Author URI: https://uniczencreation.com
Tags: woocommerce, affiliate, affiliates, referral, commission, payouts, share and earn
Requires at least: 6.2
Tested up to: 6.6
Requires PHP: 7.4
WC requires at least: 7.0
WC tested up to: 9.0
Stable tag: 1.24.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Copyright: © 2026 Uniczen Creation Sdn. Bhd. 201501023514 (1148843-X). All rights reserved.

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
* Share & Earn: any logged-in customer can share a product by WhatsApp, email or copied link and earn STORE CREDIT on successful purchases
* Store-credit ledger with expiry, clearing period, checkout redemption and a credits-granted report

= Shortcodes =

* `[wsam_affiliate_registration]` - Affiliate signup form
* `[wsam_affiliate_portal]` - Affiliate dashboard
* `[wsam_affiliate_login]` - Login form
* `[wsam_affiliate_links]` - Link generator only
* `[wsam_affiliate_reports]` - Reports only
* `[wsam_share_earn]` - Share & Earn box (WhatsApp / email / copy link) for the current or a specified product
* `[wsam_store_credit]` - The logged-in customer's store-credit balance

== Installation ==

1. Upload the `woocommerce-smart-affiliate-manager` folder to `/wp-content/plugins/`.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Ensure WooCommerce is installed and active.
4. Go to **Smart Affiliate > Settings** to configure the program.
5. Create pages containing the shortcodes above for registration and the portal.

== Frequently Asked Questions ==

= Does this create thousands of WooCommerce coupons? =

No. Discounts are applied dynamically at cart calculation time using WooCommerce hooks and are stored in order meta.

= Do sharers earn on every purchase made through their link? =

Only on purchases by customers who are new to the store, while "Reward new customers only" is enabled. A buyer is treated as returning if they have any earlier order in a paid state under the same account or the same billing email. Repeat purchases are still tracked as referrals for your records, but no credit is granted and the order carries a note explaining why. Turn the setting off under Settings > Share & Earn to reward every purchase.

= Where does a customer see their store credit? =

In **My Account → Store credit**, which lists the available balance, anything still clearing, the expiry date and the full history. The balance also appears as a notice at the top of every My Account page, as a row at the cart and checkout (when spending is enabled), and anywhere you place the `[wsam_store_credit]` shortcode. If your theme replaces the WooCommerce account menu with its own hardcoded list, the tab may not show — the direct URL `/my-account/store-credit/` still works, and the shortcode can be placed on any page.

= How do sharers get paid? =

In store credit. When a referred order is completed the reward is added to the sharer's balance, becomes spendable after the clearing period, and comes off the total at their next checkout. Sharers never appear in payout batches, so there is no cash to send. You can switch them back to cash commission under Settings > Share & Earn > "Reward sharers with".

= How does Share & Earn differ from normal affiliates? =

It is the same engine with a different front door. Sharers are ordinary affiliate records created automatically for logged-in customers, grouped under "Customer Sharers" so you can give them a lower rate, review them, or move them into another tier at any time. Their referrals and payouts appear on the normal screens.

= Can a customer earn commission on their own order? =

Not through the obvious routes. Sharing to their own email address is rejected, and the self-referral check blocks commission when the order is placed on their own account, or with a billing email matching their account or payout address (unless you enable "Allow self-referrals"). An order placed from a completely different account and email cannot be detected automatically, so keep referral auto-approval off and review flagged referrals.

= Is customer IP data stored? =

Only a salted hash of the IP is stored (configurable), never the raw IP.

== Changelog ==

= 1.24.2 =
* Affiliate portal tables now read cleanly on phones. Below 782px wide, each row of Products Assigned, Your Links, Top Performing Links, Referrals, Payout History and the Share & Earn tables becomes a labelled card, so columns are no longer squeezed to one letter per line. Links show the full-width link with its Copy button, a Select all tick box sits above the cards, and Bulk actions stay on one line. Desktop layout is unchanged, apart from table headings and words no longer breaking mid-word on themes that force it.

= 1.24.1 =
* Commission lists and totals now include only Processing and Completed orders (failed, cancelled, refunded and unpaid orders are never listed). The Status column shows the WooCommerce order status.

= 1.24.0 =
* Fixed: the affiliate's **Referrals** and **Payout History** tables now have **Previous / Next** buttons (20 rows per page). Before, the dashboard showed only the latest 20 and the reports shortcode the latest 100, with no way to see older records. No data was lost or changed.

= 1.23.0 =
* Changed: **commission is now rounded once, on the order's total**, instead of on each item. Each item's commission is worked out to full precision and the order total is rounded to the shop's decimals (sen). Orders with several items now match the order's commissionable total x the rate. Referrals already recorded are not changed.

= 1.22.0 =
* New: the commission CSV (Referrals and Reports → Export Commission CSV) has a **Campaign** column and a **Commission Rate** column for every order row, so you can see which tier campaign and which rate each commission was paid at. Both are saved when the order is attributed. Older referrals, and upline bonus rows, leave them blank.
* New: the commission CSV has a **Total Sales (incl. shipping)** column (order sub-total plus shipping).

= 1.21.0 =
* New: **campaign dates on affiliate tiers**. On Affiliates → Tiers, each tier has a "Campaign dates" table. Add rows with a start date, an end date, the affiliate commission and the customer discount for that period (for example 1-15 Dec: 15% commission and 10% customer discount). While a campaign is running, affiliates in the tier earn its commission and the customers they refer get its discount instead of the tier's normal rates. Leave a rate empty to keep the tier's normal value; enter 0 for none. Outside every campaign the normal rates apply. If two campaigns overlap, the one that starts later is used.
* The commission is fixed when the order is placed, so orders already recorded are not changed. The Tiers table and the Affiliates list show the campaign that is active now.

= 1.20.0 =
* New: the **Export CSV** button on the Affiliates page now includes each affiliate's bank details (Bank Name, Bank Account Name, Bank Account Number). Account numbers are written so Excel keeps leading zeros.
* New: the Reports page has an **Affiliate** filter. It limits the cards, the affiliate table and the link table to one affiliate, and "Export Commission CSV" then exports only that affiliate. No bank details are added to this export.
* Changed: a tier's excluded products and categories now only affect the **customer discount**. Affiliates earn commission on all products in the order (shipping and free tier gifts are still not commissionable). Referrals already recorded are not changed.
* Removed: the 1.18.0 / 1.19.0 test builds (tick-box bulk export, bank-details block in the commission CSV) are not part of this version.

= 1.17.0 =
* New: the Reports page has a **Total Sales** card: the order amount (without shipping) of all referred orders in the chosen dates, not counting cancelled or refunded ones.
* New: the Commission CSV export has a **Remark** column. It says that commission excludes shipping (with the shipping amount) and, when an order has products that earn no commission (free gifts, products or categories excluded on the affiliate's tier, items outside the affiliate's product/category link), lists them so the admin can see why the commission is lower than the order total. The list is saved when the order is attributed; older referrals use the affiliate's current settings.

= 1.16.0 =
* New: the order list inside each affiliate on the Reports page now has a Commission column, showing the commission earned on each order.

= 1.15.0 =
* Change: a commission is now approved only when the order is marked **Completed**. Orders that are still Processing (or on hold) keep a pending commission, so they no longer count in the Reports earnings or become payable early. When the order is later set to Completed, the commission is approved automatically.
* Change: the affiliate is emailed only when the order is Completed ("Commission earned"). The "You earned a new referral" email that went out at checkout has been removed, and no email is sent if an admin approves a commission on an order that is not Completed yet.
* Change: the "Auto-approve referrals" setting is removed (it approved commissions at checkout, before the order was completed). Settings now explain the Completed-only rule.
* One-time clean-up: commissions that were already approved while their order was still Processing go back to Pending and are approved again when the order is Completed. Paid commissions and commissions already in a payout batch are not touched.

= 1.14.0 =
* New: Reports, Referrals, the affiliate portal and the commission CSV now show the order amount without shipping ("Order Sub-total (excl. shipping)") and the Shipping cost in separate columns, so affiliates can see commission never includes shipping.
* New: every order in the Reports page is a link that opens the order, so you can check it straight from the report. The Reports page also lists each order with its own sub-total and shipping, plus per-affiliate totals.
* New: the Affiliate column on the WooCommerce Orders list now shows the affiliate's name and email (with the affiliate code and commission).
* Fix: the order link on the Referrals page now also works on sites using WooCommerce high-performance order storage.

= 1.13.0 =
* New: "Reward sharers with" has a YITH Points and Rewards option. Share & Earn points (worked out from your product, category and store-wide rules) are added to the customer's YITH points balance once the hold period ends, so they combine with the points earned from purchases. Customers spend the one combined balance with YITH's redeem box at checkout.
* With the YITH option, Share & Earn no longer shows points to customers (My Account Store Credit page and menu item, Share & Earn portal balance and history, balance widget, "credit earned" email). Admins still see everything under Store Credit.
* Balances customers already had in Smart Affiliate Manager are moved to YITH too. Refunded or cancelled referrals take the points back from YITH.
* Needs YITH WooCommerce Points and Rewards active. While it is inactive, rewards stay on this plugin's own balance and move over later.
* The Smart Loyalty points option stays available for when Smart Loyalty is switched on.

= 1.12.0 =
* New: A tier can now give more than one free gift. On Affiliates > Tiers > Edit, use "Add another gift" to add as many gift products as you like, each with its own quantity. All of them are added free when the cart reaches the tier's minimum spend. Existing single gifts keep working unchanged.

= 1.11.0 =
* New: "Reward sharers with" has a Smart Loyalty points option. Share & Earn points (worked out from your product, category and store-wide rules) are added to the customer's Smart Loyalty balance, e.g. Z-Coins, once the hold period ends, and are spent through Smart Loyalty at checkout. Smart Loyalty's points value, name and expiry are used.
* Balances customers already had in Smart Affiliate Manager are moved to Smart Loyalty too, so each customer has one points balance. The Store Credit screen shows what was moved.
* Refunded or cancelled referrals take the points back from the Smart Loyalty balance.
* Needs Smart Loyalty 1.0.1 or later. While Smart Loyalty is inactive, rewards stay on this plugin's own balance and move over later.

= 1.10.0 =
* New: Each affiliate tier can exclude products and product categories (Affiliates > Tiers > Edit). Excluded items earn no commission for affiliates in that tier and do not get the tier customer discount. Excluding a category also covers its sub-categories. Other tiers are not affected.

= 1.9.2 =
* New: The Affiliates CSV export now includes a "Tier" column (beside Status) and a "Phone" column (beside Affiliate Name).

= 1.9.1 =
* New: The Affiliates CSV export now includes an "Affiliate Name" column, placed beside the "Payment Email" column.

= 1.9.0 =
* New: Share & Earn can reward sharers in points. Admin sets the points value (e.g. 100 points = RM1) and a points rule store-wide, per product category, or per single product. Each rule is fixed points per item sold, a % of the item price as points, or no points. Priority: product > category > store-wide.
* Points sit on the store-credit ledger, so hold, expiry, refunds and checkout redemption work as before; customers see balances as points.

= 1.8.15 =
**Affiliates**
* New: "View details" button on the Affiliates list (also a "View" link and a clickable code) opens a read-only details page showing the affiliate's name, login email, mobile number, website, payment email, bank details, referral link, tier, commission, earnings, referral and link counts, and notes — with Approve / Reject / Suspend / Edit buttons on the same page.
* New: Payment email is now a compulsory field on the affiliate sign-up form (pre-filled with the login email for logged-in users). It is also required on the affiliate portal's "Save Details" form and on the admin Edit Affiliate screen.
* Fix: New affiliates were saved with Status "0" instead of "Pending" (and with a broken payment email), so they showed "0" on the Affiliates list and did not appear under the Pending filter. Existing affected records are repaired automatically on update: status "0" becomes Pending (please review and approve them) and a broken payment email is reset to the affiliate's login email.
* Dev: New action `wsam_affiliate_view_after` on the affiliate details screen.

= 1.8.14 =
**Upline Commission moved to an add-on**
* Change: The "Upline commission (%)" setting (shown as "Coming Soon" under Settings → Commission) has been removed from the main plugin. The feature now lives in a separate add-on plugin, "Smart Affiliate Manager – Upline Commission". Install and activate the add-on to use it; without it, nothing about uplines appears anywhere.
* Existing upline links and upline commission records are kept in the database and are picked up again by the add-on.
* Dev: New hooks for add-ons — `wsam_referral_recorded`, `wsam_affiliate_registered`, `wsam_settings_commission_rows`, `wsam_affiliate_edit_rows`, `wsam_affiliate_edit_notices`, `wsam_admin_affiliate_saved`, `wsam_admin_affiliate_saved_redirect_args`, `wsam_portal_dashboard_after_stats`, `wsam_bonus_referral_sources`, `wsam_referral_commission_note`. `WSAM_Tracking::is_self_referral()` is now public.

= 1.8.13 =
**Settings**
* Change: The Settings page is now split into tabs — General, Links, Discounts, Commission, Share & Earn, Store Credit, Payouts, Emails, Privacy & Fraud — instead of one long page. One Save button saves every tab; after saving you stay on the tab you were on.
* Links from the Share & Earn and Store Credit screens (and "Send me a test" emails) open the matching settings tab.

**Upline Commission**
* Change: The one-level upline commission (added in 1.8.12) is switched off for now and shown as "Coming Soon" under Settings → Commission. No upline commission is created, affiliates are not linked to an upline at sign-up, and the upline fields / My Team section are hidden until it is released.

= 1.8.12 =
**Upline Commission (1 level)**
* New: Settings → Commission → "Upline commission (%)". When an affiliate earns commission on an order, the affiliate who introduced them (their upline) earns this % of the same order amount. Only the direct upline is paid. 0 = off (default).
* New: Affiliates who sign up through another affiliate's referral link are automatically linked to that affiliate as their upline.
* New: "Upline (introducer)" field and a Downlines list on the affiliate edit screen — set by affiliate code, custom slug or ID.
* New: "My Team" section on the affiliate portal overview (team members, team commission earned); team commissions are labelled in the portal reports, admin Referrals list and the order's affiliate box.
* Upline commissions follow the order exactly like normal commissions: approved on completion, rejected on refund/cancel, included in payouts and store credit. Not created if the upline is not approved or bought the order themselves (unless self-referrals are allowed).
* DB: adds an upline_id column to the affiliates table (automatic on update).

= 1.8.11 =
**Affiliate Registration**
* Change: Mobile number is now a required field on the affiliate sign-up form, checked in the browser and on the server (8–15 digits; spaces, dashes and + allowed). The entered number is kept if the form is returned with an error.

= 1.8.10 =
**Affiliate Tiers**
* Fix: Tier customer discounts now apply to WooCommerce Product Bundles. Items inside a bundle get the tier discount on top of the bundle price (e.g. RM58.00 bundle → RM55.10 at 5%). Previously they were skipped because the bundle price was already lower than the tier price, and Product Bundles' own price filters would override a plain price change. The discount is now applied in a price filter that runs after Product Bundles (priority 100), so it never compounds.
* New: Tier customer discounts respect the Excluded product IDs / Excluded category IDs in Settings → Discounts.
* New: Filter `wsam_tier_discount_eligible` to opt individual cart items out of the tier discount.

= 1.8.9 =
**Affiliate Coupons**
* New: Set coupon expiry inside the plugin (Affiliate Coupons page) — never, X days after the coupon is created, or a fixed end date. Coupons stay valid until 23:59 on the last day.
* New: Minimum spend, usage limit per coupon and usage limit per customer for affiliate coupons.
* New: "Apply to existing coupons" button pushes the saved expiry and restriction settings to all coupons already assigned to affiliates (discount amount and codes are not changed; store-credit coupons are skipped).
* New: Store-credit payout coupons (SC-...) can expire X days after the payout (blank = never, the previous behaviour). Applies to new payouts.
* New: The Coupons list now shows each coupon's expiry date (with an "expired" flag), minimum spend and usage (used / limit).

= 1.8.8 =
**Registration**
* Changed: Website / Social media link, Bank name, Bank account name and Bank account number are now compulsory on the affiliate registration form (checked in the browser and on the server).
* Improved: The website field accepts links without https:// (e.g. instagram.com/yourname); https:// is added automatically.
* Improved: Bank account number must be numbers only (spaces and dashes allowed).
* Improved: If a submission is rejected, the website and bank fields keep what was typed.

**Dashboard**
* Improved: Top Affiliates card now shows each affiliate's name and email (with the affiliate code underneath) instead of the code only.

= 1.8.7 =
**Referrals**
* New: Customer column on the Referrals page showing the order's customer name (replaces the Source column; source is still recorded and shown on the order screen and in exports).
* New: Order Amount column on the Referrals page, before Commission.
* New: Referrals CSV export (Referrals page and Reports page) now includes Customer Name and Billing Phone, read live from the WooCommerce order (HPOS compatible).
* Improved: Commission and Order Total in the referrals export now use 2 decimal places (e.g. 15.03 instead of 15.0300).

**Reports**
* New: Affiliate Performance table has a "Customers (Name / Phone)" column. Click "N customers (N orders)" to expand; repeat buyers are grouped by phone number with their order count. Based on approved + paid referrals, matching the earnings column.

**Payouts**
* New: Filter payouts by date (From / To) and status, with a "Clear filters" link.
* New: Tick boxes on each payout with bulk actions "Export selected to Excel" and "Mark as Paid".
* New: "Export Excel" button (.xlsx) exports all payouts matching the current filters — bold frozen header, column filters, amounts as numbers, bank account numbers kept as text.
* New: Payout exports (Excel and CSV) now include affiliate code and bank details (bank name, account name, account number). Amount uses 2 decimal places.
* Improved: "Generate Payout Batch" affiliate dropdown shows the affiliate's email next to the code.
* Fixed: Payouts list pagination now shows the correct total number of items.

**Security**
* Customer-entered names in CSV exports are protected against spreadsheet formula injection.

= 1.8.6 =
* **New setting: "Allow affiliates to get the customer discount on their own link or coupon"** (Settings → Privacy & Fraud). When unticked, an affiliate shopping through their own link — or applying their own affiliate coupon — pays the normal price: link discounts, discount rules, tier discounts, affiliate-product prices and tier gifts are not applied. Recognised by the logged-in account, or by a billing email matching the affiliate's account or payout email (a guest who enters that email at checkout is stopped once and shown the corrected total). Ticked by default, so existing stores behave exactly as before. Commission for self-referrals is still controlled by "Allow self-referrals".

= 1.8.5 =
* **Resend Approval Email.** Admins can manually resend the "application approved" email to approved affiliates — from the row link on the Affiliates list, the "Resend Approval Email" bulk action (for several affiliates at once), or the button on the Edit Affiliate screen. A notice confirms whether it was sent. Useful for affiliates approved before the 1.8.2 email fix. The resend works even if affiliate notification emails are switched off in Settings.

= 1.8.4 =
* **Fix:** clicking **Manage** on the Affiliate Products page now opens that affiliate's current assignments and the Add form straight away, with a "Managing:" box showing the affiliate's name, email and code and a link back to the full list. Previously the assignments were shown below the full affiliates list, out of view.

= 1.8.3 =
* **Affiliate name and email in admin lists.** The Referrals, Links, Clicks, Payouts, Coupons and Reports screens now show each affiliate's name and email (with their code underneath) instead of the code alone. The Reports "Link Performance" table gains an Affiliate column.
* **Commission column on Affiliates list** now only shows a rate once the affiliate is approved and assigned to a tier, with the tier name underneath. Pending or untiered affiliates show a dash.

= 1.8.2 =
* **Fix:** approving or rejecting an affiliate from the Edit Affiliate screen now sends the "application approved / not approved" email to the affiliate (and creates their auto-coupon when that feature is on). Previously only the Approve/Reject links on the Affiliates list did this.

= 1.8.1 =
* **Faster Affiliates page on large stores.** The "Add / Convert Affiliate" user picker no longer loads every WordPress user (which could time out on stores with tens of thousands of users). It now shows the 100 newest users; type a name or email and press Enter to search all users (up to 100 matches shown).

= 1.8.0 =
* **Free gift per tier.** Each affiliate tier can now give a free gift product (with a quantity and an optional minimum spend) to customers referred by an affiliate in that tier. The gift is added to the cart automatically at no charge, cannot be removed by the customer, and reduces the product's stock like any other order item. If there is not enough stock the gift is skipped and the customer sees a notice. Gift items do not earn commission.
* **Fix:** saving the Share & Earn settings no longer clears the customer discount (or free gift) set on the Customer Sharers tier.

= 1.7.9 =
* **Tier commission now applies.** An affiliate assigned to a tier is paid the tier's commission rate instead of the rate stored on their own record (which was always the global default, so tiers were never used). Affiliates not in a tier keep their own rate. Link, product and category rates still take priority.

= 1.7.8 =
* **Easier tier assignment.** The "Assign affiliates to tiers" table now shows each affiliate's name and email, with the affiliate code in its own column.

= 1.7.7 =
* **Order amount on the affiliate's Reports tab.** "Your Referrals" now shows an "Order Amount" column before "Commission".
* **Removed the "Payment email (PayPal)" field** from the affiliate's Profile tab. Any payment email already on file is kept and can still be edited by an admin on the affiliate edit screen.

= 1.7.6 =
* **CSV exports show who the affiliate is.** The Referrals, Payouts, Links and Clicks exports now have "Affiliate Name" and "Affiliate Email" columns in place of the numeric "Affiliate ID".

= 1.7.5 =
* **Choose your own password at sign-up.** The affiliate registration form now asks new applicants for a password (and confirmation). The account is created with that password and the applicant is logged in straight away — no more "set your password" email.
* **Existing accounts must log in first.** If the email already belongs to an account, the form asks the visitor to log in before applying, instead of attaching the application to that account unverified. A "Log in first" link is shown above the form.
* Logged-in customers applying see their name and email pre-filled and are not asked for a password.

= 1.7.4 =
* **Clearer user picker on Affiliates > Add / Convert Affiliate.** Each user is now listed as "Name — email" (first + last name, falling back to display name), sorted by name, instead of by username only.
* Added a type-to-filter box above the list to find a user by name or email quickly.
* Users who are already affiliates are shown but greyed out, so they can't be added twice.

= 1.7.3 =
* **Tier customer discount.** Each affiliate tier can now give referred customers an automatic discount (percentage or fixed amount per unit) on every product in the cart. Customers who arrive through the link or referral code of an affiliate in that tier see the lower price automatically — no coupon needed.
* When an item also qualifies for an affiliate link discount or an admin Discount Rule, the customer gets whichever price is lowest; discounts never stack.
* Cart items show a "Tier discount" note, and order line items record `_wsam_tier_discount` for reference.
* Existing tiers can now be edited from the Affiliate Tiers screen (previously they could only be added or deleted).

= 1.7.2 =
* **Editable email templates.** Every notification (new referral, commission approved, payout sent, store credit earned, affiliate approved/rejected, link approved/rejected, new affiliate to admin) now has its own on/off switch, subject and message under Settings > Emails, with {placeholders} such as {name}, {amount}, {balance}, {store_name} and {expiry_notice}. Blank fields use the default wording. Each template has a "Send me a test" button.
* **Sender name and address.** New "From" name / address settings. When blank, WooCommerce's "From" settings are used, then the store name — emails no longer arrive from "WordPress".
* **Fixed garbled subject lines** such as "You earned &#82;&#77;6.40 in credit at Zoey&#039;s…". Subjects are now plain text, so currency symbols and apostrophes display correctly.
* **One email per sale for Share & Earn sharers.** Sharers paid in store credit no longer also receive the cash-affiliate "You earned a new referral" and "A commission was approved… eligible for payout" emails; they get the single "Store credit earned" email.
* Share & Earn auto-enrolments no longer send the admin a "new affiliate awaiting review" email for every customer who starts sharing.
* **"Reward new customers only" is now off by default.** In 1.7.0 it defaulted to on, which silently switched it on for stores upgrading from 1.6.x — repeat buyers' orders then earned sharers nothing. If you saved the Settings screen while on 1.7.0 your choice is kept; review it under Settings > Share & Earn.
* **Registered affiliates using Share & Earn.** Their share box now explains that they earn their normal cash commission (not store credit), and a new "Paid in store credit" option on the affiliate edit screen lets you switch an individual affiliate to store credit.
* Developers: new `wsam_email_templates` and `wsam_email_subject` filters; `wsam_email_body` now also receives the template id. Other modules send mail via `WSAM_Email::send_template()`.

= 1.7.0 =
* **No more waiting period.** Store credit is spendable the moment the referred order is completed — the clearing period now defaults to 0 days. The "Hold new rewards for" setting remains if you ever want a window in which a refund can claw a reward back before it is spent.
* **Rewards are limited to first-time customers** (new setting, on by default). A buyer counts as returning if they have any earlier order in a paid state under the same account or the same billing email, so checking out as a guest does not reset it. Repeat purchases still record a referral — marked rejected, with the reason noted on the order — and the share box and portal tell sharers about the rule up front.
* Lifetime and recurring commissions are exempt from the first-purchase rule, since those programmes exist precisely to pay on repeat business.
* Includes everything from 1.6.2 (automatic application of credit at the cart, which is what makes credit spendable on a block-based checkout).
* Note for stores upgrading from 1.6.x: the hold period is stored in your database, so if you saved the settings screen previously you will still have the old 7-day hold. Set "Hold new rewards for" to 0 under Settings > Store Credit. The Store Credit screen shows a reminder while a hold is in force.

= 1.6.2 =
* **Store credit is now applied automatically at the cart** (new setting, on by default). This is the only approach that works on the block-based cart and checkout, which do not fire the hooks the old "Apply to this order" button rendered on — on those stores credit previously could not be spent at all.
* Customers can still decline: the Apply/Remove control remains on classic templates, and My Account > Store credit now has a standing "Use my credit automatically" preference that is honoured on block checkout too.
* The cart row now shows credit that is still clearing, with the date it becomes available, so a partly-clearing balance no longer looks like a bug.
* Credit is never added to WooCommerce Subscriptions recurring carts, which would otherwise have discounted every renewal order with nothing behind it.
* Credit sitting on an order that was never paid for is released automatically after 24 hours (filterable via `wsam_credit_unpaid_release_hours`) and the discount removed, so an abandoned payment no longer strands a customer's balance.
* A settlement that collides with another request for the same customer is now retried a minute later instead of being skipped.
* The per-cart opt-out is cleared when the cart is emptied, so declining once no longer silently declines for the rest of the session.
* "Remove" is no longer offered on a cart that owes nothing (e.g. fully covered by a coupon), where no credit is applied in the first place.

= 1.6.1 =
* New: **"Store credit" tab in My Account** (`/my-account/store-credit/`) showing the available balance, anything still clearing, the earliest expiry and the full credit history. Registered as a proper WooCommerce account endpoint, so it appears in the account menu and does not depend on theme hooks.
* The tab is hidden for customers with no credit history, and appears automatically for enrolled sharers.
* The My Account dashboard notice now also reports credit that is still clearing — previously a customer who had just earned a reward saw nothing until the hold period ended — and links through to the new tab.
* Balance display (tab, notice and `[wsam_store_credit]`) no longer depends on "Let customers spend credit at checkout" being enabled, so earned credit is always visible.
* Rewrite rules for the new endpoint are flushed automatically once per version; no need to re-save permalinks.

= 1.6.0 =
* **Sharers are now rewarded in store credit, not cash.** A customer sharer's reward is added to a spendable credit balance when the referred order is completed, and they are excluded from cash payout batches entirely. Regular affiliates are untouched and keep their normal commission and payouts.
* New store-credit ledger (`wp_wsam_credits`, DB schema 1.6.0). Every movement is a permanent entry: rewards, returns, manual additions, spending, reversals, expiry and manual deductions. A customer's balance is always the sum of their unspent credit, so the report reconciles exactly.
* Credit is spent at the cart / checkout: "Apply to this order" takes it off the total, capped at the post-discount items subtotal so it can never exceed what is owed or be wasted against a coupon. Credit nearest to expiry is always spent first, and part-use leaves the remainder on the balance.
* Store credit is treated as a payment towards the order, not a discount — item taxes are unaffected (WooCommerce's default tax-splitting for negative fees is suppressed for our fee).
* New clearing period (default 7 days) before a reward becomes spendable, so a refund can still claw it back. Referrals flagged as suspicious are never auto-rewarded — they wait on the Store Credit screen for you to release or reject.
* Rewards are reversed automatically if the order is refunded or cancelled; credit spent on a refunded or cancelled order is returned; a failed payment returns the credit and removes it from the order so it can be retried at full price.
* Expiry (default 365 days) with automatic write-off during the daily cleanup, and an outstanding-liability figure for your accounts.
* New "Store Credit" admin screen: total rewards granted, spent, reversed, expired, manual adjustments, outstanding liability (spendable vs still clearing), a per-customer table, the recent ledger, a CSV export and manual add/deduct.
* Portal: sharers see their credit balance, what is still clearing and their full credit history; bank / PayPal fields are hidden for credit-only sharers. `[wsam_store_credit]` shows a balance anywhere, and the balance also appears on the My Account dashboard.
* A failed payment no longer rejects the referral — a declined card is routinely retried, and the commission is preserved if the order later completes.
* New filters: `wsam_affiliate_payout_eligible`, `wsam_affiliate_paid_in_credit`, `wsam_paid_referral_reversal_handled`.
* Note: the classic cart / checkout templates are supported for applying credit. On a block-based checkout the credit still settles correctly, but the "Apply" control appears on the cart page.
* Note: partial refunds do not adjust credit automatically — review those manually.

= 1.5.0 =
* New: **Share & Earn (customer referrals).** Any logged-in store customer can share a product by WhatsApp, email or a copied link and earn commission when a purchase is made through their link.
* Customers are auto-enrolled as approved affiliates on their first share, placed in a dedicated "Customer Sharers" affiliate group with its own commission rate (default 5%), separate from regular affiliates.
* One reusable tracking link per customer per product, so repeat shares aggregate clicks and conversions.
* Share box on single product pages plus the `[wsam_share_earn]` shortcode; channels (WhatsApp / Email / Copy link) are individually switchable.
* Email sharing is sent by the store with the customer as Reply-To, with a per-customer daily cap and a per-send recipient cap.
* Self-referral stays blocked: a customer cannot email a share to their own address, and the existing self-referral fraud check applies to their orders.
* New "Share & Earn" admin screen: enrolled sharers, shares by channel, most shared products, recent share log, referrals and commission earned.
* New "Shares" tab in the front-end affiliate portal so customers can see their own share history and copy their links.
* Share & Earn is ON by default in this version, at 5% for sharers — switch it off or change the rate under Smart Affiliate > Settings > Share & Earn.
* New filter `wsam_pre_resolve_commission_rate` lets a programme fix its own rate ahead of product/category overrides; the sharer rate now correctly beats per-product and per-category affiliate rates.
* New `wp_wsam_shares` table (DB schema 1.4.0). Referrals, commissions, payouts and reports all flow through the existing pipeline.

= 1.1.0 =
* Added personalized affiliate custom slugs (e.g. ?ref=your-name) with uniqueness and reserved-word validation.
* Added admin control over affiliate link creation: global "Max links per affiliate" plus per-affiliate override.
* Added per-affiliate override for "Can set own slug".
* Added capabilities wsam_create_links and wsam_set_own_slug to the Affiliate role; enforced in portal and REST API.

= 1.0.0 =
* Initial release.
