<?php
require_once 'Config.php';
require_once 'includes/Functions.php';
$pageTitle  = 'Assignments';
$activePage = 'assignments';

$semester     = $_GET['semester'] ?? $_POST['semester'] ?? '1st Semester';
$academicYear = $_GET['year']     ?? $_POST['year']     ?? getCurrentYear();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action       = $_POST['action']   ?? '';
    $semester     = $_POST['semester'] ?? $semester;
    $academicYear = $_POST['year']     ?? $academicYear;

    if ($action === 'auto_assign') {
        $teachers = getAllTeachers('active');
        $subjects = getAllSubjects('active');
        if (empty($teachers))      { flash('error','No active teachers found.'); }
        elseif (empty($subjects))  { flash('error','No active subjects found.'); }
        else {
            $result = runAutoAssignment($semester, $academicYear);
            flash('success',"Auto-assignment done: {$result['assigned']} assigned, {$result['overloads']} overloads, {$result['unmatched']} unmatched.");
        }
        redirect("assignments.php?semester=".urlencode($semester)."&year=".urlencode($academicYear));
    }

    if ($action === 'override') {
        $assignId  = (int)($_POST['assignment_id'] ?? 0);
        $teacherId = (int)($_POST['teacher_id']    ?? 0);
        $reason    = trim($_POST['override_reason'] ?? 'Manual override by Program Chair');
        if ($assignId && $teacherId) { manualOverride($assignId,$teacherId,$reason); flash('success','Override applied.'); }
        redirect("assignments.php?semester=".urlencode($semester)."&year=".urlencode($academicYear));
    }

    if ($action === 'assign_new') {
        $subjectId = (int)($_POST['subject_id']  ?? 0);
        $teacherId = (int)($_POST['teacher_id']  ?? 0);
        $reason    = trim($_POST['override_reason'] ?? 'Manual assignment by Program Chair');
        if ($subjectId && $teacherId) { assignNewSubject($subjectId,$teacherId,$semester,$academicYear,$reason); flash('success','Subject assigned.'); }
        redirect("assignments.php?semester=".urlencode($semester)."&year=".urlencode($academicYear));
    }

    if ($action === 'drop') {
        $id = (int)($_POST['assignment_id'] ?? 0);
        if ($id) { dropAssignment($id); flash('success','Assignment dropped.'); }
        redirect("assignments.php?semester=".urlencode($semester)."&year=".urlencode($academicYear));
    }

    if ($action === 'clear_auto') {
        $conn = getDB();
        $s    = mysqli_real_escape_string($conn,$semester);
        $y    = mysqli_real_escape_string($conn,$academicYear);
        $conn->query("DELETE FROM assignments WHERE semester='$s' AND academic_year='$y' AND assignment_type='auto'");
        flash('success','Auto-assignments cleared.');
        redirect("assignments.php?semester=".urlencode($semester)."&year=".urlencode($academicYear));
    }
}

$flashMsg    = flash('success');
$flashErr    = flash('error');
$assignments = getAssignments($semester, $academicYear);
$unassigned  = getUnassignedSubjects($semester, $academicYear);
$allTeachers = getAllTeachers('active');
$stats       = getDashboardStats($semester, $academicYear);

// Active tab: 'assigned' | 'unassigned'
$activeTab = $_GET['tab'] ?? 'assigned';

require_once 'includes/Header.php';
?>

<div class="page-header">
  <div class="page-header-left">
    <h1 class="page-title">Assignments</h1>
    <p class="page-subtitle"><?= escape($semester) ?>, A.Y. <?= escape($academicYear) ?></p>
  </div>
  <div class="page-header-right no-print">
    <form method="POST" style="display:inline;">
      <input type="hidden" name="action" value="clear_auto">
      <input type="hidden" name="semester" value="<?= escape($semester) ?>">
      <input type="hidden" name="year" value="<?= escape($academicYear) ?>">
      <button type="button" class="btn btn-outline btn-sm"
        onclick="if(confirm('Clear all auto-assignments for this period?')) this.form.submit()">Clear Auto</button>
    </form>
    <form method="POST" style="display:inline;">
      <input type="hidden" name="action" value="auto_assign">
      <input type="hidden" name="semester" value="<?= escape($semester) ?>">
      <input type="hidden" name="year" value="<?= escape($academicYear) ?>">
      <button type="submit" class="btn btn-primary">
        <svg viewBox="0 0 20 20" fill="currentColor" width="14" height="14"><path fill-rule="evenodd" d="M11.49 3.17c-.38-1.56-2.6-1.56-2.98 0a1.532 1.532 0 01-2.286.948c-1.372-.836-2.942.734-2.106 2.106.54.886.061 2.042-.947 2.287-1.561.379-1.561 2.6 0 2.978a1.532 1.532 0 01.947 2.287c-.836 1.372.734 2.942 2.106 2.106a1.532 1.532 0 012.287.947c.379 1.561 2.6 1.561 2.978 0a1.533 1.533 0 012.287-.947c1.372.836 2.942-.734 2.106-2.106a1.533 1.533 0 01.947-2.287c1.561-.379 1.561-2.6 0-2.978a1.532 1.532 0 01-.947-2.287c.836-1.372-.734-2.942-2.106-2.106a1.532 1.532 0 01-2.287-.947zM10 13a3 3 0 100-6 3 3 0 000 6z" clip-rule="evenodd"/></svg>
        Run Auto-Assignment
      </button>
    </form>
  </div>
</div>

<?php if ($flashMsg): ?><div class="alert alert-success" data-autohide><?= escape($flashMsg) ?></div><?php endif; ?>
<?php if ($flashErr): ?><div class="alert alert-error"  data-autohide><?= escape($flashErr) ?></div><?php endif; ?>

<!-- Period Selector -->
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
  <input type="hidden" name="tab" value="<?= escape($activeTab) ?>">
</form>

<!-- Stats -->
<div class="stat-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:16px;">
  <div class="stat-card green"  style="padding:14px;"><div class="stat-value" style="font-size:1.8rem;"><?= $stats['totalAssigned']  ?></div><div class="stat-label">Assigned</div></div>
  <div class="stat-card red"    style="padding:14px;"><div class="stat-value" style="font-size:1.8rem;"><?= $stats['unassigned']     ?></div><div class="stat-label">Unassigned</div></div>
  <div class="stat-card yellow" style="padding:14px;"><div class="stat-value" style="font-size:1.8rem;"><?= $stats['totalOverloads'] ?></div><div class="stat-label">Overloads</div></div>
  <div class="stat-card blue"   style="padding:14px;"><div class="stat-value" style="font-size:1.8rem;"><?= $stats['manualCount']    ?></div><div class="stat-label">Manual</div></div>
</div>

<!-- Tabs: Assigned vs Unassigned -->
<div class="tab-bar no-print">
  <a href="?semester=<?= urlencode($semester) ?>&year=<?= urlencode($academicYear) ?>&tab=assigned"
     class="tab-item <?= $activeTab==='assigned'?'active':'' ?>">
    ✓ Assigned (<?= count($assignments) ?>)
  </a>
  <a href="?semester=<?= urlencode($semester) ?>&year=<?= urlencode($academicYear) ?>&tab=unassigned"
     class="tab-item <?= $activeTab==='unassigned'?'active':'' ?>">
    ⚠ Unassigned
    <span class="badge badge-red" style="font-size:.65rem;margin-left:4px;"><?= count($unassigned) ?></span>
  </a>
</div>

<?php if ($activeTab === 'assigned'): ?>
<!-- ══ ASSIGNED TAB ══ -->
<div class="card">
  <div class="card-body no-pad">
    <div class="table-wrapper">
      <table id="assignedTable">
        <thead>
          <tr>
            <th>#</th><th>Subject</th><th>Dept</th><th>Schedule</th>
            <th>Teacher Assigned</th><th>Rationale</th><th>Type</th>
            <th>Units</th><th>Status</th><th class="no-print">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php $i=1; foreach ($assignments as $a): ?>
          <tr>
            <td class="text-muted"><?= $i++ ?></td>
            <td>
              <strong><?= escape($a['subject_code']) ?></strong><br>
              <small class="text-muted"><?= escape($a['subject_name']) ?></small>
            </td>
            <td><span class="badge badge-gray" style="font-size:.65rem;"><?= escape($a['dept_code'] ?? '—') ?></span></td>
            <td style="font-size:.78rem;white-space:nowrap;">
              <?php if ($a['sched_days']): ?>
                <span class="badge badge-gray" style="font-size:.62rem;"><?= escape($a['sched_days']) ?></span><br>
                <?= $a['sched_start'] ? date('g:i A',strtotime($a['sched_start'])) : '' ?>
              <?php else: ?><span class="text-muted">—</span><?php endif; ?>
            </td>
            <td>
              <strong><?= escape($a['teacher_name']) ?></strong><br>
              <small class="text-muted"><?= escape($a['teacher_dept'] ?? '') ?></small>
            </td>
            <td>
              <?php
              $rat = $a['rationale'] ?? '';
              $rc  = str_contains(strtolower($rat),'ai')||str_contains(strtolower($rat),'expertise') ? 'expertise'
                   : (str_contains(strtolower($rat),'manual') ? 'manual' : 'availability');
              ?>
              <span class="rationale-chip <?= $rc ?>"><?= escape($rat ?: '—') ?></span>
            </td>
            <td><?= $a['assignment_type']==='manual'?'<span class="badge badge-blue">Manual</span>':'<span class="badge badge-gray">Auto</span>' ?></td>
            <td><strong><?= $a['units'] ?></strong></td>
            <td><?= $a['is_overload']?'<span class="overload-flag">⚠ Overload</span>':'<span class="badge badge-green">Normal</span>' ?></td>
            <td class="no-print" style="white-space:nowrap;">
              <button class="btn btn-ghost btn-sm"
                onclick="openOverrideModal(<?= $a['id'] ?>,'<?= escape($a['subject_name']) ?>',<?= $a['teacher_id']??0 ?>)">Override</button>
              <form method="POST" style="display:inline;">
                <input type="hidden" name="action" value="drop">
                <input type="hidden" name="assignment_id" value="<?= $a['id'] ?>">
                <input type="hidden" name="semester" value="<?= escape($semester) ?>">
                <input type="hidden" name="year" value="<?= escape($academicYear) ?>">
                <button type="button" class="btn btn-ghost btn-sm text-red"
                  onclick="if(confirm('Drop this assignment?')) this.form.submit()">Drop</button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($assignments)): ?>
          <tr><td colspan="10">
            <div class="empty-state">
              <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
              <div class="empty-state-title">No assignments yet</div>
              <div class="empty-state-sub">Click "Run Auto-Assignment" to start</div>
            </div>
          </td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php else: ?>
<!-- ══ UNASSIGNED TAB ══ -->
<?php if (empty($unassigned)): ?>
<div class="empty-state" style="background:white;border:1px solid var(--border);border-radius:var(--radius);padding:60px;">
  <svg viewBox="0 0 20 20" fill="currentColor" style="color:var(--success)"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
  <div class="empty-state-title" style="color:var(--success)">All subjects assigned!</div>
  <div class="empty-state-sub">No unassigned subjects for this semester.</div>
</div>
<?php else: ?>
<div class="card" style="border-color:var(--red-border);">
  <div class="card-header" style="background:var(--red-light);">
    <span class="card-title text-red">⚠ Unassigned Subjects — Needs Manual Assignment</span>
    <span class="text-muted text-sm"><?= count($unassigned) ?> subject(s) have no teacher yet</span>
  </div>
  <div class="card-body no-pad">
    <div class="table-wrapper">
      <table>
        <thead>
          <tr><th>Code</th><th>Subject Name</th><th>Dept</th><th>Area</th><th>Units</th><th>Year</th><th>Schedule</th><th>Qualified Teachers</th><th>Action</th></tr>
        </thead>
        <tbody>
          <?php foreach ($unassigned as $u):
            $qualified = getQualifiedTeachers($u, $allTeachers);
          ?>
          <tr>
            <td class="td-code"><?= escape($u['subject_code']) ?></td>
            <td><strong><?= escape($u['subject_name']) ?></strong></td>
            <td><span class="badge badge-gray" style="font-size:.65rem;"><?= escape($u['dept_code']??'—') ?></span></td>
            <td><span class="badge badge-blue" style="font-size:.68rem;"><?= escape($u['subject_area']) ?></span></td>
            <td><strong><?= $u['units'] ?></strong></td>
            <td><?= escape($u['year_level']) ?></td>
            <td style="font-size:.76rem;">
              <?php if ($u['sched_days']): ?>
                <?= escape($u['sched_days']) ?><br>
                <?= $u['sched_start'] ? date('g:i A',strtotime($u['sched_start'])).' – '.date('g:i A',strtotime($u['sched_end']??$u['sched_start'])) : '' ?>
              <?php else: ?><span class="text-muted">No sched</span><?php endif; ?>
            </td>
            <td>
              <?php if (empty($qualified)): ?>
                <span class="badge badge-red" style="font-size:.68rem;">⚠ No AI match</span>
              <?php else: ?>
                <?php foreach ($qualified as $qt): ?>
                  <span style="font-size:.7rem;background:var(--success-bg);color:var(--success);padding:2px 6px;border-radius:20px;border:1px solid #6EE7B7;display:inline-block;margin:1px;">
                    <?= escape($qt['full_name']) ?>
                  </span>
                <?php endforeach; ?>
              <?php endif; ?>
            </td>
            <td>
              <button class="btn btn-primary btn-sm"
                onclick="openAssignNewModal(<?= $u['id'] ?>,'<?= escape($u['subject_name']) ?>')">
                Assign
              </button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>
<?php endif; ?>

<!-- OVERRIDE MODAL -->
<div class="modal-backdrop" id="overrideModal">
  <div class="modal" style="max-width:480px;">
    <div class="modal-header"><span class="modal-title">Manual Override</span><button class="modal-close" onclick="closeModal('overrideModal')">×</button></div>
    <form method="POST">
      <div class="modal-body">
        <input type="hidden" name="action" value="override">
        <input type="hidden" name="semester" value="<?= escape($semester) ?>">
        <input type="hidden" name="year" value="<?= escape($academicYear) ?>">
        <input type="hidden" name="assignment_id" id="ov_id">
        <div style="background:var(--surface);border-radius:var(--radius-sm);padding:12px;margin-bottom:14px;">
          <span class="text-muted" style="font-size:.76rem;">Overriding:</span><br>
          <strong id="ov_subject"></strong>
        </div>
        <div class="form-group" style="margin-bottom:12px;">
          <label>Assign To Teacher *</label>
          <select name="teacher_id" id="ov_teacher" required>
            <option value="">Select teacher…</option>
            <?php foreach ($allTeachers as $t):
              $load = getTeacherLoad($t['id'], $semester, $academicYear);
            ?>
            <option value="<?= $t['id'] ?>" data-load="<?= $load ?>" data-max="<?= $t['max_units'] ?>">
              <?= escape($t['full_name']) ?> (<?= $load ?>/<?= $t['max_units'] ?> units<?= $load>=$t['max_units']?' — FULL':'' ?>)
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div id="ov_warn" class="alert alert-warning" style="display:none;margin-bottom:12px;">
          <span id="ov_warn_text"></span>
        </div>
        <div class="form-group">
          <label>Reason</label>
          <textarea name="override_reason" rows="2" placeholder="Reason for override…"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" onclick="closeModal('overrideModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Apply Override</button>
      </div>
    </form>
  </div>
</div>

<!-- ASSIGN NEW MODAL -->
<div class="modal-backdrop" id="assignNewModal">
  <div class="modal" style="max-width:480px;">
    <div class="modal-header"><span class="modal-title">Assign Teacher</span><button class="modal-close" onclick="closeModal('assignNewModal')">×</button></div>
    <form method="POST">
      <div class="modal-body">
        <input type="hidden" name="action" value="assign_new">
        <input type="hidden" name="semester" value="<?= escape($semester) ?>">
        <input type="hidden" name="year" value="<?= escape($academicYear) ?>">
        <input type="hidden" name="subject_id" id="an_subjectId">
        <div style="background:var(--surface);border-radius:var(--radius-sm);padding:12px;margin-bottom:14px;">
          <span class="text-muted" style="font-size:.76rem;">Assigning:</span><br>
          <strong id="an_subject"></strong>
        </div>
        <div class="form-group" style="margin-bottom:12px;">
          <label>Teacher *</label>
          <select name="teacher_id" required>
            <option value="">Select teacher…</option>
            <?php foreach ($allTeachers as $t):
              $load = getTeacherLoad($t['id'], $semester, $academicYear);
            ?>
            <option value="<?= $t['id'] ?>"><?= escape($t['full_name']) ?> (<?= $load ?>/<?= $t['max_units'] ?> units)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Reason</label>
          <textarea name="override_reason" rows="2" placeholder="Assignment reason…"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" onclick="closeModal('assignNewModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Assign</button>
      </div>
    </form>
  </div>
</div>

<script>
function openOverrideModal(id, subject, currentTeacherId) {
  document.getElementById('ov_id').value = id;
  document.getElementById('ov_subject').textContent = subject;
  if (currentTeacherId) document.getElementById('ov_teacher').value = currentTeacherId;
  openModal('overrideModal');
}
function openAssignNewModal(subjectId, subjectName) {
  document.getElementById('an_subjectId').value = subjectId;
  document.getElementById('an_subject').textContent = subjectName;
  openModal('assignNewModal');
}
document.getElementById('ov_teacher')?.addEventListener('change', function() {
  const opt  = this.options[this.selectedIndex];
  const load = parseInt(opt.dataset.load||0);
  const max  = parseInt(opt.dataset.max||21);
  const warn = document.getElementById('ov_warn');
  if (load >= max * 0.9) {
    warn.style.display = 'flex';
    document.getElementById('ov_warn_text').textContent =
      load >= max ? `This teacher is at max load (${load}/${max} units).`
                  : `Near max load (${load}/${max} units).`;
  } else { warn.style.display = 'none'; }
});
</script>

<?php require_once 'includes/Footer.php'; ?>