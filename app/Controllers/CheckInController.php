<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Booking;
use App\Services\BookingException;
use App\Services\CheckInService;
use App\Services\NotificationService;
use App\Services\RefundService;

/**
 * Online check-in (FR-5.1 – FR-5.3) and printable boarding passes with barcodes.
 */
final class CheckInController extends Controller
{
    private function authorize(string $pnr): array
    {
        $pnr = strtoupper(trim($pnr));
        $booking = Booking::findByPnr($pnr);
        if (!$booking) {
            flash('error', 'We could not find a booking with reference ' . $pnr . '.');
            $this->redirect('/manage');
        }
        $allowed = !empty($_SESSION[ManageBookingController::ACCESS_KEY][$pnr]);
        if (!$allowed) {
            $user = $this->currentUser();
            if ($user && (int) $booking['user_id'] === (int) $user['id']) {
                $allowed = true;
                $_SESSION[ManageBookingController::ACCESS_KEY][$pnr] = true;
            }
        }
        if (!$allowed) {
            flash('info', 'Please verify your booking reference and last name first.');
            $this->redirect('/manage', ['pnr' => $pnr]);
        }
        return $booking;
    }

    public function form(string $pnr): void
    {
        $booking = $this->authorize($pnr);
        $details = Booking::details((int) $booking['id']);
        $segments = CheckInService::segmentStatus($details);
        $selectedId = (int) ($_GET['segment'] ?? 0);
        $openSegments = array_values(array_filter($segments, fn ($s) => $s['window']['state'] === 'open'));
        $selected = null;
        foreach ($openSegments as $s) {
            if ((int) $s['segment_id'] === $selectedId) {
                $selected = $s;
            }
        }
        if (!$selected && $openSegments) {
            foreach ($openSegments as $s) {
                if (!$s['all_checked']) {
                    $selected = $s;
                    break;
                }
            }
            $selected = $selected ?? $openSegments[0];
        }
        $this->view('passenger/checkin/form', [
            'title'    => 'Online check-in — ' . $details['pnr'],
            'booking'  => $details,
            'segments' => $segments,
            'openSegments' => $openSegments,
            'selected' => $selected,
            'errors'   => $_SESSION['checkin_errors'] ?? [],
            'old'      => $_SESSION['checkin_old'] ?? [],
            'info'     => $_SESSION['checkin_info'] ?? null,
        ]);
        unset($_SESSION['checkin_errors'], $_SESSION['checkin_old'], $_SESSION['checkin_info']);
    }

    public function submit(string $pnr): void
    {
        $booking = $this->authorize($pnr);
        $segmentId = (int) $this->input('segment_id', 0);
        $inputs = is_array($_POST['pax'] ?? null) ? $_POST['pax'] : [];
        try {
            $result = CheckInService::checkIn((int) $booking['id'], $segmentId, $inputs, (string) $booking['contact_email']);
            if ($result['segments_complete']) {
                flash('success', 'Check-in complete! All boarding passes are ready — print or save them before you travel.');
            } else {
                flash('success', 'Check-in confirmed for this flight. Your boarding pass(es) are ready.');
            }
            $this->redirect('/manage/' . $booking['pnr'] . '/boarding-passes');
        } catch (BookingException $e) {
            if ($e->bookingCode === 'validation') {
                $_SESSION['checkin_errors'] = $e->details;
                $_SESSION['checkin_old'] = $inputs;
            }
            flash('error', $e->details ? implode(' ', array_slice($e->details, 0, 3)) : $e->getMessage());
            $this->redirect('/manage/' . $booking['pnr'] . '/checkin', ['segment' => $segmentId]);
        }
    }

    public function boardingPasses(string $pnr): void
    {
        $booking = $this->authorize($pnr);
        $details = Booking::details((int) $booking['id']);
        $passes = CheckInService::boardingPasses((int) $booking['id']);
        if (!$passes) {
            flash('info', 'No boarding passes have been issued yet. Check in online first.');
            $this->redirect('/manage/' . $booking['pnr'] . '/checkin');
        }
        $this->view('passenger/checkin/boarding_passes', [
            'title'   => 'Boarding passes — ' . $details['pnr'],
            'booking' => $details,
            'passes'  => $passes,
        ], 'passenger/layouts/print');
    }

    /** Email boarding passes to the booking contact. */
    public function emailPasses(string $pnr): void
    {
        $booking = $this->authorize($pnr);
        $details = Booking::details((int) $booking['id']);
        $passes = CheckInService::boardingPasses((int) $booking['id']);
        if ($passes) {
            $rows = '';
            foreach ($passes as $bp) {
                $rows .= '<tr><td>' . e($bp['first_name'] . ' ' . $bp['last_name']) . '</td><td>' . e($bp['flight_no']) . '</td><td>' . e($bp['origin_iata'] . ' → ' . $bp['destination_iata']) . '</td><td>' . e($bp['seat_number']) . '</td><td>' . e($bp['boarding_group']) . '</td></tr>';
            }
            $html = '<p>Hello,</p><p>Your Orbital Airlines boarding passes for PNR <strong>' . e($details['pnr']) . '</strong> are listed below. Open them on your phone when you reach the gate:</p>'
                . '<table border="1" cellpadding="6" cellspacing="0" style="border-collapse:collapse;font-family:Arial;font-size:13px"><tr style="background:#eef2f8"><th>Passenger</th><th>Flight</th><th>Route</th><th>Seat</th><th>Boarding group</th></tr>' . $rows . '</table>'
                . '<p><a href="' . e(NotificationService::absoluteUrl('/manage/' . $details['pnr'] . '/boarding-passes')) . '">View &amp; print boarding passes</a> (sign in or verify with your PNR and last name).</p>';
            \App\Core\Mailer::send($details['contact_email'], 'Boarding passes — PNR ' . $details['pnr'] . ' | Orbital Airlines', $html);
            flash('success', 'Boarding passes emailed to ' . $details['contact_email'] . '.');
        }
        $this->redirect('/manage/' . $booking['pnr'] . '/boarding-passes');
    }
}
