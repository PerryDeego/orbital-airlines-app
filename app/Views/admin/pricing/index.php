<?php
/**
 * Pricing & revenue console: fare families, ancillaries, taxes, promotions and global settings.
 *
 * @var string $tab
 * @var array $families
 * @var array $ancillaries
 * @var array $taxes
 * @var array $promos
 * @var array $rates       [CUR => rate]
 * @var array $taxParams   ['international' => [...], 'domestic' => [...]]
 */
$tabs = [
    'fares'       => 'Fare families',
    'ancillaries' => 'Ancillaries',
    'taxes'       => 'Taxes & charges',
    'promos'      => 'Promotions',
    'settings'    => 'Currencies & settings',
];
$classes = ['economy' => 'Economy', 'premium' => 'Premium economy', 'business' => 'Business', 'first' => 'First'];
$dtLocal = static function (?string $v): string {
    return $v ? str_replace(' ', 'T', substr($v, 0, 16)) : '';
};
$currencyMeta = ['USD' => ['$', 'US Dollar'], 'EUR' => ['€', 'Euro'], 'GBP' => ['£', 'British Pound'], 'NGN' => ['₦', 'Nigerian Naira'], 'JMD' => ['J$', 'Jamaican Dollar'], 'CAD' => ['C$', 'Canadian Dollar'], 'AED' => ['د.إ', 'UAE Dirham'], 'JPY' => ['¥', 'Japanese Yen']];
$settingFields = [
    ['fuel_surcharge_per_segment', 'Fuel surcharge (USD per segment, per adult/child)', 'number', '0.01', '38.00'],
    ['standard_seat_price', 'Standard seat price (USD)', 'number', '0.01', '14.00'],
    ['extra_legroom_price', 'Extra-legroom seat price (USD)', 'number', '0.01', '32.00'],
    ['exit_row_price', 'Exit-row seat price (USD)', 'number', '0.01', '24.00'],
    ['restricted_seat_price', 'Restricted (last row) seat price (USD)', 'number', '0.01', '9.00'],
    ['child_fare_factor', 'Child fare factor (share of adult fare)', 'number', '0.01', '0.75'],
    ['infant_fare_factor', 'Infant fare factor (share of adult fare)', 'number', '0.01', '0.10'],
    ['hold_minutes', 'Seat hold duration (minutes)', 'number', '1', '15'],
    ['checkin_open_hours', 'Online check-in opens (hours before departure)', 'number', '1', '48'],
    ['checkin_close_minutes', 'Online check-in closes (minutes before departure)', 'number', '1', '60'],
    ['max_passengers', 'Maximum passengers per booking', 'number', '1', '9'],
    ['loyalty_points_per_usd', 'Orbital Miles earned per USD', 'number', '1', '5'],
    ['points_per_usd_redeem', 'Orbital Miles needed per USD redeemed', 'number', '1', '100'],
    ['cancellation_window_full_refund', 'Full-refund window (hours after booking, for US-touching trips)', 'number', '1', '24'],
];
$promoActive = static function (array $p): array {
    $now = gmdate('Y-m-d H:i:s');
    if (!(int) $p['is_active']) { return ['badge-slate', 'Inactive']; }
    if ($p['valid_from'] && $p['valid_from'] > $now) { return ['badge-sky', 'Scheduled']; }
    if ($p['valid_until'] && $p['valid_until'] < $now) { return ['badge-red', 'Expired']; }
    if ($p['usage_limit'] !== null && (int) $p['used_count'] >= (int) $p['usage_limit']) { return ['badge-amber', 'Limit reached']; }
    return ['badge-green', 'Live'];
};
?>
<div class="admin-tabs" role="tablist" aria-label="Pricing sections">
  <?php foreach ($tabs as $code => $label): ?>
    <a href="<?= e(url('/admin/pricing', ['tab' => $code])) ?>" class="<?= $tab === $code ? 'is-active' : '' ?>" role="tab" aria-selected="<?= $tab === $code ? 'true' : 'false' ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>
<p class="small muted" style="margin-top:-.5rem;margin-bottom:1.1rem;">
  Changes take effect immediately for new quotes, the browser price calculator and the booking engine. Every change is recorded in the immutable audit trail. Prices are stored in USD and converted for display only.
</p>

<?php if ($tab === 'fares'): ?>
  <!-- ============================================================ FARE FAMILIES -->
  <div class="alert alert-info mb-3" role="note">
    <span class="alert-icon" aria-hidden="true">＄</span>
    <div class="grow small">
      <strong>How fares are calculated:</strong> adult fare = flight base fare × fare family multiplier, rounded per passenger. Child and infant fares use the factors in
      <a href="<?= e(url('/admin/pricing', ['tab' => 'settings'])) ?>">Currencies &amp; settings</a>. Taxes and the fuel surcharge are added on top, then promotions apply to the fare subtotal.
    </div>
  </div>
  <div class="grid" style="gap:.7rem;">
    <?php foreach ($families as $fam):
        $fid = (int) $fam['id'];
    ?>
      <details class="audit-row">
        <summary>
          <span class="badge badge-outline" style="font-weight:800;"><?= e((string) $fam['code']) ?></span>
          <strong style="color:var(--navy);"><?= e((string) $fam['name']) ?></strong>
          <span class="badge badge-sky"><?= e($classes[$fam['cabin_class']] ?? title_case((string) $fam['cabin_class'])) ?></span>
          <span class="badge badge-gold">× <?= number_format((float) $fam['price_multiplier'], 2) ?> base fare</span>
          <span class="small muted"><?= (int) $fam['hand_baggage_kg'] ?> kg hand · <?= (int) $fam['checked_baggage_pieces'] ?> × <?= (int) $fam['checked_baggage_kg'] ?> kg checked</span>
          <span class="badge <?= $fam['refundable'] ? 'badge-green' : 'badge-slate' ?>"><?= $fam['refundable'] ? 'Refundable' : 'Non-refundable' ?></span>
          <span class="badge <?= (int) $fam['is_active'] ? 'badge-green' : 'badge-slate' ?>"><?= (int) $fam['is_active'] ? 'Active' : 'Inactive' ?></span>
          <span class="small muted" style="margin-left:auto;">Edit ▾</span>
        </summary>
        <div class="audit-body">
          <form method="post" action="<?= e(url('/admin/pricing/fares/' . $fid)) ?>" novalidate>
            <?= csrf_field() ?>
            <div class="form-grid-4">
              <div class="field">
                <label for="f<?= $fid ?>-name">Display name</label>
                <input type="text" id="f<?= $fid ?>-name" name="name" value="<?= e((string) $fam['name']) ?>" required maxlength="60">
              </div>
              <div class="field">
                <label for="f<?= $fid ?>-mult">Price multiplier</label>
                <input type="number" id="f<?= $fid ?>-mult" name="price_multiplier" value="<?= e(number_format((float) $fam['price_multiplier'], 2, '.', '')) ?>" required min="0.5" max="10" step="0.01">
                <div class="field-hint">1.00 = base fare. Between 0.50 and 10.00.</div>
              </div>
              <div class="field">
                <label for="f<?= $fid ?>-refundfee">Refund fee (USD per passenger)</label>
                <input type="number" id="f<?= $fid ?>-refundfee" name="refund_fee" value="<?= e(number_format((float) $fam['refund_fee'], 2, '.', '')) ?>" min="0" step="0.01">
              </div>
              <div class="field">
                <label for="f<?= $fid ?>-changefee">Change fee (USD per passenger)</label>
                <input type="number" id="f<?= $fid ?>-changefee" name="change_fee" value="<?= e(number_format((float) $fam['change_fee'], 2, '.', '')) ?>" min="0" step="0.01">
              </div>
              <div class="field span-2">
                <label for="f<?= $fid ?>-desc">Description</label>
                <input type="text" id="f<?= $fid ?>-desc" name="description" value="<?= e((string) $fam['description']) ?>" maxlength="255">
              </div>
              <div class="field">
                <label for="f<?= $fid ?>-hand">Hand baggage (kg)</label>
                <input type="number" id="f<?= $fid ?>-hand" name="hand_baggage_kg" value="<?= (int) $fam['hand_baggage_kg'] ?>" min="0" max="30" step="1">
              </div>
              <div class="field">
                <label for="f<?= $fid ?>-pieces">Checked bags (pieces)</label>
                <input type="number" id="f<?= $fid ?>-pieces" name="checked_baggage_pieces" value="<?= (int) $fam['checked_baggage_pieces'] ?>" min="0" max="5" step="1">
              </div>
              <div class="field">
                <label for="f<?= $fid ?>-bagkg">Checked bag weight (kg each)</label>
                <input type="number" id="f<?= $fid ?>-bagkg" name="checked_baggage_kg" value="<?= (int) $fam['checked_baggage_kg'] ?>" min="0" max="50" step="1">
              </div>
              <div class="field">
                <label>Inclusions</label>
                <div class="flex gap-sm flex-wrap" style="padding-top:.35rem;">
                  <label class="check" for="f<?= $fid ?>-seatinc"><input type="checkbox" id="f<?= $fid ?>-seatinc" name="seat_selection_included" value="1" <?= (int) $fam['seat_selection_included'] ? 'checked' : '' ?>><span>Seat selection included</span></label>
                  <label class="check" for="f<?= $fid ?>-lounge"><input type="checkbox" id="f<?= $fid ?>-lounge" name="lounge_included" value="1" <?= (int) $fam['lounge_included'] ? 'checked' : '' ?>><span>Lounge access</span></label>
                </div>
              </div>
            </div>
            <div class="flex between items-center flex-wrap gap-sm mt-1">
              <div class="flex gap-lg flex-wrap">
                <label class="check" for="f<?= $fid ?>-refundable"><input type="checkbox" id="f<?= $fid ?>-refundable" name="refundable" value="1" <?= (int) $fam['refundable'] ? 'checked' : '' ?>><span>Refundable fare</span></label>
                <label class="check" for="f<?= $fid ?>-active"><input type="checkbox" id="f<?= $fid ?>-active" name="is_active" value="1" <?= (int) $fam['is_active'] ? 'checked' : '' ?>><span>Available for sale</span></label>
              </div>
              <button type="submit" class="btn btn-navy btn-sm">Save fare family</button>
            </div>
          </form>
        </div>
      </details>
    <?php endforeach; ?>
  </div>

<?php elseif ($tab === 'ancillaries'): ?>
  <!-- ============================================================ ANCILLARIES -->
  <div class="alert alert-info mb-3" role="note">
    <span class="alert-icon" aria-hidden="true">🧳</span>
    <div class="grow small"><strong>Extras are sold per booking</strong> at the price below, up to the maximum quantity. Inactive extras disappear from checkout immediately.</div>
  </div>
  <div class="anc-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:1rem;">
    <?php foreach ($ancillaries as $anc):
        $aid = (int) $anc['id'];
    ?>
      <form method="post" action="<?= e(url('/admin/pricing/ancillaries/' . $aid)) ?>" class="card" novalidate style="margin:0;">
        <?= csrf_field() ?>
        <div class="card-head">
          <h2 style="font-size:1rem;"><?= e((string) $anc['name']) ?></h2>
          <span class="badge badge-outline"><?= e(title_case((string) $anc['category'])) ?></span>
        </div>
        <div class="card-body">
          <div class="form-grid">
            <div class="field span-2">
              <label for="a<?= $aid ?>-name">Name</label>
              <input type="text" id="a<?= $aid ?>-name" name="name" value="<?= e((string) $anc['name']) ?>" required maxlength="80">
            </div>
            <div class="field span-2">
              <label for="a<?= $aid ?>-desc">Description</label>
              <input type="text" id="a<?= $aid ?>-desc" name="description" value="<?= e((string) $anc['description']) ?>" maxlength="255">
            </div>
            <div class="field">
              <label for="a<?= $aid ?>-price">Price (USD)</label>
              <input type="number" id="a<?= $aid ?>-price" name="price" value="<?= e(number_format((float) $anc['price'], 2, '.', '')) ?>" required min="0" max="5000" step="0.01">
            </div>
            <div class="field">
              <label for="a<?= $aid ?>-max">Max quantity</label>
              <input type="number" id="a<?= $aid ?>-max" name="max_qty" value="<?= (int) $anc['max_qty'] ?>" required min="1" max="20" step="1">
            </div>
            <div class="field span-2">
              <label for="a<?= $aid ?>-unit">Unit label</label>
              <input type="text" id="a<?= $aid ?>-unit" name="unit_label" value="<?= e((string) $anc['unit_label']) ?>" maxlength="40" placeholder="e.g. per booking, per bag">
            </div>
          </div>
          <label class="check" for="a<?= $aid ?>-active" style="margin-top:.3rem;">
            <input type="checkbox" id="a<?= $aid ?>-active" name="is_active" value="1" <?= (int) $anc['is_active'] ? 'checked' : '' ?>>
            <span>Available at checkout</span>
          </label>
        </div>
        <div class="card-foot flex between items-center gap-sm">
          <span class="small muted">Code: <code><?= e((string) $anc['code']) ?></code></span>
          <button type="submit" class="btn btn-navy btn-sm">Save extra</button>
        </div>
      </form>
    <?php endforeach; ?>
  </div>

<?php elseif ($tab === 'taxes'): ?>
  <!-- ============================================================ TAXES -->
  <div class="detail-grid" style="grid-template-columns:minmax(0,1fr) 360px;align-items:start;">
    <div class="grid" style="gap:.7rem;">
      <?php if (!$taxes): ?>
        <div class="card no-results"><p class="muted mb-0">No taxes or charges configured. Add your first one on the right.</p></div>
      <?php endif; ?>
      <?php foreach ($taxes as $t):
          $tid = (int) $t['id'];
      ?>
        <details class="audit-row">
          <summary>
            <span class="badge badge-outline" style="font-weight:800;"><?= e((string) $t['code']) ?></span>
            <strong style="color:var(--navy);"><?= e((string) $t['name']) ?></strong>
            <span class="badge badge-gold"><?= $t['type'] === 'percent' ? number_format((float) $t['amount'], 2) . '%' : e(format_money((float) $t['amount'])) ?></span>
            <span class="badge badge-sky"><?= e(title_case((string) $t['applies_to'])) ?></span>
            <span class="small muted">Jurisdiction: <?= e((string) $t['jurisdiction']) ?></span>
            <span class="badge <?= (int) $t['is_active'] ? 'badge-green' : 'badge-slate' ?>"><?= (int) $t['is_active'] ? 'Active' : 'Inactive' ?></span>
            <span class="small muted" style="margin-left:auto;">Edit ▾</span>
          </summary>
          <div class="audit-body">
            <form method="post" action="<?= e(url('/admin/pricing/taxes/' . $tid)) ?>" novalidate>
              <?= csrf_field() ?>
              <div class="form-grid-4">
                <div class="field">
                  <label for="t<?= $tid ?>-code">Code</label>
                  <input type="text" id="t<?= $tid ?>-code" name="code" value="<?= e((string) $t['code']) ?>" required maxlength="12" style="text-transform:uppercase;">
                </div>
                <div class="field span-2">
                  <label for="t<?= $tid ?>-name">Name</label>
                  <input type="text" id="t<?= $tid ?>-name" name="name" value="<?= e((string) $t['name']) ?>" required maxlength="80">
                </div>
                <div class="field">
                  <label for="t<?= $tid ?>-jur">Jurisdiction</label>
                  <input type="text" id="t<?= $tid ?>-jur" name="jurisdiction" value="<?= e((string) $t['jurisdiction']) ?>" maxlength="40" style="text-transform:uppercase;">
                </div>
                <div class="field">
                  <label for="t<?= $tid ?>-type">Type</label>
                  <select id="t<?= $tid ?>-type" name="type">
                    <option value="fixed" <?= $t['type'] === 'fixed' ? 'selected' : '' ?>>Fixed amount (USD per passenger)</option>
                    <option value="percent" <?= $t['type'] === 'percent' ? 'selected' : '' ?>>Percentage of fare</option>
                  </select>
                </div>
                <div class="field">
                  <label for="t<?= $tid ?>-amount">Amount</label>
                  <input type="number" id="t<?= $tid ?>-amount" name="amount" value="<?= e(number_format((float) $t['amount'], 2, '.', '')) ?>" required min="0" step="0.01">
                </div>
                <div class="field">
                  <label for="t<?= $tid ?>-applies">Applies to</label>
                  <select id="t<?= $tid ?>-applies" name="applies_to">
                    <option value="all" <?= $t['applies_to'] === 'all' ? 'selected' : '' ?>>All flights</option>
                    <option value="international" <?= $t['applies_to'] === 'international' ? 'selected' : '' ?>>International only</option>
                    <option value="domestic" <?= $t['applies_to'] === 'domestic' ? 'selected' : '' ?>>Domestic only</option>
                  </select>
                </div>
                <div class="field">
                  <label>Status</label>
                  <label class="check" for="t<?= $tid ?>-active" style="padding-top:.3rem;"><input type="checkbox" id="t<?= $tid ?>-active" name="is_active" value="1" <?= (int) $t['is_active'] ? 'checked' : '' ?>><span>Active</span></label>
                </div>
              </div>
              <div class="flex between items-center flex-wrap gap-sm mt-1">
                <button type="submit" class="btn btn-navy btn-sm">Save tax</button>
                <span class="small muted">Included in “Taxes, fees &amp; carrier charges” at checkout.</span>
              </div>
            </form>
            <form method="post" action="<?= e(url('/admin/pricing/taxes/' . $tid . '/delete')) ?>" class="mt-1" style="border-top:1px dashed var(--line-2);padding-top:.7rem;" data-confirm="Delete tax <?= e((string) $t['code']) ?>? Existing bookings keep their paid amounts.">
              <?= csrf_field() ?>
              <button type="submit" class="btn btn-sm btn-danger">Delete this tax</button>
            </form>
          </div>
        </details>
      <?php endforeach; ?>
    </div>

    <aside class="grid" style="gap:1rem;">
      <div class="card">
        <div class="card-head"><h2 style="font-size:1rem;">Current effective rates</h2></div>
        <div class="card-body">
          <?php foreach (['international' => 'International flights', 'domestic' => 'Domestic flights'] as $key => $label):
              $p = $taxParams[$key] ?? ['percent_rate' => 0, 'fixed_cents' => 0, 'fuel_cents' => 0];
          ?>
            <div style="padding:.45rem 0;border-bottom:1px dashed var(--line-2);">
              <div class="small" style="font-weight:750;color:var(--navy);"><?= e($label) ?></div>
              <div class="small muted">Percentage taxes: <strong style="color:var(--navy);"><?= e(number_format((float) $p['percent_rate'], 2)) ?>%</strong></div>
              <div class="small muted">Fixed taxes &amp; fees: <strong style="color:var(--navy);"><?= e(format_cents((int) $p['fixed_cents'])) ?></strong> per passenger</div>
              <div class="small muted">Fuel surcharge: <strong style="color:var(--navy);"><?= e(format_cents((int) $p['fuel_cents'])) ?></strong> per adult/child per segment (infants exempt)</div>
            </div>
          <?php endforeach; ?>
          <p class="tiny muted mt-1 mb-0">Effective rates are recalculated automatically from the active taxes above and the fuel surcharge setting.</p>
        </div>
      </div>

      <form method="post" action="<?= e(url('/admin/pricing/taxes')) ?>" class="card" novalidate style="margin:0;">
        <?= csrf_field() ?>
        <div class="card-head"><h2 style="font-size:1rem;">＋ Add a tax or charge</h2></div>
        <div class="card-body">
          <div class="form-grid">
            <div class="field">
              <label for="nt-code">Code</label>
              <input type="text" id="nt-code" name="code" required maxlength="12" placeholder="e.g. PSC" style="text-transform:uppercase;">
              <div class="field-hint">2–12 uppercase letters, digits or underscores.</div>
            </div>
            <div class="field">
              <label for="nt-jur">Jurisdiction</label>
              <input type="text" id="nt-jur" name="jurisdiction" maxlength="40" placeholder="e.g. GLOBAL, US, EU" style="text-transform:uppercase;">
            </div>
            <div class="field span-2">
              <label for="nt-name">Name</label>
              <input type="text" id="nt-name" name="name" required maxlength="80" placeholder="e.g. Passenger Service Charge">
            </div>
            <div class="field">
              <label for="nt-type">Type</label>
              <select id="nt-type" name="type">
                <option value="fixed">Fixed amount (USD per passenger)</option>
                <option value="percent">Percentage of fare</option>
              </select>
            </div>
            <div class="field">
              <label for="nt-amount">Amount</label>
              <input type="number" id="nt-amount" name="amount" required min="0" step="0.01" placeholder="e.g. 18.50">
            </div>
            <div class="field span-2">
              <label for="nt-applies">Applies to</label>
              <select id="nt-applies" name="applies_to">
                <option value="all">All flights</option>
                <option value="international">International only</option>
                <option value="domestic">Domestic only</option>
              </select>
            </div>
          </div>
          <label class="check" for="nt-active" style="margin-top:.3rem;">
            <input type="checkbox" id="nt-active" name="is_active" value="1" checked>
            <span>Active immediately</span>
          </label>
        </div>
        <div class="card-foot">
          <button type="submit" class="btn btn-primary btn-block">Add tax</button>
        </div>
      </form>
    </aside>
  </div>

<?php elseif ($tab === 'promos'): ?>
  <!-- ============================================================ PROMOTIONS -->
  <div class="detail-grid" style="grid-template-columns:minmax(0,1fr) 360px;align-items:start;">
    <div class="grid" style="gap:.7rem;">
      <?php if (!$promos): ?>
        <div class="card no-results"><div class="big" aria-hidden="true">🏷</div><h2 class="mb-1">No promotions yet</h2><p class="muted mb-0">Create your first promo code on the right. Try <code>WELCOME25</code> for 25% off.</p></div>
      <?php endif; ?>
      <?php foreach ($promos as $p):
          $pid = (int) $p['id'];
          [$pbClass, $pbLabel] = $promoActive($p);
          $discountLabel = $p['discount_type'] === 'percent' ? number_format((float) $p['discount_value'], 0) . '% off' : format_money((float) $p['discount_value']) . ' off';
      ?>
        <details class="audit-row">
          <summary>
            <span class="badge badge-outline" style="font-weight:800;letter-spacing:.06em;"><?= e((string) $p['code']) ?></span>
            <strong style="color:var(--navy);"><?= e($discountLabel) ?></strong>
            <span class="badge <?= e($pbClass) ?>"><?= e($pbLabel) ?></span>
            <?php if ($p['max_discount'] !== null): ?><span class="small muted">max <?= e(format_money((float) $p['max_discount'])) ?></span><?php endif; ?>
            <?php if ((float) $p['min_spend'] > 0): ?><span class="small muted">min spend <?= e(format_money((float) $p['min_spend'])) ?></span><?php endif; ?>
            <span class="small muted">used <?= (int) $p['used_count'] ?><?= $p['usage_limit'] !== null ? '/' . (int) $p['usage_limit'] : '' ?></span>
            <span class="small muted" style="margin-left:auto;">Edit ▾</span>
          </summary>
          <div class="audit-body">
            <form method="post" action="<?= e(url('/admin/pricing/promos/' . $pid)) ?>" novalidate>
              <?= csrf_field() ?>
              <div class="form-grid-4">
                <div class="field">
                  <label for="p<?= $pid ?>-code">Code</label>
                  <input type="text" id="p<?= $pid ?>-code" name="code" value="<?= e((string) $p['code']) ?>" required maxlength="30" style="text-transform:uppercase;">
                </div>
                <div class="field span-2">
                  <label for="p<?= $pid ?>-desc">Description</label>
                  <input type="text" id="p<?= $pid ?>-desc" name="description" value="<?= e((string) $p['description']) ?>" maxlength="160">
                </div>
                <div class="field">
                  <label for="p<?= $pid ?>-type">Discount type</label>
                  <select id="p<?= $pid ?>-type" name="discount_type">
                    <option value="percent" <?= $p['discount_type'] === 'percent' ? 'selected' : '' ?>>Percentage of fare subtotal</option>
                    <option value="fixed" <?= $p['discount_type'] === 'fixed' ? 'selected' : '' ?>>Fixed amount (USD)</option>
                  </select>
                </div>
                <div class="field">
                  <label for="p<?= $pid ?>-val">Discount value</label>
                  <input type="number" id="p<?= $pid ?>-val" name="discount_value" value="<?= e(number_format((float) $p['discount_value'], 2, '.', '')) ?>" required min="0.01" step="0.01">
                </div>
                <div class="field">
                  <label for="p<?= $pid ?>-max">Max discount (USD, optional)</label>
                  <input type="number" id="p<?= $pid ?>-max" name="max_discount" value="<?= $p['max_discount'] !== null ? e(number_format((float) $p['max_discount'], 2, '.', '')) : '' ?>" min="0" step="0.01" placeholder="No cap">
                </div>
                <div class="field">
                  <label for="p<?= $pid ?>-min">Minimum fare subtotal (USD)</label>
                  <input type="number" id="p<?= $pid ?>-min" name="min_spend" value="<?= e(number_format((float) $p['min_spend'], 2, '.', '')) ?>" min="0" step="0.01">
                </div>
                <div class="field">
                  <label for="p<?= $pid ?>-from">Valid from (UTC, optional)</label>
                  <input type="datetime-local" id="p<?= $pid ?>-from" name="valid_from" value="<?= e($dtLocal($p['valid_from'])) ?>">
                </div>
                <div class="field">
                  <label for="p<?= $pid ?>-until">Valid until (UTC, optional)</label>
                  <input type="datetime-local" id="p<?= $pid ?>-until" name="valid_until" value="<?= e($dtLocal($p['valid_until'])) ?>">
                </div>
                <div class="field">
                  <label for="p<?= $pid ?>-limit">Usage limit (optional)</label>
                  <input type="number" id="p<?= $pid ?>-limit" name="usage_limit" value="<?= $p['usage_limit'] !== null ? (int) $p['usage_limit'] : '' ?>" min="1" step="1" placeholder="Unlimited">
                  <div class="field-hint">Used <?= (int) $p['used_count'] ?> time(s) so far.</div>
                </div>
              </div>
              <div class="flex between items-center flex-wrap gap-sm mt-1">
                <label class="check" for="p<?= $pid ?>-active"><input type="checkbox" id="p<?= $pid ?>-active" name="is_active" value="1" <?= (int) $p['is_active'] ? 'checked' : '' ?>><span>Promotion active</span></label>
                <button type="submit" class="btn btn-navy btn-sm">Save promotion</button>
              </div>
            </form>
            <form method="post" action="<?= e(url('/admin/pricing/promos/' . $pid . '/delete')) ?>" class="mt-1" style="border-top:1px dashed var(--line-2);padding-top:.7rem;" data-confirm="Delete promo code <?= e((string) $p['code']) ?>? Bookings that already used it keep their discount.">
              <?= csrf_field() ?>
              <button type="submit" class="btn btn-sm btn-danger">Delete this promotion</button>
            </form>
          </div>
        </details>
      <?php endforeach; ?>
    </div>

    <aside class="grid" style="gap:1rem;">
      <form method="post" action="<?= e(url('/admin/pricing/promos')) ?>" class="card" novalidate style="margin:0;">
        <?= csrf_field() ?>
        <div class="card-head"><h2 style="font-size:1rem;">＋ Create a promotion</h2></div>
        <div class="card-body">
          <div class="form-grid">
            <div class="field span-2">
              <label for="np-code">Promo code</label>
              <input type="text" id="np-code" name="code" required maxlength="30" placeholder="e.g. SUMMER20" style="text-transform:uppercase;" autocomplete="off">
              <div class="field-hint">3–30 uppercase letters, digits, hyphens or underscores.</div>
            </div>
            <div class="field span-2">
              <label for="np-desc">Description shown to passengers</label>
              <input type="text" id="np-desc" name="description" maxlength="160" placeholder="e.g. 20% off summer fares">
            </div>
            <div class="field">
              <label for="np-type">Discount type</label>
              <select id="np-type" name="discount_type">
                <option value="percent">Percentage of fare</option>
                <option value="fixed">Fixed amount (USD)</option>
              </select>
            </div>
            <div class="field">
              <label for="np-val">Discount value</label>
              <input type="number" id="np-val" name="discount_value" required min="0.01" step="0.01" placeholder="e.g. 20">
            </div>
            <div class="field">
              <label for="np-max">Max discount (USD, optional)</label>
              <input type="number" id="np-max" name="max_discount" min="0" step="0.01" placeholder="No cap">
            </div>
            <div class="field">
              <label for="np-min">Minimum fare subtotal (USD)</label>
              <input type="number" id="np-min" name="min_spend" min="0" step="0.01" value="0">
            </div>
            <div class="field">
              <label for="np-from">Valid from (UTC, optional)</label>
              <input type="datetime-local" id="np-from" name="valid_from">
            </div>
            <div class="field">
              <label for="np-until">Valid until (UTC, optional)</label>
              <input type="datetime-local" id="np-until" name="valid_until">
            </div>
            <div class="field span-2">
              <label for="np-limit">Usage limit (optional)</label>
              <input type="number" id="np-limit" name="usage_limit" min="1" step="1" placeholder="Unlimited">
            </div>
          </div>
          <label class="check" for="np-active" style="margin-top:.3rem;">
            <input type="checkbox" id="np-active" name="is_active" value="1" checked>
            <span>Active immediately</span>
          </label>
        </div>
        <div class="card-foot">
          <button type="submit" class="btn btn-primary btn-block">Create promotion</button>
        </div>
      </form>

      <div class="card card-pad small">
        <div class="uppercase muted mb-1">How promotions apply</div>
        <ul style="margin:0;padding-left:1.1rem;" class="muted">
          <li>Discounts apply to the <strong>fare subtotal</strong> (base fares before taxes, seats and extras).</li>
          <li>Percentage discounts can be capped with a maximum discount in USD.</li>
          <li>One promo code per booking. Codes are case-insensitive.</li>
          <li>All validity windows are evaluated in UTC.</li>
        </ul>
      </div>
    </aside>
  </div>

<?php else: ?>
  <!-- ============================================================ SETTINGS -->
  <form method="post" action="<?= e(url('/admin/pricing/settings')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="detail-grid" style="grid-template-columns:minmax(0,1.3fr) minmax(0,1fr);align-items:start;">
      <div class="card">
        <div class="card-head">
          <h2>Pricing, fees &amp; operational settings</h2>
          <span class="badge badge-gold">Instant effect</span>
        </div>
        <div class="card-body">
          <div class="form-grid">
            <?php foreach ($settingFields as [$key, $label, $type, $step, $default]):
                $val = setting($key, $default);
            ?>
              <div class="field">
                <label for="set-<?= e($key) ?>"><?= e($label) ?></label>
                <input type="<?= e($type) ?>" id="set-<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e((string) $val) ?>" step="<?= e($step) ?>" min="0" required>
              </div>
            <?php endforeach; ?>
          </div>
          <p class="tiny muted mt-1 mb-0">The same values are sent to the browser price calculator, so the live total on the search and checkout pages matches the server to the cent.</p>
        </div>
      </div>

      <div class="grid" style="gap:1rem;">
        <div class="card">
          <div class="card-head">
            <h2>Display currencies &amp; exchange rates</h2>
            <span class="badge badge-sky">1 USD =</span>
          </div>
          <div class="card-body">
            <p class="small muted" style="margin-top:0;">Fares are always stored and charged in USD. These rates convert displayed prices for passengers who choose another currency, using geolocation by default.</p>
            <div class="table-wrap" style="border:1px solid var(--line-2);border-radius:10px;">
              <table class="table">
                <thead><tr><th>Currency</th><th>Rate per 1 USD</th></tr></thead>
                <tbody>
                  <?php foreach ($rates as $code => $rate):
                      $meta = $currencyMeta[$code] ?? [$code, $code];
                  ?>
                    <tr>
                      <td>
                        <strong style="color:var(--navy);"><?= e((string) $code) ?></strong>
                        <span class="small muted"> <?= e((string) $meta[0]) ?> · <?= e((string) $meta[1]) ?></span>
                      </td>
                      <td>
                        <?php if ($code === 'USD'): ?>
                          <input type="number" value="1" disabled style="max-width:150px;" aria-label="USD rate (fixed)">
                          <span class="tiny muted">base currency</span>
                        <?php else: ?>
                          <label class="sr-only" for="rate-<?= e((string) $code) ?>">Exchange rate for <?= e((string) $code) ?></label>
                          <input type="number" id="rate-<?= e((string) $code) ?>" name="exchange_rates[<?= e((string) $code) ?>]" value="<?= e((string) $rate) ?>" step="0.0001" min="0.0001" style="max-width:150px;">
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="card card-pad small">
          <div class="uppercase muted mb-1">Jurisdiction &amp; passenger-rights parameters</div>
          <ul style="margin:0;padding-left:1.1rem;" class="muted">
            <li><strong>US DOT 24-hour rule:</strong> trips touching the United States cancelled within <strong><?= (int) setting('cancellation_window_full_refund', 24) ?> hours</strong> of booking and at least 7 days before departure receive a full refund to the original payment method.</li>
            <li><strong>EU/UK passenger rights:</strong> flights departing the EU/UK show a fare-rules notice alongside the refund quote.</li>
            <li><strong>Vouchers:</strong> choosing a travel voucher adds a 10% bonus on top of the cash refund value.</li>
            <li><strong>Check-in:</strong> opens <?= (int) setting('checkin_open_hours', 48) ?> hours before departure and closes <?= (int) setting('checkin_close_minutes', 60) ?> minutes before departure.</li>
            <li><strong>Seat holds:</strong> unpaid seat selections are held for <?= (int) setting('hold_minutes', 15) ?> minutes.</li>
          </ul>
        </div>
      </div>
    </div>
    <div class="flex between items-center flex-wrap gap-sm mt-2" style="margin-top:1rem;">
      <span class="small muted">Only changed values are written, and every change is audited.</span>
      <button type="submit" class="btn btn-primary btn-lg">Save settings</button>
    </div>
  </form>
<?php endif; ?>
