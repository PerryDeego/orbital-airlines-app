<?php
/**
 * Checkout step 2: passenger details (APIS document fields) and contact information.
 *
 * @var array $draft
 * @var array $quote
 * @var array $types
 * @var array $old
 * @var array $prefill
 * @var array $errors
 * @var bool $international
 * @var array $contact
 * @var array $jsConfig
 * @var bool $passportSavingEnabled
 */
$pax = $draft['criteria']['pax'];
$paxCount = (int) $pax['adults'] + (int) $pax['children'] + (int) $pax['infants'];
$family = $quote['family'];
$flights = $quote['flights'];
$legs = array_values($draft['flights']);
$travelDates = [];
foreach ($flights as $f) {
    if (!empty($f['departure_at'])) {
        $travelDates[] = substr((string) $f['departure_at'], 0, 10);
    }
}
$travelDate = $travelDates ? min($travelDates) : gmdate('Y-m-d');
$remaining = max(0, ((int) $draft['hold_expires_at']) - time());
$timerText = sprintf('%d:%02d', intdiv($remaining, 60), $remaining % 60);
$backParams = $jsConfig['searchParams'] ?? [];
$jsJson = json_encode($jsConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

$val = static function (int $i, string $field, string $default = '') use ($old, $prefill): string {
    if (isset($old['pax'][$i]) && is_array($old['pax'][$i]) && array_key_exists($field, $old['pax'][$i])) {
        return (string) $old['pax'][$i][$field];
    }
    if (isset($prefill[$i][$field])) {
        return (string) $prefill[$i][$field];
    }
    return $default;
};
$err = static function (int $i, string $field) use ($errors): ?string {
    return $errors["pax.{$i}.{$field}"] ?? null;
};
$errAttr = static function (?string $message): string {
    return $message !== null ? 'aria-invalid="true" aria-describedby="err-' . e(md5($message)) . '"' : '';
};
$titles = ['Mr' => 'Mr', 'Ms' => 'Ms', 'Mrs' => 'Mrs', 'Mx' => 'Mx', 'Dr' => 'Dr', 'Mstr' => 'Mstr', 'Miss' => 'Miss'];
$meals = ['' => 'No preference', 'standard' => 'Standard', 'vegetarian' => 'Vegetarian', 'vegan' => 'Vegan', 'halal' => 'Halal', 'kosher' => 'Kosher', 'gluten-free' => 'Gluten-free', 'child meal' => 'Child meal', 'diabetic' => 'Diabetic'];
$typeLabels = ['adult' => 'Adult', 'child' => 'Child', 'infant' => 'Infant'];
$typeHints = ['adult' => '12 years or older on the travel date', 'child' => '2–11 years old on the travel date', 'infant' => 'Under 2 years old, travelling on an adult’s lap'];
$counts = ['adult' => 0, 'child' => 0, 'infant' => 0];
?>
<div class="checkout-head">
  <div class="container">
    <div class="flex between items-start flex-wrap gap-sm">
      <div>
        <h1>Passenger details</h1>
        <ol class="steps" aria-label="Checkout progress">
          <li class="is-done"><span class="num" aria-hidden="true">✓</span> Fare, seats &amp; extras</li>
          <li class="is-active"><span class="num" aria-hidden="true">2</span> Passenger details</li>
          <li><span class="num" aria-hidden="true">3</span> Payment</li>
        </ol>
      </div>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('/booking/options')) ?>">← Back to fare &amp; seats</a>
    </div>
  </div>
</div>

<script type="application/json" id="checkout-config"><?= $jsJson ?></script>

<form id="passenger-form" method="post" action="<?= e(url('/booking/passengers')) ?>" class="container checkout-grid" data-checkout-form data-validate novalidate>
  <?= csrf_field() ?>

  <div class="checkout-main">
    <?php if ($errors): ?>
      <div class="alert alert-error" role="alert">
        <span class="alert-icon" aria-hidden="true">!</span>
        <div class="grow"><strong>Please correct the highlighted fields.</strong> Names and dates of birth must match the travel documents exactly.</div>
      </div>
    <?php endif; ?>

    <div class="alert alert-info">
      <span class="alert-icon" aria-hidden="true">ℹ</span>
      <div class="grow">
        <?php if ($international): ?>
          This itinerary includes international travel, so <strong>passport and nationality details (APIS)</strong> are required for every passenger. Passports must be valid beyond <?= e(format_date($travelDate, 'd M Y')) ?>.
        <?php else: ?>
          This is a domestic itinerary. Nationality and passport fields are optional, but adding them now speeds up online check-in.
        <?php endif; ?>
        Enter names exactly as they appear on the passport or government ID.
      </div>
    </div>

    <?php foreach ($types as $i => $type):
        $counts[$type]++;
        $label = $typeLabels[$type] . ' ' . $counts[$type];
        $showPrefill = (int) $draft['user_id'] > 0 || !empty($_SESSION['user_id']);
    ?>
      <section class="pax-card" aria-labelledby="pax-heading-<?= $i ?>">
        <div class="pax-head">
          <h3 id="pax-heading-<?= $i ?>"><?= e($label) ?></h3>
          <span class="badge <?= $type === 'adult' ? 'badge-sky' : ($type === 'child' ? 'badge-gold' : 'badge-slate') ?>"><?= e($typeHints[$type]) ?></span>
        </div>
        <div class="pax-body">
          <input type="hidden" name="pax[<?= $i ?>][passenger_type]" value="<?= e($type) ?>">
          <div class="form-grid-4">
            <div class="field">
              <label for="pax-<?= $i ?>-title">Title</label>
              <select id="pax-<?= $i ?>-title" name="pax[<?= $i ?>][title]" <?= $errAttr($err($i, 'title')) ?>>
                <?php $curTitle = $val($i, 'title', 'Mr'); foreach ($titles as $tv => $tl): ?>
                  <option value="<?= e($tv) ?>" <?= $curTitle === $tv ? 'selected' : '' ?>><?= e($tl) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field span-2">
              <label for="pax-<?= $i ?>-first">First name <span class="muted" aria-hidden="true">*</span></label>
              <input type="text" id="pax-<?= $i ?>-first" name="pax[<?= $i ?>][first_name]" value="<?= e($val($i, 'first_name')) ?>" required maxlength="39" pattern="[A-Za-z][A-Za-z' \-]{0,38}" autocomplete="given-name" <?= $errAttr($err($i, 'first_name')) ?>>
              <?php if ($m = $err($i, 'first_name')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
            </div>
            <div class="field">
              <label for="pax-<?= $i ?>-last">Last name <span class="muted" aria-hidden="true">*</span></label>
              <input type="text" id="pax-<?= $i ?>-last" name="pax[<?= $i ?>][last_name]" value="<?= e($val($i, 'last_name')) ?>" required maxlength="39" pattern="[A-Za-z][A-Za-z' \-]{0,38}" autocomplete="family-name" <?= $errAttr($err($i, 'last_name')) ?>>
              <?php if ($m = $err($i, 'last_name')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
            </div>

            <div class="field">
              <label for="pax-<?= $i ?>-dob">Date of birth <span class="muted" aria-hidden="true">*</span></label>
              <input type="date" id="pax-<?= $i ?>-dob" name="pax[<?= $i ?>][date_of_birth]" value="<?= e($val($i, 'date_of_birth')) ?>" required
                     max="<?= e($travelDate) ?>" data-date-max="<?= e($travelDate . '|' . $type) ?>" <?= $errAttr($err($i, 'date_of_birth')) ?>>
              <?php if ($m = $err($i, 'date_of_birth')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
            </div>
            <div class="field">
              <label for="pax-<?= $i ?>-nat">Nationality<?= $international ? ' <span class="muted" aria-hidden="true">*</span>' : '' ?></label>
              <input type="text" id="pax-<?= $i ?>-nat" name="pax[<?= $i ?>][nationality]" value="<?= e($val($i, 'nationality')) ?>" maxlength="80" placeholder="e.g. United States" <?= $international ? 'required' : '' ?> <?= $errAttr($err($i, 'nationality')) ?>>
              <?php if ($m = $err($i, 'nationality')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
            </div>
            <div class="field">
              <label for="pax-<?= $i ?>-gender">Gender <span class="muted">(optional)</span></label>
              <select id="pax-<?= $i ?>-gender" name="pax[<?= $i ?>][gender]">
                <?php $curGender = $val($i, 'gender'); foreach (['' => 'Prefer not to say', 'M' => 'Male', 'F' => 'Female', 'X' => 'Other'] as $gv => $gl): ?>
                  <option value="<?= e($gv) ?>" <?= $curGender === $gv ? 'selected' : '' ?>><?= e($gl) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="pax-sub">Travel document (APIS)</div>
            <div class="field span-2">
              <label for="pax-<?= $i ?>-passport">Passport or ID number<?= $international ? ' <span class="muted" aria-hidden="true">*</span>' : '' ?></label>
              <input type="text" id="pax-<?= $i ?>-passport" name="pax[<?= $i ?>][passport_number]" value="<?= e($val($i, 'passport_number')) ?>" maxlength="20" autocomplete="off" autocapitalize="characters" data-upper placeholder="e.g. X12345678" <?= $international ? 'required' : '' ?> <?= $errAttr($err($i, 'passport_number')) ?>>
              <?php if ($m = $err($i, 'passport_number')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
            </div>
            <div class="field">
              <label for="pax-<?= $i ?>-pexp">Passport expiry<?= $international ? ' <span class="muted" aria-hidden="true">*</span>' : '' ?></label>
              <input type="date" id="pax-<?= $i ?>-pexp" name="pax[<?= $i ?>][passport_expiry]" value="<?= e($val($i, 'passport_expiry')) ?>" <?= $international ? 'required' : '' ?> <?= $errAttr($err($i, 'passport_expiry')) ?>>
              <?php if ($m = $err($i, 'passport_expiry')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
            </div>
            <div class="field">
              <label for="pax-<?= $i ?>-pcountry">Passport issuing country<?= $international ? ' <span class="muted" aria-hidden="true">*</span>' : '' ?></label>
              <input type="text" id="pax-<?= $i ?>-pcountry" name="pax[<?= $i ?>][passport_country]" value="<?= e($val($i, 'passport_country')) ?>" maxlength="80" placeholder="e.g. United States" <?= $international ? 'required' : '' ?> <?= $errAttr($err($i, 'passport_country')) ?>>
              <?php if ($m = $err($i, 'passport_country')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
            </div>
            <?php if ($i === 0 && $type === 'adult' && $passportSavingEnabled): ?>
              <div class="field span-full">
                <label class="check" for="save-passport">
                  <input type="checkbox" id="save-passport" name="save_passport" value="1" <?= (string) ($old['save_passport'] ?? '') === '1' ? 'checked' : '' ?>>
                  <span>Save my passport details to my account for future bookings. The passport number is encrypted, displayed masked, and removed after expiry. I can delete it anytime.</span>
                </label>
                <?php if (!empty($errors['save_passport'])): ?><div class="field-error" role="alert"><?= e((string) $errors['save_passport']) ?></div><?php endif; ?>
              </div>
            <?php endif; ?>

            <div class="pax-sub">Preferences</div>
            <div class="field">
              <label for="pax-<?= $i ?>-meal">Meal preference</label>
              <select id="pax-<?= $i ?>-meal" name="pax[<?= $i ?>][meal_preference]">
                <?php $curMeal = strtolower($val($i, 'meal_preference', 'standard')); foreach ($meals as $mv => $ml): ?>
                  <option value="<?= e($mv) ?>" <?= $curMeal === $mv ? 'selected' : '' ?>><?= e($ml) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field span-2">
              <label for="pax-<?= $i ?>-ff">Frequent flyer number <span class="muted">(optional)</span></label>
              <input type="text" id="pax-<?= $i ?>-ff" name="pax[<?= $i ?>][ff_number]" value="<?= e($val($i, 'ff_number')) ?>" maxlength="20" data-upper placeholder="Orbital Miles number" <?= $errAttr($err($i, 'ff_number')) ?>>
              <?php if ($m = $err($i, 'ff_number')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
            </div>
          </div>
        </div>
      </section>
    <?php endforeach; ?>

    <section class="card" aria-labelledby="contact-heading">
      <div class="card-head">
        <h2 id="contact-heading">Contact details</h2>
        <span class="small muted">Your e-ticket and updates are sent here</span>
      </div>
      <div class="card-body">
        <div class="form-grid">
          <div class="field">
            <label for="contact-email">Email address <span class="muted" aria-hidden="true">*</span></label>
            <input type="email" id="contact-email" name="contact_email" value="<?= e((string) $contact['email']) ?>" required maxlength="120" autocomplete="email" <?= $errAttr($errors['contact_email'] ?? null) ?>>
            <?php if ($m = ($errors['contact_email'] ?? null)): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
            <div class="field-hint">We send your booking confirmation, e-tickets and calendar invite here.</div>
          </div>
          <div class="field">
            <label for="contact-phone">Mobile phone <span class="muted" aria-hidden="true">*</span></label>
            <input type="tel" id="contact-phone" name="contact_phone" value="<?= e((string) $contact['phone']) ?>" required maxlength="30" autocomplete="tel" placeholder="+1 555 123 4567" <?= $errAttr($errors['contact_phone'] ?? null) ?>>
            <?php if ($m = ($errors['contact_phone'] ?? null)): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
            <div class="field-hint">Used only for operational flight updates.</div>
          </div>
        </div>
      </div>
    </section>

    <div class="flex between items-center flex-wrap gap-sm">
      <a class="btn btn-ghost" href="<?= e(url('/booking/options')) ?>">← Back</a>
      <button type="submit" class="btn btn-primary btn-lg">Continue to payment →</button>
    </div>
  </div>

  <aside class="checkout-aside" aria-label="Price summary">
    <div class="summary-card">
      <div class="sum-head">
        <h3>Price summary</h3>
        <span class="hold-timer" data-hold-timer title="Time remaining to complete your booking">⏱ <?= e($timerText) ?></span>
      </div>
      <div class="sum-body">
        <?php foreach ($legs as $i => $_fid): $f = $flights[$i] ?? null; if (!$f) { continue; } ?>
          <div class="leg-mini">
            <span class="dir"><?= e($f['origin_iata']) ?> → <?= e($f['destination_iata']) ?></span>
            <span class="det grow"><?= e((string) $f['flight_no']) ?> · <?= e(format_date($f['departure_at'], 'd M')) ?> · <?= e(format_time($f['departure_at'])) ?></span>
            <span class="seats"><?= count($draft['seats'][$i] ?? []) ?> seat<?= count($draft['seats'][$i] ?? []) === 1 ? '' : 's' ?></span>
          </div>
        <?php endforeach; ?>
        <ul class="price-lines mt-2">
          <li><span>Tickets · <?= (int) $paxCount ?> traveller<?= $paxCount === 1 ? '' : 's' ?> <span class="muted small">(<?= e((string) $family['code']) ?>)</span></span><span><?= e(format_cents((int) $quote['fare_total_cents'])) ?></span></li>
          <li><span>Taxes, fees &amp; carrier charges</span><span><?= e(format_cents((int) $quote['taxes_total_cents'])) ?></span></li>
          <li><span>Seats</span><span><?= e(format_cents((int) $quote['seats_total_cents'])) ?></span></li>
          <li><span>Extras</span><span><?= e(format_cents((int) $quote['ancillaries_total_cents'])) ?></span></li>
          <?php if ((int) $quote['discount_total_cents'] > 0): ?>
            <li class="is-discount"><span>Promotion discount</span><span>−<?= e(format_cents((int) $quote['discount_total_cents'])) ?></span></li>
          <?php endif; ?>
          <li class="total"><span>Total</span><span><?= e(format_cents((int) $quote['grand_total_cents'])) ?></span></li>
        </ul>
        <p class="price-note mb-0">Prices in <?= e(current_currency()) ?>. Final total is confirmed at payment.</p>
      </div>
      <div class="sum-foot">
        <div class="hold-note" style="margin-top:0;">
          <span aria-hidden="true">🔒</span>
          <span>Your seats are still held. Complete checkout before the timer runs out.</span>
        </div>
      </div>
    </div>
    <div class="card card-pad small">
      <strong style="color:var(--navy);">Travelling with children or infants?</strong>
      <p class="muted mb-0 mt-1">Each infant under 2 travels on an adult’s lap and is limited to one infant per adult. Children aged 2–11 need their own seat.</p>
    </div>
  </aside>
</form>

<div class="modal-backdrop" id="hold-modal" role="dialog" aria-modal="true" aria-labelledby="hold-modal-title">
  <div class="modal">
    <div class="modal-ico" aria-hidden="true">⏱</div>
    <h2 id="hold-modal-title">Your seat hold has expired</h2>
    <p>Your held seats were released because checkout took longer than <?= (int) setting('hold_minutes', 15) ?> minutes. Choose your seats again to restart the hold — your passenger details will need to be re-entered.</p>
    <div class="flex center flex-wrap mt-2">
      <a class="btn btn-primary" href="<?= e(url('/booking/options', ['fresh' => 1])) ?>">Choose seats again</a>
      <a class="btn btn-ghost" href="<?= e(url('/flights/search', $backParams)) ?>">Back to results</a>
    </div>
  </div>
</div>

<script src="<?= e(asset('js/checkout.js')) ?>"></script>
