<?php
/**
 * Checkout step 3: payment (simulated card gateway, digital wallets, Orbital Miles points).
 *
 * @var array $draft
 * @var array $quote
 * @var array|null $user
 * @var int $pointsNeeded
 * @var int $pointsRate
 * @var array $errors
 * @var array $jsConfig
 */
$pax = $draft['criteria']['pax'];
$paxCount = (int) $pax['adults'] + (int) $pax['children'] + (int) $pax['infants'];
$family = $quote['family'];
$flights = $quote['flights'];
$legs = array_values($draft['flights']);
$remaining = max(0, ((int) $draft['hold_expires_at']) - time());
$timerText = sprintf('%d:%02d', intdiv($remaining, 60), $remaining % 60);
$backParams = $jsConfig['searchParams'] ?? [];
$userPoints = (int) ($user['loyalty_points'] ?? 0);
$canPayPoints = $user && $userPoints >= $pointsNeeded;
$earnRate = max(0, (int) setting('loyalty_points_per_usd', 5));
$earnPoints = (int) floor(((int) $quote['grand_total_cents']) / 100 * $earnRate);
$paymentError = $errors['payment'] ?? null;
$stripeReturn = !empty($_GET['payment_intent_client_secret']);
$stripeMode = !empty($stripeActive) && empty($stripeError);
$stripeUnavailable = !empty($stripeActive) && !empty($stripeError);
$fieldErrors = [];
foreach ($errors as $k => $msg) {
    if (str_starts_with((string) $k, 'field_')) {
        $fieldErrors[] = (string) $msg;
    }
}
$jsJson = json_encode($jsConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<div class="checkout-head">
  <div class="container">
    <div class="flex between items-start flex-wrap gap-sm">
      <div>
        <h1>Payment</h1>
        <ol class="steps" aria-label="Checkout progress">
          <li class="is-done"><span class="num" aria-hidden="true">✓</span> Fare, seats &amp; extras</li>
          <li class="is-done"><span class="num" aria-hidden="true">✓</span> Passenger details</li>
          <li class="is-active"><span class="num" aria-hidden="true">3</span> Payment</li>
        </ol>
      </div>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('/booking/passengers')) ?>">← Back to passenger details</a>
    </div>
  </div>
</div>

<script type="application/json" id="checkout-config"><?= $jsJson ?></script>

<form id="payment-form" method="post" action="<?= e(url('/booking/pay')) ?>" class="container checkout-grid" data-checkout-form data-payment-amount="USD $<?= e(number_format((int) $quote['grand_total_cents'] / 100, 2, '.', ',')) ?>"
      data-stripe-mode="<?= $stripeMode ? '1' : '0' ?>"
      data-stripe-key="<?= e((string) ($stripePublishableKey ?? '')) ?>"
      data-stripe-client-secret="<?= e((string) ($stripeIntent['client_secret'] ?? '')) ?>"
      data-stripe-intent-id="<?= e((string) ($stripeIntent['id'] ?? '')) ?>"
      data-stripe-prepare-url="<?= e(url('/booking/stripe/prepare')) ?>"
      novalidate autocomplete="off">
  <?= csrf_field() ?>

  <div class="checkout-main">
    <div class="alert alert-error hidden" role="alert" data-payment-error></div>
    <?php if ($paymentError): ?>
      <div class="alert alert-error" role="alert">
        <span class="alert-icon" aria-hidden="true">!</span>
        <div class="grow">
          <strong>Payment could not be completed.</strong> <?= e((string) $paymentError) ?>
          <?php if ($fieldErrors): ?><div class="small mt-1"><?= e(implode(' ', $fieldErrors)) ?></div><?php endif; ?>
          <div class="small mt-1">Your seats are still held — check your details and try again before the timer runs out.</div>
        </div>
      </div>
    <?php endif; ?>
    <?php if ($stripeUnavailable): ?>
      <div class="alert alert-error" role="alert">
        <span class="alert-icon" aria-hidden="true">!</span>
        <div class="grow"><?= e((string) $stripeError) ?> Card payments are temporarily unavailable. Choose another payment method or try again later.</div>
      </div>
    <?php endif; ?>

    <section class="card" aria-labelledby="method-heading">
      <div class="card-head">
        <h2 id="method-heading">How would you like to pay?</h2>
        <span class="badge badge-green">🔒 Secure checkout</span>
      </div>
      <div class="card-body">
        <div class="pay-methods" role="radiogroup" aria-label="Payment method">
          <label class="pay-method is-selected">
            <input type="radio" name="method" value="card" <?= $stripeUnavailable ? 'disabled' : '' ?> <?= $stripeUnavailable ? '' : 'checked' ?>>
            <span class="pm-ico" aria-hidden="true">💳</span>
            <span class="pm-text"><strong>Credit or debit card</strong><small><?= $stripeMode ? 'Securely processed by Stripe' : 'Visa, Mastercard, American Express, Discover' ?></small></span>
            <span class="badge badge-outline">Recommended</span>
          </label>

          <label class="pay-method">
            <input type="radio" name="method" value="wallet" <?= $stripeUnavailable ? 'checked' : '' ?>>
            <span class="pm-ico" aria-hidden="true">📱</span>
            <span class="pm-text"><strong>Digital wallet</strong><small>OrbitalPay, PayPal, Apple Pay or Google Pay</small></span>
          </label>

          <label class="pay-method<?= $canPayPoints ? '' : ' is-disabled' ?>">
            <input type="radio" name="method" value="points" <?= $canPayPoints ? '' : 'disabled' ?>>
            <span class="pm-ico" aria-hidden="true">★</span>
            <span class="pm-text">
              <strong>Orbital Miles points</strong>
              <small>
                <?php if ($canPayPoints): ?>
                  Use <?= number_format($pointsNeeded) ?> points to pay in full — you have <?= number_format($userPoints) ?> points.
                <?php elseif ($user): ?>
                  You need <?= number_format($pointsNeeded) ?> points (you have <?= number_format($userPoints) ?>). <?= e($pointsRate) ?> points = $1.
                <?php else: ?>
                  Sign in before checkout to pay with points. <?= e($pointsRate) ?> points = $1.
                <?php endif; ?>
              </small>
            </span>
          </label>
        </div>

        <!-- Card panel -->
        <div class="pay-panel<?= $stripeUnavailable ? ' hidden' : '' ?>" data-pay-panel="card">
          <?php if ($stripeUnavailable): ?>
            <p class="field-hint">Card payments are unavailable until Stripe is configured.</p>
          <?php elseif ($stripeMode): ?>
            <input type="hidden" name="payment_provider" value="stripe">
            <input type="hidden" name="stripe_payment_intent_id" value="">
            <div class="field-hint mb-1">Card details are entered directly into Stripe’s secure payment form. Orbital Airlines never receives or stores your card number or security code.</div>
            <?php if ($savedPaymentMethods): ?>
              <fieldset class="card card-pad mb-1">
                <legend class="small"><strong>Choose a saved card or use a new card</strong></legend>
                <label class="check">
                  <input type="radio" name="saved_payment_method" value="" checked data-saved-payment>
                  <span>Use a new card</span>
                </label>
                <?php foreach ($savedPaymentMethods as $savedCard): ?>
                  <label class="check mt-1">
                    <input type="radio" name="saved_payment_method" value="<?= e((string) $savedCard['stripe_payment_method_id']) ?>" data-saved-payment>
                    <span><?= e(title_case((string) $savedCard['card_brand'])) ?> ending in <?= e((string) $savedCard['card_last4']) ?> · expires <?= e(sprintf('%02d/%02d', (int) $savedCard['exp_month'], (int) $savedCard['exp_year'] % 100)) ?></span>
                  </label>
                <?php endforeach; ?>
              </fieldset>
            <?php endif; ?>
            <div id="stripe-payment-element" class="field" aria-label="Secure card entry"></div>
            <?php if ($user): ?>
              <label class="check mt-1" for="save-payment-method">
                <input type="checkbox" id="save-payment-method" name="save_payment_method" value="1">
                <span>Save this card to my account for faster future bookings. Stripe stores the card; Orbital keeps only its token and masked details. I can remove it anytime.</span>
              </label>
            <?php endif; ?>
          <?php else: ?>
          <div class="flex flex-wrap gap-lg items-start">
            <div class="grow" style="min-width:min(320px, 100%);">
              <div class="field">
                <label for="card-name">Cardholder name</label>
                <input type="text" id="card-name" name="card_name" data-card-name maxlength="60" placeholder="As printed on the card" autocomplete="cc-name" required>
              </div>
              <div class="field">
                <label for="card-number">Card number</label>
                <input type="text" id="card-number" name="card_number" data-card-number inputmode="numeric" maxlength="19" placeholder="1234 5678 9012 3456" autocomplete="cc-number" required>
              </div>
              <div class="form-grid">
                <div class="field">
                  <label for="card-expiry">Expiry date</label>
                  <input type="text" id="card-expiry" name="card_expiry" data-card-expiry inputmode="numeric" maxlength="5" placeholder="MM/YY" autocomplete="cc-exp" required>
                </div>
                <div class="field">
                  <label for="card-cvv">Security code</label>
                  <input type="text" id="card-cvv" name="card_cvv" data-card-cvv inputmode="numeric" maxlength="4" placeholder="CVV" autocomplete="cc-csc" required>
                </div>
              </div>
              <div class="test-cards" aria-label="Fill a test card">
                <button type="button" data-test-card="4242424242424242" data-test-name="ORBITAL TEST TRAVELLER" data-test-exp="12/29" data-test-cvv="123">Visa · approved 4242</button>
                <button type="button" data-test-card="5555555555554444" data-test-name="ORBITAL TEST TRAVELLER" data-test-exp="12/29" data-test-cvv="123">Mastercard · approved 5555</button>
                <button type="button" data-test-card="378282246310005" data-test-name="ORBITAL TEST TRAVELLER" data-test-exp="12/29" data-test-cvv="1234">Amex · approved 3782</button>
                <button type="button" data-test-card="4000000000000002" data-test-name="ORBITAL TEST TRAVELLER" data-test-exp="12/29" data-test-cvv="123">Visa · declined 0002</button>
                <button type="button" data-test-card="4000000000009995" data-test-name="ORBITAL TEST TRAVELLER" data-test-exp="12/29" data-test-cvv="123">Visa · insufficient funds 9995</button>
              </div>
              <div class="field-hint mt-1">Demo gateway: these test cards simulate approvals and declines. Use any future expiry date and any 3-digit CVV (4 digits for Amex).</div>
            </div>
            <div class="card-visual" aria-hidden="true">
              <div class="cv-top"><span>Orbital Pay</span><span data-cv-brand>Orbital Pay</span></div>
              <div class="cv-num" data-cv-num>•••• •••• •••• ••••</div>
              <div class="cv-bottom">
                <span>CARDHOLDER<strong data-cv-name>CARDHOLDER NAME</strong></span>
                <span>EXPIRES<strong data-cv-exp>MM/YY</strong></span>
              </div>
            </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Wallet panel -->
        <div class="pay-panel hidden" data-pay-panel="wallet">
          <div class="pay-methods" role="radiogroup" aria-label="Digital wallet">
            <label class="pay-method is-selected">
              <input type="radio" name="wallet" value="orbitalpay" checked>
              <span class="pm-ico" aria-hidden="true">◎</span>
              <span class="pm-text"><strong>OrbitalPay</strong><small>Instant approval using your saved Orbital balance</small></span>
            </label>
            <label class="pay-method">
              <input type="radio" name="wallet" value="paypal">
              <span class="pm-ico" aria-hidden="true">P</span>
              <span class="pm-text"><strong>PayPal</strong><small>You’ll confirm the payment in a simulated PayPal step</small></span>
            </label>
            <label class="pay-method">
              <input type="radio" name="wallet" value="applepay">
              <span class="pm-ico" aria-hidden="true"></span>
              <span class="pm-text"><strong>Apple Pay</strong><small>Pay with Face ID / Touch ID on supported devices</small></span>
            </label>
            <label class="pay-method">
              <input type="radio" name="wallet" value="googlepay">
              <span class="pm-ico" aria-hidden="true">G</span>
              <span class="pm-text"><strong>Google Pay</strong><small>Pay with your saved Google payment method</small></span>
            </label>
          </div>
          <p class="field-hint">All wallet options are simulated for this demo and approve instantly.</p>
        </div>

        <!-- Points panel -->
        <div class="pay-panel hidden" data-pay-panel="points">
          <div class="flex between items-center flex-wrap gap-sm">
            <div>
              <strong style="color:var(--navy);">Pay in full with Orbital Miles</strong>
              <div class="small muted">Redeem <?= number_format($pointsNeeded) ?> points (<?= e($pointsRate) ?> points = $1). No cash charge will be made.</div>
            </div>
            <span class="badge badge-gold">★ <?= number_format($pointsNeeded) ?> pts</span>
          </div>
          <?php if ($user): ?>
            <p class="small muted mt-1 mb-0">Your balance after this booking: <strong><?= number_format(max(0, $userPoints - $pointsNeeded)) ?> points</strong>. Points are not earned on the points-paid portion.</p>
          <?php endif; ?>
        </div>

        <?php if ($stripeMode): ?>
          <p class="field-hint mt-1">Stripe test mode is active. Card data is sent directly to Stripe and never passes through Orbital Airlines’ server.</p>
        <?php elseif (!$stripeActive): ?>
          <p class="field-hint mt-1">Demo mode is active because Stripe test keys are not configured. Demo card details are used only for the simulated payment and are not stored.</p>
        <?php endif; ?>
      </div>
    </section>

    <section class="card" aria-labelledby="review-heading">
      <div class="card-head">
        <h2 id="review-heading">Review your booking</h2>
        <a class="btn btn-sm btn-ghost" href="<?= e(url('/booking/passengers')) ?>">Edit passengers</a>
      </div>
      <div class="card-body">
        <div class="detail-grid">
          <div>
            <div class="uppercase muted mb-1">Itinerary</div>
            <?php foreach ($legs as $i => $_fid): $f = $flights[$i] ?? null; if (!$f) { continue; } ?>
              <div class="leg-mini" style="align-items:center;">
                <div class="dir"><?= e($f['origin_iata']) ?> → <?= e($f['destination_iata']) ?></div>
                <div class="det grow"><?= e((string) $f['flight_no']) ?> · <?= e(format_date($f['departure_at'], 'D d M Y')) ?> · <?= e(format_time($f['departure_at'])) ?>–<?= e(format_time($f['arrival_at'])) ?> UTC</div>
                <span class="badge badge-outline"><?= e(implode(', ', array_column($draft['seats'][$i] ?? [], 'seat'))) ?></span>
              </div>
            <?php endforeach; ?>
            <div class="small muted mt-1">Fare family: <strong><?= e((string) $family['name']) ?></strong> · <?= e(cabin_label((string) $draft['criteria']['cabin'])) ?></div>
          </div>
          <div>
            <div class="uppercase muted mb-1">Travellers (<?= (int) $paxCount ?>)</div>
            <?php foreach ($draft['passengers'] as $p): ?>
              <div class="small" style="padding:.2rem 0;color:var(--ink);">
                <strong><?= e(trim(($p['title'] ?? '') . ' ' . $p['first_name'] . ' ' . $p['last_name'])) ?></strong>
                <span class="muted">· <?= e(title_case((string) $p['passenger_type'])) ?></span>
              </div>
            <?php endforeach; ?>
            <div class="small muted mt-1">Contact: <?= e((string) ($draft['contact']['email'] ?? '')) ?> · <?= e((string) ($draft['contact']['phone'] ?? '')) ?></div>
            <?php if (!empty($draft['ancillaries'])): ?>
              <div class="tiny muted mt-1">Extras added: <?= count($draft['ancillaries']) ?> item type<?= count($draft['ancillaries']) === 1 ? '' : 's' ?> (included in the total).</div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </section>

    <div class="terms-check">
      <label class="check" for="terms-check">
        <input type="checkbox" id="terms-check" name="terms" value="1" required data-terms-check>
        <span>I have reviewed my itinerary and passenger details and I accept the <strong>fare rules</strong>, <a href="<?= e(url('/manage')) ?>#conditions" target="_blank" rel="noopener">conditions of carriage</a> and privacy policy. I understand that promotional fares may be non-refundable and that government taxes may still apply.</span>
      </label>
    </div>
  </div>

  <aside class="checkout-aside" aria-label="Payment summary">
    <div class="summary-card">
      <div class="sum-head">
        <h3>Total to pay</h3>
        <span class="hold-timer" data-hold-timer title="Time remaining to complete payment">⏱ <?= e($timerText) ?></span>
      </div>
      <div class="sum-body">
        <ul class="price-lines">
          <li><span>Tickets · <?= (int) $paxCount ?> traveller<?= $paxCount === 1 ? '' : 's' ?> <span class="muted small">(<?= e((string) $family['code']) ?>)</span></span><span><?= e(format_cents((int) $quote['fare_total_cents'])) ?></span></li>
          <li><span>Taxes, fees &amp; carrier charges</span><span><?= e(format_cents((int) $quote['taxes_total_cents'])) ?></span></li>
          <li><span>Seats</span><span><?= e(format_cents((int) $quote['seats_total_cents'])) ?></span></li>
          <li><span>Extras</span><span><?= e(format_cents((int) $quote['ancillaries_total_cents'])) ?></span></li>
          <?php if ((int) $quote['discount_total_cents'] > 0): ?>
            <li class="is-discount"><span>Promotion discount<?= !empty($quote['promo']) ? ' (' . e((string) $quote['promo']['code']) . ')' : '' ?></span><span>−<?= e(format_cents((int) $quote['discount_total_cents'])) ?></span></li>
          <?php endif; ?>
          <li class="total"><span>Total</span><span><?= e(format_cents((int) $quote['grand_total_cents'])) ?></span></li>
        </ul>
        <p class="price-note">Charged in USD; your card issuer converts at their rate. Display currency: <?= e(current_currency()) ?>.</p>
        <?php if ($earnPoints > 0): ?>
          <div class="promo-applied" style="background:var(--navy-50);border-color:#b7c8e0;color:var(--navy);">
            <span>★ Earn <strong><?= number_format($earnPoints) ?> Orbital Miles</strong> when paid by card or wallet</span>
          </div>
        <?php endif; ?>
      </div>
      <div class="sum-foot">
        <button type="submit" class="btn btn-primary btn-lg btn-block">Pay <?= e(format_cents((int) $quote['grand_total_cents'])) ?> &amp; get e-ticket</button>
        <div class="secure-note mt-1">
          <span aria-hidden="true">🔒</span>
          <span><?= $stripeMode ? 'Stripe test-mode checkout. ' : 'Demo checkout. ' ?>By paying you agree to the fare rules shown above. Your seats are only confirmed once payment succeeds.</span>
        </div>
      </div>
    </div>
    <div class="card card-pad small">
      <strong style="color:var(--navy);">What happens next?</strong>
      <p class="muted mb-0 mt-1">You’ll get a 6-character PNR, a 13-digit e-ticket number for every passenger and a confirmation email with a calendar invite. Manage your booking any time with your PNR and last name.</p>
    </div>
  </aside>
</form>

<div class="modal-backdrop" id="hold-modal" role="dialog" aria-modal="true" aria-labelledby="hold-modal-title">
  <div class="modal">
    <div class="modal-ico" aria-hidden="true">⏱</div>
    <h2 id="hold-modal-title">Your seat hold has expired</h2>
    <p>Time ran out before payment was completed, so your seats were released. Nothing has been charged. Choose your seats again to restart the hold.</p>
    <div class="flex center flex-wrap mt-2">
      <a class="btn btn-primary" href="<?= e(url('/booking/options', ['fresh' => 1])) ?>">Choose seats again</a>
      <a class="btn btn-ghost" href="<?= e(url('/flights/search', $backParams)) ?>">Back to results</a>
    </div>
  </div>
</div>

<?php if ($stripeMode): ?><script src="https://js.stripe.com/v3/"></script><?php endif; ?>
<script src="<?= e(asset('js/checkout.js')) ?>"></script>
