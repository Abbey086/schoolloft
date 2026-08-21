<?php
declare(strict_types=1);

ini_set('display_errors', '1');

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
$today = date('Y-m-d');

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

function allowed_sessions(): array
{
    return ['MORNING', 'AFTERNOON'];
}

function ensure_attendance_tables(PDO $pdo): void
{
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS attendance_records (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                student_id INT UNSIGNED NOT NULL,
                class_id INT UNSIGNED NULL,
                stream_id INT UNSIGNED NULL,
                attendance_date DATE NOT NULL,
                session VARCHAR(20) NOT NULL DEFAULT 'MORNING',
                status VARCHAR(20) NOT NULL DEFAULT 'PRESENT',
                remarks TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_attendance_user_student_date_session (user_id, student_id, attendance_date, session),
                KEY idx_attendance_user_date (user_id, attendance_date),
                KEY idx_attendance_class (class_id),
                KEY idx_attendance_stream (stream_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (PDOException $e) {
        // Ignore if table already exists or DDL is restricted.
    }
}

ensure_attendance_tables($pdo);

/* =========================================================================
   AJAX ROUTER
========================================================================= */

$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {

    /* ---------------------------------------------------------------------
       META: classes + streams
    --------------------------------------------------------------------- */
    if ($action === 'meta') {
        $classes = [];
        $streams = [];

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
            'classes' => $classes,
            'streams' => $streams,
        ]);
    }

    /* ---------------------------------------------------------------------
       ROSTER: students + existing attendance
    --------------------------------------------------------------------- */
    if ($action === 'roster') {
        $classId = (int) ($_GET['class_id'] ?? 0);
        $streamId = (int) ($_GET['stream_id'] ?? 0);
        $attendanceDate = str_field($_GET, 'attendance_date');
        $session = strtoupper(str_field($_GET, 'session', 'MORNING'));

        if ($classId <= 0) {
            json_out(['ok' => false, 'error' => 'Please select a class.'], 422);
        }

        if ($attendanceDate === '' || !DateTime::createFromFormat('Y-m-d', $attendanceDate)) {
            json_out(['ok' => false, 'error' => 'Please select a valid date.'], 422);
        }

        if (!in_array($session, allowed_sessions(), true)) {
            json_out(['ok' => false, 'error' => 'Please select a valid session.'], 422);
        }

        $students = [];

        try {
            $sql = "
                SELECT id, first_name, middle_name, last_name, admission_number, stream_id
                FROM students
                WHERE user_id = ?
                  AND enrollment_status = 'ACTIVE'
                  AND class_id = ?
            ";

            $params = [$userId, $classId];

            if ($streamId > 0) {
                $sql .= " AND stream_id = ?";
                $params[] = $streamId;
            }

            $sql .= " ORDER BY first_name ASC, last_name ASC";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $students = [];
        }

        foreach ($students as &$student) {
            $student['full_name'] = trim(implode(' ', array_filter([
                $student['first_name'] ?? '',
                $student['middle_name'] ?? '',
                $student['last_name'] ?? '',
            ])));

            $student['status'] = 'PRESENT';
            $student['remarks'] = '';
        }
        unset($student);

        if (!empty($students)) {
            $studentIds = array_map(fn($s) => (int) $s['id'], $students);
            $placeholders = implode(',', array_fill(0, count($studentIds), '?'));

            try {
                $stmt = $pdo->prepare("
                    SELECT student_id, status, remarks
                    FROM attendance_records
                    WHERE user_id = ?
                      AND attendance_date = ?
                      AND session = ?
                      AND student_id IN ($placeholders)
                ");

                $params = array_merge([$userId, $attendanceDate, $session], $studentIds);
                $stmt->execute($params);

                $attendanceMap = [];
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $attendanceMap[(int) $row['student_id']] = $row;
                }

                foreach ($students as &$student) {
                    $sid = (int) $student['id'];

                    if (isset($attendanceMap[$sid])) {
                        $student['status'] = in_array($attendanceMap[$sid]['status'], ['PRESENT', 'ABSENT', 'LATE', 'EXCUSED'], true)
                            ? $attendanceMap[$sid]['status']
                            : 'PRESENT';

                        $student['remarks'] = (string) ($attendanceMap[$sid]['remarks'] ?? '');
                    }
                }
                unset($student);
            } catch (PDOException $e) {
                // No saved attendance yet.
            }
        }

        json_out([
            'ok' => true,
            'students' => $students,
        ]);
    }

    /* ---------------------------------------------------------------------
       SAVE ATTENDANCE
    --------------------------------------------------------------------- */
    if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $classId = (int) ($_POST['class_id'] ?? 0);
        $streamId = (int) ($_POST['stream_id'] ?? 0);
        $attendanceDate = str_field($_POST, 'attendance_date');
        $session = strtoupper(str_field($_POST, 'session', 'MORNING'));
        $entries = $_POST['entries'] ?? [];

        if ($classId <= 0) {
            json_out(['ok' => false, 'error' => 'Please select a class.'], 422);
        }

        if ($attendanceDate === '' || !DateTime::createFromFormat('Y-m-d', $attendanceDate)) {
            json_out(['ok' => false, 'error' => 'Please select a valid date.'], 422);
        }

        if (!in_array($session, allowed_sessions(), true)) {
            json_out(['ok' => false, 'error' => 'Please select a valid session.'], 422);
        }

        if (!is_array($entries) || empty($entries)) {
            json_out(['ok' => false, 'error' => 'No attendance entries found.'], 422);
        }

        /* Load valid students for this class/stream */
        $studentMap = [];

        try {
            $sql = "
                SELECT id, stream_id
                FROM students
                WHERE user_id = ?
                  AND enrollment_status = 'ACTIVE'
                  AND class_id = ?
            ";

            $params = [$userId, $classId];

            if ($streamId > 0) {
                $sql .= " AND stream_id = ?";
                $params[] = $streamId;
            }

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $studentMap[(int) $row['id']] = (int) $row['stream_id'];
            }
        } catch (PDOException $e) {
            $studentMap = [];
        }

        if (empty($studentMap)) {
            json_out(['ok' => false, 'error' => 'No active students found for this class selection.'], 422);
        }

        $stmt = $pdo->prepare("
            INSERT INTO attendance_records (
                user_id,
                student_id,
                class_id,
                stream_id,
                attendance_date,
                session,
                status,
                remarks
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                class_id = VALUES(class_id),
                stream_id = VALUES(stream_id),
                status = VALUES(status),
                remarks = VALUES(remarks)
        ");

        $saved = 0;

        try {
            $pdo->beginTransaction();

            foreach ($entries as $studentId => $entry) {
                $studentId = (int) $studentId;

                if (!isset($studentMap[$studentId])) {
                    continue;
                }

                if (!is_array($entry)) {
                    continue;
                }

                $status = strtoupper(trim((string) ($entry['status'] ?? '')));
                $remarks = trim((string) ($entry['remarks'] ?? ''));

                if (!in_array($status, ['PRESENT', 'ABSENT', 'LATE', 'EXCUSED'], true)) {
                    continue;
                }

                if ($remarks === '') {
                    $remarks = null;
                }

                $stmt->execute([
                    $userId,
                    $studentId,
                    $classId,
                    $studentMap[$studentId],
                    $attendanceDate,
                    $session,
                    $status,
                    $remarks,
                ]);

                $saved++;
            }

            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            json_out(['ok' => false, 'error' => 'Could not save attendance.'], 422);
        }

        if ($saved === 0) {
            json_out(['ok' => false, 'error' => 'No valid attendance entries were saved.'], 422);
        }

        json_out([
            'ok' => true,
            'message' => "Attendance saved for {$saved} student(s).",
            'saved' => $saved,
        ]);
    }

    /* ---------------------------------------------------------------------
       HISTORY
    --------------------------------------------------------------------- */
    if ($action === 'history') {
        $logs = [];

        try {
            $stmt = $pdo->prepare("
                SELECT
                    attendance_date,
                    session,
                    class_id,
                    stream_id,
                    COUNT(*) AS total,
                    SUM(CASE WHEN status = 'PRESENT' THEN 1 ELSE 0 END) AS present_count,
                    SUM(CASE WHEN status = 'ABSENT' THEN 1 ELSE 0 END) AS absent_count,
                    SUM(CASE WHEN status = 'LATE' THEN 1 ELSE 0 END) AS late_count,
                    SUM(CASE WHEN status = 'EXCUSED' THEN 1 ELSE 0 END) AS excused_count
                FROM attendance_records
                WHERE user_id = ?
                GROUP BY attendance_date, session, class_id, stream_id
                ORDER BY
                    attendance_date DESC,
                    CASE session
                        WHEN 'MORNING' THEN 1
                        WHEN 'AFTERNOON' THEN 2
                        ELSE 3
                    END
                LIMIT 100
            ");
            $stmt->execute([$userId]);
            $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $logs = [];
        }

        $classMap = [];
        $streamMap = [];

        try {
            $stmt = $pdo->prepare("SELECT id, name FROM classes WHERE user_id = ?");
            $stmt->execute([$userId]);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $classMap[(int) $row['id']] = $row['name'];
            }
        } catch (PDOException $e) {
            // Ignore.
        }

        try {
            $stmt = $pdo->prepare("SELECT id, name FROM class_streams WHERE user_id = ?");
            $stmt->execute([$userId]);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $streamMap[(int) $row['id']] = $row['name'];
            }
        } catch (PDOException $e) {
            // Ignore.
        }

        foreach ($logs as &$log) {
            $log['class_name'] = $classMap[(int) $log['class_id']] ?? null;
            $log['stream_name'] = $streamMap[(int) $log['stream_id']] ?? null;
        }
        unset($log);

        json_out([
            'ok' => true,
            'logs' => $logs,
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
    <title>School Loft - Attendance Records</title>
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

        .table-row-hover:hover {
            background-color: rgba(20, 184, 166, 0.05);
        }

        .stat-card {
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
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

        .attendance-radio {
            width: 1rem;
            height: 1rem;
            accent-color: #0d9488;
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
                    <span class="text-primary opacity-100">Attendance</span> Records
                </h2>
                <p class="text-sm text-gray-500 mt-1">Record daily attendance and analyze real-time class participation metrics</p>
            </div>

            <div class="flex items-center gap-2 self-start xl:self-auto">
                <button onclick="openHistoryModal()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-history-line text-base text-gray-500"></i> View History
                </button>

                <button onclick="saveAttendance(this)" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-save-3-line text-lg"></i> Save Attendance
                </button>
            </div>
        </div>

        <!-- Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
            <a href="students.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">View Students</a>
            <a href="add_student.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Add Student</a>
            <a href="houses.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Add Houses Management</a>
            <a href="attendance.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Attendance Logs</a>
            <a href="disciplinary.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Disciplinary</a>
            <a href="alumni.php" class="p-3 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Alumni Records</a>
        </nav>

        <!-- Filters -->
        <div class="bg-white p-4 rounded-t-lg shadow-sm border-t border-l border-r border-gray-200 animate-fade-in-up">
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                <div>
                    <label class="text-xs font-bold uppercase text-gray-500">Date</label>
                    <input type="date" id="filter-date" value="<?= $today ?>" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary mt-1">
                </div>

                <div>
                    <label class="text-xs font-bold uppercase text-gray-500">Class</label>
                    <select id="filter-class" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary mt-1">
                        <option value="">Select Class...</option>
                    </select>
                </div>

                <div>
                    <label class="text-xs font-bold uppercase text-gray-500">Stream</label>
                    <select id="filter-stream" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary mt-1">
                        <option value="">All Streams</option>
                    </select>
                </div>

                <div>
                    <label class="text-xs font-bold uppercase text-gray-500">Session / Period</label>
                    <select id="filter-session" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary mt-1">
                        <option value="MORNING">Morning Registration</option>
                        <option value="AFTERNOON">Afternoon Registration</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Real-Time Analysis -->
        <div class="bg-white border-l border-r border-gray-200 px-4 py-5 animate-fade-in-up">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div>
                    <h3 class="text-xs font-black uppercase text-gray-700">Real-Time Analysis</h3>
                    <div id="analysis-label" class="text-xs text-gray-500 mt-1">Select a class to begin</div>
                </div>

                <button onclick="resetAllPresent()" class="text-xs font-bold border border-gray-300 rounded px-3 py-2 bg-white hover:bg-gray-50 transition-colors flex items-center gap-1 self-start md:self-auto">
                    <i class="ri-refresh-line"></i> Reset All to Present
                </button>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-5 gap-3 mt-4">
                <div class="stat-card bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
                    <div class="text-[11px] font-bold uppercase text-gray-400">Total Enrolled</div>
                    <div class="text-2xl font-black text-gray-800 mt-0.5" id="stat-total">0</div>
                </div>

                <div class="stat-card bg-emerald-50 p-4 rounded-lg border border-emerald-200 shadow-sm">
                    <div class="text-[11px] font-bold uppercase text-emerald-700">Present</div>
                    <div class="text-2xl font-black text-emerald-700 mt-0.5">
                        <span id="stat-present">0</span>
                        <span class="text-xs font-bold text-emerald-600">(<span id="stat-present-pct">0%</span>)</span>
                    </div>
                </div>

                <div class="stat-card bg-red-50 p-4 rounded-lg border border-red-200 shadow-sm">
                    <div class="text-[11px] font-bold uppercase text-red-700">Absent</div>
                    <div class="text-2xl font-black text-red-700 mt-0.5">
                        <span id="stat-absent">0</span>
                        <span class="text-xs font-bold text-red-600">(<span id="stat-absent-pct">0%</span>)</span>
                    </div>
                </div>

                <div class="stat-card bg-amber-50 p-4 rounded-lg border border-amber-200 shadow-sm">
                    <div class="text-[11px] font-bold uppercase text-amber-700">Late</div>
                    <div class="text-2xl font-black text-amber-700 mt-0.5">
                        <span id="stat-late">0</span>
                        <span class="text-xs font-bold text-amber-600">(<span id="stat-late-pct">0%</span>)</span>
                    </div>
                </div>

                <div class="stat-card bg-blue-50 p-4 rounded-lg border border-blue-200 shadow-sm">
                    <div class="text-[11px] font-bold uppercase text-blue-700">Excused</div>
                    <div class="text-2xl font-black text-blue-700 mt-0.5">
                        <span id="stat-excused">0</span>
                        <span class="text-xs font-bold text-blue-600">(<span id="stat-excused-pct">0%</span>)</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Attendance Sheet -->
        <div class="bg-white rounded-b-lg shadow-sm border border-gray-200 overflow-hidden animate-fade-in-up">
            <div class="px-4 py-3 border-b border-gray-200 flex flex-wrap items-center justify-between gap-3">
                <div class="text-sm font-black uppercase text-gray-700">Attendance Sheet</div>
                <div id="sheet-meta" class="text-xs text-gray-500 font-bold">No class selected</div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-100 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                            <th class="py-3 px-4 w-12 text-center">#</th>
                            <th class="py-3 px-4 min-w-56">Student Name</th>
                            <th class="py-3 px-4 min-w-72">Status (Default: Present)</th>
                            <th class="py-3 px-4 min-w-64">Remarks / Reason</th>
                        </tr>
                    </thead>
                    <tbody id="attendance-tbody" class="divide-y divide-gray-200 text-gray-700">
                        <tr>
                            <td colspan="4" class="py-8 text-center text-gray-400 text-sm">Select a class to load students.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="bg-gray-50 border-t border-gray-200 p-4 flex flex-col md:flex-row md:items-center justify-between gap-3">
                <p class="text-xs text-gray-500">
                    <i class="ri-information-line"></i> Tip: Students are marked Present by default. Only change the status for absentees.
                </p>

                <button onclick="saveAttendance(this)" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm flex items-center gap-1.5 self-start md:self-auto">
                    <i class="ri-save-3-line"></i> Save Final Attendance
                </button>
            </div>
        </div>
    </main>

    <!-- Modal: Attendance History -->
    <div id="history-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-4xl overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white shrink-0">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-history-line"></i> Attendance History
                </h3>
                <button type="button" onclick="closeModal('history-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <div class="p-6 overflow-auto">
                <div class="overflow-x-auto border border-gray-200 rounded-lg">
                    <table class="w-full text-left border-collapse text-sm">
                        <thead>
                            <tr class="bg-gray-100 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                                <th class="py-3 px-4">Date</th>
                                <th class="py-3 px-4">Class</th>
                                <th class="py-3 px-4">Stream</th>
                                <th class="py-3 px-4">Session</th>
                                <th class="py-3 px-4 text-center">Total</th>
                                <th class="py-3 px-4 text-center">Present</th>
                                <th class="py-3 px-4 text-center">Absent</th>
                                <th class="py-3 px-4 text-center">Late</th>
                                <th class="py-3 px-4 text-center">Excused</th>
                                <th class="py-3 px-4 text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody id="history-tbody" class="divide-y divide-gray-200 text-gray-700">
                            <tr>
                                <td colspan="10" class="py-8 text-center text-gray-400 text-sm">Loading history&hellip;</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;

        let classes = [];
        let streams = [];
        let roster = [];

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

        function formatDate(iso) {
            if (!iso) return '—';
            const d = new Date(iso + 'T00:00:00');
            if (isNaN(d)) return escapeHtml(iso);
            return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
        }

        function sessionLabel(session) {
            return session === 'AFTERNOON' ? 'Afternoon Registration' : 'Morning Registration';
        }

        /* ---------------------------------------------------------------
           Meta / filters
        --------------------------------------------------------------- */

        async function loadMeta() {
            const data = await api('meta');

            if (!data.ok) {
                toast(data.error || 'Could not load classes.', true);
                return;
            }

            classes = data.classes;
            streams = data.streams;

            populateClassSelect();
        }

        function populateClassSelect() {
            const select = document.getElementById('filter-class');
            const current = select.value;

            select.innerHTML = '<option value="">Select Class...</option>' +
                classes.map(c => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');

            select.value = current;
        }

        function populateStreams(classId, selectedStreamId = '') {
            const select = document.getElementById('filter-stream');
            select.innerHTML = '<option value="">All Streams</option>';

            const selectedClass = classes.find(c => String(c.id) === String(classId));

            if (!selectedClass || String(selectedClass.no_stream) === '1') {
                select.disabled = true;
                select.value = '';
                return;
            }

            select.disabled = false;

            const classStreams = streams.filter(s => String(s.class_id) === String(classId));

            select.innerHTML += classStreams
                .map(s => `<option value="${s.id}">${escapeHtml(s.name)}</option>`)
                .join('');

            select.value = selectedStreamId;
        }

        /* ---------------------------------------------------------------
           Roster loading
        --------------------------------------------------------------- */

        async function loadRoster() {
            const classId = document.getElementById('filter-class').value;
            const streamId = document.getElementById('filter-stream').value;
            const attendanceDate = document.getElementById('filter-date').value;
            const session = document.getElementById('filter-session').value;

            if (!classId) {
                roster = [];
                renderRoster();
                updateAnalysis();
                document.getElementById('analysis-label').textContent = 'Select a class to begin';
                document.getElementById('sheet-meta').textContent = 'No class selected';
                return;
            }

            const query = `&class_id=${encodeURIComponent(classId)}&stream_id=${encodeURIComponent(streamId)}&attendance_date=${encodeURIComponent(attendanceDate)}&session=${encodeURIComponent(session)}`;
            const data = await api('roster', { query });

            if (!data.ok) {
                toast(data.error || 'Could not load students.', true);
                roster = [];
                renderRoster();
                updateAnalysis();
                return;
            }

            roster = data.students;
            renderRoster();
            updateAnalysis();
            updateHeaderLabels();
        }

        function updateHeaderLabels() {
            const classId = document.getElementById('filter-class').value;
            const streamId = document.getElementById('filter-stream').value;
            const attendanceDate = document.getElementById('filter-date').value;
            const session = document.getElementById('filter-session').value;

            const selectedClass = classes.find(c => String(c.id) === String(classId));
            const selectedStream = streams.find(s => String(s.id) === String(streamId));

            const label = [
                selectedClass ? selectedClass.name : 'No class',
                selectedStream ? selectedStream.name : null,
                formatDate(attendanceDate),
                sessionLabel(session)
            ].filter(Boolean).join(' • ');

            document.getElementById('analysis-label').textContent = label;
            document.getElementById('sheet-meta').textContent = label;
        }

        function renderRoster() {
            const tbody = document.getElementById('attendance-tbody');

            if (!roster.length) {
                tbody.innerHTML = '<tr><td colspan="4" class="py-8 text-center text-gray-400 text-sm">No active students found for this selection.</td></tr>';
                return;
            }

            tbody.innerHTML = roster.map((s, index) => {
                return `
                    <tr class="table-row-hover transition-colors">
                        <td class="py-3 px-4 text-center text-xs text-gray-400 font-bold">${index + 1}</td>

                        <td class="py-3 px-4">
                            <div class="font-bold text-gray-900">${escapeHtml(s.full_name)}</div>
                            <div class="text-xs text-gray-500 font-mono mt-0.5">${escapeHtml(s.admission_number)}</div>
                        </td>

                        <td class="py-3 px-4">
                            <div class="flex flex-wrap gap-4 text-xs font-semibold">
                                <label class="flex items-center gap-1.5 cursor-pointer">
                                    <input type="radio" name="status_${s.id}" value="PRESENT" class="attendance-radio" ${s.status === 'PRESENT' ? 'checked' : ''}>
                                    Present
                                </label>

                                <label class="flex items-center gap-1.5 cursor-pointer">
                                    <input type="radio" name="status_${s.id}" value="ABSENT" class="attendance-radio" ${s.status === 'ABSENT' ? 'checked' : ''}>
                                    Absent
                                </label>

                                <label class="flex items-center gap-1.5 cursor-pointer">
                                    <input type="radio" name="status_${s.id}" value="LATE" class="attendance-radio" ${s.status === 'LATE' ? 'checked' : ''}>
                                    Late
                                </label>

                                <label class="flex items-center gap-1.5 cursor-pointer">
                                    <input type="radio" name="status_${s.id}" value="EXCUSED" class="attendance-radio" ${s.status === 'EXCUSED' ? 'checked' : ''}>
                                    Excused
                                </label>
                            </div>
                        </td>

                        <td class="py-3 px-4">
                            <input
                                type="text"
                                id="remarks_${s.id}"
                                value="${escapeHtml(s.remarks || '')}"
                                class="w-full border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary"
                                placeholder="Optional remark / reason"
                            >
                        </td>
                    </tr>
                `;
            }).join('');
        }

        /* ---------------------------------------------------------------
           Real-time analysis
        --------------------------------------------------------------- */

        function updateAnalysis() {
            const total = roster.length;

            let counts = {
                PRESENT: 0,
                ABSENT: 0,
                LATE: 0,
                EXCUSED: 0
            };

            roster.forEach(student => {
                const checked = document.querySelector(`input[name="status_${student.id}"]:checked`);
                const status = checked ? checked.value : 'PRESENT';
                counts[status]++;
            });

            const pct = (n) => total ? Math.round((n / total) * 100) + '%' : '0%';

            document.getElementById('stat-total').textContent = total;
            document.getElementById('stat-present').textContent = counts.PRESENT;
            document.getElementById('stat-present-pct').textContent = pct(counts.PRESENT);
            document.getElementById('stat-absent').textContent = counts.ABSENT;
            document.getElementById('stat-absent-pct').textContent = pct(counts.ABSENT);
            document.getElementById('stat-late').textContent = counts.LATE;
            document.getElementById('stat-late-pct').textContent = pct(counts.LATE);
            document.getElementById('stat-excused').textContent = counts.EXCUSED;
            document.getElementById('stat-excused-pct').textContent = pct(counts.EXCUSED);
        }

        function resetAllPresent() {
            roster.forEach(student => {
                const present = document.querySelector(`input[name="status_${student.id}"][value="PRESENT"]`);
                if (present) present.checked = true;

                const remarks = document.getElementById(`remarks_${student.id}`);
                if (remarks) remarks.value = '';
            });

            updateAnalysis();
        }

        /* ---------------------------------------------------------------
           Save attendance
        --------------------------------------------------------------- */

        async function saveAttendance(btn) {
            if (!roster.length) {
                toast('Load a class roster first.', true);
                return;
            }

            const classId = document.getElementById('filter-class').value;
            const streamId = document.getElementById('filter-stream').value;
            const attendanceDate = document.getElementById('filter-date').value;
            const session = document.getElementById('filter-session').value;

            if (!classId) {
                toast('Please select a class.', true);
                return;
            }

            const fd = new FormData();
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('class_id', classId);
            fd.append('stream_id', streamId);
            fd.append('attendance_date', attendanceDate);
            fd.append('session', session);

            roster.forEach(student => {
                const checked = document.querySelector(`input[name="status_${student.id}"]:checked`);
                const remarks = document.getElementById(`remarks_${student.id}`);

                fd.append(`entries[${student.id}][status]`, checked ? checked.value : 'PRESENT');
                fd.append(`entries[${student.id}][remarks]`, remarks ? remarks.value : '');
            });

            const original = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = 'Saving...';

            const data = await api('save', { body: fd });

            btn.disabled = false;
            btn.innerHTML = original;

            if (!data.ok) {
                toast(data.error || 'Could not save attendance.', true);
                return;
            }

            toast(data.message || 'Attendance saved successfully.');
        }

        /* ---------------------------------------------------------------
           History
        --------------------------------------------------------------- */

        async function openHistoryModal() {
            openModal('history-modal');

            const tbody = document.getElementById('history-tbody');
            tbody.innerHTML = '<tr><td colspan="10" class="py-8 text-center text-gray-400 text-sm">Loading history&hellip;</td></tr>';

            const data = await api('history');

            if (!data.ok) {
                tbody.innerHTML = '<tr><td colspan="10" class="py-8 text-center text-red-400 text-sm">Could not load history.</td></tr>';
                return;
            }

            renderHistory(data.logs);
        }

        function renderHistory(logs) {
            const tbody = document.getElementById('history-tbody');

            if (!logs.length) {
                tbody.innerHTML = '<tr><td colspan="10" class="py-8 text-center text-gray-400 text-sm">No attendance history found yet.</td></tr>';
                return;
            }

            tbody.innerHTML = logs.map(log => {
                return `
                    <tr>
                        <td class="py-3 px-4 whitespace-nowrap">${escapeHtml(formatDate(log.attendance_date))}</td>
                        <td class="py-3 px-4">${escapeHtml(log.class_name || '—')}</td>
                        <td class="py-3 px-4">${escapeHtml(log.stream_name || '—')}</td>
                        <td class="py-3 px-4 whitespace-nowrap">${escapeHtml(sessionLabel(log.session))}</td>
                        <td class="py-3 px-4 text-center font-bold">${Number(log.total)}</td>
                        <td class="py-3 px-4 text-center text-emerald-600 font-bold">${Number(log.present_count)}</td>
                        <td class="py-3 px-4 text-center text-red-600 font-bold">${Number(log.absent_count)}</td>
                        <td class="py-3 px-4 text-center text-amber-600 font-bold">${Number(log.late_count)}</td>
                        <td class="py-3 px-4 text-center text-blue-600 font-bold">${Number(log.excused_count)}</td>
                        <td class="py-3 px-4 text-center">
                            <button
                                class="text-xs font-bold border border-gray-300 rounded px-2.5 py-1.5 bg-white hover:bg-gray-50 transition-colors"
                                data-date="${escapeHtml(log.attendance_date)}"
                                data-class="${escapeHtml(log.class_id || '')}"
                                data-stream="${escapeHtml(log.stream_id || '')}"
                                data-session="${escapeHtml(log.session)}"
                            >
                                Load
                            </button>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        document.getElementById('history-tbody').addEventListener('click', async (e) => {
            const btn = e.target.closest('button[data-date]');
            if (!btn) return;

            const date = btn.dataset.date;
            const classId = btn.dataset.class;
            const streamId = btn.dataset.stream;
            const session = btn.dataset.session;

            document.getElementById('filter-date').value = date;
            document.getElementById('filter-class').value = classId;
            populateStreams(classId, streamId);
            document.getElementById('filter-session').value = session;

            closeModal('history-modal');
            await loadRoster();
        });

        /* ---------------------------------------------------------------
           Events / init
        --------------------------------------------------------------- */

        document.getElementById('filter-class').addEventListener('change', async function () {
            populateStreams(this.value);
            await loadRoster();
        });

        document.getElementById('filter-stream').addEventListener('change', loadRoster);
        document.getElementById('filter-date').addEventListener('change', loadRoster);
        document.getElementById('filter-session').addEventListener('change', loadRoster);

        document.getElementById('attendance-tbody').addEventListener('change', (e) => {
            if (e.target.classList.contains('attendance-radio')) {
                updateAnalysis();
            }
        });

        document.addEventListener('DOMContentLoaded', async () => {
            await loadMeta();
            updateAnalysis();
        });
    </script>
</body>
</html>