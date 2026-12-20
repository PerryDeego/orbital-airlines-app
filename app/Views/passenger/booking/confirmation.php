<?php
/**
 * Booking confirmation: PNR, e-ticket numbers, itinerary, payment receipt and next steps.
 *
 * @var array $booking   Booking::details()
 * @var string|null $emailFile
 */
$pnr = (string) $booking['pnr'];
$segments = $booking['segments'];
$passengers = $booking['passengers'];
$seatsBySegment = [];
foreach ($booking['seats'] as $s) {
    $seatsBySegment[(int) $s['segment_id']][(int) $s['passenger_id']] = $s;
}
$ticketsByPassenger = [];
foreach ($booking['tickets'] as $t) {
    $ticketsByPassenger[(int) $t['passenger_id']][] = $t;
}
$first = $segments[0] ?? null;
$last = $segments[count($segments) - 1] ?? null;
$payment = $booking['payments'][0] ?? null;
$flightBadge = static function (string $s): string {
    return [
        'scheduled' => 'badge-sky', 'delayed' => 'badge-amber', 'boarding' => 'badge-green',
        'departed' => 'badge-sky', 'arrived' => 'badge-slate', 'cancelled' => 'badge-red',
    ][$s] ?? 'badge-slate';
};
$methodLabel = static function (array $pay): string {
    $m = (string) $pay['method'];
    if ($m === 'card') {
        $label = 'Card';
        if (!empty($pay['card_brand'])) {
            $label = title_case((string) $pay['card_brand']);
        }
        if (!empty($pay['card_last4'])) {
            $label .= ' •••• ' . $pay['card_last4'];
        }
        return $label;
    }
    if ($m === 'wallet') {
        return 'Digital wallet';
    }
    return 'Orbital Miles points';
};
$calendarUrl = url('/booking/' . $pnr . '/calendar.ics');
?>
<section class="page-head page-head-compact" style="background:linear-gradient(135deg, #0b1f3a, #16406f);">
  <div class="container">
    <div class="success-hero">
      <div class="tick" aria-hidden="true">✓</div>
      <div class="hero-eyebrow" style="color:var(--gold-300);">Payment successful · E-tickets issued</div>
      <h1 style="color:#fff;margin:.2rem 0 .4rem;">You’re booked! Check your inbox for your e-ticket.</h1>
      <p style="color:#cfdcee;max-width:640px;margin:0 auto 1rem;">
        A confirmation email with your receipt and a calendar invitation has been sent to
        <strong style="color:#fff;"><?= e((string) $booking['contact_email']) ?></strong>.
      </p>
      <div class="pnr-box" style="margin-bottom:.8rem;">
        <span>Booking reference (PNR)</span>
        <strong data-pnr><?= e($pnr) ?></strong>
        <button type="button" class="btn btn-sm btn-outline" style="color:#fff;border-color:rgba(255,255,255,.4);" data-copy="<?= e($pnr) ?>">Copy</button>
      </div>
      <div class="flex center gap-sm flex-wrap">
        <a class="btn btn-primary" href="<?= e($calendarUrl) ?>">＋ Add to calendar (.ics)</a>
        <a class="btn btn-ghost" style="color:#fff;" href="<?= e(url('/manage/' . $pnr)) ?>">Manage this booking</a>
        <button type="button" class="btn btn-ghost" style="color:#fff;" data-print>Print e-ticket</button>
      </div>
      <?php if (!empty($emailFile)): ?>
        <p class="tiny" style="color:#9db5d3;margin-top:1rem;">Confirmation email queued as <code style="color:#dbe7f7;"><?= e(basename((string) $emailFile)) ?></code></p>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="page-body">
  <div class="container">
    <?php if ($first && $last): ?>
      <div class="card card-accent mb-3">
        <div class="card-body">
          <div class="flex between items-center flex-wrap gap-sm">
            <div>
              <div class="uppercase muted">Trip summary</div>
              <h2 style="font-size:1.3rem;margin:.15rem 0 .2rem;">
                <?= e($first['origin_city']) ?> (<?= e($first['origin_iata']) ?>)
                <span aria-hidden="true">→</span>
                <?= e($last['destination_city']) ?> (<?= e($last['destination_iata']) ?>)
              </h2>
              <div class="small muted">
                <?= e(title_case((string) $booking['trip_type'])) ?> ·
                <?= e(cabin_label((string) $booking['cabin_class'])) ?> ·
                <?= e((string) $first['fare_name']) ?> fare ·
                <?= count($passengers) ?> traveller<?= count($passengers) === 1 ? '' : 's' ?> ·
                <?= count($segments) ?> flight<?= count($segments) === 1 ? '' : 's' ?>
              </div>
            </div>
            <div class="text-right">
              <div class="uppercase muted">Total paid</div>
              <div class="big" style="font-size:1.7rem;font-weight:850;color:var(--navy);"><?= e(format_money((float) $booking['amount_paid'])) ?></div>
              <span class="badge badge-green"><?= e(title_case(str_replace('_', ' ', (string) $booking['payment_status']))) ?></span>
            </div>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <div class="detail-grid" style="grid-template-columns: minmax(0, 1fr) 350px;align-items:start;">
      <div class="grid" style="gap:1.2rem;">
        <!-- Itinerary -->
        <section class="card" aria-labelledby="itin-heading">
          <div class="card-head">
            <h2 id="itin-heading">Your itinerary</h2>
            <span class="badge badge-gold">All times UTC</span>
          </div>
          <div class="card-body" style="padding-top:.4rem;padding-bottom:.8rem;">
            <?php foreach ($segments as $seg):
                $segId = (int) $seg['segment_id'];
            ?>
              <div class="itinerary-seg">
                <div class="when">
                  <strong><?= e(format_date($seg['departure_at'], 'D d M Y')) ?></strong>
                  <span><?= e(format_time($seg['departure_at'])) ?> UTC</span>
                  <div class="small muted" style="margin-top:.3rem;"><?= e(format_duration((int) $seg['duration_minutes'])) ?></div>
                </div>
                <div class="route">
                  <div class="cities"><?= e($seg['origin_city']) ?> (<?= e($seg['origin_iata']) ?>) → <?= e($seg['destination_city']) ?> (<?= e($seg['destination_iata']) ?>)</div>
                  <div class="meta">
                    <span class="badge badge-outline"><?= e((string) $seg['flight_no']) ?></span>
                    <span class="badge badge-slate"><?= e((string) $seg['aircraft_name']) ?></span>
                    <span class="badge badge-gold"><?= e((string) $seg['fare_name']) ?></span>
                    <span class="badge <?= e($flightBadge((string) $seg['flight_status'])) ?>"><?= e(title_case((string) $seg['flight_status'])) ?></span>
                    <?php if ((int) $seg['checked_baggage_pieces'] > 0): ?>
                      <span class="badge badge-slate"><?= (int) $seg['checked_baggage_pieces'] ?> × <?= (int) $seg['checked_baggage_kg'] ?> kg checked bag</span>
                    <?php else: ?>
                      <span class="badge badge-slate">Hand baggage only</span>
                    <?php endif; ?>
                  </div>
                  <div class="meta">
                    <span class="small muted">Arrives <?= e(format_date($seg['arrival_at'], 'D d M Y')) ?> at <?= e(format_time($seg['arrival_at'])) ?> UTC</span>
                    <?php if ($seg['terminal']): ?><span class="small"><strong>Terminal</strong> <?= e((string) $seg['terminal']) ?></span><?php endif; ?>
                    <?php if ($seg['gate']): ?><span class="small"><strong>Gate</strong> <?= e((string) $seg['gate']) ?></span><?php endif; ?>
                    <span class="small"><strong>Fare</strong> <?= e(format_money((float) $seg['fare_total'])) ?> + <?= e(format_money((float) $seg['taxes_total'])) ?> taxes</span>
                  </div>

                  <div class="mt-1">
                    <?php foreach ($passengers as $p):
                        $pid = (int) $p['id'];
                        $seat = $seatsBySegment[$segId][$pid] ?? null;
                    ?>
                      <div class="flex items-center gap-sm flex-wrap small" style="padding:.2rem 0;">
                        <strong style="color:var(--navy);min-width:160px;"><?= e($p['title'] . ' ' . $p['first_name'] . ' ' . $p['last_name']) ?></strong>
                        <span class="tiny muted"><?= e(title_case((string) $p['passenger_type'])) ?></span>
                        <?php if ($seat): ?>
                          <span class="badge badge-sky">Seat <?= e((string) $seat['seat_number']) ?></span>
                        <?php elseif ($p['passenger_type'] === 'infant'): ?>
                          <span class="badge badge-slate">Infant — on lap</span>
                        <?php else: ?>
                          <span class="badge badge-slate">Seat assigned at check-in</span>
                        <?php endif; ?>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </div>
                <div class="text-right">
                  <div class="uppercase muted tiny">Departure</div>
                  <strong style="color:var(--navy);font-size:1.05rem;"><?= e(format_time($seg['departure_at'])) ?></strong>
                  <div class="tiny muted"><?= e($seg['origin_iata']) ?></div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </section>

        <!-- Passengers & tickets -->
        <section class="card" aria-labelledby="pax-heading">
          <div class="card-head">
            <h2 id="pax-heading">Passengers &amp; e-tickets</h2>
            <span class="small muted">13-digit e-ticket numbers</span>
          </div>
          <div class="table-wrap" style="border:0;border-radius:0;">
            <table class="table">
              <thead>
                <tr><th>Passenger</th><th>Type</th><th>e-Ticket number</th><th>Flight</th><th>Status</th></tr>
              </thead>
              <tbody>
                <?php foreach ($passengers as $p):
                    $pid = (int) $p['id'];
                    $tickets = $ticketsByPassenger[$pid] ?? [];
                    if (!$tickets):
                ?>
                  <tr>
                    <td><strong style="color:var(--navy);"><?= e($p['title'] . ' ' . $p['first_name'] . ' ' . $p['last_name']) ?></strong></td>
                    <td><?= e(title_case((string) $p['passenger_type'])) ?></td>
                    <td colspan="3" class="muted small">No ticket issued</td>
                  </tr>
                <?php else: foreach ($tickets as $ti => $t): ?>
                  <tr>
                    <?php if ($ti === 0): ?>
                      <td rowspan="<?= count($tickets) ?>">
                        <strong style="color:var(--navy);"><?= e($p['title'] . ' ' . $p['first_name'] . ' ' . $p['last_name']) ?></strong>
                        <?php if (!empty($p['ff_number'])): ?><div class="tiny muted">Orbital Miles: <?= e((string) $p['ff_number']) ?></div><?php endif; ?>
                      </td>
                      <td rowspan="<?= count($tickets) ?>"><span class="badge <?= $p['passenger_type'] === 'adult' ? 'badge-sky' : ($p['passenger_type'] === 'child' ? 'badge-gold' : 'badge-slate') ?>"><?= e(title_case((string) $p['passenger_type'])) ?></span></td>
                    <?php endif; ?>
                    <td class="nowrap">
                      <span style="font-family:ui-monospace,Menlo,monospace;font-weight:750;color:var(--navy);letter-spacing:.04em;"><?= e(implode(' ', str_split((string) $t['ticket_number'], 3))) ?></span>
                    </td>
                    <td><span class="badge badge-outline"><?= e((string) $t['flight_no']) ?></span></td>
                    <td><span class="badge <?= $t['status'] === 'issued' ? 'badge-green' : 'badge-slate' ?>"><?= e(title_case((string) $t['status'])) ?></span></td>
                  </tr>
                <?php endforeach; endif; endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="card-foot small muted">
            Each flight segment has its own e-ticket number. Present your PNR and travel document at the airport — or check in online from 48 hours before departure.
          </div>
        </section>

        <?php if ($booking['ancillaries']): ?>
          <section class="card" aria-labelledby="extras-heading">
            <div class="card-head"><h2 id="extras-heading">Extras added</h2></div>
            <div class="card-body">
              <div class="flex flex-wrap gap-sm">
                <?php foreach ($booking['ancillaries'] as $anc): ?>
                  <span class="badge badge-gold"><?= e((string) $anc['name']) ?> × <?= (int) $anc['quantity'] ?> · <?= e(format_money((float) $anc['total_price'])) ?></span>
                <?php endforeach; ?>
              </div>
            </div>
          </section>
        <?php endif; ?>
      </div>

      <!-- Aside -->
      <aside class="grid" style="gap:1rem;" aria-label="Receipt and next steps">
        <div class="summary-card">
          <div class="sum-head">
            <h3>Payment receipt</h3>
            <span class="badge badge-green">Paid</span>
          </div>
          <div class="sum-body">
            <ul class="price-lines">
              <li><span>Base fare</span><span><?= e(format_money((float) $booking['fare_total'])) ?></span></li>
              <li><span>Taxes, fees &amp; carrier charges</span><span><?= e(format_money((float) $booking['taxes_total'])) ?></span></li>
              <?php if ((float) $booking['seats_total'] > 0): ?><li><span>Seats</span><span><?= e(format_money((float) $booking['seats_total'])) ?></span></li><?php endif; ?>
              <?php if ((float) $booking['ancillaries_total'] > 0): ?><li><span>Extras</span><span><?= e(format_money((float) $booking['ancillaries_total'])) ?></span></li><?php endif; ?>
              <?php if ((float) $booking['fees_total'] > 0): ?><li><span>Fees</span><span><?= e(format_money((float) $booking['fees_total'])) ?></span></li><?php endif; ?>
              <?php if ((float) $booking['discount_total'] > 0): ?><li class="is-discount"><span>Promotion<?= $booking['promo_code'] ? ' (' . e((string) $booking['promo_code']) . ')' : '' ?></span><span>−<?= e(format_money((float) $booking['discount_total'])) ?></span></li><?php endif; ?>
              <li class="total"><span>Total paid</span><span><?= e(format_money((float) $booking['amount_paid'])) ?></span></li>
            </ul>
            <?php if ($payment): ?>
              <div class="small muted mt-1" style="border-top:1px dashed var(--line-2);padding-top:.6rem;">
                <div><strong style="color:var(--navy);"><?= e($methodLabel($payment)) ?></strong> · <?= e(title_case((string) $payment['status'])) ?></div>
                <div class="tiny">Reference <span style="font-family:ui-monospace,Menlo,monospace;"><?= e((string) $payment['transaction_ref']) ?></span></div>
                <div class="tiny"><?= e(format_datetime($payment['created_at'])) ?></div>
              </div>
            <?php endif; ?>
            <p class="price-note mb-0">Amounts are charged in USD. Only the card brand, last 4 digits and transaction reference are stored — never your full card number.</p>
          </div>
        </div>

        <div class="card card-pad">
          <div class="uppercase muted mb-1">What happens next</div>
          <ol class="timeline-list mt-1">
            <li>
              <div class="when">Now</div>
              <strong>Confirmation email sent</strong>
              <div class="small muted">Your e-ticket receipt and calendar invite are on their way to <?= e((string) $booking['contact_email']) ?>.</div>
            </li>
            <li>
              <div class="when">Up to 48 hours before departure</div>
              <strong>Online check-in opens</strong>
              <div class="small muted">Confirm APIS details and get a boarding pass with barcode.</div>
            </li>
            <li>
              <div class="when">At the airport</div>
              <strong>Bag drop &amp; security</strong>
              <div class="small muted">Bring your travel document. Check the live gate and terminal on our flight status page.</div>
            </li>
          </ol>
        </div>

        <div class="card card-pad">
          <div class="uppercase muted mb-1">Manage your trip</div>
          <div class="grid" style="gap:.5rem;">
            <a class="btn btn-navy btn-block" href="<?= e(url('/manage/' . $pnr)) ?>">Open Manage My Booking</a>
            <a class="btn btn-outline btn-block" href="<?= e(url('/flight-status', ['q' => (string) ($first['flight_no'] ?? '')])) ?>">Track <?= e((string) ($first['flight_no'] ?? 'flight')) ?></a>
            <?php if ($first): ?>
              <a class="btn btn-ghost btn-block" href="<?= e(url('/manage/' . $pnr . '/checkin')) ?>">Online check-in</a>
            <?php endif; ?>
          </div>
          <p class="tiny muted mt-2 mb-0">Need to change or cancel? Open Manage My Booking to see your instant refund or voucher quote. US DOT 24-hour and EU/UK passenger-rights rules are applied automatically where they apply.</p>
        </div>
      </aside>
    </div>
  </div>
</section>
