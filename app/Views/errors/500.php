<?php
/**
 * Unexpected error page.
 *
 * @var string|null $title
 * @var string|null $message
 * @var string|null $trace
 */
$heading = $title ?? 'Something went wrong';
$text = $message ?? 'We hit unexpected turbulence. Please try again in a moment.';
?>
<section class="container">
  <div class="error-page">
    <div class="code" aria-hidden="true">500<span>.</span></div>
    <h1><?= e($heading) ?></h1>
    <p><?= e($text) ?></p>
    <?php if (!empty($trace)): ?>
      <p class="small"><code><?= e($trace) ?></code></p>
    <?php endif; ?>
    <div class="flex center flex-wrap">
      <a class="btn btn-primary" href="<?= e(url('/')) ?>">Back to home</a>
      <a class="btn btn-outline" href="<?= e(url('/manage')) ?>">Manage my booking</a>
    </div>
  </div>
</section>
