<?php
require_once 'Config.php';
require_once 'includes/Functions.php';
$pageTitle  = 'Dashboard';
$activePage = 'dashboard';

$semester     = $_GET['semester'] ?? '1st Semester';
$academicYear = $_GET['year']     ?? getCurrentYear();

$stats   = getDashboardStats($semester, $academicYear);
$report  = getLoadReport($semester, $academicYear);
$recent  = array_slice(getAssignments($semester, $academicYear), 0, 8);

require_once 'includes/Header.php';
?>

<div class="print-header">
  <div class="ph-school"><?= SCHOOL_NAME ?></div>
  <div class="ph-title">Assignment Dashboard — <?= escape($semester) ?> <?= escape($academicYear) ?></div>
</div>

<div class="page-header">
  <div class="page-header-left">
    <h1 class="page-title">Dashboard</h1>
    <p class="page-subtitle">Overview for <?= escape($semester) ?>, A.Y. <?= escape($academicYear) ?></p>
  </div>
  <div class="page-header-right">
    <a href="assignments.php?semester=<?=urlencode($semester)?>&year=<?=urlencode($academicYear)?>" class="btn btn-primary">
      <svg viewBox="0 0 20 20" fill="currentColor" width="16" height="16"><path fill-rule="evenodd" d="M11.49 3.17c-.38-1.56-2.6-1.56-2.98 0a1.532 1.532 0 01-2.286.948c-1.372-.836-2.942.734-2.106 2.106.54.886.061 2.042-.947 2.287-1.561.379-1.561 2.6 0 2.978a1.532 1.532 0 01.947 2.287c-.836 1.372.734 2.942 2.106 2.106a1.532 1.532 0 012.287.947c.379 1.561 2.6 1.561 2.978 0a1.533 1.533 0 012.287-.947c1.372.836 2.942-.734 2.106-2.106a1.533 1.533 0 01.947-2.287c1.561-.379 1.561-2.6 0-2.978a1.532 1.532 0 01-.947-2.287c.836-1.372-.734-2.942-2.106-2.106a1.532 1.532 0 01-2.287-.947zM10 13a3 3 0 100-6 3 3 0 000 6z" clip-rule="evenodd"/></svg>
      Run Assignment
    </a>
  </div>
</div>

<!-- Period Selector -->
<form method="GET" id="periodForm" class="period-bar no-print">
  <label>Semester:</label>
  <select name="semester">
    <?php foreach (SEMESTERS as $s): ?>
    <option value="<?=escape($s)?>" <?=$semester===$s?'selected':''?>><?=escape($s)?></option>
    <?php endforeach; ?>
  </select>
  <label>A.Y.:</label>
  <select name="year">
    <?php $cy=(int)date('Y'); for($y=$cy-1;$y<=$cy+1;$y++): $v="$y-".($y+1); ?>
    <option value="<?=$v?>" <?=$academicYear===$v?'selected':''?>><?=$v?></option>
    <?php endfor; ?>
  </select>
</form>

<!-- Stats -->
<div class="stat-grid">
  <div class="stat-card red">
    <div class="stat-icon red">
      <svg viewBox="0 0 20 20" fill="currentColor"><path d="M13 6a3 3 0 11-6 0 3 3 0 016 0zM18 8a2 2 0 11-4 0 2 2 0 014 0zM14 15a4 4 0 00-8 0v3h8v-3z"/></svg>
    </div>
    <div class="stat-value"><?= $stats['totalTeachers'] ?></div>
    <div class="stat-label">Active Teachers</div>
    <div class="stat-sub">Faculty members</div>
  </div>
  <div class="stat-card blue">
    <div class="stat-icon blue">
      <svg viewBox="0 0 20 20" fill="currentColor"><path d="M9 4.804A7.968 7.968 0 005.5 4c-1.255 0-2.443.29-3.5.804v10A7.969 7.969 0 015.5 14c1.669 0 3.218.51 4.5 1.385A7.962 7.962 0 0114.5 14c1.255 0 2.443.29 3.5.804v-10A7.968 7.968 0 0014.5 4c-1.255 0-2.443.29-3.5.804V12a1 1 0 11-2 0V4.804z"/></svg>
    </div>
    <div class="stat-value"><?= $stats['totalSubjects'] ?></div>
    <div class="stat-label">Total Subjects</div>
    <div class="stat-sub">In catalog</div>
  </div>
  <div class="stat-card green">
    <div class="stat-icon green">
      <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
    </div>
    <div class="stat-value"><?= $stats['totalAssigned'] ?></div>
    <div class="stat-label">Assignments</div>
    <div class="stat-sub">This semester</div>
  </div>
  <div class="stat-card yellow">
    <div class="stat-icon yellow">
      <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>
    </div>
    <div class="stat-value"><?= $stats['totalOverloads'] ?></div>
    <div class="stat-label">Overloads</div>
    <div class="stat-sub">Above threshold</div>
  </div>
  <div class="stat-card red">
    <div class="stat-icon red">
      <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/></svg>
    </div>
    <div class="stat-value"><?= $stats['unassigned'] ?></div>
    <div class="stat-label">Unassigned</div>
    <div class="stat-sub">Needs assignment</div>
  </div>
  <div class="stat-card blue">
    <div class="stat-icon blue">
      <svg viewBox="0 0 20 20" fill="currentColor"><path d="M13.586 3.586a2 2 0 112.828 2.828l-.793.793-2.828-2.828.793-.793zM11.379 5.793L3 14.172V17h2.828l8.38-8.379-2.83-2.828z"/></svg>
    </div>
    <div class="stat-value"><?= $stats['manualCount'] ?></div>
    <div class="stat-label">Manual Overrides</div>
    <div class="stat-sub">By program chair</div>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 340px;gap:20px;">
  <!-- Recent Assignments -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">Recent Assignments</span>
      <a href="assignments.php?semester=<?=urlencode($semester)?>&year=<?=urlencode($academicYear)?>" class="btn btn-ghost btn-sm">View All →</a>
    </div>
    <div class="card-body no-pad">
      <?php if (empty($recent)): ?>
        <div class="empty-state">
          <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5 4a3 3 0 00-3 3v6a3 3 0 003 3h10a3 3 0 003-3V7a3 3 0 00-3-3H5zm-1 9v-1h5v2H5a1 1 0 01-1-1zm7 1h4a1 1 0 001-1v-1h-5v2zm0-4h5V8h-5v2zM9 8H4v2h5V8z" clip-rule="evenodd"/></svg>
          <div class="empty-state-title">No assignments yet</div>
          <div class="empty-state-sub">Go to Assignments to run the auto-assignment algorithm</div>
        </div>
      <?php else: ?>
        <div class="table-wrapper">
          <table>
            <thead><tr><th>Subject</th><th>Teacher</th><th>Type</th><th>Units</th><th>Status</th></tr></thead>
            <tbody>
              <?php foreach ($recent as $a): ?>
              <tr>
                <td>
                  <span class="td-code"><?= escape($a['subject_code']) ?></span><br>
                  <span class="text-sm text-muted"><?= escape($a['subject_name']) ?></span>
                </td>
                <td>
                  <?php if ($a['teacher_name']): ?>
                    <strong><?= escape($a['teacher_name']) ?></strong>
                  <?php else: ?>
                    <span class="badge badge-red">Unassigned</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?= $a['assignment_type']==='manual'
                    ? '<span class="badge badge-blue">Manual</span>'
                    : '<span class="badge badge-gray">Auto</span>' ?>
                </td>
                <td><strong><?= $a['units'] ?></strong></td>
                <td>
                  <?= $a['is_overload']
                    ? '<span class="overload-flag">⚠ Overload</span>'
                    : '<span class="badge badge-green">Normal</span>' ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Teacher Load Summary -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">Teacher Loads</span>
      <a href="reports.php?semester=<?=urlencode($semester)?>&year=<?=urlencode($academicYear)?>" class="btn btn-ghost btn-sm">Full Report →</a>
    </div>
    <div class="card-body" style="max-height:480px;overflow-y:auto;">
      <?php if (empty($report)): ?>
        <p class="text-muted text-center" style="padding:20px 0;">No data yet</p>
      <?php else: ?>
        <?php foreach ($report as $t):
          $pct = $t['max_units'] > 0 ? ($t['total_units'] / $t['max_units'] * 100) : 0;
        ?>
        <div style="margin-bottom:14px;">
          <div class="flex-between mb-4">
            <span style="font-weight:500;font-size:.84rem;"><?= escape($t['full_name']) ?></span>
            <span style="font-size:.8rem;font-weight:600;color:<?= $t['total_units']>$t['max_units']?'var(--red)':'var(--text-2)' ?>">
              <?= $t['total_units'] ?>/<?= $t['max_units'] ?> units
            </span>
          </div>
          <div class="progress-bar">
            <div class="progress-fill <?= $pct>100?'over':($pct<70?'safe':'') ?>" data-pct="<?= $pct ?>"></div>
          </div>
          <?php if ($t['total_units'] > $t['max_units']): ?>
            <div style="font-size:.7rem;color:var(--red);margin-top:3px;">⚠ Overloaded by <?= $t['total_units']-$t['max_units'] ?> units</div>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require_once 'includes/Footer.php'; ?>
