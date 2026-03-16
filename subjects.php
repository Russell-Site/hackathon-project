<?php
require_once 'Config.php';
require_once 'includes/Functions.php';
$pageTitle  = 'Subject Catalog';
$activePage = 'subjects';
$conn = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id   = (int)($_POST['id'] ?? 0);
        $data = [
            'subject_code'  => strtoupper(trim($_POST['subject_code'])),
            'subject_name'  => trim($_POST['subject_name']),
            'subject_area'  => trim($_POST['subject_area']),
            'department_id' => (int)($_POST['department_id'] ?? 0) ?: null,
            'units'         => (int)($_POST['units'] ?? 3),
            'year_level'    => $_POST['year_level']     ?? '1st Year',
            'semester'      => $_POST['semester_field'] ?? '1st Semester',
            'sched_days'    => trim($_POST['sched_days'] ?? ''),
            'sched_start'   => $_POST['sched_start'] ?? null,
            'sched_end'     => $_POST['sched_end']   ?? null,
            'description'   => trim($_POST['description']  ?? ''),
            'prerequisites' => trim($_POST['prerequisites'] ?? ''),
            'status'        => $_POST['status'] ?? 'active',
        ];
        if (saveSubject($data, $id)) {
            flash('success', $id ? 'Subject updated.' : 'Subject added.');
        } else {
            flash('error', 'Save failed. Subject code may already exist.');
        }
        redirect('subjects.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) { deleteSubject($id); flash('success','Subject removed.'); }
        redirect('subjects.php');
    }

    // Import — skip duplicates based on subject_code
    if ($action === 'import') {
        $rows     = json_decode($_POST['import_data'] ?? '[]', true) ?: [];
        $imported = $skipped = 0;
        foreach ($rows as $row) {
            $code = strtoupper(trim($row['subject_code'] ?? ''));
            if (empty($code) || empty(trim($row['subject_name'] ?? ''))) continue;

            // Skip if subject_code already exists
            $chk = $conn->prepare("SELECT id FROM subjects WHERE subject_code=?");
            $chk->bind_param("s",$code); $chk->execute();
            if ($chk->get_result()->num_rows > 0) { $skipped++; continue; }

            // Resolve department_id from dept code string if provided
            $deptId = null;
            if (!empty($row['dept_code'])) {
                $ds = $conn->prepare("SELECT id FROM departments WHERE code=?");
                $deptCode = trim($row['dept_code']);
                $ds->bind_param("s", $deptCode); $ds->execute();
                $dr = $ds->get_result()->fetch_assoc();
                $deptId = $dr['id'] ?? null;
            }

            $data = [
                'subject_code'  => $code,
                'subject_name'  => trim($row['subject_name']  ?? ''),
                'subject_area'  => trim($row['subject_area']  ?? ''),
                'department_id' => $deptId,
                'units'         => (int)($row['units']        ?? 3),
                'year_level'    => trim($row['year_level']    ?? '1st Year'),
                'semester'      => trim($row['semester']      ?? '1st Semester'),
                'sched_days'    => trim($row['sched_days']    ?? ''),
                'sched_start'   => trim($row['sched_start']   ?? '') ?: null,
                'sched_end'     => trim($row['sched_end']     ?? '') ?: null,
                'description'   => '',
                'prerequisites' => trim($row['prerequisites'] ?? ''),
                'status'        => 'active',
            ];
            if (saveSubject($data, 0)) $imported++; else $skipped++;
        }
        flash('success',"Import done: $imported added, $skipped skipped (duplicates/errors).");
        redirect('subjects.php');
    }
}

$subjects    = getAllSubjects();
$departments = getAllDepartments();
$allTeachers = getAllTeachers('active');
$flashMsg    = flash('success');
$flashErr    = flash('error');

// Group by department for display
$byDept = [];
foreach ($subjects as $s) {
    $key = $s['dept_code'] ?? 'GEN';
    $byDept[$key]['label']      = ($s['dept_code'] ? $s['dept_code'].' — '.$s['dept_name'] : 'General / Unassigned');
    $byDept[$key]['subjects'][] = $s;
}
ksort($byDept);

$filterDept = $_GET['dept'] ?? '';

require_once 'includes/Header.php';
?>

<div class="page-header">
  <div class="page-header-left">
    <h1 class="page-title">Subject Catalog</h1>
    <p class="page-subtitle"><?= count($subjects) ?> subject(s) across <?= count($byDept) ?> department(s)</p>
  </div>
  <div class="page-header-right">
    <input type="text" id="subjectSearch" placeholder="Search subjects…"
      style="padding:7px 12px;border:1px solid var(--border);border-radius:var(--radius-sm);font-size:.84rem;width:190px;"
      onkeyup="filterRows()">
    <button class="btn btn-outline" onclick="openModal('importModal')">Import CSV</button>
    <button class="btn btn-primary" onclick="resetSubjectForm();openModal('addModal')">+ Add Subject</button>
  </div>
</div>

<?php if ($flashMsg): ?><div class="alert alert-success" data-autohide><?= escape($flashMsg) ?></div><?php endif; ?>
<?php if ($flashErr): ?><div class="alert alert-error"  data-autohide><?= escape($flashErr) ?></div><?php endif; ?>

<!-- Department Filter Tabs -->
<div class="tab-bar" style="flex-wrap:wrap;margin-bottom:16px;">
  <a href="subjects.php" class="tab-item <?= $filterDept===''?'active':'' ?>">All (<?= count($subjects) ?>)</a>
  <?php foreach ($byDept as $key => $d): ?>
  <a href="?dept=<?= urlencode($key) ?>" class="tab-item <?= $filterDept===$key?'active':'' ?>" style="font-size:.8rem;">
    <?= escape($d['label']) ?> (<?= count($d['subjects']) ?>)
  </a>
  <?php endforeach; ?>
</div>

<!-- Subjects grouped by department -->
<?php foreach ($byDept as $deptKey => $dept):
  if ($filterDept && $filterDept !== $deptKey) continue;
?>
<div class="card" style="margin-bottom:20px;" id="dept_<?= escape($deptKey) ?>">
  <div class="card-header" style="background:var(--surface);">
    <span class="card-title" style="color:var(--red);">
      <svg viewBox="0 0 20 20" fill="currentColor" width="16" height="16" style="vertical-align:-2px;margin-right:4px;"><path d="M10.394 2.08a1 1 0 00-.788 0l-7 3a1 1 0 000 1.84L5.25 8.051a.999.999 0 01.356-.257l4-1.714a1 1 0 11.788 1.838L7.667 9.088l1.94.831a1 1 0 00.787 0l7-3a1 1 0 000-1.838l-7-3zM3.31 9.397L5 10.12v4.102a8.969 8.969 0 00-1.05-.174 1 1 0 01-.89-.89 11.115 11.115 0 01.25-3.762zM9.3 16.573A9.026 9.026 0 007 14.935v-3.957l1.818.78a3 3 0 002.364 0l5.508-2.361a11.026 11.026 0 01.25 3.762 1 1 0 01-.89.89 8.968 8.968 0 00-5.35 2.524 1 1 0 01-1.4 0zM6 18a1 1 0 001-1v-2.065a8.935 8.935 0 00-2-.712V17a1 1 0 001 1z"/></svg>
      <?= escape($dept['label']) ?>
    </span>
    <span class="badge badge-gray"><?= count($dept['subjects']) ?> subjects</span>
  </div>
  <div class="card-body no-pad">
    <div class="table-wrapper">
      <table class="subjectTable">
        <thead>
          <tr>
            <th>Code</th><th>Subject Name</th><th>Area</th><th>Units</th>
            <th>Year Level</th><th>Semester</th>
            <th>Schedule <small style="font-weight:400;color:var(--text-3)">— availability filter</small></th>
            <th>Prerequisites</th>
            <th>Qualified + Available Teachers</th>
            <th>Status</th><th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($dept['subjects'] as $s):
            $qualified = getQualifiedTeachers($s, $allTeachers);
          ?>
          <tr>
            <td class="td-code"><?= escape($s['subject_code']) ?></td>
            <td><strong><?= escape($s['subject_name']) ?></strong></td>
            <td><span class="badge badge-blue" style="font-size:.68rem;"><?= escape($s['subject_area']) ?></span></td>
            <td><strong><?= $s['units'] ?></strong></td>
            <td><?= escape($s['year_level']) ?></td>
            <td><?= escape($s['semester']) ?></td>
            <td style="white-space:nowrap;font-size:.78rem;">
              <?php if ($s['sched_days']): ?>
                <span class="badge badge-gray" style="font-size:.65rem;"><?= escape($s['sched_days']) ?></span><br>
                <?= $s['sched_start'] ? date('g:i A',strtotime($s['sched_start'])).' – '.date('g:i A',strtotime($s['sched_end']??$s['sched_start'])) : '' ?>
              <?php else: ?>
                <span class="text-muted">—</span>
              <?php endif; ?>
            </td>
            <td class="text-muted">
              <?= $s['prerequisites'] ? escape($s['prerequisites']) : '—' ?>
            </td>
            <td style="min-width:200px;">
              <?php if (empty($qualified)): ?>
                <span class="badge badge-red" style="font-size:.68rem;">⚠ No AI match</span>
              <?php else: ?>
                <?php
                $hasAvail = false;
                foreach ($qualified as $qt):
                    $avail = teacherIsAvailable($qt, $s);
                    if ($avail) $hasAvail = true;
                ?>
                  <div style="margin-bottom:3px;display:flex;align-items:center;gap:4px;">
                    <?php if ($avail): ?>
                      <span style="font-size:.68rem;background:var(--success-bg);color:var(--success);
                        padding:2px 7px;border-radius:20px;border:1px solid #6EE7B7;white-space:nowrap;">
                        ✓ <?= escape($qt['full_name']) ?>
                      </span>
                    <?php else: ?>
                      <span style="font-size:.68rem;background:var(--warning-bg);color:var(--warning);
                        padding:2px 7px;border-radius:20px;border:1px solid #FCD34D;white-space:nowrap;text-decoration:line-through;opacity:.7;"
                        title="Expertise match but schedule conflict">
                        ✗ <?= escape($qt['full_name']) ?>
                      </span>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
                <?php if (!$hasAvail && !empty($s['sched_days'])): ?>
                  <div style="font-size:.66rem;color:var(--red);margin-top:2px;">⚠ No one available for this schedule</div>
                <?php endif; ?>
              <?php endif; ?>
            </td>
            <td><span class="badge <?= $s['status']==='active'?'badge-green':'badge-gray' ?>"><?= ucfirst($s['status']) ?></span></td>
            <td style="white-space:nowrap;">
              <button class="btn btn-ghost btn-sm" onclick='editSubject(<?= json_encode($s) ?>)'>Edit</button>
              <form method="POST" style="display:inline;">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $s['id'] ?>">
                <button type="button" class="btn btn-ghost btn-sm text-red"
                  onclick="if(confirm('Remove <?= escape($s['subject_code']) ?>?')) this.form.submit()">Remove</button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php endforeach; ?>

<?php if (empty($subjects)): ?>
<div class="empty-state">
  <svg viewBox="0 0 20 20" fill="currentColor"><path d="M9 4.804A7.968 7.968 0 005.5 4c-1.255 0-2.443.29-3.5.804v10A7.969 7.969 0 015.5 14c1.669 0 3.218.51 4.5 1.385A7.962 7.962 0 0114.5 14c1.255 0 2.443.29 3.5.804v-10A7.968 7.968 0 0014.5 4c-1.255 0-2.443.29-3.5.804V12a1 1 0 11-2 0V4.804z"/></svg>
  <div class="empty-state-title">No subjects yet</div>
  <div class="empty-state-sub">Add subjects manually or import a CSV</div>
</div>
<?php endif; ?>

<!-- ADD/EDIT MODAL -->
<div class="modal-backdrop" id="addModal">
  <div class="modal" style="max-width:560px;">
    <div class="modal-header">
      <span class="modal-title" id="subjectModalTitle">Add Subject</span>
      <button class="modal-close" onclick="closeModal('addModal')">×</button>
    </div>
    <form method="POST">
      <div class="modal-body" style="display:grid;grid-template-columns:1fr 1fr;gap:12px;max-height:72vh;overflow-y:auto;">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" id="sub_id" value="0">

        <div class="form-group"><label>Subject Code *</label><input type="text" name="subject_code" id="sub_code" placeholder="IT101" required></div>
        <div class="form-group"><label>Units *</label><input type="number" name="units" id="sub_units" value="3" min="1" max="9" required></div>
        <div class="form-group" style="grid-column:1/3"><label>Subject Name *</label><input type="text" name="subject_name" id="sub_name" required></div>
        <div class="form-group" style="grid-column:1/3">
          <label>Subject Area * <small class="text-muted">— matched against teacher expertise by AI</small></label>
          <select name="subject_area" id="sub_area">
            <?php foreach (SUBJECT_AREAS as $a): ?><option value="<?= escape($a) ?>"><?= escape($a) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="form-group" style="grid-column:1/3">
          <label>Department</label>
          <select name="department_id" id="sub_dept">
            <option value="">— General / Unassigned —</option>
            <?php foreach ($departments as $d): ?>
            <option value="<?= $d['id'] ?>"><?= escape($d['code']) ?> — <?= escape($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group"><label>Year Level</label>
          <select name="year_level" id="sub_year">
            <?php foreach (YEAR_LEVELS as $yl): ?><option><?= escape($yl) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="form-group"><label>Semester</label>
          <select name="semester_field" id="sub_sem">
            <?php foreach (SEMESTERS as $sem): ?><option><?= escape($sem) ?></option><?php endforeach; ?>
          </select>
        </div>
        <!-- Schedule — used for availability checking -->
        <div class="form-group" style="grid-column:1/3">
          <label>Schedule Days <small class="text-muted">— checked against teacher availability</small></label>
          <input type="text" name="sched_days" id="sub_sched_days" placeholder="e.g. Mon,Wed,Fri">
        </div>
        <div class="form-group"><label>Schedule Start</label><input type="time" name="sched_start" id="sub_sched_start"></div>
        <div class="form-group"><label>Schedule End</label><input type="time" name="sched_end" id="sub_sched_end"></div>
        <div class="form-group" style="grid-column:1/3"><label>Prerequisites</label><input type="text" name="prerequisites" id="sub_prereq" placeholder="IT101, MATH101"></div>
        <div class="form-group" style="grid-column:1/3"><label>Description</label><textarea name="description" id="sub_desc" rows="2"></textarea></div>
        <div class="form-group" style="grid-column:1/3"><label>Status</label>
          <select name="status" id="sub_status"><option value="active">Active</option><option value="inactive">Inactive</option></select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" onclick="closeModal('addModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Subject</button>
      </div>
    </form>
  </div>
</div>

<!-- IMPORT MODAL -->
<div class="modal-backdrop" id="importModal">
  <div class="modal" style="max-width:540px;">
    <div class="modal-header"><span class="modal-title">Import Subjects via CSV</span><button class="modal-close" onclick="closeModal('importModal')">×</button></div>
    <div class="modal-body">
      <div style="background:var(--surface);border-radius:var(--radius-sm);padding:12px;margin-bottom:12px;font-size:.78rem;line-height:1.8;">
        <strong>Columns:</strong> subject_code, subject_name, subject_area, dept_code, units, year_level, semester, sched_days, sched_start, sched_end, prerequisites<br>
        <strong>Duplicates:</strong> Rows with existing subject_code are automatically skipped.<br>
        <strong>dept_code example:</strong> CCS, COA, COE
      </div>
      <div class="import-zone" onclick="document.getElementById('subCsvFile').click()">
        <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M3 17a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zM6.293 6.707a1 1 0 010-1.414l3-3a1 1 0 011.414 0l3 3a1 1 0 01-1.414 1.414L11 5.414V13a1 1 0 11-2 0V5.414L7.707 6.707a1 1 0 01-1.414 0z" clip-rule="evenodd"/></svg>
        <div class="import-zone-title">Click or drag CSV file here</div>
        <div class="import-zone-sub">Duplicates (same subject_code) skipped automatically</div>
      </div>
      <input type="file" id="subCsvFile" accept=".csv" style="display:none" onchange="handleSubjectCSV(this)">
      <div id="subImportPreview" style="display:none;margin-top:10px;">
        <p id="subImportStatus" style="font-size:.82rem;margin-bottom:6px;"></p>
        <div class="table-wrapper" style="max-height:140px;overflow-y:auto;">
          <table style="font-size:.75rem;"><thead><tr><th>Code</th><th>Name</th><th>Area</th><th>Dept</th><th>Units</th></tr></thead>
          <tbody id="subImportPreviewBody"></tbody></table>
        </div>
      </div>
      <form method="POST" id="subImportForm"><input type="hidden" name="action" value="import"><input type="hidden" name="import_data" id="subImportData"></form>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-outline" onclick="closeModal('importModal')">Cancel</button>
      <button type="button" class="btn btn-primary" id="confirmSubImport" disabled onclick="document.getElementById('subImportForm').submit()">Confirm Import</button>
    </div>
  </div>
</div>

<script>
function resetSubjectForm() {
  document.getElementById('subjectModalTitle').textContent='Add Subject';
  ['sub_id','sub_code','sub_name','sub_prereq','sub_desc','sub_sched_days','sub_sched_start','sub_sched_end'].forEach(id=>{
    const el=document.getElementById(id); if(el) el.value=id==='sub_id'?'0':'';
  });
  document.getElementById('sub_units').value='3';
  document.getElementById('sub_status').value='active';
  document.getElementById('sub_dept').value='';
  document.getElementById('sub_area').selectedIndex=0;
  document.getElementById('sub_year').selectedIndex=0;
  document.getElementById('sub_sem').selectedIndex=0;
}
function editSubject(s) {
  document.getElementById('subjectModalTitle').textContent='Edit Subject';
  document.getElementById('sub_id').value         =s.id;
  document.getElementById('sub_code').value        =s.subject_code;
  document.getElementById('sub_name').value        =s.subject_name;
  document.getElementById('sub_units').value       =s.units;
  document.getElementById('sub_prereq').value      =s.prerequisites||'';
  document.getElementById('sub_desc').value        =s.description||'';
  document.getElementById('sub_status').value      =s.status;
  document.getElementById('sub_sched_days').value  =s.sched_days||'';
  document.getElementById('sub_sched_start').value =(s.sched_start||'').substring(0,5);
  document.getElementById('sub_sched_end').value   =(s.sched_end||'').substring(0,5);
  setSelect('sub_area',s.subject_area);
  setSelect('sub_year',s.year_level);
  setSelect('sub_sem', s.semester);
  // Department
  const deptEl=document.getElementById('sub_dept');
  for(let i=0;i<deptEl.options.length;i++){
    if(parseInt(deptEl.options[i].value)===parseInt(s.department_id)){deptEl.selectedIndex=i;break;}
  }
  openModal('addModal');
}
function setSelect(id,val){
  const el=document.getElementById(id);
  for(let i=0;i<el.options.length;i++) if(el.options[i].value===val){el.selectedIndex=i;break;}
}
function handleSubjectCSV(input){
  const file=input.files[0]; if(!file) return;
  const reader=new FileReader();
  reader.onload=e=>{
    const lines=e.target.result.trim().split('\n');
    const regex=/,(?=(?:(?:[^"]*"){2})*[^"]*$)/;
    const data=[];
    lines.slice(1).forEach(line=>{
      if(!line.trim()) return;
      const c=line.split(regex).map(x=>x.trim().replace(/^"|"$/g,''));
      if(c.length>=7) data.push({
        subject_code:c[0],subject_name:c[1],subject_area:c[2],dept_code:c[3],
        units:c[4],year_level:c[5],semester:c[6],sched_days:c[7]||'',
        sched_start:c[8]||'',sched_end:c[9]||'',prerequisites:c[10]||''
      });
    });
    if(data.length>0){
      document.getElementById('subImportData').value=JSON.stringify(data);
      document.getElementById('subImportStatus').textContent=`✅ ${data.length} rows ready. Duplicate codes skipped.`;
      document.getElementById('confirmSubImport').disabled=false;
      document.getElementById('subImportPreviewBody').innerHTML=
        data.slice(0,5).map(r=>`<tr><td>${r.subject_code}</td><td>${r.subject_name}</td><td>${r.subject_area}</td><td>${r.dept_code}</td><td>${r.units}</td></tr>`).join('')+
        (data.length>5?`<tr><td colspan="5" class="text-muted">...+${data.length-5} more</td></tr>`:'');
    } else {
      document.getElementById('subImportStatus').textContent='❌ No valid rows. Need at least 7 columns.';
    }
    document.getElementById('subImportPreview').style.display='block';
  };
  reader.readAsText(file);
}
function filterRows(){
  const q=(document.getElementById('subjectSearch')?.value||'').toLowerCase();
  document.querySelectorAll('.subjectTable tbody tr').forEach(r=>{
    r.style.display=r.textContent.toLowerCase().includes(q)?'':'none';
  });
}
</script>
<?php require_once 'includes/Footer.php'; ?>