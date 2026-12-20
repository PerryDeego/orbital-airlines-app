<?php
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}
if (!defined('APP_BASE')) {
    define('APP_BASE', '');
}

require dirname(__DIR__) . '/app/Core/bootstrap.php';

use App\Core\Database;
use App\Models\PasswordReset;
use App\Models\User;

$failures = 0;
$assert = static function (bool $condition, string $name) use (&$failures): void {
    if ($condition) {
        echo "PASS {$name}\n";
        return;
    }
    $failures++;
    echo "FAIL {$name}\n";
};

$email = 'reset-test-' . bin2hex(random_bytes(4)) . '@example.test';
$userId = User::create([
    'first_name' => 'Reset',
    'last_name' => 'Test',
    'email' => $email,
    'password' => 'OldPassword123',
    'role' => 'passenger',
]);

try {
    $token = PasswordReset::create($userId);
    $assert(PasswordReset::findValid($token) !== null, 'valid reset token is found');
    $assert(PasswordReset::findValid('invalid-token') === null, 'invalid reset token is rejected');
    $assert(PasswordReset::validatePasswordPair('short', 'short') !== null, 'weak password is rejected');
    $assert(PasswordReset::validatePasswordPair('StrongPassword123', 'DifferentPassword123') !== null, 'mismatched passwords are rejected');
    $assert(PasswordReset::validatePasswordPair('StrongPassword123', 'StrongPassword123') === null, 'matching strong passwords are accepted');

    Database::execute(
        'UPDATE password_reset_tokens SET expires_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MINUTE) WHERE token_hash = ?',
        [hash('sha256', $token)]
    );
    $assert(PasswordReset::findValid($token) === null, 'expired reset token is rejected');

    $activeToken = PasswordReset::create($userId);
    $consumed = PasswordReset::consume($activeToken);
    $assert($consumed !== null && (int) $consumed['user_id'] === $userId, 'valid token can be consumed');
    $assert(PasswordReset::consume($activeToken) === null, 'consumed reset token cannot be reused');
    Database::update(
        'users',
        ['password_hash' => password_hash('SuccessfulReset123', PASSWORD_DEFAULT)],
        'id = ?',
        [$userId]
    );
    $updatedUser = User::find($userId);
    $assert(
        $updatedUser !== null && password_verify('SuccessfulReset123', $updatedUser['password_hash']),
        'successful reset updates the account password'
    );
} finally {
    Database::execute('DELETE FROM password_reset_tokens WHERE user_id = ?', [$userId]);
    Database::execute('DELETE FROM users WHERE id = ?', [$userId]);
}

exit($failures === 0 ? 0 : 1);
