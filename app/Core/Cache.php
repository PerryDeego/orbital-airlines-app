<?php
declare(strict_types=1);

namespace App\Core;

/**
 * File-based read cache used for flight search results.
 * Final seat availability checks always bypass this cache (see BookingService).
 */
final class Cache
{
    private static function path(string $key): string
    {
        $dir = config('paths.cache');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir . '/' . sha1($key) . '.cache';
    }

    public static function get(string $key): mixed
    {
        $file = self::path($key);
        if (!is_file($file)) {
            return null;
        }
        $raw = @file_get_contents($file);
        if ($raw === false) {
            return null;
        }
        $payload = @unserialize($raw, ['allowed_classes' => false]);
        if (!is_array($payload) || ($payload['expires'] ?? 0) < time()) {
            @unlink($file);
            return null;
        }
        return $payload['value'];
    }

    public static function set(string $key, mixed $value, int $ttl): void
    {
        $file = self::path($key);
        $payload = ['expires' => time() + $ttl, 'value' => $value];
        @file_put_contents($file, serialize($payload), LOCK_EX);
    }

    public static function remember(string $key, int $ttl, callable $factory): mixed
    {
        $cached = self::get($key);
        if ($cached !== null) {
            return $cached;
        }
        $value = $factory();
        self::set($key, $value, $ttl);
        return $value;
    }

    public static function forget(string $key): void
    {
        @unlink(self::path($key));
    }

    /** Remove every cached entry (called after flight / pricing changes). */
    public static function flush(): void
    {
        foreach (glob(config('paths.cache') . '/*.cache') ?: [] as $file) {
            @unlink($file);
        }
    }
}
