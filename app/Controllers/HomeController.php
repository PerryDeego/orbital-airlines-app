<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Airport;
use App\Models\FareFamily;
use App\Services\PricingService;

final class HomeController extends Controller
{
    public function index(): void
    {
        $airports = Airport::all();
        $destinations = Airport::destinations();
        $families = FareFamily::all(true);
        $today = gmdate('Y-m-d');
        $defaults = [
            'trip_type'   => 'roundtrip',
            'cabin'       => 'economy',
            'adults'      => 1,
            'children'    => 0,
            'infants'     => 0,
            'origin'      => '',
            'destination' => '',
            'depart_date' => gmdate('Y-m-d', strtotime($today . ' +1 day')),
            'return_date' => gmdate('Y-m-d', strtotime($today . ' +5 days')),
        ];
        // Pre-fill the hero form from the query string (e.g. "Book again" links).
        foreach ($defaults as $key => $value) {
            if (isset($_GET[$key]) && is_scalar($_GET[$key])) {
                $defaults[$key] = (string) $_GET[$key];
            }
        }
        $this->view('passenger/home/index', [
            'title'        => 'Fly further with Orbital Airlines',
            'airports'     => $airports,
            'destinations' => $destinations,
            'families'     => $families,
            'defaults'     => $defaults,
            'bodyClass'    => 'page-home',
        ]);
    }

    /** Switch display currency (session based; USD is always the base for stored fares). */
    public function currency(): void
    {
        $rates = currency_rates();
        $currency = strtoupper(trim((string) $this->input('currency', 'USD')));
        if (isset($rates[$currency])) {
            $_SESSION['currency'] = $currency;
            $_SESSION['currency_source'] = $this->input('source', 'manual') === 'auto' ? 'auto' : 'manual';
        }
        if (wants_json() || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            $this->json(['ok' => true, 'currency' => current_currency(), 'rate' => (float) ($rates[current_currency()] ?? 1)]);
            return;
        }
        $back = $_SERVER['HTTP_REFERER'] ?? url('/');
        header('Location: ' . $back);
        exit;
    }

    /** Airport autocomplete for the search widget (IATA code, city, country or name). */
    public function apiAirports(): void
    {
        $q = trim((string) ($_GET['q'] ?? ''));
        $rows = Airport::search($q, 8);
        $this->json(['ok' => true, 'results' => array_map(fn ($a) => [
            'iata' => $a['iata'],
            'label' => $a['iata'] . ' — ' . $a['city'] . ', ' . $a['country'],
            'airport' => $a['name'],
            'city' => $a['city'],
            'country' => $a['country'],
        ], $rows)]);
    }

    /** Expose pricing configuration to JavaScript (used by the live currency switcher on every page). */
    public function apiConfig(): void
    {
        $this->json(['ok' => true] + PricingService::configForJs());
    }
}
