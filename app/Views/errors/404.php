<?php
/**
 * Friendly error page used for 404 / 405 / 419 / 403 responses.
 *
 * @var string|null $title
 * @var string|null $message
 */
$status = http_response_code() ?: 404;
$heading = $title ?? 'Page not found';
$text = $message ?? 'The page you are looking for has changed gates or never existed.';
?>
<section class="container">
  <div class="error-page">
    <div class="code" aria-hidden="true"><?= e((string) $status) ?><span>.</span></div>
    <h1><?= e($heading) ?></h1>
    <p><?= e($text) ?></p>
    <div class="flex center flex-wrap">
      <a class="btn btn-primary" href="<?= e(url('/')) ?>">Search flights</a>
      <a class="btn btn-outline" href="<?= e(url('/manage')) ?>">Manage my booking</a>
      <a class="btn btn-ghost" href="<?= e(url('/flight-status')) ?>">Flight status</a>
    </div>
  </div>
</section>
