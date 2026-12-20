<?php
/**
 * Edit flight (admin only): details, status, delay, gate/terminal, active flag, cabin inventory summary.
 *
 * @var array $flight
 * @var array $routes
 * @var array $aircraft
 * @var array $cabinStats  [{cabin_class,total,available_count,held_count,occupied_count}]
 * @var array $old
 * @var array $errors
 * @var string $mode
 */
$fid = (int) $flight['id'];
$hasOld = !empty($old);
$val = static function (string $key, string $default = '') use ($old, $hasOld): string {
    return $hasOld && array_key_exists($key, $old) ? (string) $old[$key] : $default;
};
$err = static function (string $key) use ($errors): ?string {
    return isset($errors[$key]) ? (string) $errors[$key] : null;
};
$statuses = ['scheduled' => 'Scheduled', 'delayed' => 'Delayed', 'boarding' => 'Boarding', 'departed' => 'Departed', 'arrived' => 'Arrived', 'cancelled' => 'Cancelled'];
$depDefault = str_replace(' ', 'T', substr((string) $flight['departure_at'], 0, 16));
$depVal = str_replace(' ', 'T', substr($val('departure_at', $depDefault), 0, 16));
$selRoute = (int) $val('route_id', (string) $flight['route_id']);
$selAircraft = (int) $val('aircraft_id', (string) $flight['aircraft_id']);
$selStatus = $val('status', (string) $flight['status']);
$isActive = $hasOld && array_key_exists('is_active', $old) ? !empty($old['is_active']) : (bool) $flight['is_active'];
$totalSeats = 0; $totalAvail = 0; $totalHeld = 0; $totalOcc = 0;
foreach ($cabinStats as $cs) {
    $totalSeats += (int) $cs['total'];
    $totalAvail += (int) $cs['available_count'];
    $totalHeld += (int) $cs['held_count'];
    $totalOcc += (int) $cs['occupied_count'];
}
$hasBookings = $totalOcc > 0 || $totalHeld > 0;
?>
<div class="admin-section-head">
  <div>
    <p class="small muted" style="margin:0;">Editing <strong><?= e((string) $flight['flight_no']) ?></strong> · <?= e((string) ($flight['origin_iata'] ?? '')) ?> → <?= e((string) ($flight['destination_iata'] ?? '')) ?>. All times UTC.</p>
  </div>
  <div class="flex gap-sm flex-wrap">
    <a class="btn btn-outline" href="<?= e(url('/admin/flights')) ?>">← Back to flights</a>
    <a class="btn btn-ghost" href="<?= e(url('/flight-status', ['q' => (string) $flight['flight_no']])) ?>" target="_blank" rel="noopener">Passenger status view ↗</a>
  </div>
</div>

<?php if ($errors): ?>
  <div class="alert alert-error mb-3" role="alert">
    <span class="alert-icon" aria-hidden="true">!</span>
    <div class="grow"><strong>Please correct the highlighted fields.</strong> <?= e(implode(' ', array_slice(array_values($errors), 0, 4))) ?></div>
  </div>
<?php endif; ?>

<div class="detail-grid" style="grid-template-columns: minmax(0, 1fr) 340px;align-items:start;">
  <form method="post" action="<?= e(url('/admin/flights/' . $fid)) ?>" class="card" data-flight-form novalidate style="margin:0;">
    <?= csrf_field() ?>
    <div class="card-head">
      <h2>Flight details</h2>
      <span class="badge badge-gold">Flight #<?= $fid ?></span>
    </div>
    <div class="card-body">
      <div class="form-grid-3">
        <div class="field">
          <label for="flight_no">Flight number</label>
          <input type="text" id="flight_no" name="flight_no" value="<?= e($val('flight_no', (string) $flight['flight_no'])) ?>" required maxlength="10" style="text-transform:uppercase;" <?= $err('flight_no') ? 'aria-invalid="true"' : '' ?>>
          <?php if ($m = $err('flight_no')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
        </div>
        <div class="field">
          <label for="route_id">Route</label>
          <select id="route_id" name="route_id" required data-route-select <?= $err('route_id') ? 'aria-invalid="true"' : '' ?>>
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
            <?php foreach ($aircraft as $ac): ?>
              <option value="<?= (int) $ac['id'] ?>" <?= $selAircraft === (int) $ac['id'] ? 'selected' : '' ?>>
                <?= e((string) $ac['code']) ?> · <?= e((string) $ac['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <?php if ($m = $err('aircraft_id')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
          <?php if ($hasBookings): ?><div class="field-hint">Aircraft is locked while seats are held or sold on this flight.</div><?php endif; ?>
        </div>
        <div class="field">
          <label for="departure_at">Departure date &amp; time (UTC)</label>
          <input type="datetime-local" id="departure_at" name="departure_at" value="<?= e($depVal) ?>" required <?= $err('departure_at') ? 'aria-invalid="true"' : '' ?>>
          <?php if ($m = $err('departure_at')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
        </div>
        <div class="field">
          <label for="base_fare">Base fare (USD, adult economy)</label>
          <input type="number" id="base_fare" name="base_fare" value="<?= e($val('base_fare', (string) $flight['base_fare'])) ?>" required min="0" max="50000" step="0.01" <?= $err('base_fare') ? 'aria-invalid="true"' : '' ?>>
          <?php if ($m = $err('base_fare')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
        </div>
        <div class="field">
          <label for="status">Status</label>
          <select id="status" name="status">
            <?php foreach ($statuses as $code => $label): ?>
              <option value="<?= e($code) ?>" <?= $selStatus === $code ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="field-hint">Setting <strong>Cancelled</strong> hides the flight from search; existing bookings are refundable.</div>
        </div>
        <div class="field">
          <label for="gate">Gate</label>
          <input type="text" id="gate" name="gate" value="<?= e($val('gate', (string) ($flight['gate'] ?? ''))) ?>" maxlength="10" style="text-transform:uppercase;" placeholder="e.g. B12">
        </div>
        <div class="field">
          <label for="terminal">Terminal</label>
          <input type="text" id="terminal" name="terminal" value="<?= e($val('terminal', (string) ($flight['terminal'] ?? ''))) ?>" maxlength="10" style="text-transform:uppercase;" placeholder="e.g. T4">
        </div>
        <div class="field">
          <label for="delay_minutes">Delay (minutes)</label>
          <input type="number" id="delay_minutes" name="delay_minutes" value="<?= e($val('delay_minutes', (string) (int) $flight['delay_minutes'])) ?>" min="0" max="1440" step="5">
        </div>
      </div>

      <div class="alert alert-info mt-2" role="status" style="margin-bottom:1rem;">
        <span class="alert-icon" aria-hidden="true">🕒</span>
        <div class="grow small"><strong>Arrival:</strong> <span data-arrival-hint>Select a route to see its flight duration.</span> Currently arrives <?= e(format_datetime($flight['arrival_at'], 'D d M Y, H:i')) ?>.</div>
      </div>

      <label class="check" for="is_active">
        <input type="checkbox" id="is_active" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
        <span><strong>Active — open for sale.</strong> Inactive flights stay in the schedule but are hidden from passenger search.</span>
      </label>
    </div>
    <div class="card-foot flex between items-center flex-wrap gap-sm">
      <button type="submit" class="btn btn-primary btn-lg">Save changes</button>
      <span class="small muted">Every change is written to the immutable audit trail.</span>
    </div>
  </form>

  <aside class="grid" style="gap:1rem;" aria-label="Inventory and actions">
    <div class="card">
      <div class="card-head">
        <h2>Seat inventory</h2>
        <span class="badge <?= $totalAvail > 0 ? 'badge-green' : 'badge-red' ?>"><?= $totalAvail ?> available</span>
      </div>
      <div class="card-body" style="padding-top:.5rem;">
        <?php if (!$cabinStats): ?>
          <p class="small muted">No seat rows found for this flight.</p>
        <?php else: ?>
          <?php foreach ($cabinStats as $cs):
              $ct = max(1, (int) $cs['total']);
              $occPct = (int) round((int) $cs['occupied_count'] / $ct * 100);
              $heldPct = (int) round((int) $cs['held_count'] / $ct * 100);
          ?>
            <div style="padding:.5rem 0;border-bottom:1px dashed var(--line-2);">
              <div class="flex between items-center small">
                <strong style="color:var(--navy);"><?= e(cabin_label((string) $cs['cabin_class'])) ?></strong>
                <span class="muted"><?= (int) $cs['occupied_count'] ?> sold · <?= (int) $cs['held_count'] ?> held · <?= (int) $cs['available_count'] ?> free</span>
              </div>
              <div style="height:8px;border-radius:99px;background:var(--green-50);overflow:hidden;display:flex;margin-top:.35rem;" role="img" aria-label="<?= $occPct ?>% sold, <?= $heldPct ?>% held">
                <span style="display:block;height:100%;width:<?= $occPct ?>%;background:var(--navy);"></span>
                <span style="display:block;height:100%;width:<?= $heldPct ?>%;background:var(--gold);"></span>
              </div>
              <div class="tiny muted mt-1"><?= (int) $cs['total'] ?> seats · <?= 100 - $occPct - $heldPct ?>% available</div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
        <div class="flex between small mt-1" style="padding-top:.3rem;">
          <span class="muted">Total seats</span><strong style="color:var(--navy);"><?= $totalSeats ?></strong>
        </div>
        <div class="flex justify-between small" style="display:flex;justify-content:space-between;">
          <span class="muted">Occupied / held / available</span>
          <strong style="color:var(--navy);"><?= $totalOcc ?> / <?= $totalHeld ?> / <?= $totalAvail ?></strong>
        </div>
      </div>
    </div>

    <div class="card card-pad small">
      <div class="uppercase muted mb-1">Operational notes</div>
      <ul style="margin:0;padding-left:1.1rem;" class="muted">
        <li>Changing the departure time is blocked if it moves into the past.</li>
        <li>Seat inventory is regenerated only when no seats are held or sold.</li>
        <li>Mark a flight <strong>Cancelled</strong> to trigger passenger refund options.</li>
        <li>Passengers see status, delay, gate and terminal instantly on the public flight-status page.</li>
        <li>All times are in UTC.</li>
      </ul>
    </div>

    <?php if (!$hasBookings): ?>
      <div class="card card-pad">
        <div class="uppercase muted mb-1">Danger zone</div>
        <p class="small muted mb-2">This flight has no bookings or held seats. Deleting removes it and its seat inventory permanently.</p>
        <form method="post" action="<?= e(url('/admin/flights/' . $fid . '/delete')) ?>" data-confirm="Delete flight <?= e((string) $flight['flight_no']) ?> permanently? This cannot be undone.">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-danger btn-block">Delete this flight</button>
        </form>
      </div>
    <?php else: ?>
      <div class="card card-pad small muted">
        This flight has <?= $totalOcc ?> sold and <?= $totalHeld ?> held seat(s), so it cannot be deleted. Set its status to <strong>Cancelled</strong> or untick <strong>Active</strong> instead.
      </div>
    <?php endif; ?>
  </aside>
</div>
