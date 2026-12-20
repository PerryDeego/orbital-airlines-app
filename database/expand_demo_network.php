<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this catalog expansion from the command line.\n");
}

$config = require dirname(__DIR__) . '/config/config.php';
$db = $config['db'];
$expansion = require __DIR__ . '/demo_network_expansion.php';

try {
    $pdo = new PDO(
        "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset={$db['charset']}",
        $db['user'],
        $db['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $pdo->exec("SET time_zone = '+00:00'");
    $pdo->beginTransaction();

    $counts = ['airports' => 0, 'aircraft' => 0, 'routes' => 0, 'flights' => 0, 'seats' => 0];
    $insertAirport = $pdo->prepare(
        'INSERT INTO airports (iata, name, city, country, country_code, timezone) VALUES (?,?,?,?,?,?)'
    );
    $findAirport = $pdo->prepare('SELECT id FROM airports WHERE iata = ?');
    foreach ($expansion['airports'] as $airport) {
        $findAirport->execute([$airport[0]]);
        if (!$findAirport->fetchColumn()) {
            $insertAirport->execute($airport);
            $counts['airports']++;
        }
    }

    $insertAircraft = $pdo->prepare(
        'INSERT INTO aircraft (code, name, manufacturer, description, exit_rows, extra_legroom_rows) VALUES (?,?,?,?,?,?)'
    );
    $findAircraft = $pdo->prepare('SELECT id FROM aircraft WHERE code = ?');
    $insertCabin = $pdo->prepare(
        'INSERT INTO aircraft_cabins (aircraft_id, cabin_class, name, start_row, end_row, columns, sort_order) VALUES (?,?,?,?,?,?,?)'
    );
    foreach ($expansion['aircraft'] as $spec) {
        $findAircraft->execute([$spec['code']]);
        $aircraftId = (int) $findAircraft->fetchColumn();
        if ($aircraftId === 0) {
            $insertAircraft->execute([
                $spec['code'],
                $spec['name'],
                $spec['manufacturer'],
                $spec['description'],
                $spec['exit_rows'],
                $spec['extra_legroom_rows'],
            ]);
            $aircraftId = (int) $pdo->lastInsertId();
            $counts['aircraft']++;
        }

        $cabinCount = $pdo->prepare('SELECT COUNT(*) FROM aircraft_cabins WHERE aircraft_id = ?');
        $cabinCount->execute([$aircraftId]);
        if ((int) $cabinCount->fetchColumn() === 0) {
            foreach ($spec['cabins'] as $sortOrder => $cabin) {
                $insertCabin->execute([$aircraftId, ...$cabin, $sortOrder]);
            }
        }
    }

    $airportIds = [];
    foreach ($pdo->query('SELECT id, iata FROM airports')->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $airportIds[$row['iata']] = (int) $row['id'];
    }
    $aircraftIds = [];
    foreach ($pdo->query('SELECT id, code FROM aircraft')->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $aircraftIds[$row['code']] = (int) $row['id'];
    }

    $findRoute = $pdo->prepare('SELECT id FROM routes WHERE origin_id = ? AND destination_id = ?');
    $insertRoute = $pdo->prepare(
        'INSERT INTO routes (origin_id, destination_id, distance_km, duration_minutes, is_international) VALUES (?,?,?,?,?)'
    );
    $routeRecords = [];
    foreach ($expansion['route_pairs'] as $pair) {
        foreach ([[0, 1], [1, 0]] as [$originIndex, $destinationIndex]) {
            $origin = $pair[$originIndex];
            $destination = $pair[$destinationIndex];
            $originId = $airportIds[$origin] ?? null;
            $destinationId = $airportIds[$destination] ?? null;
            if ($originId === null || $destinationId === null) {
                throw new RuntimeException("Missing airport record for {$origin}-{$destination}.");
            }

            $findRoute->execute([$originId, $destinationId]);
            $routeId = (int) $findRoute->fetchColumn();
            if ($routeId === 0) {
                $insertRoute->execute([$originId, $destinationId, $pair[2], $pair[3], $pair[4]]);
                $routeId = (int) $pdo->lastInsertId();
                $counts['routes']++;
            }
            $routeRecords[] = [
                'id' => $routeId,
                'origin' => $origin,
                'destination' => $destination,
                'distance' => $pair[2],
                'duration' => $pair[3],
                'base_fare' => $pair[5],
            ];
        }
    }

    $findPatterns = $pdo->prepare(
        'SELECT COUNT(*) FROM flights WHERE route_id = ? AND is_active = 1 AND status <> "cancelled"'
    );
    $insertFlight = $pdo->prepare(
        'INSERT INTO flights (flight_no, route_id, aircraft_id, departure_at, arrival_at, base_fare, status, delay_minutes, gate, terminal)
         VALUES (?,?,?,?,?,?,?,?,?,?)'
    );
    $aircraftData = [];
    foreach ($expansion['aircraft'] as $spec) {
        $aircraftData[$spec['code']] = $spec;
    }
    $insertSeat = $pdo->prepare(
        'INSERT INTO flight_seats (flight_id, seat_number, cabin_class, seat_type) VALUES (?,?,?,?)'
    );
    $departureHours = [6, 11, 16, 21];
    $nextDay = new DateTimeImmutable('tomorrow', new DateTimeZone('UTC'));

    foreach ($routeRecords as $route) {
        $findPatterns->execute([$route['id']]);
        if ((int) $findPatterns->fetchColumn() > 0) {
            continue;
        }

        if ($route['distance'] <= 1500) {
            $aircraftCodes = ['E190', 'A20N', 'E190', 'A20N'];
        } elseif ($route['distance'] <= 3500) {
            $aircraftCodes = ['A20N', 'A21N', 'A20N', 'A21N'];
        } else {
            $aircraftCodes = ['A359', 'B789', 'A359', 'B789'];
        }

        for ($slot = 0; $slot < 4; $slot++) {
            $aircraftCode = $aircraftCodes[$slot];
            $aircraftId = $aircraftIds[$aircraftCode] ?? null;
            if ($aircraftId === null) {
                throw new RuntimeException("Aircraft {$aircraftCode} is missing.");
            }
            $departure = $nextDay->setTime($departureHours[$slot], 0);
            $arrival = $departure->modify('+' . $route['duration'] . ' minutes');
            $flightNo = sprintf('OA%06d', 800000 + ($route['id'] * 4) + $slot);
            $gate = chr(65 + (($route['id'] + $slot) % 5)) . (1 + (($route['id'] * 3 + $slot) % 24));
            $terminal = 'T' . (1 + (($route['id'] + $slot) % 4));

            $insertFlight->execute([
                $flightNo,
                $route['id'],
                $aircraftId,
                $departure->format('Y-m-d H:i:s'),
                $arrival->format('Y-m-d H:i:s'),
                $route['base_fare'],
                'scheduled',
                0,
                $gate,
                $terminal,
            ]);
            $flightId = (int) $pdo->lastInsertId();
            $counts['flights']++;

            $spec = $aircraftData[$aircraftCode] ?? null;
            if ($spec === null) {
                $aircraftRow = $pdo->prepare('SELECT exit_rows, extra_legroom_rows FROM aircraft WHERE id = ?');
                $aircraftRow->execute([$aircraftId]);
                $rows = $aircraftRow->fetch(PDO::FETCH_ASSOC);
                $cabins = $pdo->prepare(
                    'SELECT cabin_class, start_row, end_row, columns FROM aircraft_cabins WHERE aircraft_id = ? ORDER BY sort_order, start_row'
                );
                $cabins->execute([$aircraftId]);
                $spec = [
                    'exit_rows' => $rows['exit_rows'],
                    'extra_legroom_rows' => $rows['extra_legroom_rows'],
                    'cabins' => $cabins->fetchAll(PDO::FETCH_ASSOC),
                ];
            }
            $seats = build_seat_template($spec);
            if (!$seats) {
                throw new RuntimeException("Aircraft {$aircraftCode} has no configured seat inventory.");
            }
            foreach ($seats as $seat) {
                $insertSeat->execute([$flightId, $seat[0], $seat[1], $seat[2]]);
                $counts['seats']++;
            }
        }
    }

    $nextFleetDay = $nextDay->modify('+1 day');
    foreach ($expansion['aircraft'] as $index => $spec) {
        if (empty($spec['demo_route'])) {
            continue;
        }
        [$origin, $destination] = $spec['demo_route'];
        $route = null;
        foreach ($routeRecords as $candidate) {
            if ($candidate['origin'] === $origin && $candidate['destination'] === $destination) {
                $route = $candidate;
                break;
            }
        }
        if ($route === null) {
            throw new RuntimeException("No demo route is configured for aircraft {$spec['code']}.");
        }

        $aircraftId = $aircraftIds[$spec['code']] ?? null;
        if ($aircraftId === null) {
            throw new RuntimeException("Aircraft {$spec['code']} is missing.");
        }
        $existingFlight = $pdo->prepare(
            'SELECT COUNT(*) FROM flights
             WHERE aircraft_id = ? AND route_id = ? AND departure_at > UTC_TIMESTAMP() AND is_active = 1'
        );
        $existingFlight->execute([$aircraftId, $route['id']]);
        if ((int) $existingFlight->fetchColumn() > 0) {
            continue;
        }

        $departure = $nextFleetDay->setTime(8 + ($index % 5) * 2, 0);
        $arrival = $departure->modify('+' . $route['duration'] . ' minutes');
        $flightNo = sprintf('OA9%05d', $index + 1);
        $insertFlight->execute([
            $flightNo,
            $route['id'],
            $aircraftId,
            $departure->format('Y-m-d H:i:s'),
            $arrival->format('Y-m-d H:i:s'),
            $route['base_fare'],
            'scheduled',
            0,
            'G' . ($index + 1),
            'T' . (1 + ($index % 4)),
        ]);
        $flightId = (int) $pdo->lastInsertId();
        $counts['flights']++;

        $seats = build_seat_template($spec);
        if (!$seats) {
            throw new RuntimeException("Aircraft {$spec['code']} has no configured seat inventory.");
        }
        foreach ($seats as $seat) {
            $insertSeat->execute([$flightId, $seat[0], $seat[1], $seat[2]]);
            $counts['seats']++;
        }
    }

    $pdo->commit();
    foreach ($counts as $name => $count) {
        printf("%-10s %d added\n", $name, $count);
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Catalog expansion failed: {$e->getMessage()}\n");
    exit(1);
}

/**
 * @param array{exit_rows:string,extra_legroom_rows:string,cabins:array} $aircraft
 * @return array<int, array{0:string,1:string,2:string}>
 */
function build_seat_template(array $aircraft): array
{
    $exitRows = array_fill_keys(array_map('intval', explode(',', $aircraft['exit_rows'])), true);
    $extraRows = array_fill_keys(array_map('intval', explode(',', $aircraft['extra_legroom_rows'])), true);
    $lastRow = 0;
    foreach ($aircraft['cabins'] as $cabin) {
        $endRow = $cabin['end_row'] ?? $cabin[3];
        $lastRow = max($lastRow, (int) $endRow);
    }

    $seats = [];
    foreach ($aircraft['cabins'] as $cabin) {
        $cabinClass = $cabin['cabin_class'] ?? $cabin[0];
        $startRow = $cabin['start_row'] ?? $cabin[2];
        $endRow = $cabin['end_row'] ?? $cabin[3];
        $columns = $cabin['columns'] ?? $cabin[4];
        $letters = str_split(str_replace('-', '', $columns));
        for ($row = (int) $startRow; $row <= (int) $endRow; $row++) {
            foreach ($letters as $letter) {
                $type = isset($exitRows[$row]) ? 'exit_row'
                    : (isset($extraRows[$row]) ? 'extra_legroom'
                    : ($row === $lastRow ? 'restricted' : 'standard'));
                $seats[] = [$row . $letter, $cabinClass, $type];
            }
        }
    }
    return $seats;
}
