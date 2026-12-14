# Mistri Da — Customer Journey Optimization & Marketplace Roadmap

## 1. Completed Today (Navigation & Category Details)
- **Direct Homepage Category Navigation:**
  - Homepage 7+1 category cards now link directly to `route('website.services.show', ['slug' => $category->slug])` (e.g., `/services/electrical-service`), eliminating the repeated detour through `/services?category=...`.
  - **More Services** and **View All Categories →** continue to link to `/services` (the 4-column All Service Categories page).
- **Reusable Category Details Page (`/services/{slug}`):**
  - Left sidebar lists only the active Subcategories of the selected Main Category with smooth `wire:click="selectSubcategory(...)"` switching and `#[Url(as: 'subcategory')]` URL state.
  - Right panel renders only active bookable Services belonging to the selected Subcategory, showing thumbnail, name, short description, duration (if configured), configured price, and service action.

---

## 2. Target Customer-Choice Flow (Next Stage Specification)

```text
Homepage
  ├── Direct Service Card ──────────────────────────────┐
  └── Main Category (/services/{category-slug})         │
        └── Subcategory (Sidebar selection)             │
              └── Service Selection ────────────────────┴──▶ Available Mistris (/services/{service-slug}/mistris)
                                                                └── Mistri Profile (/mistris/{mistri-slug})
                                                                      └── Booking Confirmation (/services/{service-slug}/book/{mistri-slug})
```

### A. Available Mistris Listing (`/services/{service-slug}/mistris`)
- **Card Content:** Profile photo, Name, Verified badge (only if verified), real average rating and approved review count (only if reviews exist), experience years (if available), configured service price, and **Book** button.
- **Privacy Rule:** Do **not** display personal phone numbers or "Call Now" buttons.
- **Navigation Rule:** Clicking **Book** on a Mistri card opens that Mistri's Profile (`/mistris/{mistri-slug}?service={service-slug}`) so the customer reviews complete details before confirming.

### B. Mistri Profile (`/mistris/{mistri-slug}`)
- **Sections:** Profile header, verified skills & qualified services, experience, work portfolio (uploaded work images when available), approved customer reviews, active service areas, available dates & time slots, transparent service pricing, and **Book This Mistri** CTA.
- **Preservation:** Selected `Service` and `Mistri` are preserved into the booking step; no silent automatic reassignment to another Mistri.

---

## 3. Technical Audit of Existing Implementation

| Area | Existing Implementation | Status & Findings |
|---|---|---|
| **Category Routes & Livewire** | `routes/web.php` (`/services`, `/services/{slug}`), `AllCategories`, `CategoryDetails` | Reusable across all 14 categories and 55 subcategories; `CategoryDetails` filters services by `category_id` + `subcategory_id`. |
| **Mistri Eligibility Logic** | `AvailableMistriService::eligibleQuery()` & `BookingService::assertMistriEligibleForService()` | Checks active `User` (`mistri` role), `verification_status = verified`, `is_available = true`, active `mistri_categories`, matching subcategory `Skill`, active `ServiceArea` in active `City`, `unavailableDates`, `availabilities`, and slot conflicts. |
| **Skills & Service Relationships** | `ServiceCategory` (`parent_id`), `Skill` (`service_category_id`), `mistri_categories`, `mistri_skills` | 55 `Skill` records match the 55 subcategories; subcategory skill matching prevents broad category bleed. |
| **Service-Area Filtering** | `City`, `ServiceArea`, `mistri_service_areas` | Enforces active `service_areas.is_active` and `cities.is_active`, plus `?city=` matching. |
| **Availability & Booking Lifecycle** | `MistriAvailability`, `MistriUnavailableDate`, `BookingService` (`Pending → Accepted → Confirmed → InProgress → Completed`, plus `Rejected`, `Cancelled`, `Expired`) | Double-booking lock (`lockForUpdate()`) inside `BookingService::createBooking()` and conflict check inside `acceptBooking()` are in place; rejected bookings are not silently reassigned. |

---

## 4. Remaining Technical Gaps (No Destructive Migrations Performed Today)
1. **Work Portfolio Storage:** `mistri_profiles` currently has no dedicated `mistri_portfolio_items` table or media column for uploaded past-work photos; the Mistri Profile currently renders only when portfolio items exist (omitting fake placeholders). Adding a lightweight `mistri_portfolio_items` table (or `portfolio_paths` JSON on `mistri_profiles`) is recommended before enabling Mistri portfolio uploads.
2. **Per-Mistri Service Pricing Overrides:** `services.base_price` and `services.inspection_fee` store platform service pricing, while `mistri_categories` / `mistri_skills` do not yet store Mistri-specific price overrides. Adding an optional `custom_price` / `custom_inspection_fee` pivot column (with server-side min/max bounds) can be evaluated if Mistri-set pricing is desired.
3. **Slot-Level Calendar Generation:** `MistriAvailability` stores recurring weekly `(day_of_week, start_time, end_time)` windows, and `MistriUnavailableDate` stores leave ranges. A dedicated slot-generator helper returning available `(date, time_slot)` pairs excluding existing `bookings` will make the Mistri Profile date/slot picker seamless.
4. **Pre-existing Timezone Test (`AdminDashboardTest:340`):** Unrelated `AdminDashboardTest` fails after `18:30 IST` due to SQLite `created_at` vs `Asia/Kolkata` UTC day-boundary comparison; should be fixed separately in the Admin module.
