<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Flight
{
    public const STATUSES = ['scheduled', 'delayed', 'boarding', 'departed', 'arrived', 'cancelled'];

    private const SELECT = 'SELECT f.*, r.origin_id, r.destination_id, r.duration_minutes, r.distance_km, r.is_international, r.is_active AS route_active,
                ao.iata AS origin_iata, ao.city AS origin_city, ao.name AS origin_name, ao.country AS origin_country, ao.country_code AS origin_country_code, ao.timezone AS origin_tz,
                ad.iata AS destination_iata, ad.city AS destination_city, ad.name AS destination_name, ad.country AS destination_country, ad.country_code AS destination_country_code, ad.timezone AS destination_tz,
                ac.code AS aircraft_code, ac.name AS aircraft_name
            FROM flights f
            JOIN routes r ON r.id = f.route_id
            JOIN airports ao ON ao.id = r.origin_id
            JOIN airports ad ON ad.id = r.destination_id
            JOIN aircraft ac ON ac.id = f.aircraft_id';

    public static function find(int $id): ?array
    {
        return Database::fetch(self::SELECT . ' WHERE f.id = ?', [$id]);
    }

    /** @param int[] $ids @return array<int, array> keyed by flight id */
    public static function findMany(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(self::SELECT . " WHERE f.id IN ({$in})", $ids);
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['id']] = $row;
        }
        return $out;
    }

    /**
     * Flights for one leg, including per-cabin seat availability (fresh from the database).
     * Results are cached at the service layer for a short TTL.
     *
     * @return array<int, array>
     */
    public static function search(int $originId, int $destinationId, string $date, string $cabin): array
    {
        $start = $date . ' 00:00:00';
        $end = date('Y-m-d', strtotime($date . ' +1 day')) . ' 00:00:00';
        return Database::fetchAll(
            'SELECT f.*, r.origin_id, r.destination_id, r.duration_minutes, r.distance_km, r.is_international,
                    ao.iata AS origin_iata, ao.city AS origin_city, ao.name AS origin_name, ao.country AS origin_country, ao.country_code AS origin_country_code, ao.timezone AS origin_tz,
                    ad.iata AS destination_iata, ad.city AS destination_city, ad.name AS destination_name, ad.country AS destination_country, ad.country_code AS destination_country_code, ad.timezone AS destination_tz,
                    ac.code AS aircraft_code, ac.name AS aircraft_name,
                    (SELECT COUNT(*) FROM aircraft_cabins c WHERE c.aircraft_id = f.aircraft_id AND c.cabin_class = ?) AS has_cabin,
                    (SELECT COUNT(*) FROM flight_seats s WHERE s.flight_id = f.id AND s.cabin_class = ?
                        AND (s.status = "available" OR (s.status = "held" AND s.hold_expires_at < UTC_TIMESTAMP()))) AS seats_left
             FROM flights f
             JOIN routes r ON r.id = f.route_id
             JOIN airports ao ON ao.id = r.origin_id
             JOIN airports ad ON ad.id = r.destination_id
             JOIN aircraft ac ON ac.id = f.aircraft_id
             WHERE r.origin_id = ? AND r.destination_id = ? AND r.is_active = 1 AND f.is_active = 1 AND f.status <> "cancelled"
               AND f.departure_at > UTC_TIMESTAMP() AND f.departure_at >= ? AND f.departure_at < ?
             HAVING has_cabin > 0
             ORDER BY f.departure_at ASC, f.base_fare ASC',
            [$cabin, $cabin, $originId, $destinationId, $start, $end]
        );
    }

    /** Lowest base fare per calendar date for a route (flexible-date matrix, FR-1.3). */
    public static function lowestFareByDate(int $originId, int $destinationId, string $fromDate, string $toDate, string $cabin): array
    {
        $rows = Database::fetchAll(
            'SELECT DATE(f.departure_at) AS d, MIN(f.base_fare) AS min_fare
             FROM flights f JOIN routes r ON r.id = f.route_id
             WHERE r.origin_id = ? AND r.destination_id = ? AND r.is_active = 1 AND f.is_active = 1 AND f.status <> "cancelled"
               AND f.departure_at > UTC_TIMESTAMP()
               AND f.departure_at >= ? AND f.departure_at < ?
               AND EXISTS (SELECT 1 FROM aircraft_cabins c WHERE c.aircraft_id = f.aircraft_id AND c.cabin_class = ?)
             GROUP BY DATE(f.departure_at)',
            [$originId, $destinationId, $fromDate . ' 00:00:00', date('Y-m-d', strtotime($toDate . ' +1 day')) . ' 00:00:00', $cabin]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[$row['d']] = (float) $row['min_fare'];
        }
        return $out;
    }

    /** Public flight-status lookup by flight number, airport code/city or route (FR-5.4). */
    public static function statusLookup(string $query, ?string $date = null, int $limit = 40): array
    {
        $where = ['1=1'];
        $params = [];
        if ($query !== '') {
            $like = '%' . $query . '%';
            $where[] = '(f.flight_no LIKE ? OR ao.iata = ? OR ad.iata = ? OR ao.city LIKE ? OR ad.city LIKE ? OR CONCAT(ao.iata, "-", ad.iata) = ?)';
            array_push($params, $like, strtoupper($query), strtoupper($query), $like, $like, strtoupper(str_replace(' ', '', $query)));
        }
        if ($date) {
            $where[] = 'f.departure_at >= ? AND f.departure_at < ?';
            array_push($params, $date . ' 00:00:00', date('Y-m-d', strtotime($date . ' +1 day')) . ' 00:00:00');
        } elseif ($query === '') {
            $where[] = 'f.departure_at >= UTC_TIMESTAMP() - INTERVAL 2 HOUR AND f.departure_at <= UTC_TIMESTAMP() + INTERVAL 24 HOUR';
        }
        return Database::fetchAll(
            self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' AND f.is_active = 1 ORDER BY f.departure_at ASC LIMIT ' . (int) $limit,
            $params
        );
    }

    /**
     * Interactive seat map for one cabin of a flight.
     * Expired holds are treated as available; seats held by the current draft token are selectable.
     */
    public static function seatMap(int $flightId, string $cabinClass, ?string $holdToken = null): ?array
    {
        $flight = self::find($flightId);
        if (!$flight) {
            return null;
        }
        $cabin = Database::fetch('SELECT * FROM aircraft_cabins WHERE aircraft_id = ? AND cabin_class = ? ORDER BY sort_order LIMIT 1', [$flight['aircraft_id'], $cabinClass]);
        if (!$cabin) {
            return null;
        }
        $groups = Aircraft::parseColumns((string) $cabin['columns']);
        $seats = Database::fetchAll(
            'SELECT seat_number, seat_type, status, hold_token, hold_expires_at, (hold_expires_at < UTC_TIMESTAMP()) AS hold_expired
             FROM flight_seats WHERE flight_id = ? AND cabin_class = ? ORDER BY id',
            [$flightId, $cabinClass]
        );
        $byNumber = [];
        foreach ($seats as $s) {
            $status = $s['status'];
            if ($status === 'held') {
                if ((int) $s['hold_expired'] === 1) {
                    $status = 'available';
                } elseif ($holdToken !== null && $s['hold_token'] === $holdToken) {
                    $status = 'available';
                }
            }
            $byNumber[$s['seat_number']] = ['type' => $s['seat_type'], 'status' => $status];
        }

        $rows = [];
        for ($row = (int) $cabin['start_row']; $row <= (int) $cabin['end_row']; $row++) {
            $rowGroups = [];
            foreach ($groups as $gi => $letters) {
                $groupSeats = [];
                foreach ($letters as $letter) {
                    $seatNo = $row . $letter;
                    $info = $byNumber[$seatNo] ?? ['type' => 'standard', 'status' => 'blocked'];
                    $groupSeats[] = [
                        'seat'   => $seatNo,
                        'letter' => $letter,
                        'type'   => $info['type'],
                        'status' => $info['status'],
                    ];
                }
                $rowGroups[] = $groupSeats;
            }
            $rows[] = ['row' => $row, 'groups' => $rowGroups];
        }

        return [
            'flight_id'   => $flightId,
            'cabin_class' => $cabinClass,
            'cabin_name'  => $cabin['name'],
            'columns'     => $cabin['columns'],
            'group_count' => count($groups),
            'rows'        => $rows,
        ];
    }

    /**
     * Create a flight and generate its seat inventory from the aircraft configuration.
     */
    public static function createWithSeats(array $data, ?array $seats = null): int
    {
        return Database::transaction(function () use ($data, $seats) {
            $flightId = Database::insert('flights', $data);
            if ($seats === null) {
                $seats = Aircraft::seatTemplate((int) $data['aircraft_id']);
            }
            self::insertSeats($flightId, $seats);
            return $flightId;
        });
    }

    /** Bulk insert seat rows: each item is [seat_number, cabin_class, seat_type]. */
    public static function insertSeats(int $flightId, array $seats): void
    {
        if (!$seats) {
            return;
        }
        $pdo = Database::pdo();
        $chunks = array_chunk($seats, 400);
        foreach ($chunks as $chunk) {
            $values = [];
            foreach ($chunk as $seat) {
                $values[] = sprintf("(%d,'%s','%s','%s')", $flightId, $seat['seat_number'], $seat['cabin_class'], $seat['seat_type']);
            }
            $pdo->exec('INSERT INTO flight_seats (flight_id, seat_number, cabin_class, seat_type) VALUES ' . implode(',', $values));
        }
    }

    public static function update(int $id, array $data): void
    {
        Database::update('flights', $data, 'id = ?', [$id]);
    }

    public static function toggleActive(int $id): void
    {
        Database::execute('UPDATE flights SET is_active = 1 - is_active WHERE id = ?', [$id]);
    }

    /** Rebook options for Manage My Booking: same route, other dates, excluding the current flight. */
    public static function alternativesForSegment(int $routeId, int $excludeFlightId, string $after, string $before, string $cabin, int $requiredSeats): array
    {
        return Database::fetchAll(
            'SELECT f.*, ao.iata AS origin_iata, ad.iata AS destination_iata, ac.name AS aircraft_name,
                    (SELECT COUNT(*) FROM flight_seats s WHERE s.flight_id = f.id AND s.cabin_class = ?
                        AND (s.status = "available" OR (s.status = "held" AND s.hold_expires_at < UTC_TIMESTAMP()))) AS seats_left
             FROM flights f JOIN routes r ON r.id = f.route_id JOIN airports ao ON ao.id = r.origin_id JOIN airports ad ON ad.id = r.destination_id JOIN aircraft ac ON ac.id = f.aircraft_id
             WHERE f.route_id = ? AND f.id <> ? AND f.is_active = 1 AND f.status <> "cancelled"
               AND f.departure_at > ? AND f.departure_at < ?
               AND EXISTS (SELECT 1 FROM aircraft_cabins c WHERE c.aircraft_id = f.aircraft_id AND c.cabin_class = ?)
             HAVING seats_left >= ?
             ORDER BY f.departure_at ASC LIMIT 30',
            [$cabin, $routeId, $excludeFlightId, $after, $before, $cabin, $requiredSeats]
        );
    }

    /** Count of seats left in a cabin at this moment (live query). */
    public static function liveSeatsLeft(int $flightId, string $cabin): int
    {
        return (int) Database::fetchValue(
            'SELECT COUNT(*) FROM flight_seats WHERE flight_id = ? AND cabin_class = ?
             AND (status = "available" OR (status = "held" AND hold_expires_at < UTC_TIMESTAMP()))',
            [$flightId, $cabin]
        );
    }
}
