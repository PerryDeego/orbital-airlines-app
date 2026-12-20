<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Tax
{
    public static function all(bool $activeOnly = false): array
    {
        return Database::fetchAll('SELECT * FROM taxes' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order, id');
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM taxes WHERE id = ?', [$id]);
    }

    public static function active(): array
    {
        return self::all(true);
    }
}
