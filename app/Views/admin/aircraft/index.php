<?php
/**
 * Aircraft configuration (admin only): fleet list + cabin layout editor (add or edit an aircraft).
 *
 * @var array $aircraft  each with cabins[], seat_counts{}, cabin_count, flight_count
 * @var array $old       create-form values after a failed save
 * @var array $errors    create validation errors
 */
$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;
foreach ($aircraft as $ac) {
    if ((int) $ac['id'] === $editId) {
        $editing = $ac;
        break;
    }
}
$isEdit = $editing !== null;
$formAction = $isEdit ? url('/admin/aircraft/' . (int) $editing['id']) : url('/admin/aircraft');

if ($isEdit) {
    $formVals = [
        'code' => (string) $editing['code'],
        'name' => (string) $editing['name'],
        'manufacturer' => (string) ($editing['manufacturer'] ?? ''),
        'description' => (string) ($editing['description'] ?? ''),
        'exit_rows' => (string) ($editing['exit_rows'] ?? ''),
        'extra_legroom_rows' => (string) ($editing['extra_legroom_rows'] ?? ''),
        'is_active' => (int) $editing['is_active'],
    ];
    $cabinRows = [];
    foreach ($editing['cabins'] as $c) {
        $cabinRows[] = [
            'cabin_class' => (string) $c['cabin_class'],
            'name' => (string) ($c['name'] ?? ''),
            'start_row' => (int) $c['start_row'],
            'end_row' => (int) $c['end_row'],
            'columns' => (string) $c['columns'],
        ];
    }
} else {
    $formVals = [
        'code' => (string) ($old['code'] ?? ''),
        'name' => (string) ($old['name'] ?? ''),
        'manufacturer' => (string) ($old['manufacturer'] ?? ''),
        'description' => (string) ($old['description'] ?? ''),
        'exit_rows' => (string) ($old['exit_rows'] ?? ''),
        'extra_legroom_rows' => (string) ($old['extra_legroom_rows'] ?? ''),
        'is_active' => array_key_exists('is_active', $old) ? (int) !empty($old['is_active']) : 1,
    ];
    $cabinRows = [];
    if (!empty($old['cabins']) && is_array($old['cabins'])) {
        foreach ($old['cabins'] as $c) {
            if (!is_array($c)) { continue; }
            $cabinRows[] = [
                'cabin_class' => (string) ($c['cabin_class'] ?? 'economy'),
                'name' => (string) ($c['name'] ?? ''),
                'start_row' => (int) ($c['start_row'] ?? 1),
                'end_row' => (int) ($c['end_row'] ?? 1),
                'columns' => (string) ($c['columns'] ?? 'ABC-DEF'),
            ];
        }
    }
    if (!$cabinRows) {
        $cabinRows = [
            ['cabin_class' => 'business', 'name' => 'Business', 'start_row' => 1, 'end_row' => 2, 'columns' => 'AB-DEF'],
            ['cabin_class' => 'economy', 'name' => 'Economy', 'start_row' => 3, 'end_row' => 12, 'columns' => 'ABC-DEF'],
        ];
    }
}
$classes = ['economy' => 'Economy', 'premium' => 'Premium economy', 'business' => 'Business', 'first' => 'First'];
$cabinRowHtml = static function (array $c, string $idx) use ($classes): string {
    $opts = '';
    foreach ($classes as $code => $label) {
        $opts .= '<option value="' . e($code) . '"' . ($c['cabin_class'] === $code ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $n = is_numeric($idx) ? '[' . $idx . ']' : '[' . $idx . ']';
    return '<div class="cabin-row">'
        . '<div class="field"><label>Cabin class</label><select data-cabin-field="cabin_class" name="cabins' . $n . '[cabin_class]">' . $opts . '</select></div>'
        . '<div class="field"><label>Cabin name</label><input type="text" data-cabin-field="name" name="cabins' . $n . '[name]" value="' . e((string) $c['name']) . '" maxlength="40" placeholder="e.g. Business"></div>'
        . '<div class="field"><label>Start row</label><input type="number" data-cabin-field="start_row" name="cabins' . $n . '[start_row]" value="' . (int) $c['start_row'] . '" min="1" max="99"></div>'
        . '<div class="field"><label>End row</label><input type="number" data-cabin-field="end_row" name="cabins' . $n . '[end_row]" value="' . (int) $c['end_row'] . '" min="1" max="99"></div>'
        . '<div class="field"><label>Columns (e.g. ABC-DEF)</label><input type="text" data-cabin-field="columns" name="cabins' . $n . '[columns]" value="' . e((string) $c['columns']) . '" maxlength="15" style="text-transform:uppercase;"></div>'
        . '<div class="field"><label>&nbsp;</label><button type="button" class="btn btn-sm btn-danger" data-remove-cabin aria-label="Remove cabin section">✕ Remove</button></div>'
        . '</div>';
};
$totalFleetSeats = 0;
foreach ($aircraft as $ac) {
    $totalFleetSeats += array_sum($ac['seat_counts']);
}
?>
<div class="admin-section-head">
  <p class="small muted" style="margin:0;"><?= count($aircraft) ?> aircraft type<?= count($aircraft) === 1 ? '' : 's' ?> · <?= number_format($totalFleetSeats) ?> seats in the configured fleet. Cabin layouts generate seat maps, exit-row and extra-legroom pricing.</p>
  <?php if ($isEdit): ?>
    <a class="btn btn-outline" href="<?= e(url('/admin/aircraft')) ?>">＋ Add a new aircraft instead</a>
  <?php endif; ?>
</div>

<div class="admin-section">
  <form method="post" action="<?= e($formAction) ?>" class="card" data-aircraft-form novalidate id="aircraft-editor">
    <?= csrf_field() ?>
    <div class="card-head">
      <h2><?= $isEdit ? 'Edit aircraft ' . e((string) $editing['code']) : 'Add a new aircraft type' ?></h2>
      <span class="badge badge-gold">Admin · fleet</span>
    </div>
    <div class="card-body">
      <?php if (!$isEdit && $errors): ?>
        <div class="alert alert-error mb-2" role="alert">
          <span class="alert-icon" aria-hidden="true">!</span>
          <div class="grow"><strong>Aircraft not saved.</strong> <?= e(implode(' ', array_values($errors))) ?></div>
        </div>
      <?php endif; ?>
      <?php if ($isEdit && (int) $editing['flight_count'] > 0): ?>
        <div class="alert alert-info mb-2" role="status">
          <span class="alert-icon" aria-hidden="true">ℹ</span>
          <div class="grow small">This aircraft is used by <strong><?= (int) $editing['flight_count'] ?></strong> scheduled flight(s). Cabin changes affect seat maps only for flights that have no seats held or sold.</div>
        </div>
      <?php endif; ?>

      <div class="form-grid-4">
        <div class="field">
          <label for="ac-code">Aircraft code</label>
          <input type="text" id="ac-code" name="code" value="<?= e((string) $formVals['code']) ?>" required maxlength="10" placeholder="e.g. A20N" style="text-transform:uppercase;" autocomplete="off">
          <div class="field-hint">Uppercase letters/digits, 2–10 characters.</div>
        </div>
        <div class="field">
          <label for="ac-name">Name</label>
          <input type="text" id="ac-name" name="name" value="<?= e((string) $formVals['name']) ?>" required maxlength="80" placeholder="e.g. Airbus A320neo">
        </div>
        <div class="field">
          <label for="ac-maker">Manufacturer</label>
          <input type="text" id="ac-maker" name="manufacturer" value="<?= e((string) $formVals['manufacturer']) ?>" maxlength="60" placeholder="e.g. Airbus">
        </div>
        <div class="field">
          <label for="ac-active">Status</label>
          <label class="check" for="ac-active" style="margin-top:.55rem;">
            <input type="checkbox" id="ac-active" name="is_active" value="1" <?= (int) $formVals['is_active'] ? 'checked' : '' ?>>
            <span>Active — available for scheduling</span>
          </label>
        </div>
      </div>

      <div class="form-grid">
        <div class="field">
          <label for="ac-exit">Exit rows <span class="muted">(comma-separated row numbers)</span></label>
          <input type="text" id="ac-exit" name="exit_rows" value="<?= e((string) $formVals['exit_rows']) ?>" placeholder="e.g. 12,13" autocomplete="off">
          <div class="field-hint">Rows priced as exit-row seats (priority over extra-legroom).</div>
        </div>
        <div class="field">
          <label for="ac-extra">Extra-legroom rows</label>
          <input type="text" id="ac-extra" name="extra_legroom_rows" value="<?= e((string) $formVals['extra_legroom_rows']) ?>" placeholder="e.g. 10,11" autocomplete="off">
          <div class="field-hint">The last row of the aircraft is always treated as restricted.</div>
        </div>
      </div>
      <div class="field">
        <label for="ac-desc">Description <span class="muted">(optional)</span></label>
        <input type="text" id="ac-desc" name="description" value="<?= e((string) $formVals['description']) ?>" maxlength="255" placeholder="Short description shown internally">
      </div>

      <div class="card-head" style="padding:0;border:0;margin:1rem 0 .4rem;">
        <h3 style="margin:0;font-size:1rem;">Cabin sections</h3>
        <button type="button" class="btn btn-sm btn-outline" data-add-cabin>＋ Add cabin section</button>
      </div>
      <p class="small muted" style="margin:0 0 .7rem;">Rows run from <em>start</em> to <em>end</em> inclusive. Columns use letters with a dash for the aisle, e.g. <code>ABC-DEF</code> (3-3) or <code>AB-DEF</code> (2-3).</p>
      <div data-cabins>
        <?php foreach ($cabinRows as $i => $c): ?>
          <?= $cabinRowHtml($c, (string) $i) ?>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="card-foot flex between items-center flex-wrap gap-sm">
      <?php if ($isEdit): ?>
        <a class="btn btn-outline" href="<?= e(url('/admin/aircraft')) ?>">Cancel edit</a>
      <?php else: ?>
        <span class="small muted">Seat maps for new flights are generated from these sections.</span>
      <?php endif; ?>
      <button type="submit" class="btn btn-primary btn-lg"><?= $isEdit ? 'Save aircraft changes' : 'Add aircraft to fleet' ?></button>
    </div>
  </form>

  <template id="cabin-row-template">
    <?= $cabinRowHtml(['cabin_class' => 'economy', 'name' => 'Economy', 'start_row' => 1, 'end_row' => 10, 'columns' => 'ABC-DEF'], '__i__') ?>
  </template>
</div>

<div class="admin-section-head">
  <h2>Fleet</h2>
  <span class="small muted">Cabin maps are generated from the configuration</span>
</div>

<?php if (!$aircraft): ?>
  <div class="card no-results">
    <div class="big" aria-hidden="true">▭</div>
    <h2 class="mb-1">No aircraft configured</h2>
    <p class="muted">Add an aircraft type above to start scheduling flights.</p>
  </div>
<?php else: ?>
  <div class="grid" style="gap:.9rem;">
    <?php foreach ($aircraft as $ac):
        $aid = (int) $ac['id'];
        $isActive = (bool) $ac['is_active'];
        $seats = array_sum($ac['seat_counts']);
        $isEditingThis = $isEdit && (int) $editing['id'] === $aid;
    ?>
      <article class="card" style="<?= $isEditingThis ? 'border-color:var(--navy);box-shadow:0 0 0 2px var(--navy) inset;' : '' ?>">
        <div class="card-body" style="padding:1.05rem 1.2rem;">
          <div class="flex between items-start flex-wrap gap-sm">
            <div style="min-width:0;">
              <div class="flex items-center gap-sm flex-wrap">
                <span class="badge badge-outline" style="font-weight:800;font-size:.82rem;"><?= e((string) $ac['code']) ?></span>
                <strong style="font-size:1.08rem;color:var(--navy);"><?= e((string) $ac['name']) ?></strong>
                <?php if (!empty($ac['manufacturer'])): ?><span class="small muted"><?= e((string) $ac['manufacturer']) ?></span><?php endif; ?>
                <span class="badge <?= $isActive ? 'badge-green' : 'badge-slate' ?>"><?= $isActive ? 'Active' : 'Inactive' ?></span>
                <span class="badge badge-gold"><?= number_format($seats) ?> seats</span>
                <span class="badge badge-sky"><?= (int) $ac['flight_count'] ?> flight<?= (int) $ac['flight_count'] === 1 ? '' : 's' ?></span>
              </div>
              <?php if (!empty($ac['description'])): ?><div class="small muted mt-1"><?= e((string) $ac['description']) ?></div><?php endif; ?>
              <div class="small muted mt-1">
                <?php if ((string) ($ac['exit_rows'] ?? '') !== ''): ?><span style="margin-right:.8rem;">Exit rows: <strong style="color:var(--navy);"><?= e((string) $ac['exit_rows']) ?></strong></span><?php endif; ?>
                <?php if ((string) ($ac['extra_legroom_rows'] ?? '') !== ''): ?><span>Extra-legroom rows: <strong style="color:var(--navy);"><?= e((string) $ac['extra_legroom_rows']) ?></strong></span><?php endif; ?>
              </div>
            </div>
            <div class="flex items-center gap-sm flex-wrap">
              <a class="btn btn-sm <?= $isEditingThis ? 'btn-navy' : 'btn-outline' ?>" href="<?= e(url('/admin/aircraft', ['edit' => $aid]) . '#aircraft-editor') ?>"><?= $isEditingThis ? 'Editing…' : 'Edit layout' ?></a>
              <form method="post" action="<?= e(url('/admin/aircraft/' . $aid . '/toggle')) ?>" class="inline-form" data-confirm="<?= $isActive ? 'Deactivate' : 'Activate' ?> aircraft <?= e((string) $ac['code']) ?>?">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-sm btn-outline"><?= $isActive ? 'Deactivate' : 'Activate' ?></button>
              </form>
            </div>
          </div>

          <div class="table-wrap mt-2" style="border:1px solid var(--line-2);border-radius:10px;">
            <table class="table">
              <thead>
                <tr><th>Cabin section</th><th>Class</th><th>Rows</th><th>Columns</th><th class="text-right">Seats</th></tr>
              </thead>
              <tbody>
                <?php if (!$ac['cabins']): ?>
                  <tr><td colspan="5" class="small muted">No cabin sections configured. Edit this aircraft to add one.</td></tr>
                <?php else: foreach ($ac['cabins'] as $c):
                    $rows = max(0, (int) $c['end_row'] - (int) $c['start_row'] + 1);
                    $letters = strlen(str_replace('-', '', (string) $c['columns']));
                ?>
                  <tr>
                    <td><strong style="color:var(--navy);"><?= e((string) ($c['name'] ?: title_case((string) $c['cabin_class']))) ?></strong></td>
                    <td><span class="badge badge-sky"><?= e($classes[$c['cabin_class']] ?? title_case((string) $c['cabin_class'])) ?></span></td>
                    <td><?= (int) $c['start_row'] ?>–<?= (int) $c['end_row'] ?> <span class="muted small">(<?= $rows ?> rows)</span></td>
                    <td><code><?= e((string) $c['columns']) ?></code> <span class="muted small">(<?= $letters ?> abreast)</span></td>
                    <td class="text-right"><strong><?= $rows * $letters ?></strong></td>
                  </tr>
                <?php endforeach; endif; ?>
              </tbody>
            </table>
          </div>
          <?php if ($ac['seat_counts']): ?>
            <div class="flex gap-sm flex-wrap mt-1">
              <?php foreach ($ac['seat_counts'] as $cls => $cnt): ?>
                <span class="badge badge-slate"><?= e($classes[$cls] ?? title_case((string) $cls)) ?>: <?= (int) $cnt ?> seats</span>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
