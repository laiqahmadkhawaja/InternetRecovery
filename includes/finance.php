<?php
/**
 * Core Financial Engine (Transactional, Append-Only Ledger, Row Locking)
 * - Monthly Invoice Generation (with automatic Advance Balance application)
 * - Payment Collection (FIFO invoice allocation + advance overflow + UUID deduplication)
 * - Payment Reversal (compensating ledger & cash entries, never hard-deleted)
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

/**
 * Get current net ledger balance for a customer (positive = owes money, negative = advance).
 */
function get_customer_ledger_balance(int $customerId): float
{
    $row = db_fetch_one(
        "SELECT balance_after FROM customer_ledger WHERE customer_id = ? ORDER BY id DESC LIMIT 1",
        'i',
        [$customerId]
    );
    return $row ? (float)$row['balance_after'] : 0.00;
}

/**
 * Get default cash account ID for a user (agent_float for agents, Main Office Cash for office).
 */
function get_default_cash_account_id(int $userId, string $role): int
{
    if ($role === 'agent') {
        $acc = db_fetch_one(
            "SELECT id FROM cash_accounts WHERE owner_user_id = ? AND account_type = 'agent_float' AND is_active = 1 LIMIT 1",
            'i',
            [$userId]
        );
        if ($acc) {
            return (int)$acc['id'];
        }
    }

    $office = db_fetch_one(
        "SELECT id FROM cash_accounts WHERE account_type = 'cash_in_hand' AND is_active = 1 ORDER BY id ASC LIMIT 1"
    );
    if (!$office) {
        throw new RuntimeException('No active cash account configured.');
    }
    return (int)$office['id'];
}

/**
 * Generate monthly invoices for all active customers who don't yet have one for $billingMonth (YYYY-MM).
 */
function generate_monthly_bills(string $billingMonth, int $actorId): array
{
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $billingMonth)) {
        throw new InvalidArgumentException('Invalid billing month format (expected YYYY-MM).');
    }

    $dueDay = max(1, min(28, (int)get_setting('default_due_day', '10')));
    $invPrefix = get_setting('invoice_prefix', 'INV-');
    $dueDate = $billingMonth . '-' . str_pad((string)$dueDay, 2, '0', STR_PAD_LEFT);
    $monthCompact = str_replace('-', '', $billingMonth);

    $customers = db_fetch_all(
        "SELECT c.id, c.account_no, c.package_id, c.advance_balance,
                COALESCE(c.custom_price, p.monthly_price) AS bill_amount
         FROM customers c
         INNER JOIN packages p ON p.id = c.package_id
         WHERE c.is_active = 1
           AND c.connection_status = 'active'
           AND NOT EXISTS (
               SELECT 1 FROM invoices i
               WHERE i.customer_id = c.id AND i.billing_month = ? AND i.status != 'void'
           )
         ORDER BY c.id ASC",
        's',
        [$billingMonth]
    );

    $createdCount = 0;
    $totalBilled = 0.0;

    foreach ($customers as $cust) {
        $cid = (int)$cust['id'];
        $pkgId = (int)$cust['package_id'];
        $amount = round((float)$cust['bill_amount'], 2);
        if ($amount <= 0) {
            continue;
        }

        db_begin();
        try {
            // Lock customer row
            $locked = db_fetch_one("SELECT id, advance_balance FROM customers WHERE id = ? FOR UPDATE", 'i', [$cid]);
            if (!$locked) {
                db_rollback();
                continue;
            }

            // Double-check inside transaction
            $exists = db_fetch_one(
                "SELECT id FROM invoices WHERE customer_id = ? AND billing_month = ? AND status != 'void' LIMIT 1",
                'is',
                [$cid, $billingMonth]
            );
            if ($exists) {
                db_rollback();
                continue;
            }

            $invoiceNo = $invPrefix . $monthCompact . '-' . str_pad((string)$cid, 4, '0', STR_PAD_LEFT);
            $advance = round((float)$locked['advance_balance'], 2);
            $appliedAdvance = min($advance, $amount);
            $invStatus = 'unpaid';
            if ($appliedAdvance >= $amount) {
                $invStatus = 'paid';
            } elseif ($appliedAdvance > 0) {
                $invStatus = 'partial';
            }

            $invoiceId = db_insert(
                "INSERT INTO invoices (invoice_no, customer_id, billing_month, package_id, amount, paid_amount, status, due_date, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                'sisiddssi',
                [$invoiceNo, $cid, $billingMonth, $pkgId, $amount, $appliedAdvance, $invStatus, $dueDate, $actorId]
            );

            $prevBalance = get_customer_ledger_balance($cid);
            $newBalance = round($prevBalance + $amount, 2);

            db_insert(
                "INSERT INTO customer_ledger
                 (customer_id, entry_date, entry_type, reference_type, reference_id, description, debit, credit, balance_after, created_by)
                 VALUES (?, NOW(), 'invoice', 'invoices', ?, ?, ?, 0.00, ?, ?)",
                'iisddi',
                [$cid, $invoiceId, "Monthly Bill {$billingMonth} ({$invoiceNo})", $amount, $newBalance, $actorId]
            );

            if ($appliedAdvance > 0) {
                $remainingAdvance = round($advance - $appliedAdvance, 2);
                db_query("UPDATE customers SET advance_balance = ? WHERE id = ?", 'di', [$remainingAdvance, $cid]);
                $afterAdvBalance = round($newBalance - $appliedAdvance, 2);
                db_insert(
                    "INSERT INTO customer_ledger
                     (customer_id, entry_date, entry_type, reference_type, reference_id, description, debit, credit, balance_after, created_by)
                     VALUES (?, NOW(), 'advance_use', 'invoices', ?, ?, 0.00, ?, ?, ?)",
                    'iisddi',
                    [$cid, $invoiceId, "Advance applied to {$invoiceNo}", $appliedAdvance, $afterAdvBalance, $actorId]
                );
            }

            db_commit();
            $createdCount++;
            $totalBilled += $amount;
        } catch (Throwable $e) {
            try { db_rollback(); } catch (Throwable) {}
            throw $e;
        }
    }

    audit_log('billing.generate_month', 'invoices', null, null, [
        'billing_month' => $billingMonth,
        'created_count' => $createdCount,
        'total_billed' => $totalBilled,
    ], $actorId);

    return [
        'created_count' => $createdCount,
        'total_billed' => $totalBilled,
    ];
}

/**
 * Record a customer payment with FIFO invoice allocation, advance overflow,
 * append-only ledger entry, cash account credit, and UUID deduplication.
 */
function record_payment(array $data, array $actor): array
{
    $customerId = (int)($data['customer_id'] ?? 0);
    $amount = round((float)($data['amount'] ?? 0), 2);
    $method = (string)($data['payment_method'] ?? 'cash');
    $clientUuid = trim((string)($data['client_uuid'] ?? ''));
    $notes = trim((string)($data['notes'] ?? ''));
    $cashAccountId = (int)($data['cash_account_id'] ?? 0);

    $allowedMethods = ['cash', 'bank_transfer', 'jazzcash', 'easypaisa'];
    if ($customerId <= 0 || $amount <= 0 || !in_array($method, $allowedMethods, true)) {
        throw new InvalidArgumentException('Valid customer, positive amount (PKR), and payment method are required.');
    }

    if ($clientUuid !== '' && !preg_match('/^[0-9a-fA-F-]{36}$/', $clientUuid)) {
        throw new InvalidArgumentException('Invalid client UUID.');
    }
    if ($clientUuid === '') {
        $clientUuid = sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            random_int(0, 0xffff), random_int(0, 0xffff),
            random_int(0, 0xffff),
            random_int(0, 0x0fff) | 0x4000,
            random_int(0, 0x3fff) | 0x8000,
            random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff)
        );
    }

    // Idempotency check
    $dup = db_fetch_one("SELECT id, receipt_no, amount FROM payments WHERE client_uuid = ? LIMIT 1", 's', [$clientUuid]);
    if ($dup) {
        return [
            'ok' => true,
            'duplicate' => true,
            'payment_id' => (int)$dup['id'],
            'receipt_no' => $dup['receipt_no'],
            'amount' => (float)$dup['amount'],
        ];
    }

    if ($cashAccountId <= 0) {
        $cashAccountId = get_default_cash_account_id((int)$actor['id'], (string)$actor['role']);
    }

    db_begin();
    try {
        $customer = db_fetch_one("SELECT id, full_name, account_no, advance_balance FROM customers WHERE id = ? FOR UPDATE", 'i', [$customerId]);
        if (!$customer) {
            db_rollback();
            throw new RuntimeException('Customer not found.');
        }

        $cashAccount = db_fetch_one("SELECT id, current_balance FROM cash_accounts WHERE id = ? AND is_active = 1 FOR UPDATE", 'i', [$cashAccountId]);
        if (!$cashAccount) {
            db_rollback();
            throw new RuntimeException('Cash account not found or inactive.');
        }

        $rcpPrefix = get_setting('receipt_prefix', 'RCP-');
        $datePart = date('Ymd');
        $seqRow = db_fetch_one("SELECT COALESCE(MAX(id), 0) + 1 AS next_id FROM payments");
        $receiptNo = $rcpPrefix . $datePart . '-' . str_pad((string)($seqRow['next_id'] ?? 1), 4, '0', STR_PAD_LEFT);

        $syncedVal = (db_driver() === 'sqlite') ? null : date('Y-m-d H:i:s');
        $paymentId = db_insert(
            "INSERT INTO payments
             (receipt_no, client_uuid, customer_id, collected_by, amount, payment_method, cash_account_id, payment_date, status, synced_at, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), 'posted', ?, ?)",
            'ssiidsiss',
            [$receiptNo, $clientUuid, $customerId, (int)$actor['id'], $amount, $method, $cashAccountId, $syncedVal, $notes ?: null]
        );

        // Allocate FIFO across unpaid/partial invoices
        $openInvoices = db_fetch_all(
            "SELECT id, invoice_no, amount, paid_amount
             FROM invoices
             WHERE customer_id = ? AND status IN ('unpaid','partial')
             ORDER BY billing_month ASC, id ASC FOR UPDATE",
            'i',
            [$customerId]
        );

        $remaining = $amount;
        foreach ($openInvoices as $inv) {
            if ($remaining <= 0) {
                break;
            }
            $invId = (int)$inv['id'];
            $invDue = round((float)$inv['amount'] - (float)$inv['paid_amount'], 2);
            if ($invDue <= 0) {
                continue;
            }

            $alloc = min($remaining, $invDue);
            $newPaid = round((float)$inv['paid_amount'] + $alloc, 2);
            $newStatus = ($newPaid >= (float)$inv['amount']) ? 'paid' : 'partial';

            db_query("UPDATE invoices SET paid_amount = ?, status = ? WHERE id = ?", 'dsi', [$newPaid, $newStatus, $invId]);
            db_insert(
                "INSERT INTO payment_allocations (payment_id, invoice_id, allocation_type, amount)
                 VALUES (?, ?, 'invoice', ?)",
                'iid',
                [$paymentId, $invId, $alloc]
            );

            $remaining = round($remaining - $alloc, 2);
        }

        // Any leftover amount becomes customer advance balance
        if ($remaining > 0) {
            $newAdvance = round((float)$customer['advance_balance'] + $remaining, 2);
            db_query("UPDATE customers SET advance_balance = ? WHERE id = ?", 'di', [$newAdvance, $customerId]);
            db_insert(
                "INSERT INTO payment_allocations (payment_id, invoice_id, allocation_type, amount)
                 VALUES (?, NULL, 'advance', ?)",
                'id',
                [$paymentId, $remaining]
            );
        }

        // Append-only customer ledger entry
        $prevBalance = get_customer_ledger_balance($customerId);
        $newBalance = round($prevBalance - $amount, 2);
        db_insert(
            "INSERT INTO customer_ledger
             (customer_id, entry_date, entry_type, reference_type, reference_id, description, debit, credit, balance_after, created_by)
             VALUES (?, NOW(), 'payment', 'payments', ?, ?, 0.00, ?, ?, ?)",
            'iisddi',
            [$customerId, $paymentId, "Payment Received ({$receiptNo}, {$method})", $amount, $newBalance, (int)$actor['id']]
        );

        // Credit cash account & log cash_transactions
        $newCashBal = round((float)$cashAccount['current_balance'] + $amount, 2);
        db_query("UPDATE cash_accounts SET current_balance = ? WHERE id = ?", 'di', [$newCashBal, $cashAccountId]);
        db_insert(
            "INSERT INTO cash_transactions
             (cash_account_id, tx_type, amount, direction, reference_type, reference_id, description, created_by)
             VALUES (?, 'collection', ?, 'in', 'payments', ?, ?, ?)",
            'idisi',
            [$cashAccountId, $amount, $paymentId, "Collection {$receiptNo} from {$customer['full_name']}", (int)$actor['id']]
        );

        audit_log('payment.create', 'payments', $paymentId, null, [
            'receipt_no' => $receiptNo,
            'customer_id' => $customerId,
            'amount' => $amount,
            'method' => $method,
        ], (int)$actor['id']);

        db_commit();
        return [
            'ok' => true,
            'duplicate' => false,
            'payment_id' => $paymentId,
            'receipt_no' => $receiptNo,
            'amount' => $amount,
        ];
    } catch (Throwable $e) {
        try { db_rollback(); } catch (Throwable) {}
        throw $e;
    }
}

/**
 * Reverse a posted payment via compensating entries (never hard-deletes).
 */
function reverse_payment(int $paymentId, string $reason, array $actor): void
{
    if ($paymentId <= 0 || trim($reason) === '') {
        throw new InvalidArgumentException('Valid payment ID and reversal reason are required.');
    }

    db_begin();
    try {
        $payment = db_fetch_one("SELECT * FROM payments WHERE id = ? FOR UPDATE", 'i', [$paymentId]);
        if (!$payment) {
            db_rollback();
            throw new RuntimeException('Payment not found.');
        }
        if ($payment['status'] === 'reversed') {
            db_rollback();
            throw new RuntimeException('Payment is already reversed.');
        }

        $customerId = (int)$payment['customer_id'];
        $amount = (float)$payment['amount'];
        $cashAccountId = (int)$payment['cash_account_id'];

        $customer = db_fetch_one("SELECT id, advance_balance FROM customers WHERE id = ? FOR UPDATE", 'i', [$customerId]);
        $allocs = db_fetch_all("SELECT * FROM payment_allocations WHERE payment_id = ?", 'i', [$paymentId]);

        foreach ($allocs as $al) {
            $alAmt = (float)$al['amount'];
            if ($al['allocation_type'] === 'invoice' && $al['invoice_id']) {
                $inv = db_fetch_one("SELECT id, amount, paid_amount FROM invoices WHERE id = ? FOR UPDATE", 'i', [(int)$al['invoice_id']]);
                if ($inv) {
                    $newPaid = max(0.0, round((float)$inv['paid_amount'] - $alAmt, 2));
                    $newStatus = $newPaid <= 0 ? 'unpaid' : ($newPaid >= (float)$inv['amount'] ? 'paid' : 'partial');
                    db_query("UPDATE invoices SET paid_amount = ?, status = ? WHERE id = ?", 'dsi', [$newPaid, $newStatus, (int)$inv['id']]);
                }
            } elseif ($al['allocation_type'] === 'advance') {
                $newAdv = max(0.0, round((float)$customer['advance_balance'] - $alAmt, 2));
                db_query("UPDATE customers SET advance_balance = ? WHERE id = ?", 'di', [$newAdv, $customerId]);
                $customer['advance_balance'] = $newAdv;
            }
        }

        db_query(
            "UPDATE payments SET status = 'reversed', reversed_by = ?, reversed_at = NOW(), reversal_reason = ? WHERE id = ?",
            'isi',
            [(int)$actor['id'], $reason, $paymentId]
        );

        // Append-only compensating debit in customer_ledger
        $prevBalance = get_customer_ledger_balance($customerId);
        $newBalance = round($prevBalance + $amount, 2);
        db_insert(
            "INSERT INTO customer_ledger
             (customer_id, entry_date, entry_type, reference_type, reference_id, description, debit, credit, balance_after, created_by)
             VALUES (?, NOW(), 'reversal', 'payments', ?, ?, ?, 0.00, ?, ?)",
            'iisddi',
            [$customerId, $paymentId, "Reversal of {$payment['receipt_no']}: {$reason}", $amount, $newBalance, (int)$actor['id']]
        );

        // Debit cash account
        if ($cashAccountId > 0) {
            $cashAcc = db_fetch_one("SELECT id, current_balance FROM cash_accounts WHERE id = ? FOR UPDATE", 'i', [$cashAccountId]);
            if ($cashAcc) {
                $newCashBal = round((float)$cashAcc['current_balance'] - $amount, 2);
                db_query("UPDATE cash_accounts SET current_balance = ? WHERE id = ?", 'di', [$newCashBal, $cashAccountId]);
                db_insert(
                    "INSERT INTO cash_transactions
                     (cash_account_id, tx_type, amount, direction, reference_type, reference_id, description, created_by)
                     VALUES (?, 'reversal', ?, 'out', 'payments', ?, ?, ?)",
                    'idisi',
                    [$cashAccountId, $amount, $paymentId, "Reversal {$payment['receipt_no']}: {$reason}", (int)$actor['id']]
                );
            }
        }

        audit_log('payment.reverse', 'payments', $paymentId, ['status' => 'posted'], ['status' => 'reversed', 'reason' => $reason], (int)$actor['id']);
        db_commit();
    } catch (Throwable $e) {
        try { db_rollback(); } catch (Throwable) {}
        throw $e;
    }
}
