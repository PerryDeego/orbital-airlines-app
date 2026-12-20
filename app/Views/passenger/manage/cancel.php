<?php
/**
 * Cancel booking with an instant, jurisdiction-aware refund or voucher quote.
 *
 * @var array $booking
 * @var array $quoteOriginal RefundService::quote(..., 'original')
 * @var array $quoteVoucher  RefundService::quote(..., 'voucher')
 * @var int   $paxCount
 */
$pnr = (string) $booking['pnr'];
$first = $booking['segments'][0] ?? null;
$last = $booking['segments'][count($booking['segments']) - 1] ?? null;
$money = static fn (int $cents): string => format_cents($cents);
$refundReason = static function (array $q): string {
    return (string) ($q['rule_applied'] ?? '');
};
?>
<section class="page-head page-head-compact">
  <div class="container">
    <div class="flex between items-center flex-wrap gap-sm">
      <div>
        <div class="uppercase" style="color:var(--gold-300);">PNR <?= e($pnr) ?></div>
        <h1>Cancel booking</h1>
        <p>Review your refund or travel voucher quote before you confirm. Nothing is cancelled until you submit.</p>
      </div>
      <a class="btn btn-ghost btn-sm" style="color:#fff;" href="<?= e(url('/manage/' . $pnr)) ?>">← Keep my booking</a>
    </div>
  </div>
</section>

<section class="page-body">
  <div class="container">
    <form method="post" action="<?= e(url('/manage/' . $pnr . '/cancel')) ?>" id="cancel-form" data-validate
          data-confirm="Cancel booking <?= e($pnr) ?> and request the selected refund or voucher? This cannot be undone." novalidate>
      <?= csrf_field() ?>
      <div class="detail-grid" style="grid-template-columns: minmax(0, 1fr) 360px;align-items:start;">
        <div class="grid" style="gap:1.2rem;">
          <!-- Trip being cancelled -->
          <div class="card">
            <div class="card-head">
              <h2>Trip being cancelled</h2>
              <span class="badge badge-gold"><?= e(cabin_label((string) $booking['cabin_class'])) ?> · <?= (int) $paxCount ?> passenger<?= (int) $paxCount === 1 ? '' : 's' ?></span>
            </div>
            <div class="card-body" style="padding-top:.4rem;padding-bottom:.6rem;">
              <?php foreach ($booking['segments'] as $seg): ?>
                <div class="itinerary-seg">
                  <div class="when">
                    <strong><?= e(format_date($seg['departure_at'], 'D d M Y')) ?></strong>
                    <span><?= e(format_time($seg['departure_at'])) ?> UTC</span>
                  </div>
                  <div class="route">
                    <div class="cities"><?= e($seg['origin_city']) ?> (<?= e($seg['origin_iata']) ?>) → <?= e($seg['destination_city']) ?> (<?= e($seg['destination_iata']) ?>)</div>
                    <div class="meta">
                      <span class="badge badge-outline"><?= e((string) $seg['flight_no']) ?></span>
                      <span class="badge badge-gold"><?= e((string) $seg['fare_name']) ?></span>
                      <?php if ($seg['refundable']): ?>
                        <span class="badge badge-green">Refundable fare<?= (float) $seg['refund_fee'] > 0 ? ' · fee ' . e(format_money((float) $seg['refund_fee'])) : '' ?></span>
                      <?php else: ?>
                        <span class="badge badge-amber">Non-refundable fare</span>
                      <?php endif; ?>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
            <div class="card-foot small muted">
              Paid <?= e(format_money((float) $booking['grand_total'])) ?> on <?= e(format_datetime($booking['created_at'], 'd M Y')) ?>. Cancelling releases your seats and voids your e-tickets.
            </div>
          </div>

          <!-- Refund method -->
          <div class="card">
            <div class="card-head">
              <h2>How would you like your refund?</h2>
              <span class="badge badge-sky">Jurisdiction-aware</span>
            </div>
            <div class="card-body">
              <div role="radiogroup" aria-label="Refund method">
                <label class="refund-option">
                  <input type="radio" name="refund_method" value="original" checked data-refund-method>
                  <span>
                    <strong>Refund to original payment method</strong>
                    <span class="small muted">Returned to the card, wallet or points used at checkout. Posted within 5–10 business days.</span>
                  </span>
                  <span class="amt"><?= e($money((int) $quoteOriginal['cash_cents'])) ?></span>
                </label>
                <label class="refund-option">
                  <input type="radio" name="refund_method" value="voucher" data-refund-method>
                  <span>
                    <strong>Travel voucher <span class="badge badge-gold">+10% bonus</span></strong>
                    <span class="small muted">Instant voucher code valid for 12 months on any Orbital Airlines flight. Includes a 10% bonus on the cash value.</span>
                  </span>
                  <span class="amt"><?= e($money((int) $quoteVoucher['refund_cents'])) ?></span>
                </label>
              </div>

              <div class="mt-2" data-refund-detail="original">
                <div class="uppercase muted tiny mb-1">Quote — original payment method</div>
                <div class="small" style="color:var(--navy);font-weight:700;"><?= e($refundReason($quoteOriginal)) ?></div>
                <p class="small muted" style="margin:.3rem 0 .2rem;"><?= e((string) $quoteOriginal['explanation']) ?></p>
                <ul class="breakdown-list">
                  <?php foreach ($quoteOriginal['breakdown'] as $line): ?>
                    <li><span><?= e((string) $line['label']) ?></span><strong><?= (int) $line['amount_cents'] < 0 ? '−' : '' ?><?= e($money(abs((int) $line['amount_cents']))) ?></strong></li>
                  <?php endforeach; ?>
                  <li style="border-top:1px solid var(--line);margin-top:.3rem;padding-top:.4rem;"><span><strong style="color:var(--navy);">Total refund</strong></span><strong style="color:var(--navy);font-size:1.05rem;"><?= e($money((int) $quoteOriginal['refund_cents'])) ?></strong></li>
                </ul>
                <?php if (!empty($quoteOriginal['modules'])): ?>
                  <div class="flex flex-wrap gap-sm mt-1">
                    <?php foreach ($quoteOriginal['modules'] as $mod): ?>
                      <span class="badge badge-outline"><?= e((string) (is_array($mod) ? ($mod['label'] ?? $mod['code'] ?? '') : $mod)) ?></span>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>

              <div class="mt-2 hidden" data-refund-detail="voucher">
                <div class="uppercase muted tiny mb-1">Quote — travel voucher</div>
                <div class="small" style="color:var(--navy);font-weight:700;"><?= e($refundReason($quoteVoucher)) ?></div>
                <p class="small muted" style="margin:.3rem 0 .2rem;"><?= e((string) $quoteVoucher['explanation']) ?></p>
                <ul class="breakdown-list">
                  <?php foreach ($quoteVoucher['breakdown'] as $line): ?>
                    <li><span><?= e((string) $line['label']) ?></span><strong><?= (int) $line['amount_cents'] < 0 ? '−' : '' ?><?= e($money(abs((int) $line['amount_cents']))) ?></strong></li>
                  <?php endforeach; ?>
                  <li style="border-top:1px solid var(--line);margin-top:.3rem;padding-top:.4rem;"><span><strong style="color:var(--navy);">Total voucher value</strong></span><strong style="color:var(--navy);font-size:1.05rem;"><?= e($money((int) $quoteVoucher['refund_cents'])) ?></strong></li>
                </ul>
                <div class="small muted mt-1">Voucher code is issued immediately by email and stored on your booking.</div>
              </div>
            </div>
          </div>

          <!-- Reason & confirm -->
          <div class="card">
            <div class="card-head"><h2>Confirm cancellation</h2></div>
            <div class="card-body">
              <div class="field">
                <label for="cancel-reason">Reason for cancelling <span class="muted">(optional)</span></label>
                <select id="cancel-reason" name="reason">
                  <option value="">Select a reason…</option>
                  <option value="Change of plans">Change of plans</option>
                  <option value="Found a better fare">Found a better fare</option>
                  <option value="Booked by mistake">Booked by mistake</option>
                  <option value="Medical or personal emergency">Medical or personal emergency</option>
                  <option value="Other">Other</option>
                </select>
                <div class="field-hint">This helps us improve — it does not affect your refund.</div>
              </div>
              <label class="check terms-check" for="confirm-cancel" style="margin-top:.4rem;">
                <input type="checkbox" id="confirm-cancel" name="confirm_cancel" value="1" required>
                <span>I understand this cancels my booking <strong><?= e($pnr) ?></strong> for all <?= (int) $paxCount ?> passenger<?= (int) $paxCount === 1 ? '' : 's' ?>, releases my seats and voids my e-tickets. I have reviewed the refund quote above.</span>
              </label>
            </div>
            <div class="card-foot flex between items-center flex-wrap gap-sm">
              <a class="btn btn-outline" href="<?= e(url('/manage/' . $pnr)) ?>">Keep my booking</a>
              <button type="submit" class="btn btn-danger-solid btn-lg" data-cancel-submit>Cancel booking &amp; request refund</button>
            </div>
          </div>
        </div>

        <!-- Aside -->
        <aside class="grid" style="gap:1rem;" aria-label="Refund summary">
          <div class="summary-card">
            <div class="sum-head">
              <h3>Refund quote</h3>
              <span class="badge badge-sky">Instant estimate</span>
            </div>
            <div class="sum-body">
              <ul class="price-lines">
                <li><span>Amount paid</span><span><?= e(format_money((float) $booking['grand_total'])) ?></span></li>
                <li><span>Refund to original method</span><span><?= e($money((int) $quoteOriginal['refund_cents'])) ?></span></li>
                <li><span>Voucher value (+10%)</span><span><?= e($money((int) $quoteVoucher['refund_cents'])) ?></span></li>
                <li><span>Forfeited (non-refundable)</span><span><?= e($money((int) $quoteOriginal['forfeited_cents'])) ?></span></li>
                <li class="total"><span data-cancel-total-label>You receive (original method)</span><span data-cancel-total><?= e($money((int) $quoteOriginal['refund_cents'])) ?></span></li>
              </ul>
              <p class="price-note mb-0">Rules applied automatically: US DOT 24-hour full refund where the itinerary touches the US and you cancel within the window, EU/UK passenger-rights notice where you depart the EU/UK, then your fare family rules.</p>
            </div>
          </div>
          <div class="card card-pad small">
            <div class="uppercase muted mb-1">What happens after you cancel</div>
            <ol class="timeline-list">
              <li><div class="when">Immediately</div><strong>Seats released</strong><div class="small muted">E-tickets are voided and the booking is marked cancelled.</div></li>
              <li><div class="when">Minutes</div><strong>Confirmation email</strong><div class="small muted">Receipt of your refund or voucher code is emailed to <?= e((string) $booking['contact_email']) ?>.</div></li>
              <li><div class="when">5–10 business days</div><strong>Refund posted</strong><div class="small muted">Card refunds are processed by your bank; vouchers are instant.</div></li>
            </ol>
          </div>
        </aside>
      </div>
    </form>
  </div>
</section>

<script>
(function () {
  var form = document.getElementById('cancel-form');
  if (!form) return;
  var amounts = {
    original: <?= json_encode($money((int) $quoteOriginal['refund_cents'])) ?>,
    voucher: <?= json_encode($money((int) $quoteVoucher['refund_cents'])) ?>
  };
  var labels = { original: 'You receive (original method)', voucher: 'Voucher value (incl. +10% bonus)' };
  var totalEl = form.querySelector('[data-cancel-total]');
  var labelEl = form.querySelector('[data-cancel-total-label]');
  var check = document.getElementById('confirm-cancel');
  var submit = form.querySelector('[data-cancel-submit]');
  form.querySelectorAll('[data-refund-method]').forEach(function (radio) {
    radio.addEventListener('change', function () {
      var v = radio.value;
      form.querySelectorAll('[data-refund-detail]').forEach(function (d) {
        d.classList.toggle('hidden', d.getAttribute('data-refund-detail') !== v);
      });
      if (totalEl) totalEl.textContent = amounts[v] || '';
      if (labelEl) labelEl.textContent = labels[v] || '';
    });
  });
  if (check && submit) {
    submit.disabled = !check.checked;
    check.addEventListener('change', function () { submit.disabled = !check.checked; });
  }
})();
</script>
