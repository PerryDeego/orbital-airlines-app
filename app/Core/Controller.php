<?php
declare(strict_types=1);

namespace App\Core;

use App\Middleware\AuthMiddleware;

/**
 * Base controller with view / JSON / redirect helpers.
 */
abstract class Controller
{
    protected string $layout = 'passenger/layouts/main';

    protected function view(string $template, array $data = [], ?string $layout = null): void
    {
        View::render($template, $data, $layout ?? $this->layout);
    }

    protected function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    protected function redirect(string $path, array $params = []): never
    {
        header('Location: ' . url($path, $params));
        exit;
    }

    protected function flash(string $type, string $message): void
    {
        flash($type, $message);
    }

    /** Read a POST value (or GET fallback), trimmed. */
    protected function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $_POST)) {
            $v = $_POST[$key];
        } elseif (array_key_exists($key, $_GET)) {
            $v = $_GET[$key];
        } else {
            return $default;
        }
        return is_string($v) ? trim($v) : $v;
    }

    protected function isPost(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    }

    protected function currentUser(): ?array
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }
        static $user = null;
        if ($user === null || (int) $user['id'] !== (int) $_SESSION['user_id']) {
            $user = Database::fetch('SELECT * FROM users WHERE id = ?', [$_SESSION['user_id']]);
        }
        return $user ?: null;
    }

    protected function requireUser(): array
    {
        AuthMiddleware::requireAuth();
        return $this->currentUser();
    }
}
