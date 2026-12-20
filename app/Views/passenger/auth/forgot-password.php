<?php
/**
 * Password recovery request.
 *
 * @var string $old
 */
?>
<div class="auth-wrap">
  <div class="auth-side">
    <div class="hero-eyebrow">Account recovery</div>
    <h2>Get back to your journeys safely.</h2>
    <p>Enter the email on your Orbital Airlines account and we will send you a secure reset link.</p>
  </div>
  <div class="auth-form-wrap">
    <div class="auth-card">
      <h1>Forgot your password?</h1>
      <p class="muted">We will email you a link that expires after 30 minutes.</p>
      <form method="post" action="<?= e(url('/forgot-password')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="field">
          <label for="forgot-email">Email address</label>
          <input type="email" id="forgot-email" name="email" value="<?= e((string) $old) ?>" required maxlength="120" autocomplete="email" autofocus>
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-block">Send reset link</button>
      </form>
      <p class="small muted mt-2 mb-0"><a href="<?= e(url('/login')) ?>"><strong>Back to sign in</strong></a></p>
    </div>
  </div>
</div>
