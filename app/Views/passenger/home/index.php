<?php
/**
 * Home page: hero + instant search widget, value props, popular destinations, fare families.
 *
 * @var array $airports
 * @var array $destinations
 * @var array $families
 * @var array $defaults
 */
$today = gmdate('Y-m-d');
$dep = max($today, (string) ($defaults['depart_date'] ?? gmdate('Y-m-d', strtotime('+1 day'))));
$retDefault = (string) ($defaults['return_date'] ?? gmdate('Y-m-d', strtotime('+5 days')));
if ($retDefault < $dep) { $retDefault = gmdate('Y-m-d', strtotime($dep . ' +4 days')); }
$formValues = [
    'trip_type'   => (string) ($defaults['trip_type'] ?? 'roundtrip'),
    'cabin'       => (string) ($defaults['cabin'] ?? 'economy'),
    'adults'      => max(1, (int) ($defaults['adults'] ?? 1)),
    'children'    => max(0, (int) ($defaults['children'] ?? 0)),
    'infants'     => max(0, (int) ($defaults['infants'] ?? 0)),
    'origin'      => (string) ($defaults['origin'] ?? ''),
    'destination' => (string) ($defaults['destination'] ?? ''),
    'depart_date' => $dep,
    'return_date' => $retDefault,
];
$maxPax = (int) setting('max_passengers', 9);
$sampleDates = [
    'depart' => gmdate('Y-m-d', strtotime('+2 days')),
    'return' => gmdate('Y-m-d', strtotime('+8 days')),
];
$destinationImages = [
    'LHR' => 'img/destinations/london.jpg',
    'AMS' => 'img/destinations/amsterdam.jpg',
    'FRA' => 'img/destinations/frankfurt.jpg',
    'SFO' => 'img/california.jpg',
    'LAX' => 'img/la.jpg',
    'JFK' => 'img/dest-new-york.jpg',
    'CDG' => 'img/dest-paris.jpg',
    'DXB' => 'img/dest-dubai.jpg',
    'LOS' => 'img/dest-lagos.jpg',
    'NRT' => 'img/destinations/tokyo.jpg',
    'SIN' => 'img/destinations/singapore.jpg',
    'IST' => 'img/destinations/istanbul.jpg',
    'YYZ' => 'img/destinations/toronto.jpg',
    'MIA' => 'img/destinations/miami.jpg',
    'MAD' => 'img/destinations/madrid.jpg',
    'ORD' => 'img/destinations/chicago.jpg',
    'KIN' => 'img/hero.jpg',
    'CAI' => 'img/destinations/cairo.jpg',
    'JNB' => 'img/africa.jpg',
];
$fallbackDestinationImages = array_values($destinationImages);
?>
<section class="hero">
  <div class="container">
    <div class="hero-eyebrow">Global booking platform</div>
    <h1>Fly further with <em>Orbital Airlines</em></h1>
    <p class="lead">Search real-time fares to 16 cities across six continents, pick your seat on a live cabin map and get your e-ticket in seconds.</p>
    <div class="hero-stats">
      <div class="hero-stat"><strong>16</strong><span>global destinations</span></div>
      <div class="hero-stat"><strong>5</strong><span>fare families</span></div>
      <div class="hero-stat"><strong>24/7</strong><span>online check-in &amp; changes</span></div>
    </div>
  </div>
</section>

<section class="hero-search" aria-label="Flight search">
  <div class="container">
    <?php partial('passenger/flights/_search_form', [
        'airports'   => $airports,
        'formValues' => $formValues,
        'today'      => $today,
        'maxPax'     => $maxPax,
        'formId'     => 'home',
    ]); ?>
    <div class="trust-row">
      <span>✓ No hidden fees — taxes &amp; carrier charges shown upfront</span>
      <span>✓ Seats held for <?= (int) setting('hold_minutes', 15) ?> minutes while you check out</span>
      <span>✓ Free 24-hour cancellation on bookings made in the US</span>
      <span>✓ Display currency switches automatically to your region</span>
    </div>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="flex between items-end flex-wrap mb-3">
      <div>
        <div class="uppercase muted">Why book direct</div>
        <h2 class="mb-0">Everything you need for a smooth journey</h2>
      </div>
      <a class="btn btn-outline" href="<?= e(url('/flight-status')) ?>">Check flight status</a>
    </div>
    <div class="feature-grid">
      <article class="feature">
        <div class="ico" aria-hidden="true">⌕</div>
        <h3>Transparent live fares</h3>
        <p>Compare every cabin and fare family with taxes, seat fees and extras calculated instantly as you choose.</p>
      </article>
      <article class="feature">
        <div class="ico" aria-hidden="true">▭</div>
        <h3>Choose your seat on a live map</h3>
        <p>Pick extra-legroom, exit-row or standard seats on a real cabin map. Selected seats are held for 15 minutes.</p>
      </article>
      <article class="feature">
        <div class="ico" aria-hidden="true">✎</div>
        <h3>Manage your booking online</h3>
        <p>Retrieve your trip with your PNR and last name to change flights, cancel with an instant refund quote, or check in.</p>
      </article>
      <article class="feature">
        <div class="ico" aria-hidden="true">▦</div>
        <h3>Mobile boarding passes</h3>
        <p>Check in from 48 hours before departure, add your travel documents and get scannable boarding passes to print or save.</p>
      </article>
    </div>
  </div>
</section>

<section class="section" style="padding-top:.4rem;">
  <div class="container">
    <div class="dest-carousel" role="region" aria-roledescription="carousel" aria-labelledby="destinations-heading" data-destination-carousel>
      <div class="flex between items-end flex-wrap mb-3">
        <div>
          <div class="uppercase muted">Where to next?</div>
          <h2 class="mb-0" id="destinations-heading">Popular destinations from our network</h2>
        </div>
        <div class="dest-carousel-controls" aria-label="Destination carousel controls">
          <button class="dest-carousel-btn" type="button" data-destination-prev aria-label="Previous destinations" aria-controls="destinations-track" hidden>←</button>
          <button class="dest-carousel-btn" type="button" data-destination-next aria-label="Next destinations" aria-controls="destinations-track" hidden>→</button>
        </div>
      </div>
      <div class="dest-carousel-viewport" id="destinations-track" tabindex="0" aria-label="Popular destinations">
        <div class="dest-carousel-track" role="list">
      <?php foreach ($destinations as $index => $d):
          $link = url('/flights/search', [
              'trip_type' => 'oneway', 'cabin' => 'economy', 'origin' => $d['origin_iata'], 'destination' => $d['iata'],
              'depart_date' => $sampleDates['depart'],
              'adults' => 1, 'children' => 0, 'infants' => 0,
          ]);
          $iata = strtoupper((string) $d['iata']);
          $image = $destinationImages[$iata] ?? $fallbackDestinationImages[$index % count($fallbackDestinationImages)];
      ?>
        <a class="dest-slide dest-card" role="listitem" href="<?= e($link) ?>">
          <img src="<?= e(asset($image)) ?>" alt="" loading="lazy" decoding="async">
          <span class="badge badge-gold" style="align-self:flex-start;"><?= e(strtoupper((string) $d['iata'])) ?></span>
          <h3><?= e((string) $d['city']) ?>, <?= e((string) $d['country']) ?></h3>
          <div class="from">from <?= price_cents((int) round(((float) $d['from_fare']) * 100)) ?> <span class="tiny" style="color:#dbe7f7;font-weight:600;">· <?= e((string) $d['route_count']) ?> network route<?= (int) $d['route_count'] === 1 ? '' : 's' ?></span></div>
        </a>
      <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section" style="padding-top:.4rem;">
  <div class="container">
    <div class="uppercase muted">Fly your way</div>
    <h2>Fare families for every kind of trip</h2>
    <div class="fare-strip">
      <?php foreach ($families as $fam): ?>
        <article class="fare-tile">
          <span class="code"><?= e((string) $fam['code']) ?> · <?= e(cabin_label((string) $fam['cabin_class'])) ?></span>
          <h3><?= e((string) $fam['name']) ?></h3>
          <p><?= e((string) $fam['description']) ?></p>
          <span class="tiny muted">
            <?= (int) $fam['hand_baggage_kg'] ?> kg hand baggage
            <?php if ((int) $fam['checked_baggage_pieces'] > 0): ?>· <?= (int) $fam['checked_baggage_pieces'] ?> × <?= (int) $fam['checked_baggage_kg'] ?> kg checked<?php else: ?>· hand baggage only<?php endif; ?>
          </span>
          <div class="flex between items-center mt-1">
            <span class="mult"><?= e(rtrim(rtrim(number_format((float) $fam['price_multiplier'], 2), '0'), '.')) ?>× base fare</span>
            <span class="badge <?= (int) $fam['refundable'] ? 'badge-green' : 'badge-slate' ?>"><?= (int) $fam['refundable'] ? 'Refundable' : 'Non-refundable' ?></span>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section" style="padding-top:.4rem;">
  <div class="container">
    <div class="card card-accent card-pad flex between items-center flex-wrap gap-lg">
      <div style="max-width:620px;">
        <div class="uppercase muted">Already booked?</div>
        <h2 class="mb-1">Manage your trip in one place</h2>
        <p class="mb-0 muted">View your itinerary, change a flight, cancel with an instant refund estimate, check in online and download your boarding passes. All you need is your 6-character booking reference and last name.</p>
      </div>
      <div class="flex flex-wrap">
        <a class="btn btn-navy btn-lg" href="<?= e(url('/manage')) ?>">Manage my booking</a>
        <a class="btn btn-outline btn-lg" href="<?= e(url('/flight-status')) ?>">Flight status</a>
      </div>
    </div>
  </div>
</section>

<script src="<?= e(asset('js/search.js')) ?>"></script>
