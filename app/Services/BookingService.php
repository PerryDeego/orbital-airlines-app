<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Database;
use App\Core\SensitiveData;
use App\Core\Validator;
use App\Models\Ancillary;
use App\Models\Booking;
use App\Models\FareFamily;
use App\Models\Flight;
use App\Models\PromoCode;
use App\Models\SavedPaymentMethod;
use App\Models\SavedTravelDocument;
use App\Models\Setting;
use App\Models\User;

/**
 * Checkout orchestration: draft management, seat holds, passenger validation,
 * authoritative re-pricing, transactional ticketing & payments, changes and cancellations.
 *
 * Security notes:
 *  - Posted prices are never trusted: every amount is recomputed from the database inside the
 *    payment transaction (PricingService + TaxEngine).
 *  - Cached search data is never used for final seat checks: seats are locked with SELECT ... FOR UPDATE.
 *  - Stripe card details are collected by Stripe.js; the app stores only provider IDs and masked card details.
 *  - The local demo gateway never persists raw card data.
 */
final class BookingService
{
    public static function changeFeeCents(float $perPassengerFee, int $passengerCount, bool $disrupted): int
    {
        return $disrupted ? 0 : (int) round($perPassengerFee * 100) * max(0, $passengerCount);
    }

    public const SESSION_KEY = 'booking_draft';
    public const ACCESS_KEY = 'booking_access';

    /* =====================================================================
     * Draft creation
     * ===================================================================== */

    /**
     * Validate the selected flights for each leg and create a fresh checkout draft.
     *
     * @param array $criteria criteria from FlightSearchService::resolve()
     * @param array<int, int|string> $flightIds leg index => flight id
     * @return array draft
     * @throws BookingException
     */
    public static function startDraft(array $criteria, array $flightIds): array
    {
        $cabin = $criteria['cabin'];
        $legs = $criteria['legs'];
        if (!$legs) {
            throw new BookingException('Your search has expired. Please search again.', [], 'expired');
        }
        $validated = [];
        foreach ($legs as $i => $leg) {
            $fid = (int) ($flightIds[$i] ?? 0);
            if ($fid <= 0) {
                throw new BookingException('Please choose a flight for every leg of your journey.');
            }
            $flight = Flight::find($fid);
            if (!$flight || !(int) $flight['is_active'] || $flight['status'] === 'cancelled') {
                throw new BookingException('One of the selected flights is no longer available. Please choose another.');
            }
            if ((int) $flight['origin_id'] !== (int) $leg['origin_id'] || (int) $flight['destination_id'] !== (int) $leg['destination_id']) {
                throw new BookingException('The selected flight does not match your search route.');
            }
            if (substr((string) $flight['departure_at'], 0, 10) !== $leg['date']) {
                throw new BookingException('The selected flight does not depart on the requested date.');
            }
            $hasCabin = (int) Database::fetchValue(
                'SELECT COUNT(*) FROM aircraft_cabins WHERE aircraft_id = ? AND cabin_class = ?',
                [(int) $flight['aircraft_id'], $cabin]
            );
            if ($hasCabin < 1) {
                throw new BookingException(sprintf('Flight %s does not offer a %s cabin.', $flight['flight_no'], cabin_label($cabin)));
            }
            if ($flight['departure_at'] <= gmdate('Y-m-d H:i:s')) {
                throw new BookingException('Flight ' . $flight['flight_no'] . ' has already departed.');
            }
            $validated[$i] = $fid;
        }
        // Chronological sanity for multi-leg itineraries.
        $prev = null;
        foreach ($validated as $fid) {
            $dep = Flight::find($fid)['departure_at'];
            if ($prev !== null && $dep < $prev) {
                throw new BookingException('Flights must be booked in chronological order.');
            }
            $prev = $dep;
        }

        $family = FareFamily::cheapestForCabin($cabin);
        if (!$family) {
            throw new BookingException('No fare is currently available for the selected cabin.');
        }

        return [
            'criteria'        => $criteria,
            'flights'         => $validated,
            'fare_family_id'  => (int) $family['id'],
            'seats'           => [],          // leg => list of ['seat' => '12A', 'type' => 'standard']
            'ancillaries'     => [],          // id => qty
            'promo_code'      => null,
            'hold_token'      => bin2hex(random_bytes(16)),
            'hold_expires_at' => time() + self::holdMinutes() * 60,
            'passengers'      => [],
            'contact'         => ['email' => '', 'phone' => ''],
            'user_id'         => !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
        ];
    }

    public static function holdMinutes(): int
    {
        return max(1, (int) Setting::int('hold_minutes', 15));
    }

    /**
     * Re-arm the draft hold token & timer (called when a checkout session has expired and the
     * customer restarts at the options page).
     */
    public static function rearmDraft(array $draft, bool $clearSelections = false): array
    {
        $draft['hold_token'] = bin2hex(random_bytes(16));
        $draft['hold_expires_at'] = time() + self::holdMinutes() * 60;
        if ($clearSelections) {
            $draft['seats'] = [];
        }
        return $draft;
    }

    public static function holdExpired(array $draft): bool
    {
        return empty($draft['hold_expires_at']) || (int) $draft['hold_expires_at'] <= time();
    }

    public static function seatsNeeded(array $draft): int
    {
        $pax = $draft['criteria']['pax'];
        return (int) $pax['adults'] + (int) $pax['children'];
    }

    public static function paxCount(array $draft): int
    {
        $pax = $draft['criteria']['pax'];
        return (int) $pax['adults'] + (int) $pax['children'] + (int) $pax['infants'];
    }

    /** Flights for the draft legs, keyed by leg index. */
    public static function draftFlights(array $draft): array
    {
        $flights = Flight::findMany(array_values($draft['flights'] ?? []));
        $out = [];
        foreach ($draft['flights'] ?? [] as $i => $fid) {
            if (isset($flights[(int) $fid])) {
                $out[$i] = $flights[(int) $fid];
            }
        }
        return $out;
    }

    /** Fare families available for the draft's cabin. */
    public static function familiesForDraft(array $draft): array
    {
        return FareFamily::activeByCabin($draft['criteria']['cabin']);
    }

    public static function familyForDraft(array $draft): array
    {
        $family = FareFamily::find((int) ($draft['fare_family_id'] ?? 0));
        if (!$family || $family['cabin_class'] !== $draft['criteria']['cabin'] || !(int) $family['is_active']) {
            $family = FareFamily::cheapestForCabin($draft['criteria']['cabin']);
        }
        if (!$family) {
            throw new BookingException('No fare family is available for this cabin.');
        }
        return $family;
    }

    /* =====================================================================
     * Authoritative quoting
     * ===================================================================== */

    /**
     * Quote the draft using live database values (flights, fare family, seats, ancillaries, promo).
     *
     * @return array quote from PricingService + 'family' + 'flights'
     */
    public static function quoteDraft(array $draft, bool $withPromo = true): array
    {
        $flights = self::draftFlights($draft);
        $legs = [];
        foreach ($draft['flights'] as $i => $fid) {
            $f = $flights[$i] ?? null;
            if (!$f) {
                throw new BookingException('A selected flight is no longer available.');
            }
            $legs[$i] = ['base_fare' => (float) $f['base_fare'], 'is_international' => (bool) $f['is_international']];
        }
        $family = self::familyForDraft($draft);
        $seatTypesByLeg = [];
        foreach ($draft['flights'] as $i => $fid) {
            $seatTypesByLeg[$i] = array_map(fn ($s) => ['seat' => $s['seat'], 'type' => $s['type']], $draft['seats'][$i] ?? []);
        }
        $quote = PricingService::quote($legs, $family, $draft['criteria']['pax'], $seatTypesByLeg, $draft['ancillaries'] ?? [], null);

        if ($withPromo && !empty($draft['promo_code'])) {
            $check = PromoCode::validate((string) $draft['promo_code'], $quote['fare_total_cents'] / 100);
            if ($check['ok'] && $check['promo']) {
                $quote = PricingService::quote($legs, $family, $draft['criteria']['pax'], $seatTypesByLeg, $draft['ancillaries'] ?? [], $check['promo']);
            }
        }
        $quote['family'] = $family;
        $quote['flights'] = $flights;
        // Keep per-segment quote aligned with legs keyed by leg index.
        $aligned = [];
        foreach ($quote['per_segment'] as $seg) {
            $aligned[$seg['leg_index']] = $seg;
        }
        $quote['per_segment'] = $aligned;
        return $quote;
    }

    /** Validate a promo code against the current draft fare subtotal and return the check result. */
    public static function checkPromo(array $draft, string $code): array
    {
        $base = self::quoteDraft($draft, false);
        return PromoCode::validate($code, $base['fare_total_cents'] / 100);
    }

    /* =====================================================================
     * Seat hold (options step)
     * ===================================================================== */

    /**
     * Validate the fare/seat/ancillary/promo selection and physically hold the chosen seats.
     *
     * @param array $input POST data: fare_family_id, seats[leg][], ancillaries[id], promo_code
     * @return array updated draft
     * @throws BookingException
     */
    public static function holdSelection(array $draft, array $input): array
    {
        if (self::holdExpired($draft)) {
            throw new BookingException('Your seat hold expired. Please choose your seats again.', [], 'expired');
        }
        $cabin = $draft['criteria']['cabin'];
        $needed = self::seatsNeeded($draft);
        $token = (string) $draft['hold_token'];

        // Fare family must belong to the searched cabin.
        $familyId = (int) ($input['fare_family_id'] ?? $draft['fare_family_id'] ?? 0);
        $family = FareFamily::find($familyId);
        if (!$family || !(int) $family['is_active'] || $family['cabin_class'] !== $cabin) {
            $family = self::familyForDraft($draft);
        }
        $draft['fare_family_id'] = (int) $family['id'];

        // Seats: exactly $needed unique seats per leg, existing in the cabin.
        $seatsInput = $input['seats'] ?? [];
        $seats = [];
        $flights = self::draftFlights($draft);
        foreach ($draft['flights'] as $i => $fid) {
            $picked = [];
            foreach ((array) ($seatsInput[$i] ?? []) as $seatNo) {
                $seatNo = strtoupper(trim((string) $seatNo));
                if ($seatNo !== '' && !in_array($seatNo, $picked, true)) {
                    $picked[] = $seatNo;
                }
            }
            if (count($picked) !== $needed) {
                throw new BookingException(sprintf('Please select exactly %d seat%s for leg %d (%s → %s).', $needed, $needed === 1 ? '' : 's', $i + 1, $flights[$i]['origin_iata'] ?? '', $flights[$i]['destination_iata'] ?? ''));
            }
            $seats[$i] = $picked;
        }

        // Ancillaries: clamp quantities to active catalogue limits.
        $catalog = Ancillary::activeKeyed();
        $anc = [];
        foreach ((array) ($input['ancillaries'] ?? []) as $id => $qty) {
            $id = (int) $id;
            $qty = max(0, min((int) $qty, (int) ($catalog[$id]['max_qty'] ?? 0)));
            if ($id > 0 && $qty > 0 && isset($catalog[$id])) {
                $anc[$id] = $qty;
            }
        }
        $draft['ancillaries'] = $anc;

        // Promo code (optional).
        $promoCode = strtoupper(trim((string) ($input['promo_code'] ?? '')));
        $draft['promo_code'] = $promoCode !== '' ? $promoCode : null;
        if ($promoCode !== '') {
            $base = PricingService::quote(
                array_map(fn ($f) => ['base_fare' => $f['base_fare'], 'is_international' => $f['is_international']], $flights),
                $family,
                $draft['criteria']['pax'],
                array_fill_keys(array_keys($draft['flights']), []),
                []
            );
            $check = PromoCode::validate($promoCode, $base['fare_total_cents'] / 100);
            if (!$check['ok']) {
                throw new BookingException($check['message']);
            }
        }

        // Lock & hold seats atomically.
        $expiresAt = gmdate('Y-m-d H:i:s', time() + self::holdMinutes() * 60);
        $held = Database::transaction(function () use ($draft, $seats, $cabin, $token, $expiresAt) {
            Booking::releaseExpiredHolds($token);
            $resolved = [];
            foreach ($draft['flights'] as $i => $fid) {
                $flight = Flight::find((int) $fid);
                $flightNo = $flight['flight_no'] ?? ('#' . $fid);
                $in = implode(',', array_fill(0, count($seats[$i]), '?'));
                $rows = Database::fetchAll(
                    "SELECT id, seat_number, seat_type, cabin_class, status, hold_token, hold_expires_at, (hold_expires_at < UTC_TIMESTAMP()) AS hold_expired
                     FROM flight_seats WHERE flight_id = ? AND seat_number IN ({$in}) FOR UPDATE",
                    array_merge([(int) $fid], $seats[$i])
                );
                if (count($rows) !== count($seats[$i])) {
                    $found = array_column($rows, 'seat_number');
                    $missing = array_diff($seats[$i], $found);
                    throw new BookingException('Some of the selected seats do not exist on flight ' . $flightNo . '.', array_values($missing), 'seat_unavailable');
                }
                $byNumber = [];
                foreach ($rows as $row) {
                    $ok = $row['cabin_class'] === $cabin && (
                        $row['status'] === 'available'
                        || ($row['status'] === 'held' && ($row['hold_token'] === $token || (int) $row['hold_expired'] === 1))
                    );
                    if (!$ok) {
                        throw new SeatUnavailableException(sprintf('Seat %s on flight %s was just taken. Please choose another seat.', $row['seat_number'], $flightNo), [$row['seat_number']], 'seat_unavailable');
                    }
                    $byNumber[$row['seat_number']] = $row;
                }
                // Release our previous holds, then lock the new selection.
                Database::execute('UPDATE flight_seats SET status = "available", hold_token = NULL, hold_expires_at = NULL WHERE flight_id = ? AND status = "held" AND hold_token = ?', [(int) $fid, $token]);
                foreach ($seats[$i] as $seatNo) {
                    Database::execute(
                        'UPDATE flight_seats SET status = "held", hold_token = ?, hold_expires_at = ?, booking_id = NULL, passenger_id = NULL WHERE flight_id = ? AND seat_number = ?',
                        [$token, $expiresAt, (int) $fid, $seatNo]
                    );
                    $resolved[$i][] = ['seat' => $seatNo, 'type' => $byNumber[$seatNo]['seat_type']];
                }
            }
            return $resolved;
        });

        $draft['seats'] = $held;
        $draft['hold_expires_at'] = strtotime($expiresAt . ' UTC');
        // Re-quote so per-seat prices used later are consistent; the quote is always recomputed at payment.
        self::quoteDraft($draft);
        return $draft;
    }

    /* =====================================================================
     * Passenger validation
     * ===================================================================== */

    /**
     * @return array{ok:bool, errors:array<string,string>, passengers:array, contact:array}
     */
    public static function validatePassengers(array $draft, array $input): array
    {
        $v = new Validator();
        $pax = $draft['criteria']['pax'];
        $types = array_merge(array_fill(0, (int) $pax['adults'], 'adult'), array_fill(0, (int) $pax['children'], 'child'), array_fill(0, (int) $pax['infants'], 'infant'));
        $rows = is_array($input['pax'] ?? null) ? $input['pax'] : [];
        $flights = self::draftFlights($draft);
        $international = false;
        $firstDep = null;
        $lastArr = null;
        foreach ($flights as $f) {
            $international = $international || (bool) $f['is_international'];
            $firstDep = $firstDep === null || $f['departure_at'] < $firstDep ? $f['departure_at'] : $firstDep;
            $lastArr = $lastArr === null || $f['arrival_at'] > $lastArr ? $f['arrival_at'] : $lastArr;
        }
        $travelDate = $firstDep ? substr($firstDep, 0, 10) : gmdate('Y-m-d');
        $passengers = [];

        foreach ($types as $i => $type) {
            $row = is_array($rows[$i] ?? null) ? $rows[$i] : [];
            $prefix = "pax.{$i}";
            $label = 'Passenger ' . ($i + 1);
            $maxAge = ['adult' => 120, 'child' => 11, 'infant' => 1][$type];
            $minAge = ['adult' => 12, 'child' => 2, 'infant' => 0][$type];
            $field = static function (string $key) use ($row, $v, $prefix, $label): string {
                $value = $row[$key] ?? '';
                if (!is_scalar($value)) {
                    if (array_key_exists($key, $row)) {
                        $v->add("{$prefix}.{$key}", "{$label} {$key} is invalid.");
                    }
                    return '';
                }
                return trim((string) $value);
            };

            $titleInput = $field('title');
            $gender = $field('gender');
            $titleOptions = ['Mr', 'Ms', 'Mrs', 'Mx', 'Dr', 'Mstr', 'Miss'];
            if ($titleInput !== '' && !in_array($titleInput, $titleOptions, true)) {
                $v->add("{$prefix}.title", "{$label} title is invalid.");
            }
            if ($gender !== '' && !in_array($gender, ['M', 'F', 'X'], true)) {
                $v->add("{$prefix}.gender", "{$label} gender selection is invalid.");
            }
            $title = in_array($titleInput, $titleOptions, true) ? $titleInput : ($type === 'child' && $gender === 'M' ? 'Mstr' : 'Mr');
            $first = $field('first_name');
            $last = $field('last_name');
            $v->personName("{$prefix}.first_name", $first, "{$label} first name");
            $v->personName("{$prefix}.last_name", $last, "{$label} last name");

            $dob = $field('date_of_birth');
            $v->date("{$prefix}.date_of_birth", $dob, "{$label} date of birth");
            $dobDt = \DateTimeImmutable::createFromFormat('!Y-m-d', $dob, new \DateTimeZone('UTC'));
            if ($dobDt && $dobDt->format('Y-m-d') === $dob) {
                $travelDt = new \DateTimeImmutable($travelDate, new \DateTimeZone('UTC'));
                $age = $dobDt->diff($travelDt)->y;
                if ($dobDt > $travelDt) {
                    $v->add("{$prefix}.date_of_birth", "{$label} date of birth cannot be in the future.");
                } elseif ($age < $minAge || $age > $maxAge) {
                    $need = ['adult' => '12 years or older', 'child' => 'between 2 and 11 years old', 'infant' => 'under 2 years old'][$type];
                    $v->add("{$prefix}.date_of_birth", "{$label} is booked as " . ($type === 'adult' ? 'an adult' : "a {$type}") . " and must be {$need} on the date of travel.");
                }
            }

            $nationality = $field('nationality');
            if ($international) {
                $v->required("{$prefix}.nationality", $nationality, "{$label} nationality");
            }
            $v->countryName("{$prefix}.nationality", $nationality, "{$label} nationality");

            $passportNumber = strtoupper(preg_replace('/\s+/', '', $field('passport_number')) ?? '');
            $passportExpiry = $field('passport_expiry');
            $passportCountry = $field('passport_country');
            if ($international) {
                $v->passportNumber("{$prefix}.passport_number", $passportNumber);
                $v->date("{$prefix}.passport_expiry", $passportExpiry, "{$label} passport expiry date");
                if ($passportExpiry !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $passportExpiry) && $passportExpiry <= $travelDate) {
                    $v->add("{$prefix}.passport_expiry", "{$label} passport must be valid beyond the travel date ({$travelDate}).");
                }
                $v->required("{$prefix}.passport_country", $passportCountry, "{$label} passport issuing country");
            }
            $v->countryName("{$prefix}.passport_country", $passportCountry, "{$label} passport issuing country");

            $meal = strtolower($field('meal_preference'));
            $allowedMeals = ['', 'standard', 'vegetarian', 'vegan', 'halal', 'kosher', 'gluten-free', 'child meal', 'diabetic'];
            if (!in_array(strtolower($meal), $allowedMeals, true)) {
                $v->add("{$prefix}.meal_preference", "{$label} meal preference is invalid.");
            }
            $ff = strtoupper($field('ff_number'));
            if ($ff !== '' && !preg_match('/^[A-Z0-9]{4,20}$/', $ff)) {
                $v->add("{$prefix}.ff_number", "{$label} frequent flyer number must be 4-20 letters or digits.");
            }

            $passengers[] = [
                'passenger_type'   => $type,
                'title'            => $title,
                'first_name'       => $first,
                'last_name'        => $last,
                'date_of_birth'    => $dob,
                'nationality'      => $nationality !== '' ? $nationality : null,
                'passport_number'  => $passportNumber !== '' ? $passportNumber : null,
                'passport_expiry'  => $passportExpiry !== '' ? $passportExpiry : null,
                'passport_country' => $passportCountry !== '' ? $passportCountry : null,
                'meal_preference'  => $meal !== '' ? $meal : null,
                'ff_number'        => $ff !== '' ? $ff : null,
            ];
        }

        $contact = [
            'email' => strtolower(is_scalar($input['contact_email'] ?? null) ? trim((string) $input['contact_email']) : ''),
            'phone' => is_scalar($input['contact_phone'] ?? null) ? trim((string) $input['contact_phone']) : '',
        ];
        if (array_key_exists('contact_email', $input) && !is_scalar($input['contact_email'])) {
            $v->add('contact_email', 'Contact email is invalid.');
        }
        if (array_key_exists('contact_phone', $input) && !is_scalar($input['contact_phone'])) {
            $v->add('contact_phone', 'Contact phone is invalid.');
        }
        $v->email('contact_email', $contact['email'], 'Contact email');
        $v->phone('contact_phone', $contact['phone'], 'Contact phone');

        $savePassport = is_scalar($input['save_passport'] ?? null) && (string) $input['save_passport'] === '1';
        if ($savePassport) {
            $passport = $passengers[0] ?? null;
            if (
                !$passport
                || empty($passport['passport_number'])
                || empty($passport['passport_expiry'])
                || empty($passport['passport_country'])
            ) {
                $v->add('save_passport', 'Enter the account holder’s passport number, expiry date and issuing country before saving it.');
            } else {
                if (!$international) {
                    $v->passportNumber('save_passport.passport_number', (string) $passport['passport_number']);
                    $v->date('save_passport.passport_expiry', (string) $passport['passport_expiry'], 'Passport expiry date');
                    $v->countryName('save_passport.passport_country', (string) $passport['passport_country'], 'Passport issuing country');
                }
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $passport['passport_expiry']) && $passport['passport_expiry'] <= $travelDate) {
                    $v->add('save_passport', 'Your passport must remain valid beyond this trip to be saved to your account.');
                }
            }
        }

        return [
            'ok' => !$v->fails(),
            'errors' => $v->errors(),
            'passengers' => $passengers,
            'contact' => $contact,
            'save_passport' => $savePassport,
        ];
    }

    /* =====================================================================
     * Payment & ticketing
     * ===================================================================== */

    /**
     * Authoritatively price, charge and ticket the draft inside one ACID transaction.
     *
     * @return array booking details
     * @throws SeatUnavailableException|PaymentDeclinedException|BookingException
     */
    public static function finalize(array $draft, array $paymentInput, ?array $user): array
    {
        if (empty($draft['flights']) || empty($draft['passengers'])) {
            throw new BookingException('Your checkout session is incomplete. Please start again.', [], 'expired');
        }
        if (empty($paymentInput['terms'])) {
            throw new BookingException('Please confirm the fare rules and conditions of carriage before paying.', [], 'terms_required');
        }
        if (self::holdExpired($draft)) {
            Booking::releaseDraftHolds((string) $draft['hold_token']);
            throw new BookingException('Your seat hold has expired and the seats were released. Please choose your seats again.', [], 'expired');
        }
        if (!empty($draft['save_passport'])) {
            $passportPassenger = $draft['passengers'][0] ?? null;
            $accountNameMatches = $user && $passportPassenger
                && strcasecmp(trim((string) $passportPassenger['first_name']), trim((string) $user['first_name'])) === 0
                && strcasecmp(trim((string) $passportPassenger['last_name']), trim((string) $user['last_name'])) === 0;
            $flightDates = array_values(array_filter(array_map(
                static fn (array $flight): string => substr((string) ($flight['departure_at'] ?? ''), 0, 10),
                self::draftFlights($draft)
            )));
            $travelDate = $flightDates ? min($flightDates) : gmdate('Y-m-d');
            if (
                !$accountNameMatches
                || !SensitiveData::isConfigured()
                || empty($passportPassenger['passport_number'])
                || empty($passportPassenger['passport_country'])
                || empty($passportPassenger['passport_expiry'])
                || $passportPassenger['passport_expiry'] <= $travelDate
            ) {
                throw new BookingException('Passport saving is no longer available for these details. Return to passenger details to update them or remove the save option.');
            }
        }
        $token = (string) $draft['hold_token'];
        $pax = $draft['criteria']['pax'];
        $paxCount = self::paxCount($draft);
        $seatCount = self::seatsNeeded($draft);
        $method = (string) ($paymentInput['method'] ?? 'card');
        if (!in_array($method, ['card', 'wallet', 'points'], true)) {
            $method = 'card';
        }
        $stripePayment = null;
        $provider = is_scalar($paymentInput['payment_provider'] ?? null) ? (string) $paymentInput['payment_provider'] : '';
        $saveStripeMethod = $provider === 'stripe'
            && is_scalar($paymentInput['save_payment_method'] ?? null)
            && (string) $paymentInput['save_payment_method'] === '1'
            && $user !== null;
        if ($method === 'card' && $provider === 'stripe') {
            try {
                $preflightQuote = self::quoteDraft($draft);
                $stripePayment = StripeService::verifyPaymentIntent(
                    is_scalar($paymentInput['stripe_payment_intent_id'] ?? null) ? (string) $paymentInput['stripe_payment_intent_id'] : '',
                    (int) $preflightQuote['grand_total_cents'],
                    $token,
                    $user,
                    $saveStripeMethod
                );
            } catch (PaymentProviderException $e) {
                throw new PaymentDeclinedException($e->getMessage(), [], 'stripe_failed');
            }
        } elseif ($method === 'card' && StripeService::hasAnyKey()) {
            throw new PaymentDeclinedException('Stripe is enabled, but this payment was not confirmed by Stripe. Please try again.', [], 'stripe_failed');
        }

        $bookingId = null;
        $booking = null;
        try {
            $result = Database::transaction(function () use ($draft, $paymentInput, $user, $token, $pax, $paxCount, $seatCount, $method, $stripePayment, $saveStripeMethod, &$bookingId) {
                Booking::releaseExpiredHolds($token);

                // ---- 1. Live seat re-check with row locks (never from cache) -------------
                $lockedSeats = [];
                foreach ($draft['flights'] as $i => $fid) {
                    $flight = Database::fetch('SELECT * FROM flights WHERE id = ? FOR UPDATE', [(int) $fid]);
                    if (!$flight || !(int) $flight['is_active'] || $flight['status'] === 'cancelled' || $flight['departure_at'] <= gmdate('Y-m-d H:i:s')) {
                        throw new SeatUnavailableException('One of your flights is no longer available for sale. Please choose another flight.', [], 'seat_unavailable');
                    }
                    $picked = $draft['seats'][$i] ?? [];
                    if (count($picked) !== $seatCount) {
                        throw new SeatUnavailableException('Your seat selection is incomplete. Please choose your seats again.', [], 'seat_unavailable');
                    }
                    $numbers = array_column($picked, 'seat');
                    $in = implode(',', array_fill(0, count($numbers), '?'));
                    $rows = Database::fetchAll(
                        "SELECT * FROM flight_seats WHERE flight_id = ? AND seat_number IN ({$in}) FOR UPDATE",
                        array_merge([(int) $fid], $numbers)
                    );
                    if (count($rows) !== $seatCount) {
                        throw new SeatUnavailableException('Some selected seats no longer exist. Please choose your seats again.', $numbers, 'seat_unavailable');
                    }
                    $byNumber = [];
                    foreach ($rows as $row) {
                        $byNumber[$row['seat_number']] = $row;
                    }
                    foreach ($picked as $j => $seat) {
                        $row = $byNumber[$seat['seat']] ?? null;
                        $valid = $row
                            && $row['status'] === 'held'
                            && $row['hold_token'] === $token
                            && $row['hold_expires_at'] !== null
                            && strtotime($row['hold_expires_at'] . ' UTC') >= time()
                            && $row['cabin_class'] === $draft['criteria']['cabin'];
                        if (!$valid) {
                            throw new SeatUnavailableException(sprintf('Seat %s is no longer held for you — it may have been taken by another customer.', $seat['seat']), [$seat['seat']], 'seat_unavailable');
                        }
                        $lockedSeats[$i][$j] = $row;
                    }
                }

                // ---- 2. Authoritative re-quote from the database ------------------------
                $quote = self::quoteDraft($draft);
                $totalCents = (int) $quote['grand_total_cents'];
                if ($totalCents < 0) {
                    $totalCents = 0;
                }
                $family = $quote['family'];

                // ---- 3. Payment ----------------------------------------------------------
                $payment = ['method' => $method, 'brand' => null, 'last4' => null, 'ref' => '', 'points_used' => 0, 'amount_cents' => $totalCents];
                if ($method === 'card') {
                    if ($stripePayment !== null) {
                        if ((int) $stripePayment['intent']['amount'] !== $totalCents) {
                            throw new PaymentDeclinedException('The booking total changed after Stripe confirmed the payment. Please start checkout again.', [], 'stripe_amount_changed');
                        }
                        $payment['brand'] = $stripePayment['brand'];
                        $payment['last4'] = $stripePayment['last4'];
                        $payment['ref'] = $stripePayment['ref'];
                    } else {
                        $card = [
                            'card_name'   => (string) ($paymentInput['card_name'] ?? ''),
                            'card_number' => (string) ($paymentInput['card_number'] ?? ''),
                            'card_expiry' => (string) ($paymentInput['card_expiry'] ?? ''),
                            'card_cvv'    => (string) ($paymentInput['card_cvv'] ?? ''),
                        ];
                        $check = PaymentGateway::validateCard($card);
                        if (!$check['ok']) {
                            throw new PaymentDeclinedException('Please check your card details: ' . implode(' ', $check['errors']), array_values($check['errors']), 'card_invalid');
                        }
                        $charge = PaymentGateway::chargeCard($card, $totalCents);
                        if (!$charge['approved']) {
                            throw new PaymentDeclinedException($charge['message'], [], 'card_declined');
                        }
                        $payment['brand'] = $charge['brand'];
                        $payment['last4'] = $charge['last4'];
                        $payment['ref'] = $charge['ref'];
                    }
                } elseif ($method === 'wallet') {
                    $wallet = (string) ($paymentInput['wallet'] ?? 'orbitalpay');
                    $charge = PaymentGateway::chargeWallet($wallet, $totalCents);
                    if (!$charge['approved']) {
                        throw new PaymentDeclinedException($charge['message'], [], 'wallet_declined');
                    }
                    $payment['brand'] = $charge['brand'];
                    $payment['ref'] = $charge['ref'];
                } else {
                    if (!$user) {
                        throw new BookingException('Sign in to pay with Orbital Rewards points.', [], 'points_required');
                    }
                    $rate = max(1, (int) Setting::int('points_per_usd_redeem', 100));
                    $pointsNeeded = (int) ceil($totalCents * $rate / 100);
                    $fresh = Database::fetch('SELECT loyalty_points FROM users WHERE id = ? FOR UPDATE', [(int) $user['id']]);
                    if (!$fresh || (int) $fresh['loyalty_points'] < $pointsNeeded) {
                        throw new BookingException('You do not have enough Orbital Rewards points for this booking. You need ' . number_format($pointsNeeded) . ' points.', [], 'points_insufficient');
                    }
                    $updated = Database::execute('UPDATE users SET loyalty_points = loyalty_points - ? WHERE id = ? AND loyalty_points >= ?', [$pointsNeeded, (int) $user['id'], $pointsNeeded]);
                    if ($updated !== 1) {
                        throw new BookingException('Your points balance changed. Please try again.', [], 'points_insufficient');
                    }
                    User::refreshTier((int) $user['id']);
                    $payment['brand'] = 'Orbital Rewards';
                    $payment['ref'] = 'PTS-' . strtoupper(bin2hex(random_bytes(6)));
                    $payment['points_used'] = $pointsNeeded;
                }

                // ---- 4. Persist booking ---------------------------------------------------
                $pnr = Booking::generatePnr();
                $cabin = $draft['criteria']['cabin'];
                $now = gmdate('Y-m-d H:i:s');
                $bookingId = Database::insert('bookings', [
                    'pnr'               => $pnr,
                    'user_id'           => $user['id'] ?? null,
                    'trip_type'         => $draft['criteria']['trip_type'],
                    'cabin_class'       => $cabin,
                    'status'            => 'confirmed',
                    'contact_email'     => $draft['contact']['email'],
                    'contact_phone'     => $draft['contact']['phone'],
                    'currency'          => 'USD',
                    'exchange_rate'     => 1,
                    'promo_code'        => $quote['promo']['code'] ?? null,
                    'promo_code_id'     => $quote['promo']['id'] ?? null,
                    'fare_total'        => $quote['fare_total_cents'] / 100,
                    'taxes_total'       => $quote['taxes_total_cents'] / 100,
                    'seats_total'       => $quote['seats_total_cents'] / 100,
                    'ancillaries_total' => $quote['ancillaries_total_cents'] / 100,
                    'fees_total'        => $quote['fees_total_cents'] / 100,
                    'discount_total'    => $quote['discount_total_cents'] / 100,
                    'grand_total'       => $totalCents / 100,
                    'amount_paid'       => $totalCents / 100,
                    'payment_status'    => 'paid',
                    'confirmed_at'      => $now,
                ]);

                // Passengers
                $passengerIds = [];
                foreach ($draft['passengers'] as $p) {
                    $passengerIds[] = Database::insert('booking_passengers', $p + ['booking_id' => $bookingId]);
                }
                if (!empty($draft['save_passport']) && !empty($user['id']) && !empty($draft['passengers'][0])) {
                    SavedTravelDocument::save((int) $user['id'], $draft['passengers'][0]);
                }

                // Segments, seats, tickets
                $seatLines = $quote['seat_lines'];
                $lineIdx = 0;
                $segments = [];
                foreach ($draft['flights'] as $i => $fid) {
                    $segQuote = $quote['per_segment'][$i];
                    $segmentId = Database::insert('booking_segments', [
                        'booking_id'        => $bookingId,
                        'flight_id'         => (int) $fid,
                        'fare_family_id'    => (int) $family['id'],
                        'leg_index'         => $i,
                        'fare_per_adult'    => $segQuote['fare_adult_cents'] / 100,
                        'fare_total'        => $segQuote['fare_subtotal_cents'] / 100,
                        'taxes_total'       => $segQuote['taxes_cents'] / 100,
                        'checked_baggage_kg' => (int) $family['checked_baggage_kg'],
                    ]);
                    $segments[$i] = $segmentId;

                    // Seats: passengers are ordered adults, children, infants — infants do not occupy a seat.
                    foreach ($draft['seats'][$i] as $j => $seat) {
                        $row = $lockedSeats[$i][$j];
                        $passengerId = $passengerIds[$j] ?? null;
                        if (!$passengerId) {
                            continue;
                        }
                        $updated = Database::execute(
                            'UPDATE flight_seats SET status = "occupied", booking_id = ?, passenger_id = ?, hold_token = NULL, hold_expires_at = NULL
                             WHERE id = ? AND status = "held" AND hold_token = ?',
                            [$bookingId, $passengerId, (int) $row['id'], $token]
                        );
                        if ($updated !== 1) {
                            throw new SeatUnavailableException(sprintf('Seat %s could not be confirmed. Please choose another seat.', $seat['seat']), [$seat['seat']], 'seat_unavailable');
                        }
                        $price = isset($seatLines[$lineIdx]) ? $seatLines[$lineIdx]['price_cents'] / 100 : 0;
                        $lineIdx++;
                        Database::insert('booking_seats', [
                            'booking_id'   => $bookingId,
                            'passenger_id' => $passengerId,
                            'segment_id'   => $segmentId,
                            'flight_id'    => (int) $fid,
                            'seat_number'  => $seat['seat'],
                            'seat_type'    => $row['seat_type'],
                            'price'        => $price,
                        ]);
                    }

                    // E-tickets for every passenger on every segment (13-digit IATA format).
                    foreach ($passengerIds as $passengerId) {
                        Database::insert('tickets', [
                            'booking_id'    => $bookingId,
                            'passenger_id'  => $passengerId,
                            'segment_id'    => $segmentId,
                            'ticket_number' => Booking::generateTicketNumber(),
                            'status'        => 'issued',
                        ]);
                    }
                }

                // Ancillaries
                foreach ($quote['ancillary_lines'] as $line) {
                    Database::insert('booking_ancillaries', [
                        'booking_id'   => $bookingId,
                        'ancillary_id' => $line['ancillary_id'],
                        'name'         => $line['name'],
                        'unit_price'   => $line['unit_cents'] / 100,
                        'quantity'     => $line['quantity'],
                        'total_price'  => $line['total_cents'] / 100,
                    ]);
                }

                // Payment record (no raw card data — brand & last4 only)
                Database::insert('payments', [
                    'booking_id'      => $bookingId,
                    'amount'          => $totalCents / 100,
                    'currency'        => 'USD',
                    'method'          => $method,
                    'status'          => 'captured',
                    'card_brand'      => $payment['brand'],
                    'card_last4'      => $payment['last4'],
                    'transaction_ref' => $payment['ref'],
                ]);
                if ($saveStripeMethod && $stripePayment !== null && !empty($user['id'])) {
                    SavedPaymentMethod::storeFromIntent((int) $user['id'], $stripePayment['intent']);
                }

                // Promo usage
                if (!empty($quote['promo']['id'])) {
                    Database::execute('UPDATE promo_codes SET used_count = used_count + 1 WHERE id = ?', [(int) $quote['promo']['id']]);
                }

                // Loyalty points earned (not on award bookings paid with points).
                if (!empty($user['id']) && $method !== 'points') {
                    $earn = (int) floor(($totalCents / 100) * (int) Setting::int('loyalty_points_per_usd', 5));
                    if ($earn > 0) {
                        User::addPoints((int) $user['id'], $earn);
                    }
                }

                Audit::log('booking.created', 'booking', $pnr, null, [
                    'pnr' => $pnr, 'grand_total' => $totalCents / 100, 'currency' => 'USD', 'payment_method' => $method,
                    'card_brand' => $payment['brand'], 'card_last4' => $payment['last4'], 'points_used' => $payment['points_used'],
                    'flights' => array_values($draft['flights']), 'fare_family' => $family['code'], 'promo' => $quote['promo']['code'] ?? null,
                ]);

                return ['booking_id' => $bookingId, 'pnr' => $pnr];
            });
            $bookingId = (int) $result['booking_id'];
        } catch (SeatUnavailableException $e) {
            // Live conflict: drop our holds so the customer can re-select seats.
            Booking::releaseDraftHolds($token);
            throw $e;
        }

        $booking = Booking::details($bookingId);
        if ($booking) {
            NotificationService::sendBookingConfirmation($booking);
        }
        $_SESSION[self::ACCESS_KEY][$booking['pnr']] = true;
        unset($_SESSION[self::SESSION_KEY], $_SESSION['checkout_errors'], $_SESSION['checkout_old']);

        return $booking;
    }

    /* =====================================================================
     * Manage booking: changes & cancellation
     * ===================================================================== */

    /**
     * Rebook one segment onto another flight of the same route, keeping seats where possible.
     * Any fare difference and change fee is charged in the same transaction.
     *
     * @return array{summary:string, due:float, paid:float}
     * @throws PaymentDeclinedException|BookingException
     */
    public static function changeFlight(int $bookingId, int $segmentId, int $newFlightId, array $paymentInput, string $actorEmail): array
    {
        $summary = '';
        $dueCents = 0;
        $paidCents = 0;
        Database::transaction(function () use ($bookingId, $segmentId, $newFlightId, $paymentInput, $actorEmail, &$summary, &$dueCents, &$paidCents) {
            $booking = Database::fetch('SELECT * FROM bookings WHERE id = ? FOR UPDATE', [$bookingId]);
            if (!$booking) {
                throw new BookingException('Booking not found.');
            }
            if (!in_array($booking['status'], ['confirmed'], true)) {
                throw new BookingException($booking['status'] === 'checked_in'
                    ? 'Checked-in bookings cannot be changed online. Please contact support.'
                    : 'This booking can no longer be changed.');
            }
            $seg = Booking::segment($segmentId);
            if (!$seg || (int) $seg['booking_id'] !== $bookingId) {
                throw new BookingException('That flight is not part of this booking.');
            }
            $old = Flight::find((int) $seg['flight_id']);
            $new = Flight::find($newFlightId);
            $now = time();
            if ($old['departure_at'] <= gmdate('Y-m-d H:i:s', $now)) {
                throw new BookingException('This flight has already departed.');
            }
            $firstDep = (string) Database::fetchValue('SELECT MIN(f.departure_at) FROM booking_segments s JOIN flights f ON f.id = s.flight_id WHERE s.booking_id = ?', [$bookingId]);
            if ($firstDep <= gmdate('Y-m-d H:i:s', $now)) {
                throw new BookingException('The journey has already started. Please contact support to change remaining flights.');
            }
            if (!$new || (int) $new['route_id'] !== (int) $old['route_id'] || !(int) $new['is_active'] || $new['status'] === 'cancelled') {
                throw new BookingException('Please choose an available flight on the same route.');
            }
            if ((int) $new['id'] === (int) $old['id']) {
                throw new BookingException('You are already booked on that flight.');
            }
            if ($new['departure_at'] <= gmdate('Y-m-d H:i:s', $now)) {
                throw new BookingException('The selected replacement flight has already departed.');
            }
            $cabin = (string) $seg['cabin_class'];
            $hasCabin = (int) Database::fetchValue('SELECT COUNT(*) FROM aircraft_cabins WHERE aircraft_id = ? AND cabin_class = ?', [(int) $new['aircraft_id'], $cabin]);
            if ($hasCabin < 1) {
                throw new BookingException('The selected flight does not offer a ' . cabin_label($cabin) . ' cabin. Please choose another flight.');
            }
            // Keep legs consistent: replacement must not depart before the previous leg arrives.
            $prevArrival = Database::fetchValue('SELECT f.arrival_at FROM booking_segments s JOIN flights f ON f.id = s.flight_id WHERE s.booking_id = ? AND s.leg_index < ? ORDER BY s.leg_index DESC LIMIT 1', [$bookingId, (int) $seg['leg_index']]);
            $nextDeparture = Database::fetchValue('SELECT f.departure_at FROM booking_segments s JOIN flights f ON f.id = s.flight_id WHERE s.booking_id = ? AND s.leg_index > ? ORDER BY s.leg_index ASC LIMIT 1', [$bookingId, (int) $seg['leg_index']]);
            if ($prevArrival && $new['departure_at'] < $prevArrival) {
                throw new BookingException('The new flight departs before your connecting flight arrives.');
            }
            if ($nextDeparture && $new['arrival_at'] > $nextDeparture) {
                throw new BookingException('The new flight arrives after your next connection departs.');
            }

            // Lock the new flight inventory.
            Database::fetch('SELECT id FROM flights WHERE id = ? FOR UPDATE', [(int) $new['id']]);
            $requiredSeats = (int) Database::fetchValue('SELECT COUNT(*) FROM booking_passengers WHERE booking_id = ? AND passenger_type IN ("adult","child")', [$bookingId]);
            $existingSeats = Database::fetchAll(
                'SELECT bs.*, p.passenger_type FROM booking_seats bs JOIN booking_passengers p ON p.id = bs.passenger_id WHERE bs.segment_id = ? ORDER BY bs.id',
                [$segmentId]
            );
            $availableRows = Database::fetchAll(
                'SELECT * FROM flight_seats WHERE flight_id = ? AND cabin_class = ?
                   AND (status = "available" OR (status = "held" AND hold_expires_at < UTC_TIMESTAMP()))
                 ORDER BY FIELD(seat_type, "standard", "restricted", "exit_row", "extra_legroom"), id FOR UPDATE',
                [(int) $new['id'], $cabin]
            );
            if (count($availableRows) < max(count($existingSeats), $requiredSeats)) {
                throw new BookingException('The selected flight no longer has enough seats in ' . cabin_label($cabin) . '. Please choose another flight.');
            }
            $availByNo = [];
            foreach ($availableRows as $row) {
                $availByNo[$row['seat_number']] = $row;
            }

            // Party breakdown for pricing.
            $paxRows = Database::fetchAll('SELECT passenger_type, COUNT(*) AS c FROM booking_passengers WHERE booking_id = ? GROUP BY passenger_type', [$bookingId]);
            $counts = ['adult' => 0, 'child' => 0, 'infant' => 0];
            foreach ($paxRows as $r) {
                $counts[$r['passenger_type']] = (int) $r['c'];
            }
            $pax = ['adults' => $counts['adult'], 'children' => $counts['child'], 'infants' => $counts['infant']];
            $paxCount = $pax['adults'] + $pax['children'] + $pax['infants'];
            $family = FareFamily::find((int) $seg['fare_family_id']);
            if (!$family) {
                throw new BookingException('Fare family missing for this segment.');
            }
            $s = PricingService::settings();
            $mult = (float) $family['price_multiplier'];
            $calc = function (array $f) use ($mult, $pax, $family, $s): array {
                $baseCents = (int) round(((float) $f['base_fare']) * 100);
                $adult = (int) round($baseCents * $mult);
                $child = (int) round($adult * $s['child_fare_factor']);
                $infant = (int) round($adult * $s['infant_fare_factor']);
                $fare = $adult * $pax['adults'] + $child * $pax['children'] + $infant * $pax['infants'];
                $tax = TaxEngine::segmentTax($fare, (bool) $f['is_international'], $pax['adults'] + $pax['children'] + $pax['infants'], $pax['adults'], $pax['children']);
                return ['adult' => $adult, 'fare' => $fare, 'taxes' => $tax['total_cents']];
            };
            $oldCalc = $calc($old);
            $newCalc = $calc($new);

            // Re-seat passengers: keep the same seat number when still free in the cabin, otherwise pick another.
            $seatDeltaCents = 0;
            $seatSummary = [];
            $taken = [];
            foreach ($existingSeats as $bs) {
                $desired = $bs['seat_number'];
                $row = $availByNo[$desired] ?? null;
                if (!$row || isset($taken[$desired])) {
                    $row = null;
                    foreach ($availableRows as $candidate) {
                        if (!isset($taken[$candidate['seat_number']])) {
                            $row = $candidate;
                            break;
                        }
                    }
                }
                if (!$row) {
                    throw new BookingException('Unable to assign seats on the selected flight. Please choose another flight.');
                }
                $taken[$row['seat_number']] = true;
                $newPrice = PricingService::seatPriceCents($row['seat_type'], $family, $s);
                $oldPrice = (int) round(((float) $bs['price']) * 100);
                $seatDeltaCents += $newPrice - $oldPrice;
                if ($row['seat_number'] !== $bs['seat_number']) {
                    $seatSummary[] = $bs['seat_number'] . ' → ' . $row['seat_number'];
                }
                // Release old seat, occupy the new one.
                Database::execute('UPDATE flight_seats SET status = "available", booking_id = NULL, passenger_id = NULL, hold_token = NULL, hold_expires_at = NULL WHERE flight_id = ? AND seat_number = ? AND booking_id = ?', [(int) $old['id'], $bs['seat_number'], $bookingId]);
                Database::execute('UPDATE flight_seats SET status = "occupied", booking_id = ?, passenger_id = ?, hold_token = NULL, hold_expires_at = NULL WHERE id = ?', [$bookingId, (int) $bs['passenger_id'], (int) $row['id']]);
                Database::update('booking_seats', [
                    'flight_id'   => (int) $new['id'],
                    'seat_number' => $row['seat_number'],
                    'seat_type'   => $row['seat_type'],
                    'price'       => $newPrice / 100,
                ], 'id = ?', [(int) $bs['id']]);
            }

            // Financials.
            $changeFeeCents = self::changeFeeCents(
                (float) $family['change_fee'],
                $paxCount,
                $old['status'] === 'cancelled'
            );
            $fareDelta = $newCalc['fare'] - $oldCalc['fare'];
            $taxDelta = $newCalc['taxes'] - $oldCalc['taxes'];
            $rawDelta = $changeFeeCents + $fareDelta + $taxDelta + $seatDeltaCents;
            $dueCents = max(0, $rawDelta);

            $newFareTotal = (int) round(((float) $booking['fare_total']) * 100) + $fareDelta;
            $newTaxTotal = (int) round(((float) $booking['taxes_total']) * 100) + $taxDelta;
            $newSeatTotal = max(0, (int) round(((float) $booking['seats_total']) * 100) + $seatDeltaCents);
            $newGrand = $newFareTotal + $newTaxTotal + $newSeatTotal
                + (int) round(((float) $booking['ancillaries_total']) * 100)
                + (int) round(((float) $booking['fees_total']) * 100)
                - (int) round(((float) $booking['discount_total']) * 100);
            $paidSoFar = (int) round(((float) $booking['amount_paid']) * 100);

            if ($dueCents > 0) {
                $method = (string) ($paymentInput['method'] ?? 'card');
                if ($method === 'wallet') {
                    $charge = PaymentGateway::chargeWallet((string) ($paymentInput['wallet'] ?? 'orbitalpay'), $dueCents);
                } else {
                    $method = 'card';
                    $card = [
                        'card_name'   => (string) ($paymentInput['card_name'] ?? ''),
                        'card_number' => (string) ($paymentInput['card_number'] ?? ''),
                        'card_expiry' => (string) ($paymentInput['card_expiry'] ?? ''),
                        'card_cvv'    => (string) ($paymentInput['card_cvv'] ?? ''),
                    ];
                    $check = PaymentGateway::validateCard($card);
                    if (!$check['ok']) {
                        throw new PaymentDeclinedException('Please check your card details: ' . implode(' ', $check['errors']), array_values($check['errors']), 'card_invalid');
                    }
                    $charge = PaymentGateway::chargeCard($card, $dueCents);
                }
                if (!$charge['approved']) {
                    throw new PaymentDeclinedException($charge['message'], [], 'card_declined');
                }
                Database::insert('payments', [
                    'booking_id'      => $bookingId,
                    'amount'          => $dueCents / 100,
                    'currency'        => 'USD',
                    'method'          => $method,
                    'status'          => 'captured',
                    'card_brand'      => $charge['brand'],
                    'card_last4'      => $charge['last4'],
                    'transaction_ref' => $charge['ref'],
                ]);
                $paidSoFar += $dueCents;
                $paidCents = $dueCents;
            }

            Database::update('booking_segments', [
                'flight_id'     => (int) $new['id'],
                'fare_per_adult' => $newCalc['adult'] / 100,
                'fare_total'    => $newCalc['fare'] / 100,
                'taxes_total'   => $newCalc['taxes'] / 100,
            ], 'id = ?', [$segmentId]);

            Database::update('bookings', [
                'fare_total'   => $newFareTotal / 100,
                'taxes_total'  => $newTaxTotal / 100,
                'seats_total'  => $newSeatTotal / 100,
                'fees_total'   => ($changeFeeCents / 100),
                'grand_total'  => $newGrand / 100,
                'amount_paid'  => $paidSoFar / 100,
            ], 'id = ?', [$bookingId]);

            $summary = sprintf(
                'Flight %s (%s → %s, %s UTC) changed to %s (%s UTC).',
                $old['flight_no'], $old['origin_iata'], $old['destination_iata'], gmdate('d M Y H:i', strtotime($old['departure_at'])),
                $new['flight_no'], gmdate('d M Y H:i', strtotime($new['departure_at']))
            );
            if ($changeFeeCents > 0) {
                $summary .= ' Change fee: $' . number_format($changeFeeCents / 100, 2) . '.';
            } elseif ($old['status'] === 'cancelled') {
                $summary .= ' Change fee waived because the original flight was cancelled.';
            }
            if ($seatSummary) {
                $summary .= ' Seats reassigned: ' . implode(', ', $seatSummary) . '.';
            }
            if ($dueCents > 0) {
                $summary .= ' Additional payment: $' . number_format($dueCents / 100, 2) . '.';
            } else {
                $summary .= ' No additional payment was required.';
            }

            Audit::log('booking.changed', 'booking', $booking['pnr'], [
                'flight_id' => (int) $old['id'], 'flight_no' => $old['flight_no'], 'fare_total' => $booking['fare_total'], 'grand_total' => $booking['grand_total'],
            ], [
                'flight_id' => (int) $new['id'], 'flight_no' => $new['flight_no'], 'grand_total' => $newGrand / 100, 'due' => $dueCents / 100, 'actor' => $actorEmail,
            ]);
        });

        $booking = Booking::details($bookingId);
        if ($booking) {
            NotificationService::sendItineraryChange($booking, $summary);
        }
        return ['summary' => $summary, 'due' => $dueCents / 100, 'paid' => $paidCents / 100];
    }

    /**
     * Cancel a booking, calculate the refund with the modular refund engine and process it.
     *
     * @return array{refund:array, voucher_code:string, booking:array}
     * @throws BookingException
     */
    public static function cancel(int $bookingId, string $method, string $reason, string $actorEmail): array
    {
        if (!in_array($method, ['original', 'voucher'], true)) {
            $method = 'original';
        }
        $reason = mb_substr(trim($reason), 0, 255);
        $out = Database::transaction(function () use ($bookingId, $method, $reason, $actorEmail) {
            $booking = Database::fetch('SELECT * FROM bookings WHERE id = ? FOR UPDATE', [$bookingId]);
            if (!$booking) {
                throw new BookingException('Booking not found.');
            }
            if (!in_array($booking['status'], ['confirmed', 'checked_in'], true)) {
                throw new BookingException('This booking has already been cancelled or cannot be cancelled online.');
            }
            $segments = Booking::segments($bookingId);
            $firstDep = $segments[0]['departure_at'] ?? null;
            if (!$firstDep || $firstDep <= gmdate('Y-m-d H:i:s')) {
                throw new BookingException('The journey has already started. Please contact support regarding cancellations.');
            }
            $paxCount = (int) Database::fetchValue('SELECT COUNT(*) FROM booking_passengers WHERE booking_id = ?', [$bookingId]);
            $checkedIn = (int) Database::fetchValue('SELECT COUNT(*) FROM boarding_passes WHERE booking_id = ?', [$bookingId]);
            if ($checkedIn > 0) {
                throw new BookingException('Boarding passes have already been issued for this booking. Please contact support to cancel.');
            }
            $refund = RefundService::quote($booking, $segments, $paxCount, $method);
            $refundCents = (int) $refund['refund_cents'];
            $paidCents = (int) round(((float) $booking['amount_paid']) * 100);

            $voucherCode = '';
            if ($method === 'voucher' && $refundCents > 0) {
                $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
                do {
                    $voucherCode = 'VOUCHER-';
                    for ($i = 0; $i < 6; $i++) {
                        $voucherCode .= $alphabet[random_int(0, strlen($alphabet) - 1)];
                    }
                } while (Database::fetchValue('SELECT id FROM promo_codes WHERE code = ?', [$voucherCode]));
                Database::insert('promo_codes', [
                    'code'           => $voucherCode,
                    'description'    => 'Travel voucher for cancelled booking ' . $booking['pnr'],
                    'discount_type'  => 'fixed',
                    'discount_value' => $refundCents / 100,
                    'min_spend'      => 0,
                    'valid_from'     => gmdate('Y-m-d H:i:s'),
                    'valid_until'    => gmdate('Y-m-d H:i:s', strtotime('+12 months')),
                    'usage_limit'    => 1,
                    'is_active'      => 1,
                ]);
            }

            Database::insert('refunds', [
                'booking_id'         => $bookingId,
                'amount'             => $refundCents / 100,
                'method'             => $method,
                'reason'             => $reason,
                'rule_applied'       => mb_substr($refund['rule_applied'], 0, 160),
                'status'             => 'processed',
                'requested_by_email' => $actorEmail,
                'processed_at'       => gmdate('Y-m-d H:i:s'),
            ]);

            Database::execute('UPDATE tickets SET status = "refunded" WHERE booking_id = ? AND status = "issued"', [$bookingId]);
            Database::execute('DELETE FROM boarding_passes WHERE booking_id = ?', [$bookingId]);
            Database::execute('UPDATE flight_seats SET status = "available", booking_id = NULL, passenger_id = NULL, hold_token = NULL, hold_expires_at = NULL WHERE booking_id = ? AND status = "occupied"', [$bookingId]);

            $paymentStatus = $refundCents <= 0 ? $booking['payment_status'] : ($refundCents >= $paidCents ? 'refunded' : 'partially_refunded');
            Database::update('bookings', [
                'status'         => 'cancelled',
                'cancelled_at'   => gmdate('Y-m-d H:i:s'),
                'refunded_at'    => $refundCents > 0 ? gmdate('Y-m-d H:i:s') : null,
                'payment_status' => $paymentStatus,
            ], 'id = ?', [$bookingId]);

            Audit::log('booking.cancelled', 'booking', $booking['pnr'], ['status' => $booking['status']], [
                'status' => 'cancelled', 'refund_amount' => $refundCents / 100, 'method' => $method, 'rule' => $refund['rule_applied'],
                'modules' => $refund['modules'], 'voucher' => $voucherCode, 'reason' => $reason, 'actor' => $actorEmail,
            ]);

            return ['refund' => $refund, 'voucher_code' => $voucherCode];
        });

        $booking = Booking::details($bookingId);
        if ($booking) {
            $booking['refund_method'] = $method;
            NotificationService::sendCancellation($booking, $out['refund'], $out['voucher_code']);
        }
        return ['refund' => $out['refund'], 'voucher_code' => $out['voucher_code'], 'booking' => $booking];
    }
}
