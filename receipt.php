<?php
/**
 * Printable Digital Receipt
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/finance.php';

$user = require_login();
$paymentId = (int)($_GET['id'] ?? 0);

if ($paymentId <= 0) {
    redirect('index.php');
}

$payment = db_fetch_one(
    "SELECT p.*, c.account_no, c.full_name AS customer_name, c.phone AS customer_phone, c.address AS customer_address,
            a.name AS area_name, pkg.name AS package_name, u.full_name AS collector_name
     FROM payments p
     INNER JOIN customers c ON c.id = p.customer_id
     INNER JOIN areas a ON a.id = c.area_id
     INNER JOIN packages pkg ON pkg.id = c.package_id
     INNER JOIN users u ON u.id = p.collected_by
     WHERE p.id = ? LIMIT 1",
    'i',
    [$paymentId]
);

if (!$payment) {
    set_flash('warning', 'Receipt not found.');
    redirect('index.php');
}

// Agents can only view receipts they collected
if ($user['role'] === 'agent' && (int)$payment['collected_by'] !== (int)$user['id']) {
    http_response_code(403);
    redirect('agent/index.php');
}

$allocs = db_fetch_all(
    "SELECT pa.*, i.invoice_no, i.billing_month
     FROM payment_allocations pa
     LEFT JOIN invoices i ON i.id = pa.invoice_id
     WHERE pa.payment_id = ?",
    'i',
    [$paymentId]
);

$ispName = get_setting('isp_name', 'IRMS FiberNet ISP');
$backUrl = $user['role'] === 'agent' ? 'agent/customer.php?id=' . (int)$payment['customer_id'] : 'payments.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Receipt <?= e($payment['receipt_no']) ?> | <?= e($ispName) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    body { background: #F1F5F9; font-family: 'Inter', -apple-system, sans-serif; }
    .receipt-card { max-width: 440px; margin: 24px auto; background: #fff; border-radius: 14px; border: 1px solid #E2E8F0; overflow: hidden; }
    .receipt-head { background: #0A192F; color: #fff; padding: 20px; text-align: center; }
    @media print {
      body { background: #fff; }
      .no-print { display: none !important; }
      .receipt-card { margin: 0 auto; border: none; box-shadow: none; }
    }
  </style>
</head>
<body>
  <div class="receipt-card shadow-sm">
    <div class="receipt-head">
      <div class="small text-white-50 text-uppercase fw-semibold"><?= e($ispName) ?></div>
      <h1 class="h5 fw-bold mb-1 mt-1">Payment Receipt</h1>
      <div class="small"><?= e($payment['receipt_no']) ?></div>
      <?php if ($payment['status'] === 'reversed'): ?>
        <span class="badge bg-danger mt-2">REVERSED</span>
      <?php else: ?>
        <span class="badge bg-success mt-2">PAID</span>
      <?php endif; ?>
    </div>

    <div class="p-4">
      <div class="text-center pb-3 mb-3 border-bottom">
        <div class="small text-muted">Amount Received</div>
        <div class="h3 fw-bold text-primary mb-0"><?= e(format_pkr($payment['amount'])) ?></div>
        <div class="small text-muted text-capitalize mt-1"><?= e(str_replace('_', ' ', $payment['payment_method'])) ?></div>
      </div>

      <dl class="row small mb-3">
        <dt class="col-5 text-muted">Customer</dt>
        <dd class="col-7 fw-semibold"><?= e($payment['customer_name']) ?></dd>
        <dt class="col-5 text-muted">Account #</dt>
        <dd class="col-7"><?= e($payment['account_no']) ?></dd>
        <dt class="col-5 text-muted">Area</dt>
        <dd class="col-7"><?= e($payment['area_name']) ?></dd>
        <dt class="col-5 text-muted">Package</dt>
        <dd class="col-7"><?= e($payment['package_name']) ?></dd>
        <dt class="col-5 text-muted">Date &amp; Time</dt>
        <dd class="col-7"><?= e(format_dt($payment['payment_date'])) ?></dd>
        <dt class="col-5 text-muted">Collected By</dt>
        <dd class="col-7"><?= e($payment['collector_name']) ?></dd>
      </dl>

      <?php if (!empty($allocs)): ?>
        <div class="border-top pt-2 mb-3">
          <div class="small fw-semibold text-muted mb-1">Allocation</div>
          <?php foreach ($allocs as $al): ?>
            <div class="d-flex justify-content-between small">
              <span>
                <?= $al['allocation_type'] === 'advance'
                    ? 'Advance Balance'
                    : ('Bill ' . e($al['billing_month'] ?? '') . ' (' . e($al['invoice_no'] ?? '') . ')') ?>
              </span>
              <span class="fw-semibold"><?= e(format_pkr($al['amount'])) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="d-flex gap-2 no-print mt-4">
        <a href="<?= e(url($backUrl)) ?>" class="btn btn-outline-secondary btn-sm">Back</a>
        <button type="button" onclick="(window.IRMSAndroid && window.IRMSAndroid.printPage) ? window.IRMSAndroid.printPage() : window.print()" class="btn btn-outline-primary btn-sm flex-fill">
          <i class="bi bi-printer me-1"></i> Print
        </button>
        <button type="button" id="shareReceiptBtn" class="btn btn-success btn-sm flex-fill fw-semibold">
          <i class="bi bi-whatsapp me-1"></i> Share Picture
        </button>
      </div>
    </div>
  </div>

<script>
document.getElementById('shareReceiptBtn').addEventListener('click', async () => {
  const btn = document.getElementById('shareReceiptBtn');
  btn.disabled = true;

  try {
    // Draw crisp high-DPI receipt PNG offline on HTML5 Canvas
    const w = 720, h = 880;
    const canvas = document.createElement('canvas');
    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext('2d');

    ctx.fillStyle = '#FFFFFF';
    ctx.fillRect(0, 0, w, h);

    // Header
    ctx.fillStyle = '#0A192F';
    ctx.fillRect(0, 0, w, 170);

    ctx.fillStyle = '#94A3B8';
    ctx.font = 'bold 20px sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText(<?= json_encode($ispName) ?>, w / 2, 48);

    ctx.fillStyle = '#FFFFFF';
    ctx.font = 'bold 34px sans-serif';
    ctx.fillText('PAYMENT RECEIPT', w / 2, 95);

    ctx.fillStyle = '#CBD5E1';
    ctx.font = '22px sans-serif';
    ctx.fillText(<?= json_encode($payment['receipt_no']) ?>, w / 2, 134);

    // Amount
    ctx.fillStyle = '#64748B';
    ctx.font = '20px sans-serif';
    ctx.fillText('Amount Received', w / 2, 225);

    ctx.fillStyle = '#2563EB';
    ctx.font = 'bold 48px sans-serif';
    ctx.fillText(<?= json_encode(format_pkr($payment['amount'])) ?>, w / 2, 282);

    ctx.fillStyle = '#10B981';
    ctx.font = 'bold 20px sans-serif';
    ctx.fillText(<?= json_encode(strtoupper($payment['status']) . ' • ' . strtoupper(str_replace('_', ' ', $payment['payment_method']))) ?>, w / 2, 320);

    // Divider
    ctx.strokeStyle = '#E2E8F0';
    ctx.lineWidth = 2;
    ctx.beginPath();
    ctx.moveTo(48, 350);
    ctx.lineTo(w - 48, 350);
    ctx.stroke();

    const rows = [
      ['Customer', <?= json_encode($payment['customer_name']) ?>],
      ['Account #', <?= json_encode($payment['account_no']) ?>],
      ['Area', <?= json_encode($payment['area_name']) ?>],
      ['Package', <?= json_encode($payment['package_name']) ?>],
      ['Date & Time', <?= json_encode(format_dt($payment['payment_date'])) ?>],
      ['Collected By', <?= json_encode($payment['collector_name']) ?>],
    ];

    let y = 410;
    for (const [k, v] of rows) {
      ctx.textAlign = 'left';
      ctx.fillStyle = '#64748B';
      ctx.font = '22px sans-serif';
      ctx.fillText(k, 52, y);

      ctx.textAlign = 'right';
      ctx.fillStyle = '#0F172A';
      ctx.font = 'bold 22px sans-serif';
      ctx.fillText(String(v || '—'), w - 52, y);
      y += 58;
    }

    ctx.strokeStyle = '#E2E8F0';
    ctx.beginPath();
    ctx.moveTo(48, y + 10);
    ctx.lineTo(w - 48, y + 10);
    ctx.stroke();

    ctx.textAlign = 'center';
    ctx.fillStyle = '#64748B';
    ctx.font = '18px sans-serif';
    ctx.fillText('Thank you for your payment!', w / 2, y + 60);

    const filename = <?= json_encode($payment['receipt_no'] . '.png') ?>;
    const caption = <?= json_encode($ispName . ' Receipt ' . $payment['receipt_no'] . ' - ' . format_pkr($payment['amount'])) ?>;
    const dataUrl = canvas.toDataURL('image/png');

    // 1. Inside Android APK WebView
    if (window.IRMSAndroid && typeof window.IRMSAndroid.shareReceiptImage === 'function') {
      window.IRMSAndroid.shareReceiptImage(dataUrl, filename, caption);
      return;
    }

    // 2. Android Chrome / PWA Native Share Sheet
    const blob = await (await fetch(dataUrl)).blob();
    const file = new File([blob], filename, { type: 'image/png' });
    if (navigator.share && navigator.canShare && navigator.canShare({ files: [file] })) {
      await navigator.share({
        title: filename,
        text: caption,
        files: [file],
      });
      return;
    }

    // 3. Desktop fallback: download PNG
    const a = document.createElement('a');
    a.href = dataUrl;
    a.download = filename;
    a.click();
  } catch (err) {
    if (err && err.name !== 'AbortError') {
      alert('Unable to share receipt: ' + err.message);
    }
  } finally {
    btn.disabled = false;
  }
});
</script>
</body>
</html>
