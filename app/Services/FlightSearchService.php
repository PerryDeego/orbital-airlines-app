<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Cache;
use App\Models\Airport;
use App\Models\FareFamily;
use App\Models\Flight;
use App\Models\Setting;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Flight search criteria resolution, cached read queries and flexible-date matrix (FR-1).
 */
final class FlightSearchService
{
    public const CABINS = ['economy', 'premium', 'business', 'first'];

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private static function passengerCount(array $input, string $key, int $default, array &$errors): int
    {
        if (!array_key_exists($key, $input)) {
            return $default;
        }
        $value = self::text($input[$key]);
        if ($value === '' || !preg_match('/^-?\d+$/D', $value)) {
            $errors[$key] = 'Passenger counts must be whole numbers.';
            return $default;
        }
        return (int) $value;
    }

    /**
     * Validate raw search input and resolve airports by IATA code, city or country.
     *
     * @return array{ok:bool, errors:array<string,string>, criteria:array<string,mixed>, raw:array<string,mixed>}
     */
    public static function resolve(array $input): array
    {
        $errors = [];
        $maxPax = (int) Setting::int('max_passengers', 9);
        $requestedTripType = self::text($input['trip_type'] ?? '');
        $requestedCabin = self::text($input['cabin'] ?? '');
        if (array_key_exists('trip_type', $input) && (!is_scalar($input['trip_type']) || $requestedTripType === '')) {
            $errors['trip_type'] = 'Choose a valid trip type.';
        }
        if (array_key_exists('cabin', $input) && (!is_scalar($input['cabin']) || $requestedCabin === '')) {
            $errors['cabin'] = 'Choose a valid cabin class.';
        }
        if ($requestedTripType !== '' && !in_array($requestedTripType, ['oneway', 'roundtrip', 'multicity'], true)) {
            $errors['trip_type'] = 'Choose a valid trip type.';
        }
        if ($requestedCabin !== '' && !in_array($requestedCabin, self::CABINS, true)) {
            $errors['cabin'] = 'Choose a valid cabin class.';
        }
        $tripType = in_array($requestedTripType, ['oneway', 'roundtrip', 'multicity'], true) ? $requestedTripType : 'roundtrip';
        $cabin = in_array($requestedCabin, self::CABINS, true) ? $requestedCabin : 'economy';
        $adults = self::passengerCount($input, 'adults', 1, $errors);
        $children = self::passengerCount($input, 'children', 0, $errors);
        $infants = self::passengerCount($input, 'infants', 0, $errors);
        if ($adults < 1) {
            $errors['adults'] = 'At least one adult passenger is required.';
        }
        if ($children < 0 || $infants < 0) {
            $errors['children'] = 'Passenger counts cannot be negative.';
        }
        if ($adults + $children + $infants > $maxPax) {
            $errors['pax'] = "A single booking can include at most {$maxPax} passengers. Please split larger groups.";
        }
        if ($infants > $adults) {
            $errors['infants'] = 'Each infant must travel with an adult (infants cannot exceed adults).';
        }
        $today = gmdate('Y-m-d');

        $rawLegs = [];
        if ($tripType === 'multicity') {
            $origins = is_array($input['leg_origin'] ?? null) ? $input['leg_origin'] : [];
            $destinations = is_array($input['leg_destination'] ?? null) ? $input['leg_destination'] : [];
            $dates = is_array($input['leg_date'] ?? null) ? $input['leg_date'] : [];
            $count = max(count($origins), count($destinations), count($dates));
            for ($i = 0; $i < $count; $i++) {
                $rawLegs[] = [
                    'origin' => self::text($origins[$i] ?? ''),
                    'destination' => self::text($destinations[$i] ?? ''),
                    'date' => self::text($dates[$i] ?? ''),
                ];
            }
            if (count($rawLegs) < 2) {
                $errors['legs'] = 'A multi-city itinerary needs at least two legs.';
            } elseif (count($rawLegs) > 5) {
                $errors['legs'] = 'A multi-city itinerary can have at most five legs.';
            }
        } else {
            $rawLegs[] = [
                'origin' => self::text($input['origin'] ?? ''),
                'destination' => self::text($input['destination'] ?? ''),
                'date' => self::text($input['depart_date'] ?? ''),
            ];
            if ($tripType === 'roundtrip') {
                $rawLegs[] = [
                    'origin' => self::text($input['destination'] ?? ''),
                    'destination' => self::text($input['origin'] ?? ''),
                    'date' => self::text($input['return_date'] ?? ''),
                ];
            }
        }

        $legs = [];
        foreach ($rawLegs as $i => $raw) {
            $n = $i + 1;
            $o = $raw['origin'] !== '' ? Airport::resolve($raw['origin']) : null;
            $d = $raw['destination'] !== '' ? Airport::resolve($raw['destination']) : null;
            if ($raw['origin'] === '') {
                $errors["leg{$n}_origin"] = $tripType === 'multicity' ? "Leg {$n}: choose a departure airport." : 'Choose a departure airport or city.';
            } elseif (!$o) {
                $errors["leg{$n}_origin"] = "We couldn't find an airport matching \"{$raw['origin']}\". Try an IATA code (e.g. JFK), city or country.";
            }
            if ($raw['destination'] === '') {
                $errors["leg{$n}_destination"] = $tripType === 'multicity' ? "Leg {$n}: choose an arrival airport." : 'Choose an arrival airport or city.';
            } elseif (!$d) {
                $errors["leg{$n}_destination"] = "We couldn't find an airport matching \"{$raw['destination']}\". Try an IATA code (e.g. LHR), city or country.";
            }
            if ($o && $d && (int) $o['id'] === (int) $d['id']) {
                $errors["leg{$n}_destination"] = 'Departure and arrival airports must be different.';
            }
            $dateOk = false;
            if ($raw['date'] === '') {
                $errors["leg{$n}_date"] = $tripType === 'multicity' ? "Leg {$n}: choose a travel date." : ($i === 1 ? 'Choose a return date.' : 'Choose a departure date.');
            } else {
                $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $raw['date'], new DateTimeZone('UTC'));
                if (!$dt || $dt->format('Y-m-d') !== $raw['date']) {
                    $errors["leg{$n}_date"] = 'Enter a valid travel date (YYYY-MM-DD).';
                } elseif ($raw['date'] < $today) {
                    $errors["leg{$n}_date"] = 'Travel dates cannot be in the past.';
                } else {
                    $dateOk = true;
                }
            }
            if ($o && $d && $dateOk) {
                $legs[] = [
                    'origin_id' => (int) $o['id'], 'origin_iata' => $o['iata'], 'origin_city' => $o['city'], 'origin_country' => $o['country'],
                    'destination_id' => (int) $d['id'], 'destination_iata' => $d['iata'], 'destination_city' => $d['city'], 'destination_country' => $d['country'],
                    'date' => $raw['date'],
                ];
            }
        }

        if ($tripType === 'roundtrip' && count($rawLegs) === 2 && ($rawLegs[0]['date'] ?? '') !== '' && ($rawLegs[1]['date'] ?? '') !== ''
            && $rawLegs[1]['date'] < $rawLegs[0]['date'] && !isset($errors['leg2_date'])) {
            $errors['leg2_date'] = 'The return date must be on or after the departure date.';
        }

        $criteria = [
            'trip_type' => $tripType,
            'cabin' => $cabin,
            'pax' => ['adults' => max(1, $adults), 'children' => max(0, $children), 'infants' => max(0, $infants)],
            'legs' => $legs,
            'flex_days' => (int) config('search.flex_days', 3),
        ];

        $raw = ['trip_type' => $tripType, 'cabin' => $cabin, 'adults' => $adults, 'children' => $children, 'infants' => $infants, 'legs' => $rawLegs];

        return ['ok' => $errors === [] && count($legs) === count($rawLegs), 'errors' => $errors, 'criteria' => $criteria, 'raw' => $raw];
    }

    /** Number of seats that must be selected for the itinerary (adults + children) per leg. */
    public static function seatsNeeded(array $criteria): int
    {
        return (int) $criteria['pax']['adults'] + (int) $criteria['pax']['children'];
    }

    /**
     * Cached flight results for one leg, decorated with the cheapest fare for the cabin.
     *
     * @return array{flights:array<int,array>, cheapest_family:?array, cached:bool}
     */
    public static function flightsForLeg(array $criteria, int $legIndex, string $sort = 'departure'): array
    {
        $leg = $criteria['legs'][$legIndex] ?? null;
        if (!$leg) {
            return ['flights' => [], 'cheapest_family' => null, 'cached' => false];
        }
        $cabin = $criteria['cabin'];
        $flexDays = (int) ($criteria['flex_days'] ?? config('search.flex_days', 3));
        $key = 'search:' . md5(json_encode([$leg['origin_id'], $leg['destination_id'], $leg['date'], $cabin]));
        if (ScheduleGenerator::ensureForSearch($leg, $flexDays)) {
            foreach (self::CABINS as $cacheCabin) {
                Cache::forget('search:' . md5(json_encode([$leg['origin_id'], $leg['destination_id'], $leg['date'], $cacheCabin])));
                $from = gmdate('Y-m-d', strtotime($leg['date'] . " -{$flexDays} days"));
                $to = gmdate('Y-m-d', strtotime($leg['date'] . " +{$flexDays} days"));
                Cache::forget('flex:' . md5(json_encode([$leg['origin_id'], $leg['destination_id'], $from, $to, $cacheCabin])));
            }
        }
        $cached = Cache::get($key) !== null;
        $rows = Cache::remember($key, (int) config('search.cache_ttl', 45), function () use ($leg, $cabin) {
            return Flight::search((int) $leg['origin_id'], (int) $leg['destination_id'], $leg['date'], $cabin);
        });

        $cheapest = FareFamily::cheapestForCabin($cabin);
        $multiplier = $cheapest ? (float) $cheapest['price_multiplier'] : 1.0;
        $flights = [];
        foreach ($rows as $row) {
            $baseCents = (int) round(((float) $row['base_fare']) * 100);
            $row['fare_adult_cents'] = (int) round($baseCents * $multiplier);
            $row['fare_child_cents'] = (int) round($row['fare_adult_cents'] * (float) Setting::float('child_fare_factor', 0.75));
            $row['fare_infant_cents'] = (int) round($row['fare_adult_cents'] * (float) Setting::float('infant_fare_factor', 0.10));
            $row['has_cabin'] = (int) $row['has_cabin'];
            $row['seats_left'] = (int) $row['seats_left'];
            $flights[] = $row;
        }

        usort($flights, function ($a, $b) use ($sort) {
            return match ($sort) {
                'price'     => [$a['fare_adult_cents'], $a['departure_at']] <=> [$b['fare_adult_cents'], $b['departure_at']],
                'duration'  => [(int) $a['duration_minutes'], $a['fare_adult_cents']] <=> [(int) $b['duration_minutes'], $b['fare_adult_cents']],
                'arrival'   => [$a['arrival_at'], $a['fare_adult_cents']] <=> [$b['arrival_at'], $b['fare_adult_cents']],
                default     => [$a['departure_at'], $a['fare_adult_cents']] <=> [$b['departure_at'], $b['fare_adult_cents']],
            };
        });

        return ['flights' => $flights, 'cheapest_family' => $cheapest, 'cached' => $cached];
    }

    /**
     * Flexible date matrix: lowest adult fare for each day within ±N days of the requested date (FR-1.3).
     *
     * @return array<int, array{date:string, day:string, day_num:string, month:string, price_cents:?int, is_requested:bool, is_past:bool}>
     */
    public static function flexibleDates(array $criteria, int $legIndex): array
    {
        $leg = $criteria['legs'][$legIndex] ?? null;
        if (!$leg) {
            return [];
        }
        $days = (int) ($criteria['flex_days'] ?? 3);
        $cabin = $criteria['cabin'];
        $today = gmdate('Y-m-d');
        $requested = $leg['date'];
        $from = gmdate('Y-m-d', strtotime($requested . " -{$days} days"));
        $to = gmdate('Y-m-d', strtotime($requested . " +{$days} days"));

        $key = 'flex:' . md5(json_encode([$leg['origin_id'], $leg['destination_id'], $from, $to, $cabin]));
        $map = Cache::remember($key, (int) config('search.cache_ttl', 45), function () use ($leg, $from, $to, $cabin) {
            return Flight::lowestFareByDate((int) $leg['origin_id'], (int) $leg['destination_id'], $from, $to, $cabin);
        });
        $cheapest = FareFamily::cheapestForCabin($cabin);
        $multiplier = $cheapest ? (float) $cheapest['price_multiplier'] : 1.0;

        $out = [];
        for ($i = -$days; $i <= $days; $i++) {
            $date = gmdate('Y-m-d', strtotime($requested . " {$i} days"));
            $minBase = $map[$date] ?? null;
            $priceCents = $minBase !== null ? (int) round(((int) round($minBase * 100)) * $multiplier) : null;
            $out[] = [
                'date' => $date,
                'day' => gmdate('D', strtotime($date)),
                'day_num' => gmdate('j', strtotime($date)),
                'month' => gmdate('M', strtotime($date)),
                'price_cents' => $date < $today ? null : $priceCents,
                'is_requested' => $date === $requested,
                'is_past' => $date < $today,
            ];
        }
        return $out;
    }

    /** Flatten criteria into GET/POST parameters for search links and forms. */
    public static function toParams(array $criteria): array
    {
        $params = [
            'trip_type' => $criteria['trip_type'],
            'cabin' => $criteria['cabin'],
            'adults' => $criteria['pax']['adults'],
            'children' => $criteria['pax']['children'],
            'infants' => $criteria['pax']['infants'],
        ];
        $legs = $criteria['legs'];
        if ($criteria['trip_type'] === 'multicity') {
            foreach ($legs as $i => $leg) {
                $params["leg_origin"][$i] = $leg['origin_iata'];
                $params["leg_destination"][$i] = $leg['destination_iata'];
                $params["leg_date"][$i] = $leg['date'];
            }
        } else {
            $params['origin'] = $legs[0]['origin_iata'] ?? '';
            $params['destination'] = $legs[0]['destination_iata'] ?? '';
            $params['depart_date'] = $legs[0]['date'] ?? '';
            if ($criteria['trip_type'] === 'roundtrip' && isset($legs[1])) {
                $params['return_date'] = $legs[1]['date'];
            }
        }
        return $params;
    }
}
