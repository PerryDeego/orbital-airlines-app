<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class User
{
    public const ROLES = ['passenger', 'support', 'admin', 'revenue_manager'];

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM users WHERE id = ?', [$id]);
    }

    public static function findByEmail(string $email): ?array
    {
        return Database::fetch('SELECT * FROM users WHERE email = ?', [strtolower(trim($email))]);
    }

    public static function create(array $data): int
    {
        $data['email'] = strtolower(trim($data['email']));
        $data['password_hash'] = password_hash($data['password'], PASSWORD_DEFAULT);
        unset($data['password']);
        return Database::insert('users', $data);
    }

    public static function update(int $id, array $data): void
    {
        Database::update('users', $data, 'id = ?', [$id]);
    }

    public static function all(string $role = 'passenger'): array
    {
        return Database::fetchAll(
            'SELECT u.*, (SELECT COUNT(*) FROM bookings b WHERE b.user_id = u.id AND b.status IN ("confirmed","checked_in","completed")) AS booking_count
             FROM users u WHERE u.role = ? ORDER BY u.created_at DESC',
            [$role]
        );
    }

    public static function addPoints(int $id, int $points): void
    {
        Database::execute('UPDATE users SET loyalty_points = loyalty_points + ? WHERE id = ?', [max(0, $points), $id]);
        self::refreshTier($id);
    }

    public static function refreshTier(int $id): void
    {
        $points = (int) Database::fetchValue('SELECT loyalty_points FROM users WHERE id = ?', [$id]);
        $tier = $points >= 50000 ? 'platinum' : ($points >= 20000 ? 'gold' : ($points >= 2000 ? 'silver' : 'member'));
        Database::execute('UPDATE users SET loyalty_tier = ? WHERE id = ?', [$tier, $id]);
    }

    public static function bookings(int $id): array
    {
        return Database::fetchAll(
            'SELECT b.*, (SELECT MIN(f.departure_at) FROM booking_segments s JOIN flights f ON f.id = s.flight_id WHERE s.booking_id = b.id) AS first_departure,
                    (SELECT CONCAT(ao.iata, " → ", ad.iata) FROM booking_segments s JOIN flights f ON f.id = s.flight_id JOIN routes r ON r.id = f.route_id JOIN airports ao ON ao.id = r.origin_id JOIN airports ad ON ad.id = r.destination_id WHERE s.booking_id = b.id ORDER BY s.leg_index LIMIT 1) AS route_label
             FROM bookings b WHERE b.user_id = ? ORDER BY b.created_at DESC',
            [$id]
        );
    }
}
