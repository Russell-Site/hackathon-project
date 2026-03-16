<?php
require_once 'Config.php';
require_once 'includes/Functions.php';
$pageTitle  = 'Faculty Profiles';
$activePage = 'teachers';
$conn = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id      = (int)($_POST['id'] ?? 0);
        $selDays = $_POST['available_days'] ?? [];
        $data    = [
            'employee_id'     => trim($_POST['employee_id']),
            'full_name'       => trim($_POST['full_name']),
            'email'           => trim($_POST['email'] ?? ''),
            'expertise_areas' => trim($_POST['expertise_areas'] ?? ''),
            'available_days'  => is_array($selDays) ? implode(',', $selDays) : $selDays,
            'available_start' => $_POST['available_start'] ?? '07:00',
            'available_end'   => $_POST['available_end']   ?? '17:00',
            'qualification'   => trim($_POST['qualification'] ?? ''),
            'department'      => trim($_POST['department']    ?? 'General Education'),
            'employment_type' => $_POST['employment_type']   ?? 'Full-time',
            'max_units'       => (int)($_POST['max_units']   ?? 21),
            'status'          => $_POST['status']            ?? 'active',
        ];
        if (saveTeacher($data, $id)) {
            flash('success', $id ? 'Teacher updated. AI matching refreshed.' : 'Teacher added. AI matching running…');
        } else {
            flash('error', 'Save failed. Employee ID may already exist.');
        }
        redirect('teachers.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) { deleteTeacher($id); flash('success','Teacher removed.'); }
        redirect('teachers.php');
    }

    if ($action === 'clear_all') {
        $conn->query("DELETE FROM teachers");
        flash('success','All faculty records cleared.');
        redirect('teachers.php');
    }

    if ($action === 'rebuild_matches') {
        $count = rebuildAllMatches();
        flash('success',"AI matching refreshed for $count teachers.");
        redirect('teachers.php');
    }

    // CSV import — no duplicates based on employee_id
    if ($action === 'import') {
        $rows = json_decode($_POST['import_data'] ?? '[]', true) ?: [];
        $imported = $skipped = 0;
        foreach ($rows as $row) {
            $eid = trim($row['employee_id'] ?? '');
            if (empty($eid) || empty(trim($row['full_name'] ?? ''))) continue;
            // Check if employee_id already exists — skip if so
            $chk = $conn->prepare("SELECT id FROM teachers WHERE employee_id=?");
            $chk->bind_param("s", $eid); $chk->execute();
            if ($chk->get_result()->num_rows > 0) { $skipped++; continue; }

            $expArr = array_values(array_filter(array_map('trim', explode(',', $row['expertise_areas'] ?? ''))));
            $data   = [
                'employee_id'     => $eid,
                'full_name'       => trim($row['full_name']),
                'email'           => trim($row['email']          ?? ''),
                'expertise_areas' => json_encode($expArr),
                'available_days'  => trim($row['days']           ?? ''),
                'available_start' => trim($row['start']          ?? '07:00'),
                'available_end'   => trim($row['end']            ?? '17:00'),
                'qualification'   => trim($row['qualification']  ?? ''),
                'department'      => 'General Education',
                'employment_type' => 'Full-time',
                'max_units'       => 21,
                'status'          => 'active',
            ];
            if (saveTeacher($data, 0)) $imported++; else $skipped++;
        }
        flash('success',"Import done: $imported added, $skipped skipped (duplicates/errors).");
        redirect('teachers.php');
    }
}

$teachers = getAllTeachers();
$flashMsg = flash('success');
$flashErr = flash('error');

// Profile review
$reviewId      = (int)($_GET['review'] ?? 0);
$reviewProfile = $reviewId ? getTeacherProfile($reviewId) : null;

$viewMode  = $_GET['view'] ?? 'table';
$allDays   = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
require_once 'includes/Header.php';
?>

<?php if ($reviewProfile): ?>
<!-- ══ PROFILE REVIEW PANEL ══ -->
<div style="margin-bottom:20px;">
  <a href="teachers.php" class="btn btn-ghost btn-sm">← Back to Faculty List</a>
</div>

<div class="page-header">
  <div class="page-header-left">
    <?php
    $initials = strtoupper(implode('', array_map(fn($w)=>$w[0], array_slice(explode(' ',$reviewProfile['full_name']),0,2))));
    $exp      = json_decode($reviewProfile['expertise_areas']??'[]',true) ?: [];
    $days     = array_filter(array_map('trim',explode(',',$reviewProfile['available_days'])));
    ?>
    <div style="display:flex;align-items:center;gap:16px;">
      <div style="width:56px;height:56px;border-radius:50%;background:var(--red);color:white;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:1.1rem;">
        <?= escape($initials) ?>
      </div>
      <div>
        <h1 class="page-title" style="margin-bottom:2px;"><?= escape($reviewProfile['full_name']) ?></h1>
        <p class="page-subtitle"><?= escape($reviewProfile['employee_id']) ?> &bull; <?= escape($reviewProfile['qualification']) ?> &bull; <?= escape($reviewProfile['department']) ?></p>
      </div>
    </div>
  </div>
  <div class="page-header-right">
    <button class="btn btn-ghost btn-sm" onclick='editTeacher(<?= json_encode($reviewProfile) ?>)'>Edit Profile</button>
    <a href="teachers.php?review=<?= $reviewId ?>" class="btn btn-outline btn-sm">
      <svg viewBox="0 0 20 20" fill="currentColor" width="14" height="14"><path fill-rule="evenodd" d="M4 2a1 1 0 011 1v2.101a7.002 7.002 0 0111.601 2.566 1 1 0 11-1.885.666A5.002 5.002 0 005.999 7H9a1 1 0 010 2H4a1 1 0 01-1-1V3a1 1 0 011-1zm.008 9.057a1 1 0 011.276.61A5.002 5.002 0 0014.001 13H11a1 1 0 110-2h5a1 1 0 011 1v5a1 1 0 11-2 0v-2.101a7.002 7.002 0 01-11.601-2.566 1 1 0 01.61-1.276z" clip-rule="evenodd"/></svg>
      Re-run AI Match
    </a>
  </div>
</div>

<div style="display:grid;grid-template-columns:300px 1fr;gap:20px;">

  <!-- Left: Profile Info -->
  <div>
    <div class="card" style="margin-bottom:16px;">
      <div class="card-header"><span class="card-title">Expertise Areas</span></div>
      <div class="card-body">
        <?php if (empty($exp)): ?>
          <span class="badge badge-red">No expertise set</span>
        <?php else: ?>
          <div style="display:flex;flex-wrap:wrap;gap:5px;">
            <?php foreach ($exp as $e): ?>
              <span class="badge badge-blue" style="font-size:.76rem;"><?= escape($e) ?></span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="card" style="margin-bottom:16px;">
      <div class="card-header"><span class="card-title">Availability</span></div>
      <div class="card-body">
        <div style="display:flex;gap:4px;margin-bottom:10px;">
          <?php foreach ($allDays as $d):
            $on = in_array($d,$days);
          ?>
          <div style="flex:1;text-align:center;padding:6px 0;border-radius:4px;font-size:.7rem;font-weight:700;
            background:<?=$on?'var(--red)':'var(--surface2)'?>;color:<?=$on?'white':'var(--text-3)'?>;">
            <?= $d[0] ?>
          </div>
          <?php endforeach; ?>
        </div>
        <div style="font-size:.82rem;color:var(--text-2);">
          ⏰ <?= date('g:i A',strtotime($reviewProfile['available_start'])) ?> – <?= date('g:i A',strtotime($reviewProfile['available_end'])) ?>
        </div>
        <div style="margin-top:10px;padding-top:10px;border-top:1px solid var(--border);">
          <div style="font-size:.72rem;color:var(--text-3);">Max Load</div>
          <strong style="font-family:'Crimson Pro',serif;font-size:1.6rem;"><?= $reviewProfile['max_units'] ?></strong>
          <span class="text-muted"> units</span>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><span class="card-title">AI Match Status</span></div>
      <div class="card-body">
        <?php if ($reviewProfile['ai_matched_at']): ?>
          <div class="badge badge-green" style="margin-bottom:8px;">✓ Matched</div><br>
          <span style="font-size:.76rem;color:var(--text-3);">Last run: <?= date('M j, Y g:i A',strtotime($reviewProfile['ai_matched_at'])) ?></span><br>
          <strong style="font-size:1.4rem;font-family:'Crimson Pro',serif;color:var(--red);"><?= $reviewProfile['match_count'] ?></strong>
          <span style="font-size:.8rem;color:var(--text-2);"> subjects matched</span>
        <?php else: ?>
          <span class="badge badge-red">Not yet matched</span><br>
          <small class="text-muted">Save the profile to trigger AI matching</small>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Right: Matched Subjects -->
  <div class="card">
    <div class="card-header">
      <span class="card-title">
        Subjects This Teacher Can Teach
        <span class="badge badge-blue" style="margin-left:6px;"><?= $reviewProfile['match_count'] ?> subjects</span>
      </span>
      <span style="font-size:.76rem;color:var(--text-3);">Determined by GEMINI AI based on expertise</span>
    </div>
    <div class="card-body no-pad">
      <?php if (empty($reviewProfile['matched_subjects'])): ?>
        <div class="empty-state">
          <svg viewBox="0 0 20 20" fill="currentColor"><path d="M9 4.804A7.968 7.968 0 005.5 4c-1.255 0-2.443.29-3.5.804v10A7.969 7.969 0 015.5 14c1.669 0 3.218.51 4.5 1.385A7.962 7.962 0 0114.5 14c1.255 0 2.443.29 3.5.804v-10A7.968 7.968 0 0014.5 4c-1.255 0-2.443.29-3.5.804V12a1 1 0 11-2 0V4.804z"/></svg>
          <div class="empty-state-title">No subjects matched yet</div>
          <div class="empty-state-sub">
            <?php if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === 'AIzaSyA06pLDqaBDfvmRRg8NH_ky0DvSWM-JNtc'): ?>
              Set your Gemini API key in Config.php first
            <?php else: ?>
              Save the teacher profile to trigger AI matching
            <?php endif; ?>
          </div>
        </div>
      <?php else: ?>
        <?php foreach ($reviewProfile['matched_by_dept'] as $deptCode => $dept): ?>
          <div style="padding:10px 16px 4px;background:var(--surface);border-bottom:1px solid var(--border);">
            <span style="font-size:.72rem;font-weight:700;color:var(--text-3);text-transform:uppercase;letter-spacing:.06em;">
              <?= escape($deptCode) ?> — <?= escape($dept['name']) ?>
            </span>
          </div>
          <div class="table-wrapper">
            <table style="font-size:.83rem;">
              <thead>
                <tr><th>Code</th><th>Subject Name</th><th>Area</th><th>Units</th><th>Year</th><th>Semester</th><th>Schedule</th></tr>
              </thead>
              <tbody>
                <?php foreach ($dept['subjects'] as $s): ?>
                <tr>
                  <td class="td-code"><?= escape($s['subject_code']) ?></td>
                  <td><strong><?= escape($s['subject_name']) ?></strong></td>
                  <td><span class="badge badge-blue" style="font-size:.68rem;"><?= escape($s['subject_area']) ?></span></td>
                  <td><strong><?= $s['units'] ?></strong></td>
                  <td><?= escape($s['year_level']) ?></td>
                  <td><?= escape($s['semester']) ?></td>
                  <td style="white-space:nowrap;font-size:.76rem;">
                    <?php if ($s['sched_days']): ?>
                      <span class="badge badge-gray" style="font-size:.65rem;"><?= escape($s['sched_days']) ?></span><br>
                      <?= $s['sched_start'] ? date('g:i A',strtotime($s['sched_start'])).' – '.date('g:i A',strtotime($s['sched_end']??$s['sched_start'])) : '—' ?>
                    <?php else: ?>
                      <span class="text-muted">No sched</span>
                    <?php endif; ?>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php else: ?>
<!-- ══ MAIN FACULTY LIST ══ -->
<div class="page-header">
  <div class="page-header-left">
    <h1 class="page-title">Faculty Profiles</h1>
    <p class="page-subtitle"><?= count($teachers) ?> teacher(s) registered</p>
  </div>
  <div class="page-header-right">
    <div style="display:flex;border:1px solid var(--border);border-radius:var(--radius-sm);overflow:hidden;margin-right:6px;">
      <a href="?view=table"   class="btn btn-ghost btn-sm" style="border-radius:0;<?=$viewMode==='table'  ?'background:var(--red-light);color:var(--red);':''?>">Table</a>
      <a href="?view=profile" class="btn btn-ghost btn-sm" style="border-radius:0;border-left:1px solid var(--border);<?=$viewMode==='profile'?'background:var(--red-light);color:var(--red);':''?>">Cards</a>
    </div>
    <input type="text" id="teacherSearch" placeholder="Search faculty…"
      style="padding:7px 12px;border:1px solid var(--border);border-radius:var(--radius-sm);font-size:.84rem;width:190px;"
      onkeyup="filterTable('teacherSearch','mainTable')">
    <!-- Rebuild all AI matches -->
    <form method="POST" style="display:inline;">
      <input type="hidden" name="action" value="rebuild_matches">
      <button type="submit" class="btn btn-outline"
        onclick="return confirm('Re-run AI matching for ALL teachers? This calls the Claude API for each teacher.')">
        🤖 Refresh All Matches
      </button>
    </form>
    <button class="btn btn-outline" onclick="openModal('importModal')">Import CSV</button>
    <button class="btn btn-primary" onclick="resetForm();openModal('addModal')">+ Add Teacher</button>
  </div>
</div>

<?php if ($flashMsg): ?><div class="alert alert-success" data-autohide><?= escape($flashMsg) ?></div><?php endif; ?>
<?php if ($flashErr): ?><div class="alert alert-error"  data-autohide><?= escape($flashErr) ?></div><?php endif; ?>

<?php if ($viewMode === 'table'): ?>
<div class="card">
  <div class="card-body no-pad">
    <div class="table-wrapper">
      <table id="mainTable">
        <thead>
          <tr>
            <th>Employee ID</th><th>Name</th><th>Expertise Areas</th>
            <th>Available Days</th><th>Max Units</th><th>AI Match</th><th>Status</th><th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($teachers as $t):
            $exp  = json_decode($t['expertise_areas']??'[]',true) ?: [];
            $days = array_filter(array_map('trim',explode(',',$t['available_days'])));
            $ms   = getTeacherMatchStatus($t['id']);
          ?>
          <tr>
            <td class="td-code"><?= escape($t['employee_id']) ?></td>
            <td>
              <strong><?= escape($t['full_name']) ?></strong><br>
              <small class="text-muted"><?= escape($t['qualification']) ?></small>
            </td>
            <td>
              <?php if (empty($exp)): ?>
                <span class="badge badge-red" style="font-size:.68rem;">⚠ None set</span>
              <?php else: ?>
                <?php foreach (array_slice($exp,0,3) as $e): ?>
                  <span class="badge badge-blue" style="margin:1px;font-size:.68rem;"><?= escape($e) ?></span>
                <?php endforeach; ?>
                <?php if (count($exp)>3): ?><span class="text-muted" style="font-size:.72rem;">+<?= count($exp)-3 ?> more</span><?php endif; ?>
              <?php endif; ?>
            </td>
            <td>
              <div style="display:flex;gap:2px;">
                <?php foreach ($allDays as $d):
                  $on = in_array($d,$days);
                ?>
                <span style="font-size:.62rem;font-weight:700;padding:2px 4px;border-radius:3px;
                  background:<?=$on?'var(--red-light)':'var(--surface2)'?>;
                  color:<?=$on?'var(--red)':'var(--text-3)'?>;
                  border:1px solid <?=$on?'var(--red-border)':'var(--border)'?>;"><?= $d ?></span>
                <?php endforeach; ?>
              </div>
            </td>
            <td><strong><?= $t['max_units'] ?></strong> units</td>
            <td>
              <?php if ($ms['cnt'] > 0): ?>
                <a href="?review=<?= $t['id'] ?>" style="text-decoration:none;">
                  <span class="badge badge-green" style="cursor:pointer;">✓ <?= $ms['cnt'] ?> subjects →</span>
                </a>
              <?php elseif ($t['ai_matched_at']): ?>
                <a href="?review=<?= $t['id'] ?>" style="text-decoration:none;">
                  <span class="badge badge-yellow" style="cursor:pointer;">0 matches →</span>
                </a>
              <?php else: ?>
                <span class="badge badge-gray">Pending</span>
              <?php endif; ?>
            </td>
            <td>
              <span class="badge <?= $t['status']==='active'?'badge-green':($t['status']==='on_leave'?'badge-yellow':'badge-gray') ?>">
                <?= ucfirst(str_replace('_',' ',$t['status'])) ?>
              </span>
            </td>
            <td style="white-space:nowrap;">
              <a href="?review=<?= $t['id'] ?>" class="btn btn-ghost btn-sm">Review</a>
              <button class="btn btn-ghost btn-sm" onclick='editTeacher(<?= json_encode($t) ?>)'>Edit</button>
              <form method="POST" style="display:inline;">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $t['id'] ?>">
                <button type="button" class="btn btn-ghost btn-sm text-red"
                  onclick="if(confirm('Remove <?= escape($t['full_name']) ?>?')) this.form.submit()">Remove</button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($teachers)): ?>
          <tr><td colspan="8"><div class="empty-state">
            <svg viewBox="0 0 20 20" fill="currentColor"><path d="M13 6a3 3 0 11-6 0 3 3 0 016 0zM18 8a2 2 0 11-4 0 2 2 0 014 0zM14 15a4 4 0 00-8 0v3h8v-3z"/></svg>
            <div class="empty-state-title">No faculty yet</div>
            <div class="empty-state-sub">Add teachers manually or import a CSV</div>
          </div></td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php else: ?>
<!-- Profile Cards -->
<div id="mainTable" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px;">
  <?php foreach ($teachers as $t):
    $exp      = json_decode($t['expertise_areas']??'[]',true) ?: [];
    $days     = array_filter(array_map('trim',explode(',',$t['available_days'])));
    $ms       = getTeacherMatchStatus($t['id']);
    $initials = strtoupper(implode('',array_map(fn($w)=>$w[0],array_slice(explode(' ',$t['full_name']),0,2))));
  ?>
  <div class="card" style="margin:0;">
    <div class="card-body">
      <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
        <div style="width:40px;height:40px;border-radius:50%;background:var(--red);color:white;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:.88rem;flex-shrink:0;"><?= escape($initials) ?></div>
        <div style="flex:1;min-width:0;">
          <div style="font-weight:600;font-size:.9rem;"><?= escape($t['full_name']) ?></div>
          <div style="font-size:.72rem;color:var(--text-3);"><?= escape($t['employee_id']) ?></div>
        </div>
        <span class="badge <?= $t['status']==='active'?'badge-green':'badge-gray' ?>"><?= ucfirst($t['status']) ?></span>
      </div>
      <div style="display:flex;flex-wrap:wrap;gap:3px;margin-bottom:10px;">
        <?php foreach (array_slice($exp,0,3) as $e): ?>
          <span class="badge badge-blue" style="font-size:.68rem;"><?= escape($e) ?></span>
        <?php endforeach; ?>
      </div>
      <div style="display:flex;gap:2px;margin-bottom:8px;">
        <?php foreach ($allDays as $d):
          $on=in_array($d,$days);
        ?>
        <div style="flex:1;text-align:center;padding:3px 0;border-radius:3px;font-size:.62rem;font-weight:700;
          background:<?=$on?'var(--red)':'var(--surface2)'?>;color:<?=$on?'white':'var(--text-3)'?>;">
          <?= $d[0] ?>
        </div>
        <?php endforeach; ?>
      </div>
      <div style="display:flex;justify-content:space-between;align-items:center;padding-top:10px;border-top:1px solid var(--border);">
        <?php if ($ms['cnt']>0): ?>
          <span class="badge badge-green">✓ <?= $ms['cnt'] ?> subjects</span>
        <?php else: ?>
          <span class="badge badge-gray">No AI match</span>
        <?php endif; ?>
        <a href="?review=<?= $t['id'] ?>" class="btn btn-primary btn-sm">Review</a>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div style="margin-top:20px;text-align:right;">
  <form method="POST" style="display:inline;"
    onsubmit="return confirm('Delete ALL faculty?')&&confirm('Final check: proceed?')">
    <input type="hidden" name="action" value="clear_all">
    <button type="submit" class="btn btn-outline" style="color:var(--red);border-color:var(--red-border);font-size:.82rem;">Clear All Faculty</button>
  </form>
</div>
<?php endif; ?>

<!-- ADD/EDIT MODAL -->
<div class="modal-backdrop" id="addModal">
  <div class="modal" style="max-width:560px;">
    <div class="modal-header">
      <span class="modal-title" id="modalTitle">Add Teacher</span>
      <button class="modal-close" onclick="closeModal('addModal')">×</button>
    </div>
    <form method="POST">
      <div class="modal-body" style="display:grid;grid-template-columns:1fr 1fr;gap:12px;max-height:72vh;overflow-y:auto;">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" id="edit_id" value="0">
        <div class="form-group"><label>Employee ID *</label><input type="text" name="employee_id" id="edit_eid" placeholder="EMP-001" required></div>
        <div class="form-group"><label>Full Name *</label><input type="text" name="full_name" id="edit_name" required></div>
        <div class="form-group" style="grid-column:1/3"><label>Email</label><input type="email" name="email" id="edit_email"></div>
        <div class="form-group" style="grid-column:1/3">
          <label>Expertise Areas * <small class="text-muted">— comma-separated, used by Claude AI for matching</small></label>
          <input type="text" name="expertise_areas" id="edit_exp" placeholder="e.g. Mathematics, Calculus, Statistics">
          <div id="expTagPreview" style="margin-top:5px;display:flex;flex-wrap:wrap;gap:3px;"></div>
        </div>
        <div class="form-group" style="grid-column:1/3">
          <label>Available Days *</label>
          <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:4px;">
            <?php foreach ($allDays as $d): ?>
            <label class="day-label" style="display:flex;align-items:center;gap:4px;cursor:pointer;padding:5px 12px;border-radius:var(--radius-sm);border:1px solid var(--border);font-size:.82rem;font-weight:500;transition:all .15s;user-select:none;">
              <input type="checkbox" name="available_days[]" value="<?= $d ?>" id="day_<?= $d ?>" style="display:none;" onchange="highlightDay(this)">
              <?= $d ?>
            </label>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="form-group"><label>From</label><input type="time" name="available_start" id="edit_start" value="07:00"></div>
        <div class="form-group"><label>Until</label><input type="time" name="available_end" id="edit_end" value="17:00"></div>
        <div class="form-group"><label>Qualification</label><input type="text" name="qualification" id="edit_qual" placeholder="PhD, MS, BSc"></div>
        <div class="form-group"><label>Department</label><input type="text" name="department" id="edit_dept" value="General Education"></div>
        <div class="form-group">
          <label>Employment Type</label>
          <select name="employment_type" id="edit_emptype" onchange="autoMaxUnits(this)">
            <option value="Full-time">Full-time</option><option value="Part-time">Part-time</option><option value="Temporary">Temporary</option>
          </select>
        </div>
        <div class="form-group"><label>Max Units</label><input type="number" name="max_units" id="edit_maxu" value="21" min="1" max="40"></div>
        <div class="form-group" style="grid-column:1/3">
          <label>Status</label>
          <select name="status" id="edit_status">
            <option value="active">Active</option><option value="inactive">Inactive</option><option value="on_leave">On Leave</option>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" onclick="closeModal('addModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Teacher</button>
      </div>
    </form>
  </div>
</div>

<!-- IMPORT MODAL -->
<div class="modal-backdrop" id="importModal">
  <div class="modal" style="max-width:520px;">
    <div class="modal-header"><span class="modal-title">Import Teachers via CSV</span><button class="modal-close" onclick="closeModal('importModal')">×</button></div>
    <div class="modal-body">
      <div style="background:var(--surface);border-radius:var(--radius-sm);padding:12px;margin-bottom:12px;font-size:.78rem;line-height:1.7;">
        <strong>Columns:</strong> employee_id, full_name, email, expertise_areas, available_days, start_time, end_time, qualification<br>
        <strong>Duplicates:</strong> Rows with existing employee_id are automatically skipped.
      </div>
      <div class="import-zone" onclick="document.getElementById('csvFile').click()">
        <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M3 17a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zM6.293 6.707a1 1 0 010-1.414l3-3a1 1 0 011.414 0l3 3a1 1 0 01-1.414 1.414L11 5.414V13a1 1 0 11-2 0V5.414L7.707 6.707a1 1 0 01-1.414 0z" clip-rule="evenodd"/></svg>
        <div class="import-zone-title">Click or drag CSV file here</div>
        <div class="import-zone-sub">Duplicates (same employee_id) will be skipped automatically</div>
      </div>
      <input type="file" id="csvFile" accept=".csv" style="display:none" onchange="handleCSVImport(this)">
      <div id="importPreview" style="display:none;margin-top:10px;">
        <p id="importStatus" style="font-size:.82rem;color:var(--text-2);margin-bottom:6px;"></p>
        <div class="table-wrapper" style="max-height:140px;overflow-y:auto;">
          <table style="font-size:.75rem;"><thead><tr><th>ID</th><th>Name</th><th>Expertise</th><th>Days</th></tr></thead>
          <tbody id="importPreviewBody"></tbody></table>
        </div>
      </div>
      <form method="POST" id="importForm"><input type="hidden" name="action" value="import"><input type="hidden" name="import_data" id="importData"></form>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-outline" onclick="closeModal('importModal')">Cancel</button>
      <button type="button" class="btn btn-primary" id="confirmImportBtn" disabled onclick="document.getElementById('importForm').submit()">Confirm Import</button>
    </div>
  </div>
</div>

<script>
const allDays = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];

function highlightDay(cb) {
  const l = cb.closest('label');
  l.style.background  = cb.checked ? 'var(--red-light)' : '';
  l.style.color       = cb.checked ? 'var(--red)'       : '';
  l.style.borderColor = cb.checked ? 'var(--red-border)': 'var(--border)';
}
function autoMaxUnits(sel) {
  document.getElementById('edit_maxu').value = {'Full-time':21,'Part-time':12,'Temporary':9}[sel.value]||21;
}
document.getElementById('edit_exp')?.addEventListener('input', function() {
  document.getElementById('expTagPreview').innerHTML =
    this.value.split(',').map(s=>s.trim()).filter(Boolean)
      .map(t=>`<span class="badge badge-blue" style="font-size:.7rem;">${t}</span>`).join('');
});
function resetForm() {
  document.getElementById('modalTitle').textContent='Add Teacher';
  ['edit_id','edit_eid','edit_name','edit_email','edit_exp','edit_qual'].forEach(id=>{
    const el=document.getElementById(id); if(el) el.value=id==='edit_id'?'0':'';
  });
  document.getElementById('expTagPreview').innerHTML='';
  document.getElementById('edit_start').value='07:00';
  document.getElementById('edit_end').value='17:00';
  document.getElementById('edit_dept').value='General Education';
  document.getElementById('edit_maxu').value='21';
  document.getElementById('edit_emptype').value='Full-time';
  document.getElementById('edit_status').value='active';
  allDays.forEach(d=>{ const cb=document.getElementById('day_'+d); if(cb){cb.checked=false;highlightDay(cb);} });
}
function editTeacher(t) {
  document.getElementById('modalTitle').textContent='Edit Teacher';
  document.getElementById('edit_id').value   =t.id;
  document.getElementById('edit_eid').value  =t.employee_id;
  document.getElementById('edit_name').value =t.full_name;
  document.getElementById('edit_email').value=t.email||'';
  document.getElementById('edit_start').value=(t.available_start||'').substring(0,5);
  document.getElementById('edit_end').value  =(t.available_end  ||'').substring(0,5);
  document.getElementById('edit_qual').value =t.qualification||'';
  document.getElementById('edit_dept').value =t.department||'General Education';
  document.getElementById('edit_maxu').value =t.max_units;
  document.getElementById('edit_emptype').value=t.employment_type||'Full-time';
  document.getElementById('edit_status').value =t.status;
  let exp=t.expertise_areas||'';
  try{exp=JSON.parse(exp).join(', ');}catch(e){}
  document.getElementById('edit_exp').value=exp;
  document.getElementById('expTagPreview').innerHTML=
    exp.split(',').map(s=>s.trim()).filter(Boolean)
       .map(x=>`<span class="badge badge-blue" style="font-size:.7rem;">${x}</span>`).join('');
  const active=(t.available_days||'').split(',').map(s=>s.trim());
  allDays.forEach(d=>{ const cb=document.getElementById('day_'+d); if(cb){cb.checked=active.includes(d);highlightDay(cb);} });
  openModal('addModal');
}
function handleCSVImport(input) {
  const file=input.files[0]; if(!file) return;
  const reader=new FileReader();
  reader.onload=e=>{
    const lines=e.target.result.trim().split('\n');
    const regex=/,(?=(?:(?:[^"]*"){2})*[^"]*$)/;
    const data=[];
    lines.slice(1).forEach(line=>{
      if(!line.trim()) return;
      const c=line.split(regex).map(x=>x.trim().replace(/^"|"$/g,''));
      if(c.length>=7) data.push({employee_id:c[0],full_name:c[1],email:c[2],expertise_areas:c[3],days:c[4],start:c[5],end:c[6],qualification:c[7]||''});
    });
    if(data.length>0){
      document.getElementById('importData').value=JSON.stringify(data);
      document.getElementById('importStatus').textContent=`✅ ${data.length} records ready. Duplicates will be skipped.`;
      document.getElementById('confirmImportBtn').disabled=false;
      document.getElementById('importPreviewBody').innerHTML=
        data.slice(0,5).map(r=>`<tr><td>${r.employee_id}</td><td>${r.full_name}</td><td>${r.expertise_areas}</td><td>${r.days}</td></tr>`).join('')+
        (data.length>5?`<tr><td colspan="4" class="text-muted">...+${data.length-5} more</td></tr>`:'');
    } else {
      document.getElementById('importStatus').textContent='❌ No valid rows. Check format.';
    }
    document.getElementById('importPreview').style.display='block';
  };
  reader.readAsText(file);
}
function filterTable(inputId,tableId){
  const q=(document.getElementById(inputId)?.value||'').toLowerCase();
  const el=document.getElementById(tableId);
  if(!el) return;
  el.querySelectorAll('tbody tr').forEach(r=>r.style.display=r.textContent.toLowerCase().includes(q)?'':'none');
  if(el.tagName!=='TABLE') el.querySelectorAll(':scope > div').forEach(c=>c.style.display=c.textContent.toLowerCase().includes(q)?'':'none');
}
</script>
<?php require_once 'includes/Footer.php'; ?>