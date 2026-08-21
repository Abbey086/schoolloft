<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    die('Database connection ($pdo) not available. Check config.php.');
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

/* =========================================================================
   HELPERS
========================================================================= */

function json_out($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function require_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'] ?? '', (string) $sent)) {
        json_out(['ok' => false, 'error' => 'Invalid or expired session token. Please refresh the page.'], 419);
    }
}

function str_field($arr, $key, string $default = ''): string
{
    return trim((string) ($arr[$key] ?? $default));
}

function ensure_marks_tables(PDO $pdo): void
{
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS marks (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                exam_set_id INT UNSIGNED NOT NULL,
                class_id INT UNSIGNED NULL,
                stream_id INT UNSIGNED NULL,
                subject_id INT UNSIGNED NOT NULL,
                student_id INT UNSIGNED NOT NULL,
                component VARCHAR(50) NOT NULL DEFAULT 'PAPER_1',
                raw_score DECIMAL(8,2) NULL,
                max_score DECIMAL(8,2) NOT NULL DEFAULT 100,
                percentage DECIMAL(7,2) NULL,
                grade VARCHAR(30) NULL,
                remarks VARCHAR(255) NULL,
                entered_by_user_id INT UNSIGNED NULL,
                entered_by_token_id INT UNSIGNED NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_marks_entry (user_id, exam_set_id, student_id, subject_id, component),
                KEY idx_marks_exam (exam_set_id),
                KEY idx_marks_student (student_id),
                KEY idx_marks_subject (subject_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS marks_share_links (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                token CHAR(64) NOT NULL,
                exam_set_id INT UNSIGNED NOT NULL,
                class_id INT UNSIGNED NULL,
                stream_id INT UNSIGNED NULL,
                subject_id INT UNSIGNED NOT NULL,
                component VARCHAR(50) NOT NULL DEFAULT 'PAPER_1',
                max_score DECIMAL(8,2) NOT NULL DEFAULT 100,
                expires_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_marks_share_token (token)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (PDOException $e) {
        // Ignore if tables already exist or DDL is restricted.
    }
}

function fetch_share_by_token(PDO $pdo, string $token): ?array
{
    try {
        $stmt = $pdo->prepare("
            SELECT *
            FROM marks_share_links
            WHERE token = ?
              AND (expires_at IS NULL OR expires_at > NOW())
            LIMIT 1
        ");
        $stmt->execute([$token]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    } catch (PDOException $e) {
        return null;
    }
}

function component_label(string $component): string
{
    if ($component === 'COMBINED') {
        return 'Combined Average';
    }

    if (preg_match('/^PAPER_(\d+)$/', $component, $m)) {
        return 'Paper ' . $m[1];
    }

    return $component;
}

function valid_component(string $component): bool
{
    return $component === 'COMBINED' || preg_match('/^PAPER_\d+$/', $component) === 1;
}

function fetch_grading(PDO $pdo, int $userId, string $level): array
{
    $scheme = [
        'base_marks' => 100,
        'comments_mode' => 'AUTO',
    ];

    try {
        $stmt = $pdo->prepare("
            SELECT base_marks, comments_mode
            FROM grading_schemes
            WHERE user_id = ? AND academic_level = ?
            LIMIT 1
        ");
        $stmt->execute([$userId, $level]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $scheme['base_marks'] = (int) $row['base_marks'];
            $scheme['comments_mode'] = $row['comments_mode'];
        }
    } catch (PDOException $e) {
        // Use defaults.
    }

    $bands = [];

    try {
        $stmt = $pdo->prepare("
            SELECT grade_label, min_score, max_score, point_worth, descriptor
            FROM grade_bands
            WHERE user_id = ? AND academic_level = ?
            ORDER BY min_score DESC
        ");
        $stmt->execute([$userId, $level]);
        $bands = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $bands = [];
    }

    return [
        'base_marks' => $scheme['base_marks'],
        'comments_mode' => $scheme['comments_mode'],
        'bands' => $bands,
        'level' => $level
    ];
}

function compute_grade(array $grading, float $raw, float $max): array
{
    $percent = $max > 0 ? ($raw / $max) * 100 : 0.0;
    $base = $grading['base_marks'] > 0 ? (float) $grading['base_marks'] : 100.0;
    $scaled = $max > 0 ? ($raw / $max) * $base : 0.0;

    $matched = null;

    foreach ($grading['bands'] as $band) {
        $min = (float) $band['min_score'];
        $maxBand = (float) $band['max_score'];

        if ($scaled >= $min && $scaled <= $maxBand) {
            $matched = $band;
            break;
        }
    }

    return [
        'percent' => round($percent, 2),
        'scaled' => round($scaled, 2),
        'grade' => $matched['grade_label'] ?? null,
        'point_worth' => $matched['point_worth'] ?? null,
        'descriptor' => $matched['descriptor'] ?? null,
    ];
}

function get_assignment_level(PDO $pdo, int $userId, int $classId, int $subjectId): string
{
    $level = null;

    if ($classId > 0) {
        try {
            $stmt = $pdo->prepare("SELECT academic_level FROM classes WHERE id = ? AND user_id = ? LIMIT 1");
            $stmt->execute([$classId, $userId]);
            $level = $stmt->fetchColumn() ?: null;
        } catch (PDOException $e) {
            $level = null;
        }
    }

    if (!$level && $subjectId > 0) {
        try {
            $stmt = $pdo->prepare("SELECT academic_level FROM subjects WHERE id = ? AND user_id = ? LIMIT 1");
            $stmt->execute([$subjectId, $userId]);
            $level = $stmt->fetchColumn() ?: null;
        } catch (PDOException $e) {
            $level = null;
        }
    }

    return $level ?: 'OLEVEL';
}

function get_sheet_students(PDO $pdo, int $userId, int $classId, int $streamId, int $subjectId): array
{
    if ($classId <= 0) {
        return [];
    }

    $where = "s.user_id = ? AND s.enrollment_status = 'ACTIVE' AND s.class_id = ?";
    $params = [$userId, $classId];

    if ($streamId > 0) {
        $where .= " AND s.stream_id = ?";
        $params[] = $streamId;
    }

    $select = "
        SELECT s.id, s.first_name, s.middle_name, s.last_name, s.admission_number, s.academic_level
        FROM students s
    ";

    $order = " ORDER BY s.first_name ASC, s.last_name ASC";

    $normalize = function (array $rows): array {
        foreach ($rows as &$row) {
            $row['full_name'] = trim(implode(' ', array_filter([
                $row['first_name'] ?? '',
                $row['middle_name'] ?? '',
                $row['last_name'] ?? '',
            ])));
        }
        unset($row);

        return $rows;
    };

    try {
        $sql = $select . "
            WHERE $where
              AND EXISTS (
                  SELECT 1
                  FROM student_subjects ss
                  WHERE ss.student_id = s.id
                    AND ss.user_id = ?
                    AND ss.subject_id = ?
              )
        " . $order;

        $subjectParams = [$userId, $subjectId];
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge($params, $subjectParams));
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($rows)) {
            return $normalize($rows);
        }
    } catch (PDOException $e) {
        // Fall back to class students without subject enrollment.
    }

    try {
        $sql = $select . " WHERE $where " . $order;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $normalize($stmt->fetchAll(PDO::FETCH_ASSOC));
    } catch (PDOException $e) {
        return [];
    }
}

function normalize_stream_for_class(PDO $pdo, int $userId, int $classId, int $streamId): int
{
    if ($classId <= 0) {
        return 0;
    }

    try {
        $stmt = $pdo->prepare("SELECT no_stream FROM classes WHERE id = ? AND user_id = ? LIMIT 1");
        $stmt->execute([$classId, $userId]);
        $noStream = $stmt->fetchColumn();

        if ($noStream !== false && (int) $noStream === 1) {
            return 0;
        }
    } catch (PDOException $e) {
        // Ignore.
    }

    return $streamId;
}

function load_sheet_data(PDO $pdo, int $userId, array $assignment, float $maxScore): array
{
    $examId = (int) ($assignment['exam_set_id'] ?? 0);
    $classId = (int) ($assignment['class_id'] ?? 0);
    $streamId = (int) ($assignment['stream_id'] ?? 0);
    $subjectId = (int) ($assignment['subject_id'] ?? 0);
    $component = (string) ($assignment['component'] ?? 'PAPER_1');

    if ($examId <= 0 || $classId <= 0 || $subjectId <= 0 || !valid_component($component)) {
        return ['ok' => false, 'error' => 'Incomplete selection. Please choose class, subject, and exam.'];
    }

    try {
        $stmt = $pdo->prepare("SELECT status FROM exam_sets WHERE id = ? AND user_id = ? LIMIT 1");
        $stmt->execute([$examId, $userId]);
        $exam = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$exam) {
            return ['ok' => false, 'error' => 'Exam set not found.'];
        }
    } catch (PDOException $e) {
        return ['ok' => false, 'error' => 'Exam sets are not available.'];
    }

    $streamId = normalize_stream_for_class($pdo, $userId, $classId, $streamId);

    $students = get_sheet_students($pdo, $userId, $classId, $streamId, $subjectId);

    $marksMap = [];

    if (!empty($students)) {
        $studentIds = array_map(fn($s) => (int) $s['id'], $students);
        $placeholders = implode(',', array_fill(0, count($studentIds), '?'));

        try {
            $stmt = $pdo->prepare("
                SELECT student_id, raw_score, max_score, percentage, grade, remarks
                FROM marks
                WHERE user_id = ?
                  AND exam_set_id = ?
                  AND subject_id = ?
                  AND component = ?
                  AND student_id IN ($placeholders)
            ");

            $stmt->execute(array_merge([$userId, $examId, $subjectId, $component], $studentIds));

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $marksMap[(int) $row['student_id']] = $row;
            }
        } catch (PDOException $e) {
            $marksMap = [];
        }
    }

    $savedCount = 0;

    foreach ($students as $student) {
        $sid = (int) $student['id'];
        if (isset($marksMap[$sid]) && $marksMap[$sid]['raw_score'] !== null) {
            $savedCount++;
        }
    }

    $level = get_assignment_level($pdo, $userId, $classId, $subjectId);
    $grading = fetch_grading($pdo, $userId, $level);

    return [
        'ok' => true,
        'students' => $students,
        'marks' => $marksMap,
        'saved_count' => $savedCount,
        'total_students' => count($students),
        'grading' => $grading,
        'exam_locked' => ($exam['status'] ?? '') === 'LOCKED',
        'level' => $level,
        'max_score' => $maxScore,
    ];
}

function save_sheet_data(
    PDO $pdo,
    int $userId,
    array $assignment,
    float $maxScore,
    array $entries,
    bool $isPublic,
    ?int $tokenId
): array {
    $examId = (int) ($assignment['exam_set_id'] ?? 0);
    $classId = (int) ($assignment['class_id'] ?? 0);
    $streamId = (int) ($assignment['stream_id'] ?? 0);
    $subjectId = (int) ($assignment['subject_id'] ?? 0);
    $component = (string) ($assignment['component'] ?? 'PAPER_1');

    if ($examId <= 0 || $classId <= 0 || $subjectId <= 0 || !valid_component($component)) {
        return ['ok' => false, 'error' => 'Invalid marks sheet selection.'];
    }

    if ($maxScore <= 0) {
        return ['ok' => false, 'error' => 'Maximum score must be greater than zero.'];
    }

    if (empty($entries)) {
        return ['ok' => false, 'error' => 'No marks were provided.'];
    }

    try {
        $stmt = $pdo->prepare("SELECT status FROM exam_sets WHERE id = ? AND user_id = ? LIMIT 1");
        $stmt->execute([$examId, $userId]);
        $exam = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$exam) {
            return ['ok' => false, 'error' => 'Exam set not found.'];
        }

        if (($exam['status'] ?? '') === 'LOCKED') {
            return ['ok' => false, 'error' => 'This exam set is locked. Marks entry is closed.'];
        }
    } catch (PDOException $e) {
        return ['ok' => false, 'error' => 'Exam sets are not available.'];
    }

    $streamId = normalize_stream_for_class($pdo, $userId, $classId, $streamId);
    $students = get_sheet_students($pdo, $userId, $classId, $streamId, $subjectId);

    $studentMap = [];
    foreach ($students as $student) {
        $studentMap[(int) $student['id']] = $student;
    }

    $level = get_assignment_level($pdo, $userId, $classId, $subjectId);
    $grading = fetch_grading($pdo, $userId, $level);

    $stmt = $pdo->prepare("
        INSERT INTO marks (
            user_id,
            exam_set_id,
            class_id,
            stream_id,
            subject_id,
            student_id,
            component,
            raw_score,
            max_score,
            percentage,
            grade,
            remarks,
            entered_by_user_id,
            entered_by_token_id
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            class_id = VALUES(class_id),
            stream_id = VALUES(stream_id),
            raw_score = VALUES(raw_score),
            max_score = VALUES(max_score),
            percentage = VALUES(percentage),
            grade = VALUES(grade),
            remarks = VALUES(remarks),
            entered_by_user_id = VALUES(entered_by_user_id),
            entered_by_token_id = VALUES(entered_by_token_id)
    ");

    $saved = 0;

    foreach ($entries as $entry) {
        if (!is_array($entry)) {
            continue;
        }

        $studentId = (int) ($entry['student_id'] ?? 0);

        if (!isset($studentMap[$studentId])) {
            continue;
        }

        $rawRaw = trim((string) ($entry['raw_score'] ?? ''));
        if ($rawRaw === '') {
            continue;
        }

        $raw = filter_var($rawRaw, FILTER_VALIDATE_FLOAT);

        if ($raw === false || $raw < 0 || $raw > $maxScore) {
            continue;
        }

        $remarks = trim((string) ($entry['remarks'] ?? ''));

        $calc = compute_grade($grading, (float) $raw, $maxScore);

        if ($remarks === '' && $grading['comments_mode'] === 'AUTO') {
            $remarks = (string) ($calc['descriptor'] ?? '');
        }

        if ($remarks === '') {
            $remarks = null;
        }

        $stmt->execute([
            $userId,
            $examId,
            $classId,
            $streamId,
            $subjectId,
            $studentId,
            $component,
            $raw,
            $maxScore,
            $calc['percent'],
            $calc['grade'],
            $remarks,
            $isPublic ? null : $userId,
            $isPublic ? $tokenId : null,
        ]);

        $saved++;
    }

    if ($saved === 0) {
        return ['ok' => false, 'error' => 'No valid marks were saved.'];
    }

    return [
        'ok' => true,
        'message' => "Saved marks for {$saved} student(s).",
        'saved' => $saved,
    ];
}

function get_share_details(PDO $pdo, array $share): array
{
    $details = $share;

    try {
        $stmt = $pdo->prepare("
            SELECT
                ms.id,
                ms.token,
                ms.exam_set_id,
                ms.class_id,
                ms.stream_id,
                ms.subject_id,
                ms.component,
                ms.max_score,
                ms.expires_at,
                e.title AS exam_title,
                e.short_code AS exam_code,
                c.name AS class_name,
                st.name AS stream_name,
                s.title AS subject_title,
                s.short_code AS subject_code
            FROM marks_share_links ms
            LEFT JOIN exam_sets e ON e.id = ms.exam_set_id AND e.user_id = ms.user_id
            LEFT JOIN classes c ON c.id = ms.class_id AND c.user_id = ms.user_id
            LEFT JOIN class_streams st ON st.id = ms.stream_id AND st.user_id = ms.user_id
            LEFT JOIN subjects s ON s.id = ms.subject_id AND s.user_id = ms.user_id
            WHERE ms.id = ?
            LIMIT 1
        ");
        $stmt->execute([(int) $share['id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $details = array_merge($details, $row);
        }
    } catch (PDOException $e) {
        // Keep base share details.
    }

    $details['component_label'] = component_label((string) ($details['component'] ?? 'PAPER_1'));

    return $details;
}

/* =========================================================================
   BOOTSTRAP / AUTH / TOKEN MODE
========================================================================= */

ensure_marks_tables($pdo);

$token = str_field($_GET, 'token') !== '' ? str_field($_GET, 'token') : str_field($_POST, 'token');
$share = null;
$tokenError = null;

if ($token !== '') {
    $share = fetch_share_by_token($pdo, $token);

    if (!$share) {
        $tokenError = 'This marks entry link is invalid or has expired.';
    }
}

$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($tokenError !== null && $action !== null) {
    json_out(['ok' => false, 'error' => $tokenError], 403);
}

if (!$share) {
    if ($token === '' && empty($_SESSION['user_id'])) {
        header('Location: ../school_login.php');
        exit;
    }
}

$userId = $share
    ? (int) $share['user_id']
    : (int) ($_SESSION['user_id'] ?? 0);

$isPublic = $share !== null;

if (!empty($_SESSION['user_id'])) {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    $csrfToken = $_SESSION['csrf_token'];
} else {
    $csrfToken = '';
}

$publicDetails = null;
if ($share) {
    $publicDetails = get_share_details($pdo, $share);
}

/* =========================================================================
   AJAX ROUTER
========================================================================= */

if ($action !== null) {

    /* ---------------------------------------------------------------------
       META: admin filters
    --------------------------------------------------------------------- */
    if ($action === 'meta') {
        if ($isPublic) {
            json_out(['ok' => false, 'error' => 'Not available in public mode.'], 403);
        }

        $classes = [];
        $streams = [];
        $subjects = [];
        $exams = [];

        try {
            $stmt = $pdo->prepare("
                SELECT id, name, no_stream, academic_level
                FROM classes
                WHERE user_id = ?
                ORDER BY name ASC
            ");
            $stmt->execute([$userId]);
            $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $classes = [];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT id, class_id, name
                FROM class_streams
                WHERE user_id = ?
                ORDER BY name ASC
            ");
            $stmt->execute([$userId]);
            $streams = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $streams = [];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT id, title, short_code, academic_level, number_of_papers, max_score_marks
                FROM subjects
                WHERE user_id = ?
                ORDER BY title ASC
            ");
            $stmt->execute([$userId]);
            $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $subjects = [];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT id, title, short_code, term, academic_year, status
                FROM exam_sets
                WHERE user_id = ?
                ORDER BY academic_year DESC, term ASC, id DESC
            ");
            $stmt->execute([$userId]);
            $exams = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $exams = [];
        }

        json_out([
            'ok' => true,
            'classes' => $classes,
            'streams' => $streams,
            'subjects' => $subjects,
            'exams' => $exams,
        ]);
    }

    /* ---------------------------------------------------------------------
       LOAD SHEET
    --------------------------------------------------------------------- */
    if ($action === 'load') {
        if ($isPublic) {
            
            $assignment = [
                'exam_set_id' => (int) $share['exam_set_id'],
                'class_id' => (int) $share['class_id'],
                'stream_id' => (int) $share['stream_id'],
                'subject_id' => (int) $share['subject_id'],
                'component' => (string) $share['component'],
            ];
            $maxScore = (float) $share['max_score'];
            } else {
            $assignment = [
                'exam_set_id' => (int) ($_GET['exam_id'] ?? 0),
                'class_id' => (int) ($_GET['class_id'] ?? 0),
                'stream_id' => (int) ($_GET['stream_id'] ?? 0),
                'subject_id' => (int) ($_GET['subject_id'] ?? 0),
                'component' => strtoupper(str_field($_GET, 'component', 'PAPER_1')),
            ];

            $maxScore = filter_var($_GET['max_score'] ?? 100, FILTER_VALIDATE_FLOAT);
            if ($maxScore === false || $maxScore <= 0) {
                $maxScore = 100.0;
            }
        }

        $data = load_sheet_data($pdo, $userId, $assignment, $maxScore);

        if (!$data['ok']) {
            json_out(['ok' => false, 'error' => $data['error']], 422);
        }

        json_out(array_merge(['ok' => true], $data));
    }

    /* ---------------------------------------------------------------------
       SAVE SHEET
    --------------------------------------------------------------------- */
    if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$isPublic) {
            require_csrf();
        }

        if ($isPublic) {
            $assignment = [
                'exam_set_id' => (int) $share['exam_set_id'],
                'class_id' => (int) $share['class_id'],
                'stream_id' => (int) $share['stream_id'],
                'subject_id' => (int) $share['subject_id'],
                'component' => (string) $share['component'],
            ];

            $maxScore = (float) $share['max_score'];
            $tokenId = (int) $share['id'];
        } else {
            $assignment = [
                'exam_set_id' => (int) ($_POST['exam_id'] ?? 0),
                'class_id' => (int) ($_POST['class_id'] ?? 0),
                'stream_id' => (int) ($_POST['stream_id'] ?? 0),
                'subject_id' => (int) ($_POST['subject_id'] ?? 0),
                'component' => strtoupper(str_field($_POST, 'component', 'PAPER_1')),
            ];

            $maxScore = filter_var($_POST['max_score'] ?? 100, FILTER_VALIDATE_FLOAT);
            if ($maxScore === false || $maxScore <= 0) {
                $maxScore = 100.0;
            }

            $tokenId = null;
        }

        $entriesJson = str_field($_POST, 'entries_json', '[]');
        $entries = json_decode($entriesJson, true);

        if (!is_array($entries)) {
            json_out(['ok' => false, 'error' => 'Invalid marks payload.'], 422);
        }

        $result = save_sheet_data(
            $pdo,
            $userId,
            $assignment,
            $maxScore,
            $entries,
            $isPublic,
            $tokenId
        );

        if (!$result['ok']) {
            json_out(['ok' => false, 'error' => $result['error']], 422);
        }

        json_out($result);
    }

    /* ---------------------------------------------------------------------
       CREATE TEACHER SHARE LINK
    --------------------------------------------------------------------- */
    if ($action === 'create_share' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($isPublic) {
            json_out(['ok' => false, 'error' => 'Not available in public mode.'], 403);
        }

        require_csrf();

        $examId = (int) ($_POST['exam_id'] ?? 0);
        $classId = (int) ($_POST['class_id'] ?? 0);
        $streamId = (int) ($_POST['stream_id'] ?? 0);
        $subjectId = (int) ($_POST['subject_id'] ?? 0);
        $component = strtoupper(str_field($_POST, 'component', 'PAPER_1'));

        $maxScore = filter_var($_POST['max_score'] ?? 100, FILTER_VALIDATE_FLOAT);
        if ($maxScore === false || $maxScore <= 0) {
            $maxScore = 100.0;
        }

        if ($examId <= 0 || $classId <= 0 || $subjectId <= 0 || !valid_component($component)) {
            json_out(['ok' => false, 'error' => 'Please complete the marks sheet selection first.'], 422);
        }

        try {
            $stmt = $pdo->prepare("SELECT id, status FROM exam_sets WHERE id = ? AND user_id = ? LIMIT 1");
            $stmt->execute([$examId, $userId]);
            $exam = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$exam) {
                json_out(['ok' => false, 'error' => 'Exam set not found.'], 404);
            }

            if (($exam['status'] ?? '') === 'LOCKED') {
                json_out(['ok' => false, 'error' => 'This exam set is locked. Unlock it before sharing a marks entry link.'], 422);
            }
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Exam sets are not available.'], 422);
        }

        try {
            $stmt = $pdo->prepare("SELECT id FROM subjects WHERE id = ? AND user_id = ? LIMIT 1");
            $stmt->execute([$subjectId, $userId]);

            if (!$stmt->fetchColumn()) {
                json_out(['ok' => false, 'error' => 'Subject not found.'], 404);
            }
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Subjects are not available.'], 422);
        }

        try {
            $stmt = $pdo->prepare("SELECT id FROM classes WHERE id = ? AND user_id = ? LIMIT 1");
            $stmt->execute([$classId, $userId]);

            if (!$stmt->fetchColumn()) {
                json_out(['ok' => false, 'error' => 'Class not found.'], 404);
            }
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Classes are not available.'], 422);
        }

        $streamId = normalize_stream_for_class($pdo, $userId, $classId, $streamId);

        $token = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', strtotime('+30 days'));

        try {
            $stmt = $pdo->prepare("
                INSERT INTO marks_share_links (
                    user_id,
                    token,
                    exam_set_id,
                    class_id,
                    stream_id,
                    subject_id,
                    component,
                    max_score,
                    expires_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $userId,
                $token,
                $examId,
                $classId,
                $streamId,
                $subjectId,
                $component,
                $maxScore,
                $expiresAt,
            ]);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not generate secure link.'], 422);
        }

        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $path = strtok($_SERVER['REQUEST_URI'] ?? '/marks.php', '?');

        $url = $scheme . '://' . $host . $path . '?token=' . $token;

        json_out([
            'ok' => true,
            'message' => 'Secure teacher entry link generated.',
            'url' => $url,
            'expires_at' => $expiresAt,
        ]);
    }

    json_out(['ok' => false, 'error' => 'Unknown action.'], 400);
}

function level_label(string $level): string {
    $map = [
        'NURSERY' => 'Nursery',
        'PRIMARY' => 'Primary',
        'OLEVEL' => 'O-Level',
        'ALEVEL' => 'A-Level'
    ];
    return $map[$level] ?? $level;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Loft - Marks Entries</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../global/logo32.png">
    <link rel="stylesheet" href="../remixicon.css">
    <link rel="icon" type="image/png" sizes="16x16" href="../hero32.png">
    <script src="../tw.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#0d9488',
                        'primary-dark': '#0d7468',
                    }
                }
            }
        };
    </script>
    <style>
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(24px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .animate-fade-in-up {
            animation: fadeInUp 0.65s ease-out forwards;
        }

        .animate-fade-in {
            animation: fadeIn 0.65s ease-out forwards;
        }

        .form-input {
            width: 100%;
            border: 1px solid #d1d5db;
            border-radius: 0.5rem;
            padding: 0.55rem 0.75rem;
            font-size: 0.875rem;
            background-color: #f9fafb;
            color: #1f2937;
            font-weight: 500;
            transition: border-color 0.2s;
        }

        .form-input:focus {
            outline: none;
            border-color: #0d9488;
            box-shadow: 0 0 0 1px #0d9488;
        }

        .form-input:disabled {
            opacity: 0.65;
            cursor: not-allowed;
        }

        .toast {
            padding: 0.75rem 1rem;
            border-radius: 0.5rem;
            font-size: 0.85rem;
            font-weight: 700;
            box-shadow: 0 10px 18px -10px rgba(0,0,0,0.25);
            animation: fadeIn 0.2s ease-out forwards;
            max-width: 340px;
        }

        .toast-success {
            background: #0d9488;
            color: white;
        }

        .toast-error {
            background: #dc2626;
            color: white;
        }

        #toast-region {
            position: fixed;
            top: 1rem;
            right: 1rem;
            z-index: 120;
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .mark-input {
            font-size: 1.1rem;
            padding: 0.75rem 0.85rem;
        }

        .progress-track {
            height: 0.55rem;
            border-radius: 9999px;
            background: #e5e7eb;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            border-radius: 9999px;
            background: #0d9488;
            width: 0%;
            transition: width 0.25s ease;
        }
    </style>
</head>
<body class="bg-gray-50 text-gray-800">
    <div id="toast-region"></div>

    <?php if ($tokenError !== null): ?>
        <main class="min-h-screen flex items-center justify-center p-4">
            <div class="bg-white border border-red-200 rounded-2xl shadow-sm p-8 max-w-lg w-full text-center animate-fade-in-up">
                <div class="w-14 h-14 mx-auto rounded-full bg-red-50 text-red-500 flex items-center justify-center text-3xl mb-4">
                    <i class="ri-error-warning-line"></i>
                </div>

                <h1 class="text-2xl font-black text-gray-900">Invalid or expired link</h1>
                <p class="text-sm text-gray-500 mt-2">
                    <?= htmlspecialchars($tokenError) ?>
                </p>

                <div class="mt-6 flex justify-center gap-3">
                    <a href="../login.php" class="px-4 py-2 rounded-lg bg-primary text-white text-sm font-bold hover:bg-primary-dark transition-colors">
                        Go to Login
                    </a>
                </div>
            </div>
        </main>
    <?php elseif ($isPublic): ?>
        <!-- PUBLIC TEACHER ENTRY -->
        <main class="min-h-screen px-4 pt-6 pb-32 max-w-3xl mx-auto">
            <div class="animate-fade-in-up">
                <div class="bg-white border border-gray-200 rounded-2xl shadow-sm p-5">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <div class="text-[10px] font-black uppercase tracking-widest text-primary flex items-center gap-1">
                                <i class="ri-shield-keyhole-line"></i> Secure Marks Entry
                            </div>

                            <h1 class="text-2xl md:text-3xl font-black text-gray-900 mt-1">
                                <?= htmlspecialchars($publicDetails['subject_title'] ?? 'Subject') ?>
                            </h1>

                            <p class="text-sm text-gray-500 mt-1">
                                <?= htmlspecialchars($publicDetails['exam_title'] ?? 'Exam') ?>
                                <?= !empty($publicDetails['exam_code']) ? '(' . htmlspecialchars($publicDetails['exam_code']) . ')' : '' ?>
                                • <?= htmlspecialchars($publicDetails['class_name'] ?? 'Class') ?>
                                <?= !empty($publicDetails['stream_name']) ? ' • ' . htmlspecialchars($publicDetails['stream_name']) : '' ?>
                            </p>

                            <p class="text-xs font-bold text-gray-600 mt-2">
                                <?= htmlspecialchars($publicDetails['component_label'] ?? 'Component') ?>
                                • Out of
                                <span id="public-max-label"><?= htmlspecialchars((string) ($publicDetails['max_score'] ?? 100)) ?></span>
                            </p>
                        </div>

                        <div class="w-12 h-12 rounded-xl bg-teal-50 text-primary border border-teal-200 flex items-center justify-center text-2xl shrink-0">
                            <i class="ri-file-edit-line"></i>
                        </div>
                    </div>

                    <div id="public-grading-info" class="mt-3 text-xs font-bold text-blue-700 bg-blue-50 border border-blue-200 rounded-lg p-2 hidden">
                        <i class="ri-scales-3-line"></i> Auto-scaling to grading base: <span id="public-grading-base">100</span> (<span id="public-grading-level">Level</span>)
                    </div>

                    <div class="mt-4">
                        <div class="flex items-center justify-between text-xs font-bold text-gray-500 mb-1">
                            <span id="public-progress-label">Entered 0/0 • Saved 0/0</span>
                            <span id="public-percent-label">0%</span>
                        </div>
                        <div class="progress-track">
                            <div id="public-progress-bar" class="progress-fill"></div>
                        </div>
                    </div>
                </div>

                <div id="public-locked-note" class="hidden mt-4 bg-amber-50 border border-amber-200 text-amber-900 text-sm font-bold rounded-xl p-4">
                    This exam set is locked. Marks entry is closed.
                </div>

                <div id="public-student-cards" class="mt-4 grid grid-cols-1 gap-3">
                    <div class="bg-white border border-dashed border-gray-300 rounded-2xl p-8 text-center text-gray-400 text-sm">
                        Loading students&hellip;
                    </div>
                </div>
            </div>

            <div class="fixed bottom-0 inset-x-0 z-50 bg-white/95 backdrop-blur border-t border-gray-200 p-3">
                <div class="max-w-3xl mx-auto">
                    <button
                        id="public-save-btn"
                        onclick="publicSave(this)"
                        class="w-full py-3.5 rounded-xl bg-primary text-white font-black hover:bg-primary-dark transition-colors shadow-sm flex items-center justify-center gap-2"
                    >
                        <i class="ri-save-3-line text-lg"></i> Submit Marks
                    </button>
                </div>
            </div>
        </main>

        <script>
            const PUBLIC_TOKEN = <?php echo json_encode($token); ?>;
            const PUBLIC_MAX = Number(<?php echo json_encode($publicDetails['max_score'] ?? 100); ?>);

            let publicGrading = { base_marks: 100, comments_mode: 'AUTO', bands: [], level: 'OLEVEL' };
            let publicLocked = false;
            let publicSavedCount = 0;
            let publicTotal = 0;

            function escapeHtml(str) {
                if (str === null || str === undefined) return '';
                return String(str).replace(/[&<>"']/g, c => ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;'
                }[c]));
            }

            function toast(message, isError = false) {
                const region = document.getElementById('toast-region');
                const el = document.createElement('div');
                el.className = 'toast ' + (isError ? 'toast-error' : 'toast-success');
                el.textContent = message;
                region.appendChild(el);
                setTimeout(() => el.remove(), 3500);
            }

            async function publicApi(action, opts = {}) {
                const isPost = !!opts.body;
                const url = `?action=${encodeURIComponent(action)}&token=${encodeURIComponent(PUBLIC_TOKEN)}`;

                try {
                    const res = await fetch(url, {
                        method: isPost ? 'POST' : 'GET',
                        body: opts.body,
                    });

                    let data;
                    try {
                        data = await res.json();
                    } catch {
                        data = { ok: false, error: 'Unexpected server response.' };
                    }

                    return data;
                } catch (err) {
                    return { ok: false, error: 'Could not reach the server.' };
                }
            }

            function publicEvaluate(raw) {
                const max = PUBLIC_MAX;

                if (raw === '' || isNaN(raw) || max <= 0) {
                    return null;
                }

                const percent = (raw / max) * 100;
                const base = Number(publicGrading.base_marks || 100);
                const scaled = (raw / max) * base;

                const band = publicGrading.bands.find(b => {
                    return scaled >= Number(b.min_score) && scaled <= Number(b.max_score);
                });

                return {
                    percent,
                    scaled,
                    grade: band ? band.grade_label : '—',
                    descriptor: band ? band.descriptor : ''
                };
            }

            function publicUpdateCard(card) {
                const rawInput = card.querySelector('.raw-score');
                const percentEl = card.querySelector('.percent-label');
                const gradeEl = card.querySelector('.grade-label');
                const scaledEl = card.querySelector('.scaled-label');

                const raw = parseFloat(rawInput.value);
                const result = publicEvaluate(raw);

                if (!result) {
                    percentEl.textContent = '—';
                    gradeEl.textContent = '—';
                    scaledEl.classList.add('hidden');
                    return;
                }

                percentEl.textContent = result.percent.toFixed(1) + '%';
                gradeEl.textContent = result.grade;
                
                if (PUBLIC_MAX !== Number(publicGrading.base_marks)) {
                    scaledEl.textContent = `(${result.scaled.toFixed(1)}/${publicGrading.base_marks})`;
                    scaledEl.classList.remove('hidden');
                } else {
                    scaledEl.classList.add('hidden');
                }
            }

            function publicUpdateProgress() {
                const cards = [...document.querySelectorAll('[data-student-card]')];
                const entered = cards.filter(card => {
                    const input = card.querySelector('.raw-score');
                    return input && input.value.trim() !== '';
                }).length;

                const total = publicTotal;
                const pct = total ? Math.round((entered / total) * 100) : 0;

                document.getElementById('public-progress-bar').style.width = pct + '%';
                document.getElementById('public-progress-label').textContent =
                    `Entered ${entered}/${total} • Saved ${publicSavedCount}/${total}`;
                document.getElementById('public-percent-label').textContent = pct + '%';
            }

            function publicRenderCards(data) {
                publicGrading = data.grading || publicGrading;
                publicLocked = Boolean(data.exam_locked);
                publicSavedCount = Number(data.saved_count || 0);
                publicTotal = Number(data.total_students || 0);

                const container = document.getElementById('public-student-cards');
                const saveBtn = document.getElementById('public-save-btn');

                document.getElementById('public-locked-note').classList.toggle('hidden', !publicLocked);
                saveBtn.disabled = publicLocked;
                saveBtn.classList.toggle('opacity-50', publicLocked);
                saveBtn.classList.toggle('cursor-not-allowed', publicLocked);

                const gradingInfo = document.getElementById('public-grading-info');
                if (publicGrading.bands.length > 0) {
                    gradingInfo.classList.remove('hidden');
                    document.getElementById('public-grading-base').textContent = publicGrading.base_marks;
                    document.getElementById('public-grading-level').textContent = publicGrading.level;
                } else {
                    gradingInfo.classList.add('hidden');
                }

                if (!data.students.length) {
                    container.innerHTML = `
                        <div class="bg-white border border-dashed border-gray-300 rounded-2xl p-8 text-center text-gray-400 text-sm">
                            No students found for this sheet.
                        </div>
                    `;
                    publicUpdateProgress();
                    return;
                }

                container.innerHTML = data.students.map((student, index) => {
                    const mark = data.marks[student.id] || {};
                    const raw = mark.raw_score ?? '';
                    const remarks = mark.remarks ?? '';

                    return `
                        <div class="bg-white border border-gray-200 rounded-2xl shadow-sm p-4" data-student-card="${student.id}">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="text-[10px] font-black text-gray-400">#${String(index + 1).padStart(2, '0')}</div>
                                    <div class="font-black text-gray-900 truncate">${escapeHtml(student.full_name)}</div>
                                    <div class="text-xs text-gray-500 font-mono mt-0.5">${escapeHtml(student.admission_number || '—')}</div>
                                </div>

                                <div class="text-right shrink-0">
                                    <div class="text-lg font-black text-primary grade-label">—</div>
                                    <div class="text-[11px] font-bold text-gray-400 percent-label">—</div>
                                    <div class="text-[10px] font-bold text-blue-600 scaled-label hidden"></div>
                                </div>
                            </div>

                            <div class="mt-3">
                                <label class="text-[10px] font-black uppercase text-gray-400">Raw Score / ${escapeHtml(PUBLIC_MAX)}</label>
                                <input
                                    type="number"
                                    min="0"
                                    max="${escapeHtml(PUBLIC_MAX)}"
                                    step="0.01"
                                    inputmode="decimal"
                                    value="${escapeHtml(raw)}"
                                    class="form-input mark-input raw-score mt-1"
                                    ${publicLocked ? 'disabled' : ''}
                                >
                            </div>

                            <div class="mt-3">
                                <label class="text-[10px] font-black uppercase text-gray-400">Remarks</label>
                                <input
                                    type="text"
                                    value="${escapeHtml(remarks)}"
                                    class="form-input remark-input mt-1"
                                    placeholder="Auto remark will be used if left blank"
                                    ${publicLocked ? 'disabled' : ''}
                                >
                            </div>
                        </div>
                    `;
                }).join('');

                container.querySelectorAll('[data-student-card]').forEach(card => {
                    publicUpdateCard(card);
                });

                publicUpdateProgress();
            }

            async function publicLoad() {
                const data = await publicApi('load');

                if (!data.ok) {
                    document.getElementById('public-student-cards').innerHTML = `
                        <div class="bg-white border border-red-200 rounded-2xl p-8 text-center text-red-500 text-sm font-bold">
                            ${escapeHtml(data.error || 'Could not load marks sheet.')}
                        </div>
                    `;
                    return;
                }

                publicRenderCards(data);
            }

            async function publicSave(btn) {
                if (publicLocked) {
                    toast('This exam set is locked.', true);
                    return;
                }

                const cards = [...document.querySelectorAll('[data-student-card]')];
                const entries = [];

                for (const card of cards) {
                    const studentId = card.getAttribute('data-student-card');
                    const rawInput = card.querySelector('.raw-score');
                    const remarkInput = card.querySelector('.remark-input');

                    const raw = rawInput.value.trim();

                    if (raw === '') {
                        continue;
                    }

                    const num = parseFloat(raw);

                    if (isNaN(num) || num < 0 || num > PUBLIC_MAX) {
                        toast('One or more scores are out of range.', true);
                        rawInput.focus();
                        return;
                    }

                    entries.push({
                        student_id: Number(studentId),
                        raw_score: raw,
                        remarks: remarkInput ? remarkInput.value.trim() : ''
                    });
                }

                if (!entries.length) {
                    toast('Enter at least one mark before submitting.', true);
                    return;
                }

                const fd = new FormData();
                fd.append('token', PUBLIC_TOKEN);
                fd.append('entries_json', JSON.stringify(entries));

                const original = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = 'Submitting...';

                const data = await publicApi('save', { body: fd });

                btn.disabled = false;
                btn.innerHTML = original;

                if (!data.ok) {
                    toast(data.error || 'Could not submit marks.', true);
                    return;
                }

                toast(data.message || 'Marks submitted successfully.');
                await publicLoad();
            }

            document.addEventListener('input', (e) => {
                const card = e.target.closest('[data-student-card]');
                if (!card) return;

                if (e.target.classList.contains('raw-score')) {
                    publicUpdateCard(card);
                    publicUpdateProgress();
                }
            });

            document.addEventListener('DOMContentLoaded', publicLoad);
        </script>
    <?php else: ?>
        <!-- ADMIN MARKS ENTRY -->
        <?php include "nav.php"; ?>

        <main class="pt-20 px-4 max-w-7xl mx-auto pb-32">
            <!-- Header -->
            <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4 mb-4 animate-fade-in-up">
                <div>
                    <h2 class="font-bold text-5xl md:text-6xl text-gray-400">
                        <span class="text-primary opacity-100">Marks</span> Entries
                    </h2>
                    <p class="text-sm text-gray-500 mt-1">Record and edit student marks with custom score bases and automatic grading</p>
                </div>

                <div class="flex items-center gap-2 self-start xl:self-auto">
                    <button onclick="generateTeacherLink()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded-lg shadow-sm text-sm font-bold transition-colors flex items-center gap-1.5">
                        <i class="ri-links-line text-base text-gray-500"></i> Teacher Entry Link
                    </button>

                    <button onclick="saveMarks(this)" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded-lg shadow text-sm font-bold transition-colors flex items-center gap-1.5">
                        <i class="ri-save-3-line text-lg"></i> Save All Marks
                    </button>
                </div>
            </div>

            <!-- Tabs -->
            <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
                <a href="academics.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Overview</a>
                <a href="classes.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Classes</a>
                <a href="subjects.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Subjects</a>
                <a href="exams.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Examinations</a>
                <a href="marks.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Marks Entries</a>
                <a href="reports.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Report Cards</a>
                <a href="grading.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Grading</a>
                <a href="promotion.php" class="p-3 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Promotions</a>
            </nav>

            <!-- Filters -->
            <div class="bg-white border border-gray-200 rounded-2xl shadow-sm p-4 mb-6 animate-fade-in-up">
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-6 gap-3">
                    <div>
                        <label class="text-[10px] font-black uppercase text-gray-400">Class & Stream</label>
                        <select id="filter-class" class="form-input mt-1"></select>
                    </div>

                    <div>
                        <label class="text-[10px] font-black uppercase text-gray-400">Stream</label>
                        <select id="filter-stream" class="form-input mt-1"></select>
                    </div>

                    <div>
                        <label class="text-[10px] font-black uppercase text-gray-400">Subject</label>
                        <select id="filter-subject" class="form-input mt-1"></select>
                    </div>

                    <div>
                        <label class="text-[10px] font-black uppercase text-gray-400">Exam Set</label>
                        <select id="filter-exam" class="form-input mt-1"></select>
                    </div>

                    <div>
                        <label class="text-[10px] font-black uppercase text-gray-400">Paper / Component</label>
                        <select id="filter-component" class="form-input mt-1"></select>
                    </div>

                    <div>
                        <label class="text-[10px] font-black uppercase text-gray-400">Max Score (Out Of)</label>
                        <input type="number" id="filter-max" min="1" step="0.01" class="form-input mt-1" value="100">
                    </div>
                </div>
            </div>

            <!-- Progress -->
            <div id="sheet-progress" class="hidden bg-white border border-gray-200 rounded-2xl shadow-sm p-4 mb-6 animate-fade-in-up">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <div>
                        <div class="text-xs font-black uppercase text-gray-400">Marks Sheet</div>
                        <div id="sheet-title" class="font-black text-gray-900 mt-0.5">—</div>
                        <div id="sheet-subtitle" class="text-xs text-gray-500 mt-0.5">—</div>
                    </div>

                    <div class="w-full md:w-96">
                        <div class="flex items-center justify-between text-xs font-bold text-gray-500 mb-1">
                            <span id="progress-label">Entered 0/0 • Saved 0/0</span>
                            <span id="progress-percent">0%</span>
                        </div>
                        <div class="progress-track">
                            <div id="progress-bar" class="progress-fill"></div>
                        </div>
                    </div>
                </div>

                <div id="sheet-grading-info" class="hidden mt-3 text-xs font-bold text-blue-700 bg-blue-50 border border-blue-200 rounded-lg p-2">
                    <i class="ri-scales-3-line"></i> Auto-scaling to grading base: <span id="sheet-grading-base">100</span> (<span id="sheet-grading-level">Level</span>)
                </div>

                <div id="sheet-locked-note" class="hidden mt-3 bg-amber-50 border border-amber-200 text-amber-900 text-xs font-bold rounded-lg p-3">
                    This exam set is locked. Marks entry is read-only.
                </div>
            </div>

            <!-- Student Marks Cards -->
            <div id="student-cards" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 animate-fade-in-up">
                <div class="col-span-full bg-white border border-dashed border-gray-300 rounded-2xl p-10 text-center text-gray-400 text-sm">
                    Select class, subject, exam set, and component to load the marks sheet.
                </div>
            </div>

            <!-- Sticky Save -->
            <div class="fixed bottom-0 inset-x-0 z-50 bg-white/95 backdrop-blur border-t border-gray-200 p-3">
                <div class="max-w-7xl mx-auto flex items-center justify-between gap-3">
                    <div class="text-xs font-bold text-gray-500 hidden md:block" id="sticky-progress-label">No sheet loaded</div>

                    <button
                        onclick="saveMarks(this)"
                        class="w-full md:w-auto px-8 py-3.5 rounded-xl bg-primary text-white font-black hover:bg-primary-dark transition-colors shadow-sm flex items-center justify-center gap-2"
                    >
                        <i class="ri-save-3-line text-lg"></i> Save All Marks
                    </button>
                </div>
            </div>
        </main>

        <!-- Modal: Teacher Link -->
        <div id="share-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-[110] flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-2xl overflow-hidden animate-fade-in-up">
                <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                    <h3 class="font-bold text-lg flex items-center gap-2">
                        <i class="ri-links-line"></i> Secure Teacher Entry Link
                    </h3>
                    <button type="button" onclick="closeModal('share-modal')" class="text-white hover:text-gray-200 transition-colors">
                        <i class="ri-close-line text-xl"></i>
                    </button>
                </div>

                <div class="p-6">
                    <div class="text-sm text-gray-600 mb-4">
                        Share this secure link with the teacher. It opens a mobile-friendly marks entry page without requiring login.
                        The link expires after 30 days.
                    </div>

                    <div class="flex flex-col md:flex-row gap-2">
                        <input id="share-link-input" readonly class="form-input font-mono text-xs flex-1">
                        <button onclick="copyShareLink()" class="px-4 py-2 rounded-lg bg-primary text-white text-sm font-bold hover:bg-primary-dark transition-colors">
                            Copy Link
                        </button>
                    </div>

                    <div id="share-expires" class="text-xs text-gray-400 mt-3"></div>
                </div>
            </div>
        </div>

        <script>
            const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;

            let meta = {
                classes: [],
                streams: [],
                subjects: [],
                exams: []
            };

            let currentGrading = {
                base_marks: 100,
                comments_mode: 'AUTO',
                bands: [],
                level: 'OLEVEL'
            };

            let currentSavedCount = 0;
            let currentTotal = 0;
            let currentLocked = false;

            /* -----------------------------------------------------------
               Utilities
            ----------------------------------------------------------- */

            function escapeHtml(str) {
                if (str === null || str === undefined) return '';
                return String(str).replace(/[&<>"']/g, c => ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;'
                }[c]));
            }

            function toast(message, isError = false) {
                const region = document.getElementById('toast-region');
                const el = document.createElement('div');
                el.className = 'toast ' + (isError ? 'toast-error' : 'toast-success');
                el.textContent = message;
                region.appendChild(el);
                setTimeout(() => el.remove(), 3500);
            }

            function openModal(id) {
                document.getElementById(id).classList.remove('hidden');
            }

            function closeModal(id) {
                document.getElementById(id).classList.add('hidden');
            }

            async function api(action, opts = {}, get = false) {
                const isPost = !!opts.body;
                var url = `?action=${encodeURIComponent(action)}`;
                if(get){
                    url = url + opts
                }
                try {
                    const res = await fetch(url, {
                        method: isPost ? 'POST' : 'GET',
                        headers: isPost ? { 'X-CSRF-Token': CSRF_TOKEN } : {},
                        body: opts.body,
                    });

                    let data;
                    try {
                        data = await res.json();
                    } catch {
                        data = { ok: false, error: 'Unexpected server response.' };
                    }

                    return data;
                } catch (err) {
                    return { ok: false, error: 'Could not reach the server.' };
                }
            }

            function componentLabel(component) {
                if (component === 'COMBINED') return 'Combined Average';

                const match = String(component).match(/^PAPER_(\d+)$/);
                if (match) return `Paper ${match[1]}`;

                return component;
            }

            function levelLabel(level) {
                const map = {
                    NURSERY: 'Nursery',
                    PRIMARY: 'Primary',
                    OLEVEL: 'O-Level',
                    ALEVEL: 'A-Level'
                };
                return map[level] || level;
            }

            /* -----------------------------------------------------------
               Meta / filters
            ----------------------------------------------------------- */

            async function loadMeta() {
                const data = await api('meta');

                if (!data.ok) {
                    toast(data.error || 'Could not load filters.', true);
                    return;
                }

                meta = data;

                populateClassSelect();
                populateSubjectSelect();
                populateExamSelect();
                populateStreams();
                updateComponentOptions();

                // Pre-select exam from URL if present
                const urlParams = new URLSearchParams(window.location.search);
                const preselectExam = urlParams.get('exam');
                if (preselectExam) {
                    document.getElementById('filter-exam').value = preselectExam;
                }
            }

            function populateClassSelect() {
                const select = document.getElementById('filter-class');
                const current = select.value;

                select.innerHTML = '<option value="">Select Class...</option>' +
                    meta.classes.map(c => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');

                select.value = current;
            }

            function populateStreams(selectedStreamId = '') {
                const classId = document.getElementById('filter-class').value;
                const select = document.getElementById('filter-stream');

                const selectedClass = meta.classes.find(c => String(c.id) === String(classId));

                if (!selectedClass || String(selectedClass.no_stream) === '1') {
                    select.innerHTML = '<option value="">No Stream</option>';
                    select.disabled = true;
                    select.value = '';
                    return;
                }

                select.disabled = false;

                const classStreams = meta.streams.filter(s => String(s.class_id) === String(classId));

                select.innerHTML = '<option value="">All Streams</option>' +
                    classStreams.map(s => `<option value="${s.id}">${escapeHtml(s.name)}</option>`).join('');

                select.value = selectedStreamId;
            }

            function populateSubjectSelect() {
                const select = document.getElementById('filter-subject');
                const current = select.value;

                select.innerHTML = '<option value="">Select Subject...</option>' +
                    meta.subjects.map(s => `<option value="${s.id}">${escapeHtml(s.title)} (${escapeHtml(s.short_code)})</option>`).join('');

                select.value = current;
            }

            function populateExamSelect() {
                const select = document.getElementById('filter-exam');
                const current = select.value;

                select.innerHTML = '<option value="">Select Exam Set...</option>' +
                    meta.exams.map(e => {
                        const label = `${e.title} (${e.short_code}) • ${e.term} ${e.academic_year}`;
                        return `<option value="${e.id}">${escapeHtml(label)}</option>`;
                    }).join('');

                select.value = current;
            }

            function selectedSubject() {
                const subjectId = document.getElementById('filter-subject').value;
                return meta.subjects.find(s => String(s.id) === String(subjectId)) || null;
            }

            function updateComponentOptions(selectedComponent = '') {
                const select = document.getElementById('filter-component');
                const subject = selectedSubject();

                if (!subject) {
                    select.innerHTML = '<option value="">Select Subject First</option>';
                    select.disabled = true;
                    return;
                }

                select.disabled = false;

                const papers = Math.max(1, Number(subject.number_of_papers || 1));
                let html = '';

                for (let i = 1; i <= papers; i++) {
                    html += `<option value="PAPER_${i}">Paper ${i}</option>`;
                }

                if (papers > 1) {
                    html += `<option value="COMBINED">Combined Average</option>`;
                }

                select.innerHTML = html;

                if (selectedComponent && [...select.options].some(o => o.value === selectedComponent)) {
                    select.value = selectedComponent;
                }

                autoSetMaxScore();
            }

            function autoSetMaxScore() {
                const subject = selectedSubject();
                const component = document.getElementById('filter-component').value;
                const maxInput = document.getElementById('filter-max');

                if (!subject || !component) {
                    return;
                }

                const totalMax = Number(subject.max_score_marks || 100);
                const papers = Math.max(1, Number(subject.number_of_papers || 1));

                if (component === 'COMBINED') {
                    maxInput.value = totalMax;
                } else if (papers > 1) {
                    maxInput.value = Math.max(1, Math.round(totalMax / papers));
                } else {
                    maxInput.value = totalMax;
                }
            }

            function getAssignment() {
                const classId = document.getElementById('filter-class').value;
                const streamId = document.getElementById('filter-stream').value;
                const subjectId = document.getElementById('filter-subject').value;
                const examId = document.getElementById('filter-exam').value;
                const component = document.getElementById('filter-component').value;
                const maxScore = document.getElementById('filter-max').value;

                if (!classId || !subjectId || !examId || !component) {
                    return null;
                }

                return {
                    class_id: classId,
                    stream_id: streamId || '',
                    subject_id: subjectId,
                    exam_id: examId,
                    component,
                    max_score: maxScore
                };
            }

             
            async function loadSheet() {
                const assignment = getAssignment();
                const container = document.getElementById('student-cards');
                const progressCard = document.getElementById('sheet-progress');

                if (!assignment) {
                    progressCard.classList.add('hidden');
                    container.innerHTML = `
                        <div class="col-span-full bg-white border border-dashed border-gray-300 rounded-2xl p-10 text-center text-gray-400 text-sm">
                            Select class, subject, exam set, and component to load the marks sheet.
                        </div>
                    `;
                    document.getElementById('sticky-progress-label').textContent = 'No sheet loaded';
                    return;
                }

                container.innerHTML = `
                    <div class="col-span-full bg-white border border-dashed border-gray-300 rounded-2xl p-10 text-center text-gray-400 text-sm">
                        Loading marks sheet&hellip;
                    </div>
                `;

                const query = `&class_id=${encodeURIComponent(assignment.class_id)}` +
                    `&stream_id=${encodeURIComponent(assignment.stream_id)}` +
                    `&subject_id=${encodeURIComponent(assignment.subject_id)}` +
                    `&exam_id=${encodeURIComponent(assignment.exam_id)}` +
                    `&component=${encodeURIComponent(assignment.component)}` +
                    `&max_score=${encodeURIComponent(assignment.max_score)}`;

                const data = await api('load', query, true);

                console.log(query)

                if (!data.ok) {
                    // Suppress toast for incomplete selection errors
                    if (data.error && data.error.includes('Incomplete selection')) {
                        container.innerHTML = `
                            <div class="col-span-full bg-white border border-dashed border-gray-300 rounded-2xl p-10 text-center text-gray-400 text-sm">
                                Please complete the selection above.
                            </div>
                        `;
                        return;
                    }
                    toast(data.error || 'Could not load marks sheet.', true);
                    container.innerHTML = `
                        <div class="col-span-full bg-white border border-red-200 rounded-2xl p-10 text-center text-red-500 text-sm font-bold">
                            ${escapeHtml(data.error || 'Could not load marks sheet.')}
                        </div>
                    `;
                    return;
                }

                renderSheet(data, assignment);
            }

            function renderSheet(data, assignment) {
                currentGrading = data.grading || currentGrading;
                currentSavedCount = Number(data.saved_count || 0);
                currentTotal = Number(data.total_students || 0);
                currentLocked = Boolean(data.exam_locked);

                const subject = selectedSubject();
                const exam = meta.exams.find(e => String(e.id) === String(assignment.exam_id));
                const selectedClass = meta.classes.find(c => String(c.id) === String(assignment.class_id));
                const stream = meta.streams.find(s => String(s.stream_id ?? s.id) === String(assignment.stream_id));

                document.getElementById('sheet-progress').classList.remove('hidden');
                document.getElementById('sheet-title').textContent =
                    `${subject ? subject.title : 'Subject'} • ${componentLabel(assignment.component)}`;

                document.getElementById('sheet-subtitle').textContent =
                    `${exam ? `${exam.title} (${exam.short_code})` : 'Exam'} • ${selectedClass ? selectedClass.name : 'Class'}` +
                    (stream ? ` • ${stream.name}` : '') +
                    ` • Out of ${assignment.max_score}`;

                document.getElementById('sheet-locked-note').classList.toggle('hidden', !currentLocked);

                const gradingInfo = document.getElementById('sheet-grading-info');
                if (currentGrading.bands && currentGrading.bands.length > 0) {
                    gradingInfo.classList.remove('hidden');
                    document.getElementById('sheet-grading-base').textContent = currentGrading.base_marks;
                    document.getElementById('sheet-grading-level').textContent = levelLabel(currentGrading.level);
                } else {
                    gradingInfo.classList.add('hidden');
                }

                const container = document.getElementById('student-cards');

                if (!data.students.length) {
                    container.innerHTML = `
                        <div class="col-span-full bg-white border border-dashed border-gray-300 rounded-2xl p-10 text-center text-gray-400 text-sm">
                            No students found for this sheet.
                        </div>
                    `;
                    updateProgress();
                    return;
                }

                container.innerHTML = data.students.map((student, index) => {
                    const mark = data.marks[student.id] || {};
                    const raw = mark.raw_score ?? '';
                    const remarks = mark.remarks ?? '';

                    return `
                        <div class="bg-white border border-gray-200 rounded-2xl shadow-sm p-4" data-student-card="${student.id}">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="text-[10px] font-black text-gray-400">#${String(index + 1).padStart(2, '0')}</div>
                                    <div class="font-black text-gray-900 truncate">${escapeHtml(student.full_name)}</div>
                                    <div class="text-xs text-gray-500 font-mono mt-0.5">${escapeHtml(student.admission_number || '—')}</div>
                                </div>

                                <div class="text-right shrink-0">
                                    <div class="text-lg font-black text-primary grade-label">—</div>
                                    <div class="text-[11px] font-bold text-gray-400 percent-label">—</div>
                                    <div class="text-[10px] font-bold text-blue-600 scaled-label hidden"></div>
                                </div>
                            </div>

                            <div class="mt-3">
                                <label class="text-[10px] font-black uppercase text-gray-400">Raw Score / ${escapeHtml(assignment.max_score)}</label>
                                <input
                                    type="number"
                                    min="0"
                                    max="${escapeHtml(assignment.max_score)}"
                                    step="0.01"
                                    inputmode="decimal"
                                    value="${escapeHtml(raw)}"
                                    class="form-input mark-input raw-score mt-1"
                                    ${currentLocked ? 'disabled' : ''}
                                >
                            </div>

                            <div class="mt-3">
                                <label class="text-[10px] font-black uppercase text-gray-400">Remarks</label>
                                <input
                                    type="text"
                                    value="${escapeHtml(remarks)}"
                                    class="form-input remark-input mt-1"
                                    placeholder="Auto remark will be used if left blank"
                                    ${currentLocked ? 'disabled' : ''}
                                >
                            </div>
                        </div>
                    `;
                }).join('');

                container.querySelectorAll('[data-student-card]').forEach(card => {
                    updateCard(card);
                });

                updateProgress();
            }

            function evaluateRaw(raw) {
                const max = parseFloat(document.getElementById('filter-max').value);

                if (raw === '' || isNaN(raw) || isNaN(max) || max <= 0) {
                    return null;
                }

                const percent = (raw / max) * 100;
                const base = Number(currentGrading.base_marks || 100);
                const scaled = (raw / max) * base;

                const band = currentGrading.bands.find(b => {
                    return scaled >= Number(b.min_score) && scaled <= Number(b.max_score);
                });

                return {
                    percent,
                    scaled,
                    grade: band ? band.grade_label : '—',
                    descriptor: band ? band.descriptor : ''
                };
            }

            function updateCard(card) {
                const rawInput = card.querySelector('.raw-score');
                const percentEl = card.querySelector('.percent-label');
                const gradeEl = card.querySelector('.grade-label');
                const scaledEl = card.querySelector('.scaled-label');

                const raw = parseFloat(rawInput.value);
                const result = evaluateRaw(raw);

                if (!result) {
                    percentEl.textContent = '—';
                    gradeEl.textContent = '—';
                    scaledEl.classList.add('hidden');
                    return;
                }

                percentEl.textContent = result.percent.toFixed(1) + '%';
                gradeEl.textContent = result.grade;
                
                const max = parseFloat(document.getElementById('filter-max').value);
                if (max !== Number(currentGrading.base_marks)) {
                    scaledEl.textContent = `(${result.scaled.toFixed(1)}/${currentGrading.base_marks})`;
                    scaledEl.classList.remove('hidden');
                } else {
                    scaledEl.classList.add('hidden');
                }
            }

            function updateProgress() {
                const cards = [...document.querySelectorAll('[data-student-card]')];
                const entered = cards.filter(card => {
                    const input = card.querySelector('.raw-score');
                    return input && input.value.trim() !== '';
                }).length;

                const total = currentTotal;
                const pct = total ? Math.round((entered / total) * 100) : 0;

                document.getElementById('progress-bar').style.width = pct + '%';
                document.getElementById('progress-percent').textContent = pct + '%';
                document.getElementById('progress-label').textContent =
                    `Entered ${entered}/${total} • Saved ${currentSavedCount}/${total}`;

                document.getElementById('sticky-progress-label').textContent =
                    total ? `${entered}/${total} entered • ${currentSavedCount}/${total} saved` : 'No sheet loaded';
            }

            /* -----------------------------------------------------------
               Save / share
            ----------------------------------------------------------- */

            async function saveMarks(btn) {
                const assignment = getAssignment();

                if (!assignment) {
                    toast('Please select class, subject, exam set, and component first.', true);
                    return;
                }

                if (currentLocked) {
                    toast('This exam set is locked.', true);
                    return;
                }

                const cards = [...document.querySelectorAll('[data-student-card]')];
                const entries = [];
                const max = parseFloat(assignment.max_score);

                for (const card of cards) {
                    const studentId = card.getAttribute('data-student-card');
                    const rawInput = card.querySelector('.raw-score');
                    const remarkInput = card.querySelector('.remark-input');

                    const raw = rawInput.value.trim();

                    if (raw === '') {
                        continue;
                    }

                    const num = parseFloat(raw);

                    if (isNaN(num) || num < 0 || num > max) {
                        toast('One or more scores are out of range.', true);
                        rawInput.focus();
                        return;
                    }

                    entries.push({
                        student_id: Number(studentId),
                        raw_score: raw,
                        remarks: remarkInput ? remarkInput.value.trim() : ''
                    });
                }

                if (!entries.length) {
                    toast('Enter at least one mark before saving.', true);
                    return;
                }

                const fd = new FormData();
                fd.append('csrf_token', CSRF_TOKEN);
                fd.append('class_id', assignment.class_id);
                fd.append('stream_id', assignment.stream_id);
                fd.append('subject_id', assignment.subject_id);
                fd.append('exam_id', assignment.exam_id);
                fd.append('component', assignment.component);
                fd.append('max_score', assignment.max_score);
                fd.append('entries_json', JSON.stringify(entries));

                const original = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = 'Saving...';

                const data = await api('save', { body: fd });

                btn.disabled = false;
                btn.innerHTML = original;

                if (!data.ok) {
                    toast(data.error || 'Could not save marks.', true);
                    return;
                }

                toast(data.message || 'Marks saved successfully.');
                await loadSheet();
            }

            async function generateTeacherLink() {
                const assignment = getAssignment();

                if (!assignment) {
                    toast('Please select class, subject, exam set, and component first.', true);
                    return;
                }

                const fd = new FormData();
                fd.append('csrf_token', CSRF_TOKEN);
                fd.append('class_id', assignment.class_id);
                fd.append('stream_id', assignment.stream_id);
                fd.append('subject_id', assignment.subject_id);
                fd.append('exam_id', assignment.exam_id);
                fd.append('component', assignment.component);
                fd.append('max_score', assignment.max_score);

                const data = await api('create_share', { body: fd });

                if (!data.ok) {
                    toast(data.error || 'Could not generate link.', true);
                    return;
                }

                document.getElementById('share-link-input').value = data.url;
                document.getElementById('share-expires').textContent = `Expires: ${data.expires_at}`;
                openModal('share-modal');
            }

            async function copyShareLink() {
                const input = document.getElementById('share-link-input');

                try {
                    await navigator.clipboard.writeText(input.value);
                    toast('Link copied to clipboard.');
                } catch (err) {
                    input.select();
                    document.execCommand('copy');
                    toast('Link copied.');
                }
            }

            /* -----------------------------------------------------------
               Events
            ----------------------------------------------------------- */

            document.getElementById('filter-class').addEventListener('change', function () {
                populateStreams();
                loadSheet();
            });

            document.getElementById('filter-stream').addEventListener('change', loadSheet);
            document.getElementById('filter-subject').addEventListener('change', function () {
                updateComponentOptions();
                loadSheet();
            });

            document.getElementById('filter-exam').addEventListener('change', loadSheet);

            document.getElementById('filter-component').addEventListener('change', function () {
                autoSetMaxScore();
                loadSheet();
            });

            document.getElementById('filter-max').addEventListener('input', () => {
                document.querySelectorAll('[data-student-card]').forEach(card => updateCard(card));
            });

            document.addEventListener('input', (e) => {
                const card = e.target.closest('[data-student-card]');
                if (!card) return;

                if (e.target.classList.contains('raw-score')) {
                    updateCard(card);
                    updateProgress();
                }
            });

            document.addEventListener('DOMContentLoaded', loadMeta);
        </script>
    <?php endif; ?>
</body>
</html>