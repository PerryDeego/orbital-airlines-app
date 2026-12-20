<?php /** @var array $booking @var array $flight @var string $summary @var string $manageUrl */ ?>
<div style="font-family:Arial,Helvetica,sans-serif;background:#f1f5f9;padding:24px;color:#0f172a">
  <div style="max-width:640px;margin:0 auto;background:#fff;border:1px solid #dbe4f0;border-radius:12px;overflow:hidden">
    <div style="background:#0b1f3a;color:#fff;padding:22px 28px">
      <div style="font-size:12px;letter-spacing:2px;color:#f5b942;text-transform:uppercase">Orbital Airlines · Travel update</div>
      <h1 style="margin:8px 0 0;font-size:22px">Your flight information has changed</h1>
      <p style="margin:6px 0 0">Booking reference <strong><?= e($booking['pnr']) ?></strong></p>
    </div>
    <div style="padding:24px 28px">
      <p><?= e($summary) ?></p>
      <div style="border:1px solid #dbe4f0;border-radius:8px;padding:12px 14px">
        <strong><?= e($flight['flight_no']) ?></strong> · <?= e($flight['origin_iata']) ?> → <?= e($flight['destination_iata']) ?><br>
        <span style="font-size:13px;color:#475569">
          Departs <?= e(gmdate('D d M Y, H:i', strtotime($flight['departure_at']))) ?> UTC
          <?php if ((int) $flight['delay_minutes'] > 0): ?> · Delay <?= (int) $flight['delay_minutes'] ?> minutes<?php endif; ?>
          <?php if (!empty($flight['terminal'])): ?> · Terminal <?= e($flight['terminal']) ?><?php endif; ?>
          <?php if (!empty($flight['gate'])): ?> · Gate <?= e($flight['gate']) ?><?php endif; ?>
        </span>
      </div>
      <?php if ($flight['status'] === 'cancelled'): ?>
        <p>We’re sorry for the disruption. You can review your options and choose an available replacement flight without a change fee.</p>
      <?php endif; ?>
      <p style="margin-top:20px"><a href="<?= e($manageUrl) ?>" style="display:inline-block;background:#0b1f3a;color:#fff;text-decoration:none;padding:10px 18px;border-radius:6px">Manage your booking</a></p>
      <p style="font-size:12px;color:#64748b;margin-bottom:0">You may be asked to verify the booking reference and passenger last name.</p>
    </div>
  </div>
</div>
