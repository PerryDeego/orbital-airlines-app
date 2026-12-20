<?php
/**
 * Orbital Airlines — front controller.
 * All requests are rewritten here (see public/.htaccess) or routed via index.php?route=...
 */
declare(strict_types=1);

$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
$base = rtrim(dirname($scriptName), '/');
if ($base === '/' || $base === '.') {
    $base = '';
}
define('APP_BASE', $base);
define('APP_ROOT', dirname(__DIR__));

require APP_ROOT . '/app/Core/bootstrap.php';

verify_csrf_or_fail();

// Resolve the route path.
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (isset($_GET['route'])) {
    $path = '/' . ltrim((string) $_GET['route'], '/');
} else {
    if (APP_BASE !== '' && str_starts_with($uriPath, APP_BASE)) {
        $path = substr($uriPath, strlen(APP_BASE));
    } else {
        $path = $uriPath;
    }
    // Support PATH_INFO style (/index.php/foo) as a fallback.
    if (!APP_PRETTY && str_contains($path, 'index.php')) {
        $path = substr($path, strpos($path, 'index.php') + 9) ?: '/';
    }
}
$path = '/' . trim((string) $path, '/');
if ($path !== '/') {
    $path = rtrim($path, '/');
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'HEAD') {
    $method = 'GET';
}

$router = new App\Core\Router();
require APP_ROOT . '/app/routes.php';
$router->dispatch($method, $path);
