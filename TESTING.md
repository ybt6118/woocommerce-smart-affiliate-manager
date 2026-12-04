# Testing Guide — WooCommerce Smart Affiliate Manager

## Setup

1. Copy the `woocommerce-smart-affiliate-manager` folder into `wp-content/plugins/`.
2. Activate **WooCommerce** first, then **WooCommerce Smart Affiliate Manager**. On activation the six custom tables (`wp_wsam_affiliates`, `wp_wsam_referrals`, `wp_wsam_clicks`, `wp_wsam_links`, `wp_wsam_payouts`, `wp_wsam_settings`) are created and the `wsam_affiliate` role is registered.
3. Create two pages and add the shortcodes:
   - **Affiliate Signup** → `[wsam_affiliate_registration]`
   - **Affiliate Portal** → `[wsam_affiliate_portal]`
4. Go to **Smart Affiliate → Settings** and confirm the program is enabled. For faster testing you can enable *Auto-approve affiliates*.
5. Create at least two products (Product A, Product B) in different categories (Category X, Category Y).

## Preparing an affiliate

1. Log out (or use another browser) and visit the signup page. Complete registration.
2. As admin, go to **Smart Affiliate → Affiliates**, and **Approve** the affiliate (skip if auto-approve is on).
3. Log in as the affiliate and open the portal. Note the affiliate code and the store referral link.

---

## Case 1 — Store-wide referral link

1. In the portal, the Overview tab shows the store link: `https://site.com/?ref=CODE`.
2. Open that link in a fresh browser session (attribution cookie is set).
3. Add any product to the cart and complete checkout.
4. **Expected:** a referral is created in **Smart Affiliate → Referrals** with a commission based on the whole order; the order's *Affiliate Attribution* meta box shows the affiliate and source = `cookie`.

## Case 2 — Product-specific link, single product

1. In the portal → Links, create a **Specific product** link for **Product A** with a 10% customer discount.
2. Copy the generated link (`.../product/product-a/?ref=CODE&wsam_link=SLUG`) and open it in a fresh session.
3. Add **Product A** to the cart.
4. **Expected in cart/checkout:** Product A shows the *Affiliate Link Discount applied* label and its price is reduced 10%.
5. Complete checkout.
6. **Expected:** commission is calculated only from Product A's discounted line total; the order item carries `_wsam_link_id` / `_wsam_affiliate_id` meta.

## Case 3 — Product-specific link, mixed cart

1. Using the Product A link from Case 2, open it fresh and add **both Product A and Product B**.
2. **Expected in cart:** only Product A is discounted; Product B is full price with no label.
3. Complete checkout.
4. **Expected:** commission is calculated only from Product A. Product B contributes nothing.

## Case 4 — Category-specific link, mixed categories

1. In the portal, create a **Product category** link for **Category X** (optionally with a discount).
2. Open it fresh and add one product from **Category X** and one from **Category Y**.
3. **Expected in cart:** only the Category X product is discounted.
4. Complete checkout.
5. **Expected:** commission applies only to the Category X product(s). If *Include child categories* is enabled in Settings, products in sub-categories of X are also eligible.

## Case 5 — Coupon attribution without a cookie

1. Create a WooCommerce coupon (e.g. `PARTNER10`). Edit it and set **Assign to affiliate (ID)** to the affiliate's ID (visible in the Affiliates list).
2. In a fresh session with **no** referral cookie, add a product, apply the coupon at checkout, and complete the order.
3. **Expected:** the order is attributed to the affiliate with source = `coupon`; a referral is created. Confirm the coupon appears under **Smart Affiliate → Coupons**.
4. To test priority, set **Settings → Attribution rule** and repeat with both a cookie and a coupon present.

## Case 6 — Refund adjusts commission

1. Take any order that generated a referral and change its status to **Refunded** (or Cancelled / Failed).
2. **Expected:** the associated referral status becomes **rejected** in the Referrals list (unless it was already `paid`). Moving an order to **Completed** approves a pending referral (and emails the affiliate); **Processing** keeps it pending.

## Case 7 — Self-referral protection

1. Ensure **Settings → Allow self-referrals** is OFF.
2. Log in as the affiliate's own WordPress user (or use their email as the billing email) and buy through their own link.
3. **Expected:** no commission is awarded and the order gets a note *"Self-referral detected — commission not awarded."*
4. Turn the setting ON and repeat: a referral is now created.

---

## Case 7b — Own-link discount switch (1.8.6)

1. Give the affiliate a link with a 10% customer discount (and/or a discount rule, tier discount, or affiliate coupon).
2. In **Settings → Privacy & Fraud**, untick *Allow affiliates to get the customer discount on their own link or coupon* and save.
3. Logged in as the affiliate, open their own link and add the product. **Expected:** normal price, no discount label, no tier gift; applying their own affiliate coupon shows "You cannot use your own affiliate coupon."
4. Log out, open the link as a guest — the discount shows. At checkout enter the affiliate's email and place the order. **Expected:** the order is stopped once with the "Affiliate discounts cannot be used on your own referral link or coupon" notice and the total refreshes at full price; placing it again succeeds.
5. A different guest email still gets the discount.
6. Tick the setting again — the affiliate gets the discount as before (1.8.5 behaviour).

## Case 8 — Affiliate custom slugs & link limits (roles/permissions)

These settings live under **Smart Affiliate → Settings → Links**, and can be overridden per affiliate on the affiliate edit screen.

**Custom slug (global):**
1. Enable **Allow affiliates to set their own referral slug** and save.
2. In the affiliate portal → **Profile** tab, a *Custom referral slug* field appears. Enter e.g. `jane` and save.
3. **Expected:** the Overview tab now shows the custom slug, and generated links use `?ref=jane` instead of the random code. Visiting `?ref=jane` attributes clicks/orders to that affiliate.
4. Try a slug already used by another affiliate (or a reserved word like `admin`): **Expected** an "unavailable" error and the slug is not changed.

**Custom slug (per-affiliate override):**
1. As admin, edit an affiliate. Set **Can set own slug** to *Disallow* even though the global setting is on.
2. **Expected:** that affiliate no longer sees the slug field in their portal. Set it to *Allow* to force-enable regardless of the global setting. The admin can also type a slug directly on the edit screen.

**Link limits (global):**
1. Set **Max links per affiliate** to e.g. `2` and save.
2. In the portal → **Links**, create two links. On the third attempt **Expected:** creation is blocked with a limit message, and the form is replaced by a notice. The quota line reads "You have created 2 of 2 allowed links."
3. Disable one link → a slot frees up and creation is allowed again.

**Link limits (per-affiliate override):**
1. Edit an affiliate and set **Max links** to `-1` (inherit global), `0` (unlimited), or a specific number to override the global value.
2. **Expected:** the affiliate's portal quota reflects the override. The same limits are enforced on the REST endpoint `POST /wsam/v1/links`.

**Roles / capabilities:**
- The **Affiliate** role (`wsam_affiliate`) carries `wsam_view_portal`, `wsam_create_links`, and `wsam_set_own_slug` for extensibility.
- **Administrators** (network Super Admins on multisite) and **Shop Managers** hold `wsam_manage_affiliates`.
- Link creation and slug editing are governed by **affiliate status + the admin's quota/slug settings** (global and per-affiliate), NOT by a WordPress capability. This means users converted into affiliates from another role (e.g. Customer) are never silently blocked. Only active/pending links count toward the limit, so disabling a link frees a slot. Developers can still override per-affiliate via the `wsam_can_create_link` filter.

## Payouts

1. Approve some referrals (**Smart Affiliate → Referrals → Approve**).
2. Go to **Smart Affiliate → Payouts**, select the affiliate and **Generate** a batch — it sums all approved (unpaid) commissions.
3. Click **Mark as Paid**. The payout flips to `paid` and its referrals become `paid`; the affiliate receives an email (if affiliate emails are enabled).

## CSV export

On the Affiliates, Referrals, Links, Clicks and Payouts screens use **Export CSV**. The Reports screen exports a commission CSV honoring the date range.

## REST API

Authenticated as an approved affiliate (cookie or application password), test:

- `GET /wp-json/wsam/v1/profile`
- `GET /wp-json/wsam/v1/stats`
- `GET /wp-json/wsam/v1/links` and `POST /wp-json/wsam/v1/links`
- `GET /wp-json/wsam/v1/referrals`
- `GET /wp-json/wsam/v1/payouts`

## Uninstall

Enable **Settings → Delete all plugin data on uninstall** if you want tables and options removed when the plugin is deleted; otherwise data is preserved.

## Share & Earn (customer referrals)

Setup: **Smart Affiliate → Settings → Share & Earn** (on by default at 5%). Create a page with `[wsam_affiliate_portal]` so sharers can see their earnings.

1. **Logged-out visitor** — open any product page. The box shows "Log in to share & earn" and links to My Account. No affiliate record is created.
2. **First share (auto-enrolment)** — log in as a plain customer, open a product, click **Get my share link**. A new *approved* affiliate appears under Affiliates, assigned to the **Customer Sharers** group, with commission rate 0 (the group rate applies). A `product` link appears under Links. Browsing other products creates nothing until you click again.
3. **WhatsApp** — click WhatsApp. `wa.me` opens with the pre-filled message containing the link. A `whatsapp` row appears under **Share & Earn → Recent shares**.
4. **Copy link** — click Copy link. The link is copied, feedback shows "Link copied!", and a `copy` row is logged.
5. **Email** — click Email, enter two addresses plus a note, send. Both receive the HTML email (Reply-To is the sharer). One `email` row is logged with `recipients = 2`. Entering your own account or payout email is silently dropped. Exceeding **Max share emails per customer per day** returns a friendly limit message and does *not* consume the allowance.
6. **Commission** — open the shared link in a clean browser (or incognito), buy the product, and set the order to Completed. A referral is created for the sharer at the **Share & Earn rate**, not the global affiliate rate — including on products or categories that carry their own affiliate commission override.
7. **Product scope** — add a second, unshared product to the same order. Only the shared product earns commission (product links are item-scoped).
8. **Self-referral** — buy through your own link while logged in as the sharer. No referral is created and the order gets a "Self-referral detected" note (unless **Allow self-referrals** is on).
9. **Portal** — on the portal page, the **Shares** tab lists the share history with channel badges and a Copy button per link.
10. **Rate change** — change **Sharer commission rate** to 8 and save once. The Customer Sharers group on **Affiliate Tiers** shows 8, and the next referral pays 8%.
11. **Switching off** — untick **Enable Share & Earn**. The box disappears from product pages, the shortcode renders nothing, and the portal Shares tab is hidden. Existing referrals and payouts are untouched.

## Store credit (Share & Earn rewards)

Setup: **Smart Affiliate → Settings → Share & Earn → "Reward sharers with" = Store credit**, then the **Store Credit** section for the clearing period, expiry and label.

0. **Account tab** — log in as a customer with credit and open **My Account**. A "Store credit" item appears in the account menu (above Log out) and `/my-account/store-credit/` shows the balance, anything clearing, the expiry and the full history. If the tab is missing, check whether your theme hardcodes its own account menu; the direct URL should still work.
1. **Grant** — share a product as customer A, buy through the link as customer B, set the order to Completed. **Smart Affiliate → Store Credit** shows a "Reward" entry for A; the order gets a note; A receives an email. The reward shows under "still clearing" until the hold period passes.
2. **No cash** — try to generate a payout batch for A on the Payouts screen. Nothing is created. A's referral is marked paid (settled in credit) and the Reports screens show no payout owing.
3. **Clearing** — before the hold expires, A's portal shows the amount as clearing and the cart shows no credit row. After it passes (or set the hold to 0 and re-test), the balance becomes spendable.
2a. **New customers only** — with the setting on, buy through a sharer's link using an account (or billing email) that has bought here before and complete the order: no credit is granted, the referral is rejected, and the order carries a note saying why. Repeat with a genuinely new email: the reward is granted as normal. Turn the setting off and confirm repeat buyers earn again.
2b. **No waiting period** — with "Hold new rewards for" at 0, the reward is spendable the instant the order is completed: the account page shows nothing "clearing" and the cart offers the credit straight away.
3a. **Auto-apply** — with a balance and **Settings > Store Credit > Apply credit automatically** on, add items to the cart: the credit appears in the totals with no action from the customer, on both classic and block cart/checkout. Untick "Use my credit automatically" on My Account > Store credit and confirm it stops being applied; re-tick and confirm it resumes.
3b. **Unpaid order release** — place a credit-bearing order and abandon it at the payment step so it stays "Pending payment". Run the daily cleanup after the grace window (or filter `wsam_credit_unpaid_release_hours` down): the credit returns to the balance and the discount is removed from the order.
4. **Spend** — as A, add items to the cart and click **Apply to this order**. The total drops by the credit, never below the items subtotal. Place the order: the ledger records a "Spent" entry, the balance drops, and any remainder stays available.
5. **Tax check** — with taxes enabled, confirm the order total falls by exactly the credit applied (not credit + tax) and item taxes are unchanged.
6. **Coupon check** — apply a coupon worth more than the cart, then apply credit. No credit is consumed (nothing is owed) and none is destroyed.
7. **Partial use** — spend part of a balance and confirm the leftover is still there on the next order, oldest-expiring credit going first.
8. **Refund the referred order** — the reward is reversed; if it was already spent, the note records how much could not be reclaimed.
9. **Refund a credit-paid order** — the credit the customer spent is returned to their balance as a "Returned" entry.
10. **Failed payment** — force a gateway failure on a credit-paid order. The credit returns, the credit line is removed from the order, and the order can be paid again at full price with the balance intact. The sharer's reward for that order survives a later successful retry.
11. **Flagged referral** — with a suspicious referral (self-referral-ish signals), confirm no credit is granted and the referral appears under "Waiting for your review" on the Store Credit screen. Release it: the reward is granted. Reject it: nothing is granted.
12. **Expiry** — set the expiry to 1 day, wait, then run the daily cleanup (or trigger `wsam_daily_cleanup`). The lot is written off as "Expired" and the customer's balance drops.
13. **Manual adjustment** — add and deduct credit by hand on the Store Credit screen, including deducting from credit that is still clearing.
14. **Reconciliation** — confirm the report's additions minus deductions equals outstanding plus anything lapsed. A mismatch shows a red warning on the screen.
15. **Export** — download the ledger CSV and check every entry is present with its type, unspent amount, availability and expiry dates.

## Notes on correctness

- Discounts are applied dynamically in `woocommerce_before_calculate_totals` by overriding the price of eligible cart items, so taxes recalculate correctly and no throwaway coupons are created.
- Commission rate priority is: **link → product meta → category term meta → affiliate → tier/group → global default**, with a `wsam_pre_resolve_commission_rate` override ahead of all of them (used by Share & Earn so customer sharers are always paid the sharer rate).
- Only hashed IPs/user-agents are stored for clicks (configurable) — raw IPs are never persisted.
- Share & Earn reuses the whole affiliate pipeline: sharers are ordinary affiliate records, so clicks, referrals, commissions, payouts, CSV exports and the REST API all work for them unchanged.
- Store credit is a lot-based ledger: additions carry an unspent remainder that is drawn down oldest-expiry-first, so a balance is always derivable from the history and never stored as a running total.
- Credit is applied as a negative cart fee with its tax suppressed, i.e. it behaves like a payment towards the order rather than a price reduction.
