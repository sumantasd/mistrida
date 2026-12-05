# Mistri Da – Final Product Flow, System Architecture & Authentication Design (Phase 1)

**Project:** Mistri Da (`C:\Projects\Mistrida`)  
**Framework:** Laravel 12.75.0 (PHP 8.4)  
**Database:** MySQL (`mistri_da`, `utf8mb4_unicode_ci`)  
**Timezone / Locale:** `Asia/Kolkata` / `en` (Faker: `en_IN`)  
**Admin Panel Stack:** Laravel Blade + Livewire + Tailwind CSS *(Finalized)*  
**Mobile Clients:** Future Flutter Android Applications (Customer App & Mistri Partner App)  
**Implementation Status:** Phase 0 Documentation & Planning Only — **No application features, routes, or domain migrations have been implemented yet.**

### Related Phase 0 Documentation
- [Database Architecture](DATABASE_ARCHITECTURE.md)
- [API Architecture](API_ARCHITECTURE.md)
- [Security Architecture](SECURITY_ARCHITECTURE.md)
- [Development Roadmap](DEVELOPMENT_ROADMAP.md)
- [Task Tracker](TASK_TRACKER.md)
- [Development Rules](DEVELOPMENT_RULES.md)
- [Changelog](CHANGELOG.md)

---

## 0. Decision Status Legend

Throughout this document, every architectural item is explicitly categorized:
- **[FINALIZED]** — Approved product/architecture decision ready for Phase 2+ implementation.
- **[PROPOSED]** — Recommended technical design (e.g., ranking formula weights, schema columns) subject to user confirmation before coding.
- **[FUTURE]** — Planned capability deferred beyond initial MVP (e.g., SMS OTP after DLT, optional fallback broadcast).
- **[PENDING INTEGRATION]** — External provider requiring documentation review, account setup, or regulatory approval before implementation (e.g., WhatsApp OTP provider API, Razorpay keys, Firebase project credentials, DLT for SMS).

---

## 1. Current Baseline Inspection

The project starts from a clean Laravel 12.75.0 skeleton:
- **Existing migrations (already migrated):**
  - `users`, `password_reset_tokens`, `sessions`
  - `cache`, `cache_locks`
  - `jobs`, `job_batches`, `failed_jobs`
- **Routing (`bootstrap/app.php`):** Currently registers `web.php` and `console.php`. API routing (`routes/api.php`) and `laravel/sanctum` are **not yet installed**.
- **Drivers:** Database-backed `session`, `cache`, and `queue` (`Asia/Kolkata` timezone).

### 1.1 Superseded Decisions Log
- **Primary Login Method:** **WhatsApp OTP** is now the finalized primary login/registration method for Customers and Mistris (superseding earlier unconfirmed/Firebase-first assumptions).
- **Booking Assignment Model:** **Customer-Selected Mistri** is now the finalized primary booking workflow (superseding the earlier 3-minute auto-broadcast model).
- **Booking Request Expiry:** Default Mistri response window is **1 hour** (configurable by Super Admin), superseding the earlier 3-minute/5-minute auto-broadcast expiry.
- **Reassignment Policy:** Admin/Staff must **never** silently replace a customer's selected Mistri; any reassignment requires explicit customer consent.

---

## 2. Architectural Principles

1. **Modular Domain Structure [FINALIZED]:** Business logic lives in dedicated domain services (`app/Services/` or `app/Domain/`) shared by the Web Admin Panel (Blade + Livewire) and `/api/v1/` controllers via FormRequests, Policies, API Resources, and Events.
2. **Unified Identity, Multi-Role Access [FINALIZED]:** One `users` table authenticates all actors. All verified login methods resolve to a single unified user account, while `spatie/laravel-permission` enforces multi-role RBAC on the backend.
3. **Admin-Configurable Integrations [FINALIZED]:** Authentication methods, OTP security rules, payment gateways, ranking weights, and promotional offers are managed from the Admin Panel without code changes.
4. **Decoupled Payments & Immutable Ledgers [FINALIZED]:** Payment gateway processing (Razorpay / Cash on Service) is isolated from booking business logic. Financial transactions and commission settlements are append-only ledgers.
5. **Security by Default [FINALIZED]:** Laravel `Crypt` encrypted server-side credential storage, masked UI previews, no secrets in logs or API responses, strict rate limiting, and backend Policy/Middleware enforcement.

---

## 3. Roles & Permissions (`spatie/laravel-permission`) [FINALIZED]

### 3.1 Core Roles

| Role Slug | Display Name | Scope & Purpose |
| :--- | :--- | :--- |
| `super_admin` | **Super Admin** | Full system control: manage admins/staff, roles & permissions, authentication & payment settings, booking expiry rules, ranking weights, commission rules, financial overrides, and security audit logs. |
| `admin` | **Admin** | Day-to-day operations: manage customers, mistris (KYC/verification), service catalog, pricing, offers/coupons, service areas, bookings, pending-booking monitoring, payouts, enquiries, reviews, and reports. |
| `staff` | **Staff** | Operational support: view/manage bookings, monitor pending/expired bookings, coordinate customer-approved reassignments, handle customer/mistri enquiries and support tickets, view limited operational reports. |
| `customer` | **Customer** | End-user: browse services, compare & select Mistris, manage addresses, submit booking requests, upload problem photos, make payments, submit verified reviews/ratings, and raise support enquiries. |
| `mistri` | **Mistri / Service Provider** | Field technician/partner: manage profile/KYC, skills & service areas, toggle availability, accept/reject booking requests within the response window, update job progress, view earnings & payouts. |

### 3.2 Multi-Role & Profile Separation Rules [FINALIZED]
- **Multi-Role Support:** Managed via `spatie/laravel-permission` (`roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`). A single `users` record may hold multiple roles.
- **Separate Profiles:** `customer_profiles` and `mistri_profiles` remain strictly separate tables.
- **Mandatory Mistri Approval:** Having the `mistri` role does **not** allow accepting jobs until `mistri_profiles.verification_status === 'verified'` and `users.status === 'active'`.
- **Backend Enforcement:** Enforced on every route/action via Spatie role/permission middleware, Laravel Policies (resource ownership), and Sanctum token abilities.

---

## 4. Admin-Managed Unified Authentication System

Mistri Da uses a **single unified `users` table** and **Laravel Sanctum** (`personal_access_tokens`) for API token issuance. Authentication methods are modular, extensible, and independently toggled by the Super Admin.

### 4.1 Authentication Methods

| Method | Status | Description & Requirements |
| :--- | :--- | :--- |
| **1. WhatsApp OTP** | **[FINALIZED – Primary] / [PENDING INTEGRATION]** | Primary login and registration method for Customers and Mistris. Provider-dependent integration (e.g., Fast2SMS WhatsApp API `https://www.fast2sms.com/whatsapp-api` or compatible server-side adapter). **Do not invent undocumented API endpoints or request parameters**; official provider documentation must be reviewed prior to coding. |
| **2. Email + Password** | **[FINALIZED – Optional]** | Standard email + password registration/login (`bcrypt` / `argon2id`), forgot/reset password (`password_reset_tokens`), and Admin-configurable email verification (`require_email_verification`: ON/OFF). Recommended fallback for Admin/Staff web login. |
| **3. Firebase Phone OTP** | **[FINALIZED – Optional Alternative]** | Optional alternative if enabled by Admin. Flutter verifies phone via Firebase SDK and sends Firebase ID Token to Laravel; Laravel verifies signature, `iss`, `aud`, `exp`, and `phone_number` server-side before issuing a Sanctum token. Firebase Admin credentials/private keys remain strictly server-side. |
| **4. SMS OTP** | **[FUTURE] / [PENDING INTEGRATION]** | Deferred until **DLT registration** and required Indian SMS-provider setup are completed. Not ready for initial launch; do not invent SMS endpoints or credentials. |

### 4.2 OTP Security & Provider Resilience [FINALIZED]
For server-managed OTPs (WhatsApp OTP and future SMS OTP):
- Configurable **OTP expiry duration**, **resend cooldown**, **maximum verification attempts**, and **IP/phone rate limits**.
- OTPs stored strictly as one-way hashes (`otp_hash`), never plaintext.
- Graceful handling of provider failures, delivery errors, and HTTP timeouts (logged to `auth_audit_logs` without secrets or raw OTPs).

### 4.3 Authentication Flow Diagram

```mermaid
sequenceDiagram
    autonumber
    participant App as Flutter Android App
    participant API as Laravel /api/v1/auth
    participant Ext as WhatsApp / Firebase Provider
    participant DB as MySQL (users & otp_verifications)

    Note over App,API: 1. App Startup - Fetch Enabled Login Methods
    App->>API: GET /api/v1/auth/config
    API-->>App: { enabled_methods, primary_method, otp_policy }

    alt WhatsApp OTP (Primary)
        App->>API: POST /api/v1/auth/whatsapp/otp/send { phone }
        API->>DB: Check cooldown, rate limit & store hashed OTP
        API->>Ext: Dispatch WhatsApp OTP via configured provider
        App->>API: POST /api/v1/auth/whatsapp/otp/verify { phone, otp, device }
        API->>DB: Validate OTP hash, expiry & attempt count
        API->>DB: Resolve/Create unified user by verified phone
    else Email + Password (Optional)
        App->>API: POST /api/v1/auth/login { email, password, device }
        API->>DB: Verify email, password hash & email_verified_at (if required)
    else Firebase Phone OTP (Optional)
        App->>Ext: Verify Phone via Firebase SDK
        Ext-->>App: Firebase ID Token
        App->>API: POST /api/v1/auth/firebase/login { id_token, device }
        API->>Ext: Verify ID Token signature & claims server-side
        API->>DB: Resolve/Create unified user by verified phone
    end

    API->>DB: Check users.status == 'active' & log to auth_audit_logs
    API-->>App: 200 OK { sanctum_token, user, roles }
```

### 4.4 Account Resolution, Linking & Deduplication [FINALIZED]
- **Unique Identifiers:** `users.phone` (E.164 normalized, `UNIQUE`), `users.email` (`UNIQUE`), and `users.firebase_uid` (`UNIQUE`, nullable).
- **Resolution:** Any verified login resolves to the single existing `users` record matching that verified phone or email. Duplicate accounts for the same verified phone or email are prevented at both validation and MySQL `UNIQUE` levels.
- **Verified Contact Changes & Linking:** Authenticated users can link or change a phone number or email only after verifying the new contact via OTP/token. Conflicts with another existing user return `409 Conflict`.

### 4.5 Admin Panel: `Settings → Authentication Settings` [FINALIZED]
- **Method Toggles:** WhatsApp OTP (ON/OFF), Email + Password (ON/OFF), Firebase Phone OTP (ON/OFF), Future SMS OTP (ON/OFF — disabled/locked until provider & DLT configured).
- **Primary/Default Login Method:** Selectable among currently enabled methods (defaults to WhatsApp OTP for mobile).
- **Provider Configuration Status & Credentials:** Encrypted credentials stored via Laravel `Crypt`; UI displays masked values (e.g., `••••1234`) and configuration status badges, never full secrets.
- **OTP Security Settings:** Expiry duration, resend cooldown, max attempts, rate-limit thresholds.
- **Email & Password Settings:** Require email verification toggle, password reset token expiry.
- **Lockout Guardrail:** Backend validation prevents saving if zero valid administrative login methods would remain enabled.

---

## 5. Customer App – Reference UI Flow & Booking Model

### 5.1 Reference UI Design [FINALIZED]
The user-supplied **Mistri Da App UI Design** image is recorded as the **primary visual and functional reference** for the Flutter Customer App (not permission to hardcode sample names, ratings, prices, or locations — all catalog, pricing, and offers are Admin-managed):

1. **Home Screen:** Current location selector, search bar, service categories grid, promotional offers/coupons banner, and bottom navigation.
2. **All Services:** Complete service category listing.
3. **Service List:** Services under a selected category (with base/visiting pricing, duration, and details).
4. **Service Provider List:** Eligible verified Mistri profiles showing verification badge, rating, review count, experience, distance, and contact/selection options, with sorting/filtering (Rating, Price, Distance, Experience).
5. **Booking Screen:** Selected service & selected Mistri summary, problem description, problem photo upload, service address, preferred date & time slot, coupon/offer application, and booking submission.

**End-to-End Customer Journey:**  
`Home → Category → Service → Mistri Listing → Mistri Profile/Selection → Booking Details → Booking Request → Confirmation/Tracking`

### 5.2 Booking Model: Customer-Selected Mistri [FINALIZED]
Mistri Da uses a **customer-selected service provider booking model** (NOT automatic multi-provider broadcasting):
1. Customer selects a service and service area/address.
2. System displays eligible, verified, available Mistris ranked by quality & distance.
3. Customer compares profiles and selects **one specific Mistri**.
4. Customer submits a booking request (`pending`) to **that selected Mistri only**.
5. Selected Mistri receives a notification; other Mistris do **not** receive the booking.
6. Mistri responds within the configurable response window (**default: 1 hour**, configurable by Super Admin):
   - **Accept:** Booking transitions `pending` → `accepted` → `confirmed` (customer notified).
   - **Reject:** Booking transitions `pending` → `rejected` (customer notified and can choose another Mistri).
   - **No response within 1 hour:** Booking transitions `pending` → `expired` (pending/timeout workflow); customer is notified and may continue waiting (extend/re-request), cancel (`cancelled`), or select another Mistri.
7. **No Silent Reassignment:** Admin/Staff can monitor `pending` and `expired` bookings and intervene manually, but **must never silently replace** the customer's selected Mistri. Any reassignment requires **explicit customer consent**.
8. **Future Fallback Broadcast [FUTURE]:** Not implemented as default behavior; if ever added later, it must be optional, Admin-controlled, and require customer consent.

### 5.3 Booking Status Lifecycle [FINALIZED]

```mermaid
stateDiagram-v2
    [*] --> pending: Customer submits request to 1 Mistri
    pending --> accepted: Selected Mistri accepts
    accepted --> confirmed: System confirms booking & notifies Customer
    pending --> rejected: Selected Mistri rejects
    pending --> expired: Response window elapses (default 1 hr)
    pending --> cancelled: Customer cancels
    expired --> pending: Customer re-requests / selects new Mistri (with consent)
    expired --> cancelled: Customer or Admin cancels
    rejected --> pending: Customer selects another Mistri
    confirmed --> in_progress: Mistri arrives & starts job
    confirmed --> cancelled: Cancelled per policy
    in_progress --> completed: Mistri completes job
    completed --> [*]
    rejected --> [*]
    cancelled --> [*]
```

*Note:* `accepted` is recorded in `booking_status_histories` when the Mistri taps Accept, and immediately transitions to `confirmed` (or `confirmed` is the active pre-service state) so both Mistri acceptance and booking confirmation are cleanly audited without contradictory states.

### 5.4 Booking Priority Rules (Free vs. Premium Customers) [FINALIZED]
- **Customer Selection Preserved:** Both **Free** and **Premium** customers can select their preferred Mistri; Free customers' ability to book is never removed or reduced.
- **Priority Request Queue:** Booking requests from **Premium** customers receive higher priority in the selected Mistri's incoming request queue (`priority_level DESC, created_at ASC`) without altering the core booking lifecycle.
- **Mistri Autonomy:** The Mistri retains full freedom to accept or reject any request regardless of membership tier. No automatic reassignment occurs.
- **Response Window Preserved:** The default **1-hour** Mistri response window applies to all requests.

### 5.5 Customer Premium Subscription & Payment Rules [FINALIZED]
- **Membership Types:** `Free Customer` and `Premium Customer`.
- **Subscription Durations:** `Monthly`, `Quarterly`, `Yearly` (all plan names, durations, prices, benefits, active/inactive status, and availability are Admin-configurable — never hardcoded).
- **Premium Benefits:**
  - Priority access to top-rated and verified Mistris *(subject to service availability, location, category, and Mistri eligibility — availability is never guaranteed)*.
  - Premium Mistri recommendations, higher booking request priority, exclusive offers/coupons (`is_premium_only`), and special/priority customer support.
- **Booking Payment (Initial Release):** In-app booking payment is **NOT active** in the initial release; Customer and Mistri settle directly / via Cash on Service, while keeping future payment gateway integration possible.
- **Subscription Payment:** Designed for future **Razorpay** or another configurable gateway (not active now). Manual renewal initially (no automatic recurring debit / auto-renewal initially). Premium activates only after verified payment or authorized Admin manual activation; expiry automatically returns the customer to Free status. All payment history and subscription statuses are auditable.

---

## 6. Mistri Listing & Ranking System [PROPOSED]

To avoid unfair rankings (e.g., a Mistri with a `5.0` rating from 2 reviews outranking a `4.8` Mistri with 250 reviews), Mistri listing uses a **configurable multi-factor quality & proximity ranking**.

### 6.1 Ranking Factors [FINALIZED]
1. **Average Customer Rating**
2. **Total Number of Reviews** (confidence weighting)
3. **Booking Completion Rate** (completed vs. accepted/cancelled)
4. **Verified Profile Status** (mandatory eligibility gate; verified badge)
5. **Customer Feedback Recency** (recent reviews weighted higher than stale ones)
6. **Distance from Customer** (proximity to service address)

### 6.2 Proposed Scoring Approach [PROPOSED – Subject to Confirmation]
A configurable weighted composite score (weights managed in Admin Panel):

$$\text{Score} = w_1 \cdot \text{BayesianRating} + w_2 \cdot \text{CompletionRate} + w_3 \cdot \text{RecencyScore} + w_4 \cdot \text{ProximityScore}$$

Where $\text{BayesianRating} = \frac{v \cdot R + m \cdot C}{v + m}$ ($R$ = Mistri average rating, $v$ = Mistri review count, $C$ = platform mean rating, $m$ = minimum review threshold, e.g., 10) ensures low-review-count providers do not unfairly outrank established high-volume Mistris.

### 6.3 Sorting, Filtering & Review Integrity [FINALIZED]
- **Customer Sorting/Filtering:** Rating, Price, Distance, Experience.
- **Verified Reviews Only:** Only genuine `completed` bookings qualify for reviews (`UNIQUE(booking_id)` on `reviews`); fake or duplicate reviews are blocked at both API validation and database constraint levels.

---

## 7. Admin Panel Requirements (`Blade + Livewire + Tailwind CSS`) [FINALIZED]

The Web Admin Panel (built with **Laravel Blade + Livewire + Tailwind CSS**, no React/Vue) will manage:
- **Authentication & Security Settings:** WhatsApp OTP, Email+Password, Firebase OTP, Future SMS OTP (locked until DLT), OTP expiry/cooldown/attempts/rate limits, Integration Credentials (masked/encrypted).
- **Users, Roles & Staff:** Spatie RBAC management, Admin/Staff accounts, security & activity audit logs.
- **Customers & Mistris:** Customer profiles, Mistri onboarding, KYC document review & mandatory approval.
- **Catalog, Pricing & Promotions:** Service Categories, Services, Pricing rules, Offers & Coupons.
- **Locations & Ranking:** Cities, Service Areas, Mistri Ranking & Sorting weights.
- **Bookings & Operations:** Booking Management, Pending & Expired Booking Monitoring, Manual Intervention & Customer-Approved Reassignment.
- **Quality, Finance & Support:** Reviews & Ratings Moderation, Razorpay/Cash Payment Settings, Commission Rules & Mistri Payouts, Notification Settings, Enquiries & Support Tickets, Reports & Analytics.
- **Subscriptions & Priority:** Subscription Plan Management, Customer Subscription Management, Subscription Payment History, Manual Subscription Activation/Extension, Expiry Management, Premium Benefits Configuration, Booking Priority Configuration (all RBAC-protected and logged in `activity_logs`).

---

## 8. Normalized MySQL Database Design (Overview)

All tables use `InnoDB`, `utf8mb4_unicode_ci`, `BIGINT UNSIGNED` primary keys (`id`), `created_at`, `updated_at`, and `deleted_at` where historical references must be preserved.

### 8.1 Core, Auth, RBAC & Settings
- `users` *(extend existing)*: `name`, `email` (unique, nullable), `phone` (unique, nullable, E.164), `firebase_uid` (unique, nullable), `email_verified_at`, `phone_verified_at`, `password` (nullable), `status`, `avatar_path`, `last_login_at`, `deleted_at`.
- **Spatie RBAC:** `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`.
- `otp_verifications`: `user_id`, `identifier`, `channel` (`whatsapp`/`sms`/`email`), `purpose`, `otp_hash`, `attempts`, `max_attempts`, `expires_at`, `resend_available_at`, `verified_at`, `provider_reference`, `provider_status`, `ip_address`.
- `user_devices`: `user_id`, `platform`, `device_id`, `fcm_token` (unique), `device_name`, `app_version`, `last_active_at`.
- `auth_audit_logs`: `user_id`, `event`, `auth_method`, `identifier_masked`, `status`, `ip_address`, `user_agent`, `meta`.
- `integration_settings`: `category` (`auth`/`payment`), `provider_key`, `is_enabled`, `is_default`, `public_config` (JSON), `encrypted_credentials` (Laravel `Crypt`), `updated_by`.
- `admin_profiles`, `activity_logs`, `system_settings` (includes booking response window, ranking weights, OTP policy).

### 8.2 Customers, Locations & Mistris
- `customer_profiles`, `cities`, `service_areas`, `customer_addresses`.
- `mistri_profiles` (includes `verification_status`, `is_available`, `avg_rating`, `total_reviews`, `total_jobs_completed`, `completion_rate`), `mistri_documents`, `mistri_service_areas`, `mistri_availabilities`.

### 8.3 Catalog, Pricing & Offers
- `service_categories`, `services`, `mistri_services`.
- `offers` *(new for Home screen offers & Booking screen promo codes)*: `code` (unique), `title`, `description`, `discount_type` (`percentage`/`fixed`), `discount_value`, `max_discount`, `min_order_amount`, `category_id` (nullable), `is_premium_only`, `starts_at`, `expires_at`, `usage_limit`, `is_active`, `deleted_at`.

### 8.4 Bookings, Assignments, Payments & Reviews
- `bookings` (includes `customer_id`, `mistri_id` [customer-selected], `offer_id` nullable, `customer_membership_tier`, `priority_level`, `request_expires_at`, `status`: `pending`/`accepted`/`rejected`/`confirmed`/`in_progress`/`completed`/`cancelled`/`expired`, `deleted_at`).
- `booking_items` (price snapshots), `booking_photos` *(problem photos uploaded on Booking Screen)*, `booking_status_histories`.
- `booking_assignments`: tracks initial customer-selected request and any **customer-consented** reassignment (`assignment_type`: `customer_selected`/`customer_approved_reassignment`/`future_optional_broadcast`, `consent_given_at`, `offered_at`, `expires_at`, `responded_at`, `status`, `rejection_reason`).
- `commission_rules`, `payments` (Cash on Service active initially; Razorpay `FUTURE`), `payment_webhook_logs`, `mistri_payouts`, `booking_commissions`, `reviews` (`UNIQUE(booking_id)`).

### 8.5 Notifications, Support, Analytics & Subscriptions
- `notifications`, `enquiries`, `support_tickets` (includes `is_priority_support`), `ticket_messages`, `daily_analytics`.
- **Subscriptions (`PROPOSED`):** `subscription_plans`, `customer_subscriptions` (with `plan_snapshot`, `starts_at`/`ends_at`, `renewed_from_id`), `subscription_payment_transactions`.

---

## 9. Versioned REST API Architecture (`/api/v1/`) [PROPOSED]

All mobile endpoints live under `/api/v1/` using `laravel/sanctum` (`auth:sanctum`) and standardized JSON envelopes:

- **Auth & Config (`/api/v1/auth/...`):**
  - `GET /api/v1/auth/config` — Public endpoint returning Admin-enabled methods, primary method, and OTP policy (no secrets).
  - `POST /api/v1/auth/whatsapp/otp/send` & `POST /api/v1/auth/whatsapp/otp/verify`
  - `POST /api/v1/auth/login`, `POST /api/v1/auth/register`, `POST /api/v1/auth/password/forgot`, `POST /api/v1/auth/password/reset`
  - `POST /api/v1/auth/firebase/login`
  - `POST /api/v1/auth/logout`, `GET|PUT /api/v1/auth/me`, `POST|DELETE /api/v1/auth/devices`
  - `POST /api/v1/auth/link/phone/send|verify`, `POST /api/v1/auth/link/email/send|verify`
- **Customer Discovery & Booking (`/api/v1/...` & `/api/v1/customer/...`):**
  - `GET /api/v1/home` (locations, categories, active offers)
  - `GET /api/v1/cities`, `GET /api/v1/service-areas`, `GET /api/v1/categories`, `GET /api/v1/services`, `GET /api/v1/offers`
  - `GET /api/v1/mistris` (filterable by service, area/distance, rating, price, experience; ranked by quality score) & `GET /api/v1/mistris/{id}`
  - `GET|POST /api/v1/customer/addresses`, `GET|POST /api/v1/customer/bookings`, `POST /api/v1/customer/bookings/{id}/cancel`, `POST /api/v1/customer/bookings/{id}/select-mistri` (customer-consented reassignment after rejection/expiry)
  - `POST /api/v1/customer/bookings/{id}/payments/initiate` *(FUTURE – Inactive in initial release; Cash on Service / direct settlement active)*, `POST /api/v1/customer/payments/verify` *(FUTURE)*, `POST /api/v1/customer/bookings/{id}/review`
  - `GET /api/v1/subscriptions/plans`, `GET /api/v1/customer/subscription`, `GET /api/v1/customer/subscription/history`, `POST /api/v1/customer/subscription/checkout` *(FUTURE)*
- **Mistri Partner (`/api/v1/mistri/...`):**
  - `GET|PUT /api/v1/mistri/profile`, `POST /api/v1/mistri/documents`, `PUT /api/v1/mistri/availability`
  - `GET /api/v1/mistri/bookings` (incoming requests ordered by `priority_level DESC, created_at ASC` & active jobs)
  - `POST /api/v1/mistri/bookings/{id}/accept` & `POST /api/v1/mistri/bookings/{id}/reject`
  - `PATCH /api/v1/mistri/bookings/{id}/status` (`in_progress`, `completed`)
  - `GET /api/v1/mistri/earnings` & `GET /api/v1/mistri/payouts`
- **Shared & Webhooks:** `/api/v1/notifications/*`, `/api/v1/enquiries`, `/api/v1/support/tickets/*`, `POST /api/v1/webhooks/razorpay`.

---

## 10. Pending External Integrations & Implementation Dependencies

- **Pending External Integrations:**
  1. **WhatsApp OTP Provider (e.g., Fast2SMS WhatsApp API):** Study official documentation (`https://www.fast2sms.com/whatsapp-api`), obtain API credentials, and approve WhatsApp template before coding.
  2. **SMS OTP (Future):** Requires **DLT registration** and Indian SMS gateway setup.
  3. **Razorpay:** Merchant account, Key ID/Secret, and Webhook Secret.
  4. **Firebase:** Project setup for FCM push notifications and optional Firebase Phone OTP.
- **Packages to Install in Phase 2+ (Not Installed Yet):**
  - `laravel/sanctum`, `spatie/laravel-permission`, `livewire/livewire`, `razorpay/razorpay`, Firebase JWT/FCM package.
