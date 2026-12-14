# Mistri Da — Flutter Frontend Readiness & Architecture Plan

*(Deliverables B, C, D, E, and F)*

---

## B. Customer Flutter App — Screen & Workflow Plan

1. **Splash & Bootstrap Screen**
   - *Purpose:* Check stored Sanctum token, fetch `/api/v1/auth/config` & `/api/v1/website/settings` (maintenance check).
   - *States:* Loading spinner, Maintenance screen (`503` / `maintenance_mode: true`), Offline retry.
2. **OTP Login / Registration Screen**
   - *APIs:* `POST /auth/otp/request`, `POST /auth/otp/verify`, `POST /auth/login/customer`, `POST /auth/register/customer`, `POST /auth/devices`.
   - *Fields:* Phone (`+91...`), Channel (`sms|whatsapp`), OTP (`6` digits), Name (register), `device_name`.
   - *States:* Cooldown timer (`429 retry_after_seconds`), invalid OTP (`422`), duplicate account (`409`).
3. **Home Screen**
   - *APIs:* `GET /website/homepage`, `GET /website/banners`, `GET /services/categories`, `GET /services`, `GET /customer/offers`, `GET /notifications/unread-count`.
   - *Actions:* Tap category → Service List; tap banner/offer → Service/Booking; tap notification bell → Notifications.
4. **Services Catalog & Service Detail Screen**
   - *APIs:* `GET /services/categories`, `GET /services?category_id=&search=`, `GET /services/{slug}`.
   - *Actions:* Filter by category, search, view add-ons & FAQs, tap "Book Service".
5. **Eligible Mistri Selection Screen**
   - *APIs:* `GET /customer/services/{serviceId}/eligible-mistris?service_area_id=&scheduled_date=&scheduled_time=`.
   - *UI:* Shows verified Mistris, `avg_rating`, `total_jobs_completed`, and `Premium Recommended` badge when `is_premium_recommended: true`.
   - *Empty State:* "No verified Mistris available for this slot/area" with date/area change CTA.
6. **Booking Checkout & Coupon Screen**
   - *APIs:* `GET /customer/addresses`, `POST /customer/offers/validate-coupon`, `POST /customer/bookings` (multipart with optional photos).
   - *Fields:* Saved address selector (or custom `address_line`), `scheduled_date`, `scheduled_time`, `addon_ids`, `coupon_code`, `problem_description`, up to 5 photos.
7. **Booking List & Booking Detail Screen**
   - *APIs:* `GET /customer/bookings`, `GET /customer/bookings/{id}`, `POST /customer/bookings/{id}/confirm`, `POST /customer/bookings/{id}/cancel`.
   - *Actions:* Track 1-hour Mistri response countdown, confirm accepted booking, cancel with mandatory reason, submit review on `completed`.
8. **Payment Checkout & History Screen**
   - *APIs:* `GET /payments/config`, `GET /customer/bookings/{id}/payment`, `POST /.../payment/cash-instructions`, `POST /.../payment/online`, `POST /customer/payments/{id}/verify`, `GET /customer/payments`.
   - *Flow:* Choose Cash on Service or active Online Gateway (`phonepe|cashfree|razorpay`) → open gateway checkout → verify server-side.
9. **Subscriptions & Premium Benefits Screen**
   - *APIs:* `GET /customer/subscriptions/plans`, `GET /.../current`, `GET /.../benefits`, `GET /.../history`, `POST /.../purchase`, `POST /.../renew`, `POST /.../payments/{id}/verify`, `POST /.../cancel`.
10. **Reviews Screen**
    - *APIs:* `GET /customer/reviews`, `POST /customer/bookings/{id}/review`.
11. **Support Tickets & Chat Screen**
    - *APIs:* `GET /customer/support`, `POST /customer/support`, `GET /customer/support/{id}`, `POST /customer/support/{id}/reply`, `GET /customer/support/attachments/{id}`.
12. **Profile, Saved Addresses & Notifications Screens**
    - *APIs:* `GET|PUT /customer/profile`, `GET|POST|PUT|DELETE|PATCH /customer/addresses*`, `GET /notifications`, `POST /notifications/{id}/read`, `POST /notifications/read-all`.

---

## C. Mistri (Partner) Flutter App — Screen & Workflow Plan

1. **Splash & Bootstrap Screen**
   - *APIs:* `GET /auth/config`, `GET /mistri/profile`, `GET /mistri/kyc`.
   - *Routing:* If `verification_status === 'pending'` or `'rejected'`, route to KYC Onboarding Banner / Status Screen while still allowing profile & availability setup.
2. **OTP Login / Mistri Registration Screen**
   - *APIs:* `POST /auth/otp/request`, `POST /auth/login/mistri`, `POST /auth/register/mistri`, `POST /auth/devices`.
3. **Mistri Dashboard & Job Queue Screen**
   - *APIs:* `GET /mistri/bookings`, `GET /mistri/earnings/summary`, `GET /notifications/unread-count`, `GET /mistri/kyc`.
   - *Priority:* Shows `is_priority_booking` badge on Premium customer requests (ordered first by API).
4. **Booking Request Detail & Lifecycle Screen**
   - *APIs:* `GET /mistri/bookings/{id}`, `POST /.../accept`, `POST /.../reject`, `POST /.../start`, `POST /.../complete`, `GET /.../payment`.
   - *Actions:* Accept or reject (mandatory reason) within 1-hour expiry; start & complete confirmed jobs; view payment status.
5. **KYC Verification & Document Upload Screen**
   - *APIs:* `GET /mistri/kyc`, `POST /mistri/kyc/documents` (multipart `jpg/png/pdf` max 5 MB), `GET /mistri/kyc/documents/{id}` (authorized stream with Bearer token).
   - *States:* `pending`, `verified`, `rejected` (shows `kyc_rejection_reason` and allows resubmission).
6. **Profile, Categories & Skills Screen**
   - *APIs:* `GET|PUT /mistri/profile`, `GET|PUT /mistri/categories-skills`, `GET /services/categories`.
7. **Availability & Service Areas Screen**
   - *APIs:* `GET /mistri/availability`, `POST /mistri/availability/slots`, `DELETE /mistri/availability/slots/{slot}`, `GET|PUT /mistri/service-areas`.
8. **Earnings & Payouts Screen**
   - *APIs:* `GET /mistri/earnings/summary`, `GET /mistri/earnings`, `GET /mistri/payouts`, `POST /mistri/payouts` (`bank_transfer|upi`).
9. **Ratings, Support & Notifications Screens**
   - *APIs:* `GET /mistri/reviews`, `GET /mistri/reviews/summary`, `GET|POST /mistri/support*`, `GET|POST /notifications*`.

---

## D. Flutter Architecture (Two Separate Apps: `mistri_da_customer` & `mistri_da_partner`)

- **Folder Structure (Feature-First Clean Architecture):**
  ```
  lib/
    app/ (router, theme, env)
    core/
      network/ (dio_client, auth_interceptor, api_exception)
      storage/ (secure_token_store)
      widgets/ (loading_view, empty_state, error_banner, status_chip)
    features/
      auth/ (data/, domain/, presentation/)
      bookings/
      payments/
      profile/
      ...
  ```
- **Recommended Stable Packages:**
  - `flutter_riverpod` — predictable compile-safe state management & async caching.
  - `go_router` — declarative deep-linking & auth/KYC route guards.
  - `dio` — HTTP client with `InterceptorsWrapper` for Bearer token injection, 401 auto-logout, and multipart uploads.
  - `flutter_secure_storage` — encrypted Keystore/Keychain storage for Sanctum Bearer tokens.
  - `image_picker` + `file_picker` — booking photos (`jpg/png/webp`) and KYC PDFs/images (`jpg/png/pdf`).
  - `cached_network_image` — public CMS banners/media caching.
  - `firebase_messaging` + `flutter_local_notifications` — FCM device token registration via `/api/v1/auth/devices` (paired with `/api/v1/notifications` in-app polling until FCM server adapter is enabled).
  - `intl` — `Asia/Kolkata` INR (`₹`) and date formatting.
- **Environment Configuration:** Use `--dart-define=API_BASE_URL=https://...` and `--dart-define=ENV=staging|prod` (never bundle secrets in Flutter).

---

## E. Backend Integration Gap Report (No Backend Modified in This Audit)

1. **Public Locations Discovery Endpoint (Important for Address & Mistri Service Area Pickers):**
   - *Gap:* `/api/v1/locations/cities` and `/api/v1/locations/service-areas` currently exist only under `/api/v1/admin/locations/*`. Customer Address creation (`service_area_id`) and Mistri `PUT /mistri/service-areas` (`service_area_ids`) need a public/authenticated read-only list of active Cities & Service Areas (e.g., `GET /api/v1/locations/service-areas`).
2. **Public Skills Discovery Endpoint (Important for Mistri Category/Skill Picker):**
   - *Gap:* `PUT /mistri/categories-skills` accepts `skill_ids`, and `GET /services/categories` returns categories, but there is no public/Mistri endpoint listing all active `Skill` options grouped by `service_category_id` (e.g., `GET /api/v1/services/skills`).
3. **Booking Creation via Saved `address_id` (Convenience Enhancement):**
   - *Gap:* `POST /customer/bookings` currently accepts `address` (array) or `address_line` (string). Flutter can pass `address_line` + `service_area_id` from the selected `CustomerAddress`, or backend can optionally support `address_id` lookup later.
4. **Live Gateway SDK Checkout & Webhook Testing:**
   - *Gap:* PhonePe, Cashfree, and Razorpay integrations are implemented and verified with mocked HTTP/HMAC tests; live sandbox credentials & Flutter SDK handoff (`checkout` payload keys per provider) must be tested in staging.
5. **External Push / SMS / WhatsApp Dispatch:**
   - *Gap:* `in_app` notifications and `/auth/devices` registration are operational, while live FCM/WhatsApp/SMS providers remain configuration-only until credentials are added and tested.

---

## F. Recommended Flutter Development Sequence

1. **Pre-Flight Backend Micro-Task:** Add read-only `GET /api/v1/locations/service-areas` and `GET /api/v1/services/skills` (so Flutter pickers never hardcode IDs).
2. **Shared Core Bootstrap:** Set up `mistri_da_customer` and `mistri_da_partner` projects with `dio`, `flutter_secure_storage`, `go_router`, Mistri Da Navy (`#092D55`) / Orange (`#FF7900`) theme, and `Auth` + `OTP` flow.
3. **Customer App Vertical Slice:** Home/Catalog → Eligible Mistris → Saved Addresses → Booking Creation + Coupon Validation → Payment Checkout (`Cash on Service` + Active Gateway) → Booking Tracking & Reviews → Subscriptions & Support.
4. **Mistri App Vertical Slice:** Profile + KYC Document Upload/Status → Categories/Skills/Areas/Availability → Priority Booking Queue + Accept/Reject/Start/Complete → Earnings & Payout Requests → Support & Notifications.
5. **Staging Integration Testing:** Verify live OTP, live gateway sandbox callbacks/webhooks, and FCM push delivery.
