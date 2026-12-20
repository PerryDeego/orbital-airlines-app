<?php /** @var array $booking @var array $refund @var string $voucherCode */ ?>
<div style="font-family:Arial,Helvetica,sans-serif;background:#f1f5f9;padding:24px;color:#0f172a">
  <div style="max-width:640px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #dbe4f0">
    <div style="background:#7f1d1d;color:#ffffff;padding:22px 28px">
      <div style="font-size:12px;letter-spacing:2px;color:#fecaca;text-transform:uppercase">Orbital Airlines</div>
      <h1 style="margin:8px 0 0;font-size:22px">Booking cancelled</h1>
      <p style="margin:6px 0 0">PNR <strong><?= e($booking['pnr']) ?></strong></p>
    </div>
    <div style="padding:24px 28px">
      <p style="margin-top:0">Your booking has been cancelled. Here is your refund summary:</p>
      <table style="width:100%;border-collapse:collapse;font-size:14px">
        <?php foreach ($refund['breakdown'] ?? [] as $row): ?>
          <tr><td style="padding:5px 0"><?= e($row['label']) ?></td><td style="text-align:right"><?= $row['amount_cents'] < 0 ? '−' : '' ?>$<?= number_format(abs($row['amount_cents']) / 100, 2) ?></td></tr>
        <?php endforeach; ?>
        <tr style="font-weight:bold;font-size:16px"><td style="padding:12px 0;border-top:2px solid #0b1f3a">Total refund (<?= ($booking['refund_method'] ?? 'original') === 'voucher' ? 'travel voucher' : 'original payment method' ?>)</td><td style="text-align:right;border-top:2px solid #0b1f3a">$<?= number_format(((int) $refund['refund_cents']) / 100, 2) ?></td></tr>
      </table>
      <p style="font-size:13px;color:#475569"><strong>Rule applied:</strong> <?= e($refund['rule_applied'] ?? '') ?></p>
      <p style="font-size:13px;color:#475569"><?= e($refund['explanation'] ?? '') ?></p>
      <?php if ($voucherCode !== ''): ?><p>Your travel voucher code is <strong style="letter-spacing:1px"><?= e($voucherCode) ?></strong> (valid for 12 months).</p><?php endif; ?>
      <p style="font-size:13px;color:#475569">Card refunds are usually visible within 5–10 business days depending on your bank.</p>
    </div>
  </div>
</div>
