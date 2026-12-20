<?php
/**
 * Manage My Booking — trip overview with change / cancel / check-in actions.
 *
 * @var array $booking     Booking::details()
 * @var array $segments    CheckInService::segmentStatus()
 * @var bool  $canManage
 * @var bool  $canCancel
 * @var bool  $canChange
 * @var bool  $anyCheckInOpen
 * @var bool  $hasPasses
 */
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
$flightBadge = static function (string $s): array {
    return [
        'scheduled' => ['badge-sky', 'Scheduled'], 'delayed' => ['badge-amber', 'Delayed'], 'boarding' => ['badge-green', 'Boarding'],
        'departed' => ['badge-sky', 'Departed'], 'arrived' => ['badge-slate', 'Arrived'], 'cancelled' => ['badge-red', 'Cancelled'],
    ][$s] ?? ['badge-slate', title_case($s)];
};
$windowBadge = static function (array $w): array {
    return [
        'open'      => ['badge-green', $w['label'] ?? 'Check-in open'],
        'too_early' => ['badge-slate', $w['label'] ?? 'Not open yet'],
        'closed'    => ['badge-red', $w['label'] ?? 'Check-in closed'],
        'cancelled' => ['badge-red', $w['label'] ?? 'Cancelled'],
    ][$w['state'] ?? ''] ?? ['badge-slate', $w['label'] ?? ''];
};
$money = static fn (float|string|null $v): string => format_money((float) $v);

$seatsBySegment = [];
foreach ($booking['seats'] as $s) {
    $seatsBySegment[(int) $s['segment_id']][(int) $s['passenger_id']] = $s;
}
$ticketsBySegment = [];
foreach ($booking['tickets'] as $t) {
    $ticketsBySegment[(int) $t['segment_id']][(int) $t['passenger_id']] = $t;
}
$first = $booking['segments'][0] ?? null;
$last = $booking['segments'][count($booking['segments']) - 1] ?? null;
$passCount = count($booking['passengers']);
$adultCount = 0; $childCount = 0; $infantCount = 0;
foreach ($booking['passengers'] as $p) {
    if ($p['passenger_type'] === 'adult') { $adultCount++; } elseif ($p['passenger_type'] === 'child') { $childCount++; } else { $infantCount++; }
}
$paxSummary = $adultCount . ' adult' . ($adultCount === 1 ? '' : 's');
if ($childCount) { $paxSummary .= ', ' . $childCount . ' child' . ($childCount === 1 ? '' : 'ren'); }
if ($infantCount) { $paxSummary .= ', ' . $infantCount . ' infant' . ($infantCount === 1 ? '' : 's'); }
$latestRefund = $booking['refunds'][0] ?? null;
$firstSegId = (int) ($segments[0]['segment_id'] ?? 0);
$checkinUrl = url('/manage/' . $pnr . '/checkin');
if ($firstSegId && $anyCheckInOpen) {
    foreach ($segments as $sg) {
        if (($sg['window']['state'] ?? '') === 'open' && empty($sg['all_checked'])) {
            $checkinUrl = url('/manage/' . $pnr . '/checkin', ['segment' => (int) $sg['segment_id']]);
            break;
        }
    }
}
?>
<section class="page-head page-head-compact">
  <div class="container">
    <div class="flex between items-start flex-wrap gap-sm">
      <div>
        <div class="uppercase" style="color:var(--gold-300);">Booking reference</div>
        <h1 style="letter-spacing:.12em;"><?= e($pnr) ?></h1>
        <p>
          <?php if ($first && $last): ?>
            <?= e($first['origin_city']) ?> (<?= e($first['origin_iata']) ?>) → <?= e($last['destination_city']) ?> (<?= e($last['destination_iata']) ?>)
            · <?= e(format_date($first['departure_at'], 'D d M Y')) ?>
            · <?= (int) $passCount ?> traveller<?= $passCount === 1 ? '' : 's' ?>
          <?php endif; ?>
        </p>
      </div>
      <div class="flex items-center gap-sm flex-wrap">
        <span class="badge <?= e($stClass) ?>" style="font-size:.82rem;padding:.4rem .85rem;"><?= e($stLabel) ?></span>
        <a class="btn btn-sm btn-ghost" style="color:#fff;" href="<?= e(url('/manage')) ?>">Find another booking</a>
      </div>
    </div>
  </div>
</section>

<section class="page-body">
  <div class="container">
    <?php if (in_array($status, ['cancelled', 'refunded'], true)): ?>
      <div class="alert alert-warning mb-3" role="status">
        <span class="alert-icon" aria-hidden="true">↩</span>
        <div class="grow">
          <strong>This booking has been cancelled<?= $booking['cancelled_at'] ? ' on ' . e(format_datetime($booking['cancelled_at'])) : '' ?>.</strong>
          <?php if ($latestRefund): ?>
            Refund of <strong><?= e($money($latestRefund['amount'])) ?></strong> via <?= e($latestRefund['method'] === 'voucher' ? 'travel voucher' : 'original payment method') ?>
            (<?= e(title_case((string) $latestRefund['status'])) ?>). <?= e((string) $latestRefund['rule_applied']) ?>
          <?php else: ?>
            No refund record is attached to this booking.
          <?php endif; ?>
          Flights and seats shown below are for reference only.
        </div>
      </div>
    <?php elseif ($status === 'checked_in'): ?>
      <div class="alert alert-success mb-3" role="status">
        <span class="alert-icon" aria-hidden="true">✓</span>
        <div class="grow">
          <strong>You’re checked in.</strong> Your boarding passes are ready — open them on your phone or print them before you reach the airport.
        </div>
        <a class="btn btn-sm btn-success" href="<?= e(url('/manage/' . $pnr . '/boarding-passes')) ?>">View boarding passes</a>
      </div>
    <?php elseif ($canManage && $first): ?>
      <?php $deps = strtotime($first['departure_at'] . ' UTC') - time(); $days = (int) floor($deps / 86400); ?>
      <div class="alert alert-info mb-3" role="status">
        <span class="alert-icon" aria-hidden="true">✈</span>
        <div class="grow">
          <strong>Your next flight departs in <?= $days > 0 ? $days . ' day' . ($days === 1 ? '' : 's') : (int) floor($deps / 3600) . ' hours' ?>.</strong>
          Check-in opens 48 hours before departure. You can change or cancel this booking online until the first flight departs.
        </div>
      </div>
    <?php endif; ?>

    <div class="detail-grid" style="grid-template-columns: minmax(0, 1fr) 340px;">
      <div class="grid" style="gap:1.2rem;">
        <!-- Quick actions -->
        <?php if ($canManage): ?>
          <section aria-labelledby="actions-heading">
            <h2 id="actions-heading" style="font-size:1.1rem;">Manage this trip</h2>
            <div class="action-tiles">
              <?php if ($anyCheckInOpen): ?>
                <a class="action-tile" href="<?= e($checkinUrl) ?>">
                  <span class="ico" aria-hidden="true">▦</span>
                  Check in online
                  <small>Confirm APIS details and get your boarding pass.</small>
                </a>
              <?php elseif ($hasPasses): ?>
                <a class="action-tile" href="<?= e(url('/manage/' . $pnr . '/boarding-passes')) ?>">
                  <span class="ico" aria-hidden="true">▦</span>
                  Boarding passes
                  <small>Print or save your boarding passes.</small>
                </a>
              <?php endif; ?>
              <?php if ($canChange): ?>
                <a class="action-tile" href="<?= e(url('/manage/' . $pnr . '/change')) ?>">
                  <span class="ico" aria-hidden="true">⇄</span>
                  Change flight
                  <small>Switch to a different time on the same route.</small>
                </a>
              <?php elseif ($status === 'checked_in' || $hasPasses): ?>
                <span class="action-tile is-disabled" aria-disabled="true">
                  <span class="ico" aria-hidden="true">⇄</span>
                  Change flight
                  <small>Contact support to change a checked-in trip.</small>
                </span>
              <?php endif; ?>
              <?php if ($canCancel): ?>
                <a class="action-tile" href="<?= e(url('/manage/' . $pnr . '/cancel')) ?>">
                  <span class="ico" aria-hidden="true">↩</span>
                  Cancel booking
                  <small>See your instant refund or voucher quote first.</small>
                </a>
              <?php elseif (!$hasPasses && $first && $first['departure_at'] > gmdate('Y-m-d H:i:s')): ?>
                <span class="action-tile is-disabled" aria-disabled="true">
                  <span class="ico" aria-hidden="true">↩</span>
                  Cancel booking
                  <small>Online cancellation is unavailable for this booking.</small>
                </span>
              <?php endif; ?>
              <a class="action-tile" href="<?= e(url('/flight-status', ['q' => (string) ($first['flight_no'] ?? '')])) ?>">
                <span class="ico" aria-hidden="true">◎</span>
                Check flight status
                <small>Live gate, terminal and delay information.</small>
              </a>
            </div>
          </section>
        <?php endif; ?>

        <?php $disruptedSegments = array_filter($segments, static fn ($segment) => $segment['flight_status'] === 'cancelled'); ?>
        <?php if ($disruptedSegments): ?>
          <div class="alert alert-warning" role="alert">
            <span class="alert-icon" aria-hidden="true">!</span>
            <div class="grow">
              <strong>A flight in this itinerary was cancelled.</strong>
              <?php if ($canChange): ?>
                Choose an available replacement flight from the itinerary below. The change fee is waived.
              <?php else: ?>
                Please contact support to discuss rebooking options.
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>

        <!-- Itinerary -->
        <section class="card" aria-labelledby="itinerary-heading">
          <div class="card-head">
            <h2 id="itinerary-heading">Your itinerary</h2>
            <span class="badge badge-sky"><?= e(title_case((string) $booking['trip_type'])) ?> · <?= e(cabin_label((string) $booking['cabin_class'])) ?></span>
          </div>
          <div class="card-body" style="padding-top:.4rem;padding-bottom:.8rem;">
            <?php foreach ($segments as $i => $seg):
                $segId = (int) $seg['segment_id'];
                $fb = $flightBadge((string) $seg['flight_status']);
                $wb = $windowBadge($seg['window'] ?? []);
                $isCancelled = $seg['flight_status'] === 'cancelled';
            ?>
              <div class="itinerary-seg">
                <div class="when">
                  <strong><?= e(format_date($seg['departure_at'], 'D d M')) ?></strong>
                  <span><?= e(format_time($seg['departure_at'])) ?> UTC</span>
                  <div class="small muted" style="margin-top:.3rem;"><?= e(format_duration((int) $seg['duration_minutes'])) ?></div>
                </div>
                <div class="route">
                  <div class="cities"><?= e($seg['origin_city']) ?> (<?= e($seg['origin_iata']) ?>) → <?= e($seg['destination_city']) ?> (<?= e($seg['destination_iata']) ?>)</div>
                  <div class="meta">
                    <span class="badge badge-outline"><?= e((string) $seg['flight_no']) ?></span>
                    <span class="badge badge-slate"><?= e((string) $seg['aircraft_name']) ?></span>
                    <span class="badge badge-gold"><?= e((string) $seg['fare_name']) ?></span>
                    <?php if ((int) $seg['checked_baggage_pieces'] > 0): ?>
                      <span class="badge badge-slate"><?= (int) $seg['checked_baggage_pieces'] ?> × <?= (int) $seg['checked_baggage_kg'] ?> kg bag</span>
                    <?php endif; ?>
                    <span class="muted small">Arrives <?= e(format_date($seg['arrival_at'], 'D d M')) ?> at <?= e(format_time($seg['arrival_at'])) ?> UTC</span>
                  </div>
                  <div class="meta">
                    <?php if ($seg['terminal']): ?><span class="small"><strong>Terminal</strong> <?= e((string) $seg['terminal']) ?></span><?php endif; ?>
                    <?php if ($seg['gate']): ?><span class="small"><strong>Gate</strong> <?= e((string) $seg['gate']) ?></span><?php endif; ?>
                    <?php if ((int) $seg['delay_minutes'] > 0): ?><span class="badge badge-amber">Delayed <?= (int) $seg['delay_minutes'] ?> min</span><?php endif; ?>
                  </div>

                  <?php if (!$isCancelled && in_array($status, ['confirmed', 'checked_in'], true)): ?>
                    <div class="mt-1">
                      <?php foreach ($booking['passengers'] as $p):
                          $pid = (int) $p['id'];
                          $seat = $seatsBySegment[$segId][$pid] ?? null;
                          $pass = $seg['passes'][$pid] ?? null;
                      ?>
                        <div class="flex items-center gap-sm flex-wrap small" style="padding:.18rem 0;">
                          <strong style="color:var(--navy);min-width:150px;"><?= e($p['title'] . ' ' . $p['first_name'] . ' ' . $p['last_name']) ?></strong>
                          <?php if ($pass): ?>
                            <span class="badge badge-green">Checked in · Seat <?= e((string) $pass['seat_number']) ?> · <?= e((string) $pass['boarding_group']) ?></span>
                          <?php elseif ($seat): ?>
                            <span class="badge badge-sky">Seat <?= e((string) $seat['seat_number']) ?></span>
                            <span class="muted"><?= e(title_case(str_replace('_', ' ', (string) $seat['seat_type']))) ?></span>
                          <?php else: ?>
                            <span class="muted">Seat will be assigned at check-in</span>
                          <?php endif; ?>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                </div>
                <div class="text-right" style="display:grid;gap:.35rem;justify-items:end;">
                  <span class="badge <?= e($isCancelled ? 'badge-red' : $fb[0]) ?>"><?= e($isCancelled ? 'Cancelled' : $fb[1]) ?></span>
                  <?php if (!$isCancelled && !empty($seg['window'])): ?>
                    <span class="badge <?= e($wb[0]) ?>"><?= e($wb[1]) ?></span>
                  <?php endif; ?>
                  <?php if ($canChange && $seg['departure_at'] > gmdate('Y-m-d H:i:s')): ?>
                    <a class="btn btn-sm <?= $isCancelled ? 'btn-primary' : 'btn-outline' ?>" href="<?= e(url('/manage/' . $pnr . '/change', ['segment' => $segId])) ?>"><?= $isCancelled ? 'Rebook' : 'Change' ?></a>
                  <?php endif; ?>
                </div>
              </div>

              <?php if (!empty($seg['window']['message']) && !$isCancelled && in_array($status, ['confirmed', 'checked_in'], true)): ?>
                <div class="small muted" style="border-top:1px dashed var(--line-2);padding:.55rem 0 .2rem;">
                  <strong>Check-in:</strong> <?= e((string) $seg['window']['message']) ?>
                  <?php if (($seg['window']['state'] ?? '') === 'open' && empty($seg['all_checked'])): ?>
                    · <a href="<?= e(url('/manage/' . $pnr . '/checkin', ['segment' => $segId])) ?>"><strong>Check in for this flight →</strong></a>
                  <?php elseif (!empty($seg['all_checked'])): ?>
                    · <a href="<?= e(url('/manage/' . $pnr . '/boarding-passes')) ?>"><strong>Boarding pass ready →</strong></a>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>

          <?php if ($booking['ancillaries']): ?>
            <div class="card-foot">
              <div class="uppercase muted mb-1">Extras added</div>
              <div class="flex flex-wrap gap-sm">
                <?php foreach ($booking['ancillaries'] as $anc): ?>
                  <span class="badge badge-gold"><?= e((string) $anc['name']) ?> × <?= (int) $anc['quantity'] ?> · <?= e($money($anc['total_price'])) ?></span>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>
        </section>

        <!-- Passengers -->
        <section class="card" aria-labelledby="pax-heading">
          <div class="card-head">
            <h2 id="pax-heading">Passengers &amp; tickets</h2>
            <span class="small muted"><?= e($paxSummary) ?> · Contact: <?= e((string) $booking['contact_email']) ?></span>
          </div>
          <div class="table-wrap" style="border:0;border-radius:0;">
            <table class="table">
              <thead>
                <tr><th>Passenger</th><th>Type</th><th>Date of birth</th><th>Travel document</th><th>e-Ticket numbers</th></tr>
              </thead>
              <tbody>
                <?php foreach ($booking['passengers'] as $p):
                    $pid = (int) $p['id'];
                    $ticketNos = [];
                    foreach ($booking['tickets'] as $t) {
                        if ((int) $t['passenger_id'] === $pid) {
                            $ticketNos[] = ['no' => (string) $t['ticket_number'], 'status' => (string) $t['status'], 'flight' => (string) $t['flight_no']];
                        }
                    }
                ?>
                  <tr>
                    <td>
                      <strong style="color:var(--navy);"><?= e($p['title'] . ' ' . $p['first_name'] . ' ' . $p['last_name']) ?></strong>
                      <?php if (!empty($p['ff_number'])): ?><div class="tiny muted">Orbital Miles: <?= e((string) $p['ff_number']) ?></div><?php endif; ?>
                      <?php if (!empty($p['meal_preference']) && $p['meal_preference'] !== 'standard'): ?><div class="tiny muted">Meal: <?= e(title_case(str_replace('-', ' ', (string) $p['meal_preference']))) ?></div><?php endif; ?>
                    </td>
                    <td><span class="badge <?= $p['passenger_type'] === 'adult' ? 'badge-sky' : ($p['passenger_type'] === 'child' ? 'badge-gold' : 'badge-slate') ?>"><?= e(title_case((string) $p['passenger_type'])) ?></span></td>
                    <td class="nowrap"><?= e(format_date($p['date_of_birth'], 'd M Y')) ?></td>
                    <td>
                      <?php if (!empty($p['passport_number'])): ?>
                        <span class="nowrap"><strong><?= e((string) $p['passport_number']) ?></strong></span>
                        <div class="tiny muted"><?= e((string) ($p['nationality'] ?? '')) ?><?= !empty($p['passport_expiry']) ? ' · exp ' . e(format_date($p['passport_expiry'], 'M Y')) : '' ?></div>
                      <?php else: ?>
                        <span class="muted small">Not provided</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php foreach ($ticketNos as $tn): ?>
                        <div class="nowrap">
                          <span style="font-family:ui-monospace,Menlo,monospace;font-weight:700;color:var(--navy);"><?= e(implode(' ', str_split($tn['no'], 3))) ?></span>
                          <span class="tiny muted"><?= e($tn['flight']) ?> · <?= e(title_case($tn['status'])) ?></span>
                        </div>
                      <?php endforeach; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </section>
      </div>

      <!-- Aside: payment summary -->
      <aside class="grid" style="gap:1rem;" aria-label="Payment summary">
        <div class="summary-card">
          <div class="sum-head">
            <h3>Payment summary</h3>
            <span class="badge badge-green"><?= e(title_case(str_replace('_', ' ', (string) $booking['payment_status']))) ?></span>
          </div>
          <div class="sum-body">
            <ul class="price-lines">
              <li><span>Base fare</span><span><?= e($money($booking['fare_total'])) ?></span></li>
              <li><span>Taxes, fees &amp; carrier charges</span><span><?= e($money($booking['taxes_total'])) ?></span></li>
              <?php if ((float) $booking['seats_total'] > 0): ?><li><span>Seats</span><span><?= e($money($booking['seats_total'])) ?></span></li><?php endif; ?>
              <?php if ((float) $booking['ancillaries_total'] > 0): ?><li><span>Extras</span><span><?= e($money($booking['ancillaries_total'])) ?></span></li><?php endif; ?>
              <?php if ((float) $booking['fees_total'] > 0): ?><li><span>Change fees</span><span><?= e($money($booking['fees_total'])) ?></span></li><?php endif; ?>
              <?php if ((float) $booking['discount_total'] > 0): ?><li class="is-discount"><span>Promotion discount<?= $booking['promo_code'] ? ' (' . e((string) $booking['promo_code']) . ')' : '' ?></span><span>−<?= e($money($booking['discount_total'])) ?></span></li><?php endif; ?>
              <li class="total"><span>Total</span><span><?= e($money($booking['grand_total'])) ?></span></li>
              <li><span class="muted">Amount paid</span><span><?= e($money($booking['amount_paid'])) ?></span></li>
            </ul>
            <p class="price-note mb-0">Charges are processed in USD at the time of booking. Display currency: <?= e(current_currency()) ?>.</p>
          </div>
        </div>

        <?php if ($booking['payments']): ?>
          <div class="card card-pad">
            <div class="uppercase muted mb-1">Payments</div>
            <?php foreach ($booking['payments'] as $pay): ?>
              <div class="flex between items-center small" style="padding:.3rem 0;border-bottom:1px dashed var(--line-2);">
                <div>
                  <strong style="color:var(--navy);"><?= e($money($pay['amount'])) ?></strong>
                  <div class="tiny muted">
                    <?= e(strtoupper((string) $pay['method'])) ?><?= !empty($pay['card_brand']) ? ' · ' . e(title_case((string) $pay['card_brand'])) : '' ?><?= !empty($pay['card_last4']) ? ' •••• ' . e((string) $pay['card_last4']) : '' ?>
                  </div>
                </div>
                <div class="text-right">
                  <span class="badge <?= $pay['status'] === 'captured' ? 'badge-green' : 'badge-slate' ?>"><?= e(title_case((string) $pay['status'])) ?></span>
                  <div class="tiny muted"><?= e(format_datetime($pay['created_at'], 'd M Y')) ?></div>
                </div>
              </div>
            <?php endforeach; ?>
            <div class="tiny muted mt-1">Only the card brand, last 4 digits and reference are stored — never the full card number.</div>
          </div>
        <?php endif; ?>

        <?php if ($booking['refunds']): ?>
          <div class="card card-pad">
            <div class="uppercase muted mb-1">Refunds</div>
            <?php foreach ($booking['refunds'] as $rf): ?>
              <div class="small" style="padding:.35rem 0;border-bottom:1px dashed var(--line-2);">
                <div class="flex between items-center">
                  <strong style="color:var(--navy);"><?= e($money($rf['amount'])) ?></strong>
                  <span class="badge <?= $rf['status'] === 'processed' ? 'badge-green' : ($rf['status'] === 'rejected' ? 'badge-red' : 'badge-amber') ?>"><?= e(title_case((string) $rf['status'])) ?></span>
                </div>
                <div class="tiny muted"><?= e((string) $rf['rule_applied']) ?></div>
                <div class="tiny muted"><?= e(format_datetime($rf['created_at'])) ?> · <?= e($rf['method'] === 'voucher' ? 'Travel voucher' : 'Original payment method') ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <div class="card card-pad small">
          <div class="uppercase muted mb-1">Need to change or cancel?</div>
          <p class="muted mb-2">Changes and cancellations are subject to your fare rules. The refund quote is calculated from your fare family and applicable passenger-rights rules (US DOT 24-hour rule, EU/UK rights) before you confirm.</p>
          <a class="btn btn-outline btn-sm btn-block" href="<?= e(url('/flight-status', ['q' => (string) ($first['flight_no'] ?? '')])) ?>">Track <?= e((string) ($first['flight_no'] ?? 'this flight')) ?></a>
        </div>
      </aside>
    </div>
  </div>
</section>
