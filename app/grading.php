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
$csrfField = '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($csrfToken) . '">';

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
    if (!hash_equals($_SESSION['csrf_token'], (string) $sent)) {
        json_out(['ok' => false, 'error' => 'Invalid or expired session token. Please refresh the page.'], 419);
    }
}

function str_field($arr, $key, string $default = ''): string
{
    return trim((string) ($arr[$key] ?? $default));
}

function allowed_grading_levels(): array
{
    return ['ALEVEL', 'OLEVEL', 'PRIMARY', 'NURSERY'];
}

function ensure_grading_tables(PDO $pdo): void
{
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS grading_schemes (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                academic_level VARCHAR(20) NOT NULL,
                base_marks INT UNSIGNED NOT NULL DEFAULT 100,
                comments_mode VARCHAR(20) NOT NULL DEFAULT 'AUTO',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_grading_scheme_user_level (user_id, academic_level)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS grade_bands (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                academic_level VARCHAR(20) NOT NULL,
                grade_label VARCHAR(30) NOT NULL,
                min_score DECIMAL(7,2) NOT NULL DEFAULT 0,
                max_score DECIMAL(7,2) NOT NULL DEFAULT 0,
                point_worth DECIMAL(7,2) NOT NULL DEFAULT 0,
                descriptor VARCHAR(255) NULL,
                sort_order INT UNSIGNED NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_grade_bands_user_level (user_id, academic_level)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS grading_divisions (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                academic_level VARCHAR(20) NOT NULL DEFAULT 'PRIMARY',
                division_label VARCHAR(80) NOT NULL,
                min_aggregate INT UNSIGNED NOT NULL DEFAULT 0,
                max_aggregate INT UNSIGNED NOT NULL DEFAULT 0,
                sort_order INT UNSIGNED NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_grading_divisions_user_level (user_id, academic_level)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (PDOException $e) {
        // Ignore if tables already exist or DDL is restricted.
    }
}

ensure_grading_tables($pdo);

function default_grade_bands(string $level): array
{
    if ($level === 'ALEVEL') {
        return [
            ['A', 90, 100, 6, 'Excellent'],
            ['B', 80, 89.99, 5, 'Very Good'],
            ['C', 70, 79.99, 4, 'Good'],
            ['D', 60, 69.99, 3, 'Fair'],
            ['E', 50, 59.99, 2, 'Pass'],
            ['F', 0, 49.99, 1, 'Fail'],
        ];
    }

    if ($level === 'OLEVEL') {
        return [
            ['A', 80, 100, 0, 'Excellent'],
            ['B', 70, 79.99, 0, 'Very Good'],
            ['C', 60, 69.99, 0, 'Good'],
            ['D', 50, 59.99, 0, 'Fair'],
            ['E', 40, 49.99, 0, 'Pass'],
            ['F', 30, 39.99, 0, 'Weak'],
            ['G', 20, 29.99, 0, 'Very Weak'],
            ['H', 0, 19.99, 0, 'Fail'],
        ];
    }

    if ($level === 'PRIMARY') {
        return [
            ['A', 80, 100, 1, 'Excellent'],
            ['B', 70, 79.99, 2, 'Very Good'],
            ['C', 60, 69.99, 3, 'Good'],
            ['D', 50, 59.99, 4, 'Fair'],
            ['E', 40, 49.99, 5, 'Pass'],
            ['F', 30, 39.99, 6, 'Weak'],
            ['G', 20, 29.99, 7, 'Very Weak'],
            ['H', 0, 19.99, 8, 'Fail'],
        ];
    }

    if ($level === 'NURSERY') {
        return [
            ['A', 80, 100, 0, 'Excellent'],
            ['B', 60, 79.99, 0, 'Good'],
            ['C', 40, 59.99, 0, 'Fair'],
            ['D', 0, 39.99, 0, 'Needs Support'],
        ];
    }

    return [];
}

function default_primary_divisions(): array
{
    return [
        ['Division 1', 1, 8],
        ['Division 2', 9, 33],
        ['Division 3', 34, 46],
        ['Division 4', 47, 59],
    ];
}

function ensure_default_grading_scheme(PDO $pdo, int $userId, string $level): void
{
    try {
        $stmt = $pdo->prepare("
            SELECT id
            FROM grading_schemes
            WHERE user_id = ? AND academic_level = ?
            LIMIT 1
        ");
        $stmt->execute([$userId, $level]);

        if ($stmt->fetchColumn()) {
            return;
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            INSERT INTO grading_schemes (user_id, academic_level, base_marks, comments_mode)
            VALUES (?, ?, 100, 'AUTO')
        ");
        $stmt->execute([$userId, $level]);

        $stmt = $pdo->prepare("
            INSERT INTO grade_bands (
                user_id,
                academic_level,
                grade_label,
                min_score,
                max_score,
                point_worth,
                descriptor,
                sort_order
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach (default_grade_bands($level) as $index => $band) {
            $stmt->execute([
                $userId,
                $level,
                $band[0],
                $band[1],
                $band[2],
                $band[3],
                $band[4],
                $index,
            ]);
        }

        if ($level === 'PRIMARY') {
            $stmt = $pdo->prepare("
                INSERT INTO grading_divisions (
                    user_id,
                    academic_level,
                    division_label,
                    min_aggregate,
                    max_aggregate,
                    sort_order
                ) VALUES (?, 'PRIMARY', ?, ?, ?, ?)
            ");

            foreach (default_primary_divisions() as $index => $division) {
                $stmt->execute([
                    $userId,
                    $division[0],
                    $division[1],
                    $division[2],
                    $index,
                ]);
            }
        }

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}

/* =========================================================================
   AJAX ROUTER
========================================================================= */

$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {

    /* ---------------------------------------------------------------------
       LIST ALL GRADING DATA
    --------------------------------------------------------------------- */
    if ($action === 'list') {
        $levels = allowed_grading_levels();
        $schemes = [];
        $bands = [];
        $divisions = [];

        foreach ($levels as $level) {
            ensure_default_grading_scheme($pdo, $userId, $level);

            try {
                $stmt = $pdo->prepare("
                    SELECT base_marks, comments_mode
                    FROM grading_schemes
                    WHERE user_id = ? AND academic_level = ?
                    LIMIT 1
                ");
                $stmt->execute([$userId, $level]);
                $scheme = $stmt->fetch(PDO::FETCH_ASSOC);

                $schemes[$level] = [
                    'base_marks' => $scheme ? (int) $scheme['base_marks'] : 100,
                    'comments_mode' => $scheme ? $scheme['comments_mode'] : 'AUTO',
                ];
            } catch (PDOException $e) {
                $schemes[$level] = [
                    'base_marks' => 100,
                    'comments_mode' => 'AUTO',
                ];
            }

            try {
                $stmt = $pdo->prepare("
                    SELECT grade_label, min_score, max_score, point_worth, descriptor
                    FROM grade_bands
                    WHERE user_id = ? AND academic_level = ?
                    ORDER BY sort_order ASC, min_score DESC
                ");
                $stmt->execute([$userId, $level]);
                $bands[$level] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (PDOException $e) {
                $bands[$level] = [];
            }

            if ($level === 'PRIMARY') {
                try {
                    $stmt = $pdo->prepare("
                        SELECT division_label, min_aggregate, max_aggregate
                        FROM grading_divisions
                        WHERE user_id = ? AND academic_level = 'PRIMARY'
                        ORDER BY sort_order ASC, min_aggregate ASC
                    ");
                    $stmt->execute([$userId]);
                    $divisions[$level] = $stmt->fetchAll(PDO::FETCH_ASSOC);
                } catch (PDOException $e) {
                    $divisions[$level] = [];
                }
            } else {
                $divisions[$level] = [];
            }
        }

        json_out([
            'ok' => true,
            'levels' => $levels,
            'schemes' => $schemes,
            'bands' => $bands,
            'divisions' => $divisions,
        ]);
    }

    /* ---------------------------------------------------------------------
       SAVE GRADING SYSTEM
    --------------------------------------------------------------------- */
    if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $level = strtoupper(str_field($_POST, 'level'));
        $baseMarksRaw = str_field($_POST, 'base_marks', '100');
        $commentsMode = strtoupper(str_field($_POST, 'comments_mode', 'AUTO'));
        $bandsRaw = $_POST['bands'] ?? [];
        $divisionsRaw = $_POST['divisions'] ?? [];

        if (!in_array($level, allowed_grading_levels(), true)) {
            json_out(['ok' => false, 'error' => 'Invalid academic level.'], 422);
        }

        $baseMarks = filter_var( (int)$baseMarksRaw, FILTER_VALIDATE_INT);
        if ($baseMarks === false || $baseMarks <= 0) {
            $baseMarks = 100;
        }

        if (!in_array($commentsMode, ['AUTO', 'MANUAL'], true)) {
            $commentsMode = 'AUTO';
        }

        if (!is_array($bandsRaw) || empty($bandsRaw)) {
            json_out(['ok' => false, 'error' => 'At least one grade band is required.'], 422);
        }

        $cleanBands = [];

        foreach ($bandsRaw as $band) {
            if (!is_array($band)) {
                continue;
            }

            $gradeLabel = trim((string) ($band['grade_label'] ?? ''));
            if ($gradeLabel === '') {
                continue;
            }

            $minScore = filter_var($band['min_score'] ?? 0, FILTER_VALIDATE_FLOAT);
            $maxScore = filter_var($band['max_score'] ?? 0, FILTER_VALIDATE_FLOAT);
            $pointWorth = filter_var($band['point_worth'] ?? 0, FILTER_VALIDATE_FLOAT);
            $descriptor = trim((string) ($band['descriptor'] ?? ''));

            if ($minScore === false) {
                $minScore = 0.0;
            }

            if ($maxScore === false) {
                $maxScore = $minScore;
            }

            if ($pointWorth === false) {
                $pointWorth = 0.0;
            }

            if ($maxScore < $minScore) {
                $maxScore = $minScore;
            }

            $cleanBands[] = [
                'grade_label' => $gradeLabel,
                'min_score' => $minScore,
                'max_score' => $maxScore,
                'point_worth' => $pointWorth,
                'descriptor' => $descriptor !== '' ? $descriptor : null,
            ];
        }

        if (empty($cleanBands)) {
            json_out(['ok' => false, 'error' => 'At least one valid grade band is required.'], 422);
        }

        $cleanDivisions = [];

        if ($level === 'PRIMARY') {
            if (!is_array($divisionsRaw)) {
                $divisionsRaw = [];
            }

            $previousMax = 0;

            foreach ($divisionsRaw as $index => $division) {
                if (!is_array($division)) {
                    continue;
                }

                $label = trim((string) ($division['division_label'] ?? ''));
                if ($label === '') {
                    $label = 'Division ' . ($index + 1);
                }

                $maxAggregate = filter_var($division['max_aggregate'] ?? 0, FILTER_VALIDATE_INT);

                if ($maxAggregate === false || $maxAggregate <= 0) {
                    continue;
                }

                $minAggregate = $index === 0
                    ? max(1, (int) ($division['min_aggregate'] ?? 1))
                    : $previousMax + 1;

                if ($maxAggregate < $minAggregate) {
                    $maxAggregate = $minAggregate;
                }

                $cleanDivisions[] = [
                    'division_label' => $label,
                    'min_aggregate' => $minAggregate,
                    'max_aggregate' => $maxAggregate,
                ];

                $previousMax = $maxAggregate;
            }
        }

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO grading_schemes (user_id, academic_level, base_marks, comments_mode)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    base_marks = VALUES(base_marks),
                    comments_mode = VALUES(comments_mode)
            ");
            $stmt->execute([$userId, $level, $baseMarks, $commentsMode]);

            $stmt = $pdo->prepare("
                DELETE FROM grade_bands
                WHERE user_id = ? AND academic_level = ?
            ");
            $stmt->execute([$userId, $level]);

            $stmt = $pdo->prepare("
                INSERT INTO grade_bands (
                    user_id,
                    academic_level,
                    grade_label,
                    min_score,
                    max_score,
                    point_worth,
                    descriptor,
                    sort_order
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");

            foreach ($cleanBands as $index => $band) {
                $stmt->execute([
                    $userId,
                    $level,
                    $band['grade_label'],
                    $band['min_score'],
                    $band['max_score'],
                    $band['point_worth'],
                    $band['descriptor'],
                    $index,
                ]);
            }

            $stmt = $pdo->prepare("
                DELETE FROM grading_divisions
                WHERE user_id = ? AND academic_level = ?
            ");
            $stmt->execute([$userId, $level]);

            if ($level === 'PRIMARY' && !empty($cleanDivisions)) {
                $stmt = $pdo->prepare("
                    INSERT INTO grading_divisions (
                        user_id,
                        academic_level,
                        division_label,
                        min_aggregate,
                        max_aggregate,
                        sort_order
                    ) VALUES (?, 'PRIMARY', ?, ?, ?, ?)
                ");

                foreach ($cleanDivisions as $index => $division) {
                    $stmt->execute([
                        $userId,
                        $division['division_label'],
                        $division['min_aggregate'],
                        $division['max_aggregate'],
                        $index,
                    ]);
                }
            }

            $pdo->commit();

            json_out([
                'ok' => true,
                'message' => 'Grading system saved successfully.',
            ]);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            json_out(['ok' => false, 'error' => 'Could not save grading system.'], 422);
        }
    }

    json_out(['ok' => false, 'error' => 'Unknown action.'], 400);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Loft - Grading & Assessment Schemes</title>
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
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .animate-fade-in-up {
            animation: fadeInUp 0.8s ease-out forwards;
        }

        .animate-fade-in {
            animation: fadeIn 0.8s ease-out forwards;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-label {
            display: block;
            font-size: 0.75rem;
            font-weight: 700;
            color: #4b5563;
            text-transform: uppercase;
            margin-bottom: 0.25rem;
        }

        .form-input {
            width: 100%;
            border: 1px solid #d1d5db;
            border-radius: 0.25rem;
            padding: 0.5rem 0.75rem;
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

        .form-input:disabled,
        .form-input[readonly] {
            opacity: 0.7;
            cursor: not-allowed;
        }

        .table-input {
            width: 100%;
            border: 1px solid #e5e7eb;
            border-radius: 0.25rem;
            padding: 0.35rem 0.5rem;
            font-size: 0.8rem;
            background-color: #ffffff;
        }

        .table-input:focus {
            outline: none;
            border-color: #0d9488;
        }

        .toast {
            padding: 0.75rem 1rem;
            border-radius: 0.375rem;
            font-size: 0.85rem;
            font-weight: 600;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.15);
            animation: fadeIn 0.25s ease-out forwards;
            max-width: 320px;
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
            z-index: 100;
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
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4 mb-4 animate-fade-in-up">
            <div>
                <h2 class="font-bold text-5xl md:text-6xl text-gray-400">
                    <span class="text-primary opacity-100">Grading</span> Systems
                </h2>
                <p class="text-sm text-gray-500 mt-1">Configure mark bands, grade worth/points, custom “Out Of” score bases, and division rules per academic level</p>
            </div>

            <div class="flex items-center gap-2 self-start xl:self-auto">
                <button onclick="openAddBandModal()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-add-line text-base text-gray-500"></i> Add Grade Band
                </button>

                <button onclick="saveGradingSystem(this)" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-save-3-line text-lg"></i> Save Grading System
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
            <a href="grading.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Grading</a>
            <a href="promotion.php" class="p-3 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Promotions</a>
        </nav>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            <div class="xl:col-span-2 space-y-6">
                <!-- Level Configuration -->
                <section class="bg-white border border-gray-200 rounded-xl shadow-sm p-5 animate-fade-in-up">
                    <h3 class="text-xs font-black uppercase text-gray-700 mb-4 flex items-center gap-2">
                        <i class="ri-settings-4-line text-primary"></i> Level Configuration & Out-Of Target Limits
                    </h3>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="form-group">
                            <label class="form-label">Target Academic Level</label>
                            <select id="target-level" class="form-input">
                                <option value="OLEVEL">O-Level (S.1 - S.4 CBC / UNEB)</option>
                                <option value="ALEVEL">A-Level Principal Points (S.5 - S.6)</option>
                                <option value="PRIMARY">Primary Level (P.1 - P.7 PLE)</option>
                                <option value="NURSERY">Nursery</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Default Level “Out Of” Base Marks Base</label>
                            <input type="number" id="base-marks" min="1" value="100" class="form-input">
                        </div>

                        <div class="form-group md:col-span-2">
                            <label class="form-label">Automated Teacher Comments</label>

                            <div class="flex flex-col md:flex-row gap-3 text-sm mt-1">
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="radio" name="comments_mode" value="AUTO" checked class="rounded text-primary focus:ring-primary h-4 w-4">
                                    Auto-Generate Remarks by Grade
                                </label>

                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="radio" name="comments_mode" value="MANUAL" class="rounded text-primary focus:ring-primary h-4 w-4">
                                    Require Manual Teacher Entry
                                </label>
                            </div>
                        </div>
                    </div>

                    <div id="level-summary-note" class="mt-4 text-xs font-semibold text-teal-900 bg-teal-50 border border-teal-200 rounded-lg p-3"></div>
                </section>

                <!-- Grade Bands -->
                <section class="bg-white border border-gray-200 rounded-xl shadow-sm p-5 animate-fade-in-up">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                        <h3 class="text-xs font-black uppercase text-gray-700 flex items-center gap-2">
                            <i class="ri-bar-chart-box-line text-primary"></i> Grade Bands & Point Worth Matrix
                        </h3>

                        <div class="text-xs font-bold text-gray-500" id="band-scale-label">Scale: 100 Marks Max</div>
                    </div>

                    <div class="overflow-x-auto border border-gray-200 rounded-lg">
                        <table class="w-full text-left border-collapse text-sm" id="grade-bands-table"></table>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 mt-4">
                        <button onclick="openAddBandModal()" class="text-xs font-bold border border-gray-300 rounded px-3 py-2 bg-white hover:bg-gray-50 transition-colors flex items-center gap-1">
                            <i class="ri-add-line"></i> Add New Grade Range
                        </button>

                        <div class="text-xs text-gray-400 font-medium">Values are evaluated top-down continuously</div>
                    </div>
                </section>

                <!-- Division Rules -->
                <section class="bg-white border border-gray-200 rounded-xl shadow-sm p-5 animate-fade-in-up hidden" id="division-card">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                        <h3 class="text-xs font-black uppercase text-gray-700 flex items-center gap-2">
                            <i class="ri-award-line text-primary"></i> Division Aggregate Rules
                        </h3>

                        <button onclick="addDivisionRow()" class="text-xs font-bold border border-gray-300 rounded px-3 py-2 bg-white hover:bg-gray-50 transition-colors flex items-center gap-1">
                            <i class="ri-add-line"></i> Add Division
                        </button>
                    </div>

                    <div class="bg-blue-50 border border-blue-200 text-blue-900 text-xs font-semibold rounded-lg p-3 mb-4">
                        Primary uses aggregate points added from grade values. Smaller aggregate is better. Each division start is automatically set from the previous division end.
                    </div>

                    <div class="grid grid-cols-12 gap-2 text-[10px] font-black uppercase text-gray-400 mb-2 px-1">
                        <div class="col-span-4">Division Label</div>
                        <div class="col-span-3">Start Aggregate</div>
                        <div class="col-span-3">End Aggregate</div>
                        <div class="col-span-2 text-center">Action</div>
                    </div>

                    <div id="division-container"></div>
                </section>
            </div>

            <!-- Right Column -->
            <div class="space-y-6">
                <!-- Simulator -->
                <section class="bg-white border border-gray-200 rounded-xl shadow-sm p-5 animate-fade-in-up">
                    <h3 class="text-xs font-black uppercase text-gray-700 mb-4 flex items-center gap-2">
                        <i class="ri-flask-line text-primary"></i> Grading Simulator Tester
                    </h3>

                    <p class="text-xs text-gray-500 mb-4">
                        Type a raw score below to test against current configured thresholds and base scale:
                    </p>

                    <div class="form-group">
                        <label class="form-label">Test Score Input</label>
                        <input type="number" id="sim-score" min="0" step="0.01" class="form-input" placeholder="e.g. 78">
                    </div>

                    <div class="grid grid-cols-2 gap-3 mt-4">
                        <div class="bg-gray-50 border border-gray-200 rounded-lg p-3">
                            <div class="text-[10px] font-bold uppercase text-gray-400 mb-1">Base</div>
                            <div class="text-xl font-black text-gray-800" id="sim-base">100</div>
                        </div>

                        <div class="bg-gray-50 border border-gray-200 rounded-lg p-3">
                            <div class="text-[10px] font-bold uppercase text-gray-400 mb-1">Equivalent Percent</div>
                            <div class="text-xl font-black text-gray-800" id="sim-percent">—</div>
                        </div>
                    </div>

                    <div class="bg-teal-50 border border-teal-200 rounded-lg p-4 mt-4 text-center">
                        <div class="text-[10px] font-bold uppercase text-primary mb-2">Grade Result</div>
                        <div class="text-3xl font-black text-gray-900" id="sim-grade">—</div>
                        <div class="text-sm font-bold text-gray-600 mt-1 hidden" id="sim-worth-wrap">
                            <span id="sim-worth-label">Worth:</span>
                            <span id="sim-worth" class="text-primary">—</span>
                        </div>
                        <div class="text-xs text-gray-500 mt-1" id="sim-descriptor"></div>
                    </div>
                </section>

                <!-- Level Rules -->
                <section class="bg-white border border-gray-200 rounded-xl shadow-sm p-5 animate-fade-in-up">
                    <h3 class="text-xs font-black uppercase text-gray-700 mb-4 flex items-center gap-2">
                        <i class="ri-information-line text-primary"></i> Level Performance Rules
                    </h3>

                    <div id="level-rules" class="text-sm text-gray-600 space-y-3"></div>
                </section>
            </div>
        </div>
    </main>

    <!-- Modal: Add Grade Band -->
    <div id="band-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-add-line"></i> Add Custom Grade Range
                </h3>
                <button type="button" onclick="closeModal('band-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <form id="band-form" class="p-6">
                <div id="band-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <div class="form-group">
                    <label class="form-label">Grade Label *</label>
                    <input type="text" id="band-grade" required class="form-input" placeholder="e.g. A, B+, D2">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div class="form-group">
                        <label class="form-label">Min Score *</label>
                        <input type="number" id="band-min" step="0.01" min="0" required class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Max Score *</label>
                        <input type="number" id="band-max" step="0.01" min="0" required class="form-input">
                    </div>
                </div>

                <div class="form-group" id="band-point-wrap">
                    <label class="form-label" id="band-point-label">Point Worth</label>
                    <input type="number" id="band-point" step="0.01" min="0" class="form-input">
                </div>

                <div class="form-group">
                    <label class="form-label">Default Remark</label>
                    <input type="text" id="band-descriptor" class="form-input" placeholder="e.g. Excellent">
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-100">
                    <button type="button" onclick="closeModal('band-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Add Grade</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;

        let gradingData = {
            ALEVEL: { scheme: {}, bands: [], divisions: [] },
            OLEVEL: { scheme: {}, bands: [], divisions: [] },
            PRIMARY: { scheme: {}, bands: [], divisions: [] },
            NURSERY: { scheme: {}, bands: [], divisions: [] },
        };

        let currentLevel = 'OLEVEL';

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
            const url = `?action=${encodeURIComponent(action)}`;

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

        function levelUsesPoints(level) {
            return level === 'ALEVEL' || level === 'PRIMARY';
        }

        function levelUsesDivisions(level) {
            return level === 'PRIMARY';
        }

        function pointLabel(level) {
            if (level === 'PRIMARY') return 'Aggregate Point (lower = better)';
            if (level === 'ALEVEL') return 'Point Worth';
            return 'Point Worth';
        }

        function levelSummaryText(level) {
            if (level === 'ALEVEL') {
                return 'A-Level uses points. Final performance is obtained by adding the total point values of the grades earned.';
            }

            if (level === 'PRIMARY') {
                return 'Primary uses aggregate points added from grade values. Smaller aggregate is better. Divisions are applied only at this level.';
            }

            return 'This level uses grades only. No final aggregate, division, or summary performance is generated.';
        }

        function levelRulesHtml(level) {
            if (level === 'ALEVEL') {
                return `
                    <div class="bg-teal-50 border border-teal-200 rounded-lg p-3 text-xs font-semibold text-teal-900">
                        A-Level final summary = total points from grade worth.
                    </div>
                    <p>Each grade carries a point value. The student’s final summary performance is the sum of those points.</p>
                `;
            }

            if (level === 'PRIMARY') {
                return `
                    <div class="bg-blue-50 border border-blue-200 rounded-lg p-3 text-xs font-semibold text-blue-900">
                        Primary aggregate = sum of grade points. Lower aggregate is better.
                    </div>
                    <p>Divisions are determined by aggregate ranges. The start of each division is automatically set from the previous division’s end.</p>
                `;
            }

            return `
                <div class="bg-gray-50 border border-gray-200 rounded-lg p-3 text-xs font-semibold text-gray-700">
                    Grades only. No final summary performance is generated.
                </div>
                <p>This level is grade-based and does not use aggregate points, divisions, or final summary performance.</p>
            `;
        }

        /* ---------------------------------------------------------------
           Data loading
        --------------------------------------------------------------- */

        async function loadData() {
            const data = await api('list');

            if (!data.ok) {
                toast(data.error || 'Could not load grading data.', true);
                return;
            }

            data.levels.forEach(level => {
                gradingData[level] = {
                    scheme: data.schemes[level] || { base_marks: 100, comments_mode: 'AUTO' },
                    bands: data.bands[level] || [],
                    divisions: data.divisions[level] || [],
                };
            });

            renderLevel();
        }

        /* ---------------------------------------------------------------
           Rendering
        --------------------------------------------------------------- */

        function renderLevel() {
            const data = gradingData[currentLevel];

            document.getElementById('target-level').value = currentLevel;
            document.getElementById('base-marks').value = data.scheme.base_marks || 100;

            const mode = data.scheme.comments_mode || 'AUTO';
            document.querySelectorAll('input[name="comments_mode"]').forEach(radio => {
                radio.checked = radio.value === mode;
            });

            document.getElementById('level-summary-note').textContent = levelSummaryText(currentLevel);
            document.getElementById('level-rules').innerHTML = levelRulesHtml(currentLevel);
            document.getElementById('band-scale-label').textContent = `Scale: ${Number(data.scheme.base_marks || 100)} Marks Max`;
            document.getElementById('sim-base').textContent = Number(data.scheme.base_marks || 100);

            renderBandsTable(data.bands || []);

            if (levelUsesDivisions(currentLevel)) {
                document.getElementById('division-card').classList.remove('hidden');
                renderDivisions(data.divisions || []);
            } else {
                document.getElementById('division-card').classList.add('hidden');
            }

            updateBandModalPointField();
            simulate();
        }

        function renderBandsTable(bands) {
            const table = document.getElementById('grade-bands-table');
            const usesPoints = levelUsesPoints(currentLevel);

            let html = `
                <thead>
                    <tr class="bg-gray-100 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                        <th class="py-3 px-3 w-28">Grade</th>
                        <th class="py-3 px-3 w-28">Min Score</th>
                        <th class="py-3 px-3 w-28">Max Score</th>
                        ${usesPoints ? `<th class="py-3 px-3 w-36">${escapeHtml(pointLabel(currentLevel))}</th>` : ''}
                        <th class="py-3 px-3 min-w-56">Descriptor & Auto Remarks</th>
                        <th class="py-3 px-3 w-20 text-center">Action</th>
                    </tr>
                </thead>
                <tbody id="band-tbody" class="divide-y divide-gray-200 text-gray-700">
            `;

            if (!bands.length) {
                html += `<tr><td colspan="${usesPoints ? 6 : 5}" class="py-8 text-center text-gray-400 text-sm">No grade bands configured yet.</td></tr>`;
            } else {
                html += bands.map(band => bandRow(band, usesPoints)).join('');
            }

            html += `</tbody>`;
            table.innerHTML = html;
        }

        function bandRow(band, usesPoints) {
            return `
                <tr data-band-row>
                    <td class="py-2 px-3">
                        <input type="text" class="table-input band-grade font-bold" value="${escapeHtml(band.grade_label || '')}">
                    </td>
                    <td class="py-2 px-3">
                        <input type="number" step="0.01" min="0" class="table-input band-min" value="${escapeHtml(band.min_score ?? 0)}">
                    </td>
                    <td class="py-2 px-3">
                        <input type="number" step="0.01" min="0" class="table-input band-max" value="${escapeHtml(band.max_score ?? 0)}">
                    </td>
                    ${
                        usesPoints
                            ? `<td class="py-2 px-3"><input type="number" step="0.01" min="0" class="table-input band-points font-bold" value="${escapeHtml(band.point_worth ?? 0)}"></td>`
                            : ''
                    }
                    <td class="py-2 px-3">
                        <input type="text" class="table-input band-descriptor" value="${escapeHtml(band.descriptor || '')}">
                    </td>
                    <td class="py-2 px-3 text-center">
                        <button type="button" data-delete-band class="p-1 text-gray-400 hover:text-red-600 transition-colors" title="Delete">
                            <i class="ri-delete-bin-line text-lg"></i>
                        </button>
                    </td>
                </tr>
            `;
        }

        function renderDivisions(divisions) {
            const container = document.getElementById('division-container');

            if (!divisions.length) {
                divisions = [
                    { division_label: 'Division 1', min_aggregate: 1, max_aggregate: 8 },
                    { division_label: 'Division 2', min_aggregate: 9, max_aggregate: 33 },
                    { division_label: 'Division 3', min_aggregate: 34, max_aggregate: 46 },
                    { division_label: 'Division 4', min_aggregate: 47, max_aggregate: 59 },
                ];
            }

            container.innerHTML = divisions.map((division, index) => divisionRow(division, index)).join('');
            recalcDivisions();
        }

        function divisionRow(division, index) {
            return `
                <div class="grid grid-cols-12 gap-2 items-center mb-2" data-division-row>
                    <div class="col-span-4">
                        <input type="text" class="table-input division-label font-semibold" value="${escapeHtml(division.division_label || `Division ${index + 1}`)}">
                    </div>
                    <div class="col-span-3">
                        <input type="number" class="table-input division-min bg-gray-100" value="${escapeHtml(division.min_aggregate ?? 1)}" readonly>
                    </div>
                    <div class="col-span-3">
                        <input type="number" min="1" class="table-input division-max" value="${escapeHtml(division.max_aggregate ?? '')}">
                    </div>
                    <div class="col-span-2 text-center">
                        <button type="button" data-delete-division class="p-1 text-gray-400 hover:text-red-600 transition-colors" title="Delete">
                            <i class="ri-delete-bin-line text-lg"></i>
                        </button>
                    </div>
                </div>
            `;
        }

        function updateBandModalPointField() {
            const wrap = document.getElementById('band-point-wrap');
            const label = document.getElementById('band-point-label');

            if (levelUsesPoints(currentLevel)) {
                wrap.classList.remove('hidden');
                label.textContent = pointLabel(currentLevel);
            } else {
                wrap.classList.add('hidden');
            }
        }

        /* ---------------------------------------------------------------
           Collectors
        --------------------------------------------------------------- */

        function collectBands(includeEmpty = false) {
            const rows = [...document.querySelectorAll('#band-tbody tr[data-band-row]')];
            const usesPoints = levelUsesPoints(currentLevel);

            return rows.map(row => {
                const grade = row.querySelector('.band-grade')?.value.trim() || '';
                const min = row.querySelector('.band-min')?.value || '';
                const max = row.querySelector('.band-max')?.value || '';
                const points = usesPoints ? (row.querySelector('.band-points')?.value || '0') : '0';
                const descriptor = row.querySelector('.band-descriptor')?.value.trim() || '';

                return {
                    grade_label: grade,
                    min_score: min,
                    max_score: max,
                    point_worth: points,
                    descriptor: descriptor,
                };
            }).filter(band => includeEmpty || band.grade_label !== '' || band.min_score !== '');
        }

        function collectDivisions() {
            const rows = [...document.querySelectorAll('#division-container [data-division-row]')];

            return rows.map((row, index) => ({
                division_label: row.querySelector('.division-label')?.value.trim() || `Division ${index + 1}`,
                min_aggregate: row.querySelector('.division-min')?.value || '1',
                max_aggregate: row.querySelector('.division-max')?.value || '',
            }));
        }

        function storeCurrentLevelState() {
            gradingData[currentLevel].scheme.base_marks = document.getElementById('base-marks').value;
            gradingData[currentLevel].scheme.comments_mode = document.querySelector('input[name="comments_mode"]:checked')?.value || 'AUTO';
            gradingData[currentLevel].bands = collectBands(true);

            if (levelUsesDivisions(currentLevel)) {
                gradingData[currentLevel].divisions = collectDivisions();
            }
        }

        /* ---------------------------------------------------------------
           Divisions auto-start logic
        --------------------------------------------------------------- */

        function recalcDivisions() {
            const rows = [...document.querySelectorAll('#division-container [data-division-row]')];
            let previousMax = null;

            rows.forEach((row, index) => {
                const minInput = row.querySelector('.division-min');
                const maxInput = row.querySelector('.division-max');

                if (index === 0) {
                    if (!minInput.value || Number(minInput.value) < 1) {
                        minInput.value = 1;
                    }
                    previousMax = Number(minInput.value);
                } else {
                    const start = previousMax === null || isNaN(previousMax)
                        ? 1
                        : previousMax + 1;

                    minInput.value = start;
                }

                const maxVal = Number(maxInput.value);
                previousMax = isNaN(maxVal) ? Number(minInput.value) : maxVal;
            });
        }

        function addDivisionRow() {
            const container = document.getElementById('division-container');
            const rows = [...container.querySelectorAll('[data-division-row]')];

            let previousMax = 0;

            if (rows.length) {
                const lastRow = rows[rows.length - 1];
                const lastMax = Number(lastRow.querySelector('.division-max').value);
                const lastMin = Number(lastRow.querySelector('.division-min').value);
                previousMax = !isNaN(lastMax) ? lastMax : (!isNaN(lastMin) ? lastMin : 0);
            }

            const newDivision = {
                division_label: `Division ${rows.length + 1}`,
                min_aggregate: previousMax + 1,
                max_aggregate: previousMax + 10,
            };

            container.insertAdjacentHTML('beforeend', divisionRow(newDivision, rows.length));
            recalcDivisions();
        }

        /* ---------------------------------------------------------------
           Simulator
        --------------------------------------------------------------- */

        function simulate() {
            const raw = document.getElementById('sim-score').value;
            const base = Number(document.getElementById('base-marks').value || 100);
            const score = Number(raw);

            document.getElementById('sim-base').textContent = base > 0 ? base : 100;

            if (raw === '' || isNaN(score)) {
                document.getElementById('sim-percent').textContent = '—';
                document.getElementById('sim-grade').textContent = '—';
                document.getElementById('sim-descriptor').textContent = '';
                document.getElementById('sim-worth-wrap').classList.add('hidden');
                return;
            }

            const percent = base > 0 ? (score / base) * 100 : 0;
            document.getElementById('sim-percent').textContent = percent.toFixed(1) + '%';

            const bands = collectBands(true)
                .map(band => ({
                    grade_label: band.grade_label,
                    min_score: Number(band.min_score),
                    max_score: Number(band.max_score),
                    point_worth: Number(band.point_worth || 0),
                    descriptor: band.descriptor,
                }))
                .filter(band => band.grade_label !== '' && !isNaN(band.min_score) && !isNaN(band.max_score))
                .sort((a, b) => b.min_score - a.min_score);

            const match = bands.find(band => score >= band.min_score && score <= band.max_score);

            if (!match) {
                document.getElementById('sim-grade').textContent = 'No Grade';
                document.getElementById('sim-descriptor').textContent = 'Score does not fall inside any configured grade band.';
                document.getElementById('sim-worth-wrap').classList.add('hidden');
                return;
            }

            document.getElementById('sim-grade').textContent = match.grade_label;
            document.getElementById('sim-descriptor').textContent = match.descriptor || '';

            if (levelUsesPoints(currentLevel)) {
                document.getElementById('sim-worth-wrap').classList.remove('hidden');
                document.getElementById('sim-worth-label').textContent = currentLevel === 'PRIMARY'
                    ? 'Aggregate Point:'
                    : 'Worth:';
                document.getElementById('sim-worth').textContent = `${match.point_worth} Pts`;
            } else {
                document.getElementById('sim-worth-wrap').classList.add('hidden');
            }
        }

        let simDebounce;
        function debouncedSimulate() {
            clearTimeout(simDebounce);
            simDebounce = setTimeout(simulate, 200);
        }

        /* ---------------------------------------------------------------
           Add band modal
        --------------------------------------------------------------- */

        function openAddBandModal() {
            document.getElementById('band-form').reset();
            document.getElementById('band-error').classList.add('hidden');
            updateBandModalPointField();
            openModal('band-modal');
        }

        document.getElementById('band-form').addEventListener('submit', (e) => {
            e.preventDefault();

            const errorBox = document.getElementById('band-error');
            errorBox.classList.add('hidden');

            const grade = document.getElementById('band-grade').value.trim();
            const min = document.getElementById('band-min').value;
            const max = document.getElementById('band-max').value;
            const point = document.getElementById('band-point').value;
            const descriptor = document.getElementById('band-descriptor').value.trim();

            if (grade === '' || min === '' || max === '') {
                errorBox.textContent = 'Grade label, min score, and max score are required.';
                errorBox.classList.remove('hidden');
                return;
            }

            if (Number(max) < Number(min)) {
                errorBox.textContent = 'Max score cannot be less than min score.';
                errorBox.classList.remove('hidden');
                return;
            }

            const usesPoints = levelUsesPoints(currentLevel);

            const band = {
                grade_label: grade,
                min_score: min,
                max_score: max,
                point_worth: usesPoints ? point : 0,
                descriptor: descriptor,
            };

            const tbody = document.getElementById('band-tbody');
            const placeholder = tbody.querySelector('td[colspan]');

            if (placeholder) {
                placeholder.closest('tr').remove();
            }

            tbody.insertAdjacentHTML('beforeend', bandRow(band, usesPoints));

            closeModal('band-modal');
            simulate();
        });

        /* ---------------------------------------------------------------
           Save
        --------------------------------------------------------------- */

        async function saveGradingSystem(btn) {
            storeCurrentLevelState();

            const bands = collectBands(false);

            if (!bands.length) {
                toast('At least one grade band is required.', true);
                return;
            }

            for (let i = 0; i < bands.length; i++) {
                const band = bands[i];

                if (band.grade_label.trim() === '') {
                    toast(`Grade label is required on row ${i + 1}.`, true);
                    return;
                }

                if (band.min_score === '' || band.max_score === '') {
                    toast(`Min and max scores are required on row ${i + 1}.`, true);
                    return;
                }

                if (Number(band.max_score) < Number(band.min_score)) {
                    toast(`Max score cannot be less than min score on row ${i + 1}.`, true);
                    return;
                }
            }

            const fd = new FormData();
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('level', currentLevel);
            fd.append('base_marks', document.getElementById('base-marks').value);
            fd.append('comments_mode', document.querySelector('input[name="comments_mode"]:checked')?.value || 'AUTO');

            bands.forEach((band, index) => {
                fd.append(`bands[${index}][grade_label]`, band.grade_label.trim());
                fd.append(`bands[${index}][min_score]`, band.min_score);
                fd.append(`bands[${index}][max_score]`, band.max_score);
                fd.append(`bands[${index}][point_worth]`, levelUsesPoints(currentLevel) ? band.point_worth : 0);
                fd.append(`bands[${index}][descriptor]`, band.descriptor.trim());
            });

            if (levelUsesDivisions(currentLevel)) {
                const divisions = collectDivisions();

                for (let i = 0; i < divisions.length; i++) {
                    const division = divisions[i];

                    if (division.max_aggregate === '') {
                        toast(`End aggregate is required for ${division.division_label}.`, true);
                        return;
                    }
                }

                divisions.forEach((division, index) => {
                    fd.append(`divisions[${index}][division_label]`, division.division_label);
                    fd.append(`divisions[${index}][min_aggregate]`, division.min_aggregate);
                    fd.append(`divisions[${index}][max_aggregate]`, division.max_aggregate);
                });
            }

            const original = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = 'Saving...';

            const data = await api('save', { body: fd });

            btn.disabled = false;
            btn.innerHTML = original;

            if (!data.ok) {
                toast(data.error || 'Could not save grading system.', true);
                return;
            }

            toast(data.message || 'Grading system saved successfully.');
            await loadData();
        }

        /* ---------------------------------------------------------------
           Events
        --------------------------------------------------------------- */

        document.getElementById('target-level').addEventListener('change', function () {
            storeCurrentLevelState();
            currentLevel = this.value;
            renderLevel();
        });

        document.getElementById('base-marks').addEventListener('input', () => {
            const base = Number(document.getElementById('base-marks').value || 100);
            document.getElementById('band-scale-label').textContent = `Scale: ${base > 0 ? base : 100} Marks Max`;
            document.getElementById('sim-base').textContent = base > 0 ? base : 100;
            debouncedSimulate();
        });

        document.getElementById('sim-score').addEventListener('input', debouncedSimulate);

        document.getElementById('grade-bands-table').addEventListener('click', (e) => {
            const btn = e.target.closest('[data-delete-band]');
            if (!btn) return;

            btn.closest('tr').remove();
            simulate();
        });

        document.getElementById('grade-bands-table').addEventListener('input', debouncedSimulate);

        document.getElementById('division-container').addEventListener('input', (e) => {
            if (e.target.classList.contains('division-max') || e.target.classList.contains('division-min')) {
                recalcDivisions();
            }
        });

        document.getElementById('division-container').addEventListener('click', (e) => {
            const btn = e.target.closest('[data-delete-division]');
            if (!btn) return;

            btn.closest('[data-division-row]').remove();
            recalcDivisions();
        });

        document.addEventListener('DOMContentLoaded', loadData);
    </script>
</body>
</html>