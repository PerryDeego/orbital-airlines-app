<?php
/**
 * Passenger account: Orbital Miles loyalty, trips, profile and security.
 *
 * @var array $user
 * @var array $bookings  trips with route_label, first_departure, passenger_count
 * @var array|null $nextTier ['name' => string, 'points' => int]
 */
use App\Middleware\AuthMiddleware;

$points = (int) ($user['loyalty_points'] ?? 0);
$tier = (string) ($user['loyalty_tier'] ?? 'member');
$tierLabel = title_case($tier);
$currentFloor = ['member' => 0, 'silver' => 2000, 'gold' => 20000, 'platinum' => 50000][$tier] ?? 0;
$progress = 100;
$pointsToNext = 0;
if ($nextTier) {
    $span = max(1, (int) $nextTier['points'] - $currentFloor);
    $progress = (int) max(0, min(100, round(($points - $currentFloor) / $span * 100)));
    $pointsToNext = max(0, (int) $nextTier['points'] - $points);
}
$statusMap = [
    'pending_payment' => ['badge-amber', 'Pending payment'],
    'confirmed'       => ['badge-green', 'Confirmed'],
    'checked_in'      => ['badge-sky', 'Checked in'],
    'cancelled'       => ['badge-red', 'Cancelled'],
    'refunded'        => ['badge-slate', 'Refunded'],
    'completed'       => ['badge-slate', 'Completed'],
];
$upcoming = [];
$past = [];
$now = gmdate('Y-m-d H:i:s');
foreach ($bookings as $b) {
    if (in_array($b['status'], ['confirmed', 'checked_in'], true) && ($b['first_departure'] ?? '') > $now) {
        $upcoming[] = $b;
    } else {
        $past[] = $b;
    }
}
$tierPerks = [
    'member'   => ['Earn 5 Orbital Miles per $1 spent', 'Member-only fare deals'],
    'silver'   => ['Priority waitlist', '5% bonus miles on every flight', 'Free seat selection on Flex fares'],
    'gold'     => ['Lounge access on eligible fares', 'Priority check-in & boarding', '25% bonus miles'],
    'platinum' => ['First-class upgrade priority', 'Dedicated 24/7 concierge', '50% bonus miles'],
];
?>
<section class="page-head page-head-compact">
  <div class="container">
    <div class="flex between items-center flex-wrap gap-sm">
      <div>
        <div class="hero-eyebrow">Orbital Miles · <?= e($tierLabel) ?> member</div>
        <h1>Hello, <?= e((string) $user['first_name']) ?></h1>
        <p>Manage your trips, profile and Orbital Miles rewards — earn points on every flight and redeem them for future bookings.</p>
      </div>
      <div class="flex gap-sm flex-wrap">
        <a class="btn btn-primary" href="<?= e(url('/')) ?>">Book a flight</a>
        <a class="btn btn-ghost" style="color:#fff;" href="<?= e(url('/manage')) ?>">Manage booking</a>
      </div>
    </div>
  </div>
</section>

<section class="page-body">
  <div class="container">
    <div class="detail-grid" style="grid-template-columns: minmax(0, 1fr) 360px;align-items:start;">

      <!-- Main column -->
      <div class="grid" style="gap:1.2rem;">
        <!-- Upcoming trips -->
        <section class="card" aria-labelledby="trips-heading">
          <div class="card-head">
            <h2 id="trips-heading">Upcoming trips</h2>
            <span class="badge badge-gold"><?= count($upcoming) ?> upcoming</span>
          </div>
          <div class="card-body">
            <?php if (!$upcoming): ?>
              <div class="no-results" style="padding:1.4rem .6rem;">
                <div class="big" aria-hidden="true">🌍</div>
                <strong>No upcoming trips yet</strong>
                <p class="small muted mb-2">Where would you like to go next? Members earn Orbital Miles on every booking.</p>
                <a class="btn btn-primary" href="<?= e(url('/')) ?>">Search flights</a>
              </div>
            <?php else: ?>
              <div class="grid" style="gap:.9rem;">
                <?php foreach ($upcoming as $b):
                    $st = $statusMap[$b['status']] ?? ['badge-slate', title_case((string) $b['status'])];
                ?>
                  <div class="card card-pad" style="box-shadow:none;background:#fbfdff;">
                    <div class="flex between items-center flex-wrap gap-sm">
                      <div>
                        <div class="flex items-center gap-sm flex-wrap">
                          <strong style="font-size:1.1rem;color:var(--navy);letter-spacing:.08em;font-family:ui-monospace,Menlo,monospace;"><?= e((string) $b['pnr']) ?></strong>
                          <span class="badge <?= e($st[0]) ?>"><?= e($st[1]) ?></span>
                          <span class="badge badge-outline"><?= e((string) ($b['route_label'] ?? '—')) ?></span>
                        </div>
                        <div class="small muted mt-1">
                          <?php if (!empty($b['first_departure'])): ?>
                            Departs <?= e(format_date($b['first_departure'], 'D d M Y')) ?> at <?= e(format_time($b['first_departure'])) ?> UTC ·
                          <?php endif; ?>
                          <?= (int) ($b['passenger_count'] ?? 0) ?> passenger<?= (int) ($b['passenger_count'] ?? 0) === 1 ? '' : 's' ?> ·
                          <?= e(title_case((string) $b['trip_type'])) ?> · <?= e(cabin_label((string) $b['cabin_class'])) ?>
                        </div>
                      </div>
                      <div class="flex items-center gap-sm flex-wrap">
                        <a class="btn btn-sm btn-outline" href="<?= e(url('/manage/' . $b['pnr'] . '/checkin')) ?>">Check in</a>
                        <a class="btn btn-sm btn-primary" href="<?= e(url('/manage/' . $b['pnr'])) ?>">Manage trip →</a>
                      </div>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </section>

        <!-- Booking history -->
        <section class="card" aria-labelledby="history-heading">
          <div class="card-head">
            <h2 id="history-heading">Booking history</h2>
            <span class="small muted"><?= count($past) ?> past or cancelled trip<?= count($past) === 1 ? '' : 's' ?></span>
          </div>
          <?php if (!$past): ?>
            <div class="card-body small muted">Your completed, cancelled and refunded trips will appear here.</div>
          <?php else: ?>
            <div class="table-wrap" style="border:0;border-radius:0;">
              <table class="table">
                <thead>
                  <tr><th>PNR</th><th>Route</th><th>Travel date</th><th>Travellers</th><th>Total</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                  <?php foreach ($past as $b):
                      $st = $statusMap[$b['status']] ?? ['badge-slate', title_case((string) $b['status'])];
                  ?>
                    <tr>
                      <td><strong style="font-family:ui-monospace,Menlo,monospace;letter-spacing:.06em;color:var(--navy);"><?= e((string) $b['pnr']) ?></strong></td>
                      <td><?= e((string) ($b['route_label'] ?? '—')) ?></td>
                      <td class="nowrap"><?= e($b['first_departure'] ? format_date($b['first_departure'], 'd M Y') : '—') ?></td>
                      <td><?= (int) ($b['passenger_count'] ?? 0) ?></td>
                      <td class="nowrap"><?= e(format_money((float) $b['grand_total'])) ?></td>
                      <td><span class="badge <?= e($st[0]) ?>"><?= e($st[1]) ?></span></td>
                      <td><a class="btn btn-sm btn-outline" href="<?= e(url('/manage/' . $b['pnr'])) ?>">View</a></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>

        <!-- Profile -->
        <section class="card" id="profile" aria-labelledby="profile-heading">
          <div class="card-head">
            <h2 id="profile-heading">Profile details</h2>
            <span class="small muted">Used to pre-fill your passenger details at checkout</span>
          </div>
          <div class="card-body">
            <form method="post" action="<?= e(url('/account/profile')) ?>" novalidate>
              <?= csrf_field() ?>
              <div class="form-grid">
                <div class="field">
                  <label for="acc-first">First name</label>
                  <input type="text" id="acc-first" name="first_name" value="<?= e((string) $user['first_name']) ?>" required maxlength="60" autocomplete="given-name">
                </div>
                <div class="field">
                  <label for="acc-last">Last name</label>
                  <input type="text" id="acc-last" name="last_name" value="<?= e((string) $user['last_name']) ?>" required maxlength="60" autocomplete="family-name">
                </div>
                <div class="field">
                  <label for="acc-email">Email address</label>
                  <input type="email" id="acc-email" value="<?= e((string) $user['email']) ?>" disabled>
                  <div class="field-hint">Contact support to change the email on your account.</div>
                </div>
                <div class="field">
                  <label for="acc-phone">Mobile phone</label>
                  <input type="tel" id="acc-phone" name="phone" value="<?= e((string) ($user['phone'] ?? '')) ?>" maxlength="30" autocomplete="tel" placeholder="+1 555 123 4567">
                </div>
                <div class="field">
                  <label for="acc-dob">Date of birth</label>
                  <input type="date" id="acc-dob" name="date_of_birth" value="<?= e((string) ($user['date_of_birth'] ?? '')) ?>" max="<?= e(gmdate('Y-m-d')) ?>">
                </div>
                <div class="field">
                  <label for="acc-nat">Nationality</label>
                  <input type="text" id="acc-nat" name="nationality" value="<?= e((string) ($user['nationality'] ?? '')) ?>" maxlength="80" placeholder="e.g. United States">
                </div>
                <div class="field span-full">
                  <label for="acc-address">Home address</label>
                  <input type="text" id="acc-address" name="address" value="<?= e((string) ($user['address'] ?? '')) ?>" maxlength="255" autocomplete="street-address">
                </div>
              </div>
              <div class="field">
                <label class="check" for="acc-marketing">
                  <input type="checkbox" id="acc-marketing" name="marketing_consent" value="1" <?= !empty($user['marketing_consent']) ? 'checked' : '' ?>>
                  <span>Email me fare deals, route launches and Orbital Miles offers.</span>
                </label>
              </div>
              <button type="submit" class="btn btn-primary">Save profile</button>
            </form>
          </div>
        </section>

        <section class="card" id="travel-documents" aria-labelledby="travel-documents-heading">
          <div class="card-head">
            <h2 id="travel-documents-heading">Saved passport</h2>
            <span class="small muted">Optional · encrypted in your account</span>
          </div>
          <div class="card-body">
            <?php if ($savedTravelDocument): ?>
              <div class="flex between items-center flex-wrap gap-sm">
                <div>
                  <strong><?= e((string) $savedTravelDocument['first_name'] . ' ' . (string) $savedTravelDocument['last_name']) ?></strong>
                  <div class="small muted">Passport ending <?= e((string) $savedTravelDocument['passport_last4']) ?> · <?= e((string) $savedTravelDocument['passport_country']) ?></div>
                  <div class="small muted">Expires <?= e(format_date((string) $savedTravelDocument['passport_expiry'], 'd M Y')) ?></div>
                </div>
                <form method="post" action="<?= e(url('/account/passport/delete')) ?>">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-outline btn-sm">Remove passport</button>
                </form>
              </div>
              <p class="tiny muted mt-1 mb-0">Expired passport details are not used to prefill bookings and are cleared from your account the next time it is accessed.</p>
            <?php elseif ($passportSavingEnabled): ?>
              <p class="small muted mb-0">No active passport is saved. You can choose to save your own valid passport during checkout.</p>
            <?php else: ?>
              <p class="small muted mb-0">Passport saving is unavailable until a server-side encryption key is configured. Card and passport numbers are never displayed here.</p>
            <?php endif; ?>
          </div>
        </section>

        <section class="card" id="payment-methods" aria-labelledby="payment-methods-heading">
          <div class="card-head">
            <h2 id="payment-methods-heading">Saved cards</h2>
            <span class="small muted">Stored securely by Stripe</span>
          </div>
          <div class="card-body">
            <?php if ($savedPaymentMethods): ?>
              <div class="grid" style="gap:.8rem;">
                <?php foreach ($savedPaymentMethods as $savedCard): ?>
                  <div class="flex between items-center flex-wrap gap-sm">
                    <div>
                      <strong><?= e(title_case((string) $savedCard['card_brand'])) ?> ending in <?= e((string) $savedCard['card_last4']) ?></strong>
                      <div class="small muted">Expires <?= e(sprintf('%02d/%04d', (int) $savedCard['exp_month'], (int) $savedCard['exp_year'])) ?></div>
                    </div>
                    <?php if ($stripeSavingEnabled): ?>
                      <form method="post" action="<?= e(url('/account/payment-methods/' . rawurlencode((string) $savedCard['stripe_payment_method_id']) . '/delete')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline btn-sm">Remove card</button>
                      </form>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </div>
              <p class="tiny muted mt-1 mb-0">Orbital stores only Stripe’s payment-method reference and masked card details. Security codes are never stored.</p>
            <?php elseif ($stripeSavingEnabled): ?>
              <p class="small muted mb-0">No active cards are saved. During payment, you can explicitly opt in to save a card with Stripe.</p>
            <?php else: ?>
              <p class="small muted mb-0">Saved cards are unavailable until Stripe test keys are configured. This app never stores full card numbers or security codes.</p>
            <?php endif; ?>
          </div>
        </section>

        <!-- Security -->
        <section class="card" id="security" aria-labelledby="security-heading">
          <div class="card-head">
            <h2 id="security-heading">Security</h2>
            <span class="badge badge-green">🔒 Hashed &amp; salted</span>
          </div>
          <div class="card-body">
            <form method="post" action="<?= e(url('/account/password')) ?>" novalidate>
              <?= csrf_field() ?>
              <div class="form-grid-3">
                <div class="field">
                  <label for="sec-current">Current password</label>
                  <input type="password" id="sec-current" name="current_password" required autocomplete="current-password">
                </div>
                <div class="field">
                  <label for="sec-new">New password</label>
                  <input type="password" id="sec-new" name="password" required minlength="8" autocomplete="new-password">
                  <div class="field-hint">At least 8 characters with a letter and a number.</div>
                </div>
                <div class="field">
                  <label for="sec-confirm">Confirm new password</label>
                  <input type="password" id="sec-confirm" name="password_confirm" required autocomplete="new-password">
                </div>
              </div>
              <button type="submit" class="btn btn-navy">Update password</button>
              <p class="tiny muted mt-1 mb-0">Passwords are stored using PHP’s bcrypt hashing — we never keep or display your password.</p>
            </form>
          </div>
        </section>
      </div>

      <!-- Aside -->
      <aside class="grid" style="gap:1rem;" aria-label="Loyalty and shortcuts">
        <div class="loyalty-card">
          <div class="flex between items-center">
            <span class="tier">Orbital Miles · <?= e($tierLabel) ?></span>
            <span class="badge" style="background:rgba(255,255,255,.18);color:#fff;"><?= e(strtoupper(substr((string) $user['first_name'], 0, 1) . substr((string) $user['last_name'], 0, 1))) ?></span>
          </div>
          <div class="flex between items-center" style="margin-top:.5rem;">
            <div class="tiny" style="color:#cfe0f5;letter-spacing:.08em;text-transform:uppercase;font-weight:750;">Available points</div>
            <div class="tiny" style="color:#cfe0f5;"><?= number_format($points) ?> pts</div>
          </div>
          <div class="pts"><?= e(number_format($points)) ?> <small style="font-size:.9rem;font-weight:600;color:#dbe7f7;">points</small></div>
          <div class="bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) $progress ?>" aria-label="Progress to next loyalty tier"><span style="width:<?= (int) $progress ?>%;"></span></div>
          <div class="tiny" style="color:#dbe7f7;">
            <?php if ($nextTier): ?>
              <?= e(number_format($pointsToNext)) ?> points to <strong style="color:#fff;"><?= e((string) $nextTier['name']) ?></strong>
            <?php else: ?>
              You’ve reached our highest tier — <strong style="color:#fff;">Platinum</strong>. Thank you for flying with us!
            <?php endif; ?>
          </div>
          <div class="tiny" style="color:#cfe0f5;margin-top:.55rem;">Redeem 100 points = $1 off any booking at checkout · Earn 5 points per $1.</div>
        </div>

        <div class="card card-pad">
          <div class="uppercase muted mb-1">Your <?= e($tierLabel) ?> benefits</div>
          <ul class="timeline-list">
            <?php foreach ($tierPerks[$tier] ?? $tierPerks['member'] as $perk): ?>
              <li><strong><?= e($perk) ?></strong></li>
            <?php endforeach; ?>
          </ul>
        </div>

        <div class="card card-pad">
          <div class="uppercase muted mb-1">Quick actions</div>
          <div class="action-tiles" style="grid-template-columns:1fr;">
            <a class="action-tile" href="<?= e(url('/manage')) ?>">
              <span class="ico" aria-hidden="true">▦</span>
              Manage a booking
              <small>Retrieve any trip with your PNR and last name.</small>
            </a>
            <a class="action-tile" href="<?= e(url('/flight-status')) ?>">
              <span class="ico" aria-hidden="true">◎</span>
              Flight status
              <small>Live gate, terminal and delay updates.</small>
            </a>
            <a class="action-tile" href="<?= e(url('/')) ?>">
              <span class="ico" aria-hidden="true">✈</span>
              Book a flight
              <small>Search our global network and use your points.</small>
            </a>
          </div>
        </div>

        <div class="card card-pad small muted">
          Signed in as <strong style="color:var(--navy);"><?= e((string) $user['email']) ?></strong>
          <form method="post" action="<?= e(url('/logout')) ?>" class="mt-1">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline btn-sm btn-block">Sign out</button>
          </form>
        </div>
      </aside>
    </div>
  </div>
</section>
