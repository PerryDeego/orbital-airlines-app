<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Booking
{
    private const SEGMENT_SELECT = 'SELECT s.*, s.id AS segment_id, f.flight_no, f.departure_at, f.arrival_at, f.status AS flight_status, f.delay_minutes, f.gate, f.terminal,
                f.base_fare, f.route_id, f.aircraft_id, r.origin_id, r.destination_id, r.duration_minutes, r.is_international,
                ao.iata AS origin_iata, ao.city AS origin_city, ao.name AS origin_name, ao.country AS origin_country, ao.country_code AS origin_country_code,
                ad.iata AS destination_iata, ad.city AS destination_city, ad.name AS destination_name, ad.country AS destination_country, ad.country_code AS destination_country_code,
                ac.name AS aircraft_name, ac.code AS aircraft_code,
                ff.code AS fare_code, ff.name AS fare_name, ff.cabin_class, ff.price_multiplier AS fare_multiplier, ff.refundable, ff.refund_fee, ff.change_fee,
                ff.checked_baggage_kg, ff.checked_baggage_pieces, ff.hand_baggage_kg, ff.lounge_included AS fare_lounge_included
            FROM booking_segments s
            JOIN flights f ON f.id = s.flight_id
            JOIN routes r ON r.id = f.route_id
            JOIN airports ao ON ao.id = r.origin_id
            JOIN airports ad ON ad.id = r.destination_id
            JOIN aircraft ac ON ac.id = f.aircraft_id
            JOIN fare_families ff ON ff.id = s.fare_family_id';

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM bookings WHERE id = ?', [$id]);
    }

    public static function findByPnr(string $pnr): ?array
    {
        return Database::fetch('SELECT * FROM bookings WHERE pnr = ?', [strtoupper(trim($pnr))]);
    }

    public static function findByPnrAndLastName(string $pnr, string $lastName): ?array
    {
        return Database::fetch(
            'SELECT b.* FROM bookings b WHERE b.pnr = ? AND EXISTS (
                SELECT 1 FROM booking_passengers p WHERE p.booking_id = b.id AND LOWER(p.last_name) = LOWER(?)
             ) LIMIT 1',
            [strtoupper(trim($pnr)), trim($lastName)]
        );
    }

    public static function segments(int $bookingId): array
    {
        return Database::fetchAll(self::SEGMENT_SELECT . ' WHERE s.booking_id = ? ORDER BY s.leg_index ASC, s.id ASC', [$bookingId]);
    }

    public static function segment(int $segmentId): ?array
    {
        return Database::fetch(self::SEGMENT_SELECT . ' WHERE s.id = ?', [$segmentId]);
    }

    public static function passengers(int $bookingId): array
    {
        return Database::fetchAll('SELECT * FROM booking_passengers WHERE booking_id = ? ORDER BY FIELD(passenger_type, "adult", "child", "infant"), id', [$bookingId]);
    }

    public static function seats(int $bookingId): array
    {
        return Database::fetchAll(
            'SELECT bs.*, p.first_name, p.last_name, p.passenger_type, s.leg_index
             FROM booking_seats bs JOIN booking_passengers p ON p.id = bs.passenger_id JOIN booking_segments s ON s.id = bs.segment_id
             WHERE bs.booking_id = ? ORDER BY s.leg_index, bs.seat_number',
            [$bookingId]
        );
    }

    public static function ancillaries(int $bookingId): array
    {
        return Database::fetchAll('SELECT * FROM booking_ancillaries WHERE booking_id = ? ORDER BY id', [$bookingId]);
    }

    public static function payments(int $bookingId): array
    {
        return Database::fetchAll('SELECT * FROM payments WHERE booking_id = ? ORDER BY id', [$bookingId]);
    }

    public static function tickets(int $bookingId): array
    {
        return Database::fetchAll(
            'SELECT t.*, p.first_name, p.last_name, p.passenger_type, s.leg_index, f.flight_no
             FROM tickets t JOIN booking_passengers p ON p.id = t.passenger_id JOIN booking_segments s ON s.id = t.segment_id JOIN flights f ON f.id = s.flight_id
             WHERE t.booking_id = ? ORDER BY t.id',
            [$bookingId]
        );
    }

    public static function refunds(int $bookingId): array
    {
        return Database::fetchAll('SELECT * FROM refunds WHERE booking_id = ? ORDER BY id DESC', [$bookingId]);
    }

    public static function boardingPasses(int $bookingId): array
    {
        return Database::fetchAll(
            'SELECT bp.*, p.first_name, p.last_name, p.passenger_type, p.title, s.leg_index, s.flight_id,
                    f.flight_no, f.departure_at, f.arrival_at, f.gate, f.terminal, f.delay_minutes, f.status AS flight_status,
                    r.duration_minutes, ao.iata AS origin_iata, ao.city AS origin_city, ad.iata AS destination_iata, ad.city AS destination_city,
                    ac.name AS aircraft_name, ff.name AS fare_name, ff.cabin_class,
                    (SELECT bp2.booking_id FROM boarding_passes bp2 WHERE bp2.id = bp.id) AS _x
             FROM boarding_passes bp
             JOIN booking_passengers p ON p.id = bp.passenger_id
             JOIN booking_segments s ON s.id = bp.segment_id
             JOIN flights f ON f.id = bp.flight_id
             JOIN routes r ON r.id = f.route_id
             JOIN airports ao ON ao.id = r.origin_id
             JOIN airports ad ON ad.id = r.destination_id
             JOIN aircraft ac ON ac.id = f.aircraft_id
             JOIN fare_families ff ON ff.id = s.fare_family_id
             WHERE bp.booking_id = ? ORDER BY s.leg_index, p.id',
            [$bookingId]
        );
    }

    /** Load everything needed to display a booking. */
    public static function details(int $bookingId): ?array
    {
        $booking = self::find($bookingId);
        if (!$booking) {
            return null;
        }
        $booking['segments'] = self::segments($bookingId);
        $booking['passengers'] = self::passengers($bookingId);
        $booking['seats'] = self::seats($bookingId);
        $booking['ancillaries'] = self::ancillaries($bookingId);
        $booking['payments'] = self::payments($bookingId);
        $booking['tickets'] = self::tickets($bookingId);
        $booking['refunds'] = self::refunds($bookingId);
        $booking['boarding_passes'] = self::boardingPasses($bookingId);
        return $booking;
    }

    public static function forUser(int $userId): array
    {
        return Database::fetchAll('SELECT * FROM bookings WHERE user_id = ? ORDER BY created_at DESC', [$userId]);
    }

    public static function firstDeparture(int $bookingId): ?string
    {
        $v = Database::fetchValue('SELECT MIN(f.departure_at) FROM booking_segments s JOIN flights f ON f.id = s.flight_id WHERE s.booking_id = ?', [$bookingId]);
        return $v ?: null;
    }

    public static function adminList(array $filters = []): array
    {
        $where = ['1=1'];
        $params = [];
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(b.pnr LIKE ? OR b.contact_email LIKE ? OR EXISTS (SELECT 1 FROM booking_passengers p WHERE p.booking_id = b.id AND p.last_name LIKE ?))';
            array_push($params, '%' . $q . '%', '%' . $q . '%', '%' . $q . '%');
        }
        $status = (string) ($filters['status'] ?? '');
        if ($status !== '' && in_array($status, ['pending_payment', 'confirmed', 'checked_in', 'cancelled', 'refunded', 'completed'], true)) {
            $where[] = 'b.status = ?';
            $params[] = $status;
        }
        return Database::fetchAll(
            'SELECT b.*, (SELECT CONCAT(ao.iata, " → ", ad.iata) FROM booking_segments s JOIN flights f ON f.id = s.flight_id JOIN routes r ON r.id = f.route_id JOIN airports ao ON ao.id = r.origin_id JOIN airports ad ON ad.id = r.destination_id WHERE s.booking_id = b.id ORDER BY s.leg_index LIMIT 1) AS route_label,
                    (SELECT MIN(f.departure_at) FROM booking_segments s JOIN flights f ON f.id = s.flight_id WHERE s.booking_id = b.id) AS first_departure,
                    (SELECT COUNT(*) FROM booking_passengers p WHERE p.booking_id = b.id) AS passenger_count
             FROM bookings b WHERE ' . implode(' AND ', $where) . ' ORDER BY b.created_at DESC LIMIT 200',
            $params
        );
    }

    /** Dashboard statistics for the admin landing page. */
    public static function stats(): array
    {
        return [
            'bookings_total'   => (int) Database::fetchValue('SELECT COUNT(*) FROM bookings WHERE status IN ("confirmed","checked_in","completed")'),
            'bookings_today'   => (int) Database::fetchValue('SELECT COUNT(*) FROM bookings WHERE created_at >= UTC_DATE() AND status IN ("confirmed","checked_in","completed")'),
            'revenue_total'    => (float) Database::fetchValue('SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = "captured"'),
            'revenue_today'    => (float) Database::fetchValue('SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = "captured" AND created_at >= UTC_DATE()'),
            'refunds_total'    => (float) Database::fetchValue('SELECT COALESCE(SUM(amount),0) FROM refunds WHERE status IN ("processed","approved")'),
            'pending_refunds'  => (int) Database::fetchValue('SELECT COUNT(*) FROM refunds WHERE status = "pending"'),
            'cancelled_total'  => (int) Database::fetchValue('SELECT COUNT(*) FROM bookings WHERE status IN ("cancelled","refunded")'),
            'active_flights'   => (int) Database::fetchValue('SELECT COUNT(*) FROM flights WHERE is_active = 1 AND departure_at > UTC_TIMESTAMP()'),
            'flights_today'    => (int) Database::fetchValue('SELECT COUNT(*) FROM flights WHERE DATE(departure_at) = UTC_DATE() AND is_active = 1'),
            'passengers_total' => (int) Database::fetchValue('SELECT COUNT(*) FROM users WHERE role = "passenger" AND is_active = 1'),
            'tickets_issued'   => (int) Database::fetchValue('SELECT COUNT(*) FROM tickets WHERE status = "issued"'),
            'seats_sold'       => (int) Database::fetchValue('SELECT COUNT(*) FROM booking_seats'),
            'checkins_today'   => (int) Database::fetchValue('SELECT COUNT(*) FROM booking_passengers WHERE DATE(checked_in_at) = UTC_DATE()'),
            'avg_booking_value' => (float) Database::fetchValue('SELECT COALESCE(AVG(grand_total),0) FROM bookings WHERE status IN ("confirmed","checked_in","completed")'),
        ];
    }

    /** Revenue and booking counts for the last seven days (admin chart). */
    public static function revenueByDay(int $days = 7): array
    {
        $rows = Database::fetchAll(
            'SELECT DATE(created_at) AS d, COALESCE(SUM(amount),0) AS revenue, COUNT(*) AS payments
             FROM payments WHERE status = "captured" AND created_at >= DATE_SUB(UTC_DATE(), INTERVAL ? DAY) GROUP BY DATE(created_at)',
            [$days - 1]
        );
        $map = [];
        foreach ($rows as $row) {
            $map[$row['d']] = $row;
        }
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = gmdate('Y-m-d', strtotime("-{$i} days"));
            $out[] = ['date' => $d, 'revenue' => (float) ($map[$d]['revenue'] ?? 0), 'payments' => (int) ($map[$d]['payments'] ?? 0)];
        }
        return $out;
    }

    public static function topRoutes(int $limit = 5): array
    {
        return Database::fetchAll(
            'SELECT CONCAT(ao.iata, " → ", ad.iata) AS route, COUNT(DISTINCT b.id) AS bookings, COALESCE(SUM(b.grand_total),0) AS revenue
             FROM bookings b JOIN booking_segments s ON s.booking_id = b.id AND s.leg_index = 0
             JOIN flights f ON f.id = s.flight_id JOIN routes r ON r.id = f.route_id
             JOIN airports ao ON ao.id = r.origin_id JOIN airports ad ON ad.id = r.destination_id
             WHERE b.status IN ("confirmed","checked_in","completed")
             GROUP BY route ORDER BY revenue DESC LIMIT ' . (int) $limit
        );
    }

    /** Release seat holds whose checkout window has expired. Called before every seat operation. */
    public static function releaseExpiredHolds(?string $exceptToken = null): int
    {
        if ($exceptToken !== null) {
            return Database::execute(
                'UPDATE flight_seats SET status = "available", hold_token = NULL, hold_expires_at = NULL
                 WHERE status = "held" AND hold_expires_at IS NOT NULL AND hold_expires_at < UTC_TIMESTAMP() AND (hold_token IS NULL OR hold_token <> ?)',
                [$exceptToken]
            );
        }
        return Database::execute(
            'UPDATE flight_seats SET status = "available", hold_token = NULL, hold_expires_at = NULL
             WHERE status = "held" AND hold_expires_at IS NOT NULL AND hold_expires_at < UTC_TIMESTAMP()'
        );
    }

    /** Release every seat held by a checkout draft token. */
    public static function releaseDraftHolds(string $token): int
    {
        return Database::execute(
            'UPDATE flight_seats SET status = "available", hold_token = NULL, hold_expires_at = NULL WHERE status = "held" AND hold_token = ?',
            [$token]
        );
    }

    /** Generate a unique 6-character PNR (no ambiguous characters). */
    public static function generatePnr(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $pnr = '';
            for ($i = 0; $i < 6; $i++) {
                $pnr .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            if (!Database::fetchValue('SELECT id FROM bookings WHERE pnr = ?', [$pnr])) {
                return $pnr;
            }
        }
        throw new \RuntimeException('Unable to allocate a unique PNR');
    }

    /** Generate a unique 13-digit e-ticket number with IATA airline prefix 724 (FR-3.3). */
    public static function generateTicketNumber(): string
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $number = '724' . str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT);
            if (!Database::fetchValue('SELECT id FROM tickets WHERE ticket_number = ?', [$number])) {
                return $number;
            }
        }
        throw new \RuntimeException('Unable to allocate a unique ticket number');
    }

    /** RFC 5545 calendar invite (.ics) with the itinerary (FR-3.4). */
    public static function buildIcs(array $booking): string
    {
        $fold = fn (string $line): string => trim(chunk_split($line, 73, "\r\n "));
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Orbital Airlines//Booking//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
        ];
        foreach ($booking['segments'] as $i => $seg) {
            $start = gmdate('Ymd\THis\Z', strtotime($seg['departure_at']));
            $end = gmdate('Ymd\THis\Z', strtotime($seg['arrival_at']));
            $summary = sprintf('Flight %s: %s (%s) to %s (%s)', $seg['flight_no'], $seg['origin_city'], $seg['origin_iata'], $seg['destination_city'], $seg['destination_iata']);
            $description = sprintf("Orbital Airlines booking %s\nFlight %s\nDeparts %s %s\nArrives %s %s\nTerminal %s, Gate %s", $booking['pnr'], $seg['flight_no'], $seg['origin_iata'], gmdate('d M Y H:i', strtotime($seg['departure_at'])), $seg['destination_iata'], gmdate('d M Y H:i', strtotime($seg['arrival_at'])), $seg['terminal'] ?: 'TBC', $seg['gate'] ?: 'TBC');
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . $booking['pnr'] . '-' . $seg['segment_id'] . '@orbitalairlines.test';
            $lines[] = 'DTSTAMP:' . gmdate('Ymd\THis\Z');
            $lines[] = 'DTSTART:' . $start;
            $lines[] = 'DTEND:' . $end;
            $lines[] = $fold('SUMMARY:' . str_replace(',', '\\,', $summary));
            $lines[] = $fold('LOCATION:' . str_replace(',', '\\,', $seg['origin_name'] . ', ' . $seg['origin_city']));
            $lines[] = $fold('DESCRIPTION:' . str_replace(["\n", ','], ['\\n', '\\,'], $description));
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", $lines) . "\r\n";
    }
}
