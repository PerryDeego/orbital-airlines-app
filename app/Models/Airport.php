<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Airport
{
    public static function all(): array
    {
        return Database::fetchAll('SELECT * FROM airports WHERE is_active = 1 ORDER BY city');
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM airports WHERE id = ?', [$id]);
    }

    /**
     * Resolve free-text input (IATA code, city, country or airport name) to an airport.
     * Exact IATA match wins, then city, then country, then a partial name match (FR-1.1).
     */
    public static function resolve(string $term): ?array
    {
        $term = trim($term);
        if ($term === '') {
            return null;
        }
        $upper = strtoupper($term);
        $row = Database::fetch('SELECT * FROM airports WHERE is_active = 1 AND UPPER(iata) = ?', [$upper]);
        if ($row) {
            return $row;
        }
        foreach (['city', 'country', 'name'] as $col) {
            $row = Database::fetch("SELECT * FROM airports WHERE is_active = 1 AND {$col} = ? ORDER BY iata LIMIT 1", [$term]);
            if ($row) {
                return $row;
            }
        }
        foreach (['city', 'country', 'name'] as $col) {
            $row = Database::fetch("SELECT * FROM airports WHERE is_active = 1 AND {$col} LIKE ? ORDER BY iata LIMIT 1", ['%' . $term . '%']);
            if ($row) {
                return $row;
            }
        }
        return null;
    }

    /** Autocomplete suggestions for the search widget. */
    public static function search(string $query, int $limit = 8): array
    {
        $q = '%' . trim($query) . '%';
        if (trim($query) === '') {
            return [];
        }
        return Database::fetchAll(
            'SELECT iata, name, city, country FROM airports WHERE is_active = 1
             AND (iata LIKE ? OR city LIKE ? OR country LIKE ? OR name LIKE ?)
             ORDER BY (UPPER(iata) = UPPER(?)) DESC, city LIMIT ' . (int) $limit,
            [$q, $q, $q, $q, trim($query)]
        );
    }

    /** Destinations with future economy inventory on active routes. */
    public static function destinations(): array
    {
        return Database::fetchAll(
            'SELECT a.iata, a.city, a.country,
                    SUBSTRING_INDEX(GROUP_CONCAT(ao.iata ORDER BY f.base_fare ASC, f.departure_at ASC, f.id ASC SEPARATOR ","), ",", 1) AS origin_iata,
                    MIN(f.base_fare) AS from_fare, COUNT(DISTINCT f.route_id) AS route_count
             FROM flights f
             JOIN routes r ON r.id = f.route_id
             JOIN airports ao ON ao.id = r.origin_id AND ao.is_active = 1
             JOIN airports a ON a.id = r.destination_id AND a.is_active = 1
             JOIN aircraft ac ON ac.id = f.aircraft_id AND ac.is_active = 1
             WHERE r.is_active = 1 AND f.is_active = 1 AND f.departure_at > UTC_TIMESTAMP() AND f.status <> "cancelled"
               AND EXISTS (SELECT 1 FROM aircraft_cabins c WHERE c.aircraft_id = f.aircraft_id AND c.cabin_class = "economy")
               AND EXISTS (SELECT 1 FROM flight_seats s WHERE s.flight_id = f.id AND s.cabin_class = "economy"
                           AND (s.status = "available" OR (s.status = "held" AND s.hold_expires_at < UTC_TIMESTAMP())))
             GROUP BY a.id ORDER BY from_fare ASC LIMIT 12'
        );
    }
}
