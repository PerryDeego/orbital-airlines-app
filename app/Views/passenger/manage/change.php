<?php
/**
 * Change flight: pick a replacement flight on the same route and pay any additional collection.
 *
 * @var array $booking
 * @var array $eligible
 * @var array $selected
 * @var array $alternatives
 * @var int   $paxCount
 * @var int   $changeFeeCents
 * @var array $errors  ['form' => string, 'payment' => string]
 * @var array $old     ['new_flight_id' => int]
 */
$pnr = (string) $booking['pnr'];
$oldFlightId = (int) ($old['new_flight_id'] ?? 0);
$formError = $errors['form'] ?? null;
$payError = $errors['payment'] ?? null;
$pax = $booking['passengers'];
$adults = 0; $children = 0; $infants = 0;
foreach ($pax as $p) {
    if ($p['passenger_type'] === 'adult') { $adults++; } elseif ($p['passenger_type'] === 'child') { $children++; } else { $infants++; }
}
$farePerAdult = (float) $selected['fare_per_adult'];
$fareDeltaPerAdult = 0; // computed in JS from data attributes
$cabin = (string) $selected['cabin_class'];
?>
<section class="page-head page-head-compact">
  <div class="container">
    <div class="flex between items-center flex-wrap gap-sm">
      <div>
        <div class="uppercase" style="color:var(--gold-300);">PNR <?= e($pnr) ?></div>
        <h1>Change flight</h1>
        <p>Move to an earlier or later flight on the same route. If your original flight was cancelled, the change fee is waived; you only pay if the new total is higher.</p>
      </div>
      <a class="btn btn-ghost btn-sm" style="color:#fff;" href="<?= e(url('/manage/' . $pnr)) ?>">← Back to my booking</a>
    </div>
  </div>
</section>

<section class="page-body">
  <div class="container">

    <?php if (count($eligible) > 1): ?>
      <div class="card card-pad mb-3">
        <div class="uppercase muted mb-1">Which flight would you like to change?</div>
        <div class="flex flex-wrap gap-sm">
          <?php foreach ($eligible as $sg): $isSel = (int) $sg['segment_id'] === (int) $selected['segment_id']; ?>
            <a class="btn btn-sm <?= $isSel ? 'btn-navy' : 'btn-outline' ?>" href="<?= e(url('/manage/' . $pnr . '/change', ['segment' => (int) $sg['segment_id']])) ?>">
              <?= e((string) $sg['origin_iata']) ?> → <?= e((string) $sg['destination_iata']) ?>
              · <?= e(format_date($sg['departure_at'], 'd M')) ?> <?= e(format_time($sg['departure_at'])) ?> UTC
              · <?= e((string) $sg['flight_no']) ?>
              <?= $isSel ? ' ✓' : '' ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="detail-grid" style="grid-template-columns: minmax(0, 1fr) 360px;align-items:start;">
      <div class="grid" style="gap:1.2rem;">
        <div class="card">
          <div class="card-head">
            <h2>Current flight</h2>
            <span class="badge badge-gold"><?= e((string) $selected['fare_name']) ?> · <?= e(cabin_label($cabin)) ?></span>
          </div>
          <div class="card-body">
            <div class="flex between items-center flex-wrap gap-sm">
              <div>
                <div class="flex items-center gap-sm flex-wrap">
                  <span class="badge badge-outline"><?= e((string) $selected['flight_no']) ?></span>
                  <strong style="color:var(--navy);"><?= e($selected['origin_city']) ?> (<?= e($selected['origin_iata']) ?>) → <?= e($selected['destination_city']) ?> (<?= e($selected['destination_iata']) ?>)</strong>
                </div>
                <div class="small muted mt-1">
                  Departs <?= e(format_date($selected['departure_at'], 'D d M Y')) ?> at <?= e(format_time($selected['departure_at'])) ?> UTC
                  · Arrives <?= e(format_time($selected['arrival_at'])) ?> UTC
                  · <?= e((string) $selected['aircraft_name']) ?>
                </div>
              </div>
              <div class="text-right">
                <div class="tiny uppercase muted">Change fee</div>
                <strong style="color:var(--navy);"><?= e(format_money($changeFeeCents / 100)) ?></strong>
                <div class="tiny muted"><?= $selected['flight_status'] === 'cancelled' ? 'Waived because this flight was cancelled' : e(format_money((float) $selected['change_fee'])) . ' × ' . (int) $paxCount . ' passenger' . ($paxCount === 1 ? '' : 's') ?></div>
              </div>
            </div>
          </div>
        </div>

        <?php if ($formError): ?>
          <div class="alert alert-error" role="alert">
            <span class="alert-icon" aria-hidden="true">!</span>
            <div class="grow"><?= e((string) $formError) ?></div>
          </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('/manage/' . $pnr . '/change')) ?>" id="change-form" novalidate data-change-form
              data-fee-cents="<?= (int) $changeFeeCents ?>"
              data-adults="<?= (int) $adults ?>" data-children="<?= (int) $children ?>" data-infants="<?= (int) $infants ?>"
              data-old-fare-cents="<?= (int) round($farePerAdult * 100) ?>"
              data-child-factor="<?= e((string) setting('child_fare_factor', 0.75)) ?>"
              data-infant-factor="<?= e((string) setting('infant_fare_factor', 0.10)) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="segment_id" value="<?= (int) $selected['segment_id'] ?>">

          <div class="card">
            <div class="card-head">
              <h2>Choose a new flight</h2>
              <span class="small muted"><?= count($alternatives) ?> option<?= count($alternatives) === 1 ? '' : 's' ?> · same route &amp; cabin</span>
            </div>
            <div class="card-body">
              <?php if (!$alternatives): ?>
                <div class="no-results">
                  <strong>No alternative flights are available online for this route.</strong>
                  <p class="small muted mb-0">We can only offer flights from 1 day before to 7 days after your original departure with enough seats in <?= e(cabin_label($cabin)) ?>. Please contact support if you need to travel on another date.</p>
                </div>
              <?php else: ?>
                <div class="flight-list" role="radiogroup" aria-label="Replacement flights">
                  <?php foreach ($alternatives as $alt):
                      $aid = (int) $alt['id'];
                      $adultCents = (int) $alt['adult_fare_cents'];
                      $checked = $aid === $oldFlightId;
                      $cheaper = $adultCents < (int) round($farePerAdult * 100);
                  ?>
                    <label class="flight-card" style="cursor:pointer;<?= $checked ? 'border-color:var(--navy);box-shadow:0 0 0 2px var(--navy) inset;' : '' ?>" data-alt-card>
                      <input type="radio" name="new_flight_id" value="<?= $aid ?>" <?= $checked ? 'checked' : '' ?> required
                             data-adult-cents="<?= $adultCents ?>" data-base-cents="<?= (int) round((float) $alt['base_fare'] * 100) ?>" data-flight-label="<?= e((string) $alt['flight_no'] . ' · ' . format_date($alt['departure_at'], 'D d M') . ' ' . format_time($alt['departure_at']) . ' UTC') ?>"
                             style="position:absolute;opacity:0;pointer-events:none;" class="sr-only">
                      <div class="flight-times">
                        <div>
                          <div class="dtime" style="font-size:1.25rem;font-weight:800;color:var(--navy);"><?= e(format_time($alt['departure_at'])) ?></div>
                          <div class="small muted"><?= e((string) $alt['origin_iata']) ?> · <?= e(format_date($alt['departure_at'], 'D d M')) ?></div>
                        </div>
                        <div class="text-center small muted" style="min-width:70px;">
                          <div><?= e(format_duration((int) $alt['duration_minutes'])) ?></div>
                          <div aria-hidden="true">──────✈</div>
                          <div class="tiny"><?= e((string) $alt['flight_no']) ?></div>
                        </div>
                        <div>
                          <div class="dtime" style="font-size:1.25rem;font-weight:800;color:var(--navy);"><?= e(format_time($alt['arrival_at'])) ?></div>
                          <div class="small muted"><?= e((string) $alt['destination_iata']) ?> · <?= e(format_date($alt['arrival_at'], 'D d M')) ?></div>
                        </div>
                      </div>
                      <div class="flight-info">
                        <span class="badge badge-slate"><?= e((string) $alt['aircraft_name']) ?></span>
                        <span class="badge <?= (int) $alt['seats_left'] <= 5 ? 'badge-amber' : 'badge-green' ?>"><?= (int) $alt['seats_left'] ?> seat<?= (int) $alt['seats_left'] === 1 ? '' : 's' ?> left</span>
                        <?php if ($alt['gate']): ?><span class="badge badge-outline">Gate <?= e((string) $alt['gate']) ?></span><?php endif; ?>
                        <span class="small muted"><?= e((string) $alt['fare_name'] ?? '') ?></span>
                      </div>
                      <div class="flight-price">
                        <div class="tiny muted">Fare from</div>
                        <div class="price" style="font-size:1.15rem;font-weight:850;color:var(--navy);"><?= e(format_money($adultCents / 100)) ?></div>
                        <div class="tiny muted">per adult</div>
                        <?php if ($cheaper): ?><span class="badge badge-green" style="margin-top:.25rem;">Lower fare</span><?php endif; ?>
                      </div>
                    </label>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>
          </div>

          <?php if ($alternatives): ?>
            <div class="card mt-2">
              <div class="card-head">
                <h2>Payment for any additional amount</h2>
                <span class="badge badge-green">🔒 Secure</span>
              </div>
              <div class="card-body">
                <?php if ($payError): ?>
                  <div class="alert alert-error mb-2" role="alert">
                    <span class="alert-icon" aria-hidden="true">!</span>
                    <div class="grow"><strong>Payment could not be completed.</strong> <?= e((string) $payError) ?></div>
                  </div>
                <?php endif; ?>
                <div class="alert alert-info mb-2" role="status" data-change-quote style="display:block;">
                  <div class="flex between items-center flex-wrap gap-sm">
                    <div>
                      <strong>Estimated additional collection</strong>
                      <div class="small">Change fee <?= e(format_money($changeFeeCents / 100)) ?> + any fare, tax and seat difference. If the new flight is cheaper, no refund is due and you pay nothing.</div>
                    </div>
                    <div class="text-right">
                      <div class="tiny uppercase">Due now (estimate)</div>
                      <div style="font-size:1.45rem;font-weight:850;color:var(--navy);" data-change-due><?= e(format_money($changeFeeCents / 100)) ?></div>
                    </div>
                  </div>
                </div>
                <p class="small muted">We collect payment details now and only charge you if the final server-calculated amount is greater than zero. Card details are never stored — only the brand, last 4 digits and reference.</p>

                <div class="pay-methods" role="radiogroup" aria-label="Payment method for additional collection">
                  <label class="pay-method">
                    <input type="radio" name="method" value="card" checked data-change-method>
                    <span class="pm-ico" aria-hidden="true">💳</span>
                    <span class="pm-text"><strong>Credit or debit card</strong><small>Visa, Mastercard, American Express, Discover</small></span>
                  </label>
                  <label class="pay-method">
                    <input type="radio" name="method" value="wallet" data-change-method>
                    <span class="pm-ico" aria-hidden="true">📱</span>
                    <span class="pm-text"><strong>Digital wallet</strong><small>OrbitalPay, PayPal, Apple Pay or Google Pay</small></span>
                  </label>
                </div>

                <div class="pay-panel" data-change-panel="card">
                  <div class="form-grid">
                    <div class="field span-2">
                      <label for="ch-card-name">Name on card</label>
                      <input type="text" id="ch-card-name" name="card_name" maxlength="80" autocomplete="cc-name" placeholder="As printed on the card">
                    </div>
                    <div class="field span-2">
                      <label for="ch-card-number">Card number</label>
                      <input type="text" id="ch-card-number" name="card_number" maxlength="23" inputmode="numeric" autocomplete="cc-number" placeholder="4242 4242 4242 4242" data-card-number>
                    </div>
                    <div class="field">
                      <label for="ch-card-expiry">Expiry (MM/YY)</label>
                      <input type="text" id="ch-card-expiry" name="card_expiry" maxlength="5" inputmode="numeric" autocomplete="cc-exp" placeholder="12/28" data-card-expiry>
                    </div>
                    <div class="field">
                      <label for="ch-card-cvv">Security code</label>
                      <input type="text" id="ch-card-cvv" name="card_cvv" maxlength="4" inputmode="numeric" autocomplete="cc-csc" placeholder="123" data-card-cvv>
                    </div>
                  </div>
                  <div class="test-cards">
                    <button type="button" data-fill-card="4242 4242 4242 4242|12/28|123|Alex Traveller">Test card: success 4242…</button>
                    <button type="button" data-fill-card="4000 0000 0000 0002|12/28|123|Alex Traveller">Test card: declined</button>
                  </div>
                </div>

                <div class="pay-panel hidden" data-change-panel="wallet">
                  <div class="field mb-0">
                    <label for="ch-wallet">Choose a wallet</label>
                    <select id="ch-wallet" name="wallet">
                      <option value="orbitalpay">OrbitalPay</option>
                      <option value="paypal">PayPal</option>
                      <option value="applepay">Apple Pay</option>
                      <option value="googlepay">Google Pay</option>
                    </select>
                  </div>
                </div>
              </div>
              <div class="card-foot flex between items-center flex-wrap gap-sm">
                <span class="small muted">You will receive an updated itinerary by email once the change is confirmed.</span>
                <button type="submit" class="btn btn-primary btn-lg">Confirm change</button>
              </div>
            </div>
          <?php endif; ?>
        </form>
      </div>

      <!-- Aside -->
      <aside class="grid" style="gap:1rem;" aria-label="Change summary">
        <div class="summary-card">
          <div class="sum-head">
            <h3>Change summary</h3>
            <span class="badge badge-gold"><?= e($pnr) ?></span>
          </div>
          <div class="sum-body">
            <ul class="price-lines">
              <li><span>Cabin</span><span><?= e(cabin_label($cabin)) ?></span></li>
              <li><span>Passengers</span><span><?= (int) $paxCount ?></span></li>
              <li><span>Change fee (<?= e(format_money((float) $selected['change_fee'])) ?> × <?= (int) $paxCount ?>)</span><span><?= e(format_money($changeFeeCents / 100)) ?></span></li>
              <li data-change-newfare-row><span>New flight fare difference</span><span data-change-farediff>—</span></li>
              <li class="total"><span>Estimated due now</span><span data-change-due><?= e(format_money($changeFeeCents / 100)) ?></span></li>
            </ul>
            <p class="price-note mb-0">Estimate excludes any tax or seat-price difference, which are calculated when you confirm. Final amount charged is never more than the actual difference + fee and is shown in your updated receipt.</p>
          </div>
        </div>
        <div class="card card-pad small">
          <div class="uppercase muted mb-1">Good to know</div>
          <ul style="margin:0;padding-left:1.1rem;" class="muted">
            <li>Your seats are carried over where available; otherwise we assign the closest free seat in the same cabin.</li>
            <li>Connections are protected — replacements must fit between your other flights.</li>
            <li>Checked-in bookings must be changed through support.</li>
            <li>Promo discounts already applied stay on the booking.</li>
          </ul>
        </div>
      </aside>
    </div>
  </div>
</section>

<script>
(function () {
  var form = document.querySelector('[data-change-form]');
  if (!form) return;
  var fee = parseInt(form.getAttribute('data-fee-cents'), 10) || 0;
  var adults = parseInt(form.getAttribute('data-adults'), 10) || 0;
  var children = parseInt(form.getAttribute('data-children'), 10) || 0;
  var infants = parseInt(form.getAttribute('data-infants'), 10) || 0;
  var oldFare = parseInt(form.getAttribute('data-old-fare-cents'), 10) || 0;
  var childF = parseFloat(form.getAttribute('data-child-factor')) || 0.75;
  var infantF = parseFloat(form.getAttribute('data-infant-factor')) || 0.1;
  var currency = (document.querySelector('meta[name="currency"]') || {}).content || 'USD';
  var symbols = { USD: '$', EUR: '€', GBP: '£', NGN: '₦', JMD: 'J$', CAD: 'C$', AED: 'AED ', JPY: '¥' };
  var rates = { USD: 1, EUR: 0.92, GBP: 0.79, NGN: 1600, JMD: 156, CAD: 1.36, AED: 3.67, JPY: 150 };
  function money(cents) {
    var rate = rates[currency] || 1;
    var v = cents / 100 * rate;
    var dec = currency === 'JPY' ? 0 : 2;
    return (symbols[currency] || '$') + v.toLocaleString('en-US', { minimumFractionDigits: dec, maximumFractionDigits: dec });
  }
  function recalc() {
    var picked = form.querySelector('input[name="new_flight_id"]:checked');
    var due = fee;
    var fareDiff = null;
    if (picked) {
      var cents = parseInt(picked.getAttribute('data-adult-cents'), 10) || 0;
      var groupNew = Math.round(cents) * adults + Math.round(cents * childF) * children + Math.round(cents * infantF) * infants;
      var groupOld = oldFare * adults + Math.round(oldFare * childF) * children + Math.round(oldFare * infantF) * infants;
      fareDiff = groupNew - groupOld;
      due = Math.max(0, fee + fareDiff);
    }
    form.querySelectorAll('[data-change-due]').forEach(function (el) { el.textContent = money(due); });
    var fd = form.querySelector('[data-change-farediff]');
    if (fd) fd.textContent = fareDiff === null ? '—' : (fareDiff >= 0 ? '+' : '−') + money(Math.abs(fareDiff));
    form.querySelectorAll('[data-alt-card]').forEach(function (card) {
      var input = card.querySelector('input[type="radio"]');
      card.style.borderColor = input && input.checked ? 'var(--navy)' : '';
      card.style.boxShadow = input && input.checked ? '0 0 0 2px var(--navy) inset' : '';
    });
  }
  form.addEventListener('change', function (ev) {
    if (ev.target && ev.target.name === 'new_flight_id') recalc();
    if (ev.target && ev.target.hasAttribute && ev.target.hasAttribute('data-change-method')) {
      var val = ev.target.value;
      form.querySelectorAll('[data-change-panel]').forEach(function (p) {
        p.classList.toggle('hidden', p.getAttribute('data-change-panel') !== val);
      });
    }
  });
  form.querySelectorAll('[data-fill-card]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var parts = (btn.getAttribute('data-fill-card') || '').split('|');
      var map = { card_name: parts[3], card_number: parts[0], card_expiry: parts[1], card_cvv: parts[2] };
      Object.keys(map).forEach(function (name) {
        var el = form.querySelector('[name="' + name + '"]');
        if (el) el.value = map[name] || '';
      });
    });
  });
  recalc();
})();
</script>
