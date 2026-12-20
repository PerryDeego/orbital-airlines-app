<?php
/**
 * Checkout step 1: fare family, live seat map, extras, promo code and the 15-minute seat hold.
 *
 * @var array $draft
 * @var array $quote
 * @var array $families
 * @var array $flights
 * @var array $seatMaps
 * @var array $seatLabels
 * @var array $ancillaries
 * @var array $jsConfig
 * @var int $step
 */
$legs = array_values($draft['flights']);
$legCount = count($legs);
$pax = $draft['criteria']['pax'];
$paxCount = (int) $pax['adults'] + (int) $pax['children'] + (int) $pax['infants'];
$seatsNeeded = (int) $jsConfig['draft']['seatsNeeded'];
$cabin = (string) $draft['criteria']['cabin'];
$currentFamily = $quote['family'];
$baseCentsList = [];
foreach ($legs as $i => $_fid) {
    $f = $quote['flights'][$i] ?? null;
    $baseCentsList[$i] = $f ? (int) round(((float) $f['base_fare']) * 100) : 0;
}
$familyAdultTotal = static function (array $fam) use ($baseCentsList): int {
    $sum = 0;
    foreach ($baseCentsList as $base) {
        $sum += (int) round($base * (float) $fam['price_multiplier']);
    }
    return $sum;
};
$remaining = max(0, ((int) $draft['hold_expires_at']) - time());
$timerText = sprintf('%d:%02d', intdiv($remaining, 60), $remaining % 60);
$allSeatsChosen = true;
foreach ($legs as $i => $_fid) {
    if (count($draft['seats'][$i] ?? []) !== $seatsNeeded) {
        $allSeatsChosen = false;
    }
}
$backParams = $jsConfig['searchParams'] ?? [];
$ancIcons = ['baggage' => '🧳', 'lounge' => '🛋', 'insurance' => '🛡', 'priority' => '⚡', 'meal' => '🍽', 'wifi' => '📶'];
$familyFeatures = static function (array $fam): array {
    $out = [];
    $out[] = (int) $fam['hand_baggage_kg'] . ' kg hand baggage';
    $out[] = (int) $fam['checked_baggage_pieces'] > 0
        ? (int) $fam['checked_baggage_pieces'] . ' × ' . (int) $fam['checked_baggage_kg'] . ' kg checked bag' . ((int) $fam['checked_baggage_pieces'] === 1 ? '' : 's')
        : 'Hand baggage only — add checked bags below';
    $out[] = (int) $fam['seat_selection_included'] ? 'Standard seat selection included' : 'Seat selection available for a fee';
    if ((int) $fam['lounge_included']) { $out[] = 'Lounge access included'; }
    $out[] = (int) $fam['refundable']
        ? 'Refundable' . ((float) $fam['refund_fee'] > 0 ? ' (fee ' . format_money((float) $fam['refund_fee']) . ')' : ' — no fee')
        : 'Non-refundable (taxes may be refundable)';
    $out[] = (float) $fam['change_fee'] > 0 ? 'Changes for ' . format_money((float) $fam['change_fee']) . ' fee' : 'Free date changes';
    return $out;
};
$jsJson = json_encode($jsConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<div class="checkout-head">
  <div class="container">
    <div class="flex between items-start flex-wrap gap-sm">
      <div>
        <h1>Choose fare, seats &amp; extras</h1>
        <ol class="steps" aria-label="Checkout progress">
          <li class="is-active"><span class="num" aria-hidden="true">1</span> Fare, seats &amp; extras</li>
          <li><span class="num" aria-hidden="true">2</span> Passenger details</li>
          <li><span class="num" aria-hidden="true">3</span> Payment</li>
        </ol>
      </div>
      <div class="flex items-center gap-sm flex-wrap">
        <a class="btn btn-ghost btn-sm" href="<?= e(url('/flights/search', $backParams)) ?>">← Back to results</a>
        <form method="post" action="<?= e(url('/booking/abandon')) ?>" data-confirm="Cancel this checkout and release any held seats?">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-ghost btn-sm">Cancel checkout</button>
        </form>
      </div>
    </div>
  </div>
</div>

<script type="application/json" id="booking-config"><?= $jsJson ?></script>

<form id="hold-form" method="post" action="<?= e(url('/booking/hold')) ?>" class="container checkout-grid" novalidate>
  <?= csrf_field() ?>
  <div class="alert alert-error hidden" role="alert" data-booking-init-error></div>

  <div class="checkout-main">
    <!-- Itinerary recap -->
    <section class="card" aria-labelledby="itinerary-heading">
      <div class="card-head">
        <h2 id="itinerary-heading">Your flights</h2>
        <span class="badge badge-sky"><?= e(cabin_label($cabin)) ?> · <?= (int) $paxCount ?> traveller<?= $paxCount === 1 ? '' : 's' ?></span>
      </div>
      <div class="card-body" style="padding-top:.4rem;padding-bottom:.6rem;">
        <?php foreach ($legs as $i => $_fid): $f = $flights[$i] ?? null; if (!$f) { continue; } ?>
          <div class="leg-mini" style="align-items:center;">
            <div class="dir"><?= e($f['origin_iata']) ?> → <?= e($f['destination_iata']) ?></div>
            <div class="det grow">
              <?= e($f['origin_city']) ?> to <?= e($f['destination_city']) ?> · <?= e((string) $f['flight_no']) ?> · <?= e(format_date($f['departure_at'], 'D d M Y')) ?> · <?= e(format_time($f['departure_at'])) ?>–<?= e(format_time($f['arrival_at'])) ?> UTC · <?= e(format_duration((int) $f['duration_minutes'])) ?>
            </div>
            <span class="badge badge-outline"><?= e((string) ($f['aircraft_name'] ?? '')) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <!-- 1. Fare family -->
    <section class="card" aria-labelledby="fare-heading">
      <div class="card-head">
        <h2 id="fare-heading"><span class="badge badge-gold">Step 1</span> Choose your fare family</h2>
        <span class="small muted">Prices per adult for all flights, before taxes</span>
      </div>
      <div class="card-body">
        <div class="fare-grid" role="radiogroup" aria-label="Fare family">
          <?php foreach ($families as $fam): $checked = (int) $fam['id'] === (int) $currentFamily['id']; ?>
            <label class="fare-card<?= $checked ? ' is-selected' : '' ?>">
              <input type="radio" name="fare_family_id" value="<?= (int) $fam['id'] ?>" <?= $checked ? 'checked' : '' ?>>
              <?php if ((int) $fam['seat_selection_included']): ?><span class="fare-ribbon">Standard seats included</span><?php endif; ?>
              <div class="fare-top">
                <span class="fare-code"><?= e((string) $fam['code']) ?></span>
                <span class="badge <?= (int) $fam['refundable'] ? 'badge-green' : 'badge-slate' ?>"><?= (int) $fam['refundable'] ? 'Refundable' : 'Non-refundable' ?></span>
              </div>
              <h3><?= e((string) $fam['name']) ?></h3>
              <div class="fare-price"><?= price_cents($familyAdultTotal($fam)) ?> <small>per adult</small></div>
              <ul>
                <?php foreach ($familyFeatures($fam) as $feature): ?><li><?= e($feature) ?></li><?php endforeach; ?>
              </ul>
              <span class="fare-pick"><?= $checked ? 'Selected ✓' : 'Select' ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- 2. Seat map -->
    <section class="card" aria-labelledby="seats-heading">
      <div class="card-head">
        <h2 id="seats-heading"><span class="badge badge-gold">Step 2</span> Choose your seats</h2>
        <span class="small muted">
          <?php if ((int) $currentFamily['seat_selection_included']): ?>
            Standard seats are free · choose <?= (int) $seatsNeeded ?> seat<?= $seatsNeeded === 1 ? '' : 's' ?> on each flight
          <?php else: ?>
            Choose <?= (int) $seatsNeeded ?> seat<?= $seatsNeeded === 1 ? '' : 's' ?> on each flight
          <?php endif; ?>
        </span>
      </div>
      <div class="card-body">
        <p class="small muted mb-1">
          <?php if ((int) $currentFamily['seat_selection_included']): ?>
            Your fare includes the seat-selection fee, but seats are not assigned automatically. Select <?= (int) $seatsNeeded ?> seat<?= $seatsNeeded === 1 ? '' : 's' ?> for each adult or child on every flight to enable “Hold seats &amp; continue”.
          <?php else: ?>
            Select <?= (int) $seatsNeeded ?> seat<?= $seatsNeeded === 1 ? '' : 's' ?> for each adult or child on every flight to enable “Hold seats &amp; continue”.
          <?php endif; ?>
        </p>
        <?php if ($legCount > 1): ?>
          <div class="leg-tabs" role="tablist" aria-label="Flights">
            <?php foreach ($legs as $i => $_fid): $f = $flights[$i] ?? null; $have = count($draft['seats'][$i] ?? []); ?>
              <button type="button" role="tab" data-leg-tab="<?= $i ?>" class="<?= $i === 0 ? 'is-active' : '' ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" aria-controls="seat-pane-<?= $i ?>">
                Flight <?= $i + 1 ?>: <?= e($f['origin_iata'] ?? '') ?> → <?= e($f['destination_iata'] ?? '') ?> <span class="cnt">(<?= $have ?>/<?= $seatsNeeded ?>)</span>
              </button>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php foreach ($legs as $i => $_fid):
            $map = $seatMaps[$i] ?? null;
            $f = $flights[$i] ?? null;
            $picked = array_column($draft['seats'][$i] ?? [], 'seat');
            $paneId = 'seat-pane-' . $i;
        ?>
          <div class="seatmap-pane<?= $i === 0 ? ' is-active' : '' ?>" id="<?= e($paneId) ?>" data-leg-pane="<?= $i ?>" role="tabpanel" aria-label="Seat map for flight <?= $i + 1 ?>">
            <?php if (!$map): ?>
              <div class="alert alert-warning"><span class="alert-icon" aria-hidden="true">⚠</span><div class="grow">Seat maps are unavailable for this flight right now. Please go back and choose another flight.</div></div>
            <?php else: ?>
              <div class="seatmap-layout">
                <div class="aircraft-cabin" role="group" aria-label="Cabin seat map, <?= e((string) $map['cabin_name']) ?>">
                  <div class="cabin-nose">▲ <?= e((string) $map['cabin_name']) ?> · <?= e((string) ($f['aircraft_name'] ?? '')) ?></div>
                  <?php if (!empty($map['rows'])): $firstGroup = $map['rows'][0]['groups'][0] ?? []; ?>
                    <div class="seat-letters" aria-hidden="true">
                      <span class="row-num"></span>
                      <?php foreach ($map['rows'][0]['groups'] as $gi => $group): ?>
                        <?php if ($gi > 0): ?><span class="aisle"></span><?php endif; ?>
                        <div class="seat-group">
                          <?php foreach ($group as $cell): ?><span><?= e((string) $cell['letter']) ?></span><?php endforeach; ?>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                  <?php foreach ($map['rows'] as $row): ?>
                    <div class="seat-row">
                      <span class="row-num" aria-hidden="true"><?= (int) $row['row'] ?></span>
                      <?php foreach ($row['groups'] as $gi => $group): ?>
                        <?php if ($gi > 0): ?><span class="aisle" aria-hidden="true"></span><?php endif; ?>
                        <div class="seat-group">
                          <?php foreach ($group as $cell):
                              $seatNo = (string) $cell['seat'];
                              $type = (string) $cell['type'];
                              $status = (string) $cell['status'];
                              $isSelected = in_array($seatNo, $picked, true);
                              $selectable = $status === 'available';
                              $typeLabel = ['standard' => 'Standard seat', 'extra_legroom' => 'Extra legroom', 'exit_row' => 'Exit row', 'restricted' => 'Restricted recline (last row)'][$type] ?? 'Seat';
                              $statusLabel = $isSelected ? 'selected' : ($selectable ? 'available' : 'unavailable');
                              $classes = 'seat' . ($isSelected ? ' is-selected' : '') . (!$selectable && !$isSelected ? ' is-taken' : '');
                          ?>
                            <button type="button" class="<?= e($classes) ?>" data-leg="<?= $i ?>" data-seat="<?= e($seatNo) ?>" data-type="<?= e($type) ?>"
                                    data-seat-label="<?= e($seatNo . ', ' . $typeLabel) ?>"
                                    aria-label="<?= e($seatNo . ', ' . $typeLabel . ', ' . $statusLabel) ?>"
                                    aria-pressed="<?= $isSelected ? 'true' : 'false' ?>"
                                    <?= $selectable ? '' : 'disabled' ?>><?= e($seatNo) ?></button>
                          <?php endforeach; ?>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  <?php endforeach; ?>
                </div>

                <div class="grid" style="gap:.8rem;">
                  <div class="side-box">
                    <div class="uppercase muted mb-1">Seats selected · Flight <?= $i + 1 ?></div>
                    <div class="seat-selection-note">
                      <span data-seat-count="<?= $i ?>"><?= count($picked) ?>/<?= $seatsNeeded ?></span> chosen
                      <span class="muted">(<?= e(implode(' · ', $seatLabels)) ?>)</span>
                    </div>
                    <div class="picked-seats" data-picked-seats="<?= $i ?>">
                      <?php if (!$picked): ?>
                        <span class="small muted">No seat selected yet</span>
                      <?php else: foreach ($picked as $s): ?>
                        <span class="chip"><?= e((string) $s) ?></span>
                      <?php endforeach; endif; ?>
                    </div>
                    <button type="button" class="btn btn-sm btn-ghost mt-1" data-clear-leg="<?= $i ?>">Clear selection</button>
                  </div>
                  <div class="side-box">
                    <div class="uppercase muted mb-1">Seat legend</div>
                    <ul class="seat-legend">
                      <li><span class="swatch" aria-hidden="true"></span> Standard <span class="price" data-seat-price="standard"><?= (int) $currentFamily['seat_selection_included'] ? 'Included' : '+' . e(format_cents((int) $jsConfig['settings']['standardSeatPrice'])) ?></span></li>
                      <li><span class="swatch extra" aria-hidden="true"></span> Extra legroom <span class="price" data-seat-price="extra_legroom">+<?= e(format_cents((int) $jsConfig['settings']['extraLegroomPrice'])) ?></span></li>
                      <li><span class="swatch exit" aria-hidden="true">⇱</span> Exit row <span class="price" data-seat-price="exit_row">+<?= e(format_cents((int) $jsConfig['settings']['exitRowPrice'])) ?></span></li>
                      <li><span class="swatch restricted" aria-hidden="true"></span> Restricted recline <span class="price" data-seat-price="restricted">+<?= e(format_cents((int) $jsConfig['settings']['restrictedSeatPrice'])) ?></span></li>
                      <li><span class="swatch selected" aria-hidden="true">✓</span> Your selection</li>
                      <li><span class="swatch taken" aria-hidden="true"></span> Unavailable</li>
                    </ul>
                  </div>
                  <p class="tiny muted mb-0">Prices update instantly with your fare family. Standard seats are free on fares that include seat selection.</p>
                </div>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <!-- 3. Extras -->
    <section class="card" aria-labelledby="extras-heading">
      <div class="card-head">
        <h2 id="extras-heading"><span class="badge badge-gold">Step 3</span> Add extras <span class="small muted" style="font-weight:500;">(optional)</span></h2>
      </div>
      <div class="card-body">
        <div class="anc-grid">
          <?php foreach ($ancillaries as $anc):
              $aid = (int) $anc['id'];
              $qty = (int) ($draft['ancillaries'][$aid] ?? 0);
              $icon = $ancIcons[$anc['category']] ?? '✨';
          ?>
            <div class="anc-card<?= $qty > 0 ? ' is-active' : '' ?>" data-anc-id="<?= $aid ?>" data-anc-max="<?= (int) $anc['max_qty'] ?>">
              <span class="anc-ico" aria-hidden="true"><?= e($icon) ?></span>
              <div class="anc-body">
                <strong><?= e((string) $anc['name']) ?></strong>
                <small><?= e((string) $anc['description']) ?></small>
                <span class="anc-price"><?= price_cents((int) round(((float) $anc['price']) * 100)) ?> <span class="muted" style="font-weight:500;"><?= e((string) $anc['unit_label']) ?></span></span>
              </div>
              <div class="stepper" role="group" aria-label="Quantity for <?= e((string) $anc['name']) ?>">
                <button type="button" data-anc-dec aria-label="Remove one <?= e((string) $anc['name']) ?>" <?= $qty <= 0 ? 'disabled' : '' ?>>−</button>
                <output aria-live="polite"><?= $qty ?></output>
                <button type="button" data-anc-inc aria-label="Add one <?= e((string) $anc['name']) ?>" <?= $qty >= (int) $anc['max_qty'] ? 'disabled' : '' ?>>+</button>
              </div>
              <input type="hidden" name="ancillaries[<?= $aid ?>]" value="<?= $qty ?>">
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- 4. Promo code -->
    <section class="card" aria-labelledby="promo-heading">
      <div class="card-head">
        <h2 id="promo-heading"><span class="badge badge-gold">Step 4</span> Promotion code</h2>
      </div>
      <div class="card-body">
        <div class="promo-row">
          <label class="sr-only" for="promo-code">Promotion code</label>
          <input type="text" id="promo-code" name="promo_code" value="<?= e((string) ($draft['promo_code'] ?? '')) ?>" maxlength="30" placeholder="e.g. ORBITAL10" autocomplete="off" autocapitalize="characters">
          <button type="button" class="btn btn-navy" data-promo-apply>Apply</button>
        </div>
        <div class="promo-msg" data-promo-msg role="status" aria-live="polite"></div>
        <div class="promo-applied mt-1<?= empty($quote['promo']) ? ' hidden' : '' ?>" data-promo-applied>
          <span>✓ <strong data-promo-code-text><?= e((string) ($quote['promo']['code'] ?? '')) ?></strong> applied — discount shown in your price summary.</span>
          <button type="button" class="btn btn-sm btn-ghost" data-promo-remove>Remove</button>
        </div>
        <p class="field-hint mb-0">Discounts apply to the ticket fare subtotal (before taxes, seats and extras). One code per booking.</p>
      </div>
    </section>

    <div class="flex between items-center flex-wrap gap-sm">
      <div class="small muted" data-seat-progress aria-live="polite">
        <?= $allSeatsChosen ? 'All seats selected — you are ready to continue.' : 'Choose ' . (int) $seatsNeeded . ' seat' . ($seatsNeeded === 1 ? '' : 's') . ' on each flight to continue.' ?>
      </div>
      <button type="submit" class="btn btn-primary btn-lg" data-continue <?= $allSeatsChosen ? '' : 'disabled' ?>>Hold seats &amp; continue →</button>
    </div>
  </div>

  <aside class="checkout-aside" aria-label="Price summary">
    <div class="summary-card">
      <div class="sum-head">
        <h3>Price summary</h3>
        <span class="hold-timer" data-hold-timer title="Time remaining to complete your booking while seats are held">⏱ <?= e($timerText) ?></span>
      </div>
      <div class="sum-body">
        <?php foreach ($legs as $i => $_fid): $f = $flights[$i] ?? null; if (!$f) { continue; } ?>
          <div class="leg-mini">
            <span class="dir"><?= e($f['origin_iata']) ?> → <?= e($f['destination_iata']) ?></span>
            <span class="det grow"><?= e((string) $f['flight_no']) ?> · <?= e(format_date($f['departure_at'], 'd M')) ?> · <?= e(format_time($f['departure_at'])) ?></span>
          </div>
        <?php endforeach; ?>
        <ul class="price-lines mt-2">
          <li><span>Tickets · <?= (int) $paxCount ?> traveller<?= $paxCount === 1 ? '' : 's' ?> <span class="muted small">(<?= e((string) $currentFamily['code']) ?>)</span></span><span data-sum="fare"><?= e(format_cents((int) $quote['fare_total_cents'])) ?></span></li>
          <li><span>Taxes, fees &amp; carrier charges</span><span data-sum="taxes"><?= e(format_cents((int) $quote['taxes_total_cents'])) ?></span></li>
          <li><span>Seats</span><span data-sum="seats"><?= e(format_cents((int) $quote['seats_total_cents'])) ?></span></li>
          <li><span>Extras</span><span data-sum="ancillaries"><?= e(format_cents((int) $quote['ancillaries_total_cents'])) ?></span></li>
          <li class="is-discount" data-sum-row="discount" style="<?= (int) $quote['discount_total_cents'] > 0 ? '' : 'display:none;' ?>"><span>Promotion discount</span><span data-sum="discount">−<?= e(format_cents((int) $quote['discount_total_cents'])) ?></span></li>
          <li class="total"><span>Total</span><span data-sum="total"><?= e(format_cents((int) $quote['grand_total_cents'])) ?></span></li>
        </ul>
        <p class="price-note mb-0">Prices in <?= e(current_currency()) ?>, converted from USD at today’s rate. The total is confirmed on the next steps.</p>
      </div>
      <div class="sum-foot">
        <div class="hold-note" style="margin-top:0;">
          <span aria-hidden="true">🔒</span>
          <span>Seats are held for <strong><?= (int) setting('hold_minutes', 15) ?> minutes</strong>. If the timer runs out they are released and you can pick again.</span>
        </div>
        <div class="hold-note">
          <span aria-hidden="true">🛡</span>
          <span>No card details are stored. Payment is confirmed on the final step.</span>
        </div>
      </div>
    </div>
    <div class="card card-pad small">
      <strong style="color:var(--navy);">Included with <?= e((string) $currentFamily['name']) ?></strong>
      <p class="muted mb-0 mt-1"><?= e((string) $currentFamily['description']) ?></p>
    </div>
  </aside>
</form>

<div class="modal-backdrop" id="hold-modal" role="dialog" aria-modal="true" aria-labelledby="hold-modal-title">
  <div class="modal">
    <div class="modal-ico" aria-hidden="true">⏱</div>
    <h2 id="hold-modal-title">Your seat hold has expired</h2>
    <p>The seats you selected have been released back to the flight. Your fare family, seats and extras were cleared so nobody else’s booking is affected — pick your seats again to continue.</p>
    <div class="flex center flex-wrap mt-2">
      <a class="btn btn-primary" href="<?= e(url('/booking/options', ['fresh' => 1])) ?>">Choose seats again</a>
      <a class="btn btn-ghost" href="<?= e(url('/flights/search', $backParams)) ?>">Back to results</a>
    </div>
  </div>
</div>

<script src="<?= e(asset('js/booking.js')) ?>"></script>
