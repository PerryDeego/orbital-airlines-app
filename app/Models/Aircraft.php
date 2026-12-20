<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Aircraft
{
    public static function all(bool $activeOnly = false): array
    {
        return Database::fetchAll(
            'SELECT a.*, (SELECT COUNT(*) FROM aircraft_cabins c WHERE c.aircraft_id = a.id) AS cabin_count,
                    (SELECT COUNT(*) FROM flights f WHERE f.aircraft_id = a.id) AS flight_count
             FROM aircraft a' . ($activeOnly ? ' WHERE a.is_active = 1' : '') . ' ORDER BY a.name'
        );
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM aircraft WHERE id = ?', [$id]);
    }

    public static function cabins(int $aircraftId): array
    {
        return Database::fetchAll('SELECT * FROM aircraft_cabins WHERE aircraft_id = ? ORDER BY sort_order, start_row', [$aircraftId]);
    }

    /** Seat letters in visual order, e.g. "ABC-DEF" → ['A','B','C','D','E','F']; groups split by aisle. */
    public static function parseColumns(string $columns): array
    {
        $groups = [];
        foreach (explode('-', strtoupper(preg_replace('/[^A-Za-z\-]/', '', $columns) ?? '')) as $group) {
            $letters = str_split($group);
            if ($letters) {
                $groups[] = $letters;
            }
        }
        return $groups;
    }

    /** Row numbers configured as exit rows. */
    public static function intList(string $csv): array
    {
        return array_values(array_filter(array_map('intval', array_map('trim', explode(',', $csv))), fn ($n) => $n > 0));
    }

    /**
     * Full seat template for an aircraft configuration.
     *
     * @return array<int, array{seat_number:string, cabin_class:string, seat_type:string}>
     */
    public static function seatTemplate(int $aircraftId): array
    {
        $aircraft = self::find($aircraftId);
        if (!$aircraft) {
            return [];
        }
        $cabins = self::cabins($aircraftId);
        if (!$cabins) {
            return [];
        }
        $lastRow = 0;
        foreach ($cabins as $cabin) {
            $lastRow = max($lastRow, (int) $cabin['end_row']);
        }
        $exit = self::intList((string) $aircraft['exit_rows']);
        $extra = self::intList((string) $aircraft['extra_legroom_rows']);

        $seats = [];
        foreach ($cabins as $cabin) {
            $groups = self::parseColumns((string) $cabin['columns']);
            $letters = $groups ? array_merge(...$groups) : [];
            for ($row = (int) $cabin['start_row']; $row <= (int) $cabin['end_row']; $row++) {
                foreach ($letters as $letter) {
                    if (in_array($row, $exit, true)) {
                        $type = 'exit_row';
                    } elseif (in_array($row, $extra, true)) {
                        $type = 'extra_legroom';
                    } elseif ($row === $lastRow) {
                        $type = 'restricted';
                    } else {
                        $type = 'standard';
                    }
                    $seats[] = ['seat_number' => $row . $letter, 'cabin_class' => $cabin['cabin_class'], 'seat_type' => $type];
                }
            }
        }
        return $seats;
    }

    /** @return array<string, int> seat counts per cabin class */
    public static function seatCountsByCabin(int $aircraftId): array
    {
        $counts = [];
        foreach (self::cabins($aircraftId) as $cabin) {
            $groups = self::parseColumns((string) $cabin['columns']);
            $letters = $groups ? array_merge(...$groups) : [];
            $rows = max(0, (int) $cabin['end_row'] - (int) $cabin['start_row'] + 1);
            $counts[$cabin['cabin_class']] = ($counts[$cabin['cabin_class']] ?? 0) + $rows * count($letters);
        }
        return $counts;
    }
}
