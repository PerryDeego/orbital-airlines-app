<?php
/**
 * Route network: add, edit, activate/deactivate or delete routes between airports.
 *
 * @var array $routes   r.* + origin_iata/city/country, destination_iata/city/country, flight_count, upcoming_count
 * @var array $airports
 * @var array $old
 * @var array $errors
 */
$val = static function (string $key, string $default = '') use ($old): string {
    return (string) ($old[$key] ?? $default);
};
$err = static function (string $key) use ($errors): ?string {
    return isset($errors[$key]) ? (string) $errors[$key] : null;
};
$airportOptions = static function (array $airports, int $selected): string {
    $out = '';
    foreach ($airports as $a) {
        $out .= '<option value="' . (int) $a['id'] . '"' . ((int) $a['id'] === $selected ? ' selected' : '') . '>'
            . e((string) $a['iata'] . ' — ' . (string) $a['city'] . ', ' . (string) $a['country']) . '</option>';
    }
    return $out;
};
$activeRoutes = 0;
foreach ($routes as $r) { if ((int) $r['is_active']) { $activeRoutes++; } }
?>
<div class="admin-section-head">
  <p class="small muted" style="margin:0;"><?= count($routes) ?> route<?= count($routes) === 1 ? '' : 's' ?> · <?= $activeRoutes ?> active. Routes connect two airports with a distance, duration and international flag that drive taxes and schedules.</p>
  <a class="btn btn-outline" href="<?= e(url('/admin/flights')) ?>">Flights on these routes →</a>
</div>

<div class="admin-section">
  <div class="card">
    <div class="card-head">
      <h2>＋ Add a new route</h2>
      <span class="badge badge-gold">Admin · network</span>
    </div>
    <div class="card-body">
      <?php if ($errors): ?>
        <div class="alert alert-error mb-2" role="alert">
          <span class="alert-icon" aria-hidden="true">!</span>
          <div class="grow"><strong>Route not saved.</strong> <?= e(implode(' ', array_values($errors))) ?></div>
        </div>
      <?php endif; ?>
      <form method="post" action="<?= e(url('/admin/routes')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="form-grid-4">
          <div class="field">
            <label for="new-origin">Origin airport</label>
            <select id="new-origin" name="origin_id" required <?= $err('origin_id') ? 'aria-invalid="true"' : '' ?>>
              <option value="">Select origin…</option>
              <?= $airportOptions($airports, (int) $val('origin_id')) ?>
            </select>
            <?php if ($m = $err('origin_id')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
          </div>
          <div class="field">
            <label for="new-dest">Destination airport</label>
            <select id="new-dest" name="destination_id" required <?= $err('destination_id') ? 'aria-invalid="true"' : '' ?>>
              <option value="">Select destination…</option>
              <?= $airportOptions($airports, (int) $val('destination_id')) ?>
            </select>
            <?php if ($m = $err('destination_id')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
          </div>
          <div class="field">
            <label for="new-distance">Distance (km)</label>
            <input type="number" id="new-distance" name="distance_km" value="<?= e($val('distance_km')) ?>" required min="1" max="25000" step="1" placeholder="e.g. 5540" <?= $err('distance_km') ? 'aria-invalid="true"' : '' ?>>
            <?php if ($m = $err('distance_km')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
          </div>
          <div class="field">
            <label for="new-duration">Duration (minutes)</label>
            <input type="number" id="new-duration" name="duration_minutes" value="<?= e($val('duration_minutes')) ?>" required min="15" max="1400" step="5" placeholder="e.g. 435" <?= $err('duration_minutes') ? 'aria-invalid="true"' : '' ?>>
            <?php if ($m = $err('duration_minutes')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
          </div>
        </div>
        <div class="flex between items-center flex-wrap gap-sm mt-1">
          <div class="flex gap-lg flex-wrap">
            <label class="check" for="new-intl">
              <input type="checkbox" id="new-intl" name="is_international" value="1" <?= !empty($old['is_international']) ? 'checked' : '' ?>>
              <span>International route <span class="muted">(applies international taxes)</span></span>
            </label>
            <label class="check" for="new-active">
              <input type="checkbox" id="new-active" name="is_active" value="1" <?= !array_key_exists('is_active', $old) || !empty($old['is_active']) ? 'checked' : '' ?>>
              <span>Active <span class="muted">(bookable in search)</span></span>
            </label>
          </div>
          <button type="submit" class="btn btn-primary">Add route</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="admin-section-head">
  <h2>Existing routes</h2>
  <span class="small muted">Expand a route to edit its parameters</span>
</div>

<?php if (!$routes): ?>
  <div class="card no-results">
    <div class="big" aria-hidden="true">⇄</div>
    <h2 class="mb-1">No routes yet</h2>
    <p class="muted">Add your first route using the form above.</p>
  </div>
<?php else: ?>
  <div class="grid" style="gap:.6rem;">
    <?php foreach ($routes as $r):
        $rid = (int) $r['id'];
        $isActive = (bool) $r['is_active'];
        $flightCount = (int) $r['flight_count'];
    ?>
      <details class="audit-row">
        <summary>
          <span class="badge badge-outline" style="font-weight:800;"><?= e((string) $r['origin_iata']) ?> → <?= e((string) $r['destination_iata']) ?></span>
          <strong style="color:var(--navy);"><?= e((string) $r['origin_city']) ?> – <?= e((string) $r['destination_city']) ?></strong>
          <span class="small muted"><?= number_format((int) $r['distance_km']) ?> km · <?= e(format_duration((int) $r['duration_minutes'])) ?></span>
          <span class="badge <?= $r['is_international'] ? 'badge-sky' : 'badge-slate' ?>"><?= $r['is_international'] ? 'International' : 'Domestic' ?></span>
          <span class="badge <?= $isActive ? 'badge-green' : 'badge-slate' ?>"><?= $isActive ? 'Active' : 'Inactive' ?></span>
          <span class="badge badge-gold"><?= $flightCount ?> flight<?= $flightCount === 1 ? '' : 's' ?></span>
          <?php if ((int) $r['upcoming_count'] > 0): ?><span class="badge badge-outline"><?= (int) $r['upcoming_count'] ?> upcoming</span><?php endif; ?>
          <span class="small muted" style="margin-left:auto;">Edit ▾</span>
        </summary>
        <div class="audit-body">
          <form method="post" action="<?= e(url('/admin/routes/' . $rid)) ?>" novalidate>
            <?= csrf_field() ?>
            <div class="form-grid-4">
              <div class="field">
                <label for="r<?= $rid ?>-origin">Origin</label>
                <select id="r<?= $rid ?>-origin" name="origin_id" required>
                  <?= $airportOptions($airports, (int) $r['origin_id']) ?>
                </select>
              </div>
              <div class="field">
                <label for="r<?= $rid ?>-dest">Destination</label>
                <select id="r<?= $rid ?>-dest" name="destination_id" required>
                  <?= $airportOptions($airports, (int) $r['destination_id']) ?>
                </select>
              </div>
              <div class="field">
                <label for="r<?= $rid ?>-dist">Distance (km)</label>
                <input type="number" id="r<?= $rid ?>-dist" name="distance_km" value="<?= (int) $r['distance_km'] ?>" min="1" max="25000" required>
              </div>
              <div class="field">
                <label for="r<?= $rid ?>-dur">Duration (minutes)</label>
                <input type="number" id="r<?= $rid ?>-dur" name="duration_minutes" value="<?= (int) $r['duration_minutes'] ?>" min="15" max="1400" required>
              </div>
            </div>
            <div class="flex between items-center flex-wrap gap-sm mt-1">
              <div class="flex gap-lg flex-wrap">
                <label class="check" for="r<?= $rid ?>-intl">
                  <input type="checkbox" id="r<?= $rid ?>-intl" name="is_international" value="1" <?= $r['is_international'] ? 'checked' : '' ?>>
                  <span>International</span>
                </label>
                <label class="check" for="r<?= $rid ?>-active">
                  <input type="checkbox" id="r<?= $rid ?>-active" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
                  <span>Active</span>
                </label>
              </div>
              <button type="submit" class="btn btn-navy btn-sm">Save route</button>
            </div>
          </form>
          <div class="flex gap-sm flex-wrap mt-2" style="border-top:1px dashed var(--line-2);padding-top:.8rem;">
            <form method="post" action="<?= e(url('/admin/routes/' . $rid . '/toggle')) ?>" class="inline-form">
              <?= csrf_field() ?>
              <button type="submit" class="btn btn-sm btn-outline"><?= $isActive ? 'Deactivate route' : 'Activate route' ?></button>
            </form>
            <?php if ($flightCount === 0): ?>
              <form method="post" action="<?= e(url('/admin/routes/' . $rid . '/delete')) ?>" class="inline-form" data-confirm="Delete route <?= e((string) $r['origin_iata']) ?> → <?= e((string) $r['destination_iata']) ?>? This cannot be undone.">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-sm btn-danger">Delete route</button>
              </form>
            <?php else: ?>
              <span class="small muted" style="align-self:center;">Has <?= $flightCount ?> scheduled flight(s) — deactivate instead of deleting.</span>
            <?php endif; ?>
            <a class="btn btn-sm btn-ghost" href="<?= e(url('/admin/flights', ['route_id' => $rid, 'scope' => 'all'])) ?>">View flights →</a>
          </div>
        </div>
      </details>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
