<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\SensitiveData;
use App\Models\Ancillary;
use App\Models\Booking;
use App\Models\Flight;
use App\Models\SavedPaymentMethod;
use App\Models\SavedTravelDocument;
use App\Services\BookingException;
use App\Services\BookingService;
use App\Services\FlightSearchService;
use App\Services\PaymentDeclinedException;
use App\Services\PaymentGateway;
use App\Services\PaymentProviderException;
use App\Services\PricingService;
use App\Services\SeatUnavailableException;
use App\Services\StripeService;

/**
 * Checkout flow: flight selection → options (fare family, seats, extras, promo, 15-minute hold)
 * → passenger details → payment → confirmation.
 */
final class BookingController extends Controller
{
    /* ------------------------------------------------------------------ helpers */

    private function draft(): ?array
    {
        return $_SESSION[BookingService::SESSION_KEY] ?? null;
    }

    private function saveDraft(array $draft): void
    {
        $_SESSION[BookingService::SESSION_KEY] = $draft;
    }

    private function searchParams(): array
    {
        return $_SESSION['booking_search'] ?? ($_SESSION['last_search'] ?? []);
    }

    private function releaseDraft(): void
    {
        $draft = $this->draft();
        if ($draft && !empty($draft['hold_token'])) {
            Booking::releaseDraftHolds((string) $draft['hold_token']);
        }
        unset($_SESSION[BookingService::SESSION_KEY], $_SESSION['booking_held_once']);
    }

    /** Ensure the draft has locked seats that have not expired; otherwise restart at options. */
    private function requireHeldDraft(): array
    {
        $draft = $this->draft();
        if (!$draft || empty($draft['flights'])) {
            flash('info', 'Choose a flight to start your booking.');
            $this->redirect('/');
        }
        $hasSeats = !empty($draft['seats']) && count($draft['seats']) === count($draft['flights']);
        if (!$hasSeats || BookingService::holdExpired($draft)) {
            if (!empty($draft['hold_token'])) {
                Booking::releaseDraftHolds((string) $draft['hold_token']);
            }
            $expired = $hasSeats || BookingService::holdExpired($draft);
            $draft = BookingService::rearmDraft($draft, true);
            $this->saveDraft($draft);
            if ($expired) {
                flash('warning', 'Your seat hold expired and the seats were released. Please choose your seats again.');
            } else {
                flash('info', 'Please choose your seats first.');
            }
            $this->redirect('/booking/options');
        }
        return $draft;
    }

    /* ------------------------------------------------------------------ Step 1: flight selection */

    public function select(): void
    {
        $resolved = FlightSearchService::resolve($_POST);
        if (!$resolved['ok']) {
            flash('error', reset($resolved['errors']) ?: 'Please check your search and try again.');
            $this->redirect('/flights/search', FlightSearchService::toParams($resolved['criteria']) + $resolved['raw']);
        }
        $criteria = $resolved['criteria'];
        $flightIds = is_array($_POST['flight_id'] ?? null) ? $_POST['flight_id'] : [];
        try {
            $draft = BookingService::startDraft($criteria, $flightIds);
        } catch (BookingException $e) {
            flash('error', $e->getMessage());
            $this->redirect('/flights/search', array_merge(FlightSearchService::toParams($criteria), $_SESSION['last_search'] ?? []));
        }
        $this->releaseDraft();
        $this->saveDraft($draft);
        $_SESSION['booking_search'] = array_merge(FlightSearchService::toParams($criteria), ['sort' => $_POST['sort'] ?? 'departure']);
        unset($_SESSION['booking_held_once']);
        $this->redirect('/booking/options');
    }

    /* ------------------------------------------------------------------ Step 2: options, seats & hold */

    public function options(): void
    {
        $draft = $this->draft();
        if (!$draft || empty($draft['flights'])) {
            flash('info', 'Choose a flight to start your booking.');
            $this->redirect('/');
        }

        if (BookingService::holdExpired($draft)) {
            $expiredWithHolds = !empty($draft['seats']) || !empty($_SESSION['booking_held_once']);
            if (!empty($draft['hold_token'])) {
                Booking::releaseDraftHolds((string) $draft['hold_token']);
            }
            $draft = BookingService::rearmDraft($draft, true);
            $this->saveDraft($draft);
            unset($_SESSION['booking_held_once']);
            if ($expiredWithHolds && empty($_GET['fresh'])) {
                flash('warning', 'Your seat hold expired and the seats were released. Please choose your seats and extras again.');
            }
        }

        // Drop an invalid / expired promo code with an explanation.
        if (!empty($draft['promo_code'])) {
            $check = BookingService::checkPromo($draft, (string) $draft['promo_code']);
            if (!$check['ok']) {
                flash('warning', 'Promotion code ' . $draft['promo_code'] . ': ' . $check['message']);
                $draft['promo_code'] = null;
                $this->saveDraft($draft);
            }
        }

        $cabin = $draft['criteria']['cabin'];
        $quote = BookingService::quoteDraft($draft);
        $flights = BookingService::draftFlights($draft);
        $seatMaps = [];
        foreach ($draft['flights'] as $i => $fid) {
            $seatMaps[$i] = Flight::seatMap((int) $fid, $cabin, (string) $draft['hold_token']);
        }
        $pax = $draft['criteria']['pax'];
        $seatLabels = [];
        for ($i = 0; $i < (int) $pax['adults']; $i++) {
            $seatLabels[] = 'Adult ' . ($i + 1);
        }
        for ($i = 0; $i < (int) $pax['children']; $i++) {
            $seatLabels[] = 'Child ' . ($i + 1);
        }

        $this->view('passenger/booking/options', [
            'title'     => 'Choose fare, seats & extras',
            'step'      => 1,
            'draft'     => $draft,
            'quote'     => $quote,
            'families'  => BookingService::familiesForDraft($draft),
            'flights'   => $flights,
            'seatMaps'  => $seatMaps,
            'seatLabels' => $seatLabels,
            'ancillaries' => Ancillary::all(true),
            'jsConfig'  => $this->jsConfig($draft, $quote),
            'bodyClass' => 'page-checkout',
        ]);
    }

    public function hold(): void
    {
        $draft = $this->draft();
        if (!$draft || empty($draft['flights'])) {
            flash('info', 'Choose a flight to start your booking.');
            $this->redirect('/');
        }
        if (BookingService::holdExpired($draft)) {
            $draft = BookingService::rearmDraft($draft, true);
            $this->saveDraft($draft);
            flash('warning', 'Your seat hold expired. Please choose your seats again.');
            $this->redirect('/booking/options');
        }
        try {
            $draft = BookingService::holdSelection($draft, $_POST);
        } catch (SeatUnavailableException $e) {
            $draft = BookingService::rearmDraft($draft, true);
            $this->saveDraft($draft);
            $msg = $e->getMessage();
            if ($e->details) {
                $msg .= ' (' . implode(', ', $e->details) . ')';
            }
            flash('error', $msg);
            $this->redirect('/booking/options');
        } catch (BookingException $e) {
            flash('error', $e->getMessage());
            $this->redirect('/booking/options');
        }
        $this->saveDraft($draft);
        $_SESSION['booking_held_once'] = true;
        $this->redirect('/booking/passengers');
    }

    /* ------------------------------------------------------------------ Step 3: passengers */

    public function passengers(): void
    {
        $draft = $this->requireHeldDraft();
        $quote = BookingService::quoteDraft($draft);
        $pax = $draft['criteria']['pax'];
        $types = array_merge(array_fill(0, (int) $pax['adults'], 'adult'), array_fill(0, (int) $pax['children'], 'child'), array_fill(0, (int) $pax['infants'], 'infant'));
        $user = $this->currentUser();
        $old = $_SESSION['checkout_old'] ?? [];
        $errors = $_SESSION['checkout_errors'] ?? [];
        unset($_SESSION['checkout_old'], $_SESSION['checkout_errors']);

        $travelDates = array_values(array_filter(array_map(
            static fn (array $flight): string => substr((string) ($flight['departure_at'] ?? ''), 0, 10),
            $quote['flights']
        )));
        $travelDate = $travelDates ? min($travelDates) : gmdate('Y-m-d');
        $prefill = [
            0 => [
                'title' => 'Mr', 'first_name' => $user['first_name'] ?? '', 'last_name' => $user['last_name'] ?? '',
                'date_of_birth' => $user['date_of_birth'] ?? '', 'nationality' => $user['nationality'] ?? '',
            ],
        ];
        $passportSavingEnabled = $user !== null && SensitiveData::isConfigured();
        if ($passportSavingEnabled) {
            $savedDocument = SavedTravelDocument::findValidForUser((int) $user['id'], $travelDate);
            if ($savedDocument) {
                $prefill[0] = array_merge($prefill[0], [
                    'nationality' => $savedDocument['nationality'] ?? $prefill[0]['nationality'],
                    'passport_number' => $savedDocument['passport_number'],
                    'passport_expiry' => $savedDocument['passport_expiry'],
                    'passport_country' => $savedDocument['passport_country'],
                ]);
            }
        }
        $international = false;
        foreach ($quote['flights'] as $f) {
            $international = $international || (bool) $f['is_international'];
        }

        $this->view('passenger/booking/passengers', [
            'title'        => 'Passenger details',
            'step'         => 2,
            'draft'        => $draft,
            'quote'        => $quote,
            'types'        => $types,
            'old'          => $old,
            'prefill'      => $prefill,
            'passportSavingEnabled' => $passportSavingEnabled,
            'errors'       => $errors,
            'international' => $international,
            'contact'      => [
                'email' => $old['contact_email'] ?? ($draft['contact']['email'] ?: ($user['email'] ?? '')),
                'phone' => $old['contact_phone'] ?? ($draft['contact']['phone'] ?: ($user['phone'] ?? '')),
            ],
            'jsConfig'     => $this->jsConfig($draft, $quote, false),
            'bodyClass'    => 'page-checkout',
        ]);
    }

    public function savePassengers(): void
    {
        $draft = $this->requireHeldDraft();
        $result = BookingService::validatePassengers($draft, $_POST);
        $user = $this->currentUser();
        if ($result['save_passport']) {
            if (!$user || !SensitiveData::isConfigured()) {
                $result['errors']['save_passport'] = 'Passport saving is not available for this account right now.';
            } else {
                $accountNameMatches = isset($result['passengers'][0])
                    && strcasecmp(trim((string) $result['passengers'][0]['first_name']), trim((string) $user['first_name'])) === 0
                    && strcasecmp(trim((string) $result['passengers'][0]['last_name']), trim((string) $user['last_name'])) === 0;
                if (!$accountNameMatches) {
                    $result['errors']['save_passport'] = 'Only the account holder’s passport can be saved. Update the first passenger name or uncheck this option.';
                }
            }
            $result['ok'] = $result['errors'] === [];
        }
        if (!$result['ok']) {
            $_SESSION['checkout_errors'] = $result['errors'];
            $_SESSION['checkout_old'] = $_POST;
            flash('error', 'Please correct the highlighted passenger details.');
            $this->redirect('/booking/passengers');
        }
        $draft['passengers'] = $result['passengers'];
        $draft['contact'] = $result['contact'];
        $draft['save_passport'] = $result['save_passport'];
        if (!empty($_SESSION['user_id'])) {
            $draft['user_id'] = (int) $_SESSION['user_id'];
        }
        $this->saveDraft($draft);
        $this->redirect('/booking/payment');
    }

    /* ------------------------------------------------------------------ Step 4: payment */

    public function payment(): void
    {
        $draft = $this->requireHeldDraft();
        if (empty($draft['passengers']) || count($draft['passengers']) !== BookingService::paxCount($draft)) {
            flash('info', 'Please add passenger details first.');
            $this->redirect('/booking/passengers');
        }
        $quote = BookingService::quoteDraft($draft);
        $user = $this->currentUser();
        if ($user) {
            try {
                StripeService::removeExpiredSavedMethods($user);
            } catch (PaymentProviderException $e) {
                flash('warning', $e->getMessage());
            }
        }
        $rate = max(1, (int) setting('points_per_usd_redeem', 100));
        $pointsNeeded = (int) ceil($quote['grand_total_cents'] * $rate / 100);
        $errors = $_SESSION['checkout_errors'] ?? [];
        unset($_SESSION['checkout_errors']);
        $stripeReturn = !empty($_GET['payment_intent_client_secret']);
        $stripeActive = StripeService::hasAnyKey() || $stripeReturn;
        $stripeError = null;
        $stripeIntent = null;
        $stripePublishableKey = '';
        if ($stripeActive) {
            if (!$stripeReturn) {
                try {
                    $stripePublishableKey = StripeService::publishableKey();
                    $stripeIntent = StripeService::createPaymentIntent(
                        (int) $quote['grand_total_cents'],
                        (string) $draft['hold_token'],
                        $user
                    );
                } catch (PaymentProviderException $e) {
                    $stripeError = $e->getMessage();
                }
            } else {
                try {
                    $stripePublishableKey = StripeService::publishableKey();
                } catch (PaymentProviderException $e) {
                    $stripeError = $e->getMessage();
                }
            }
        }

        $this->view('passenger/booking/payment', [
            'title'        => 'Payment',
            'step'         => 3,
            'draft'        => $draft,
            'quote'        => $quote,
            'user'         => $user,
            'pointsNeeded' => $pointsNeeded,
            'pointsRate'   => $rate,
            'errors'       => $errors,
            'stripeActive' => $stripeActive,
            'stripeError'  => $stripeError,
            'stripeIntent' => $stripeIntent,
            'stripePublishableKey' => $stripePublishableKey,
            'savedPaymentMethods' => $user ? SavedPaymentMethod::forUser((int) $user['id']) : [],
            'jsConfig'     => $this->jsConfig($draft, $quote, false),
            'bodyClass'    => 'page-checkout',
        ]);
    }

    public function pay(): void
    {
        $draft = $this->requireHeldDraft();
        if (empty($draft['passengers']) || count($draft['passengers']) !== BookingService::paxCount($draft)) {
            flash('info', 'Please add passenger details first.');
            $this->redirect('/booking/passengers');
        }
        $user = $this->currentUser();
        try {
            $booking = BookingService::finalize($draft, $_POST, $user);
            $this->redirect('/booking/confirmation/' . $booking['pnr']);
        } catch (SeatUnavailableException $e) {
            // Seats were lost: restart seat selection.
            $draft = $this->draft() ?? $draft;
            $draft = BookingService::rearmDraft($draft, true);
            $this->saveDraft($draft);
            unset($_SESSION['booking_held_once']);
            $msg = $e->getMessage();
            if ($e->details) {
                $msg .= ' (' . implode(', ', $e->details) . ')';
            }
            flash('error', $msg);
            $this->redirect('/booking/options');
        } catch (PaymentDeclinedException $e) {
            $_SESSION['checkout_errors'] = ['payment' => $e->getMessage()] + array_combine(array_map(fn ($i) => 'field_' . $i, array_keys($e->details)), $e->details);
            flash('error', $e->getMessage());
            $this->redirect('/booking/payment');
        } catch (BookingException $e) {
            if ($e->bookingCode === 'expired') {
                $draft = BookingService::rearmDraft($this->draft() ?? $draft, true);
                $this->saveDraft($draft);
                unset($_SESSION['booking_held_once']);
                flash('error', $e->getMessage());
                $this->redirect('/booking/options');
            }
            $_SESSION['checkout_errors'] = ['payment' => $e->getMessage()];
            flash('error', $e->getMessage());
            $this->redirect('/booking/payment');
        }
    }

    public function prepareStripeIntent(): void
    {
        $draft = $this->requireHeldDraft();
        $user = $this->currentUser();
        $quote = BookingService::quoteDraft($draft);
        $intentId = $this->input('payment_intent_id', '');
        $saveMethodInput = $this->input('save_payment_method', '');
        $savedMethodInput = $this->input('saved_payment_method', '');
        try {
            $prepared = StripeService::preparePaymentIntent(
                is_scalar($intentId) ? (string) $intentId : '',
                (int) $quote['grand_total_cents'],
                (string) $draft['hold_token'],
                $user,
                is_scalar($saveMethodInput) && (string) $saveMethodInput === '1',
                is_scalar($savedMethodInput) ? (string) $savedMethodInput : ''
            );
            $this->json(['ok' => true] + $prepared);
        } catch (PaymentProviderException $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /* ------------------------------------------------------------------ Confirmation */

    private function canViewBooking(string $pnr): bool
    {
        $pnr = strtoupper($pnr);
        if (!empty($_SESSION[BookingService::ACCESS_KEY][$pnr]) || !empty($_SESSION['manage_access'][$pnr])) {
            return true;
        }
        $user = $this->currentUser();
        if ($user) {
            $booking = Booking::findByPnr($pnr);
            if ($booking && (int) $booking['user_id'] === (int) $user['id']) {
                return true;
            }
        }
        return false;
    }

    public function confirmation(string $pnr): void
    {
        $pnr = strtoupper($pnr);
        if (!$this->canViewBooking($pnr)) {
            flash('info', 'Look up your booking with your PNR and last name to view it.');
            $this->redirect('/manage');
        }
        $booking = Booking::findByPnr($pnr);
        if (!$booking) {
            flash('error', 'We could not find that booking.');
            $this->redirect('/manage');
        }
        $details = Booking::details((int) $booking['id']);
        $lastEmail = null;
        $logFile = config('paths.logs') . '/mail.log';
        if (is_file($logFile)) {
            foreach (array_reverse(file($logFile, FILE_IGNORE_NEW_LINES) ?: []) as $line) {
                if (str_contains($line, 'to=' . $details['contact_email']) && str_contains($line, $details['pnr'])) {
                    preg_match('/file=(\S+)/', $line, $m);
                    $lastEmail = $m[1] ?? null;
                    break;
                }
            }
        }
        $this->view('passenger/booking/confirmation', [
            'title'     => 'Booking confirmed — ' . $details['pnr'],
            'booking'   => $details,
            'emailFile' => $lastEmail,
            'bodyClass' => 'page-checkout',
        ]);
    }

    public function calendar(string $pnr): void
    {
        $pnr = strtoupper($pnr);
        if (!$this->canViewBooking($pnr)) {
            http_response_code(403);
            exit('Forbidden');
        }
        $booking = Booking::findByPnr($pnr);
        if (!$booking) {
            http_response_code(404);
            exit('Not found');
        }
        $details = Booking::details((int) $booking['id']);
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="orbital-' . $pnr . '.ics"');
        echo Booking::buildIcs($details);
        exit;
    }

    /** Abandon the checkout draft and release any held seats. */
    public function abandon(): void
    {
        $this->releaseDraft();
        flash('info', 'Checkout cancelled — any held seats have been released.');
        $params = $this->searchParams();
        if ($params) {
            $this->redirect('/flights/search', $params);
        }
        $this->redirect('/');
    }

    /* ------------------------------------------------------------------ Promo code API */

    public function apiPromo(): void
    {
        $draft = $this->draft();
        if (!$draft || empty($draft['flights'])) {
            $this->json(['ok' => false, 'message' => 'Your checkout session has expired.'], 409);
            return;
        }
        $code = strtoupper(trim((string) $this->input('code', '')));
        $check = BookingService::checkPromo($draft, $code);
        if (!$check['ok']) {
            $this->json(['ok' => false, 'message' => $check['message']]);
            return;
        }
        $without = BookingService::quoteDraft(['promo_code' => null] + $draft, false);
        $with = BookingService::quoteDraft(['promo_code' => $code] + $draft, true);
        $promo = $check['promo'];
        $this->json([
            'ok'          => true,
            'message'     => $check['message'],
            'code'        => $promo['code'],
            'description' => $promo['description'],
            'promo'       => [
                'id' => (int) $promo['id'], 'code' => $promo['code'], 'type' => $promo['discount_type'],
                'value' => (float) $promo['discount_value'], 'max_discount' => $promo['max_discount'] !== null ? (float) $promo['max_discount'] : null,
                'min_spend' => (float) $promo['min_spend'],
            ],
            'discount_cents'  => $with['discount_total_cents'],
            'grand_total_cents' => $with['grand_total_cents'],
            'base_without_promo_cents' => $without['grand_total_cents'],
        ]);
    }

    /* ------------------------------------------------------------------ JS config */

    private function jsConfig(array $draft, array $quote, bool $includeSeatMaps = true): array
    {
        $cfg = PricingService::configForJs();
        $legs = [];
        $seatCount = BookingService::seatsNeeded($draft);
        foreach ($draft['flights'] as $i => $fid) {
            $f = $quote['flights'][$i] ?? null;
            if (!$f) {
                continue;
            }
            $legs[] = [
                'index'           => $i,
                'flightId'        => (int) $fid,
                'flightNo'        => $f['flight_no'],
                'origin'          => $f['origin_iata'],
                'destination'     => $f['destination_iata'],
                'originCity'      => $f['origin_city'],
                'destinationCity' => $f['destination_city'],
                'departureAt'     => $f['departure_at'],
                'baseCents'       => (int) round(((float) $f['base_fare']) * 100),
                'isInternational' => (bool) $f['is_international'],
            ];
        }
        $seats = [];
        foreach ($draft['seats'] ?? [] as $i => $list) {
            $seats[] = array_map(fn ($s) => ['seat' => $s['seat'], 'type' => $s['type']], $list);
        }
        $promo = null;
        if (!empty($quote['promo'])) {
            $promo = [
                'id' => (int) $quote['promo']['id'], 'code' => $quote['promo']['code'], 'type' => $quote['promo']['type'],
                'value' => (float) $quote['promo']['value'], 'max_discount' => $quote['promo']['max_discount'], 'min_spend' => (float) $quote['promo']['min_spend'],
            ];
        }
        $cfg['holdExpiresAt'] = (int) $draft['hold_expires_at'];
        $cfg['serverNow'] = time();
        $cfg['draft'] = [
            'legs'         => $legs,
            'fareFamilyId' => (int) $quote['family']['id'],
            'pax'          => $draft['criteria']['pax'],
            'seats'        => $seats,
            'seatsNeeded'  => $seatCount,
            'ancillaries'  => (object) ($draft['ancillaries'] ?: []),
            'promo'        => $promo,
            'promoCode'    => $draft['promo_code'] ?? null,
        ];
        $cfg['routes'] = [
            'promo'   => url('/api/promo'),
            'options' => url('/booking/options'),
            'search'  => url('/flights/search'),
        ];
        $cfg['searchParams'] = $this->searchParams();
        return $cfg;
    }
}
