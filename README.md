# Internet Recovery Management System (IRMS)

A Core PHP (procedural) + MySQLi ISP Billing, Append-Only Customer Ledger, and Mobile-First Field Recovery PWA.

## Technology Stack
- **Backend:** Core PHP 8.2 (procedural, non-MVC), MySQL / MariaDB (`irms_db`), MySQLi prepared statements
- **Frontend:** HTML5, CSS3, Bootstrap 5.3, Vanilla JS + Fetch API, Chart.js 4.4
- **PWA / Offline:** Service Worker (`sw.js`), Web App Manifest (`manifest.json`), IndexedDB (`assets/js/offline-db.js`)
- **Locale:** Currency `PKR`, Timezone `Asia/Karachi`

## Setup Instructions
1. Place the project in `c:\xampp\htdocs\InternetRecovery`.
2. Start Apache and MySQL in XAMPP.
3. Run the database migration & seeder from the project root:
   ```bash
   php database/migrate.php
   ```
4. Open `http://localhost/InternetRecovery/` in your browser.

## Default Accounts
| Role | Username | Password |
| :--- | :--- | :--- |
| Administrator | `admin` | `Admin@1234` |
| Recovery Manager | `manager` | `Manager@1234` |
| Accountant | `accountant` | `Account@1234` |
| Field Recovery Agent | `agent1` | `Agent@1234` |

## Core Architecture Highlights
- **Append-Only Ledger (`customer_ledger`):** Historical ledger entries are never edited or deleted; reversals post compensating debit entries.
- **Row Locking & Transactions:** All billing, payment allocation, reversal, and cash handover operations use `db_begin()`, `FOR UPDATE`, and `db_commit()`.
- **Offline Sync & Deduplication:** Field agents can search cached customers and queue payments/visits offline in IndexedDB with unique `client_uuid`s.
- **Manual Connection Status:** No MikroTik/PPPoE/router integration; connection statuses (`active`, `suspended`, `disconnected`) are managed manually with full `connection_logs`.
