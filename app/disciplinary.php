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

function valid_incident_time(string $time): bool
{
    return DateTime::createFromFormat('H:i', $time) !== false
        || DateTime::createFromFormat('H:i:s', $time) !== false;
}

function ensure_disciplinary_tables(PDO $pdo): void
{
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS disciplinary_records (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                student_id INT UNSIGNED NOT NULL,
                incident_date DATE NOT NULL,
                incident_time TIME NULL,
                category VARCHAR(150) NOT NULL,
                severity VARCHAR(20) NOT NULL DEFAULT 'MINOR',
                description TEXT NOT NULL,
                action_taken TEXT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
                notify_parents TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_disciplinary_user_date (user_id, incident_date),
                KEY idx_disciplinary_student (student_id),
                KEY idx_disciplinary_status (status),
                KEY idx_disciplinary_severity (severity)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (PDOException $e) {
        // Ignore if table already exists or DDL is restricted.
    }
}

ensure_disciplinary_tables($pdo);

/* =========================================================================
   AJAX ROUTER
========================================================================= */

$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {

    /* ---------------------------------------------------------------------
       LIST RECORDS + STUDENTS + STATS
    --------------------------------------------------------------------- */
    if ($action === 'list') {
        $records = [];
        $students = [];

        try {
            $stmt = $pdo->prepare("
                SELECT *
                FROM disciplinary_records
                WHERE user_id = ?
                ORDER BY incident_date DESC, incident_time DESC, id DESC
            ");
            $stmt->execute([$userId]);
            $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $records = [];
        }

        $studentMap = [];
        $classMap = [];

        try {
            $stmt = $pdo->prepare("
                SELECT id, name
                FROM classes
                WHERE user_id = ?
            ");
            $stmt->execute([$userId]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $classMap[(int) $row['id']] = $row['name'];
            }
        } catch (PDOException $e) {
            $classMap = [];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT id, first_name, middle_name, last_name, admission_number, class_id
                FROM students
                WHERE user_id = ?
                ORDER BY first_name ASC, last_name ASC
            ");
            $stmt->execute([$userId]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $sid = (int) $row['id'];

                $fullName = trim(implode(' ', array_filter([
                    $row['first_name'] ?? '',
                    $row['middle_name'] ?? '',
                    $row['last_name'] ?? '',
                ])));

                $studentMap[$sid] = [
                    'id' => $sid,
                    'full_name' => $fullName,
                    'admission_number' => $row['admission_number'] ?? '',
                    'class_id' => $row['class_id'] !== null ? (int) $row['class_id'] : null,
                ];
            }
        } catch (PDOException $e) {
            $studentMap = [];
        }

        foreach ($studentMap as $sid => $student) {
            $students[] = [
                'id' => $sid,
                'full_name' => $student['full_name'],
                'admission_number' => $student['admission_number'],
                'class_name' => $student['class_id'] !== null
                    ? ($classMap[$student['class_id']] ?? null)
                    : null,
            ];
        }

        usort($students, fn($a, $b) => strcasecmp($a['full_name'], $b['full_name']));

        foreach ($records as &$record) {
            $sid = (int) $record['student_id'];

            $record['full_name'] = $studentMap[$sid]['full_name'] ?? 'Unknown Student';
            $record['admission_number'] = $studentMap[$sid]['admission_number'] ?? null;
            $record['class_name'] = isset($studentMap[$sid]) && $studentMap[$sid]['class_id'] !== null
                ? ($classMap[$studentMap[$sid]['class_id']] ?? null)
                : null;
        }
        unset($record);

        $total = count($records);
        $pending = 0;
        $resolved = 0;
        $activeSuspensions = 0;

        foreach ($records as $record) {
            if ($record['status'] === 'PENDING') {
                $pending++;

                if ($record['severity'] === 'CRITICAL') {
                    $activeSuspensions++;
                }
            }

            if ($record['status'] === 'RESOLVED') {
                $resolved++;
            }
        }

        json_out([
            'ok' => true,
            'records' => $records,
            'students' => $students,
            'stats' => [
                'total' => $total,
                'pending' => $pending,
                'resolved' => $resolved,
                'active_suspensions' => $activeSuspensions,
            ],
        ]);
    }

    /* ---------------------------------------------------------------------
       CREATE / UPDATE INCIDENT
    --------------------------------------------------------------------- */
    if (($action === 'create' || $action === 'update') && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);
        $studentId = (int) ($_POST['student_id'] ?? 0);
        $incidentDate = str_field($_POST, 'incident_date');
        $incidentTime = str_field($_POST, 'incident_time');
        $category = str_field($_POST, 'category');
        $severity = strtoupper(str_field($_POST, 'severity'));
        $description = str_field($_POST, 'description');
        $actionTaken = str_field($_POST, 'action_taken') !== '' ? str_field($_POST, 'action_taken') : null;
        $status = strtoupper(str_field($_POST, 'status', 'PENDING'));
        $notifyParents = isset($_POST['notify_parents']) ? 1 : 0;

        $errors = [];

        if ($studentId <= 0) {
            $errors[] = 'Please select a student.';
        }

        if ($incidentDate === '' || !DateTime::createFromFormat('Y-m-d', $incidentDate)) {
            $errors[] = 'A valid incident date is required.';
        }

        if ($incidentTime !== '' && !valid_incident_time($incidentTime)) {
            $errors[] = 'Incident time is invalid.';
        }

        if ($category === '') {
            $errors[] = 'Offense category is required.';
        }

        if (!in_array($severity, ['MINOR', 'MAJOR', 'CRITICAL'], true)) {
            $errors[] = 'Please select a valid severity level.';
        }

        if ($description === '') {
            $errors[] = 'Detailed description is required.';
        }

        if (!in_array($status, ['PENDING', 'RESOLVED'], true)) {
            $status = 'PENDING';
        }

        if ($errors) {
            json_out(['ok' => false, 'error' => implode(' ', $errors)], 422);
        }

        if ($incidentTime === '') {
            $incidentTime = null;
        }

        try {
            $stmt = $pdo->prepare("SELECT id FROM students WHERE id = ? AND user_id = ?");
            $stmt->execute([$studentId, $userId]);

            if (!$stmt->fetchColumn()) {
                json_out(['ok' => false, 'error' => 'Invalid student selected.'], 422);
            }
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Student records are not available.'], 422);
        }

        try {
            if ($action === 'create') {
                $stmt = $pdo->prepare("
                    INSERT INTO disciplinary_records (
                        user_id,
                        student_id,
                        incident_date,
                        incident_time,
                        category,
                        severity,
                        description,
                        action_taken,
                        status,
                        notify_parents
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $userId,
                    $studentId,
                    $incidentDate,
                    $incidentTime,
                    $category,
                    $severity,
                    $description,
                    $actionTaken,
                    $status,
                    $notifyParents,
                ]);

                json_out([
                    'ok' => true,
                    'message' => 'Disciplinary incident logged successfully.',
                    'incident_id' => (int) $pdo->lastInsertId(),
                ]);
            } else {
                if ($id <= 0) {
                    json_out(['ok' => false, 'error' => 'Missing incident id.'], 422);
                }

                $own = $pdo->prepare("SELECT id FROM disciplinary_records WHERE id = ? AND user_id = ?");
                $own->execute([$id, $userId]);

                if (!$own->fetchColumn()) {
                    json_out(['ok' => false, 'error' => 'Incident not found.'], 404);
                }

                $stmt = $pdo->prepare("
                    UPDATE disciplinary_records SET
                        student_id = ?,
                        incident_date = ?,
                        incident_time = ?,
                        category = ?,
                        severity = ?,
                        description = ?,
                        action_taken = ?,
                        status = ?,
                        notify_parents = ?
                    WHERE id = ? AND user_id = ?
                ");

                $stmt->execute([
                    $studentId,
                    $incidentDate,
                    $incidentTime,
                    $category,
                    $severity,
                    $description,
                    $actionTaken,
                    $status,
                    $notifyParents,
                    $id,
                    $userId,
                ]);

                json_out(['ok' => true, 'message' => 'Disciplinary incident updated successfully.']);
            }
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not save the disciplinary record.'], 422);
        }
    }

    /* ---------------------------------------------------------------------
       RESOLVE INCIDENT
    --------------------------------------------------------------------- */
    if ($action === 'resolve' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            json_out(['ok' => false, 'error' => 'Invalid incident.'], 422);
        }

        $own = $pdo->prepare("SELECT id FROM disciplinary_records WHERE id = ? AND user_id = ?");
        $own->execute([$id, $userId]);

        if (!$own->fetchColumn()) {
            json_out(['ok' => false, 'error' => 'Incident not found.'], 404);
        }

        try {
            $stmt = $pdo->prepare("
                UPDATE disciplinary_records
                SET status = 'RESOLVED'
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([$id, $userId]);

            json_out(['ok' => true, 'message' => 'Incident marked as resolved.']);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not resolve incident.'], 422);
        }
    }

    /* ---------------------------------------------------------------------
       DELETE INCIDENT
    --------------------------------------------------------------------- */
    if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id = (int) ($_POST['id'] ?? 0);

        if ($id <= 0) {
            json_out(['ok' => false, 'error' => 'Invalid incident.'], 422);
        }

        $own = $pdo->prepare("SELECT id FROM disciplinary_records WHERE id = ? AND user_id = ?");
        $own->execute([$id, $userId]);

        if (!$own->fetchColumn()) {
            json_out(['ok' => false, 'error' => 'Incident not found.'], 404);
        }

        try {
            $stmt = $pdo->prepare("DELETE FROM disciplinary_records WHERE id = ? AND user_id = ?");
            $stmt->execute([$id, $userId]);

            json_out(['ok' => true, 'message' => 'Disciplinary record deleted.']);
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not delete disciplinary record.'], 422);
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
    <title>School Loft - Disciplinary Records</title>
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
                    <span class="text-primary opacity-100">Disciplinary</span> Records
                </h2>
                <p class="text-sm text-gray-500 mt-1">Track student infractions, manage disciplinary actions, and monitor behavioral patterns</p>
            </div>

            <div class="flex items-center gap-2 self-start xl:self-auto">
                <button onclick="exportCSV()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-4 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-file-download-line text-base text-gray-500"></i> Export Report
                </button>

                <button onclick="openAddModal()" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-add-line text-lg"></i> Log Incident
                </button>
            </div>
        </div>

        <!-- Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
            <a href="students.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">View Students</a>
            <a href="add_student.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Add Student</a>
            <a href="houses.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Houses Management</a>
            <a href="attendance.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Attendance Logs</a>
            <a href="disciplinary.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Disciplinary</a>
            <a href="alumni.php" class="p-3 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Alumni Records</a>
        </nav>

        <!-- Stats -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6 animate-fade-in-up">
            <div class="stat-card bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
                <div class="text-xs text-gray-500 font-bold uppercase mb-1">Total Incidents (Term)</div>
                <div class="text-2xl font-black text-gray-800" id="stat-total">0</div>
            </div>

            <div class="stat-card bg-amber-50 p-4 rounded-lg border border-amber-200 shadow-sm">
                <div class="text-xs text-amber-700 font-bold uppercase mb-1">Pending Reviews</div>
                <div class="text-2xl font-black text-amber-700" id="stat-pending">0</div>
            </div>

            <div class="stat-card bg-red-50 p-4 rounded-lg border border-red-200 shadow-sm">
                <div class="text-xs text-red-700 font-bold uppercase mb-1">Active Suspensions</div>
                <div class="text-2xl font-black text-red-700" id="stat-suspensions">0</div>
            </div>

            <div class="stat-card bg-emerald-50 p-4 rounded-lg border border-emerald-200 shadow-sm">
                <div class="text-xs text-emerald-700 font-bold uppercase mb-1">Resolved Cases</div>
                <div class="text-2xl font-black text-emerald-700" id="stat-resolved">0</div>
            </div>
        </div>

        <!-- Filters -->
        <div class="bg-white p-4 rounded-t-lg shadow-sm border-t border-l border-r border-gray-200 animate-fade-in-up">
            <div class="flex flex-col xl:flex-row gap-3 xl:items-center">
                <div class="flex-1 relative">
                    <i class="ri-search-line absolute left-3 top-2.5 text-gray-400"></i>
                    <input
                        type="text"
                        id="search-input"
                        placeholder="Search by student, admission number, offense, category, or action taken..."
                        class="w-full pl-9 pr-4 py-2 border rounded text-sm bg-gray-50 focus:outline-none focus:border-primary"
                    >
                </div>

                <div class="grid grid-cols-2 md:grid-cols-4 gap-2 xl:w-auto">
                    <select id="filter-category" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                        <option value="">All Categories</option>
                    </select>

                    <select id="filter-severity" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                        <option value="">All Severities</option>
                        <option value="MINOR">Minor</option>
                        <option value="MAJOR">Major</option>
                        <option value="CRITICAL">Critical</option>
                    </select>

                    <select id="filter-status" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                        <option value="">All Statuses</option>
                        <option value="PENDING">Pending</option>
                        <option value="RESOLVED">Resolved</option>
                    </select>

                    <button onclick="showAll()" class="px-3 py-2 border rounded text-sm bg-white hover:bg-gray-50 transition-colors">Show All</button>
                </div>
            </div>
        </div>

        <!-- Table -->
        <div class="bg-white rounded-b-lg shadow-sm border border-gray-200 overflow-hidden animate-fade-in-up">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-100 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                            <th class="py-3 px-4 w-36">Date</th>
                            <th class="py-3 px-4 min-w-56">Student Details</th>
                            <th class="py-3 px-4 min-w-72">Offense Details</th>
                            <th class="py-3 px-4 w-28">Severity</th>
                            <th class="py-3 px-4 w-28">Status</th>
                            <th class="py-3 px-4 w-32 text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="disciplinary-tbody" class="divide-y divide-gray-200 text-gray-700">
                        <tr>
                            <td colspan="6" class="py-8 text-center text-gray-400 text-sm">Loading disciplinary records&hellip;</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="bg-gray-50 border-t border-gray-200 p-4 flex flex-wrap items-center justify-between gap-3 text-xs text-gray-500">
                <div id="pagination-summary">Showing 0 of 0 disciplinary records</div>
                <div class="flex items-center gap-1" id="pagination-controls"></div>
            </div>
        </div>
    </main>

    <!-- Modal: Add / Edit Incident -->
    <div id="incident-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-2xl overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white shrink-0">
                <h3 class="font-bold text-lg flex items-center gap-2" id="incident-modal-title">
                    <i class="ri-add-line"></i> Log Disciplinary Incident
                </h3>
                <button type="button" onclick="closeModal('incident-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <form id="incident-form" class="p-6 overflow-y-auto">
                <?= $csrfField ?>
                <input type="hidden" name="id" id="f-id" value="">

                <div id="incident-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="form-group md:col-span-2">
                        <label class="form-label">Student Name / ID *</label>
                        <select name="student_id" id="f-student_id" required class="form-input">
                            <option value="">Select Student...</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Date of Incident *</label>
                        <input type="date" name="incident_date" id="f-incident_date" required class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Time of Incident</label>
                        <input type="time" name="incident_time" id="f-incident_time" class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Offense Category *</label>
                        <select name="category" id="f-category" required class="form-input">
                            <option value="">Select Category...</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Severity Level *</label>
                        <select name="severity" id="f-severity" required class="form-input">
                            <option value="MINOR">Minor (Warning / Light Duty)</option>
                            <option value="MAJOR">Major (Parent Summons / Heavy Duty)</option>
                            <option value="CRITICAL">Critical (Suspension / Expulsion Board)</option>
                        </select>
                    </div>

                    <div class="form-group md:col-span-2">
                        <label class="form-label">Detailed Description of Incident *</label>
                        <textarea name="description" id="f-description" rows="4" required class="form-input" placeholder="Describe what happened, where, and any witnesses..."></textarea>
                    </div>

                    <div class="form-group md:col-span-2">
                        <label class="form-label">Immediate Action Taken (Optional)</label>
                        <textarea name="action_taken" id="f-action_taken" rows="2" class="form-input" placeholder="e.g. Student was sent to the principal, parent was called..."></textarea>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Case Status</label>
                        <select name="status" id="f-status" class="form-input">
                            <option value="PENDING">Pending</option>
                            <option value="RESOLVED">Resolved</option>
                        </select>
                    </div>

                    <div class="form-group flex items-end pb-1">
                        <label class="flex items-center gap-2 text-sm text-gray-700 font-medium cursor-pointer">
                            <input type="checkbox" name="notify_parents" id="f-notify_parents" class="rounded text-primary focus:ring-primary h-4 w-4">
                            Notify parents/guardians automatically via SMS
                        </label>
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-100 mt-2">
                    <button type="button" onclick="closeModal('incident-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="incident-submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Save Incident</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: View Incident -->
    <div id="view-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-lg overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white shrink-0">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-file-list-3-line"></i> Incident Dossier
                </h3>
                <button type="button" onclick="closeModal('view-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <div class="p-6 overflow-y-auto space-y-3 text-sm" id="view-modal-body"></div>

            <div class="px-6 pb-6 flex flex-wrap justify-end gap-3">
                <button type="button" onclick="closeModal('view-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Close</button>
                <button type="button" id="view-resolve-btn" class="px-4 py-2 bg-emerald-600 text-white rounded text-sm font-bold hover:bg-emerald-700 transition-colors shadow-sm">Mark Resolved</button>
                <button type="button" id="view-edit-btn" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Edit Incident</button>
            </div>
        </div>
    </div>

    <!-- Modal: Delete Incident -->
    <div id="delete-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md overflow-hidden animate-fade-in-up">
            <div class="bg-red-600 px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2">
                    <i class="ri-delete-bin-line"></i> Confirm Delete
                </h3>
                <button type="button" onclick="closeModal('delete-modal')" class="text-white hover:text-gray-200 transition-colors">
                    <i class="ri-close-line text-xl"></i>
                </button>
            </div>

            <form id="delete-form" class="p-6">
                <?= $csrfField ?>
                <input type="hidden" name="id" id="delete-id" value="">

                <div id="delete-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <p class="text-sm text-gray-600">
                    Are you sure you want to delete this disciplinary record for
                    <span id="delete-label" class="font-bold text-gray-900"></span>?
                    This action cannot be undone.
                </p>

                <div class="flex justify-end gap-3 pt-5 border-t border-gray-100 mt-5">
                    <button type="button" onclick="closeModal('delete-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="delete-submit" class="px-5 py-2 bg-red-600 text-white rounded text-sm font-bold hover:bg-red-700 transition-colors shadow-sm">Delete</button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/fuse.js/7.0.0/fuse.min.js"></script>
    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;

        let records = [];
        let students = [];
        let fuse = null;

        let currentPage = 1;
        const PAGE_SIZE = 10;
        let lastFilteredList = [];

        const DEFAULT_CATEGORIES = [
            'Truancy / Absenteeism',
            'Persistent Lateness',
            'Improper Uniform',
            'Insubordination / Disrespect',
            'Vandalism / Property Damage',
            'Fighting / Altercation',
            'Substance Abuse',
            'Other'
        ];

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

        function formatDate(iso) {
            if (!iso) return '—';
            const d = new Date(iso + 'T00:00:00');
            if (isNaN(d)) return escapeHtml(iso);
            return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
        }

        function formatTime(time) {
            if (!time) return '';

            const parts = String(time).split(':');
            let h = parseInt(parts[0], 10);
            const m = parts[1] || '00';

            if (isNaN(h)) return escapeHtml(time);

            const suffix = h >= 12 ? 'PM' : 'AM';
            h = h % 12;
            if (h === 0) h = 12;

            return `${String(h).padStart(2, '0')}:${m} ${suffix}`;
        }

        function severityBadge(severity) {
            const map = {
                MINOR: 'bg-gray-100 text-gray-600 border-gray-200',
                MAJOR: 'bg-amber-50 text-amber-700 border-amber-200',
                CRITICAL: 'bg-red-50 text-red-700 border-red-200'
            };

            const cls = map[severity] || map.MINOR;
            const label = severity.charAt(0) + severity.slice(1).toLowerCase();

            return `<span class="inline-flex items-center px-2.5 py-1 rounded-full border text-[11px] font-bold uppercase ${cls}">${escapeHtml(label)}</span>`;
        }

        function statusBadge(status) {
            if (status === 'RESOLVED') {
                return '<span class="inline-flex items-center px-2.5 py-1 rounded-full border bg-emerald-50 text-emerald-700 border-emerald-200 text-[11px] font-bold uppercase">Resolved</span>';
            }

            return '<span class="inline-flex items-center px-2.5 py-1 rounded-full border bg-amber-50 text-amber-700 border-amber-200 text-[11px] font-bold uppercase">Pending</span>';
        }

        function findRecord(id) {
            return records.find(r => String(r.id) === String(id));
        }

        /* ---------------------------------------------------------------
           Data loading
        --------------------------------------------------------------- */

        async function loadData() {
            const data = await api('list');

            if (!data.ok) {
                toast(data.error || 'Could not load disciplinary records.', true);
                return;
            }

            records = data.records;
            students = data.students;

            renderStats(data.stats);
            populateStudentSelect();
            populateCategorySelects();

            fuse = new Fuse(records, {
                keys: [
                    'full_name',
                    'admission_number',
                    'class_name',
                    'category',
                    'description',
                    'action_taken',
                    'severity',
                    'status'
                ],
                threshold: 0.35,
                ignoreLocation: true,
            });

            applyFilters();
        }

        function renderStats(stats) {
            document.getElementById('stat-total').textContent = stats.total || 0;
            document.getElementById('stat-pending').textContent = stats.pending || 0;
            document.getElementById('stat-suspensions').textContent = stats.active_suspensions || 0;
            document.getElementById('stat-resolved').textContent = stats.resolved || 0;
        }

        function populateStudentSelect() {
            const select = document.getElementById('f-student_id');
            const current = select.value;

            select.innerHTML = '<option value="">Select Student...</option>' +
                students.map(s => {
                    const className = s.class_name ? ` — ${s.class_name}` : '';
                    return `<option value="${s.id}">${escapeHtml(s.full_name)} (${escapeHtml(s.admission_number)})${escapeHtml(className)}</option>`;
                }).join('');

            select.value = current;
        }

        function populateCategorySelects() {
            const existing = records.map(r => r.category).filter(Boolean);
            const allCategories = [...new Set([...DEFAULT_CATEGORIES, ...existing])].sort();

            const filterCategory = document.getElementById('filter-category');
            const currentFilter = filterCategory.value;

            filterCategory.innerHTML = '<option value="">All Categories</option>' +
                allCategories.map(c => `<option value="${escapeHtml(c)}">${escapeHtml(c)}</option>`).join('');

            filterCategory.value = currentFilter;

            const formCategory = document.getElementById('f-category');
            const currentForm = formCategory.value;

            formCategory.innerHTML = '<option value="">Select Category...</option>' +
                allCategories.map(c => `<option value="${escapeHtml(c)}">${escapeHtml(c)}</option>`).join('');

            formCategory.value = currentForm;
        }

        /* ---------------------------------------------------------------
           Filtering / search / pagination
        --------------------------------------------------------------- */

        function applyFilters() {
            const term = document.getElementById('search-input').value.trim();
            const category = document.getElementById('filter-category').value;
            const severity = document.getElementById('filter-severity').value;
            const status = document.getElementById('filter-status').value;

            let list = term
                ? fuse.search(term).map(r => r.item)
                : records.slice();

            if (category) {
                list = list.filter(r => r.category === category);
            }

            if (severity) {
                list = list.filter(r => r.severity === severity);
            }

            if (status) {
                list = list.filter(r => r.status === status);
            }

            currentPage = 1;
            renderResults(list);
        }

        let debounceTimer;
        function debouncedApplyFilters() {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(applyFilters, 250);
        }

        function showAll() {
            document.getElementById('search-input').value = '';
            document.getElementById('filter-category').value = '';
            document.getElementById('filter-severity').value = '';
            document.getElementById('filter-status').value = '';
            applyFilters();
        }

        function renderResults(list) {
            lastFilteredList = list;

            const totalPages = Math.max(1, Math.ceil(list.length / PAGE_SIZE));
            currentPage = Math.min(currentPage, totalPages);

            const start = (currentPage - 1) * PAGE_SIZE;
            const pageItems = list.slice(start, start + PAGE_SIZE);

            renderTable(pageItems);
            renderPagination(list.length, totalPages);
        }

        function renderTable(items) {
            const tbody = document.getElementById('disciplinary-tbody');

            if (!items.length) {
                tbody.innerHTML = '<tr><td colspan="6" class="py-8 text-center text-gray-400 text-sm">No disciplinary records match your search or filters.</td></tr>';
                return;
            }

            tbody.innerHTML = items.map(r => {
                const resolveBtn = r.status === 'PENDING'
                    ? `<button onclick="resolveRecord(${r.id})" class="p-1 text-gray-400 hover:text-emerald-600 transition-colors" title="Mark Resolved"><i class="ri-check-line text-lg"></i></button>`
                    : '';

                return `
                    <tr class="table-row-hover transition-colors">
                        <td class="py-3 px-4">
                            <div class="font-bold text-gray-800">${escapeHtml(formatDate(r.incident_date))}</div>
                            <div class="text-xs text-gray-400 mt-0.5">${escapeHtml(formatTime(r.incident_time))}</div>
                        </td>

                        <td class="py-3 px-4">
                            <div class="font-bold text-gray-900">${escapeHtml(r.full_name)}</div>
                            <div class="text-xs text-gray-500 mt-0.5">${escapeHtml(r.admission_number || '—')} • ${escapeHtml(r.class_name || 'No class')}</div>
                        </td>

                        <td class="py-3 px-4">
                            <div class="font-semibold text-gray-800">${escapeHtml(r.category)}</div>
                            <div class="text-xs text-gray-500 mt-1 line-clamp-2">${escapeHtml(r.description)}</div>
                        </td>

                        <td class="py-3 px-4">${severityBadge(r.severity)}</td>
                        <td class="py-3 px-4">${statusBadge(r.status)}</td>

                        <td class="py-3 px-4">
                            <div class="flex items-center justify-center gap-1">
                                <button onclick="openView(${r.id})" class="p-1 text-gray-400 hover:text-primary transition-colors" title="View"><i class="ri-eye-line text-lg"></i></button>
                                <button onclick="openEdit(${r.id})" class="p-1 text-gray-400 hover:text-primary transition-colors" title="Edit"><i class="ri-edit-line text-lg"></i></button>
                                ${resolveBtn}
                                <button onclick="openDelete(${r.id})" class="p-1 text-gray-400 hover:text-red-600 transition-colors" title="Delete"><i class="ri-delete-bin-line text-lg"></i></button>
                            </div>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function renderPagination(total, totalPages) {
            const start = total === 0 ? 0 : (currentPage - 1) * PAGE_SIZE + 1;
            const end = Math.min(currentPage * PAGE_SIZE, total);

            document.getElementById('pagination-summary').textContent = `Showing ${start} to ${end} of ${total} disciplinary records`;

            const controls = document.getElementById('pagination-controls');

            let html = `<button class="px-2 py-1 border rounded bg-white hover:bg-gray-100 disabled:opacity-50" ${currentPage === 1 ? 'disabled' : ''} onclick="goToPage(${currentPage - 1})">&laquo; Prev</button>`;

            const maxButtons = 5;
            let from = Math.max(1, currentPage - Math.floor(maxButtons / 2));
            let to = Math.min(totalPages, from + maxButtons - 1);
            from = Math.max(1, to - maxButtons + 1);

            for (let p = from; p <= to; p++) {
                html += `<button class="px-2 py-1 border rounded ${p === currentPage ? 'bg-primary text-white' : 'bg-white hover:bg-gray-100'}" onclick="goToPage(${p})">${p}</button>`;
            }

            html += `<button class="px-2 py-1 border rounded bg-white hover:bg-gray-100 disabled:opacity-50" ${currentPage === totalPages ? 'disabled' : ''} onclick="goToPage(${currentPage + 1})">Next &raquo;</button>`;

            controls.innerHTML = html;
        }

        function goToPage(page) {
            currentPage = page;
            renderResults(lastFilteredList);
        }

        /* ---------------------------------------------------------------
           Add / Edit modal
        --------------------------------------------------------------- */

        function resetForm() {
            const form = document.getElementById('incident-form');
            form.reset();

            document.getElementById('incident-error').classList.add('hidden');
            document.getElementById('f-id').value = '';
            document.getElementById('f-status').value = 'PENDING';
        }

        function openAddModal() {
            resetForm();

            document.getElementById('incident-modal-title').innerHTML = '<i class="ri-add-line"></i> Log Disciplinary Incident';
            document.getElementById('incident-submit').textContent = 'Save Incident';

            document.getElementById('f-incident_date').value = new Date().toISOString().split('T')[0];
            document.getElementById('f-incident_time').value = new Date().toTimeString().slice(0, 5);

            if (!students.length) {
                toast('No students found. Add students first.', true);
            }

            openModal('incident-modal');
        }

        function openEdit(id) {
            const r = findRecord(id);
            if (!r) return;

            resetForm();

            document.getElementById('incident-modal-title').innerHTML = '<i class="ri-edit-line"></i> Edit Disciplinary Incident';
            document.getElementById('incident-submit').textContent = 'Update Incident';

            document.getElementById('f-id').value = r.id;
            document.getElementById('f-student_id').value = r.student_id;
            document.getElementById('f-incident_date').value = r.incident_date;
            document.getElementById('f-incident_time').value = r.incident_time || '';
            document.getElementById('f-category').value = r.category;
            document.getElementById('f-severity').value = r.severity;
            document.getElementById('f-description').value = r.description;
            document.getElementById('f-action_taken').value = r.action_taken || '';
            document.getElementById('f-status').value = r.status;
            document.getElementById('f-notify_parents').checked = Number(r.notify_parents) === 1;

            openModal('incident-modal');
        }

        document.getElementById('incident-form').addEventListener('submit', async (e) => {
            e.preventDefault();

            const form = e.currentTarget;
            const errorBox = document.getElementById('incident-error');
            const btn = document.getElementById('incident-submit');

            errorBox.classList.add('hidden');

            const fd = new FormData(form);
            const action = document.getElementById('f-id').value ? 'update' : 'create';

            const original = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = 'Saving...';

            const data = await api(action, { body: fd });

            btn.disabled = false;
            btn.innerHTML = original;

            if (!data.ok) {
                errorBox.textContent = data.error || 'Could not save incident.';
                errorBox.classList.remove('hidden');
                return;
            }

            toast(data.message || 'Incident saved successfully.');
            closeModal('incident-modal');
            await loadData();
        });

        /* ---------------------------------------------------------------
           View / resolve / delete
        --------------------------------------------------------------- */

        function openView(id) {
            const r = findRecord(id);
            if (!r) return;

            const rows = [
                ['Date', formatDate(r.incident_date)],
                ['Time', formatTime(r.incident_time) || '—'],
                ['Student', r.full_name],
                ['Admission No', r.admission_number || '—'],
                ['Class', r.class_name || '—'],
                ['Category', r.category],
                ['Severity', severityBadge(r.severity)],
                ['Status', statusBadge(r.status)],
                ['Description', r.description],
                ['Action Taken', r.action_taken || '—'],
                ['Parent Notification', Number(r.notify_parents) === 1 ? 'Yes' : 'No'],
            ];

            document.getElementById('view-modal-body').innerHTML = rows.map(([label, value]) => `
                <div class="flex justify-between items-start gap-4 border-b border-gray-100 pb-2">
                    <span class="text-xs font-bold uppercase text-gray-500 shrink-0">${escapeHtml(label)}</span>
                    <span class="font-medium text-gray-800 text-right">${value}</span>
                </div>
            `).join('');

            document.getElementById('view-edit-btn').onclick = () => {
                closeModal('view-modal');
                openEdit(id);
            };

            const resolveBtn = document.getElementById('view-resolve-btn');

            if (r.status === 'RESOLVED') {
                resolveBtn.classList.add('hidden');
            } else {
                resolveBtn.classList.remove('hidden');
                resolveBtn.onclick = async () => {
                    await resolveRecord(id);
                    closeModal('view-modal');
                };
            }

            openModal('view-modal');
        }

        async function resolveRecord(id) {
            const fd = new FormData();
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('id', id);

            const data = await api('resolve', { body: fd });

            if (!data.ok) {
                toast(data.error || 'Could not resolve incident.', true);
                return;
            }

            toast(data.message || 'Incident marked as resolved.');
            await loadData();
        }

        function openDelete(id) {
            const r = findRecord(id);
            if (!r) return;

            document.getElementById('delete-id').value = r.id;
            document.getElementById('delete-label').textContent = r.full_name;
            document.getElementById('delete-error').classList.add('hidden');

            openModal('delete-modal');
        }

        document.getElementById('delete-form').addEventListener('submit', async (e) => {
            e.preventDefault();

            const form = e.currentTarget;
            const errorBox = document.getElementById('delete-error');
            const btn = document.getElementById('delete-submit');

            errorBox.classList.add('hidden');

            const fd = new FormData(form);
            const original = btn.innerHTML;

            btn.disabled = true;
            btn.innerHTML = 'Deleting...';

            const data = await api('delete', { body: fd });

            btn.disabled = false;
            btn.innerHTML = original;

            if (!data.ok) {
                errorBox.textContent = data.error || 'Could not delete record.';
                errorBox.classList.remove('hidden');
                return;
            }

            toast(data.message || 'Disciplinary record deleted.');
            closeModal('delete-modal');
            await loadData();
        });

        /* ---------------------------------------------------------------
           Export CSV
        --------------------------------------------------------------- */

        function csvEscape(value) {
            if (value === null || value === undefined) return '';
            return '"' + String(value).replace(/"/g, '""') + '"';
        }

        function exportCSV() {
            if (!lastFilteredList.length) {
                toast('No records to export.', true);
                return;
            }

            const headers = [
                'Date',
                'Time',
                'Student',
                'Admission Number',
                'Class',
                'Category',
                'Severity',
                'Status',
                'Description',
                'Action Taken'
            ];

            const rows = lastFilteredList.map(r => [
                r.incident_date,
                r.incident_time || '',
                r.full_name,
                r.admission_number || '',
                r.class_name || '',
                r.category,
                r.severity,
                r.status,
                r.description,
                r.action_taken || ''
            ]);

            const csv = [
                headers.map(csvEscape).join(','),
                ...rows.map(row => row.map(csvEscape).join(','))
            ].join("\n");

            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);

            const a = document.createElement('a');
            a.href = url;
            a.download = `disciplinary_report_${new Date().toISOString().split('T')[0]}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);

            URL.revokeObjectURL(url);
            toast('Report exported successfully.');
        }

        /* ---------------------------------------------------------------
           Wiring
        --------------------------------------------------------------- */

        document.getElementById('search-input').addEventListener('input', debouncedApplyFilters);
        document.getElementById('filter-category').addEventListener('change', applyFilters);
        document.getElementById('filter-severity').addEventListener('change', applyFilters);
        document.getElementById('filter-status').addEventListener('change', applyFilters);

        document.addEventListener('DOMContentLoaded', loadData);
    </script>
</body>
</html>