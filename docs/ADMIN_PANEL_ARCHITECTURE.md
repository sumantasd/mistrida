# Mistri Da – Admin Panel Architecture (Phase 2)

**Status:** `FINALIZED` (Architecture) / `IMPLEMENTED` (Modules 1–7 & Module 8 Backend) / `NOT IMPLEMENTED` (Module 8 UI, Modules 9–10)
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
| **2** | **Admin Dashboard** *(`IMPLEMENTED`)* | `GET /admin` (`admin.dashboard`) | `admin.active` (`EnsureActiveAdminUser`) + role/permission view gating | `AdminDashboardService`, `App\Livewire\Admin\Dashboard`, `User`, `CustomerProfile`, `MistriProfile`, `AuthAuditLog` |
| **3** | **Customer Management** *(`IMPLEMENTED`)* | `GET /admin/customers`, `/admin/customers/{user}` | `admin.active` + `permission:customers.manage` | `CustomerManagementService`, `Admin\Customers\Index/Show`, `User`, `CustomerProfile`, `UserDevice` |
| **4** | **Mistri Management** *(`IMPLEMENTED`)* | `GET /admin/mistris`, `/admin/mistris/{user}`, `/categories`, `/skills`, `/availability`, `/service-areas`, `/performance` | `admin.active` + `permission:mistris.manage` | `MistriManagementService`, `MistriOperationsService`, `MistriPerformanceService`, `User`, `MistriProfile`, `ServiceCategory`, `Skill`, `MistriAvailability`, `ServiceArea` |
| **4B** | **Services Management** *(`IMPLEMENTED`)* | `GET /admin/services/*` (`categories`, `subcategories`, `index`, `show`, `pricing`, `addons`, `faqs`) | `admin.active` + `permission:service_categories.manage\|services.manage\|service_pricing.manage` | `ServiceCatalogService`, `ServiceCategory`, `Service`, `ServicePricingHistory`, `ServiceAddon`, `ServiceFaq` |
| **4C** | **Booking Management** *(`IMPLEMENTED`)* | `GET /admin/bookings`, `/admin/bookings/assignments`, `/admin/bookings/{booking}`, `/attachments/{attachment}` | `admin.active` + `permission:bookings.view\|bookings.history.view` | `BookingService`, `BookingSettingsService`, `Admin\Bookings\{Index,Show,Assignments}`, `Booking`, `BookingAddon`, `BookingAttachment`, `BookingStatusHistory`, `BookingReassignment` |
| **4D** | **Payments & Finance** *(`IMPLEMENTED`)* | `GET /admin/finance/*` (`transactions`, `payments`, `cash-on-service`, `gateway`, `earnings`, `commissions`, `payouts`, `refunds`, `reports`, `settings`) | `admin.active` + granular `payments.*\|payments.gateway.*\|commission.*\|earnings.view\|payouts.*\|refunds.*\|financial_reports.view\|financial_settings.manage` | `FinanceService`, `GatewayConfigService`, `OnlinePaymentService`, `Admin\Finance\*`, `Payment`, `IntegrationSetting`, `IntegrationSettingHistory`, `PaymentWebhookLog` |
| **5** | **Mistri Verification & Approval** *(`IMPLEMENTED`)* | `GET /admin/kyc`, `/admin/kyc/{mistriProfile}`, `/admin/kyc/documents/{document}` | `admin.active` + `permission:mistris.verify` | `KycManagementService`, `Admin\Kyc\Index/Show`, `KycDocumentController`, `MistriDocument`, `MistriVerificationLog` |
| **6** | **Staff Management** *(`IMPLEMENTED`)* | `GET /admin/staff` (`admin.staff.index`) | `admin.active` + `permission:users.manage` + `StaffPolicy` | `StaffManagementService`, `App\Livewire\Admin\Staff\Index`, `User`, Spatie `Role`, `ActivityLog` |
| **7** | **Roles & Permissions** *(`IMPLEMENTED`)* | `GET /admin/roles` (`admin.roles.index`) | `admin.active` + `permission:roles.manage` + `RolePolicy` | `RbacManagementService`, `App\Livewire\Admin\Roles\Index`, Spatie `Role`, `Permission`, `ActivityLog` |
| **8** | **Admin Activity Logs** *(`IMPLEMENTED`)* | `GET /admin/audit-logs` (`?tab=activity\|auth`) | `admin.active` + `permission:audit_logs.view` | `AuditLogQueryService`, `Admin\AuditLogs\Index`, `ActivityLog`, `AuthAuditLog` |
| **9** | **Website & Platform Settings** *(`IMPLEMENTED`)* | `GET /admin/settings` (`?tab=general\|booking\|auth_otp\|integrations`) | `admin.active` + `permission:auth.settings.manage` | `SystemSettingsService`, `Admin\Settings\Index`, `SystemSetting`, `IntegrationSetting` (encrypted) |
| **9B** | **Location Management** *(`IMPLEMENTED`)* | `GET /admin/locations/{cities,service-areas}` | `admin.active` + `permission:locations.manage` | `LocationManagementService`, `Admin\Locations\{Cities,ServiceAreas}`, `City`, `ServiceArea`, `mistri_service_areas` |
| **10** | **Notification Management** *(`IMPLEMENTED`)* | `GET /admin/notifications` (`?tab=all\|send\|templates\|logs\|settings`) | `admin.active` + `permission:notifications.{view,send,templates.manage,settings.manage}` | `NotificationManagementService`, `Admin\Notifications\Index`, `notifications`, `NotificationTemplate`, `NotificationDeliveryLog` |
| **11** | **Reviews & Ratings** *(`IMPLEMENTED`)* | `GET /admin/reviews` (`?tab=all\|pending\|flagged\|analytics\|history`) | `admin.active` + `permission:reviews.{view,moderate,manage}` | `ReviewManagementService`, `Admin\Reviews\Index`, `Review`, `ReviewModerationLog`, `MistriProfile` |
| **12** | **Customer Support** *(`IMPLEMENTED`)* | `GET /admin/support`, `/admin/support/{ticket}`, `/attachments/{attachment}` | `admin.active` + `permission:support.{view,manage,assign,escalate}` | `SupportManagementService`, `Admin\Support\{Index,Show}`, `SupportTicket`, `SupportTicketMessage`, `SupportTicketAttachment`, `SupportTicketStatusHistory` |
| **13** | **Offers & Marketing** *(`IMPLEMENTED`)* | `GET /admin/offers` (`?tab=offers\|create\|redemptions\|campaigns\|banners\|analytics`) | `admin.active` + `permission:offers.{view,manage}\|campaigns.manage\|banners.manage` | `OffersMarketingService`, `Admin\Offers\Index`, `Offer`, `OfferRedemption`, `MarketingCampaign`, `PromotionalBanner` |
| **14** | **Subscriptions** *(`IMPLEMENTED`)* | `GET /admin/subscriptions` (`?tab=all\|plans\|active\|expiring\|expired\|payments\|settings`) | `admin.active` + `permission:subscriptions.{view,manage,plans.manage,activate_manual,settings.manage}` | `SubscriptionService`, `OnlinePaymentService`, `Admin\Subscriptions\Index`, `SubscriptionPlan`, `CustomerSubscription`, `SubscriptionHistory` |
| **15** | **Reports & Analytics** *(`IMPLEMENTED`)* | `GET /admin/reports` (`?tab=overview\|bookings\|revenue\|customers\|mistris\|services\|payments\|subscriptions\|offers\|support_reviews\|export`), `GET /admin/reports/export` | `admin.active` + `permission:reports.view` (`reports.export` for CSV) | `ReportsAnalyticsService`, `Admin\Reports\Index`, `AdminReportController` |
| **16** | **Website & CMS** *(`IMPLEMENTED`)* | `GET /admin/website` (`?tab=dashboard\|homepage\|pages\|navigation\|footer\|banners\|media\|testimonials\|seo\|inquiries\|settings`) | `admin.active` + `permission:website.{view,manage,publish,media.manage,seo.manage,inquiries.manage}` | `WebsiteCmsService`, `Admin\Website\Index`, `CmsPage`, `CmsHomepageSection`, `CmsNavigationItem`, `CmsMediaAsset`, `ContactInquiry` |
| **17** | **Maintenance & Backup** *(`IMPLEMENTED`)* | `GET /admin/maintenance` (`?tab=dashboard\|database\|files\|schedule\|history\|health\|maintenance\|storage\|integrity`), `GET /admin/maintenance/backups/{backupId}/download` | `admin.active` + `permission:maintenance.*\|backups.*\|system.health.view` | `MaintenanceBackupService`, `Admin\Maintenance\Index`, `BackupRecord`, `RunScheduledBackupsCommand` |
| **Shared** | **Topbar Global Search & Notifications** *(`IMPLEMENTED`)* | Rendered in `admin/partials/topbar.blade.php` across all Admin pages | `admin.active` + per-module Spatie permission checks | `App\Livewire\Admin\TopbarWidgets`, `notifications` table |

---

## 3. Security Boundaries (`FINALIZED`)

- **CSRF & XSS:** All Blade/Livewire forms enforce Laravel CSRF protection and automatic Blade escaping (`{{ }}`).
- **Secret Masking:** `IntegrationSetting.encrypted_credentials` is never passed to Livewire public properties or Blade views; UI shows `is_configured` and masked suffixes only, with overwrite-only secret inputs.
- **Auth Settings Lockout Guardrail:** Saving `Settings → Authentication Settings` rejects disabling all valid admin login methods.
- **Private KYC Access:** `mistri_documents` files live on Laravel's private `local` disk (`storage/app/private`) and are streamed only via an authorized `mistris.verify` controller.
- **Audit Trail:** `auth_audit_logs` records authentication/security events (`admin_login`, `admin_login_failed`, `admin_logout`, OTP, API auth) with masked identifiers. `activity_logs` (`ActivityLog` + `ActivityLogger`, immutable append-only with strict key allowlists) records privileged Admin/Staff actions (staff changes, role/permission updates, KYC approvals, settings updates) without duplicating authentication logs.
