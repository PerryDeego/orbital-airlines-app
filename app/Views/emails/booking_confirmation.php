<?php
/** @var array $booking */
$total = (float) $booking['grand_total'];
?>
<div style="font-family:Arial,Helvetica,sans-serif;background:#f1f5f9;padding:24px;color:#0f172a">
  <div style="max-width:680px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #dbe4f0">
    <div style="background:#0b1f3a;color:#ffffff;padding:24px 28px">
      <div style="font-size:12px;letter-spacing:2px;color:#f5b942;text-transform:uppercase">Orbital Airlines</div>
      <h1 style="margin:8px 0 0;font-size:24px">Booking confirmed</h1>
      <p style="margin:6px 0 0;color:#c7d4e6">Your booking reference (PNR) is <strong style="color:#ffffff;font-size:20px;letter-spacing:2px"><?= e($booking['pnr']) ?></strong></p>
    </div>
    <div style="padding:24px 28px">
      <p style="margin-top:0">Hello <?= e($booking['passengers'][0]['first_name'] ?? 'traveller') ?>,</p>
      <p>Thank you for flying with Orbital Airlines. Your payment has been received and your electronic tickets are issued below.</p>

      <h2 style="font-size:16px;margin:24px 0 8px">Itinerary</h2>
      <?php foreach ($booking['segments'] as $seg): ?>
        <div style="border:1px solid #dbe4f0;border-radius:8px;padding:14px 16px;margin-bottom:10px">
          <div style="font-weight:bold;color:#0b1f3a"><?= e($seg['flight_no']) ?> · <?= e($seg['origin_city']) ?> (<?= e($seg['origin_iata']) ?>) → <?= e($seg['destination_city']) ?> (<?= e($seg['destination_iata']) ?>)</div>
          <div style="color:#475569;font-size:13px;margin-top:4px">
            Departs <?= e(gmdate('D d M Y, H:i', strtotime($seg['departure_at']))) ?> UTC · Arrives <?= e(gmdate('D d M Y, H:i', strtotime($seg['arrival_at']))) ?> UTC<br>
            <?= e($seg['fare_name']) ?> · <?= e($seg['aircraft_name']) ?> · Terminal <?= e($seg['terminal'] ?: 'TBC') ?>, Gate <?= e($seg['gate'] ?: 'TBC') ?>
          </div>
        </div>
      <?php endforeach; ?>

      <h2 style="font-size:16px;margin:24px 0 8px">Passengers &amp; e-tickets</h2>
      <table style="width:100%;border-collapse:collapse;font-size:13px">
        <tr style="background:#eef2f8;text-align:left"><th style="padding:8px">Passenger</th><th style="padding:8px">Type</th><th style="padding:8px">E-ticket number</th></tr>
        <?php foreach ($booking['passengers'] as $p): ?>
          <?php $numbers = array_filter($booking['tickets'], fn ($t) => (int) $t['passenger_id'] === (int) $p['id']); ?>
          <tr>
            <td style="padding:8px;border-bottom:1px solid #e2e8f0"><?= e($p['last_name']) ?> / <?= e($p['first_name']) ?></td>
            <td style="padding:8px;border-bottom:1px solid #e2e8f0"><?= e(title_case($p['passenger_type'])) ?></td>
            <td style="padding:8px;border-bottom:1px solid #e2e8f0"><?= e(implode(', ', array_column($numbers, 'ticket_number'))) ?></td>
          </tr>
        <?php endforeach; ?>
      </table>

      <h2 style="font-size:16px;margin:24px 0 8px">Receipt</h2>
      <table style="width:100%;border-collapse:collapse;font-size:13px">
        <tr><td style="padding:4px 0">Air transportation (<?= e(title_case($booking['cabin_class'])) ?>)</td><td style="text-align:right">$<?= number_format((float) $booking['fare_total'], 2) ?></td></tr>
        <tr><td style="padding:4px 0">Taxes, fees &amp; carrier charges</td><td style="text-align:right">$<?= number_format((float) $booking['taxes_total'], 2) ?></td></tr>
        <?php if ((float) $booking['seats_total'] > 0): ?><tr><td style="padding:4px 0">Seat selection</td><td style="text-align:right">$<?= number_format((float) $booking['seats_total'], 2) ?></td></tr><?php endif; ?>
        <?php if ((float) $booking['ancillaries_total'] > 0): ?><tr><td style="padding:4px 0">Optional extras</td><td style="text-align:right">$<?= number_format((float) $booking['ancillaries_total'], 2) ?></td></tr><?php endif; ?>
        <?php if ((float) $booking['discount_total'] > 0): ?><tr><td style="padding:4px 0;color:#0f766e">Promotion <?= e((string) $booking['promo_code']) ?></td><td style="text-align:right;color:#0f766e">−$<?= number_format((float) $booking['discount_total'], 2) ?></td></tr><?php endif; ?>
        <tr style="font-weight:bold;font-size:15px"><td style="padding:10px 0;border-top:2px solid #0b1f3a">Total paid (USD)</td><td style="text-align:right;border-top:2px solid #0b1f3a">$<?= number_format($total, 2) ?></td></tr>
      </table>

      <p style="margin:22px 0 8px">Attached is a calendar invite (<strong>orbital-<?= e($booking['pnr']) ?>.ics</strong>) for your flights. Manage your booking, add seats or check in online:</p>
      <p><a href="<?= e($manageUrl) ?>" style="display:inline-block;background:#0b1f3a;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:6px">Manage My Booking</a></p>
      <p style="color:#64748b;font-size:12px;margin-bottom:0">Online check-in opens <?= (int) setting('checkin_open_hours', 48) ?> hours before departure and closes <?= (int) setting('checkin_close_minutes', 60) ?> minutes before departure. Bring a valid passport and any required visas. This is an automated message from Orbital Airlines.</p>
    </div>
  </div>
</div>
