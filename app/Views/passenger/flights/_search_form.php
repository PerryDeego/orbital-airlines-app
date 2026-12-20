<?php
/**
 * Flight search widget (shared by the home page hero and the results page "modify search").
 *
 * @var array $airports
 * @var array $formValues  trip_type, cabin, adults, children, infants, origin, destination, depart_date, return_date, legs[]
 * @var string $today
 * @var int $maxPax
 * @var string|null $formId
 */
$fv = $formValues;
$tripType = $fv['trip_type'] ?? 'roundtrip';
$legs = $fv['legs'] ?? [];
if (count($legs) < 2) {
    $legs = array_pad($legs, 2, ['origin' => '', 'destination' => '', 'date' => '']);
}
$uid = $formId ?? ('sf' . substr(md5(json_encode($fv)), 0, 5));
$cabinOptions = ['economy' => 'Economy', 'premium' => 'Premium Economy', 'business' => 'Business', 'first' => 'First'];
$selectedCabin = $fv['cabin'] ?? 'economy';
$adults = max(1, (int) ($fv['adults'] ?? 1));
$children = max(0, (int) ($fv['children'] ?? 0));
$infants = max(0, (int) ($fv['infants'] ?? 0));
$paxSummary = $adults . ($adults === 1 ? ' adult' : ' adults');
if ($children > 0) { $paxSummary .= ', ' . $children . ($children === 1 ? ' child' : ' children'); }
if ($infants > 0) { $paxSummary .= ', ' . $infants . ($infants === 1 ? ' infant' : ' infants'); }
$paxSummary .= ' · ' . ($cabinOptions[$selectedCabin] ?? 'Economy');
?>
<form class="search-card" method="get" action="<?= e(url('/flights/search')) ?>" data-search-form
      data-max-pax="<?= e((string) $maxPax) ?>" data-airport-url="<?= e(url('/api/airports')) ?>" data-today="<?= e($today) ?>"
      role="search" aria-label="Search flights" id="<?= e($uid) ?>-form">

  <div class="trip-tabs" role="radiogroup" aria-label="Trip type">
    <label><input type="radio" name="trip_type" value="roundtrip" <?= $tripType === 'roundtrip' ? 'checked' : '' ?>><span>Round trip</span></label>
    <label><input type="radio" name="trip_type" value="oneway" <?= $tripType === 'oneway' ? 'checked' : '' ?>><span>One way</span></label>
    <label><input type="radio" name="trip_type" value="multicity" <?= $tripType === 'multicity' ? 'checked' : '' ?>><span>Multi-city</span></label>
  </div>

  <!-- Round trip / one way -->
  <div data-trip-section="single" class="search-row" style="grid-template-columns: minmax(0, 2.3fr) minmax(0, 1fr) minmax(0, 1fr);">
    <div class="airport-pair">
      <div class="field field-airport">
        <label for="<?= e($uid) ?>-origin">From</label>
        <input type="text" id="<?= e($uid) ?>-origin" name="origin" class="js-airport" value="<?= e((string) ($fv['origin'] ?? '')) ?>"
               placeholder="City or airport" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false"
               aria-controls="<?= e($uid) ?>-origin-list" aria-label="Departure airport or city">
        <ul class="autocomplete-list hidden" id="<?= e($uid) ?>-origin-list" role="listbox" aria-label="Departure airport suggestions"></ul>
      </div>
      <div class="field field-airport">
        <label for="<?= e($uid) ?>-destination">To</label>
        <input type="text" id="<?= e($uid) ?>-destination" name="destination" class="js-airport" value="<?= e((string) ($fv['destination'] ?? '')) ?>"
               placeholder="City or airport" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false"
               aria-controls="<?= e($uid) ?>-destination-list" aria-label="Arrival airport or city">
        <ul class="autocomplete-list hidden" id="<?= e($uid) ?>-destination-list" role="listbox" aria-label="Arrival airport suggestions"></ul>
      </div>
      <button type="button" class="swap-btn" data-swap aria-label="Swap origin and destination" title="Swap origin and destination">⇄</button>
    </div>
    <div class="field">
      <label for="<?= e($uid) ?>-depart">Depart</label>
      <input type="date" id="<?= e($uid) ?>-depart" name="depart_date" data-depart-date value="<?= e((string) ($fv['depart_date'] ?? '')) ?>" min="<?= e($today) ?>" aria-label="Departure date">
    </div>
    <div class="field" data-return-field>
      <label for="<?= e($uid) ?>-return">Return</label>
      <input type="date" id="<?= e($uid) ?>-return" name="return_date" value="<?= e((string) ($fv['return_date'] ?? '')) ?>" min="<?= e($today) ?>" aria-label="Return date">
    </div>
  </div>

  <!-- Multi-city -->
  <div data-trip-section="multi" class="hidden">
    <div data-mcity-legs>
      <?php foreach ($legs as $i => $leg): ?>
        <div class="mcity-leg">
          <div class="mcity-leg-head">
            <span class="mcity-leg-title">Flight <?= $i + 1 ?></span>
            <button type="button" class="btn btn-sm btn-ghost" data-remove-leg aria-label="Remove flight <?= $i + 1 ?>">✕ Remove</button>
          </div>
          <div class="search-row search-row-multi">
            <div class="field field-airport">
              <label for="<?= e($uid) ?>-leg-origin-<?= $i ?>">From</label>
              <input type="text" id="<?= e($uid) ?>-leg-origin-<?= $i ?>" name="leg_origin[<?= $i ?>]" class="js-airport" data-leg-field="origin"
                     value="<?= e((string) ($leg['origin'] ?? '')) ?>" placeholder="City or airport" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false"
                     aria-label="Flight <?= $i + 1 ?> departure airport">
              <ul class="autocomplete-list hidden" role="listbox" aria-label="Departure airport suggestions"></ul>
            </div>
            <div class="field field-airport">
              <label for="<?= e($uid) ?>-leg-destination-<?= $i ?>">To</label>
              <input type="text" id="<?= e($uid) ?>-leg-destination-<?= $i ?>" name="leg_destination[<?= $i ?>]" class="js-airport" data-leg-field="destination"
                     value="<?= e((string) ($leg['destination'] ?? '')) ?>" placeholder="City or airport" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false"
                     aria-label="Flight <?= $i + 1 ?> arrival airport">
              <ul class="autocomplete-list hidden" role="listbox" aria-label="Arrival airport suggestions"></ul>
            </div>
            <div class="field">
              <label for="<?= e($uid) ?>-leg-date-<?= $i ?>">Date</label>
              <input type="date" id="<?= e($uid) ?>-leg-date-<?= $i ?>" name="leg_date[<?= $i ?>]" data-leg-field="date" value="<?= e((string) ($leg['date'] ?? '')) ?>" min="<?= e($today) ?>" aria-label="Flight <?= $i + 1 ?> date">
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <button type="button" class="btn btn-sm btn-outline" data-add-leg>＋ Add another flight</button>
  </div>

  <!-- Passengers, cabin & submit -->
  <div class="search-foot">
    <div class="pax-widget" data-pax-widget style="min-width: min(260px, 100%);">
      <button type="button" class="pax-toggle" data-pax-toggle aria-expanded="false" aria-controls="<?= e($uid) ?>-pax-panel">
        <span data-pax-summary><?= e($paxSummary) ?></span>
        <span aria-hidden="true">▾</span>
      </button>
      <input type="hidden" name="adults" value="<?= $adults ?>" data-pax-input="adults">
      <input type="hidden" name="children" value="<?= $children ?>" data-pax-input="children">
      <input type="hidden" name="infants" value="<?= $infants ?>" data-pax-input="infants">
      <div class="pax-panel hidden" id="<?= e($uid) ?>-pax-panel" data-pax-panel>
        <div class="pax-row">
          <div><strong>Adults</strong><small>12+ years</small></div>
          <div class="stepper">
            <button type="button" data-pax-step="adults" data-delta="-1" aria-label="Fewer adults">−</button>
            <output data-pax-out="adults" aria-live="polite"><?= $adults ?></output>
            <button type="button" data-pax-step="adults" data-delta="1" aria-label="More adults">+</button>
          </div>
        </div>
        <div class="pax-row">
          <div><strong>Children</strong><small>2–11 years</small></div>
          <div class="stepper">
            <button type="button" data-pax-step="children" data-delta="-1" aria-label="Fewer children">−</button>
            <output data-pax-out="children" aria-live="polite"><?= $children ?></output>
            <button type="button" data-pax-step="children" data-delta="1" aria-label="More children">+</button>
          </div>
        </div>
        <div class="pax-row">
          <div><strong>Infants</strong><small>Under 2, on lap</small></div>
          <div class="stepper">
            <button type="button" data-pax-step="infants" data-delta="-1" aria-label="Fewer infants">−</button>
            <output data-pax-out="infants" aria-live="polite"><?= $infants ?></output>
            <button type="button" data-pax-step="infants" data-delta="1" aria-label="More infants">+</button>
          </div>
        </div>
        <div class="field mt-1 mb-0">
          <label for="<?= e($uid) ?>-cabin">Cabin class</label>
          <select id="<?= e($uid) ?>-cabin" name="cabin" data-cabin>
            <?php foreach ($cabinOptions as $code => $label): ?>
              <option value="<?= e($code) ?>" <?= $selectedCabin === $code ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="tiny muted mt-1" data-pax-total><?= $adults + $children + $infants ?> of <?= $maxPax ?> travellers</div>
      </div>
    </div>
    <button type="submit" class="btn btn-primary btn-lg btn-search">
      <span aria-hidden="true">⌕</span> Search flights
    </button>
  </div>

  <?php if (!empty($sort ?? null)): ?>
    <input type="hidden" name="sort" value="<?= e((string) $sort) ?>">
  <?php endif; ?>

  <template id="mcity-leg-template">
    <div class="mcity-leg">
      <div class="mcity-leg-head">
        <span class="mcity-leg-title">Flight</span>
        <button type="button" class="btn btn-sm btn-ghost" data-remove-leg aria-label="Remove flight">✕ Remove</button>
      </div>
      <div class="search-row search-row-multi">
        <div class="field field-airport">
          <label>From</label>
          <input type="text" class="js-airport" data-leg-field="origin" placeholder="City or airport" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-label="Departure airport">
          <ul class="autocomplete-list hidden" role="listbox" aria-label="Departure airport suggestions"></ul>
        </div>
        <div class="field field-airport">
          <label>To</label>
          <input type="text" class="js-airport" data-leg-field="destination" placeholder="City or airport" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-label="Arrival airport">
          <ul class="autocomplete-list hidden" role="listbox" aria-label="Arrival airport suggestions"></ul>
        </div>
        <div class="field">
          <label>Date</label>
          <input type="date" data-leg-field="date" min="<?= e($today) ?>" aria-label="Flight date">
        </div>
      </div>
    </div>
  </template>
</form>
