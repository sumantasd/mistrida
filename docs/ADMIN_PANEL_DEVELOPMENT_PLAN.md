# Mistri Da – Admin Panel Development Plan (Phase 2)

**Status:** `PROPOSED` implementation sequence (`Phase 2.2` preparation `IMPLEMENTED`; `Phase 2.3+` `NOT IMPLEMENTED`)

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

## Phase 2.4 — Admin Dashboard, Activity Logs & Staff/RBAC (`NOT IMPLEMENTED`)
- **Scope:** Modules 2, 6, 7, 8.
- **Deliverables:**
  - Migration for `activity_logs` + `ActivityLog` model & `ActivityLogger` service.
  - Livewire `Admin\Dashboard` (KPI cards + recent logs).
  - Livewire `Admin\Staff\Index` (create/edit/deactivate `admin`/`staff` users, no `admin_profiles` table unless required).
  - Livewire `Admin\Roles\Index` (Spatie permission matrix with `super_admin` lockout protection).
  - Livewire `Admin\AuditLogs\Index` (`activity_logs` + `auth_audit_logs` viewer).

## Phase 2.5 — Customer, Mistri & Verification Management (`NOT IMPLEMENTED`)
- **Scope:** Modules 3, 4, 5.
- **Deliverables:**
  - Migration for `mistri_documents` + `MistriDocument` model (private `local` disk).
  - Livewire `Admin\Customers\Index` & `Show` (status management, `CustomerProfile`, device count).
  - Livewire `Admin\Mistris\Index`, `Show`, and `Verification` (approve/reject/suspend KYC, `verified_by`/`verified_at`, private document streaming controller).

## Phase 2.6 — Platform Settings & Notification Management (`NOT IMPLEMENTED`)
- **Scope:** Modules 9, 10.
- **Deliverables:**
  - Migrations for `system_settings` and `notifications`.
  - Livewire `Admin\Settings\Authentication` (manages `IntegrationSetting` with masked secrets & lockout guardrail) & `Platform` (`system_settings` for 1-hr booking expiry, OTP policy, etc.).
  - Livewire `Admin\Notifications\Index` (admin alerts & notification toggles).
