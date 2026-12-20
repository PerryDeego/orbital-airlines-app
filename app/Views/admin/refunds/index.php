<?php
/**
 * Refund queue: pending, approved, rejected and processed refunds/credits.
 *
 * @var array  $refunds  rf.* + pnr, contact_email, booking_status, grand_total
 * @var string $status   ''|pending|approved|rejected|processed
 */
$tabs = [
    ''          => 'All',
    'pending'   => 'Pending',
    'approved'  => 'Approved',
    'processed' => 'Processed',
    'rejected'  => 'Rejected',
];
$statusMap = [
    'pending'   => ['badge-amber', 'Pending'],
    'approved'  => ['badge-sky', 'Approved'],
    'processed' => ['badge-green', 'Processed'],
    'rejected'  => ['badge-red', 'Rejected'],
];
$bookingBadge = [
    'pending_payment' => 'badge-amber', 'confirmed' => 'badge-green', 'checked_in' => 'badge-sky',
    'cancelled'       => 'badge-red', 'refunded' => 'badge-slate', 'completed' => 'badge-slate',
];
$counts = array_fill_keys(array_keys($statusMap), 0);
$sumProcessed = 0.0;
$sumPending = 0.0;
foreach ($refunds as $r) {
    if (isset($counts[$r['status']])) { $counts[$r['status']]++; }
    if (in_array($r['status'], ['processed', 'approved'], true)) { $sumProcessed += (float) $r['amount']; }
    if ($r['status'] === 'pending') { $sumPending += (float) $r['amount']; }
}
?>
<div class="admin-tabs" role="tablist" aria-label="Refund status">
  <?php foreach ($tabs as $code => $label): ?>
    <a href="<?= e(url('/admin/refunds', $code === '' ? [] : ['status' => $code])) ?>" class="<?= $status === $code ? 'is-active' : '' ?>" role="tab" aria-selected="<?= $status === $code ? 'true' : 'false' ?>">
      <?= e($label) ?><?php if ($code !== '' && $counts[$code] > 0): ?> <span style="font-weight:600;opacity:.75;margin-left:.25rem;font-size:.78rem;"><?= (int) $counts[$code] ?></span><?php endif; ?>
    </a>
  <?php endforeach; ?>
</div>

<div class="kpi-grid">
  <div class="kpi is-gold">
    <div class="k">Pending refund value</div>
    <div class="v"><?= e(format_money($sumPending)) ?></div>
    <div class="s"><?= (int) $counts['pending'] ?> request<?= $counts['pending'] === 1 ? '' : 's' ?> awaiting a decision</div>
  </div>
  <div class="kpi is-green">
    <div class="k">Processed / approved value</div>
    <div class="v"><?= e(format_money($sumProcessed)) ?></div>
    <div class="s"><?= (int) $counts['processed'] ?> processed · <?= (int) $counts['approved'] ?> approved</div>
  </div>
  <div class="kpi is-violet">
    <div class="k">Rejected</div>
    <div class="v"><?= (int) $counts['rejected'] ?></div>
    <div class="s">Requests declined by staff</div>
  </div>
  <div class="kpi is-sky">
    <div class="k">Showing</div>
    <div class="v"><?= count($refunds) ?></div>
    <div class="s"><?= $status === '' ? 'All statuses' : e($tabs[$status] ?? $status) . ' only' ?> · latest 200</div>
  </div>
</div>

<div class="alert alert-info mb-3" role="note">
  <span class="alert-icon" aria-hidden="true">↩</span>
  <div class="grow small">
    <strong>How the queue works.</strong> Passengers who cancel a refundable trip to the original payment method create a <em>pending</em> refund here for finance to approve and pay out. Voucher credits and immediate refunds are recorded as <em>processed</em>. Use <strong>Approve</strong> to accept a pending request, <strong>Process</strong> to mark it paid, or <strong>Reject</strong> to decline it. Every action is written to the immutable audit trail.
  </div>
</div>

<?php if (!$refunds): ?>
  <div class="card no-results">
    <div class="big" aria-hidden="true">🧾</div>
    <h2 class="mb-1"><?= $status === '' ? 'No refunds yet' : 'No ' . e($tabs[$status] ?? $status) . ' refunds' ?></h2>
    <p class="muted" style="max-width:520px;margin:0 auto 1rem;">
      <?php if ($status === ''): ?>
        When a passenger or support agent cancels a booking with a refund or voucher value, the record appears here with the jurisdiction rule that was applied.
      <?php else: ?>
        There are no refund requests with this status right now. Switch to another tab to see the rest of the queue.
      <?php endif; ?>
    </p>
    <?php if ($status !== ''): ?><a class="btn btn-outline" href="<?= e(url('/admin/refunds')) ?>">View all refunds</a><?php endif; ?>
  </div>
<?php else: ?>
  <div class="grid" style="gap:.7rem;">
    <?php foreach ($refunds as $rf):
        $rid = (int) $rf['id'];
        $rStatus = (string) $rf['status'];
        [$sbClass, $sbLabel] = $statusMap[$rStatus] ?? ['badge-slate', title_case($rStatus)];
        $isVoucher = $rf['method'] === 'voucher';
        $canApprove = $rStatus === 'pending';
        $canProcess = in_array($rStatus, ['pending', 'approved'], true);
        $canReject = in_array($rStatus, ['pending', 'approved'], true);
        $isRefundable = (float) $rf['grand_total'] > 0 ? (float) $rf['amount'] / (float) $rf['grand_total'] : 0;
    ?>
      <article class="card" style="overflow:hidden;">
        <div class="card-body" style="padding:1rem 1.15rem;">
          <div class="flex between items-start flex-wrap gap-sm">
            <div style="min-width:0;">
              <div class="flex items-center gap-sm flex-wrap">
                <span class="badge <?= e($sbClass) ?>"><?= e($sbLabel) ?></span>
                <strong style="font-size:1.15rem;color:var(--navy);"><?= e(format_money((float) $rf['amount'])) ?></strong>
                <span class="badge <?= $isVoucher ? 'badge-gold' : 'badge-sky' ?>"><?= $isVoucher ? 'Travel voucher' : 'Original payment method' ?></span>
                <span class="badge badge-outline" style="font-weight:750;">Refund #<?= $rid ?></span>
                <?php if ($isVoucher && (float) $rf['grand_total'] > 0): ?><span class="small muted">≈ <?= (int) round($isRefundable * 100) ?>% of <?= e(format_money((float) $rf['grand_total'])) ?></span><?php endif; ?>
              </div>
              <div class="small" style="margin-top:.5rem;">
                <strong style="color:var(--navy);">Rule applied:</strong> <?= e((string) $rf['rule_applied']) ?>
              </div>
              <?php if (!empty($rf['reason'])): ?>
                <div class="small muted" style="margin-top:.2rem;"><strong>Reason:</strong> <?= e((string) $rf['reason']) ?></div>
              <?php endif; ?>
              <div class="small muted" style="margin-top:.35rem;">
                Booking
                <a href="<?= e(url('/admin/bookings/' . (int) $rf['booking_id'])) ?>"><strong style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;letter-spacing:.06em;"><?= e((string) $rf['pnr']) ?></strong></a>
                <span class="badge <?= e($bookingBadge[$rf['booking_status']] ?? 'badge-slate') ?>"><?= e(title_case(str_replace('_', ' ', (string) $rf['booking_status']))) ?></span>
                · <?= e((string) $rf['contact_email']) ?>
              </div>
              <div class="tiny muted" style="margin-top:.4rem;">
                Requested <?= e(format_datetime($rf['created_at'], 'd M Y H:i')) ?>
                <?php if (!empty($rf['requested_by_email'])): ?> by <?= e((string) $rf['requested_by_email']) ?><?php endif; ?>
                <?php if (!empty($rf['approved_by'])): ?> · Approved by user #<?= (int) $rf['approved_by'] ?><?php endif; ?>
                <?php if (!empty($rf['processed_at'])): ?> · Finalised <?= e(format_datetime($rf['processed_at'], 'd M Y H:i')) ?><?php endif; ?>
              </div>
            </div>

            <div class="flex items-center gap-sm flex-wrap">
              <?php if ($canApprove): ?>
                <form method="post" action="<?= e(url('/admin/refunds/' . $rid . '/process')) ?>" class="inline-form" data-confirm="Approve refund #<?= $rid ?> of <?= e(format_money((float) $rf['amount'])) ?> for booking <?= e((string) $rf['pnr']) ?>?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="approve">
                  <button type="submit" class="btn btn-sm btn-outline">✓ Approve</button>
                </form>
              <?php endif; ?>
              <?php if ($canProcess): ?>
                <form method="post" action="<?= e(url('/admin/refunds/' . $rid . '/process')) ?>" class="inline-form" data-confirm="Mark refund #<?= $rid ?> (<?= e(format_money((float) $rf['amount'])) ?>) as processed / paid out?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="process">
                  <button type="submit" class="btn btn-sm btn-primary"><?= $isVoucher ? 'Issue voucher' : 'Process refund' ?></button>
                </form>
              <?php endif; ?>
              <?php if ($canReject): ?>
                <form method="post" action="<?= e(url('/admin/refunds/' . $rid . '/process')) ?>" class="inline-form" data-confirm="Reject refund #<?= $rid ?> for booking <?= e((string) $rf['pnr']) ?>? The booking itself is not changed.">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="reject">
                  <button type="submit" class="btn btn-sm btn-danger">✕ Reject</button>
                </form>
              <?php endif; ?>
              <?php if (!$canApprove && !$canProcess && !$canReject): ?>
                <a class="btn btn-sm btn-outline" href="<?= e(url('/admin/bookings/' . (int) $rf['booking_id'])) ?>">View booking →</a>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
  <p class="small muted mt-2">
    Need to create a refund? Open the booking from <a href="<?= e(url('/admin/bookings')) ?>">Bookings</a> and use the <strong>Cancel &amp; refund</strong> panel, which calculates the quote with the refund engine (US DOT 24-hour rule, EU/UK rights notice, fare rules and voucher bonus).
  </p>
<?php endif; ?>
