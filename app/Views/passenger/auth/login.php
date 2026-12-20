<?php
/**
 * Passenger sign-in.
 *
 * @var array $old     ['email' => string]
 * @var string|null $error
 * @var array|null $benefitPreview
 */
$email = (string) ($old['email'] ?? '');
$preview = is_array($benefitPreview ?? null) ? $benefitPreview : null;
$nextTrip = is_array($preview['next_trip'] ?? null) ? $preview['next_trip'] : null;
?>
<div class="auth-wrap">
  <div class="auth-side">
    <div class="hero-eyebrow">Orbital Miles</div>
    <h2>Your journeys, rewards and boarding passes in one place.</h2>
    <p>Sign in to speed through checkout, pay with Orbital Miles points, track your loyalty tier and manage every booking with a single click.</p>
    <?php if ($preview): ?>
      <div class="benefit-preview" aria-label="Your account benefits">
        <div class="benefit-preview-item">
          <strong><?= e((string) $preview['tier']) ?> member</strong>
          <span><?= number_format((int) $preview['points']) ?> Miles<?= $preview['next_tier'] ? ' · ' . (int) $preview['points_to_next'] . ' to ' . e((string) $preview['next_tier']['name']) : ' · Top tier reached' ?></span>
        </div>
        <div class="benefit-preview-item">
          <strong><?= (int) $preview['upcoming_count'] ?> upcoming trip<?= (int) $preview['upcoming_count'] === 1 ? '' : 's' ?></strong>
          <span><?= $nextTrip ? e((string) $nextTrip['route']) . ' · ' . e(format_date($nextTrip['departure'], 'd M Y')) : 'Search your next journey' ?></span>
        </div>
        <div class="benefit-preview-item">
          <strong>Return to your bookings</strong>
          <span><?= $nextTrip ? 'Next PNR ' . e((string) $nextTrip['pnr']) : 'Manage trips and boarding passes' ?></span>
        </div>
      </div>
    <?php else: ?>
      <div class="benefit-preview" aria-label="Account benefits">
        <div class="benefit-preview-item">
          <strong>Earn every trip</strong>
          <span>Collect 5 Miles per $1 spent</span>
        </div>
        <div class="benefit-preview-item">
          <strong>Unlock member tiers</strong>
          <span>Move from Silver to Platinum</span>
        </div>
        <div class="benefit-preview-item">
          <strong>Travel in one place</strong>
          <span>View trips and boarding passes</span>
        </div>
      </div>
    <?php endif; ?>
  </div>
  <div class="auth-form-wrap">
    <div class="auth-card">
      <h1>Welcome back</h1>
      <p class="muted">Sign in to your Orbital Airlines account.</p>

      <?php if ($error): ?>
        <div class="alert alert-error mb-2" role="alert">
          <span class="alert-icon" aria-hidden="true">!</span>
          <div class="grow"><?= e((string) $error) ?></div>
        </div>
      <?php endif; ?>

      <form method="post" action="<?= e(url('/login')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="field">
          <label for="login-email">Email address</label>
          <input type="email" id="login-email" name="email" value="<?= e($email) ?>" required maxlength="120" autocomplete="email" autofocus>
        </div>
        <div class="field">
          <div class="field-label-row">
            <label for="login-password">Password</label>
            <a class="small" href="<?= e(url('/forgot-password')) ?>">Forgot password?</a>
          </div>
          <input type="password" id="login-password" name="password" required autocomplete="current-password">
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-block">Sign in</button>
      </form>

      <p class="small muted mt-2 mb-0">New to Orbital Airlines? <a href="<?= e(url('/register')) ?>"><strong>Create an account</strong></a> to earn Orbital Miles on every flight.</p>
      <p class="small muted mt-1 mb-0">Staff member? <a href="<?= e(url('/admin/login')) ?>">Use the staff sign-in</a>.</p>

      <div class="demo-creds">
        <strong>Demo passenger accounts</strong>
        <div><code>demo@orbital.test</code> / <code>Demo@1234</code></div>
        <div><code>liz.brown@example.com</code> / <code>Passenger@123</code></div>
      </div>
    </div>
  </div>
</div>
