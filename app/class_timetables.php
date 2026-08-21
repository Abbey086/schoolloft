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

function time_to_minutes(string $time): int
{
    $parts = explode(':', $time);
    return ((int) ($parts[0] ?? 0)) * 60 + ((int) ($parts[1] ?? 0));
}

function ensure_timetable_tables(PDO $pdo): void
{
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS timetables (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                class_id INT UNSIGNED NOT NULL,
                stream_id INT UNSIGNED NOT NULL DEFAULT 0,
                term VARCHAR(20) NOT NULL DEFAULT 'Term 1',
                academic_year INT UNSIGNED NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'DRAFT',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_timetables_user_class_stream_term_year (user_id, class_id, stream_id, term, academic_year)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS timetable_slots (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                timetable_id INT UNSIGNED NOT NULL,
                slot_order INT UNSIGNED NOT NULL DEFAULT 1,
                label VARCHAR(80) NULL,
                start_time TIME NOT NULL,
                end_time TIME NOT NULL,
                PRIMARY KEY (id),
                KEY idx_timetable_slots_timetable (timetable_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS timetable_allocations (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                timetable_id INT UNSIGNED NOT NULL,
                slot_id INT UNSIGNED NOT NULL,
                day VARCHAR(20) NOT NULL,
                subject_id INT UNSIGNED NOT NULL,
                teacher_id INT UNSIGNED NULL,
                PRIMARY KEY (id),
                KEY idx_timetable_allocations_timetable (timetable_id),
                KEY idx_timetable_allocations_slot (slot_id),
                KEY idx_timetable_allocations_day (day),
                KEY idx_timetable_allocations_teacher (teacher_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (PDOException $e) {
        // Ignore if tables already exist or DDL is restricted.
    }
}

function get_profile(PDO $pdo, int $userId): array
{
    $profile = [
        'academic_year' => (int) date('Y'),
        'active_term' => 'Term 1',
    ];

    try {
        $stmt = $pdo->prepare("
            SELECT academic_year, active_term
            FROM school_profile
            WHERE user_id = ?
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $profile['academic_year'] = (int) ($row['academic_year'] ?: date('Y'));
            $profile['active_term'] = $row['active_term'] ?: 'Term 1';
        }
    } catch (PDOException $e) {
        // Defaults.
    }

    return $profile;
}

function find_timetable(PDO $pdo, int $userId, int $classId, int $streamId, string $term, int $year): ?array
{
    try {
        $stmt = $pdo->prepare("
            SELECT *
            FROM timetables
            WHERE user_id = ?
              AND class_id = ?
              AND stream_id = ?
              AND term = ?
              AND academic_year = ?
            LIMIT 1
        ");
        $stmt->execute([$userId, $classId, $streamId, $term, $year]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    } catch (PDOException $e) {
        return null;
    }
}

function class_requires_stream(PDO $pdo, int $userId, int $classId): bool
{
    try {
        $stmt = $pdo->prepare("
            SELECT no_stream
            FROM classes
            WHERE id = ? AND user_id = ?
            LIMIT 1
        ");
        $stmt->execute([$classId, $userId]);
        $class = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$class) {
            return false;
        }

        if ((int) $class['no_stream'] === 1) {
            return false;
        }

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM class_streams
            WHERE class_id = ? AND user_id = ?
        ");
        $stmt->execute([$classId, $userId]);

        return (int) $stmt->fetchColumn() > 0;
    } catch (PDOException $e) {
        return false;
    }
}

function timetable_label(PDO $pdo, int $userId, int $timetableId): string
{
    try {
        $stmt = $pdo->prepare("
            SELECT t.id, c.name AS class_name, cs.name AS stream_name
            FROM timetables t
            LEFT JOIN classes c ON c.id = t.class_id AND c.user_id = t.user_id
            LEFT JOIN class_streams cs ON cs.id = t.stream_id AND cs.user_id = t.user_id
            WHERE t.id = ? AND t.user_id = ?
            LIMIT 1
        ");
        $stmt->execute([$timetableId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return 'Unknown Class';
        }

        return trim($row['class_name'] . ' ' . ($row['stream_name'] ?: ''));
    } catch (PDOException $e) {
        return 'Unknown Class';
    }
}

/* =========================================================================
   BOOTSTRAP
========================================================================= */

ensure_timetable_tables($pdo);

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

        $classes = [];
        $streams = [];
        $subjects = [];
        $teachers = [];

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
                SELECT id, title, short_code, academic_level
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
                SELECT id, full_name, job_title
                FROM employees
                WHERE user_id = ?
                ORDER BY full_name ASC
            ");
            $stmt->execute([$userId]);
            $teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $teachers = [];
        }

        json_out([
            'ok' => true,
            'profile' => $profile,
            'classes' => $classes,
            'streams' => $streams,
            'subjects' => $subjects,
            'teachers' => $teachers,
        ]);
    }

    /* ---------------------------------------------------------------------
       LOAD TIMETABLE
    --------------------------------------------------------------------- */
    if ($action === 'load') {
        $classId = (int) ($_GET['class_id'] ?? 0);
        $streamId = (int) ($_GET['stream_id'] ?? 0);
        $term = str_field($_GET, 'term', 'Term 1');
        $year = (int) ($_GET['academic_year'] ?? date('Y'));

        if ($classId <= 0) {
            json_out(['ok' => false, 'error' => 'Please select a class.'], 422);
        }

        $timetable = find_timetable($pdo, $userId, $classId, $streamId, $term, $year);

        if (!$timetable) {
            json_out([
                'ok' => true,
                'timetable_id' => 0,
                'status' => 'DRAFT',
                'slots' => [],
                'allocations' => [],
            ]);
        }

        $slots = [];
        $allocations = [];

        try {
            $stmt = $pdo->prepare("
                SELECT id, slot_order, label, start_time, end_time
                FROM timetable_slots
                WHERE timetable_id = ?
                ORDER BY slot_order ASC, id ASC
            ");
            $stmt->execute([(int) $timetable['id']]);
            $slots = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $slots = [];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT slot_id, day, subject_id, teacher_id
                FROM timetable_allocations
                WHERE timetable_id = ?
                ORDER BY id ASC
            ");
            $stmt->execute([(int) $timetable['id']]);
            $allocations = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $allocations = [];
        }

        json_out([
            'ok' => true,
            'timetable_id' => (int) $timetable['id'],
            'status' => $timetable['status'],
            'slots' => $slots,
            'allocations' => $allocations,
        ]);
    }

    /* ---------------------------------------------------------------------
       SAVE TIMETABLE
    --------------------------------------------------------------------- */
    if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $payload = json_decode(str_field($_POST, 'payload', '{}'), true);

        if (!is_array($payload)) {
            json_out(['ok' => false, 'error' => 'Invalid payload.'], 422);
        }

        $classId = (int) ($payload['class_id'] ?? 0);
        $streamId = (int) ($payload['stream_id'] ?? 0);
        $term = (string) ($payload['term'] ?? 'Term 1');
        $year = (int) ($payload['academic_year'] ?? date('Y'));
        $status = strtoupper((string) ($payload['status'] ?? 'DRAFT'));

        $slots = $payload['slots'] ?? [];
        $allocations = $payload['allocations'] ?? [];

        if (!is_array($slots)) {
            $slots = [];
        }

        if (!is_array($allocations)) {
            $allocations = [];
        }

        if (!in_array($status, ['DRAFT', 'PUBLISHED'], true)) {
            $status = 'DRAFT';
        }

        if ($classId <= 0) {
            json_out(['ok' => false, 'error' => 'Please select a class.'], 422);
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

        if (class_requires_stream($pdo, $userId, $classId) && $streamId <= 0) {
            json_out(['ok' => false, 'error' => 'Please select a stream for this class.'], 422);
        }

        try {
            $pdo->beginTransaction();

            $timetable = find_timetable($pdo, $userId, $classId, $streamId, $term, $year);

            if ($timetable) {
                $timetableId = (int) $timetable['id'];

                $stmt = $pdo->prepare("
                    UPDATE timetables
                    SET status = ?
                    WHERE id = ? AND user_id = ?
                ");
                $stmt->execute([$status, $timetableId, $userId]);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO timetables (user_id, class_id, stream_id, term, academic_year, status)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$userId, $classId, $streamId, $term, $year, $status]);
                $timetableId = (int) $pdo->lastInsertId();
            }

            $stmt = $pdo->prepare("DELETE FROM timetable_allocations WHERE timetable_id = ?");
            $stmt->execute([$timetableId]);

            $stmt = $pdo->prepare("DELETE FROM timetable_slots WHERE timetable_id = ?");
            $stmt->execute([$timetableId]);

            $slotMap = [];
            $order = 1;

            $slotStmt = $pdo->prepare("
                INSERT INTO timetable_slots (timetable_id, slot_order, label, start_time, end_time)
                VALUES (?, ?, ?, ?, ?)
            ");

            foreach ($slots as $slot) {
                if (!is_array($slot)) {
                    continue;
                }

                $tempId = (string) ($slot['temp_id'] ?? '');
                $label = trim((string) ($slot['label'] ?? ''));
                $start = (string) ($slot['start_time'] ?? '');
                $end = (string) ($slot['end_time'] ?? '');

                if ($tempId === '' || !valid_time($start) || !valid_time($end)) {
                    continue;
                }

                $slotStmt->execute([$timetableId, $order, $label !== '' ? $label : null, $start, $end]);
                $slotMap[$tempId] = (int) $pdo->lastInsertId();

                $order++;
            }

            $allocationStmt = $pdo->prepare("
                INSERT INTO timetable_allocations (timetable_id, slot_id, day, subject_id, teacher_id)
                VALUES (?, ?, ?, ?, ?)
            ");

            $allowedDays = ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY', 'SUNDAY'];

            foreach ($allocations as $allocation) {
                if (!is_array($allocation)) {
                    continue;
                }

                $slotTemp = (string) ($allocation['slot_temp_id'] ?? '');
                $day = strtoupper((string) ($allocation['day'] ?? ''));
                $subjectId = (int) ($allocation['subject_id'] ?? 0);
                $teacherId = (int) ($allocation['teacher_id'] ?? 0);

                if (!isset($slotMap[$slotTemp]) || !in_array($day, $allowedDays, true) || $subjectId <= 0) {
                    continue;
                }

                $allocationStmt->execute([
                    $timetableId,
                    $slotMap[$slotTemp],
                    $day,
                    $subjectId,
                    $teacherId > 0 ? $teacherId : null,
                ]);
            }

            $pdo->commit();

            json_out([
                'ok' => true,
                'message' => $status === 'PUBLISHED' ? 'Timetable published successfully.' : 'Timetable draft saved successfully.',
                'timetable_id' => $timetableId,
                'status' => $status,
            ]);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            json_out(['ok' => false, 'error' => 'Could not save timetable.'], 422);
        }
    }

    /* ---------------------------------------------------------------------
       COPY TIMES TO EMPTY TIMETABLES
    --------------------------------------------------------------------- */
    if ($action === 'copy_times' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $timetableId = (int) ($_POST['timetable_id'] ?? 0);

        if ($timetableId <= 0) {
            json_out(['ok' => false, 'error' => 'Missing source timetable.'], 422);
        }

        try {
            $stmt = $pdo->prepare("
                SELECT *
                FROM timetables
                WHERE id = ? AND user_id = ?
                LIMIT 1
            ");
            $stmt->execute([$timetableId, $userId]);
            $source = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$source) {
                json_out(['ok' => false, 'error' => 'Source timetable not found.'], 404);
            }
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not load source timetable.'], 422);
        }

        $slots = [];

        try {
            $stmt = $pdo->prepare("
                SELECT slot_order, label, start_time, end_time
                FROM timetable_slots
                WHERE timetable_id = ?
                ORDER BY slot_order ASC, id ASC
            ");
            $stmt->execute([$timetableId]);
            $slots = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $slots = [];
        }

        if (empty($slots)) {
            json_out(['ok' => false, 'error' => 'Source timetable has no time slots to copy.'], 422);
        }

        $classes = [];
        $streams = [];

        try {
            $stmt = $pdo->prepare("
                SELECT id, no_stream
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
                SELECT class_id, id
                FROM class_streams
                WHERE user_id = ?
                ORDER BY name ASC
            ");
            $stmt->execute([$userId]);
            $streams = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $streams = [];
        }

        $streamMap = [];

        foreach ($streams as $stream) {
            $streamMap[(int) $stream['class_id']][] = (int) $stream['id'];
        }

        $copied = 0;

        try {
            foreach ($classes as $class) {
                $classId = (int) $class['id'];
                $targets = [];

                if ((int) $class['no_stream'] === 1 || empty($streamMap[$classId])) {
                    $targets[] = 0;
                } else {
                    $targets = $streamMap[$classId];
                }

                foreach ($targets as $targetStreamId) {
                    if ($classId === (int) $source['class_id'] && $targetStreamId === (int) $source['stream_id']) {
                        continue;
                    }

                    $target = find_timetable(
                        $pdo,
                        $userId,
                        $classId,
                        $targetStreamId,
                        (string) $source['term'],
                        (int) $source['academic_year']
                    );

                    if (!$target) {
                        $stmt = $pdo->prepare("
                            INSERT INTO timetables (user_id, class_id, stream_id, term, academic_year, status)
                            VALUES (?, ?, ?, ?, ?, 'DRAFT')
                        ");
                        $stmt->execute([
                            $userId,
                            $classId,
                            $targetStreamId,
                            $source['term'],
                            $source['academic_year'],
                        ]);

                        $targetId = (int) $pdo->lastInsertId();
                    } else {
                        $targetId = (int) $target['id'];
                    }

                    $stmt = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM timetable_slots
                        WHERE timetable_id = ?
                    ");
                    $stmt->execute([$targetId]);

                    if ((int) $stmt->fetchColumn() > 0) {
                        continue;
                    }

                    $slotStmt = $pdo->prepare("
                        INSERT INTO timetable_slots (timetable_id, slot_order, label, start_time, end_time)
                        VALUES (?, ?, ?, ?, ?)
                    ");

                    foreach ($slots as $slot) {
                        $slotStmt->execute([
                            $targetId,
                            (int) $slot['slot_order'],
                            $slot['label'],
                            $slot['start_time'],
                            $slot['end_time'],
                        ]);
                    }

                    $copied++;
                }
            }

            json_out([
                'ok' => true,
                'message' => "Time slots copied to {$copied} empty timetable(s).",
                'copied' => $copied,
            ]);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not copy time slots.'], 422);
        }
    }

    /* ---------------------------------------------------------------------
       DIAGNOSTICS / COLLISION ENGINE
    --------------------------------------------------------------------- */
    if ($action === 'diagnostics') {
        $timetableId = (int) ($_GET['timetable_id'] ?? 0);

        if ($timetableId <= 0) {
            json_out(['ok' => false, 'error' => 'Missing timetable.'], 422);
        }

        try {
            $stmt = $pdo->prepare("
                SELECT *
                FROM timetables
                WHERE id = ? AND user_id = ?
                LIMIT 1
            ");
            $stmt->execute([$timetableId, $userId]);
            $timetable = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$timetable) {
                json_out(['ok' => false, 'error' => 'Timetable not found.'], 404);
            }
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not load timetable.'], 422);
        }

        $term = (string) $timetable['term'];
        $year = (int) $timetable['academic_year'];

        /* Teacher labels / timetable labels */
        $timetableLabels = [];

        try {
            $stmt = $pdo->prepare("
                SELECT t.id, c.name AS class_name, cs.name AS stream_name
                FROM timetables t
                LEFT JOIN classes c ON c.id = t.class_id AND c.user_id = t.user_id
                LEFT JOIN class_streams cs ON cs.id = t.stream_id AND cs.user_id = t.user_id
                WHERE t.user_id = ? AND t.term = ? AND t.academic_year = ?
            ");
            $stmt->execute([$userId, $term, $year]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $timetableLabels[(int) $row['id']] = trim($row['class_name'] . ' ' . ($row['stream_name'] ?: ''));
            }
        } catch (PDOException $e) {
            $timetableLabels = [];
        }

        /* All teacher allocations for the term/year */
        $allTeacherAllocations = [];

        try {
            $stmt = $pdo->prepare("
                SELECT
                    a.id AS allocation_id,
                    a.timetable_id,
                    a.slot_id,
                    a.day,
                    a.teacher_id,
                    s.start_time,
                    s.end_time,
                    e.full_name AS teacher_name
                FROM timetable_allocations a
                JOIN timetable_slots s ON s.id = a.slot_id
                JOIN timetables t ON t.id = a.timetable_id AND t.user_id = a.user_id
                LEFT JOIN employees e ON e.id = a.teacher_id AND e.user_id = t.user_id
                WHERE t.user_id = ?
                  AND t.term = ?
                  AND t.academic_year = ?
                  AND a.teacher_id IS NOT NULL
                ORDER BY a.teacher_id ASC, a.day ASC, s.start_time ASC
            ");
            $stmt->execute([$userId, $term, $year]);
            $allTeacherAllocations = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $allTeacherAllocations = [];
        }

        $grouped = [];

        foreach ($allTeacherAllocations as $row) {
            $key = ((int) $row['teacher_id']) . '|' . $row['day'];
            $grouped[$key][] = $row;
        }

        $teacherCollisions = [];

        foreach ($grouped as $rows) {
            $count = count($rows);

            for ($i = 0; $i < $count; $i++) {
                for ($j = $i + 1; $j < $count; $j++) {
                    $a = $rows[$i];
                    $b = $rows[$j];

                    if ((int) $a['allocation_id'] === (int) $b['allocation_id']) {
                        continue;
                    }

                    // Same period in same timetable is allowed for multiple lessons.
                    if ((int) $a['timetable_id'] === (int) $b['timetable_id'] && (int) $a['slot_id'] === (int) $b['slot_id']) {
                        continue;
                    }

                    $aStart = time_to_minutes((string) $a['start_time']);
                    $aEnd = time_to_minutes((string) $a['end_time']);
                    $bStart = time_to_minutes((string) $b['start_time']);
                    $bEnd = time_to_minutes((string) $b['end_time']);

                    if ($aStart < $bEnd && $bStart < $aEnd) {
                        $teacherCollisions[] = [
                            'teacher_name' => $a['teacher_name'] ?: 'Unknown Teacher',
                            'day' => $a['day'],
                            'start_time' => substr((string) $a['start_time'], 0, 5),
                            'end_time' => substr((string) $a['end_time'], 0, 5),
                            'first_class' => $timetableLabels[(int) $a['timetable_id']] ?? 'Unknown Class',
                            'second_class' => $timetableLabels[(int) $b['timetable_id']] ?? 'Unknown Class',
                        ];
                    }
                }
            }
        }

        /* Selected timetable slots + allocations */
        $slots = [];
        $allocations = [];

        try {
            $stmt = $pdo->prepare("
                SELECT id, slot_order, label, start_time, end_time
                FROM timetable_slots
                WHERE timetable_id = ?
                ORDER BY slot_order ASC, id ASC
            ");
            $stmt->execute([$timetableId]);
            $slots = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $slots = [];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT slot_id, day, subject_id
                FROM timetable_allocations
                WHERE timetable_id = ?
            ");
            $stmt->execute([$timetableId]);
            $allocations = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $allocations = [];
        }

        $allocatedSlotDay = [];
        $allocatedSubjectIds = [];
        $subjectCounts = [];
        $hasSaturday = false;
        $hasSunday = false;

        foreach ($allocations as $allocation) {
            $key = ((int) $allocation['slot_id']) . '|' . $allocation['day'];
            $allocatedSlotDay[$key] = true;

            $sid = (int) $allocation['subject_id'];
            $allocatedSubjectIds[$sid] = true;
            $subjectCounts[$sid] = ($subjectCounts[$sid] ?? 0) + 1;

            if ($allocation['day'] === 'SATURDAY') {
                $hasSaturday = true;
            }

            if ($allocation['day'] === 'SUNDAY') {
                $hasSunday = true;
            }
        }

        /* Empty periods */
        $activeDays = ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY'];

        if ($hasSaturday) {
            $activeDays[] = 'SATURDAY';
        }

        if ($hasSunday) {
            $activeDays[] = 'SUNDAY';
        }

        $emptyPeriods = [];

        foreach ($slots as $slot) {
            foreach ($activeDays as $day) {
                $key = ((int) $slot['id']) . '|' . $day;

                if (!isset($allocatedSlotDay[$key])) {
                    $emptyPeriods[] = [
                        'day' => $day,
                        'start_time' => substr((string) $slot['start_time'], 0, 5),
                        'end_time' => substr((string) $slot['end_time'], 0, 5),
                        'label' => $slot['label'] ?: ('Slot ' . $slot['slot_order']),
                    ];
                }
            }
        }

        /* Expected subjects */
        $expectedSubjectIds = [];

        try {
            $sql = "
                SELECT DISTINCT ss.subject_id
                FROM students s
                JOIN student_subjects ss ON ss.student_id = s.id AND ss.user_id = s.user_id
                WHERE s.user_id = ?
                  AND s.enrollment_status = 'ACTIVE'
                  AND s.class_id = ?
            ";

            $params = [$userId, (int) $timetable['class_id']];

            if ((int) $timetable['stream_id'] > 0) {
                $sql .= " AND s.stream_id = ?";
                $params[] = (int) $timetable['stream_id'];
            }

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $expectedSubjectIds[(int) $row['subject_id']] = true;
            }
        } catch (PDOException $e) {
            $expectedSubjectIds = [];
        }

        if (empty($expectedSubjectIds)) {
            try {
                $stmt = $pdo->prepare("
                    SELECT c.academic_level
                    FROM classes c
                    WHERE c.id = ? AND c.user_id = ?
                    LIMIT 1
                ");
                $stmt->execute([(int) $timetable['class_id'], $userId]);
                $level = $stmt->fetchColumn();

                if ($level) {
                    $stmt = $pdo->prepare("
                        SELECT id
                        FROM subjects
                        WHERE user_id = ? AND academic_level = ?
                    ");
                    $stmt->execute([$userId, $level]);

                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $expectedSubjectIds[(int) $row['id']] = true;
                    }
                }
            } catch (PDOException $e) {
                // Ignore.
            }
        }

        $subjectTitles = [];

        try {
            $stmt = $pdo->prepare("
                SELECT id, title
                FROM subjects
                WHERE user_id = ?
            ");
            $stmt->execute([$userId]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $subjectTitles[(int) $row['id']] = $row['title'];
            }
        } catch (PDOException $e) {
            $subjectTitles = [];
        }

        $missingLessons = [];

        foreach (array_keys($expectedSubjectIds) as $subjectId) {
            if (!isset($allocatedSubjectIds[$subjectId])) {
                $missingLessons[] = $subjectTitles[$subjectId] ?? ('Subject #' . $subjectId);
            }
        }

        /* Imbalance */
        $imbalances = [];
        $counts = [];

        foreach (array_keys($expectedSubjectIds) as $subjectId) {
            if (isset($subjectCounts[$subjectId]) && $subjectCounts[$subjectId] > 0) {
                $counts[$subjectId] = $subjectCounts[$subjectId];
            }
        }

        if (count($counts) > 1) {
            $avg = array_sum($counts) / count($counts);
            $lowThreshold = max(1, floor($avg / 2));
            $highThreshold = max(2, ceil($avg * 2));

            foreach ($counts as $subjectId => $count) {
                if ($count < $lowThreshold || $count > $highThreshold) {
                    $imbalances[] = ($subjectTitles[$subjectId] ?? ('Subject #' . $subjectId))
                        . " has {$count} lesson(s), average is " . number_format($avg, 1) . '.';
                }
            }
        }

        json_out([
            'ok' => true,
            'diagnostics' => [
                'teacher_collisions' => array_slice($teacherCollisions, 0, 20),
                'missing_lessons' => array_slice($missingLessons, 0, 20),
                'imbalances' => array_slice($imbalances, 0, 20),
                'empty_periods' => array_slice($emptyPeriods, 0, 30),
            ],
            'counts' => [
                'teacher_collisions' => count($teacherCollisions),
                'missing_lessons' => count($missingLessons),
                'imbalances' => count($imbalances),
                'empty_periods' => count($emptyPeriods),
            ],
        ]);
    }

    /* ---------------------------------------------------------------------
       WHOLE SCHOOL TIMETABLE
    --------------------------------------------------------------------- */
    if ($action === 'school') {
        $term = str_field($_GET, 'term', 'Term 1');
        $year = (int) ($_GET['academic_year'] ?? date('Y'));

        $timetables = [];

        try {
            $stmt = $pdo->prepare("
                SELECT t.id, t.class_id, t.stream_id, t.status,
                       c.name AS class_name, cs.name AS stream_name
                FROM timetables t
                LEFT JOIN classes c ON c.id = t.class_id AND c.user_id = t.user_id
                LEFT JOIN class_streams cs ON cs.id = t.stream_id AND cs.user_id = t.user_id
                WHERE t.user_id = ? AND t.term = ? AND t.academic_year = ?
                ORDER BY c.name ASC, cs.name ASC
            ");
            $stmt->execute([$userId, $term, $year]);
            $timetables = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $timetables = [];
        }

        if (empty($timetables)) {
            json_out(['ok' => true, 'timetables' => []]);
        }

        $timetableIds = array_map(fn($t) => (int) $t['id'], $timetables);
        $placeholders = implode(',', array_fill(0, count($timetableIds), '?'));

        $slots = [];
        $allocations = [];

        try {
            $stmt = $pdo->prepare("
                SELECT id, timetable_id, slot_order, label, start_time, end_time
                FROM timetable_slots
                WHERE timetable_id IN ($placeholders)
                ORDER BY slot_order ASC
            ");
            $stmt->execute($timetableIds);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $slots[(int) $row['timetable_id']][(int) $row['id']] = $row;
            }
        } catch (PDOException $e) {
            $slots = [];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT a.timetable_id, a.slot_id, a.day, a.subject_id, a.teacher_id,
                       s.title AS subject_title, s.short_code AS subject_code,
                       e.full_name AS teacher_name
                FROM timetable_allocations a
                LEFT JOIN subjects s ON s.id = a.subject_id AND s.user_id = a.user_id
                LEFT JOIN employees e ON e.id = a.teacher_id AND e.user_id = a.user_id
                WHERE a.timetable_id IN ($placeholders)
                ORDER BY a.id ASC
            ");
            $stmt->execute($timetableIds);
            $allocations = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $allocations = [];
        }

        $allocationMap = [];

        foreach ($allocations as $allocation) {
            $allocationMap[(int) $allocation['timetable_id']][] = $allocation;
        }

        foreach ($timetables as &$timetable) {
            $tid = (int) $timetable['id'];
            $timetable['slots'] = array_values($slots[$tid] ?? []);
            $timetable['allocations'] = $allocationMap[$tid] ?? [];
        }
        unset($timetable);

        json_out(['ok' => true, 'timetables' => $timetables]);
    }

    json_out(['ok' => false, 'error' => 'Unknown action.'], 400);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Loft - Timetable Builder & Allocator</title>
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

        .slot-time-input {
            width: 88px;
            border: 1px solid #d1d5db;
            border-radius: 0.25rem;
            padding: 0.25rem 0.35rem;
            font-size: 0.75rem;
            background: #f9fafb;
        }

        .slot-label-input {
            width: 130px;
            border: 1px solid #d1d5db;
            border-radius: 0.25rem;
            padding: 0.25rem 0.35rem;
            font-size: 0.75rem;
            background: #f9fafb;
        }

        .lesson-chip {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.35rem;
            border: 1px solid #99f6e4;
            background: #f0fdfa;
            color: #0f766e;
            border-radius: 0.5rem;
            padding: 0.3rem 0.4rem;
            font-size: 0.7rem;
            font-weight: 700;
        }

        .diagnostic-card {
            border-radius: 0.75rem;
            border: 1px solid #e5e7eb;
            background: white;
            padding: 0.9rem;
            box-shadow: 0 1px 2px rgba(0,0,0,0.04);
        }
    </style>
</head>
<body class="bg-gray-50 text-gray-800">
    <?php include "nav.php"; ?>

    <div id="toast-region"></div>

    <main class="pt-20 px-4 max-w-7xl mx-auto pb-16">
        <!-- Header -->
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4 mb-4 animate-fade-in-up">
            <div>
                <h2 class="font-bold text-5xl md:text-6xl text-gray-400">
                    <span class="text-primary opacity-100">Timetable</span> Builder
                </h2>
                <p class="text-sm text-gray-500 mt-1">Configure academic schedules, assign lessons, and detect timetable problems</p>
            </div>

            <div class="flex flex-wrap items-center gap-2 self-start xl:self-auto">
                <button onclick="window.print()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded-lg shadow-sm text-sm font-bold transition-colors flex items-center gap-1.5">
                    <i class="ri-printer-line text-base text-gray-500"></i> Print Grid
                </button>

                <button onclick="openWholeSchoolModal()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded-lg shadow-sm text-sm font-bold transition-colors flex items-center gap-1.5">
                    <i class="ri-school-line text-base text-gray-500"></i> Whole School Timetable
                </button>

                <button onclick="saveTimetable('DRAFT', this)" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded-lg shadow-sm text-sm font-bold transition-colors flex items-center gap-1.5">
                    <i class="ri-save-line text-base text-gray-500"></i> Save Draft
                </button>

                <button onclick="saveTimetable('PUBLISHED', this)" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded-lg shadow text-sm font-bold transition-colors flex items-center gap-1.5">
                    <i class="ri-send-plane-line text-lg"></i> Publish Timetable
                </button>
            </div>
        </div>

        <!-- Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
            <a href="schedule_dashboard.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Dashboard</a>
            <a href="class_timetables.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Class Timetables</a>
            <a href="exam_timetables.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Exam Schedules</a>
        </nav>

        <!-- Selection -->
        <div class="bg-white p-5 rounded-lg shadow-sm border border-gray-200 mb-6 animate-fade-in-up">
            <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-4 flex items-center gap-1.5">
                <i class="ri-focus-3-line text-primary"></i> Select Academic Level & Target Stream
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-5 gap-4">
                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Class</label>
                    <select id="builder-class" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary"></select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Stream</label>
                    <select id="builder-stream" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary"></select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Term</label>
                    <select id="builder-term" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary">
                        <option value="Term 1">Term 1</option>
                        <option value="Term 2">Term 2</option>
                        <option value="Term 3">Term 3</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Academic Year</label>
                    <select id="builder-year" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary"></select>
                </div>

                <div class="flex items-end">
                    <button onclick="loadBuilder()" class="w-full px-4 py-2 rounded-lg bg-primary text-white text-sm font-bold hover:bg-primary-dark transition-colors flex items-center justify-center gap-1.5">
                        <i class="ri-loader-4-line"></i> Apply & Load Builder
                    </button>
                </div>
            </div>

            <div class="mt-4 pt-4 border-t border-gray-100 flex flex-wrap items-center gap-2">
                <button onclick="addSlot()" class="px-3 py-2 rounded-lg border border-gray-300 bg-white hover:bg-gray-50 text-xs font-bold text-gray-700 transition-colors flex items-center gap-1">
                    <i class="ri-add-line"></i> Add Slot
                </button>

                <button onclick="copyTimesToEmptyTimetables()" class="px-3 py-2 rounded-lg border border-gray-300 bg-white hover:bg-gray-50 text-xs font-bold text-gray-700 transition-colors flex items-center gap-1">
                    <i class="ri-file-copy-2-line"></i> Copy Times to Empty Timetables
                </button>

                <button onclick="resetCanvas()" class="px-3 py-2 rounded-lg border border-red-200 bg-white hover:bg-red-50 text-xs font-bold text-red-600 transition-colors flex items-center gap-1">
                    <i class="ri-eraser-line"></i> Reset Schedule Canvas
                </button>

                <button id="add-sunday-btn" onclick="addSunday()" class="px-3 py-2 rounded-lg border border-gray-300 bg-white hover:bg-gray-50 text-xs font-bold text-gray-700 transition-colors flex items-center gap-1">
                    <i class="ri-sun-line"></i> Add Sunday
                </button>

                <span id="timetable-status-badge" class="ml-auto text-xs font-bold px-3 py-1.5 rounded-full bg-gray-100 text-gray-500 border border-gray-200">No timetable loaded</span>
            </div>
        </div>

        <!-- Diagnostics -->
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 mb-6 animate-fade-in-up">
            <div class="diagnostic-card">
                <div class="flex items-center justify-between mb-2">
                    <div class="text-xs font-black uppercase text-gray-500">Teacher Collisions</div>
                    <span id="diag-collision-count" class="text-xs font-black px-2 py-1 rounded-full bg-red-50 text-red-600 border border-red-200">0</span>
                </div>
                <div id="diag-collision-list" class="text-xs text-gray-600 space-y-1">No teacher collisions detected.</div>
            </div>

            <div class="diagnostic-card">
                <div class="flex items-center justify-between mb-2">
                    <div class="text-xs font-black uppercase text-gray-500">Missing Lessons</div>
                    <span id="diag-missing-count" class="text-xs font-black px-2 py-1 rounded-full bg-amber-50 text-amber-700 border border-amber-200">0</span>
                </div>
                <div id="diag-missing-list" class="text-xs text-gray-600 space-y-1">No missing lessons detected.</div>
            </div>

            <div class="diagnostic-card">
                <div class="flex items-center justify-between mb-2">
                    <div class="text-xs font-black uppercase text-gray-500">Subject Imbalances</div>
                    <span id="diag-imbalance-count" class="text-xs font-black px-2 py-1 rounded-full bg-blue-50 text-blue-700 border border-blue-200">0</span>
                </div>
                <div id="diag-imbalance-list" class="text-xs text-gray-600 space-y-1">No subject imbalances detected.</div>
            </div>

            <div class="diagnostic-card">
                <div class="flex items-center justify-between mb-2">
                    <div class="text-xs font-black uppercase text-gray-500">Empty Periods</div>
                    <span id="diag-empty-count" class="text-xs font-black px-2 py-1 rounded-full bg-gray-100 text-gray-600 border border-gray-200">0</span>
                </div>
                <div id="diag-empty-list" class="text-xs text-gray-600 space-y-1">No empty periods detected.</div>
            </div>
        </div>

        <!-- Timetable Grid -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden animate-fade-in-up">
            <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2 text-xs">
                <span class="font-bold text-gray-700 uppercase tracking-wide" id="builder-title">Schedule Canvas</span>
                <span class="text-gray-500">Multiple lessons per period are allowed</span>
            </div>

            <div class="overflow-x-auto">
                <div id="timetable-grid" class="p-4 min-w-[1100px]">
                    <div class="py-12 text-center text-gray-400 text-sm">Select a class and load the builder.</div>
                </div>
            </div>
        </div>
    </main>

    <!-- Allocation Modal -->
    <div id="allocation-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-book-open-line"></i> Configure Lesson
                </h3>
                <button type="button" onclick="closeModal('allocation-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <div class="p-6 space-y-4">
                <div id="allocation-context" class="text-sm font-bold text-gray-700 bg-gray-50 border border-gray-200 rounded-lg p-3"></div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Subject *</label>
                    <select id="allocation-subject" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary"></select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Assigned Teacher</label>
                    <select id="allocation-teacher" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary"></select>
                </div>

                <div class="flex justify-between gap-2 pt-3 border-t border-gray-100">
                    <button type="button" onclick="clearCurrentSlotDay()" class="px-4 py-2 rounded-lg border border-red-200 text-red-600 text-sm font-bold hover:bg-red-50 transition-colors">
                        Clear Slot
                    </button>

                    <div class="flex gap-2">
                        <button type="button" onclick="closeModal('allocation-modal')" class="px-4 py-2 rounded-lg border text-gray-600 text-sm font-bold hover:bg-gray-50 transition-colors">
                            Cancel
                        </button>

                        <button type="button" onclick="applyAllocation()" class="px-5 py-2 rounded-lg bg-primary text-white text-sm font-bold hover:bg-primary-dark transition-colors">
                            Apply Allocation
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Whole School Modal -->
    <div id="whole-school-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-6xl max-h-[92vh] flex flex-col overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white shrink-0">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-school-line"></i> Whole School Timetable
                </h3>
                <button type="button" onclick="closeModal('whole-school-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-2xl"></i>
                </button>
            </div>

            <div class="p-6 overflow-auto bg-gray-50" id="whole-school-content">
                <div class="py-12 text-center text-gray-400 text-sm">Loading whole school timetable&hellip;</div>
            </div>
        </div>
    </div>

    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;

        let meta = {
            profile: {},
            classes: [],
            streams: [],
            subjects: [],
            teachers: []
        };

        let currentTimetableId = 0;
        let currentStatus = 'DRAFT';

        let slots = [];
        let allocations = [];
        let slotCounter = 0;
        let allocationCounter = 0;
        let sundayVisible = false;

        let allocationTarget = {
            slotTempId: null,
            day: null
        };

        const DAYS = ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY', 'SUNDAY'];

        const DAY_LABELS = {
            MONDAY: 'Monday',
            TUESDAY: 'Tuesday',
            WEDNESDAY: 'Wednesday',
            THURSDAY: 'Thursday',
            FRIDAY: 'Friday',
            SATURDAY: 'Saturday',
            SUNDAY: 'Sunday'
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

        function teacherById(id) {
            return meta.teachers.find(t => Number(t.id) === Number(id)) || null;
        }

        function classById(id) {
            return meta.classes.find(c => Number(c.id) === Number(id)) || null;
        }

        /* ---------------------------------------------------------------
           Meta loading
        --------------------------------------------------------------- */

        async function loadMeta() {
            const data = await api('meta');

            if (!data.ok) {
                toast(data.error || 'Could not load timetable setup.', true);
                return;
            }

            meta = data;

            populateBuilderSelects();
            populateAllocationSelects();
        }

        function populateBuilderSelects() {
            const classSelect = document.getElementById('builder-class');
            const currentClass = classSelect.value;

            classSelect.innerHTML = '<option value="">Select Class...</option>' +
                meta.classes.map(c => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');

            if (currentClass) classSelect.value = currentClass;

            populateBuilderStreamSelect();

            const termSelect = document.getElementById('builder-term');
            termSelect.value = meta.profile.active_term || 'Term 1';

            const yearSelect = document.getElementById('builder-year');
            const currentYear = Number(meta.profile.academic_year || new Date().getFullYear());
            let yearHtml = '';

            for (let y = currentYear - 2; y <= currentYear + 5; y++) {
                yearHtml += `<option value="${y}">${y} Academic Year</option>`;
            }

            yearSelect.innerHTML = yearHtml;
            yearSelect.value = String(currentYear);
        }

        function populateBuilderStreamSelect() {
            const classId = Number(document.getElementById('builder-class').value || 0);
            const streamSelect = document.getElementById('builder-stream');
            const selectedClass = classById(classId);

            if (!selectedClass || Number(selectedClass.no_stream) === 1) {
                streamSelect.innerHTML = '<option value="0">No Stream</option>';
                streamSelect.disabled = true;
                streamSelect.value = '0';
                return;
            }

            const classStreams = meta.streams.filter(s => Number(s.class_id) === classId);

            if (!classStreams.length) {
                streamSelect.innerHTML = '<option value="0">No Stream</option>';
                streamSelect.disabled = true;
                streamSelect.value = '0';
                return;
            }

            streamSelect.disabled = false;
            streamSelect.innerHTML = '<option value="0">Select Stream...</option>' +
                classStreams.map(s => `<option value="${s.id}">${escapeHtml(s.name)}</option>`).join('');
        }

        function populateAllocationSelects() {
            const subjectSelect = document.getElementById('allocation-subject');
            subjectSelect.innerHTML = '<option value="">Select Subject...</option>' +
                meta.subjects.map(s => `<option value="${s.id}">${escapeHtml(s.title)} (${escapeHtml(s.short_code || '')})</option>`).join('');

            const teacherSelect = document.getElementById('allocation-teacher');
            teacherSelect.innerHTML = '<option value="">No teacher assigned</option>' +
                meta.teachers.map(t => `<option value="${t.id}">${escapeHtml(t.full_name)}</option>`).join('');
        }

        /* ---------------------------------------------------------------
           Builder loading
        --------------------------------------------------------------- */

        async function loadBuilder() {
            const classId = Number(document.getElementById('builder-class').value || 0);
            const streamId = Number(document.getElementById('builder-stream').value || 0);
            const term = document.getElementById('builder-term').value;
            const year = Number(document.getElementById('builder-year').value || new Date().getFullYear());

            if (!classId) {
                toast('Please select a class first.', true);
                return;
            }

            const query = `&class_id=${classId}&stream_id=${streamId}&term=${encodeURIComponent(term)}&academic_year=${year}`;
            const data = await api('load', { query });

            if (!data.ok) {
                toast(data.error || 'Could not load timetable.', true);
                return;
            }

            currentTimetableId = Number(data.timetable_id || 0);
            currentStatus = data.status || 'DRAFT';

            slots = (data.slots || []).map(slot => ({
                temp_id: String(slot.id),
                label: slot.label || '',
                start_time: String(slot.start_time || '').slice(0, 5),
                end_time: String(slot.end_time || '').slice(0, 5)
            }));

            allocations = (data.allocations || []).map(allocation => ({
                uid: 'a' + (++allocationCounter),
                slot_temp_id: String(allocation.slot_id),
                day: allocation.day,
                subject_id: Number(allocation.subject_id),
                teacher_id: Number(allocation.teacher_id || 0)
            }));

            if (!slots.length) {
                addDefaultSlots();
            }

            sundayVisible = allocations.some(a => a.day === 'SUNDAY');

            updateStatusBadge();
            updateBuilderTitle();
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

        function updateBuilderTitle() {
            const classId = Number(document.getElementById('builder-class').value || 0);
            const streamId = Number(document.getElementById('builder-stream').value || 0);

            const selectedClass = classById(classId);
            const selectedStream = meta.streams.find(s => Number(s.id) === streamId);

            let label = 'Schedule Canvas';

            if (selectedClass) {
                label = selectedClass.name + (selectedStream ? ' — ' + selectedStream.name : '');
            }

            document.getElementById('builder-title').textContent = label;
        }

        /* ---------------------------------------------------------------
           Slots / allocations
        --------------------------------------------------------------- */

        function addDefaultSlots() {
            const defaults = [
                ['Period 1', '07:50', '08:30'],
                ['Period 2', '08:30', '09:10'],
                ['Period 3', '09:10', '09:50'],
                ['Period 4', '09:50', '10:30'],
                ['Period 5', '10:50', '11:30'],
                ['Period 6', '11:30', '12:10'],
                ['Period 7', '13:00', '13:40'],
                ['Period 8', '13:40', '14:20']
            ];

            slots = [];

            defaults.forEach(item => {
                slots.push({
                    temp_id: 'tmp_' + (++slotCounter),
                    label: item[0],
                    start_time: item[1],
                    end_time: item[2]
                });
            });
        }

        function addSlot() {
            const last = slots[slots.length - 1];

            let start = '08:00';
            let end = '08:40';

            if (last && last.end_time) {
                start = last.end_time;
                end = addMinutes(start, 40);
            }

            slots.push({
                temp_id: 'tmp_' + (++slotCounter),
                label: 'Period ' + (slots.length + 1),
                start_time: start,
                end_time: end
            });

            renderGrid();
        }

        function addMinutes(time, minutes) {
            const parts = time.split(':');
            let total = Number(parts[0]) * 60 + Number(parts[1]) + minutes;
            total = total % (24 * 60);

            const h = String(Math.floor(total / 60)).padStart(2, '0');
            const m = String(total % 60).padStart(2, '0');

            return `${h}:${m}`;
        }

        function deleteSlot(tempId) {
            if (!confirm('Delete this slot and all lessons inside it?')) return;

            slots = slots.filter(s => s.temp_id !== tempId);
            allocations = allocations.filter(a => a.slot_temp_id !== tempId);

            renderGrid();
        }

        function updateSlot(tempId, field, value) {
            const slot = slots.find(s => s.temp_id === tempId);
            if (!slot) return;

            slot[field] = value;
        }

        function addSunday() {
            sundayVisible = true;
            document.getElementById('add-sunday-btn').classList.add('hidden');
            renderGrid();
        }

        function resetCanvas() {
            if (!confirm('Clear all lessons from the canvas? Time slots will remain.')) return;

            allocations = [];
            renderGrid();
        }

        function visibleDays() {
            const days = ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY'];

            if (sundayVisible) {
                days.push('SUNDAY');
            }

            return days;
        }

        function renderGrid() {
            const container = document.getElementById('timetable-grid');
            const days = visibleDays();

            if (!slots.length) {
                container.innerHTML = '<div class="py-12 text-center text-gray-400 text-sm">No slots available. Click “Add Slot” to begin.</div>';
                return;
            }

            let html = `
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-100 text-xs uppercase text-gray-600">
                            <th class="border border-gray-200 p-2 w-56 align-top">Time / Slot</th>
                            ${days.map(day => `<th class="border border-gray-200 p-2 min-w-40 align-top">${DAY_LABELS[day]}</th>`).join('')}
                        </tr>
                    </thead>
                    <tbody>
            `;

            slots.forEach(slot => {
                html += `<tr>`;

                html += `
                    <td class="border border-gray-200 p-2 align-top bg-gray-50">
                        <div class="space-y-1">
                            <input
                                type="text"
                                class="slot-label-input"
                                value="${escapeHtml(slot.label)}"
                                onchange="updateSlot('${slot.temp_id}', 'label', this.value)"
                                placeholder="Slot label"
                            >

                            <div class="flex items-center gap-1">
                                <input
                                    type="time"
                                    class="slot-time-input"
                                    value="${escapeHtml(slot.start_time)}"
                                    onchange="updateSlot('${slot.temp_id}', 'start_time', this.value)"
                                >
                                <span class="text-xs text-gray-400">to</span>
                                <input
                                    type="time"
                                    class="slot-time-input"
                                    value="${escapeHtml(slot.end_time)}"
                                    onchange="updateSlot('${slot.temp_id}', 'end_time', this.value)"
                                >
                            </div>

                            <button onclick="deleteSlot('${slot.temp_id}')" class="text-[10px] font-bold text-red-500 hover:underline">
                                Delete Slot
                            </button>
                        </div>
                    </td>
                `;

                days.forEach(day => {
                    html += `
                        <td class="border border-gray-200 p-2 align-top">
                            <div class="space-y-1">
                                ${renderCellAllocations(slot.temp_id, day)}
                                <button onclick="openAllocationModal('${slot.temp_id}', '${day}')" class="w-full text-[10px] font-bold text-primary border border-dashed border-teal-300 rounded py-1 hover:bg-teal-50 transition-colors">
                                    + Add Lesson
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

        function renderCellAllocations(slotTempId, day) {
            const items = allocations.filter(a => a.slot_temp_id === slotTempId && a.day === day);

            if (!items.length) return '';

            return items.map(item => {
                const subject = subjectById(item.subject_id);
                const teacher = item.teacher_id ? teacherById(item.teacher_id) : null;

                const subjectLabel = subject ? (subject.short_code || subject.title) : 'Subject';
                const teacherLabel = teacher ? teacher.full_name.split(' ').map(x => x[0]).join('').slice(0, 2).toUpperCase() : '';

                return `
                    <div class="lesson-chip">
                        <span>${escapeHtml(subjectLabel)}${teacherLabel ? ' • ' + escapeHtml(teacherLabel) : ''}</span>
                        <button onclick="deleteAllocation('${item.uid}')" class="text-red-500 font-black">&times;</button>
                    </div>
                `;
            }).join('');
        }

        function deleteAllocation(uid) {
            allocations = allocations.filter(a => a.uid !== uid);
            renderGrid();
        }

        /* ---------------------------------------------------------------
           Allocation modal
        --------------------------------------------------------------- */

        function openAllocationModal(slotTempId, day) {
            allocationTarget = { slotTempId, day };

            const slot = slots.find(s => s.temp_id === slotTempId);
            const slotLabel = slot ? `${slot.label || 'Slot'} (${slot.start_time} - ${slot.end_time})` : 'Slot';

            document.getElementById('allocation-context').textContent = `${DAY_LABELS[day]} • ${slotLabel}`;
            document.getElementById('allocation-subject').value = '';
            document.getElementById('allocation-teacher').value = '';

            openModal('allocation-modal');
        }

        function applyAllocation() {
            const subjectId = Number(document.getElementById('allocation-subject').value || 0);
            const teacherId = Number(document.getElementById('allocation-teacher').value || 0);

            if (!subjectId) {
                toast('Please select a subject.', true);
                return;
            }

            allocations.push({
                uid: 'a' + (++allocationCounter),
                slot_temp_id: allocationTarget.slotTempId,
                day: allocationTarget.day,
                subject_id: subjectId,
                teacher_id: teacherId
            });

            closeModal('allocation-modal');
            renderGrid();
        }

        function clearCurrentSlotDay() {
            allocations = allocations.filter(a => !(
                a.slot_temp_id === allocationTarget.slotTempId && a.day === allocationTarget.day
            ));

            closeModal('allocation-modal');
            renderGrid();
        }

        /* ---------------------------------------------------------------
           Save / copy / diagnostics
        --------------------------------------------------------------- */

        function collectPayload(status) {
            return {
                timetable_id: currentTimetableId,
                class_id: Number(document.getElementById('builder-class').value || 0),
                stream_id: Number(document.getElementById('builder-stream').value || 0),
                term: document.getElementById('builder-term').value,
                academic_year: Number(document.getElementById('builder-year').value || new Date().getFullYear()),
                status: status,
                slots: slots.map((slot, index) => ({
                    temp_id: slot.temp_id,
                    slot_order: index + 1,
                    label: slot.label,
                    start_time: slot.start_time,
                    end_time: slot.end_time
                })),
                allocations: allocations.map(a => ({
                    slot_temp_id: a.slot_temp_id,
                    day: a.day,
                    subject_id: a.subject_id,
                    teacher_id: a.teacher_id || 0
                }))
            };
        }

        async function saveTimetable(status, btn) {
            const classId = Number(document.getElementById('builder-class').value || 0);

            if (!classId) {
                toast('Please select a class before saving.', true);
                return;
            }

            const invalidSlots = slots.filter(s => !s.start_time || !s.end_time);

            if (invalidSlots.length) {
                toast('All slots must have start and end times.', true);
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
                toast(data.error || 'Could not save timetable.', true);
                return;
            }

            toast(data.message || 'Timetable saved.');
            await loadBuilder();
        }

        async function copyTimesToEmptyTimetables() {
            if (!currentTimetableId) {
                toast('Save the current timetable first before copying times.', true);
                return;
            }

            const fd = new FormData();
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('timetable_id', currentTimetableId);

            const data = await api('copy_times', { body: fd });

            if (!data.ok) {
                toast(data.error || 'Could not copy times.', true);
                return;
            }

            toast(data.message || 'Times copied.');
        }

        async function loadDiagnostics() {
            if (!currentTimetableId) return;

            const data = await api('diagnostics', { query: `&timetable_id=${currentTimetableId}` });

            if (!data.ok) {
                clearDiagnostics();
                return;
            }

            renderDiagnostics(data.diagnostics, data.counts);
        }

        function clearDiagnostics() {
            document.getElementById('diag-collision-count').textContent = '0';
            document.getElementById('diag-missing-count').textContent = '0';
            document.getElementById('diag-imbalance-count').textContent = '0';
            document.getElementById('diag-empty-count').textContent = '0';

            document.getElementById('diag-collision-list').innerHTML = 'No teacher collisions detected.';
            document.getElementById('diag-missing-list').innerHTML = 'No missing lessons detected.';
            document.getElementById('diag-imbalance-list').innerHTML = 'No subject imbalances detected.';
            document.getElementById('diag-empty-list').innerHTML = 'No empty periods detected.';
        }

        function renderDiagnostics(diagnostics, counts) {
            document.getElementById('diag-collision-count').textContent = counts.teacher_collisions || 0;
            document.getElementById('diag-missing-count').textContent = counts.missing_lessons || 0;
            document.getElementById('diag-imbalance-count').textContent = counts.imbalances || 0;
            document.getElementById('diag-empty-count').textContent = counts.empty_periods || 0;

            const collisionList = document.getElementById('diag-collision-list');
            const missingList = document.getElementById('diag-missing-list');
            const imbalanceList = document.getElementById('diag-imbalance-list');
            const emptyList = document.getElementById('diag-empty-list');

            collisionList.innerHTML = diagnostics.teacher_collisions.length
                ? diagnostics.teacher_collisions.slice(0, 5).map(item => `
                    <div class="border-b border-gray-100 pb-1">
                        <strong>${escapeHtml(item.teacher_name)}</strong> is double-booked on ${escapeHtml(DAY_LABELS[item.day] || item.day)}
                        at ${escapeHtml(item.start_time)} between ${escapeHtml(item.first_class)} and ${escapeHtml(item.second_class)}.
                    </div>
                `).join('')
                : 'No teacher collisions detected.';

            missingList.innerHTML = diagnostics.missing_lessons.length
                ? diagnostics.missing_lessons.slice(0, 5).map(item => `<div>• ${escapeHtml(item)}</div>`).join('')
                : 'No missing lessons detected.';

            imbalanceList.innerHTML = diagnostics.imbalances.length
                ? diagnostics.imbalances.slice(0, 5).map(item => `<div>• ${escapeHtml(item)}</div>`).join('')
                : 'No subject imbalances detected.';

            emptyList.innerHTML = diagnostics.empty_periods.length
                ? diagnostics.empty_periods.slice(0, 5).map(item => `
                    <div>• ${escapeHtml(DAY_LABELS[item.day] || item.day)} ${escapeHtml(item.start_time)}-${escapeHtml(item.end_time)}</div>
                `).join('')
                : 'No empty periods detected.';
        }

        /* ---------------------------------------------------------------
           Whole school modal
        --------------------------------------------------------------- */

        async function openWholeSchoolModal() {
            openModal('whole-school-modal');

            const term = document.getElementById('builder-term').value;
            const year = Number(document.getElementById('builder-year').value || new Date().getFullYear());

            const content = document.getElementById('whole-school-content');
            content.innerHTML = '<div class="py-12 text-center text-gray-400 text-sm">Loading whole school timetable&hellip;</div>';

            const data = await api('school', { query: `&term=${encodeURIComponent(term)}&academic_year=${year}` });

            if (!data.ok) {
                content.innerHTML = `<div class="py-12 text-center text-red-500 text-sm">${escapeHtml(data.error || 'Could not load whole school timetable.')}</div>`;
                return;
            }

            renderWholeSchool(data.timetables || []);
        }

        function renderWholeSchool(timetables) {
            const content = document.getElementById('whole-school-content');

            if (!timetables.length) {
                content.innerHTML = '<div class="py-12 text-center text-gray-400 text-sm">No timetables found for this term and year.</div>';
                return;
            }

            content.innerHTML = timetables.map(timetable => {
                const slotMap = {};

                (timetable.slots || []).forEach(slot => {
                    slotMap[slot.id] = slot;
                });

                const rows = (timetable.allocations || []).map(allocation => {
                    const slot = slotMap[allocation.slot_id] || null;

                    return {
                        day: allocation.day,
                        slot_order: slot ? Number(slot.slot_order) : 999,
                        time: slot ? `${String(slot.start_time).slice(0, 5)} - ${String(slot.end_time).slice(0, 5)}` : '',
                        subject: allocation.subject_title || 'Subject',
                        subject_code: allocation.subject_code || '',
                        teacher: allocation.teacher_name || 'No teacher'
                    };
                }).sort((a, b) => {
                    if (DAYS.indexOf(a.day) !== DAYS.indexOf(b.day)) {
                        return DAYS.indexOf(a.day) - DAYS.indexOf(b.day);
                    }

                    return a.slot_order - b.slot_order;
                });

                return `
                    <div class="bg-white border border-gray-200 rounded-xl p-4 mb-4 shadow-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                            <div class="font-black text-gray-800">
                                ${escapeHtml(timetable.class_name || 'Class')}${timetable.stream_name ? ' — ' + escapeHtml(timetable.stream_name) : ''}
                            </div>

                            <span class="text-[10px] font-bold px-2 py-1 rounded-full ${timetable.status === 'PUBLISHED' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200'}">
                                ${escapeHtml(timetable.status)}
                            </span>
                        </div>

                        ${
                            rows.length
                                ? `
                                    <div class="overflow-x-auto">
                                        <table class="w-full text-left border-collapse text-xs">
                                            <thead>
                                                <tr class="bg-gray-50 text-gray-500 uppercase">
                                                    <th class="border border-gray-200 p-2">Day</th>
                                                    <th class="border border-gray-200 p-2">Time</th>
                                                    <th class="border border-gray-200 p-2">Subject</th>
                                                    <th class="border border-gray-200 p-2">Teacher</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                ${rows.map(row => `
                                                    <tr>
                                                        <td class="border border-gray-200 p-2">${escapeHtml(DAY_LABELS[row.day] || row.day)}</td>
                                                        <td class="border border-gray-200 p-2 font-mono">${escapeHtml(row.time)}</td>
                                                        <td class="border border-gray-200 p-2 font-bold">${escapeHtml(row.subject)} ${row.subject_code ? '(' + escapeHtml(row.subject_code) + ')' : ''}</td>
                                                        <td class="border border-gray-200 p-2">${escapeHtml(row.teacher)}</td>
                                                    </tr>
                                                `).join('')}
                                            </tbody>
                                        </table>
                                    </div>
                                `
                                : '<div class="text-sm text-gray-400">No lessons allocated yet.</div>'
                        }
                    </div>
                `;
            }).join('');
        }

        /* ---------------------------------------------------------------
           Events / init
        --------------------------------------------------------------- */

        document.getElementById('builder-class').addEventListener('change', populateBuilderStreamSelect);

        document.addEventListener('DOMContentLoaded', loadMeta);
    </script>
</body>
</html>