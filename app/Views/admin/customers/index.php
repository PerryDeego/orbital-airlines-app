<?php
/**
 * Passenger (customer) directory.
 *
 * @var array  $customers  u.* + booking_count, lifetime_value
 * @var string $q
 */
$tierBadge = ['member' => 'badge-slate', 'silver' => 'badge-sky', 'gold' => 'badge-gold', 'platinum' => 'badge-gold'];
$q = (string) $q;
?>
<div class="admin-section-head">
  <p class="small muted" style="margin:0;">Registered passenger accounts, their Orbital Miles balance and lifetime value (captured payments). Guest bookings are matched by email on each customer’s profile. All passwords are stored as bcrypt hashes.</p>
  <a class="btn btn-outline" href="<?= e(url('/admin/bookings')) ?>">Bookings →</a>
</div>

<form method="get" action="<?= e(url('/admin/customers')) ?>" class="card card-pad admin-section" style="padding:1rem 1.1rem;">
  <div class="admin-toolbar" style="margin-bottom:0;">
    <div class="field" style="flex:1 1 320px;">
      <label for="cu-q">Search customers</label>
      <input type="search" id="cu-q" name="q" value="<?= e($q) ?>" placeholder="First name, last name or email address">
    </div>
    <button type="submit" class="btn btn-navy">Search</button>
    <?php if ($q !== ''): ?><a class="btn btn-ghost" href="<?= e(url('/admin/customers')) ?>">Reset</a><?php endif; ?>
  </div>
</form>

<div class="flex between items-center flex-wrap gap-sm admin-section" style="margin-bottom:.6rem;">
  <div class="small muted">
    <strong><?= count($customers) ?></strong> customer<?= count($customers) === 1 ? '' : 's' ?><?= $q !== '' ? ' matching “' . e($q) . '”' : '' ?> · newest accounts first, up to 200
  </div>
  <?php if ($q !== ''): ?><span class="badge badge-gold">Search: <?= e($q) ?></span><?php endif; ?>
</div>

<?php if (!$customers): ?>
  <div class="card no-results">
    <div class="big" aria-hidden="true">☺</div>
    <h2 class="mb-1"><?= $q !== '' ? 'No customers match your search' : 'No customers yet' ?></h2>
    <p class="muted" style="max-width:520px;margin:0 auto 1rem;">
      <?php if ($q !== ''): ?>
        Try a different spelling, part of the email address, or clear the search to list every registered passenger.
      <?php else: ?>
        Passengers who create an account on the website will appear here. Guest checkout bookings can still be found under Bookings.
      <?php endif; ?>
    </p>
    <?php if ($q !== ''): ?><a class="btn btn-primary" href="<?= e(url('/admin/customers')) ?>">Show all customers</a><?php endif; ?>
  </div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>Customer</th>
          <th>Email</th>
          <th>Phone</th>
          <th>Loyalty tier</th>
          <th class="text-right">Points</th>
          <th class="text-right">Bookings</th>
          <th class="text-right">Lifetime value</th>
          <th>Status</th>
          <th>Joined (UTC)</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($customers as $c):
            $cid = (int) $c['id'];
            $isActive = (bool) $c['is_active'];
            $tier = (string) $c['loyalty_tier'];
        ?>
          <tr>
            <td>
              <a href="<?= e(url('/admin/customers/' . $cid)) ?>"><strong style="color:var(--navy);"><?= e((string) $c['first_name'] . ' ' . (string) $c['last_name']) ?></strong></a>
              <?php if (!empty($c['nationality'])): ?><div class="tiny muted"><?= e((string) $c['nationality']) ?></div><?php endif; ?>
            </td>
            <td class="small"><?= e((string) $c['email']) ?></td>
            <td class="small nowrap"><?= e((string) ($c['phone'] ?: '—')) ?></td>
            <td><span class="badge <?= e($tierBadge[$tier] ?? 'badge-slate') ?>"><?= e(title_case($tier)) ?></span></td>
            <td class="text-right nowrap"><?= e(number_format((int) $c['loyalty_points'])) ?></td>
            <td class="text-right"><?= (int) $c['booking_count'] ?></td>
            <td class="text-right nowrap"><strong><?= e(format_money((float) $c['lifetime_value'])) ?></strong></td>
            <td><span class="badge <?= $isActive ? 'badge-green' : 'badge-red' ?>"><?= $isActive ? 'Active' : 'Deactivated' ?></span></td>
            <td class="small muted nowrap"><?= e(format_datetime($c['created_at'], 'd M Y')) ?></td>
            <td class="nowrap"><a class="btn btn-sm btn-outline" href="<?= e(url('/admin/customers/' . $cid)) ?>">Open →</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
