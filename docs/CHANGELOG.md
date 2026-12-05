# Mistri Da – Changelog

All notable planning, architecture, and development changes are recorded here.

---

## [Phase 2 – Step 2.3 Admin Authentication & Super Admin Bootstrap] – 2026-12-05
### Added / Updated
- Created `EnsureActiveAdminUser` middleware (`admin.active` alias in `bootstrap/app.php`), `AdminLoginRequest`, `AdminAuthController`, and `admin-login` rate limiter (`5/min` per IP+email, `20/hr` per IP).
- Registered `/admin/login`, `/admin/logout`, and `/admin` placeholder routes in `routes/web.php` using `web` session guard.
- Created responsive Tailwind CSS v4 Admin login view (`resources/views/admin/auth/login.blade.php`) and minimal logout placeholder (`resources/views/admin/dashboard.blade.php`).
- Created interactive CLI command `php artisan mistri:create-super-admin` (`CreateSuperAdminCommand`) without executing it against `mistri_da`.
- Created `tests/Feature/AdminAuthTest.php` (`52` total tests, `381` assertions passing on SQLite `:memory:`).
- Updated `docs/ADMIN_PANEL_ARCHITECTURE.md`, `docs/ADMIN_PANEL_DEVELOPMENT_PLAN.md`, and `docs/TASK_TRACKER.md`.

---

## [Phase 2 – Step 2.2 Admin Architecture Docs & Frontend Setup] – 2026-12-05
### Added / Installed
- Created `docs/ADMIN_PANEL_ARCHITECTURE.md` and `docs/ADMIN_PANEL_DEVELOPMENT_PLAN.md`.
- Installed `livewire/livewire` (`v4.4.11`) via Composer (Laravel `12.75.0` preserved).
- Ran `npm install` and `npm run build` (Vite `v6.0.11` + Tailwind CSS `v4.0.0`).
- Updated `docs/TASK_TRACKER.md` (preserving Phase 1 Step 5C checkpoint `ddf00ab`).

---

## [Phase 1 – Step 5C.3 Device Concurrency Fix & Regression Tests] – 2026-12-05
### Added / Updated
- Created pre-migration backup `storage/app/private/backup_mistri_da_20261205_114041.sql` (`26,514` bytes).
- Created and executed forward-only migration `2026_12_05_114100_add_unique_user_device_platform_index_to_user_devices_table` adding `UNIQUE(user_id, device_id, platform)` (`user_devices_user_device_platform_unique`) on `mistri_da` (`13/13` `[Ran]`).
- Updated `DeviceService` to recover safely from concurrent `fcm_token_hash` and `user_devices_user_device_platform_unique` violations without leaking SQL details.
- Added 3 regression tests in `tests/Feature/DeviceApiTest.php` (`45` total tests, `283` assertions passing on SQLite `:memory:`).
- Updated `docs/API_ARCHITECTURE.md`, `docs/SECURITY_ARCHITECTURE.md`, `docs/DATABASE_MIGRATION_PLAN.md`, and `docs/TASK_TRACKER.md`.

---

## [Phase 1 – Step 5C.2 Secure Device Management API] – 2026-12-05
### Added / Updated
- Created `App\Enums\DevicePlatform` (`android`, `ios`, `web`), `App\Policies\UserDevicePolicy`, `App\Http\Resources\Api\V1\UserDeviceResource`, `App\Services\Auth\DeviceService`, `StoreDeviceRequest`, `UpdateDeviceRequest`, and `DeviceController`.
- Updated `App\Models\UserDevice` with `$hidden = ['fcm_token', 'fcm_token_hash']` and `DevicePlatform` cast.
- Registered `UserDevicePolicy`, `device-write` rate limiter (`30/min`), and `/api/v1/auth/devices*` routes (`GET`, `POST`, `PATCH`, `DELETE /{device}`, `DELETE /`).
- Created `tests/Feature/DeviceApiTest.php` (`42` total tests, `259` assertions passing on SQLite `:memory:`).
- Updated `docs/API_ARCHITECTURE.md`, `docs/SECURITY_ARCHITECTURE.md`, and `docs/TASK_TRACKER.md`.

---

## [Phase 1 – Step 5B Git Checkpoint] – 2026-12-05
### Recorded
- Created local Git checkpoint commit `5193e6f` (`feat: implement secure customer and mistri authentication`, 17 files) with `35 passed (200 assertions)` on SQLite `:memory:` and `12/12` MySQL migrations intact.

---

## [Phase 1 – Step 5B Security Fixes] – 2026-12-05
### Fixed & Verified
- Added `OtpService::verifyAndConsume()` so OTP consumption and registration/login execute in one atomic transaction (failed OTP attempts still commit, while callback failures roll back OTP consumption).
- Replaced `customer:*` / `mistri:*` with exact Sanctum abilities `customer` / `mistri`, registered `ability` and `abilities` middleware in `bootstrap/app.php`, and applied `ability:customer` / `ability:mistri` alongside `role:customer` / `role:mistri` on `/api/v1/customer` and `/api/v1/mistri` route groups.
- Added bounded savepoint retry (5 attempts) for `MistriProfile.provider_code` unique collisions in `AuthService`.
- Created `tests/Feature/AuthSecurityRegressionTest.php` (`35` total tests, `200` assertions passing on SQLite `:memory:`).
- Updated `docs/API_ARCHITECTURE.md`, `docs/SECURITY_ARCHITECTURE.md`, and `docs/TASK_TRACKER.md`.

---

## [Phase 1 – Step 5B Customer & Mistri Registration/Login] – 2026-12-05
### Added / Updated
- Created `App\Services\Auth\AuthService` handling atomic OTP-verified Customer/Mistri registration, role-isolated Customer/Mistri login, current-token logout, and secret-free public auth config.
- Created `CustomerRegisterRequest`, `MistriRegisterRequest`, `PhoneOtpLoginRequest`, and `AuthController` (`GET /api/v1/auth/config`, `POST /register/customer`, `POST /register/mistri`, `POST /login/customer`, `POST /login/mistri`, `POST /logout`) in `routes/api/v1/auth.php`.
- Added `auth-register` and `auth-login` rate limiters in `AppServiceProvider`.
- Created `tests/Feature/AuthApiTest.php` (`29` total tests, `173` assertions passing on isolated SQLite `:memory:`).
- Updated `docs/API_ARCHITECTURE.md`, `docs/SECURITY_ARCHITECTURE.md`, and `docs/TASK_TRACKER.md`.

---

## [Phase 1 – Step 5A Checkpoint] – 2026-12-05
### Recorded
- Created local Git checkpoint commit `7288f90` (`feat: implement secure otp authentication api`, 11 files) with `24 passed (121 assertions)` on SQLite `:memory:` and `12/12` MySQL migrations intact.

---

## [Phase 1 – Step 5A Authentication OTP API] – 2026-12-05
### Added / Updated
- Created `app/Support/PhoneNumber.php` for Indian 10-digit and E.164 phone normalization.
- Created `RequestOtpRequest`, `VerifyOtpRequest`, and `OtpController` (`POST /api/v1/auth/otp/request`, `POST /api/v1/auth/otp/verify`) in `routes/api/v1/auth.php`.
- Configured `otp-request` (5/min per IP+phone, 20/hr per IP) and `otp-verify` (10/min per IP+phone, 30/hr per IP) rate limiters in `AppServiceProvider`.
- Created `tests/Feature/OtpApiTest.php` (`24` total tests, `121` assertions passing on SQLite `:memory:`).
- Updated `docs/API_ARCHITECTURE.md`, `docs/SECURITY_ARCHITECTURE.md`, and `docs/TASK_TRACKER.md`.

---

## [Phase 1 – Step 4C OTP Security Review & Git Checkpoint] – 2026-12-05
### Recorded
- Completed security review of Step 4B OTP foundation (no plaintext OTP storage/logging, no hardcoded credentials, `.env` & backup SQL ignored).
- Created local Git checkpoint commit `a6644d7` (`feat: implement secure otp service foundation`, 15 files) with `17 passed (73 assertions)` on SQLite `:memory:` and `12/12` MySQL migrations intact.

---

## [Phase 1 – Step 4B Secure OTP & Auth Services] – 2026-12-05
### Added / Updated
- Added `config/otp.php` (6-digit OTP, 300s expiry, 60s cooldown, 5 max attempts, `development` driver).
- Created `OtpProviderInterface`, `OtpDeliveryResult`, `DevelopmentOtpProvider` (safe non-sending driver, zero plaintext OTP logging), and `OtpProviderFactory` (bound in `AppServiceProvider`).
- Created `OtpService` (CSPRNG `random_int`, `Hash::make`/`Hash::check`, transaction + `lockForUpdate()`, cooldown enforcement, superseding previous OTPs, delivery-failure invalidation) and `AuthAuditService` (masked identifiers in `auth_audit_logs`).
- Created OTP exceptions (`OtpCooldownException`, `OtpDeliveryException`, `OtpVerificationException`) and `tests/Feature/OtpServiceTest.php` (`17` total tests, `73` assertions passing on SQLite `:memory:`).
- Updated `docs/SECURITY_ARCHITECTURE.md` and `docs/TASK_TRACKER.md`.

---

## [Phase 1 – Step 4A Git Checkpoint] – 2026-12-05
### Recorded
- Created local Git checkpoint commit `c1475fb` (`feat: complete mistri da database foundation`, 46 files) covering Sanctum, Spatie Permission, Phase 1 migrations, models, enums, `RoleAndPermissionSeeder`, `/api/v1/` foundation, SQLite tests (`10 passed`), and Phase 1 documentation.

---

## [Phase 1 – Step 3C MySQL Migration & RBAC Seeder] – 2026-12-05
### Executed & Verified
- Executed `php artisan migrate --force` on `mistri_da` (`10.11.16-MariaDB`): all 9 pending migrations ran cleanly in Batch 2 (`12/12` `[Ran]`, `21` total tables).
- Executed `php artisan db:seed --class=RoleAndPermissionSeeder --force`: seeded 5 roles (`super_admin`, `admin`, `staff`, `customer`, `mistri`) and 15 baseline permissions with `0` users assigned.
- Verified `php artisan test` (`10 passed`, `42 assertions` on SQLite `:memory:`) and updated `docs/MYSQL_PRE_MIGRATION_AUDIT.md` and `docs/TASK_TRACKER.md`.

---

## [Phase 1 – Step 3C Backup & Verification] – 2026-12-05
### Added / Verified
- Created timestamped MySQL backup `storage/app/private/backup_mistri_da_20261205_110524.sql` (`8,652` bytes, SHA-256 `457CC1D8F9BDE49F7D0F90F48C7CADD84B1B580385D819A815DE10BAD94B1E97`).
- Verified all 9 existing table definitions, complete dump footer, and Git exclusion (`git check-ignore`).
- Documented backup verification and safe temporary-database restore steps in `docs/MYSQL_PRE_MIGRATION_AUDIT.md` and updated `docs/TASK_TRACKER.md`.

---

## [Phase 1 – Step 3C MySQL Pre-Migration Safety Audit] – 2026-12-05
### Audited
- Performed read-only safety audit of MySQL/MariaDB (`10.11.16-MariaDB`, `mistri_da`), all 9 existing tables (`users` has `0` rows), all 9 pending migrations, `mysqldump.exe` availability, and SQLite `:memory:` test isolation (`10 passed`).
- Created `docs/MYSQL_PRE_MIGRATION_AUDIT.md` (`SAFE TO PROCEED`) and updated `docs/TASK_TRACKER.md`.

---

## [Phase 1 – Step 3B Database Foundation Implementation] – 2026-12-05
### Added / Updated
- Created 5 PHP Backed Enums in `app/Enums/` (`UserStatus`, `MistriVerificationStatus`, `OtpChannel`, `OtpPurpose`, `AuthAuditStatus`).
- Created 7 forward-only migrations (`2026_12_05_105801`–`105807`) for `users` extension, `customer_profiles`, `mistri_profiles`, `otp_verifications`, `auth_audit_logs`, `user_devices` (`fcm_token` TEXT + `fcm_token_hash` CHAR(64) UNIQUE), and `integration_settings`.
- Updated `App\Models\User` and created `CustomerProfile`, `MistriProfile`, `OtpVerification`, `AuthAuditLog`, `UserDevice`, and `IntegrationSetting` (with `encrypted:array` + `$hidden` credentials).
- Created idempotent `database/seeders/RoleAndPermissionSeeder.php` for the 5 core roles (`super_admin`, `admin`, `staff`, `customer`, `mistri`) and baseline permissions.
- Created `tests/Feature/DatabaseFoundationTest.php` and verified all 10 tests (`42` assertions) pass on isolated SQLite `:memory:` without touching MySQL `mistri_da`.
- Updated `docs/DATABASE_MIGRATION_PLAN.md`, `docs/DATABASE_ARCHITECTURE.md`, `docs/SECURITY_ARCHITECTURE.md`, and `docs/TASK_TRACKER.md`.

---

## [Phase 1 – Step 3A Database Migration Plan] – 2026-12-05
### Added / Updated
- Created `docs/DATABASE_MIGRATION_PLAN.md` detailing the forward-only Phase 1 migration order, columns, types, nullability, defaults, FKs, indexes, Sanctum token lifecycle, Spatie RBAC alignment, and SQLite vs MySQL compatibility considerations.
- Updated `docs/DATABASE_ARCHITECTURE.md` and `docs/TASK_TRACKER.md` to link the Phase 1 migration plan and distinguish published pending package migrations from unimplemented domain migrations.

---

## [Phase 1 – Step 2 Package Setup & API Foundation] – 2026-12-05
### Added / Configured
- Enabled isolated SQLite `:memory:` testing in `phpunit.xml` (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`).
- Installed `laravel/sanctum` (`v4.5.0`) via `php artisan install:api --without-migration-prompt` and `spatie/laravel-permission` (`v8.5.2`), publishing `config/sanctum.php`, `config/permission.php`, and package migrations (not yet run).
- Added `HasApiTokens` and `HasRoles` traits to `App\Models\User`.
- Registered Spatie middleware aliases (`role`, `permission`, `role_or_permission`) and `/api/*` JSON exception rendering in `bootstrap/app.php`.
- Created `app/Http/Controllers/Api/V1/BaseApiController.php` and modular `/api/v1/` route files under `routes/api/v1/` (`auth.php`, `customer.php`, `mistri.php`, `services.php`, `bookings.php`, `subscriptions.php`, `notifications.php`) wired into `routes/api.php` with `/api/v1/health`.
- Updated `docs/API_ARCHITECTURE.md`, `docs/DEVELOPMENT_ROADMAP.md`, and `docs/TASK_TRACKER.md`.

---

## [Phase 1 – Step 1 Inspection] – 2026-12-05
### Inspected
- Completed Phase 1 Step 1 read-only inspection of Laravel `12.75.0`, PHP `8.4.27`, `composer.json`/`composer.lock`, `User` model, `config/auth.php`, `bootstrap/app.php`, `phpunit.xml`, and `mistri_da` migration status.
- Updated `docs/TASK_TRACKER.md` to record Phase 1 Step 1 inspection (`IMPLEMENTED`) while keeping Phase 1 implementation `NOT IMPLEMENTED`.

---

## [Phase 0 – Consistency Audit] – 2026-12-05
### Fixed
- `docs/MISTRI_DA_ARCHITECTURE.md`: Reordered Section `5.3` (`Booking Status Lifecycle`) before `5.4` and `5.5`; synced Section 8 database overview with `customer_membership_tier`, `priority_level`, `is_premium_only`, `is_priority_support`, and Module 31 subscription tables; synced Section 9 API endpoints with subscription routes, priority queue ordering, and `[FUTURE]` payment markers.
- `docs/DATABASE_ARCHITECTURE.md` & `README.md`: Updated module count from 30 to 31, added `subscription_plans` to the soft-delete summary list, and clarified `payments` in-app booking payment as `FUTURE` / inactive in initial release.
- `docs/DEVELOPMENT_ROADMAP.md` & `docs/TASK_TRACKER.md`: Updated Phase 0 status to `COMPLETED` (reflecting commit `59cb64d`), removed stale `awaiting initial commit` note, and marked Flutter Razorpay checkout in Phase 12 as `FUTURE`.

---

## [Phase 0 – Documentation Update] – 2026-12-05 (Premium Subscription & Booking Priority)
### Updated
- `docs/MISTRI_DA_ARCHITECTURE.md`: Added finalized Customer Premium Subscription rules, Premium benefits, Free vs. Premium booking priority rules, booking/subscription payment rules, and Admin subscription/priority modules.
- `docs/DATABASE_ARCHITECTURE.md`: Added Module 31 (`subscription_plans`, `customer_subscriptions`, `subscription_payment_transactions`) and priority/membership/exclusive-offer/priority-support fields on `bookings`, `offers`, and `support_tickets`.
- `docs/API_ARCHITECTURE.md`: Added `/api/v1/subscriptions/plans`, `/api/v1/customer/subscription*`, priority queue ordering on Mistri bookings, and marked in-app booking payment as `FUTURE`.
- `docs/DEVELOPMENT_ROADMAP.md` & `docs/TASK_TRACKER.md`: Updated Phase 6 and Phase 8 scope and status tags (`IMPLEMENTED`, `NOT IMPLEMENTED`, `FINALIZED`, `PROPOSED`, `FUTURE`, `PENDING INTEGRATION`).

---

## [Phase 0] – 2026-12-05 (Preparation & Documentation)
### Added
- Initialized Git repository in `C:\Projects\Mistrida` (no files staged or committed pending user approval).
- Created Phase 0 documentation suite:
  - `docs/DEVELOPMENT_ROADMAP.md`
  - `docs/TASK_TRACKER.md`
  - `docs/CHANGELOG.md`
  - `docs/DATABASE_ARCHITECTURE.md`
  - `docs/API_ARCHITECTURE.md`
  - `docs/SECURITY_ARCHITECTURE.md`
  - `docs/DEVELOPMENT_RULES.md`

### Updated
- Updated `README.md` with Mistri Da project overview, stack, and documentation links.
- Updated `docs/MISTRI_DA_ARCHITECTURE.md` to cross-reference the specialized Phase 0 documents and preserve all finalized/proposed decisions.

---

## [Environment Setup] – 2026-12-05
### Configured
- Configured `.env` for Mistri Da local MySQL (`mistri_da` on `127.0.0.1:3306`) and `APP_FAKER_LOCALE=en_IN`.
- Configured `config/app.php` timezone to `Asia/Kolkata`.
- Ran initial Laravel base migrations (Batch 1: `users`, `cache`, `jobs` migration files).
