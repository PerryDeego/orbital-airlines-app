<?php
/**
 * Online check-in: choose an open flight, confirm APIS / travel document details and check in.
 *
 * @var array $booking
 * @var array $segments      CheckInService::segmentStatus()
 * @var array $openSegments
 * @var array|null $selected
 * @var string[] $errors
 * @var array $old           pax[passengerId][field]
 * @var string|null $info
 */
$pnr = (string) $booking['pnr'];
$pax = $booking['passengers'];
$hasOpen = !empty($openSegments);
$stateBadge = static function (string $state): string {
    return ['open' => 'badge-green', 'too_early' => 'badge-slate', 'closed' => 'badge-red', 'cancelled' => 'badge-red'][$state] ?? 'badge-slate';
};
$bookingStatus = (string) $booking['status'];
$isActive = in_array($bookingStatus, ['confirmed', 'checked_in'], true);
$selectedId = $selected ? (int) $selected['segment_id'] : 0;
$international = $selected ? (bool) $selected['is_international'] : false;
$passes = $selected['passes'] ?? [];
$oldValue = static function (int $pid, string $field, string $fallback = '') use ($old): string {
    if (isset($old[$pid]) && is_array($old[$pid]) && array_key_exists($field, $old[$pid])) {
        return (string) $old[$pid][$field];
    }
    return $fallback;
};
$today = gmdate('Y-m-d');
?>
<section class="page-head page-head-compact">
  <div class="container">
    <div class="flex between items-center flex-wrap gap-sm">
      <div>
        <div class="uppercase" style="color:var(--gold-300);">PNR <?= e($pnr) ?> · Online check-in</div>
        <h1>Check in for your flight</h1>
        <p>Confirm your travel document details (APIS), pick up your boarding pass with barcode and skip the queue at the airport.</p>
      </div>
      <a class="btn btn-ghost btn-sm" style="color:#fff;" href="<?= e(url('/manage/' . $pnr)) ?>">← Back to my booking</a>
    </div>
  </div>
</section>

<section class="page-body">
  <div class="container">
    <?php if ($errors): ?>
      <div class="alert alert-error mb-3" role="alert">
        <span class="alert-icon" aria-hidden="true">!</span>
        <div class="grow">
          <strong>Please correct the following before checking in:</strong>
          <ul style="margin:.35rem 0 0;padding-left:1.2rem;">
            <?php foreach ($errors as $err): ?><li><?= e((string) $err) ?></li><?php endforeach; ?>
          </ul>
        </div>
      </div>
    <?php endif; ?>

    <?php if (!empty($info)): ?>
      <div class="alert alert-info mb-3" role="status">
        <span class="alert-icon" aria-hidden="true">ℹ</span>
        <div class="grow"><?= e((string) $info) ?></div>
      </div>
    <?php endif; ?>

    <?php if (!$isActive): ?>
      <div class="alert alert-warning mb-3" role="status">
        <span class="alert-icon" aria-hidden="true">⚠</span>
        <div class="grow">
          <strong>Online check-in is not available for this booking.</strong>
          <?= in_array($bookingStatus, ['cancelled', 'refunded'], true) ? 'This booking has been cancelled.' : 'Please contact support for assistance.' ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="detail-grid" style="grid-template-columns: minmax(0, 1fr) 330px;align-items:start;">
      <div class="grid" style="gap:1.2rem;">
        <!-- Flight windows -->
        <section aria-labelledby="flights-heading">
          <h2 id="flights-heading" style="font-size:1.1rem;margin-bottom:.6rem;">Your flights</h2>
          <?php foreach ($segments as $seg):
              $sid = (int) $seg['segment_id'];
              $w = $seg['window'];
              $isSel = $sid === $selectedId && $w['state'] === 'open';
              $allChecked = !empty($seg['all_checked']);
              $checkedCount = (int) ($seg['checked_count'] ?? 0);
          ?>
            <div class="checkin-flight <?= $w['state'] === 'open' ? 'is-open' : '' ?>"<?= $isSel ? ' aria-current="true"' : '' ?>>
              <div class="cf-head">
                <div>
                  <div class="flex items-center gap-sm flex-wrap">
                    <span class="badge badge-outline"><?= e((string) $seg['flight_no']) ?></span>
                    <strong style="color:var(--navy);"><?= e($seg['origin_city']) ?> (<?= e($seg['origin_iata']) ?>) → <?= e($seg['destination_city']) ?> (<?= e($seg['destination_iata']) ?>)</strong>
                    <?php if ($isSel): ?><span class="badge badge-gold">Selected</span><?php endif; ?>
                  </div>
                  <div class="small muted mt-1">
                    Departs <?= e(format_date($seg['departure_at'], 'D d M Y')) ?> at <?= e(format_time($seg['departure_at'])) ?> UTC
                    · <?= e((string) $seg['aircraft_name']) ?>
                    <?php if ($seg['terminal']): ?> · Terminal <?= e((string) $seg['terminal']) ?><?php endif; ?>
                    <?php if ($seg['gate']): ?> · Gate <?= e((string) $seg['gate']) ?><?php endif; ?>
                  </div>
                </div>
                <div class="flex items-center gap-sm flex-wrap">
                  <?php if ($allChecked): ?>
                    <span class="badge badge-green">✓ Checked in (<?= $checkedCount ?>/<?= count($pax) ?>)</span>
                    <a class="btn btn-sm btn-success" href="<?= e(url('/manage/' . $pnr . '/boarding-passes')) ?>">Boarding passes</a>
                  <?php else: ?>
                    <span class="badge <?= e($stateBadge((string) $w['state'])) ?>"><?= e((string) $w['label']) ?></span>
                    <?php if ($w['state'] === 'open' && $checkedCount > 0): ?>
                      <span class="badge badge-sky"><?= $checkedCount ?>/<?= count($pax) ?> checked in</span>
                    <?php endif; ?>
                    <?php if ($w['state'] === 'open' && !$isSel): ?>
                      <a class="btn btn-sm btn-primary" href="<?= e(url('/manage/' . $pnr . '/checkin', ['segment' => $sid])) ?>">Check in for this flight</a>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>
              </div>
              <div class="cf-body" style="padding-top:.7rem;padding-bottom:.7rem;">
                <div class="small <?= $w['state'] === 'open' ? '' : 'muted' ?>">
                  <strong><?= $w['state'] === 'open' ? '✓' : 'ℹ' ?> <?= e((string) $w['message']) ?></strong>
                </div>
                <?php if ($w['state'] === 'open' && !$allChecked && $checkedCount > 0): ?>
                  <div class="tiny muted mt-1">Already checked in for this flight: <?= $checkedCount ?> of <?= count($pax) ?> passenger(s). Submitting the form below will issue the remaining boarding pass(es).</div>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </section>

        <?php if ($selected && $isActive): ?>
          <form method="post" action="<?= e(url('/manage/' . $pnr . '/checkin')) ?>" novalidate id="checkin-form" data-checkin-form>
            <?= csrf_field() ?>
            <input type="hidden" name="segment_id" value="<?= (int) $selected['segment_id'] ?>">

            <div class="card">
              <div class="card-head">
                <h2>Passenger details for <?= e((string) $selected['flight_no']) ?></h2>
                <span class="badge <?= $international ? 'badge-gold' : 'badge-sky' ?>"><?= $international ? 'International · APIS required' : 'Domestic · ID not required online' ?></span>
              </div>
              <div class="card-body">
                <p class="small muted" style="margin-top:0;">
                  <?= $international
                      ? 'Government rules require us to collect your passport and destination address (Advance Passenger Information) before departure. Details are stored securely on your booking and shared only with border authorities as required.'
                      : 'For this domestic flight we only need to confirm each passenger’s date of birth. You can still add passport details if you wish.' ?>
                </p>

                <?php foreach ($pax as $p):
                    $pid = (int) $p['id'];
                    $already = $passes[$pid] ?? null;
                ?>
                  <div class="passenger-block">
                    <h4>
                      <?= e($p['title'] . ' ' . $p['first_name'] . ' ' . $p['last_name']) ?>
                      <span class="badge <?= $p['passenger_type'] === 'adult' ? 'badge-sky' : ($p['passenger_type'] === 'child' ? 'badge-gold' : 'badge-slate') ?>"><?= e(title_case((string) $p['passenger_type'])) ?></span>
                      <?php if ($already): ?>
                        <span class="badge badge-green">Checked in · Seat <?= e((string) $already['seat_number']) ?></span>
                      <?php else: ?>
                        <span class="badge badge-outline">Seat: <?= $p['passenger_type'] === 'infant' ? 'on lap' : 'selected or auto-assigned' ?></span>
                      <?php endif; ?>
                    </h4>
                    <?php if ($already): ?>
                      <p class="small muted">This passenger already has a boarding pass for this flight. Details below are shown for reference only.</p>
                    <?php else: ?>
                      <div class="apis-grid">
                        <div class="field">
                          <label for="p<?= $pid ?>-dob">Date of birth</label>
                          <input type="date" id="p<?= $pid ?>-dob" name="pax[<?= $pid ?>][date_of_birth]" value="<?= e($oldValue($pid, 'date_of_birth', (string) ($p['date_of_birth'] ?? ''))) ?>" max="<?= e($today) ?>" required>
                        </div>
                        <div class="field">
                          <label for="p<?= $pid ?>-nat">Nationality</label>
                          <input type="text" id="p<?= $pid ?>-nat" name="pax[<?= $pid ?>][nationality]" value="<?= e($oldValue($pid, 'nationality', (string) ($p['nationality'] ?? ''))) ?>" maxlength="80" placeholder="e.g. United States" <?= $international ? 'required' : '' ?>>
                        </div>
                        <div class="field">
                          <label for="p<?= $pid ?>-passport">Passport or travel document number</label>
                          <input type="text" id="p<?= $pid ?>-passport" name="pax[<?= $pid ?>][passport_number]" value="<?= e($oldValue($pid, 'passport_number', (string) ($p['passport_number'] ?? ''))) ?>" maxlength="30" style="text-transform:uppercase;" autocomplete="off" placeholder="e.g. X12345678" <?= $international ? 'required' : '' ?>>
                        </div>
                        <div class="field">
                          <label for="p<?= $pid ?>-pexp">Passport expiry date</label>
                          <input type="date" id="p<?= $pid ?>-pexp" name="pax[<?= $pid ?>][passport_expiry]" value="<?= e($oldValue($pid, 'passport_expiry', (string) ($p['passport_expiry'] ?? ''))) ?>" min="<?= e(gmdate('Y-m-d', strtotime(substr((string) $selected['departure_at'], 0, 10) . ' +1 day'))) ?>" <?= $international ? 'required' : '' ?>>
                          <?php if ($international): ?><div class="field-hint">Must be valid after <?= e(format_date($selected['departure_at'], 'd M Y')) ?>.</div><?php endif; ?>
                        </div>
                        <div class="field">
                          <label for="p<?= $pid ?>-pcountry">Passport issuing country</label>
                          <input type="text" id="p<?= $pid ?>-pcountry" name="pax[<?= $pid ?>][passport_country]" value="<?= e($oldValue($pid, 'passport_country', (string) ($p['passport_country'] ?? ''))) ?>" maxlength="80" placeholder="e.g. United States" <?= $international ? 'required' : '' ?>>
                        </div>
                        <div class="field">
                          <label for="p<?= $pid ?>-addr">Address of stay at destination<?= $international ? '' : ' <span class="muted">(optional)</span>' ?></label>
                          <input type="text" id="p<?= $pid ?>-addr" name="pax[<?= $pid ?>][apis_address]" value="<?= e($oldValue($pid, 'apis_address', (string) ($p['apis_address'] ?? ''))) ?>" maxlength="160" placeholder="Hotel name / street, city, country" <?= $international ? 'required' : '' ?>>
                        </div>
                      </div>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>

                <div class="alert alert-info" role="note">
                  <span class="alert-icon" aria-hidden="true">▦</span>
                  <div class="grow small">
                    <strong>Boarding passes are issued immediately.</strong>
                    Passengers without a seat assignment will receive a free seat in their cabin. Check-in closes 60 minutes before departure.
                  </div>
                </div>
              </div>
              <div class="card-foot flex between items-center flex-wrap gap-sm">
                <a class="btn btn-outline" href="<?= e(url('/manage/' . $pnr)) ?>">Back to my booking</a>
                <button type="submit" class="btn btn-primary btn-lg">Check in &amp; get boarding passes →</button>
              </div>
            </div>
          </form>
        <?php elseif (!$hasOpen && $isActive): ?>
          <div class="card card-pad text-center">
            <div class="uppercase muted mb-1">Online check-in</div>
            <h2 class="mb-1"><?= $bookingStatus === 'checked_in' ? 'You’re all checked in' : 'Check-in isn’t open yet' ?></h2>
            <p class="muted" style="max-width:560px;margin:0 auto 1rem;">
              <?php if ($bookingStatus === 'checked_in'): ?>
                All flights on this booking are checked in. Open your boarding passes to print or save them.
              <?php else: ?>
                Online check-in opens 48 hours before each departure and closes 60 minutes before departure. Check the windows listed above — we’ll also remind you by email when it’s time.
              <?php endif; ?>
            </p>
            <div class="flex center gap-sm flex-wrap">
              <?php if (!empty($booking['boarding_passes'])): ?>
                <a class="btn btn-primary" href="<?= e(url('/manage/' . $pnr . '/boarding-passes')) ?>">View boarding passes</a>
              <?php endif; ?>
              <a class="btn btn-outline" href="<?= e(url('/manage/' . $pnr)) ?>">Back to my booking</a>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <!-- Aside -->
      <aside class="grid" style="gap:1rem;" aria-label="Check-in help">
        <div class="card card-pad small">
          <div class="uppercase muted mb-1">Check-in checklist</div>
          <ul style="margin:0;padding-left:1.1rem;" class="muted">
            <li><strong>Travel document</strong> — passport valid beyond your departure date for international flights.</li>
            <li><strong>APIS</strong> — nationality, passport details and address of stay where you’ll be staying.</li>
            <li><strong>Bag drop</strong> — drop checked bags at the desk at least 60 minutes before departure.</li>
            <li><strong>Boarding pass</strong> — shown on your phone or printed; it includes a scannable barcode.</li>
          </ul>
        </div>
        <div class="card card-pad small">
          <div class="uppercase muted mb-1">Boarding groups</div>
          <div class="flex flex-col gap-sm">
            <div class="flex between"><span><span class="badge badge-gold">Zone 1</span> First &amp; Business</span></div>
            <div class="flex between"><span><span class="badge badge-sky">Zone 2</span> Premium</span></div>
            <div class="flex between"><span><span class="badge badge-slate">Zone 3</span> Economy</span></div>
          </div>
          <p class="tiny muted mt-2 mb-0">Boarding usually starts 40 minutes before departure. Gate closes 15 minutes before departure.</p>
        </div>
        <div class="card card-pad small">
          <div class="uppercase muted mb-1">Need help?</div>
          <p class="muted mb-2">Special assistance, name corrections or visa questions — our team is available 24/7 with your PNR.</p>
          <a class="btn btn-outline btn-sm btn-block" href="mailto:<?= e((string) config('app.support_email', 'support@orbitalairlines.test')) ?>"><?= e((string) config('app.support_email', 'support@orbitalairlines.test')) ?></a>
        </div>
      </aside>
    </div>
  </div>
</section>
