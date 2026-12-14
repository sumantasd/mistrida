# Mistri Da – Security Architecture

**Implementation Status:**  
- **Database & Model Security Foundations (`IntegrationSetting` `encrypted:array` + `$hidden`, `OtpVerification` `$hidden` `otp_hash`, `UserDevice` SHA-256 `fcm_token_hash`, `AuthAuditLog`, Spatie `web` guard compatibility):** `IMPLEMENTED (SQLite & MySQL Verified)`  
- **OTP & Authentication Services (`config/otp.php`, `OtpService`, `OtpProviderInterface`, `DevelopmentOtpProvider`, `OtpProviderFactory`, `AuthAuditService`):** `IMPLEMENTED` (6-digit CSPRNG `random_int`, `Hash::make`/`Hash::check`, 5-min expiry, 60s cooldown, 5 max attempts, transaction + `lockForUpdate()`, masked audit logs; no plaintext OTP logging)  
- **OTP API Endpoints & HTTP Rate Limiters (`POST /api/v1/auth/otp/request`, `POST /api/v1/auth/otp/verify`, `otp-request` & `otp-verify` limiters):** `IMPLEMENTED` (anti-enumeration generic messages, strict E.164 normalization, no OTP/hash exposure)  
- **Customer & Mistri Registration/Login/Logout (`AuthService`, `AuthController`, `auth-register` & `auth-login` limiters):** `IMPLEMENTED` (single-transaction atomic OTP consumption via `OtpService::verifyAndConsume()` with rollback on callback failure and persisted failed-attempt counters; exact Sanctum `ability:customer` / `ability:mistri` + Spatie `role:` middleware; bounded `provider_code` collision retry; `pending` default for Mistri; current-token-only logout; secret-free `/api/v1/auth/config`; verified by `35` tests / `200` assertions). *Note: Pending-Mistri job-acceptance authorization will be tested when Phase 6 booking endpoints are implemented.*  
- **Device Management API (`DeviceService`, `DeviceController`, `UserDevicePolicy`, `UserDeviceResource`, `device-write` limiter):** `IMPLEMENTED` (`auth:sanctum` required, `$hidden = ['fcm_token', 'fcm_token_hash']` on `UserDevice`, `has_fcm_token` boolean only in responses, `UNIQUE(fcm_token_hash)` + `UNIQUE(user_id, device_id, platform)` with race-recovery upsert and `409 Conflict` on cross-user token collision, client `user_id` ignored, `UserDevicePolicy` ownership enforcement; verified by `45` tests / `283` assertions; push notification sending `NOT IMPLEMENTED`).  
- **Customer, Mistri & Private KYC Management (`CustomerManagementService`, `MistriManagementService`, `MistriOperationsService`, `KycManagementService`, `KycDocumentController`, `/api/v1/admin/*`, `/api/v1/mistri/*`):** `IMPLEMENTED` (KYC files stored on private `local` disk `storage/app/private` with UUID filenames, `$hidden = ['disk', 'file_path']`, masked `document_number_masked`, path-traversal-safe streaming with `X-Content-Type-Options: nosniff`, mandatory rejection reasons, `MistriVerificationLog` history, `canAcceptJobs()` availability lock for unverified/suspended Mistris, category-skill relevance & slot-overlap validation, self-service Mistri API isolation via `ability:mistri` + `role:mistri`, and `ActivityLogger` audit events).
- **Services Catalog & Pricing Management (`ServiceCatalogService`, `/api/v1/admin/services*`, `/api/v1/services*`):** `IMPLEMENTED` (permission-gated `service_categories.manage`, `services.manage`, `service_pricing.manage`, circular parent-child protection, safe deletion rules, validated `public` catalog image uploads, active-only public discovery, `ServicePricingHistory`, and `ActivityLogger` audit events).
- **Booking Lifecycle & Consent Reassignment (`BookingService`, `BookingAttachmentController`, `/api/v1/{customer,mistri,admin}/bookings*`):** `IMPLEMENTED` (customer-selected Mistri, server-computed pricing snapshots, private `local` disk attachments with `X-Content-Type-Options: nosniff`, ownership & active-verified Mistri checks, `lockForUpdate()` concurrency guards, mandatory customer consent for reassignment, `bookings:expire-pending` scheduler, and `ActivityLogger` events).
- **Remaining Auth Endpoints (Email/Firebase/Account Linking) & Webhook Handlers:** `NOT IMPLEMENTED` (`FINALIZED` security requirements)

---

## 1. Authentication & Credential Security (`FINALIZED`)

1. **Unified Account & Duplicate Prevention:**
   - Single `users` table with `UNIQUE` constraints on `email`, `phone` (E.164), and `firebase_uid`.
   - Verified contact changes (phone/email linking or updates) require fresh OTP/token verification of the new contact before updating `users`.
2. **OTP Hashing & Expiration:**
   - OTPs are never stored in plaintext; `otp_verifications.otp_hash` stores a cryptographic hash.
   - Configurable expiration, resend cooldown, and maximum attempt lockouts.
3. **Encrypted Integration Credentials:**
   - Provider secrets (WhatsApp OTP / Fast2SMS API key, Firebase Service Account JSON, Razorpay Key Secret & Webhook Secret, future SMS credentials) are stored encrypted in `integration_settings.encrypted_credentials` via Laravel `Crypt` (`APP_KEY` AES-256-CBC).
   - Admin UI and API responses display only `is_configured` flags and masked suffixes (e.g., `••••1234`), never full secrets.
4. **Lockout Prevention Guardrail:**
   - `Settings → Authentication Settings` rejects any update that would leave zero valid administrative login methods enabled.
5. **Firebase ID Token Verification:**
   - Server-side validation of signature, `iss`, `aud` (Project ID), `exp`, and verified `phone_number` claim. Firebase Admin private keys never leave the server.

## 2. Authorization & RBAC (`FINALIZED`)

- **Backend-Enforced RBAC:** `spatie/laravel-permission` roles (`super_admin`, `admin`, `staff`, `customer`, `mistri`) and granular permissions enforced via route middleware and Laravel Policies.
- **Resource Ownership:** Customers can only read/cancel/review their own bookings; Mistris can only accept/reject/update bookings explicitly assigned to them; Mistri accounts require `verification_status === 'verified'` before receiving or accepting bookings.
- **Admin Access Protection:** Admin web routes (`Blade + Livewire`) are protected by `auth`, `role:super_admin|admin|staff`, active account status checks, and session security.

## 3. API, Transport & Input Protection (`FINALIZED`)

- **API Token Security:** Laravel Sanctum (`personal_access_tokens`) with scoped token abilities, device tracking (`user_devices`), and explicit token revocation on logout/suspension.
- **Rate Limiting:** Strict Laravel rate limiters on `/api/v1/auth/*` (OTP send/verify by IP + phone, login attempts) and general API routes.
- **CSRF & XSS Protection:** Web/Livewire routes enforce Laravel CSRF tokens; Blade escapes output (`{{ }}`) by default; no raw unescaped user HTML.
- **SQL Injection Prevention:** All queries use Eloquent ORM or parameterized Query Builder bindings.
- **Input Validation:** Every endpoint and Livewire action validates input via strict `FormRequest` / validation rules.
- **File Upload Validation & Storage:** Mistri KYC documents (`mistri_documents`) and booking problem photos (`booking_photos`) validate MIME type, extension, and max file size; KYC documents are stored on Laravel's **private** `local` disk (`storage/app/private`) and served only via authorized controller responses, never `public/storage`.
- **Payment Webhook Verification:** Razorpay webhooks verify HMAC-SHA256 signatures and enforce idempotency via `payment_webhook_logs` (`UNIQUE(gateway, event_id)`).

## 4. Audit Logging, Privacy & Recovery (`FINALIZED`)

- **Security & Activity Audit Logs:** `auth_audit_logs` (`IMPLEMENTED`) records logins, OTP failures, account linking, and blocked attempts (with masked identifiers, never raw OTPs or passwords). `activity_logs` (`IMPLEMENTED` backend via `ActivityLog` + `ActivityLogger` with explicit key allowlists and append-only immutability) records Admin/Staff actions without duplicating authentication logs.
- **Privacy & PII Protection:** Customer addresses and phone numbers are masked or scoped strictly to the assigned Mistri during active bookings. `.env` and secret keys are excluded from Git and logs.
- **Finance & Gateway Secret Isolation (`IMPLEMENTED` – Phase 2.8 & 2.8.1):** Payment amounts are derived server-side from `Booking->estimated_total_snapshot`; duplicate paid payments and over-balance payouts (`lockForUpdate()`) are blocked; Mistri payout account identifiers are masked (`****1234`); `IntegrationSetting` & `IntegrationSettingHistory` store credentials encrypted at rest (`encrypted:array`), hidden from serialization, and masked in Admin UI/API; Production gateway activation requires valid production credentials and a passed connection test; `payments.gateway.{manage,test,activate}` are restricted to `super_admin` by default; webhook endpoints verify provider signatures on raw HTTP bodies (`PhonePe` SHA256/HMAC, `Cashfree` Base64 HMAC-SHA256, `Razorpay` HMAC-SHA256) and enforce idempotency via `payment_webhook_logs`.
- **Backup & Recovery (`PROPOSED`):** Automated daily MySQL backups (`mysqldump` encrypted offsite) + `storage/app/private` backups before production launch (Phase 13).
