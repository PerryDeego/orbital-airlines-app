<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Setting
{
    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            foreach (Database::fetchAll('SELECT name, value FROM settings') as $row) {
                self::$cache[$row['name']] = $row['value'];
            }
        }
        return self::$cache;
    }

    public static function get(string $name, mixed $default = null): mixed
    {
        $all = self::all();
        return array_key_exists($name, $all) ? $all[$name] : $default;
    }

    public static function set(string $name, string $value): void
    {
        Database::execute(
            'INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [$name, $value]
        );
        self::$cache = null;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    /** Numeric helper. */
    public static function float(string $name, float $default = 0.0): float
    {
        $v = self::get($name);
        return $v === null ? $default : (float) $v;
    }

    public static function int(string $name, int $default = 0): int
    {
        $v = self::get($name);
        return $v === null ? $default : (int) $v;
    }
}
