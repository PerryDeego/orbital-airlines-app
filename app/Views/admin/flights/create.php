<?php
/**
 * Schedule a new flight (admin only). Seat inventory is generated from the aircraft template.
 *
 * @var array $routes    active routes (origin_iata, destination_iata, duration_minutes, ...)
 * @var array $aircraft  active aircraft
 * @var array $old
 * @var array $errors
 * @var string $mode
 */
$val = static function (string $key, string $default = '') use ($old): string {
    return (string) ($old[$key] ?? $default);
};
$err = static function (string $key) use ($errors): ?string {
    return isset($errors[$key]) ? (string) $errors[$key] : null;
};
$statuses = ['scheduled' => 'Scheduled', 'delayed' => 'Delayed', 'boarding' => 'Boarding', 'departed' => 'Departed', 'arrived' => 'Arrived', 'cancelled' => 'Cancelled'];
$selRoute = (int) $val('route_id', '0');
$selAircraft = (int) $val('aircraft_id', '0');
$selStatus = $val('status', 'scheduled');
$isActive = !array_key_exists('is_active', $old) || !empty($old['is_active']);
$defaultDep = $val('departure_at', gmdate('Y-m-d\T10:00', strtotime('+2 days')));
?>
<div class="admin-section-head">
  <p class="small muted" style="margin:0;">Create a departure and generate live seat inventory for the chosen aircraft. Arrival time is calculated from the route duration. All times UTC.</p>
  <a class="btn btn-outline" href="<?= e(url('/admin/flights')) ?>">← Back to flights</a>
</div>

<?php if ($errors): ?>
  <div class="alert alert-error mb-3" role="alert">
    <span class="alert-icon" aria-hidden="true">!</span>
    <div class="grow"><strong>Please correct the highlighted fields.</strong> <?= e(implode(' ', array_slice(array_values($errors), 0, 4))) ?></div>
  </div>
<?php endif; ?>

<form method="post" action="<?= e(url('/admin/flights')) ?>" class="card" data-flight-form novalidate>
  <?= csrf_field() ?>
  <div class="card-head">
    <h2>Flight details</h2>
    <span class="badge badge-gold">Admin · schedule</span>
  </div>
  <div class="card-body">
    <div class="form-grid-3">
      <div class="field">
        <label for="flight_no">Flight number</label>
        <input type="text" id="flight_no" name="flight_no" value="<?= e($val('flight_no')) ?>" required maxlength="10" placeholder="e.g. OA105" style="text-transform:uppercase;" <?= $err('flight_no') ? 'aria-invalid="true"' : '' ?>>
        <?php if ($m = $err('flight_no')): ?><div class="field-error"><?= e($m) ?></div><?php else: ?><div class="field-hint">2–8 characters, e.g. OA105.</div><?php endif; ?>
      </div>
      <div class="field">
        <label for="route_id">Route</label>
        <select id="route_id" name="route_id" required data-route-select <?= $err('route_id') ? 'aria-invalid="true"' : '' ?>>
          <option value="">Select a route…</option>
          <?php foreach ($routes as $r): ?>
            <option value="<?= (int) $r['id'] ?>" data-duration="<?= (int) $r['duration_minutes'] ?>" data-route-label="<?= e((string) $r['origin_iata'] . ' → ' . (string) $r['destination_iata'] . ' · ' . format_duration((int) $r['duration_minutes'])) ?>" <?= $selRoute === (int) $r['id'] ? 'selected' : '' ?>>
              <?= e((string) $r['origin_iata']) ?> → <?= e((string) $r['destination_iata']) ?> · <?= e((string) $r['origin_city']) ?>–<?= e((string) $r['destination_city']) ?> (<?= e(format_duration((int) $r['duration_minutes'])) ?>)
            </option>
          <?php endforeach; ?>
        </select>
        <?php if ($m = $err('route_id')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
      </div>
      <div class="field">
        <label for="aircraft_id">Aircraft</label>
        <select id="aircraft_id" name="aircraft_id" required <?= $err('aircraft_id') ? 'aria-invalid="true"' : '' ?>>
          <option value="">Select an aircraft…</option>
          <?php foreach ($aircraft as $ac): ?>
            <option value="<?= (int) $ac['id'] ?>" <?= $selAircraft === (int) $ac['id'] ? 'selected' : '' ?>>
              <?= e((string) $ac['code']) ?> · <?= e((string) $ac['name']) ?><?= !empty($ac['manufacturer']) ? ' (' . e((string) $ac['manufacturer']) . ')' : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php if ($m = $err('aircraft_id')): ?><div class="field-error"><?= e($m) ?></div><?php else: ?><div class="field-hint">Seats and cabins are generated from this aircraft’s cabin layout.</div><?php endif; ?>
      </div>
      <div class="field">
        <label for="departure_at">Departure date &amp; time (UTC)</label>
        <input type="datetime-local" id="departure_at" name="departure_at" value="<?= e($defaultDep) ?>" required <?= $err('departure_at') ? 'aria-invalid="true"' : '' ?>>
        <?php if ($m = $err('departure_at')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
      </div>
      <div class="field">
        <label for="base_fare">Base fare (USD, adult economy)</label>
        <input type="number" id="base_fare" name="base_fare" value="<?= e($val('base_fare')) ?>" required min="0" max="50000" step="0.01" placeholder="e.g. 289.00" <?= $err('base_fare') ? 'aria-invalid="true"' : '' ?>>
        <?php if ($m = $err('base_fare')): ?><div class="field-error"><?= e($m) ?></div><?php else: ?><div class="field-hint">Fare families multiply this base; taxes and fees are added at checkout.</div><?php endif; ?>
      </div>
      <div class="field">
        <label for="status">Initial status</label>
        <select id="status" name="status">
          <?php foreach ($statuses as $code => $label): ?>
            <option value="<?= e($code) ?>" <?= $selStatus === $code ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="gate">Gate <span class="muted">(optional)</span></label>
        <input type="text" id="gate" name="gate" value="<?= e($val('gate')) ?>" maxlength="10" placeholder="e.g. B12" style="text-transform:uppercase;">
      </div>
      <div class="field">
        <label for="terminal">Terminal <span class="muted">(optional)</span></label>
        <input type="text" id="terminal" name="terminal" value="<?= e($val('terminal')) ?>" maxlength="10" placeholder="e.g. T4" style="text-transform:uppercase;">
      </div>
      <div class="field">
        <label for="delay_minutes">Delay (minutes)</label>
        <input type="number" id="delay_minutes" name="delay_minutes" value="<?= e($val('delay_minutes', '0')) ?>" min="0" max="1440" step="5">
      </div>
    </div>

    <div class="alert alert-info mt-2" role="status" style="margin-bottom:1rem;">
      <span class="alert-icon" aria-hidden="true">🕒</span>
      <div class="grow small"><strong>Arrival estimate:</strong> <span data-arrival-hint>Select a route to see its flight duration.</span></div>
    </div>

    <label class="check" for="is_active">
      <input type="checkbox" id="is_active" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
      <span><strong>Active — open for sale.</strong> Inactive flights stay in the schedule but are hidden from passenger search and cannot be booked.</span>
    </label>
  </div>
  <div class="card-foot flex between items-center flex-wrap gap-sm">
    <a class="btn btn-outline" href="<?= e(url('/admin/flights')) ?>">Cancel</a>
    <button type="submit" class="btn btn-primary btn-lg">Create flight &amp; generate seats</button>
  </div>
</form>
