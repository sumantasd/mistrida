# Mistri Da – Database Architecture

**Database:** MySQL (`mistri_da`, `utf8mb4_unicode_ci`, `InnoDB`)  
**Implementation Status:**  
- **Base Laravel tables (9 tables):** `IMPLEMENTED` (`users`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations`)  
- **Phase 1 & Phase 2 Migrations (`2026_12_05_105801`–`230000`):** `IMPLEMENTED` on MySQL `mistri_da` (20 `[Ran]` migrations including `bookings`, `booking_addons`, `booking_attachments`, `booking_status_histories`, `booking_reassignments`, `services`, `service_*`, `mistri_*`, `cities`, `service_areas`).
- **Remaining Domain tables below:** `NOT IMPLEMENTED` (`FINALIZED` / `PROPOSED` design; see [Phase 1 Migration Plan](DATABASE_MIGRATION_PLAN.md))

---

## 1. Global Schema Conventions (`FINALIZED`)

- **Primary Keys:** `BIGINT UNSIGNED AUTO_INCREMENT` (`id`), except Laravel's `notifications.id` (`CHAR(36)` UUID) and `sessions.id` (`VARCHAR(255)`).
- **Timestamps:** `created_at` and `updated_at` (`TIMESTAMP NULL`) on all domain tables.
- **Soft Deletes:** `deleted_at` (`TIMESTAMP NULL`) on master and operational tables where historical booking/financial references must remain intact (`users`, `admin_profiles`, `customer_profiles`, `customer_addresses`, `cities`, `service_areas`, `mistri_profiles`, `mistri_documents`, `service_categories`, `services`, `offers`, `subscription_plans`, `commission_rules`, `bookings`, `reviews`, `enquiries`, `support_tickets`).
- **Financial & Audit Immutability:** `payments`, `payment_webhook_logs`, `booking_commissions`, `mistri_payouts`, `booking_status_histories`, `auth_audit_logs`, and `activity_logs` are **append-only / non-soft-deleted** for audit integrity.
- **RBAC Standard:** Uses `spatie/laravel-permission` (`roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`). No duplicate custom role/permission tables.
- **Data Retention (`PROPOSED`):** Retain financial, commission, and audit logs for >= 7 years per Indian accounting norms; prune expired `otp_verifications` older than 30 days via scheduled job.

---

## 2. Module-by-Module Table Specifications (31 Modules)

### Module 1: Authentication & Users (`users` – `IMPLEMENTED` base / `FINALIZED` extensions)
Extend existing `users` table:
- `id` (`BIGINT UNSIGNED PK`), `name` (`VARCHAR(255)`), `email` (`VARCHAR(255) NULL UNIQUE`), `phone` (`VARCHAR(20) NULL UNIQUE`, E.164), `firebase_uid` (`VARCHAR(128) NULL UNIQUE`), `email_verified_at` (`TIMESTAMP NULL`), `phone_verified_at` (`TIMESTAMP NULL`), `password` (`VARCHAR(255) NULL`), `status` (`ENUM('active','inactive','suspended') DEFAULT 'active'`), `avatar_path` (`VARCHAR(500) NULL`), `last_login_at` (`TIMESTAMP NULL`), `remember_token`, `created_at`, `updated_at`, `deleted_at`.
- **Indexes:** `UNIQUE(email)`, `UNIQUE(phone)`, `UNIQUE(firebase_uid)`, `INDEX(status)`.
- Also: `otp_verifications` (`NOT IMPLEMENTED` / `FINALIZED`): `id`, `user_id` (`FK -> users.id NULL`), `identifier` (`VARCHAR(255)`), `channel` (`ENUM('whatsapp','sms','email')`), `purpose` (`ENUM('login','register','link_phone','change_phone','verify_email')`), `otp_hash` (`VARCHAR(255)`), `attempts` (`TINYINT UNSIGNED DEFAULT 0`), `max_attempts` (`TINYINT UNSIGNED DEFAULT 5`), `expires_at` (`TIMESTAMP`), `resend_available_at` (`TIMESTAMP`), `verified_at` (`TIMESTAMP NULL`), `provider_reference` (`VARCHAR(255) NULL`), `provider_status` (`VARCHAR(50) NULL`), `ip_address` (`VARCHAR(45) NULL`), `created_at`, `updated_at`. Indexes: `INDEX(identifier, channel, purpose)`, `INDEX(expires_at)`.
- Also: `personal_access_tokens` (Laravel Sanctum, `NOT IMPLEMENTED`).

### Module 2: Roles & Permissions (`NOT IMPLEMENTED` / `FINALIZED` – Spatie)
Standard `spatie/laravel-permission` tables:
- `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`.
- Seeded roles: `super_admin`, `admin`, `staff`, `customer`, `mistri`.

### Module 3: Admin Management (`NOT IMPLEMENTED` / `FINALIZED`)
- `admin_profiles`: `id`, `user_id` (`FK -> users.id UNIQUE`), `employee_code` (`VARCHAR(50) UNIQUE`), `department` (`VARCHAR(100) NULL`), `designation` (`VARCHAR(100) NULL`), `created_at`, `updated_at`, `deleted_at`.

### Module 4: Customer Management (`NOT IMPLEMENTED` / `FINALIZED`)
- `customer_profiles`: `id`, `user_id` (`FK -> users.id UNIQUE`), `alternate_phone` (`VARCHAR(20) NULL`), `gender` (`ENUM('male','female','other') NULL`), `dob` (`DATE NULL`), `notes` (`TEXT NULL`), `created_at`, `updated_at`, `deleted_at`.

### Module 5: Mistri Management (`NOT IMPLEMENTED` / `FINALIZED`)
- `mistri_profiles`: `id`, `user_id` (`FK -> users.id UNIQUE`), `provider_code` (`VARCHAR(50) UNIQUE`), `bio` (`TEXT NULL`), `experience_years` (`TINYINT UNSIGNED DEFAULT 0`), `verification_status` (`ENUM('pending','verified','rejected','suspended') DEFAULT 'pending'`), `verified_by` (`FK -> users.id NULL`), `verified_at` (`TIMESTAMP NULL`), `is_available` (`BOOLEAN DEFAULT 0`), `current_latitude` (`DECIMAL(10,7) NULL`), `current_longitude` (`DECIMAL(10,7) NULL`), `avg_rating` (`DECIMAL(3,2) DEFAULT 0.00`), `total_reviews` (`INT UNSIGNED DEFAULT 0`), `total_jobs_completed` (`INT UNSIGNED DEFAULT 0`), `completion_rate` (`DECIMAL(5,2) DEFAULT 100.00`), `response_rate` (`DECIMAL(5,2) DEFAULT 100.00`), `created_at`, `updated_at`, `deleted_at`.
- **Indexes:** `INDEX(verification_status, is_available)`, `INDEX(avg_rating)`.

### Module 6: Mistri Verification & Documents (`NOT IMPLEMENTED` / `FINALIZED`)
- `mistri_documents`: `id`, `mistri_profile_id` (`FK -> mistri_profiles.id`), `document_type` (`ENUM('aadhaar','pan','skill_cert','photo','other')`), `document_number_masked` (`VARCHAR(50) NULL`), `file_path` (`VARCHAR(500)`), `status` (`ENUM('pending','approved','rejected') DEFAULT 'pending'`), `reviewed_by` (`FK -> users.id NULL`), `reviewed_at` (`TIMESTAMP NULL`), `rejection_reason` (`VARCHAR(500) NULL`), `created_at`, `updated_at`, `deleted_at`.
- **Indexes:** `INDEX(mistri_profile_id, status)`.

### Module 7: Service Categories (`NOT IMPLEMENTED` / `FINALIZED`)
- `service_categories`: `id`, `parent_id` (`FK -> service_categories.id NULL`), `name` (`VARCHAR(150)`), `slug` (`VARCHAR(180) UNIQUE`), `description` (`TEXT NULL`), `icon_path` (`VARCHAR(500) NULL`), `sort_order` (`INT UNSIGNED DEFAULT 0`), `is_active` (`BOOLEAN DEFAULT 1`), `created_at`, `updated_at`, `deleted_at`.
- **Indexes:** `INDEX(parent_id, is_active, sort_order)`.

### Module 8: Services & Pricing (`NOT IMPLEMENTED` / `FINALIZED`)
- `services`: `id`, `category_id` (`FK -> service_categories.id`), `name` (`VARCHAR(200)`), `slug` (`VARCHAR(220) UNIQUE`), `short_description` (`VARCHAR(500) NULL`), `description` (`TEXT NULL`), `pricing_type` (`ENUM('fixed','hourly','inspection_based')`), `base_price` (`DECIMAL(10,2)`), `inspection_fee` (`DECIMAL(10,2) DEFAULT 0.00`), `estimated_duration_mins` (`SMALLINT UNSIGNED NULL`), `warranty_days` (`SMALLINT UNSIGNED DEFAULT 0`), `image_path` (`VARCHAR(500) NULL`), `is_featured` (`BOOLEAN DEFAULT 0`), `is_active` (`BOOLEAN DEFAULT 1`), `created_at`, `updated_at`, `deleted_at`.
- `mistri_services`: `id`, `mistri_profile_id` (`FK -> mistri_profiles.id`), `service_id` (`FK -> services.id`), `custom_rate` (`DECIMAL(10,2) NULL`), `is_active` (`BOOLEAN DEFAULT 1`), `created_at`, `updated_at`. `UNIQUE(mistri_profile_id, service_id)`.

### Module 9: Location & Service Areas (`NOT IMPLEMENTED` / `FINALIZED`)
- `cities`: `id`, `name` (`VARCHAR(120)`), `state` (`VARCHAR(120)`), `slug` (`VARCHAR(150) UNIQUE`), `is_active` (`BOOLEAN DEFAULT 1`), `created_at`, `updated_at`, `deleted_at`.
- `service_areas`: `id`, `city_id` (`FK -> cities.id`), `name` (`VARCHAR(150)`), `pincode` (`VARCHAR(12)`), `latitude` (`DECIMAL(10,7) NULL`), `longitude` (`DECIMAL(10,7) NULL`), `radius_km` (`DECIMAL(5,2) DEFAULT 5.00`), `is_active` (`BOOLEAN DEFAULT 1`), `created_at`, `updated_at`, `deleted_at`. `INDEX(city_id, is_active)`, `INDEX(pincode)`.

### Module 10: Customer Addresses (`NOT IMPLEMENTED` / `FINALIZED`)
- `customer_addresses`: `id`, `customer_id` (`FK -> users.id`), `service_area_id` (`FK -> service_areas.id NULL`), `label` (`ENUM('Home','Work','Other') DEFAULT 'Home'`), `address_line_1` (`VARCHAR(255)`), `address_line_2` (`VARCHAR(255) NULL`), `landmark` (`VARCHAR(255) NULL`), `city` (`VARCHAR(120)`), `state` (`VARCHAR(120)`), `pincode` (`VARCHAR(12)`), `latitude` (`DECIMAL(10,7) NULL`), `longitude` (`DECIMAL(10,7) NULL`), `is_default` (`BOOLEAN DEFAULT 0`), `created_at`, `updated_at`, `deleted_at`. `INDEX(customer_id, is_default)`, `INDEX(pincode)`.

### Module 11: Mistri Service Areas (`NOT IMPLEMENTED` / `FINALIZED`)
- `mistri_service_areas`: `id`, `mistri_profile_id` (`FK -> mistri_profiles.id`), `service_area_id` (`FK -> service_areas.id`), `created_at`, `updated_at`. `UNIQUE(mistri_profile_id, service_area_id)`.

### Module 12: Mistri Availability (`NOT IMPLEMENTED` / `FINALIZED`)
- `mistri_availabilities`: `id`, `mistri_profile_id` (`FK -> mistri_profiles.id`), `day_of_week` (`TINYINT UNSIGNED`, 0=Sun..6=Sat), `start_time` (`TIME`), `end_time` (`TIME`), `is_active` (`BOOLEAN DEFAULT 1`), `created_at`, `updated_at`. `UNIQUE(mistri_profile_id, day_of_week)`.

### Modules 13–17: Bookings, Items, Assignments, Status History & Photos (`NOT IMPLEMENTED` / `FINALIZED`)
- **13. `bookings`:** `id`, `booking_number` (`VARCHAR(30) UNIQUE`), `customer_id` (`FK -> users.id`), `mistri_id` (`FK -> users.id NULL`, customer-selected Mistri), `service_area_id` (`FK -> service_areas.id NULL`), `offer_id` (`FK -> offers.id NULL`), `customer_membership_tier` (`ENUM('free','premium') DEFAULT 'free'`), `priority_level` (`TINYINT UNSIGNED DEFAULT 0`), `address_snapshot` (`JSON`), `scheduled_date` (`DATE`), `scheduled_slot_start` (`TIME`), `scheduled_slot_end` (`TIME`), `request_expires_at` (`TIMESTAMP NULL`, default `+1 hour`), `status` (`ENUM('pending','accepted','rejected','confirmed','in_progress','completed','cancelled','expired')`), `subtotal` (`DECIMAL(10,2)`), `tax_amount` (`DECIMAL(10,2) DEFAULT 0.00`), `discount_amount` (`DECIMAL(10,2) DEFAULT 0.00`), `total_amount` (`DECIMAL(10,2)`), `payment_status` (`ENUM('unpaid','partial','paid','refunded') DEFAULT 'unpaid'`), `customer_notes` (`TEXT NULL`), `cancellation_reason` (`VARCHAR(500) NULL`), `cancelled_by` (`FK -> users.id NULL`), `started_at` (`TIMESTAMP NULL`), `completed_at` (`TIMESTAMP NULL`), `created_at`, `updated_at`, `deleted_at`. Indexes: `INDEX(customer_id, status)`, `INDEX(mistri_id, status, priority_level, created_at)`, `INDEX(status, request_expires_at)`, `INDEX(scheduled_date, status)`.
- **14. `booking_items`:** `id`, `booking_id` (`FK -> bookings.id`), `service_id` (`FK -> services.id`), `service_name_snapshot` (`VARCHAR(200)`), `pricing_type_snapshot` (`VARCHAR(30)`), `unit_price` (`DECIMAL(10,2)`), `quantity` (`SMALLINT UNSIGNED DEFAULT 1`), `total_price` (`DECIMAL(10,2)`), `created_at`, `updated_at`.
- **15. `booking_assignments`:** `id`, `booking_id` (`FK -> bookings.id`), `mistri_id` (`FK -> users.id`), `assigned_by` (`FK -> users.id NULL`), `assignment_type` (`ENUM('customer_selected','customer_approved_reassignment','future_optional_broadcast')`), `customer_consent_at` (`TIMESTAMP NULL`), `status` (`ENUM('offered','accepted','rejected','expired','reassigned')`), `offered_at` (`TIMESTAMP`), `expires_at` (`TIMESTAMP NULL`), `responded_at` (`TIMESTAMP NULL`), `rejection_reason` (`VARCHAR(500) NULL`), `created_at`, `updated_at`. Indexes: `INDEX(booking_id, status)`, `INDEX(mistri_id, status)`, `INDEX(status, expires_at)`.
- **16. `booking_status_histories`:** `id`, `booking_id` (`FK -> bookings.id`), `from_status` (`VARCHAR(30) NULL`), `to_status` (`VARCHAR(30)`), `changed_by` (`FK -> users.id NULL`), `remarks` (`VARCHAR(500) NULL`), `created_at`, `updated_at`. `INDEX(booking_id, created_at)`.
- **17. `booking_photos`:** `id`, `booking_id` (`FK -> bookings.id`), `uploaded_by` (`FK -> users.id`), `file_path` (`VARCHAR(500)`), `caption` (`VARCHAR(255) NULL`), `created_at`, `updated_at`. `INDEX(booking_id)`.

### Modules 18–22: Reviews, Payments, Commissions, Payouts & Offers (`NOT IMPLEMENTED` / `FINALIZED`)
- **18. `reviews`:** `id`, `booking_id` (`FK -> bookings.id UNIQUE`), `customer_id` (`FK -> users.id`), `mistri_id` (`FK -> users.id`), `rating` (`TINYINT UNSIGNED`), `comment` (`TEXT NULL`), `is_published` (`BOOLEAN DEFAULT 1`), `created_at`, `updated_at`, `deleted_at`. `INDEX(mistri_id, is_published, created_at)`.
- **19. `payments` & `payment_webhook_logs`:**
  - `payments` *(in-app booking payment is `FUTURE` / inactive in initial release; Cash on Service / direct settlement used)*: `id`, `transaction_number` (`VARCHAR(50) UNIQUE`), `booking_id` (`FK -> bookings.id`), `customer_id` (`FK -> users.id`), `payment_method` (`ENUM('razorpay_upi','razorpay_card','razorpay_netbanking','cash_on_service')`), `gateway` (`ENUM('razorpay','cash_on_service')`), `gateway_order_id` (`VARCHAR(120) NULL`), `gateway_payment_id` (`VARCHAR(120) NULL`), `amount` (`DECIMAL(10,2)`), `currency` (`CHAR(3) DEFAULT 'INR'`), `status` (`ENUM('pending','success','failed','refunded')`), `paid_at` (`TIMESTAMP NULL`), `collected_by` (`FK -> users.id NULL`), `meta` (`JSON NULL`), `created_at`, `updated_at`.
  - `payment_webhook_logs`: `id`, `gateway` (`VARCHAR(40)`), `event_id` (`VARCHAR(120)`), `event_type` (`VARCHAR(100)`), `signature_valid` (`BOOLEAN`), `payload` (`JSON`), `processed_at` (`TIMESTAMP NULL`), `processing_error` (`TEXT NULL`), `created_at`, `updated_at`. `UNIQUE(gateway, event_id)`.
- **20. `commission_rules` & `booking_commissions`:**
  - `commission_rules`: `id`, `category_id` (`FK NULL`), `service_id` (`FK NULL`), `commission_type` (`ENUM('percentage','fixed')`), `commission_value` (`DECIMAL(10,2)`), `is_active` (`BOOLEAN DEFAULT 1`), `effective_from` (`TIMESTAMP`), `created_at`, `updated_at`, `deleted_at`.
  - `booking_commissions`: `id`, `booking_id` (`FK UNIQUE`), `mistri_id` (`FK -> users.id`), `payout_id` (`FK -> mistri_payouts.id NULL`), `gross_amount` (`DECIMAL(10,2)`), `commission_rate` (`DECIMAL(10,2)`), `commission_amount` (`DECIMAL(10,2)`), `mistri_net_amount` (`DECIMAL(10,2)`), `settlement_status` (`ENUM('unsettled','settled') DEFAULT 'unsettled'`), `created_at`, `updated_at`.
- **21. `mistri_payouts`:** `id`, `payout_number` (`VARCHAR(50) UNIQUE`), `mistri_id` (`FK -> users.id`), `total_gross_amount` (`DECIMAL(10,2)`), `total_commission_amount` (`DECIMAL(10,2)`), `net_payout_amount` (`DECIMAL(10,2)`), `status` (`ENUM('pending','processing','paid','failed')`), `reference_number` (`VARCHAR(120) NULL`), `paid_at` (`TIMESTAMP NULL`), `processed_by` (`FK -> users.id NULL`), `created_at`, `updated_at`.
- **22. `offers`:** `id`, `code` (`VARCHAR(50) UNIQUE`), `title` (`VARCHAR(150)`), `description` (`TEXT NULL`), `discount_type` (`ENUM('percentage','fixed')`), `discount_value` (`DECIMAL(10,2)`), `max_discount` (`DECIMAL(10,2) NULL`), `min_order_amount` (`DECIMAL(10,2) DEFAULT 0.00`), `category_id` (`FK -> service_categories.id NULL`), `is_premium_only` (`BOOLEAN DEFAULT 0`), `usage_limit` (`INT UNSIGNED NULL`), `used_count` (`INT UNSIGNED DEFAULT 0`), `starts_at` (`TIMESTAMP NULL`), `expires_at` (`TIMESTAMP NULL`), `is_active` (`BOOLEAN DEFAULT 1`), `created_at`, `updated_at`, `deleted_at`.

### Modules 23–30: Notifications, Support, Settings, Audit Logs, Devices & Analytics (`NOT IMPLEMENTED` / `FINALIZED`)
- **23. `notifications`:** Standard Laravel UUID `id`, `type`, `notifiable_type`, `notifiable_id`, `data` (`TEXT`), `read_at` (`TIMESTAMP NULL`), `created_at`, `updated_at`.
- **24. `enquiries`, `support_tickets`, `ticket_messages`:** Lead/callback tracking and multi-message booking/payment support desk (`support_tickets` includes `is_priority_support BOOLEAN DEFAULT 0` for Premium Customers).
- **25. `system_settings`:** `id`, `group` (`VARCHAR(80)`), `key` (`VARCHAR(120)`), `value` (`TEXT NULL`), `is_public` (`BOOLEAN DEFAULT 0`), `created_at`, `updated_at`. `UNIQUE(group, key)`. Stores booking response window (`3600`s), ranking weights, tax/GST, etc.
- **26. `integration_settings`:** `id`, `category` (`ENUM('auth','payment','notification')`), `provider_key` (`VARCHAR(80)`), `is_enabled` (`BOOLEAN DEFAULT 0`), `is_default` (`BOOLEAN DEFAULT 0`), `public_config` (`JSON NULL`), `encrypted_credentials` (`TEXT NULL`, Laravel `Crypt`), `updated_by` (`FK -> users.id NULL`), `created_at`, `updated_at`. `UNIQUE(category, provider_key)`.
- **27. `activity_logs`:** `id`, `user_id` (`FK NULL`), `action` (`VARCHAR(100)`), `subject_type` (`VARCHAR(150)`), `subject_id` (`BIGINT UNSIGNED`), `properties` (`JSON NULL`), `ip_address` (`VARCHAR(45) NULL`), `created_at`, `updated_at`.
- **28. `auth_audit_logs`:** `id`, `user_id` (`FK NULL`), `event` (`VARCHAR(60)`), `auth_method` (`VARCHAR(40)`), `identifier_masked` (`VARCHAR(120) NULL`), `status` (`ENUM('success','failed','blocked')`), `ip_address` (`VARCHAR(45) NULL`), `user_agent` (`VARCHAR(500) NULL`), `meta` (`JSON NULL`), `created_at`, `updated_at`.
- **29. `user_devices`:** `id`, `user_id` (`FK -> users.id`), `platform` (`VARCHAR(20)`), `device_id` (`VARCHAR(150) NULL`), `fcm_token` (`TEXT NULL`), `fcm_token_hash` (`CHAR(64) NULL UNIQUE`, SHA-256), `device_name` (`VARCHAR(150) NULL`), `app_version` (`VARCHAR(40) NULL`), `last_active_at` (`TIMESTAMP NULL`), `created_at`, `updated_at`.
- **30. `daily_analytics`:** `id`, `metric_date` (`DATE`), `city_id` (`FK -> cities.id NULL`), `total_bookings`, `completed_bookings`, `cancelled_bookings`, `expired_bookings`, `gross_revenue` (`DECIMAL(12,2)`), `total_commission` (`DECIMAL(12,2)`), `created_at`, `updated_at`. `UNIQUE(metric_date, city_id)`.

### Module 31: Customer Premium Subscriptions & Priority (`NOT IMPLEMENTED` / `PROPOSED`)
*(Note: In-app booking payment is NOT active in the initial release; Cash on Service / direct settlement is used. Subscription payment is designed for future Razorpay/gateway activation with manual renewal initially.)*
- **`subscription_plans`:** `id`, `name` (`VARCHAR(120)`), `slug` (`VARCHAR(150) UNIQUE`), `duration_type` (`ENUM('monthly','quarterly','yearly')`), `duration_days` (`SMALLINT UNSIGNED`), `price` (`DECIMAL(10,2)`), `currency` (`CHAR(3) DEFAULT 'INR'`), `benefits` (`JSON`), `priority_weight` (`SMALLINT UNSIGNED DEFAULT 100`), `description` (`TEXT NULL`), `is_active` (`BOOLEAN DEFAULT 1`), `is_available` (`BOOLEAN DEFAULT 1`), `sort_order` (`INT UNSIGNED DEFAULT 0`), `created_at`, `updated_at`, `deleted_at`. `INDEX(is_active, is_available, sort_order)`.
- **`customer_subscriptions`:** `id`, `customer_id` (`FK -> users.id`), `plan_id` (`FK -> subscription_plans.id`), `plan_snapshot` (`JSON`, captures plan name, duration, price, benefits at activation), `status` (`ENUM('pending','active','expired','cancelled','revoked') DEFAULT 'pending'`), `activation_source` (`ENUM('payment','admin_manual')`), `starts_at` (`TIMESTAMP NULL`), `ends_at` (`TIMESTAMP NULL`), `renewed_from_id` (`FK -> customer_subscriptions.id NULL`), `activated_by` (`FK -> users.id NULL`), `admin_notes` (`TEXT NULL`), `created_at`, `updated_at`. `INDEX(customer_id, status, ends_at)`, `INDEX(status, ends_at)`.
- **`subscription_payment_transactions`:** `id`, `transaction_number` (`VARCHAR(50) UNIQUE`), `customer_id` (`FK -> users.id`), `subscription_id` (`FK -> customer_subscriptions.id`), `plan_id` (`FK -> subscription_plans.id`), `gateway` (`ENUM('razorpay','manual_admin','other')`), `gateway_order_id` (`VARCHAR(120) NULL`), `gateway_payment_id` (`VARCHAR(120) NULL`), `amount` (`DECIMAL(10,2)`), `currency` (`CHAR(3) DEFAULT 'INR'`), `status` (`ENUM('pending','success','failed','refunded')`), `paid_at` (`TIMESTAMP NULL`), `verified_by` (`FK -> users.id NULL`), `meta` (`JSON NULL`), `created_at`, `updated_at`. `INDEX(customer_id, status)`, `INDEX(subscription_id)`.

### Module 32: Payments & Finance (`IMPLEMENTED` – Phase 2.8)
- **`payments`:** `payment_number` (`UNIQUE`), `booking_id` (`FK`), `customer_id` (`FK`), `mistri_id` (`FK NULL`), `payment_method` (`cash_on_service`, `online_gateway`), `status`, `amount`, `refunded_amount`, `currency`, `gateway_key`, `reference_number`, `confirmed_by`, `paid_at`, `notes`.
- **`payment_transactions`:** Append-only ledger (`transaction_number` `UNIQUE`, `payment_id`, `actor_id`, `type`, `status`, `amount`, `reference`, `remarks`, `created_at`).
- **`commission_rules`:** `category_id` (`FK NULL`), `service_id` (`FK NULL`), `commission_type` (`percentage`/`fixed`), `commission_value`, `is_active`, `effective_from`, `created_by`, `softDeletes`.
- **`mistri_earnings`:** Immutable per-booking snapshot (`booking_id` `UNIQUE`, `payment_id`, `mistri_id`, `commission_rule_id`, `gross_amount`, `commission_type_snapshot`, `commission_rate_snapshot`, `commission_amount`, `net_amount`, `status`, `payout_id`, `calculated_at`).
- **`mistri_payouts` & `payout_transactions`:** `payout_number` (`UNIQUE`), `mistri_id`, `amount`, `status` (`requested`, `approved`, `rejected`, `processed`), `payout_method`, `payout_account_masked` (masked only), `manual_reference`, `rejection_reason`, `reviewed_by/at`, `processed_by/at`.
- **`refunds`:** `refund_number` (`UNIQUE`), `payment_id`, `booking_id`, `requested_by`, `amount`, `reason`, `status` (`requested`, `approved`, `rejected`, `processed`), `manual_reference`, `rejection_reason`, `reviewed_by/at`, `processed_by/at`.
- **`system_settings`:** `group`, `key`, `value`, `is_public`, `UNIQUE(group, key)`.

### Module 33: Multi-Payment Gateway & Webhook Infrastructure (`IMPLEMENTED` – Phase 2.8.1)
- **`payments` (extended):** `gateway_order_id`, `gateway_payment_id`, `gateway_session_id`, `gateway_environment`, `gateway_status`, `checkout_url` (`INDEX(gateway_order_id)`).
- **`integration_setting_histories`:** `integration_setting_id` (`FK`), `provider_key`, `version`, `environment`, `is_enabled`, `is_active`, `public_config` (`JSON`), `encrypted_credentials` (`TEXT`, Laravel `Crypt`, hidden), `connection_test_status`, `connection_test_message`, `action`, `updated_by`, `created_at`.
- **`payment_webhook_logs`:** `provider_key`, `event_id`, `event_type`, `gateway_order_id`, `payment_id` (`FK NULL`), `signature_valid`, `processing_status`, `error_message`, `processed_at`, `created_at`, `UNIQUE(provider_key, event_id)`.
