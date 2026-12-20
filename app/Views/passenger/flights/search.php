<?php
/**
 * Flight search results: fare calendar (±3 days), per-leg flight cards, sorting and selection.
 *
 * @var array $airports
 * @var array $raw
 * @var array $criteria
 * @var array $errors
 * @var array $results
 * @var array $dates
 * @var string $sort
 * @var bool $searching
 * @var bool $cached
 * @var int $flexDays
 * @var string $today
 * @var int $seatsNeeded
 */
$tripType = $criteria['trip_type'] ?? 'roundtrip';
$cabin = $criteria['cabin'] ?? 'economy';
$pax = $criteria['pax'] ?? ['adults' => 1, 'children' => 0, 'infants' => 0];
$legs = $criteria['legs'] ?? [];
$rawLegs = $raw['legs'] ?? [];
$paxCount = (int) $pax['adults'] + (int) $pax['children'] + (int) $pax['infants'];

$formValues = [
    'trip_type' => $raw['trip_type'] ?? 'roundtrip',
    'cabin'     => $raw['cabin'] ?? 'economy',
    'adults'    => $raw['adults'] ?? 1,
    'children'  => $raw['children'] ?? 0,
    'infants'   => $raw['infants'] ?? 0,
    'origin'    => $rawLegs[0]['origin'] ?? '',
    'destination' => $rawLegs[0]['destination'] ?? '',
    'depart_date' => $rawLegs[0]['date'] ?? '',
    'return_date' => $rawLegs[1]['date'] ?? '',
    'legs'      => $rawLegs,
];
$maxPax = (int) setting('max_passengers', 9);

$queryBase = [
    'trip_type' => $formValues['trip_type'], 'cabin' => $formValues['cabin'],
    'adults' => $formValues['adults'], 'children' => $formValues['children'], 'infants' => $formValues['infants'],
];
if ($tripType === 'multicity') {
    foreach ($legs as $i => $leg) {
        $queryBase['leg_origin'][$i] = $leg['origin_iata'];
        $queryBase['leg_destination'][$i] = $leg['destination_iata'];
        $queryBase['leg_date'][$i] = $leg['date'];
    }
} else {
    $queryBase['origin'] = $legs[0]['origin_iata'] ?? ($formValues['origin'] ?? '');
    $queryBase['destination'] = $legs[0]['destination_iata'] ?? ($formValues['destination'] ?? '');
    $queryBase['depart_date'] = $legs[0]['date'] ?? ($formValues['depart_date'] ?? '');
    if ($tripType === 'roundtrip' && isset($legs[1])) {
        $queryBase['return_date'] = $legs[1]['date'];
    }
}
$sortLabels = ['departure' => 'Departure', 'price' => 'Lowest price', 'duration' => 'Shortest', 'arrival' => 'Arrival'];
$legTitle = static function (array $leg, int $i) use ($tripType): string {
    $prefix = $tripType === 'multicity' ? 'Flight ' . ($i + 1) . ': ' : ($i === 0 ? 'Outbound: ' : 'Return: ');
    return $prefix . $leg['origin_city'] . ' (' . $leg['origin_iata'] . ') → ' . $leg['destination_city'] . ' (' . $leg['destination_iata'] . ')';
};
$statusBadge = static function (string $status): array {
    return [
        'scheduled' => ['badge-sky', 'Scheduled'], 'delayed' => ['badge-amber', 'Delayed'], 'boarding' => ['badge-green', 'Boarding'],
        'departed' => ['badge-sky', 'Departed'], 'arrived' => ['badge-slate', 'Arrived'], 'cancelled' => ['badge-red', 'Cancelled'],
    ][$status] ?? ['badge-slate', title_case($status)];
};
$cabinLabel = cabin_label($cabin);
?>
<section class="results-head">
  <div class="container">
    <div class="flex between items-start flex-wrap gap-sm">
      <div>
        <?php if ($searching && $legs): ?>
          <h1><?= e($legs[0]['origin_city']) ?> <span aria-hidden="true">→</span> <?= e($legs[0]['destination_city']) ?></h1>
          <div class="route-line">
            <?php foreach ($legs as $i => $leg): ?>
              <?php if ($i > 0): ?><span class="arrow" aria-hidden="true">·</span><?php endif; ?>
              <span><?= e($leg['origin_iata']) ?> <span class="arrow" aria-hidden="true">✈</span> <?= e($leg['destination_iata']) ?></span>
              <span class="small" style="font-weight:500;color:#cfdcef;"><?= e(format_date($leg['date'], 'D d M')) ?></span>
            <?php endforeach; ?>
          </div>
          <div class="results-meta">
            <span class="badge"><?= e($tripType === 'roundtrip' ? 'Round trip' : ($tripType === 'oneway' ? 'One way' : 'Multi-city')) ?></span>
            <span class="badge"><?= e($paxCount) ?> traveller<?= $paxCount === 1 ? '' : 's' ?> · <?= e($cabinLabel) ?></span>
            <span class="badge">Fares per adult in <?= e(current_currency()) ?></span>
            <?php if ($cached): ?><span class="badge">⚡ Cached results — live seat counts checked at booking</span><?php endif; ?>
          </div>
        <?php else: ?>
          <h1>Search flights</h1>
          <p style="color:#cfdcef;margin:0;">Tell us where you want to go and when — we’ll find the best fares across our network.</p>
        <?php endif; ?>
      </div>
      <?php if ($searching): ?>
        <a class="search-edit-link" href="#modify-search">✎ Modify search</a>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="container" style="padding-top:1.4rem;">
  <?php if ($searching): ?>
    <details class="card card-pad mb-2" id="modify-search">
      <summary class="strong" style="cursor:pointer;color:var(--navy);">Modify search</summary>
      <div class="mt-2">
        <?php partial('passenger/flights/_search_form', [
            'airports' => $airports, 'formValues' => $formValues, 'today' => $today, 'maxPax' => $maxPax,
            'formId' => 'results', 'sort' => $sort,
        ]); ?>
      </div>
    </details>
  <?php endif; ?>

  <?php if ($errors): ?>
    <div class="alert alert-error mb-2" role="alert">
      <span class="alert-icon" aria-hidden="true">!</span>
      <div class="grow">
        <strong>We couldn’t run that search.</strong>
        <ul class="mb-0 mt-1">
          <?php foreach ($errors as $message): ?><li><?= e((string) $message) ?></li><?php endforeach; ?>
        </ul>
      </div>
    </div>
    <?php if (!$searching): ?>
      <div class="card card-pad">
        <?php partial('passenger/flights/_search_form', [
            'airports' => $airports, 'formValues' => $formValues, 'today' => $today, 'maxPax' => $maxPax,
            'formId' => 'results2',
        ]); ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</section>

<?php if ($searching && $legs): ?>
<form method="post" action="<?= e(url('/booking/select')) ?>" id="results-form" data-results-form>
  <?= csrf_field() ?>
  <input type="hidden" name="trip_type" value="<?= e($tripType) ?>">
  <input type="hidden" name="cabin" value="<?= e($cabin) ?>">
  <input type="hidden" name="adults" value="<?= (int) $pax['adults'] ?>">
  <input type="hidden" name="children" value="<?= (int) $pax['children'] ?>">
  <input type="hidden" name="infants" value="<?= (int) $pax['infants'] ?>">
  <?php if ($tripType === 'multicity'): ?>
    <?php foreach ($rawLegs as $i => $rl): ?>
      <input type="hidden" name="leg_origin[<?= $i ?>]" value="<?= e((string) ($rl['origin'] ?? '')) ?>">
      <input type="hidden" name="leg_destination[<?= $i ?>]" value="<?= e((string) ($rl['destination'] ?? '')) ?>">
      <input type="hidden" name="leg_date[<?= $i ?>]" value="<?= e((string) ($rl['date'] ?? '')) ?>">
    <?php endforeach; ?>
  <?php else: ?>
    <input type="hidden" name="origin" value="<?= e((string) ($formValues['origin'] ?? '')) ?>">
    <input type="hidden" name="destination" value="<?= e((string) ($formValues['destination'] ?? '')) ?>">
    <input type="hidden" name="depart_date" value="<?= e((string) ($formValues['depart_date'] ?? '')) ?>">
    <input type="hidden" name="return_date" value="<?= e((string) ($formValues['return_date'] ?? '')) ?>">
  <?php endif; ?>
  <input type="hidden" name="sort" value="<?= e($sort) ?>">

  <div class="container results-layout">
    <div>
      <?php foreach ($legs as $i => $leg):
          $legResult = $results[$i] ?? ['flights' => [], 'cheapest_family' => null, 'cached' => false];
          $flights = $legResult['flights'];
          $cheapest = $legResult['cheapest_family'];
          $chips = $dates[$i] ?? [];
          $weekday = gmdate('D', strtotime($leg['date']));
          $fullDate = gmdate('l j F Y', strtotime($leg['date']));
      ?>
      <section class="leg-block" aria-labelledby="leg-heading-<?= $i ?>">
        <div class="leg-head">
          <div>
            <h2 id="leg-heading-<?= $i ?>"><?= e($legTitle($leg, $i)) ?></h2>
            <div class="leg-sub"><?= e($fullDate) ?> · <?= count($flights) ?> flight<?= count($flights) === 1 ? '' : 's' ?><?php if ($cheapest): ?> · cheapest fare <?= e((string) $cheapest['name']) ?><?php endif; ?></div>
          </div>
          <nav class="sort-tabs" aria-label="Sort flights for this leg">
            <?php foreach ($sortLabels as $key => $label): ?>
              <a href="<?= e(url('/flights/search', array_merge($queryBase, ['sort' => $key]))) ?>" class="<?= $sort === $key ? 'is-active' : '' ?>" <?= $sort === $key ? 'aria-current="true"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
          </nav>
        </div>

        <?php if ($chips): ?>
          <div class="flex-dates" role="group" aria-label="Flexible dates, <?= e((string) $flexDays) ?> days either side">
            <?php foreach ($chips as $chip):
                $chipDate = $chip['date'];
                $isCurrent = $chip['is_requested'];
                $linkParams = $queryBase;
                if ($tripType === 'multicity') {
                    $linkParams['leg_date'][$i] = $chipDate;
                } elseif ($i === 0) {
                    $linkParams['depart_date'] = $chipDate;
                    if ($tripType === 'roundtrip' && isset($linkParams['return_date']) && $linkParams['return_date'] < $chipDate) {
                        $linkParams['return_date'] = $chipDate;
                    }
                } else {
                    $linkParams['return_date'] = $chipDate;
                }
                $linkParams['sort'] = $sort;
                $chipClasses = 'date-chip';
                if ($isCurrent) { $chipClasses .= ' is-active'; }
                if (!empty($chip['is_past'])) { $chipClasses .= ' is-past'; }
                if ($chip['price_cents'] === null && empty($chip['is_past'])) { $chipClasses .= ' is-empty'; }
            ?>
              <?php if (!empty($chip['is_past'])): ?>
                <span class="<?= e($chipClasses) ?>" aria-disabled="true">
              <?php else: ?>
                <a class="<?= e($chipClasses) ?>" href="<?= e(url('/flights/search', $linkParams)) ?>" <?= $isCurrent ? 'aria-current="date"' : '' ?> aria-label="<?= e(gmdate('l j F', strtotime($chipDate))) ?><?= $chip['price_cents'] !== null ? ', from ' . e(format_cents((int) $chip['price_cents'])) : ', no flights' ?>">
              <?php endif; ?>
                  <span class="dow"><?= e($chip['day']) ?></span>
                  <span class="dnum"><?= e($chip['day_num']) ?> <?= e($chip['month']) ?></span>
                  <span class="price"><?= $chip['price_cents'] !== null ? e(format_cents((int) $chip['price_cents'])) : '—' ?></span>
              <?php if (!empty($chip['is_past'])): ?>
                </span>
              <?php else: ?>
                </a>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if (!$flights): ?>
          <div class="card no-results">
            <div class="big" aria-hidden="true">✈</div>
            <h3>No flights found for this leg</h3>
            <p class="muted mb-2">There are no scheduled flights from <?= e($leg['origin_iata']) ?> to <?= e($leg['destination_iata']) ?> in <?= e($cabinLabel) ?> on <?= e(format_date($leg['date'], 'd M Y')) ?>.</p>
            <p class="small muted mb-0">Try one of the flexible dates above, a different cabin, or search nearby airports or cities.</p>
          </div>
        <?php else: ?>
          <div class="flight-list" role="radiogroup" aria-label="Flights for <?= e($legTitle($leg, $i)) ?>">
            <?php foreach ($flights as $f):
                $ok = !empty($f['enough_seats']);
                $depTs = strtotime($f['departure_at']);
                $arrTs = strtotime($f['arrival_at']);
                $nextDay = gmdate('Y-m-d', $arrTs) > gmdate('Y-m-d', $depTs);
                $sb = $statusBadge((string) $f['status']);
                $seatsLeft = (int) $f['seats_left'];
                $seatBadge = $seatsLeft <= 5 ? 'badge-red' : ($seatsLeft <= 15 ? 'badge-amber' : 'badge-green');
                $extraDay = (int) floor(($arrTs - $depTs) / 86400);
            ?>
              <label class="flight-card<?= $ok ? '' : ' is-unavailable' ?>" data-flight-card>
                <input type="radio" name="flight_id[<?= $i ?>]" value="<?= (int) $f['id'] ?>" data-leg="<?= $i ?>"
                       data-flight-no="<?= e((string) $f['flight_no']) ?>" data-route="<?= e($f['origin_iata'] . ' → ' . $f['destination_iata']) ?>"
                       data-time="<?= e(format_time($f['departure_at'])) ?>"
                       <?= $ok ? '' : 'disabled' ?> aria-label="Select flight <?= e((string) $f['flight_no']) ?> departing <?= e(format_time($f['departure_at'])) ?>">
                <div class="flight-times">
                  <div class="t"><strong><?= e(format_time($f['departure_at'])) ?></strong><span><?= e($f['origin_iata']) ?></span></div>
                  <div class="path"><?= e(format_duration((int) $f['duration_minutes'])) ?><?php if ($extraDay > 0): ?> · +<?= $extraDay ?>d<?php endif; ?></div>
                  <div class="t"><strong><?= e(format_time($f['arrival_at'])) ?><?= $nextDay ? '<sup style="font-size:.6em;color:var(--gold-600)">+1</sup>' : '' ?></strong><span><?= e($f['destination_iata']) ?></span></div>
                </div>
                <div class="flight-info">
                  <div class="airports"><?= e($f['origin_city']) ?> → <?= e($f['destination_city']) ?></div>
                  <div class="meta">
                    <span class="badge badge-outline"><?= e((string) $f['flight_no']) ?></span>
                    <span class="badge badge-slate"><?= e((string) $f['aircraft_name']) ?></span>
                    <?php if ($f['status'] !== 'scheduled'): ?><span class="badge <?= e($sb[0]) ?>"><?= e($sb[1]) ?></span><?php endif; ?>
                    <?php if ($ok): ?>
                      <span class="badge <?= e($seatBadge) ?>"><?= $seatsLeft ?> seat<?= $seatsLeft === 1 ? '' : 's' ?> left</span>
                    <?php else: ?>
                      <span class="badge badge-red">Only <?= $seatsLeft ?> seat<?= $seatsLeft === 1 ? '' : 's' ?> left — needs <?= (int) $seatsNeeded ?></span>
                    <?php endif; ?>
                  </div>
                </div>
                <div class="flight-price">
                  <div>
                    <span class="amount"><?= price_cents((int) $f['fare_adult_cents']) ?></span>
                    <span class="per">per adult<?= $cheapest ? ', ' . e((string) $cheapest['name']) : '' ?> · taxes extra</span>
                  </div>
                  <span class="btn btn-sm <?= $ok ? 'btn-navy' : 'btn-outline' ?>" data-flight-cta><?= $ok ? 'Select' : 'Unavailable' ?></span>
                </div>
              </label>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
      <?php endforeach; ?>
    </div>

    <aside class="results-aside" aria-label="Search summary">
      <div class="card card-pad search-summary-card">
        <h3 class="mb-1" style="font-size:1rem;">Your search</h3>
        <?php foreach ($legs as $i => $leg): ?>
          <div class="row">
            <span class="muted"><?= $tripType === 'multicity' ? 'Flight ' . ($i + 1) : ($i === 0 ? 'Outbound' : 'Return') ?></span>
            <strong><?= e($leg['origin_iata']) ?> → <?= e($leg['destination_iata']) ?></strong>
          </div>
          <div class="row">
            <span class="muted">Date</span>
            <strong><?= e(format_date($leg['date'], 'D d M Y')) ?></strong>
          </div>
        <?php endforeach; ?>
        <div class="row"><span class="muted">Travellers</span><strong><?= (int) $pax['adults'] ?> adult<?= (int) $pax['adults'] === 1 ? '' : 's' ?><?= (int) $pax['children'] > 0 ? ', ' . (int) $pax['children'] . ' child' . ((int) $pax['children'] === 1 ? '' : 'ren') : '' ?><?= (int) $pax['infants'] > 0 ? ', ' . (int) $pax['infants'] . ' infant' . ((int) $pax['infants'] === 1 ? '' : 's') : '' ?></strong></div>
        <div class="row"><span class="muted">Cabin</span><strong><?= e($cabinLabel) ?></strong></div>
        <div class="row"><span class="muted">Seats needed</span><strong><?= (int) $seatsNeeded ?> per flight</strong></div>
      </div>
      <div class="card card-pad small">
        <h3 class="mb-1" style="font-size:1rem;">Fare note</h3>
        <p class="muted mb-1">Prices show the lowest fare family in <?= e($cabinLabel) ?>. You’ll choose your fare family, seats and extras on the next step.</p>
        <p class="muted mb-0">Taxes, fees and the fuel surcharge are calculated on the checkout page — nothing is hidden.</p>
      </div>
      <div class="card card-pad small">
        <h3 class="mb-1" style="font-size:1rem;">Need help?</h3>
        <p class="muted mb-2">Already booked? Retrieve your trip with your PNR and last name.</p>
        <a class="btn btn-outline btn-sm btn-block" href="<?= e(url('/manage')) ?>">Manage booking</a>
        <a class="btn btn-ghost btn-sm btn-block mt-1" href="<?= e(url('/flight-status')) ?>">Flight status</a>
      </div>
    </aside>
  </div>

  <div class="continue-bar">
    <div class="container inner">
      <div class="sel-summary" data-results-summary aria-live="polite">
        <strong>Select a flight<?= count($legs) > 1 ? ' for each leg' : '' ?></strong> to continue to seats &amp; extras.
      </div>
      <button type="submit" class="btn btn-primary btn-lg" data-results-continue disabled>Continue to seats &amp; extras →</button>
    </div>
  </div>
</form>

<script>
(function () {
  'use strict';
  var form = document.querySelector('[data-results-form]');
  if (!form) { return; }
  var legCount = <?= count($legs) ?>;
  var summary = form.querySelector('[data-results-summary]');
  var continueBtn = form.querySelector('[data-results-continue]');
  var cards = Array.prototype.slice.call(form.querySelectorAll('[data-flight-card]'));
  var radios = Array.prototype.slice.call(form.querySelectorAll('input[type="radio"][data-leg]'));

  function refresh() {
    var picked = {};
    radios.forEach(function (r) {
      if (r.checked) { picked[r.getAttribute('data-leg')] = { no: r.getAttribute('data-flight-no'), route: r.getAttribute('data-route'), time: r.getAttribute('data-time') }; }
    });
    cards.forEach(function (card) {
      var r = card.querySelector('input[type="radio"]');
      var on = !!(r && r.checked);
      card.classList.toggle('is-selected', on);
      var cta = card.querySelector('[data-flight-cta]');
      if (cta && !card.classList.contains('is-unavailable')) {
        cta.textContent = on ? 'Selected ✓' : 'Select';
        cta.classList.toggle('btn-primary', on);
        cta.classList.toggle('btn-navy', !on);
      }
    });
    var keys = Object.keys(picked);
    var complete = keys.length === legCount;
    var parts = [];
    for (var i = 0; i < legCount; i++) {
      if (picked[String(i)]) { parts.push('Flight ' + (i + 1) + ': ' + picked[String(i)].route + ' · ' + picked[String(i)].time); }
    }
    if (complete) {
      summary.innerHTML = '<strong>Selected:</strong> ' + parts.join(' &nbsp;·&nbsp; ');
    } else {
      summary.innerHTML = '<strong>' + (keys.length) + ' of ' + legCount + ' flight' + (legCount === 1 ? '' : 's') + ' selected.</strong> Choose the remaining flight' + (legCount - keys.length === 1 ? '' : 's') + ' to continue.';
    }
    continueBtn.disabled = !complete;
  }

  radios.forEach(function (r) { r.addEventListener('change', refresh); });
  refresh();
})();
</script>
<script src="<?= e(asset('js/search.js')) ?>"></script>
<?php elseif ($searching): ?>
  <div class="container" style="padding-bottom:3rem;">
    <div class="card no-results">
      <div class="big" aria-hidden="true">✈</div>
      <h3>No itinerary to show</h3>
      <p class="muted mb-0">Adjust your search above and try again.</p>
    </div>
  </div>
<?php endif; ?>
