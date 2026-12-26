-- Server Seed SQL (Import directly in phpMyAdmin)
-- Creates/updates user `agent` / `Agent1234` (with `all` customer search scope) + sample areas, packages, customers, assignments & bills.

SET NAMES utf8mb4;

-- 1. Agent User: agent / Agent1234
INSERT INTO `users` (`username`, `full_name`, `phone`, `email`, `password_hash`, `role`, `customer_scope`, `is_active`)
VALUES ('agent', 'Field Recovery Agent', '0300-1234567', 'agent@irms.local', '$2y$10$mj41dkzV/veIQ1pJ1DBfROLM6XPhtO03to6oKSY1xrAWEE2.MY9Ki', 'agent', 'all', 1)
ON DUPLICATE KEY UPDATE
  `password_hash` = VALUES(`password_hash`),
  `role` = 'agent',
  `customer_scope` = 'all',
  `is_active` = 1;

-- Ensure agent_float cash account exists for `agent`
INSERT INTO `cash_accounts` (`name`, `account_type`, `owner_user_id`, `current_balance`, `is_active`)
SELECT 'Field Recovery Agent Float', 'agent_float', u.id, 0.00, 1
FROM `users` u
WHERE u.username = 'agent'
  AND NOT EXISTS (
    SELECT 1 FROM `cash_accounts` ca WHERE ca.owner_user_id = u.id AND ca.account_type = 'agent_float'
  );

-- 2. Sample Areas (if missing)
INSERT IGNORE INTO `areas` (`name`, `code`, `description`, `is_active`) VALUES
('Model Town', 'MTN', 'Model Town Blocks A-F', 1),
('Gulberg', 'GLB', 'Gulberg Sectors 1-3', 1),
('Johar Town', 'JHT', 'Johar Town Main Boulevard', 1);

-- 3. Sample Fixed Packages (if empty)
INSERT INTO `packages` (`name`, `speed_label`, `monthly_price`, `description`, `is_active`)
SELECT 'Basic Home 5Mbps', '5 Mbps', 1500.00, 'Standard home internet package', 1
WHERE NOT EXISTS (SELECT 1 FROM `packages` WHERE `name` = 'Basic Home 5Mbps');

INSERT INTO `packages` (`name`, `speed_label`, `monthly_price`, `description`, `is_active`)
SELECT 'Family Plus 10Mbps', '10 Mbps', 2500.00, 'High-speed family internet package', 1
WHERE NOT EXISTS (SELECT 1 FROM `packages` WHERE `name` = 'Family Plus 10Mbps');

INSERT INTO `packages` (`name`, `speed_label`, `monthly_price`, `description`, `is_active`)
SELECT 'Ultra Fiber 20Mbps', '20 Mbps', 4000.00, 'Ultra-fast fiber package', 1
WHERE NOT EXISTS (SELECT 1 FROM `packages` WHERE `name` = 'Ultra Fiber 20Mbps');

-- 4. Sample Customers
INSERT IGNORE INTO `customers` (`account_no`, `full_name`, `phone`, `address`, `area_id`, `package_id`, `connection_status`, `billing_day`, `is_active`)
SELECT 'CUST-1001', 'Hamza Tariq', '0300-4455661', 'House 10, Block B, Model Town',
       (SELECT id FROM areas ORDER BY id ASC LIMIT 1),
       (SELECT id FROM packages ORDER BY id ASC LIMIT 1),
       'active', 1, 1;

INSERT IGNORE INTO `customers` (`account_no`, `full_name`, `phone`, `address`, `area_id`, `package_id`, `connection_status`, `billing_day`, `is_active`)
SELECT 'CUST-1002', 'Saad Malik', '0321-5566772', 'Flat 4, Gulberg Sector 2',
       (SELECT id FROM areas ORDER BY id ASC LIMIT 1),
       (SELECT id FROM packages ORDER BY id DESC LIMIT 1),
       'active', 1, 1;

INSERT IGNORE INTO `customers` (`account_no`, `full_name`, `phone`, `address`, `area_id`, `package_id`, `connection_status`, `billing_day`, `is_active`)
SELECT 'CUST-1003', 'Kashif Mehmood', '0333-6677883', 'Street 8, Johar Town',
       (SELECT id FROM areas ORDER BY id ASC LIMIT 1),
       (SELECT id FROM packages ORDER BY id ASC LIMIT 1),
       'active', 1, 1;

INSERT IGNORE INTO `customers` (`account_no`, `full_name`, `phone`, `address`, `area_id`, `package_id`, `connection_status`, `billing_day`, `is_active`)
SELECT 'CUST-1004', 'Awais Raza', '0345-7788994', 'House 19, Model Town',
       (SELECT id FROM areas ORDER BY id ASC LIMIT 1),
       (SELECT id FROM packages ORDER BY id DESC LIMIT 1),
       'active', 1, 1;

-- 5. Assign sample customers to `agent`
INSERT INTO `agent_customer_assignments` (`agent_id`, `customer_id`, `is_active`)
SELECT u.id, c.id, 1
FROM `users` u
INNER JOIN `customers` c ON c.account_no IN ('CUST-1001','CUST-1002','CUST-1003','CUST-1004')
WHERE u.username = 'agent'
  AND NOT EXISTS (
    SELECT 1 FROM `agent_customer_assignments` aca WHERE aca.customer_id = c.id AND aca.is_active = 1
  );
