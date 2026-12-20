<?php
/**
 * Password reset form.
 *
 * @var bool $valid
 * @var string $token
 */
?>
<div class="auth-wrap">
  <div class="auth-side">
    <div class="hero-eyebrow">Account security</div>
    <h2>Choose a strong password for your next journey.</h2>
  </div>
  <div class="auth-form-wrap">
    <div class="auth-card">
      <h1>Reset your password</h1>
      <?php if (!$valid): ?>
        <p class="muted">This reset link is invalid or has expired.</p>
        <a class="btn btn-primary btn-lg btn-block" href="<?= e(url('/forgot-password')) ?>">Request a new link</a>
      <?php else: ?>
        <p class="muted">Use at least 8 characters, including a letter and a number.</p>
        <form method="post" action="<?= e(url('/reset-password/' . $token)) ?>" novalidate>
          <?= csrf_field() ?>
          <div class="field">
            <label for="reset-password">New password</label>
            <input type="password" id="reset-password" name="password" required minlength="8" autocomplete="new-password" autofocus>
          </div>
          <div class="field">
            <label for="reset-password-confirm">Confirm new password</label>
            <input type="password" id="reset-password-confirm" name="password_confirm" required minlength="8" autocomplete="new-password">
          </div>
          <button type="submit" class="btn btn-primary btn-lg btn-block">Reset password</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>
