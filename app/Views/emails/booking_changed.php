<?php /** @var array $booking @var string $summary @var string $manageUrl */ ?>
<div style="font-family:Arial,Helvetica,sans-serif;background:#f1f5f9;padding:24px;color:#0f172a">
  <div style="max-width:640px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #dbe4f0">
    <div style="background:#0b1f3a;color:#ffffff;padding:22px 28px">
      <div style="font-size:12px;letter-spacing:2px;color:#f5b942;text-transform:uppercase">Orbital Airlines</div>
      <h1 style="margin:8px 0 0;font-size:22px">Your itinerary has changed</h1>
      <p style="margin:6px 0 0">PNR <strong><?= e($booking['pnr']) ?></strong></p>
    </div>
    <div style="padding:24px 28px">
      <p style="margin-top:0"><?= e($summary) ?></p>
      <?php foreach ($booking['segments'] as $seg): ?>
        <div style="border:1px solid #dbe4f0;border-radius:8px;padding:12px 14px;margin-bottom:8px">
          <strong><?= e($seg['flight_no']) ?></strong> · <?= e($seg['origin_iata']) ?> → <?= e($seg['destination_iata']) ?> · <?= e($seg['fare_name']) ?><br>
          <span style="font-size:13px;color:#475569">Departs <?= e(gmdate('D d M Y, H:i', strtotime($seg['departure_at']))) ?> UTC · Arrives <?= e(gmdate('D d M Y, H:i', strtotime($seg['arrival_at']))) ?> UTC</span>
        </div>
      <?php endforeach; ?>
      <table style="width:100%;border-collapse:collapse;font-size:14px;margin-top:14px">
        <tr><td style="padding:4px 0">Updated booking total</td><td style="text-align:right">$<?= number_format((float) $booking['grand_total'], 2) ?></td></tr>
        <tr><td style="padding:4px 0">Total paid to date</td><td style="text-align:right">$<?= number_format((float) $booking['amount_paid'], 2) ?></td></tr>
      </table>
      <p style="margin-top:20px"><a href="<?= e($manageUrl) ?>" style="display:inline-block;background:#0b1f3a;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:6px">View booking</a></p>
      <p style="font-size:12px;color:#64748b;margin-bottom:0">If you did not request this change, contact Orbital Airlines support immediately.</p>
    </div>
  </div>
</div>
