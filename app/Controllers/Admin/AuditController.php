<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Database;

/**
 * Immutable audit log viewer (FR-6.3). Admin role only. The underlying table rejects
 * UPDATE and DELETE at database level via triggers.
 */
final class AuditController extends Controller
{
    protected string $layout = 'admin/layouts/main';
    private const PER_PAGE = 40;

    public function index(): void
    {
        $filters = [
            'q'      => trim((string) ($_GET['q'] ?? '')),
            'action' => trim((string) ($_GET['action'] ?? '')),
            'actor'  => trim((string) ($_GET['actor'] ?? '')),
            'from'   => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['from'] ?? '')) ? (string) $_GET['from'] : '',
            'to'     => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['to'] ?? '')) ? (string) $_GET['to'] : '',
        ];
        $where = ['1=1'];
        $params = [];
        if ($filters['q'] !== '') {
            $where[] = '(action LIKE ? OR entity_type LIKE ? OR entity_id LIKE ? OR actor_email LIKE ?)';
            $like = '%' . $filters['q'] . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if ($filters['action'] !== '') {
            $where[] = 'action = ?';
            $params[] = $filters['action'];
        }
        if ($filters['actor'] !== '') {
            $where[] = 'actor_email LIKE ?';
            $params[] = '%' . $filters['actor'] . '%';
        }
        if ($filters['from'] !== '') {
            $where[] = 'created_at >= ?';
            $params[] = $filters['from'] . ' 00:00:00';
        }
        if ($filters['to'] !== '') {
            $where[] = 'created_at <= ?';
            $params[] = $filters['to'] . ' 23:59:59';
        }
        $whereSql = implode(' AND ', $where);
        $total = (int) Database::fetchValue('SELECT COUNT(*) FROM audit_logs WHERE ' . $whereSql, $params);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
        $offset = ($page - 1) * self::PER_PAGE;
        $logs = Database::fetchAll(
            'SELECT * FROM audit_logs WHERE ' . $whereSql . ' ORDER BY id DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . $offset,
            $params
        );
        $actions = Database::fetchAll('SELECT action, COUNT(*) AS c FROM audit_logs GROUP BY action ORDER BY action');
        // Integrity self-check: the totals must never exceed...
        $this->view('admin/audit/index', [
            'title'   => 'Audit trail',
            'logs'    => $logs,
            'actions' => $actions,
            'filters' => $filters,
            'page'    => $page,
            'pages'   => $pages,
            'total'   => $total,
        ]);
    }
}
