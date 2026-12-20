<?php
/**
 * Staff / admin console layout.
 *
 * @var string $content
 * @var string|null $title
 */
use App\Middleware\AuthMiddleware;

$user = AuthMiddleware::user();
$role = $user['role'] ?? 'support';
$pageTitle = isset($title) && $title !== '' ? $title . ' | Orbital Staff' : 'Orbital Staff';

$base = defined('APP_BASE') ? APP_BASE : '';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($base !== '' && str_starts_with($path, $base)) {
    $path = substr($path, strlen($base));
}
$path = '/' . trim((string) $path, '/');

$isAdmin = $role === 'admin';
$isRevenue = in_array($role, ['admin', 'revenue_manager'], true);
$isSupport = in_array($role, ['admin', 'support'], true);

$nav = [];
$nav[] = ['href' => url('/admin'), 'label' => 'Dashboard', 'ico' => '▦', 'match' => $path === '/admin'];
if ($isAdmin) {
    $nav[] = ['href' => url('/admin/flights'), 'label' => 'Flights & schedule', 'ico' => '✈', 'match' => str_starts_with($path, '/admin/flights')];
    $nav[] = ['href' => url('/admin/routes'), 'label' => 'Route network', 'ico' => '⇄', 'match' => str_starts_with($path, '/admin/routes')];
    $nav[] = ['href' => url('/admin/aircraft'), 'label' => 'Aircraft', 'ico' => '▭', 'match' => str_starts_with($path, '/admin/aircraft')];
}
if ($isRevenue) {
    $nav[] = ['href' => url('/admin/pricing'), 'label' => 'Pricing & revenue', 'ico' => '＄', 'match' => str_starts_with($path, '/admin/pricing')];
}
if ($isSupport) {
    $nav[] = ['href' => url('/admin/bookings'), 'label' => 'Bookings', 'ico' => '▤', 'match' => str_starts_with($path, '/admin/bookings')];
    $nav[] = ['href' => url('/admin/refunds'), 'label' => 'Refunds', 'ico' => '↩', 'match' => str_starts_with($path, '/admin/refunds')];
    $nav[] = ['href' => url('/admin/customers'), 'label' => 'Customers', 'ico' => '☺', 'match' => str_starts_with($path, '/admin/customers')];
}
if ($isAdmin) {
    $nav[] = ['href' => url('/admin/audit'), 'label' => 'Audit trail', 'ico' => '⛨', 'match' => str_starts_with($path, '/admin/audit')];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <meta name="robots" content="noindex,nofollow">
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
  <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Ccircle cx='16' cy='16' r='16' fill='%230b1f3a'/%3E%3Cpath d='M6 18l8-3 8-7 2 1-5 8 5 3-1 2-6-2-3 4-2-.5 1.5-4.5L6 19z' fill='%23f5b942'/%3E%3C/svg%3E">
</head>
<body class="admin">
<a class="skip-link" href="#admin-content">Skip to content</a>
<div class="admin-shell">
  <aside class="admin-side" id="admin-side" aria-label="Staff navigation">
    <a class="brand" href="<?= e(url('/admin')) ?>">
      <svg class="brand-mark" viewBox="0 0 40 40" aria-hidden="true" focusable="false">
        <circle cx="20" cy="20" r="19" fill="none" stroke="#f5b942" stroke-width="2"/>
        <path d="M8 22.5l9.5-3.6L27 9.5l2.3 1.2-6.1 9.9 6 3.6-1.2 2.3-7.2-2.5-3.6 4.9-2.4-.6 1.8-5.5L8 23.8z" fill="#f5b942"/>
      </svg>
      <span>Orbital<small>Staff console</small></span>
    </a>
    <div class="admin-role"><?= e(title_case((string) $role)) ?> workspace</div>
    <nav class="admin-nav" aria-label="Admin sections">
      <?php foreach ($nav as $item): ?>
        <a href="<?= e($item['href']) ?>" class="<?= $item['match'] ? 'is-active' : '' ?>"<?= $item['match'] ? ' aria-current="page"' : '' ?>>
          <span class="ico" aria-hidden="true"><?= e($item['ico']) ?></span><?= e($item['label']) ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="admin-user">
      <strong><?= e($user['first_name'] . ' ' . $user['last_name']) ?></strong>
      <span><?= e($user['email']) ?></span>
      <div class="flex gap-sm mt-1">
        <a class="btn btn-sm btn-outline" href="<?= e(url('/')) ?>" target="_blank" rel="noopener">Passenger site ↗</a>
      </div>
      <form method="post" action="<?= e(url('/logout')) ?>">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-sm btn-ghost w-100" style="color:#c6d5e9">Sign out</button>
      </form>
    </div>
  </aside>

  <div class="admin-main">
    <header class="admin-topbar">
      <div class="flex items-center gap-sm">
        <button class="btn btn-sm btn-outline admin-menu-toggle" type="button" data-admin-menu aria-label="Toggle menu" aria-controls="admin-side" aria-expanded="false">☰</button>
        <div>
          <h1><?= e($title ?? 'Staff console') ?></h1>
          <div class="crumb">Orbital Airlines operations · <?= e(gmdate('d M Y H:i')) ?> UTC</div>
        </div>
      </div>
      <div class="flex items-center gap-sm flex-wrap">
        <span class="badge badge-gold"><?= e(title_case((string) $role)) ?></span>
        <span class="small muted nowrap"><?= e($user['first_name'] ?? '') ?></span>
      </div>
    </header>

    <?php $flashItems = flashes(); ?>
    <?php if ($flashItems): ?>
      <div class="admin-content" style="padding-bottom:0" data-flash-stack>
        <div class="grid" style="gap:.5rem">
          <?php foreach ($flashItems as $item): ?>
            <?php $type = in_array($item['type'] ?? 'info', ['success', 'error', 'warning', 'info'], true) ? $item['type'] : 'info'; ?>
            <div class="alert alert-<?= e($type) ?>" role="status">
              <span class="alert-icon" aria-hidden="true"><?= $type === 'success' ? '✓' : ($type === 'error' ? '!' : ($type === 'warning' ? '⚠' : 'ℹ')) ?></span>
              <div class="grow"><?= e($item['message'] ?? '') ?></div>
              <button type="button" class="alert-close" aria-label="Dismiss message" data-dismiss-alert>×</button>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="admin-content" id="admin-content">
      <?= $content ?>
    </div>
  </div>
</div>

<div class="toast" id="toast" role="status" aria-live="polite" data-toast></div>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<script src="<?= e(asset('js/admin.js')) ?>"></script>
</body>
</html>
