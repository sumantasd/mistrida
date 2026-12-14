# Mistri Da – Admin Panel Development Plan (Phase 2)

**Status:** `FINALIZED` implementation sequence (`Phase 2.2`, `2.3`, `2.4.2`, `2.4.3.2`, `2.4.3.3`, `2.4.3.4`, `2.5` `IMPLEMENTED`; `Phase 2.4.3.5` Audit Logs UI & `Phase 2.6` `NOT IMPLEMENTED`)

---

## Phase 2.2 — Documentation & Frontend Setup (`IMPLEMENTED`)
- Create `docs/ADMIN_PANEL_ARCHITECTURE.md` & `docs/ADMIN_PANEL_DEVELOPMENT_PLAN.md`.
- Install `livewire/livewire` (`v4.4.11`), run `npm install` and `npm run build` (Tailwind CSS v4 + Vite).
- **No migrations or admin users created.**

## Phase 2.3 — Admin Authentication, Layout Shell & Super Admin Bootstrap (`IMPLEMENTED`)
- **Scope:** Module 1 (Admin Authentication).
- **Deliverables (`IMPLEMENTED`):**
  - `EnsureActiveAdminUser` middleware (`admin.active`: `web` session, `UserStatus::Active`, `hasAnyRole(['super_admin', 'admin', 'staff'])`).
  - `AdminAuthController` + `AdminLoginRequest` (`GET/POST /admin/login`, `POST /admin/logout`, `GET /admin` placeholder, session regeneration/invalidation, `AuthAuditService`, `throttle:admin-login`).
  - `php artisan mistri:create-super-admin` interactive CLI command (`CreateSuperAdminCommand`).
  - Responsive Tailwind CSS v4 Admin login Blade view (`resources/views/admin/auth/login.blade.php` + minimal `admin/dashboard.blade.php` placeholder).
  - Feature tests (`tests/Feature/AdminAuthTest.php`, `52` total tests / `381` assertions passing on SQLite `:memory:`).

## Phase 2.4.2 — Admin Dashboard Implementation (`IMPLEMENTED`)
- **Scope:** Module 2 (Admin Dashboard).
- **Deliverables (`IMPLEMENTED`):**
  - `app/Services/Admin/AdminDashboardService.php` (real KPI counts, `Asia/Kolkata` 7-day registration trends, masked-phone recent customers/mistris/pending mistris, permission-gated `auth_audit_logs`, explicit `Coming Soon` future modules).
  - `app/Livewire/Admin/Dashboard.php` (`App\Livewire\Admin\Dashboard`, `refreshData` action) & `resources/views/livewire/admin/dashboard.blade.php`.
  - Responsive SaaS shell (`resources/views/layouts/admin.blade.php`, `resources/views/admin/partials/sidebar.blade.php`, `resources/views/admin/partials/topbar.blade.php`) & `resources/views/admin/dashboard.blade.php`.
  - Feature tests (`tests/Feature/AdminDashboardTest.php`, 8 tests / 55 assertions).

## Phase 2.4.3.2 — Activity Logs Backend Foundation (`IMPLEMENTED`)
- **Scope:** Immutable administrative activity log backend (`activity_logs`).
- **Deliverables (`IMPLEMENTED`):**
  - Forward-only migration `2026_12_05_123000_create_activity_logs_table.php` (`actor_id`, `action`, `subject_type`, `subject_id`, `summary`, `old_values`, `new_values`, `ip_address`, `user_agent`, `created_at` only).
  - `app/Models/ActivityLog.php` (append-only immutability guard blocking `update`/`delete`).
  - `app/Services/Admin/ActivityLogger.php` (explicit allowlist + sensitive-key exclusion + safe missing-actor handling).
  - Feature tests (`tests/Feature/AdminActivityLogTest.php`, 6 tests / 20 assertions).

## Phase 2.4.3.3 — Staff Management (`IMPLEMENTED`)
- **Scope:** Module 6 (Staff Management).
- **Deliverables (`IMPLEMENTED`):**
  - `app/Policies/StaffPolicy.php` & `app/Services/Admin/StaffManagementService.php` (RBAC hierarchy, last-`super_admin` & self-lockout protection with `lockForUpdate()`, customer/mistri exclusion, database session invalidation, `ActivityLogger` integration for `staff.created`, `staff.updated`, `staff.status_changed`).
  - `app/Livewire/Admin/Staff/Index.php`, `resources/views/admin/staff/index.blade.php`, `resources/views/livewire/admin/staff/index.blade.php` (search, role/status filters, pagination, create/edit/detail/confirmation modals, Mistri Da Navy `#092D55` & Orange `#FF7900` branding).
  - Route `GET /admin/staff` (`admin.staff.index`) & active sidebar navigation.
  - Feature tests (`tests/Feature/AdminStaffManagementTest.php`, 6 tests / 48 assertions).

## Phase 2.4.3.4 — Roles & Permissions Management (`IMPLEMENTED`)
- **Scope:** Module 7 (Roles & Permissions).
- **Deliverables (`IMPLEMENTED`):**
  - `app/Policies/RolePolicy.php` & `app/Services/Admin/RbacManagementService.php` (custom role permission profiles, `super_admin`/`customer`/`mistri` locked, critical permission & self-lockout protection, `PermissionRegistrar::forgetCachedPermissions()`, `ActivityLogger` events `role.created`, `role.updated`, `role.permissions_updated`, `role.deleted`).
  - `app/Livewire/Admin/Roles/Index.php`, `resources/views/admin/roles/index.blade.php`, `resources/views/livewire/admin/roles/index.blade.php` (role listing, grouped permission matrix, detail/edit/delete modals, Mistri Da Navy `#092D55` & Orange `#FF7900` branding).
  - Route `GET /admin/roles` (`admin.roles.index`) & active sidebar navigation (`EnsureActiveAdminUser` unchanged).
  - Feature tests (`tests/Feature/AdminRbacTest.php`, 6 tests / 39 assertions).

## Phase 2.4.3.5+ — Audit Logs UI (`NOT IMPLEMENTED`)
- **Scope:** Module 8 UI.
- **Deliverables:**
  - Livewire `Admin\AuditLogs\Index` (`activity_logs` + `auth_audit_logs` viewer).

## Phase 2.5 — Customer, Mistri & Verification Management (`IMPLEMENTED`)
- **Scope:** Modules 3, 4, 5.
- **Deliverables (`IMPLEMENTED`):**
  - Migrations `2026_12_05_200000_create_mistri_documents_table.php` and `2026_12_05_200100_add_kyc_review_fields_and_history_to_mistris.php` (`MistriDocument`, `MistriVerificationLog`, private `local` disk).
  - `CustomerManagementService`, `MistriManagementService`, `KycManagementService`, and `/api/v1/admin/*` endpoints.
  - Livewire `Admin\Customers\Index/Show`, `Admin\Mistris\Index/Show`, `Admin\Kyc\Index/Show`, `KycDocumentController`, expandable sidebar submenus.
  - Feature tests (`tests/Feature/Phase25ManagementTest.php`, 5 tests / 75 assertions).

## Phase 2.5.1 — Mistri Operations Submenus (`IMPLEMENTED`)
- **Scope:** Module 4 submenus (`Categories`, `Skills`, `Availability`, `Service Areas`, `Performance`).
- **Deliverables (`IMPLEMENTED`):**
  - Migrations `2026_12_05_210000` & `2026_12_05_210100` (`service_categories`, `mistri_categories`, `skills`, `mistri_skills`, `mistri_availabilities`, `mistri_unavailable_dates`, `cities`, `service_areas`, `mistri_service_areas`).
  - `MistriOperationsService`, `MistriPerformanceService`, `Admin\Mistris\{Categories,Skills,Availability,ServiceAreas,Performance}`, `Mistris\Show` integration, and `/api/v1/mistri/*` self-service endpoints.
  - Feature tests (`tests/Feature/Phase251MistriOperationsTest.php`, 3 tests / 47 assertions).

## Phase 2.6 — Services Management (`IMPLEMENTED`)
- **Scope:** Categories, Subcategories, Services, INR Pricing & History, Add-ons, FAQs, Admin & Public Catalog APIs.
- **Deliverables (`IMPLEMENTED`):**
  - Migration `2026_12_05_220000_create_services_catalog_tables.php` (`services`, `service_pricing_histories`, `service_addons`, `service_addon_assignments`, `service_faqs`) + `services.manage`, `service_categories.manage`, `service_pricing.manage` permissions.
  - `ServiceCatalogService`, `Admin\Services\{Categories,Subcategories,Index,Show,Pricing,Addons,Faqs}`, 8 working sidebar links, `/api/v1/admin/services*`, and `/api/v1/services*`.
  - Feature tests (`tests/Feature/Phase26ServicesManagementTest.php`, 3 tests / 47 assertions).

## Phase 2.7 — Booking Management (`IMPLEMENTED`)
- **Scope:** Customer-selected Mistri bookings, 60-min timeout scheduler, pricing snapshots, private attachments, consent-based reassignment, Admin 11-item submenu, Customer/Mistri/Admin APIs.
- **Deliverables (`IMPLEMENTED`):**
  - `config/booking.php`, `App\Enums\BookingStatus`, migration `2026_12_05_230000_create_bookings_module_tables.php` (`bookings`, `booking_addons`, `booking_attachments`, `booking_status_histories`, `booking_reassignments` + 7 `bookings.*` permissions).
  - `BookingSettingsService`, `BookingService`, `ExpirePendingBookingsCommand` (`bookings:expire-pending` scheduled every minute).
  - `Admin\Bookings\{Index,Show,Assignments}`, `BookingAttachmentController`, and `/api/v1/{customer,mistri,admin}/bookings*`.
  - Feature tests (`tests/Feature/Phase27BookingManagementTest.php`, 4 tests / 47 assertions).

## Phase 2.8 — Payments & Finance Management (`IMPLEMENTED`)
- **Scope:** Cash on Service workflow, payment transaction ledger, configurable commission rules, immutable Mistri earnings snapshots, Mistri payout requests & manual settlement, refund tracking, disabled-by-default Razorpay gateway configuration, financial reports & settings, 10-item Admin submenu, Customer/Mistri/Admin APIs.
- **Deliverables (`IMPLEMENTED`):**
  - `PaymentMethod`, `PaymentStatus`, migration `2026_12_05_240000_create_payments_and_finance_tables.php` (`payments`, `payment_transactions`, `commission_rules`, `mistri_payouts`, `payout_transactions`, `mistri_earnings`, `refunds`, `system_settings` + 13 finance permissions).
  - `FinanceService`, `CustomerPaymentController`, `MistriFinanceController`, `AdminFinanceController`, and 11 Livewire `Admin\Finance\*` components.
  - Feature tests (`tests/Feature/Phase28FinanceManagementTest.php`, 5 tests / 69 assertions).

## Phase 2.8.1 — Multi-Payment Gateway Integration & Central Switching (`IMPLEMENTED`)
- **Scope:** Provider-independent `PaymentGatewayInterface`, `PhonePeGateway` (initial preferred), `CashfreeGateway`, `RazorpayGateway`, central active gateway switching, `GatewayConfigService` history/rollback, `OnlinePaymentService`, webhook verification & idempotency, public payment config API.
- **Deliverables (`IMPLEMENTED`):**
  - Migration `2026_12_05_250000_create_multi_gateway_tables.php` (`payments` gateway columns, `integration_setting_histories`, `payment_webhook_logs`, `payments.gateway.*` permissions).
  - `PaymentWebhookController`, `AdminGatewayController`, upgraded Livewire `Admin\Finance\Gateway`, and `tests/Feature/Phase281MultiGatewayTest.php` (`3` tests / `50` assertions).

## Phase 2.6 — Platform Settings & Notification Management (`NOT IMPLEMENTED`)
- **Scope:** Modules 9, 10.
- **Deliverables:**
  - Migrations for `system_settings` and `notifications`.
  - Livewire `Admin\Settings\Authentication` (manages `IntegrationSetting` with masked secrets & lockout guardrail) & `Platform` (`system_settings` for 1-hr booking expiry, OTP policy, etc.).
  - Livewire `Admin\Notifications\Index` (admin alerts & notification toggles).
