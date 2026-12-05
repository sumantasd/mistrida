# Mistri Da – Phase 1 Database Migration Plan

**Status:** `IMPLEMENTED (SQLite :memory: Verified)` — Phase 1 migrations, models, enums, and `RoleAndPermissionSeeder` are created and verified on SQLite `:memory:`. **Pending MySQL `mistri_da` execution approval.**  
**Target Database:** MySQL (`mistri_da`, `utf8mb4_unicode_ci`, `InnoDB`)  
**Test Database:** SQLite `:memory:` (configured in `phpunit.xml`)

---

## 1. Existing Migration Baseline (`IMPLEMENTED` vs `PENDING`)

| Order | Migration File | Status | Purpose |
| :---: | :--- | :--- | :--- |
| 1 | `0001_01_01_000000_create_users_table.php` | `IMPLEMENTED` (`[1] Ran`) | Base `users`, `password_reset_tokens`, `sessions` |
| 2 | `0001_01_01_000001_create_cache_table.php` | `IMPLEMENTED` (`[1] Ran`) | `cache`, `cache_locks` |
| 3 | `0001_01_01_000002_create_jobs_table.php` | `IMPLEMENTED` (`[1] Ran`) | `jobs`, `job_batches`, `failed_jobs` |
| 4 | `2026_12_05_105147_create_personal_access_tokens_table.php` | `PENDING` (Sanctum) | `personal_access_tokens` for Flutter/API Bearer auth |
| 5 | `2026_12_05_105221_create_permission_tables.php` | `PENDING` (Spatie) | `permissions`, `roles`, `model_has_permissions`, `model_has_roles`, `role_has_permissions` |

---

## 2. Proposed Phase 1 Migration Execution Order (`NOT IMPLEMENTED`)

All new migrations are **forward-only** (never modify existing `0001_01_01_*` migrations, never run `migrate:fresh`, `db:wipe`, or `migrate:reset`).

### Migration 1 & 2 (Existing Package Migrations)
Run the already-published package migrations first:
1. `2026_12_05_105147_create_personal_access_tokens_table.php` (`personal_access_tokens`)
2. `2026_12_05_105221_create_permission_tables.php` (`roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`)

**Sanctum Token Lifecycle (`FINALIZED`):**
- Tokens are issued only after verified authentication (WhatsApp OTP, Email+Password, or optional Firebase ID token) and active `users.status === 'active'` check.
- Tokens store SHA-256 hashed values in `personal_access_tokens.token`, scoped `abilities` (e.g., `customer:*`, `mistri:*`, `admin:*`), `last_used_at`, and optional `expires_at`.
- Logout revokes the current token; account suspension or password reset revokes all active tokens for that user.

**Spatie RBAC (`FINALIZED`):**
- Supports `super_admin`, `admin`, `staff`, `customer`, `mistri` roles and multiple roles per `users` record.
- `guard_name` remains `'web'` so Spatie roles/permissions align seamlessly with `config/sanctum.php` (`'guard' => ['web']`) across both Web Admin and `/api/v1/`.

---

### Migration 3: `extend_users_table_for_mistri_da` (`PROPOSED`)
Alters existing `users` table forward-only:

| Column | Type | Nullable | Default | Constraints / Indexes |
| :--- | :--- | :--- | :--- | :--- |
| `email` *(modify)* | `VARCHAR(255)` | **Yes** | `NULL` | Existing `UNIQUE(email)` preserved (allows multiple `NULL`s for OTP-only users) |
| `password` *(modify)* | `VARCHAR(255)` | **Yes** | `NULL` | Allows OTP-only registration |
| `phone` *(add)* | `VARCHAR(20)` | Yes | `NULL` | `UNIQUE(phone)` (normalized E.164, e.g. `+91...`) |
| `firebase_uid` *(add)* | `VARCHAR(128)` | Yes | `NULL` | `UNIQUE(firebase_uid)` |
| `phone_verified_at` *(add)* | `TIMESTAMP` | Yes | `NULL` | — |
| `status` *(add)* | `VARCHAR(20)` | No | `'active'` | `INDEX(status)` (`active`, `inactive`, `suspended` via PHP Backed Enum) |
| `avatar_path` *(add)* | `VARCHAR(500)` | Yes | `NULL` | — |
| `last_login_at` *(add)* | `TIMESTAMP` | Yes | `NULL` | — |
| `deleted_at` *(add)* | `TIMESTAMP` | Yes | `NULL` | Soft deletes (`softDeletes()`) |

---

### Migration 4: `create_customer_profiles_table` (`PROPOSED`)

| Column | Type | Nullable | Default | Constraints / Indexes |
| :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | No | AI | `PRIMARY KEY` |
| `user_id` | `BIGINT UNSIGNED` | No | — | `UNIQUE`, `FK -> users.id ON DELETE CASCADE` |
| `alternate_phone` | `VARCHAR(20)` | Yes | `NULL` | — |
| `gender` | `VARCHAR(20)` | Yes | `NULL` | — |
| `dob` | `DATE` | Yes | `NULL` | — |
| `notes` | `TEXT` | Yes | `NULL` | — |
| `created_at`, `updated_at` | `TIMESTAMP` | Yes | `NULL` | — |
| `deleted_at` | `TIMESTAMP` | Yes | `NULL` | Soft deletes |

---

### Migration 5: `create_mistri_profiles_table` (`PROPOSED`)
*(Note: Normalized `service_area_id` FK and `mistri_service_areas` pivot will be added in Phase 5 after `cities`/`service_areas` exist.)*

| Column | Type | Nullable | Default | Constraints / Indexes |
| :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | No | AI | `PRIMARY KEY` |
| `user_id` | `BIGINT UNSIGNED` | No | — | `UNIQUE`, `FK -> users.id ON DELETE CASCADE` |
| `provider_code` | `VARCHAR(50)` | No | — | `UNIQUE(provider_code)` |
| `bio` | `TEXT` | Yes | `NULL` | — |
| `experience_years` | `TINYINT UNSIGNED` | No | `0` | — |
| `service_area_summary` | `VARCHAR(255)` | Yes | `NULL` | Temporary text summary until Phase 5 `mistri_service_areas` |
| `verification_status` | `VARCHAR(20)` | No | `'pending'` | `pending`, `verified`, `rejected`, `suspended`; `INDEX(verification_status, is_available)` |
| `verified_by` | `BIGINT UNSIGNED` | Yes | `NULL` | `FK -> users.id ON DELETE SET NULL` |
| `verified_at` | `TIMESTAMP` | Yes | `NULL` | — |
| `is_available` | `BOOLEAN` | No | `0` | Part of composite index above |
| `current_latitude` | `DECIMAL(10,7)` | Yes | `NULL` | — |
| `current_longitude` | `DECIMAL(10,7)` | Yes | `NULL` | — |
| `avg_rating` | `DECIMAL(3,2)` | No | `0.00` | `INDEX(avg_rating)` |
| `total_reviews` | `INT UNSIGNED` | No | `0` | — |
| `total_jobs_completed` | `INT UNSIGNED` | No | `0` | — |
| `completion_rate` | `DECIMAL(5,2)` | No | `100.00` | — |
| `response_rate` | `DECIMAL(5,2)` | No | `100.00` | — |
| `created_at`, `updated_at` | `TIMESTAMP` | Yes | `NULL` | — |
| `deleted_at` | `TIMESTAMP` | Yes | `NULL` | Soft deletes |

---

### Migration 6: `create_otp_verifications_table` (`PROPOSED`)

| Column | Type | Nullable | Default | Constraints / Indexes |
| :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | No | AI | `PRIMARY KEY` |
| `user_id` | `BIGINT UNSIGNED` | Yes | `NULL` | `FK -> users.id ON DELETE SET NULL` |
| `identifier` | `VARCHAR(255)` | No | — | Phone (E.164) or Email; `INDEX(identifier, channel, purpose)` |
| `channel` | `VARCHAR(30)` | No | — | `whatsapp`, `sms` (`FUTURE`), `email` |
| `purpose` | `VARCHAR(40)` | No | — | `login`, `register`, `link_phone`, `change_phone`, `verify_email` |
| `otp_hash` | `VARCHAR(255)` | No | — | One-way hash (`Hash::make`); never plaintext |
| `attempts` | `TINYINT UNSIGNED` | No | `0` | — |
| `max_attempts` | `TINYINT UNSIGNED` | No | `5` | — |
| `expires_at` | `TIMESTAMP` | No | — | `INDEX(expires_at)` |
| `resend_available_at` | `TIMESTAMP` | No | — | Cooldown timestamp |
| `verified_at` | `TIMESTAMP` | Yes | `NULL` | — |
| `provider_reference` | `VARCHAR(255)` | Yes | `NULL` | External message/request ID |
| `provider_status` | `VARCHAR(50)` | Yes | `NULL` | — |
| `ip_address` | `VARCHAR(45)` | Yes | `NULL` | — |
| `created_at`, `updated_at` | `TIMESTAMP` | Yes | `NULL` | — |

---

### Migration 7: `create_auth_audit_logs_table` (`PROPOSED`)

| Column | Type | Nullable | Default | Constraints / Indexes |
| :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | No | AI | `PRIMARY KEY` |
| `user_id` | `BIGINT UNSIGNED` | Yes | `NULL` | `FK -> users.id ON DELETE SET NULL`, `INDEX(user_id, created_at)` |
| `event` | `VARCHAR(60)` | No | — | `login`, `logout`, `otp_sent`, `otp_failed`, `token_revoked`, `account_linked`, `blocked` |
| `auth_method` | `VARCHAR(40)` | No | — | `whatsapp_otp`, `email_password`, `firebase_otp`, `sms_otp`, `sanctum` |
| `identifier_masked` | `VARCHAR(120)` | Yes | `NULL` | Masked phone/email only (no secrets/raw OTPs) |
| `status` | `VARCHAR(20)` | No | — | `success`, `failed`, `blocked`; `INDEX(event, status, created_at)` |
| `ip_address` | `VARCHAR(45)` | Yes | `NULL` | — |
| `user_agent` | `VARCHAR(500)` | Yes | `NULL` | — |
| `meta` | `JSON` | Yes | `NULL` | — |
| `created_at`, `updated_at` | `TIMESTAMP` | Yes | `NULL` | Append-only (no soft deletes) |

---

### Migration 8: `create_user_devices_table` (`PROPOSED`)

| Column | Type | Nullable | Default | Constraints / Indexes |
| :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | No | AI | `PRIMARY KEY` |
| `user_id` | `BIGINT UNSIGNED` | No | — | `FK -> users.id ON DELETE CASCADE`, `INDEX(user_id, platform)` |
| `platform` | `VARCHAR(20)` | No | — | `android`, `ios`, `web` |
| `device_id` | `VARCHAR(150)` | Yes | `NULL` | `UNIQUE(user_id, device_id, platform)` (`user_devices_user_device_platform_unique`, added in `2026_12_05_114100`) |
| `fcm_token` | `TEXT` | Yes | `NULL` | Raw FCM token (no direct unique index) |
| `fcm_token_hash` | `CHAR(64)` | Yes | `NULL` | `UNIQUE(fcm_token_hash)` (SHA-256 generated in `UserDevice` model) |
| `device_name` | `VARCHAR(150)` | Yes | `NULL` | — |
| `app_version` | `VARCHAR(40)` | Yes | `NULL` | — |
| `last_active_at` | `TIMESTAMP` | Yes | `NULL` | — |
| `created_at`, `updated_at` | `TIMESTAMP` | Yes | `NULL` | — |

---

### Migration 9: `create_integration_settings_table` (`PROPOSED`)

| Column | Type | Nullable | Default | Constraints / Indexes |
| :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | No | AI | `PRIMARY KEY` |
| `category` | `VARCHAR(30)` | No | — | `auth`, `payment`, `notification`; `UNIQUE(category, provider_key)` |
| `provider_key` | `VARCHAR(80)` | No | — | `whatsapp_otp`, `email_password`, `firebase_otp`, `sms_otp`, `razorpay`, `cash_on_service` |
| `is_enabled` | `BOOLEAN` | No | `0` | `INDEX(category, is_enabled)` |
| `is_default` | `BOOLEAN` | No | `0` | — |
| `public_config` | `JSON` | Yes | `NULL` | Non-secret settings (expiry, cooldown, max attempts, etc.) |
| `encrypted_credentials` | `TEXT` | Yes | `NULL` | Encrypted via Laravel `Crypt` (`APP_KEY` AES-256-CBC); never exposed in plaintext |
| `updated_by` | `BIGINT UNSIGNED` | Yes | `NULL` | `FK -> users.id ON DELETE SET NULL` |
| `created_at`, `updated_at` | `TIMESTAMP` | Yes | `NULL` | — |

---

## 3. Compatibility Risks & SQLite vs MySQL Testing Considerations

1. **String Statuses vs MySQL `ENUM` (`PROPOSED`):** Using `VARCHAR(20)`/`VARCHAR(30)` (validated via PHP Backed Enums and FormRequests) instead of SQL `ENUM` ensures identical behavior between MySQL `mistri_da` and SQLite `:memory:` tests and allows future status additions without table locks.
2. **MySQL Index Key Length (`utf8mb4`):**
   - `user_devices.fcm_token` (`VARCHAR(500)` `UNIQUE`): `500 * 4 = 2000` bytes fits within MySQL 8.0/InnoDB's 3072-byte limit, but if running older MariaDB/MySQL with 767-byte limits or if tokens grow, `VARCHAR(255)` or a `fcm_token_hash` (`CHAR(64) UNIQUE`) is safer.
   - `spatie/laravel-permission` `name` + `guard_name` unique index (`255 + 255 = 510` chars = `2040` bytes) also fits within 3072-byte InnoDB limits.
3. **Altering `users.email` / `users.password` to Nullable:**
   - In SQLite `:memory:`, `$table->string('email')->nullable()->change()` rebuilds the table; keep the `users` alteration in a single migration so both MySQL and SQLite apply it cleanly.
4. **Existing Data Safety:** `mistri_da` currently has `0` rows in `users`, so making `email`/`password` nullable and adding `phone`/`status` has zero data-migration conflicts.
