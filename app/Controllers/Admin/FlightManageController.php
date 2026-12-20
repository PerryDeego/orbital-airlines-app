<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Audit;
use App\Core\Cache;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Validator;
use App\Models\Aircraft;
use App\Models\Airport;
use App\Models\Flight;
use App\Models\FlightRoute;
use App\Services\NotificationService;

/**
 * Flight, route, schedule and aircraft configuration management (FR-6.1). Admin role only.
 */
final class FlightManageController extends Controller
{
    protected string $layout = 'admin/layouts/main';

    private const PER_PAGE = 20;

    /* =====================================================================
     * Flights & schedule
     * ===================================================================== */

    public function index(): void
    {
        $filters = [
            'q'        => trim((string) ($_GET['q'] ?? '')),
            'route_id' => (int) ($_GET['route_id'] ?? 0),
            'date'     => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['date'] ?? '')) ? (string) $_GET['date'] : '',
            'status'   => in_array($_GET['status'] ?? '', Flight::STATUSES, true) ? (string) $_GET['status'] : '',
            'scope'    => in_array($_GET['scope'] ?? '', ['upcoming', 'all'], true) ? (string) $_GET['scope'] : 'upcoming',
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $where = ['1=1'];
        $params = [];
        if ($filters['q'] !== '') {
            $where[] = '(f.flight_no LIKE ? OR ao.iata LIKE ? OR ad.iata LIKE ? OR ao.city LIKE ? OR ad.city LIKE ?)';
            $like = '%' . $filters['q'] . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }
        if ($filters['route_id'] > 0) {
            $where[] = 'f.route_id = ?';
            $params[] = $filters['route_id'];
        }
        if ($filters['date'] !== '') {
            $where[] = 'f.departure_at >= ? AND f.departure_at < ?';
            $params[] = $filters['date'] . ' 00:00:00';
            $params[] = date('Y-m-d', strtotime($filters['date'] . ' +1 day')) . ' 00:00:00';
        }
        if ($filters['status'] !== '') {
            $where[] = 'f.status = ?';
            $params[] = $filters['status'];
        }
        if ($filters['scope'] === 'upcoming') {
            $where[] = 'f.departure_at >= UTC_TIMESTAMP() - INTERVAL 1 DAY';
        }
        $whereSql = implode(' AND ', $where);
        $base = 'FROM flights f JOIN routes r ON r.id = f.route_id JOIN airports ao ON ao.id = r.origin_id JOIN airports ad ON ad.id = r.destination_id JOIN aircraft ac ON ac.id = f.aircraft_id WHERE ' . $whereSql;
        $total = (int) Database::fetchValue('SELECT COUNT(*) ' . $base, $params);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $pages);
        $offset = ($page - 1) * self::PER_PAGE;
        $flights = Database::fetchAll(
            'SELECT f.*, ao.iata AS origin_iata, ao.city AS origin_city, ad.iata AS destination_iata, ad.city AS destination_city, ac.code AS aircraft_code, ac.name AS aircraft_name, r.duration_minutes,
                    (SELECT COUNT(*) FROM flight_seats s WHERE s.flight_id = f.id AND s.status = "occupied") AS sold,
                    (SELECT COUNT(*) FROM flight_seats s WHERE s.flight_id = f.id AND s.status <> "blocked") AS capacity,
                    (SELECT COUNT(DISTINCT booking_id) FROM booking_segments s WHERE s.flight_id = f.id) AS booking_count
             ' . $base . ' ORDER BY f.departure_at ASC LIMIT ' . self::PER_PAGE . ' OFFSET ' . $offset,
            $params
        );

        $this->view('admin/flights/index', [
            'title'   => 'Flight management',
            'flights' => $flights,
            'routes'  => FlightRoute::all(),
            'filters' => $filters,
            'page'    => $page,
            'pages'   => $pages,
            'total'   => $total,
        ]);
    }

    public function create(): void
    {
        $this->view('admin/flights/create', [
            'title'    => 'Schedule a new flight',
            'routes'   => FlightRoute::active(),
            'aircraft' => Aircraft::all(true),
            'old'      => $_SESSION['flight_old'] ?? [],
            'errors'   => $_SESSION['flight_errors'] ?? [],
            'mode'     => 'create',
        ]);
        unset($_SESSION['flight_old'], $_SESSION['flight_errors']);
    }

    public function store(): void
    {
        $data = $this->collectFlightInput();
        $v = new Validator();
        $errors = $this->validateFlight($data, $v, null);
        if ($errors) {
            $_SESSION['flight_old'] = $_POST;
            $_SESSION['flight_errors'] = $errors;
            flash('error', 'Please correct the highlighted fields.');
            $this->redirect('/admin/flights/create');
        }
        $route = FlightRoute::find((int) $data['route_id']);
        $arrival = gmdate('Y-m-d H:i:s', strtotime($data['departure_at'] . ' UTC') + ((int) $route['duration_minutes']) * 60);
        $insert = [
            'flight_no'    => $data['flight_no'],
            'route_id'     => (int) $data['route_id'],
            'aircraft_id'  => (int) $data['aircraft_id'],
            'departure_at' => $data['departure_at'],
            'arrival_at'   => $arrival,
            'base_fare'    => $data['base_fare'],
            'status'       => $data['status'],
            'delay_minutes' => $data['delay_minutes'],
            'gate'         => $data['gate'] !== '' ? $data['gate'] : null,
            'terminal'     => $data['terminal'] !== '' ? $data['terminal'] : null,
            'is_active'    => $data['is_active'],
        ];
        $id = Flight::createWithSeats($insert);
        $seatCount = (int) Database::fetchValue('SELECT COUNT(*) FROM flight_seats WHERE flight_id = ?', [$id]);
        Audit::log('flight.created', 'flight', $id, null, $insert + ['seats_generated' => $seatCount, 'arrival_at' => $arrival]);
        Cache::flush();
        flash('success', "Flight {$data['flight_no']} scheduled for " . gmdate('d M Y H:i', strtotime($arrival)) . " UTC arrival with {$seatCount} seats generated.");
        $this->redirect('/admin/flights/' . $id . '/edit');
    }

    public function edit(string $id): void
    {
        $flight = Flight::find((int) $id);
        if (!$flight) {
            flash('error', 'Flight not found.');
            $this->redirect('/admin/flights');
        }
        $cabinStats = Database::fetchAll(
            'SELECT cabin_class, COUNT(*) AS total, SUM(status = "available" OR (status = "held" AND hold_expires_at < UTC_TIMESTAMP())) AS available_count,
                    SUM(status = "held" AND (hold_expires_at IS NULL OR hold_expires_at >= UTC_TIMESTAMP())) AS held_count, SUM(status = "occupied") AS occupied_count
             FROM flight_seats WHERE flight_id = ? GROUP BY cabin_class',
            [(int) $id]
        );
        $this->view('admin/flights/edit', [
            'title'      => 'Edit flight ' . $flight['flight_no'],
            'flight'     => $flight,
            'routes'     => FlightRoute::active(),
            'aircraft'   => Aircraft::all(true),
            'cabinStats' => $cabinStats,
            'old'        => $_SESSION['flight_old'] ?? [],
            'errors'     => $_SESSION['flight_errors'] ?? [],
            'mode'       => 'edit',
        ]);
        unset($_SESSION['flight_old'], $_SESSION['flight_errors']);
    }

    public function update(string $id): void
    {
        $flight = Flight::find((int) $id);
        if (!$flight) {
            flash('error', 'Flight not found.');
            $this->redirect('/admin/flights');
        }
        $data = $this->collectFlightInput();
        $v = new Validator();
        $errors = $this->validateFlight($data, $v, (int) $id);
        $aircraftChanged = (int) $data['aircraft_id'] !== (int) $flight['aircraft_id'];
        $hasBookings = (int) Database::fetchValue('SELECT COUNT(*) FROM booking_segments WHERE flight_id = ?', [(int) $id]) > 0
            || (int) Database::fetchValue('SELECT COUNT(*) FROM flight_seats WHERE flight_id = ? AND status IN ("occupied","held")', [(int) $id]) > 0;
        if ($aircraftChanged && $hasBookings) {
            $errors['aircraft_id'] = 'The aircraft cannot be changed because this flight already has seats sold or held.';
        }
        if ($errors) {
            $_SESSION['flight_old'] = $_POST;
            $_SESSION['flight_errors'] = $errors;
            flash('error', 'Please correct the highlighted fields.');
            $this->redirect('/admin/flights/' . (int) $id . '/edit');
        }
        $route = FlightRoute::find((int) $data['route_id']);
        $arrival = gmdate('Y-m-d H:i:s', strtotime($data['departure_at'] . ' UTC') + ((int) $route['duration_minutes']) * 60);
        $update = [
            'flight_no'    => $data['flight_no'],
            'route_id'     => (int) $data['route_id'],
            'aircraft_id'  => (int) $data['aircraft_id'],
            'departure_at' => $data['departure_at'],
            'arrival_at'   => $arrival,
            'base_fare'    => $data['base_fare'],
            'status'       => $data['status'],
            'delay_minutes' => $data['delay_minutes'],
            'gate'         => $data['gate'] !== '' ? $data['gate'] : null,
            'terminal'     => $data['terminal'] !== '' ? $data['terminal'] : null,
            'is_active'    => $data['is_active'],
        ];
        $before = array_intersect_key($flight, $update);
        Database::transaction(function () use ($id, $update, $aircraftChanged, $data) {
            Flight::update((int) $id, $update);
            if ($aircraftChanged) {
                // Safe: no seats held or sold. Regenerate the inventory from the new cabin layout.
                Database::execute('DELETE FROM flight_seats WHERE flight_id = ?', [(int) $id]);
                Flight::insertSeats((int) $id, Aircraft::seatTemplate((int) $data['aircraft_id']));
            }
        });
        Audit::log('flight.updated', 'flight', (int) $id, $before, $update);
        Cache::flush();
        $notificationResult = $this->notifyAffectedPassengers((int) $id, $before, $update);
        flash('success', 'Flight ' . $update['flight_no'] . ' has been updated' . ($aircraftChanged ? ' and its seat map regenerated.' : '.'));
        $this->reportNotificationResult($notificationResult);
        $this->redirect('/admin/flights/' . (int) $id . '/edit');
    }

    public function updateStatus(string $id): void
    {
        $flight = Flight::find((int) $id);
        if (!$flight) {
            flash('error', 'Flight not found.');
            $this->redirect('/admin/flights');
        }
        $status = (string) $this->input('status', 'scheduled');
        if (!in_array($status, Flight::STATUSES, true)) {
            flash('error', 'Unknown flight status.');
            $this->redirect('/admin/flights');
        }
        $delay = max(0, min(1440, (int) $this->input('delay_minutes', 0)));
        $data = ['status' => $status, 'delay_minutes' => $delay];
        Database::update('flights', $data, 'id = ?', [(int) $id]);
        Audit::log('flight.status_updated', 'flight', (int) $id, ['status' => $flight['status'], 'delay_minutes' => $flight['delay_minutes']], $data);
        Cache::flush();
        $notificationResult = $this->notifyAffectedPassengers(
            (int) $id,
            ['status' => $flight['status'], 'delay_minutes' => (int) $flight['delay_minutes']],
            $data
        );
        flash('success', "Flight {$flight['flight_no']} is now marked as " . title_case($status) . ($status === 'cancelled' ? '. Existing bookings keep their records and can be refunded or rebooked.' : '.'));
        $this->reportNotificationResult($notificationResult);
        $back = $_SERVER['HTTP_REFERER'] ?? url('/admin/flights');
        header('Location: ' . $back);
        exit;
    }

    /**
     * Notify each affected booking once for this specific flight update.
     *
     * @return array{sent:int, failed:int}
     */
    private function notifyAffectedPassengers(int $flightId, array $before, array $after): array
    {
        $fields = ['status', 'delay_minutes', 'departure_at', 'gate', 'terminal'];
        $changes = [];
        foreach ($fields as $field) {
            if (!array_key_exists($field, $after)) {
                continue;
            }
            $oldValue = $before[$field] ?? null;
            $newValue = $after[$field];
            if ((string) $oldValue !== (string) $newValue) {
                $changes[$field] = ['from' => $oldValue, 'to' => $newValue];
            }
        }
        if (!$changes) {
            return ['sent' => 0, 'failed' => 0];
        }

        $flight = Flight::find($flightId);
        if (!$flight) {
            throw new \RuntimeException('Updated flight could not be loaded for passenger notifications.');
        }
        $eventKey = hash('sha256', json_encode($changes, JSON_THROW_ON_ERROR));
        $bookings = Database::fetchAll(
            'SELECT DISTINCT b.* FROM bookings b
             JOIN booking_segments s ON s.booking_id = b.id
             WHERE s.flight_id = ? AND b.status IN ("confirmed","checked_in")
               AND b.contact_email <> "" AND ? > UTC_TIMESTAMP()',
            [$flightId, $flight['departure_at']]
        );

        $summaryParts = [];
        if (isset($changes['status'])) {
            $summaryParts[] = 'Status: ' . title_case((string) $flight['status']);
        }
        if (isset($changes['delay_minutes'])) {
            $summaryParts[] = (int) $flight['delay_minutes'] > 0
                ? 'Delay: ' . (int) $flight['delay_minutes'] . ' minutes'
                : 'Delay removed';
        }
        if (isset($changes['departure_at'])) {
            $summaryParts[] = 'Departure time updated';
        }
        if (isset($changes['terminal'])) {
            $summaryParts[] = 'Terminal updated';
        }
        if (isset($changes['gate'])) {
            $summaryParts[] = 'Gate updated';
        }
        $summary = implode('. ', $summaryParts) . '.';
        $sent = 0;
        $failed = 0;

        foreach ($bookings as $booking) {
            $alreadySent = Database::fetchValue(
                'SELECT id FROM flight_disruption_notifications WHERE flight_id = ? AND booking_id = ? AND event_key = ?',
                [$flightId, (int) $booking['id'], $eventKey]
            );
            if ($alreadySent !== null) {
                continue;
            }

            try {
                if (!NotificationService::sendFlightDisruption($booking, $flight, $summary)) {
                    throw new \RuntimeException('The mail transport did not confirm delivery.');
                }
                Database::insert('flight_disruption_notifications', [
                    'flight_id' => $flightId,
                    'booking_id' => (int) $booking['id'],
                    'event_key' => $eventKey,
                ]);
                $sent++;
            } catch (\Throwable $error) {
                $failed++;
                $log = sprintf(
                    "[%s] Flight disruption notice failed for flight %d, booking %s: %s\n",
                    date('c'),
                    $flightId,
                    (string) $booking['pnr'],
                    $error->getMessage()
                );
                file_put_contents(config('paths.logs') . '/mail.log', $log, FILE_APPEND);
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    private function reportNotificationResult(array $result): void
    {
        if ($result['failed'] > 0) {
            flash('warning', $result['failed'] . ' passenger disruption email(s) could not be sent. Check the mail log.');
        } elseif ($result['sent'] > 0) {
            flash('info', $result['sent'] . ' affected booking(s) were notified by email.');
        }
    }

    public function destroy(string $id): void
    {
        $flight = Flight::find((int) $id);
        if (!$flight) {
            flash('error', 'Flight not found.');
            $this->redirect('/admin/flights');
        }
        $bookings = (int) Database::fetchValue('SELECT COUNT(*) FROM booking_segments WHERE flight_id = ?', [(int) $id]);
        if ($bookings > 0) {
            flash('error', "Flight {$flight['flight_no']} has {$bookings} booking(s) and cannot be deleted. Mark it cancelled or inactive instead.");
            $this->redirect('/admin/flights/' . (int) $id . '/edit');
        }
        Database::execute('DELETE FROM flights WHERE id = ?', [(int) $id]);
        Audit::log('flight.deleted', 'flight', (int) $id, $flight, null);
        Cache::flush();
        flash('success', "Flight {$flight['flight_no']} ({$flight['origin_iata']} → {$flight['destination_iata']}, " . gmdate('d M Y H:i', strtotime($flight['departure_at'])) . ' UTC) was removed from the schedule.');
        $this->redirect('/admin/flights');
    }

    private function collectFlightInput(): array
    {
        $rawDep = trim((string) $this->input('departure_at', ''));
        $dep = str_replace('T', ' ', $rawDep);
        if (strlen($dep) === 16) {
            $dep .= ':00';
        }
        return [
            'flight_no'    => strtoupper(trim((string) $this->input('flight_no', ''))),
            'route_id'     => (int) $this->input('route_id', 0),
            'aircraft_id'  => (int) $this->input('aircraft_id', 0),
            'departure_at' => $dep,
            'base_fare'    => round((float) $this->input('base_fare', 0), 2),
            'status'       => (string) $this->input('status', 'scheduled'),
            'delay_minutes' => max(0, (int) $this->input('delay_minutes', 0)),
            'gate'         => strtoupper(trim((string) $this->input('gate', ''))),
            'terminal'     => strtoupper(trim((string) $this->input('terminal', ''))),
            'is_active'    => $this->input('is_active') ? 1 : 0,
        ];
    }

    /** @return array<string,string> */
    private function validateFlight(array $data, Validator $v, ?int $ignoreId): array
    {
        if (!preg_match('/^[A-Z0-9]{2,8}$/', $data['flight_no'])) {
            $v->add('flight_no', 'Flight number must be 2-8 uppercase letters/digits (e.g. OA250).');
        }
        $route = $data['route_id'] > 0 ? Database::fetch('SELECT * FROM routes WHERE id = ?', [$data['route_id']]) : null;
        if (!$route) {
            $v->add('route_id', 'Choose a valid route.');
        } elseif (!(int) $route['is_active']) {
            $v->add('route_id', 'That route is inactive. Activate it or choose another route.');
        }
        $aircraft = $data['aircraft_id'] > 0 ? Aircraft::find($data['aircraft_id']) : null;
        if (!$aircraft || !(int) $aircraft['is_active']) {
            $v->add('aircraft_id', 'Choose an active aircraft.');
        }
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $data['departure_at'], new \DateTimeZone('UTC'));
        if (!$dt || $dt->format('Y-m-d H:i:s') !== $data['departure_at']) {
            $v->add('departure_at', 'Enter a valid departure date and time (UTC).');
        } elseif ($ignoreId === null && $dt->getTimestamp() <= time()) {
            $v->add('departure_at', 'The departure must be in the future (times are UTC).');
        }
        if ($data['base_fare'] < 20 || $data['base_fare'] > 20000) {
            $v->add('base_fare', 'Base fare must be between $20 and $20,000.');
        }
        if (!in_array($data['status'], Flight::STATUSES, true)) {
            $v->add('status', 'Choose a valid status.');
        }
        if ($data['gate'] !== '' && !preg_match('/^[A-Z0-9]{1,10}$/', $data['gate'])) {
            $v->add('gate', 'Gate must be 1-10 letters or digits.');
        }
        if ($data['terminal'] !== '' && !preg_match('/^[A-Z0-9]{1,10}$/', $data['terminal'])) {
            $v->add('terminal', 'Terminal must be 1-10 letters or digits.');
        }
        if (!$v->fails() && $data['departure_at'] !== '') {
            $clash = Database::fetch(
                'SELECT id FROM flights WHERE flight_no = ? AND departure_at = ? AND id <> ?',
                [$data['flight_no'], $data['departure_at'], $ignoreId ?? 0]
            );
            if ($clash) {
                $v->add('flight_no', 'This flight number already exists at that departure time.');
            }
        }
        return $v->errors();
    }

    /* =====================================================================
     * Routes
     * ===================================================================== */

    public function routes(): void
    {
        $this->view('admin/routes/index', [
            'title'    => 'Route network',
            'routes'   => FlightRoute::all(),
            'airports' => Airport::all(),
            'old'      => $_SESSION['route_old'] ?? [],
            'errors'   => $_SESSION['route_errors'] ?? [],
        ]);
        unset($_SESSION['route_old'], $_SESSION['route_errors']);
    }

    public function storeRoute(): void
    {
        $data = $this->collectRouteInput();
        $errors = $this->validateRoute($data, null);
        if ($errors) {
            $_SESSION['route_old'] = $_POST;
            $_SESSION['route_errors'] = $errors;
            flash('error', 'Please correct the highlighted route fields.');
            $this->redirect('/admin/routes');
        }
        $id = FlightRoute::create($data);
        Audit::log('route.created', 'route', $id, null, $data);
        Cache::flush();
        flash('success', 'Route added to the network. Schedule flights on it from Flight Management.');
        $this->redirect('/admin/routes');
    }

    public function updateRoute(string $id): void
    {
        $route = FlightRoute::find((int) $id);
        if (!$route) {
            flash('error', 'Route not found.');
            $this->redirect('/admin/routes');
        }
        $data = $this->collectRouteInput();
        $errors = $this->validateRoute($data, (int) $id);
        if ($errors) {
            flash('error', reset($errors) ?: 'Please check the route fields.');
            $this->redirect('/admin/routes');
        }
        unset($data['created_at']);
        $before = array_intersect_key($route, $data);
        FlightRoute::update((int) $id, $data);
        Audit::log('route.updated', 'route', (int) $id, $before, $data);
        Cache::flush();
        flash('success', "Route {$route['origin_iata']} → {$route['destination_iata']} updated.");
        $this->redirect('/admin/routes');
    }

    public function toggleRoute(string $id): void
    {
        $route = FlightRoute::find((int) $id);
        if (!$route) {
            flash('error', 'Route not found.');
            $this->redirect('/admin/routes');
        }
        FlightRoute::toggle((int) $id);
        Audit::log('route.toggled', 'route', (int) $id, ['is_active' => (int) $route['is_active']], ['is_active' => 1 - (int) $route['is_active']]);
        Cache::flush();
        flash('success', "Route {$route['origin_iata']} → {$route['destination_iata']} is now " . ((int) $route['is_active'] ? 'inactive' : 'active') . '.');
        $this->redirect('/admin/routes');
    }

    public function destroyRoute(string $id): void
    {
        $route = FlightRoute::find((int) $id);
        if (!$route) {
            flash('error', 'Route not found.');
            $this->redirect('/admin/routes');
        }
        $flights = (int) Database::fetchValue('SELECT COUNT(*) FROM flights WHERE route_id = ?', [(int) $id]);
        if ($flights > 0) {
            flash('error', "This route has {$flights} scheduled flight(s) and cannot be deleted. Deactivate it instead.");
            $this->redirect('/admin/routes');
        }
        Database::execute('DELETE FROM routes WHERE id = ?', [(int) $id]);
        Audit::log('route.deleted', 'route', (int) $id, $route, null);
        Cache::flush();
        flash('success', "Route {$route['origin_iata']} → {$route['destination_iata']} deleted.");
        $this->redirect('/admin/routes');
    }

    private function collectRouteInput(): array
    {
        return [
            'origin_id'       => (int) $this->input('origin_id', 0),
            'destination_id'  => (int) $this->input('destination_id', 0),
            'distance_km'     => max(0, (int) $this->input('distance_km', 0)),
            'duration_minutes' => max(15, min(1400, (int) $this->input('duration_minutes', 0))),
            'is_international' => $this->input('is_international') ? 1 : 0,
            'is_active'       => $this->input('is_active') ? 1 : 0,
        ];
    }

    /** @return array<string,string> */
    private function validateRoute(array $data, ?int $ignoreId): array
    {
        $errors = [];
        if ($data['origin_id'] <= 0 || !Airport::find($data['origin_id'])) {
            $errors['origin_id'] = 'Choose a valid origin airport.';
        }
        if ($data['destination_id'] <= 0 || !Airport::find($data['destination_id'])) {
            $errors['destination_id'] = 'Choose a valid destination airport.';
        }
        if (!$errors && $data['origin_id'] === $data['destination_id']) {
            $errors['destination_id'] = 'Origin and destination must be different airports.';
        }
        if (!$errors) {
            $existing = FlightRoute::findPair($data['origin_id'], $data['destination_id']);
            if ($existing && (int) $existing['id'] !== $ignoreId) {
                $errors['destination_id'] = 'A route between these airports already exists.';
            }
        }
        if ($data['distance_km'] <= 0) {
            $errors['distance_km'] = 'Distance must be greater than zero.';
        }
        if ($data['duration_minutes'] < 15) {
            $errors['duration_minutes'] = 'Duration must be at least 15 minutes.';
        }
        return $errors;
    }

    /* =====================================================================
     * Aircraft
     * ===================================================================== */

    public function aircraft(): void
    {
        $list = [];
        foreach (Aircraft::all() as $ac) {
            $ac['cabins'] = Aircraft::cabins((int) $ac['id']);
            $ac['seat_counts'] = Aircraft::seatCountsByCabin((int) $ac['id']);
            $list[] = $ac;
        }
        $this->view('admin/aircraft/index', [
            'title'    => 'Aircraft configuration',
            'aircraft' => $list,
            'old'      => $_SESSION['aircraft_old'] ?? [],
            'errors'   => $_SESSION['aircraft_errors'] ?? [],
        ]);
        unset($_SESSION['aircraft_old'], $_SESSION['aircraft_errors']);
    }

    public function storeAircraft(): void
    {
        $data = $this->collectAircraftInput();
        $errors = $this->validateAircraft($data, null);
        if ($errors) {
            $_SESSION['aircraft_old'] = $_POST;
            $_SESSION['aircraft_errors'] = $errors;
            flash('error', 'Please correct the highlighted aircraft details.');
            $this->redirect('/admin/aircraft');
        }
        $cabinCount = count($data['cabins']);
        $id = Database::transaction(function () use ($data) {
            $cabins = $data['cabins'];
            unset($data['cabins']);
            $id = Database::insert('aircraft', $data);
            foreach ($cabins as $i => $c) {
                $c['aircraft_id'] = $id;
                $c['sort_order'] = $i;
                Database::insert('aircraft_cabins', $c);
            }
            return $id;
        });
        Audit::log('aircraft.created', 'aircraft', $id, null, ['code' => $data['code'], 'name' => $data['name'], 'cabins' => $cabinCount] + $data);
        flash('success', "Aircraft {$data['code']} added with {$cabinCount} cabin section(s).");
        $this->redirect('/admin/aircraft');
    }

    public function updateAircraft(string $id): void
    {
        $aircraft = Aircraft::find((int) $id);
        if (!$aircraft) {
            flash('error', 'Aircraft not found.');
            $this->redirect('/admin/aircraft');
        }
        $data = $this->collectAircraftInput();
        $errors = [];
        if (!preg_match('/^[A-Z0-9]{2,10}$/', $data['code'])) {
            $errors['code'] = 'Aircraft code must be 2-10 uppercase letters or digits.';
        }
        if (trim($data['name']) === '') {
            $errors['name'] = 'Aircraft name is required.';
        }
        if (!$errors) {
            $clash = Database::fetch('SELECT id FROM aircraft WHERE code = ? AND id <> ?', [$data['code'], (int) $id]);
            if ($clash) {
                $errors['code'] = 'Another aircraft already uses this code.';
            }
        }
        if ($errors) {
            flash('error', reset($errors));
            $this->redirect('/admin/aircraft');
        }
        $update = ['code' => $data['code'], 'name' => $data['name'], 'manufacturer' => $data['manufacturer'], 'description' => $data['description'], 'exit_rows' => $data['exit_rows'], 'extra_legroom_rows' => $data['extra_legroom_rows'], 'is_active' => $data['is_active']];
        // Cabin layout can only be edited while no flight uses this aircraft.
        $inUse = (int) Database::fetchValue('SELECT COUNT(*) FROM flights WHERE aircraft_id = ?', [(int) $id]);
        if ($inUse === 0 && !empty($data['cabins'])) {
            $cabErrors = $this->validateCabins($data['cabins']);
            if ($cabErrors) {
                flash('error', reset($cabErrors));
                $this->redirect('/admin/aircraft');
            }
            Database::transaction(function () use ($id, $update, $data) {
                Database::update('aircraft', $update, 'id = ?', [(int) $id]);
                Database::execute('DELETE FROM aircraft_cabins WHERE aircraft_id = ?', [(int) $id]);
                foreach ($data['cabins'] as $i => $c) {
                    $c['aircraft_id'] = (int) $id;
                    $c['sort_order'] = $i;
                    Database::insert('aircraft_cabins', $c);
                }
            });
        } else {
            Database::update('aircraft', $update, 'id = ?', [(int) $id]);
        }
        Audit::log('aircraft.updated', 'aircraft', (int) $id, array_intersect_key($aircraft, $update), $update);
        flash('success', "Aircraft {$data['code']} updated.");
        $this->redirect('/admin/aircraft');
    }

    public function toggleAircraft(string $id): void
    {
        $aircraft = Aircraft::find((int) $id);
        if (!$aircraft) {
            flash('error', 'Aircraft not found.');
            $this->redirect('/admin/aircraft');
        }
        Database::execute('UPDATE aircraft SET is_active = 1 - is_active WHERE id = ?', [(int) $id]);
        Audit::log('aircraft.toggled', 'aircraft', (int) $id, ['is_active' => (int) $aircraft['is_active']], ['is_active' => 1 - (int) $aircraft['is_active']]);
        flash('success', "Aircraft {$aircraft['code']} is now " . ((int) $aircraft['is_active'] ? 'inactive' : 'active') . '.');
        $this->redirect('/admin/aircraft');
    }

    private function collectAircraftInput(): array
    {
        $cabins = [];
        foreach ((array) ($_POST['cabins'] ?? []) as $c) {
            if (!is_array($c)) {
                continue;
            }
            $cabins[] = [
                'cabin_class' => in_array($c['cabin_class'] ?? '', ['economy', 'premium', 'business', 'first'], true) ? $c['cabin_class'] : 'economy',
                'name'        => trim((string) ($c['name'] ?? '')),
                'start_row'   => (int) ($c['start_row'] ?? 0),
                'end_row'     => (int) ($c['end_row'] ?? 0),
                'columns'     => strtoupper(preg_replace('/[^A-Za-z\-]/', '', (string) ($c['columns'] ?? '')) ?? ''),
            ];
        }
        return [
            'code'         => strtoupper(trim((string) $this->input('code', ''))),
            'name'         => trim((string) $this->input('name', '')),
            'manufacturer' => trim((string) $this->input('manufacturer', '')),
            'description'  => trim((string) $this->input('description', '')),
            'exit_rows'    => trim(preg_replace('/\s+/', '', (string) $this->input('exit_rows', '')) ?? ''),
            'extra_legroom_rows' => trim(preg_replace('/\s+/', '', (string) $this->input('extra_legroom_rows', '')) ?? ''),
            'is_active'    => $this->input('is_active') ? 1 : 0,
            'cabins'       => $cabins,
        ];
    }

    private function validateAircraft(array $data, ?int $ignoreId): array
    {
        $errors = [];
        if (!preg_match('/^[A-Z0-9]{2,10}$/', $data['code'])) {
            $errors['code'] = 'Aircraft code must be 2-10 uppercase letters or digits (e.g. A20N).';
        } elseif (Database::fetch('SELECT id FROM aircraft WHERE code = ?', [$data['code']])) {
            $errors['code'] = 'An aircraft with this code already exists.';
        }
        if (trim($data['name']) === '') {
            $errors['name'] = 'Aircraft name is required.';
        }
        foreach (['exit_rows' => 'Exit rows', 'extra_legroom_rows' => 'Extra-legroom rows'] as $field => $label) {
            if ($data[$field] !== '' && !preg_match('/^\d+(,\d+)*$/', $data[$field])) {
                $errors[$field] = "{$label} must be comma-separated row numbers (e.g. 12,13).";
            }
        }
        if (!$data['cabins']) {
            $errors['cabins'] = 'Add at least one cabin section.';
        } elseif (!$errors) {
            $errors += $this->validateCabins($data['cabins']);
        }
        return $errors;
    }

    private function validateCabins(array $cabins): array
    {
        $errors = [];
        $lastEnd = 0;
        foreach ($cabins as $i => $c) {
            $n = $i + 1;
            if ($c['name'] === '') {
                $errors["cabin{$n}"] = "Cabin {$n}: name is required.";
            }
            if ($c['start_row'] < 1 || $c['end_row'] < $c['start_row']) {
                $errors["cabin{$n}"] = "Cabin {$n}: row range is invalid.";
            }
            if ($c['start_row'] <= $lastEnd) {
                $errors["cabin{$n}"] = "Cabin {$n}: rows must not overlap earlier cabins.";
            }
            $lastEnd = max($lastEnd, $c['end_row']);
            if (!preg_match('/^[A-Z]{1,4}(-[A-Z]{1,4}){0,2}$/', $c['columns'])) {
                $errors["cabin{$n}"] = "Cabin {$n}: columns must look like ABC-DEF or AB-CD.";
            }
        }
        return $errors;
    }
}
