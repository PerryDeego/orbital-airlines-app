<?php
/**
 * Customer profile for staff: account info, loyalty, bookings, guest bookings and activation toggle.
 *
 * @var array $customer       users row
 * @var array $bookings       b.* + route_label, first_departure
 * @var array $guestBookings  b.* + first_departure
 */
$cid = (int) $customer['id'];
$isActive = (bool) $customer['is_active'];
$tier = (string) $customer['loyalty_tier'];
$tierBadge = ['member' => 'badge-slate', 'silver' => 'badge-sky', 'gold' => 'badge-gold', 'platinum' => 'badge-gold'];
$statusMap = [
    'pending_payment' => ['badge-amber', 'Pending payment'],
    'confirmed'       => ['badge-green', 'Confirmed'],
    'checked_in'      => ['badge-sky', 'Checked in'],
    'cancelled'       => ['badge-red', 'Cancelled'],
    'refunded'        => ['badge-slate', 'Refunded'],
    'completed'       => ['badge-slate', 'Completed'],
];
$lifetime = 0.0;
$activeCount = 0;
foreach ($bookings as $b) {
    if (in_array($b['status'], ['confirmed', 'checked_in', 'completed'], true)) {
        $activeCount++;
        $lifetime += (float) $b['grand_total'];
    }
}
$nextTierAt = ['member' => 2000, 'silver' => 20000, 'gold' => 50000, 'platinum' => null][$tier] ?? null;
?>
<div class="admin-section-head">
  <div class="flex items-center gap-sm flex-wrap">
    <a class="btn btn-sm btn-outline" href="<?= e(url('/admin/customers')) ?>">← All customers</a>
    <span class="badge <?= $isActive ? 'badge-green' : 'badge-red' ?>"><?= $isActive ? 'Active account' : 'Deactivated' ?></span>
    <span class="badge <?= e($tierBadge[$tier] ?? 'badge-slate') ?>"><?= e(title_case($tier)) ?> member</span>
  </div>
  <div class="flex items-center gap-sm flex-wrap">
    <?php if ($isActive): ?>
      <a class="btn btn-sm btn-outline" href="mailto:<?= e((string) $customer['email']) ?>">✉ Email customer</a>
    <?php endif; ?>
  </div>
</div>

<?php if (!$isActive): ?>
  <div class="alert alert-warning mb-3" role="status">
    <span class="alert-icon" aria-hidden="true">⚠</span>
    <div class="grow small"><strong>This account is deactivated.</strong> The customer cannot sign in or access saved details until the account is reactivated. Existing bookings are not affected.</div>
  </div>
<?php endif; ?>

<div class="detail-grid" style="grid-template-columns: minmax(0, 1fr) 340px;align-items:start;">
  <div class="grid" style="gap:1.2rem;">
    <!-- Bookings -->
    <section class="card" aria-labelledby="cb-heading">
      <div class="card-head">
        <h2 id="cb-heading">Bookings</h2>
        <span class="badge badge-gold"><?= count($bookings) ?> total · <?= $activeCount ?> active</span>
      </div>
      <?php if (!$bookings): ?>
        <div class="card-body small muted">This customer has not made any bookings with their account yet.</div>
      <?php else: ?>
        <div class="table-wrap" style="border:0;border-radius:0;border-top:1px solid var(--line-2);">
          <table class="table">
            <thead><tr><th>PNR</th><th>Route</th><th>Travel date</th><th>Trip</th><th class="text-right">Total</th><th>Status</th><th>Booked (UTC)</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($bookings as $b):
                  $bid = (int) $b['id'];
                  [$bc, $bl] = $statusMap[$b['status']] ?? ['badge-slate', title_case((string) $b['status'])];
              ?>
                <tr>
                  <td><a href="<?= e(url('/admin/bookings/' . $bid)) ?>" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-weight:800;letter-spacing:.06em;color:var(--navy);"><?= e((string) $b['pnr']) ?></a></td>
                  <td class="nowrap"><?= e((string) ($b['route_label'] ?? '—')) ?></td>
                  <td class="small nowrap"><?= $b['first_departure'] ? e(format_date($b['first_departure'], 'd M Y')) : '—' ?></td>
                  <td class="small"><?= e(title_case(str_replace('_', '-', (string) $b['trip_type']))) ?> · <?= e(cabin_label((string) $b['cabin_class'])) ?></td>
                  <td class="text-right nowrap"><strong><?= e(format_money((float) $b['grand_total'])) ?></strong></td>
                  <td><span class="badge <?= e($bc) ?>"><?= e($bl) ?></span></td>
                  <td class="small muted nowrap"><?= e(format_datetime($b['created_at'], 'd M Y H:i')) ?></td>
                  <td class="nowrap"><a class="btn btn-sm btn-outline" href="<?= e(url('/admin/bookings/' . $bid)) ?>">Open →</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <!-- Guest bookings matched by email -->
    <section class="card" aria-labelledby="gb-heading">
      <div class="card-head">
        <h2 id="gb-heading">Guest bookings with this email</h2>
        <span class="badge badge-slate"><?= count($guestBookings) ?></span>
      </div>
      <?php if (!$guestBookings): ?>
        <div class="card-body small muted">No guest-checkout bookings were found for <strong><?= e((string) $customer['email']) ?></strong>. Guest bookings are matched by contact email.</div>
      <?php else: ?>
        <div class="table-wrap" style="border:0;border-radius:0;border-top:1px solid var(--line-2);">
          <table class="table">
            <thead><tr><th>PNR</th><th>Travel date</th><th class="text-right">Total</th><th>Status</th><th>Booked (UTC)</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($guestBookings as $b):
                  $bid = (int) $b['id'];
                  [$bc, $bl] = $statusMap[$b['status']] ?? ['badge-slate', title_case((string) $b['status'])];
              ?>
                <tr>
                  <td><a href="<?= e(url('/admin/bookings/' . $bid)) ?>" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-weight:800;letter-spacing:.06em;color:var(--navy);"><?= e((string) $b['pnr']) ?></a></td>
                  <td class="small nowrap"><?= $b['first_departure'] ? e(format_date($b['first_departure'], 'd M Y')) : '—' ?></td>
                  <td class="text-right nowrap"><strong><?= e(format_money((float) $b['grand_total'])) ?></strong></td>
                  <td><span class="badge <?= e($bc) ?>"><?= e($bl) ?></span></td>
                  <td class="small muted nowrap"><?= e(format_datetime($b['created_at'], 'd M Y H:i')) ?></td>
                  <td class="nowrap"><a class="btn btn-sm btn-outline" href="<?= e(url('/admin/bookings/' . $bid)) ?>">Open →</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  </div>

  <aside class="grid" style="gap:1rem;" aria-label="Customer details and actions">
    <div class="card">
      <div class="card-head">
        <h2><?= e((string) $customer['first_name'] . ' ' . (string) $customer['last_name']) ?></h2>
        <span class="tiny muted">Customer #<?= $cid ?></span>
      </div>
      <div class="card-body">
        <dl class="kv" style="grid-template-columns:120px 1fr;">
          <dt>Email</dt><dd><a href="mailto:<?= e((string) $customer['email']) ?>"><?= e((string) $customer['email']) ?></a></dd>
          <dt>Phone</dt><dd><?= e((string) ($customer['phone'] ?: '—')) ?></dd>
          <dt>Date of birth</dt><dd><?= !empty($customer['date_of_birth']) ? e(format_date($customer['date_of_birth'], 'd M Y')) : '—' ?></dd>
          <dt>Nationality</dt><dd><?= e((string) ($customer['nationality'] ?: '—')) ?></dd>
          <dt>Address</dt><dd><?= e((string) ($customer['address'] ?: '—')) ?></dd>
          <dt>Marketing</dt><dd><?= !empty($customer['marketing_consent']) ? 'Opted in' : 'Not opted in' ?></dd>
          <dt>Last login</dt><dd><?= !empty($customer['last_login_at']) ? e(format_datetime($customer['last_login_at'], 'd M Y H:i')) : 'Never' ?></dd>
          <dt>Registered</dt><dd><?= e(format_datetime($customer['created_at'], 'd M Y H:i')) ?></dd>
        </dl>
      </div>
    </div>

    <div class="card card-pad">
      <div class="uppercase muted mb-1">Orbital Miles</div>
      <div class="flex between items-center">
        <div>
          <div style="font-size:1.5rem;font-weight:850;color:var(--navy);line-height:1.1;"><?= e(number_format((int) $customer['loyalty_points'])) ?></div>
          <div class="tiny muted">points available</div>
        </div>
        <span class="badge <?= e($tierBadge[$tier] ?? 'badge-slate') ?>"><?= e(title_case($tier)) ?></span>
      </div>
      <?php if ($nextTierAt !== null): ?>
        <div class="tiny muted" style="margin-top:.5rem;">Next tier at <?= e(number_format($nextTierAt)) ?> points (<?= e(number_format(max(0, $nextTierAt - (int) $customer['loyalty_points']))) ?> to go).</div>
      <?php else: ?>
        <div class="tiny muted" style="margin-top:.5rem;">Top tier reached — Platinum.</div>
      <?php endif; ?>
    </div>

    <div class="card card-pad">
      <div class="uppercase muted mb-1">Lifetime value</div>
      <div style="font-size:1.5rem;font-weight:850;color:var(--navy);line-height:1.1;"><?= e(format_money($lifetime)) ?></div>
      <div class="tiny muted">Active bookings (confirmed, checked in, completed) · <?= $activeCount ?> trip<?= $activeCount === 1 ? '' : 's' ?></div>
    </div>

    <div class="card card-pad">
      <div class="uppercase muted mb-1">Account controls</div>
      <p class="small muted" style="margin-top:0;">Deactivating prevents the customer from signing in. Bookings, tickets and refunds are kept for accounting and audit purposes. The change is recorded in the audit trail.</p>
      <form method="post" action="<?= e(url('/admin/customers/' . $cid . '/toggle')) ?>" data-confirm="<?= $isActive ? 'Deactivate' : 'Reactivate' ?> the account for <?= e((string) $customer['email']) ?>?">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-block <?= $isActive ? 'btn-danger' : 'btn-primary' ?>"><?= $isActive ? 'Deactivate account' : 'Reactivate account' ?></button>
      </form>
    </div>
  </aside>
</div>
