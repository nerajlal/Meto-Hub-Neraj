# Meta Pixel Integration — Overview, Current Status & TODO

## 1. What is Meta Pixel?
Meta Pixel (also called Facebook Pixel / Dataset) is a piece of JavaScript (`fbevents.js`) provided by Meta that runs on a website. It connects visitor activity on the site to a **Meta Business Manager / Ads Manager** account using a numeric **Pixel / Dataset ID**.

## 2. What Does It Do on a Website?
It tracks visitor actions (events) and reports them to Meta:
* **`PageView`** — A visitor loads a page.
* **`ViewContent`** — A visitor views a specific product (with product ID, price, and currency).
* **`AddToCart`** — A visitor adds an item to their cart.
* **`InitiateCheckout`** — A visitor begins checkout.
* **`Purchase`** — A visitor completes a paid order.

## 3. Why Meta Ads Needs Meta Pixel Installed
Without the Pixel, Meta Ads only knows who **clicked** an ad—not what happened afterward on the website. With Meta Pixel installed:
* **Conversion Tracking & ROAS:** Measure which ads drive product views, add-to-carts, and purchases.
* **Ad Delivery Optimization:** Meta's algorithm learns who converts and optimizes delivery toward similar high-intent users.
* **Retargeting (Custom Audiences):** Build audiences of people who viewed products or added to cart without purchasing.
* **Lookalike Audiences:** Find new potential customers similar to existing visitors or buyers.

## 4. Do the Brand Facebook Page & Instagram Account Need to Be Connected?
* **Inside MetoHub's codebase:** **No.** MetoHub only requires the numeric **Pixel / Dataset ID** (e.g. `123456789012345`). No Facebook/Instagram login, page ID, or API secret is needed in the store admin.
* **Inside Meta Business Manager (to run ads):** **Yes.**
  * A **Facebook Page** (required) and **Instagram account** (recommended) must be linked in **Meta Business Suite / Business Settings** alongside your **Ad Account** and **Dataset/Pixel**.
  * The **Ad Account** must be granted access to the **Dataset/Pixel** under *Business Settings → Data Sources → Datasets* so ads can use the Pixel events.

---

## 5. Current Implementation Status in MetoHub

### What IS Implemented (Storefront Client-Side, Consent-Gated)
* **Database & Model:** `meta_enabled` and `meta_pixel_id` columns on `store_integrations` (`database/migrations/2026_10_16_000002_create_store_integrations.php`).
* **Admin Settings UI & Validation:** Store owners can enable Meta Pixel and save a 5–25 digit Pixel/Dataset ID (`app/Http/Controllers/Admin/IntegrationSettingsController.php`, `resources/views/admin/settings/integrations.blade.php`).
* **Backend Bootstrap:** `app/Services/StorefrontTracking.php` injects `meta_pixel_id` into the page config when `mode !== 'gtm'` and `meta_enabled` is true (excluding `checkout`, `preview` mode, and `GrocerySaaSApp` mobile user-agents).
* **Consent Gating:** `resources/views/storefront/integrations/runtime.blade.php` and `public/js/store-integrations.js` load `https://connect.facebook.net/en_US/fbevents.js` only after the visitor grants **Advertising** consent (`mh-consent-marketing`).
* **Tracked Events:**
  * `PageView` on page load (after consent)
  * `ViewContent` (mapped from `view_item`)
  * `AddToCart` (mapped from `add_to_cart` via `app/Http/Middleware/TrackStorefrontCart.php`)
  * `InitiateCheckout` (mapped from `begin_checkout`)
* **Browser & Feature Tests:** Covered in `tests/browser/store-integrations-runtime.js` and `tests/Feature/StoreIntegrationsTest.php`.

---

## 6. Pending / TODO for Later

- [x] **Enable `Purchase` event for paid (non-COD) orders:** *(Implemented in Phase 1)*
  * `StorefrontTracking::order($order, $tenant, true)` emits `'purchase'` for verified online payments in `OnlinePaymentController`, flashed to the session so it fires reliably on the post-payment redirect page and deduplicates via `eventID` in `public/js/store-integrations.js`. Unpaid COD orders remain `'order_placed'` and are excluded from `Purchase`.
- [x] **Add Meta Conversions API (CAPI / Server-Side Tracking):** *(Implemented in Phase 3)*
  * Added encrypted `meta_capi_token` and `meta_test_event_code` to `StoreIntegration` + admin UI, `App\Services\MetaConversionsApi`, and queued `App\Jobs\SendMetaCapiEvent`, gated on the `mh_mkt_consent=1` cookie.
- [ ] **Wire tracking runtime into `template_2` and `template_3`:**
  * Currently `@include('storefront.integrations.runtime')` is only present in `resources/views/template_1/layouts/app.blade.php`.
  * **TODO:** Add `@include('storefront.integrations.runtime')` and verify `MetoHubTracking` hooks across `template_2` and `template_3` layouts/scripts.
- [x] **Add Meta Pixel to MetoHub SaaS Landing Pages:** *(Implemented in Phase 4)*
  * Added `PLATFORM_META_PIXEL_ID` to `.env.example` / `config/marketing.php` (`analytics.meta_pixel_id`) and `resources/views/landing/partials/meta-pixel.blade.php` across the landing layouts.

---

## 7. Phase-Wise Implementation Plan (Pending Items)

### Phase 1: Enable `Purchase` Conversion for Paid Online Orders
**Goal:** Allow Meta Ads to optimize for real paid purchases (`Purchase` event) while still excluding unpaid COD orders.

1. **Differentiate Paid vs. Unpaid Orders in `StorefrontTracking::order()`**
   * File: `app/Services/StorefrontTracking.php`
   * Add a boolean/status field (e.g., `'paid' => true/false` or distinct event name `'purchase'` vs `'order_placed'`) based on whether the order was paid online (via `OnlinePaymentController`) vs. COD (`OrderController`).
2. **Allow Meta Runtime on Order Confirmation / Checkout Success (without leaking PII)**
   * File: `app/Services/StorefrontTracking.php`
   * Currently `$page !== 'checkout'` blocks `meta` on checkout. Either allow Meta on `checkout` when `OnlinePaymentController` returns the verified payment response, or fire the `Purchase` event on the post-payment redirect page (`v1.home?order_success=1` / `account.orders`) via flash/session payload so `fbq('trackSingle', ..., 'Purchase', ...)` executes reliably before navigation.
3. **Map Paid Orders to `Purchase` in Client Runtime**
   * File: `public/js/store-integrations.js`
   * Map paid order events to Meta `Purchase` with `{content_ids, content_type: 'product', contents, currency, value}` and `{eventID: event.id}` (e.g. `t{tenant}-order-{id}`) for deduplication.
   * Keep unpaid COD orders excluded from `Purchase`.
4. **Tests**
   * Files: `tests/browser/store-integrations-runtime.js`, `tests/Feature/StoreIntegrationsTest.php`
   * Assert that paid online orders emit `Purchase` once (deduplicated by `eventID`) and COD orders still do not emit `Purchase`.

---

### Phase 2: Wire Tracking Runtime into `template_2` and `template_3`
**Goal:** Ensure all storefront themes support Meta Pixel (and GA4/GTM/consent banner), not just `template_1`.

1. **Include Tracking Runtime in Theme Layouts**
   * Files:
     * `resources/views/template_2/layouts/app.blade.php`
     * `resources/views/template_3/layouts/app.blade.php`
   * Add `@include('storefront.integrations.runtime')` before `</body>` (matching `resources/views/template_1/layouts/app.blade.php`).
2. **Verify Product, Cart & Checkout JS Hooks**
   * Check `template_2` and `template_3` product/cart/checkout scripts to confirm `window.MetoHubTracking?.consume(...)` and `window.MetoHubTracking?.beginCheckout()` are invoked on AJAX cart updates and checkout navigation.
3. **Tests**
   * File: `tests/Feature/StoreIntegrationsTest.php`
   * Add feature tests rendering `template_2` and `template_3` storefronts with Meta Pixel enabled to verify `#metohub-tracking-config` and `store-integrations.js` are rendered.

---

### Phase 3: Meta Conversions API (CAPI / Server-Side Tracking)
**Goal:** Recover conversions lost to ad blockers and iOS/Safari privacy restrictions, and deduplicate with browser Pixel events.

1. **Database & Admin Settings**
   * Add `meta_capi_token` (encrypted cast in `App\Models\StoreIntegration`) and optional `meta_test_event_code` via a new migration.
   * Update `app/Http/Controllers/Admin/IntegrationSettingsController.php` and `resources/views/admin/settings/integrations.blade.php` so merchants can optionally paste their Conversions API access token.
2. **Server-Side CAPI Dispatcher Service & Queued Job**
   * Create `App\Services\MetaConversionsApi` and a queued job `App\Jobs\SendMetaCapiEvent` (using Laravel's queue so checkout/cart requests never block on Meta's Graph API).
   * Send POST requests to `https://graph.facebook.com/v21.0/{pixel_id}/events` with:
     * `event_name` (`ViewContent`, `AddToCart`, `InitiateCheckout`, `Purchase`)
     * `event_id` matching the browser Pixel `eventID` (`t{tenant}-order-{id}` / UUID) so Meta deduplicates browser + server events.
     * `event_time`, `action_source: 'website'`, `event_source_url`, and hashed `user_data` (`client_ip_address`, `client_user_agent`, `fbp`/`fbc` cookies if present, and SHA-256 hashed email/phone only for consented paid orders).
3. **Consent Alignment**
   * Only dispatch CAPI events when the visitor has granted marketing consent (e.g., via a signed/first-party consent flag or header sent from `store-integrations.js`).
4. **Tests**
   * Unit/Feature tests with `Http::fake()` verifying payload structure, SHA-256 hashing, `event_id` parity with `StorefrontTracking`, and queue dispatch.

---

### Phase 4: Platform-Level Meta Pixel for MetoHub SaaS Landing Pages
**Goal:** Track merchant signups and ad conversions for MetoHub's own marketing site (`landing/*`).

1. **Config & Environment**
   * Add `META_PIXEL_ID` to `.env.example` and `config/marketing.php`.
2. **Landing Layout Integration**
   * Files: `resources/views/layouts/landing.blade.php`, `resources/views/landing/blogs/layout.blade.php`
   * Add a lightweight consent-gated Pixel partial for the SaaS marketing site tracking `PageView`, `Lead` (contact/demo form), and `CompleteRegistration` (merchant signup).
3. **Tests**
   * Feature test confirming the landing page renders the Pixel config only when `config('marketing.meta_pixel_id')` is set.

