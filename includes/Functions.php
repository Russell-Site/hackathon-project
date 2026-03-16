<?php
/**
 * GRC Assignment System — Core Functions v4.0
 * Claude AI-powered teacher-subject matching
 */

// ══════════════════════════════════════════════════════
//  AUTH
// ══════════════════════════════════════════════════════
function login(string $username, string $password): bool {
    $conn = getDB();
    $stmt = $conn->prepare("SELECT id,password_hash,full_name,role FROM users WHERE username=? AND is_active=1");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row || !password_verify($password, $row['password_hash'])) return false;
    $_SESSION['user_id']   = $row['id'];
    $_SESSION['username']  = $username;
    $_SESSION['full_name'] = $row['full_name'];
    $_SESSION['role']      = $row['role'];
    return true;
}
function requireLogin(): void {
    if (empty($_SESSION['user_id'])) redirect('index.php');
}

// ══════════════════════════════════════════════════════
//  DEPARTMENTS
// ══════════════════════════════════════════════════════
function getAllDepartments(): array {
    return getDB()->query("SELECT * FROM departments ORDER BY code")->fetch_all(MYSQLI_ASSOC);
}

// ══════════════════════════════════════════════════════
//  TEACHERS
// ══════════════════════════════════════════════════════
function getAllTeachers(string $status = ''): array {
    $conn = getDB();
    $sql  = "SELECT * FROM teachers";
    if ($status) $sql .= " WHERE status='".mysqli_real_escape_string($conn,$status)."'";
    $sql .= " ORDER BY full_name";
    return $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
}

function getTeacher(int $id): ?array {
    $conn = getDB();
    $stmt = $conn->prepare("SELECT * FROM teachers WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

function saveTeacher(array $data, int $id = 0): bool {
    $conn = getDB();
    // Normalize expertise_areas → JSON array
    if (!empty($data['expertise_areas']) && $data['expertise_areas'][0] !== '[') {
        $arr = array_values(array_filter(array_map('trim', explode(',', $data['expertise_areas']))));
        $data['expertise_areas'] = json_encode($arr);
    }
    if ($id) {
        $stmt = $conn->prepare("UPDATE teachers SET
            employee_id=?,full_name=?,email=?,expertise_areas=?,
            available_days=?,available_start=?,available_end=?,
            qualification=?,department=?,employment_type=?,max_units=?,status=?
            WHERE id=?");
        $stmt->bind_param("ssssssssssssi",
            $data['employee_id'],$data['full_name'],$data['email'],$data['expertise_areas'],
            $data['available_days'],$data['available_start'],$data['available_end'],
            $data['qualification'],$data['department'],$data['employment_type'],
            $data['max_units'],$data['status'],$id);
    } else {
        $stmt = $conn->prepare("INSERT INTO teachers
            (employee_id,full_name,email,expertise_areas,available_days,available_start,available_end,
             qualification,department,employment_type,max_units,status)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
        $stmt->bind_param("sssssssssssi",
            $data['employee_id'],$data['full_name'],$data['email'],$data['expertise_areas'],
            $data['available_days'],$data['available_start'],$data['available_end'],
            $data['qualification'],$data['department'],$data['employment_type'],
            $data['max_units'],$data['status']);
    }
    $ok = $stmt->execute();
    if (!$ok) return false;
    $teacherId = $id ?: $conn->insert_id;
    logAudit($id ? 'TEACHER_UPDATE' : 'TEACHER_CREATE', 'teacher', $teacherId, $data['full_name']);
    // Trigger AI matching after save
    buildTeacherSubjectMatches($teacherId, $data['expertise_areas']);
    return true;
}

function deleteTeacher(int $id): void {
    getDB()->query("DELETE FROM teachers WHERE id=$id");
    logAudit('TEACHER_DELETE','teacher',$id);
}

function getTeacherLoad(int $teacherId, string $semester, string $academicYear): int {
    $conn = getDB();
    $stmt = $conn->prepare("SELECT COALESCE(SUM(units),0) AS total FROM assignments WHERE teacher_id=? AND semester=? AND academic_year=?");
    $stmt->bind_param("iss",$teacherId,$semester,$academicYear);
    $stmt->execute();
    return (int)$stmt->get_result()->fetch_assoc()['total'];
}

function getTeacherMatchStatus(int $teacherId): array {
    $conn = getDB();
    $stmt = $conn->prepare("SELECT COUNT(*) as cnt, MAX(matched_at) as last_run FROM teacher_subject_matches WHERE teacher_id=?");
    $stmt->bind_param("i",$teacherId);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?? ['cnt'=>0,'last_run'=>null];
}

// ══════════════════════════════════════════════════════
//  CLAUDE AI MATCHING
// ══════════════════════════════════════════════════════
function buildTeacherSubjectMatches(int $teacherId, string $expertiseJson): void {
    $conn      = getDB();
    $subjects  = getAllSubjects('active');
    $expertise = json_decode($expertiseJson, true) ?: [];

    // Always clear old matches first
    $conn->query("DELETE FROM teacher_subject_matches WHERE teacher_id=$teacherId");

    if (empty($expertise) || empty($subjects)) return;

    $lines = [];
    foreach ($subjects as $s) {
        $lines[] = "ID:{$s['id']}|{$s['subject_code']}|{$s['subject_name']}|Area:{$s['subject_area']}";
    }

    $expStr  = implode(', ', $expertise);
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

    $matchedIds = callGeminiAPI($prompt);

    // Always mark as processed
    $conn->query("UPDATE teachers SET ai_matched_at=NOW() WHERE id=$teacherId");

    if (empty($matchedIds)) {
        error_log("GRC buildMatch: Gemini returned empty for teacher $teacherId");
        return;
    }

    $stmt = $conn->prepare("INSERT IGNORE INTO teacher_subject_matches (teacher_id,subject_id) VALUES (?,?)");
    $saved = 0;
    foreach ($matchedIds as $sid) {
        $sid = (int)$sid;
        if ($sid > 0) {
            $stmt->bind_param("ii", $teacherId, $sid);
            if ($stmt->execute()) $saved++;
            else error_log("GRC: INSERT failed teacher=$teacherId subject=$sid: ".$conn->error);
        }
    }
    logAudit('AI_MATCH','teacher',$teacherId,"Matched $saved subjects via Gemini");
}

function callGeminiAPI(string $prompt): array {
    if (!function_exists('curl_init')) {
        error_log("GRC: cURL not enabled.");
        return [];
    }
    if (!defined('GEMINI_API_KEY') || trim(GEMINI_API_KEY) === '' || GEMINI_API_KEY === 'your-gemini-api-key-here') {
        error_log("GRC: Gemini API key not configured.");
        return [];
    }

    $url     = 'https://generativelanguage.googleapis.com/v1beta/models/'.GEMINI_MODEL.':generateContent?key='.GEMINI_API_KEY;
    $payload = json_encode([
        'contents' => [
            ['parts' => [['text' => $prompt]]]
        ],
        'generationConfig' => [
            'temperature'     => 0,
            'maxOutputTokens' => 512,
        ]
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($response === false || $curlErr) {
        error_log("GRC: Gemini cURL error — $curlErr");
        return [];
    }
    if ($httpCode !== 200) {
        error_log("GRC: Gemini API HTTP $httpCode — ".substr($response,0,300));
        return [];
    }

    $body = json_decode($response, true);

    // Collect text from all parts — gemini-2.5-flash thinking model
    // puts thoughts in parts with "thought":true, answer is in a regular part
    $parts     = $body['candidates'][0]['content']['parts'] ?? [];
    $text      = '';
    $lastText  = ''; // fallback: last non-empty text part

    foreach ($parts as $part) {
        $partText = trim($part['text'] ?? '');
        if ($partText === '') continue;

        if (isset($part['thought']) && $part['thought'] === true) {
            // skip thought tokens
            continue;
        }
        $text     .= $partText;
        $lastText  = $partText;
    }

    // If nothing found after skipping thoughts, use the last text part as fallback
    if ($text === '') $text = $lastText;

    // Strip markdown fences
    $text = preg_replace('/```[a-z]*\n?|```/', '', $text);
    $text = trim($text);

    // Extract the first JSON array found anywhere in the text
    if (preg_match('/\[\s*[\d,\s]*\]/', $text, $matches)) {
        $text = $matches[0];
    }

    $arr = json_decode($text, true);

    if (!is_array($arr)) {
        error_log("GRC Gemini: could not parse array. Raw text: ".substr($text,0,200));
        return [];
    }

    return array_values(array_filter($arr, 'is_numeric'));
}


function getQualifiedTeachers(array $subject, array $teachers): array {
    $conn      = getDB();
    $subjectId = (int)$subject['id'];
    $qualified = [];
    foreach ($teachers as $t) {
        $stmt = $conn->prepare("SELECT id FROM teacher_subject_matches WHERE teacher_id=? AND subject_id=?");
        $stmt->bind_param("ii",$t['id'],$subjectId);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $t['match_type']  = 'ai';
            $t['match_label'] = 'AI Matched';
            $qualified[] = $t;
        }
    }
    return $qualified;
}

function rebuildAllMatches(): int {
    $teachers = getAllTeachers('active');
    foreach ($teachers as $t) buildTeacherSubjectMatches($t['id'], $t['expertise_areas']);
    return count($teachers);
}

function getTeacherProfile(int $teacherId): array {
    $conn = getDB();
    $teacher = getTeacher($teacherId);
    if (!$teacher) return [];

    // Get AI matched subjects with full details
    $stmt = $conn->prepare("
        SELECT s.*, d.name as dept_name, d.code as dept_code
        FROM teacher_subject_matches tsm
        JOIN subjects s ON s.id = tsm.subject_id
        LEFT JOIN departments d ON d.id = s.department_id
        WHERE tsm.teacher_id = ?
        ORDER BY s.department_id, s.year_level, s.subject_code
    ");
    $stmt->bind_param("i", $teacherId);
    $stmt->execute();
    $matchedSubjects = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Group by department
    $byDept = [];
    foreach ($matchedSubjects as $s) {
        $dept = $s['dept_code'] ?? 'General';
        $byDept[$dept]['name']       = $s['dept_name'] ?? 'General';
        $byDept[$dept]['subjects'][] = $s;
    }

    $teacher['matched_subjects'] = $matchedSubjects;
    $teacher['matched_by_dept']  = $byDept;
    $teacher['match_count']      = count($matchedSubjects);
    return $teacher;
}

// ══════════════════════════════════════════════════════
//  SUBJECTS
// ══════════════════════════════════════════════════════
function getAllSubjects(string $status = ''): array {
    $conn = getDB();
    $sql  = "SELECT s.*, d.name as dept_name, d.code as dept_code
             FROM subjects s
             LEFT JOIN departments d ON d.id = s.department_id";
    if ($status) $sql .= " WHERE s.status='".mysqli_real_escape_string($conn,$status)."'";
    $sql .= " ORDER BY d.code, s.year_level, s.semester, s.subject_code";
    return $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
}

function getSubject(int $id): ?array {
    $conn = getDB();
    $stmt = $conn->prepare("SELECT s.*, d.name as dept_name, d.code as dept_code
        FROM subjects s LEFT JOIN departments d ON d.id=s.department_id WHERE s.id=?");
    $stmt->bind_param("i",$id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

function saveSubject(array $data, int $id = 0): bool {
    $conn = getDB();
    // department_id can be null — cast to int (0 becomes null below)
    $deptId = !empty($data['department_id']) ? (int)$data['department_id'] : null;
    $units  = (int)$data['units'];

    if ($id) {
        // 13 columns + WHERE id = 14 bind vars
        // s s s i i s s s s s s s s i
        $stmt = $conn->prepare("UPDATE subjects SET
            subject_code=?,subject_name=?,subject_area=?,department_id=?,units=?,
            year_level=?,semester=?,sched_days=?,sched_start=?,sched_end=?,
            description=?,prerequisites=?,status=? WHERE id=?");
        $stmt->bind_param("ssssissssssssi",
            $data['subject_code'],$data['subject_name'],$data['subject_area'],
            $deptId,$units,$data['year_level'],$data['semester'],
            $data['sched_days'],$data['sched_start'],$data['sched_end'],
            $data['description'],$data['prerequisites'],$data['status'],$id);
    } else {
        // 13 columns = 13 bind vars
        // s s s i i s s s s s s s s
        $stmt = $conn->prepare("INSERT INTO subjects
            (subject_code,subject_name,subject_area,department_id,units,year_level,semester,
             sched_days,sched_start,sched_end,description,prerequisites,status)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $stmt->bind_param("ssssissssssss",
            $data['subject_code'],$data['subject_name'],$data['subject_area'],
            $deptId,$units,$data['year_level'],$data['semester'],
            $data['sched_days'],$data['sched_start'],$data['sched_end'],
            $data['description'],$data['prerequisites'],$data['status']);
    }
    $ok = $stmt->execute();
    if ($ok) logAudit($id?'SUBJECT_UPDATE':'SUBJECT_CREATE','subject',$id?:$conn->insert_id,$data['subject_code']);
    return $ok;
}

function deleteSubject(int $id): void {
    getDB()->query("DELETE FROM subjects WHERE id=$id");
    logAudit('SUBJECT_DELETE','subject',$id);
}

// ══════════════════════════════════════════════════════
//  ASSIGNMENTS
// ══════════════════════════════════════════════════════
function getAssignments(string $semester, string $academicYear): array {
    $conn = getDB();
    $stmt = $conn->prepare("
        SELECT a.*, s.subject_code, s.subject_name, s.subject_area,
               s.year_level, s.units AS sub_units, s.sched_days, s.sched_start, s.sched_end,
               d.code AS dept_code, d.name AS dept_name,
               t.full_name AS teacher_name, t.department AS teacher_dept, t.employee_id
        FROM assignments a
        JOIN subjects s ON s.id=a.subject_id
        LEFT JOIN departments d ON d.id=s.department_id
        LEFT JOIN teachers t ON t.id=a.teacher_id
        WHERE a.semester=? AND a.academic_year=? AND a.teacher_id IS NOT NULL
        ORDER BY d.code, s.year_level, s.subject_code
    ");
    $stmt->bind_param("ss",$semester,$academicYear);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function getUnassignedSubjects(string $semester, string $academicYear): array {
    $conn = getDB();
    $stmt = $conn->prepare("
        SELECT s.*, d.code AS dept_code, d.name AS dept_name
        FROM subjects s
        LEFT JOIN departments d ON d.id=s.department_id
        WHERE s.status='active' AND s.semester=?
          AND NOT EXISTS (
              SELECT 1 FROM assignments a
              WHERE a.subject_id=s.id AND a.semester=? AND a.academic_year=? AND a.teacher_id IS NOT NULL
          )
        ORDER BY d.code, s.year_level, s.subject_code
    ");
    $stmt->bind_param("sss",$semester,$semester,$academicYear);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function dropAssignment(int $id): void {
    getDB()->query("UPDATE assignments SET teacher_id=NULL,assignment_type='auto',rationale='',is_overload=0 WHERE id=$id");
    logAudit('ASSIGNMENT_DROP','assignment',$id);
}

function manualOverride(int $assignmentId, int $teacherId, string $reason): void {
    $conn   = getDB();
    $userId = $_SESSION['user_id'] ?? null;
    $stmt   = $conn->prepare("SELECT subject_id,semester,academic_year,units FROM assignments WHERE id=?");
    $stmt->bind_param("i",$assignmentId);
    $stmt->execute();
    $assign = $stmt->get_result()->fetch_assoc();
    if (!$assign) return;
    $teacher  = getTeacher($teacherId);
    $currLoad = getTeacherLoad($teacherId,$assign['semester'],$assign['academic_year']);
    $isOver   = ($currLoad+$assign['units']) > $teacher['max_units'] ? 1 : 0;
    $stmt = $conn->prepare("UPDATE assignments SET
        teacher_id=?,assignment_type='manual',
        rationale='Manual Override by Program Chair',
        override_reason=?,is_overload=?,assigned_by=? WHERE id=?");
    $stmt->bind_param("isiii",$teacherId,$reason,$isOver,$userId,$assignmentId);
    $stmt->execute();
    logAudit('MANUAL_OVERRIDE','assignment',$assignmentId,"Teacher #$teacherId: $reason");
}

function assignNewSubject(int $subjectId, int $teacherId, string $semester, string $academicYear, string $reason): void {
    $conn    = getDB();
    $userId  = $_SESSION['user_id'] ?? null;
    $subject = getSubject($subjectId);
    if (!$subject) return;
    $teacher  = getTeacher($teacherId);
    $currLoad = getTeacherLoad($teacherId,$semester,$academicYear);
    $isOver   = ($currLoad+$subject['units']) > $teacher['max_units'] ? 1 : 0;
    $stmt = $conn->prepare("INSERT INTO assignments
        (subject_id,teacher_id,semester,academic_year,year_level,units,
         assignment_type,rationale,override_reason,is_overload,assigned_by)
        VALUES (?,?,?,?,?,?,'manual','Manual Assignment by Program Chair',?,?,?)
        ON DUPLICATE KEY UPDATE
        teacher_id=VALUES(teacher_id),assignment_type='manual',
        rationale=VALUES(rationale),override_reason=VALUES(override_reason),
        is_overload=VALUES(is_overload),assigned_by=VALUES(assigned_by)");
    $stmt->bind_param("iisssissi",
        $subjectId,$teacherId,$semester,$academicYear,
        $subject['year_level'],$subject['units'],$reason,$isOver,$userId);
    $stmt->execute();
    logAudit('ASSIGN_NEW','assignment',$conn->insert_id,"Subject #$subjectId → Teacher #$teacherId");
}

// ══════════════════════════════════════════════════════
//  AUTO-ASSIGNMENT
//  Priority: AI expertise match → availability check → least load
// ══════════════════════════════════════════════════════
function runAutoAssignment(string $semester, string $academicYear): array {
    $conn     = getDB();
    $userId   = $_SESSION['user_id'] ?? null;
    $teachers = getAllTeachers('active');
    $subjects = getSubjectsForSemester($semester);

    $loadMap = [];
    foreach ($teachers as $t) $loadMap[$t['id']] = getTeacherLoad($t['id'],$semester,$academicYear);

    $assigned = $overloads = $unmatched = 0;

    foreach ($subjects as $sub) {
        // Skip already assigned
        $check = $conn->prepare("SELECT id FROM assignments WHERE subject_id=? AND semester=? AND academic_year=? AND teacher_id IS NOT NULL");
        $check->bind_param("iss",$sub['id'],$semester,$academicYear);
        $check->execute();
        if ($check->get_result()->num_rows > 0) continue;

        $bestTeacher = findBestTeacher($sub, $teachers, $loadMap);

        if ($bestTeacher === null) {
            $stmt = $conn->prepare("INSERT INTO assignments
                (subject_id,teacher_id,semester,academic_year,year_level,units,assignment_type,rationale,is_overload,assigned_by)
                VALUES (?,NULL,?,?,?,?,'auto','No qualified teacher found',0,?)
                ON DUPLICATE KEY UPDATE teacher_id=NULL,rationale='No qualified teacher found'");
            $stmt->bind_param("isssii",$sub['id'],$semester,$academicYear,$sub['year_level'],$sub['units'],$userId);
            $stmt->execute();
            $unmatched++;
            continue;
        }

        $newLoad   = $loadMap[$bestTeacher['id']] + $sub['units'];
        $isOver    = $newLoad > $bestTeacher['max_units'] ? 1 : 0;
        $hasSched  = !empty(trim($sub['sched_days'] ?? ''));
        $rationale = $hasSched ? 'AI Expertise Match + Availability Confirmed' : 'AI Expertise Match (No Schedule Restriction)';

        $stmt = $conn->prepare("INSERT INTO assignments
            (subject_id,teacher_id,semester,academic_year,year_level,units,assignment_type,rationale,is_overload,assigned_by)
            VALUES (?,?,?,?,?,?,'auto',?,?,?)
            ON DUPLICATE KEY UPDATE
            teacher_id=VALUES(teacher_id),assignment_type='auto',
            rationale=VALUES(rationale),is_overload=VALUES(is_overload),assigned_by=VALUES(assigned_by)");
        $stmt->bind_param("iisssisii",
            $sub['id'],$bestTeacher['id'],$semester,$academicYear,
            $sub['year_level'],$sub['units'],$rationale,$isOver,$userId);
        $stmt->execute();

        $loadMap[$bestTeacher['id']] = $newLoad;
        $assigned++;
        if ($isOver) $overloads++;
    }

    logAudit('AUTO_ASSIGN','assignment',0,"$semester $academicYear: assigned=$assigned overloads=$overloads unmatched=$unmatched");
    return compact('assigned','overloads','unmatched');
}

function getSubjectsForSemester(string $semester): array {
    $conn = getDB();
    $stmt = $conn->prepare("SELECT s.*, d.code as dept_code FROM subjects s
        LEFT JOIN departments d ON d.id=s.department_id
        WHERE s.status='active' AND s.semester=? ORDER BY s.year_level, s.subject_code");
    $stmt->bind_param("s",$semester);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * teacherIsAvailable()
 * ─────────────────────────────────────────────────────
 * Returns true ONLY if teacher's schedule covers the subject's schedule.
 *
 * Rules:
 * 1. If subject has NO schedule set → always available (no restriction)
 * 2. Days check: ALL subject days must be in teacher's available days
 * 3. Time check: teacher's window must fully contain subject time slot
 *    - teacher_start <= subject_start  AND  teacher_end >= subject_end
 */
function teacherIsAvailable(array $teacher, array $subject): bool {
    // No schedule on subject = no restriction
    if (empty(trim($subject['sched_days'] ?? ''))) return true;

    // Days check — ALL subject days must be covered by teacher
    $teacherDays = array_filter(array_map('trim', explode(',', $teacher['available_days'])));
    $subjectDays = array_filter(array_map('trim', explode(',', $subject['sched_days'])));

    if (empty($teacherDays) || empty($subjectDays)) return false;

    // Every subject day must be in teacher's available days
    foreach ($subjectDays as $day) {
        if (!in_array($day, $teacherDays)) return false;
    }

    // Time check — only if both have time data
    $tStart = $teacher['available_start'] ?? '';
    $tEnd   = $teacher['available_end']   ?? '';
    $sStart = $subject['sched_start']     ?? '';
    $sEnd   = $subject['sched_end']       ?? '';

    if (!empty($tStart) && !empty($tEnd) && !empty($sStart) && !empty($sEnd)) {
        $tStartTs = strtotime($tStart);
        $tEndTs   = strtotime($tEnd);
        $sStartTs = strtotime($sStart);
        $sEndTs   = strtotime($sEnd);

        // Teacher window must fully contain the subject time slot
        if ($tStartTs > $sStartTs || $tEndTs < $sEndTs) return false;
    }

    return true;
}

/**
 * findBestTeacher()
 * ─────────────────────────────────────────────────────
 * Priority 1: AI expertise matched + availability confirmed → assign
 * Priority 2: AI expertise matched + no schedule on subject → assign
 * No fallback to unavailable teachers — if no one is available, return null
 * Tiebreaker among equal priority: least current load
 */
function findBestTeacher(array $subject, array $teachers, array &$loadMap): ?array {
    $qualified = getQualifiedTeachers($subject, $teachers);
    if (empty($qualified)) return null;

    $available    = []; // expertise match + availability confirmed
    $noSched      = []; // expertise match + subject has no schedule

    foreach ($qualified as $t) {
        if (empty(trim($subject['sched_days'] ?? ''))) {
            // Subject has no schedule — expertise match is enough
            $noSched[] = $t;
        } elseif (teacherIsAvailable($t, $subject)) {
            // Expertise match AND available for this schedule
            $available[] = $t;
        }
        // Teachers who are expertise-matched but NOT available → excluded completely
    }

    $pool = !empty($available) ? $available : $noSched;

    if (empty($pool)) return null; // No qualified + available teacher

    // Sort by least load (load balancing tiebreaker)
    usort($pool, fn($a,$b) => ($loadMap[$a['id']]??0) <=> ($loadMap[$b['id']]??0));
    return $pool[0];
}

// ══════════════════════════════════════════════════════
//  REPORTS
// ══════════════════════════════════════════════════════
function getLoadReport(string $semester, string $academicYear): array {
    $conn = getDB();
    $stmt = $conn->prepare("
        SELECT t.id, t.employee_id, t.full_name, t.department, t.max_units, t.expertise_areas,
               COALESCE(SUM(a.units),0) AS total_units,
               COUNT(a.id) AS subject_count
        FROM teachers t
        LEFT JOIN assignments a ON a.teacher_id=t.id AND a.semester=? AND a.academic_year=?
        WHERE t.status='active'
        GROUP BY t.id
        ORDER BY total_units DESC, t.full_name
    ");
    $stmt->bind_param("ss",$semester,$academicYear);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    foreach ($rows as &$row) {
        $s = $conn->prepare("
            SELECT a.id, a.units, a.assignment_type, a.rationale, a.is_overload,
                   s.subject_code, s.subject_name, s.subject_area, s.year_level,
                   s.sched_days, s.sched_start, s.sched_end,
                   d.code AS dept_code
            FROM assignments a
            JOIN subjects s ON s.id=a.subject_id
            LEFT JOIN departments d ON d.id=s.department_id
            WHERE a.teacher_id=? AND a.semester=? AND a.academic_year=?
            ORDER BY s.year_level, s.subject_code
        ");
        $s->bind_param("iss",$row['id'],$semester,$academicYear);
        $s->execute();
        $row['subjects'] = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    }
    return $rows;
}

function getDashboardStats(string $semester, string $academicYear): array {
    $conn = getDB();
    $esc  = fn($v) => mysqli_real_escape_string($conn, $v);
    $r    = fn($sql) => (int)$conn->query($sql)->fetch_row()[0];

    $s = $esc($semester); $y = $esc($academicYear);
    $totalTeachers  = $r("SELECT COUNT(*) FROM teachers WHERE status='active'");
    $totalSubjects  = $r("SELECT COUNT(*) FROM subjects  WHERE status='active'");
    $totalAssigned  = $r("SELECT COUNT(*) FROM assignments WHERE semester='$s' AND academic_year='$y' AND teacher_id IS NOT NULL");
    $totalOverloads = $r("SELECT COUNT(*) FROM assignments WHERE semester='$s' AND academic_year='$y' AND is_overload=1");
    $manualCount    = $r("SELECT COUNT(*) FROM assignments WHERE semester='$s' AND academic_year='$y' AND assignment_type='manual'");

    $stmt = $conn->prepare("SELECT COUNT(*) FROM subjects s WHERE s.status='active' AND s.semester=?
        AND NOT EXISTS (SELECT 1 FROM assignments a WHERE a.subject_id=s.id AND a.semester=? AND a.academic_year=? AND a.teacher_id IS NOT NULL)");
    $stmt->bind_param("sss",$semester,$semester,$academicYear);
    $stmt->execute();
    $unassigned = (int)$stmt->get_result()->fetch_row()[0];

    return compact('totalTeachers','totalSubjects','totalAssigned','totalOverloads','manualCount','unassigned');
}