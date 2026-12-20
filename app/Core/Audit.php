<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Append-only audit trail (FR-6.3) for administrative actions, PNR changes and refunds.
 * The audit_logs table rejects UPDATE/DELETE via database triggers.
 */
final class Audit
{
    public static function log(string $action, string $entityType = '', string|int $entityId = '', ?array $before = null, ?array $after = null, ?array $actor = null): void
    {
        $actor = $actor ?? self::currentActor();
        try {
            Database::insert('audit_logs', [
                'user_id'      => $actor['id'] ?? null,
                'actor_email'  => $actor['email'] ?? 'system',
                'actor_role'   => $actor['role'] ?? 'system',
                'action'       => $action,
                'entity_type'  => $entityType,
                'entity_id'    => (string) $entityId,
                'before_json'  => $before !== null ? json_encode($before, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'after_json'   => $after !== null ? json_encode($after, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'ip_address'   => substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45),
            ]);
        } catch (\Throwable $e) {
            // Auditing must never break a business transaction; write to the error log instead.
            @file_put_contents(config('paths.logs') . '/audit-fallback.log', date('c') . " {$action} " . $e->getMessage() . "\n", FILE_APPEND);
        }
    }

    public static function currentActor(): array
    {
        return [
            'id'    => $_SESSION['user_id'] ?? null,
            'email' => $_SESSION['user_email'] ?? 'system',
            'role'  => $_SESSION['user_role'] ?? 'system',
        ];
    }
}
