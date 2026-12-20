<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Database;
use App\Models\Booking;

/**
 * Staff dashboard (all staff roles): KPIs, revenue trend, top routes and operational queues.
 */
final class DashboardController extends Controller
{
    protected string $layout = 'admin/layouts/main';

    public function index(): void
    {
        $stats = Booking::stats();
        $revenue = Booking::revenueByDay(7);
        $topRoutes = Booking::topRoutes(5);
        $recent = Database::fetchAll(
            'SELECT b.*, (SELECT CONCAT(ao.iata, " → ", ad.iata) FROM booking_segments s JOIN flights f ON f.id = s.flight_id JOIN routes r ON r.id = f.route_id JOIN airports ao ON ao.id = r.origin_id JOIN airports ad ON ad.id = r.destination_id WHERE s.booking_id = b.id ORDER BY s.leg_index LIMIT 1) AS route_label
             FROM bookings b ORDER BY b.created_at DESC LIMIT 8'
        );
        $upcoming = Database::fetchAll(
            'SELECT f.id, f.flight_no, f.departure_at, f.arrival_at, f.status, f.delay_minutes, f.gate, f.terminal, f.aircraft_id,
                    ao.iata AS origin_iata, ad.iata AS destination_iata,
                    (SELECT COUNT(*) FROM flight_seats s WHERE s.flight_id = f.id AND s.status = "occupied") AS sold,
                    (SELECT COUNT(*) FROM flight_seats s WHERE s.flight_id = f.id AND s.status <> "blocked") AS capacity
             FROM flights f JOIN routes r ON r.id = f.route_id JOIN airports ao ON ao.id = r.origin_id JOIN airports ad ON ad.id = r.destination_id
             WHERE f.departure_at >= UTC_TIMESTAMP() - INTERVAL 30 MINUTE AND f.departure_at <= UTC_TIMESTAMP() + INTERVAL 24 HOUR AND f.is_active = 1
             ORDER BY f.departure_at ASC LIMIT 10'
        );
        $pendingRefunds = Database::fetchAll(
            'SELECT rf.*, b.pnr FROM refunds rf JOIN bookings b ON b.id = rf.booking_id WHERE rf.status = "pending" ORDER BY rf.created_at DESC LIMIT 5'
        );
        $maxRevenue = 1.0;
        foreach ($revenue as $day) {
            $maxRevenue = max($maxRevenue, (float) $day['revenue']);
        }

        $this->view('admin/dashboard', [
            'title'          => 'Operations dashboard',
            'stats'          => $stats,
            'revenue'        => $revenue,
            'maxRevenue'     => $maxRevenue,
            'topRoutes'      => $topRoutes,
            'recent'         => $recent,
            'upcoming'       => $upcoming,
            'pendingRefunds' => $pendingRefunds,
        ]);
    }
}
