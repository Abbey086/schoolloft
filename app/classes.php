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

function allowed_levels(): array
{
    return ['ALEVEL', 'OLEVEL', 'PRIMARY', 'NURSERY'];
}

function ensure_class_tables(PDO $pdo): void
{
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS classes (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                name VARCHAR(120) NOT NULL,
                academic_level VARCHAR(20) NOT NULL DEFAULT 'OLEVEL',
                no_stream TINYINT(1) NOT NULL DEFAULT 0,
                class_manager_id INT UNSIGNED NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_classes_user_name (user_id, name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS class_streams (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                class_id INT UNSIGNED NOT NULL,
                name VARCHAR(120) NOT NULL,
                teacher_id INT UNSIGNED NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_class_streams_user_class_name (user_id, class_id, name),
                KEY idx_class_streams_class (class_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (PDOException $e) {
        // Ignore if tables already exist or DDL is restricted.
    }
}

ensure_class_tables($pdo);

/* =========================================================================
   AJAX ROUTER
========================================================================= */

$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {

    /* ---------------------------------------------------------------------
       LIST: classes, streams, teachers
    --------------------------------------------------------------------- */
    if ($action === 'list') {
        try {
            $classStmt = $pdo->prepare("
                SELECT id, name, academic_level, no_stream, class_manager_id
                FROM classes
                WHERE user_id = ?
                ORDER BY name ASC
            ");
            $classStmt->execute([$userId]);
            $classes = $classStmt->fetchAll(PDO::FETCH_ASSOC);

            $streamStmt = $pdo->prepare("
                SELECT
                    s.id,
                    s.class_id,
                    s.name,
                    s.teacher_id,
                    c.name AS class_name
                FROM class_streams s
                JOIN classes c ON c.id = s.class_id AND c.user_id = s.user_id
                WHERE s.user_id = ?
                ORDER BY c.name ASC, s.name ASC
            ");
            $streamStmt->execute([$userId]);
            $streams = $streamStmt->fetchAll(PDO::FETCH_ASSOC);

            $teachers = [];
            try {
                $teacherStmt = $pdo->prepare("
                    SELECT id, full_name, job_title
                    FROM employees
                    WHERE user_id = ?
                    ORDER BY full_name ASC
                ");
                $teacherStmt->execute([$userId]);
                $teachers = $teacherStmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (PDOException $e) {
                $teachers = [];
            }

            $staffMap = [];
            foreach ($teachers as $teacher) {
                $staffMap[(int) $teacher['id']] = $teacher['full_name'];
            }

            $streamCounts = [];
            foreach ($streams as &$stream) {
                $stream['teacher_name'] = !empty($stream['teacher_id'])
                    ? ($staffMap[(int) $stream['teacher_id']] ?? null)
                    : null;

                $classId = (int) $stream['class_id'];
                $streamCounts[$classId] = ($streamCounts[$classId] ?? 0) + 1;
            }
            unset($stream);

            foreach ($classes as &$class) {
                $class['class_manager_name'] = !empty($class['class_manager_id'])
                    ? ($staffMap[(int) $class['class_manager_id']] ?? null)
                    : null;

                $class['stream_count'] = $streamCounts[(int) $class['id']] ?? 0;
            }
            unset($class);

            json_out([
                'ok' => true,
                'classes' => $classes,
                'streams' => $streams,
                'teachers' => $teachers,
            ]);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not load class data.'], 500);
        }
    }

    /* ---------------------------------------------------------------------
       GET ONE CLASS
    --------------------------------------------------------------------- */
    if ($action === 'get_class') {
        $id = (int) ($_GET['id'] ?? 0);

        try {
            $stmt = $pdo->prepare("
                SELECT id, name, academic_level, no_stream, class_manager_id
                FROM classes
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([$id, $userId]);
            $class = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$class) {
                json_out(['ok' => false, 'error' => 'Class not found.'], 404);
            }

            $countStmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM class_streams
                WHERE class_id = ? AND user_id = ?
            ");
            $countStmt->execute([$id, $userId]);
            $class['stream_count'] = (int) $countStmt->fetchColumn();

            $managerName = null;
            if (!empty($class['class_manager_id'])) {
                try {
                    $managerStmt = $pdo->prepare("
                        SELECT full_name
                        FROM employees
                        WHERE id = ? AND user_id = ?
                    ");
                    $managerStmt->execute([(int) $class['class_manager_id'], $userId]);
                    $managerName = $managerStmt->fetchColumn() ?: null;
                } catch (PDOException $e) {
                    $managerName = null;
                }
            }

            $class['class_manager_name'] = $managerName;

            json_out(['ok' => true, 'class' => $class]);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not load class.'], 500);
        }
    }

    /* ---------------------------------------------------------------------
       CREATE CLASS
    --------------------------------------------------------------------- */
    if ($action === 'create_class' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $name = str_field($_POST, 'name');
        $academicLevel = strtoupper(str_field($_POST, 'academic_level'));
        $noStream = filter_var($_POST['no_stream'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $classManagerId = ($_POST['class_manager_id'] ?? '') !== '' ? (int) $_POST['class_manager_id'] : null;

        if ($name === '') {
            json_out(['ok' => false, 'error' => 'Class name is required.'], 422);
        }

        if (!in_array($academicLevel, allowed_levels(), true)) {
            json_out(['ok' => false, 'error' => 'Please select a valid academic level.'], 422);
        }

        if (!$noStream) {
            $classManagerId = null;
        }

        if ($classManagerId !== null) {
            try {
                $check = $pdo->prepare("SELECT id FROM employees WHERE id = ? AND user_id = ?");
                $check->execute([$classManagerId, $userId]);
                if (!$check->fetchColumn()) {
                    json_out(['ok' => false, 'error' => 'Invalid class manager selected.'], 422);
                }
            } catch (PDOException $e) {
                json_out(['ok' => false, 'error' => 'Employee records are not available.'], 422);
            }
        }

        try {
            $stmt = $pdo->prepare("
                INSERT INTO classes (user_id, name, academic_level, no_stream, class_manager_id)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$userId, $name, $academicLevel, $noStream, $classManagerId]);

            json_out([
                'ok' => true,
                'message' => 'Class created successfully.',
                'class_id' => (int) $pdo->lastInsertId(),
            ]);
        } catch (PDOException $e) {
            $msg = $e->getCode() === '23000'
                ? 'That class name already exists.'
                : 'Could not create the class.';
            json_out(['ok' => false, 'error' => $msg], 422);
        }
    }

    /* ---------------------------------------------------------------------
       UPDATE CLASS
    --------------------------------------------------------------------- */
    if ($action === 'update_class' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);
        $name = str_field($_POST, 'name');
        $academicLevel = strtoupper(str_field($_POST, 'academic_level'));
        $noStream = filter_var($_POST['no_stream'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $classManagerId = ($_POST['class_manager_id'] ?? '') !== '' ? (int) $_POST['class_manager_id'] : null;

        if ($id <= 0) {
            json_out(['ok' => false, 'error' => 'Invalid class.'], 422);
        }

        if ($name === '') {
            json_out(['ok' => false, 'error' => 'Class name is required.'], 422);
        }

        if (!in_array($academicLevel, allowed_levels(), true)) {
            json_out(['ok' => false, 'error' => 'Please select a valid academic level.'], 422);
        }

        $own = $pdo->prepare("SELECT id FROM classes WHERE id = ? AND user_id = ?");
        $own->execute([$id, $userId]);
        if (!$own->fetchColumn()) {
            json_out(['ok' => false, 'error' => 'Class not found.'], 404);
        }

        if ($noStream) {
            $streamCountStmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM class_streams
                WHERE class_id = ? AND user_id = ?
            ");
            $streamCountStmt->execute([$id, $userId]);

            if ((int) $streamCountStmt->fetchColumn() > 0) {
                json_out([
                    'ok' => false,
                    'error' => 'This class has streams. Delete all streams before marking it as No Stream.',
                ], 422);
            }
        } else {
            $classManagerId = null;
        }

        if ($classManagerId !== null) {
            try {
                $check = $pdo->prepare("SELECT id FROM employees WHERE id = ? AND user_id = ?");
                $check->execute([$classManagerId, $userId]);
                if (!$check->fetchColumn()) {
                    json_out(['ok' => false, 'error' => 'Invalid class manager selected.'], 422);
                }
            } catch (PDOException $e) {
                json_out(['ok' => false, 'error' => 'Employee records are not available.'], 422);
            }
        }

        try {
            $stmt = $pdo->prepare("
                UPDATE classes
                SET name = ?, academic_level = ?, no_stream = ?, class_manager_id = ?
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([$name, $academicLevel, $noStream, $classManagerId, $id, $userId]);

            json_out(['ok' => true, 'message' => 'Class updated successfully.']);
        } catch (PDOException $e) {
            $msg = $e->getCode() === '23000'
                ? 'That class name already exists.'
                : 'Could not update the class.';
            json_out(['ok' => false, 'error' => $msg], 422);
        }
    }

    /* ---------------------------------------------------------------------
       DELETE CLASS
    --------------------------------------------------------------------- */
    if ($action === 'delete_class' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            json_out(['ok' => false, 'error' => 'Invalid class.'], 422);
        }

        $check = $pdo->prepare("SELECT id FROM classes WHERE id = ? AND user_id = ?");
        $check->execute([$id, $userId]);
        if (!$check->fetchColumn()) {
            json_out(['ok' => false, 'error' => 'Class not found.'], 404);
        }

        try {
            $pdo->beginTransaction();

            $deleteStreams = $pdo->prepare("
                DELETE FROM class_streams
                WHERE class_id = ? AND user_id = ?
            ");
            $deleteStreams->execute([$id, $userId]);

            $deleteClass = $pdo->prepare("
                DELETE FROM classes
                WHERE id = ? AND user_id = ?
            ");
            $deleteClass->execute([$id, $userId]);

            $pdo->commit();

            json_out(['ok' => true, 'message' => 'Class and its streams deleted successfully.']);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            json_out(['ok' => false, 'error' => 'Could not delete the class.'], 422);
        }
    }

    /* ---------------------------------------------------------------------
       CREATE STREAM
    --------------------------------------------------------------------- */
    if ($action === 'create_stream' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $classId = (int) ($_POST['class_id'] ?? 0);
        $name = str_field($_POST, 'name');

        if ($classId <= 0 || $name === '') {
            json_out(['ok' => false, 'error' => 'Class and stream name are required.'], 422);
        }

        $classStmt = $pdo->prepare("
            SELECT no_stream
            FROM classes
            WHERE id = ? AND user_id = ?
        ");
        $classStmt->execute([$classId, $userId]);
        $class = $classStmt->fetch(PDO::FETCH_ASSOC);

        if (!$class) {
            json_out(['ok' => false, 'error' => 'Invalid class selected.'], 422);
        }

        if ((int) $class['no_stream'] === 1) {
            json_out(['ok' => false, 'error' => 'This class is marked as No Stream and cannot have streams.'], 422);
        }

        try {
            $stmt = $pdo->prepare("
                INSERT INTO class_streams (user_id, class_id, name)
                VALUES (?, ?, ?)
            ");
            $stmt->execute([$userId, $classId, $name]);

            json_out([
                'ok' => true,
                'message' => 'Stream created successfully.',
                'stream_id' => (int) $pdo->lastInsertId(),
            ]);
        } catch (PDOException $e) {
            $msg = $e->getCode() === '23000'
                ? 'That stream name already exists in this class.'
                : 'Could not create the stream.';
            json_out(['ok' => false, 'error' => $msg], 422);
        }
    }

    /* ---------------------------------------------------------------------
       UPDATE STREAM
    --------------------------------------------------------------------- */
    if ($action === 'update_stream' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);
        $name = str_field($_POST, 'name');

        if ($id <= 0 || $name === '') {
            json_out(['ok' => false, 'error' => 'Stream name is required.'], 422);
        }

        $check = $pdo->prepare("SELECT id FROM class_streams WHERE id = ? AND user_id = ?");
        $check->execute([$id, $userId]);
        if (!$check->fetchColumn()) {
            json_out(['ok' => false, 'error' => 'Stream not found.'], 404);
        }

        try {
            $stmt = $pdo->prepare("
                UPDATE class_streams
                SET name = ?
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([$name, $id, $userId]);

            json_out(['ok' => true, 'message' => 'Stream updated successfully.']);
        } catch (PDOException $e) {
            $msg = $e->getCode() === '23000'
                ? 'That stream name already exists in this class.'
                : 'Could not update the stream.';
            json_out(['ok' => false, 'error' => $msg], 422);
        }
    }

    /* ---------------------------------------------------------------------
       DELETE STREAM
    --------------------------------------------------------------------- */
    if ($action === 'delete_stream' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            json_out(['ok' => false, 'error' => 'Invalid stream.'], 422);
        }

        $check = $pdo->prepare("SELECT id FROM class_streams WHERE id = ? AND user_id = ?");
        $check->execute([$id, $userId]);
        if (!$check->fetchColumn()) {
            json_out(['ok' => false, 'error' => 'Stream not found.'], 404);
        }

        try {
            $stmt = $pdo->prepare("
                DELETE FROM class_streams
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([$id, $userId]);

            json_out(['ok' => true, 'message' => 'Stream deleted successfully.']);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not delete the stream.'], 422);
        }
    }

    /* ---------------------------------------------------------------------
       ASSIGN TEACHER TO STREAM
    --------------------------------------------------------------------- */
    if ($action === 'assign_teacher' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $streamId = (int) ($_POST['stream_id'] ?? 0);
        $teacherId = ($_POST['teacher_id'] ?? '') !== '' ? (int) $_POST['teacher_id'] : null;

        if ($streamId <= 0) {
            json_out(['ok' => false, 'error' => 'Invalid stream.'], 422);
        }

        $check = $pdo->prepare("SELECT id FROM class_streams WHERE id = ? AND user_id = ?");
        $check->execute([$streamId, $userId]);
        if (!$check->fetchColumn()) {
            json_out(['ok' => false, 'error' => 'Stream not found.'], 404);
        }

        if ($teacherId !== null) {
            try {
                $checkTeacher = $pdo->prepare("SELECT id FROM employees WHERE id = ? AND user_id = ?");
                $checkTeacher->execute([$teacherId, $userId]);
                if (!$checkTeacher->fetchColumn()) {
                    json_out(['ok' => false, 'error' => 'Invalid teacher selected.'], 422);
                }
            } catch (PDOException $e) {
                json_out(['ok' => false, 'error' => 'Employee records are not available.'], 422);
            }
        }

        try {
            $stmt = $pdo->prepare("
                UPDATE class_streams
                SET teacher_id = ?
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([$teacherId, $streamId, $userId]);

            json_out(['ok' => true, 'message' => 'Teacher assignment saved.']);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not assign teacher.'], 422);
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
    <title>School Loft - Classes &amp; Streams</title>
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

        .form-input:disabled {
            opacity: 0.65;
            cursor: not-allowed;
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
        <!-- Header Section -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-4 animate-fade-in-up">
            <div>
                <h2 class="font-bold text-5xl md:text-6xl text-gray-400">
                    <span class="text-primary opacity-100">Classes</span> &amp; Streams
                </h2>
                <p class="text-sm text-gray-500 mt-1">Manage classes, streams, class managers, and stream teachers</p>
            </div>

            <div class="flex items-center gap-2 self-start sm:self-auto">
                <button onclick="openAddClassModal()" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-add-line text-lg"></i> Add New Class
                </button>

                <button onclick="openAddStreamModal()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-git-branch-line text-base text-gray-500"></i> Add New Stream
                </button>
            </div>
        </div>

        <!-- Academics Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
            <a href="academics.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Overview</a>
            <a href="classes.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Classes</a>
            <a href="subjects.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Subjects</a>
            <a href="exams.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Examinations</a>
            <a href="marks.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Marks Entries</a>
            <a href="reports.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Report Cards</a>
            <a href="grading.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Grading</a>
            <a href="promotion.php" class="p-3 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Promotions</a>
        </nav>

        <!-- Classes / Streams Container -->
        <div id="classes-container" class="space-y-6 animate-fade-in-up">
            Loading classes&hellip;
        </div>
    </main>

    <!-- Modal: Add / Edit Class -->
    <div id="class-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2" id="class-modal-title">
                    <i class="ri-add-line"></i> Add New Class
                </h3>
                <button type="button" onclick="closeModal('class-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <form id="class-form" class="p-6 overflow-y-auto">
                <?= $csrfField ?>
                <input type="hidden" name="id" id="class-id" value="">

                <div id="class-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <div class="form-group">
                    <label class="form-label">Class Name *</label>
                    <input type="text" name="name" id="class-name" required class="form-input" placeholder="e.g. Senior 1">
                </div>

                <div class="form-group">
                    <label class="form-label">Academic Level *</label>
                    <select name="academic_level" id="class-level" required class="form-input">
                        <option value="">Select Academic Level...</option>
                        <option value="ALEVEL">A-Level</option>
                        <option value="OLEVEL">O-Level</option>
                        <option value="PRIMARY">Primary</option>
                        <option value="NURSERY">Nursery</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="flex items-center gap-2 text-sm font-medium text-gray-700 cursor-pointer">
                        <input
                            type="checkbox"
                            name="no_stream"
                            id="class-no-stream"
                            value="1"
                            onchange="toggleClassManagerState()"
                            class="rounded text-primary focus:ring-primary h-4 w-4"
                        >
                        No Stream
                    </label>
                    <p id="class-no-stream-note" class="text-xs text-gray-500 mt-1">
                        Check this if the class does not have streams. Only no-stream classes can have a class manager.
                    </p>
                </div>

                <div class="form-group">
                    <label class="form-label">Class Manager/Teacher</label>
                    <select name="class_manager_id" id="class-manager-select" class="form-input" disabled>
                        <option value="">Select Staff Member...</option>
                    </select>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-100">
                    <button type="button" onclick="closeModal('class-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="class-submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Create Class</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Delete Class -->
    <div id="delete-class-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md overflow-hidden animate-fade-in-up">
            <div class="bg-red-600 px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-delete-bin-line"></i> Confirm Delete
                </h3>
                <button type="button" onclick="closeModal('delete-class-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <form id="delete-class-form" class="p-6">
                <?= $csrfField ?>
                <input type="hidden" name="id" id="delete-class-id" value="">

                <div id="delete-class-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <p class="text-sm text-gray-600">
                    Are you sure you want to delete
                    <span id="delete-class-label" class="font-bold text-gray-900"></span>?
                    This will also delete all streams under this class.
                </p>

                <div class="flex justify-end gap-3 pt-5 border-t border-gray-100 mt-5">
                    <button type="button" onclick="closeModal('delete-class-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="delete-class-submit" class="px-5 py-2 bg-red-600 text-white rounded text-sm font-bold hover:bg-red-700 transition-colors shadow-sm">Delete</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Add New Stream -->
    <div id="add-stream-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-git-branch-line"></i> Add New Stream
                </h3>
                <button type="button" onclick="closeModal('add-stream-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <form id="add-stream-form" class="p-6 overflow-y-auto">
                <?= $csrfField ?>

                <div id="add-stream-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <div class="form-group">
                    <label class="form-label">Select Class *</label>
                    <select name="class_id" id="add-stream-class" required class="form-input">
                        <option value="">Select Class...</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Stream Name *</label>
                    <input type="text" name="name" required class="form-input" placeholder="e.g. Stream A (North)">
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-100">
                    <button type="button" onclick="closeModal('add-stream-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="add-stream-submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Create Stream</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Assign Class Teacher -->
    <div id="assign-teacher-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-user-star-line"></i> Assign Class Teacher
                </h3>
                <button type="button" onclick="closeModal('assign-teacher-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <form id="assign-teacher-form" class="p-6 overflow-y-auto">
                <?= $csrfField ?>
                <input type="hidden" name="stream_id" id="assign-stream-id" value="">

                <div id="assign-teacher-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <div class="mb-4 text-sm text-gray-600">
                    Stream: <span id="assign-stream-label" class="font-bold text-gray-800"></span>
                </div>

                <div class="form-group">
                    <label class="form-label">Select Teacher *</label>
                    <select name="teacher_id" id="assign-teacher-select" class="form-input">
                        <option value="">No teacher assigned</option>
                    </select>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-100">
                    <button type="button" onclick="closeModal('assign-teacher-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="assign-teacher-submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Save Assignment</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Edit Stream Details -->
    <div id="edit-stream-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-edit-line"></i> Edit Stream Details
                </h3>
                <button type="button" onclick="closeModal('edit-stream-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <form id="edit-stream-form" class="p-6 overflow-y-auto">
                <?= $csrfField ?>
                <input type="hidden" name="id" id="edit-stream-id" value="">

                <div id="edit-stream-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <div class="form-group">
                    <label class="form-label">Stream Name *</label>
                    <input type="text" name="name" id="edit-stream-name" required class="form-input">
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-100">
                    <button type="button" onclick="closeModal('edit-stream-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="edit-stream-submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Update</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Confirm Delete Stream -->
    <div id="delete-stream-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md overflow-hidden animate-fade-in-up">
            <div class="bg-red-600 px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-delete-bin-line"></i> Confirm Delete
                </h3>
                <button type="button" onclick="closeModal('delete-stream-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <form id="delete-stream-form" class="p-6">
                <?= $csrfField ?>
                <input type="hidden" name="id" id="delete-stream-id" value="">

                <div id="delete-stream-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <p class="text-sm text-gray-600">
                    Are you sure you want to delete
                    <span id="delete-stream-label" class="font-bold text-gray-900"></span>?
                </p>

                <div class="flex justify-end gap-3 pt-5 border-t border-gray-100 mt-5">
                    <button type="button" onclick="closeModal('delete-stream-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="delete-stream-submit" class="px-5 py-2 bg-red-600 text-white rounded text-sm font-bold hover:bg-red-700 transition-colors shadow-sm">Delete</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;

        let classes = [];
        let streams = [];
        let teachers = [];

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

        async function postForm(action, form, errorId, btnId) {
            const errorBox = document.getElementById(errorId);
            const btn = document.getElementById(btnId);

            errorBox.classList.add('hidden');

            const fd = new FormData(form);
            const original = btn.innerHTML;

            btn.disabled = true;
            btn.innerHTML = 'Saving...';

            const data = await api(action, { body: fd });

            btn.disabled = false;
            btn.innerHTML = original;

            if (!data.ok) {
                errorBox.textContent = data.error || 'Could not save.';
                errorBox.classList.remove('hidden');
                return null;
            }

            return data;
        }

        function levelLabel(level) {
            const map = {
                ALEVEL: 'A-Level',
                OLEVEL: 'O-Level',
                PRIMARY: 'Primary',
                NURSERY: 'Nursery'
            };
            return map[level] || level;
        }

        function isNoStream(c) {
            return String(c.no_stream) === '1' || c.no_stream === true;
        }

        function findClass(id) {
            return classes.find(c => String(c.id) === String(id));
        }

        function findStream(id) {
            return streams.find(s => String(s.id) === String(id));
        }

        /* ---------------------------------------------------------------
           Data loading
        --------------------------------------------------------------- */

        async function loadData() {
            const data = await api('list');

            if (!data.ok) {
                toast(data.error || 'Could not load classes.', true);
                return;
            }

            classes = data.classes;
            streams = data.streams;
            teachers = data.teachers;

            renderClasses();
            populateSelects();
        }

        function populateSelects() {
            const eligibleClasses = classes.filter(c => !isNoStream(c));

            const classSelect = document.getElementById('add-stream-class');
            const currentClass = classSelect.value;
            classSelect.innerHTML = '<option value="">Select Class...</option>' +
                eligibleClasses.map(c => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');
            if (currentClass) classSelect.value = currentClass;

            const staffOptions = teachers.map(t => {
                const title = t.job_title ? ` — ${escapeHtml(t.job_title)}` : '';
                return `<option value="${t.id}">${escapeHtml(t.full_name)}${title}</option>`;
            }).join('');

            const managerSelect = document.getElementById('class-manager-select');
            const currentManager = managerSelect.value;
            managerSelect.innerHTML = '<option value="">Select Staff Member...</option>' + staffOptions;
            managerSelect.value = currentManager;

            const teacherSelect = document.getElementById('assign-teacher-select');
            teacherSelect.innerHTML = '<option value="">No teacher assigned</option>' + staffOptions;
        }

        /* ---------------------------------------------------------------
           Rendering
        --------------------------------------------------------------- */

        function renderClasses() {
            const container = document.getElementById('classes-container');

            if (!classes.length) {
                container.innerHTML = `
                    <div class="bg-white border border-dashed border-gray-300 rounded-lg p-10 text-center text-gray-500 text-sm">
                        No classes yet. Click “Add New Class” to create your first class.
                    </div>
                `;
                return;
            }

            container.innerHTML = classes.map(classCard).join('');
        }

        function classCard(c) {
            const classStreams = streams.filter(s => String(s.class_id) === String(c.id));
            const noStream = isNoStream(c);
            const streamCount = classStreams.length;

            let bodyHtml = '';

            if (noStream) {
                bodyHtml = noStreamBlock(c);
            } else if (streamCount) {
                bodyHtml = `
                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                        ${classStreams.map(streamCard).join('')}
                    </div>
                `;
            } else {
                bodyHtml = emptyStreamBlock(c);
            }

            return `
                <section class="bg-white rounded-lg border border-gray-200 shadow-sm overflow-hidden">
                    <div class="px-5 py-4 border-b border-gray-200 bg-gray-50">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-start gap-3">
                                <button
                                    type="button"
                                    onclick="toggleClassStreams(${c.id})"
                                    class="mt-1 w-8 h-8 rounded border border-gray-300 bg-white hover:bg-gray-50 text-gray-600 flex items-center justify-center transition-colors"
                                    title="Toggle streams"
                                >
                                    <i id="class-caret-${c.id}" class="ri-arrow-down-s-line"></i>
                                </button>

                                <div>
                                    <h3 class="font-bold text-xl text-gray-800">${escapeHtml(c.name)}</h3>
                                    <p class="text-xs font-bold uppercase text-primary mt-0.5">${escapeHtml(levelLabel(c.academic_level))}</p>
                                    <p class="text-xs text-gray-500 mt-1">
                                        ${
                                            noStream
                                                ? `No Stream • Class Manager: ${escapeHtml(c.class_manager_name || 'Not assigned')}`
                                                : `Streams (${streamCount})`
                                        }
                                    </p>
                                </div>
                            </div>

                            <div class="flex flex-wrap gap-2 text-xs">
                                ${!noStream ? `<button type="button" onclick="openAddStreamModal(${c.id})" class="px-2.5 py-1.5 rounded border border-gray-300 text-gray-700 hover:bg-gray-50 transition-colors">Add Stream</button>` : ''}
                                <button type="button" onclick="openEditClassModal(${c.id})" class="px-2.5 py-1.5 rounded border border-gray-300 text-gray-700 hover:bg-gray-50 transition-colors">Edit Class</button>
                                <button type="button" onclick="openDeleteClassModal(${c.id})" class="px-2.5 py-1.5 rounded border border-red-200 text-red-600 hover:bg-red-50 transition-colors">Delete Class</button>
                            </div>
                        </div>
                    </div>

                    <div id="class-streams-${c.id}" class="p-5">
                        ${bodyHtml}
                    </div>
                </section>
            `;
        }

        function noStreamBlock(c) {
            return `
                <div class="border border-dashed border-gray-300 rounded-lg p-6 text-center text-sm text-gray-500">
                    This class has no streams.
                    <div class="mt-2 font-semibold text-gray-700">
                        Class Manager: ${escapeHtml(c.class_manager_name || 'Not assigned')}
                    </div>
                </div>
            `;
        }

        function emptyStreamBlock(c) {
            return `
                <div class="border border-dashed border-gray-300 rounded-lg p-6 text-center text-sm text-gray-500">
                    No streams in this class yet.
                    <div class="mt-3">
                        <button
                            type="button"
                            onclick="openAddStreamModal(${c.id})"
                            class="px-3 py-2 bg-primary text-white rounded text-xs font-bold hover:bg-primary-dark transition-colors"
                        >
                            Add Stream
                        </button>
                    </div>
                </div>
            `;
        }

        function streamCard(s) {
            const teacher = s.teacher_name ? escapeHtml(s.teacher_name) : 'Not assigned';

            return `
                <div class="border border-gray-200 rounded-lg p-4 bg-white shadow-sm flex flex-col justify-between gap-4">
                    <div>
                        <h4 class="font-bold text-gray-800">${escapeHtml(s.name)}</h4>
                        <p class="text-xs text-gray-500 mt-1"><i class="ri-user-line"></i> Teacher: ${teacher}</p>
                    </div>

                    <div class="flex flex-wrap gap-2 text-xs">
                        <a href="roster.php?stream=${encodeURIComponent(s.id)}" class="px-2.5 py-1.5 rounded border border-gray-300 text-gray-700 hover:bg-gray-50 transition-colors">
                            View Class Roster
                        </a>

                        <button type="button" onclick="openAssignTeacherModal(${s.id})" class="px-2.5 py-1.5 rounded border border-gray-300 text-gray-700 hover:bg-gray-50 transition-colors">
                            Assign Teacher
                        </button>

                        <button type="button" onclick="openEditStreamModal(${s.id})" class="px-2.5 py-1.5 rounded border border-gray-300 text-gray-700 hover:bg-gray-50 transition-colors">
                            Edit Stream
                        </button>

                        <button type="button" onclick="openDeleteStreamModal(${s.id})" class="px-2.5 py-1.5 rounded border border-red-200 text-red-600 hover:bg-red-50 transition-colors">
                            Delete Stream
                        </button>
                    </div>
                </div>
            `;
        }

        function toggleClassStreams(classId) {
            const body = document.getElementById(`class-streams-${classId}`);
            const icon = document.getElementById(`class-caret-${classId}`);

            if (!body || !icon) return;

            body.classList.toggle('hidden');
            icon.classList.toggle('ri-arrow-down-s-line');
            icon.classList.toggle('ri-arrow-right-s-line');
        }

        /* ---------------------------------------------------------------
           Class modal logic
        --------------------------------------------------------------- */

        function toggleClassManagerState() {
            const checkbox = document.getElementById('class-no-stream');
            const managerSelect = document.getElementById('class-manager-select');

            const enabled = checkbox.checked && !checkbox.disabled;
            managerSelect.disabled = !enabled;

            if (!enabled) {
                managerSelect.value = '';
            }
        }

        function openAddClassModal() {
            const form = document.getElementById('class-form');
            form.reset();

            populateSelects();

            document.getElementById('class-id').value = '';
            document.getElementById('class-modal-title').innerHTML = '<i class="ri-add-line"></i> Add New Class';
            document.getElementById('class-submit').textContent = 'Create Class';
            document.getElementById('class-error').classList.add('hidden');

            const noStreamCheckbox = document.getElementById('class-no-stream');
            noStreamCheckbox.disabled = false;
            noStreamCheckbox.checked = false;

            document.getElementById('class-no-stream-note').textContent =
                'Check this if the class does not have streams. Only no-stream classes can have a class manager.';

            toggleClassManagerState();

            openModal('class-modal');
        }

        function openEditClassModal(id) {
            const c = findClass(id);
            if (!c) return;

            const form = document.getElementById('class-form');
            form.reset();

            populateSelects();

            document.getElementById('class-id').value = c.id;
            document.getElementById('class-modal-title').innerHTML = '<i class="ri-edit-line"></i> Edit Class';
            document.getElementById('class-submit').textContent = 'Update Class';
            document.getElementById('class-error').classList.add('hidden');

            document.getElementById('class-name').value = c.name;
            document.getElementById('class-level').value = c.academic_level;

            const noStreamCheckbox = document.getElementById('class-no-stream');
            const note = document.getElementById('class-no-stream-note');
            const managerSelect = document.getElementById('class-manager-select');

            const streamCount = streams.filter(s => String(s.class_id) === String(c.id)).length;

            if (streamCount > 0) {
                noStreamCheckbox.disabled = true;
                noStreamCheckbox.checked = false;
                note.textContent = 'This class has streams. Delete all streams before marking it as No Stream.';
            } else {
                noStreamCheckbox.disabled = false;
                noStreamCheckbox.checked = isNoStream(c);
                note.textContent = 'Check this if the class does not have streams. Only no-stream classes can have a class manager.';
            }

            toggleClassManagerState();

            if (noStreamCheckbox.checked && c.class_manager_id) {
                managerSelect.value = c.class_manager_id;
            }

            openModal('class-modal');
        }

        function openDeleteClassModal(id) {
            const c = findClass(id);
            if (!c) return;

            document.getElementById('delete-class-id').value = c.id;
            document.getElementById('delete-class-label').textContent = c.name;
            document.getElementById('delete-class-error').classList.add('hidden');

            openModal('delete-class-modal');
        }

        /* ---------------------------------------------------------------
           Stream modal logic
        --------------------------------------------------------------- */

        function openAddStreamModal(classId = '') {
            const eligibleClasses = classes.filter(c => !isNoStream(c));

            if (!eligibleClasses.length) {
                toast('No stream-enabled classes available. Create a class without No Stream first.', true);
                return;
            }

            const form = document.getElementById('add-stream-form');
            form.reset();

            document.getElementById('add-stream-error').classList.add('hidden');
            populateSelects();

            if (classId) {
                document.getElementById('add-stream-class').value = classId;
            }

            openModal('add-stream-modal');
        }

        function openAssignTeacherModal(streamId) {
            const stream = findStream(streamId);
            if (!stream) return;

            document.getElementById('assign-stream-id').value = stream.id;
            document.getElementById('assign-stream-label').textContent = `${stream.class_name} — ${stream.name}`;
            document.getElementById('assign-teacher-error').classList.add('hidden');

            populateSelects();

            document.getElementById('assign-teacher-select').value = stream.teacher_id || '';

            openModal('assign-teacher-modal');
        }

        function openEditStreamModal(streamId) {
            const stream = findStream(streamId);
            if (!stream) return;

            document.getElementById('edit-stream-id').value = stream.id;
            document.getElementById('edit-stream-name').value = stream.name;
            document.getElementById('edit-stream-error').classList.add('hidden');

            openModal('edit-stream-modal');
        }

        function openDeleteStreamModal(streamId) {
            const stream = findStream(streamId);
            if (!stream) return;

            document.getElementById('delete-stream-id').value = stream.id;
            document.getElementById('delete-stream-label').textContent = stream.name;
            document.getElementById('delete-stream-error').classList.add('hidden');

            openModal('delete-stream-modal');
        }

        /* ---------------------------------------------------------------
           Form submissions
        --------------------------------------------------------------- */

        document.getElementById('class-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const form = e.currentTarget;

            const id = document.getElementById('class-id').value;
            const action = id ? 'update_class' : 'create_class';

            const data = await postForm(
                action,
                form,
                'class-error',
                'class-submit'
            );

            if (data) {
                toast(data.message || 'Class saved successfully.');
                closeModal('class-modal');
                form.reset();
                await loadData();
            }
        });

        document.getElementById('delete-class-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const form = e.currentTarget;

            const data = await postForm(
                'delete_class',
                form,
                'delete-class-error',
                'delete-class-submit'
            );

            if (data) {
                toast(data.message || 'Class deleted successfully.');
                closeModal('delete-class-modal');
                form.reset();
                await loadData();
            }
        });

        document.getElementById('add-stream-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const form = e.currentTarget;

            const data = await postForm(
                'create_stream',
                form,
                'add-stream-error',
                'add-stream-submit'
            );

            if (data) {
                toast(data.message || 'Stream created successfully.');
                closeModal('add-stream-modal');
                form.reset();
                await loadData();
            }
        });

        document.getElementById('assign-teacher-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const form = e.currentTarget;

            const data = await postForm(
                'assign_teacher',
                form,
                'assign-teacher-error',
                'assign-teacher-submit'
            );

            if (data) {
                toast(data.message || 'Teacher assignment saved.');
                closeModal('assign-teacher-modal');
                form.reset();
                await loadData();
            }
        });

        document.getElementById('edit-stream-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const form = e.currentTarget;

            const data = await postForm(
                'update_stream',
                form,
                'edit-stream-error',
                'edit-stream-submit'
            );

            if (data) {
                toast(data.message || 'Stream updated successfully.');
                closeModal('edit-stream-modal');
                form.reset();
                await loadData();
            }
        });

        document.getElementById('delete-stream-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const form = e.currentTarget;

            const data = await postForm(
                'delete_stream',
                form,
                'delete-stream-error',
                'delete-stream-submit'
            );

            if (data) {
                toast(data.message || 'Stream deleted successfully.');
                closeModal('delete-stream-modal');
                form.reset();
                await loadData();
            }
        });

        /* ---------------------------------------------------------------
           Init
        --------------------------------------------------------------- */

        document.addEventListener('DOMContentLoaded', loadData);
    </script>
</body>
</html>