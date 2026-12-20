<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Validator;
use App\Models\Booking;
use App\Models\Flight;
use App\Models\Setting;

/**
 * Online check-in (FR-5.1 – FR-5.3):
 *  - opens checkin_open_hours before departure and closes checkin_close_minutes before departure;
 *  - collects / confirms APIS data (passport, nationality, date of birth, destination address);
 *  - auto-assigns a free seat when the passenger has not selected one;
 *  - issues one boarding pass per passenger per segment with a Code 39 barcode payload.
 */
final class CheckInService
{
    /**
     * @return array{state:string, label:string, opens_at:string, closes_at:string, message:string}
     *         state ∈ too_early | open | closed | cancelled
     */
    public static function window(array $segment, ?int $now = null): array
    {
        $now = $now ?? time();
        $openH = max(1, (int) Setting::int('checkin_open_hours', 48));
        $closeM = max(0, (int) Setting::int('checkin_close_minutes', 60));
        $dep = strtotime($segment['departure_at'] . ' UTC');
        $opens = $dep - $openH * 3600;
        $closes = $dep - $closeM * 60;
        $base = [
            'opens_at' => gmdate('Y-m-d H:i:s', $opens),
            'closes_at' => gmdate('Y-m-d H:i:s', $closes),
        ];
        if (($segment['flight_status'] ?? 'scheduled') === 'cancelled') {
            return $base + ['state' => 'cancelled', 'label' => 'Cancelled', 'message' => 'Online check-in is unavailable because this flight has been cancelled.'];
        }
        if (in_array($segment['flight_status'] ?? '', ['departed', 'arrived'], true) || $now > $closes) {
            return $base + ['state' => 'closed', 'label' => 'Check-in closed', 'message' => 'Online check-in for this flight closed ' . $closeM . ' minutes before departure.'];
        }
        if ($now < $opens) {
            return $base + ['state' => 'too_early', 'label' => 'Opens ' . gmdate('d M, H:i', $opens) . ' UTC', 'message' => 'Online check-in opens ' . $openH . ' hours before departure (' . gmdate('d M Y, H:i', $opens) . ' UTC).'];
        }
        return $base + ['state' => 'open', 'label' => 'Check-in open', 'message' => 'Online check-in is open until ' . gmdate('d M Y, H:i', $closes) . ' UTC (' . $closeM . ' minutes before departure).'];
    }

    /**
     * Check-in status for each segment of a booking.
     *
     * @return array<int, array> segments decorated with window, passengers, checked_count, all_checked
     */
    public static function segmentStatus(array $booking, ?int $now = null): array
    {
        $passengers = $booking['passengers'] ?? Booking::passengers((int) $booking['id']);
        $passes = $booking['boarding_passes'] ?? Booking::boardingPasses((int) $booking['id']);
        $out = [];
        foreach ($booking['segments'] as $seg) {
            $seg['window'] = self::window($seg, $now);
            $segPasses = [];
            foreach ($passes as $bp) {
                if ((int) $bp['segment_id'] === (int) $seg['segment_id']) {
                    $segPasses[(int) $bp['passenger_id']] = $bp;
                }
            }
            $seg['passes'] = $segPasses;
            $seg['checked_count'] = count($segPasses);
            $seg['all_checked'] = count($segPasses) >= count($passengers) && count($passengers) > 0;
            $out[] = $seg;
        }
        return $out;
    }

    /**
     * Perform check-in for every passenger on one flight segment.
     *
     * @param array<int, array<string,string>> $inputs keyed by passenger id: passport_number, passport_expiry, passport_country, nationality, date_of_birth, apis_address
     * @return array{issued:int, segments_complete:bool, booking:array}
     * @throws BookingException
     */
    public static function checkIn(int $bookingId, int $segmentId, array $inputs, string $actorEmail): array
    {
        $issued = 0;
        $complete = false;
        Database::transaction(function () use ($bookingId, $segmentId, $inputs, $actorEmail, &$issued, &$complete) {
            $booking = Database::fetch('SELECT * FROM bookings WHERE id = ? FOR UPDATE', [$bookingId]);
            if (!$booking) {
                throw new BookingException('Booking not found.');
            }
            if (!in_array($booking['status'], ['confirmed', 'checked_in'], true)) {
                throw new BookingException('Check-in is not available for this booking.');
            }
            $seg = Booking::segment($segmentId);
            if (!$seg || (int) $seg['booking_id'] !== $bookingId) {
                throw new BookingException('That flight is not part of this booking.');
            }
            $window = self::window($seg);
            if ($window['state'] !== 'open') {
                throw new BookingException($window['message']);
            }
            $passengers = Booking::passengers($bookingId);
            $v = new Validator();
            $clean = [];
            $international = (bool) $seg['is_international'];
            $departureDate = substr((string) $seg['departure_at'], 0, 10);
            $departureTs = strtotime($seg['departure_at'] . ' UTC');

            foreach ($passengers as $p) {
                $pid = (int) $p['id'];
                $in = is_array($inputs[$pid] ?? null) ? $inputs[$pid] : [];
                $label = $p['first_name'] . ' ' . $p['last_name'];
                $dob = trim((string) ($in['date_of_birth'] ?? $p['date_of_birth']));
                $nationality = trim((string) ($in['nationality'] ?? $p['nationality'] ?? ''));
                $passportNo = strtoupper(preg_replace('/\s+/', '', (string) ($in['passport_number'] ?? $p['passport_number'] ?? '')) ?? '');
                $passportExp = trim((string) ($in['passport_expiry'] ?? $p['passport_expiry'] ?? ''));
                $passportCountry = trim((string) ($in['passport_country'] ?? $p['passport_country'] ?? ''));
                $address = trim((string) ($in['apis_address'] ?? $p['apis_address'] ?? ''));

                $v->date("p{$pid}_date_of_birth", $dob, "{$label} date of birth");
                if ($international) {
                    $v->passportNumber("p{$pid}_passport_number", $passportNo);
                    $v->date("p{$pid}_passport_expiry", $passportExp, "{$label} passport expiry date");
                    if ($passportExp !== '' && $passportExp <= $departureDate) {
                        $v->add("p{$pid}_passport_expiry", "{$label}'s passport must be valid beyond the departure date.");
                    }
                    $v->required("p{$pid}_passport_country", $passportCountry, "{$label} passport issuing country");
                    $v->required("p{$pid}_nationality", $nationality, "{$label} nationality");
                    $v->required("p{$pid}_apis_address", $address, "{$label} address of stay (APIS)");
                    if ($address !== '' && strlen($address) < 5) {
                        $v->add("p{$pid}_apis_address", "{$label}'s APIS address looks too short.");
                    }
                }
                $clean[$pid] = [
                    'date_of_birth' => $dob, 'nationality' => $nationality !== '' ? $nationality : $p['nationality'],
                    'passport_number' => $passportNo !== '' ? $passportNo : $p['passport_number'],
                    'passport_expiry' => $passportExp !== '' ? $passportExp : $p['passport_expiry'],
                    'passport_country' => $passportCountry !== '' ? $passportCountry : $p['passport_country'],
                    'apis_address' => $address !== '' ? $address : $p['apis_address'],
                ];
            }
            if ($v->fails()) {
                throw new BookingException('Please correct the travel document details.', array_values($v->errors()), 'validation');
            }

            $cabin = (string) $seg['cabin_class'];
            $group = in_array($cabin, ['first', 'business'], true) ? 'Zone 1' : ($cabin === 'premium' ? 'Zone 2' : 'Zone 3');
            $segmentIds = array_map(fn ($s) => (int) $s['segment_id'], Booking::segments($bookingId));

            foreach ($passengers as $p) {
                $pid = (int) $p['id'];
                $existing = Database::fetch('SELECT id FROM boarding_passes WHERE passenger_id = ? AND segment_id = ?', [$pid, $segmentId]);
                if ($existing) {
                    continue; // already checked in for this flight
                }
                Database::update('booking_passengers', $clean[$pid], 'id = ? AND booking_id = ?', [$pid, $bookingId]);

                // Seat: use the passenger's selected seat or auto-assign a free one in their cabin.
                $seatNo = (string) (Database::fetchValue('SELECT seat_number FROM booking_seats WHERE passenger_id = ? AND segment_id = ?', [$pid, $segmentId]) ?? '');
                if ($seatNo === '') {
                    $candidates = Database::fetchAll(
                        'SELECT * FROM flight_seats WHERE flight_id = ? AND cabin_class = ? AND status = "available"
                           AND (seat_type <> "restricted" OR NOT EXISTS (SELECT 1 FROM flight_seats s2 WHERE s2.flight_id = flight_seats.flight_id AND s2.cabin_class = flight_seats.cabin_class AND s2.status = "available" AND s2.seat_type <> "restricted"))
                         ORDER BY FIELD(seat_type, "standard", "extra_legroom", "exit_row", "restricted"), id LIMIT 1 FOR UPDATE',
                        [(int) $seg['flight_id'], $cabin]
                    );
                    if (!$candidates) {
                        throw new BookingException('No seats remain in ' . cabin_label($cabin) . ' for online check-in. Please contact support.');
                    }
                    $seat = $candidates[0];
                    $seatNo = $seat['seat_number'];
                    Database::execute('UPDATE flight_seats SET status = "occupied", booking_id = ?, passenger_id = ?, hold_token = NULL, hold_expires_at = NULL WHERE id = ?', [$bookingId, $pid, (int) $seat['id']]);
                    Database::insert('booking_seats', [
                        'booking_id' => $bookingId, 'passenger_id' => $pid, 'segment_id' => $segmentId,
                        'flight_id' => (int) $seg['flight_id'], 'seat_number' => $seatNo, 'seat_type' => $seat['seat_type'], 'price' => 0,
                    ]);
                }

                $seq = (int) Database::fetchValue('SELECT COALESCE(MAX(sequence_no), 0) + 1 FROM boarding_passes WHERE flight_id = ?', [(int) $seg['flight_id']]);
                $first = strtoupper(preg_replace('/[^A-Za-z]/', '', $p['first_name']) ?? 'PAX');
                $last = strtoupper(preg_replace('/[^A-Za-z]/', '', $p['last_name']) ?? 'PAX');
                $barcode = sprintf(
                    'OA%s %s/%s %s%s OA%s %s %s %03d',
                    $booking['pnr'], substr($last, 0, 12), substr($first, 0, 10),
                    $seg['origin_iata'], $seg['destination_iata'], $seg['flight_no'],
                    gmdate('z', $departureTs), $seatNo, $seq
                );
                Database::insert('boarding_passes', [
                    'booking_id'   => $bookingId,
                    'passenger_id' => $pid,
                    'segment_id'   => $segmentId,
                    'flight_id'    => (int) $seg['flight_id'],
                    'seat_number'  => $seatNo,
                    'barcode'      => $barcode,
                    'sequence_no'  => $seq,
                    'boarding_group' => $group,
                ]);
                Database::update('booking_passengers', ['checked_in_at' => gmdate('Y-m-d H:i:s')], 'id = ?', [$pid]);
                $issued++;
            }

            // Booking becomes "checked_in" once every passenger holds a boarding pass for every flight.
            $complete = true;
            foreach ($segmentIds as $sid) {
                $count = (int) Database::fetchValue('SELECT COUNT(DISTINCT passenger_id) FROM boarding_passes WHERE booking_id = ? AND segment_id = ?', [$bookingId, $sid]);
                if ($count < count($passengers)) {
                    $complete = false;
                    break;
                }
            }
            if ($complete && $booking['status'] === 'confirmed') {
                Database::update('bookings', ['status' => 'checked_in'], 'id = ?', [$bookingId]);
            }
            Audit::log('checkin.completed', 'booking', $booking['pnr'], null, [
                'segment_id' => $segmentId, 'flight_no' => $seg['flight_no'], 'passes_issued' => $issued, 'all_segments_checked_in' => $complete, 'actor' => $actorEmail,
            ]);
        });

        return ['issued' => $issued, 'segments_complete' => $complete, 'booking' => Booking::details($bookingId)];
    }

    /** Boarding passes ordered for printing, with barcode payloads prepared. */
    public static function boardingPasses(int $bookingId): array
    {
        $passes = Booking::boardingPasses($bookingId);
        foreach ($passes as &$bp) {
            $bp['barcode_svg'] = \App\Core\Barcode::code39Svg($bp['barcode']);
        }
        return $passes;
    }
}
