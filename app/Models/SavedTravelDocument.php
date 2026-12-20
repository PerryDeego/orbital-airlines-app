<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\SensitiveData;

final class SavedTravelDocument
{
    public static function findValidForUser(int $userId, string $travelDate): ?array
    {
        self::deleteExpiredForUser($userId);
        $row = Database::fetch(
            'SELECT * FROM saved_travel_documents WHERE user_id = ? AND passport_expiry > ? ORDER BY updated_at DESC LIMIT 1',
            [$userId, $travelDate]
        );
        if (!$row) {
            return null;
        }
        $row['passport_number'] = SensitiveData::decrypt(
            (string) $row['passport_ciphertext'],
            (string) $row['passport_iv'],
            (string) $row['passport_tag']
        );
        unset($row['passport_ciphertext'], $row['passport_iv'], $row['passport_tag']);
        return $row;
    }

    public static function forAccount(int $userId): ?array
    {
        self::deleteExpiredForUser($userId);
        return Database::fetch(
            'SELECT id, first_name, last_name, passport_last4, passport_expiry, passport_country, updated_at
             FROM saved_travel_documents WHERE user_id = ? ORDER BY updated_at DESC LIMIT 1',
            [$userId]
        );
    }

    public static function save(int $userId, array $passenger): void
    {
        if (empty($passenger['passport_number']) || empty($passenger['passport_expiry']) || $passenger['passport_expiry'] <= gmdate('Y-m-d')) {
            return;
        }
        $encrypted = SensitiveData::encrypt((string) $passenger['passport_number']);
        Database::execute(
            'INSERT INTO saved_travel_documents
                (user_id, first_name, last_name, date_of_birth, nationality, passport_ciphertext, passport_iv, passport_tag, passport_last4, passport_expiry, passport_country, consented_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE first_name = VALUES(first_name), last_name = VALUES(last_name),
                date_of_birth = VALUES(date_of_birth), nationality = VALUES(nationality),
                passport_ciphertext = VALUES(passport_ciphertext), passport_iv = VALUES(passport_iv),
                passport_tag = VALUES(passport_tag), passport_last4 = VALUES(passport_last4),
                passport_expiry = VALUES(passport_expiry), passport_country = VALUES(passport_country),
                consented_at = UTC_TIMESTAMP()',
            [
                $userId,
                $passenger['first_name'],
                $passenger['last_name'],
                $passenger['date_of_birth'],
                $passenger['nationality'],
                $encrypted['ciphertext'],
                $encrypted['iv'],
                $encrypted['tag'],
                substr((string) $passenger['passport_number'], -4),
                $passenger['passport_expiry'],
                $passenger['passport_country'],
            ]
        );
    }

    public static function deleteForUser(int $userId): void
    {
        Database::execute('DELETE FROM saved_travel_documents WHERE user_id = ?', [$userId]);
    }

    private static function deleteExpiredForUser(int $userId): void
    {
        Database::execute(
            'DELETE FROM saved_travel_documents WHERE user_id = ? AND passport_expiry <= UTC_DATE()',
            [$userId]
        );
    }
}
