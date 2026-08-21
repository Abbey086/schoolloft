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

if (empty($_SESSION['user_id'])) {
    header('Location: ../school_login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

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

function valid_time(string $time): bool
{
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $time) === 1;
}

function get_profile(PDO $pdo, int $userId): array
{
    $profile = [
        'school_name' => 'School Loft Academy',
        'po_box' => '',
        'phone_primary' => '',
        'email' => '',
        'academic_year' => (int) date('Y'),
        'active_term' => 'Term 1',
    ];

    try {
        $stmt = $pdo->prepare("
            SELECT school_name, po_box, phone_primary, email, academic_year, active_term
            FROM school_profile
            WHERE user_id = ?
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $profile = array_merge($profile, array_filter($row, fn($v) => $v !== null && $v !== ''));
        }
    } catch (PDOException $e) {
        // Defaults.
    }

    return $profile;
}

function exam_class_label(int $classId, int $streamId, array $classNames, array $streamNames): string
{
    $className = $classNames[$classId] ?? ('Class #' . $classId);

    if ($streamId > 0 && isset($streamNames[$streamId])) {
        return trim($className . ' ' . $streamNames[$streamId]);
    }

    return $className;
}

function ensure_exam_timetable_tables(PDO $pdo): void
{
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS exam_timetables (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                exam_set_id INT UNSIGNED NOT NULL,
                level VARCHAR(20) NOT NULL DEFAULT 'OLEVEL',
                session_structure TINYINT UNSIGNED NOT NULL DEFAULT 2,
                status VARCHAR(20) NOT NULL DEFAULT 'DRAFT',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_exam_timetables_user_set_level (user_id, exam_set_id, level)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS exam_timetable_days (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                exam_timetable_id INT UNSIGNED NOT NULL,
                day_date DATE NOT NULL,
                sort_order INT UNSIGNED NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                UNIQUE KEY uq_exam_timetable_days_unique (exam_timetable_id, day_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS exam_timetable_papers (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                exam_timetable_id INT UNSIGNED NOT NULL,
                day_id INT UNSIGNED NOT NULL,
                session VARCHAR(20) NOT NULL DEFAULT 'MORNING',
                class_id INT UNSIGNED NOT NULL DEFAULT 0,
                stream_id INT UNSIGNED NOT NULL DEFAULT 0,
                subject_id INT UNSIGNED NOT NULL,
                paper_number INT UNSIGNED NULL,
                start_time TIME NULL,
                duration_minutes INT UNSIGNED NULL,
                chief_invigilator_id INT UNSIGNED NULL,
                assistant_invigilator_id INT UNSIGNED NULL,
                sort_order INT UNSIGNED NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                KEY idx_exam_timetable_papers_timetable (exam_timetable_id),
                KEY idx_exam_timetable_papers_day (day_id),
                KEY idx_exam_timetable_papers_session (session),
                KEY idx_exam_timetable_papers_class (class_id),
                KEY idx_exam_timetable_papers_subject (subject_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (PDOException $e) {
        // Ignore.
    }

    try {
        $pdo->exec("ALTER TABLE exam_timetable_papers ADD COLUMN class_id INT UNSIGNED NOT NULL DEFAULT 0");
    } catch (PDOException $e) {
        // Column may already exist.
    }

    try {
        $pdo->exec("ALTER TABLE exam_timetable_papers ADD COLUMN stream_id INT UNSIGNED NOT NULL DEFAULT 0");
    } catch (PDOException $e) {
        // Column may already exist.
    }

    try {
        $pdo->exec("ALTER TABLE exam_timetable_papers ADD COLUMN paper_number INT UNSIGNED NULL");
    } catch (PDOException $e) {
        // Column may already exist.
    }
}

/* =========================================================================
   BOOTSTRAP
========================================================================= */

ensure_exam_timetable_tables($pdo);

/* =========================================================================
   AJAX ROUTER
========================================================================= */

$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {

    /* ---------------------------------------------------------------------
       META
    --------------------------------------------------------------------- */
    if ($action === 'meta') {
        $profile = get_profile($pdo, $userId);

        $examSets = [];
        $subjects = [];
        $employees = [];
        $classes = [];
        $streams = [];

        try {
            $stmt = $pdo->prepare("
                SELECT id, title, short_code, term, academic_year
                FROM exam_sets
                WHERE user_id = ?
                ORDER BY academic_year DESC, term ASC, id ASC
            ");
            $stmt->execute([$userId]);
            $examSets = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $examSets = [];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT id, title, short_code, COALESCE(number_of_papers, 1) AS number_of_papers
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
                SELECT id, full_name
                FROM employees
                WHERE user_id = ?
                ORDER BY full_name ASC
            ");
            $stmt->execute([$userId]);
            $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $employees = [];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT id, name, no_stream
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

        json_out([
            'ok' => true,
            'profile' => $profile,
            'exam_sets' => $examSets,
            'subjects' => $subjects,
            'employees' => $employees,
            'classes' => $classes,
            'streams' => $streams,
        ]);
    }

    /* ---------------------------------------------------------------------
       LOAD EXAM TIMETABLE
    --------------------------------------------------------------------- */
    if ($action === 'load') {
        $examSetId = (int) ($_GET['exam_set_id'] ?? 0);
        $level = strtoupper(str_field($_GET, 'level', 'OLEVEL'));

        if ($examSetId <= 0) {
            json_out(['ok' => false, 'error' => 'Please select an exam series.'], 422);
        }

        if (!in_array($level, ['OLEVEL', 'ALEVEL', 'PRIMARY'], true)) {
            $level = 'OLEVEL';
        }

        try {
            $stmt = $pdo->prepare("
                SELECT *
                FROM exam_timetables
                WHERE user_id = ?
                  AND exam_set_id = ?
                  AND level = ?
                LIMIT 1
            ");
            $stmt->execute([$userId, $examSetId, $level]);
            $timetable = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$timetable) {
                json_out([
                    'ok' => true,
                    'timetable_id' => 0,
                    'status' => 'DRAFT',
                    'session_structure' => 2,
                    'days' => [],
                    'papers' => [],
                ]);
            }

            $days = [];
            $papers = [];

            $stmt = $pdo->prepare("
                SELECT id, day_date
                FROM exam_timetable_days
                WHERE exam_timetable_id = ?
                ORDER BY day_date ASC, id ASC
            ");
            $stmt->execute([(int) $timetable['id']]);
            $days = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $stmt = $pdo->prepare("
                SELECT id, day_id, session, class_id, stream_id, subject_id, paper_number,
                       start_time, duration_minutes, chief_invigilator_id, assistant_invigilator_id
                FROM exam_timetable_papers
                WHERE exam_timetable_id = ?
                ORDER BY
                    day_id ASC,
                    CASE session
                        WHEN 'MORNING' THEN 1
                        WHEN 'MIDDAY' THEN 2
                        WHEN 'AFTERNOON' THEN 3
                        ELSE 4
                    END,
                    id ASC
            ");
            $stmt->execute([(int) $timetable['id']]);
            $papers = $stmt->fetchAll(PDO::FETCH_ASSOC);

            json_out([
                'ok' => true,
                'timetable_id' => (int) $timetable['id'],
                'status' => $timetable['status'],
                'session_structure' => (int) $timetable['session_structure'],
                'days' => $days,
                'papers' => $papers,
            ]);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not load exam timetable.'], 422);
        }
    }

    /* ---------------------------------------------------------------------
       SAVE EXAM TIMETABLE
    --------------------------------------------------------------------- */
    if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $payload = json_decode(str_field($_POST, 'payload', '{}'), true);

        if (!is_array($payload)) {
            json_out(['ok' => false, 'error' => 'Invalid payload.'], 422);
        }

        $examSetId = (int) ($payload['exam_set_id'] ?? 0);
        $level = strtoupper((string) ($payload['level'] ?? 'OLEVEL'));
        $sessionStructure = (int) ($payload['session_structure'] ?? 2);
        $status = strtoupper((string) ($payload['status'] ?? 'DRAFT'));

        $days = $payload['days'] ?? [];
        $papers = $payload['papers'] ?? [];

        if (!is_array($days)) {
            $days = [];
        }

        if (!is_array($papers)) {
            $papers = [];
        }

        if ($examSetId <= 0) {
            json_out(['ok' => false, 'error' => 'Please select an exam series.'], 422);
        }

        if (!in_array($level, ['OLEVEL', 'ALEVEL', 'PRIMARY'], true)) {
            $level = 'OLEVEL';
        }

        if (!in_array($sessionStructure, [2, 3], true)) {
            $sessionStructure = 2;
        }

        if (!in_array($status, ['DRAFT', 'PUBLISHED'], true)) {
            $status = 'DRAFT';
        }

        try {
            $stmt = $pdo->prepare("SELECT id FROM exam_sets WHERE id = ? AND user_id = ? LIMIT 1");
            $stmt->execute([$examSetId, $userId]);

            if (!$stmt->fetchColumn()) {
                json_out(['ok' => false, 'error' => 'Exam series not found.'], 404);
            }
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Exam sets are not available.'], 422);
        }

        /* Class / subject metadata for validation */
        $validClasses = [];
        $validStreams = [];
        $subjectMeta = [];

        try {
            $stmt = $pdo->prepare("SELECT id FROM classes WHERE user_id = ?");
            $stmt->execute([$userId]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $validClasses[(int) $row['id']] = true;
            }
        } catch (PDOException $e) {
            $validClasses = [];
        }

        try {
            $stmt = $pdo->prepare("SELECT id, class_id FROM class_streams WHERE user_id = ?");
            $stmt->execute([$userId]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $validStreams[(int) $row['id']] = (int) $row['class_id'];
            }
        } catch (PDOException $e) {
            $validStreams = [];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT id, COALESCE(number_of_papers, 1) AS number_of_papers
                FROM subjects
                WHERE user_id = ?
            ");
            $stmt->execute([$userId]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $subjectMeta[(int) $row['id']] = max(1, (int) $row['number_of_papers']);
            }
        } catch (PDOException $e) {
            $subjectMeta = [];
        }

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT id
                FROM exam_timetables
                WHERE user_id = ? AND exam_set_id = ? AND level = ?
                LIMIT 1
            ");
            $stmt->execute([$userId, $examSetId, $level]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                $timetableId = (int) $existing['id'];

                $stmt = $pdo->prepare("
                    UPDATE exam_timetables
                    SET session_structure = ?, status = ?
                    WHERE id = ? AND user_id = ?
                ");
                $stmt->execute([$sessionStructure, $status, $timetableId, $userId]);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO exam_timetables (user_id, exam_set_id, level, session_structure, status)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([$userId, $examSetId, $level, $sessionStructure, $status]);
                $timetableId = (int) $pdo->lastInsertId();
            }

            $stmt = $pdo->prepare("DELETE FROM exam_timetable_papers WHERE exam_timetable_id = ?");
            $stmt->execute([$timetableId]);

            $stmt = $pdo->prepare("DELETE FROM exam_timetable_days WHERE exam_timetable_id = ?");
            $stmt->execute([$timetableId]);

            $dayMap = [];
            $seenDates = [];
            $order = 1;

            $dayStmt = $pdo->prepare("
                INSERT INTO exam_timetable_days (exam_timetable_id, day_date, sort_order)
                VALUES (?, ?, ?)
            ");

            foreach ($days as $day) {
                if (!is_array($day)) {
                    continue;
                }

                $tempId = (string) ($day['temp_id'] ?? '');
                $date = (string) ($day['day_date'] ?? '');

                if ($tempId === '' || $date === '' || isset($seenDates[$date])) {
                    continue;
                }

                $dt = DateTime::createFromFormat('Y-m-d', $date);

                if (!$dt) {
                    continue;
                }

                $dayStmt->execute([$timetableId, $date, $order]);
                $dayMap[$tempId] = (int) $pdo->lastInsertId();

                $seenDates[$date] = true;
                $order++;
            }

            $allowedSessions = $sessionStructure === 3
                ? ['MORNING', 'MIDDAY', 'AFTERNOON']
                : ['MORNING', 'AFTERNOON'];

            $paperStmt = $pdo->prepare("
                INSERT INTO exam_timetable_papers (
                    exam_timetable_id,
                    day_id,
                    session,
                    class_id,
                    stream_id,
                    subject_id,
                    paper_number,
                    start_time,
                    duration_minutes,
                    chief_invigilator_id,
                    assistant_invigilator_id,
                    sort_order
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $paperOrder = 1;

            foreach ($papers as $paper) {
                if (!is_array($paper)) {
                    continue;
                }

                $dayTempId = (string) ($paper['day_temp_id'] ?? '');
                $session = strtoupper((string) ($paper['session'] ?? ''));
                $subjectId = (int) ($paper['subject_id'] ?? 0);
                $classId = (int) ($paper['class_id'] ?? 0);
                $streamId = (int) ($paper['stream_id'] ?? 0);
                $paperNumber = (int) ($paper['paper_number'] ?? 1);

                if (!isset($dayMap[$dayTempId]) || !in_array($session, $allowedSessions, true)) {
                    continue;
                }

                if ($subjectId <= 0 || !isset($subjectMeta[$subjectId])) {
                    continue;
                }

                if ($classId <= 0 || !isset($validClasses[$classId])) {
                    continue;
                }

                if ($streamId > 0 && (!isset($validStreams[$streamId]) || $validStreams[$streamId] !== $classId)) {
                    $streamId = 0;
                }

                $expectedPapers = $subjectMeta[$subjectId];

                if ($paperNumber < 1) {
                    $paperNumber = 1;
                }

                if ($paperNumber > $expectedPapers) {
                    $paperNumber = $expectedPapers;
                }

                $startTime = (string) ($paper['start_time'] ?? '');
                if ($startTime !== '' && !valid_time($startTime)) {
                    $startTime = null;
                }

                if ($startTime === '') {
                    $startTime = null;
                }

                $duration = (int) ($paper['duration_minutes'] ?? 0);
                if ($duration <= 0) {
                    $duration = null;
                }

                $chiefId = (int) ($paper['chief_invigilator_id'] ?? 0);
                $assistantId = (int) ($paper['assistant_invigilator_id'] ?? 0);

                $paperStmt->execute([
                    $timetableId,
                    $dayMap[$dayTempId],
                    $session,
                    $classId,
                    $streamId,
                    $subjectId,
                    $paperNumber,
                    $startTime,
                    $duration,
                    $chiefId > 0 ? $chiefId : null,
                    $assistantId > 0 ? $assistantId : null,
                    $paperOrder,
                ]);

                $paperOrder++;
            }

            $pdo->commit();

            json_out([
                'ok' => true,
                'message' => $status === 'PUBLISHED'
                    ? 'Exam timetable published successfully.'
                    : 'Exam timetable draft saved successfully.',
                'timetable_id' => $timetableId,
                'status' => $status,
            ]);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            json_out(['ok' => false, 'error' => 'Could not save exam timetable.'], 422);
        }
    }

    /* ---------------------------------------------------------------------
       DIAGNOSTICS
    --------------------------------------------------------------------- */
    if ($action === 'diagnostics') {
        $timetableId = (int) ($_GET['timetable_id'] ?? 0);

        if ($timetableId <= 0) {
            json_out(['ok' => false, 'error' => 'Missing exam timetable.'], 422);
        }

        try {
            $stmt = $pdo->prepare("
                SELECT id
                FROM exam_timetables
                WHERE id = ? AND user_id = ?
                LIMIT 1
            ");
            $stmt->execute([$timetableId, $userId]);

            if (!$stmt->fetchColumn()) {
                json_out(['ok' => false, 'error' => 'Exam timetable not found.'], 404);
            }
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not load exam timetable.'], 422);
        }

        $classNames = [];
        $streamNames = [];

        try {
            $stmt = $pdo->prepare("SELECT id, name FROM classes WHERE user_id = ?");
            $stmt->execute([$userId]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $classNames[(int) $row['id']] = $row['name'];
            }
        } catch (PDOException $e) {
            $classNames = [];
        }

        try {
            $stmt = $pdo->prepare("SELECT id, name FROM class_streams WHERE user_id = ?");
            $stmt->execute([$userId]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $streamNames[(int) $row['id']] = $row['name'];
            }
        } catch (PDOException $e) {
            $streamNames = [];
        }

        $papers = [];

        try {
            $stmt = $pdo->prepare("
                SELECT
                    p.id,
                    p.day_id,
                    p.session,
                    p.class_id,
                    p.stream_id,
                    p.subject_id,
                    p.paper_number,
                    p.chief_invigilator_id,
                    p.assistant_invigilator_id,
                    d.day_date,
                    s.title AS subject_title,
                    s.short_code AS subject_code,
                    COALESCE(s.number_of_papers, 1) AS expected_papers
                FROM exam_timetable_papers p
                JOIN exam_timetable_days d ON d.id = p.day_id
                LEFT JOIN subjects s ON s.id = p.subject_id AND s.user_id = ?
                WHERE p.exam_timetable_id = ?
                ORDER BY d.day_date ASC, p.session ASC
            ");
            $stmt->execute([$userId, $timetableId]);
            $papers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $papers = [];
        }

        $employees = [];

        try {
            $stmt = $pdo->prepare("
                SELECT id, full_name
                FROM employees
                WHERE user_id = ?
            ");
            $stmt->execute([$userId]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $employees[(int) $row['id']] = $row['full_name'];
            }
        } catch (PDOException $e) {
            $employees = [];
        }

        /* Invigilator collisions */
        $invigilatorMap = [];

        foreach ($papers as $paper) {
            $paperNumber = (int) ($paper['paper_number'] ?: 1);
            $classLabel = exam_class_label((int) $paper['class_id'], (int) $paper['stream_id'], $classNames, $streamNames);
            $paperLabel = trim(($paper['subject_title'] ?: 'Subject') . ' P' . $paperNumber . ' — ' . $classLabel);

            $invigilators = [
                (int) ($paper['chief_invigilator_id'] ?? 0),
                (int) ($paper['assistant_invigilator_id'] ?? 0),
            ];

            foreach ($invigilators as $employeeId) {
                if ($employeeId <= 0) {
                    continue;
                }

                $key = $employeeId . '|' . $paper['day_id'] . '|' . $paper['session'];

                if (!isset($invigilatorMap[$key])) {
                    $invigilatorMap[$key] = [
                        'employee_name' => $employees[$employeeId] ?? ('Employee #' . $employeeId),
                        'day_date' => $paper['day_date'],
                        'session' => $paper['session'],
                        'items' => [],
                    ];
                }

                $invigilatorMap[$key]['items'][] = $paperLabel;
            }
        }

        $invigilatorCollisions = [];

        foreach ($invigilatorMap as $item) {
            if (count($item['items']) > 1) {
                $invigilatorCollisions[] = $item;
            }
        }

        /* Class collisions */
        $classMap = [];

        foreach ($papers as $paper) {
            $paperNumber = (int) ($paper['paper_number'] ?: 1);
            $classLabel = exam_class_label((int) $paper['class_id'], (int) $paper['stream_id'], $classNames, $streamNames);
            $paperLabel = trim(($paper['subject_title'] ?: 'Subject') . ' P' . $paperNumber);

            $key = ((int) $paper['class_id']) . '|' . ((int) $paper['stream_id']) . '|' . $paper['day_id'] . '|' . $paper['session'];

            if (!isset($classMap[$key])) {
                $classMap[$key] = [
                    'class_label' => $classLabel,
                    'day_date' => $paper['day_date'],
                    'session' => $paper['session'],
                    'items' => [],
                ];
            }

            $classMap[$key]['items'][] = $paperLabel;
        }

        $classCollisions = [];

        foreach ($classMap as $item) {
            if (count($item['items']) > 1) {
                $classCollisions[] = $item;
            }
        }

        /* Missing papers */
        $subjectClassMap = [];

        foreach ($papers as $paper) {
            $subjectId = (int) $paper['subject_id'];
            $classId = (int) $paper['class_id'];
            $streamId = (int) $paper['stream_id'];
            $paperNumber = (int) ($paper['paper_number'] ?: 1);

            $key = $subjectId . '|' . $classId . '|' . $streamId;

            if (!isset($subjectClassMap[$key])) {
                $subjectClassMap[$key] = [
                    'subject_title' => $paper['subject_title'] ?: ('Subject #' . $subjectId),
                    'class_label' => exam_class_label($classId, $streamId, $classNames, $streamNames),
                    'expected' => max(1, (int) ($paper['expected_papers'] ?? 1)),
                    'scheduled' => [],
                ];
            }

            $subjectClassMap[$key]['scheduled'][] = $paperNumber;
        }

        $missingPapers = [];

        foreach ($subjectClassMap as $item) {
            $scheduled = array_unique($item['scheduled']);
            $missing = [];

            for ($i = 1; $i <= $item['expected']; $i++) {
                if (!in_array($i, $scheduled, true)) {
                    $missing[] = 'Paper ' . $i;
                }
            }

            if (!empty($missing)) {
                $missingPapers[] = [
                    'subject_title' => $item['subject_title'],
                    'class_label' => $item['class_label'],
                    'missing' => $missing,
                ];
            }
        }

        /* Duplicate papers */
        $duplicateMap = [];

        foreach ($papers as $paper) {
            $paperNumber = (int) ($paper['paper_number'] ?: 1);

            $key = ((int) $paper['subject_id']) . '|' . ((int) $paper['class_id']) . '|' . ((int) $paper['stream_id']) . '|' . $paperNumber;

            if (!isset($duplicateMap[$key])) {
                $duplicateMap[$key] = [
                    'subject_title' => $paper['subject_title'] ?: ('Subject #' . $paper['subject_id']),
                    'class_label' => exam_class_label((int) $paper['class_id'], (int) $paper['stream_id'], $classNames, $streamNames),
                    'paper_label' => 'Paper ' . $paperNumber,
                    'count' => 0,
                ];
            }

            $duplicateMap[$key]['count']++;
        }

        $duplicatePapers = [];

        foreach ($duplicateMap as $item) {
            if ($item['count'] > 1) {
                $duplicatePapers[] = $item;
            }
        }

        json_out([
            'ok' => true,
            'invigilator_collisions' => array_slice($invigilatorCollisions, 0, 20),
            'invigilator_collision_count' => count($invigilatorCollisions),
            'class_collisions' => array_slice($classCollisions, 0, 20),
            'class_collision_count' => count($classCollisions),
            'missing_papers' => array_slice($missingPapers, 0, 30),
            'missing_paper_count' => count($missingPapers),
            'duplicate_papers' => array_slice($duplicatePapers, 0, 20),
            'duplicate_paper_count' => count($duplicatePapers),
        ]);
    }

    json_out(['ok' => false, 'error' => 'Unknown action.'], 400);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Loft - Exam Timetable Builder</title>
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

        .toast {
            padding: 0.75rem 1rem;
            border-radius: 0.5rem;
            font-size: 0.85rem;
            font-weight: 700;
            box-shadow: 0 10px 18px -10px rgba(0,0,0,0.25);
            animation: fadeIn 0.2s ease-out forwards;
            max-width: 340px;
        }

        .toast-success { background: #0d9488; color: white; }
        .toast-error { background: #dc2626; color: white; }

        #toast-region {
            position: fixed;
            top: 1rem;
            right: 1rem;
            z-index: 120;
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .exam-paper-chip {
            position: relative;
            border: 1px solid #fde68a;
            background: #fffbeb;
            color: #92400e;
            border-radius: 0.5rem;
            padding: 0.35rem 1.4rem 0.35rem 0.45rem;
            font-size: 0.7rem;
            font-weight: 700;
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .exam-paper-chip button {
            position: absolute;
            top: 2px;
            right: 5px;
            color: #ef4444;
            font-weight: 900;
        }

        .diagnostic-card {
            border-radius: 0.75rem;
            border: 1px solid #e5e7eb;
            background: white;
            padding: 0.9rem;
            box-shadow: 0 1px 2px rgba(0,0,0,0.04);
        }

        @media print {
            nav,
            .no-print {
                display: none !important;
            }

            main {
                padding-top: 0 !important;
            }

            body {
                background: white !important;
            }
        }
    </style>
</head>
<body class="bg-gray-50 text-gray-800">
    <?php include "nav.php"; ?>

    <div id="toast-region"></div>

    <main class="pt-20 px-4 max-w-7xl mx-auto pb-16">
        <!-- Header -->
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4 mb-4 animate-fade-in-up no-print">
            <div>
                <h2 class="font-bold text-5xl md:text-6xl text-gray-400">
                    <span class="text-primary opacity-100">Exam</span> Schedules
                </h2>
                <p class="text-sm text-gray-500 mt-1">Configure exam series, add examination days, assign classes, and schedule subject papers</p>
            </div>

            <div class="flex flex-wrap items-center gap-2 self-start xl:self-auto">
                <button onclick="window.print()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded-lg shadow-sm text-sm font-bold transition-colors flex items-center gap-1.5">
                    <i class="ri-printer-line text-base text-gray-500"></i> Print Schedule
                </button>

                <button onclick="saveTimetable('DRAFT', this)" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded-lg shadow-sm text-sm font-bold transition-colors flex items-center gap-1.5">
                    <i class="ri-save-line text-base text-gray-500"></i> Save Draft
                </button>

                <button onclick="saveTimetable('PUBLISHED', this)" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded-lg shadow text-sm font-bold transition-colors flex items-center gap-1.5">
                    <i class="ri-send-plane-line text-lg"></i> Publish Exam Grid
                </button>
            </div>
        </div>

        <!-- Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in no-print">
            <a href="schedule_dashboard.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Dashboard</a>
            <a href="class_timetables.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Class Timetables</a>
            <a href="exam_timetables.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Exam Schedules</a>
                 </nav>

        <!-- Selection -->
        <div class="bg-white p-5 rounded-lg shadow-sm border border-gray-200 mb-6 animate-fade-in-up no-print">
            <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-4 flex items-center gap-1.5">
                <i class="ri-focus-3-line text-primary"></i> Select Exam Series & Level
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Education Level</label>
                    <select id="builder-level" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary">
                        <option value="OLEVEL">O-Level (UCE)</option>
                        <option value="ALEVEL">A-Level (UACE)</option>
                        <option value="PRIMARY">Primary School (PLE)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Exam Series / Type</label>
                    <select id="builder-exam-set" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary"></select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Session Structure</label>
                    <select id="builder-session-structure" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary">
                        <option value="2">2 Sessions (Morning & Afternoon)</option>
                        <option value="3">3 Sessions (Morning, Mid-Day & Afternoon)</option>
                    </select>
                </div>

                <div class="flex items-end">
                    <button onclick="loadBuilder()" class="w-full px-4 py-2 rounded-lg bg-primary text-white text-sm font-bold hover:bg-primary-dark transition-colors flex items-center justify-center gap-1.5">
                        <i class="ri-loader-4-line"></i> Load Exam Builder
                    </button>
                </div>
            </div>

            <div class="mt-4 pt-4 border-t border-gray-100 flex flex-wrap items-center gap-2">
                <button onclick="openDayModal()" class="px-3 py-2 rounded-lg border border-gray-300 bg-white hover:bg-gray-50 text-xs font-bold text-gray-700 transition-colors flex items-center gap-1">
                    <i class="ri-add-line"></i> Add Day
                </button>

                <button onclick="resetSchedule()" class="px-3 py-2 rounded-lg border border-red-200 bg-white hover:bg-red-50 text-xs font-bold text-red-600 transition-colors flex items-center gap-1">
                    <i class="ri-eraser-line"></i> Reset Exam Schedule
                </button>

                <span id="timetable-status-badge" class="ml-auto text-xs font-bold px-3 py-1.5 rounded-full bg-gray-100 text-gray-500 border border-gray-200">No timetable loaded</span>
            </div>
        </div>

        <!-- Diagnostics -->
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 mb-6 animate-fade-in-up no-print">
            <div class="diagnostic-card">
                <div class="flex items-center justify-between mb-2">
                    <div class="text-xs font-black uppercase text-gray-500">Invigilator Collisions</div>
                    <span id="diag-inv-count" class="text-xs font-black px-2 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">0</span>
                </div>
                <div id="diag-inv-list" class="text-xs text-gray-600 space-y-1">No invigilator collisions detected.</div>
            </div>

            <div class="diagnostic-card">
                <div class="flex items-center justify-between mb-2">
                    <div class="text-xs font-black uppercase text-gray-500">Class Collisions</div>
                    <span id="diag-class-count" class="text-xs font-black px-2 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">0</span>
                </div>
                <div id="diag-class-list" class="text-xs text-gray-600 space-y-1">No class collisions detected.</div>
            </div>

            <div class="diagnostic-card">
                <div class="flex items-center justify-between mb-2">
                    <div class="text-xs font-black uppercase text-gray-500">Missing Papers</div>
                    <span id="diag-missing-count" class="text-xs font-black px-2 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">0</span>
                </div>
                <div id="diag-missing-list" class="text-xs text-gray-600 space-y-1">No missing papers detected.</div>
            </div>

            <div class="diagnostic-card">
                <div class="flex items-center justify-between mb-2">
                    <div class="text-xs font-black uppercase text-gray-500">Duplicate Papers</div>
                    <span id="diag-duplicate-count" class="text-xs font-black px-2 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">0</span>
                </div>
                <div id="diag-duplicate-list" class="text-xs text-gray-600 space-y-1">No duplicate papers detected.</div>
            </div>
        </div>

        <!-- Exam Schedule Grid -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden animate-fade-in-up">
            <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2 text-xs no-print">
                <span class="font-bold text-gray-700 uppercase tracking-wide" id="schedule-title">Official Examination Timetable</span>
                <span class="text-gray-500" id="scheduled-count">0 papers scheduled</span>
            </div>

            <div class="p-4 print-header hidden" id="print-header"></div>

            <div class="overflow-x-auto">
                <div id="exam-grid" class="p-4 min-w-[1000px]">
                    <div class="py-12 text-center text-gray-400 text-sm">Select an exam series and load the builder.</div>
                </div>
            </div>
        </div>
    </main>

    <!-- Add Day Modal -->
    <div id="day-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-sm overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-calendar-line"></i> Add Examination Day
                </h3>
                <button type="button" onclick="closeModal('day-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <div class="p-6 space-y-4">
                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Day Date *</label>
                    <input type="date" id="day-date" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary">
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                    <button type="button" onclick="closeModal('day-modal')" class="px-4 py-2 rounded-lg border text-gray-600 text-sm font-bold hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="button" onclick="addDay()" class="px-5 py-2 rounded-lg bg-primary text-white text-sm font-bold hover:bg-primary-dark transition-colors">Add Day</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Assign Paper Modal -->
    <div id="paper-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-2xl overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-file-paper-2-line"></i> Assign Examination Paper
                </h3>
                <button type="button" onclick="closeModal('paper-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <div class="p-6 space-y-4">
                <div id="paper-context" class="text-sm font-bold text-gray-700 bg-gray-50 border border-gray-200 rounded-lg p-3"></div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Class / Stream *</label>
                        <select id="paper-class-stream" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary"></select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Session *</label>
                        <select id="paper-session" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary"></select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Subject / Paper *</label>
                        <select id="paper-subject" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary"></select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Paper Number *</label>
                        <select id="paper-number" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary" disabled>
                            <option value="">Select subject first</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Start Time</label>
                        <input type="time" id="paper-start" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Duration (Minutes)</label>
                        <input type="number" id="paper-duration" min="0" step="5" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary" placeholder="e.g. 180">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Chief Invigilator</label>
                        <select id="paper-chief" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary"></select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Assistant Invigilator</label>
                        <select id="paper-assistant" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary"></select>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
                    <button type="button" onclick="closeModal('paper-modal')" class="px-4 py-2 rounded-lg border text-gray-600 text-sm font-bold hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="button" onclick="applyPaper()" class="px-5 py-2 rounded-lg bg-primary text-white text-sm font-bold hover:bg-primary-dark transition-colors">Assign to Schedule</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;

        let meta = {
            profile: {},
            exam_sets: [],
            subjects: [],
            employees: [],
            classes: [],
            streams: []
        };

        let currentTimetableId = 0;
        let currentStatus = 'DRAFT';
        let sessionStructure = 2;

        let days = [];
        let papers = [];

        let dayCounter = 0;
        let paperCounter = 0;

        let paperTarget = {
            dayTempId: null,
            session: 'MORNING'
        };

        const SESSION_LABELS = {
            MORNING: 'Morning Session',
            MIDDAY: 'Mid-Day Session',
            AFTERNOON: 'Afternoon Session'
        };

        /* ---------------------------------------------------------------
           Utilities
        --------------------------------------------------------------- */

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

        async function api(action, opts = {}) {
            const isPost = !!opts.body;
            const url = `?action=${encodeURIComponent(action)}${opts.query || ''}`;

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

        function subjectById(id) {
            return meta.subjects.find(s => Number(s.id) === Number(id)) || null;
        }

        function employeeById(id) {
            return meta.employees.find(e => Number(e.id) === Number(id)) || null;
        }

        function classById(id) {
            return meta.classes.find(c => Number(c.id) === Number(id)) || null;
        }

        function streamById(id) {
            return meta.streams.find(s => Number(s.id) === Number(id)) || null;
        }

        function formatDate(iso) {
            if (!iso) return '';
            const d = new Date(iso + 'T00:00:00');
            if (isNaN(d)) return iso;
            return d.toLocaleDateString('en-GB', { weekday: 'long', day: '2-digit', month: 'short', year: 'numeric' });
        }

        function shortTime(time) {
            if (!time) return '';
            return String(time).slice(0, 5);
        }

        function sessionsForStructure() {
            if (Number(sessionStructure) === 3) {
                return ['MORNING', 'MIDDAY', 'AFTERNOON'];
            }

            return ['MORNING', 'AFTERNOON'];
        }

        function currentExamSetTitle() {
            const select = document.getElementById('builder-exam-set');
            return select.options[select.selectedIndex]?.text || 'Exam Series';
        }

        function currentLevelLabel() {
            const level = document.getElementById('builder-level').value;
            return {
                OLEVEL: 'O-Level (UCE)',
                ALEVEL: 'A-Level (UACE)',
                PRIMARY: 'Primary School (PLE)'
            }[level] || level;
        }

        function parseClassStreamValue(value) {
            const match = String(value || '').match(/^c(\d+)_s(\d+)$/);
            if (!match) return null;

            return {
                class_id: Number(match[1]),
                stream_id: Number(match[2])
            };
        }

        function classHasStreams(classId) {
            return meta.streams.some(s => Number(s.class_id) === Number(classId));
        }

        function classLabel(classId, streamId) {
            const cls = classById(classId);

            if (!cls) return 'Class';

            if (Number(streamId) > 0) {
                const stream = streamById(streamId);
                return cls.name + (stream ? ' ' + stream.name : '');
            }

            if (Number(cls.no_stream) === 1 || !classHasStreams(cls.id)) {
                return cls.name;
            }

            return cls.name + ' (All Streams)';
        }

        /* ---------------------------------------------------------------
           Meta loading
        --------------------------------------------------------------- */

        async function loadMeta() {
            const data = await api('meta');

            if (!data.ok) {
                toast(data.error || 'Could not load exam timetable setup.', true);
                return;
            }

            meta = data;

            populateExamSetSelect();
            populateSubjectSelect();
            populateEmployeeSelects();
            populateClassStreamSelect();
            renderPrintHeader();
        }

        function populateExamSetSelect() {
            const select = document.getElementById('builder-exam-set');
            const current = select.value;

            if (!meta.exam_sets.length) {
                select.innerHTML = '<option value="">No exam sets available</option>';
                select.disabled = true;
                return;
            }

            select.disabled = false;

            select.innerHTML = meta.exam_sets.map(exam => {
                const label = `${exam.title} (${exam.short_code || 'EXAM'}) • ${exam.term} ${exam.academic_year}`;
                return `<option value="${exam.id}">${escapeHtml(label)}</option>`;
            }).join('');

            if (current) select.value = current;
        }

        function populateSubjectSelect() {
            const select = document.getElementById('paper-subject');

            select.innerHTML = '<option value="">Select Subject...</option>' +
                meta.subjects.map(subject => `<option value="${subject.id}">${escapeHtml(subject.title)}${subject.short_code ? ' (' + escapeHtml(subject.short_code) + ')' : ''}</option>`).join('');
        }

        function populateEmployeeSelects() {
            const chief = document.getElementById('paper-chief');
            const assistant = document.getElementById('paper-assistant');

            const options = '<option value="">No invigilator assigned</option>' +
                meta.employees.map(employee => `<option value="${employee.id}">${escapeHtml(employee.full_name)}</option>`).join('');

            chief.innerHTML = options;
            assistant.innerHTML = options;
        }

        function populateClassStreamSelect() {
            const select = document.getElementById('paper-class-stream');

            let html = '<option value="">Select Class / Stream...</option>';

            meta.classes.forEach(cls => {
                const classStreams = meta.streams.filter(s => Number(s.class_id) === Number(cls.id));

                if (Number(cls.no_stream) === 1 || !classStreams.length) {
                    html += `<option value="c${cls.id}_s0">${escapeHtml(cls.name)}</option>`;
                } else {
                    html += `<option value="c${cls.id}_s0">${escapeHtml(cls.name)} (All Streams)</option>`;

                    classStreams.forEach(stream => {
                        html += `<option value="c${cls.id}_s${stream.id}">${escapeHtml(cls.name)} - ${escapeHtml(stream.name)}</option>`;
                    });
                }
            });

            select.innerHTML = html;
        }

        function renderPrintHeader() {
            const profile = meta.profile || {};

            document.getElementById('print-header').innerHTML = `
                <div class="text-center mb-4">
                    <div class="text-xl font-black text-primary">${escapeHtml(profile.school_name || 'School Loft Academy')}</div>
                    <div class="text-xs text-gray-500">
                        ${escapeHtml([profile.po_box, profile.phone_primary, profile.email].filter(Boolean).join(' • '))}
                    </div>
                    <div class="text-sm font-bold mt-2 uppercase">Official Examination Timetable</div>
                </div>
            `;
        }

        /* ---------------------------------------------------------------
           Builder loading
        --------------------------------------------------------------- */

        async function loadBuilder() {
            const examSetId = Number(document.getElementById('builder-exam-set').value || 0);
            const level = document.getElementById('builder-level').value;

            if (!examSetId) {
                toast('Please select an exam series first.', true);
                return;
            }

            const query = `&exam_set_id=${examSetId}&level=${encodeURIComponent(level)}`;
            const data = await api('load', { query });

            if (!data.ok) {
                toast(data.error || 'Could not load exam timetable.', true);
                return;
            }

            currentTimetableId = Number(data.timetable_id || 0);
            currentStatus = data.status || 'DRAFT';
            sessionStructure = Number(data.session_structure || document.getElementById('builder-session-structure').value || 2);

            document.getElementById('builder-session-structure').value = String(sessionStructure);

            days = (data.days || []).map(day => ({
                temp_id: String(day.id),
                day_date: String(day.day_date).slice(0, 10)
            }));

            papers = (data.papers || []).map(paper => ({
                uid: 'p' + (++paperCounter),
                day_temp_id: String(paper.day_id),
                session: paper.session,
                class_id: Number(paper.class_id || 0),
                stream_id: Number(paper.stream_id || 0),
                subject_id: Number(paper.subject_id),
                paper_number: Number(paper.paper_number || 1),
                start_time: shortTime(paper.start_time),
                duration_minutes: paper.duration_minutes ? Number(paper.duration_minutes) : null,
                chief_invigilator_id: Number(paper.chief_invigilator_id || 0),
                assistant_invigilator_id: Number(paper.assistant_invigilator_id || 0)
            }));

            updateStatusBadge();
            updateScheduleTitle();
            renderGrid();

            if (currentTimetableId > 0) {
                await loadDiagnostics();
            } else {
                clearDiagnostics();
            }
        }

        function updateStatusBadge() {
            const badge = document.getElementById('timetable-status-badge');

            if (!currentTimetableId) {
                badge.textContent = 'No timetable loaded';
                badge.className = 'ml-auto text-xs font-bold px-3 py-1.5 rounded-full bg-gray-100 text-gray-500 border border-gray-200';
                return;
            }

            if (currentStatus === 'PUBLISHED') {
                badge.textContent = 'Published';
                badge.className = 'ml-auto text-xs font-bold px-3 py-1.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200';
            } else {
                badge.textContent = 'Draft';
                badge.className = 'ml-auto text-xs font-bold px-3 py-1.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200';
            }
        }

        function updateScheduleTitle() {
            const examSetTitle = currentExamSetTitle();
            const levelLabel = currentLevelLabel();

            document.getElementById('schedule-title').textContent = `${examSetTitle} — ${levelLabel}`;
        }

        /* ---------------------------------------------------------------
           Days / papers state
        --------------------------------------------------------------- */

        function openDayModal() {
            const dateInput = document.getElementById('day-date');

            if (!dateInput.value) {
                dateInput.value = new Date().toISOString().slice(0, 10);
            }

            openModal('day-modal');
        }

        function addDay() {
            const date = document.getElementById('day-date').value;

            if (!date) {
                toast('Please choose a date.', true);
                return;
            }

            const exists = days.some(d => d.day_date === date);

            if (exists) {
                toast('That examination day already exists.', true);
                return;
            }

            days.push({
                temp_id: 'tmp_day_' + (++dayCounter),
                day_date: date
            });

            days.sort((a, b) => a.day_date.localeCompare(b.day_date));

            closeModal('day-modal');
            renderGrid();
        }

        function deleteDay(tempId) {
            if (!confirm('Remove this examination day and all papers assigned to it?')) return;

            days = days.filter(d => d.temp_id !== tempId);
            papers = papers.filter(p => p.day_temp_id !== tempId);

            renderGrid();
        }

        function resetSchedule() {
            if (!confirm('Clear all examination days and papers?')) return;

            days = [];
            papers = [];

            renderGrid();
        }

        function updatePaperNumberSelect() {
            const subjectId = Number(document.getElementById('paper-subject').value || 0);
            const select = document.getElementById('paper-number');

            if (!subjectId) {
                select.innerHTML = '<option value="">Select subject first</option>';
                select.disabled = true;
                return;
            }

            const subject = subjectById(subjectId);
            const paperCount = Math.max(1, Number(subject?.number_of_papers || 1));

            let options = '';

            for (let i = 1; i <= paperCount; i++) {
                const label = paperCount > 1
                    ? `Paper ${i} of ${paperCount}`
                    : 'Paper 1';

                options += `<option value="${i}">${escapeHtml(label)}</option>`;
            }

            select.innerHTML = options;
            select.disabled = false;
            select.value = '1';
        }

        function openPaperModal(dayTempId, session) {
            paperTarget = { dayTempId, session };

            const day = days.find(d => d.temp_id === dayTempId);

            document.getElementById('paper-context').textContent =
                `${formatDate(day ? day.day_date : '')} • Assign paper to ${SESSION_LABELS[session] || session}`;

            const sessionSelect = document.getElementById('paper-session');

            sessionSelect.innerHTML = sessionsForStructure()
                .map(s => `<option value="${s}">${SESSION_LABELS[s]}</option>`)
                .join('');

            sessionSelect.value = session;

            document.getElementById('paper-class-stream').value = '';
            document.getElementById('paper-subject').value = '';
            document.getElementById('paper-chief').value = '';
            document.getElementById('paper-assistant').value = '';

            updatePaperNumberSelect();

            if (session === 'MORNING') {
                document.getElementById('paper-start').value = '08:30';
                document.getElementById('paper-duration').value = '180';
            } else if (session === 'MIDDAY') {
                document.getElementById('paper-start').value = '11:30';
                document.getElementById('paper-duration').value = '120';
            } else {
                document.getElementById('paper-start').value = '14:00';
                document.getElementById('paper-duration').value = '180';
            }

            openModal('paper-modal');
        }

        function applyPaper() {
            const classStreamValue = document.getElementById('paper-class-stream').value;
            const classStream = parseClassStreamValue(classStreamValue);

            if (!classStream) {
                toast('Please select a class or stream.', true);
                return;
            }

            const subjectId = Number(document.getElementById('paper-subject').value || 0);

            if (!subjectId) {
                toast('Please select a subject.', true);
                return;
            }

            const paperNumber = Number(document.getElementById('paper-number').value || 1);

            papers.push({
                uid: 'p' + (++paperCounter),
                day_temp_id: paperTarget.dayTempId,
                session: document.getElementById('paper-session').value,
                class_id: classStream.class_id,
                stream_id: classStream.stream_id,
                subject_id: subjectId,
                paper_number: paperNumber,
                start_time: document.getElementById('paper-start').value,
                duration_minutes: Number(document.getElementById('paper-duration').value || 0),
                chief_invigilator_id: Number(document.getElementById('paper-chief').value || 0),
                assistant_invigilator_id: Number(document.getElementById('paper-assistant').value || 0)
            });

            closeModal('paper-modal');
            renderGrid();
        }

        function deletePaper(uid) {
            papers = papers.filter(p => p.uid !== uid);
            renderGrid();
        }

        /* ---------------------------------------------------------------
           Grid rendering
        --------------------------------------------------------------- */

        function renderGrid() {
            const container = document.getElementById('exam-grid');
            const sessions = sessionsForStructure();

            document.getElementById('scheduled-count').textContent = `${papers.length} papers scheduled`;

            if (!days.length) {
                container.innerHTML = `
                    <div class="py-12 text-center text-gray-400 text-sm">
                        No examination days added yet. Click “Add Day” to begin scheduling.
                    </div>
                `;
                return;
            }

            let html = `
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-100 text-xs uppercase text-gray-600">
                            <th class="border border-gray-200 p-2 w-56 align-top">Date & Day</th>
                            ${sessions.map(session => `<th class="border border-gray-200 p-2 min-w-64 align-top">${SESSION_LABELS[session]}</th>`).join('')}
                        </tr>
                    </thead>
                    <tbody>
            `;

            days.forEach(day => {
                html += `<tr>`;

                html += `
                    <td class="border border-gray-200 p-3 align-top bg-gray-50">
                        <div class="font-bold text-gray-800">${escapeHtml(formatDate(day.day_date))}</div>
                        <button onclick="deleteDay('${day.temp_id}')" class="mt-2 text-[10px] font-bold text-red-500 hover:underline">Remove Day</button>
                    </td>
                `;

                sessions.forEach(session => {
                    html += `
                        <td class="border border-gray-200 p-2 align-top">
                            <div class="space-y-1">
                                ${renderCellPapers(day.temp_id, session)}
                                <button onclick="openPaperModal('${day.temp_id}', '${session}')" class="w-full text-[10px] font-bold text-primary border border-dashed border-teal-300 rounded py-1 hover:bg-teal-50 transition-colors">
                                    + Assign Paper
                                </button>
                            </div>
                        </td>
                    `;
                });

                html += `</tr>`;
            });

            html += `</tbody></table>`;

            container.innerHTML = html;
        }

        function renderCellPapers(dayTempId, session) {
            const cellPapers = papers.filter(p => p.day_temp_id === dayTempId && p.session === session);

            if (!cellPapers.length) return '';

            return cellPapers.map(paper => {
                const subject = subjectById(paper.subject_id);
                const chief = paper.chief_invigilator_id ? employeeById(paper.chief_invigilator_id) : null;
                const assistant = paper.assistant_invigilator_id ? employeeById(paper.assistant_invigilator_id) : null;

                const paperCount = Math.max(1, Number(subject?.number_of_papers || 1));

                let subjectText = subject ? (subject.short_code || subject.title) : 'Subject';
                let paperText = paperCount > 1 ? ` P${paper.paper_number || 1}/${paperCount}` : '';

                let metaText = classLabel(paper.class_id, paper.stream_id);

                if (paper.start_time) {
                    metaText += ` • ${escapeHtml(shortTime(paper.start_time))}`;
                }

                if (paper.duration_minutes) {
                    metaText += ` • ${Number(paper.duration_minutes)} mins`;
                }

                let tooltipParts = [classLabel(paper.class_id, paper.stream_id)];

                if (chief) tooltipParts.push('Chief: ' + chief.full_name);
                if (assistant) tooltipParts.push('Assistant: ' + assistant.full_name);

                return `
                    <div class="exam-paper-chip" title="${escapeHtml(tooltipParts.join(' | '))}">
                        <span>${escapeHtml(subjectText)}${escapeHtml(paperText)}</span>
                        <span class="text-[9px] font-medium">${escapeHtml(metaText)}</span>
                        <button onclick="deletePaper('${paper.uid}')">&times;</button>
                    </div>
                `;
            }).join('');
        }

        /* ---------------------------------------------------------------
           Save / diagnostics
        --------------------------------------------------------------- */

        function collectPayload(status) {
            return {
                timetable_id: currentTimetableId,
                exam_set_id: Number(document.getElementById('builder-exam-set').value || 0),
                level: document.getElementById('builder-level').value,
                session_structure: Number(document.getElementById('builder-session-structure').value || 2),
                status: status,
                days: days.map(day => ({
                    temp_id: day.temp_id,
                    day_date: day.day_date
                })),
                papers: papers.map(paper => ({
                    day_temp_id: paper.day_temp_id,
                    session: paper.session,
                    class_id: paper.class_id,
                    stream_id: paper.stream_id,
                    subject_id: paper.subject_id,
                    paper_number: paper.paper_number || 1,
                    start_time: paper.start_time || '',
                    duration_minutes: paper.duration_minutes || 0,
                    chief_invigilator_id: paper.chief_invigilator_id || 0,
                    assistant_invigilator_id: paper.assistant_invigilator_id || 0
                }))
            };
        }

        async function saveTimetable(status, btn) {
            const examSetId = Number(document.getElementById('builder-exam-set').value || 0);

            if (!examSetId) {
                toast('Please select an exam series before saving.', true);
                return;
            }

            const payload = collectPayload(status);

            const fd = new FormData();
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('payload', JSON.stringify(payload));

            const original = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = 'Saving...';

            const data = await api('save', { body: fd });

            btn.disabled = false;
            btn.innerHTML = original;

            if (!data.ok) {
                toast(data.error || 'Could not save exam timetable.', true);
                return;
            }

            toast(data.message || 'Exam timetable saved.');
            await loadBuilder();
        }

        async function loadDiagnostics() {
            if (!currentTimetableId) return;

            const data = await api('diagnostics', { query: `&timetable_id=${currentTimetableId}` });

            if (!data.ok) {
                clearDiagnostics();
                return;
            }

            renderDiagnostics(data);
        }

        function renderDiagnostics(data) {
            setDiagnostic(
                data.invigilator_collision_count,
                'diag-inv-count',
                'diag-inv-list',
                data.invigilator_collisions.map(item =>
                    `<div class="border-b border-gray-100 pb-1"><strong>${escapeHtml(item.employee_name)}</strong> on ${escapeHtml(formatDate(item.day_date))} (${escapeHtml(SESSION_LABELS[item.session] || item.session)}): ${item.items.map(escapeHtml).join(', ')}</div>`
                ),
                'No invigilator collisions detected.'
            );

            setDiagnostic(
                data.class_collision_count,
                'diag-class-count',
                'diag-class-list',
                data.class_collisions.map(item =>
                    `<div class="border-b border-gray-100 pb-1"><strong>${escapeHtml(item.class_label)}</strong> on ${escapeHtml(formatDate(item.day_date))} (${escapeHtml(SESSION_LABELS[item.session] || item.session)}): ${item.items.map(escapeHtml).join(', ')}</div>`
                ),
                'No class collisions detected.'
            );

            setDiagnostic(
                data.missing_paper_count,
                'diag-missing-count',
                'diag-missing-list',
                data.missing_papers.map(item =>
                    `<div class="border-b border-gray-100 pb-1"><strong>${escapeHtml(item.subject_title)}</strong> for ${escapeHtml(item.class_label)} is missing ${item.missing.map(escapeHtml).join(', ')}.</div>`
                ),
                'No missing papers detected.'
            );

            setDiagnostic(
                data.duplicate_paper_count,
                'diag-duplicate-count',
                'diag-duplicate-list',
                data.duplicate_papers.map(item =>
                    `<div class="border-b border-gray-100 pb-1"><strong>${escapeHtml(item.subject_title)}</strong> ${escapeHtml(item.paper_label)} for ${escapeHtml(item.class_label)} appears ${item.count} times.</div>`
                ),
                'No duplicate papers detected.'
            );
        }

        function setDiagnostic(count, countId, listId, htmlItems, emptyText) {
            const countEl = document.getElementById(countId);
            const listEl = document.getElementById(listId);

            count = Number(count || 0);

            countEl.textContent = String(count);

            if (!count) {
                countEl.className = 'text-xs font-black px-2 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200';
                listEl.innerHTML = emptyText;
                return;
            }

            countEl.className = 'text-xs font-black px-2 py-1 rounded-full bg-red-50 text-red-600 border border-red-200';
            listEl.innerHTML = htmlItems.slice(0, 5).join('');
        }

        function clearDiagnostics() {
            setDiagnostic(0, 'diag-inv-count', 'diag-inv-list', [], 'No invigilator collisions detected.');
            setDiagnostic(0, 'diag-class-count', 'diag-class-list', [], 'No class collisions detected.');
            setDiagnostic(0, 'diag-missing-count', 'diag-missing-list', [], 'No missing papers detected.');
            setDiagnostic(0, 'diag-duplicate-count', 'diag-duplicate-list', [], 'No duplicate papers detected.');
        }

        /* ---------------------------------------------------------------
           Events / init
        --------------------------------------------------------------- */

        document.getElementById('builder-session-structure').addEventListener('change', function () {
            sessionStructure = Number(this.value || 2);
            renderGrid();
        });

        document.getElementById('builder-exam-set').addEventListener('change', updateScheduleTitle);
        document.getElementById('builder-level').addEventListener('change', updateScheduleTitle);
        document.getElementById('paper-subject').addEventListener('change', updatePaperNumberSelect);

        document.addEventListener('DOMContentLoaded', loadMeta);
    </script>
</body>
</html>