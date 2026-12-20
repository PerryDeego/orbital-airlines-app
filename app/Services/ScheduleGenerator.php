<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Aircraft;
use App\Models\Flight;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Creates synthetic flight instances only when a route and travel date are searched.
 */
final class ScheduleGenerator
{
    private const DAILY_DEPARTURES = 4;

    /**
     * Ensure the requested date and flexible-date range have demo flights.
     * Returns true when new flights were created.
     */
    public static function ensureForSearch(array $leg, int $flexDays): bool
    {
        $route = Database::fetch(
            'SELECT id FROM routes
             WHERE origin_id = ? AND destination_id = ? AND is_active = 1
             LIMIT 1',
            [(int) ($leg['origin_id'] ?? 0), (int) ($leg['destination_id'] ?? 0)]
        );
        if (!$route) {
            return false;
        }

        $requestedDate = (string) ($leg['date'] ?? '');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $requestedDate, new DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d') !== $requestedDate) {
            throw new RuntimeException('Cannot generate a schedule for an invalid travel date.');
        }

        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $firstDate = $date->modify('-' . max(0, $flexDays) . ' days');
        if ($firstDate < $today) {
            $firstDate = $today;
        }
        $lastDate = $date->modify('+' . max(0, $flexDays) . ' days');
        $routeId = (int) $route['id'];
        $lockName = 'orbital-schedule-route-' . $routeId;

        if ((int) Database::fetchValue('SELECT GET_LOCK(?, 10)', [$lockName]) !== 1) {
            throw new RuntimeException('Could not acquire the schedule generation lock. Please retry the flight search.');
        }

        try {
            return Database::transaction(static function () use ($routeId, $firstDate, $lastDate, $today): bool {
                $rows = Database::fetchAll(
                    'SELECT f.flight_no, f.airline_name, f.route_id, f.aircraft_id, TIME(f.departure_at) AS departure_time,
                            f.base_fare, f.gate, f.terminal, r.duration_minutes
                     FROM flights f
                     JOIN routes r ON r.id = f.route_id
                     JOIN aircraft a ON a.id = f.aircraft_id
                     WHERE f.route_id = ? AND f.is_active = 1 AND f.status <> "cancelled"
                       AND r.is_active = 1 AND a.is_active = 1
                     ORDER BY f.departure_at DESC
                     LIMIT 500',
                    [$routeId]
                );

                $patterns = [];
                foreach ($rows as $row) {
                    $key = $row['flight_no'] . '|' . $row['departure_time'];
                    if (!isset($patterns[$key])) {
                        $patterns[$key] = $row;
                    }
                }
                if (!$patterns) {
                    return false;
                }

                $patterns = self::expandPatterns(array_values($patterns), $routeId);
                $seatsByAircraft = [];
                foreach ($patterns as $pattern) {
                    $aircraftId = (int) $pattern['aircraft_id'];
                    if (!array_key_exists($aircraftId, $seatsByAircraft)) {
                        $seatsByAircraft[$aircraftId] = Aircraft::seatTemplate($aircraftId);
                        if (!$seatsByAircraft[$aircraftId]) {
                            throw new RuntimeException("Aircraft {$aircraftId} has no configured seat inventory.");
                        }
                    }
                    if ((int) $pattern['duration_minutes'] < 1) {
                        throw new RuntimeException("Route {$routeId} has an invalid flight duration.");
                    }
                }

                $existingRows = Database::fetchAll(
                    'SELECT flight_no, departure_at FROM flights
                     WHERE route_id = ? AND departure_at >= ? AND departure_at < ?',
                    [
                        $routeId,
                        $firstDate->format('Y-m-d 00:00:00'),
                        $lastDate->modify('+1 day')->format('Y-m-d 00:00:00'),
                    ]
                );
                $existing = [];
                foreach ($existingRows as $row) {
                    $existing[$row['flight_no'] . '|' . $row['departure_at']] = true;
                }

                $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
                $created = false;
                for ($day = $firstDate; $day <= $lastDate; $day = $day->modify('+1 day')) {
                    foreach ($patterns as $pattern) {
                        $departureAt = new DateTimeImmutable(
                            $day->format('Y-m-d') . ' ' . $pattern['departure_time'],
                            new DateTimeZone('UTC')
                        );
                        if ($departureAt <= $now) {
                            continue;
                        }

                        $departure = $departureAt->format('Y-m-d H:i:s');
                        $key = $pattern['flight_no'] . '|' . $departure;
                        if (isset($existing[$key])) {
                            continue;
                        }
                        if ((float) $pattern['base_fare'] < 20 || (float) $pattern['base_fare'] > 20000) {
                            throw new RuntimeException("Flight pattern {$pattern['flight_no']} has an invalid base fare.");
                        }

                        $arrivalAt = $departureAt->modify('+' . (int) $pattern['duration_minutes'] . ' minutes');
                        Flight::createWithSeats([
                            'flight_no' => $pattern['flight_no'],
                            'airline_name' => $pattern['airline_name'],
                            'route_id' => $routeId,
                            'aircraft_id' => (int) $pattern['aircraft_id'],
                            'departure_at' => $departure,
                            'arrival_at' => $arrivalAt->format('Y-m-d H:i:s'),
                            'base_fare' => $pattern['base_fare'],
                            'status' => 'scheduled',
                            'delay_minutes' => 0,
                            'gate' => $pattern['gate'],
                            'terminal' => $pattern['terminal'],
                            'is_active' => 1,
                        ], $seatsByAircraft[(int) $pattern['aircraft_id']]);
                        $existing[$key] = true;
                        $created = true;
                    }
                }

                return $created;
            });
        } finally {
            Database::fetchValue('SELECT RELEASE_LOCK(?)', [$lockName]);
        }
    }

    /**
     * Existing installations may have only two frequencies per route. Add enough
     * stable patterns to reach four daily departures without reseeding the database.
     *
     * @param array<int, array<string, mixed>> $patterns
     * @return array<int, array<string, mixed>>
     */
    private static function expandPatterns(array $patterns, int $routeId): array
    {
        if (count($patterns) >= self::DAILY_DEPARTURES) {
            return $patterns;
        }

        $basePatterns = array_values($patterns);
        $usedTimes = array_fill_keys(array_column($patterns, 'departure_time'), true);
        $usedFlightNumbers = array_fill_keys(
            array_column(Database::fetchAll('SELECT DISTINCT flight_no FROM flights'), 'flight_no'),
            true
        );
        $timeOffsets = count($basePatterns) === 1 ? [6, 12, 18, 3, 9, 15, 21] : [12, 6, 18, 3, 9, 15, 21];

        for ($slot = count($basePatterns); $slot < self::DAILY_DEPARTURES; $slot++) {
            $source = $basePatterns[$slot % count($basePatterns)];
            $sourceTime = new DateTimeImmutable('2000-01-01 ' . $source['departure_time'], new DateTimeZone('UTC'));
            $departureTime = null;
            foreach ($timeOffsets as $hours) {
                $candidateTime = $sourceTime->modify("+{$hours} hours")->format('H:i:s');
                if (!isset($usedTimes[$candidateTime])) {
                    $departureTime = $candidateTime;
                    $usedTimes[$candidateTime] = true;
                    break;
                }
            }
            if ($departureTime === null) {
                throw new RuntimeException("Unable to create four distinct daily times for route {$routeId}.");
            }

            $number = 7000 + ($routeId * 10) + $slot;
            do {
                $flightNo = sprintf('OA%06d', $number++);
            } while (isset($usedFlightNumbers[$flightNo]));
            if (strlen($flightNo) > 8) {
                throw new RuntimeException("Unable to assign a valid flight number for route {$routeId}.");
            }
            $usedFlightNumbers[$flightNo] = true;

            $generated = $source;
            $generated['flight_no'] = $flightNo;
            $generated['departure_time'] = $departureTime;
            $patterns[] = $generated;
        }

        return $patterns;
    }
}
