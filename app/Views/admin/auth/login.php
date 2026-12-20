<?php
/**
 * Staff console sign-in (admin, revenue manager, support).
 *
 * @var array $old     ['email' => string]
 * @var string|null $error
 */
$email = (string) ($old['email'] ?? '');
?>
<div class="auth-wrap">
  <div class="auth-side">
    <div class="hero-eyebrow">Orbital Staff Console</div>
    <h2>Run the airline from one operations hub.</h2>
    <p>Manage schedules, routes and aircraft, tune fares, taxes and promotions, support passengers with bookings and refunds, and review the tamper-proof audit trail.</p>
    <div class="trust-row" style="margin-top:.6rem;display:flex;gap:.5rem;flex-wrap:wrap;">
      <span class="badge" style="background:rgba(255,255,255,.14);color:#fff;">Role-based access</span>
      <span class="badge" style="background:rgba(255,255,255,.14);color:#fff;">Immutable audit log</span>
      <span class="badge" style="background:rgba(255,255,255,.14);color:#fff;">CSRF protected</span>
    </div>
  </div>
  <div class="auth-form-wrap">
    <div class="auth-card">
      <div class="uppercase muted" style="letter-spacing:.12em;font-weight:800;font-size:.72rem;">Staff only</div>
      <h1>Staff sign in</h1>
      <p class="muted">Use your Orbital Airlines staff account to access the operations console.</p>

      <?php if ($error): ?>
        <div class="alert alert-error mb-2" role="alert">
          <span class="alert-icon" aria-hidden="true">!</span>
          <div class="grow"><?= e((string) $error) ?></div>
        </div>
      <?php endif; ?>

      <form method="post" action="<?= e(url('/admin/login')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="field">
          <label for="staff-email">Work email</label>
          <input type="email" id="staff-email" name="email" value="<?= e($email) ?>" required maxlength="120" autocomplete="username" autofocus>
        </div>
        <div class="field">
          <label for="staff-password">Password</label>
          <input type="password" id="staff-password" name="password" required autocomplete="current-password">
        </div>
        <button type="submit" class="btn btn-navy btn-lg btn-block">Sign in to staff console</button>
      </form>

      <p class="small muted mt-2 mb-0">Not a staff member? <a href="<?= e(url('/login')) ?>"><strong>Passenger sign in</strong></a> · <a href="<?= e(url('/')) ?>">Back to website</a></p>

      <div class="demo-creds">
        <strong>Demo staff accounts</strong>
        <div><code>admin@orbitalairlines.test</code> / <code>Admin@123!</code> <span class="muted">— full administrator</span></div>
        <div><code>revenue@orbitalairlines.test</code> / <code>Revenue@123!</code> <span class="muted">— revenue manager (pricing + dashboard)</span></div>
        <div><code>support@orbitalairlines.test</code> / <code>Support@123!</code> <span class="muted">— support agent (bookings + refunds)</span></div>
      </div>
    </div>
  </div>
</div>
