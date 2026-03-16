<?php
require_once 'Config.php';
require_once 'includes/Functions.php';
$conn = getDB();
?>
<!DOCTYPE html>
<html>
<head>
<style>
body{font-family:sans-serif;padding:30px;max-width:800px;}
.ok{color:green;font-weight:600;} .fail{color:red;font-weight:600;}
pre{background:#f5f5f5;padding:12px;border-radius:6px;font-size:.82rem;overflow-x:auto;}
h2{margin-top:24px;border-bottom:2px solid #eee;padding-bottom:6px;}
</style>
</head>
<body>
<h1>🔧 Match Debug — Final</h1>

<?php
$teachers = getAllTeachers('active');
$t        = $teachers[0] ?? null;
if (!$t) { echo "<p class='fail'>No teachers.</p>"; exit; }
$teacherId = $t['id'];
$exp       = json_decode($t['expertise_areas']??'[]',true)?:[];
$expStr    = implode(', ', $exp);

echo "<p>Teacher ID <strong>$teacherId</strong>: {$t['full_name']}<br>";
echo "Expertise: <code>$expStr</code></p>";

// Get subjects exactly as buildTeacherSubjectMatches does
$subjects = getAllSubjects('active');
echo "<h2>1. Subject keys available</h2>";
$first = $subjects[0] ?? [];
echo "<p>Keys in first subject: <code>".implode(', ', array_keys($first))."</code></p>";
echo "<p>subject_name: <code>".($first['subject_name']??'MISSING')."</code></p>";
echo "<p>subject_area: <code>".($first['subject_area']??'MISSING')."</code></p>";

// Build the exact same prompt as buildTeacherSubjectMatches
$lines = [];
foreach ($subjects as $s) {
    $lines[] = "ID:{$s['id']}|{$s['subject_code']}|{$s['subject_name']}|Area:{$s['subject_area']}";
}
$subList = implode("\n", $lines);

$prompt = "You are a strict curriculum matching system.\n\n"
    ."TEACHER EXPERTISE: {$expStr}\n\n"
    ."TASK: From the subject list below, find subjects this teacher can teach based on their expertise area.\n"
    ."Rules:\n"
    ."- Match if the subject area directly relates to ANY of the teacher expertise items\n"
    ."- Example: expertise=Mathematics matches subject area=Mathematics, Calculus, Statistics\n"
    ."- Example: expertise=Programming matches subject area=Programming, Web Development, Data Structures\n"
    ."- Do NOT match unrelated subjects\n\n"
    ."SUBJECTS:\n{$subList}\n\n"
    ."OUTPUT RULES (STRICT):\n"
    ."- Output ONLY a raw JSON array of matching subject IDs\n"
    ."- Example output: [1,3,7]\n"
    ."- If no match: []\n"
    ."- NO text before or after the array\n"
    ."- NO markdown, NO explanation, NO backticks\n"
    ."- Start your response with [ and end with ]";

echo "<h2>2. Prompt built</h2>";
echo "<pre>".htmlspecialchars($prompt)."</pre>";

echo "<h2>3. Direct callGeminiAPI result</h2>";
$result = callGeminiAPI($prompt);
echo "<p>Returned: <code>".json_encode($result)."</code></p>";
if (!empty($result)) {
    echo "<p class='ok'>✅ callGeminiAPI works directly!</p>";
} else {
    echo "<p class='fail'>❌ callGeminiAPI returned empty</p>";
}

echo "<h2>4. buildTeacherSubjectMatches() run</h2>";
buildTeacherSubjectMatches($teacherId, $t['expertise_areas']);
$ms = getTeacherMatchStatus($teacherId);
echo "<p>Saved: <strong>{$ms['cnt']}</strong> matches</p>";

if ($ms['cnt'] > 0) {
    echo "<p class='ok'>✅ SUCCESS! Working now.</p>";
    $stmt = $conn->prepare("SELECT s.subject_code,s.subject_name FROM teacher_subject_matches tsm JOIN subjects s ON s.id=tsm.subject_id WHERE tsm.teacher_id=?");
    $stmt->bind_param("i",$teacherId); $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    echo "<pre>";
    foreach ($rows as $r) echo "  ✓ {$r['subject_code']} — {$r['subject_name']}\n";
    echo "</pre>";
    echo "<p>✅ Delete test_api.php and go to <a href='teachers.php?review=$teacherId'>Faculty → Review</a> to see results.</p>";
} else {
    echo "<p class='fail'>❌ Still 0. Check php_error.log for GRC error messages.</p>";
    echo "<p>Location: <code>C:\\xampp\\php\\logs\\php_error_log</code> or check XAMPP Control Panel → Apache → Logs</p>";
}
?>
<hr>
<p style="color:#999;font-size:.8rem;">⚠ Delete test_api.php after testing.</p>
</body>
</html>