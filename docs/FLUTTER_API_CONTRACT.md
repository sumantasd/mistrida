# Mistri Da — Flutter API Contract (`v1`)

**Base URL:** `{BASE_URL}/api/v1`  
**Auth Scheme:** `Authorization: Bearer <sanctum_token>` (`Accept: application/json`)  
**Standard Envelope:**
```json
{
  "success": true,
  "message": "Human-readable status message.",
  "data": {}
}
```
**Standard Error Responses:**
- `401 Unauthorized`: `{"message": "Unauthenticated."}` (missing/expired Sanctum token)
- `403 Forbidden`: `{"message": "..."}` (wrong token ability, wrong Spatie role, or cross-user resource ownership violation)
- `404 Not Found`: `{"message": "No query results for model ..."}`
- `422 Unprocessable Entity`: `{"message": "...", "errors": {"field": ["Validation message"]}}`
- `429 Too Many Requests`: Rate limit exceeded

**Standard Laravel Pagination (`data`):**
```json
{
  "current_page": 1,
  "data": [],
  "first_page_url": "...",
  "from": 1,
  "last_page": 1,
  "per_page": 15,
  "to": 10,
  "total": 10
}
```

---

## 1. Authentication (`/api/v1/auth/*`)

| Method | URL | Auth / Role | Request Body / Rules | Success (`200`/`201`) |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/auth/config` | Public | — | Active OTP channels, dev mode flag, app auth config |
| `POST` | `/auth/otp/request` | Public (`throttle:otp-request`) | `phone` (req, E.164/10-digit), `channel` (`sms\|whatsapp`), `purpose` (`register\|login`) | `expires_in_seconds`, `resend_cooldown_seconds` (`429` cooldown, `503` delivery error) |
| `POST` | `/auth/otp/verify` | Public (`throttle:otp-verify`) | `phone`, `channel`, `purpose`, `otp` (req, string) | Verification status (`422` invalid/expired) |
| `POST` | `/auth/register/customer` | Public (`throttle:auth-register`) | `phone`, `otp`, `channel`, `name` (req), `device_name` (req), optional `alternate_phone`, `gender`, `dob` | `201`: `token`, `token_type: Bearer`, `user`, `customer_profile` (`409` duplicate phone) |
| `POST` | `/auth/register/mistri` | Public (`throttle:auth-register`) | `phone`, `otp`, `channel`, `name`, `device_name`, optional `bio`, `experience_years`, `service_area_summary` | `201`: `token`, `token_type: Bearer`, `user`, `mistri_profile` (`verification_status: pending`) |
| `POST` | `/auth/login/customer` | Public (`throttle:auth-login`) | `phone`, `otp`, `channel`, `device_name` | `token`, `token_type`, `user` (ability: `customer`) |
| `POST` | `/auth/login/mistri` | Public (`throttle:auth-login`) | `phone`, `otp`, `channel`, `device_name` | `token`, `token_type`, `user` (ability: `mistri`) |
| `POST` | `/auth/logout` | `auth:sanctum` | — | Revokes current access token |
| `GET` | `/auth/devices` | `auth:sanctum` | — | Registered device list for current user |
| `POST` | `/auth/devices` | `auth:sanctum` (`throttle:device-write`) | `device_token`, `platform` (`android\|ios\|web`), `device_name` | `201` registered device |
| `PATCH` | `/auth/devices/{device}` | `auth:sanctum` (`throttle:device-write`) | `device_token`, `device_name` | Updated device (owner only) |
| `DELETE` | `/auth/devices/{device}` | `auth:sanctum` | — | Removes single device |
| `DELETE` | `/auth/devices` | `auth:sanctum` | — | Removes all devices for user |

---

## 2. Public Website (`/api/v1/website/*`)

| Method | URL | Auth | Notes |
| :--- | :--- | :--- | :--- |
| `GET` | `/website/homepage` | Public | Published & enabled `CmsHomepageSection` items ordered by `display_order` |
| `GET` | `/website/pages/{slug}` | Public | Published `CmsPage` only (`404` on drafts) |
| `GET` | `/website/navigation` | Public | Visible `header` nav items + nested `children` |
| `GET` | `/website/footer` | Public | Description, official contact details, social links, copyright, `quick_links`, `service_links` |
| `GET` | `/website/banners` | Public | Active banners within `starts_at`/`ends_at` window |
| `GET` | `/website/testimonials` | Public | Featured `approved` `Review` records only |
| `GET` | `/website/settings` | Public | `site_name`, `tagline`, `logo_path`, `favicon_path`, `timezone`, `locale`, `maintenance_mode`, `seo` |
| `POST` | `/website/inquiries` | Public (`throttle:5,1`) | `name` (2–120), `email`, `phone?`, `subject` (3–200), `message` (10–3000) → `201` `inquiry_number` |

---

## 3. Services & Categories (`/api/v1/services/*`)

| Method | URL | Auth | Query / Params | Response |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/services/categories` | Public | — | Active `ServiceCategory` list |
| `GET` | `/services` | Public | `category_id?`, `search?`, `per_page?` (1–50) | Paginated active `Service` records |
| `GET` | `/services/{slug}` | Public | `slug` | Active `Service` detail with `category`, `addons`, `faqs` (`404` if inactive/missing) |

---

## 4. Customer Profile (`/api/v1/customer/profile`)
*All `/api/v1/customer/*` endpoints require `auth:sanctum`, `ability:customer`, `role:customer`.*

- `GET /customer/profile` → Returns `{ id, name, phone, email, status, profile: CustomerProfile }`.
- `PUT /customer/profile` → Validates `name` (`required|min:2|max:120`), `email` (`nullable|email|unique:users,email,{self}`), `alternate_phone` (`nullable|max:30`), `gender` (`nullable|in:male,female,other,prefer_not_to_say`), `dob` (`nullable|date|before:today`).

---

## 5. Customer Addresses (`/api/v1/customer/addresses*`)
- `GET /customer/addresses` → Own saved addresses ordered `is_default DESC, id DESC` (with `serviceArea`).
- `POST /customer/addresses` → `label` (`required|max:60`), `recipient_name?`, `phone?`, `address_line` (`required|min:5|max:500`), `landmark?`, `city?`, `state?`, `pincode?`, `service_area_id?` (`exists:service_areas,id`), `is_default?` (`bool`; first address auto-defaults). Returns `201`.
- `PUT /customer/addresses/{addressId}` → Same rules; `403` if not owner.
- `DELETE /customer/addresses/{addressId}` → Deletes address; promotes latest remaining address to default if deleted was default (`403` if not owner).
- `PATCH /customer/addresses/{addressId}/default` → Sets `is_default = true` atomically (`403` if not owner).

---

## 6. Customer Bookings (`/api/v1/customer/*`)
- `GET /customer/services/{serviceId}/eligible-mistris` → Query: `service_area_id?`, `scheduled_date?`, `scheduled_time?`. Returns verified active Mistris; Premium customers with `priority_access` receive top-rated sorting + `is_premium_recommended`.
- `GET /customer/bookings` → Paginated own bookings (`15/page`) with `service`, `mistri`.
- `POST /customer/bookings` (JSON or `multipart/form-data`):
  - `service_id` (`required|exists:services,id`), `mistri_id` (`required|exists:users,id`), `service_area_id?`, `scheduled_date` (`required|date`), `scheduled_time` (`required|string`), `address` (`nullable|array`) OR `address_line` (`required_without:address|max:500`), `problem_description` (`required|min:5|max:2000`), `addon_ids?` (`array`), `coupon_code?` (`nullable|max:50`), `attachments?` (`array|max:5`, each `jpg,jpeg,png,webp` max `3 MB`).
  - Returns `201` with `Booking` (`is_priority_booking`, coupon snapshots, `estimated_total_snapshot`).
- `GET /customer/bookings/{bookingId}` → Full booking details (`addons`, `attachments`, `statusHistories`); `403` if not owner.
- `POST /customer/bookings/{bookingId}/confirm` → Confirms Mistri-accepted booking (`200`).
- `POST /customer/bookings/{bookingId}/cancel` → `reason` (`required|min:3|max:500`); releases applied coupon redemption if any.

---

## 7. Payments (`/api/v1/payments/*`, `/api/v1/customer/*`, `/api/v1/webhooks/*`)
- `GET /payments/config` (Public) → `{ currency, cash_on_service_enabled, online_payment_enabled, active_online_gateway, active_environment, available_methods }`.
- `GET /customer/payments` → Paginated own `Payment` records.
- `GET /customer/bookings/{bookingId}/payment` → Booking payment + `transactions` + `refunds` + `finance_options`.
- `POST /customer/bookings/{bookingId}/payment/cash-instructions` → Creates/reuses Cash on Service payment record.
- `POST /customer/bookings/{bookingId}/payment/online` → Initiates order on active online gateway (`phonepe|cashfree|razorpay`); returns `{ payment, checkout }`.
- `POST /customer/payments/{paymentId}/verify` → Server-side gateway callback signature verification (`422` on invalid signature).
- `GET /customer/payments/{paymentId}/status` → Reconciles live status from original provider.
- `POST /webhooks/{providerKey}` (`throttle:60,1`) → Provider-signed webhooks (`phonepe`, `cashfree`, `razorpay`).

---

## 8. Offers & Coupons (`/api/v1/customer/offers*`, `/api/v1/customer/banners`)
- `GET /customer/offers` → Paginated active in-window offers.
- `POST /customer/offers/validate-coupon` → `coupon_code` (`required`), `service_id` (`required|exists:services,id`), `booking_amount` (`required|numeric|min:0`) → `{ code, title, original_amount, discount_amount, final_amount }` (`422` if expired, below min, limit reached, or `is_premium_only` for Free user).
- `GET /customer/offers/redemptions` → Paginated own `OfferRedemption` history.
- `GET /customer/banners` → Active promotional banners.

---

## 9. Reviews (`/api/v1/customer/*`)
- `GET /customer/reviews` → Paginated own submitted reviews.
- `POST /customer/bookings/{bookingId}/review` → Completed bookings only (`1` review per booking): `rating` (`required|integer|1..5`), `comment?` (`max:1000`), `dimensions?` (`array`).

---

## 10. Subscriptions (`/api/v1/customer/subscriptions/*`)
- `GET /customer/subscriptions/plans` → Active subscription plans (`free`, `monthly`, `quarterly`, `yearly`).
- `GET /customer/subscriptions/current` → Current active subscription (auto-assigns Free default if none).
- `GET /customer/subscriptions/benefits` → `{ is_premium, priority_access, exclusive_offers, special_support, booking_priority, starts_at, ends_at }`.
- `GET /customer/subscriptions/history` → Paginated subscription & status history.
- `POST /customer/subscriptions/purchase` → `plan_id` (`required|exists:subscription_plans,id`), `return_url?` (`url`). Returns `201` `{ subscription, payment, checkout }`.
- `POST /customer/subscriptions/renew` → `plan_id?`, `return_url?` → Manual renewal checkout (`201`).
- `POST /customer/subscriptions/payments/{paymentId}/verify` → Verifies online subscription payment & activates Premium idempotently.
- `POST /customer/subscriptions/{subscriptionId}/cancel` → `reason?` → Cancels paid subscription & downgrades to Free (`403` if not owner).

---

## 11. Customer Support (`/api/v1/customer/support/*` & `/api/v1/mistri/support/*`)
- `GET /{customer|mistri}/support` → Paginated own tickets.
- `POST /{customer|mistri}/support` (`multipart/form-data`) → `subject` (`required|max:200`), `description` (`required|min:5`), `category` (`required`), `booking_id?`, `attachments?` (max `5`, `jpg,jpeg,png,pdf`, `3 MB`). Premium customers with `special_support` receive initial `high` priority.
- `GET /{customer|mistri}/support/{ticketId}` → Ticket + public replies (excludes `is_internal = true` admin notes).
- `POST /{customer|mistri}/support/{ticketId}/reply` → `message` (`required`), `attachments?`.
- `GET /{customer|mistri}/support/attachments/{attachmentId}` → Private `local` disk stream (`403` if not ticket owner).

---

## 12. Mistri Profile (`/api/v1/mistri/profile`)
*All `/api/v1/mistri/*` endpoints require `auth:sanctum`, `ability:mistri`, `role:mistri`.*

- `GET /mistri/profile` → Returns `{ id, name, phone, email, status, profile: MistriProfile (with categories, skills, serviceAreas) }`.
- `PUT /mistri/profile` → `name` (`required|min:2|max:120`), `email?` (`unique:users,email,{self}`), `bio?` (`max:1500`), `experience_years?` (`0..60`), `service_area_summary?` (`max:255`), `is_available?` (`bool`).

---

## 13. Mistri KYC (`/api/v1/mistri/kyc*`)
- `GET /mistri/kyc` → `{ verification_status, kyc_submitted_at, verified_at, kyc_rejection_reason, documents }` (`disk` & `file_path` hidden).
- `POST /mistri/kyc/documents` (`multipart/form-data`, `throttle:20,1`) → `document_type` (`nid_front|nid_back|aadhaar|pan|trade_license|certificate|profile_photo`), `document_file` (`required|mimes:jpg,jpeg,png,pdf|max:5120`), `document_number?` (`max:50`, masked automatically). Resets `rejected` status to `pending` on resubmission.
- `GET /mistri/kyc/documents/{documentId}` → Private `local` disk stream (`403` if not document owner).

---

## 14. Mistri Categories & Skills (`/api/v1/mistri/categories-skills`)
- `GET /mistri/categories-skills` → Assigned active categories & skills.
- `PUT /mistri/categories-skills` → `category_ids` (`required|array|min:1`, active `service_categories`), `skill_ids?` (`array`, active `skills` belonging to selected categories).

---

## 15. Mistri Availability (`/api/v1/mistri/availability*`)
- `GET /mistri/availability` → `{ can_accept_jobs, availabilities, unavailable_dates }`.
- `POST /mistri/availability/slots` → `day_of_week` (`0..6`), `start_time`, `end_time`, `is_active?` → `201`.
- `DELETE /mistri/availability/slots/{slot}` → Removes slot (`403`/`404` if not owner).

---

## 16. Mistri Service Areas (`/api/v1/mistri/service-areas`)
- `GET /mistri/service-areas` → Assigned `service_areas` with `city`.
- `PUT /mistri/service-areas` → `service_area_ids` (`required|array|min:1`, active `service_areas`).

---

## 17. Mistri Booking Lifecycle (`/api/v1/mistri/bookings/*`)
- `GET /mistri/bookings` → Query: `status?`. Ordered `is_priority_booking DESC, id DESC`, paginated (`15/page`).
- `GET /mistri/bookings/{bookingId}` → Full booking details (`403` if not assigned Mistri).
- `POST /mistri/bookings/{bookingId}/accept` → Accepts pending request within 1-hour expiry window.
- `POST /mistri/bookings/{bookingId}/reject` → `reason` (`required|min:3|max:500`).
- `POST /mistri/bookings/{bookingId}/start` → Marks confirmed booking `in_progress`.
- `POST /mistri/bookings/{bookingId}/complete` → Marks `in_progress` booking `completed`.
- `GET /mistri/bookings/{bookingId}/payment` → Payment status for assigned booking.

---

## 18. Mistri Earnings & Payouts (`/api/v1/mistri/*`)
- `GET /mistri/earnings/summary` → `{ balance, currency, minimum_payout_amount, payout_schedule_note }`.
- `GET /mistri/earnings` → Paginated `MistriEarning` ledger (`gross_amount`, `commission_amount`, `net_amount`).
- `GET /mistri/payouts` → Paginated `MistriPayout` history (masked account identifiers).
- `POST /mistri/payouts` → `amount` (`required|numeric|min:1`), `payout_method` (`bank_transfer|upi`), `account_identifier` (`required|min:4|max:100`) → `201`.

---

## 19. Notifications (`/api/v1/notifications/*`)
*Requires `auth:sanctum` (Customer or Mistri); strict recipient ownership.*
- `GET /notifications` → Paginated `NotificationDeliveryLog` (`in_app`) for `auth()->id()`.
- `GET /notifications/unread-count` → `{ unread_count }`.
- `POST /notifications/{notificationId}/read` → Marks single notification read (`403`/`404` if not owner).
- `POST /notifications/read-all` → Marks all unread notifications read.
