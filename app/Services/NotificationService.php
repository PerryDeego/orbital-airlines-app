<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Mailer;
use App\Core\View;
use App\Models\Booking;

/**
 * Transactional notifications (FR-3.4, FR-4.3). Emails are queued as .eml files
 * in storage/outbox; booking confirmation includes the e-ticket receipt and an
 * RFC 5545 calendar invite (.ics).
 */
final class NotificationService
{
    public static function sendBookingConfirmation(array $booking): bool
    {
        $html = self::render('emails/booking_confirmation', ['booking' => $booking, 'manageUrl' => self::absoluteUrl('/manage')]);
        $ics = Booking::buildIcs($booking);
        $path = Mailer::send(
            $booking['contact_email'],
            'Booking confirmed — PNR ' . $booking['pnr'] . ' | Orbital Airlines',
            $html,
            [['name' => 'orbital-' . $booking['pnr'] . '.ics', 'mime' => 'text/calendar; method=PUBLISH', 'content' => $ics]]
        );
        return $path !== '';
    }

    public static function sendCancellation(array $booking, array $refund, string $voucherCode = ''): bool
    {
        $html = self::render('emails/booking_cancelled', ['booking' => $booking, 'refund' => $refund, 'voucherCode' => $voucherCode]);
        return Mailer::send(
            $booking['contact_email'],
            'Booking cancelled — PNR ' . $booking['pnr'] . ' | Orbital Airlines',
            $html
        ) !== '';
    }

    public static function sendItineraryChange(array $booking, string $summary): bool
    {
        $html = self::render('emails/booking_changed', ['booking' => $booking, 'summary' => $summary, 'manageUrl' => self::absoluteUrl('/manage')]);
        $ics = Booking::buildIcs($booking);
        return Mailer::send(
            $booking['contact_email'],
            'Your itinerary has changed — PNR ' . $booking['pnr'] . ' | Orbital Airlines',
            $html,
            [['name' => 'orbital-' . $booking['pnr'] . '-updated.ics', 'mime' => 'text/calendar; method=PUBLISH', 'content' => $ics]]
        ) !== '';
    }

    public static function sendFlightDisruption(array $booking, array $flight, string $summary): bool
    {
        $manageUrl = self::absoluteUrl('/manage', ['pnr' => (string) $booking['pnr']]);
        $html = self::render('emails/flight_disruption', [
            'booking' => $booking,
            'flight' => $flight,
            'summary' => $summary,
            'manageUrl' => $manageUrl,
        ]);
        return Mailer::send(
            (string) $booking['contact_email'],
            'Travel update for flight ' . $flight['flight_no'] . ' | Orbital Airlines',
            $html
        ) !== '';
    }

    private static function render(string $template, array $data): string
    {
        ob_start();
        View::partial($template, $data);
        return (string) ob_get_clean();
    }

    public static function absoluteUrl(string $path, array $params = []): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return ($https ? 'https://' : 'http://') . $host . url($path, $params);
    }
}
