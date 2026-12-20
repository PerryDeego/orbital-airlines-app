<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Flight;

/**
 * Public flight status tracker (FR-5.4). No sign-in required.
 */
final class FlightStatusController extends Controller
{
    public function index(): void
    {
        $q = trim((string) ($_GET['q'] ?? ''));
        $date = trim((string) ($_GET['date'] ?? ''));
        if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = '';
        }
        $searched = isset($_GET['q']) || isset($_GET['date']);
        $flights = Flight::statusLookup($q, $date !== '' ? $date : null, 50);
        $this->view('passenger/flight_status', [
            'title'    => 'Flight status',
            'q'        => $q,
            'date'     => $date,
            'flights'  => $flights,
            'searched' => $searched,
        ]);
    }
}
