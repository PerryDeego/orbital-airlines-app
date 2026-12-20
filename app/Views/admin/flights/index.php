<?php
/**
 * Flight management: searchable/paginated schedule with inline status & delay controls.
 *
 * @var array $flights
 * @var array $routes
 * @var array $filters  q, route_id, date, status, scope
 * @var int   $page
 * @var int   $pages
 * @var int   $total
 */
$statuses = ['scheduled' => 'Scheduled', 'delayed' => 'Delayed', 'boarding' => 'Boarding', 'departed' => 'Departed', 'arrived' => 'Arrived', 'cancelled' => 'Cancelled'];
$statusClass = static function (string $s): string {
    return ['scheduled' => 'badge-sky', 'delayed' => 'badge-amber', 'boarding' => 'badge-green', 'departed' => 'badge-sky', 'arrived' => 'badge-slate', 'cancelled' => 'badge-red'][$s] ?? 'badge-slate';
};
$query = array_filter([
    'q' => $filters['q'], 'route_id' => $filters['route_id'] ?: '', 'date' => $filters['date'],
    'status' => $filters['status'], 'scope' => $filters['scope'],
], static fn ($v) => $v !== '' && $v !== null);
$pageUrl = static fn (int $n): string => url('/admin/flights', $query + ['page' => $n]);
$rangeStart = $total ? (($page - 1) * 20) + 1 : 0;
$rangeEnd = min($total, $page * 20);
?>
<div class="admin-section-head">
  <div>
    <p class="small muted" style="margin:0;">Search, filter, schedule and update the status of every departure. All times UTC.</p>
  </div>
  <div class="flex gap-sm flex-wrap">
    <a class="btn btn-outline" href="<?= e(url('/admin/routes')) ?>">Route network</a>
    <a class="btn btn-primary" href="<?= e(url('/admin/flights/create')) ?>">＋ Schedule new flight</a>
  </div>
</div>

<form method="get" action="<?= e(url('/admin/flights')) ?>" class="card card-pad admin-section" style="padding:1rem 1.1rem;">
  <div class="admin-toolbar" style="margin-bottom:0;">
    <div class="field" style="flex:1 1 220px;">
      <label for="fl-q">Search</label>
      <input type="search" id="fl-q" name="q" value="<?= e((string) $filters['q']) ?>" placeholder="Flight no, airport code or city">
    </div>
    <div class="field" style="flex:1 1 220px;">
      <label for="fl-route">Route</label>
      <select id="fl-route" name="route_id">
        <option value="">All routes</option>
        <?php foreach ($routes as $r): ?>
          <option value="<?= (int) $r['id'] ?>" <?= (int) $filters['route_id'] === (int) $r['id'] ? 'selected' : '' ?>>
            <?= e((string) $r['origin_iata']) ?> → <?= e((string) $r['destination_iata']) ?> · <?= e((string) $r['origin_city']) ?>–<?= e((string) $r['destination_city']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="fl-date">Departure date</label>
      <input type="date" id="fl-date" name="date" value="<?= e((string) $filters['date']) ?>">
    </div>
    <div class="field">
      <label for="fl-status">Status</label>
      <select id="fl-status" name="status">
        <option value="">Any status</option>
        <?php foreach ($statuses as $code => $label): ?>
          <option value="<?= e($code) ?>" <?= $filters['status'] === $code ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="fl-scope">Scope</label>
      <select id="fl-scope" name="scope">
        <option value="upcoming" <?= $filters['scope'] === 'upcoming' ? 'selected' : '' ?>>Upcoming (from yesterday)</option>
        <option value="all" <?= $filters['scope'] === 'all' ? 'selected' : '' ?>>All dates</option>
      </select>
    </div>
    <button type="submit" class="btn btn-navy">Apply filters</button>
    <?php if ($query): ?><a class="btn btn-ghost" href="<?= e(url('/admin/flights')) ?>">Reset</a><?php endif; ?>
  </div>
</form>

<div class="flex between items-center flex-wrap gap-sm admin-section" style="margin-bottom:.6rem;">
  <div class="small muted">
    Showing <strong><?= $rangeStart ?>–<?= $rangeEnd ?></strong> of <strong><?= number_format($total) ?></strong> flight<?= $total === 1 ? '' : 's' ?>
    <?= $filters['scope'] === 'upcoming' ? ' · upcoming scope' : ' · all dates' ?>
  </div>
  <span class="badge badge-gold"><?= count($flights) ?> on this page</span>
</div>

<?php if (!$flights): ?>
  <div class="card no-results">
    <div class="big" aria-hidden="true">✈</div>
    <h2 class="mb-1">No flights match these filters</h2>
    <p class="muted" style="max-width:520px;margin:0 auto 1rem;">Try widening the scope to “All dates”, clearing the search, or schedule a new flight on one of your active routes.</p>
    <div class="flex center gap-sm flex-wrap">
      <a class="btn btn-outline" href="<?= e(url('/admin/flights', ['scope' => 'all'])) ?>">Search all dates</a>
      <a class="btn btn-primary" href="<?= e(url('/admin/flights/create')) ?>">＋ Schedule new flight</a>
    </div>
  </div>
<?php else: ?>
  <div class="grid" style="gap:.7rem;">
    <?php foreach ($flights as $f):
        $fid = (int) $f['id'];
        $cap = max(1, (int) $f['capacity']);
        $sold = (int) $f['sold'];
        $load = (int) min(100, round($sold / $cap * 100));
        $past = $f['departure_at'] <= gmdate('Y-m-d H:i:s');
    ?>
      <article class="card" style="overflow:hidden;<?= (int) $f['is_active'] ? '' : 'opacity:.72;' ?>">
        <div class="card-body" style="padding:1rem 1.15rem;">
          <div class="flex between items-start flex-wrap gap-sm">
            <div style="min-width:0;">
              <div class="flex items-center gap-sm flex-wrap">
                <strong style="font-size:1.08rem;color:var(--navy);"><?= e((string) $f['flight_no']) ?></strong>
                <span class="badge badge-outline"><?= e((string) $f['origin_iata']) ?> → <?= e((string) $f['destination_iata']) ?></span>
                <span class="badge <?= e($statusClass((string) $f['status'])) ?>"><?= e($statuses[$f['status']] ?? title_case((string) $f['status'])) ?></span>
                <?php if ((int) $f['delay_minutes'] > 0): ?><span class="badge badge-amber">+<?= (int) $f['delay_minutes'] ?> min</span><?php endif; ?>
                <?php if (!(int) $f['is_active']): ?><span class="badge badge-slate">Inactive</span><?php endif; ?>
                <?php if ((int) $f['booking_count'] > 0): ?><span class="badge badge-gold"><?= (int) $f['booking_count'] ?> booking<?= (int) $f['booking_count'] === 1 ? '' : 's' ?></span><?php endif; ?>
              </div>
              <div class="small muted mt-1">
                <?= e((string) $f['origin_city']) ?> → <?= e((string) $f['destination_city']) ?>
                · <strong style="color:var(--navy);"><?= e(format_date($f['departure_at'], 'D d M Y')) ?></strong>
                <strong style="color:var(--navy);"><?= e(format_time($f['departure_at'])) ?> UTC</strong>
                → <?= e(format_time($f['arrival_at'])) ?> UTC
                · <?= e(format_duration((int) $f['duration_minutes'])) ?>
                · <?= e((string) $f['aircraft_code']) ?> <?= e((string) $f['aircraft_name']) ?>
              </div>
              <div class="flex items-center gap-sm flex-wrap mt-1 small">
                <span class="muted">Gate <strong style="color:var(--navy);"><?= e((string) ($f['gate'] ?: '—')) ?></strong></span>
                <span class="muted">Terminal <strong style="color:var(--navy);"><?= e((string) ($f['terminal'] ?: '—')) ?></strong></span>
                <span class="muted">Base fare <strong style="color:var(--navy);"><?= e(format_money((float) $f['base_fare'])) ?></strong></span>
                <span class="muted">Load <strong style="color:var(--navy);"><?= $sold ?>/<?= (int) $f['capacity'] ?></strong> (<?= $load ?>%)</span>
                <?php if ($past && !in_array($f['status'], ['departed', 'arrived', 'cancelled'], true)): ?><span class="badge badge-amber">Past departure time — update status</span><?php endif; ?>
              </div>
              <div class="mt-1" style="height:6px;border-radius:99px;background:var(--navy-50);overflow:hidden;max-width:280px;" role="img" aria-label="<?= $load ?>% of seats sold">
                <span style="display:block;height:100%;width:<?= $load ?>%;background:<?= $load >= 90 ? 'var(--red)' : ($load >= 60 ? 'var(--gold)' : 'var(--sky)') ?>;border-radius:99px;"></span>
              </div>
            </div>

            <div class="flex items-center gap-sm flex-wrap">
              <form method="post" action="<?= e(url('/admin/flights/' . $fid . '/status')) ?>" class="flex items-end gap-sm flex-wrap" style="margin:0;">
                <?= csrf_field() ?>
                <div class="field" style="margin:0;">
                  <label for="st-<?= $fid ?>" class="tiny uppercase muted">Status</label>
                  <select id="st-<?= $fid ?>" name="status" class="input-sm" aria-label="Status for flight <?= e((string) $f['flight_no']) ?>">
                    <?php foreach ($statuses as $code => $label): ?>
                      <option value="<?= e($code) ?>" <?= $f['status'] === $code ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="field" style="margin:0;">
                  <label for="dl-<?= $fid ?>" class="tiny uppercase muted">Delay (min)</label>
                  <input type="number" id="dl-<?= $fid ?>" name="delay_minutes" value="<?= (int) $f['delay_minutes'] ?>" min="0" max="1440" step="5" class="input-sm" style="width:86px;" aria-label="Delay minutes for flight <?= e((string) $f['flight_no']) ?>">
                </div>
                <button type="submit" class="btn btn-sm btn-navy">Update</button>
              </form>
              <div class="flex gap-sm">
                <a class="btn btn-sm btn-outline" href="<?= e(url('/admin/flights/' . $fid . '/edit')) ?>">Edit</a>
                <?php if ((int) $f['booking_count'] === 0): ?>
                  <form method="post" action="<?= e(url('/admin/flights/' . $fid . '/delete')) ?>" class="inline-form" data-confirm="Delete flight <?= e((string) $f['flight_no']) ?> permanently? This cannot be undone.">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>

  <?php if ($pages > 1): ?>
    <nav class="pagination" aria-label="Flight pages">
      <?php if ($page > 1): ?><a href="<?= e($pageUrl($page - 1)) ?>" rel="prev">← Previous</a><?php endif; ?>
      <?php
      $start = max(1, $page - 2);
      $end = min($pages, $page + 2);
      if ($start > 1): ?><a href="<?= e($pageUrl(1)) ?>">1</a><?php if ($start > 2): ?><span>…</span><?php endif; endif;
      for ($p = $start; $p <= $end; $p++):
          if ($p === $page): ?><span class="is-active" aria-current="page"><?= $p ?></span>
          <?php else: ?><a href="<?= e($pageUrl($p)) ?>"><?= $p ?></a><?php endif;
      endfor;
      if ($end < $pages): ?><?php if ($end < $pages - 1): ?><span>…</span><?php endif; ?><a href="<?= e($pageUrl($pages)) ?>"><?= $pages ?></a><?php endif; ?>
      <?php if ($page < $pages): ?><a href="<?= e($pageUrl($page + 1)) ?>" rel="next">Next →</a><?php endif; ?>
    </nav>
  <?php endif; ?>
<?php endif; ?>
