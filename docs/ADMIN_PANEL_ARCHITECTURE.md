# Mistri Da – Admin Panel Architecture (Phase 2)

**Status:** `FINALIZED` (Architecture) / `IMPLEMENTED` (Module 1: Admin Authentication & Bootstrap) / `NOT IMPLEMENTED` (Modules 2–10)  
**Technology Stack:** Laravel `12.75.0`, Blade, Livewire (`v4.4.11`), Tailwind CSS (`v4.0.0`), Vite (`v6.0.11`), MySQL (`mistri_da`)

---

## 1. Core Architectural Decisions (`FINALIZED`)

1. **Frontend & Reactivity:** Server-rendered **Laravel Blade** + **Livewire v4** + **Tailwind CSS v4** compiled with **Vite**. No React or Vue.
2. **Guard Isolation:**
   - **Admin Panel:** Uses Laravel's `web` session guard (`auth`, `EnsureActiveAdminUser`, `role:super_admin|admin|staff`).
   - **Mobile / Customer & Mistri APIs:** Continue using `auth:sanctum` with exact `ability:customer` / `ability:mistri` + Spatie `role:` middleware.
   - Users holding only `customer` or `mistri` roles are strictly blocked (`403`) from `/admin/*`.
3. **Admin Authentication & Session Security:**
   - Login via `email` + `password` (`POST /admin/login`).
   - Session ID regenerated on login (`$request->session()->regenerate()`).
   - Session invalidated & CSRF token regenerated on logout (`$request->session()->invalidate()`, `regenerateToken()`).
   - Active `UserStatus::Active` required on every request via `EnsureActiveAdminUser` middleware.
   - No hardcoded default admin account or password in seeders/code.
   - **Super Admin Bootstrap (`IMPLEMENTED`):** Interactive CLI Artisan command `php artisan mistri:create-super-admin` (`CreateSuperAdminCommand`) with hidden password input, strong password validation, duplicate-account confirmation guard, and zero hardcoded credentials.
4. **Database & Model Reuse Policy:**
   - Reuse existing Phase 1 models (`User`, `CustomerProfile`, `MistriProfile`, `AuthAuditLog`, `IntegrationSetting`, `UserDevice`, `OtpVerification`, Spatie `Role`/`Permission`).
   - Create new tables **only** when their corresponding module is implemented:
     - `system_settings` (Module 9)
     - `activity_logs` (Module 8 / audit trail)
     - `mistri_documents` (Module 5 KYC review)
     - `notifications` (Module 10 standard Laravel notification table)
   - Do **not** create `admin_profiles` unless a verified requirement makes it necessary.

---

## 2. Admin Panel Modules & Authorization Matrix

| # | Module | Route Prefix | Required Spatie Permission / Role | Primary Models / Tables |
| :---: | :--- | :--- | :--- | :--- |
| **1** | **Admin Authentication** *(`IMPLEMENTED`)* | `GET/POST /admin/login`, `POST /admin/logout`, `GET /admin` | `throttle:admin-login` / `admin.active` (`EnsureActiveAdminUser`) | `User`, `AuthAuditLog` |
| **2** | **Admin Dashboard** | `/admin` | `role:super_admin\|admin\|staff` | `User`, `CustomerProfile`, `MistriProfile`, `AuthAuditLog` |
| **3** | **Customer Management** | `/admin/customers*` | `customers.manage` | `User`, `CustomerProfile`, `UserDevice` |
| **4** | **Mistri Management** | `/admin/mistris*` | `mistris.manage` | `User`, `MistriProfile` |
| **5** | **Mistri Verification & Approval** | `/admin/mistris/{user}/verification` | `mistris.verify` | `MistriProfile`, `mistri_documents` *(new in module)*, `activity_logs` |
| **6** | **Staff Management** | `/admin/staff*` | `users.manage` | `User`, Spatie `Role` |
| **7** | **Roles & Permissions** | `/admin/roles*` | `roles.manage` | Spatie `Role`, `Permission` |
| **8** | **Admin Activity Logs** | `/admin/audit-logs` | `audit_logs.view` | `activity_logs` *(new in module)*, `AuthAuditLog` |
| **9** | **Website & Platform Settings** | `/admin/settings/*` | `auth.settings.manage` | `IntegrationSetting` (encrypted), `system_settings` *(new in module)* |
| **10** | **Notification Management** | `/admin/notifications` | `support.manage` / `auth.settings.manage` | `notifications` *(new in module)*, `system_settings` |

---

## 3. Security Boundaries (`FINALIZED`)

- **CSRF & XSS:** All Blade/Livewire forms enforce Laravel CSRF protection and automatic Blade escaping (`{{ }}`).
- **Secret Masking:** `IntegrationSetting.encrypted_credentials` is never passed to Livewire public properties or Blade views; UI shows `is_configured` and masked suffixes only, with overwrite-only secret inputs.
- **Auth Settings Lockout Guardrail:** Saving `Settings → Authentication Settings` rejects disabling all valid admin login methods.
- **Private KYC Access:** `mistri_documents` files live on Laravel's private `local` disk (`storage/app/private`) and are streamed only via an authorized `mistris.verify` controller.
- **Audit Trail:** All privileged Admin/Staff actions (KYC approvals, status changes, role assignments, settings updates) log to `activity_logs` / `auth_audit_logs`.
