# Mistri Da – Permanent Development Rules

**Status:** `FINALIZED`  
**Applies To:** All developers, architects, and AI coding assistants working in `C:\Projects\Mistrida`.

---

## Core Engineering & Operational Rules

1. **Inspect Before Modifying**
   - Always inspect existing files, routes, migrations, models, configuration, and documentation before making any change.
   - Never assume file contents or schema state from memory.

2. **Follow Documentation-First Development**
   - Architecture, database schema, API contracts, and security boundaries must be documented and approved before writing implementation code.
   - Never describe planned features as completed (`IMPLEMENTED` vs. `NOT IMPLEMENTED` must always be explicit).

3. **Complete One Module at a Time**
   - Implement, verify, and test one phase/module cleanly before moving to the next.
   - Avoid sprawling, half-finished multi-module edits.

4. **Never Make Unapproved Architecture Changes**
   - Do not introduce unapproved frameworks (e.g., React or Vue instead of Blade + Livewire + Tailwind CSS), duplicate RBAC systems (use `spatie/laravel-permission`), or unapproved booking workflows (e.g., silent reassignment or auto-broadcast as default).
   - Do not invent undocumented third-party API endpoints or parameters (e.g., WhatsApp OTP / Fast2SMS or future SMS OTP).

5. **Never Run Destructive Database Commands**
   - Never run `DROP DATABASE`, `TRUNCATE`, or destructive schema resets against `mistri_da`.

6. **Never Use `migrate:fresh` or `db:wipe` on the Existing Project**
   - Always use forward-only migrations (`php artisan migrate`) and verify `php artisan migrate:status` first.

7. **Never Expose Credentials**
   - Never print, log, commit, or return `.env` secrets, `APP_KEY`, database passwords, Firebase private keys, Fast2SMS API keys, or Razorpay secrets in code, API responses, Admin UI, or reports.

8. **Preserve Existing Data**
   - Never delete or overwrite existing user data, configuration, or working project files unnecessarily.

9. **Test Every Completed Module**
   - Write and run feature/unit tests for every implemented module (auth, RBAC, booking lifecycle, payments, webhooks, API endpoints) and verify passing results before marking a task complete.

10. **Update Documentation After Every Task**
    - After every development task, update `docs/TASK_TRACKER.md`, `docs/CHANGELOG.md`, and any affected architecture document (`docs/DATABASE_ARCHITECTURE.md`, `docs/API_ARCHITECTURE.md`, `docs/SECURITY_ARCHITECTURE.md`, `docs/MISTRI_DA_ARCHITECTURE.md`).

11. **Report Completed and Pending Work Honestly**
    - Only report files, symbols, migrations, and tests that were actually created/executed and observed passing. Clearly list any pending integrations, blockers, or unimplemented items.

12. **Keep Code Modular, Maintainable, and Secure**
    - Separate controllers from business logic (`app/Services/`), validate all inputs via `FormRequest`, authorize via Policies & Spatie permissions, and return consistent API Resources.
11. **Maintenance & Backup Safety:**
    - Module-managed backups live on the private `local` disk (`storage/app/private/backups/{db,files}`) and are never exposed via public URLs.
    - File backups archive `storage/app/public` only and explicitly exclude `.env`, `vendor`, `node_modules`, cache/tmp, and private KYC/ticket/booking attachments.
    - Every backup computes and verifies a SHA-256 checksum; the latest successful backup of each type and locked backups cannot be deleted.
    - Database restore requires `backups.restore` (Super Admin), exact typed confirmation (`RESTORE DATABASE <backup_number>`), checksum verification, and an automatic `pre_restore` backup before staging manual CLI restoration.
    - Production scheduling requires an active OS cron / Task Scheduler running `php artisan schedule:run` every minute.
