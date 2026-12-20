<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Airport;
use App\Services\FlightSearchService;

final class FlightController extends Controller
{
    /**
     * Flight search results (FR-1.1 – FR-1.5): validation, cached flight results per leg,
     * flexible-date ±3 day matrix and sort options.
     */
    public function search(): void
    {
        $input = $_GET;
        $hasAnyInput = isset($input['trip_type']) || isset($input['origin']) || isset($input['leg_origin']);
        if (!$hasAnyInput || (($input['origin'] ?? '') === '' && ($input['leg_origin'][0] ?? '') === '' && !isset($input['destination']))) {
            flash('info', 'Tell us where you want to go to start your search.');
            $this->redirect('/');
        }

        $resolved = FlightSearchService::resolve($input);
        $criteria = $resolved['criteria'];
        $raw = $resolved['raw'];
        $errors = $resolved['errors'];
        $sort = in_array($input['sort'] ?? '', ['departure', 'price', 'duration', 'arrival'], true) ? $input['sort'] : 'departure';

        $results = [];
        $dates = [];
        $anyCached = false;
        if ($resolved['ok']) {
            $seatsNeeded = FlightSearchService::seatsNeeded($criteria);
            foreach ($criteria['legs'] as $i => $leg) {
                $res = FlightSearchService::flightsForLeg($criteria, $i, $sort);
                $results[$i] = $res;
                $anyCached = $anyCached || $res['cached'];
                $dates[$i] = FlightSearchService::flexibleDates($criteria, $i);
                // Mark flights that cannot accommodate the whole party.
                foreach ($results[$i]['flights'] as &$f) {
                    $f['enough_seats'] = $f['seats_left'] >= $seatsNeeded;
                }
                unset($f);
            }
            $_SESSION['last_search'] = FlightSearchService::toParams($criteria);
            $_SESSION['last_search_criteria'] = $criteria;
        }

        $this->view('passenger/flights/search', [
            'title'        => $resolved['ok'] ? 'Flight results' : 'Search flights',
            'airports'     => Airport::all(),
            'raw'          => $raw,
            'criteria'     => $criteria,
            'errors'       => $errors,
            'results'      => $results,
            'dates'        => $dates,
            'sort'         => $sort,
            'searching'    => $resolved['ok'],
            'cached'       => $anyCached,
            'flexDays'     => (int) config('search.flex_days', 3),
            'today'        => gmdate('Y-m-d'),
            'seatsNeeded'  => $resolved['ok'] ? FlightSearchService::seatsNeeded($criteria) : 1,
        ]);
    }
}
