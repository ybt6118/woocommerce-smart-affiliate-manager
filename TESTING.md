# Testing Guide — WooCommerce Smart Affiliate Manager

## Setup

1. Copy the `woocommerce-smart-affiliate-manager` folder into `wp-content/plugins/`.
2. Activate **WooCommerce** first, then **WooCommerce Smart Affiliate Manager**. On activation the six custom tables (`wp_wsam_affiliates`, `wp_wsam_referrals`, `wp_wsam_clicks`, `wp_wsam_links`, `wp_wsam_payouts`, `wp_wsam_settings`) are created and the `wsam_affiliate` role is registered.
3. Create two pages and add the shortcodes:
   - **Affiliate Signup** → `[wsam_affiliate_registration]`
   - **Affiliate Portal** → `[wsam_affiliate_portal]`
4. Go to **Smart Affiliate → Settings** and confirm the program is enabled. For faster testing you can enable *Auto-approve affiliates* and *Auto-approve referrals*.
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
2. **Expected:** the associated referral status becomes **rejected** in the Referrals list (unless it was already `paid`). Moving an order to **Completed/Processing** approves a pending referral.

## Case 7 — Self-referral protection

1. Ensure **Settings → Allow self-referrals** is OFF.
2. Log in as the affiliate's own WordPress user (or use their email as the billing email) and buy through their own link.
3. **Expected:** no commission is awarded and the order gets a note *"Self-referral detected — commission not awarded."*
4. Turn the setting ON and repeat: a referral is now created.

---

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

## Notes on correctness

- Discounts are applied dynamically in `woocommerce_before_calculate_totals` by overriding the price of eligible cart items, so taxes recalculate correctly and no throwaway coupons are created.
- Commission rate priority is: **link → product meta → category term meta → affiliate → global default**.
- Only hashed IPs/user-agents are stored for clicks (configurable) — raw IPs are never persisted.
