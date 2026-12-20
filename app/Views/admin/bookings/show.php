<?php
/**
 * Booking detail for staff: itinerary, passengers, tickets, seats, extras, payments,
 * refunds, boarding passes, audit history, resend confirmation and cancellation with
 * jurisdiction-aware refund / voucher quotes.
 *
 * @var array $booking       Booking::details()
 * @var array $segments      CheckInService::segmentStatus()
 * @var bool  $canCancel
 * @var array|null $quoteOriginal RefundService::quote(..., 'original')
 * @var array|null $quoteVoucher  RefundService::quote(..., 'voucher')
 * @var int   $paxCount
 * @var array $audit         audit_logs rows for this booking
 */
$bid = (int) $booking['id'];
$pnr = (string) $booking['pnr'];
$status = (string) $booking['status'];
$statusMap = [
    'pending_payment' => ['badge-amber', 'Pending payment'],
    'confirmed'       => ['badge-green', 'Confirmed'],
    'checked_in'      => ['badge-sky', 'Checked in'],
    'cancelled'       => ['badge-red', 'Cancelled'],
    'refunded'        => ['badge-slate', 'Refunded'],
    'completed'       => ['badge-slate', 'Completed'],
];
[$stClass, $stLabel] = $statusMap[$status] ?? ['badge-slate', title_case($status)];
$first = $segments[0] ?? $booking['segments'][0] ?? null;
$last = $segments ? $segments[count($segments) - 1] : ($booking['segments'][count($booking['segments']) - 1] ?? null);
$money = static fn (int $cents): string => format_cents($cents);
$segStatusClass = static function (string $s): string {
    return ['scheduled' => 'badge-sky', 'delayed' => 'badge-amber', 'boarding' => 'badge-green', 'departed' => 'badge-sky', 'arrived' => 'badge-slate', 'cancelled' => 'badge-red'][$s] ?? 'badge-slate';
};
$payStatusBadge = ['paid' => 'badge-green', 'unpaid' => 'badge-amber', 'partially_refunded' => 'badge-sky', 'refunded' => 'badge-slate'][(string) $booking['payment_status']] ?? 'badge-slate';
$seatsBySeg = [];
foreach ($booking['seats'] as $seatRow) {
    $seatsBySeg[(int) $seatRow['segment_id']][] = $seatRow;
}
$passesByPax = [];
foreach ($booking['boarding_passes'] as $bp) {
    $passesByPax[(int) $bp['passenger_id'] . '-' . (int) $bp['segment_id']] = $bp;
}
$methodLabel = ['card' => 'Card', 'wallet' => 'Wallet', 'points' => 'Orbital Miles'];
?>

<div class="admin-section-head">
  <div class="flex items-center gap-sm flex-wrap">
    <a class="btn btn-sm btn-outline" href="<?= e(url('/admin/bookings')) ?>">← All bookings</a>
    <span class="badge badge-outline" style="font-size:.95rem;font-weight:850;letter-spacing:.1em;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;">PNR <?= e($pnr) ?></span>
    <span class="badge <?= e($stClass) ?>"><?= e($stLabel) ?></span>
    <span class="badge <?= e($payStatusBadge) ?>">Payment: <?= e(title_case(str_replace('_', ' ', (string) $booking['payment_status']))) ?></span>
    <?php if (!empty($booking['promo_code'])): ?><span class="badge badge-gold">Promo <?= e((string) $booking['promo_code']) ?></span><?php endif; ?>
  </div>
  <div class="flex items-center gap-sm flex-wrap">
    <form method="post" action="<?= e(url('/admin/bookings/' . $bid . '/resend')) ?>" class="inline-form">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-sm btn-outline">✉ <?= $status === 'cancelled' ? 'Resend cancellation email' : 'Resend confirmation' ?></button>
    </form>
  </div>
</div>

<?php if ($status === 'cancelled' || $status === 'refunded'): ?>
  <div class="alert alert-warning mb-3" role="status">
    <span class="alert-icon" aria-hidden="true">↩</span>
    <div class="grow small">
      <strong>This booking was <?= $status === 'refunded' ? 'refunded' : 'cancelled' ?><?= $booking['cancelled_at'] ? ' on ' . e(format_datetime($booking['cancelled_at'])) : '' ?>.</strong>
      Tickets have been voided and the seats released back to inventory. You can resend the cancellation email above if the passenger needs another copy.
    </div>
  </div>
<?php endif; ?>

<div class="detail-grid" style="grid-template-columns: minmax(0, 1fr) 360px;align-items:start;">
  <!-- ====================================================== MAIN COLUMN -->
  <div class="grid" style="gap:1.2rem;">

    <!-- Itinerary -->
    <section class="card" aria-labelledby="it-heading">
      <div class="card-head">
        <h2 id="it-heading">Itinerary</h2>
        <span class="badge badge-gold"><?= e(title_case(str_replace('_', '-', (string) $booking['trip_type']))) ?> · <?= e(cabin_label((string) $booking['cabin_class'])) ?></span>
      </div>
      <div class="card-body" style="padding-top:.5rem;padding-bottom:.6rem;">
        <?php foreach ($segments as $i => $seg):
            $sid = (int) $seg['segment_id'];
            $w = $seg['window'];
            $fStatus = (string) $seg['flight_status'];
            $segSeats = $seatsBySeg[$sid] ?? [];
            $windowBadge = ['open' => 'badge-green', 'too_early' => 'badge-slate', 'closed' => 'badge-red', 'cancelled' => 'badge-red'][$w['state']] ?? 'badge-slate';
        ?>
          <div class="itinerary-seg">
            <div class="when">
              <strong><?= e(format_date($seg['departure_at'], 'D d M Y')) ?></strong>
              <span><?= e(format_time($seg['departure_at'])) ?> UTC</span>
              <div class="tiny muted"><?= e(format_duration((int) $seg['duration_minutes'])) ?></div>
            </div>
            <div class="route">
              <div class="cities">
                <?= e((string) $seg['origin_city']) ?> (<?= e((string) $seg['origin_iata']) ?>) → <?= e((string) $seg['destination_city']) ?> (<?= e((string) $seg['destination_iata']) ?>)
              </div>
              <div class="meta">
                <span class="badge badge-outline"><?= e((string) $seg['flight_no']) ?></span>
                <span class="badge badge-gold"><?= e((string) $seg['fare_name']) ?> (<?= e((string) $seg['fare_code']) ?>)</span>
                <span class="badge <?= e($segStatusClass($fStatus)) ?>"><?= e(title_case($fStatus)) ?></span>
                <?php if ((int) $seg['delay_minutes'] > 0): ?><span class="badge badge-amber">+<?= (int) $seg['delay_minutes'] ?> min</span><?php endif; ?>
                <span class="badge <?= $seg['is_international'] ? 'badge-sky' : 'badge-slate' ?>"><?= $seg['is_international'] ? 'International' : 'Domestic' ?></span>
                <span class="badge <?= $seg['refundable'] ? 'badge-green' : 'badge-amber' ?>"><?= $seg['refundable'] ? 'Refundable' : 'Non-refundable' ?></span>
              </div>
              <div class="small muted" style="margin-top:.35rem;">
                Departs <?= e(format_datetime($seg['departure_at'], 'd M Y H:i')) ?> · Arrives <?= e(format_datetime($seg['arrival_at'], 'd M Y H:i')) ?>
              </div>
              <div class="small muted">
                Aircraft <?= e((string) $seg['aircraft_name']) ?> (<?= e((string) $seg['aircraft_code']) ?>)
                · Terminal <strong style="color:var(--navy);"><?= e((string) ($seg['terminal'] ?: 'TBC')) ?></strong>
                · Gate <strong style="color:var(--navy);"><?= e((string) ($seg['gate'] ?: 'TBC')) ?></strong>
              </div>
              <div class="flex items-center gap-sm flex-wrap" style="margin-top:.45rem;">
                <span class="badge badge-outline">Check-in: <?= e((string) $w['label']) ?></span>
                <?php if ($seg['checked_count'] > 0): ?>
                  <span class="badge badge-green"><?= (int) $seg['checked_count'] ?>/<?= (int) $paxCount ?> checked in</span>
                <?php endif; ?>
                <?php if ($segSeats): ?>
                  <span class="small muted">Seats:
                    <?php foreach ($segSeats as $seatRow): ?>
                      <strong style="color:var(--navy);"><?= e((string) $seatRow['seat_number']) ?></strong> (<?= e((string) $seatRow['last_name']) ?>)
                    <?php endforeach; ?>
                  </span>
                <?php endif; ?>
              </div>
            </div>
            <div class="text-right nowrap">
              <div class="small muted">Adult fare</div>
              <strong style="color:var(--navy);"><?= e(format_money((float) $seg['fare_per_adult'])) ?></strong>
              <div class="tiny muted">× <?= e((string) $seg['fare_multiplier']) ?> multiplier</div>
              <div class="small" style="margin-top:.3rem;">Fare <strong><?= e(format_money((float) $seg['fare_total'])) ?></strong></div>
              <div class="small">Taxes <strong><?= e(format_money((float) $seg['taxes_total'])) ?></strong></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <!-- Passengers -->
    <section class="card" aria-labelledby="pax-heading">
      <div class="card-head">
        <h2 id="pax-heading">Passengers (<?= (int) $paxCount ?>)</h2>
        <span class="small muted">Contact: <strong style="color:var(--navy);"><?= e((string) $booking['contact_email']) ?></strong><?= !empty($booking['contact_phone']) ? ' · ' . e((string) $booking['contact_phone']) : '' ?></span>
      </div>
      <div class="table-wrap" style="border:0;border-radius:0;border-top:1px solid var(--line-2);">
        <table class="table">
          <thead>
            <tr>
              <th>Passenger</th>
              <th>Type</th>
              <th>Date of birth</th>
              <th>Travel document</th>
              <th>Nationality</th>
              <th>Preferences</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($booking['passengers'] as $p): ?>
              <tr>
                <td>
                  <strong style="color:var(--navy);"><?= e((string) $p['title'] . ' ' . (string) $p['first_name'] . ' ' . (string) $p['last_name']) ?></strong>
                  <?php if (!empty($p['checked_in_at'])): ?><div class="tiny" style="color:var(--green);font-weight:700;">✓ Checked in <?= e(format_datetime($p['checked_in_at'], 'd M Y H:i')) ?></div><?php endif; ?>
                </td>
                <td><span class="badge <?= $p['passenger_type'] === 'adult' ? 'badge-sky' : ($p['passenger_type'] === 'child' ? 'badge-gold' : 'badge-slate') ?>"><?= e(title_case((string) $p['passenger_type'])) ?></span></td>
                <td class="small nowrap"><?= e((string) $p['date_of_birth']) ?></td>
                <td class="small">
                  <?php if (!empty($p['passport_number'])): ?>
                    <strong style="font-family:ui-monospace,Menlo,monospace;"><?= e((string) $p['passport_number']) ?></strong>
                    <div class="tiny muted"><?= e((string) ($p['passport_country'] ?? '')) ?><?= !empty($p['passport_expiry']) ? ' · exp ' . e((string) $p['passport_expiry']) : '' ?></div>
                  <?php else: ?><span class="muted">—</span><?php endif; ?>
                </td>
                <td class="small"><?= e((string) ($p['nationality'] ?? '—')) ?></td>
                <td class="small">
                  <?php if (!empty($p['meal_preference'])): ?><span class="badge badge-outline">Meal: <?= e(title_case((string) $p['meal_preference'])) ?></span><?php endif; ?>
                  <?php if (!empty($p['ff_number'])): ?><span class="badge badge-gold">FF <?= e((string) $p['ff_number']) ?></span><?php endif; ?>
                  <?php if (empty($p['meal_preference']) && empty($p['ff_number'])): ?><span class="muted">—</span><?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <!-- E-tickets -->
    <section class="card" aria-labelledby="tix-heading">
      <div class="card-head">
        <h2 id="tix-heading">E-tickets</h2>
        <span class="badge <?= $booking['tickets'] ? 'badge-green' : 'badge-slate' ?>"><?= count($booking['tickets']) ?> ticket<?= count($booking['tickets']) === 1 ? '' : 's' ?></span>
      </div>
      <?php if (!$booking['tickets']): ?>
        <div class="card-body small muted">No e-tickets have been issued for this booking yet (payment not completed or booking cancelled before ticketing).</div>
      <?php else: ?>
        <div class="table-wrap" style="border:0;border-radius:0;border-top:1px solid var(--line-2);">
          <table class="table">
            <thead><tr><th>Ticket number</th><th>Passenger</th><th>Flight</th><th>Status</th><th>Issued (UTC)</th></tr></thead>
            <tbody>
              <?php foreach ($booking['tickets'] as $t): ?>
                <tr>
                  <td><strong style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;letter-spacing:.06em;color:var(--navy);">724-<?= e(substr((string) $t['ticket_number'], 3)) ?></strong></td>
                  <td><?= e((string) $t['first_name'] . ' ' . (string) $t['last_name']) ?> <span class="small muted">(<?= e(title_case((string) $t['passenger_type'])) ?>)</span></td>
                  <td><span class="badge badge-outline"><?= e((string) $t['flight_no']) ?></span> <span class="tiny muted">leg <?= (int) $t['leg_index'] + 1 ?></span></td>
                  <td><span class="badge <?= $t['status'] === 'issued' ? 'badge-green' : ($t['status'] === 'lifted' ? 'badge-sky' : 'badge-slate') ?>"><?= e(title_case((string) $t['status'])) ?></span></td>
                  <td class="small muted nowrap"><?= e(format_datetime($t['issued_at'], 'd M Y H:i')) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <!-- Payments -->
    <section class="card" aria-labelledby="pay-heading">
      <div class="card-head">
        <h2 id="pay-heading">Payments</h2>
        <span class="small muted">No raw card data is ever stored — only brand, last 4 digits and a simulated reference.</span>
      </div>
      <?php if (!$booking['payments']): ?>
        <div class="card-body small muted">No payment records for this booking.</div>
      <?php else: ?>
        <div class="table-wrap" style="border:0;border-radius:0;border-top:1px solid var(--line-2);">
          <table class="table">
            <thead><tr><th>Method</th><th>Reference</th><th>Status</th><th>Date (UTC)</th><th class="text-right">Amount</th></tr></thead>
            <tbody>
              <?php foreach ($booking['payments'] as $pay):
                  $payMethod = (string) $pay['method'];
                  $instrument = '—';
                  if ($payMethod === 'card') {
                      $instrument = trim((string) ($pay['card_brand'] ?? 'Card') . ' •••• ' . (string) ($pay['card_last4'] ?? ''));
                  } elseif ($payMethod === 'wallet') {
                      $instrument = 'OrbitalPay wallet';
                  } else {
                      $instrument = 'Orbital Miles';
                  }
              ?>
                <tr>
                  <td><span class="badge badge-sky"><?= e($methodLabel[$payMethod] ?? title_case($payMethod)) ?></span> <span class="small"><?= e($instrument) ?></span></td>
                  <td class="small" style="font-family:ui-monospace,Menlo,monospace;"><?= e((string) $pay['transaction_ref']) ?></td>
                  <td><span class="badge <?= $pay['status'] === 'captured' ? 'badge-green' : ($pay['status'] === 'failed' ? 'badge-red' : 'badge-slate') ?>"><?= e(title_case((string) $pay['status'])) ?></span></td>
                  <td class="small muted nowrap"><?= e(format_datetime($pay['created_at'], 'd M Y H:i')) ?></td>
                  <td class="text-right nowrap"><strong><?= e(format_money((float) $pay['amount'])) ?></strong> <span class="tiny muted"><?= e((string) $pay['currency']) ?></span></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <!-- Refunds -->
    <section class="card" aria-labelledby="rf-heading">
      <div class="card-head">
        <h2 id="rf-heading">Refunds</h2>
        <span class="badge <?= $booking['refunds'] ? 'badge-gold' : 'badge-slate' ?>"><?= count($booking['refunds']) ?> record<?= count($booking['refunds']) === 1 ? '' : 's' ?></span>
      </div>
      <?php if (!$booking['refunds']): ?>
        <div class="card-body small muted">No refunds have been issued for this booking.</div>
      <?php else: ?>
        <div class="table-wrap" style="border:0;border-radius:0;border-top:1px solid var(--line-2);">
          <table class="table">
            <thead><tr><th>Amount</th><th>Method</th><th>Rule applied</th><th>Status</th><th>Requested / processed (UTC)</th></tr></thead>
            <tbody>
              <?php foreach ($booking['refunds'] as $rf): ?>
                <tr>
                  <td class="nowrap"><strong style="color:var(--navy);"><?= e(format_money((float) $rf['amount'])) ?></strong></td>
                  <td><span class="badge <?= $rf['method'] === 'voucher' ? 'badge-gold' : 'badge-sky' ?>"><?= $rf['method'] === 'voucher' ? 'Travel voucher' : 'Original method' ?></span></td>
                  <td class="small">
                    <strong><?= e((string) $rf['rule_applied']) ?></strong>
                    <?php if (!empty($rf['reason'])): ?><div class="tiny muted"><?= e((string) $rf['reason']) ?></div><?php endif; ?>
                    <?php if (!empty($rf['requested_by_email'])): ?><div class="tiny muted">By <?= e((string) $rf['requested_by_email']) ?></div><?php endif; ?>
                  </td>
                  <td><span class="badge <?= ['pending' => 'badge-amber', 'approved' => 'badge-sky', 'processed' => 'badge-green', 'rejected' => 'badge-red'][$rf['status']] ?? 'badge-slate' ?>"><?= e(title_case((string) $rf['status'])) ?></span></td>
                  <td class="small muted nowrap">
                    <?= e(format_datetime($rf['created_at'], 'd M Y H:i')) ?>
                    <?php if (!empty($rf['processed_at'])): ?><div class="tiny">Processed <?= e(format_datetime($rf['processed_at'], 'd M Y H:i')) ?></div><?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <!-- Audit history for this booking -->
    <section class="card" aria-labelledby="audit-heading">
      <div class="card-head">
        <h2 id="audit-heading">Audit history</h2>
        <span class="small muted">Append-only · latest <?= count($audit) ?> entries</span>
      </div>
      <div class="card-body">
        <?php if (!$audit): ?>
          <div class="small muted">No audit entries recorded for this booking yet.</div>
        <?php else: ?>
          <?php foreach ($audit as $log):
              $before = $log['before_json'] ? json_decode((string) $log['before_json'], true) : null;
              $after = $log['after_json'] ? json_decode((string) $log['after_json'], true) : null;
          ?>
            <details class="audit-row">
              <summary>
                <span class="badge badge-outline" style="font-weight:750;"><?= e((string) $log['action']) ?></span>
                <strong style="color:var(--navy);"><?= e((string) $log['actor_email']) ?></strong>
                <span class="small muted">(<?= e(title_case(str_replace('_', ' ', (string) $log['actor_role']))) ?>)</span>
                <span class="small muted" style="margin-left:auto;"><?= e(format_datetime($log['created_at'], 'd M Y H:i')) ?> · #<?= (int) $log['id'] ?></span>
              </summary>
              <div class="audit-body">
                <div class="grid grid-2" style="gap:.7rem;">
                  <div>
                    <div class="tiny uppercase muted" style="font-weight:800;letter-spacing:.08em;margin-bottom:.25rem;">Before</div>
                    <pre class="json-block"><?= e($before === null ? '— (none)' : json_encode($before, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></pre>
                  </div>
                  <div>
                    <div class="tiny uppercase muted" style="font-weight:800;letter-spacing:.08em;margin-bottom:.25rem;">After</div>
                    <pre class="json-block"><?= e($after === null ? '— (none)' : json_encode($after, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></pre>
                  </div>
                </div>
              </div>
            </details>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </section>
  </div>

  <!-- ====================================================== ASIDE -->
  <aside class="grid" style="gap:1rem;" aria-label="Booking summary and actions">
    <!-- Price summary -->
    <div class="card">
      <div class="card-head">
        <h2>Price breakdown</h2>
        <span class="badge badge-gold"><?= e((string) $booking['currency']) ?></span>
      </div>
      <div class="card-body">
        <ul class="breakdown-list" style="margin-top:0;">
          <li><span>Fares (<?= (int) $paxCount ?> passenger<?= (int) $paxCount === 1 ? '' : 's' ?>)</span><strong><?= e(format_money((float) $booking['fare_total'])) ?></strong></li>
          <li><span>Taxes, fees &amp; carrier charges</span><strong><?= e(format_money((float) $booking['taxes_total'])) ?></strong></li>
          <li><span>Seat selection</span><strong><?= e(format_money((float) $booking['seats_total'])) ?></strong></li>
          <li><span>Ancillaries &amp; extras</span><strong><?= e(format_money((float) $booking['ancillaries_total'])) ?></strong></li>
          <?php if ((float) $booking['fees_total'] > 0): ?><li><span>Service fees</span><strong><?= e(format_money((float) $booking['fees_total'])) ?></strong></li><?php endif; ?>
          <?php if ((float) $booking['discount_total'] > 0): ?><li><span>Promotion discount<?= !empty($booking['promo_code']) ? ' (' . e((string) $booking['promo_code']) . ')' : '' ?></span><strong>− <?= e(format_money((float) $booking['discount_total'])) ?></strong></li><?php endif; ?>
        </ul>
        <div class="flex between items-center" style="border-top:2px solid var(--navy);margin-top:.6rem;padding-top:.6rem;">
          <strong style="color:var(--navy);">Grand total</strong>
          <span style="font-size:1.3rem;font-weight:850;color:var(--navy);"><?= e(format_money((float) $booking['grand_total'])) ?></span>
        </div>
        <div class="flex between small muted" style="margin-top:.3rem;">
          <span>Amount paid</span><strong style="color:var(--navy);"><?= e(format_money((float) $booking['amount_paid'])) ?></strong>
        </div>
        <?php if (strtoupper((string) $booking['currency']) !== 'USD'): ?>
          <div class="tiny muted" style="margin-top:.4rem;">Quoted in <?= e((string) $booking['currency']) ?> at 1 USD = <?= e((string) $booking['exchange_rate']) ?>; charged in USD.</div>
        <?php endif; ?>

        <div class="small muted" style="margin-top:.7rem;border-top:1px dashed var(--line-2);padding-top:.6rem;">
          <div class="flex between"><span>Booked</span><span><?= e(format_datetime($booking['created_at'], 'd M Y H:i')) ?></span></div>
          <?php if (!empty($booking['confirmed_at'])): ?><div class="flex between"><span>Confirmed / ticketed</span><span><?= e(format_datetime($booking['confirmed_at'], 'd M Y H:i')) ?></span></div><?php endif; ?>
          <?php if (!empty($booking['cancelled_at'])): ?><div class="flex between"><span>Cancelled</span><span><?= e(format_datetime($booking['cancelled_at'], 'd M Y H:i')) ?></span></div><?php endif; ?>
          <?php if (!empty($booking['refunded_at'])): ?><div class="flex between"><span>Refunded</span><span><?= e(format_datetime($booking['refunded_at'], 'd M Y H:i')) ?></span></div><?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Ancillaries -->
    <div class="card">
      <div class="card-head">
        <h2>Ancillaries &amp; seats</h2>
        <span class="badge badge-slate"><?= count($booking['ancillaries']) ?> extra<?= count($booking['ancillaries']) === 1 ? '' : 's' ?></span>
      </div>
      <div class="card-body">
        <?php if (!$booking['ancillaries']): ?>
          <div class="small muted" style="margin-bottom:.5rem;">No extras purchased.</div>
        <?php else: ?>
          <ul class="breakdown-list" style="margin-top:0;margin-bottom:.6rem;">
            <?php foreach ($booking['ancillaries'] as $anc): ?>
              <li>
                <span><?= e((string) $anc['name']) ?> <span class="muted">× <?= (int) $anc['quantity'] ?> @ <?= e(format_money((float) $anc['unit_price'])) ?></span></span>
                <strong><?= e(format_money((float) $anc['total_price'])) ?></strong>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>

        <div class="tiny uppercase muted" style="font-weight:800;letter-spacing:.08em;margin:.3rem 0 .3rem;">Seats by flight</div>
        <?php if (!$booking['seats']): ?>
          <div class="small muted">No seats selected online — assigned at check-in.</div>
        <?php else: ?>
          <ul class="breakdown-list" style="margin-top:0;">
            <?php foreach ($booking['seats'] as $seatRow): ?>
              <li>
                <span><?= e((string) $seatRow['first_name'] . ' ' . (string) $seatRow['last_name']) ?> <span class="muted">· leg <?= (int) $seatRow['leg_index'] + 1 ?></span></span>
                <strong><?= e((string) $seatRow['seat_number']) ?> <span class="muted" style="font-weight:500;"><?= e(title_case(str_replace('_', ' ', (string) $seatRow['seat_type']))) ?></span></strong>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>

    <!-- Boarding passes -->
    <?php if ($booking['boarding_passes']): ?>
      <div class="card">
        <div class="card-head">
          <h2>Boarding passes</h2>
          <span class="badge badge-green"><?= count($booking['boarding_passes']) ?> issued</span>
        </div>
        <div class="card-body">
          <ul class="breakdown-list" style="margin-top:0;">
            <?php foreach ($booking['boarding_passes'] as $bp): ?>
              <li>
                <span><?= e((string) $bp['first_name'] . ' ' . (string) $bp['last_name']) ?> · <?= e((string) $bp['flight_no']) ?></span>
                <strong>Seat <?= e((string) $bp['seat_number']) ?> · Grp <?= e((string) $bp['boarding_group']) ?></strong>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>
    <?php endif; ?>

    <!-- Cancel booking -->
    <?php if ($canCancel && $quoteOriginal && $quoteVoucher):
        $q1 = $quoteOriginal;
        $q2 = $quoteVoucher;
    ?>
      <div class="card" id="cancel-booking">
        <div class="card-head">
          <h2>Cancel &amp; refund</h2>
          <span class="badge badge-red">Staff action</span>
        </div>
        <div class="card-body">
          <p class="small muted" style="margin-top:0;">
            Cancels every segment, voids the e-tickets and releases the seats immediately. The refund is calculated by the jurisdiction-aware refund engine and recorded in the audit trail.
          </p>

          <form method="post" action="<?= e(url('/admin/bookings/' . $bid . '/cancel')) ?>" data-confirm="Cancel booking <?= e($pnr) ?> and process the selected refund? This cannot be undone." novalidate>
            <?= csrf_field() ?>
            <label class="refund-option" for="rm-original">
              <input type="radio" id="rm-original" name="refund_method" value="original" checked>
              <span>
                <strong>Refund to original payment method</strong>
                <span class="small muted">Rule: <?= e((string) $q1['rule_applied']) ?></span>
              </span>
              <span class="amt"><?= e($money((int) $q1['refund_cents'])) ?></span>
            </label>
            <label class="refund-option" for="rm-voucher">
              <input type="radio" id="rm-voucher" name="refund_method" value="voucher">
              <span>
                <strong>Travel voucher (+10% bonus)</strong>
                <span class="small muted">Voucher credit of <?= e($money((int) $q2['refund_cents'])) ?> (cash value <?= e($money((int) $q2['cash_cents'])) ?> + bonus <?= e($money((int) $q2['bonus_cents'])) ?>)</span>
              </span>
              <span class="amt"><?= e($money((int) $q2['refund_cents'])) ?></span>
            </label>

            <?php if (!empty($q1['modules'])): ?>
              <div class="flex gap-sm flex-wrap" style="margin-top:.55rem;">
                <?php foreach ($q1['modules'] as $mod): ?>
                  <span class="badge badge-sky"><?= e(is_array($mod) ? (string) ($mod['label'] ?? $mod['code'] ?? 'Rule') : (string) $mod) ?></span>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <div class="small muted" style="margin-top:.55rem;">
              <?= e((string) $q1['explanation']) ?>
              <?php if ((int) $q1['forfeited_cents'] > 0): ?>
                <div style="margin-top:.25rem;">Non-refundable amount: <strong style="color:var(--red);"><?= e($money((int) $q1['forfeited_cents'])) ?></strong></div>
              <?php endif; ?>
            </div>

            <details class="audit-row" style="margin-top:.6rem;">
              <summary><span class="small" style="font-weight:700;color:var(--navy);">Refund calculation breakdown ▾</span></summary>
              <div class="audit-body" style="padding:.5rem .6rem;">
                <ul class="breakdown-list" style="margin-top:0;">
                  <?php foreach ($q1['breakdown'] as $line): ?>
                    <li><span><?= e((string) $line['label']) ?></span><strong><?= e($money((int) $line['amount_cents'])) ?></strong></li>
                  <?php endforeach; ?>
                </ul>
              </div>
            </details>

            <div class="field" style="margin-top:.7rem;">
              <label for="cancel-reason">Cancellation reason <span class="muted">(recorded in audit log)</span></label>
              <input type="text" id="cancel-reason" name="reason" maxlength="180" placeholder="e.g. Passenger request by phone, medical, schedule change" required>
            </div>
            <label class="check" for="confirm-cancel" style="margin-bottom:.7rem;">
              <input type="checkbox" id="confirm-cancel" name="confirm_cancel" value="1" required>
              <span>I confirm I want to cancel this booking and process the refund.</span>
            </label>
            <button type="submit" class="btn btn-danger btn-block">Cancel booking &amp; refund</button>
          </form>

          <p class="tiny muted" style="margin:.6rem 0 0;">
            To rebook the passenger on another flight instead, use <a href="<?= e(url('/manage')) ?>">Manage booking</a> with PNR <strong><?= e($pnr) ?></strong> and the passenger’s last name, or create a new booking on the passenger’s behalf.
          </p>
        </div>
      </div>
    <?php elseif (!$canCancel): ?>
      <div class="card card-pad small muted">
        <strong style="color:var(--navy);">Self-service cancellation not applicable.</strong>
        <?php if (in_array($status, ['cancelled', 'refunded'], true)): ?>
          This booking is already <?= e($status) ?>.
        <?php elseif ($booking['boarding_passes']): ?>
          Boarding passes have already been issued (passenger checked in). Use the passenger’s manage-booking page or contact operations for irregular operations.
        <?php elseif (!empty($booking['segments']) && ($first['departure_at'] ?? '') <= gmdate('Y-m-d H:i:s')): ?>
          The first flight has already departed. Refund eligibility for departed segments is handled offline by the refunds team.
        <?php else: ?>
          Cancellation is available once the booking is confirmed and before check-in.
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </aside>
</div>
