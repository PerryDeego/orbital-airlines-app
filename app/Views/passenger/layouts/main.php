<?php
/**
 * Passenger site layout.
 *
 * @var string $content
 * @var string|null $title
 * @var string|null $bodyClass
 */
use App\Middleware\AuthMiddleware;

$pageTitle = isset($title) && $title !== '' ? $title . ' | Orbital Airlines' : 'Orbital Airlines — Fly further';
$bodyClass = isset($bodyClass) ? (string) $bodyClass : '';
$user = AuthMiddleware::check() ? AuthMiddleware::user() : null;
$role = $user['role'] ?? 'passenger';
$isStaff = $user && in_array($role, AuthMiddleware::ADMIN_ROLES, true);
$rates = currency_rates();
$currency = current_currency();
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$currentPath = '/' . trim($currentPath, '/');
$navActive = static function (string $prefix) use ($currentPath): string {
    if ($prefix === '/') {
        return ($currentPath === '/' || str_ends_with($currentPath, '/public')) ? 'is-active' : '';
    }
    return str_contains($currentPath, $prefix) ? 'is-active' : '';
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <meta name="description" content="Search, book and manage flights with Orbital Airlines — fares to the world's great cities with a modern, accessible booking experience.">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <meta name="currency" content="<?= e($currency) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
  <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Ccircle cx='16' cy='16' r='16' fill='%230b1f3a'/%3E%3Cpath d='M6 18l8-3 8-7 2 1-5 8 5 3-1 2-6-2-3 4-2-.5 1.5-4.5L6 19z' fill='%23f5b942'/%3E%3C/svg%3E">
</head>
<body class="<?= e($bodyClass) ?>">
<a class="skip-link" href="#main">Skip to main content</a>

<header class="site-header">
  <div class="container header-inner">
    <a class="brand" href="<?= e(url('/')) ?>" aria-label="Orbital Airlines home">
      <svg class="brand-mark" viewBox="0 0 40 40" aria-hidden="true" focusable="false">
        <circle cx="20" cy="20" r="19" fill="none" stroke="#f5b942" stroke-width="2"/>
        <path d="M8 22.5l9.5-3.6L27 9.5l2.3 1.2-6.1 9.9 6 3.6-1.2 2.3-7.2-2.5-3.6 4.9-2.4-.6 1.8-5.5L8 23.8z" fill="#f5b942"/>
      </svg>
      <span>Orbital Airlines<small>Global booking platform</small></span>
    </a>

    <button class="nav-toggle" type="button" aria-label="Toggle navigation" aria-expanded="false" aria-controls="main-nav" data-nav-toggle>☰</button>

    <nav class="main-nav" id="main-nav" aria-label="Primary">
      <a href="<?= e(url('/')) ?>" class="<?= e($navActive('/')) ?>">Book a flight</a>
      <a href="<?= e(url('/flight-status')) ?>" class="<?= e($navActive('/flight-status')) ?>">Flight status</a>
      <a href="<?= e(url('/manage')) ?>" class="<?= e($navActive('/manage')) ?>">Manage booking</a>
      <a href="<?= e(url('/manage')) ?>#checkin" class="<?= e($navActive('/checkin')) ?>">Check-in</a>

      <form class="currency-form" method="post" action="<?= e(url('/currency')) ?>" data-currency-form>
        <?= csrf_field() ?>
        <label class="sr-only" for="currency-select">Display currency</label>
        <select id="currency-select" name="currency" data-currency-select aria-label="Display currency">
          <?php foreach ($rates as $code => $rate): ?>
            <option value="<?= e($code) ?>" <?= $code === $currency ? 'selected' : '' ?>><?= e($code) ?> <?= e(currency_symbol($code)) ?></option>
          <?php endforeach; ?>
        </select>
        <noscript><button class="btn btn-sm btn-outline" type="submit">Set</button></noscript>
      </form>

      <?php if ($user): ?>
        <a href="<?= e($isStaff ? url('/admin') : url('/account')) ?>" class="user-pill" title="Signed in as <?= e($user['email']) ?>">
          <span class="avatar" aria-hidden="true"><?= e(strtoupper(substr($user['first_name'], 0, 1))) ?></span>
          <span><?= e($user['first_name']) ?><?= $isStaff ? ' · ' . e(title_case($role)) : '' ?></span>
        </a>
        <?php if (!empty($_SESSION['booking_draft'])): ?>
          <a href="<?= e(url('/booking/options')) ?>">My checkout</a>
        <?php endif; ?>
        <form method="post" action="<?= e(url('/logout')) ?>" class="inline-form">
          <?= csrf_field() ?>
          <button type="submit" class="nav-link">Sign out</button>
        </form>
      <?php else: ?>
        <a href="<?= e(url('/login')) ?>" class="<?= e($navActive('/login')) ?>">Sign in</a>
        <a href="<?= e(url('/register')) ?>" class="nav-cta">Join Orbital Miles</a>
      <?php endif; ?>
    </nav>
  </div>
</header>

<?php $flashItems = flashes(); ?>
<?php if ($flashItems): ?>
  <div class="container flash-stack" role="status" aria-live="polite" data-flash-stack>
    <?php foreach ($flashItems as $item): ?>
      <?php $type = in_array($item['type'] ?? 'info', ['success', 'error', 'warning', 'info'], true) ? $item['type'] : 'info'; ?>
      <div class="alert alert-<?= e($type) ?>">
        <span class="alert-icon" aria-hidden="true"><?= $type === 'success' ? '✓' : ($type === 'error' ? '!' : ($type === 'warning' ? '⚠' : 'ℹ')) ?></span>
        <div class="grow"><?= e($item['message'] ?? '') ?></div>
        <button type="button" class="alert-close" aria-label="Dismiss message" data-dismiss-alert>×</button>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<main id="main" tabindex="-1">
<?= $content ?>
</main>

<footer class="site-footer">
  <div class="container">
    <div class="footer-grid">
      <div class="footer-brand">
        <a class="brand" href="<?= e(url('/')) ?>">
          <svg class="brand-mark" viewBox="0 0 40 40" aria-hidden="true" focusable="false">
            <circle cx="20" cy="20" r="19" fill="none" stroke="#f5b942" stroke-width="2"/>
            <path d="M8 22.5l9.5-3.6L27 9.5l2.3 1.2-6.1 9.9 6 3.6-1.2 2.3-7.2-2.5-3.6 4.9-2.4-.6 1.8-5.5L8 23.8z" fill="#f5b942"/>
          </svg>
          <span>Orbital Airlines<small>Global booking platform</small></span>
        </a>
        <p>Connecting New York, London, Lagos, Dubai, Tokyo and more — with transparent fares, real-time seat selection and instant e-tickets.</p>
      </div>
      <div>
        <h4>Book &amp; manage</h4>
        <a href="<?= e(url('/')) ?>">Search flights</a>
        <a href="<?= e(url('/flight-status')) ?>">Flight status</a>
        <a href="<?= e(url('/manage')) ?>">Manage my booking</a>
        <a href="<?= e(url('/manage')) ?>#checkin">Online check-in</a>
      </div>
      <div>
        <h4>Account</h4>
        <?php if ($user): ?>
          <a href="<?= e($isStaff ? url('/admin') : url('/account')) ?>"><?= $isStaff ? 'Staff console' : 'My account & trips' ?></a>
        <?php else: ?>
          <a href="<?= e(url('/login')) ?>">Sign in</a>
          <a href="<?= e(url('/register')) ?>">Join Orbital Miles</a>
        <?php endif; ?>
        <a href="<?= e(url('/admin/login')) ?>">Staff sign in</a>
      </div>
      <div>
        <h4>Good to know</h4>
        <p class="small">Fares shown in your selected currency. All flight times are in UTC. Prices include taxes, fees and carrier charges shown at checkout.</p>
      </div>
    </div>
    <div class="footer-bottom">
      <span>&copy; <?= e(gmdate('Y')) ?> Orbital Airlines. Demo reservation platform.</span>
      <span>Support: <?= e((string) config('app.support_email', 'support@orbitalairlines.test')) ?></span>
    </div>
  </div>
</footer>

<div class="toast" id="toast" role="status" aria-live="polite" data-toast></div>

<script src="<?= e(asset('js/quote-engine.js')) ?>"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
