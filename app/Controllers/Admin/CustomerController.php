<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Database;
use App\Models\User;

/**
 * Passenger (customer) directory for administrators and support agents.
 */
final class CustomerController extends Controller
{
    protected string $layout = 'admin/layouts/main';

    public function index(): void
    {
        $q = trim((string) ($_GET['q'] ?? ''));
        $params = [];
        $where = 'u.role = "passenger"';
        if ($q !== '') {
            $where .= ' AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR CONCAT(u.first_name, " ", u.last_name) LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $customers = Database::fetchAll(
            'SELECT u.*,
                    (SELECT COUNT(*) FROM bookings b WHERE b.user_id = u.id AND b.status IN ("confirmed","checked_in","completed")) AS booking_count,
                    (SELECT COALESCE(SUM(p.amount), 0) FROM payments p JOIN bookings b ON b.id = p.booking_id WHERE b.user_id = u.id AND p.status = "captured") AS lifetime_value
             FROM users u WHERE ' . $where . ' ORDER BY u.created_at DESC LIMIT 200',
            $params
        );
        $this->view('admin/customers/index', [
            'title'     => 'Customers',
            'customers' => $customers,
            'q'         => $q,
        ]);
    }

    public function show(string $id): void
    {
        $user = User::find((int) $id);
        if (!$user || $user['role'] !== 'passenger') {
            flash('error', 'Customer not found.');
            $this->redirect('/admin/customers');
        }
        $bookings = Database::fetchAll(
            'SELECT b.*, (SELECT CONCAT(ao.iata, " → ", ad.iata) FROM booking_segments s JOIN flights f ON f.id = s.flight_id JOIN routes r ON r.id = f.route_id JOIN airports ao ON ao.id = r.origin_id JOIN airports ad ON ad.id = r.destination_id WHERE s.booking_id = b.id ORDER BY s.leg_index LIMIT 1) AS route_label,
                    (SELECT MIN(f.departure_at) FROM booking_segments s JOIN flights f ON f.id = s.flight_id WHERE s.booking_id = b.id) AS first_departure
             FROM bookings b WHERE b.user_id = ? ORDER BY b.created_at DESC LIMIT 100',
            [(int) $id]
        );
        $guestBookings = Database::fetchAll(
            'SELECT b.*, (SELECT MIN(f.departure_at) FROM booking_segments s JOIN flights f ON f.id = s.flight_id WHERE s.booking_id = b.id) AS first_departure
             FROM bookings b WHERE b.user_id IS NULL AND b.contact_email = ? ORDER BY b.created_at DESC LIMIT 50',
            [$user['email']]
        );
        $this->view('admin/customers/show', [
            'title'         => $user['first_name'] . ' ' . $user['last_name'],
            'customer'      => $user,
            'bookings'      => $bookings,
            'guestBookings' => $guestBookings,
        ]);
    }

    public function toggle(string $id): void
    {
        $user = User::find((int) $id);
        if (!$user || $user['role'] !== 'passenger') {
            flash('error', 'Customer not found.');
            $this->redirect('/admin/customers');
        }
        $new = (int) $user['is_active'] ? 0 : 1;
        Database::update('users', ['is_active' => $new], 'id = ?', [(int) $id]);
        Audit::log('customer.toggled', 'user', (int) $id, ['is_active' => (int) $user['is_active']], ['is_active' => $new, 'email' => $user['email']]);
        flash('success', ($user['first_name'] . ' ' . $user['last_name']) . ' is now ' . ($new ? 'active' : 'deactivated') . '.');
        $this->redirect('/admin/customers/' . (int) $id);
    }
}
