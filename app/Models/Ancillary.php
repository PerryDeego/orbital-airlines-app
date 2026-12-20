<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Ancillary
{
    public static function all(bool $activeOnly = false): array
    {
        return Database::fetchAll('SELECT * FROM ancillaries' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order, id');
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ancillaries WHERE id = ?', [$id]);
    }

    /** @return array<int, array> keyed by id */
    public static function activeKeyed(): array
    {
        $out = [];
        foreach (self::all(true) as $a) {
            $out[(int) $a['id']] = $a;
        }
        return $out;
    }
}
