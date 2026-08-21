<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    die('Database connection not available. ');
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

function ensure_promotion_tables(PDO $pdo): void
{
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS promotion_logs (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                run_id CHAR(32) NOT NULL,
                student_id INT UNSIGNED NOT NULL,
                from_class_id INT UNSIGNED NULL,
                from_stream_id INT UNSIGNED NULL,
                to_class_id INT UNSIGNED NULL,
                to_stream_id INT UNSIGNED NULL,
                result VARCHAR(30) NOT NULL DEFAULT 'PROMOTED',
                metric VARCHAR(30) NULL,
                metric_value DECIMAL(9,2) NULL,
                condition_applied TINYINT(1) NOT NULL DEFAULT 0,
                condition_text VARCHAR(255) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_promotion_logs_user (user_id),
                KEY idx_promotion_logs_run (run_id),
                KEY idx_promotion_logs_student (student_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (PDOException $e) {
        // Ignore if table exists or DDL restricted.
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

function get_class_func(PDO $pdo, int $userId, int $classId): ?array
{
    try {
        $stmt = $pdo->prepare("
            SELECT id, name, no_stream, academic_level
            FROM classes
            WHERE id = ? AND user_id = ?
            LIMIT 1
        ");
        $stmt->execute([$classId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    } catch (PDOException $e) {
        return null;
    }
}

function get_stream(PDO $pdo, int $userId, int $streamId): ?array
{
    try {
        $stmt = $pdo->prepare("
            SELECT id, class_id, name
            FROM class_streams
            WHERE id = ? AND user_id = ?
            LIMIT 1
        ");
        $stmt->execute([$streamId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    } catch (PDOException $e) {
        return null;
    }
}

function get_exam_basis_sets(PDO $pdo, int $userId, string $basis, array $profile): array
{
    try {
        if ($basis === '' || $basis === 'CUMULATIVE') {
            $stmt = $pdo->prepare("
                SELECT id, title, short_code, report_weight
                FROM exam_sets
                WHERE user_id = ?
                  AND include_report = 1
                  AND academic_year = ?
                  AND term = ?
                ORDER BY id ASC
            ");
            $stmt->execute([
                $userId,
                (int) $profile['academic_year'],
                $profile['active_term'],
            ]);

            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($rows)) {
                return $rows;
            }

            $stmt = $pdo->prepare("
                SELECT id, title, short_code, report_weight
                FROM exam_sets
                WHERE user_id = ?
                  AND academic_year = ?
                  AND term = ?
                ORDER BY id ASC
            ");
            $stmt->execute([
                $userId,
                (int) $profile['academic_year'],
                $profile['active_term'],
            ]);

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $stmt = $pdo->prepare("
            SELECT id, title, short_code, report_weight
            FROM exam_sets
            WHERE id = ? AND user_id = ?
            LIMIT 1
        ");
        $stmt->execute([(int) $basis, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? [$row] : [];
    } catch (PDOException $e) {
        return [];
    }
}

function get_grading(PDO $pdo, int $userId, string $level): array
{
    $scheme = [
        'base_marks' => 100,
        'bands' => [],
    ];

    try {
        $stmt = $pdo->prepare("
            SELECT base_marks
            FROM grading_schemes
            WHERE user_id = ? AND academic_level = ?
            LIMIT 1
        ");
        $stmt->execute([$userId, $level]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $scheme['base_marks'] = (int) $row['base_marks'];
        }
    } catch (PDOException $e) {
        // Default.
    }

    try {
        $stmt = $pdo->prepare("
            SELECT grade_label, min_score, max_score, point_worth
            FROM grade_bands
            WHERE user_id = ? AND academic_level = ?
            ORDER BY min_score DESC
        ");
        $stmt->execute([$userId, $level]);
        $scheme['bands'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $scheme['bands'] = [];
    }

    return $scheme;
}

function grade_from_percent(array $grading, float $percent): array
{
    $percent = max(0.0, min(100.0, $percent));
    $base = (float) ($grading['base_marks'] ?: 100);
    $scaled = ($percent / 100) * $base;

    foreach ($grading['bands'] as $band) {
        $min = (float) $band['min_score'];
        $max = (float) $band['max_score'];

        if ($scaled >= $min && $scaled <= $max) {
            return [
                'grade' => $band['grade_label'],
                'point_worth' => $band['point_worth'] !== null ? (float) $band['point_worth'] : null,
            ];
        }
    }

    return [
        'grade' => null,
        'point_worth' => null,
    ];
}

function compute_student_metrics(PDO $pdo, int $userId, array $studentIds, array $examSets, string $level): array
{
    if (empty($studentIds) || empty($examSets)) {
        return [];
    }

    $examIds = array_map(fn($e) => (int) $e['id'], $examSets);
    $examWeights = [];

    foreach ($examSets as $exam) {
        $examWeights[(int) $exam['id']] = (float) ($exam['report_weight'] ?? 0);
    }

    $studentPlaceholders = implode(',', array_fill(0, count($studentIds), '?'));
    $examPlaceholders = implode(',', array_fill(0, count($examIds), '?'));

    try {
        $stmt = $pdo->prepare("
            SELECT student_id, exam_set_id, subject_id, component, raw_score, max_score
            FROM marks
            WHERE user_id = ?
              AND raw_score IS NOT NULL
              AND student_id IN ($studentPlaceholders)
              AND exam_set_id IN ($examPlaceholders)
        ");

        $params = array_merge([$userId], $studentIds, $examIds);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }

    $groups = [];

    foreach ($rows as $row) {
        $sid = (int) $row['student_id'];
        $eid = (int) $row['exam_set_id'];
        $subId = (int) $row['subject_id'];
        $component = (string) $row['component'];

        $groups[$sid][$eid][$subId][$component][] = [
            'raw' => (float) $row['raw_score'],
            'max' => (float) $row['max_score'],
        ];
    }

    $grading = get_grading($pdo, $userId, $level);
    $subjectCompulsoriness = [];

try {
    $stmt = $pdo->prepare("
        SELECT id, compulsoriness
        FROM subjects
        WHERE user_id = ?
    ");
    $stmt->execute([$userId]);

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $subjectCompulsoriness[(int) $row['id']] = strtoupper((string) $row['compulsoriness']);
    }
} catch (PDOException $e) {
    $subjectCompulsoriness = [];
}
    $result = [];

    foreach ($studentIds as $studentId) {
        $subjectData = [];

        if (isset($groups[$studentId])) {
            foreach ($groups[$studentId] as $examId => $subjects) {
                $weight = $examWeights[$examId] ?? 0.0;

                foreach ($subjects as $subjectId => $components) {
                    $selectedRows = [];

                    if (isset($components['COMBINED'])) {
                        $selectedRows = $components['COMBINED'];
                    } else {
                        foreach ($components as $componentRows) {
                            $selectedRows = array_merge($selectedRows, $componentRows);
                        }
                    }

                    $raw = 0.0;
                    $max = 0.0;

                    foreach ($selectedRows as $markRow) {
                        $raw += $markRow['raw'];
                        $max += $markRow['max'];
                    }

                    if ($max <= 0) {
                        continue;
                    }

                    $percent = min(100.0, ($raw / $max) * 100);

                    if (!isset($subjectData[$subjectId])) {
                        $subjectData[$subjectId] = [
                            'weighted' => 0.0,
                            'weight' => 0.0,
                            'percents' => [],
                        ];
                    }

                    $subjectData[$subjectId]['weighted'] += $percent * $weight;
                    $subjectData[$subjectId]['weight'] += $weight;
                    $subjectData[$subjectId]['percents'][] = $percent;
                }
            }
        }

        $finals = [];
        $pointsSum = 0.0;
        $hasPoints = false;

        foreach ($subjectData as $subjectId => $data) {
            $finalPercent = null;

            if ($data['weight'] > 0) {
                $finalPercent = $data['weighted'] / $data['weight'];
            } elseif (!empty($data['percents'])) {
                $finalPercent = array_sum($data['percents']) / count($data['percents']);
            }

            if ($finalPercent === null) {
                continue;
            }

            $finals[] = $finalPercent;

            $gradeInfo = grade_from_percent($grading, $finalPercent);

$rowPoints = null;

if ($level === 'ALEVEL') {
    $isSubsidiary = ($subjectCompulsoriness[$subjectId] ?? '') === 'SUBSIDIARY';

    if ($isSubsidiary) { 
        $rowPoints = $finalPercent >= 50 ? 1.0 : 0.0;
    } else {
         
        $rowPoints = $gradeInfo['point_worth'] !== null ? (float) $gradeInfo['point_worth'] : 0.0;
    }
} elseif ($level === 'PRIMARY') { 
    $rowPoints = $gradeInfo['point_worth'] !== null ? (float) $gradeInfo['point_worth'] : 0.0;
}

if ($rowPoints !== null) {
    $pointsSum += $rowPoints;
    $hasPoints = true;
}
        }

        $average = !empty($finals)
            ? array_sum($finals) / count($finals)
            : null;

        $result[$studentId] = [
            'average_percent' => $average !== null ? round($average, 2) : null,
            'points' => $hasPoints ? round($pointsSum, 2) : null,
        ];
    }

    return $result;
}

function metric_label(string $metric): string
{
    return $metric === 'POINTS' ? 'Total Points' : 'Average Percentage';
}

function condition_text(array $settings): string
{
    if (empty($settings['apply_condition'])) {
        return 'Unconditional promotion';
    }

    $metric = metric_label((string) ($settings['metric'] ?? 'AVERAGE_PERCENT'));
    $operator = (string) ($settings['operator'] ?? '>');
    $threshold = (float) ($settings['threshold'] ?? 0);

    return $metric . ' ' . $operator . ' ' . rtrim(rtrim(number_format($threshold, 2, '.', ''), '0'), '.');
}

function compare_metric(?float $value, string $operator, float $threshold): bool
{
    if ($value === null) {
        return false;
    }

    switch ($operator) {
        case '>':
            return $value > $threshold;
        case '>=':
            return $value >= $threshold;
        case '=':
            return abs($value - $threshold) < 0.0001;
        case '<=':
            return $value <= $threshold;
        case '<':
            return $value < $threshold;
        default:
            return false;
    }
}

/* =========================================================================
   BOOTSTRAP
========================================================================= */

ensure_promotion_tables($pdo);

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
        $examSets = [];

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

        json_out([
            'ok' => true,
            'profile' => $profile,
            'classes' => $classes,
            'streams' => $streams,
            'exam_sets' => $examSets,
        ]);
    }

    /* ---------------------------------------------------------------------
       PREVIEW PROMOTION CANDIDATES
    --------------------------------------------------------------------- */
    if ($action === 'preview') {
        $sourceClassId = (int) ($_GET['source_class_id'] ?? 0);
        $sourceStreamId = (int) ($_GET['source_stream_id'] ?? 0);
        $basis = strtoupper(str_field($_GET, 'basis', 'CUMULATIVE'));
        $applyCondition = filter_var($_GET['apply_condition'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $metric = strtoupper(str_field($_GET, 'metric', 'AVERAGE_PERCENT'));
        $operator = str_field($_GET, 'operator', '>');
        $threshold = filter_var($_GET['threshold'] ?? 0, FILTER_VALIDATE_FLOAT);

        if ($threshold === false) {
            $threshold = 0.0;
        }

        if (!in_array($operator, ['>', '>=', '=', '<=', '<'], true)) {
            $operator = '>';
        }

        if (!in_array($metric, ['AVERAGE_PERCENT', 'POINTS'], true)) {
            $metric = 'AVERAGE_PERCENT';
        }

        if ($sourceClassId <= 0) {
            json_out(['ok' => false, 'error' => 'Please select a source class.'], 422);
        }

        $class = get_class_func($pdo, $userId, $sourceClassId);

        if (!$class) {
            json_out(['ok' => false, 'error' => 'Source class not found.'], 404);
        }

        if ((int) $class['no_stream'] === 1) {
            $sourceStreamId = 0;
        }

        $students = [];

        try {
            $sql = "
                SELECT id, first_name, middle_name, last_name, admission_number, academic_level
                FROM students
                WHERE user_id = ?
                  AND enrollment_status = 'ACTIVE'
                  AND class_id = ?
            ";

            $params = [$userId, $sourceClassId];

            if ($sourceStreamId > 0) {
                $sql .= " AND stream_id = ?";
                $params[] = $sourceStreamId;
            }

            $sql .= " ORDER BY first_name ASC, last_name ASC";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $students = [];
        }

        if (empty($students)) {
            json_out([
                'ok' => true,
                'students' => [],
                'condition_text' => condition_text([
                    'apply_condition' => $applyCondition,
                    'metric' => $metric,
                    'operator' => $operator,
                    'threshold' => $threshold,
                ]),
            ]);
        }

        $studentIds = array_map(fn($s) => (int) $s['id'], $students);
        $level = (string) ($class['academic_level'] ?: ($students[0]['academic_level'] ?? 'OLEVEL'));

        $profile = get_profile($pdo, $userId);
        $examSets = get_exam_basis_sets($pdo, $userId, $basis, $profile);
        $metrics = compute_student_metrics($pdo, $userId, $studentIds, $examSets, $level);

        $list = [];

        foreach ($students as $student) {
            $sid = (int) $student['id'];
            $m = $metrics[$sid] ?? ['average_percent' => null, 'points' => null];

            $metricValue = $metric === 'POINTS'
                ? $m['points']
                : $m['average_percent'];

            $meets = $applyCondition
                ? compare_metric($metricValue, $operator, $threshold)
                : true;

            $fullName = trim(implode(' ', array_filter([
                $student['first_name'] ?? '',
                $student['middle_name'] ?? '',
                $student['last_name'] ?? '',
            ])));

            $list[] = [
                'id' => $sid,
                'full_name' => $fullName,
                'admission_number' => $student['admission_number'] ?? '',
                'average_percent' => $m['average_percent'],
                'points' => $m['points'],
                'metric_value' => $metricValue,
                'meets_condition' => $meets,
                'recommended' => $meets,
            ];
        }

        json_out([
            'ok' => true,
            'students' => $list,
            'condition_text' => condition_text([
                'apply_condition' => $applyCondition,
                'metric' => $metric,
                'operator' => $operator,
                'threshold' => $threshold,
            ]),
        ]);
    }

    /* ---------------------------------------------------------------------
       EXECUTE PROMOTION
    --------------------------------------------------------------------- */
    if ($action === 'execute' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $studentIds = json_decode(str_field($_POST, 'student_ids', '[]'), true);
        $settings = json_decode(str_field($_POST, 'settings', '{}'), true);

        if (!is_array($studentIds)) {
            $studentIds = [];
        }

        if (!is_array($settings)) {
            $settings = [];
        }

        $sourceClassId = (int) ($settings['source_class_id'] ?? 0);
        $sourceStreamId = (int) ($settings['source_stream_id'] ?? 0);
        $targetType = strtoupper((string) ($settings['target_type'] ?? 'CLASS'));
        $targetClassId = (int) ($settings['target_class_id'] ?? 0);
        $targetStreamId = (int) ($settings['target_stream_id'] ?? 0);

        $applyCondition = !empty($settings['apply_condition']);
        $metric = strtoupper((string) ($settings['metric'] ?? 'AVERAGE_PERCENT'));
        $operator = (string) ($settings['operator'] ?? '>');
        $threshold = (float) ($settings['threshold'] ?? 0);

        if ($sourceClassId <= 0) {
            json_out(['ok' => false, 'error' => 'Please select a source class.'], 422);
        }

        if (empty($studentIds)) {
            json_out(['ok' => false, 'error' => 'No students selected for promotion.'], 422);
        }

        $sourceClass = get_class_func($pdo, $userId, $sourceClassId);

        if (!$sourceClass) {
            json_out(['ok' => false, 'error' => 'Source class not found.'], 404);
        }

        if ((int) $sourceClass['no_stream'] === 1) {
            $sourceStreamId = 0;
        }

        $targetClass = null;

        if ($targetType === 'CLASS') {
            if ($targetClassId <= 0) {
                json_out(['ok' => false, 'error' => 'Please select a target class.'], 422);
            }

            $targetClass = get_class_func($pdo, $userId, $targetClassId);

            if (!$targetClass) {
                json_out(['ok' => false, 'error' => 'Target class not found.'], 404);
            }

            if ((int) $targetClass['no_stream'] === 1) {
                $targetStreamId = 0;
            }

            if ($targetStreamId > 0) {
                $targetStream = get_stream($pdo, $userId, $targetStreamId);

                if (!$targetStream || (int) $targetStream['class_id'] !== $targetClassId) {
                    $targetStreamId = 0;
                }
            }
        }

        /* Source students map */
        $sourceStudents = [];

        try {
            $sql = "
                SELECT id, class_id, stream_id
                FROM students
                WHERE user_id = ?
                  AND enrollment_status = 'ACTIVE'
                  AND class_id = ?
            ";

            $params = [$userId, $sourceClassId];

            if ($sourceStreamId > 0) {
                $sql .= " AND stream_id = ?";
                $params[] = $sourceStreamId;
            }

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $sourceStudents[(int) $row['id']] = $row;
            }
        } catch (PDOException $e) {
            $sourceStudents = [];
        }

        if (empty($sourceStudents)) {
            json_out(['ok' => false, 'error' => 'No active students found in the source class.'], 422);
        }

        $runId = bin2hex(random_bytes(16));
        $conditionText = condition_text($settings);
        $promoted = 0;

        try {
            $pdo->beginTransaction();

            foreach ($studentIds as $studentId) {
                $studentId = (int) $studentId;

                if (!isset($sourceStudents[$studentId])) {
                    continue;
                }

                $student = $sourceStudents[$studentId];

                if ($targetType === 'GRADUATED') {
                    $stmt = $pdo->prepare("
                        UPDATE students
                        SET enrollment_status = 'ALUMNI'
                        WHERE id = ? AND user_id = ?
                    ");
                    $stmt->execute([$studentId, $userId]);

                    $result = 'GRADUATED';
                    $toClassId = null;
                    $toStreamId = null;
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE students
                        SET class_id = ?, stream_id = ?, enrollment_status = 'ACTIVE'
                        WHERE id = ? AND user_id = ?
                    ");
                    $stmt->execute([
                        $targetClassId,
                        $targetStreamId > 0 ? $targetStreamId : null,
                        $studentId,
                        $userId,
                    ]);

                    $result = 'PROMOTED';
                    $toClassId = $targetClassId;
                    $toStreamId = $targetStreamId > 0 ? $targetStreamId : null;
                }

                $log = $pdo->prepare("
                    INSERT INTO promotion_logs (
                        user_id,
                        run_id,
                        student_id,
                        from_class_id,
                        from_stream_id,
                        to_class_id,
                        to_stream_id,
                        result,
                        metric,
                        metric_value,
                        condition_applied,
                        condition_text
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $log->execute([
                    $userId,
                    $runId,
                    $studentId,
                    $sourceClassId,
                    $sourceStreamId > 0 ? $sourceStreamId : null,
                    $toClassId,
                    $toStreamId,
                    $result,
                    $metric,
                    null,
                    $applyCondition ? 1 : 0,
                    $conditionText,
                ]);

                $promoted++;
            }

            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            json_out(['ok' => false, 'error' => 'Could not complete promotion.'], 422);
        }

        $totalCandidates = count($sourceStudents);
        $excluded = max(0, $totalCandidates - $promoted);

        json_out([
            'ok' => true,
            'message' => "Promotion completed. {$promoted} student(s) moved. {$excluded} remained/excluded.",
            'promoted' => $promoted,
            'excluded' => $excluded,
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
    <title>School Loft - Student Class Promotions</title>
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
    </style>
</head>
<body class="bg-gray-50 text-gray-800">
    <?php include "nav.php"; ?>

    <div id="toast-region"></div>

    <main class="pt-20 px-4 max-w-7xl mx-auto pb-16">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-4 animate-fade-in-up">
            <div>
                <h2 class="font-bold text-5xl md:text-6xl text-gray-400">
                    <span class="text-primary opacity-100">Student</span> Promotions
                </h2>
                <p class="text-sm text-gray-500 mt-1">Bulk promote, transition, or repeat students between classes and streams with selective exclusion rules</p>
            </div>

            <div class="flex items-center gap-2 self-start sm:self-auto">
                <button onclick="executePromotion()" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-arrow-up-circle-line text-lg"></i> Run Bulk Promotion
                </button>
            </div>
        </div>

        <!-- Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
            <a href="academics.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Overview</a>
            <a href="classes.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Classes</a>
            <a href="subjects.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Subjects</a>
            <a href="exams.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Examinations</a>
            <a href="marks.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Marks Entries</a>
            <a href="reports.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Report Cards</a>
            <a href="grading.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Grading</a>
            <a href="promotion.php" class="p-3 bg-primary text-white font-semibold whitespace-nowrap">Promotions</a>
        </nav>

        <!-- Pathway Configuration -->
        <div class="bg-white p-5 rounded-lg shadow-sm border border-gray-200 mb-6 animate-fade-in-up">
            <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-4 flex items-center gap-1.5">
                <i class="ri-route-line text-primary"></i> Promotion Pathway Configuration
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Source Class (From)</label>
                    <select id="source-class" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary"></select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Source Stream</label>
                    <select id="source-stream" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary"></select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Target Class (To)</label>
                    <select id="target-class" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary"></select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Target Stream</label>
                    <select id="target-stream" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary"></select>
                </div>
            </div>
        </div>

        <!-- Conditional Promotion Rules -->
        <div class="bg-white p-5 rounded-lg shadow-sm border border-gray-200 mb-6 animate-fade-in-up">
            <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-4 flex items-center gap-1.5">
                <i class="ri-filter-3-line text-primary"></i> Promotion Rules & Conditions
            </h3>

            <label class="flex items-center gap-2 text-sm font-semibold text-gray-700 cursor-pointer mb-4">
                <input type="checkbox" id="apply-condition" checked class="accent-primary rounded">
                Apply conditional promotion
            </label>

            <div id="condition-fields" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Assessment Basis</label>
                    <select id="basis" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary"></select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Metric</label>
                    <select id="metric" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary">
                        <option value="AVERAGE_PERCENT">Average Percentage</option>
                        <option value="POINTS">Total Points</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Operator</label>
                    <select id="operator" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary">
                        <option value=">">&gt; Greater than</option>
                        <option value=">=">&ge; Greater or equal</option>
                        <option value="=">= Equal to</option>
                        <option value="<=">&le; Less or equal</option>
                        <option value="<">&lt; Less than</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Value</label>
                    <input type="number" id="threshold" step="0.01" value="50" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-medium focus:outline-none focus:border-primary">
                </div>
            </div>

            <div id="condition-summary" class="mt-4 text-xs font-bold text-teal-800 bg-teal-50 border border-teal-200 rounded-lg p-3">
                Condition: Average Percentage &gt; 50
            </div>
        </div>

        <!-- Candidate List -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden mb-8 animate-fade-in-up">
            <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 flex flex-wrap items-center justify-between gap-3 text-xs">
                <label class="flex items-center gap-2 font-bold text-gray-700 cursor-pointer">
                    <input type="checkbox" id="select-all" class="accent-primary rounded">
                    Select All for Promotion (<span id="selected-count">0</span>/<span id="total-count">0</span>)
                </label>

                <span class="text-gray-500">Uncheck individual students to exclude them (e.g., repeaters)</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                            <th class="py-3 px-4 w-16 text-center">Promote</th>
                            <th class="py-3 px-4">LIN / Reg No</th>
                            <th class="py-3 px-4">Student Name</th>
                            <th class="py-3 px-4">Current Class & Stream</th>
                            <th class="py-3 px-4">Academic Status</th>
                            <th class="py-3 px-4">Action / Status</th>
                        </tr>
                    </thead>
                    <tbody id="promotion-tbody" class="divide-y divide-gray-200 text-gray-700">
                        <tr>
                            <td colspan="6" class="py-8 text-center text-gray-400 text-sm">Select a source class to load students.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="bg-gray-50 border-t border-gray-200 p-4 flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div id="promotion-summary" class="text-sm font-semibold text-gray-600">
                    Promoting 0 students.
                </div>

                <button onclick="executePromotion()" class="px-6 py-3 rounded-lg bg-primary text-white font-bold hover:bg-primary-dark transition-colors shadow-sm flex items-center justify-center gap-2">
                    <i class="ri-checkbox-circle-line text-lg"></i> Confirm & Execute Promotion
                </button>
            </div>
        </div>
    </main>

    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;

        let meta = {
            profile: {},
            classes: [],
            streams: [],
            exam_sets: []
        };

        let previewStudents = [];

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

        function formatNumber(value) {
            if (value === null || value === undefined) return '';
            return String(Number(value)).replace(/\.0+$/, '');
        }

        /* ---------------------------------------------------------------
           Meta loading
        --------------------------------------------------------------- */

        async function loadMeta() {
            const data = await api('meta');

            if (!data.ok) {
                toast(data.error || 'Could not load promotion setup.', true);
                return;
            }

            meta = data;

            populateSourceClassSelect();
            populateTargetClassSelect();
            populateBasisSelect();
            updateConditionUI();
            updateConditionSummary();

            await loadPreview();
        }

        function populateSourceClassSelect() {
            const select = document.getElementById('source-class');
            const current = select.value;

            select.innerHTML = '<option value="">Select Source Class...</option>' +
                meta.classes.map(c => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');

            if (current) select.value = current;

            populateSourceStreamSelect();
        }

        function populateTargetClassSelect() {
            const select = document.getElementById('target-class');
            const current = select.value;

            select.innerHTML = '<option value="">Select Target Class...</option>' +
                meta.classes.map(c => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('') +
                '<option value="GRADUATED">Graduated / Alumni</option>';

            if (current) select.value = current;

            populateTargetStreamSelect();
        }

        function populateBasisSelect() {
            const select = document.getElementById('basis');
            const current = select.value;

            const cumulativeLabel = `${meta.profile.active_term || 'Term'} Cumulative (${meta.profile.academic_year || new Date().getFullYear()})`;

            select.innerHTML = `<option value="CUMULATIVE">${escapeHtml(cumulativeLabel)}</option>` +
                meta.exam_sets.map(exam => {
                    const label = `${exam.title} (${exam.short_code}) • ${exam.term} ${exam.academic_year}`;
                    return `<option value="${exam.id}">${escapeHtml(label)}</option>`;
                }).join('');

            if (current) select.value = current;
        }

        function populateSourceStreamSelect() {
            const classId = Number(document.getElementById('source-class').value || 0);
            const select = document.getElementById('source-stream');
            const current = select.value;

            const selectedClass = meta.classes.find(c => Number(c.id) === classId);

            if (!selectedClass || Number(selectedClass.no_stream) === 1) {
                select.innerHTML = '<option value="">No Stream</option>';
                select.disabled = true;
                select.value = '';
                return;
            }

            select.disabled = false;

            const classStreams = meta.streams.filter(s => Number(s.class_id) === classId);

            select.innerHTML = '<option value="">All Streams</option>' +
                classStreams.map(s => `<option value="${s.id}">${escapeHtml(s.name)}</option>`).join('');

            if (current) select.value = current;
        }

        function populateTargetStreamSelect() {
            const targetVal = document.getElementById('target-class').value;
            const select = document.getElementById('target-stream');
            const current = select.value;

            if (targetVal === '' || targetVal === 'GRADUATED') {
                select.innerHTML = '<option value="">No Stream</option>';
                select.disabled = true;
                select.value = '';
                return;
            }

            const classId = Number(targetVal);
            const selectedClass = meta.classes.find(c => Number(c.id) === classId);

            if (!selectedClass || Number(selectedClass.no_stream) === 1) {
                select.innerHTML = '<option value="">No Stream</option>';
                select.disabled = true;
                select.value = '';
                return;
            }

            select.disabled = false;

            const classStreams = meta.streams.filter(s => Number(s.class_id) === classId);

            select.innerHTML = '<option value="">No Stream</option>' +
                classStreams.map(s => `<option value="${s.id}">${escapeHtml(s.name)}</option>`).join('');

            if (current) select.value = current;
        }

        /* ---------------------------------------------------------------
           Condition UI
        --------------------------------------------------------------- */

        function updateConditionUI() {
            const apply = document.getElementById('apply-condition').checked;
            const fields = document.getElementById('condition-fields').querySelectorAll('select, input');

            fields.forEach(field => {
                field.disabled = !apply;
            });
        }

        function updateConditionSummary() {
            const apply = document.getElementById('apply-condition').checked;
            const metric = document.getElementById('metric');
            const operator = document.getElementById('operator').value;
            const threshold = document.getElementById('threshold').value || '0';

            const el = document.getElementById('condition-summary');

            if (!apply) {
                el.textContent = 'Condition: Unconditional promotion (all selected students will be moved).';
                return;
            }

            const metricLabel = metric.options[metric.selectedIndex]?.text || 'Average Percentage';
            const operatorLabel = operator;

            el.innerHTML = `Condition: ${escapeHtml(metricLabel)} ${escapeHtml(operatorLabel)} ${escapeHtml(threshold)}`;
        }

        /* ---------------------------------------------------------------
           Preview loading
        --------------------------------------------------------------- */

        function getSettings() {
            const sourceClassId = Number(document.getElementById('source-class').value || 0);
            const sourceStreamId = Number(document.getElementById('source-stream').value || 0);
            const targetVal = document.getElementById('target-class').value;
            const targetStreamId = Number(document.getElementById('target-stream').value || 0);

            return {
                source_class_id: sourceClassId,
                source_stream_id: sourceStreamId,
                target_type: targetVal === 'GRADUATED' ? 'GRADUATED' : 'CLASS',
                target_class_id: targetVal === 'GRADUATED' ? 0 : Number(targetVal || 0),
                target_stream_id: targetStreamId,
                basis: document.getElementById('basis').value,
                apply_condition: document.getElementById('apply-condition').checked,
                metric: document.getElementById('metric').value,
                operator: document.getElementById('operator').value,
                threshold: Number(document.getElementById('threshold').value || 0),
                total_candidates: previewStudents.length
            };
        }

        async function loadPreview() {
            const sourceClassId = Number(document.getElementById('source-class').value || 0);
            const tbody = document.getElementById('promotion-tbody');

            if (!sourceClassId) {
                previewStudents = [];
                tbody.innerHTML = '<tr><td colspan="6" class="py-8 text-center text-gray-400 text-sm">Select a source class to load students.</td></tr>';
                document.getElementById('total-count').textContent = '0';
                document.getElementById('selected-count').textContent = '0';
                document.getElementById('promotion-summary').textContent = 'Promoting 0 students.';
                return;
            }

            tbody.innerHTML = '<tr><td colspan="6" class="py-8 text-center text-gray-400 text-sm">Loading students&hellip;</td></tr>';

            const settings = getSettings();

            const query = `&source_class_id=${settings.source_class_id}` +
                `&source_stream_id=${settings.source_stream_id}` +
                `&basis=${encodeURIComponent(settings.basis)}` +
                `&apply_condition=${settings.apply_condition ? 1 : 0}` +
                `&metric=${encodeURIComponent(settings.metric)}` +
                `&operator=${encodeURIComponent(settings.operator)}` +
                `&threshold=${encodeURIComponent(settings.threshold)}`;

            const data = await api('preview', { query });

            if (!data.ok) {
                tbody.innerHTML = `<tr><td colspan="6" class="py-8 text-center text-red-500 text-sm">${escapeHtml(data.error || 'Could not load students.')}</td></tr>`;
                previewStudents = [];
                return;
            }

            previewStudents = data.students;

            document.getElementById('condition-summary').textContent = `Condition: ${data.condition_text}`;

            renderPreviewTable();
            updateSummary();
        }

        function currentSourceLabel() {
            const sourceClassId = Number(document.getElementById('source-class').value || 0);
            const sourceStreamId = Number(document.getElementById('source-stream').value || 0);

            const selectedClass = meta.classes.find(c => Number(c.id) === sourceClassId);
            const selectedStream = meta.streams.find(s => Number(s.id) === sourceStreamId);

            if (!selectedClass) return 'Current Class';

            return selectedClass.name + (selectedStream ? ' ' + selectedStream.name : '');
        }

        function targetLabel() {
            const targetVal = document.getElementById('target-class').value;

            if (targetVal === 'GRADUATED') {
                return 'Alumni Status';
            }

            const targetClassId = Number(targetVal || 0);
            const targetStreamId = Number(document.getElementById('target-stream').value || 0);

            const selectedClass = meta.classes.find(c => Number(c.id) === targetClassId);
            const selectedStream = meta.streams.find(s => Number(s.id) === targetStreamId);

            if (!selectedClass) return 'Target Class';

            return selectedClass.name + (selectedStream ? ' ' + selectedStream.name : '');
        }

        function renderPreviewTable() {
            const tbody = document.getElementById('promotion-tbody');

            if (!previewStudents.length) {
                tbody.innerHTML = '<tr><td colspan="6" class="py-8 text-center text-gray-400 text-sm">No active students found in this source class.</td></tr>';
                document.getElementById('total-count').textContent = '0';
                document.getElementById('selected-count').textContent = '0';
                return;
            }

            const applyCondition = document.getElementById('apply-condition').checked;
            const sourceLabel = currentSourceLabel();

            tbody.innerHTML = previewStudents.map(student => {
                const checked = student.recommended ? 'checked' : '';
                const meets = student.meets_condition ? 1 : 0;

                let academic = '';

                if (student.average_percent !== null) {
                    academic += `Average: ${formatNumber(student.average_percent)}%`;
                }

                if (student.points !== null) {
                    academic += (academic ? ' • ' : '') + `Points: ${formatNumber(student.points)}`;
                }

                if (!academic) {
                    academic = '<span class="text-gray-400">No assessment data</span>';
                }

                let badge = '';

                if (applyCondition) {
                    badge = student.meets_condition
                        ? '<span class="bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold px-2 py-0.5 rounded-full">Meets condition</span>'
                        : '<span class="bg-red-50 text-red-700 border border-red-200 text-[10px] font-bold px-2 py-0.5 rounded-full">Does not meet</span>';
                } else {
                    badge = '<span class="bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-bold px-2 py-0.5 rounded-full">Eligible</span>';
                }

                return `
                    <tr class="hover:bg-teal-50/40 transition-colors">
                        <td class="py-3 px-4 text-center">
                            <input
                                type="checkbox"
                                class="promote-checkbox accent-primary rounded"
                                data-id="${student.id}"
                                data-meets="${meets}"
                                ${checked}
                            >
                        </td>

                        <td class="py-3 px-4 font-mono text-xs text-gray-500">${escapeHtml(student.admission_number || '—')}</td>

                        <td class="py-3 px-4 font-bold text-gray-900">${escapeHtml(student.full_name)}</td>

                        <td class="py-3 px-4 text-sm">${escapeHtml(sourceLabel)}</td>

                        <td class="py-3 px-4">
                            <div class="text-sm font-semibold text-gray-800">${academic}</div>
                            <div class="mt-1">${badge}</div>
                        </td>

                        <td class="py-3 px-4">
                            <div class="action-label text-sm font-semibold text-gray-700"></div>
                        </td>
                    </tr>
                `;
            }).join('');

            document.getElementById('total-count').textContent = previewStudents.length;

            updateAllRowActions();
            syncSelectAll();
        }

        function updateAllRowActions() {
            document.querySelectorAll('.promote-checkbox').forEach(updateRowAction);
        }

        function updateRowAction(checkbox) {
            const row = checkbox.closest('tr');
            if (!row) return;

            const label = row.querySelector('.action-label');
            if (!label) return;

            const meets = checkbox.dataset.meets === '1';
            const applyCondition = document.getElementById('apply-condition').checked;
            const target = targetLabel();

            if (!checkbox.checked) {
                label.textContent = 'Staying in current class';
                label.className = 'action-label text-sm font-semibold text-gray-500';
                return;
            }

            if (applyCondition && !meets) {
                label.textContent = `Manual override — moving to ${target}`;
                label.className = 'action-label text-sm font-semibold text-amber-700';
                return;
            }

            label.textContent = `Moving to ${target}`;
            label.className = 'action-label text-sm font-semibold text-emerald-700';
        }

        function syncSelectAll() {
            const boxes = [...document.querySelectorAll('.promote-checkbox')];
            const selectAll = document.getElementById('select-all');

            if (!boxes.length) {
                selectAll.checked = false;
                return;
            }

            selectAll.checked = boxes.every(b => b.checked);
        }

        function updateSummary() {
            const boxes = [...document.querySelectorAll('.promote-checkbox')];
            const selected = boxes.filter(b => b.checked).length;
            const total = boxes.length;
            const excluded = total - selected;

            document.getElementById('selected-count').textContent = selected;
            document.getElementById('total-count').textContent = total;

            const target = targetLabel();

            document.getElementById('promotion-summary').textContent =
                `Promoting ${selected} student(s) to ${target}. (${excluded} excluded/repeating).`;
        }

        /* ---------------------------------------------------------------
           Execute promotion
        --------------------------------------------------------------- */

        async function executePromotion() {
            const boxes = [...document.querySelectorAll('.promote-checkbox:checked')];

            if (!boxes.length) {
                toast('No students selected for promotion.', true);
                return;
            }

            const settings = getSettings();

            if (settings.target_type === 'CLASS' && settings.target_class_id <= 0) {
                toast('Please select a target class.', true);
                return;
            }

            const ids = boxes.map(b => Number(b.dataset.id));

            const fd = new FormData();
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('student_ids', JSON.stringify(ids));
            fd.append('settings', JSON.stringify(settings));

            const data = await api('execute', { body: fd });

            if (!data.ok) {
                toast(data.error || 'Could not execute promotion.', true);
                return;
            }

            toast(data.message || 'Promotion completed.');
            await loadPreview();
        }

        /* ---------------------------------------------------------------
           Events
        --------------------------------------------------------------- */

        document.getElementById('source-class').addEventListener('change', async function () {
            populateSourceStreamSelect();
            await loadPreview();
        });

        document.getElementById('source-stream').addEventListener('change', loadPreview);

        document.getElementById('target-class').addEventListener('change', function () {
            populateTargetStreamSelect();
            updateAllRowActions();
            updateSummary();
        });

        document.getElementById('target-stream').addEventListener('change', function () {
            updateAllRowActions();
            updateSummary();
        });

        document.getElementById('apply-condition').addEventListener('change', function () {
            updateConditionUI();
            updateConditionSummary();
            loadPreview();
        });

        document.getElementById('basis').addEventListener('change', loadPreview);
        document.getElementById('metric').addEventListener('change', function () {
            updateConditionSummary();
            loadPreview();
        });

        document.getElementById('operator').addEventListener('change', function () {
            updateConditionSummary();
            loadPreview();
        });

        document.getElementById('threshold').addEventListener('input', function () {
            updateConditionSummary();
            debouncePreview();
        });

        document.getElementById('select-all').addEventListener('change', function () {
            const checked = this.checked;

            document.querySelectorAll('.promote-checkbox').forEach(box => {
                box.checked = checked;
                updateRowAction(box);
            });

            updateSummary();
        });

        document.getElementById('promotion-tbody').addEventListener('change', function (e) {
            if (!e.target.classList.contains('promote-checkbox')) return;

            updateRowAction(e.target);
            syncSelectAll();
            updateSummary();
        });

        let previewDebounce;
        function debouncePreview() {
            clearTimeout(previewDebounce);
            previewDebounce = setTimeout(loadPreview, 350);
        }

        document.addEventListener('DOMContentLoaded', loadMeta);
    </script>
</body>
</html>