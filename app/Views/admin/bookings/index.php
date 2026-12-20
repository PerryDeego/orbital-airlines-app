<?php
/**
 * Booking administration list: search by PNR / email / last name, filter by status.
 *
 * @var array $bookings  b.* + route_label, first_departure, passenger_count
 * @var array $filters   ['q' => string, 'status' => string]
 * @var array $stats     Booking::stats()
 */
$statusMap = [
    'pending_payment' => ['badge-amber', 'Pending payment'],
    'confirmed'       => ['badge-green', 'Confirmed'],
    'checked_in'      => ['badge-sky', 'Checked in'],
    'cancelled'       => ['badge-red', 'Cancelled'],
    'refunded'        => ['badge-slate', 'Refunded'],
    'completed'       => ['badge-slate', 'Completed'],
];
$status = (string) $filters['status'];
$q = (string) $filters['q'];
$hasFilter = $q !== '' || $status !== '';
$s = $stats;
?>
<div class="admin-section-head">
  <p class="small muted" style="margin:0;">Search bookings by PNR, contact email or passenger last name. Open a booking to view tickets, payments, refunds, check-in state and to cancel or resend confirmations.</p>
  <a class="btn btn-outline" href="<?= e(url('/admin/refunds', ['status' => 'pending'])) ?>">Refund queue (<?= (int) $s['pending_refunds'] ?>) →</a>
</div>

<div class="kpi-grid">
  <div class="kpi is-sky">
    <div class="k">Active bookings</div>
    <div class="v"><?= number_format((int) $s['bookings_total']) ?></div>
    <div class="s"><?= number_format((int) $s['bookings_today']) ?> booked today (UTC)</div>
  </div>
  <div class="kpi is-gold">
    <div class="k">Revenue captured</div>
    <div class="v"><?= e(format_money((float) $s['revenue_total'])) ?></div>
    <div class="s">Avg booking <?= e(format_money((float) $s['avg_booking_value'])) ?></div>
  </div>
  <div class="kpi is-green">
    <div class="k">Passengers / tickets</div>
    <div class="v"><?= number_format((int) $s['passengers_total']) ?></div>
    <div class="s"><?= number_format((int) $s['tickets_issued']) ?> e-tickets issued</div>
  </div>
  <div class="kpi is-violet">
    <div class="k">Cancellations &amp; refunds</div>
    <div class="v"><?= number_format((int) $s['cancelled_total']) ?></div>
    <div class="s"><?= e(format_money((float) $s['refunds_total'])) ?> refunded · <?= (int) $s['pending_refunds'] ?> pending</div>
  </div>
</div>

<form method="get" action="<?= e(url('/admin/bookings')) ?>" class="card card-pad admin-section" style="padding:1rem 1.1rem;">
  <div class="admin-toolbar" style="margin-bottom:0;">
    <div class="field" style="flex:1 1 280px;">
      <label for="bk-q">Search bookings</label>
      <input type="search" id="bk-q" name="q" value="<?= e($q) ?>" placeholder="PNR, email or last name (e.g. XK7P2Q, liz.brown@example.com)">
    </div>
    <div class="field">
      <label for="bk-status">Status</label>
      <select id="bk-status" name="status" data-auto-submit>
        <option value="">Any status</option>
        <?php foreach ($statusMap as $code => [$cls, $label]): ?>
          <option value="<?= e($code) ?>" <?= $status === $code ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn btn-navy">Search</button>
    <?php if ($hasFilter): ?><a class="btn btn-ghost" href="<?= e(url('/admin/bookings')) ?>">Reset</a><?php endif; ?>
  </div>
</form>

<div class="flex between items-center flex-wrap gap-sm admin-section" style="margin-bottom:.6rem;">
  <div class="small muted">
    <strong><?= count($bookings) ?></strong> booking<?= count($bookings) === 1 ? '' : 's' ?> found
    <?php if ($q !== ''): ?> for “<?= e($q) ?>”<?php endif; ?>
    <?php if ($status !== ''): ?> with status <strong><?= e($statusMap[$status][1] ?? $status) ?></strong><?php endif; ?>
    <span class="muted"> · most recent first, up to 200</span>
  </div>
  <?php if ($hasFilter): ?><span class="badge badge-gold">Filtered</span><?php endif; ?>
</div>

<?php if (!$bookings): ?>
  <div class="card no-results">
    <div class="big" aria-hidden="true">🔎</div>
    <h2 class="mb-1"><?= $hasFilter ? 'No bookings match your search' : 'No bookings yet' ?></h2>
    <p class="muted" style="max-width:520px;margin:0 auto 1rem;">
      <?php if ($hasFilter): ?>
        Double-check the PNR (6 characters, no ambiguous letters), try part of the contact email or the passenger’s last name, or clear the filters to see every booking.
      <?php else: ?>
        As soon as passengers complete checkout their bookings will appear here with tickets, payments and refunds.
      <?php endif; ?>
    </p>
    <?php if ($hasFilter): ?><a class="btn btn-primary" href="<?= e(url('/admin/bookings')) ?>">Show all bookings</a><?php endif; ?>
  </div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>PNR</th>
          <th>Route</th>
          <th>Travel date</th>
          <th>Contact</th>
          <th>Pax</th>
          <th class="text-right">Total</th>
          <th>Payment</th>
          <th>Status</th>
          <th>Booked (UTC)</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($bookings as $b):
            $bid = (int) $b['id'];
            [$bc, $bl] = $statusMap[$b['status']] ?? ['badge-slate', title_case((string) $b['status'])];
            $payStatus = (string) $b['payment_status'];
            $payBadge = ['paid' => 'badge-green', 'unpaid' => 'badge-amber', 'partially_refunded' => 'badge-sky', 'refunded' => 'badge-slate'][$payStatus] ?? 'badge-slate';
        ?>
          <tr>
            <td>
              <a href="<?= e(url('/admin/bookings/' . $bid)) ?>" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-weight:800;letter-spacing:.08em;color:var(--navy);"><?= e((string) $b['pnr']) ?></a>
            </td>
            <td class="nowrap"><strong style="color:var(--navy);"><?= e((string) ($b['route_label'] ?? '—')) ?></strong></td>
            <td class="nowrap small">
              <?= $b['first_departure'] ? e(format_date($b['first_departure'], 'd M Y')) . '<br><span class="muted">' . e(format_time($b['first_departure'])) . ' UTC</span>' : '—' ?>
            </td>
            <td class="small">
              <?= e((string) $b['contact_email']) ?>
              <?php if (!empty($b['contact_phone'])): ?><div class="tiny muted"><?= e((string) $b['contact_phone']) ?></div><?php endif; ?>
            </td>
            <td><?= (int) $b['passenger_count'] ?></td>
            <td class="text-right nowrap"><strong><?= e(format_money((float) $b['grand_total'])) ?></strong></td>
            <td><span class="badge <?= e($payBadge) ?>"><?= e(title_case(str_replace('_', ' ', $payStatus))) ?></span></td>
            <td><span class="badge <?= e($bc) ?>"><?= e($bl) ?></span></td>
            <td class="small muted nowrap"><?= e(format_datetime($b['created_at'], 'd M Y H:i')) ?></td>
            <td class="nowrap"><a class="btn btn-sm btn-outline" href="<?= e(url('/admin/bookings/' . $bid)) ?>">Open →</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
