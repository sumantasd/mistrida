# Mistri Da – REST API Architecture (`/api/v1/`)

**Version:** `v1` (`/api/v1/`)  
**Authentication:** Laravel Sanctum (`laravel/sanctum` `v4.5.0` installed; `auth:sanctum` Bearer tokens; `ability` / `abilities` middleware aliases registered)  
**RBAC Middleware:** Spatie Laravel Permission (`spatie/laravel-permission` `v8.5.2` installed; `role`, `permission`, `role_or_permission` aliases registered)  
**Target Consumers:** Future Flutter Android Apps (Customer App & Mistri Partner App)  
**Implementation Status:**  
- **API Foundation (`routes/api.php`, `routes/api/v1/*.php`, `BaseApiController`, JSON exception rendering, `/api/v1/health`):** `IMPLEMENTED`  
- **OTP Request & Verify Endpoints (`POST /api/v1/auth/otp/request`, `POST /api/v1/auth/otp/verify`):** `IMPLEMENTED` (service-backed, rate-limited, informational only)  
- **Customer & Mistri Registration, Login, Logout & Auth Config (`/api/v1/auth/config`, `/register/customer`, `/register/mistri`, `/login/customer`, `/login/mistri`, `/logout`):** `IMPLEMENTED` (atomic server-side OTP consumption, Spatie role isolation, Sanctum Bearer tokens)  
- **Device Management API (`/api/v1/auth/devices*`):** `IMPLEMENTED` (shared `auth:sanctum` endpoints, `UserDevicePolicy`, SHA-256 `fcm_token_hash` upsert, `UserDeviceResource` hiding raw tokens; push notification delivery `NOT IMPLEMENTED`)  
- **Admin Customer, Mistri & KYC API (`/api/v1/admin/customers*`, `/api/v1/admin/mistris*`, `/api/v1/admin/kyc*`):** `IMPLEMENTED` (`auth:sanctum`, `role:super_admin|admin|staff`, Spatie `permission:customers.manage` / `mistris.manage` / `mistris.verify`, private KYC streaming)
- **Mistri Self-Service Operations API (`/api/v1/mistri/categories-skills`, `/availability*`, `/service-areas`):** `IMPLEMENTED` (`auth:sanctum`, `ability:mistri`, `role:mistri`, scoped strictly to authenticated Mistri's own profile)
- **Admin & Public Services Catalog API (`/api/v1/admin/services*`, `/api/v1/services/categories`, `/api/v1/services`, `/api/v1/services/{slug}`):** `IMPLEMENTED` (Admin endpoints permission-protected; public endpoints return only active categories, subcategories, services, add-ons, and FAQs)
- **Booking APIs (`/api/v1/customer/services/{serviceId}/eligible-mistris`, `/api/v1/customer/bookings*`, `/api/v1/mistri/bookings*`, `/api/v1/admin/bookings*`):** `IMPLEMENTED` (Sanctum + exact role/ability isolation, ownership enforcement, server-side pricing snapshots, consent-based Admin reassignment)
- **Remaining Business, Email/Firebase Auth & Account Linking Endpoints below:** `NOT IMPLEMENTED` (`PROPOSED` / `FINALIZED` contract awaiting implementation)

---

## 1. Standard JSON Envelope (`FINALIZED`)

```json
{
  "success": true,
  "message": "Action completed successfully.",
  "data": {},
  "meta": { "current_page": 1, "per_page": 15, "total": 42 }
}
```
Validation/auth errors return standard HTTP status codes (`401`, `403`, `404`, `409`, `422`, `429`) with `success: false`, `message`, and `errors`.

## 2. Endpoint Groups

### 2.1 Authentication & Account Linking (`/api/v1/auth/...`)
- `GET /api/v1/auth/config` *(Public, `IMPLEMENTED`)* — Returns Admin-enabled login methods, `primary_method`, `supported_channels`, `default_channel`, and OTP hints (`length`, `expiry_seconds`, `resend_cooldown_seconds`) with zero secrets.
- `POST /api/v1/auth/otp/request` & `POST /api/v1/auth/otp/verify` *(`IMPLEMENTED`)* — Provider-independent OTP request & verification (`throttle:otp-request` 5/min per IP+phone & 20/hr per IP; `throttle:otp-verify` 10/min per IP+phone & 30/hr per IP). Informational only; does not create accounts or issue tokens.
- `POST /api/v1/auth/register/customer` & `POST /api/v1/auth/register/mistri` *(`IMPLEMENTED`, `throttle:auth-register`)* — Atomically verifies `OtpPurpose::Register` OTP inside `OtpService::verifyAndConsume()`, creates unified `User` + single `CustomerProfile` or pending `MistriProfile` (with bounded `provider_code` collision retry), assigns `customer` or `mistri` role, and issues a Sanctum Bearer token with exact ability (`customer` or `mistri`).
- `POST /api/v1/auth/login/customer` & `POST /api/v1/auth/login/mistri` *(`IMPLEMENTED`, `throttle:auth-login`)* — Atomically verifies `OtpPurpose::Login` OTP for existing active accounts with matching role & profile, and issues a Sanctum Bearer token with exact ability (`customer` or `mistri`).
- `POST /api/v1/auth/logout` *(`IMPLEMENTED`, `auth:sanctum`)* — Revokes only `currentAccessToken()`.
- `POST /api/v1/auth/login`, `POST /api/v1/auth/register`, `POST /api/v1/auth/password/forgot`, `POST /api/v1/auth/password/reset` *(Optional Email + Password, `NOT IMPLEMENTED`)*.
- `POST /api/v1/auth/firebase/login` *(Optional Firebase Phone OTP)* — Verifies Firebase ID token server-side and issues Sanctum token.
- `GET /api/v1/auth/devices`, `POST /api/v1/auth/devices` (`throttle:device-write`), `PATCH /api/v1/auth/devices/{device}` (`throttle:device-write`), `DELETE /api/v1/auth/devices/{device}`, `DELETE /api/v1/auth/devices` *(`IMPLEMENTED`, `auth:sanctum`)* — Shared Customer/Mistri device management via `DeviceService`, `UserDevicePolicy`, and `UserDeviceResource` (`id`, `platform` [`android`/`ios`/`web`], `device_id`, `device_name`, `app_version`, `has_fcm_token`, `last_active_at`, `created_at`; never returns `fcm_token` or `fcm_token_hash`). Protected by `UNIQUE(fcm_token_hash)` and `UNIQUE(user_id, device_id, platform)` (`user_devices_user_device_platform_unique`) with safe idempotent race recovery; cross-user duplicate `fcm_token_hash` returns `409 Conflict`. Push notification delivery is `NOT IMPLEMENTED`.
- `GET|PUT /api/v1/auth/me` *(`NOT IMPLEMENTED`)*.
- `POST /api/v1/auth/link/phone/send|verify` & `POST /api/v1/auth/link/email/send|verify` — Verified contact linking/updates.

### 2.2 Public Discovery & Catalog (`/api/v1/...`)
- `GET /api/v1/home` — Location, featured categories, active offers/banners.
- `GET /api/v1/cities`, `GET /api/v1/service-areas` (`?pincode=`).
- `GET /api/v1/categories`, `GET /api/v1/services`, `GET /api/v1/services/{slug}`, `GET /api/v1/offers`.
- `GET /api/v1/mistris` (`?service_id=&service_area_id=&sort=rating|price|distance|experience`) & `GET /api/v1/mistris/{id}` — Verified Mistris ranked by quality & distance.

### 2.3 Customer Endpoints (`/api/v1/customer/...`, `auth:sanctum`, `ability:customer`, `role:customer`)
- `GET|POST /api/v1/customer/addresses`, `PUT|DELETE /api/v1/customer/addresses/{id}`
- `GET|POST /api/v1/customer/bookings` *(supports photo uploads & selected `mistri_id`)*, `GET /api/v1/customer/bookings/{id}`
- `POST /api/v1/customer/bookings/{id}/cancel`
- `POST /api/v1/customer/bookings/{id}/select-mistri` *(customer-consented selection of another Mistri after rejection/1-hour expiry)*
- `POST /api/v1/customer/bookings/{id}/payments/initiate` *(FUTURE – Inactive in initial release; Cash on Service / direct settlement active)*
- `POST /api/v1/customer/payments/verify` *(FUTURE – Razorpay signature verification)*
- `POST /api/v1/customer/bookings/{id}/review` (`POST /api/v1/customer/bookings/{bookingId}/review`, `GET /api/v1/customer/reviews` — completed bookings only, 1 per booking)
- `GET /api/v1/subscriptions/plans` *(Active/available Premium plans)*
- `GET /api/v1/customer/subscription` & `GET /api/v1/customer/subscription/history` *(Current membership status & renewal history)*
- `POST /api/v1/customer/subscription/checkout` *(FUTURE – Manual renewal via configurable gateway)*

### 2.4 Mistri Partner Endpoints (`/api/v1/mistri/...`, `auth:sanctum`, `ability:mistri`, `role:mistri`)
- `GET|PUT /api/v1/mistri/profile`, `POST /api/v1/mistri/documents`, `PUT /api/v1/mistri/availability`
- `GET /api/v1/mistri/bookings` (pending requests ordered by `priority_level DESC, created_at ASC` & active jobs)
- `POST /api/v1/mistri/bookings/{id}/accept` & `POST /api/v1/mistri/bookings/{id}/reject`
- `PATCH /api/v1/mistri/bookings/{id}/status` (`in_progress`, `completed`)
- `GET /api/v1/mistri/earnings` & `GET /api/v1/mistri/payouts`

### 2.5 Shared & Webhooks (`/api/v1/...`)
- `GET /api/v1/notifications` (`unread-count`, `POST /read-all`, `POST /{notificationId}/read` — Customer & Mistri ownership-scoped `in_app` notifications)
- **Admin Notifications (`role:super_admin|admin|staff` + `permission:notifications.*`):**
  - `GET /api/v1/admin/notifications`, `GET .../templates`, `GET .../settings`, `GET .../{logId}` (`notifications.view`)
  - `POST /api/v1/admin/notifications/send`, `POST .../{logId}/retry` (`notifications.send`)
  - `POST|DELETE /api/v1/admin/notifications/templates*` (`notifications.templates.manage`), `PUT .../settings` (`notifications.settings.manage`)
- `POST /api/v1/enquiries`, `GET|POST /api/v1/support/tickets`, `GET|POST /api/v1/support/tickets/{id}/messages` (`Customer/Mistri`: `/api/v1/{customer,mistri}/support*`; `Admin`: `/api/v1/admin/support*` with `support.{view,manage,assign,escalate}`)
- `POST /api/v1/webhooks/razorpay` (HMAC signature verified, idempotent)

### 2.6 Payments & Finance Endpoints (`IMPLEMENTED` – Phase 2.8)
- **Customer (`ability:customer`):** `GET /api/v1/customer/payments`, `GET /api/v1/customer/bookings/{bookingId}/payment`, `POST /api/v1/customer/bookings/{bookingId}/payment/cash-instructions`
- **Mistri (`ability:mistri`):** `GET /api/v1/mistri/earnings/summary`, `GET /api/v1/mistri/earnings`, `GET /api/v1/mistri/payouts`, `POST /api/v1/mistri/payouts`, `GET /api/v1/mistri/bookings/{bookingId}/payment`
- **Admin (`role:super_admin|admin|staff` + exact `permission:*`):**
  - `GET /api/v1/admin/finance/payments`, `POST /api/v1/admin/finance/payments`, `GET /api/v1/admin/finance/payments/{paymentId}`
  - `POST /api/v1/admin/finance/payments/{paymentId}/confirm-cash`, `POST .../fail`, `POST .../cancel`
  - `GET|POST /api/v1/admin/finance/commissions`, `GET /api/v1/admin/finance/earnings`
  - `GET /api/v1/admin/finance/payouts`, `POST .../review`, `POST .../process`
  - `GET /api/v1/admin/finance/refunds`, `POST /api/v1/admin/finance/payments/{paymentId}/refunds`, `POST .../review`, `POST .../process`
  - `GET /api/v1/admin/finance/reports`, `GET|PUT /api/v1/admin/finance/gateway`, `GET|PUT /api/v1/admin/finance/settings`

### 2.7 Multi-Payment Gateway & Webhook Endpoints (`IMPLEMENTED` – Phase 2.8.1)
- **Public (`GET /api/v1/payments/config`):** Returns safe checkout options (`currency`, `cash_on_service_enabled`, `online_payment_enabled`, `active_online_gateway`, `active_environment`, `available_methods`).
- **Customer (`ability:customer`):** `POST /api/v1/customer/bookings/{bookingId}/payment/online`, `POST /api/v1/customer/payments/{paymentId}/verify`, `GET /api/v1/customer/payments/{paymentId}/status`
- **Webhooks (`throttle:60,1`):**
  - `POST /api/v1/webhooks/phonepe` (PhonePe v2 `Authorization: SHA256(...)` or `x-phonepe-checksum-signature`)
  - `POST /api/v1/webhooks/cashfree` (Cashfree `x-webhook-signature` + `x-webhook-timestamp`)
  - `POST /api/v1/webhooks/razorpay` (Razorpay `X-Razorpay-Signature`)
- **Admin Multi-Gateway (`role:super_admin|admin|staff` + `payments.gateway.*`):**
  - `GET /api/v1/admin/finance/gateways`, `GET /api/v1/admin/finance/gateways/history`, `GET /api/v1/admin/finance/webhooks` (`payments.gateway.view`)
  - `PUT /api/v1/admin/finance/gateways/{providerKey}`, `POST /api/v1/admin/finance/gateways/history/{historyId}/rollback` (`payments.gateway.manage`)
  - `POST /api/v1/admin/finance/gateways/{providerKey}/test` (`payments.gateway.test`)
  - `POST /api/v1/admin/finance/gateways/{providerKey}/activate|deactivate` (`payments.gateway.activate`)
- **Admin Security & Audit (`role:super_admin|admin|staff` + `permission:audit_logs.view`):**
  - `GET /api/v1/admin/audit-logs/activity`, `GET /api/v1/admin/audit-logs/activity/{id}`
  - `GET /api/v1/admin/audit-logs/auth`, `GET /api/v1/admin/audit-logs/auth/{id}`
- **Admin System Settings (`role:super_admin|admin|staff` + `permission:auth.settings.manage`):**
  - `GET /api/v1/admin/settings`, `PUT /api/v1/admin/settings/{general,booking,auth-otp}`, `PUT /api/v1/admin/settings/integrations/{providerKey}`
- **Admin Location Management (`role:super_admin|admin|staff` + `permission:locations.manage`):**
  - `GET|POST /api/v1/admin/locations/cities`, `PUT /api/v1/admin/locations/cities/{cityId}`, `PATCH .../toggle-status`, `DELETE .../cities/{cityId}`
  - `GET|POST /api/v1/admin/locations/service-areas`, `PUT /api/v1/admin/locations/service-areas/{areaId}`, `PATCH .../toggle-status`, `DELETE .../service-areas/{areaId}`
- **Customer Offers & Banners (`ability:customer`):**
  - `GET /api/v1/customer/offers`, `POST /api/v1/customer/offers/validate-coupon`, `GET /api/v1/customer/offers/redemptions`, `GET /api/v1/customer/banners` (plus optional `coupon_code` on `POST /api/v1/customer/bookings`)
- **Admin Offers & Marketing (`role:super_admin|admin|staff` + `permission:offers.{view,manage}|campaigns.manage|banners.manage`):**
  - `GET|POST /api/v1/admin/offers`, `PUT /api/v1/admin/offers/{offerId}`, `PATCH /api/v1/admin/offers/{offerId}/toggle-status`, `GET /api/v1/admin/offers/redemptions`, `GET /api/v1/admin/offers/analytics`
  - `GET|POST /api/v1/admin/offers/campaigns`, `POST /api/v1/admin/offers/campaigns/{campaignId}/dispatch`, `GET|POST /api/v1/admin/offers/banners`
- **Customer Subscriptions (`ability:customer`):**
  - `GET /api/v1/customer/subscriptions/{plans,current,benefits,history}`, `POST /api/v1/customer/subscriptions/{purchase,renew}`, `POST /api/v1/customer/subscriptions/payments/{paymentId}/verify`, `POST /api/v1/customer/subscriptions/{subscriptionId}/cancel`
- **Admin Subscriptions (`role:super_admin|admin|staff` + `permission:subscriptions.*`):**
  - `GET /api/v1/admin/subscriptions/{,plans,plans/{planId},payments,analytics,settings,{subscriptionId}}`, `POST|PUT|PATCH|DELETE /api/v1/admin/subscriptions/plans*`, `POST /api/v1/admin/subscriptions/manual-activate`, `POST /api/v1/admin/subscriptions/{subscriptionId}/manual-deactivate`, `PUT /api/v1/admin/subscriptions/settings`
- **Admin Reports & Analytics (`role:super_admin|admin|staff` + `permission:reports.view` / `reports.export`):**
  - `GET /api/v1/admin/reports/{overview,bookings,revenue,customers,mistris,services,payments,subscriptions,offers,support-reviews}` (`reports.view`)
  - `GET /api/v1/admin/reports/export?type={bookings|revenue|customers|mistris|services|payments|subscriptions|offers|support_reviews}` (`reports.export`, streaming CSV with formula-injection protection)
- **Public Website APIs (`/api/v1/website/*`, published-only, rate-limited inquiries):**
  - `GET /api/v1/website/{homepage,pages/{slug},navigation,footer,banners,testimonials,settings}`, `POST /api/v1/website/inquiries` (`throttle:5,1`)
- **Admin Website CMS (`role:super_admin|admin|staff` + `permission:website.*`):**
  - `GET /api/v1/admin/website/{dashboard,pages,homepage,navigation,inquiries}`, `POST|PUT|DELETE /api/v1/admin/website/pages*`, `POST /api/v1/admin/website/pages/{pageId}/publish`, `PUT /api/v1/admin/website/homepage/{sectionId}`, `POST /api/v1/admin/website/navigation`, `POST|DELETE /api/v1/admin/website/media*`, `PATCH /api/v1/admin/website/{testimonials/{reviewId},inquiries/{inquiryId}}`
