# PROJECT_STATE.md — Internet Recovery Management System (IRMS)

**Last Updated:** 2026-12-26 (Asia/Karachi)
**Current Phase:** Phase 5 Completed — System Complete (All 5 Phases Verified)
**Stack:** Core PHP 8.2 (Procedural), MySQL/MariaDB (`irms_db`), MySQLi Prepared Statements, Bootstrap 5.3, Vanilla JS + Fetch API, Chart.js 4.4, PWA (Service Worker + IndexedDB)

---

## 1. Completed Phase 1 Deliverables

### Database Architecture (`database/schema.sql`, `database/migrate.php`)
- Created `irms_db` (`utf8mb4_unicode_ci`, `+05:00` Asia/Karachi) with 18 InnoDB tables and strict foreign keys:
  - `users`, `app_settings`, `audit_logs`
  - `areas`, `packages`, `customers`, `agent_customer_assignments`
  - `invoices`, `payments`, `payment_allocations`, `customer_ledger` (append-only)
  - `cash_accounts`, `cash_transactions`, `agent_handovers`
  - `recovery_visits`, `connection_logs`, `notifications`, `offline_sync_log`
- Seeded default accounts (passwords hashed with `password_hash()`):
  - `admin` / `Admin@1234` (role: `admin`)
  - `manager` / `Manager@1234` (role: `manager`)
  - `accountant` / `Account@1234` (role: `accountant`)
  - `agent1` / `Agent@1234` (role: `agent`)
- Seeded default `app_settings` (`PKR`, `Asia/Karachi`, prefixes, `agent_hide_total_counts = 1`), `cash_accounts`, 3 sample `areas`, and 4 fixed `packages`.

### Core PHP Foundation & Security
- `config/app.php`: Timezone `Asia/Karachi`, currency `PKR`, production error logging to `logs/app_error.log` (`display_errors = 0`), auto-detected `BASE_URL`.
- `config/database.php`: Singleton `db()` with `MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT`, prepared statement helpers (`db_query`, `db_fetch_one`, `db_fetch_all`, `db_insert`), and transaction helpers (`db_begin`, `db_commit`, `db_rollback`).
- `includes/security.php`: Strict `IRMS_SESSID` session cookies (`httponly`, `samesite=Lax`), `e()` HTML escaping, `csrf_token()` / `csrf_field()` / `verify_csrf()` / `require_csrf()`, `json_response()`.
- `includes/helpers.php`: `redirect()` (before output), `set_flash()` / `get_flash()`, `format_pkr()`, `format_dt()`, `get_setting()`, `audit_log()`.
- `includes/auth.php`: Role-permission matrix (`admin`, `manager`, `accountant`, `agent`), `attempt_login()`, `logout_user()`, `require_login()`, `require_role()`, `api_require_login()`, `api_require_role()`.
- `.htaccess` deny rules on `config/`, `includes/`, `database/`, and `logs/`.

### UI Shell, PWA Base & User Management
- `assets/css/app.css`, `assets/js/app.js`: Deep navy (`#0A192F`) & electric blue (`#2563EB`) SaaS UI, responsive sidebar, mobile bottom navigation, online/offline status pill, CSRF-aware `window.irmsFetch()`.
- `manifest.json`, `sw.js`, `offline.html`, `assets/icons/icon-192.svg`, `assets/icons/icon-512.svg`: Installable PWA app shell with offline fallback.
- `index.php`, `login.php`, `logout.php`: Unified authentication & role-based routing.
- `dashboard.php`: Live DB-backed office dashboard (`admin`, `manager`, `accountant`).
- `agent/index.php`: Mobile-first PWA home for field recovery agents (`agent`).
- `users.php` & `api/users.php`: Admin-only staff user CRUD, role assignment, auto-provisioning of `agent_float` cash accounts, status toggling, and audit logging.

---

## 2. Phase 1 Verification Results

- **PHP Syntax Lint (`php -l`):** 17/17 PHP files passed with zero syntax errors.
- **Database Migration:** `php database/migrate.php` created all 18 tables and seeded initial data cleanly.
- **HTTP & Security Tests (`http://localhost/InternetRecovery`):**
  - Unauthenticated `api/users.php` -> `401`
  - PWA assets (`manifest.json`, `sw.js`, `offline.html`, CSS, JS, SVG icon) -> `200`
  - `login.php` -> `200` with 64-char CSRF token
  - `admin` login -> `200` redirected to `/InternetRecovery/dashboard.php`
  - `admin` `api/users.php` GET -> `200`
  - Missing CSRF on `api/users.php` POST -> `403`
  - `agent1` login -> `200` redirected to `/InternetRecovery/agent/index.php`
  - `agent1` access to `api/users.php` -> `403`
---

## 7. Offline Android APK Integration (`PHP-APP-TEMPLETE`)

- **Dual-Mode Database (`config/database.php`, `config/sqlite_mysqli.php`, `database/schema_sqlite.sql`, `database/bootstrap_sqlite.php`):**
  - Automatically runs on **MySQL (XAMPP)** on the Office PC and **SQLite3** inside the Android APK (`APP_DB_DRIVER=sqlite`, `APP_SQLITE_PATH`).
  - `SqliteMysqliConn` / `SqliteMysqliStmt` supports prepared statements (`prepare()`, `bind_param()`, `execute()`, `get_result()`) and translates `NOW()`, `CURDATE()`, `DATE_FORMAT()`, `DATE_SUB()`, `FOR UPDATE`, and `INSERT IGNORE` transparently.
  - Replaced MySQL-only `FIELD()` in `handovers.php` with standard SQL `CASE`.
- **Android Shell & CI/CD (`android/`, `.github/workflows/build.yml`, `.gitignore`):**
  - Customized `com.irms.recovery` (`IRMS Recovery`, port `18085`, `irms.db`, `APP_DB_DRIVER` / `APP_SQLITE_PATH`).
  - Configured `.github/workflows/build.yml` (`IRMS-Recovery-Offline-APK`) for NDK PHP 8.3 + SQLite3 ARM64 Bionic build and rolling OTA releases.
- **Verification:**
  - SQLite3 offline smoke test passed: auto-bootstrapped 18 tables + 4 users, created customer, generated `2026-12` bill (`2500`), collected PKR `1000` (`RCP-20261226-0001`), ledger balance `1500`.
  - MySQL XAMPP `login.php` returned `200`.

---

## 3. Completed Phase 2 Deliverables

### Areas & Fixed Packages
- `areas_packages.php`, `api/areas.php`, `api/packages.php`: CRUD + active/inactive toggling for service areas and fixed monthly PKR packages (`admin`, `manager` write; `accountant` read).

### Customer Management & Manual Connection Status
- `customers.php`, `api/customers.php`, `customer_view.php`: Customer directory with fast filtering (`q`, `area_id`, `status`), auto-generated unique `CUST-XXXX` account numbers, optional `custom_price` override, and manual `connection_status` (`active`, `suspended`, `disconnected`) updates with mandatory reason logged to `connection_logs` and `audit_logs`.

### Agent-Customer Assignments & Agent Search
- `assignments.php`, `api/assignments.php`: Bulk customer assignment to recovery agents (`role = 'agent'`) with area filtering and unassign support.
- `agent/customers.php`, `agent/customer.php`, `api/agent_customers.php`: Mobile-first PWA customer search and profile for recovery agents, respecting `agent_hide_total_counts = 1` (no total customer count exposed).

### Phase 2 Verification Results
- **PHP Syntax Lint (`php -l`):** 28/28 PHP files passed with zero syntax errors.
- **HTTP & Security Tests:**
  - `manager` login -> `200`, `areas_packages.php`, `customers.php`, `assignments.php`, `customer_view.php` -> `200`.
  - `api/customers.php` (`create`) -> created `CUST-0001` (`id=1`).
  - `api/customers.php` (`change_status`) -> updated to `suspended` with `connection_logs` entry.
  - `api/assignments.php` (`assign_bulk`) -> assigned `CUST-0001` to `agent1`.
  - `agent1` login -> `agent/customers.php`, `agent/customer.php`, `api/agent_customers.php?q=Tariq` returned `1` match with `hide_totals = true`.
  - `agent1` blocked (`403`) from `api/areas.php`, `api/packages.php`, `api/customers.php`, `api/assignments.php`.
---

## 7. Offline Android APK Integration (`PHP-APP-TEMPLETE`)

- **Dual-Mode Database (`config/database.php`, `config/sqlite_mysqli.php`, `database/schema_sqlite.sql`, `database/bootstrap_sqlite.php`):**
  - Automatically runs on **MySQL (XAMPP)** on the Office PC and **SQLite3** inside the Android APK (`APP_DB_DRIVER=sqlite`, `APP_SQLITE_PATH`).
  - `SqliteMysqliConn` / `SqliteMysqliStmt` supports prepared statements (`prepare()`, `bind_param()`, `execute()`, `get_result()`) and translates `NOW()`, `CURDATE()`, `DATE_FORMAT()`, `DATE_SUB()`, `FOR UPDATE`, and `INSERT IGNORE` transparently.
  - Replaced MySQL-only `FIELD()` in `handovers.php` with standard SQL `CASE`.
- **Android Shell & CI/CD (`android/`, `.github/workflows/build.yml`, `.gitignore`):**
  - Customized `com.irms.recovery` (`IRMS Recovery`, port `18085`, `irms.db`, `APP_DB_DRIVER` / `APP_SQLITE_PATH`).
  - Configured `.github/workflows/build.yml` (`IRMS-Recovery-Offline-APK`) for NDK PHP 8.3 + SQLite3 ARM64 Bionic build and rolling OTA releases.
- **Verification:**
  - SQLite3 offline smoke test passed: auto-bootstrapped 18 tables + 4 users, created customer, generated `2026-12` bill (`2500`), collected PKR `1000` (`RCP-20261226-0001`), ledger balance `1500`.
  - MySQL XAMPP `login.php` returned `200`.

---

## 4. Completed Phase 3 Deliverables

### Transactional Financial Core (`includes/finance.php`)
- `generate_monthly_bills()`: Generates monthly `INV-YYYYMM-XXXX` invoices for active customers, applies existing `advance_balance`, and appends `invoice` / `advance_use` entries to `customer_ledger`.
- `record_payment()`: Uses `db_begin()` + `FOR UPDATE` row locking, UUID idempotency (`client_uuid`), unique `RCP-YYYYMMDD-XXXX` receipt numbers, FIFO invoice allocation (`payment_allocations`), advance balance overflow, append-only `customer_ledger`, and `cash_accounts` + `cash_transactions` updates.
- `reverse_payment()`: Marks payment `reversed`, restores invoice/advance balances, appends compensating `reversal` debit to `customer_ledger`, and logs `reversal` cash transaction (never hard-deletes).

### Billing, Recovery Sheet, Collection & Receipts
- `billing.php`, `api/billing.php`: Monthly bill generation and printable **Pending vs. Paid Recovery Sheet** ("paper" view) with area & status filters.
- `payments.php`, `api/payments.php`, `receipt.php`: Payment collection, printable digital receipts, and `admin`/`accountant`-only payment reversals.
- `customer_view.php`, `agent/customer.php`, `dashboard.php`: Live collection & pending fee totals, customer ledger view, and mobile agent fee collection.

### Phase 3 Verification Results
- **PHP Syntax Lint (`php -l`):** 33/33 PHP files passed with zero syntax errors.
- **HTTP & Financial Integrity Tests:**
  - Generated `2026-12` invoice (`INV-202612-0001`, PKR 2,500).
  - `agent1` collected partial payment (PKR 1,000, `RCP-20261226-0001`) -> `dashboard.php` reflected `1,000`.
  - Duplicate `client_uuid` submission returned `duplicate: true` without double-posting.
  - `agent1` blocked (`403`) from payment reversal; `accountant` reversed payment cleanly with append-only `customer_ledger` (`2500 -> 1500 -> 2500`) and `cash_accounts` reconciled to `0.00`.
---

## 7. Offline Android APK Integration (`PHP-APP-TEMPLETE`)

- **Dual-Mode Database (`config/database.php`, `config/sqlite_mysqli.php`, `database/schema_sqlite.sql`, `database/bootstrap_sqlite.php`):**
  - Automatically runs on **MySQL (XAMPP)** on the Office PC and **SQLite3** inside the Android APK (`APP_DB_DRIVER=sqlite`, `APP_SQLITE_PATH`).
  - `SqliteMysqliConn` / `SqliteMysqliStmt` supports prepared statements (`prepare()`, `bind_param()`, `execute()`, `get_result()`) and translates `NOW()`, `CURDATE()`, `DATE_FORMAT()`, `DATE_SUB()`, `FOR UPDATE`, and `INSERT IGNORE` transparently.
  - Replaced MySQL-only `FIELD()` in `handovers.php` with standard SQL `CASE`.
- **Android Shell & CI/CD (`android/`, `.github/workflows/build.yml`, `.gitignore`):**
  - Customized `com.irms.recovery` (`IRMS Recovery`, port `18085`, `irms.db`, `APP_DB_DRIVER` / `APP_SQLITE_PATH`).
  - Configured `.github/workflows/build.yml` (`IRMS-Recovery-Offline-APK`) for NDK PHP 8.3 + SQLite3 ARM64 Bionic build and rolling OTA releases.
- **Verification:**
  - SQLite3 offline smoke test passed: auto-bootstrapped 18 tables + 4 users, created customer, generated `2026-12` bill (`2500`), collected PKR `1000` (`RCP-20261226-0001`), ledger balance `1500`.
  - MySQL XAMPP `login.php` returned `200`.

---

## 5. Completed Phase 4 Deliverables

### IndexedDB Offline Storage & Sync Engine
- `assets/js/offline-db.js`: Manages `irms_offline_db` (`customers` cache + `sync_queue` store) with unique `client_uuid` generation, automatic sync on `online` event, and live pending badge counters.
- `sw.js`: Updated to `irms-shell-v2` caching `assets/js/offline-db.js`.

### Offline-Capable Agent PWA & Sync APIs
- `api/visits.php`, `api/sync.php`: Recovery visit logging and batch synchronization endpoint with UUID deduplication and `offline_sync_log` persistence.
- `agent/customers.php`, `agent/customer.php`: Online search caches results into IndexedDB for offline fallback; offline fee collections and recovery visits queue safely in IndexedDB without data loss.
- `agent/sync.php`, `agent/index.php`: Offline Synchronization Center showing Pending, Synced, and Failed counts/items, plus agent's daily collection summary.

### Phase 4 Verification Results
- **PHP Syntax Lint (`php -l`):** 36/36 PHP files passed with zero syntax errors.
- **HTTP & Offline Sync Tests:**
  - `agent/sync.php` (`200`), `assets/js/offline-db.js` (`200`).
  - `api/sync.php` batch test (new payment UUID + duplicate payment UUID + new visit UUID) returned `synced,duplicate,synced`.
---

## 7. Offline Android APK Integration (`PHP-APP-TEMPLETE`)

- **Dual-Mode Database (`config/database.php`, `config/sqlite_mysqli.php`, `database/schema_sqlite.sql`, `database/bootstrap_sqlite.php`):**
  - Automatically runs on **MySQL (XAMPP)** on the Office PC and **SQLite3** inside the Android APK (`APP_DB_DRIVER=sqlite`, `APP_SQLITE_PATH`).
  - `SqliteMysqliConn` / `SqliteMysqliStmt` supports prepared statements (`prepare()`, `bind_param()`, `execute()`, `get_result()`) and translates `NOW()`, `CURDATE()`, `DATE_FORMAT()`, `DATE_SUB()`, `FOR UPDATE`, and `INSERT IGNORE` transparently.
  - Replaced MySQL-only `FIELD()` in `handovers.php` with standard SQL `CASE`.
- **Android Shell & CI/CD (`android/`, `.github/workflows/build.yml`, `.gitignore`):**
  - Customized `com.irms.recovery` (`IRMS Recovery`, port `18085`, `irms.db`, `APP_DB_DRIVER` / `APP_SQLITE_PATH`).
  - Configured `.github/workflows/build.yml` (`IRMS-Recovery-Offline-APK`) for NDK PHP 8.3 + SQLite3 ARM64 Bionic build and rolling OTA releases.
- **Verification:**
  - SQLite3 offline smoke test passed: auto-bootstrapped 18 tables + 4 users, created customer, generated `2026-12` bill (`2500`), collected PKR `1000` (`RCP-20261226-0001`), ledger balance `1500`.
  - MySQL XAMPP `login.php` returned `200`.

---

## 6. Completed Phase 5 Deliverables

### Cash Accounts & Agent Cash Handovers
- `handovers.php`, `agent/handover.php`, `api/handovers.php`: Agent float handover submission, office verification/rejection with `FOR UPDATE` row locking, double-entry `cash_transactions` (`handover_out` / `handover_in`), and automatic agent notifications.

### Financial Reports, Notifications, Audit Logs & Settings
- `reports.php`: Interactive Chart.js daily collection & area-wise recovery charts plus printable area and agent performance tables.
- `notifications.php`, `api/notifications.php`: Role/user notifications center with mark-read support.
- `audit_logs.php`: Immutable audit trail viewer (`admin`, `accountant`).
- `settings.php`, `api/settings.php`: Admin system configuration (ISP name, prefixes, due day, `agent_hide_total_counts`).
- `README.md`: Setup guide, default credentials, and architecture summary.

### Phase 5 & Final Verification Results
- **PHP Syntax Lint (`php -l`):** 45/45 PHP files passed with zero syntax errors.
- **HTTP & Reconciliation Tests:**
  - `agent1` submitted handover `HND-20261226-0001` (PKR 500) via `agent/handover.php` & `api/handovers.php`.
  - `accountant` verified handover -> `Ali Raza (Field Agent) Float` reconciled to `0.00` and `Main Office Cash` credited to `500.00`.
  - `handovers.php`, `reports.php`, `audit_logs.php`, `notifications.php`, `settings.php` all returned `200`.
  - `agent1` blocked (`403`) from `api/settings.php`.
---

## 7. Offline Android APK Integration (`PHP-APP-TEMPLETE`)

- **Dual-Mode Database (`config/database.php`, `config/sqlite_mysqli.php`, `database/schema_sqlite.sql`, `database/bootstrap_sqlite.php`):**
  - Automatically runs on **MySQL (XAMPP)** on the Office PC and **SQLite3** inside the Android APK (`APP_DB_DRIVER=sqlite`, `APP_SQLITE_PATH`).
  - `SqliteMysqliConn` / `SqliteMysqliStmt` supports prepared statements (`prepare()`, `bind_param()`, `execute()`, `get_result()`) and translates `NOW()`, `CURDATE()`, `DATE_FORMAT()`, `DATE_SUB()`, `FOR UPDATE`, and `INSERT IGNORE` transparently.
  - Replaced MySQL-only `FIELD()` in `handovers.php` with standard SQL `CASE`.
- **Android Shell & CI/CD (`android/`, `.github/workflows/build.yml`, `.gitignore`):**
  - Customized `com.irms.recovery` (`IRMS Recovery`, port `18085`, `irms.db`, `APP_DB_DRIVER` / `APP_SQLITE_PATH`).
  - Configured `.github/workflows/build.yml` (`IRMS-Recovery-Offline-APK`) for NDK PHP 8.3 + SQLite3 ARM64 Bionic build and rolling OTA releases.
- **Verification:**
  - SQLite3 offline smoke test passed: auto-bootstrapped 18 tables + 4 users, created customer, generated `2026-12` bill (`2500`), collected PKR `1000` (`RCP-20261226-0001`), ledger balance `1500`.
  - MySQL XAMPP `login.php` returned `200`.
