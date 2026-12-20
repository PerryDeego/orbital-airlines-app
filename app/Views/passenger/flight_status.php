<?php
/**
 * Public flight status tracker (no sign-in required).
 *
 * @var string $q
 * @var string $date
 * @var array $flights
 * @var bool $searched
 */
$statusMap = [
    'scheduled' => ['badge-sky', 'Scheduled', 'On time'],
    'delayed'   => ['badge-amber', 'Delayed', 'Delayed'],
    'boarding'  => ['badge-green', 'Boarding', 'Boarding now'],
    'departed'  => ['badge-sky', 'Departed', 'In the air'],
    'arrived'   => ['badge-slate', 'Arrived', 'Landed'],
    'cancelled' => ['badge-red', 'Cancelled', 'Cancelled'],
];
$today = gmdate('Y-m-d');
?>
<section class="page-head page-head-compact">
  <div class="container">
    <div class="hero-eyebrow">Live operations</div>
    <h1>Flight status</h1>
    <p>Track any Orbital Airlines flight in real time — gate, terminal, delays and arrival updates. No sign-in needed.</p>
  </div>
</section>

<section class="page-body">
  <div class="container" style="max-width:1080px;">
    <div class="search-card mb-3" style="padding:1.1rem 1.2rem;">
      <form method="get" action="<?= e(url('/flight-status')) ?>" role="search">
        <div class="search-row" style="display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,1fr) auto;gap:.8rem;align-items:end;">
          <div class="field" style="margin:0;">
            <label for="fs-q">Flight number, route or city</label>
            <input type="text" id="fs-q" name="q" value="<?= e($q) ?>" placeholder="e.g. OA101, JFK, or JFK-LHR" maxlength="40" autocomplete="off">
          </div>
          <div class="field" style="margin:0;">
            <label for="fs-date">Departure date <span class="muted">(optional)</span></label>
            <input type="date" id="fs-date" name="date" value="<?= e($date) ?>" min="<?= e(gmdate('Y-m-d', strtotime($today . ' -1 day'))) ?>">
          </div>
          <button type="submit" class="btn btn-primary btn-lg">Check status</button>
        </div>
        <div class="small muted mt-1">
          Leave both fields empty to see all flights operating in the next 24 hours. Need help finding your flight number? Check your <a href="<?= e(url('/manage')) ?>">booking confirmation</a>.
        </div>
      </form>
    </div>

    <?php if (!$searched): ?>
      <div class="flex between items-center flex-wrap gap-sm mb-2">
        <h2 style="font-size:1.15rem;margin:0;">Departures in the next 24 hours</h2>
        <span class="badge badge-sky"><?= count($flights) ?> flight<?= count($flights) === 1 ? '' : 's' ?> · all times UTC</span>
      </div>
    <?php else: ?>
      <div class="flex between items-center flex-wrap gap-sm mb-2">
        <h2 style="font-size:1.15rem;margin:0;">
          <?= count($flights) ?> result<?= count($flights) === 1 ? '' : 's' ?>
          <?php if ($q !== ''): ?> for “<?= e($q) ?>”<?php endif; ?>
          <?php if ($date !== ''): ?> on <?= e(format_date($date, 'D d M Y')) ?><?php endif; ?>
        </h2>
        <div class="flex items-center gap-sm flex-wrap">
          <?php if ($q !== '' || $date !== ''): ?>
            <a class="btn btn-sm btn-ghost" href="<?= e(url('/flight-status')) ?>">Clear search</a>
          <?php endif; ?>
          <span class="badge badge-sky">All times UTC</span>
        </div>
      </div>
    <?php endif; ?>

    <div id="fs-results" aria-live="polite">
      <?php if (!$flights): ?>
        <div class="card no-results">
          <div class="big" aria-hidden="true">🛫</div>
          <h2 class="mb-1">No flights found</h2>
          <p class="muted" style="max-width:520px;margin:0 auto 1rem;">
            <?php if ($searched): ?>
              We couldn’t find any Orbital Airlines flights matching your search. Check the flight number (for example <strong>OA101</strong>), try the airport code such as <strong>JFK</strong> or <strong>LHR</strong>, or pick a departure date within our current schedule (<?= e(format_date(gmdate('Y-m-d'), 'd M')) ?> – <?= e(format_date(gmdate('Y-m-d', strtotime('+14 days')), 'd M Y')) ?>).
            <?php else: ?>
              There are no flights departing in the next 24 hours. Search by flight number, route or date above.
            <?php endif; ?>
          </p>
          <a class="btn btn-outline" href="<?= e(url('/')) ?>">Book a flight</a>
        </div>
      <?php else: ?>
        <div class="grid" style="gap:.8rem;">
          <?php foreach ($flights as $f):
              $st = (string) $f['status'];
              [$badgeClass, $badgeLabel, $aria] = $statusMap[$st] ?? ['badge-slate', title_case($st), title_case($st)];
              $delay = (int) $f['delay_minutes'];
              $isCancel = $st === 'cancelled';
              $arrDelayTs = !$isCancel && $delay > 0 ? strtotime($f['arrival_at'] . ' UTC') + $delay * 60 : null;
          ?>
            <article class="card" style="overflow:hidden;" aria-label="Flight <?= e((string) $f['flight_no']) ?> from <?= e((string) $f['origin_iata']) ?> to <?= e((string) $f['destination_iata']) ?>">
              <div class="card-body" style="padding:1rem 1.2rem;">
                <div class="flex between items-center flex-wrap gap-sm" style="margin-bottom:.7rem;">
                  <div class="flex items-center gap-sm flex-wrap">
                    <span class="badge badge-outline" style="font-size:.86rem;font-weight:800;"><?= e((string) $f['flight_no']) ?></span>
                    <span class="badge <?= e($isCancel ? 'badge-red' : $badgeClass) ?>"><span class="status-dot" aria-hidden="true"></span> <?= e($isCancel ? 'Cancelled' : $badgeLabel) ?></span>
                    <?php if ($delay > 0 && !$isCancel): ?>
                      <span class="badge badge-amber">Delayed by <?= $delay ?> min</span>
                    <?php endif; ?>
                    <?php if ($st === 'boarding'): ?>
                      <span class="badge badge-green"><?= e($aria) ?></span>
                    <?php endif; ?>
                  </div>
                  <span class="small muted"><?= e(format_date($f['departure_at'], 'D d M Y')) ?></span>
                </div>

                <div class="flex between items-center flex-wrap gap-sm">
                  <div class="flex items-center gap-sm" style="min-width:0;">
                    <div>
                      <div style="font-size:1.55rem;font-weight:850;color:var(--navy);line-height:1.05;<?= $isCancel ? 'text-decoration:line-through;opacity:.6;' : '' ?>"><?= e(format_time($f['departure_at'])) ?></div>
                      <div style="font-weight:800;color:var(--navy);"><?= e((string) $f['origin_iata']) ?></div>
                      <div class="tiny muted"><?= e((string) $f['origin_city']) ?></div>
                    </div>
                    <div class="text-center" style="padding:0 1rem;min-width:120px;">
                      <div class="tiny muted"><?= e(format_duration((int) $f['duration_minutes'])) ?></div>
                      <div aria-hidden="true" style="color:var(--sky);font-size:1.05rem;line-height:1;">────✈────</div>
                      <div class="tiny muted"><?= e((string) $f['aircraft_name']) ?></div>
                    </div>
                    <div>
                      <div style="font-size:1.55rem;font-weight:850;color:var(--navy);line-height:1.05;<?= $isCancel ? 'text-decoration:line-through;opacity:.6;' : '' ?>">
                        <?= e($arrDelayTs ? gmdate('H:i', $arrDelayTs) : format_time($f['arrival_at'])) ?>
                      </div>
                      <div style="font-weight:800;color:var(--navy);"><?= e((string) $f['destination_iata']) ?></div>
                      <div class="tiny muted"><?= e((string) $f['destination_city']) ?></div>
                      <?php if ($arrDelayTs): ?>
                        <div class="tiny muted" style="text-decoration:line-through;"><?= e(format_time($f['arrival_at'])) ?> scheduled</div>
                      <?php endif; ?>
                    </div>
                  </div>

                  <div class="flex gap-sm flex-wrap" style="min-width:200px;justify-content:flex-end;">
                    <div class="card card-pad" style="padding:.5rem .8rem;text-align:center;min-width:92px;background:#f8fafd;">
                      <div class="tiny uppercase muted" style="letter-spacing:.08em;font-weight:800;">Terminal</div>
                      <div style="font-size:1.15rem;font-weight:850;color:var(--navy);"><?= e((string) ($f['terminal'] ?: '—')) ?></div>
                    </div>
                    <div class="card card-pad" style="padding:.5rem .8rem;text-align:center;min-width:92px;background:#f8fafd;">
                      <div class="tiny uppercase muted" style="letter-spacing:.08em;font-weight:800;">Gate</div>
                      <div style="font-size:1.15rem;font-weight:850;color:var(--navy);"><?= e((string) ($f['gate'] ?: '—')) ?></div>
                    </div>
                  </div>
                </div>

                <?php if ($isCancel): ?>
                  <div class="alert alert-error mt-2" role="status" style="margin-bottom:0;">
                    <span class="alert-icon" aria-hidden="true">!</span>
                    <div class="grow small">This flight has been cancelled. Please do not travel to the airport. <a href="<?= e(url('/manage')) ?>"><strong>Manage your booking</strong></a> for rebooking or a refund, or contact support.</div>
                  </div>
                <?php elseif ($st === 'delayed' || $delay > 0): ?>
                  <div class="alert alert-warning mt-2" role="status" style="margin-bottom:0;">
                    <span class="alert-icon" aria-hidden="true">⚠</span>
                    <div class="grow small"><strong>Delayed by <?= $delay ?> minutes.</strong> New estimated departure <?= e(gmdate('H:i', strtotime($f['departure_at'] . ' UTC') + $delay * 60)) ?> UTC, arrival <?= e($arrDelayTs ? gmdate('H:i', $arrDelayTs) : format_time($f['arrival_at'])) ?> UTC. Please check back before leaving for the airport.</div>
                  </div>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
        <p class="small muted mt-2">Flight status is refreshed continuously from airline operations. All times are shown in UTC (Coordinated Universal Time). Gate information is usually confirmed 90 minutes before departure.</p>
      <?php endif; ?>
    </div>

    <div class="grid grid-3 mt-3" style="margin-top:1.6rem;gap:1rem;">
      <a class="action-tile" href="<?= e(url('/manage')) ?>">
        <span class="ico" aria-hidden="true">▦</span>
        Check in online
        <small>Retrieve your booking to check in and get boarding passes.</small>
      </a>
      <a class="action-tile" href="<?= e(url('/manage')) ?>">
        <span class="ico" aria-hidden="true">✎</span>
        Change or cancel
        <small>View your options and any refund or voucher quote instantly.</small>
      </a>
      <a class="action-tile" href="<?= e(url('/')) ?>">
        <span class="ico" aria-hidden="true">✈</span>
        Book a flight
        <small>Search fares to destinations across our global network.</small>
      </a>
    </div>
  </div>
</section>
