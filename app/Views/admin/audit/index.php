<?php
/**
 * Immutable audit trail viewer (admin only). The audit_logs table rejects UPDATE and DELETE
 * through database triggers, so entries can only ever be appended.
 *
 * @var array $logs     audit_logs rows (current page)
 * @var array $actions  [{action, c}]
 * @var array $filters  q, action, actor, from, to
 * @var int   $page
 * @var int   $pages
 * @var int   $total
 */
$q = (string) $filters['q'];
$action = (string) $filters['action'];
$actor = (string) $filters['actor'];
$from = (string) $filters['from'];
$to = (string) $filters['to'];
$hasFilter = $q !== '' || $action !== '' || $actor !== '' || $from !== '' || $to !== '';
$query = array_filter(['q' => $q, 'action' => $action, 'actor' => $actor, 'from' => $from, 'to' => $to], static fn ($v) => $v !== '');
$pageUrl = static fn (int $n): string => url('/admin/audit', $query + ['page' => $n]);
$perPage = 40;
$rangeStart = $total ? (($page - 1) * $perPage) + 1 : 0;
$rangeEnd = min($total, $page * $perPage);
$actionTone = static function (string $a): string {
    if (str_contains($a, 'delete') || str_contains($a, 'cancel') || str_contains($a, 'reject')) { return 'badge-red'; }
    if (str_contains($a, 'create') || str_contains($a, 'confirm') || str_contains($a, 'processed') || str_contains($a, 'refund.issued')) { return 'badge-green'; }
    if (str_contains($a, 'update') || str_contains($a, 'toggle') || str_contains($a, 'login')) { return 'badge-sky'; }
    return 'badge-outline';
};
$decode = static function (?string $json): ?array {
    if ($json === null || $json === '') { return null; }
    $decoded = json_decode($json, true);
    return is_array($decoded) ? $decoded : null;
};
?>
<div class="admin-section-head">
  <p class="small muted" style="margin:0;">Every pricing change, schedule update, cancellation, refund decision and sign-in is appended here with actor, IP address and before/after values. The table is protected by database triggers that reject <code>UPDATE</code> and <code>DELETE</code>.</p>
  <span class="badge badge-green">🔒 Append-only</span>
</div>

<form method="get" action="<?= e(url('/admin/audit')) ?>" class="card card-pad admin-section" style="padding:1rem 1.1rem;">
  <div class="admin-toolbar" style="margin-bottom:0;">
    <div class="field" style="flex:1 1 220px;">
      <label for="au-q">Search</label>
      <input type="search" id="au-q" name="q" value="<?= e($q) ?>" placeholder="Action, entity, ID or actor email">
    </div>
    <div class="field">
      <label for="au-action">Action</label>
      <select id="au-action" name="action" data-auto-submit>
        <option value="">All actions</option>
        <?php foreach ($actions as $a): ?>
          <option value="<?= e((string) $a['action']) ?>" <?= $action === $a['action'] ? 'selected' : '' ?>><?= e((string) $a['action']) ?> (<?= (int) $a['c'] ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="au-actor">Actor email</label>
      <input type="text" id="au-actor" name="actor" value="<?= e($actor) ?>" placeholder="e.g. admin@orbitalairlines.test">
    </div>
    <div class="field">
      <label for="au-from">From date (UTC)</label>
      <input type="date" id="au-from" name="from" value="<?= e($from) ?>">
    </div>
    <div class="field">
      <label for="au-to">To date (UTC)</label>
      <input type="date" id="au-to" name="to" value="<?= e($to) ?>">
    </div>
    <button type="submit" class="btn btn-navy">Filter</button>
    <?php if ($hasFilter): ?><a class="btn btn-ghost" href="<?= e(url('/admin/audit')) ?>">Reset</a><?php endif; ?>
  </div>
</form>

<div class="flex between items-center flex-wrap gap-sm admin-section" style="margin-bottom:.6rem;">
  <div class="small muted">
    Showing <strong><?= $rangeStart ?>–<?= $rangeEnd ?></strong> of <strong><?= number_format($total) ?></strong> audit entr<?= $total === 1 ? 'y' : 'ies' ?>
    <?= $hasFilter ? ' · filtered' : '' ?> · newest first · all times UTC
  </div>
  <div class="flex gap-sm flex-wrap">
    <span class="badge badge-slate"><?= count($actions) ?> distinct action type<?= count($actions) === 1 ? '' : 's' ?></span>
    <span class="badge badge-gold">Page <?= $page ?> of <?= $pages ?></span>
  </div>
</div>

<?php if (!$logs): ?>
  <div class="card no-results">
    <div class="big" aria-hidden="true">⛨</div>
    <h2 class="mb-1"><?= $hasFilter ? 'No audit entries match these filters' : 'The audit trail is empty' ?></h2>
    <p class="muted" style="max-width:540px;margin:0 auto 1rem;">
      <?php if ($hasFilter): ?>
        Try a broader date range, clear the actor or action filter, or search for part of an action name such as <code>pricing</code>, <code>flight</code> or <code>refund</code>.
      <?php else: ?>
        Staff actions such as sign-ins, flight updates, pricing changes, cancellations and refund decisions will be recorded here automatically.
      <?php endif; ?>
    </p>
    <?php if ($hasFilter): ?><a class="btn btn-primary" href="<?= e(url('/admin/audit')) ?>">Clear filters</a><?php endif; ?>
  </div>
<?php else: ?>
  <div>
    <?php foreach ($logs as $log):
        $before = $decode($log['before_json'] ?? null);
        $after = $decode($log['after_json'] ?? null);
        $actionName = (string) $log['action'];
        $diffKeys = [];
        if (is_array($before) && is_array($after)) {
            foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $k) {
                if (($before[$k] ?? null) !== ($after[$k] ?? null)) { $diffKeys[] = (string) $k; }
            }
        }
        $entity = trim((string) $log['entity_type'] . ((string) $log['entity_id'] !== '' ? ' #' . (string) $log['entity_id'] : ''));
    ?>
      <details class="audit-row">
        <summary>
          <span class="tiny muted" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;min-width:118px;">#<?= (int) $log['id'] ?> · <?= e(format_datetime($log['created_at'], 'd M Y H:i')) ?></span>
          <span class="badge <?= e($actionTone($actionName)) ?>" style="font-weight:750;"><?= e($actionName) ?></span>
          <?php if ($entity !== ''): ?><span class="small" style="color:var(--navy);font-weight:650;"><?= e($entity) ?></span><?php endif; ?>
          <span class="small muted">by <strong style="color:var(--navy);"><?= e((string) $log['actor_email']) ?></strong> (<?= e(title_case(str_replace('_', ' ', (string) $log['actor_role']))) ?>)</span>
          <?php if ($diffKeys): ?><span class="badge badge-outline"><?= count($diffKeys) ?> change<?= count($diffKeys) === 1 ? '' : 's' ?></span><?php endif; ?>
          <span class="small muted" style="margin-left:auto;">Details ▾</span>
        </summary>
        <div class="audit-body">
          <dl class="kv" style="grid-template-columns:150px 1fr;font-size:.86rem;margin-bottom:.8rem;">
            <dt>Timestamp (UTC)</dt><dd><?= e(format_datetime($log['created_at'], 'D d M Y H:i:s')) ?></dd>
            <dt>Action</dt><dd><code><?= e($actionName) ?></code></dd>
            <dt>Entity</dt><dd><?= e($entity !== '' ? $entity : '—') ?></dd>
            <dt>Actor</dt><dd><?= e((string) $log['actor_email']) ?> · <?= e(title_case(str_replace('_', ' ', (string) $log['actor_role']))) ?><?= !empty($log['user_id']) ? ' · user #' . (int) $log['user_id'] : '' ?></dd>
            <dt>IP address</dt><dd><?= e((string) ($log['ip_address'] ?: '—')) ?></dd>
            <?php if ($diffKeys): ?><dt>Changed keys</dt><dd><?= e(implode(', ', $diffKeys)) ?></dd><?php endif; ?>
          </dl>
          <div class="grid grid-2" style="gap:.8rem;">
            <div>
              <div class="tiny uppercase muted" style="font-weight:800;letter-spacing:.08em;margin-bottom:.3rem;">Before</div>
              <?php if ($before === null): ?>
                <div class="small muted" style="padding:.6rem .7rem;border:1px dashed var(--line-2);border-radius:9px;">No previous state (new record or event without a snapshot).</div>
              <?php else: ?>
                <pre class="json-block"><?= e(json_encode($before, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></pre>
              <?php endif; ?>
            </div>
            <div>
              <div class="tiny uppercase muted" style="font-weight:800;letter-spacing:.08em;margin-bottom:.3rem;">After</div>
              <?php if ($after === null): ?>
                <div class="small muted" style="padding:.6rem .7rem;border:1px dashed var(--line-2);border-radius:9px;">No resulting state recorded (event only).</div>
              <?php else: ?>
                <pre class="json-block"><?= e(json_encode($after, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></pre>
              <?php endif; ?>
            </div>
          </div>
          <div class="tiny muted" style="margin-top:.6rem;">Entry #<?= (int) $log['id'] ?> is permanently sealed. Database triggers block any attempt to update or delete audit rows.</div>
        </div>
      </details>
    <?php endforeach; ?>
  </div>

  <?php if ($pages > 1): ?>
    <nav class="pagination" aria-label="Audit log pages">
      <?php if ($page > 1): ?><a href="<?= e($pageUrl($page - 1)) ?>" rel="prev">← Previous</a><?php endif; ?>
      <?php
      $start = max(1, $page - 2);
      $end = min($pages, $page + 2);
      if ($start > 1): ?><a href="<?= e($pageUrl(1)) ?>">1</a><?php if ($start > 2): ?><span>…</span><?php endif; endif;
      for ($p = $start; $p <= $end; $p++):
          if ($p === $page): ?><span class="is-active" aria-current="page"><?= $p ?></span>
          <?php else: ?><a href="<?= e($pageUrl($p)) ?>"><?= $p ?></a><?php endif;
      endfor;
      if ($end < $pages): ?><?php if ($end < $pages - 1): ?><span>…</span><?php endif; ?><a href="<?= e($pageUrl($pages)) ?>"><?= $pages ?></a><?php endif; ?>
      <?php if ($page < $pages): ?><a href="<?= e($pageUrl($page + 1)) ?>" rel="next">Next →</a><?php endif; ?>
    </nav>
  <?php endif; ?>

  <p class="small muted mt-2">
    <strong>Integrity note:</strong> audit rows are append-only — MySQL triggers <code>audit_logs_no_update</code> and <code>audit_logs_no_delete</code> raise an error on any attempt to modify or remove history, including from application code. Search results are paginated <?= $perPage ?> at a time.
  </p>
<?php endif; ?>
