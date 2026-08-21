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
   SCHEMA (self-healing)
========================================================================= */
$pdo->exec("CREATE TABLE IF NOT EXISTS leave_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    employee_id INT NOT NULL,
    leave_type VARCHAR(60) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    working_days INT NOT NULL DEFAULT 1,
    reason TEXT NULL,
    substitute_id INT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_leave_user (user_id),
    INDEX idx_leave_emp (employee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS attendance_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    employee_id INT NOT NULL,
    log_date DATE NOT NULL,
    check_in TIME NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'PRESENT',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_att_user_date (user_id, log_date)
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
function valid_date(string $d): bool
{
    return $d !== '' && DateTime::createFromFormat('Y-m-d', $d) !== false;
}
function working_days_between(string $start, string $end): int
{
    $s = new DateTime($start);
    $e = new DateTime($end);
    if ($e < $s) return 0;
    $count = 0;
    $period = new DatePeriod($s, new DateInterval('P1D'), $e->modify('+1 day'));
    foreach ($period as $day) {
        $dow = (int) $day->format('N'); // 1 Mon .. 7 Sun
        if ($dow <= 5) $count++;
    }
    return $count;
}

const LEAVE_TYPES = ['Annual / Vacation', 'Sick Leave', 'Maternity / Paternity', 'Compassionate', 'Study Leave'];

/* =========================================================================
   AJAX ROUTER
========================================================================= */
$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {

    /* ---------------- LIST ---------------- */
    if ($action === 'list') {
        $stmt = $pdo->prepare("
            SELECT l.*, e.full_name AS employee_name, e.staff_id,
                   d.name AS department_name,
                   s.full_name AS substitute_name
            FROM leave_requests l
            JOIN employees e ON e.id = l.employee_id
            LEFT JOIN departments d ON d.id = e.department_id
            LEFT JOIN employees s ON s.id = l.substitute_id
            WHERE l.user_id = ?
            ORDER BY l.start_date DESC, l.id DESC
        ");
        $stmt->execute([$userId]);
        $leaves = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $staff = $pdo->prepare("
            SELECT e.id, e.full_name, e.staff_id, e.status, d.name AS department_name
            FROM employees e
            JOIN departments d ON d.id = e.department_id
            WHERE e.user_id = ?
            ORDER BY e.full_name ASC
        ");
        $staff->execute([$userId]);
        $staff = $staff->fetchAll(PDO::FETCH_ASSOC);

        $today = date('Y-m-d');
        $totalStaff = count(array_filter($staff, fn($s) => $s['status'] !== 'INACTIVE'));

        // Currently on approved leave (approved requests covering today)
        $onLeaveStmt = $pdo->prepare("
            SELECT COUNT(DISTINCT employee_id) FROM leave_requests
            WHERE user_id = ? AND status = 'Approved' AND start_date <= ? AND end_date >= ?
        ");
        $onLeaveStmt->execute([$userId, $today, $today]);
        $onLeaveToday = (int) $onLeaveStmt->fetchColumn();

        $pendingStmt = $pdo->prepare("SELECT COUNT(*) FROM leave_requests WHERE user_id = ? AND status = 'Pending'");
        $pendingStmt->execute([$userId]);
        $pendingCount = (int) $pendingStmt->fetchColumn();

        $lateStmt = $pdo->prepare("SELECT COUNT(*) FROM attendance_log WHERE user_id = ? AND log_date = ? AND status = 'LATE'");
        $lateStmt->execute([$userId, $today]);
        $lateToday = (int) $lateStmt->fetchColumn();

        json_out([
            'ok' => true,
            'leaves' => $leaves,
            'staff' => $staff,
            'leave_types' => LEAVE_TYPES,
            'today' => $today,
            'stats' => [
                'present_today' => max(0, $totalStaff - $onLeaveToday),
                'total_staff' => $totalStaff,
                'on_leave' => $onLeaveToday,
                'pending' => $pendingCount,
                'late_today' => $lateToday,
            ],
        ]);
    }

    /* ---------------- GET ---------------- */
    if ($action === 'get') {
        $id = (int) ($_GET['id'] ?? 0);
        $stmt = $pdo->prepare("
            SELECT l.*, e.full_name AS employee_name, e.staff_id,
                   d.name AS department_name, s.full_name AS substitute_name
            FROM leave_requests l
            JOIN employees e ON e.id = l.employee_id
            LEFT JOIN departments d ON d.id = e.department_id
            LEFT JOIN employees s ON s.id = l.substitute_id
            WHERE l.id = ? AND l.user_id = ?
        ");
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) json_out(['ok' => false, 'error' => 'Leave record not found.'], 404);
        json_out(['ok' => true, 'leave' => $row]);
    }

    /* ---------------- SAVE (create / update) ---------------- */
    if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $id           = (int) ($_POST['id'] ?? 0);
        $employeeId   = (int) ($_POST['employee_id'] ?? 0);
        $leaveType    = str_field($_POST, 'leave_type');
        $startDate    = str_field($_POST, 'start_date');
        $endDate      = str_field($_POST, 'end_date');
        $reason       = str_field($_POST, 'reason');
        $substituteId = ($_POST['substitute_id'] ?? '') !== '' ? (int) $_POST['substitute_id'] : null;
        $autoApprove  = isset($_POST['auto_approve']) && $_POST['auto_approve'];

        $errors = [];
        if ($employeeId <= 0) $errors[] = 'Select the staff member.';
        if (!in_array($leaveType, LEAVE_TYPES, true)) $errors[] = 'Select a valid leave category.';
        if (!valid_date($startDate)) $errors[] = 'A valid start date is required.';
        if (!valid_date($endDate)) $errors[] = 'A valid end date is required.';
        if ($reason === '') $errors[] = 'Reason / supporting remarks are required.';
        if ($errors) json_out(['ok' => false, 'error' => implode(' ', $errors)], 422);
        if ($endDate < $startDate) json_out(['ok' => false, 'error' => 'End date cannot be before the start date.'], 422);

        $empCheck = $pdo->prepare("SELECT id FROM employees WHERE id = ? AND user_id = ?");
        $empCheck->execute([$employeeId, $userId]);
        if (!$empCheck->fetchColumn()) $errors[] = 'Invalid employee selected.';

        if ($substituteId !== null) {
            if ($substituteId === $employeeId) $errors[] = 'Substitute staff must be a different employee.';
            $subCheck = $pdo->prepare("SELECT id FROM employees WHERE id = ? AND user_id = ?");
            $subCheck->execute([$substituteId, $userId]);
            if (!$subCheck->fetchColumn()) $errors[] = 'Invalid substitute staff selected.';
        }
        if ($errors) json_out(['ok' => false, 'error' => implode(' ', $errors)], 422);

        $workingDays = working_days_between($startDate, $endDate);
        $status = $autoApprove ? 'Approved' : 'Pending';

        try {
            if ($id > 0) {
                $own = $pdo->prepare("SELECT id FROM leave_requests WHERE id = ? AND user_id = ?");
                $own->execute([$id, $userId]);
                if (!$own->fetchColumn()) json_out(['ok' => false, 'error' => 'Leave record not found.'], 404);

                // Approved records keep their approval unless explicitly re-approved/re-sent
                $stmt = $pdo->prepare("
                    UPDATE leave_requests SET
                        employee_id = ?, leave_type = ?, start_date = ?, end_date = ?,
                        working_days = ?, reason = ?, substitute_id = ?, status = ?
                    WHERE id = ? AND user_id = ?
                ");
                $stmt->execute([
                    $employeeId, $leaveType, $startDate, $endDate,
                    $workingDays, $reason, $substituteId, $status,
                    $id, $userId,
                ]);
                json_out(['ok' => true, 'message' => 'Leave record updated.']);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO leave_requests
                        (user_id, employee_id, leave_type, start_date, end_date,
                         working_days, reason, substitute_id, status)
                    VALUES (?,?,?,?,?,?,?,?,?)
                ");
                $stmt->execute([
                    $userId, $employeeId, $leaveType, $startDate, $endDate,
                    $workingDays, $reason, $substituteId, $status,
                ]);
                json_out([
                    'ok' => true,
                    'message' => $autoApprove
                        ? 'Leave request recorded and auto-approved.'
                        : 'Leave request submitted. Awaiting approval.',
                ]);
            }
        } catch (PDOException $e) {
            json_out(['ok' => false, 'error' => 'Could not save the leave record.'], 422);
        }
    }

    /* ---------------- APPROVE / REJECT ---------------- */
    if (($action === 'approve' || $action === 'reject') && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) json_out(['ok' => false, 'error' => 'Missing leave id.'], 422);
        $newStatus = $action === 'approve' ? 'Approved' : 'Rejected';
        $stmt = $pdo->prepare("UPDATE leave_requests SET status = ? WHERE id = ? AND user_id = ?");
        $stmt->execute([$newStatus, $id, $userId]);
        if ($stmt->rowCount() === 0) json_out(['ok' => false, 'error' => 'Leave record not found.'], 404);
        json_out(['ok' => true, 'message' => 'Leave request ' . strtolower($newStatus) . '.']);
    }

    /* ---------------- DELETE ---------------- */
    if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) json_out(['ok' => false, 'error' => 'Missing leave id.'], 422);
        $stmt = $pdo->prepare("DELETE FROM leave_requests WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        if ($stmt->rowCount() === 0) json_out(['ok' => false, 'error' => 'Leave record not found.'], 404);
        json_out(['ok' => true, 'message' => 'Leave record deleted.']);
    }

    json_out(['ok' => false, 'error' => 'Unknown action.'], 400);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>School Loft - Leave & Attendance Management</title>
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
.badge-approved { background-color: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; }
.badge-pending  { background-color: #fef3c7; color: #b45309; border: 1px solid #fde68a; }
.badge-rejected { background-color: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; }
.leave-type {
    display: inline-flex; align-items: center; gap: 0.3rem;
    font-size: 0.72rem; font-weight: 700; padding: 0.25rem 0.6rem;
    border-radius: 0.375rem; border: 1px solid;
}
.lt-annual        { background: #ccfbf1; color: #0f766e; border-color: #99f6e4; }
.lt-sick          { background: #ffe4e6; color: #be123c; border-color: #fecdd3; }
.lt-maternity     { background: #f3e8ff; color: #7e22ce; border-color: #e9d5ff; }
.lt-compassionate { background: #fef3c7; color: #b45309; border-color: #fde68a; }
.lt-study         { background: #dbeafe; color: #1d4ed8; border-color: #bfdbfe; }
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
#toast-region {
    position: fixed; top: 1rem; right: 1rem; z-index: 100;
    display: flex; flex-direction: column; gap: 0.5rem;
}
#modal-region{
    position: fixed; top:0; left:0; z-index: 98765432;
    width: 100vw; height: 100vh; background: #0000008f;
    display: none; justify-content: center; align-items: center;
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
<div id="modal-region">
    <div class="grid place-items-center mx-auto min-h-32 w-10/12 md:w-1/3 bg-white rounded p-5 relative">
        <p id="mtext" class="text-lg text-center"></p>
        <i class="ri-close-line absolute text-gray-700 text-2xl top-2 right-2 cursor-pointer" onclick="document.getElementById('modal-region').style.display='none'"></i>
    </div>
</div>

<main class="pt-20 px-4 max-w-7xl mx-auto pb-16">

    <!-- Header Section -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-4 animate-fade-in-up">
        <div>
            <h2 class="font-bold text-5xl md:text-6xl text-gray-400">
                <span class="text-primary opacity-100">Leave</span> &amp; Attendance
            </h2>
            <p class="text-sm text-gray-500 mt-1">Track daily staff attendance logs, manage absence approvals, and monitor leave balances</p>
        </div>
        <div class="flex items-center gap-2 self-start sm:self-auto">
            <button onclick="window.print()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-3 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                <i class="ri-printer-line text-base text-gray-500"></i> Attendance Sheet (.PDF)
            </button>
            <button onclick="openLeaveModal()" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                <i class="ri-calendar-check-line text-lg"></i> Apply for Leave
            </button>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
        <a href="employees.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Employees Directory</a>
        <a href="payroll.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Payroll Management</a>
        <a href="leave_attendance.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Leave &amp; Attendance</a>
        <a href="departments.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Departments &amp; Roles</a>
        <a href="appraisals.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Performance &amp; Appraisals</a>
        <a href="document_center.php" class="p-3 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Document Center</a>
    </nav>

    <!-- Quick Metrics -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6 animate-fade-in-up">
        <div class="stat-card bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-bold uppercase mb-1">Present On Campus Today</div>
            <div class="text-2xl font-black text-gray-800"><span id="stat-present">&mdash;</span> <span class="text-base font-bold text-gray-400">/ <span id="stat-total-staff">&mdash;</span> Staff</span></div>
        </div>
        <div class="stat-card bg-amber-50 p-4 rounded-lg border border-amber-200 shadow-sm">
            <div class="text-xs text-amber-700 font-bold uppercase mb-1">Currently On Approved Leave</div>
            <div class="text-2xl font-black text-amber-700" id="stat-onleave">&mdash;</div>
        </div>
        <div class="stat-card bg-blue-50 p-4 rounded-lg border border-blue-200 shadow-sm">
            <div class="text-xs text-blue-700 font-bold uppercase mb-1">Pending Leave Requests</div>
            <div class="text-2xl font-black text-blue-700" id="stat-pending">&mdash;</div>
        </div>
        <div class="stat-card bg-rose-50 p-4 rounded-lg border border-rose-200 shadow-sm">
            <div class="text-xs text-rose-700 font-bold uppercase mb-1">Late Arrivals Today</div>
            <div class="text-2xl font-black text-rose-700" id="stat-late">&mdash;</div>
        </div>
    </div>

    <!-- Filter Controls -->
    <div class="bg-white p-4 rounded-t-lg shadow-sm border border-gray-200 animate-fade-in-up delay-100 flex flex-col md:flex-row gap-4 justify-end items-stretch md:items-center">
        <div class="flex flex-wrap gap-2 w-full md:w-auto md:ml-auto">
            <select id="filter-type" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                <option value="">All Leave Types</option>
            </select>
            <select id="filter-status" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                <option value="">All Statuses</option>
                <option value="Approved">Approved</option>
                <option value="Pending">Pending Approval</option>
                <option value="Rejected">Rejected</option>
            </select>
        </div>
    </div>

    <!-- Leave Requests Table -->
    <div class="bg-white rounded-b-lg shadow-sm border border-t-0 border-gray-200 overflow-hidden animate-fade-in-up delay-200">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm">
                <thead>
                    <tr class="bg-gray-100 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                        <th class="py-3 px-4 w-64">Employee Details</th>
                        <th class="py-3 px-4 w-44">Leave Type</th>
                        <th class="py-3 px-4 w-56">Duration &amp; Dates</th>
                        <th class="py-3 px-4">Reason / Remarks</th>
                        <th class="py-3 px-4 w-32 text-center">Status</th>
                        <th class="py-3 px-4 w-40 text-center">Action</th>
                    </tr>
                </thead>
                <tbody id="leave-tbody" class="divide-y divide-gray-200 text-gray-700">
                    <tr><td colspan="6" class="py-8 text-center text-gray-400 text-sm">Loading leave applications&hellip;</td></tr>
                </tbody>
            </table>
        </div>
        <!-- Table Pagination -->
        <div class="bg-gray-50 border-t border-gray-200 p-4 flex items-center justify-between text-xs text-gray-500">
            <div id="pagination-summary">Showing 0 of 0 leave applications</div>
            <div class="flex items-center gap-1" id="pagination-controls"></div>
        </div>
    </div>
</main>

<!-- Modal: Apply / Record Staff Leave -->
<div id="leave-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-2xl overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
        <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
            <h3 class="font-bold text-lg flex items-center gap-2" id="leave-modal-title"><i class="ri-calendar-check-line"></i> Apply / Record Staff Leave</h3>
            <button type="button" onclick="closeModal('leave-modal')" class="text-white hover:text-gray-200 transition-colors"><i class="ri-close-line text-xl"></i></button>
        </div>
        <form id="leave-form" class="p-6 overflow-y-auto">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
            <input type="hidden" name="id" id="f-id" value="">
            <div id="form-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="form-group md:col-span-2">
                    <label class="form-label">Employee Name / Staff ID *</label>
                    <select name="employee_id" id="f-employee_id" required class="form-input">
                        <option value="">Select Staff Member...</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Leave Category *</label>
                    <select name="leave_type" id="f-leave_type" required class="form-input">
                        <option value="">Select Leave Type...</option>
                        <option value="Annual / Vacation">Annual / Vacation Leave</option>
                        <option value="Sick Leave">Sick Leave</option>
                        <option value="Maternity / Paternity">Maternity / Paternity Leave</option>
                        <option value="Compassionate">Compassionate Leave</option>
                        <option value="Study Leave">Study / Examination Leave</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Substitute / Cover Staff</label>
                    <select name="substitute_id" id="f-substitute_id" class="form-input">
                        <option value="">No cover staff assigned</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Start Date *</label>
                    <input type="date" name="start_date" id="f-start_date" required class="form-input">
                </div>
                <div class="form-group">
                    <label class="form-label">End Date *</label>
                    <input type="date" name="end_date" id="f-end_date" required class="form-input">
                </div>
                <div class="form-group md:col-span-2">
                    <label class="form-label">Reason / Supporting Remarks *</label>
                    <textarea name="reason" id="f-reason" rows="3" required class="form-input" placeholder="e.g. Scheduled annual family leave. Work handed over to Asst. Bursar."></textarea>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-4 pt-6 mt-2 border-t border-gray-100">
                <label class="flex items-center gap-2 text-xs text-gray-600 font-medium cursor-pointer">
                    <input type="checkbox" name="auto_approve" id="f-auto_approve" class="rounded text-primary focus:ring-primary h-4 w-4">
                    Auto-approve application
                </label>
                <div class="flex gap-3">
                    <button type="button" onclick="closeModal('leave-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="f-submit-btn" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Submit Request</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Modal: View Leave Record -->
<div id="view-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-lg overflow-hidden animate-fade-in-up">
        <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
            <h3 class="font-bold text-lg flex items-center gap-2"><i class="ri-file-list-3-line"></i> Leave Application Details</h3>
            <button type="button" onclick="closeModal('view-modal')" class="text-white hover:text-gray-200 transition-colors"><i class="ri-close-line text-xl"></i></button>
        </div>
        <div class="p-6 space-y-3 text-sm" id="view-modal-body"></div>
        <div class="px-6 pb-6 flex justify-end gap-3">
            <button type="button" onclick="closeModal('view-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Close</button>
            <button type="button" id="view-edit-btn" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Edit Record</button>
        </div>
    </div>
</div>

<script>
const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;

let allLeaves = [];
let staffList = [];
let lastFilteredList = [];
let currentPage = 1;
const PAGE_SIZE = 8;

/* ---------------- Utilities ---------------- */
function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
function formatDate(iso) {
    if (!iso) return '—';
    const d = new Date(iso + 'T00:00:00');
    if (isNaN(d)) return escapeHtml(iso);
    return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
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
function modal(message) {
    document.getElementById('modal-region').style.display = 'flex';
    document.getElementById('mtext').innerHTML = message;
}
function openModal(id) { document.getElementById(id).classList.remove('hidden'); }
function closeModal(id) { document.getElementById(id).classList.add('hidden'); }
function statusBadge(status) {
    if (status === 'Approved') return '<span class="badge badge-approved"><i class="ri-checkbox-circle-fill"></i> Approved</span>';
    if (status === 'Pending')  return '<span class="badge badge-pending"><i class="ri-time-line"></i> Pending</span>';
    return '<span class="badge badge-rejected"><i class="ri-close-circle-line"></i> Rejected</span>';
}
function leaveTypeBadge(type) {
    const map = {
        'Annual / Vacation': ['lt-annual', 'ri-sun-line', 'Annual Leave'],
        'Sick Leave': ['lt-sick', 'ri-heart-pulse-line', 'Sick Leave'],
        'Maternity / Paternity': ['lt-maternity', 'ri-parent-line', 'Maternity / Paternity'],
        'Compassionate': ['lt-compassionate', 'ri-hand-heart-line', 'Compassionate'],
        'Study Leave': ['lt-study', 'ri-book-open-line', 'Study Leave'],
    };
    const [cls, icon, label] = map[type] || ['lt-annual', 'ri-calendar-line', type];
    return `<span class="leave-type ${cls}"><i class="${icon}"></i> ${escapeHtml(label)}</span>`;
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
    if (!data.ok) { toast(data.error || 'Could not load leave records.', true); return; }
    allLeaves = data.leaves;
    staffList = data.staff;
    renderStats(data.stats);
    populateTypeFilter(data.leave_types);
    populateFormSelects(data.leave_types);
    applyFilters();
}
function renderStats(stats) {
    document.getElementById('stat-present').textContent = stats.present_today;
    document.getElementById('stat-total-staff').textContent = stats.total_staff;
    document.getElementById('stat-onleave').textContent = stats.on_leave;
    document.getElementById('stat-pending').textContent = stats.pending;
    document.getElementById('stat-late').textContent = stats.late_today;
}
function populateTypeFilter(types) {
    const sel = document.getElementById('filter-type');
    const prev = sel.value;
    sel.innerHTML = '<option value="">All Leave Types</option>' +
        types.map(t => `<option value="${escapeHtml(t)}">${escapeHtml(t)}</option>`).join('');
    sel.value = prev;
}
function populateFormSelects() {
    const opts = staffList.map(s =>
        `<option value="${s.id}">${escapeHtml(s.full_name)} (${escapeHtml(s.department_name)})</option>`).join('');
    document.getElementById('f-employee_id').innerHTML = '<option value="">Select Staff Member...</option>' + opts;
    document.getElementById('f-substitute_id').innerHTML = '<option value="">No cover staff assigned</option>' + opts;
}

/* ---------------- Filtering + pagination ---------------- */
function applyFilters() {
    const type = document.getElementById('filter-type').value;
    const status = document.getElementById('filter-status').value;
    let list = allLeaves.slice();
    if (type) list = list.filter(l => l.leave_type === type);
    if (status) list = list.filter(l => l.status === status);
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
    const tbody = document.getElementById('leave-tbody');
    if (!items.length) {
        tbody.innerHTML = '<tr><td colspan="6" class="py-8 text-center text-gray-400 text-sm">No leave applications match your filters. Click "Apply for Leave" to record one.</td></tr>';
        return;
    }
    tbody.innerHTML = items.map(l => {
        const pendingActions = l.status === 'Pending' ? `
            <button onclick="setDecision(${l.id}, 'approve')" class="p-1 text-gray-400 hover:text-green-600 transition-colors" title="Approve"><i class="ri-checkbox-circle-line text-lg"></i></button>
            <button onclick="setDecision(${l.id}, 'reject')" class="p-1 text-gray-400 hover:text-red-600 transition-colors" title="Reject"><i class="ri-close-circle-line text-lg"></i></button>` : '';
        return `
        <tr class="table-row-hover transition-colors">
            <td class="py-3 px-4">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-full bg-teal-100 text-teal-800 border border-teal-200 flex items-center justify-center font-bold text-xs">
                        ${escapeHtml(initials(l.employee_name))}
                    </div>
                    <div>
                        <div class="font-bold text-gray-900">${escapeHtml(l.employee_name)}</div>
                        <div class="text-xs text-gray-500">${escapeHtml(l.staff_id)} &bull; ${escapeHtml(l.department_name || 'General')}</div>
                    </div>
                </div>
            </td>
            <td class="py-3 px-4">${leaveTypeBadge(l.leave_type)}</td>
            <td class="py-3 px-4">
                <div class="font-semibold text-gray-800">${formatDate(l.start_date)} - ${formatDate(l.end_date)}</div>
                <div class="text-xs text-gray-500">${l.working_days} Working Day${l.working_days == 1 ? '' : 's'}</div>
            </td>
            <td class="py-3 px-4 text-gray-600">
                <div class="max-w-md truncate" title="${escapeHtml(l.reason || '')}">${escapeHtml(l.reason || '—') || '—'}</div>
            </td>
            <td class="py-3 px-4 text-center">${statusBadge(l.status)}</td>
            <td class="py-3 px-4 text-center">
                <div class="flex items-center justify-center gap-1">
                    ${pendingActions}
                    <button onclick="openView(${l.id})" class="p-1 text-gray-400 hover:text-primary transition-colors" title="View"><i class="ri-eye-line text-lg"></i></button>
                    <button onclick="openEdit(${l.id})" class="p-1 text-gray-400 hover:text-primary transition-colors" title="Edit"><i class="ri-edit-line text-lg"></i></button>
                    <button onclick="deleteLeave(${l.id}, '${escapeHtml(l.employee_name)}')" class="p-1 text-gray-400 hover:text-red-600 transition-colors" title="Delete"><i class="ri-delete-bin-line text-lg"></i></button>
                </div>
            </td>
        </tr>`;
    }).join('');
}
function renderPagination(total, totalPages) {
    const start = total === 0 ? 0 : (currentPage - 1) * PAGE_SIZE + 1;
    const end = Math.min(currentPage * PAGE_SIZE, total);
    document.getElementById('pagination-summary').textContent = `Showing ${start} to ${end} of ${total} leave applications`;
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

/* ---------------- Modal: apply / edit ---------------- */
function openLeaveModal() {
    document.getElementById('leave-form').reset();
    document.getElementById('form-error').classList.add('hidden');
    document.getElementById('f-id').value = '';
    document.getElementById('leave-modal-title').innerHTML = '<i class="ri-calendar-check-line"></i> Apply / Record Staff Leave';
    document.getElementById('f-submit-btn').textContent = 'Submit Request';
    const today = new Date().toISOString().split('T')[0];
    document.getElementById('f-start_date').value = today;
    document.getElementById('f-end_date').value = today;
    openModal('leave-modal');
}
async function openEdit(id) {
    const data = await api('get', { query: `&id=${id}` });
    if (!data.ok) { toast(data.error || 'Could not load leave record.', true); return; }
    const l = data.leave;
    document.getElementById('leave-form').reset();
    document.getElementById('form-error').classList.add('hidden');
    document.getElementById('leave-modal-title').innerHTML = '<i class="ri-edit-line"></i> Edit Leave Record';
    document.getElementById('f-submit-btn').textContent = 'Save Changes';
    document.getElementById('f-id').value = l.id;
    document.getElementById('f-employee_id').value = l.employee_id;
    document.getElementById('f-leave_type').value = l.leave_type;
    document.getElementById('f-substitute_id').value = l.substitute_id || '';
    document.getElementById('f-start_date').value = l.start_date;
    document.getElementById('f-end_date').value = l.end_date;
    document.getElementById('f-reason').value = l.reason || '';
    document.getElementById('f-auto_approve').checked = l.status === 'Approved';
    openModal('leave-modal');
}
document.getElementById('leave-form').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const errorBox = document.getElementById('form-error');
    errorBox.classList.add('hidden');
    const fd = new FormData(ev.target);
    fd.set('id', document.getElementById('f-id').value);
    if (!document.getElementById('f-auto_approve').checked) fd.delete('auto_approve');
    else fd.set('auto_approve', '1');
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
    toast(data.message || 'Leave record saved.');
    closeModal('leave-modal');
    await loadData();
});

/* ---------------- Approve / reject ---------------- */
async function setDecision(id, decision) {
    const verb = decision === 'approve' ? 'Approve' : 'Reject';
    if (!confirm(`${verb} this leave request?`)) return;
    const fd = new FormData();
    fd.set('id', id);
    const data = await api(decision, { body: fd });
    if (!data.ok) { toast(data.error || 'Could not update record.', true); return; }
    toast(data.message || 'Record updated.');
    await loadData();
}

/* ---------------- View modal ---------------- */
async function openView(id) {
    const data = await api('get', { query: `&id=${id}` });
    if (!data.ok) { toast(data.error || 'Could not load leave record.', true); return; }
    const l = data.leave;
    const rows = [
        ['Employee', `${l.employee_name} (${l.staff_id})`],
        ['Department', l.department_name || '—'],
        ['Leave Type', l.leave_type],
        ['Duration', `${formatDate(l.start_date)} - ${formatDate(l.end_date)}`],
        ['Working Days', `${l.working_days} day${l.working_days == 1 ? '' : 's'}`],
        ['Substitute / Cover', l.substitute_name || 'None assigned'],
        ['Status', ''],
    ];
    document.getElementById('view-modal-body').innerHTML = rows.map(([label, val]) => `
        <div class="flex justify-between items-center border-b border-gray-100 pb-2">
            <span class="text-xs font-bold uppercase text-gray-500">${escapeHtml(label)}</span>
            <span class="font-medium text-gray-800 text-right">${label === 'Status' ? statusBadge(l.status) : escapeHtml(val)}</span>
        </div>`).join('') + `
        ${l.reason ? `<div class="bg-gray-50 border border-gray-200 rounded p-3">
            <div class="text-xs font-bold uppercase text-gray-500 mb-1">Reason / Remarks</div>
            <p class="text-gray-700 whitespace-pre-wrap">${escapeHtml(l.reason)}</p>
        </div>` : ''}`;
    document.getElementById('view-edit-btn').onclick = () => { closeModal('view-modal'); openEdit(l.id); };
    openModal('view-modal');
}

/* ---------------- Delete ---------------- */
async function deleteLeave(id, name) {
    if (!confirm(`Delete the leave record for ${name}? This cannot be undone.`)) return;
    const fd = new FormData();
    fd.set('id', id);
    const data = await api('delete', { body: fd });
    if (!data.ok) { toast(data.error || 'Could not delete record.', true); return; }
    toast(data.message || 'Record deleted.');
    await loadData();
}

/* ---------------- Wiring ---------------- */
document.getElementById('filter-type').addEventListener('change', applyFilters);
document.getElementById('filter-status').addEventListener('change', applyFilters);
document.addEventListener('DOMContentLoaded', loadData);
</script>
</body>
</html>