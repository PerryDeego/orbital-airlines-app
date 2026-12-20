<?php
/**
 * Orbital Airlines — application configuration.
 * Environment overrides are read from ORBITAL_* variables when present.
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$debugEnv = getenv('ORBITAL_APP_DEBUG');
if ($debugEnv !== false && !in_array(strtolower($debugEnv), ['1', '0', 'true', 'false', 'yes', 'no', 'on', 'off'], true)) {
    throw new RuntimeException('ORBITAL_APP_DEBUG must be a boolean value.');
}

return [
    'app' => [
        'name'        => 'Orbital Airlines',
        'tagline'     => 'Global Airline Web & Booking Platform',
        'timezone'    => 'UTC',
        'debug'       => $debugEnv === false ? true : filter_var($debugEnv, FILTER_VALIDATE_BOOL),
        'pretty_urls' => true,               // requires Apache mod_rewrite (.htaccess shipped)
        'version'     => '1.0.0',
        'support_email' => 'support@orbitalairlines.test',
    ],
    'db' => [
        'host'     => getenv('ORBITAL_DB_HOST') ?: '127.0.0.1',
        'port'     => (int) (getenv('ORBITAL_DB_PORT') ?: 3306),
        'name'     => getenv('ORBITAL_DB_NAME') ?: 'orbital_airlines',
        'user'     => getenv('ORBITAL_DB_USER') ?: 'root',
        'pass'     => getenv('ORBITAL_DB_PASS') !== false ? getenv('ORBITAL_DB_PASS') : '',
        'charset'  => 'utf8mb4',
    ],
    'session' => [
        'name'     => 'orbital_session',
        'lifetime' => 7200,
    ],
    'paths' => [
        'root'    => $root,
        'views'   => $root . '/app/Views',
        'storage' => $root . '/storage',
        'cache'   => $root . '/storage/cache',
        'logs'    => $root . '/storage/logs',
        'outbox'  => $root . '/storage/outbox',
    ],
    'search' => [
        'cache_ttl' => 45,                   // seconds; search read-cache (NFR-1.1)
        'flex_days' => 3,                    // ± days for the flexible-date matrix (FR-1.3)
    ],
    'mail' => [
        'from' => getenv('ORBITAL_MAIL_FROM') ?: 'no-reply@orbitalairlines.test',
        'smtp' => [
            'host' => getenv('ORBITAL_SMTP_HOST') ?: '',
            'port' => (int) (getenv('ORBITAL_SMTP_PORT') ?: 587),
            'username' => getenv('ORBITAL_SMTP_USERNAME') ?: '',
            'password' => getenv('ORBITAL_SMTP_PASSWORD') ?: '',
            'security' => getenv('ORBITAL_SMTP_SECURITY') ?: 'tls',
        ],
    ],
    'stripe' => [
        'secret_key' => getenv('ORBITAL_STRIPE_SECRET_KEY') ?: '',
        'publishable_key' => getenv('ORBITAL_STRIPE_PUBLISHABLE_KEY') ?: '',
    ],
    'security' => [
        'data_encryption_key' => getenv('ORBITAL_DATA_KEY') ?: '',
    ],
];
