# Mistri Da — Public Website Frontend Audit & Implementation Plan

**Project:** `C:\Projects\Mistrida`  
**Stack:** Laravel 12, Blade, Livewire 4, Tailwind CSS 4, Vite 6  
**Scope:** Audit & Implementation Plan for the Public Website & Customer Web Portal (excluding Admin Panel redesign and Flutter apps).

---

## A. Existing Public Website Architecture

- **Layout:** `resources/views/layouts/website.blade.php`
  - Loads `@vite(['resources/css/app.css', 'resources/js/app.js'])` and `@includeIf('partials.favicons')`.
  - Renders dynamic `$headerNav`, `$footerQuick`, `$footerServices` (`CmsNavigationItem`), `$websiteSettings` (`SystemSetting`), and SEO/OG/Twitter metadata.
  - **Missing in Layout:** Mobile hamburger drawer/toggle for `<nav>` (currently `hidden md:flex`), `@livewireStyles` / `@livewireScripts` (needed for interactive Livewire 4 booking/auth/portal components), and authenticated Customer menu state (`Login / Register` vs `My Bookings / Logout`).
- **Controller & Services:**
  - `App\Http\Controllers\PublicWebsiteController` (`home`, `services`, `page`, `contact`, `submitContact`, `sitemap`, `robots`).
  - `App\Services\Admin\WebsiteCmsService` (homepage sections, pages, navigation, footer/website settings, SEO, `robots.txt`, XML sitemap, contact inquiries).
  - Existing reusable backend services ready for web flows: `ServiceCatalogService`, `BookingService`, `OffersMarketingService`, `FinanceService`, `OnlinePaymentService`, `SubscriptionService`, `ReviewManagementService`, `SupportManagementService`, `OtpService`, `AuthService`.
- **Public Routes (`routes/web.php`):**
  - `GET /` (`website.home`)
  - `GET /services` (`website.services`)
  - `GET /pages/{slug}` (`website.page`)
  - `GET /contact` (`website.contact`) & `POST /contact` (`throttle:5,1`)
  - `GET /sitemap.xml` (`website.sitemap`) & `GET /robots.txt` (`website.robots`)
- **Assets (`public/images/`):** `mistri-da-logo.png`, `mistri-da-icon.png`.

---

## B. Existing Page Audit (14 Items)

| # | Page / Feature | Status | Existing Functionality | Missing Functionality / Notes |
| :- | :--- | :--- | :--- | :--- |
| 1 | **Homepage (`/`)** | `PARTIAL` | Renders 9 ordered `CmsHomepageSection` blocks, categories, services, banners, offers, approved testimonials | Missing mobile nav drawer, search bar, banner slider controls, and direct `/services/{slug}` / `/login` CTAs |
| 2 | **Services Listing (`/services`)** | `PARTIAL` | Active category filter chips and active service grid | Missing keyword search, pagination, sorting, and direct link to Service Detail / Booking |
| 3 | **Service Categories** | `PARTIAL` | Query filter `?category={id}` on `/services` | Missing category descriptions/counts and SEO-friendly category view/links |
| 4 | **Service Details (`/services/{slug}`)** | `NOT STARTED` | `ServiceCatalogService::publicServiceBySlug($slug)` exists for API | No web route or Blade view showing pricing, inspection fee, add-ons, FAQs, and "Book Now" CTA |
| 5 | **About Us (`/pages/about-us`)** | `COMPLETE` | CMS-backed `CmsPage` rendered via `website/page.blade.php` | Editable from Admin CMS |
| 6 | **Contact Us (`/contact`)** | `COMPLETE` | Public form with CSRF, `throttle:5,1`, sanitization, and admin `notifications` | Official email/phone/address remain optional via Website Settings |
| 7 | **FAQ (`/pages/faq`)** | `COMPLETE` | CMS-backed `CmsPage` rendered via `website/page.blade.php` | Editable from Admin CMS |
| 8 | **Dynamic CMS Pages (`/pages/{slug}`)** | `COMPLETE` | Draft-gated, XSS-sanitized, featured image, SEO/OG meta, sitemap inclusion | Complete |
| 9 | **Login & Registration (`/login`, `/register`)** | `NOT STARTED` | Backend OTP (`OtpService`) & `AuthService` exist for API | No web OTP login/register views or session-authenticated `customer` web routes |
| 10 | **Customer Booking Journey (`/book/{slug}`)** | `NOT STARTED` | `BookingService`, `OffersMarketingService`, `OnlinePaymentService` ready | No Livewire multi-step booking, eligible Mistri selector, coupon check, or payment handoff view |
| 11 | **Customer Dashboard (`/customer`)** | `NOT STARTED` | Backend KPIs/queries exist | No web dashboard for active bookings, subscription status, or quick actions |
| 12 | **Booking History & Tracking (`/customer/bookings*`)** | `NOT STARTED` | `BookingService` lifecycle & status histories ready | No web list/detail view with status timeline, confirm/cancel, payment, or review submission |
| 13 | **Profile & Saved Addresses (`/customer/profile`, `/customer/addresses`)** | `NOT STARTED` | `CustomerProfile` & `CustomerAddress` models/tables exist | No web profile edit or saved-address CRUD UI |
| 14 | **Responsive Navigation & Footer** | `PARTIAL` | Dynamic desktop header, nested dropdowns, 4-column footer from CMS | Missing mobile hamburger menu drawer & authenticated customer dropdown |

---

## C. CMS Integration Audit

- **Operational CMS Tables:** `cms_pages`, `cms_homepage_sections`, `cms_navigation_items`, `cms_media_assets`, `contact_inquiries`, `promotional_banners`, `reviews`, `system_settings`.
- **Strengths:** Draft/published isolation on pages and homepage sections, XSS sanitization, safe URL validation, approved-only testimonials, and automated XML sitemap excluding `/admin` and `/api`.
- **Enhancement Needed:** Surface `websiteSettings['logo_path']` cleanly with fallback to `asset('images/mistri-da-logo.png')`, and add social links from `websiteSettings` (`facebook_url`, `instagram_url`, `youtube_url`) in the footer when non-empty.

---

## D. Missing Frontend Features

1. **Mobile Navigation Drawer** in `layouts/website.blade.php` + `@livewireStyles` / `@livewireScripts`.
2. **Service Detail Page (`/services/{slug}`)** displaying base price, inspection fee, active add-ons, service FAQs, and "Book This Service" CTA.
3. **Customer Web Auth (`/login`, `/register`)** using phone OTP (`OtpService`) + `web` guard session login for `customer` role (separate from `/admin/login`).
4. **Livewire Customer Booking Flow (`/book/{slug}`):** Saved address or manual address → date/time & eligible Mistri selection → add-ons & coupon validation → booking submission → Cash on Service / Online Payment initiation & verification.
5. **Customer Web Portal (`/customer/*`):** Dashboard, Booking History & Detail (confirm/cancel/pay/review), Profile & Saved Addresses CRUD, Subscriptions & Support Tickets.

---

## E. Proposed Website Sitemap

- **Public:**
  - `/` — Homepage (CMS sections, categories, services, offers, testimonials)
  - `/services` — Services & Categories Directory (search + filter + pagination)
  - `/services/{slug}` — Service Detail (pricing, add-ons, FAQs, Book CTA)
  - `/pages/{slug}` — Dynamic CMS Pages (`about-us`, `how-it-works`, `become-a-mistri`, `faq`, approved legal pages)
  - `/contact` — Contact Us & Inquiry Form
  - `/sitemap.xml`, `/robots.txt`
- **Customer Auth & Portal (`web` guard + `role:customer`):**
  - `/login`, `/register`, `/logout`
  - `/customer` — Customer Dashboard
  - `/customer/book/{slug}` — Interactive Booking Wizard
  - `/customer/bookings`, `/customer/bookings/{booking}` — Booking History, Tracking, Payment & Review
  - `/customer/profile` — Profile & Saved Addresses
  - `/customer/subscriptions` — Free/Premium Plan & Upgrade
  - `/customer/support` — Support Tickets

---

## F. Design System

- **Palette:** Deep Navy `#092D55` (primary headers, trust badges, footer), Vibrant Orange `#FF7900` (primary CTAs, highlights, badges), Workspace Light `#F4F7FB`, Card White `#FFFFFF`, Borders `#E2E8F0`.
- **Typography:** `Instrument Sans` / system sans-serif, clear hierarchy (`text-3xl sm:text-5xl` hero, `text-2xl` section headings, `text-sm` body).
- **Layout & Accessibility:** Mobile-first grid (`grid-cols-1 sm:grid-cols-2 lg:grid-cols-3`), accessible `<nav aria-label>`, visible focus rings, minimum `44px` tap targets on mobile buttons, semantic `<header>`, `<main>`, `<article>`, `<footer>`, and clean loading/empty/error states.

---

## G. Recommended Development Sequence

1. **Phase W1 — Layout, Mobile Nav & Service Catalog Polish:** Upgrade `layouts/website.blade.php` (mobile drawer, Livewire scripts, social links, auth CTAs), enhance `/services` (search + pagination), and build `/services/{slug}` (`website.services.show`).
2. **Phase W2 — Customer Web OTP Authentication:** Implement `/login` and `/register` Livewire/Blade views backed by `OtpService` & `AuthService` on the `web` guard (`role:customer`, isolated from Admin).
3. **Phase W3 — Customer Booking & Payment Checkout:** Build Livewire `BookingWizard` at `/customer/book/{slug}` reusing `BookingService`, `OffersMarketingService`, and `OnlinePaymentService` / `FinanceService`.
4. **Phase W4 — Customer Portal:** Build `/customer` Dashboard, `/customer/bookings*` (tracking, confirm/cancel, payment, review), `/customer/profile` (profile + saved addresses), `/customer/subscriptions`, and `/customer/support`.
5. **Phase W5 — Verification & SEO Polish:** Feature tests for every public and customer web route, `npm run build`, and `git diff --check`.
