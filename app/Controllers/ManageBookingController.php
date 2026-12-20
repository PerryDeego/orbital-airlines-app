<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Booking;
use App\Models\Flight;
use App\Models\PromoCode;
use App\Services\BookingException;
use App\Services\BookingService;
use App\Services\CheckInService;
use App\Services\PaymentDeclinedException;
use App\Services\RefundService;

/**
 * Manage My Booking (FR-4): retrieve by PNR + last name, view itinerary, change flights,
 * cancel with jurisdiction-aware refund quote and online check-in entry points.
 */
final class ManageBookingController extends Controller
{
    public const ACCESS_KEY = 'manage_access';

    private function rememberAccess(string $pnr): void
    {
        $_SESSION[self::ACCESS_KEY][strtoupper($pnr)] = true;
    }

    /** Load a booking the visitor is allowed to see, or redirect with an explanation. */
    private function authorize(string $pnr): array
    {
        $pnr = strtoupper(trim($pnr));
        $booking = Booking::findByPnr($pnr);
        if (!$booking) {
            flash('error', 'We could not find a booking with reference ' . $pnr . '.');
            $this->redirect('/manage');
        }
        $allowed = !empty($_SESSION[self::ACCESS_KEY][$pnr]);
        if (!$allowed) {
            $user = $this->currentUser();
            if ($user && (int) $booking['user_id'] === (int) $user['id']) {
                $allowed = true;
                $this->rememberAccess($pnr);
            }
        }
        if (!$allowed) {
            flash('info', 'Please verify your booking reference and last name to manage this trip.');
            $this->redirect('/manage', ['pnr' => $pnr]);
        }
        return $booking;
    }

    public function index(): void
    {
        $this->view('passenger/manage/lookup', [
            'title' => 'Manage my booking',
            'pnr'   => strtoupper(trim((string) ($_GET['pnr'] ?? ''))),
        ]);
    }

    public function lookup(): void
    {
        $pnr = strtoupper(trim((string) $this->input('pnr', '')));
        $lastName = trim((string) $this->input('last_name', ''));
        if (!preg_match('/^[A-Z0-9]{6}$/', $pnr) || $lastName === '') {
            flash('error', 'Enter your 6-character booking reference (PNR) and the lead passenger\'s last name.');
            $this->redirect('/manage', ['pnr' => $pnr]);
        }
        $booking = Booking::findByPnrAndLastName($pnr, $lastName);
        if (!$booking) {
            flash('error', 'No booking matches that reference and last name. Check your confirmation email and try again.');
            $this->redirect('/manage', ['pnr' => $pnr]);
        }
        $this->rememberAccess($pnr);
        $this->redirect('/manage/' . $pnr);
    }

    public function show(string $pnr): void
    {
        $booking = $this->authorize($pnr);
        $details = Booking::details((int) $booking['id']);
        $segments = CheckInService::segmentStatus($details);
        $first = $details['segments'][0] ?? null;
        $departed = !$first || $first['departure_at'] <= gmdate('Y-m-d H:i:s');
        $hasPasses = !empty($details['boarding_passes']);
        $canManage = in_array($details['status'], ['confirmed', 'checked_in'], true) && !$departed;
        $canCancel = in_array($details['status'], ['confirmed', 'checked_in'], true) && !$departed && !$hasPasses;
        $canChange = $details['status'] === 'confirmed' && !$departed;
        $anyCheckInOpen = false;
        foreach ($segments as $seg) {
            if ($seg['window']['state'] === 'open' && !$seg['all_checked']) {
                $anyCheckInOpen = true;
            }
        }
        $this->view('passenger/manage/show', [
            'title'    => 'Booking ' . $details['pnr'],
            'booking'  => $details,
            'segments' => $segments,
            'canManage' => $canManage,
            'canCancel' => $canCancel,
            'canChange' => $canChange,
            'anyCheckInOpen' => $anyCheckInOpen,
            'hasPasses' => $hasPasses,
        ]);
    }

    /* ------------------------------------------------------------------ Change flight */

    public function changeForm(string $pnr): void
    {
        $booking = $this->authorize($pnr);
        $details = Booking::details((int) $booking['id']);
        $segments = $details['segments'];
        $now = gmdate('Y-m-d H:i:s');
        $eligible = array_values(array_filter($segments, fn ($s) => $s['departure_at'] > $now));
        if ($details['status'] !== 'confirmed' || !$eligible || ($segments[0]['departure_at'] ?? '') <= $now) {
            flash('error', $details['status'] === 'checked_in'
                ? 'Checked-in bookings cannot be changed online. Please contact support.'
                : 'This booking can no longer be changed online.');
            $this->redirect('/manage/' . $details['pnr']);
        }
        $selectedId = (int) ($_GET['segment'] ?? $eligible[0]['segment_id']);
        $selected = null;
        foreach ($eligible as $s) {
            if ((int) $s['segment_id'] === $selectedId) {
                $selected = $s;
            }
        }
        if (!$selected) {
            $selected = $eligible[0];
        }
        $paxCount = count($details['passengers']);
        $requiredSeats = 0;
        foreach ($details['passengers'] as $p) {
            if ($p['passenger_type'] !== 'infant') {
                $requiredSeats++;
            }
        }
        // Alternatives on the same route: from 1 day before to 7 days after the original departure.
        $after = gmdate('Y-m-d H:i:s', strtotime($selected['departure_at'] . ' -1 day'));
        $before = gmdate('Y-m-d H:i:s', strtotime($selected['departure_at'] . ' +7 days'));
        $after = max($after, $now);
        $alternatives = Flight::alternativesForSegment((int) $selected['route_id'], (int) $selected['flight_id'], $after, $before, (string) $selected['cabin_class'], $requiredSeats);
        // Decorate with adult fares for the current fare family multiplier.
        $mult = (float) $selected['fare_multiplier'];
        foreach ($alternatives as &$alt) {
            $alt['adult_fare_cents'] = (int) round(((float) $alt['base_fare']) * 100 * $mult);
        }
        unset($alt);

        $this->view('passenger/manage/change', [
            'title'         => 'Change flight — ' . $details['pnr'],
            'booking'       => $details,
            'eligible'      => $eligible,
            'selected'      => $selected,
            'alternatives'  => $alternatives,
            'paxCount'      => $paxCount,
            'changeFeeCents' => BookingService::changeFeeCents(
                (float) $selected['change_fee'],
                $paxCount,
                $selected['flight_status'] === 'cancelled'
            ),
            'errors'        => $_SESSION['change_errors'] ?? [],
            'old'           => $_SESSION['change_old'] ?? [],
        ]);
        unset($_SESSION['change_errors'], $_SESSION['change_old']);
    }

    public function changeSubmit(string $pnr): void
    {
        $booking = $this->authorize($pnr);
        $segmentId = (int) $this->input('segment_id', 0);
        $newFlightId = (int) $this->input('new_flight_id', 0);
        if ($newFlightId <= 0) {
            flash('error', 'Choose a replacement flight first.');
            $this->redirect('/manage/' . $booking['pnr'] . '/change', ['segment' => $segmentId]);
        }
        try {
            $result = BookingService::changeFlight((int) $booking['id'], $segmentId, $newFlightId, $_POST, (string) $booking['contact_email']);
            flash('success', 'Itinerary updated. ' . $result['summary'] . ' A confirmation email has been sent.');
            $this->redirect('/manage/' . $booking['pnr']);
        } catch (PaymentDeclinedException $e) {
            $_SESSION['change_errors'] = ['payment' => $e->getMessage()];
            $_SESSION['change_old'] = ['new_flight_id' => $newFlightId];
            flash('error', $e->getMessage());
            $this->redirect('/manage/' . $booking['pnr'] . '/change', ['segment' => $segmentId]);
        } catch (BookingException $e) {
            $_SESSION['change_errors'] = ['form' => $e->getMessage()];
            $_SESSION['change_old'] = ['new_flight_id' => $newFlightId];
            flash('error', $e->getMessage());
            $this->redirect('/manage/' . $booking['pnr'] . '/change', ['segment' => $segmentId]);
        }
    }

    /* ------------------------------------------------------------------ Cancellation & refunds */

    public function cancelForm(string $pnr): void
    {
        $booking = $this->authorize($pnr);
        $details = Booking::details((int) $booking['id']);
        $first = $details['segments'][0] ?? null;
        $now = gmdate('Y-m-d H:i:s');
        if (!in_array($details['status'], ['confirmed', 'checked_in'], true) || !$first || $first['departure_at'] <= $now) {
            flash('error', 'This booking can no longer be cancelled online.');
            $this->redirect('/manage/' . $details['pnr']);
        }
        if (!empty($details['boarding_passes'])) {
            flash('error', 'Boarding passes have already been issued for this booking. Please contact support to cancel.');
            $this->redirect('/manage/' . $details['pnr']);
        }
        $paxCount = count($details['passengers']);
        $quoteOriginal = RefundService::quote($details, $details['segments'], $paxCount, 'original');
        $quoteVoucher = RefundService::quote($details, $details['segments'], $paxCount, 'voucher');
        $this->view('passenger/manage/cancel', [
            'title'         => 'Cancel booking — ' . $details['pnr'],
            'booking'       => $details,
            'quoteOriginal' => $quoteOriginal,
            'quoteVoucher'  => $quoteVoucher,
            'paxCount'      => $paxCount,
        ]);
    }

    public function cancelSubmit(string $pnr): void
    {
        $booking = $this->authorize($pnr);
        if (!$this->input('confirm_cancel')) {
            flash('error', 'Please tick the box to confirm you want to cancel this booking.');
            $this->redirect('/manage/' . $booking['pnr'] . '/cancel');
        }
        $method = (string) $this->input('refund_method', 'original');
        $reason = (string) $this->input('reason', '');
        try {
            $result = BookingService::cancel((int) $booking['id'], $method, $reason, (string) $booking['contact_email']);
            $refund = $result['refund'];
            $msg = 'Booking ' . $booking['pnr'] . ' has been cancelled. Refund: $' . number_format($refund['refund_cents'] / 100, 2);
            if ($result['voucher_code'] !== '') {
                $msg .= ' issued as travel voucher ' . $result['voucher_code'];
            }
            $msg .= '. ' . $refund['rule_applied'] . '.';
            flash('success', $msg);
            $this->redirect('/manage/' . $booking['pnr']);
        } catch (BookingException $e) {
            flash('error', $e->getMessage());
            $this->redirect('/manage/' . $booking['pnr'] . '/cancel');
        }
    }
}
