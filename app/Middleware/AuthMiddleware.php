<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Database;

/**
 * Session based authentication and role checks.
 *
 * Route middleware strings:
 *   'auth'                       → any authenticated user
 *   'guest'                      → unauthenticated visitors only
 *   'role:admin,revenue_manager' → authenticated user with one of the listed roles
 */
final class AuthMiddleware
{
    public const ADMIN_ROLES = ['admin', 'revenue_manager', 'support'];

    public static function handle(string $middleware): void
    {
        if ($middleware === 'auth') {
            self::requireAuth();
            return;
        }
        if ($middleware === 'guest') {
            if (!empty($_SESSION['user_id'])) {
                $role = $_SESSION['user_role'] ?? 'passenger';
                header('Location: ' . url(in_array($role, self::ADMIN_ROLES, true) ? '/admin' : '/account'));
                exit;
            }
            return;
        }
        if (str_starts_with($middleware, 'role:')) {
            $roles = array_map('trim', explode(',', substr($middleware, 5)));
            self::requireRole($roles);
        }
    }

    public static function user(): ?array
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }
        $user = Database::fetch('SELECT * FROM users WHERE id = ? AND is_active = 1', [$_SESSION['user_id']]);
        if (!$user) {
            self::logout();
            return null;
        }
        return $user;
    }

    public static function check(): bool
    {
        return !empty($_SESSION['user_id']);
    }

    public static function requireAuth(): void
    {
        if (!self::user()) {
            $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'] ?? null;
            flash('info', 'Please sign in to continue.');
            header('Location: ' . url('/login'));
            exit;
        }
    }

    /** @param string[] $roles */
    public static function requireRole(array $roles): void
    {
        $user = self::user();
        if (!$user) {
            $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'] ?? null;
            flash('info', 'Staff sign-in required.');
            header('Location: ' . url('/admin/login'));
            exit;
        }
        if (!in_array($user['role'], $roles, true)) {
            http_response_code(403);
            \App\Core\View::render('errors/404', [
                'title'   => 'Access denied',
                'message' => 'Your account does not have permission to open this area.',
            ], 'passenger/layouts/main');
            exit;
        }
    }

    public static function logout(): void
    {
        unset($_SESSION['user_id'], $_SESSION['user_email'], $_SESSION['user_name'], $_SESSION['user_role']);
    }

    /** Log a user in and rotate the session id. */
    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        Database::execute('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE id = ?', [$user['id']]);
    }
}
