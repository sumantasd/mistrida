# Mistri Da – Phased Development Roadmap (`PROPOSED`)

**Status:** `PROPOSED` implementation sequence (Phase 0 is `COMPLETED`; Phases 1–13 are `NOT IMPLEMENTED`).  
**Stack:** Laravel 12 + MySQL (`mistri_da`) + Blade/Livewire/Tailwind CSS (Web & Admin) + `/api/v1/` (Future Flutter Android App).

> **Dependency Recommendation (`PROPOSED`):** Because **Phase 4 (Service Categories, Services & Pricing)** and **Phase 5 (Location & Service Area Management)** are prerequisites for **Phase 3 (Mistri Skills & Service Areas)**, Phase 3's Mistri skill/area mapping should either be finalized after Phases 4–5 or Phase 4/5 catalog/location tables should be migrated alongside Phase 3.

---

### Phase 0 — Project Foundation & Documentation (`COMPLETED`)
- **Objective:** Inspect baseline, initialize Git safely, establish `.gitignore` & full architecture/security/database/API/roadmap/rules documentation.
- **Dependencies:** Laravel 12.75.0 + MySQL `mistri_da` base migrations (`IMPLEMENTED`).
- **Features:** Documentation suite in `docs/`, Git baseline commit (`59cb64d`), `.gitignore` hardening (no code/package changes).
- **Database Requirements:** Existing 9 Laravel base tables only.
- **Expected Routes/Endpoints:** None added.
- **Tests:** Environment & MySQL connectivity verified (`php artisan about`, `php artisan migrate:status`).
- **Acceptance Criteria:** All docs created/updated, Git baseline committed without secrets, cross-review audit complete.
- **Completion Status:** `COMPLETED` (ready for Phase 1 approval).

### Phase 1 — Core Authentication & RBAC (`IN PROGRESS` – Step 2 Complete)
- **Objective:** Implement unified `users` extensions, `spatie/laravel-permission` (5 roles), Sanctum, Admin-managed auth settings, WhatsApp OTP (pending provider docs), Email+Password, and optional Firebase Phone OTP.
- **Dependencies:** Phase 0 approval; `laravel/sanctum` (`v4.5.0`) & `spatie/laravel-permission` (`v8.5.2`) installed (`IMPLEMENTED`); review official WhatsApp OTP provider docs (`PENDING INTEGRATION`).
- **Features:** Unified login/register, OTP hashing/cooldown/rate-limiting, `auth_audit_logs`, `integration_settings` (encrypted), `user_devices`, account linking.
- **Database Requirements:** Extend `users`, Spatie tables, `personal_access_tokens`, `otp_verifications`, `auth_audit_logs`, `integration_settings`, `user_devices`.
- **Expected Routes/Endpoints:** `/api/v1/auth/config`, `/api/v1/auth/whatsapp/otp/*`, `/api/v1/auth/login`, `/api/v1/auth/register`, `/api/v1/auth/firebase/login`, `/api/v1/auth/me`, `/api/v1/auth/devices`, `/api/v1/auth/link/*`.
- **Tests:** Feature tests for each auth method, lockout guardrail, duplicate prevention, OTP expiry/attempt limits, and role middleware.
- **Acceptance Criteria:** All enabled auth methods resolve to unified `users`; secrets encrypted; zero lockout possible.
- **Completion Status:** `NOT IMPLEMENTED`.

### Phase 2 — Admin Panel Foundation (`NOT IMPLEMENTED`)
- **Objective:** Build the Blade + Livewire + Tailwind CSS Admin shell, RBAC guards, `Settings → Authentication Settings`, `system_settings`, and `activity_logs`.
- **Dependencies:** Phase 1; install `livewire/livewire` + Tailwind build.
- **Features:** Admin login, dashboard layout, role/permission management, `Settings → Authentication Settings` (masked credentials, toggles, OTP rules), audit log viewer.
- **Database Requirements:** `admin_profiles`, `system_settings`, `activity_logs`.
- **Expected Routes/Endpoints:** Web routes `/admin/*` (`auth`, `role:super_admin|admin|staff`).
- **Tests:** Livewire tests for Admin access control, masked secret rendering, and lockout guardrail.
- **Acceptance Criteria:** Super Admin can toggle auth methods and update encrypted credentials without code changes.
- **Completion Status:** `NOT IMPLEMENTED`.

### Phase 3 — Customer & Mistri Management (`NOT IMPLEMENTED`)
- **Objective:** Separate `customer_profiles` & `mistri_profiles`, KYC document upload/private storage, and mandatory Admin verification workflow.
- **Dependencies:** Phases 1–2 (and coordinate with Phases 4–5 for Mistri skills/areas).
- **Features:** Customer directory, Mistri onboarding, private KYC document review (`approve`/`reject`/`suspend`), availability schedule.
- **Database Requirements:** `customer_profiles`, `mistri_profiles`, `mistri_documents`, `mistri_availabilities`.
- **Expected Routes/Endpoints:** `/admin/customers/*`, `/admin/mistris/*`, `/api/v1/mistri/profile`, `/api/v1/mistri/documents`, `/api/v1/mistri/availability`.
- **Tests:** KYC private storage access control, unverified Mistri job-acceptance block.
- **Acceptance Criteria:** Unverified Mistris cannot receive or accept bookings; KYC files never publicly exposed.
- **Completion Status:** `NOT IMPLEMENTED`.

### Phase 4 — Service Categories, Services & Pricing (`NOT IMPLEMENTED`)
- **Objective:** Admin-managed hierarchical categories, services, pricing types (`fixed`/`hourly`/`inspection_based`), Mistri custom rates, and `offers`.
- **Dependencies:** Phase 2.
- **Features:** Category/Service CRUD, Mistri service mapping, promotional offers & coupon rules.
- **Database Requirements:** `service_categories`, `services`, `mistri_services`, `offers`.
- **Expected Routes/Endpoints:** `/admin/categories/*`, `/admin/services/*`, `/admin/offers/*`, `/api/v1/categories`, `/api/v1/services`, `/api/v1/offers`.
- **Tests:** CRUD, slug uniqueness, coupon validation rules, public active-only filtering.
- **Acceptance Criteria:** Catalog and offers fully manageable from Admin Panel and exposed via `/api/v1/`.
- **Completion Status:** `NOT IMPLEMENTED`.

### Phase 5 — Location & Service Area Management (`NOT IMPLEMENTED`)
- **Objective:** Cities, pincode/geo-radius service areas, customer addresses, and Mistri coverage areas.
- **Dependencies:** Phase 2–3.
- **Features:** City/Area CRUD, pincode serviceability check, customer saved addresses, Mistri area assignment.
- **Database Requirements:** `cities`, `service_areas`, `customer_addresses`, `mistri_service_areas`.
- **Expected Routes/Endpoints:** `/admin/cities/*`, `/admin/service-areas/*`, `/api/v1/cities`, `/api/v1/service-areas`, `/api/v1/customer/addresses/*`.
- **Tests:** Pincode lookup, default address toggling, Mistri area filtering.
- **Acceptance Criteria:** Customers can check serviceability and manage addresses; Mistris map to service areas.
- **Completion Status:** `NOT IMPLEMENTED`.

### Phase 6 — Customer-Selected Booking System (`NOT IMPLEMENTED`)
- **Objective:** Implement the customer-selected Mistri booking workflow, 1-hour configurable expiry, Premium priority request queue ordering, photo uploads, and Admin pending-booking monitoring.
- **Dependencies:** Phases 3, 4, 5.
- **Features:** Booking creation for **one selected Mistri**, priority ordering (`priority_level DESC, created_at ASC`) in Mistri queue for Premium Customers, problem photo upload, Mistri Accept/Reject, scheduled 1-hour expiry job, customer-consented Mistri re-selection, Admin monitoring (no silent reassignment).
- **Database Requirements:** `bookings`, `booking_items`, `booking_assignments`, `booking_status_histories`, `booking_photos`.
- **Expected Routes/Endpoints:** `/api/v1/customer/bookings/*`, `/api/v1/mistri/bookings/*`, `/admin/bookings/*`.
- **Tests:** Lifecycle state transitions, 1-hour expiry command, non-broadcast guarantee, consent-required reassignment.
- **Acceptance Criteria:** Only the selected Mistri receives the request; expiry notifies customer; no silent reassignment.
- **Completion Status:** `NOT IMPLEMENTED`.

### Phase 7 — Mistri Ranking & Reviews (`NOT IMPLEMENTED`)
- **Objective:** Implement approved multi-factor Mistri ranking, customer sorting/filtering, and verified-booking-only reviews.
- **Dependencies:** Phase 6 + user approval of `PROPOSED` ranking formula & weights.
- **Features:** Configurable ranking weights in Admin, customer sort/filter (Rating, Price, Distance, Experience), verified review submission & moderation.
- **Database Requirements:** `reviews` + `mistri_profiles` aggregate updates.
- **Expected Routes/Endpoints:** `/api/v1/mistris`, `/api/v1/customer/bookings/{id}/review`, `/admin/reviews/*`, `/admin/settings/ranking`.
- **Tests:** Ranking order tests (e.g., 4.8/250 reviews vs 5.0/2 reviews), duplicate/uncompleted review rejection.
- **Acceptance Criteria:** Unverified Mistris excluded from normal ranking; duplicate/fake reviews blocked.
- **Completion Status:** `NOT IMPLEMENTED`.

### Phase 8 — Payments, Commissions, Payouts & Customer Subscriptions (`NOT IMPLEMENTED`)
- **Objective:** Cash on Service / direct booking settlement for initial release, Admin-managed Customer Premium Subscriptions (manual activation/extension, expiry job, future Razorpay checkout), commission calculation, and Mistri payout settlements.
- **Dependencies:** Phase 6 + Razorpay merchant credentials (`PENDING INTEGRATION` for future online booking/subscription payments).
- **Features:** Subscription Plan Management (`Monthly`/`Quarterly`/`Yearly`), Customer Subscription Management, Manual Activation/Extension, Expiry auto-downgrade to Free, Subscription Payment History, Booking Priority & Premium Benefits config; Cash on Service booking settlement; future Razorpay integration for bookings & subscriptions; commission rules & Mistri payouts.
- **Database Requirements:** `subscription_plans`, `customer_subscriptions`, `subscription_payment_transactions`, `payments`, `payment_webhook_logs`, `commission_rules`, `booking_commissions`, `mistri_payouts`.
- **Expected Routes/Endpoints:** `/api/v1/subscriptions/plans`, `/api/v1/customer/subscription/*`, `/api/v1/webhooks/razorpay` (`FUTURE`), `/api/v1/mistri/earnings`, `/admin/subscriptions/*`, `/admin/payouts/*`.
- **Tests:** Webhook signature verification, idempotency, commission math accuracy.
- **Acceptance Criteria:** Payment failures/retries do not corrupt booking state; webhooks are idempotent.
- **Completion Status:** `NOT IMPLEMENTED`.

### Phase 9 — Notifications & Support (`NOT IMPLEMENTED`)
- **Objective:** Queued multi-channel notifications (Database, FCM, WhatsApp/Email) plus Enquiries & Support Tickets.
- **Dependencies:** Phases 1, 6 + Firebase FCM / provider setup.
- **Features:** Booking/expiry/payment alerts, enquiry lead capture, multi-message support tickets with internal staff notes.
- **Database Requirements:** `notifications`, `enquiries`, `support_tickets`, `ticket_messages`.
- **Expected Routes/Endpoints:** `/api/v1/notifications/*`, `/api/v1/enquiries`, `/api/v1/support/tickets/*`, `/admin/enquiries/*`, `/admin/tickets/*`.
- **Tests:** Queue dispatch tests, ticket ownership & internal note visibility tests.
- **Acceptance Criteria:** Notifications run asynchronously; customers cannot view internal staff notes.
- **Completion Status:** `NOT IMPLEMENTED`.

### Phase 10 — Customer Website Completion (`NOT IMPLEMENTED`)
- **Objective:** Public customer-facing web storefront using Laravel Blade + Livewire + Tailwind CSS sharing the same domain services.
- **Dependencies:** Phases 4–9.
- **Features:** Web service discovery, Mistri comparison, booking submission, customer account & booking tracking.
- **Database Requirements:** Uses existing domain tables.
- **Expected Routes/Endpoints:** Web routes `/`, `/services/*`, `/mistris/*`, `/book/*`, `/account/*`.
- **Tests:** Feature/Livewire tests for web booking & auth flows.
- **Acceptance Criteria:** Full end-to-end customer journey works on web with responsive Tailwind UI.
- **Completion Status:** `NOT IMPLEMENTED`.

### Phase 11 — API Hardening & Testing (`NOT IMPLEMENTED`)
- **Objective:** Comprehensive `/api/v1/` contract tests, rate-limit verification, OpenAPI/Postman docs, and performance indexing review.
- **Dependencies:** Phases 1–10.
- **Features:** Full API test suite, N+1 query elimination, response caching, security regression checks.
- **Database Requirements:** Index tuning if needed (`daily_analytics` rollup job).
- **Expected Routes/Endpoints:** All `/api/v1/*` endpoints verified.
- **Tests:** Full PHPUnit suite passing with high coverage across auth, booking, payment, and RBAC.
- **Acceptance Criteria:** Zero unhandled 500s, verified rate limits, documented `/api/v1/` payloads for Flutter.
- **Completion Status:** `NOT IMPLEMENTED`.

### Phase 12 — Flutter Android Application (`NOT IMPLEMENTED`)
- **Objective:** Build Flutter Android Customer App (following the 5-screen reference UI) and Mistri Partner App consuming `/api/v1/`.
- **Dependencies:** Phase 11.
- **Features:** Dynamic login screen via `/api/v1/auth/config`, Home/Categories/Services/Mistri Listing/Booking screens, FCM push, subscription status view (and future Razorpay checkout when enabled).
- **Database Requirements:** None (consumes Laravel `/api/v1/`).
- **Expected Routes/Endpoints:** Consumes `/api/v1/*`.
- **Tests:** Flutter widget/integration tests + end-to-end staging API tests.
- **Acceptance Criteria:** Android APK builds cleanly and passes end-to-end booking & payment flows.
- **Completion Status:** `NOT IMPLEMENTED`.

### Phase 13 — Security Audit & Production Deployment (`NOT IMPLEMENTED`)
- **Objective:** Pre-production security audit, SSL/HTTPS, queue supervisor, automated backups, and production deployment.
- **Dependencies:** Phases 11–12.
- **Features:** `APP_ENV=production`, `APP_DEBUG=false`, queue worker + scheduler cron, daily DB/private-storage backups, log monitoring.
- **Database Requirements:** Production MySQL backup & forward-only migration verification.
- **Expected Routes/Endpoints:** Production health check `/up`.
- **Tests:** Security checklist verification (OWASP top 10, secret scan, permission boundary audit).
- **Acceptance Criteria:** Production checklist 100% signed off.
- **Completion Status:** `NOT IMPLEMENTED`.
