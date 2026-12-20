<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class FlightRoute
{
    private const SELECT = 'SELECT r.*, ao.iata AS origin_iata, ao.city AS origin_city, ao.country AS origin_country, ao.id AS origin_id,
                ad.iata AS destination_iata, ad.city AS destination_city, ad.country AS destination_country, ad.id AS destination_id,
                (SELECT COUNT(*) FROM flights f WHERE f.route_id = r.id) AS flight_count,
                (SELECT COUNT(*) FROM flights f WHERE f.route_id = r.id AND f.departure_at > UTC_TIMESTAMP() AND f.is_active = 1) AS upcoming_count
            FROM routes r JOIN airports ao ON ao.id = r.origin_id JOIN airports ad ON ad.id = r.destination_id';

    public static function all(): array
    {
        return Database::fetchAll(self::SELECT . ' ORDER BY ao.city, ad.city');
    }

    public static function active(): array
    {
        return Database::fetchAll(self::SELECT . ' WHERE r.is_active = 1 ORDER BY ao.city, ad.city');
    }

    public static function find(int $id): ?array
    {
        return Database::fetch(self::SELECT . ' WHERE r.id = ?', [$id]);
    }

    public static function findPair(int $originId, int $destinationId): ?array
    {
        return Database::fetch('SELECT * FROM routes WHERE origin_id = ? AND destination_id = ?', [$originId, $destinationId]);
    }

    public static function create(array $data): int
    {
        return Database::insert('routes', $data);
    }

    public static function update(int $id, array $data): void
    {
        Database::update('routes', $data, 'id = ?', [$id]);
    }

    public static function toggle(int $id): void
    {
        Database::execute('UPDATE routes SET is_active = 1 - is_active WHERE id = ?', [$id]);
    }
}
