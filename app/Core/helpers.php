<?php
/**
 * Global helper functions available to controllers, services and views.
 */
declare(strict_types=1);

use App\Core\View;
use App\Models\Setting;

/** Application config value using dot notation, e.g. config('db.name'). */
function config(?string $key = null, mixed $default = null): mixed
{
    static $config = null;
    if ($config === null) {
        $config = require dirname(__DIR__, 2) . '/config/config.php';
    }
    if ($key === null) {
        return $config;
    }
    $value = $config;
    foreach (explode('.', $key) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }
    return $value;
}

/** HTML-escape a value for safe output. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Build an application URL. Supports pretty URLs (mod_rewrite) or ?route= fallback. */
function url(string $path = '/', array $params = []): string
{
    $base = defined('APP_BASE') ? APP_BASE : '';
    $path = '/' . ltrim($path, '/');
    if ($path === '/') {
        $path = '';
    }
    if (defined('APP_PRETTY') && APP_PRETTY) {
        $url = $base . $path;
        if ($url === '') {
            $url = $base . '/';
        }
        if ($params) {
            $url .= '?' . http_build_query($params);
        }
        return $url;
    }
    $query = array_merge(['route' => $path === '' ? '/' : $path], $params);
    return $base . '/index.php?' . http_build_query($query);
}

/** URL of a static asset. */
function asset(string $path): string
{
    $base = defined('APP_BASE') ? APP_BASE : '';
    $assetPath = '/assets/' . ltrim($path, '/');
    $filePath = dirname(__DIR__, 2) . '/public' . $assetPath;
    if (is_file($filePath)) {
        $assetPath .= '?v=' . filemtime($filePath);
    }
    return $base . $assetPath;
}

/** CSRF token for the current session. */
function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

/** Hidden CSRF input for forms. */
function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

/** Queue a flash message (type: success|error|info|warning). */
function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

/** Pop all flash messages. */
function flashes(): array
{
    $items = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $items;
}

/** Render a view partial from inside a template. */
function partial(string $template, array $data = []): void
{
    View::partial($template, $data);
}

/** Current display currency (session override, default USD). */
function current_currency(): string
{
    $rates = currency_rates();
    $cur = $_SESSION['currency'] ?? 'USD';
    return isset($rates[$cur]) ? $cur : 'USD';
}

/** Exchange rates relative to USD. */
function currency_rates(): array
{
    static $rates = null;
    if ($rates === null) {
        $rates = json_decode((string) Setting::get('exchange_rates', '{"USD":1}'), true) ?: ['USD' => 1];
    }
    return $rates;
}

function currency_symbol(string $currency): string
{
    return [
        'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'NGN' => '₦',
        'JMD' => 'J$', 'CAD' => 'C$', 'AED' => 'AED', 'JPY' => '¥',
    ][$currency] ?? ($currency . ' ');
}

/** Format a USD amount in the active display currency. */
function format_money(float $usd, ?string $currency = null): string
{
    $currency = $currency ?? current_currency();
    $rates = currency_rates();
    $rate = (float) ($rates[$currency] ?? 1.0);
    $amount = $usd * $rate;
    $decimals = $currency === 'JPY' ? 0 : 2;
    return currency_symbol($currency) . number_format($amount, $decimals, '.', ',');
}

/** Format USD cents in the active display currency. */
function format_cents(int $cents, ?string $currency = null): string
{
    return format_money($cents / 100, $currency);
}

/** Server-rendered price span that JavaScript keeps in sync when the currency changes. */
function price(float $usd, string $class = ''): string
{
    $cents = (int) round($usd * 100);
    $cls = trim('js-money ' . $class);
    return '<span class="' . e($cls) . '" data-usd-cents="' . $cents . '">' . e(format_money($usd)) . '</span>';
}

/** Server-rendered price span from USD cents. */
function price_cents(int $cents, string $class = ''): string
{
    return price($cents / 100, $class);
}

function usd_cents(float|int|string $usd): int
{
    return (int) round(((float) $usd) * 100);
}

/** Retrieve a persisted platform setting. */
function setting(string $name, mixed $default = null): mixed
{
    return Setting::get($name, $default);
}

function format_datetime(?string $datetime, string $format = 'd M Y, H:i'): string
{
    if (!$datetime) {
        return '—';
    }
    $ts = strtotime($datetime);
    return $ts === false ? '—' : date($format, $ts) . ' UTC';
}

function format_date(?string $date, string $format = 'd M Y'): string
{
    if (!$date || $date === '0000-00-00') {
        return '—';
    }
    $ts = strtotime($date);
    return $ts === false ? '—' : date($format, $ts);
}

function format_time(?string $datetime): string
{
    return $datetime ? date('H:i', strtotime($datetime)) : '—';
}

function format_duration(int $minutes): string
{
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return ($h > 0 ? $h . 'h ' : '') . str_pad((string) $m, 2, '0', STR_PAD_LEFT) . 'm';
}

function cabin_label(string $cabin): string
{
    return [
        'economy' => 'Economy', 'premium' => 'Premium Economy',
        'business' => 'Business', 'first' => 'First',
    ][$cabin] ?? ucfirst($cabin);
}

function title_case(string $value): string
{
    return ucwords(strtolower(str_replace(['_', '-'], ' ', $value)));
}

/** Absolute filesystem path helper. */
function storage_path(string $path = ''): string
{
    $base = config('paths.storage');
    return $path === '' ? $base : $base . '/' . ltrim($path, '/');
}

/** URL to the current request (used for post-login redirects etc.). */
function current_url(): string
{
    return $_SERVER['REQUEST_URI'] ?? url('/');
}

/** True when the current request expects JSON. */
function wants_json(): bool
{
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    return str_contains($accept, 'application/json') || str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/api/');
}
