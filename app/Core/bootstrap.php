<?php
/**
 * Application bootstrap: autoloading, configuration constants, session and error handling.
 * Loaded by public/index.php after APP_BASE has been determined.
 */
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__, 2));
}

$envFile = APP_ROOT . '/.env';
if (is_file($envFile)) {
    $envLines = file($envFile, FILE_IGNORE_NEW_LINES);
    if ($envLines === false) {
        throw new RuntimeException('Unable to read the application .env file.');
    }

    foreach ($envLines as $index => $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (str_starts_with($line, 'export ')) {
            $line = trim(substr($line, 7));
        }
        if (!preg_match('/^([A-Z_][A-Z0-9_]*)\s*=\s*(.*)$/D', $line, $matches)) {
            throw new RuntimeException('Invalid .env entry on line ' . ($index + 1) . '.');
        }

        $name = $matches[1];
        $value = trim($matches[2]);
        if ($value !== '' && ($value[0] === '"' || $value[0] === "'")) {
            $quote = $value[0];
            if (!preg_match('/^' . preg_quote($quote, '/') . '(.*)' . preg_quote($quote, '/') . '(?:\s+#.*)?$/D', $value, $quoted)) {
                throw new RuntimeException('Unclosed quoted value in .env on line ' . ($index + 1) . '.');
            }
            $value = $quote === '"' ? stripcslashes($quoted[1]) : $quoted[1];
        } else {
            $value = trim(preg_replace('/\s+#.*$/', '', $value) ?? $value);
        }

        if (getenv($name) !== false) {
            continue;
        }
        putenv($name . '=' . $value);
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }
}

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    $file = APP_ROOT . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

require_once APP_ROOT . '/app/Core/helpers.php';

$config = require APP_ROOT . '/config/config.php';
$prettyEnv = getenv('ORBITAL_PRETTY_URLS');
if (!defined('APP_PRETTY')) {
    define('APP_PRETTY', $prettyEnv !== false ? $prettyEnv !== '0' : (bool) $config['app']['pretty_urls']);
}

date_default_timezone_set('UTC');
error_reporting(E_ALL);
if (!empty($config['app']['debug'])) {
    ini_set('display_errors', '1');
} else {
    ini_set('display_errors', '0');
}
ini_set('log_errors', '1');
ini_set('error_log', $config['paths']['logs'] . '/php-error.log');

// Session hardening.
if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name($config['session']['name']);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => (defined('APP_BASE') && APP_BASE !== '' ? APP_BASE : '') . '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string) $config['session']['lifetime']);
    session_start();
}

// Security headers (safe defaults for the whole app).
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

/** Verify the CSRF token on state-changing requests. */
function verify_csrf_or_fail(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }
    $sent = $_POST['_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $expected = $_SESSION['_csrf'] ?? '';
    if ($expected === '' || !is_string($sent) || !hash_equals($expected, $sent)) {
        http_response_code(419);
        if (wants_json()) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Your session expired. Please refresh the page and try again.']);
        } else {
            App\Core\View::render('errors/404', [
                'title'   => 'Session expired',
                'message' => 'Your security token is missing or has expired. Go back, refresh the page and submit the form again.',
            ], 'passenger/layouts/main');
        }
        exit;
    }
}

/** Convert uncaught exceptions into a friendly error page / JSON response. */
set_exception_handler(static function (Throwable $e): void {
    $log = sprintf("[%s] %s in %s:%d\n%s\n\n", date('c'), $e->getMessage(), $e->getFile(), $e->getLine(), $e->getTraceAsString());
    @file_put_contents(APP_ROOT . '/storage/logs/php-error.log', $log, FILE_APPEND);
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (wants_json()) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['ok' => false, 'message' => 'Something went wrong while processing your request.']);
        return;
    }
    $debug = (bool) config('app.debug');
    $title = 'Something went wrong';
    $message = $debug ? $e->getMessage() : 'We hit unexpected turbulence. Please try again in a moment.';
    $trace = $debug ? $e->getFile() . ':' . $e->getLine() : '';
    try {
        App\Core\View::render('errors/500', ['title' => $title, 'message' => $message, 'trace' => $trace], 'passenger/layouts/main');
    } catch (Throwable) {
        echo '<h1>' . e($title) . '</h1><p>' . e($message) . '</p>';
    }
});
