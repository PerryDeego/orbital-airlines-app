<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class PasswordReset
{
    public static function validatePasswordPair(string $password, string $confirmation): ?string
    {
        if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            return 'Password must be at least 8 characters and include a letter and a number.';
        }
        if ($password !== $confirmation) {
            return 'The passwords do not match.';
        }
        return null;
    }

    public static function create(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        Database::execute(
            'UPDATE password_reset_tokens SET used_at = COALESCE(used_at, UTC_TIMESTAMP()) WHERE user_id = ? AND used_at IS NULL',
            [$userId]
        );
        Database::insert('password_reset_tokens', [
            'user_id' => $userId,
            'token_hash' => hash('sha256', $token),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + 1800),
        ]);
        return $token;
    }

    public static function findValid(string $token): ?array
    {
        return Database::fetch(
            'SELECT * FROM password_reset_tokens
             WHERE token_hash = ? AND used_at IS NULL AND expires_at >= UTC_TIMESTAMP()
             LIMIT 1',
            [hash('sha256', $token)]
        );
    }

    public static function consume(string $token): ?array
    {
        $reset = self::findValid($token);
        if (!$reset) {
            return null;
        }
        $updated = Database::execute(
            'UPDATE password_reset_tokens SET used_at = UTC_TIMESTAMP()
             WHERE id = ? AND used_at IS NULL AND expires_at >= UTC_TIMESTAMP()',
            [(int) $reset['id']]
        );
        return $updated === 1 ? $reset : null;
    }

    public static function deleteExpired(): void
    {
        Database::execute(
            'DELETE FROM password_reset_tokens WHERE used_at IS NOT NULL OR expires_at < UTC_TIMESTAMP()'
        );
    }
}
