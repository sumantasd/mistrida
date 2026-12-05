# Mistri Da – REST API Architecture (`/api/v1/`)

**Version:** `v1` (`/api/v1/`)  
**Authentication:** Laravel Sanctum (`laravel/sanctum` `v4.5.0` installed; `auth:sanctum` Bearer tokens; `ability` / `abilities` middleware aliases registered)  
**RBAC Middleware:** Spatie Laravel Permission (`spatie/laravel-permission` `v8.5.2` installed; `role`, `permission`, `role_or_permission` aliases registered)  
**Target Consumers:** Future Flutter Android Apps (Customer App & Mistri Partner App)  
**Implementation Status:**  
- **API Foundation (`routes/api.php`, `routes/api/v1/*.php`, `BaseApiController`, JSON exception rendering, `/api/v1/health`):** `IMPLEMENTED`  
- **OTP Request & Verify Endpoints (`POST /api/v1/auth/otp/request`, `POST /api/v1/auth/otp/verify`):** `IMPLEMENTED` (service-backed, rate-limited, informational only)  
- **Customer & Mistri Registration, Login, Logout & Auth Config (`/api/v1/auth/config`, `/register/customer`, `/register/mistri`, `/login/customer`, `/login/mistri`, `/logout`):** `IMPLEMENTED` (atomic server-side OTP consumption, Spatie role isolation, Sanctum Bearer tokens)  
- **Remaining Business, Email/Firebase Auth & Device Endpoints below:** `NOT IMPLEMENTED` (`PROPOSED` / `FINALIZED` contract awaiting Phase 1 Step 6+ implementation)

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
- `POST /api/v1/auth/logout`, `GET|PUT /api/v1/auth/me`, `POST|DELETE /api/v1/auth/devices` (FCM token registration).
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
- `POST /api/v1/customer/bookings/{id}/review` (verified completed bookings only)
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
- `GET /api/v1/notifications`, `POST /api/v1/notifications/{id}/read`, `POST /api/v1/notifications/read-all`
- `POST /api/v1/enquiries`, `GET|POST /api/v1/support/tickets`, `GET|POST /api/v1/support/tickets/{id}/messages`
- `POST /api/v1/webhooks/razorpay` (HMAC signature verified, idempotent)
