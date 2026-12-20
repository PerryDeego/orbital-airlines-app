<?php
/**
 * Seeds the Orbital Airlines database with reference data, demo users,
 * a 15-day flight schedule and generated seat inventory.
 * Run through database/install.php (php database/install.php).
 */
declare(strict_types=1);

function seed_database(PDO $pdo): array
{
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET time_zone = '+00:00'");
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $summary = [];

    /* ---------------------------------------------------------------- Airports */
    $airports = [
        ['JFK', 'John F. Kennedy International Airport', 'New York', 'United States', 'US', 'America/New_York'],
        ['LHR', 'London Heathrow Airport', 'London', 'United Kingdom', 'GB', 'Europe/London'],
        ['CDG', 'Charles de Gaulle Airport', 'Paris', 'France', 'FR', 'Europe/Paris'],
        ['DXB', 'Dubai International Airport', 'Dubai', 'United Arab Emirates', 'AE', 'Asia/Dubai'],
        ['LOS', 'Murtala Muhammed International Airport', 'Lagos', 'Nigeria', 'NG', 'Africa/Lagos'],
        ['JNB', 'O. R. Tambo International Airport', 'Johannesburg', 'South Africa', 'ZA', 'Africa/Johannesburg'],
        ['NRT', 'Narita International Airport', 'Tokyo', 'Japan', 'JP', 'Asia/Tokyo'],
        ['SIN', 'Singapore Changi Airport', 'Singapore', 'Singapore', 'SG', 'Asia/Singapore'],
        ['FRA', 'Frankfurt Airport', 'Frankfurt', 'Germany', 'DE', 'Europe/Berlin'],
        ['IST', 'Istanbul Airport', 'Istanbul', 'Türkiye', 'TR', 'Europe/Istanbul'],
        ['YYZ', 'Toronto Pearson International Airport', 'Toronto', 'Canada', 'CA', 'America/Toronto'],
        ['LAX', 'Los Angeles International Airport', 'Los Angeles', 'United States', 'US', 'America/Los_Angeles'],
        ['MIA', 'Miami International Airport', 'Miami', 'United States', 'US', 'America/New_York'],
        ['KIN', 'Norman Manley International Airport', 'Kingston', 'Jamaica', 'JM', 'America/Jamaica'],
        ['CAI', 'Cairo International Airport', 'Cairo', 'Egypt', 'EG', 'Africa/Cairo'],
        ['AMS', 'Amsterdam Airport Schiphol', 'Amsterdam', 'Netherlands', 'NL', 'Europe/Amsterdam'],
    ];
    $networkExpansion = require __DIR__ . '/demo_network_expansion.php';
    $airports = array_merge($airports, $networkExpansion['airports']);
    $ins = $pdo->prepare('INSERT INTO airports (iata, name, city, country, country_code, timezone) VALUES (?,?,?,?,?,?)');
    $airportIds = [];
    foreach ($airports as $a) {
        $ins->execute($a);
        $airportIds[$a[0]] = (int) $pdo->lastInsertId();
    }
    $summary['airports'] = count($airports);

    /* --------------------------------------------------------------- Aircraft */
    $aircraftSpecs = [
        [
            'code' => 'A20N', 'name' => 'Airbus A320neo', 'manufacturer' => 'Airbus',
            'description' => 'Narrow-body twinjet for short and medium-haul routes.',
            'exit_rows' => '12,13', 'extra_legroom_rows' => '3,12',
            'cabins' => [
                ['business', 'Business', 1, 2, 'AB-CD'],
                ['economy', 'Economy', 3, 16, 'ABC-DEF'],
            ],
        ],
        [
            'code' => 'B789', 'name' => 'Boeing 787-9 Dreamliner', 'manufacturer' => 'Boeing',
            'description' => 'Long-haul wide-body with First, Business, Premium and Economy cabins.',
            'exit_rows' => '14,15', 'extra_legroom_rows' => '8,14',
            'cabins' => [
                ['first', 'First', 1, 1, 'AB'],
                ['business', 'Business', 2, 4, 'AB-CD'],
                ['premium', 'Premium Economy', 5, 7, 'ABC-DEF'],
                ['economy', 'Economy', 8, 20, 'ABC-DEF'],
            ],
        ],
        [
            'code' => 'A359', 'name' => 'Airbus A350-900', 'manufacturer' => 'Airbus',
            'description' => 'Long-haul wide-body with Business, Premium and Economy cabins.',
            'exit_rows' => '15,16', 'extra_legroom_rows' => '9,15',
            'cabins' => [
                ['business', 'Business', 1, 4, 'AB-CD'],
                ['premium', 'Premium Economy', 5, 8, 'ABC-DEF'],
                ['economy', 'Economy', 9, 22, 'ABC-DEF'],
            ],
        ],
    ];
    $aircraftSpecs = array_merge($aircraftSpecs, $networkExpansion['aircraft']);
    $insA = $pdo->prepare('INSERT INTO aircraft (code, name, manufacturer, description, exit_rows, extra_legroom_rows) VALUES (?,?,?,?,?,?)');
    $insC = $pdo->prepare('INSERT INTO aircraft_cabins (aircraft_id, cabin_class, name, start_row, end_row, columns, sort_order) VALUES (?,?,?,?,?,?,?)');
    $aircraft = [];
    foreach ($aircraftSpecs as $spec) {
        $insA->execute([$spec['code'], $spec['name'], $spec['manufacturer'], $spec['description'], $spec['exit_rows'], $spec['extra_legroom_rows']]);
        $id = (int) $pdo->lastInsertId();
        foreach ($spec['cabins'] as $i => $c) {
            $insC->execute([$id, $c[0], $c[1], $c[2], $c[3], $c[4], $i]);
        }
        $aircraft[$spec['code']] = ['id' => $id] + $spec;
    }
    $summary['aircraft'] = count($aircraftSpecs);

    /* --------------------------------------------------------------- IRS / ancillaries / taxes / settings */
    $families = [
        ['LITE', 'Economy Light', 'economy', 'Hand baggage only. Lowest fare, seat selection and checked bags available for a fee.', 1.00, 7, 0, 0, 0, 0, 0, 0, 75, 1],
        ['FLEX', 'Economy Flex', 'economy', 'Checked bag and standard seat selection included. Refundable with a fee, free date changes.', 1.35, 7, 23, 1, 1, 0, 1, 50, 0, 2],
        ['PREM', 'Premium Economy', 'premium', 'Wider seat, two checked bags, priority boarding and free changes.', 1.90, 10, 23, 2, 1, 0, 1, 75, 0, 3],
        ['BUS', 'Business', 'business', 'Lie-flat seat, lounge access, two 32 kg bags, fully flexible and refundable.', 2.80, 8, 32, 2, 1, 1, 1, 100, 0, 4],
        ['FIRST', 'First Class', 'first', 'Private suite, lounge access, three 32 kg bags, chauffeur-style service and full flexibility.', 4.00, 8, 32, 3, 1, 1, 1, 150, 0, 5],
    ];
    $insF = $pdo->prepare('INSERT INTO fare_families (code, name, cabin_class, description, price_multiplier, hand_baggage_kg, checked_baggage_kg, checked_baggage_pieces, seat_selection_included, lounge_included, refundable, refund_fee, change_fee, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach ($families as $f) {
        $insF->execute($f);
    }
    $summary['fare_families'] = count($families);

    $ancillaries = [
        ['BAG23', 'Extra checked bag (23 kg)', 'baggage', 'Add an additional 23 kg checked bag to your booking.', 45.00, 'per bag', 4, 1],
        ['BAG32', 'Heavy checked bag (32 kg)', 'baggage', 'Add a heavy 32 kg checked bag for routes with excess luggage needs.', 70.00, 'per bag', 2, 2],
        ['LOUNGE', 'Airport lounge access', 'lounge', 'Relax before departure with food, drinks and Wi-Fi in the partner lounge.', 55.00, 'per person', 6, 3],
        ['INSURANCE', 'Travel protection plan', 'insurance', 'Trip cancellation, medical and baggage protection for the whole itinerary.', 39.00, 'per person', 9, 4],
        ['PRIORITY', 'Priority boarding & fast track', 'priority', 'Board first and clear security through the fast-track lane.', 18.00, 'per person', 9, 5],
    ];
    $insAn = $pdo->prepare('INSERT INTO ancillaries (code, name, category, description, price, unit_label, max_qty, sort_order) VALUES (?,?,?,?,?,?,?,?)');
    foreach ($ancillaries as $a) {
        $insAn->execute($a);
    }
    $summary['ancillaries'] = count($ancillaries);

    $taxes = [
        ['GOV', 'Government air passenger tax', 'GLOBAL', 'percent', 10.00, 'all', 1],
        ['DOM', 'Domestic excise duty', 'US', 'percent', 7.50, 'domestic', 2],
        ['PSC', 'Passenger service charge', 'GLOBAL', 'fixed', 12.00, 'all', 3],
        ['SEC', 'Security screening fee', 'GLOBAL', 'fixed', 5.60, 'all', 4],
        ['INTL', 'International arrival & customs fee', 'GLOBAL', 'fixed', 18.00, 'international', 5],
    ];
    $insT = $pdo->prepare('INSERT INTO taxes (code, name, jurisdiction, type, amount, applies_to, sort_order) VALUES (?,?,?,?,?,?,?)');
    foreach ($taxes as $t) {
        $insT->execute($t);
    }
    $summary['taxes'] = count($taxes);

    $rates = ['USD' => 1, 'EUR' => 0.92, 'GBP' => 0.79, 'NGN' => 1600, 'JMD' => 156, 'CAD' => 1.36, 'AED' => 3.67, 'JPY' => 150];
    $settings = [
        ['fuel_surcharge_per_segment', '38.00', 'Carrier-imposed fuel surcharge per passenger, per segment (USD)'],
        ['standard_seat_price', '14.00', 'Standard seat selection fee when not included in the fare (USD)'],
        ['extra_legroom_price', '32.00', 'Extra-legroom seat fee (USD)'],
        ['exit_row_price', '24.00', 'Exit-row seat fee (USD)'],
        ['restricted_seat_price', '9.00', 'Restricted seat fee, e.g. last row limited recline (USD)'],
        ['hold_minutes', '15', 'Seat hold / checkout session timeout in minutes (FR-2.2)'],
        ['checkin_open_hours', '48', 'Online check-in opens this many hours before departure (FR-5.1)'],
        ['checkin_close_minutes', '60', 'Online check-in closes this many minutes before departure (FR-5.1)'],
        ['child_fare_factor', '0.75', 'Child (2-11) fare as a fraction of the adult fare'],
        ['infant_fare_factor', '0.10', 'Infant (under 2, on lap) fare as a fraction of the adult fare'],
        ['max_passengers', '9', 'Maximum passengers per booking'],
        ['loyalty_points_per_usd', '5', 'Loyalty points earned per USD spent'],
        ['points_per_usd_redeem', '100', 'Loyalty points required for 1 USD of payment'],
        ['base_currency', 'USD', 'Base currency for all fares'],
        ['exchange_rates', json_encode($rates), 'Display exchange rates relative to USD'],
        ['cancellation_window_full_refund', '24', 'Hours after ticketing in which a full refund applies (US DOT 24-hour rule)'],
    ];
    $insS = $pdo->prepare('INSERT INTO settings (name, value, description) VALUES (?,?,?)');
    foreach ($settings as $s) {
        $insS->execute($s);
    }

    /* ----------------------------------------------------------- Promo codes */
    $promos = [
        ['ORBITAL10', '10% off fares, up to $150', 'percent', 10, 150, 200, -30, 180, 1000, 1],
        ['FLY50', '$50 off bookings over $400', 'fixed', 50, null, 400, -30, 180, 500, 1],
        ['WELCOME25', '25% off premium bookings, up to $250', 'percent', 25, 250, 1000, -30, 180, 100, 1],
        ['EXPIRED10', 'Expired summer promotion (validation demo)', 'percent', 10, 100, 100, -90, -10, 100, 1],
    ];
    $insP = $pdo->prepare('INSERT INTO promo_codes (code, description, discount_type, discount_value, max_discount, min_spend, valid_from, valid_until, usage_limit, is_active) VALUES (?,?,?,?,?,?,?,?,?,?)');
    foreach ($promos as $p) {
        $insP->execute([
            $p[0], $p[1], $p[2], $p[3], $p[4], $p[5],
            $now->modify($p[6] . ' days')->format('Y-m-d H:i:s'),
            $now->modify($p[7] . ' days')->format('Y-m-d H:i:s'),
            $p[8], $p[9],
        ]);
    }
    $summary['promo_codes'] = count($promos);

    /* --------------------------------------------------------------- Users */
    $users = [
        ['Ada', 'Admin', 'admin@orbitalairlines.test', 'Admin@123!', '+1 212 555 0100', '1985-04-12', '1 Orbit Plaza, New York, USA', 'United States', 0, 'member', 'admin', 1, 1],
        ['Rita', 'Revenue', 'revenue@orbitalairlines.test', 'Revenue@123!', '+44 20 7946 0101', '1988-09-03', '10 Skyline Road, London, UK', 'United Kingdom', 0, 'member', 'revenue_manager', 1, 1],
        ['Sam', 'Support', 'support@orbitalairlines.test', 'Support@123!', '+1 305 555 0144', '1990-01-22', '22 Bayfront Ave, Miami, USA', 'United States', 0, 'member', 'support', 1, 1],
        ['Dana', 'Demo', 'demo@orbital.test', 'Demo@1234', '+1 212 555 0199', '1994-06-15', '77 Hudson Street, New York, USA', 'United States', 2500, 'silver', 'passenger', 1, 1],
        ['Liz', 'Brown', 'liz.brown@example.com', 'Passenger@123', '+1 876 555 0110', '1995-02-20', '61 Lakeland Drive, Kingston, Jamaica', 'Jamaica', 300, 'member', 'passenger', 1, 0],
    ];
    $insU = $pdo->prepare('INSERT INTO users (first_name, last_name, email, password_hash, phone, date_of_birth, address, nationality, loyalty_points, loyalty_tier, role, is_active, marketing_consent) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach ($users as $u) {
        $insU->execute([$u[0], $u[1], strtolower($u[2]), password_hash($u[3], PASSWORD_DEFAULT), $u[4], $u[5], $u[6], $u[7], $u[8], $u[9], $u[10], $u[11], $u[12]]);
    }
    $summary['users'] = count($users);

    /* -------------------------------------------------------------- Routes */
    $routePairs = [
        ['JFK', 'LHR', 5570, 425, 1, 480],
        ['JFK', 'CDG', 5840, 450, 1, 460],
        ['LHR', 'DXB', 5500, 420, 1, 420],
        ['LHR', 'LOS', 5080, 390, 1, 440],
        ['LHR', 'JNB', 9070, 660, 1, 620],
        ['JFK', 'LAX', 3980, 375, 0, 180],
        ['CAI', 'DXB', 2410, 210, 1, 260],
        ['NRT', 'SIN', 5310, 420, 1, 390],
        ['YYZ', 'LHR', 5720, 430, 1, 450],
        ['LHR', 'FRA', 660, 95, 1, 120],
        ['FRA', 'JFK', 6200, 500, 1, 470],
        ['MIA', 'KIN', 950, 105, 1, 190],
        ['LHR', 'IST', 2500, 240, 1, 240],
        ['DXB', 'SIN', 5850, 450, 1, 400],
        ['LAX', 'NRT', 8800, 660, 1, 560],
        ['LHR', 'AMS', 370, 75, 1, 110],
    ];
    $routePairs = array_merge($routePairs, $networkExpansion['route_pairs']);
    $insR = $pdo->prepare('INSERT INTO routes (origin_id, destination_id, distance_km, duration_minutes, is_international) VALUES (?,?,?,?,?)');
    $routes = []; // list of ['id','origin','destination','duration','intl','base']
    foreach ($routePairs as $rp) {
        foreach ([[0, 1], [1, 0]] as [$o, $d]) {
            $insR->execute([$airportIds[$rp[$o]], $airportIds[$rp[$d]], $rp[2], $rp[3], $rp[4]]);
            $routes[] = [
                'id' => (int) $pdo->lastInsertId(),
                'origin' => $rp[$o],
                'destination' => $rp[$d],
                'duration' => $rp[3],
                'intl' => $rp[4],
                'base' => $rp[5],
                'distance' => $rp[2],
            ];
        }
    }
    $summary['routes'] = count($routes);

    /* ------------------------------------------- Flights + generated seat map */
    $insFl = $pdo->prepare('INSERT INTO flights (flight_no, route_id, aircraft_id, departure_at, arrival_at, base_fare, status, delay_minutes, gate, terminal) VALUES (?,?,?,?,?,?,?,?,?,?)');

    // Seat templates per aircraft code (generated from aircraft_cabins).
    $templates = [];
    foreach ($aircraft as $code => $ac) {
        $exit = array_filter(array_map('trim', explode(',', $ac['exit_rows'])));
        $extra = array_filter(array_map('trim', explode(',', $ac['extra_legroom_rows'])));
        $lastRow = 0;
        foreach ($ac['cabins'] as $c) {
            $lastRow = max($lastRow, $c[3]);
        }
        $seats = [];
        foreach ($ac['cabins'] as $c) {
            [$cabinClass, , $startRow, $endRow, $columns] = $c;
            $groups = explode('-', $columns);
            $letters = array_merge(...array_map('str_split', $groups));
            for ($row = $startRow; $row <= $endRow; $row++) {
                foreach ($letters as $letter) {
                    if (in_array((string) $row, $exit, true)) {
                        $type = 'exit_row';
                    } elseif (in_array((string) $row, $extra, true)) {
                        $type = 'extra_legroom';
                    } elseif ($row === $lastRow) {
                        $type = 'restricted';
                    } else {
                        $type = 'standard';
                    }
                    $seats[] = [$row . $letter, $cabinClass, $type];
                }
            }
        }
        if ($seats) {
            $templates[$code] = $seats;
        }
    }

    $days = 15;
    $freqs = [0, 1, 2, 3, 4];
    $flightCount = 0;
    $seatRows = [];
    $seatSqlPrefix = 'INSERT INTO flight_seats (flight_id, seat_number, cabin_class, seat_type) VALUES ';
    $pdo->beginTransaction();
    $dirIdx = 0;
    foreach ($routes as $r) {
        $dirIdx++;
        if ($r['distance'] <= 1500) {
            $acCodes = ['E190', 'A20N', 'A223', 'E190', 'B38M'];
        } elseif ($r['distance'] <= 3500) {
            $acCodes = ['A20N', 'A21N', 'B38M', 'A223', 'A20N'];
        } else {
            $acCodes = ['A359', 'B789', 'A339', 'B77W', 'A388'];
        }
        for ($day = 1; $day <= $days; $day++) {
            $date = $now->modify("+{$day} days")->format('Y-m-d');
            foreach ($freqs as $freq) {
                $acCode = $acCodes[$freq];
                $acId = $aircraft[$acCode]['id'];
                $hour = 6 + (($dirIdx * 3 + $freq * 4) % 18);
                $minute = [0, 15, 30, 45][($dirIdx + $freq) % 4];
                $dep = new DateTimeImmutable(sprintf('%s %02d:%02d:00', $date, $hour, $minute), new DateTimeZone('UTC'));
                $arr = $dep->modify('+' . $r['duration'] . ' minutes');
                $dow = (int) $dep->format('N');
                $weekend = in_array($dow, [5, 6, 7], true) ? 1.08 : 1.0;
                $season = 0.90 + ((($day * 7 + $dirIdx * 3 + $freq * 2) % 9) * 0.03);
                $freqFactors = [1.04, 0.97, 1.01, 0.94, 0.91];
                $freqFactor = $freqFactors[$freq];
                $fare = round($r['base'] * $weekend * $season * $freqFactor);
                $fare = max(49, (int) $fare);

                $status = 'scheduled';
                $delay = 0;
                if ($day === 1 && $dirIdx % 7 === 3 && $freq === 0) {
                    $status = 'delayed';
                    $delay = 25 + ($dirIdx % 4) * 10;
                } elseif ($day === 1 && $dirIdx % 11 === 5 && $freq === 1) {
                    $status = 'cancelled';
                } elseif ($day === 1 && $dirIdx % 5 === 1 && $freq === 1 && (int) $now->format('H') >= 6) {
                    $status = 'boarding';
                }
                $gate = chr(65 + (($dirIdx + $freq + $day) % 5)) . (1 + (($dirIdx * 3 + $freq * 5 + $day * 2) % 24));
                $terminal = 'T' . (1 + (($dirIdx + $freq) % 4));
                $flightNo = 'OA' . (100 + ($dirIdx * 5) - 4 + $freq);

                $insFl->execute([
                    $flightNo, $r['id'], $acId,
                    $dep->format('Y-m-d H:i:s'), $arr->format('Y-m-d H:i:s'),
                    $fare, $status, $delay, $gate, $terminal,
                ]);
                $flightId = (int) $pdo->lastInsertId();
                $flightCount++;

                foreach ($templates[$acCode] as $seat) {
                    $seatRows[] = sprintf("(%d,'%s','%s','%s')", $flightId, $seat[0], $seat[1], $seat[2]);
                }
                if (count($seatRows) >= 800) {
                    $pdo->exec($seatSqlPrefix . implode(',', $seatRows));
                    $seatRows = [];
                }
            }
        }
    }
    if ($seatRows) {
        $pdo->exec($seatSqlPrefix . implode(',', $seatRows));
    }
    $pdo->commit();
    $summary['flights'] = $flightCount;
    $summary['seats'] = (int) $pdo->query('SELECT COUNT(*) FROM flight_seats')->fetchColumn();
    $summary['first_departure'] = $pdo->query('SELECT MIN(departure_at) FROM flights')->fetchColumn();
    $summary['last_departure'] = $pdo->query('SELECT MAX(departure_at) FROM flights')->fetchColumn();

    return $summary;
}
