<?php
/**
 * Boarding passes (print layout): one pass per passenger per flight with Code 39 barcode.
 *
 * @var array $booking
 * @var array $passes  CheckInService::boardingPasses()
 */
$pnr = (string) $booking['pnr'];
$count = count($passes);
$first = $passes[0] ?? null;
?>
<div class="print-toolbar no-print">
  <div>
    <a class="btn btn-sm btn-outline" href="<?= e(url('/manage/' . $pnr)) ?>">← Back to my booking</a>
    <span class="badge badge-gold" style="margin-left:.4rem;">PNR <?= e($pnr) ?></span>
    <span class="small muted" style="margin-left:.4rem;"><?= (int) $count ?> boarding pass<?= $count === 1 ? '' : 'es' ?></span>
  </div>
  <div class="flex items-center gap-sm flex-wrap">
    <form method="post" action="<?= e(url('/manage/' . $pnr . '/boarding-passes/email')) ?>" class="inline-form">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-sm btn-outline">✉ Email passes to <?= e((string) $booking['contact_email']) ?></button>
    </form>
    <button type="button" class="btn btn-sm btn-primary" data-print>🖨 Print / save as PDF</button>
  </div>
</div>

<?php if ($first): ?>
  <div class="mb-3" style="margin-bottom:1.1rem;">
    <div class="uppercase muted">Orbital Airlines · Boarding passes</div>
    <h1 style="margin:.15rem 0 .2rem;"><?= e($first['origin_city']) ?> (<?= e($first['origin_iata']) ?>) → <?= e($first['destination_city']) ?> (<?= e($first['destination_iata']) ?>)</h1>
    <div class="small muted">
      Booking reference <strong style="color:var(--navy);letter-spacing:.1em;"><?= e($pnr) ?></strong>
      · Lead passenger <?= e((string) $booking['passengers'][0]['first_name'] . ' ' . (string) $booking['passengers'][0]['last_name']) ?>
      · All times UTC
    </div>
  </div>
<?php endif; ?>

<?php foreach ($passes as $bp):
    $flightStatus = (string) $bp['flight_status'];
    $isCancelled = $flightStatus === 'cancelled';
    $statusBadge = ['scheduled' => 'badge-sky', 'delayed' => 'badge-amber', 'boarding' => 'badge-green', 'departed' => 'badge-sky', 'arrived' => 'badge-slate', 'cancelled' => 'badge-red'][$flightStatus] ?? 'badge-slate';
?>
  <article class="boarding-pass" aria-label="Boarding pass for <?= e($bp['first_name'] . ' ' . $bp['last_name']) ?> — flight <?= e((string) $bp['flight_no']) ?>" data-boarding-pass>
    <div class="bp-main">
      <div class="bp-airline">
        <span class="brand">
          <svg class="brand-mark" viewBox="0 0 40 40" aria-hidden="true" focusable="false">
            <circle cx="20" cy="20" r="19" fill="none" stroke="#f5b942" stroke-width="2"/>
            <path d="M8 22.5l9.5-3.6L27 9.5l2.3 1.2-6.1 9.9 6 3.6-1.2 2.3-7.2-2.5-3.6 4.9-2.4-.6 1.8-5.5L8 23.8z" fill="#f5b942"/>
          </svg>
          <span>Orbital Airlines<small>Boarding pass</small></span>
        </span>
        <span class="flex items-center gap-sm flex-wrap">
          <span class="badge badge-gold"><?= e((string) $bp['fare_name']) ?></span>
          <span class="badge <?= e($statusBadge) ?>"><?= e($isCancelled ? 'Flight cancelled' : title_case($flightStatus)) ?></span>
          <?php if ((int) $bp['delay_minutes'] > 0): ?><span class="badge badge-amber">Delayed <?= (int) $bp['delay_minutes'] ?> min</span><?php endif; ?>
        </span>
      </div>

      <div class="bp-route">
        <div>
          <div class="code"><?= e((string) $bp['origin_iata']) ?></div>
          <div class="city"><?= e((string) $bp['origin_city']) ?></div>
        </div>
        <div class="arrow" aria-hidden="true">✈</div>
        <div>
          <div class="code"><?= e((string) $bp['destination_iata']) ?></div>
          <div class="city"><?= e((string) $bp['destination_city']) ?></div>
        </div>
        <div style="margin-left:auto;text-align:right;">
          <div class="k" style="font-size:.66rem;letter-spacing:.1em;text-transform:uppercase;color:var(--muted);font-weight:800;">Flight</div>
          <div style="font-weight:800;color:var(--navy);font-size:1.1rem;"><?= e((string) $bp['flight_no']) ?></div>
          <div class="city"><?= e((string) $bp['aircraft_name']) ?></div>
        </div>
      </div>

      <div class="bp-grid">
        <div>
          <div class="k">Passenger</div>
          <div class="v"><?= e(strtoupper((string) $bp['last_name']) . ' / ' . strtoupper((string) $bp['first_name'])) ?></div>
        </div>
        <div>
          <div class="k">Seat</div>
          <div class="v"><?= e((string) $bp['seat_number']) ?></div>
        </div>
        <div>
          <div class="k">Boarding group</div>
          <div class="v"><?= e((string) $bp['boarding_group']) ?></div>
        </div>
        <div>
          <div class="k">Sequence</div>
          <div class="v"><?= e(str_pad((string) $bp['sequence_no'], 3, '0', STR_PAD_LEFT)) ?></div>
        </div>
        <div>
          <div class="k">Date</div>
          <div class="v"><?= e(format_date($bp['departure_at'], 'D d M Y')) ?></div>
        </div>
        <div>
          <div class="k">Departs</div>
          <div class="v"><?= e(format_time($bp['departure_at'])) ?> UTC</div>
        </div>
        <div>
          <div class="k">Arrives</div>
          <div class="v"><?= e(format_time($bp['arrival_at'])) ?> UTC</div>
        </div>
        <div>
          <div class="k">Duration</div>
          <div class="v"><?= e(format_duration((int) $bp['duration_minutes'])) ?></div>
        </div>
        <div>
          <div class="k">Terminal</div>
          <div class="v"><?= e((string) ($bp['terminal'] ?: 'TBC')) ?></div>
        </div>
        <div>
          <div class="k">Gate</div>
          <div class="v"><?= e((string) ($bp['gate'] ?: 'TBC')) ?></div>
        </div>
        <div>
          <div class="k">PNR</div>
          <div class="v" style="letter-spacing:.1em;"><?= e($pnr) ?></div>
        </div>
        <div>
          <div class="k">Cabin</div>
          <div class="v"><?= e(cabin_label((string) $bp['cabin_class'])) ?></div>
        </div>
      </div>

      <div class="small muted" style="margin-top:.7rem;border-top:1px dashed var(--line-2);padding-top:.5rem;">
        Gate opens 40 minutes before departure and closes 15 minutes before departure. Carry a valid travel document.
        <?php if ($isCancelled): ?><strong style="color:var(--red);">This flight has been cancelled — do not go to the gate. Contact support for rebooking.</strong><?php endif; ?>
      </div>
    </div>

    <div class="bp-stub">
      <?= $bp['barcode_svg'] ?>
      <div class="bp-code"><?= e((string) $bp['barcode']) ?></div>
      <div style="display:flex;gap:1rem;align-items:center;justify-content:center;margin-top:.2rem;font-size:.78rem;">
        <div><span style="display:block;color:#9db5d3;font-size:.62rem;text-transform:uppercase;letter-spacing:.1em;font-weight:800;">Seat</span><strong style="font-size:1.05rem;"><?= e((string) $bp['seat_number']) ?></strong></div>
        <div style="border-left:1px solid rgba(255,255,255,.25);padding-left:1rem;"><span style="display:block;color:#9db5d3;font-size:.62rem;text-transform:uppercase;letter-spacing:.1em;font-weight:800;">Group</span><strong style="font-size:1.05rem;"><?= e((string) $bp['boarding_group']) ?></strong></div>
      </div>
    </div>
  </article>
<?php endforeach; ?>

<div class="small muted no-print" style="margin-top:1.4rem;text-align:center;">
  Tip: screenshot or save each pass to your phone wallet. You can re-open this page any time from
  <a href="<?= e(url('/manage/' . $pnr)) ?>">Manage My Booking</a>.
</div>
