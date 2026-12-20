<?php
/**
 * Account registration.
 *
 * @var array $old    first_name,last_name,email,phone,marketing_consent
 * @var array $errors keyed by field name
 */
$v = static function (string $key, string $default = '') use ($old): string {
    return (string) ($old[$key] ?? $default);
};
$err = static function (string $key) use ($errors): ?string {
    return isset($errors[$key]) ? (string) $errors[$key] : null;
};
$hasErrors = !empty($errors);
?>
<div class="auth-wrap">
  <div class="auth-side">
    <div class="hero-eyebrow">Join Orbital Miles</div>
    <h2>Earn rewards every time you fly with us.</h2>
    <p>Members earn Orbital Miles on every card or wallet booking, unlock Silver, Gold and Platinum tiers, and can pay for future flights entirely with points.</p>
  </div>
  <div class="auth-form-wrap">
    <div class="auth-card">
      <h1>Create your account</h1>
      <p class="muted">It takes less than a minute — no card details needed.</p>

      <?php if ($hasErrors): ?>
        <div class="alert alert-error mb-2" role="alert">
          <span class="alert-icon" aria-hidden="true">!</span>
          <div class="grow"><strong>Please correct the highlighted fields.</strong></div>
        </div>
      <?php endif; ?>

      <form method="post" action="<?= e(url('/register')) ?>" data-validate novalidate>
        <?= csrf_field() ?>
        <div class="form-grid">
          <div class="field">
            <label for="reg-first">First name</label>
            <input type="text" id="reg-first" name="first_name" value="<?= e($v('first_name')) ?>" required maxlength="39" pattern="[A-Za-z][A-Za-z' \-]{0,38}" autocomplete="given-name" <?= $err('first_name') ? 'aria-invalid="true"' : '' ?>>
            <?php if ($m = $err('first_name')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
          </div>
          <div class="field">
            <label for="reg-last">Last name</label>
            <input type="text" id="reg-last" name="last_name" value="<?= e($v('last_name')) ?>" required maxlength="39" pattern="[A-Za-z][A-Za-z' \-]{0,38}" autocomplete="family-name" <?= $err('last_name') ? 'aria-invalid="true"' : '' ?>>
            <?php if ($m = $err('last_name')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
          </div>
          <div class="field span-full">
            <label for="reg-email">Email address</label>
            <input type="email" id="reg-email" name="email" value="<?= e($v('email')) ?>" required maxlength="120" autocomplete="email" <?= $err('email') ? 'aria-invalid="true"' : '' ?>>
            <?php if ($m = $err('email')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
          </div>
          <div class="field span-full">
            <label for="reg-phone">Mobile phone <span class="muted">(optional)</span></label>
            <input type="tel" id="reg-phone" name="phone" value="<?= e($v('phone')) ?>" maxlength="30" autocomplete="tel" placeholder="+1 555 123 4567" <?= $err('phone') ? 'aria-invalid="true"' : '' ?>>
            <?php if ($m = $err('phone')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
          </div>
          <div class="field">
            <label for="reg-password">Password</label>
            <input type="password" id="reg-password" name="password" required minlength="8" autocomplete="new-password" <?= $err('password') ? 'aria-invalid="true"' : '' ?>>
            <?php if ($m = $err('password')): ?><div class="field-error"><?= e($m) ?></div><?php else: ?><div class="field-hint">At least 8 characters with a letter and a number.</div><?php endif; ?>
          </div>
          <div class="field">
            <label for="reg-password2">Confirm password</label>
            <input type="password" id="reg-password2" name="password_confirm" required autocomplete="new-password" <?= $err('password_confirm') ? 'aria-invalid="true"' : '' ?>>
            <?php if ($m = $err('password_confirm')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
          </div>
        </div>

        <div class="field">
          <label class="check" for="reg-marketing">
            <input type="checkbox" id="reg-marketing" name="marketing_consent" value="1" <?= !empty($old['marketing_consent']) ? 'checked' : '' ?>>
            <span>Send me fare deals, route launches and Orbital Miles offers. <span class="muted">(optional)</span></span>
          </label>
        </div>
        <div class="field">
          <label class="check" for="reg-terms">
            <input type="checkbox" id="reg-terms" name="terms" value="1" required <?= $err('terms') ? 'aria-invalid="true"' : '' ?>>
            <span>I accept the conditions of carriage and the privacy policy.</span>
          </label>
          <?php if ($m = $err('terms')): ?><div class="field-error"><?= e($m) ?></div><?php endif; ?>
        </div>

        <button type="submit" class="btn btn-primary btn-lg btn-block">Create account</button>
      </form>

      <p class="small muted mt-2 mb-0">Already a member? <a href="<?= e(url('/login')) ?>"><strong>Sign in</strong></a>.</p>
    </div>
  </div>
</div>
