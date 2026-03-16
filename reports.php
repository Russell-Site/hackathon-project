<?php
require_once 'Config.php';
require_once 'includes/Functions.php';
$pageTitle  = 'Load Report';
$activePage = 'reports';

$semester     = $_GET['semester'] ?? '1st Semester';
$academicYear = $_GET['year']     ?? getCurrentYear();
$view         = $_GET['view']     ?? 'summary';

$report           = getLoadReport($semester, $academicYear);
$stats            = getDashboardStats($semester, $academicYear);
$total            = array_sum(array_column($report,'total_units'));
$overloadTeachers = array_filter($report, fn($t) => $t['total_units'] > $t['max_units']);

require_once 'includes/Header.php';
?>

<div class="print-header">
  <div class="ph-school"><?= SCHOOL_NAME ?></div>
  <div class="ph-title">Faculty Load Assignment Report</div>
  <div class="ph-sub"><?= escape($semester) ?> &bull; A.Y. <?= escape($academicYear) ?> &bull; <?= date('F j, Y g:i A') ?></div>
</div>

<div class="page-header">
  <div class="page-header-left">
    <h1 class="page-title">Load Assignment Report</h1>
    <p class="page-subtitle"><?= escape($semester) ?>, A.Y. <?= escape($academicYear) ?></p>
  </div>
  <div class="page-header-right no-print">
    <button class="btn btn-outline" onclick="exportTableCSV('reportTable','grc-load-<?= escape($semester) ?>-<?= escape($academicYear) ?>.csv')">
      <svg viewBox="0 0 20 20" fill="currentColor" width="14" height="14"><path fill-rule="evenodd" d="M3 17a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm3.293-7.707a1 1 0 011.414 0L9 10.586V3a1 1 0 112 0v7.586l1.293-1.293a1 1 0 111.414 1.414l-3 3a1 1 0 01-1.414 0l-3-3a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
      Export CSV
    </button>
    <button class="btn btn-primary" onclick="window.print()">
      <svg viewBox="0 0 20 20" fill="currentColor" width="14" height="14"><path fill-rule="evenodd" d="M5 4v3H4a2 2 0 00-2 2v3a2 2 0 002 2h1v2a2 2 0 002 2h6a2 2 0 002-2v-2h1a2 2 0 002-2V9a2 2 0 00-2-2h-1V4a2 2 0 00-2-2H7a2 2 0 00-2 2zm8 0H7v3h6V4zm0 8H7v4h6v-4z" clip-rule="evenodd"/></svg>
      Print / PDF
    </button>
  </div>
</div>

<form method="GET" id="periodForm" class="period-bar no-print">
  <label>Semester:</label>
  <select name="semester">
    <?php foreach(SEMESTERS as $s): ?>
    <option value="<?= escape($s) ?>" <?= $semester===$s?'selected':'' ?>><?= escape($s) ?></option>
    <?php endforeach; ?>
  </select>
  <label>A.Y.:</label>
  <select name="year">
    <?php $cy=(int)date('Y'); for($y=$cy-1;$y<=$cy+1;$y++): $v="$y-".($y+1); ?>
    <option value="<?= $v ?>" <?= $academicYear===$v?'selected':'' ?>><?= $v ?></option>
    <?php endfor; ?>
  </select>
  <label style="margin-left:8px;">View:</label>
  <select name="view">
    <option value="summary" <?= $view==='summary'?'selected':'' ?>>Summary</option>
    <option value="detail"  <?= $view==='detail' ?'selected':'' ?>>Detailed</option>
  </select>
</form>

<!-- Stats -->
<div class="stat-grid" style="grid-template-columns:repeat(5,1fr);margin-bottom:20px;">
  <div class="stat-card red"    style="padding:14px;"><div class="stat-value" style="font-size:1.8rem;"><?= count($report) ?></div><div class="stat-label">Total Faculty</div></div>
  <div class="stat-card blue"   style="padding:14px;"><div class="stat-value" style="font-size:1.8rem;"><?= $stats['totalAssigned'] ?></div><div class="stat-label">Assignments</div></div>
  <div class="stat-card green"  style="padding:14px;"><div class="stat-value" style="font-size:1.8rem;"><?= $total ?></div><div class="stat-label">Total Units</div></div>
  <div class="stat-card yellow" style="padding:14px;"><div class="stat-value" style="font-size:1.8rem;"><?= count($overloadTeachers) ?></div><div class="stat-label">Overloaded</div></div>
  <div class="stat-card red"    style="padding:14px;"><div class="stat-value" style="font-size:1.8rem;"><?= $stats['unassigned'] ?></div><div class="stat-label">Unassigned Subjects</div></div>
</div>

<?php if (!empty($overloadTeachers)): ?>
<div class="alert alert-error" style="margin-bottom:16px;">
  <svg viewBox="0 0 20 20" fill="currentColor" width="16" height="16"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>
  <div><strong>Overload Alert:</strong>
    <?php foreach($overloadTeachers as $ot): ?>
      <span style="margin-right:10px;"><?= escape($ot['full_name']) ?>
        <span class="overload-flag"><?= $ot['total_units'] ?>/<?= $ot['max_units'] ?> units</span>
      </span>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php if ($view === 'summary'): ?>
<div class="card">
  <div class="card-header">
    <span class="card-title">Faculty Load Summary</span>
    <span class="text-muted text-sm">Threshold: <?= OVERLOAD_THRESHOLD ?> units</span>
  </div>
  <div class="card-body no-pad">
    <div class="table-wrapper">
      <table id="reportTable">
        <thead>
          <tr>
            <th>#</th><th>Employee ID</th><th>Faculty Name</th><th>Department</th>
            <th>Expertise</th><th>Subjects Assigned</th><th>Total Units</th>
            <th>Max Units</th><th>Load %</th><th>Progress</th><th>Rationale</th><th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php $i=1; foreach ($report as $t):
            $pct    = $t['max_units']>0 ? round($t['total_units']/$t['max_units']*100) : 0;
            $isOver = $t['total_units'] > $t['max_units'];
            $codes  = implode(', ', array_column($t['subjects'],'subject_code'));
            $exp    = implode(', ', json_decode($t['expertise_areas']??'[]',true)?:[]);
            // Collect rationales
            $rationales = array_unique(array_column($t['subjects'],'rationale'));
            $rationale  = implode('; ', array_filter($rationales));
          ?>
          <tr>
            <td class="text-muted"><?= $i++ ?></td>
            <td class="td-code"><?= escape($t['employee_id']) ?></td>
            <td><strong><?= escape($t['full_name']) ?></strong></td>
            <td class="text-muted"><?= escape($t['department']??'—') ?></td>
            <td style="font-size:.74rem;color:var(--text-2);"><?= escape($exp ?: '—') ?></td>
            <td style="font-size:.76rem;"><?= escape($codes ?: '—') ?></td>
            <td><strong style="font-size:1rem;color:<?= $isOver?'var(--red)':'var(--text-1)' ?>"><?= $t['total_units'] ?></strong></td>
            <td class="text-muted"><?= $t['max_units'] ?></td>
            <td><span style="font-size:.82rem;color:<?= $pct>100?'var(--red)':($pct<70?'var(--success)':'var(--warning)') ?>"><?= $pct ?>%</span></td>
            <td style="min-width:80px;">
              <div class="progress-bar"><div class="progress-fill <?= $isOver?'over':($pct<70?'safe':'') ?>" data-pct="<?= $pct ?>"></div></div>
            </td>
            <td style="font-size:.74rem;color:var(--text-2);"><?= escape($rationale ?: '—') ?></td>
            <td>
              <?php if ($t['total_units']===0): ?><span class="badge badge-gray">No Load</span>
              <?php elseif ($isOver):            ?><span class="overload-flag">⚠ Overload</span>
              <?php elseif ($pct>=90):           ?><span class="badge badge-yellow">Heavy</span>
              <?php else:                        ?><span class="badge badge-green">Normal</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr style="background:var(--surface);font-weight:600;">
            <td colspan="6" style="text-align:right;padding:10px 16px;font-size:.82rem;color:var(--text-2);">TOTAL:</td>
            <td><strong style="font-size:1.1rem;"><?= $total ?></strong></td>
            <td colspan="5"></td>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>
</div>

<?php else: ?>
<!-- Detail View -->
<div id="reportTable">
  <?php foreach ($report as $t):
    $pct    = $t['max_units']>0 ? round($t['total_units']/$t['max_units']*100) : 0;
    $isOver = $t['total_units'] > $t['max_units'];
  ?>
  <div class="card" style="margin-bottom:16px;<?= $isOver?'border-color:var(--red-border)':'' ?>">
    <div class="card-header" style="<?= $isOver?'background:var(--red-light)':'' ?>">
      <div>
        <strong><?= escape($t['full_name']) ?></strong>
        <span class="text-muted" style="margin-left:8px;font-size:.76rem;"><?= escape($t['employee_id']) ?></span>
        <span class="badge badge-gray" style="margin-left:6px;"><?= escape($t['department']??'') ?></span>
      </div>
      <div style="display:flex;align-items:center;gap:10px;">
        <div style="text-align:right;">
          <div style="font-family:'Crimson Pro',serif;font-size:1.6rem;font-weight:700;line-height:1;color:<?= $isOver?'var(--red)':'var(--text-1)' ?>">
            <?= $t['total_units'] ?><span style="font-size:.9rem;color:var(--text-3)">/<?= $t['max_units'] ?></span>
          </div>
          <div style="font-size:.72rem;color:var(--text-3);">units</div>
        </div>
        <?= $isOver ? '<span class="overload-flag">⚠ Overload +'.($t['total_units']-$t['max_units']).' units</span>' : '<span class="badge badge-green">Normal</span>' ?>
      </div>
    </div>
    <div class="card-body">
      <div class="progress-bar" style="margin-bottom:12px;">
        <div class="progress-fill <?= $isOver?'over':($pct<70?'safe':'') ?>" data-pct="<?= $pct ?>"></div>
      </div>
      <?php if (empty($t['subjects'])): ?>
        <p class="text-muted text-sm">No subjects assigned this period.</p>
      <?php else: ?>
        <div class="table-wrapper">
          <table style="font-size:.83rem;">
            <thead>
              <tr><th>Code</th><th>Subject</th><th>Dept</th><th>Area</th><th>Year</th><th>Schedule</th><th>Units</th><th>Type</th><th>Rationale</th><th>Status</th></tr>
            </thead>
            <tbody>
              <?php foreach ($t['subjects'] as $sub):
                $rc = str_contains(strtolower($sub['rationale']),'ai')||str_contains(strtolower($sub['rationale']),'expertise') ? 'expertise'
                    : (str_contains(strtolower($sub['rationale']),'manual') ? 'manual' : 'availability');
              ?>
              <tr>
                <td class="td-code"><?= escape($sub['subject_code']) ?></td>
                <td><strong><?= escape($sub['subject_name']) ?></strong></td>
                <td><span class="badge badge-gray" style="font-size:.65rem;"><?= escape($sub['dept_code']??'—') ?></span></td>
                <td><span class="badge badge-blue" style="font-size:.65rem;"><?= escape($sub['subject_area']) ?></span></td>
                <td><?= escape($sub['year_level']) ?></td>
                <td style="font-size:.76rem;white-space:nowrap;">
                  <?= escape($sub['sched_days']??'') ?><br>
                  <?= $sub['sched_start'] ? date('g:i A',strtotime($sub['sched_start'])) : '—' ?>
                </td>
                <td><strong><?= $sub['units'] ?></strong></td>
                <td><?= $sub['assignment_type']==='manual'?'<span class="badge badge-blue">Manual</span>':'<span class="badge badge-gray">Auto</span>' ?></td>
                <td><span class="rationale-chip <?= $rc ?>"><?= escape($sub['rationale']??'—') ?></span></td>
                <td><?= $sub['is_overload']?'<span class="overload-flag">⚠ Overload</span>':'<span class="badge badge-green">Normal</span>' ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
            <tfoot>
              <tr style="background:var(--surface);">
                <td colspan="6" style="text-align:right;font-weight:600;font-size:.76rem;padding:8px 12px;">Total:</td>
                <td><strong><?= array_sum(array_column($t['subjects'],'units')) ?></strong></td>
                <td colspan="3"></td>
              </tr>
            </tfoot>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
  <?php endforeach; ?>
  <?php if (empty($report)): ?>
  <div class="empty-state">
    <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M6 2a2 2 0 00-2 2v12a2 2 0 002 2h8a2 2 0 002-2V7.414A2 2 0 0015.414 6L12 2.586A2 2 0 0010.586 2H6zm2 10a1 1 0 10-2 0v3a1 1 0 102 0v-3zm2-3a1 1 0 011 1v5a1 1 0 11-2 0v-5a1 1 0 011-1zm4-1a1 1 0 10-2 0v7a1 1 0 102 0V8z" clip-rule="evenodd"/></svg>
    <div class="empty-state-title">No report data</div>
    <div class="empty-state-sub">Run auto-assignment first</div>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="print-header" style="margin-top:24px;border-top:1px solid #ddd;padding-top:12px;">
  <div class="ph-sub" style="font-size:.72rem;">
    <?= APP_NAME ?> v<?= APP_VERSION ?> &bull; <?= SCHOOL_NAME ?> &bull;
    Policy: Max <?= OVERLOAD_THRESHOLD ?> units/faculty &bull; Generated <?= date('Y-m-d H:i:s') ?>
  </div>
</div>

<?php require_once 'includes/Footer.php'; ?>