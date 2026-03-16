<?php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'grc_assignment');
define('DB_PORT', 3306);

define('APP_NAME',    'GRC Assignment System');
define('APP_SHORT',   'GRC');
define('APP_VERSION', '2.0.0');
define('SCHOOL_NAME', 'Global Reciprocal Colleges');
define('OVERLOAD_THRESHOLD', 21);

// Gemini API — get free key at https://aistudio.google.com/app/apikey
define('GEMINI_API_KEY', 'AIzaSyA06pLDqaBDfvmRRg8NH_ky0DvSWM-JNtc');
define('GEMINI_MODEL',   'gemini-2.5-flash'); // free tier with thinking

define('SEMESTERS',   ['1st Semester', '2nd Semester', 'Summer']);
define('YEAR_LEVELS', ['1st Year', '2nd Year', '3rd Year', '4th Year', 'Graduate']);
define('SUBJECT_AREAS', [
    'Information Technology','Computer Science','Programming','Data Structures',
    'Database Systems','Mathematics','Statistics','Calculus','Linear Algebra',
    'Networking','Computer Engineering','Hardware','Operating Systems',
    'Software Engineering','Web Development','Mobile Development',
    'Systems Analysis','Discrete Mathematics','Algorithms','Artificial Intelligence',
    'Cybersecurity','Computer Graphics','Human-Computer Interaction','Project Management'
]);

function getDB(): mysqli {
    static $conn = null;
    if ($conn === null) {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        if ($conn->connect_error) {
            die('<div style="font-family:sans-serif;padding:40px;background:#fff1f2;border:1px solid #fda4af;border-radius:8px;margin:40px auto;max-width:500px;color:#9f1239;">
                <strong>Database Connection Failed</strong><br>'.htmlspecialchars($conn->connect_error).'<br><br>
                <a href="setup.php" style="color:#C41230;">Run Setup →</a></div>');
        }
        $conn->set_charset('utf8mb4');
    }
    return $conn;
}

function getCurrentYear(): string {
    $y = (int)date('Y');
    return $y.'-'.($y+1);
}

function escape(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void {
    header("Location: $url");
    exit;
}

function flash(string $key, string $msg = null): ?string {
    if ($msg !== null) { $_SESSION['flash'][$key] = $msg; return null; }
    $val = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $val;
}

function logAudit(string $action, string $entity = '', int $entityId = 0, string $details = ''): void {
    $conn   = getDB();
    $userId = $_SESSION['user_id'] ?? null;
    $ip     = $_SERVER['REMOTE_ADDR'] ?? '';
    $stmt   = $conn->prepare("INSERT INTO audit_log (user_id,action,entity_type,entity_id,details,ip_address) VALUES (?,?,?,?,?,?)");
    $stmt->bind_param("ississ", $userId, $action, $entity, $entityId, $details, $ip);
    $stmt->execute();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);
}