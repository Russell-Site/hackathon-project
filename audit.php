<?php
require_once 'Config.php';
require_once 'includes/Functions.php';
$pageTitle  = 'Audit Trail';
$activePage = 'audit';

$conn = getDB();

// Filters
$filterAction = $_GET['action'] ?? '';
$filterUser   = $_GET['user']   ?? '';
$filterDate   = $_GET['date']   ?? '';
$perPage      = 25;
$page         = max(1, (int)($_GET['page'] ?? 1));
$offset       = ($page - 1) * $perPage;

// Build query
$where   = [];
$params  = [];
$types   = '';

if ($filterAction) {
    $where[]  = "al.action = ?";
    $params[] = $filterAction;
    $types   .= 's';
}
if ($filterUser) {
    $where[]  = "u.username = ?";
    $params[] = $filterUser;
    $types   .= 's';
}
if ($filterDate) {
    $where[]  = "DATE(al.created_at) = ?";
    $params[] = $filterDate;
    $types   .= 's';
}

$whereSQL = $where ? 'WHERE '.implode(' AND ', $where) : '';

// Total count
$countSQL  = "SELECT COUNT(*) FROM audit_log al LEFT JOIN users u ON u.id=al.user_id $whereSQL";
$countStmt = $conn->prepare($countSQL);
if ($params) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$totalRows = (int)$countStmt->get_result()->fetch_row()[0];
$totalPages = ceil($totalRows / $perPage);

// Fetch logs
$sql  = "SELECT al.*, u.username, u.full_name AS user_full_name, u.role
         FROM audit_log al
         LEFT JOIN users u ON u.id = al.user_id
         $whereSQL
         ORDER BY al.created_at DESC
         LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$allParams = array_merge($params, [$perPage, $offset]);
$allTypes  = $types . 'ii';
$stmt->bind_param($allTypes, ...$allParams);
$stmt->execute();
$logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get distinct actions for filter
$actions = $conn->query("SELECT DISTINCT action FROM audit_log ORDER BY action")->fetch_all(MYSQLI_ASSOC);
$users   = $conn->query("SELECT DISTINCT u.username FROM audit_log al JOIN users u ON u.id=al.user_id ORDER BY u.username")->fetch_all(MYSQLI_ASSOC);

require_once 'includes/Header.php';

// Action badge colors
function actionBadge(string $action): string {
    $map = [
        'AUTO_ASSIGN'     => ['bg'=>'#EDE9FE','color'=>'#6D28D9','border'=>'#C4B5FD'],
        'MANUAL_OVERRIDE' => ['bg'=>'#FEF3C7','color'=>'#92400E','border'=>'#FCD34D'],
        'ASSIGN_NEW'      => ['bg'=>'#D1FAE5','color'=>'#065F46','border'=>'#6EE7B7'],
        'ASSIGNMENT_DROP' => ['bg'=>'#FEE2E2','color'=>'#991B1B','border'=>'#FCA5A5'],
        'TEACHER_CREATE'  => ['bg'=>'#DBEAFE','color'=>'#1E40AF','border'=>'#93C5FD'],
        'TEACHER_UPDATE'  => ['bg'=>'#E0F2FE','color'=>'#0369A1','border'=>'#7DD3FC'],
        'TEACHER_DELETE'  => ['bg'=>'#FEE2E2','color'=>'#991B1B','border'=>'#FCA5A5'],
        'SUBJECT_CREATE'  => ['bg'=>'#DBEAFE','color'=>'#1E40AF','border'=>'#93C5FD'],
        'SUBJECT_UPDATE'  => ['bg'=>'#E0F2FE','color'=>'#0369A1','border'=>'#7DD3FC'],
        'SUBJECT_DELETE'  => ['bg'=>'#FEE2E2','color'=>'#991B1B','border'=>'#FCA5A5'],
        'AI_MATCH'        => ['bg'=>'#F0FDF4','color'=>'#166534','border'=>'#86EFAC'],
    ];
    $c = $map[$action] ?? ['bg'=>'#F3F4F6','color'=>'#374151','border'=>'#D1D5DB'];
    return "<span style=\"font-size:.68rem;font-weight:600;padding:2px 8px;border-radius:20px;
        background:{$c['bg']};color:{$c['color']};border:1px solid {$c['border']};white-space:nowrap;\">
        {$action}
    </span>";
}

// Human-readable description
function actionDescription(array $log): string {
    $user    = $log['user_full_name'] ? escape($log['user_full_name']) : 'System';
    $details = escape($log['details'] ?? '');
    $entity  = escape($log['entity_type'] ?? '');
    $id      = $log['entity_id'] ?? 0;

    switch ($log['action']) {
        case 'AUTO_ASSIGN':
            return "<strong>$user</strong> ran auto-assignment. <span class='text-muted'>$details</span>";
        case 'MANUAL_OVERRIDE':
            return "<strong>$user</strong> manually overrode an assignment. <span class='text-muted'>$details</span>";
        case 'ASSIGN_NEW':
            return "<strong>$user</strong> manually assigned a subject to a teacher. <span class='text-muted'>$details</span>";
        case 'ASSIGNMENT_DROP':
            return "<strong>$user</strong> dropped assignment #$id.";
        case 'TEACHER_CREATE':
            return "<strong>$user</strong> added teacher: <em>$details</em>";
        case 'TEACHER_UPDATE':
            return "<strong>$user</strong> updated teacher profile: <em>$details</em>";
        case 'TEACHER_DELETE':
            return "<strong>$user</strong> removed teacher #$id.";
        case 'SUBJECT_CREATE':
            return "<strong>$user</strong> added subject: <em>$details</em>";
        case 'SUBJECT_UPDATE':
            return "<strong>$user</strong> updated subject: <em>$details</em>";
        case 'SUBJECT_DELETE':
            return "<strong>$user</strong> removed subject #$id.";
        case 'AI_MATCH':
            return "<strong>System (Gemini AI)</strong> matched subjects for teacher #$id. <span class='text-muted'>$details</span>";
        default:
            return "<strong>$user</strong> performed <em>{$log['action']}</em> on $entity #$id. <span class='text-muted'>$details</span>";
    }
}
?>

<div class="page-header">
  <div class="page-header-left">
    <h1 class="page-title">Audit Trail</h1>
    <p class="page-subtitle"><?= number_format($totalRows) ?> log entries — every system action is recorded</p>
  </div>
  <div class="page-header-right no-print">
    <button class="btn btn-outline" onclick="window.print()">
      <svg viewBox="0 0 20 20" fill="currentColor" width="14" height="14"><path fill-rule="evenodd" d="M5 4v3H4a2 2 0 00-2 2v3a2 2 0 002 2h1v2a2 2 0 002 2h6a2 2 0 002-2v-2h1a2 2 0 002-2V9a2 2 0 00-2-2h-1V4a2 2 0 00-2-2H7a2 2 0 00-2 2zm8 0H7v3h6V4zm0 8H7v4h6v-4z" clip-rule="evenodd"/></svg>
      Print
    </button>
  </div>
</div>

<!-- Filters -->
<form method="GET" class="period-bar no-print" style="flex-wrap:wrap;gap:10px;">
  <label>Action:</label>
  <select name="action" onchange="this.form.submit()">
    <option value="">All Actions</option>
    <?php foreach ($actions as $a): ?>
    <option value="<?= escape($a['action']) ?>" <?= $filterAction===$a['action']?'selected':'' ?>>
      <?= escape($a['action']) ?>
    </option>
    <?php endforeach; ?>
  </select>

  <label>User:</label>
  <select name="user" onchange="this.form.submit()">
    <option value="">All Users</option>
    <?php foreach ($users as $u): ?>
    <option value="<?= escape($u['username']) ?>" <?= $filterUser===$u['username']?'selected':'' ?>>
      <?= escape($u['username']) ?>
    </option>
    <?php endforeach; ?>
  </select>

  <label>Date:</label>
  <input type="date" name="date" value="<?= escape($filterDate) ?>"
    onchange="this.form.submit()"
    style="padding:6px 10px;border:1px solid var(--border);border-radius:var(--radius-sm);font-size:.84rem;">

  <?php if ($filterAction || $filterUser || $filterDate): ?>
  <a href="audit.php" class="btn btn-ghost btn-sm">✕ Clear Filters</a>
  <?php endif; ?>
</form>

<!-- Stats row -->
<?php
$stats = [];
$sr = $conn->query("SELECT action, COUNT(*) as cnt FROM audit_log GROUP BY action ORDER BY cnt DESC LIMIT 4");
while ($row = $sr->fetch_assoc()) $stats[] = $row;
?>
<div class="stat-grid" style="grid-template-columns:repeat(<?= count($stats) ?>,1fr);margin-bottom:20px;">
  <?php foreach ($stats as $st): ?>
  <div class="stat-card blue" style="padding:12px 16px;">
    <div class="stat-value" style="font-size:1.6rem;"><?= number_format($st['cnt']) ?></div>
    <div class="stat-label" style="font-size:.72rem;"><?= escape($st['action']) ?></div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Log Table -->
<div class="card">
  <div class="card-body no-pad">
    <div class="table-wrapper">
      <table id="auditTable">
        <thead>
          <tr>
            <th style="width:160px;">Timestamp</th>
            <th style="width:130px;">Action</th>
            <th>Description</th>
            <th style="width:100px;">User</th>
            <th style="width:80px;">Role</th>
            <th style="width:100px;">IP Address</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($logs)): ?>
          <tr><td colspan="6">
            <div class="empty-state">
              <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M3 4a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm0 4a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm0 4a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm0 4a1 1 0 011-1h7a1 1 0 110 2H4a1 1 0 01-1-1z" clip-rule="evenodd"/></svg>
              <div class="empty-state-title">No audit logs yet</div>
              <div class="empty-state-sub">Actions will appear here as users interact with the system</div>
            </div>
          </td></tr>
          <?php else: ?>
          <?php foreach ($logs as $log): ?>
          <tr>
            <td style="white-space:nowrap;font-size:.78rem;">
              <strong><?= date('M j, Y', strtotime($log['created_at'])) ?></strong><br>
              <span class="text-muted"><?= date('g:i:s A', strtotime($log['created_at'])) ?></span>
            </td>
            <td><?= actionBadge($log['action']) ?></td>
            <td style="font-size:.82rem;line-height:1.5;"><?= actionDescription($log) ?></td>
            <td style="font-size:.8rem;">
              <?php if ($log['username']): ?>
                <strong><?= escape($log['username']) ?></strong>
              <?php else: ?>
                <span class="text-muted">system</span>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($log['role']): ?>
              <span class="badge <?= $log['role']==='admin'?'badge-red':($log['role']==='chair'?'badge-blue':'badge-gray') ?>"
                style="font-size:.65rem;">
                <?= escape($log['role']) ?>
              </span>
              <?php endif; ?>
            </td>
            <td style="font-size:.76rem;color:var(--text-3);"><?= escape($log['ip_address']) ?></td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Pagination -->
<?php if ($totalPages > 1): ?>
<div style="display:flex;align-items:center;justify-content:space-between;margin-top:16px;font-size:.84rem;">
  <span class="text-muted">
    Showing <?= number_format($offset+1) ?>–<?= number_format(min($offset+$perPage,$totalRows)) ?>
    of <?= number_format($totalRows) ?> entries
  </span>
  <div style="display:flex;gap:4px;">
    <?php
    $qBase = http_build_query(array_filter(['action'=>$filterAction,'user'=>$filterUser,'date'=>$filterDate]));
    $qBase = $qBase ? "&$qBase" : '';
    ?>
    <?php if ($page > 1): ?>
      <a href="?page=<?= $page-1 ?><?= $qBase ?>" class="btn btn-ghost btn-sm">← Prev</a>
    <?php endif; ?>

    <?php
    $start = max(1, $page-2);
    $end   = min($totalPages, $page+2);
    for ($p = $start; $p <= $end; $p++):
    ?>
      <a href="?page=<?= $p ?><?= $qBase ?>"
         class="btn btn-sm <?= $p===$page?'btn-primary':'btn-ghost' ?>">
        <?= $p ?>
      </a>
    <?php endfor; ?>

    <?php if ($page < $totalPages): ?>
      <a href="?page=<?= $page+1 ?><?= $qBase ?>" class="btn btn-ghost btn-sm">Next →</a>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<?php require_once 'includes/Footer.php'; ?>