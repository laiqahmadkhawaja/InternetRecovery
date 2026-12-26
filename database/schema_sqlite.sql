-- IRMS SQLite3 Schema (Offline Android APK)

CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  username TEXT NOT NULL UNIQUE,
  full_name TEXT NOT NULL,
  phone TEXT DEFAULT NULL,
  email TEXT DEFAULT NULL,
  password_hash TEXT NOT NULL,
  role TEXT NOT NULL DEFAULT 'agent',
  customer_scope TEXT NOT NULL DEFAULT 'assigned',
  is_active INTEGER NOT NULL DEFAULT 1,
  last_login_at TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS app_settings (
  setting_key TEXT PRIMARY KEY,
  setting_value TEXT DEFAULT NULL,
  setting_group TEXT NOT NULL DEFAULT 'general',
  updated_by INTEGER DEFAULT NULL,
  updated_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS audit_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER DEFAULT NULL,
  action TEXT NOT NULL,
  entity_type TEXT NOT NULL,
  entity_id INTEGER DEFAULT NULL,
  old_values TEXT DEFAULT NULL,
  new_values TEXT DEFAULT NULL,
  ip_address TEXT DEFAULT NULL,
  user_agent TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS areas (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  code TEXT NOT NULL UNIQUE,
  description TEXT DEFAULT NULL,
  is_active INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS packages (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  speed_label TEXT NOT NULL,
  monthly_price REAL NOT NULL,
  description TEXT DEFAULT NULL,
  is_active INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS customers (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_no TEXT NOT NULL UNIQUE,
  full_name TEXT NOT NULL,
  father_name TEXT DEFAULT NULL,
  phone TEXT NOT NULL,
  alt_phone TEXT DEFAULT NULL,
  cnic TEXT DEFAULT NULL,
  address TEXT NOT NULL,
  area_id INTEGER NOT NULL,
  package_id INTEGER NOT NULL,
  custom_price REAL DEFAULT NULL,
  connection_status TEXT NOT NULL DEFAULT 'active',
  billing_day INTEGER NOT NULL DEFAULT 1,
  advance_balance REAL NOT NULL DEFAULT 0.00,
  notes TEXT DEFAULT NULL,
  is_active INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS agent_customer_assignments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  agent_id INTEGER NOT NULL,
  customer_id INTEGER NOT NULL,
  assigned_by INTEGER DEFAULT NULL,
  assigned_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
  unassigned_at TEXT DEFAULT NULL,
  is_active INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS invoices (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  invoice_no TEXT NOT NULL UNIQUE,
  customer_id INTEGER NOT NULL,
  billing_month TEXT NOT NULL,
  package_id INTEGER NOT NULL,
  amount REAL NOT NULL,
  paid_amount REAL NOT NULL DEFAULT 0.00,
  status TEXT NOT NULL DEFAULT 'unpaid',
  due_date TEXT NOT NULL,
  issued_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
  created_by INTEGER DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  UNIQUE(customer_id, billing_month)
);

CREATE TABLE IF NOT EXISTS cash_accounts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  account_type TEXT NOT NULL,
  owner_user_id INTEGER DEFAULT NULL,
  current_balance REAL NOT NULL DEFAULT 0.00,
  is_active INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS payments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  receipt_no TEXT NOT NULL UNIQUE,
  client_uuid TEXT UNIQUE DEFAULT NULL,
  customer_id INTEGER NOT NULL,
  collected_by INTEGER NOT NULL,
  amount REAL NOT NULL,
  payment_method TEXT NOT NULL DEFAULT 'cash',
  cash_account_id INTEGER DEFAULT NULL,
  payment_date TEXT NOT NULL DEFAULT (datetime('now','localtime')),
  status TEXT NOT NULL DEFAULT 'posted',
  reversed_by INTEGER DEFAULT NULL,
  reversed_at TEXT DEFAULT NULL,
  reversal_reason TEXT DEFAULT NULL,
  synced_at TEXT DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS payment_allocations (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  payment_id INTEGER NOT NULL,
  invoice_id INTEGER DEFAULT NULL,
  allocation_type TEXT NOT NULL DEFAULT 'invoice',
  amount REAL NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS customer_ledger (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  customer_id INTEGER NOT NULL,
  entry_date TEXT NOT NULL DEFAULT (datetime('now','localtime')),
  entry_type TEXT NOT NULL,
  reference_type TEXT NOT NULL,
  reference_id INTEGER NOT NULL,
  description TEXT NOT NULL,
  debit REAL NOT NULL DEFAULT 0.00,
  credit REAL NOT NULL DEFAULT 0.00,
  balance_after REAL NOT NULL,
  created_by INTEGER DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS cash_transactions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  cash_account_id INTEGER NOT NULL,
  tx_type TEXT NOT NULL,
  amount REAL NOT NULL,
  direction TEXT NOT NULL,
  reference_type TEXT NOT NULL,
  reference_id INTEGER NOT NULL,
  description TEXT NOT NULL,
  created_by INTEGER DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS agent_handovers (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  handover_no TEXT NOT NULL UNIQUE,
  agent_id INTEGER NOT NULL,
  received_by INTEGER DEFAULT NULL,
  from_account_id INTEGER NOT NULL,
  to_account_id INTEGER NOT NULL,
  amount REAL NOT NULL,
  status TEXT NOT NULL DEFAULT 'pending',
  submitted_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
  verified_at TEXT DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  rejection_reason TEXT DEFAULT NULL
);

CREATE TABLE IF NOT EXISTS recovery_visits (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  client_uuid TEXT UNIQUE DEFAULT NULL,
  customer_id INTEGER NOT NULL,
  agent_id INTEGER NOT NULL,
  visit_status TEXT NOT NULL,
  promised_date TEXT DEFAULT NULL,
  remarks TEXT DEFAULT NULL,
  visited_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
  synced_at TEXT DEFAULT NULL
);

CREATE TABLE IF NOT EXISTS connection_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  customer_id INTEGER NOT NULL,
  previous_status TEXT NOT NULL,
  new_status TEXT NOT NULL,
  reason TEXT DEFAULT NULL,
  changed_by INTEGER DEFAULT NULL,
  changed_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS notifications (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER DEFAULT NULL,
  role_target TEXT DEFAULT NULL,
  title TEXT NOT NULL,
  message TEXT NOT NULL,
  is_read INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS offline_sync_log (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  client_uuid TEXT NOT NULL UNIQUE,
  user_id INTEGER NOT NULL,
  operation_type TEXT NOT NULL,
  payload_json TEXT NOT NULL,
  status TEXT NOT NULL,
  error_message TEXT DEFAULT NULL,
  processed_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS staff_salaries (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  salary_no TEXT NOT NULL UNIQUE,
  user_id INTEGER NOT NULL,
  salary_month TEXT NOT NULL,
  amount REAL NOT NULL,
  cash_account_id INTEGER NOT NULL,
  payment_method TEXT NOT NULL DEFAULT 'cash',
  paid_by INTEGER NOT NULL,
  paid_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
  status TEXT NOT NULL DEFAULT 'posted',
  notes TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS expenses (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  expense_no TEXT NOT NULL UNIQUE,
  expense_date TEXT NOT NULL,
  category TEXT NOT NULL,
  title TEXT NOT NULL,
  amount REAL NOT NULL,
  cash_account_id INTEGER NOT NULL,
  payment_method TEXT NOT NULL DEFAULT 'cash',
  created_by INTEGER NOT NULL,
  status TEXT NOT NULL DEFAULT 'posted',
  notes TEXT DEFAULT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS migrations (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  migration_name TEXT NOT NULL UNIQUE,
  batch INTEGER NOT NULL DEFAULT 1,
  executed_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);
