<?php
/**
 * Minimal print-friendly layout (boarding passes).
 *
 * @var string $content
 * @var string|null $title
 */
$pageTitle = isset($title) ? $title . ' | Orbital Airlines' : 'Orbital Airlines';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
  <style>
    body { background: #f4f7fb; }
    .print-page { padding: 1.5rem 0 3rem; }
  </style>
</head>
<body class="page-print">
<main class="container print-page">
<?= $content ?>
</main>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
