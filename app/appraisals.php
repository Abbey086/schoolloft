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
   SCHEMA (self-healing: creates the appraisals table if missing)
========================================================================= */
$pdo->exec("CREATE TABLE IF NOT EXISTS appraisals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    employee_id INT NOT NULL,
    evaluator_id INT NULL,
    period VARCHAR(80) NOT NULL,
    review_type VARCHAR(80) NOT NULL DEFAULT 'Termly Review',
    kpi_curriculum TINYINT NULL,
    kpi_punctuality TINYINT NULL,
    kpi_student TINYINT NULL,
    score DECIMAL(3,2) NULL,
    rating VARCHAR(40) NULL,
    comments TEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_appraisals_user (user_id),
    INDEX idx_appraisals_emp (employee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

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
function rating_label(float $s): string
{
    if ($s >= 4.5) return 'Excellent';
    if ($s >= 3.5) return 'Good';
    if ($s >= 2.5) return 'Satisfactory';
    if ($s >= 1.5) return 'Needs Improvement';
    return 'Unsatisfactory';
}
function kpi_int($arr, string $key): ?int
{
    $v = $arr[$key] ?? '';
    if ($v === '' || $v === null) return null;
    $v = (int) $v;
    return ($v >= 1 && $v <= 5) ? $v : null;
}

define('CURRENT_PERIOD', 'Term 2, 2026');

/* =========================================================================
   AJAX ROUTER
========================================================================= */
$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {

    /* ---------------- LIST ---------------- */
    if ($action === 'list') {
        $stmt = $pdo->prepare("
            SELECT a.*, e.full_name AS employee_name, e.staff_id,
                   d.name AS department_name,
                   ev.full_name AS evaluator_name, ev.job_title AS evaluator_title
            FROM appraisals a
            JOIN employees e ON e.id = a.employee_id
            LEFT JOIN departments d ON d.id = e.department_id
            LEFT JOIN employees ev ON ev.id = a.evaluator_id
            WHERE a.user_id = ?
            ORDER BY a.created_at DESC, a.id DESC
        ");
        $stmt->execute([$userId]);
        $appraisals = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $staff = $pdo->prepare("
            SELECT e.id, e.full_name, e.staff_id, e.job_title, d.name AS department_name
            FROM employees e
            JOIN departments d ON d.id = e.department_id
            WHERE e.user_id = ? AND e.status != 'INACTIVE'
            ORDER BY e.full_name ASC
        ");
        $staff->execute([$userId]);
        $staff = $staff->fetchAll(PDO::FETCH_ASSOC);

        $totalStaff = count($staff);

        // Stats for current period
        $completedCurrent = 0; $outstanding = 0; $topPerformers = []; $sum = 0.0; $scoredCount = 0;
        foreach ($appraisals as $a) {
            $isCurrent = $a['period'] === CURRENT_PERIOD;
            $sc = $a['score'] !== null ? (float) $a['score'] : null;
            if ($isCurrent && $a['status'] === 'Completed') {
                $completedCurrent++;
                if ($sc !== null && $sc >= 4.5) {
                    $outstanding++;
                    $topPerformers[(int) $a['employee_id']] = true;
                }
                if ($sc !== null) { $sum += $sc; $scoredCount++; }
            } elseif ($sc !== null && $sc >= 4.5) {
                $topPerformers[(int) $a['employee_id']] = true;
            }
        }
        $avgScore = $scoredCount > 0 ? round($sum / $scoredCount, 1) : null;

        // Distinct periods (defaults + any stored)
        $periods = ['Term 2, 2026', 'Term 1, 2026', 'Term 3, 2025'];
        foreach ($appraisals as $a) {
            if (!in_array($a['period'], $periods, true)) $periods[] = $a['period'];
        }

        json_out([
            'ok' => true,
            'appraisals' => $appraisals,
            'staff' => $staff,
            'periods' => $periods,
            'current_period' => CURRENT_PERIOD,
            'stats' => [
                'completed' => $completedCurrent,
                'total_staff' => $totalStaff,
                'outstanding' => $outstanding,
                'top_performers' => count($topPerformers),
                'avg_score' => $avgScore,
            ],
        ]);
    }

    /* ---------------- GET ---------------- */
    if ($action === 'get') {
        $id = (int) ($_GET['id'] ?? 0);
        $stmt = $pdo->prepare("
            SELECT a.*, e.full_name AS employee_name, e.staff_id,
                   d.name AS department_name, ev.full_name AS evaluator_name
            FROM appraisals a
            JOIN employees e ON e.id = a.employee_id
            LEFT JOIN departments d ON d.id = e.department_id
            LEFT JOIN employees ev ON ev.id = a.evaluator_id
            WHERE a.id = ? AND a.user_id = ?
        ");
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) json_out(['ok' => false, 'error' => 'Appraisal record not found.'], 404);
        json_out(['ok' => true, 'appraisal' => $row]);
    }

    /* ---------------- SAVE (create / update) ---------------- */
    if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $id          = (int) ($_POST['id'] ?? 0);
        $employeeId  = (int) ($_POST['employee_id'] ?? 0);
        $evaluatorId = ($_POST['evaluator_id'] ?? '') !== '' ? (int) $_POST['evaluator_id'] : null;
        $period      = str_field($_POST, 'period');
        $reviewType  = str_field($_POST, 'review_type', 'Termly Review');
        $comments    = str_field($_POST, 'comments');

        $k1 = kpi_int($_POST, 'kpi_curriculum');
        $k2 = kpi_int($_POST, 'kpi_punctuality');
        $k3 = kpi_int($_POST, 'kpi_student');

        $errors = [];
        if ($employeeId <= 0)  $errors[] = 'Select the staff member to evaluate.';
        if ($period === '')    $errors[] = 'Evaluation period is required.';
        if ($evaluatorId !== null && $evaluatorId === $employeeId) $errors[] = 'Evaluator must be a different staff member.';

        $empCheck = $pdo->prepare("SELECT id FROM employees WHERE id = ? AND user_id = ?");
        $empCheck->execute([$employeeId, $userId]);
        if ($employeeId > 0 && !$empCheck->fetchColumn()) $errors[] = 'Invalid employee selected.';

        if ($evaluatorId !== null) {
            $evCheck = $pdo->prepare("SELECT id FROM employees WHERE id = ? AND user_id = ?");
            $evCheck->execute([$evaluatorId, $userId]);
            if (!$evCheck->fetchColumn()) $errors[] = 'Invalid evaluator selected.';
        }

        if ($errors) json_out(['ok' => false, 'error' => implode(' ', $errors)], 422);

        // One review per employee per period
        $dup = $pdo->prepare("SELECT id FROM appraisals WHERE user_id = ? AND employee_id = ? AND period = ? AND id != ?");
        $dup->execute([$userId, $employeeId, $period, $id]);
        if ($dup->fetchColumn()) {
            json_out(['ok' => false, 'error' => 'This staff member already has a review for the selected period. Edit that record instead.'], 422);
        }

        $scored = array_values(array_filter([$k1, $k2, $k3], fn($v) => $v !== null));
        $score  = null; $rating = null;
        if (count($scored) === 3)      $status = 'Completed';
        elseif (count($scored) > 0)    $status = 'In Progress';
        else                           $status = 'Pending';
        if ($scored) {
            $score  = round(array_sum($scored) / count($scored), 2);
            $rating = rating_label($score);
        }

        try {
            if ($id > 0) {
                $own = $pdo->prepare("SELECT id FROM appraisals WHERE id = ? AND user_id = ?");
                $own->execute([$id, $userId]);
                if (!$own->fetchColumn()) json_out(['ok' => false, 'error' => 'Appraisal record not found.'], 404);

                $stmt = $pdo->prepare("
                    UPDATE appraisals SET
                        employee_id = ?, evaluator_id = ?, period = ?, review_type = ?,
                        kpi_curriculum = ?, kpi_punctuality = ?, kpi_student = ?,
                        score = ?, rating = ?, comments = ?, status = ?
                    WHERE id = ? AND user_id = ?
                ");
                $stmt->execute([
                    $employeeId, $evaluatorId, $period, $reviewType,
                    $k1, $k2, $k3, $score, $rating, $comments, $status,
                    $id, $userId,
                ]);
                json_out(['ok' => true, 'message' => 'Appraisal review updated.']);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO appraisals
                        (user_id, employee_id, evaluator_id, period, review_type,
                         kpi_curriculum, kpi_punctuality, kpi_student, score, rating, comments, status)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?)
                ");
                $stmt->execute([
                    $userId, $employeeId, $evaluatorId, $period, $reviewType,
                    $k1, $k2, $k3, $score, $rating, $comments, $status,
                ]);
                json_out(['ok' => true, 'message' => 'Appraisal review saved.']);
            }
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not save the appraisal record.'], 422);
        }
    }

    /* ---------------- DELETE ---------------- */
    if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) json_out(['ok' => false, 'error' => 'Missing appraisal id.'], 422);
        $stmt = $pdo->prepare("DELETE FROM appraisals WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        if ($stmt->rowCount() === 0) json_out(['ok' => false, 'error' => 'Appraisal record not found.'], 404);
        json_out(['ok' => true, 'message' => 'Appraisal record deleted.']);
    }

    json_out(['ok' => false, 'error' => 'Unknown action.'], 400);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>School Loft - Performance & Appraisals</title>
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
}
</script>
<style>
@keyframes fadeInUp {
    from { opacity: 0; transform: translateY(30px); }
    to   { opacity: 1; transform: translateY(0); }
}
@keyframes fadeIn {
    from { opacity: 0; }
    to   { opacity: 1; }
}
.animate-fade-in-up { animation: fadeInUp 0.8s ease-out forwards; }
.animate-fade-in { animation: fadeIn 0.8s ease-out forwards; }
.table-row-hover:hover { background-color: rgba(20, 184, 166, 0.05); }
.stat-card { transition: transform 0.2s ease, box-shadow 0.2s ease; }
.stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1), 0 2px 4px -1px rgba(0,0,0,0.06);
}
.badge {
    padding: 0.25rem 0.6rem;
    border-radius: 9999px;
    font-size: 0.70rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
}
.badge-completed   { background-color: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; }
.badge-inprogress  { background-color: #dbeafe; color: #1d4ed8; border: 1px solid #bfdbfe; }
.badge-pending     { background-color: #f3f4f6; color: #4b5563; border: 1px solid #e5e7eb; }
.form-group { margin-bottom: 1rem; }
.form-label {
    display: block; font-size: 0.75rem; font-weight: 700; color: #4b5563;
    text-transform: uppercase; margin-bottom: 0.25rem;
}
.form-input {
    width: 100%; border: 1px solid #d1d5db; border-radius: 0.25rem;
    padding: 0.5rem 0.75rem; font-size: 0.875rem; background-color: #f9fafb;
    color: #1f2937; font-weight: 500; transition: border-color 0.2s;
}
.form-input:focus { outline: none; border-color: #0d9488; box-shadow: 0 0 0 1px #0d9488; }
.rating-excellent { color: #059669; }
.rating-good      { color: #0d9488; }
.rating-satisfactory { color: #d97706; }
.rating-improve   { color: #ea580c; }
.rating-unsat     { color: #dc2626; }
/* KPI segmented radio controls */
.kpi-block { border: 1px solid #e5e7eb; border-radius: 0.5rem; padding: 0.9rem; background: #f9fafb; margin-bottom: 0.9rem; }
.kpi-scale { display: flex; flex-wrap: wrap; gap: 0.4rem; margin-top: 0.5rem; }
.kpi-scale label {
    cursor: pointer; font-size: 0.7rem; font-weight: 600; padding: 0.35rem 0.6rem;
    border: 1px solid #d1d5db; border-radius: 0.375rem; background: #fff; color: #4b5563;
    transition: all 0.15s ease; user-select: none;
}
.kpi-scale input { display: none; }
.kpi-scale input:checked + span { color: inherit; }
.kpi-scale label:has(input:checked) {
    background: #0d9488; border-color: #0d9488; color: #fff;
    box-shadow: 0 1px 3px rgba(13,148,136,0.4);
}
.kpi-scale label:hover { border-color: #0d9488; color: #0d9488; }
.kpi-scale label:has(input:checked):hover { color: #fff; }
#toast-region {
    position: fixed; top: 1rem; right: 1rem; z-index: 100;
    display: flex; flex-direction: column; gap: 0.5rem;
}
.toast {
    padding: 0.75rem 1rem; border-radius: 0.375rem; font-size: 0.85rem; font-weight: 600;
    box-shadow: 0 4px 6px -1px rgba(0,0,0,0.15); animation: fadeIn 0.25s ease-out forwards;
    max-width: 320px;
}
.toast-success { background: #0d9488; color: white; }
.toast-error { background: #dc2626; color: white; }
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
                <span class="text-primary opacity-100">Performance</span> &amp; Appraisals
            </h2>
            <p class="text-sm text-gray-500 mt-1">Evaluate staff KPIs, track termly appraisal reviews, and foster professional development</p>
        </div>
        <div class="flex items-center gap-2 self-start sm:self-auto">
            <button onclick="window.print()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-3 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                <i class="ri-file-pdf-line text-base text-red-500"></i> Export Summary (.PDF)
            </button>
            <button onclick="openAppraisalModal()" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                <i class="ri-medal-line text-lg"></i> Conduct New Appraisal
            </button>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
        <a href="employees.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Employees Directory</a>
        <a href="payroll.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Payroll Management</a>
        <a href="leave_attendance.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Leave &amp; Attendance</a>
        <a href="departments.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Departments &amp; Roles</a>
        <a href="appraisals.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Performance &amp; Appraisals</a>
        <a href="document_center.php" class="p-3 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Document Center</a>
    </nav>

    <!-- Quick Metrics -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6 animate-fade-in-up">
        <div class="stat-card bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-bold uppercase mb-1">Reviews Completed (<span id="stat-period-label">Term 2, 2026</span>)</div>
            <div class="text-2xl font-black text-gray-800"><span id="stat-completed">&mdash;</span> <span class="text-base font-bold text-gray-400">/ <span id="stat-total-staff">&mdash;</span> Staff</span></div>
        </div>
        <div class="stat-card bg-emerald-50 p-4 rounded-lg border border-emerald-200 shadow-sm">
            <div class="text-xs text-emerald-800 font-bold uppercase mb-1">Outstanding Reviews</div>
            <div class="text-2xl font-black text-emerald-800"><span id="stat-outstanding">&mdash;</span> <span class="text-base font-bold">Staff</span></div>
        </div>
        <div class="stat-card bg-teal-50 p-4 rounded-lg border border-teal-200 shadow-sm">
            <div class="text-xs text-teal-800 font-bold uppercase mb-1">Top Performers (&ge; 4.5/5.0)</div>
            <div class="text-2xl font-black text-teal-800"><span id="stat-top">&mdash;</span> <span class="text-base font-bold">Staff</span></div>
        </div>
        <div class="stat-card bg-blue-50 p-4 rounded-lg border border-blue-200 shadow-sm">
            <div class="text-xs text-blue-700 font-bold uppercase mb-1">Average Campus Score</div>
            <div class="text-2xl font-black text-blue-700"><span id="stat-avg">&mdash;</span> <span class="text-base font-bold">/ 5.0</span></div>
        </div>
    </div>

    <!-- Filter Controls -->
    <div class="bg-white p-4 rounded-t-lg shadow-sm border border-gray-200 animate-fade-in-up delay-100 flex flex-col md:flex-row gap-4 justify-end items-stretch md:items-center">
        <div class="flex flex-wrap gap-2 w-full md:w-auto md:ml-auto">
            <select id="filter-period" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary"></select>
            <select id="filter-status" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                <option value="">All Review Statuses</option>
                <option value="Completed">Completed</option>
                <option value="In Progress">In Progress</option>
                <option value="Pending">Pending</option>
            </select>
        </div>
    </div>

    <!-- Appraisals Table -->
    <div class="bg-white rounded-b-lg shadow-sm border border-t-0 border-gray-200 overflow-hidden animate-fade-in-up delay-200">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-gray-100 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                        <th class="py-3 px-4 w-64">Employee Details</th>
                        <th class="py-3 px-4 w-44">Evaluation Period</th>
                        <th class="py-3 px-4 w-40">KPI Score / Rating</th>
                        <th class="py-3 px-4 w-52">Evaluator (HoD)</th>
                        <th class="py-3 px-4 w-32 text-center">Status</th>
                        <th class="py-3 px-4 w-28 text-center">Action</th>
                    </tr>
                </thead>
                <tbody id="appraisal-tbody" class="divide-y divide-gray-200 text-gray-700">
                    <tr><td colspan="6" class="py-8 text-center text-gray-400 text-sm">Loading performance logs&hellip;</td></tr>
                </tbody>
            </table>
        </div>
        <!-- Table Pagination -->
        <div class="bg-gray-50 border-t border-gray-200 p-4 flex items-center justify-between text-xs text-gray-500">
            <div id="pagination-summary">Showing 0 of 0 performance logs</div>
            <div class="flex items-center gap-1" id="pagination-controls"></div>
        </div>
    </div>
</main>

<!-- Modal: Conduct / Edit Appraisal -->
<div id="appraisal-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-2xl overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
        <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
            <h3 class="font-bold text-lg flex items-center gap-2" id="appraisal-modal-title"><i class="ri-medal-line"></i> Conduct Staff Appraisal Review</h3>
            <button type="button" onclick="closeModal('appraisal-modal')" class="text-white hover:text-gray-200 transition-colors"><i class="ri-close-line text-xl"></i></button>
        </div>
        <form id="appraisal-form" class="p-6 overflow-y-auto">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
            <input type="hidden" name="id" id="f-id" value="">
            <div id="form-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="form-group">
                    <label class="form-label">Employee to Evaluate *</label>
                    <select name="employee_id" id="f-employee_id" required class="form-input">
                        <option value="">Select Staff Member...</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Evaluation Period *</label>
                    <select name="period" id="f-period" required class="form-input">
                        <option value="Term 2, 2026">Term 2, 2026</option>
                        <option value="Term 1, 2026">Term 1, 2026</option>
                        <option value="Annual Review 2026">Annual Review 2026</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Evaluator / Lead Officer *</label>
                    <select name="evaluator_id" id="f-evaluator_id" required class="form-input">
                        <option value="">Select Evaluator...</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Review Type</label>
                    <select name="review_type" id="f-review_type" class="form-input">
                        <option>Termly Review</option>
                        <option>Annual Review Cycle</option>
                        <option>Mid-Year Assessment</option>
                        <option>Probation Review</option>
                    </select>
                </div>
            </div>

            <h4 class="font-bold text-sm text-gray-700 uppercase tracking-wide mt-2 mb-3 border-b border-gray-200 pb-2">Key Performance Indicators (KPI Scoring)</h4>

            <div class="kpi-block">
                <div class="text-sm font-bold text-gray-800">1. Syllabus &amp; Curriculum Delivery</div>
                <div class="text-xs text-gray-500 mb-1">Timely lesson plan submission &amp; topic completion</div>
                <div class="kpi-scale" id="scale-kpi_curriculum"></div>
            </div>
            <div class="kpi-block">
                <div class="text-sm font-bold text-gray-800">2. Punctuality &amp; Attendance</div>
                <div class="text-xs text-gray-500 mb-1">Presence at morning roll calls, duty, &amp; staff meetings</div>
                <div class="kpi-scale" id="scale-kpi_punctuality"></div>
            </div>
            <div class="kpi-block">
                <div class="text-sm font-bold text-gray-800">3. Student Performance &amp; Support</div>
                <div class="text-xs text-gray-500 mb-1">Student exam pass rate &amp; remedial mentorship</div>
                <div class="kpi-scale" id="scale-kpi_student"></div>
            </div>

            <div class="form-group mt-4">
                <label class="form-label">Evaluator Comments &amp; Growth Goals</label>
                <textarea name="comments" id="f-comments" rows="3" class="form-input" placeholder="Strengths noted, areas for growth, and agreed development goals..."></textarea>
            </div>

            <div class="flex justify-end gap-3 pt-4 mt-2 border-t border-gray-100">
                <button type="button" onclick="closeModal('appraisal-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                <button type="submit" id="f-submit-btn" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Save Appraisal</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: View Appraisal -->
<div id="view-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-lg overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
        <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
            <h3 class="font-bold text-lg flex items-center gap-2"><i class="ri-file-list-3-line"></i> Appraisal Review Details</h3>
            <button type="button" onclick="closeModal('view-modal')" class="text-white hover:text-gray-200 transition-colors"><i class="ri-close-line text-xl"></i></button>
        </div>
        <div class="p-6 space-y-3 text-sm overflow-y-auto" id="view-modal-body"></div>
        <div class="px-6 pb-6 flex justify-end gap-3">
            <button type="button" onclick="closeModal('view-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Close</button>
            <button type="button" id="view-edit-btn" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Edit Review</button>
        </div>
    </div>
</div>

<script>
const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;
const KPI_FIELDS = ['kpi_curriculum', 'kpi_punctuality', 'kpi_student'];
const KPI_LABELS = {
    kpi_curriculum: 'Syllabus & Curriculum Delivery',
    kpi_punctuality: 'Punctuality & Attendance',
    kpi_student: 'Student Performance & Support'
};
const SCALE_LABELS = { 5: 'Outstanding', 4: 'Exceeds Expectations', 3: 'Meets Expectations', 2: 'Needs Improvement', 1: 'Unsatisfactory' };

let allAppraisals = [];
let staffList = [];
let lastFilteredList = [];
let currentPage = 1;
const PAGE_SIZE = 8;

/* ---------------- Utilities ---------------- */
function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
function initials(name) {
    return (name || '').trim().split(/\s+/).filter(Boolean).slice(0, 2).map(w => w[0].toUpperCase()).join('') || '?';
}
function toast(message, isError = false, time = 3.5) {
    const region = document.getElementById('toast-region');
    const el = document.createElement('div');
    el.className = 'toast ' + (isError ? 'toast-error' : 'toast-success');
    el.textContent = message;
    region.appendChild(el);
    setTimeout(() => el.remove(), time * 1000);
}
function openModal(id) { document.getElementById(id).classList.remove('hidden'); }
function closeModal(id) { document.getElementById(id).classList.add('hidden'); }
function ratingClass(rating) {
    return { 'Excellent':'rating-excellent', 'Good':'rating-good', 'Satisfactory':'rating-satisfactory',
             'Needs Improvement':'rating-improve', 'Unsatisfactory':'rating-unsat' }[rating] || 'text-gray-500';
}
function statusBadge(status) {
    if (status === 'Completed')   return '<span class="badge badge-completed"><i class="ri-checkbox-circle-fill"></i> Completed</span>';
    if (status === 'In Progress') return '<span class="badge badge-inprogress"><i class="ri-loader-4-line"></i> In Progress</span>';
    return '<span class="badge badge-pending"><i class="ri-time-line"></i> Pending</span>';
}
async function api(action, opts = {}) {
    const isPost = !!opts.body;
    const url = isPost ? `?action=${encodeURIComponent(action)}` : `?action=${encodeURIComponent(action)}${opts.query || ''}`;
    const res = await fetch(url, {
        method: isPost ? 'POST' : 'GET',
        headers: isPost ? { 'X-CSRF-Token': CSRF_TOKEN } : {},
        body: opts.body,
    });
    let data;
    try { data = await res.json(); } catch { data = { ok: false, error: 'Unexpected server response.' }; }
    return data;
}

/* ---------------- Data loading ---------------- */
async function loadData() {
    const data = await api('list');
    if (!data.ok) { toast(data.error || 'Could not load appraisals.', true); return; }
    allAppraisals = data.appraisals;
    staffList = data.staff;
    renderStats(data.stats);
    populatePeriodFilter(data.periods, data.current_period);
    populateFormSelects(data.periods);
    buildScales();
    applyFilters();
}
function renderStats(stats) {
    document.getElementById('stat-completed').textContent = stats.completed;
    document.getElementById('stat-total-staff').textContent = stats.total_staff;
    document.getElementById('stat-outstanding').textContent = stats.outstanding;
    document.getElementById('stat-top').textContent = stats.top_performers;
    document.getElementById('stat-avg').textContent = stats.avg_score !== null ? stats.avg_score.toFixed(1) : '—';
}
function populatePeriodFilter(periods, current) {
    const sel = document.getElementById('filter-period');
    const prev = sel.value;
    let html = '<option value="__current">' + escapeHtml(current) + ' (Current)</option><option value="">All Periods</option>';
    periods.forEach(p => { html += `<option value="${escapeHtml(p)}">${escapeHtml(p)}</option>`; });
    sel.innerHTML = html;
    sel.value = prev !== '' ? prev : '__current';
}
function populateFormSelects(periods) {
    const empSel = document.getElementById('f-employee_id');
    const evSel = document.getElementById('f-evaluator_id');
    const opts = staffList.map(s =>
        `<option value="${s.id}">${escapeHtml(s.full_name)} (${escapeHtml(s.department_name)})</option>`).join('');
    empSel.innerHTML = '<option value="">Select Staff Member...</option>' + opts;
    evSel.innerHTML = '<option value="">Select Evaluator...</option>' + opts;

    const periodSel = document.getElementById('f-period');
    const formPeriods = [...new Set([...periods, 'Term 2, 2026', 'Term 1, 2026', 'Annual Review 2026'])];
    periodSel.innerHTML = formPeriods.map(p => `<option value="${escapeHtml(p)}">${escapeHtml(p)}</option>`).join('');
    periodSel.value = 'Term 2, 2026';
}
function buildScales(values = {}) {
    KPI_FIELDS.forEach(field => {
        const wrap = document.getElementById('scale-' + field);
        let html = '';
        for (let v = 5; v >= 1; v--) {
            const checked = Number(values[field]) === v ? 'checked' : '';
            html += `<label><input type="radio" name="${field}" value="${v}" ${checked}><span>${v} - ${SCALE_LABELS[v]}</span></label>`;
        }
        wrap.innerHTML = html;
    });
}

/* ---------------- Filtering + pagination ---------------- */
function applyFilters() {
    const period = document.getElementById('filter-period').value;
    const status = document.getElementById('filter-status').value;
    let list = allAppraisals.slice();
    if (period === '__current') list = list.filter(a => a.period === 'Term 2, 2026');
    else if (period !== '') list = list.filter(a => a.period === period);
    if (status) list = list.filter(a => a.status === status);
    currentPage = 1;
    renderResults(list);
}
function renderResults(list) {
    lastFilteredList = list;
    const totalPages = Math.max(1, Math.ceil(list.length / PAGE_SIZE));
    currentPage = Math.min(currentPage, totalPages);
    const start = (currentPage - 1) * PAGE_SIZE;
    renderTable(list.slice(start, start + PAGE_SIZE));
    renderPagination(list.length, totalPages);
}
function renderTable(items) {
    const tbody = document.getElementById('appraisal-tbody');
    if (!items.length) {
        tbody.innerHTML = '<tr><td colspan="6" class="py-8 text-center text-gray-400 text-sm">No appraisal reviews match your filters. Click "Conduct New Appraisal" to begin.</td></tr>';
        return;
    }
    tbody.innerHTML = items.map(a => {
        const scoreCell = a.score !== null
            ? `<div class="text-lg font-black text-gray-800">${Number(a.score).toFixed(1)}</div>
               <div class="text-xs font-bold ${ratingClass(a.rating)}">${escapeHtml(a.rating)}</div>`
            : `<div class="text-lg font-black text-gray-300">--</div>
               <div class="text-xs text-gray-400 italic">${a.status === 'Pending' ? 'Awaiting Self-Assessment' : 'Scoring in progress'}</div>`;
        return `
        <tr class="table-row-hover transition-colors">
            <td class="py-3 px-4">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-full bg-teal-100 text-teal-800 border border-teal-200 flex items-center justify-center font-bold text-xs">
                        ${escapeHtml(initials(a.employee_name))}
                    </div>
                    <div>
                        <div class="font-bold text-gray-900">${escapeHtml(a.employee_name)}</div>
                        <div class="text-xs text-gray-500">${escapeHtml(a.staff_id)} &bull; ${escapeHtml(a.department_name || 'General')}</div>
                    </div>
                </div>
            </td>
            <td class="py-3 px-4">
                <div class="font-semibold text-gray-800">${escapeHtml(a.period)}</div>
                <div class="text-xs text-gray-500">${escapeHtml(a.review_type)}</div>
            </td>
            <td class="py-3 px-4">${scoreCell}</td>
            <td class="py-3 px-4">
                <div class="font-semibold text-gray-800">${escapeHtml(a.evaluator_name || '—')}</div>
                <div class="text-xs text-gray-500">${escapeHtml(a.evaluator_title || '')}</div>
            </td>
            <td class="py-3 px-4 text-center">${statusBadge(a.status)}</td>
            <td class="py-3 px-4 text-center">
                <div class="flex items-center justify-center gap-1">
                    <button onclick="openView(${a.id})" class="p-1 text-gray-400 hover:text-primary transition-colors" title="View Review"><i class="ri-eye-line text-lg"></i></button>
                    <button onclick="openEdit(${a.id})" class="p-1 text-gray-400 hover:text-primary transition-colors" title="Edit Review"><i class="ri-edit-line text-lg"></i></button>
                    <button onclick="deleteAppraisal(${a.id}, '${escapeHtml(a.employee_name)}')" class="p-1 text-gray-400 hover:text-red-600 transition-colors" title="Delete Review"><i class="ri-delete-bin-line text-lg"></i></button>
                </div>
            </td>
        </tr>`;
    }).join('');
}
function renderPagination(total, totalPages) {
    const start = total === 0 ? 0 : (currentPage - 1) * PAGE_SIZE + 1;
    const end = Math.min(currentPage * PAGE_SIZE, total);
    document.getElementById('pagination-summary').textContent = `Showing ${start} to ${end} of ${total} performance logs`;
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
function goToPage(p) { currentPage = p; renderResults(lastFilteredList); }

/* ---------------- Modal: create / edit ---------------- */
function openAppraisalModal() {
    document.getElementById('appraisal-form').reset();
    document.getElementById('form-error').classList.add('hidden');
    document.getElementById('f-id').value = '';
    document.getElementById('appraisal-modal-title').innerHTML = '<i class="ri-medal-line"></i> Conduct Staff Appraisal Review';
    document.getElementById('f-submit-btn').textContent = 'Save Appraisal';
    document.getElementById('f-period').value = 'Term 2, 2026';
    buildScales();
    openModal('appraisal-modal');
}
async function openEdit(id) {
    const data = await api('get', { query: `&id=${id}` });
    if (!data.ok) { toast(data.error || 'Could not load appraisal.', true); return; }
    const a = data.appraisal;
    document.getElementById('appraisal-form').reset();
    document.getElementById('form-error').classList.add('hidden');
    document.getElementById('appraisal-modal-title').innerHTML = '<i class="ri-edit-line"></i> Edit Appraisal Review';
    document.getElementById('f-submit-btn').textContent = 'Save Changes';
    document.getElementById('f-id').value = a.id;
    document.getElementById('f-employee_id').value = a.employee_id;
    document.getElementById('f-period').value = a.period;
    document.getElementById('f-evaluator_id').value = a.evaluator_id || '';
    document.getElementById('f-review_type').value = a.review_type || 'Termly Review';
    document.getElementById('f-comments').value = a.comments || '';
    buildScales({ kpi_curriculum: a.kpi_curriculum, kpi_punctuality: a.kpi_punctuality, kpi_student: a.kpi_student });
    openModal('appraisal-modal');
}
document.getElementById('appraisal-form').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const errorBox = document.getElementById('form-error');
    errorBox.classList.add('hidden');
    const fd = new FormData(ev.target);
    fd.set('id', document.getElementById('f-id').value);
    const submitBtn = document.getElementById('f-submit-btn');
    const originalLabel = submitBtn.textContent;
    submitBtn.disabled = true; submitBtn.textContent = 'Saving...';
    const data = await api('save', { body: fd });
    submitBtn.disabled = false; submitBtn.textContent = originalLabel;
    if (!data.ok) {
        errorBox.textContent = data.error || 'Something went wrong. Please check the form.';
        errorBox.classList.remove('hidden');
        return;
    }
    toast(data.message || 'Appraisal saved.');
    closeModal('appraisal-modal');
    await loadData();
});

/* ---------------- Modal: view ---------------- */
async function openView(id) {
    const data = await api('get', { query: `&id=${id}` });
    if (!data.ok) { toast(data.error || 'Could not load appraisal.', true); return; }
    const a = data.appraisal;
    const kpiRow = (label, val) => `
        <div class="flex justify-between items-center border-b border-gray-100 pb-2">
            <span class="text-xs font-bold uppercase text-gray-500">${escapeHtml(label)}</span>
            <span class="font-bold ${val !== null && val !== undefined ? ratingClass(val >= 4.5 ? 'Excellent' : val >= 3.5 ? 'Good' : val >= 2.5 ? 'Satisfactory' : val >= 1.5 ? 'Needs Improvement' : 'Unsatisfactory') : 'text-gray-400'}">${val !== null && val !== undefined ? val + ' / 5' : '—'}</span>
        </div>`;
    const scoreHtml = a.score !== null
        ? `<span class="text-lg font-black ${ratingClass(a.rating)}">${Number(a.score).toFixed(1)} &middot; ${escapeHtml(a.rating)}</span>`
        : '<span class="text-gray-400 italic">Not yet scored</span>';
    document.getElementById('view-modal-body').innerHTML = `
        <div class="flex justify-between items-center border-b border-gray-100 pb-2">
            <span class="text-xs font-bold uppercase text-gray-500">Employee</span>
            <span class="font-bold text-gray-800">${escapeHtml(a.employee_name)} <span class="text-xs text-gray-400 font-mono">(${escapeHtml(a.staff_id)})</span></span>
        </div>
        <div class="flex justify-between items-center border-b border-gray-100 pb-2">
            <span class="text-xs font-bold uppercase text-gray-500">Department</span>
            <span class="font-medium">${escapeHtml(a.department_name || '—')}</span>
        </div>
        <div class="flex justify-between items-center border-b border-gray-100 pb-2">
            <span class="text-xs font-bold uppercase text-gray-500">Period</span>
            <span class="font-medium">${escapeHtml(a.period)} &middot; ${escapeHtml(a.review_type)}</span>
        </div>
        <div class="flex justify-between items-center border-b border-gray-100 pb-2">
            <span class="text-xs font-bold uppercase text-gray-500">Evaluator</span>
            <span class="font-medium">${escapeHtml(a.evaluator_name || '—')}</span>
        </div>
        ${kpiRow(KPI_LABELS.kpi_curriculum, a.kpi_curriculum)}
        ${kpiRow(KPI_LABELS.kpi_punctuality, a.kpi_punctuality)}
        ${kpiRow(KPI_LABELS.kpi_student, a.kpi_student)}
        <div class="flex justify-between items-center border-b border-gray-100 pb-2">
            <span class="text-xs font-bold uppercase text-gray-500">Overall Score</span>
            ${scoreHtml}
        </div>
        <div class="flex justify-between items-center border-b border-gray-100 pb-2">
            <span class="text-xs font-bold uppercase text-gray-500">Status</span>
            ${statusBadge(a.status)}
        </div>
        ${a.comments ? `<div class="bg-gray-50 border border-gray-200 rounded p-3">
            <div class="text-xs font-bold uppercase text-gray-500 mb-1">Comments &amp; Growth Goals</div>
            <p class="text-gray-700 whitespace-pre-wrap">${escapeHtml(a.comments)}</p>
        </div>` : ''}`;
    document.getElementById('view-edit-btn').onclick = () => { closeModal('view-modal'); openEdit(a.id); };
    openModal('view-modal');
}

/* ---------------- Delete ---------------- */
async function deleteAppraisal(id, name) {
    if (!confirm(`Delete the appraisal record for ${name}? This cannot be undone.`)) return;
    const fd = new FormData();
    fd.set('id', id);
    const data = await api('delete', { body: fd });
    if (!data.ok) { toast(data.error || 'Could not delete record.', true); return; }
    toast(data.message || 'Record deleted.');
    await loadData();
}

/* ---------------- Wiring ---------------- */
document.getElementById('filter-period').addEventListener('change', applyFilters);
document.getElementById('filter-status').addEventListener('change', applyFilters);
document.addEventListener('DOMContentLoaded', loadData);
</script>
</body>
</html>