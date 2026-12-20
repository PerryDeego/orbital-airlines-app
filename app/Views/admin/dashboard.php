<?php
/**
 * Staff operations dashboard (all staff roles).
 *
 * @var array $stats
 * @var array $revenue
 * @var float $maxRevenue
 * @var array $topRoutes
 * @var array $recent
 * @var array $upcoming
 * @var array $pendingRefunds
 */
use App\Middleware\AuthMiddleware;

$role = (string) (AuthMiddleware::user()['role'] ?? 'support');
$isAdmin = $role === 'admin';
$isRevenue = in_array($role, ['admin', 'revenue_manager'], true);
$isSupport = in_array($role, ['admin', 'support'], true);

$statusBadge = static function (string $s): array {
    return [
        'pending_payment' => ['badge-amber', 'Pending payment'],
        'confirmed'       => ['badge-green', 'Confirmed'],
        'checked_in'      => ['badge-sky', 'Checked in'],
        'cancelled'       => ['badge-red', 'Cancelled'],
        'refunded'        => ['badge-slate', 'Refunded'],
        'completed'       => ['badge-slate', 'Completed'],
    ][$s] ?? ['badge-slate', title_case($s)];
};
$flightBadge = static function (string $s): array {
    return [
        'scheduled' => ['badge-sky', 'Scheduled'], 'delayed' => ['badge-amber', 'Delayed'], 'boarding' => ['badge-green', 'Boarding'],
        'departed' => ['badge-sky', 'Departed'], 'arrived' => ['badge-slate', 'Arrived'], 'cancelled' => ['badge-red', 'Cancelled'],
    ][$s] ?? ['badge-slate', title_case($s)];
};
$s = $stats;
?>
<div class="alert alert-info mb-3" role="note" style="align-items:flex-start;">
  <span class="alert-icon" aria-hidden="true">✦</span>
  <div class="grow small">
    <strong><?= e(title_case($role)) ?> workspace.</strong>
    <?php if ($isAdmin): ?>
      You have full access to schedules, routes, aircraft, pricing, bookings, refunds, customers and the audit trail.
    <?php elseif ($isRevenue): ?>
      You can manage fares, taxes, ancillaries, promotions and settings, and view the dashboard. Schedule and booking tools are restricted to administrators and support.
    <?php else: ?>
      You can manage bookings, cancellations, refunds and customers. Pricing and schedule tools are restricted to other roles.
    <?php endif; ?>
  </div>
</div>

<!-- KPIs -->
<div class="kpi-grid">
  <div class="kpi is-gold">
    <div class="k">Revenue captured</div>
    <div class="v"><?= e(format_money((float) $s['revenue_total'])) ?></div>
    <div class="s"><?= e(format_money((float) $s['revenue_today'])) ?> today (UTC) · avg booking <?= e(format_money((float) $s['avg_booking_value'])) ?></div>
  </div>
  <div class="kpi is-sky">
    <div class="k">Active bookings</div>
    <div class="v"><?= number_format((int) $s['bookings_total']) ?></div>
    <div class="s"><?= number_format((int) $s['bookings_today']) ?> booked today · <?= number_format((int) $s['cancelled_total']) ?> cancelled</div>
  </div>
  <div class="kpi is-green">
    <div class="k">Tickets issued</div>
    <div class="v"><?= number_format((int) $s['tickets_issued']) ?></div>
    <div class="s"><?= number_format((int) $s['seats_sold']) ?> seats sold · <?= number_format((int) $s['checkins_today']) ?> check-ins today</div>
  </div>
  <div class="kpi is-violet">
    <div class="k">Flights &amp; refunds</div>
    <div class="v"><?= number_format((int) $s['flights_today']) ?> <small style="font-size:.85rem;font-weight:650;color:var(--muted);">today</small></div>
    <div class="s"><?= number_format((int) $s['active_flights']) ?> upcoming · <?= number_format((int) $s['pending_refunds']) ?> pending refund<?= (int) $s['pending_refunds'] === 1 ? '' : 's' ?> · <?= e(format_money((float) $s['refunds_total'])) ?> refunded</div>
  </div>
</div>

<!-- Quick actions -->
<?php if ($isAdmin || $isSupport || $isRevenue): ?>
  <div class="admin-section">
    <div class="action-tiles">
      <?php if ($isAdmin): ?>
        <a class="action-tile" href="<?= e(url('/admin/flights/create')) ?>"><span class="ico" aria-hidden="true">✈</span>Schedule a flight<small>Add a departure with live seat inventory.</small></a>
        <a class="action-tile" href="<?= e(url('/admin/flights')) ?>"><span class="ico" aria-hidden="true">▦</span>Manage flights<small>Update status, delays, gates and fares.</small></a>
      <?php endif; ?>
      <?php if ($isRevenue): ?>
        <a class="action-tile" href="<?= e(url('/admin/pricing')) ?>"><span class="ico" aria-hidden="true">＄</span>Pricing &amp; promotions<small>Fares, extras, taxes, promos and FX rates.</small></a>
      <?php endif; ?>
      <?php if ($isSupport): ?>
        <a class="action-tile" href="<?= e(url('/admin/bookings')) ?>"><span class="ico" aria-hidden="true">▤</span>Bookings<small>Search trips, cancel and resend confirmations.</small></a>
        <a class="action-tile" href="<?= e(url('/admin/refunds')) ?>"><span class="ico" aria-hidden="true">↩</span>Refund queue<small>Approve, reject or process refunds.</small></a>
        <a class="action-tile" href="<?= e(url('/admin/customers')) ?>"><span class="ico" aria-hidden="true">☺</span>Customers<small>Passenger directory and booking history.</small></a>
      <?php endif; ?>
      <?php if ($isAdmin): ?>
        <a class="action-tile" href="<?= e(url('/admin/audit')) ?>"><span class="ico" aria-hidden="true">⛨</span>Audit trail<small>Append-only record of every staff action.</small></a>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<div class="detail-grid" style="grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr);">
  <!-- Revenue chart -->
  <section class="card admin-section" aria-labelledby="rev-heading">
    <div class="card-head">
      <h2 id="rev-heading">Revenue — last 7 days</h2>
      <span class="small muted">Captured payments, USD</span>
    </div>
    <div class="card-body">
      <?php
      $revTotal = 0.0;
      foreach ($revenue as $d) { $revTotal += (float) $d['revenue']; }
      ?>
      <div class="chart-bars" role="img" aria-label="Bar chart of daily revenue for the last seven days, total <?= e(format_money($revTotal)) ?>">
        <?php foreach ($revenue as $day):
            $val = (float) $day['revenue'];
            $height = $val > 0 ? max(4, (int) round($val / $maxRevenue * 100)) : 2;
        ?>
          <div class="bar-col" title="<?= e(format_date($day['date'], 'D d M')) ?>: <?= e(format_money($val)) ?> (<?= (int) $day['payments'] ?> payments)">
            <span class="bar-val"><?= $val > 0 ? e(format_money($val)) : '—' ?></span>
            <div class="bar" style="height: <?= $height ?>%;"></div>
            <span class="bar-lab"><?= e(format_date($day['date'], 'D')) ?><br><?= e(format_date($day['date'], 'd M')) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="small muted mt-1" style="border-top:1px dashed var(--line-2);padding-top:.6rem;">
        7-day total: <strong style="color:var(--navy);"><?= e(format_money($revTotal)) ?></strong> ·
        Today: <strong style="color:var(--navy);"><?= e(format_money((float) $s['revenue_today'])) ?></strong>
      </div>
    </div>
  </section>

  <!-- Top routes -->
  <section class="card admin-section" aria-labelledby="routes-heading">
    <div class="card-head">
      <h2 id="routes-heading">Top routes by revenue</h2>
      <span class="small muted">Confirmed bookings</span>
    </div>
    <?php if (!$topRoutes): ?>
      <div class="card-body small muted">No confirmed bookings yet. Top-performing routes will appear here.</div>
    <?php else: ?>
      <div class="table-wrap" style="border:0;border-radius:0;">
        <table class="table">
          <thead><tr><th>#</th><th>Route</th><th>Bookings</th><th class="text-right">Revenue</th></tr></thead>
          <tbody>
            <?php foreach ($topRoutes as $i => $r): ?>
              <tr>
                <td><span class="badge <?= $i === 0 ? 'badge-gold' : 'badge-slate' ?>"><?= $i + 1 ?></span></td>
                <td><strong style="color:var(--navy);"><?= e((string) $r['route']) ?></strong></td>
                <td><?= (int) $r['bookings'] ?></td>
                <td class="text-right nowrap"><strong><?= e(format_money((float) $r['revenue'])) ?></strong></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>

<div class="detail-grid" style="grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr);">
  <!-- Recent bookings -->
  <section class="card admin-section" aria-labelledby="recent-heading">
    <div class="card-head">
      <h2 id="recent-heading">Recent bookings</h2>
      <?php if ($isSupport): ?><a class="btn btn-sm btn-outline" href="<?= e(url('/admin/bookings')) ?>">All bookings →</a><?php endif; ?>
    </div>
    <?php if (!$recent): ?>
      <div class="card-body small muted">No bookings yet. New bookings will appear here in real time.</div>
    <?php else: ?>
      <div class="table-wrap" style="border:0;border-radius:0;">
        <table class="table">
          <thead><tr><th>PNR</th><th>Route</th><th>Contact</th><th class="text-right">Total</th><th>Status</th><th>Booked</th></tr></thead>
          <tbody>
            <?php foreach ($recent as $b): [$bc, $bl] = $statusBadge((string) $b['status']); ?>
              <tr>
                <td>
                  <?php if ($isSupport): ?>
                    <a href="<?= e(url('/admin/bookings/' . (int) $b['id'])) ?>"><strong style="font-family:ui-monospace,Menlo,monospace;letter-spacing:.06em;"><?= e((string) $b['pnr']) ?></strong></a>
                  <?php else: ?>
                    <strong style="font-family:ui-monospace,Menlo,monospace;letter-spacing:.06em;"><?= e((string) $b['pnr']) ?></strong>
                  <?php endif; ?>
                </td>
                <td><?= e((string) ($b['route_label'] ?? '—')) ?></td>
                <td class="small muted" style="max-width:180px;overflow:hidden;text-overflow:ellipsis;"><?= e((string) $b['contact_email']) ?></td>
                <td class="text-right nowrap"><?= e(format_money((float) $b['grand_total'])) ?></td>
                <td><span class="badge <?= e($bc) ?>"><?= e($bl) ?></span></td>
                <td class="small muted nowrap"><?= e(format_datetime($b['created_at'], 'd M H:i')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <div class="grid" style="gap:1.2rem;">
    <!-- Upcoming departures -->
    <section class="card admin-section" aria-labelledby="upcoming-heading">
      <div class="card-head">
        <h2 id="upcoming-heading">Next 24 hours</h2>
        <span class="badge badge-sky"><?= count($upcoming) ?> flight<?= count($upcoming) === 1 ? '' : 's' ?></span>
      </div>
      <?php if (!$upcoming): ?>
        <div class="card-body small muted">No departures in the next 24 hours. <?php if ($isAdmin): ?><a href="<?= e(url('/admin/flights/create')) ?>">Schedule a flight →</a><?php endif; ?></div>
      <?php else: ?>
        <div class="table-wrap" style="border:0;border-radius:0;">
          <table class="table">
            <thead><tr><th>Flight</th><th>Route</th><th>Departs</th><th>Gate</th><th>Load</th><th>Status</th></tr></thead>
            <tbody>
              <?php foreach ($upcoming as $f):
                  [$fb, $fl] = $flightBadge((string) $f['status']);
                  $cap = max(1, (int) $f['capacity']);
                  $load = (int) round((int) $f['sold'] / $cap * 100);
              ?>
                <tr>
                  <td>
                    <?php if ($isAdmin): ?>
                      <a href="<?= e(url('/admin/flights/' . (int) $f['id'] . '/edit')) ?>"><strong><?= e((string) $f['flight_no']) ?></strong></a>
                    <?php else: ?>
                      <strong><?= e((string) $f['flight_no']) ?></strong>
                    <?php endif; ?>
                  </td>
                  <td class="nowrap"><?= e((string) $f['origin_iata']) ?> → <?= e((string) $f['destination_iata']) ?></td>
                  <td class="nowrap small"><?= e(format_date($f['departure_at'], 'd M')) ?> <strong><?= e(format_time($f['departure_at'])) ?></strong></td>
                  <td><?= e((string) ($f['gate'] ?: '—')) ?><?= $f['terminal'] ? ' · ' . e((string) $f['terminal']) : '' ?></td>
                  <td class="nowrap small"><?= (int) $f['sold'] ?>/<?= (int) $f['capacity'] ?> <span class="muted">(<?= $load ?>%)</span></td>
                  <td><span class="badge <?= e($fb) ?>"><?= e($fl) ?></span><?php if ((int) $f['delay_minutes'] > 0): ?> <span class="badge badge-amber">+<?= (int) $f['delay_minutes'] ?>m</span><?php endif; ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <!-- Pending refunds -->
    <section class="card admin-section" aria-labelledby="refunds-heading">
      <div class="card-head">
        <h2 id="refunds-heading">Pending refunds</h2>
        <?php if ($isSupport): ?><a class="btn btn-sm btn-outline" href="<?= e(url('/admin/refunds', ['status' => 'pending'])) ?>">Refund queue →</a><?php endif; ?>
      </div>
      <div class="card-body">
        <?php if (!$pendingRefunds): ?>
          <div class="small muted">Nothing waiting — all refund requests have been processed. ✓</div>
        <?php else: ?>
          <div class="grid" style="gap:.6rem;">
            <?php foreach ($pendingRefunds as $rf): ?>
              <div class="flex between items-center gap-sm flex-wrap" style="padding:.45rem 0;border-bottom:1px dashed var(--line-2);">
                <div>
                  <strong style="color:var(--navy);"><?= e(format_money((float) $rf['amount'])) ?></strong>
                  <span class="small muted"> · PNR <?= e((string) $rf['pnr']) ?> · <?= e($rf['method'] === 'voucher' ? 'Voucher' : 'Original method') ?></span>
                  <div class="tiny muted"><?= e(format_datetime($rf['created_at'], 'd M Y H:i')) ?> · <?= e((string) $rf['rule_applied']) ?></div>
                </div>
                <?php if ($isSupport): ?>
                  <a class="btn btn-sm btn-outline" href="<?= e(url('/admin/refunds', ['status' => 'pending'])) ?>">Review</a>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>
