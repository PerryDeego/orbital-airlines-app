<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class FareFamily
{
    public static function all(bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM fare_families' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order, id';
        return Database::fetchAll($sql);
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM fare_families WHERE id = ?', [$id]);
    }

    /** @return array<int, array> active fare families that belong to a cabin class */
    public static function activeByCabin(string $cabin): array
    {
        return Database::fetchAll('SELECT * FROM fare_families WHERE is_active = 1 AND cabin_class = ? ORDER BY sort_order, id', [$cabin]);
    }

    /** Cheapest active fare family (smallest multiplier) for a cabin class. */
    public static function cheapestForCabin(string $cabin): ?array
    {
        return Database::fetch('SELECT * FROM fare_families WHERE is_active = 1 AND cabin_class = ? ORDER BY price_multiplier ASC, id ASC LIMIT 1', [$cabin]);
    }
}
