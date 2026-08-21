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
    if (!hash_equals($_SESSION['csrf_token'], (string) $sent)) {
        json_out(['ok' => false, 'error' => 'Invalid or expired session token. Please refresh the page.'], 419);
    }
}

function str_field($arr, $key, string $default = ''): string
{
    return trim((string) ($arr[$key] ?? $default));
}

function next_staff_id(PDO $pdo, int $userId): string
{
    $stmt = $pdo->prepare("SELECT staff_id FROM employees WHERE user_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$userId]);
    $last = $stmt->fetchColumn();
    $n = 1;
    if ($last && preg_match('/(\d+)$/', (string) $last, $m)) {
        $n = ((int) $m[1]) + 1;
    } else {
        $count = $pdo->prepare("SELECT COUNT(*) FROM employees WHERE user_id = ?");
        $count->execute([$userId]);
        $n = ((int) $count->fetchColumn()) + 1;
    }
    return 'EMP-' . str_pad((string) $n, 3, '0', STR_PAD_LEFT);
}

/* =========================================================================
   AJAX ROUTER
   ========================================================================= */
$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {

    if ($action === 'list') {
        $employees = $pdo->prepare("
            SELECT e.id, e.staff_id, e.full_name, e.job_title, e.employment_type, e.status,
                   e.primary_phone, e.whatsapp_phone, e.email, e.hire_date, e.nin_number,
                   e.department_id, d.name AS department_name, d.is_teaching,
                   e.role_id, r.title AS role_title
            FROM employees e
            JOIN departments d ON d.id = e.department_id
            LEFT JOIN roles r ON r.id = e.role_id
            WHERE e.user_id = ?
            ORDER BY e.full_name ASC
        ");
        $employees->execute([$userId]);
        $employees = $employees->fetchAll(PDO::FETCH_ASSOC);

        $departments = $pdo->prepare("SELECT id, name, code, is_teaching FROM departments WHERE user_id = ? ORDER BY name ASC");
        $departments->execute([$userId]);
        $departments = $departments->fetchAll(PDO::FETCH_ASSOC);

        $roles = $pdo->prepare("SELECT id, department_id, title FROM roles WHERE user_id = ? ORDER BY title ASC");
        $roles->execute([$userId]);
        $roles = $roles->fetchAll(PDO::FETCH_ASSOC);

        $total = count($employees);
        $active = 0; $teaching = 0; $nonTeaching = 0; $onLeave = 0;
        foreach ($employees as $e) {
            if ($e['status'] === 'ACTIVE') $active++;
            if ($e['status'] === 'ON_LEAVE') $onLeave++;
            if ((int) $e['is_teaching'] === 1) $teaching++; else $nonTeaching++;
        }

        json_out([
            'ok' => true,
            'employees' => $employees,
            'departments' => $departments,
            'roles' => $roles,
            'next_staff_id' => next_staff_id($pdo, $userId),
            'stats' => [
                'total' => $total,
                'active' => $active,
                'teaching' => $teaching,
                'non_teaching' => $nonTeaching,
                'on_leave' => $onLeave,
            ],
        ]);
    }

    if ($action === 'get') {
        $id = (int) ($_GET['id'] ?? 0);
        $stmt = $pdo->prepare("
            SELECT e.*, d.name AS department_name, r.title AS role_title
            FROM employees e
            JOIN departments d ON d.id = e.department_id
            LEFT JOIN roles r ON r.id = e.role_id
            WHERE e.id = ? AND e.user_id = ?
        ");
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) json_out(['ok' => false, 'error' => 'Employee not found.'], 404);
        json_out(['ok' => true, 'employee' => $row]);
    }

    if ($action === 'add_department' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $name = str_field($_POST, 'name');
        $description = str_field($_POST, 'description');
        $code = strtoupper(str_field($_POST, 'code'));
        $isTeaching = isset($_POST['is_teaching']) ? 1 : 0;

        if ($name === '' || $code === '') {
            json_out(['ok' => false, 'error' => 'Department name and code are required.'], 422);
        }
        try {
            $stmt = $pdo->prepare("INSERT INTO departments (user_id, name, code, is_teaching, description) VALUES (?,?,?,?,?)");
            $stmt->execute([$userId, $name, $code, $isTeaching, $description]);
            json_out(['ok' => true, 'department' => ['id' => (int) $pdo->lastInsertId(), 'name' => $name, 'code' => $code, 'is_teaching' => $isTeaching, 'description' => $description]]);
        } catch (PDOException $e) {
            $msg = $e->getCode() === '23000' ? 'That department code already exists.' : 'Could not save department.';
            json_out(['ok' => false, 'error' => $msg], 422);
        }
    }

    if ($action === 'add_role' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $departmentId = (int) ($_POST['department_id'] ?? 0);
        $title = str_field($_POST, 'title');
        $access = str_field($_POST, 'access');

        if ($departmentId <= 0 || $title === '') {
            json_out(['ok' => false, 'error' => 'Department and role title are required.'], 422);
        }
        $check = $pdo->prepare("SELECT id FROM departments WHERE id = ? AND user_id = ?");
        $check->execute([$departmentId, $userId]);
        if (!$check->fetchColumn()) json_out(['ok' => false, 'error' => 'Invalid department.'], 422);

        $stmt = $pdo->prepare("INSERT INTO roles (user_id, department_id, title, access) VALUES (?,?,?, ?)");
        $stmt->execute([$userId, $departmentId, $title, $access]);
        json_out(['ok' => true, 'role' => ['id' => (int) $pdo->lastInsertId(), 'department_id' => $departmentId, 'title' => $title, 'access' => $access]]);
    }

    if (($action === 'create' || $action === 'update') && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $id             = (int) ($_POST['id'] ?? 0);
        $fullName       = str_field($_POST, 'full_name');
        $departmentId   = (int) ($_POST['department_id'] ?? 0);
        $roleId         = ($_POST['role_id'] ?? '') !== '' ? (int) $_POST['role_id'] : null;
        $jobTitle       = str_field($_POST, 'job_title');
        $employmentType = str_field($_POST, 'employment_type', 'FULL_TIME');
        $status         = str_field($_POST, 'status', 'ACTIVE');
        $primaryPhone   = str_field($_POST, 'primary_phone');
        $whatsappPhone  = str_field($_POST, 'whatsapp_phone') ?: null;
        $email          = str_field($_POST, 'email') ?: null;
        $hireDate       = str_field($_POST, 'hire_date');
        $ninNumber      = str_field($_POST, 'nin_number') ?: null;
        $createAccount  = isset($_POST['create_user_account']);

        $errors = [];
        if ($fullName === '') $errors[] = 'Full name is required.';
        if ($departmentId <= 0) $errors[] = 'Department is required.';
        if ($jobTitle === '') $errors[] = 'Designation / role title is required.';
        if ($primaryPhone === '') $errors[] = 'Primary phone number is required.';
        if ($hireDate === '' || !DateTime::createFromFormat('Y-m-d', $hireDate)) $errors[] = 'A valid date of appointment is required.';
        if (!in_array($employmentType, ['FULL_TIME', 'CONTRACT', 'PART_TIME'], true)) $errors[] = 'Invalid employment type.';
        if (!in_array($status, ['ACTIVE', 'ON_LEAVE', 'INACTIVE'], true)) $errors[] = 'Invalid status.';
        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email address is invalid.';

        $deptCheck = $pdo->prepare("SELECT id FROM departments WHERE id = ? AND user_id = ?");
        $deptCheck->execute([$departmentId, $userId]);
        if ($departmentId > 0 && !$deptCheck->fetchColumn()) $errors[] = 'Invalid department selected.';

        if ($roleId) {
            $roleCheck = $pdo->prepare("SELECT id FROM roles WHERE id = ? AND user_id = ? AND department_id = ?");
            $roleCheck->execute([$roleId, $userId, $departmentId]);
            if (!$roleCheck->fetchColumn()) $errors[] = 'Invalid role selected for this department.';
        }

        if ($errors) json_out(['ok' => false, 'error' => implode(' ', $errors)], 422);

        try {
            if ($action === 'create') {
                $staffId = next_staff_id($pdo, $userId);

                $linkedUserId = null;
                $tempPassword = null;
                if ($createAccount && $email !== null) {
                    $existing = $pdo->prepare("SELECT id FROM users WHERE email = ? and type = 'employee' ");
                    $existing->execute([$email]);
                    if ($existing->fetchColumn()) {
                        json_out(['ok' => false, 'error' => 'A user account with that email already exists; uncheck "auto-create account" or use a different email.'], 422);
                    }
                    $tempPassword = bin2hex(random_bytes(4));
                    $insUser = $pdo->prepare("INSERT INTO users (name, email, password) VALUES (?,?,?)");
                    $insUser->execute([$fullName, $email, password_hash($tempPassword, PASSWORD_DEFAULT)]);
                    $linkedUserId = (int) $pdo->lastInsertId();
                }

                $stmt = $pdo->prepare("
                    INSERT INTO employees
                        (user_id, staff_id, full_name, department_id, role_id, job_title, employment_type,
                         status, primary_phone, whatsapp_phone, email, hire_date, nin_number, linked_user_id)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)
                ");
                $stmt->execute([
                    $userId, $staffId, $fullName, $departmentId, $roleId, $jobTitle, $employmentType,
                    $status, $primaryPhone, $whatsappPhone, $email, $hireDate, $ninNumber, $linkedUserId,
                ]);

                json_out([
                    'ok' => true,
                    'message' => 'Employee record created.',
                    'staff_id' => $staffId,
                    'temp_password' => $tempPassword,
                ]);
            } else { // update
                if ($id <= 0) json_out(['ok' => false, 'error' => 'Missing employee id.'], 422);
                $own = $pdo->prepare("SELECT id FROM employees WHERE id = ? AND user_id = ?");
                $own->execute([$id, $userId]);
                if (!$own->fetchColumn()) json_out(['ok' => false, 'error' => 'Employee not found.'], 404);

                $stmt = $pdo->prepare("
                    UPDATE employees SET
                        full_name = ?, department_id = ?, role_id = ?, job_title = ?, employment_type = ?,
                        status = ?, primary_phone = ?, whatsapp_phone = ?, email = ?, hire_date = ?, nin_number = ?
                    WHERE id = ? AND user_id = ?
                ");
                $stmt->execute([
                    $fullName, $departmentId, $roleId, $jobTitle, $employmentType,
                    $status, $primaryPhone, $whatsappPhone, $email, $hireDate, $ninNumber,
                    $id, $userId,
                ]);

                json_out(['ok' => true, 'message' => 'Employee record updated.']);
            }
        } catch (PDOException $e) {
            $msg = $e->getCode() === '23000' ? 'That staff ID or email is already in use.' : 'Could not save the employee record.';
            json_out(['ok' => false, 'error' => $msg], 422);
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
  <title>School Loft - Employee Directory</title>
 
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
      to { opacity: 1; transform: translateY(0); }
    }
    @keyframes fadeIn {
      from { opacity: 0; }
      to { opacity: 1; }
    }
    .animate-fade-in-up { animation: fadeInUp 0.8s ease-out forwards; }
    .animate-fade-in { animation: fadeIn 0.8s ease-out forwards; }

    .table-row-hover:hover {
      background-color: rgba(20, 184, 166, 0.05);
    }
    .stat-card {
      transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .stat-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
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
    .badge-active {
      background-color: #dcfce7;
      color: #15803d;
      border: 1px solid #bbf7d0;
    }
    .badge-leave {
      background-color: #fef3c7;
      color: #b45309;
      border: 1px solid #fde68a;
    }
    .badge-inactive {
      background-color: #f3f4f6;
      color: #4b5563;
      border: 1px solid #e5e7eb;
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
      opacity: 0.7;
      cursor: not-allowed;
    }
    .phone-tag {
      display: inline-flex;
      align-items: center;
      gap: 0.25rem;
      font-family: monospace;
      font-size: 0.75rem;
      padding: 0.2rem 0.4rem;
      background-color: #f0fdf4;
      color: #166534;
      border: 1px solid #bbf7d0;
      border-radius: 0.25rem;
    }
    .icon-btn-inline {
      font-size: 0.7rem;
      color: #0d9488;
      font-weight: 700;
      cursor: pointer;
      text-transform: none;
      letter-spacing: normal;
    }
    .icon-btn-inline:hover { text-decoration: underline; }
    #toast-region {
      position: fixed; top: 1rem; right: 1rem; z-index: 100;
      display: flex; flex-direction: column; gap: 0.5rem;
    }
    #modal-region{
        position: fixed;
        top:0;
        left:0;
        z-index: 98765432;
        width: 100vw;
        height: 100vh;
        background: #0000008f;
        display: none;
        justify-center: center;
        align-items: center;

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
            <i class="ri-close-line absolute text-gray-700 text-2xl top-2 right-2 " onclick="document.getElementById('modal-region').style.display = 'none' "></i>
        </div>
    </div>

    <main class="pt-20 px-4 max-w-7xl mx-auto pb-16">

        <!-- Header Section -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-4 animate-fade-in-up">
            <div>
                <h2 class="font-bold text-5xl md:text-6xl text-gray-400">
                    <span class="text-primary opacity-100">Employee</span> Directory
                </h2>
                <p class="text-sm text-gray-500 mt-1">Manage teaching staff, administrative personnel, and support teams</p>
            </div>
            <div class="flex items-center gap-2 self-start sm:self-auto">
                <button class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-3 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-printer-line text-base text-gray-500"></i> Staff Directory PDF
                </button>
                <button onclick="openAddModal()" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-user-add-line text-lg"></i> Add New Employee
                </button>
            </div>
        </div>

        <!-- Navigation Tabs for Employee Management -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
            <a href="employees.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Employees Directory</a>
            <a href="payroll.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Payroll Management</a>
            <a href="leave_attendance.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Leave & Attendance</a>
            <a href="departments.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Departments & Roles</a>
            <a href="appraisals.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Performance & Appraisals</a>
            <a href="document_center.php" class="p-3 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Document Center</a>
        </nav>

        <!-- Quick Metrics -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6 animate-fade-in-up">
            <div class="stat-card bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
                <div class="text-xs text-gray-500 font-bold uppercase mb-1">Total Active Staff</div>
                <div class="text-2xl font-black text-gray-800" id="stat-active">&mdash;</div>
            </div>
            <div class="stat-card bg-teal-50 p-4 rounded-lg border border-teal-200 shadow-sm">
                <div class="text-xs text-teal-800 font-bold uppercase mb-1">Teaching Staff</div>
                <div class="text-2xl font-black text-teal-800" id="stat-teaching">&mdash;</div>
            </div>
            <div class="stat-card bg-blue-50 p-4 rounded-lg border border-blue-200 shadow-sm">
                <div class="text-xs text-blue-700 font-bold uppercase mb-1">Non-Teaching / Admin</div>
                <div class="text-2xl font-black text-blue-700" id="stat-nonteaching">&mdash;</div>
            </div>
            <div class="stat-card bg-amber-50 p-4 rounded-lg border border-amber-200 shadow-sm">
                <div class="text-xs text-amber-700 font-bold uppercase mb-1">Currently On Leave</div>
                <div class="text-2xl font-black text-amber-700" id="stat-leave">&mdash;</div>
            </div>
        </div>

        <!-- Search & Filter Controls -->
        <div class="bg-white p-4 rounded-t-lg shadow-sm border-t border-l border-r border-gray-200 animate-fade-in-up delay-100 flex flex-col md:flex-row gap-4 justify-between items-center">
            <div class="flex-1 w-full md:w-auto relative">
                <i class="ri-search-line absolute left-3 top-2.5 text-gray-400"></i>
                <input type="text" id="search-input" placeholder="Search employee by name, Staff ID, or phone number..." class="w-full pl-9 pr-4 py-2 border rounded text-sm bg-gray-50 focus:outline-none focus:border-primary">
            </div>
            <div class="flex flex-wrap gap-2 w-full md:w-auto">
                <select id="filter-department" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                    <option value="">All Departments</option>
                </select>
                <select id="filter-employment" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                    <option value="">Employment Type</option>
                    <option value="FULL_TIME">Full-Time Permanent</option>
                    <option value="CONTRACT">Contract Basis</option>
                    <option value="PART_TIME">Part-Time / Visiting</option>
                </select>
                <select id="filter-status" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                    <option value="">All Statuses</option>
                    <option value="ACTIVE">Active</option>
                    <option value="ON_LEAVE">On Leave</option>
                    <option value="INACTIVE">Inactive</option>
                </select>
            </div>
        </div>

        <!-- Employee Roster Table -->
        <div class="bg-white rounded-b-lg shadow-sm border border-gray-200 overflow-hidden animate-fade-in-up delay-200">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-100 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                            <th class="py-3 px-4 w-16 text-center">Staff ID</th>
                            <th class="py-3 px-4 w-64">Employee Details</th>
                            <th class="py-3 px-4">Department & Role</th>
                            <th class="py-3 px-4">Contact Information</th>
                            <th class="py-3 px-4 w-32">Joined Date</th>
                            <th class="py-3 px-4 w-28 text-center">Status</th>
                            <th class="py-3 px-4 w-20 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody id="employee-tbody" class="divide-y divide-gray-200 text-gray-700">
                        <tr><td colspan="7" class="py-8 text-center text-gray-400 text-sm">Loading employees&hellip;</td></tr>
                    </tbody>
                </table>
            </div>

            <!-- Table Pagination -->
            <div class="bg-gray-50 border-t border-gray-200 p-4 flex items-center justify-between text-xs text-gray-500">
                <div id="pagination-summary">Showing 0 of 0 staff records</div>
                <div class="flex items-center gap-1" id="pagination-controls"></div>
            </div>
        </div>

    </main>

    <!-- Modal: Add / Edit Employee -->
    <div id="employee-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-2xl overflow-hidden animate-fade-in-up max-h-[92vh] flex flex-col">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2" id="employee-modal-title"><i class="ri-user-add-line"></i> Add New Employee Record</h3>
                <button type="button" onclick="closeModal('employee-modal')" class="text-white hover:text-gray-200 transition-colors"><i class="ri-close-line text-xl"></i></button>
            </div>

            <form id="employee-form" class="p-6 overflow-y-auto">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                <input type="hidden" name="id" id="f-id" value="">
                <input type="hidden" name="action" id="f-action" value="create">
                <div id="form-error" class="hidden mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-3"></div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="form-group">
                        <label class="form-label">Full Name *</label>
                        <input type="text" name="full_name" id="f-full_name" required placeholder="e.g. Mr. Musoke Robert" class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Staff ID</label>
                        <input type="text" id="f-staff_id" disabled value="" class="form-input font-mono font-bold text-primary">
                    </div>

                    <div class="form-group">
                        <label class="form-label flex items-center justify-between">
                            <span>Department *</span>
                            <span class="icon-btn-inline" onclick="openQuickAdd('department')">+ New department</span>
                        </label>
                        <select name="department_id" id="f-department_id" required class="form-input" onchange="onDepartmentChange()">
                            <option value="">Select Department...</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label flex items-center justify-between">
                            <span>Role (optional)</span>
                            <span class="icon-btn-inline" onclick="openQuickAdd('role')">+ New role</span>
                        </label>
                        <select name="role_id" id="f-role_id" class="form-input">
                            <option value="">No specific role</option>
                        </select>
                    </div>

                    <div class="form-group md:col-span-2">
                        <label class="form-label">Designation / Role Title *</label>
                        <input type="text" name="job_title" id="f-job_title" required placeholder="e.g. Chemistry Teacher / Lab Tech" class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label flex items-center gap-1 text-teal-800">
                            <i class="ri-phone-fill text-primary"></i> Primary Phone Number *
                        </label>
                        <input type="tel" name="primary_phone" id="f-primary_phone" required placeholder="+256 770 000 000" class="form-input border-teal-300 bg-teal-50/30">
                    </div>

                    <div class="form-group">
                        <label class="form-label flex items-center gap-1 text-emerald-800">
                            <i class="ri-whatsapp-fill text-emerald-600"></i> WhatsApp Phone Number
                        </label>
                        <input type="tel" name="whatsapp_phone" id="f-whatsapp_phone" placeholder="+256 700 000 000" class="form-input border-emerald-300 bg-emerald-50/30">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Official Email Address</label>
                        <input type="email" name="email" id="f-email" placeholder="e.g. r.musoke@schoolloft.edu" class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Employment Type *</label>
                        <select name="employment_type" id="f-employment_type" required class="form-input">
                            <option value="FULL_TIME">Full-Time Permanent</option>
                            <option value="CONTRACT">Contract Basis</option>
                            <option value="PART_TIME">Part-Time / Visiting</option>
                        </select>
                    </div>

                    <div class="form-group" id="f-status-wrap" style="display:none;">
                        <label class="form-label">Status *</label>
                        <select name="status" id="f-status" class="form-input">
                            <option value="ACTIVE">Active</option>
                            <option value="ON_LEAVE">On Leave</option>
                            <option value="INACTIVE">Inactive</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Date of Appointment *</label>
                        <input type="date" name="hire_date" id="f-hire_date" required class="form-input">
                    </div>

                    <div class="form-group">
                        <label class="form-label">NIN Number (National ID)</label>
                        <input type="text" name="nin_number" id="f-nin_number" placeholder="e.g. CM82938491X" class="form-input font-mono">
                    </div>
                </div>

                <div class="flex justify-between items-center pt-6 mt-2 border-t border-gray-100">
                    <div class="text-xs text-gray-500 font-medium" id="f-account-wrap">
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="create_user_account" id="f-create_user_account" checked class="rounded text-primary focus:ring-primary h-4 w-4">
                            Auto-create staff portal account
                        </label>
                    </div>
                    <div class="flex gap-3">
                        <button type="button" onclick="closeModal('employee-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                        <button type="submit" id="f-submit-btn" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Save Employee</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: View Employee Dossier -->
    <div id="view-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-lg overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2"><i class="ri-user-line"></i> Employee Dossier</h3>
                <button type="button" onclick="closeModal('view-modal')" class="text-white hover:text-gray-200 transition-colors"><i class="ri-close-line text-xl"></i></button>
            </div>
            <div class="p-6 space-y-3 text-sm" id="view-modal-body"></div>
            <div class="px-6 pb-6 flex justify-end gap-3">
                <button type="button" onclick="closeModal('view-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Close</button>
                <button type="button" id="view-edit-btn" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Edit Profile</button>
            </div>
        </div>
    </div>

    <!-- Modal: Quick Add Department / Role -->
    <div id="quickadd-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-sm overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg" id="quickadd-title">Add Department</h3>
                <button type="button" onclick="closeModal('quickadd-modal')" class="text-white hover:text-gray-200 transition-colors"><i class="ri-close-line text-xl"></i></button>
            </div>
            <form id="quickadd-form" class="p-6">
                <div id="quickadd-error" class="hidden mb-3 text-sm text-red-700 bg-red-50 border border-red-200 rounded p-2"></div>
                <div id="quickadd-fields"></div>
                <div class="flex justify-end gap-3 pt-3 border-t border-gray-100 mt-3">
                    <button type="button" onclick="closeModal('quickadd-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Save</button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/fuse.js/7.0.0/fuse.min.js"></script>
    <script>
    const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;
 
    let allEmployees = [];
    let departments = [];
    let roles = [];
    let fuse = null;
    let currentPage = 1;
    const PAGE_SIZE = 8;
    const DEPT_PALETTE = [
        ['bg-teal-100', 'text-teal-800', 'border-teal-200'],
        ['bg-purple-100', 'text-purple-800', 'border-purple-200'],
        ['bg-blue-100', 'text-blue-800', 'border-blue-200'],
        ['bg-amber-100', 'text-amber-800', 'border-amber-200'],
        ['bg-rose-100', 'text-rose-800', 'border-rose-200'],
        ['bg-indigo-100', 'text-indigo-800', 'border-indigo-200'],
    ];

    /* ---------------------------------------------------------------
       Utilities
       --------------------------------------------------------------- */
    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    function formatDate(iso) {
        if (!iso) return '&mdash;';
        const d = new Date(iso + 'T00:00:00');
        if (isNaN(d)) return escapeHtml(iso);
        return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
    }

    function initials(name) {
        return (name || '').trim().split(/\s+/).filter(Boolean).slice(0, 2).map(w => w[0].toUpperCase()).join('') || '?';
    }

    function deptColor(deptId) {
        const idx = (parseInt(deptId, 10) || 0) % DEPT_PALETTE.length;
        return DEPT_PALETTE[idx];
    }

    function statusBadge(status) {
        if (status === 'ACTIVE') return '<span class="badge badge-active"><i class="ri-checkbox-circle-fill"></i> Active</span>';
        if (status === 'ON_LEAVE') return '<span class="badge badge-leave"><i class="ri-time-line"></i> On Leave</span>';
        return '<span class="badge badge-inactive"><i class="ri-close-circle-line"></i> Inactive</span>';
    }

    function employmentLabel(type) {
        return { FULL_TIME: 'Full-Time Staff', CONTRACT: 'Contract Staff', PART_TIME: 'Part-Time Staff' }[type] || type;
    }

    function toast(message, isError = false, time = 3.5) {
        const region = document.getElementById('toast-region');
        const el = document.createElement('div');
        el.className = 'toast ' + (isError ? 'toast-error' : 'toast-success');
        el.textContent = message;
        region.appendChild(el);
        setTimeout(() => el.remove(), time*1000);
    }
    
    function modal(message) {

        document.getElementById("modal-region").style.display = "flex"
        document.getElementById("mtext").innerHTML = message
    }

    function openModal(id) { document.getElementById(id).classList.remove('hidden'); }
    function closeModal(id) { document.getElementById(id).classList.add('hidden'); }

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

    /* ---------------------------------------------------------------
       Data loading
       --------------------------------------------------------------- */
    async function loadData() {
        const data = await api('list');
        if (!data.ok) { toast(data.error || 'Could not load employees.', true); return; }

        allEmployees = data.employees;
        departments = data.departments;
        roles = data.roles;

        fuse = new Fuse(allEmployees, {
            keys: ['staff_id', 'full_name', 'job_title', 'department_name', 'role_title', 'primary_phone', 'whatsapp_phone', 'email'],
            threshold: 0.32,
            ignoreLocation: true,
        });

        renderStats(data.stats);
        populateDepartmentFilter();
        document.getElementById('f-staff_id').value = data.next_staff_id;
        applyFilters();
    }

    function renderStats(stats) {
        document.getElementById('stat-active').textContent = stats.active;
        document.getElementById('stat-teaching').textContent = stats.teaching;
        document.getElementById('stat-nonteaching').textContent = stats.non_teaching;
        document.getElementById('stat-leave').textContent = stats.on_leave;
    }

    function populateDepartmentFilter() {
        const sel = document.getElementById('filter-department');
        const current = sel.value;
        sel.innerHTML = '<option value="">All Departments</option>' +
            departments.map(d => `<option value="${d.id}">${escapeHtml(d.name)}</option>`).join('');
        sel.value = current;

        const formSel = document.getElementById('f-department_id');
        const formCurrent = formSel.value;
        formSel.innerHTML = '<option value="">Select Department...</option>' +
            departments.map(d => `<option value="${d.id}">${escapeHtml(d.name)}</option>`).join('');
        formSel.value = formCurrent;
    }

    function populateRoleSelect(departmentId, selectedRoleId = '') {
        const sel = document.getElementById('f-role_id');
        const filtered = roles.filter(r => String(r.department_id) === String(departmentId));
        sel.innerHTML = '<option value="">No specific role</option>' +
            filtered.map(r => `<option value="${r.id}">${escapeHtml(r.title)}</option>`).join('');
        sel.value = selectedRoleId || '';
    }

    function onDepartmentChange() {
        populateRoleSelect(document.getElementById('f-department_id').value);
    }

    /* ---------------------------------------------------------------
       Filtering, search (Fuse.js), pagination
       --------------------------------------------------------------- */
    function applyFilters() {
        const term = document.getElementById('search-input').value.trim();
        const dept = document.getElementById('filter-department').value;
        const employment = document.getElementById('filter-employment').value;
        const status = document.getElementById('filter-status').value;

        let list = term ? fuse.search(term).map(r => r.item) : allEmployees.slice();

        if (dept) list = list.filter(e => String(e.department_id) === String(dept));
        if (employment) list = list.filter(e => e.employment_type === employment);
        if (status) list = list.filter(e => e.status === status);

        currentPage = 1;
        renderResults(list);
    }

    let debounceTimer;
    function debouncedApplyFilters() {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(applyFilters, 250);
    }

    let lastFilteredList = [];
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
        const tbody = document.getElementById('employee-tbody');
        if (!items.length) {
            tbody.innerHTML = '<tr><td colspan="7" class="py-8 text-center text-gray-400 text-sm">No employees match your search or filters.</td></tr>';
            return;
        }
        tbody.innerHTML = items.map(e => {
            const [bg, text, border] = deptColor(e.department_id);
            return `
            <tr class="table-row-hover transition-colors">
                <td class="py-3 px-4 text-center font-mono text-xs font-bold text-gray-500">${escapeHtml(e.staff_id)}</td>
                <td class="py-3 px-4">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-full ${bg} ${text} flex items-center justify-center font-bold text-xs border ${border}">
                            ${escapeHtml(initials(e.full_name))}
                        </div>
                        <div>
                            <div class="font-bold text-gray-900">${escapeHtml(e.full_name)}</div>
                            <div class="text-xs text-gray-500">${escapeHtml(employmentLabel(e.employment_type))}</div>
                        </div>
                    </div>
                </td>
                <td class="py-3 px-4">
                    <div class="font-semibold text-gray-800">${escapeHtml(e.job_title)} ${e.role_title ? "("+escapeHtml(e.role_title)+')' : ""}</div>
                    <div class="text-xs ${text} font-medium">${escapeHtml(e.department_name)}</div>
                </td>
                <td class="py-3 px-4">
                    <div class="flex flex-col gap-1">
                        <div class="phone-tag"><i class="ri-phone-line"></i> ${escapeHtml(e.primary_phone)}  &nbsp; ${e.whatsapp_phone ? '<i class="ri-whatsapp-line"></i>'+escapeHtml(e.whatsapp_phone) : "" }</div>
                        ${e.email ? `<div class="text-[11px] text-gray-500 flex items-center gap-1"><i class="ri-mail-line"></i> ${escapeHtml(e.email)}</div>` : ''}
                    </div>
                </td>
                <td class="py-3 px-4 font-mono text-xs text-gray-600">${formatDate(e.hire_date)}</td>
                <td class="py-3 px-4 text-center">${statusBadge(e.status)}</td>
                <td class="py-3 px-4 text-center">
                    <div class="flex items-center justify-center gap-1">
                        <button onclick="openView(${e.id})" class="p-1 text-gray-400 hover:text-primary transition-colors" title="View Dossier"><i class="ri-eye-line text-lg"></i></button>
                        <button onclick="openEdit(${e.id})" class="p-1 text-gray-400 hover:text-primary transition-colors" title="Edit Profile"><i class="ri-edit-line text-lg"></i></button>
                    </div>
                </td>
            </tr>`;
        }).join('');
    }

    function renderPagination(total, totalPages) {
        const start = total === 0 ? 0 : (currentPage - 1) * PAGE_SIZE + 1;
        const end = Math.min(currentPage * PAGE_SIZE, total);
        document.getElementById('pagination-summary').textContent = `Showing ${start} to ${end} of ${total} staff records`;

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

    function goToPage(p) {
        currentPage = p;
        renderResults(lastFilteredList);
    }

    /* ---------------------------------------------------------------
       Add / Edit modal
       --------------------------------------------------------------- */
    function resetForm() {
        document.getElementById('employee-form').reset();
        document.getElementById('form-error').classList.add('hidden');
        populateRoleSelect('');
    }

    function openAddModal() {
        resetForm();
        document.getElementById('employee-modal-title').innerHTML = '<i class="ri-user-add-line"></i> Add New Employee Record';
        document.getElementById('f-action').value = 'create';
        document.getElementById('f-id').value = '';
        document.getElementById('f-staff_id').value = allEmployees.length ? document.getElementById('f-staff_id').value : document.getElementById('f-staff_id').value;
        document.getElementById('f-status-wrap').style.display = 'none';
        document.getElementById('f-account-wrap').style.display = '';
        document.getElementById('f-submit-btn').textContent = 'Save Employee';
        document.getElementById('f-hire_date').value = new Date().toISOString().split('T')[0];
        openModal('employee-modal');
    }

    async function openEdit(id) {
        const data = await api('get', { query: `&id=${id}` });
        if (!data.ok) { toast(data.error || 'Could not load employee.', true); return; }
        fillFormForEdit(data.employee);
        openModal('employee-modal');
    }

    function fillFormForEdit(e) {
        resetForm();
        document.getElementById('employee-modal-title').innerHTML = '<i class="ri-edit-line"></i> Edit Employee Record';
        document.getElementById('f-action').value = 'update';
        document.getElementById('f-id').value = e.id;
        document.getElementById('f-staff_id').value = e.staff_id;
        document.getElementById('f-full_name').value = e.full_name;
        document.getElementById('f-department_id').value = e.department_id;
        populateRoleSelect(e.department_id, e.role_id || '');
        document.getElementById('f-job_title').value = e.job_title;
        document.getElementById('f-primary_phone').value = e.primary_phone;
        document.getElementById('f-whatsapp_phone').value = e.whatsapp_phone || '';
        document.getElementById('f-email').value = e.email || '';
        document.getElementById('f-employment_type').value = e.employment_type;
        document.getElementById('f-status').value = e.status;
        document.getElementById('f-hire_date').value = e.hire_date;
        document.getElementById('f-nin_number').value = e.nin_number || '';
        document.getElementById('f-status-wrap').style.display = '';
        document.getElementById('f-account-wrap').style.display = 'none';
        document.getElementById('f-submit-btn').textContent = 'Save Changes';
    }

    document.getElementById('employee-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const form = ev.target;
        const errorBox = document.getElementById('form-error');
        errorBox.classList.add('hidden');

        const fd = new FormData(form);
        fd.set('action', document.getElementById('f-action').value);
        if (!fd.get('create_user_account')) fd.delete('create_user_account'); else fd.set('create_user_account', '1');

        const submitBtn = document.getElementById('f-submit-btn');
        submitBtn.disabled = true;
        submitBtn.textContent = 'Saving...';

        const data = await api(fd.get('action'), { body: fd });

        submitBtn.disabled = false;
        submitBtn.textContent = fd.get('action') === 'update' ? 'Save Changes' : 'Save Employee';

        if (!data.ok) {
            errorBox.textContent = data.error || 'Something went wrong. Please check the form.';
            errorBox.classList.remove('hidden');
            return;
        }

        toast(data.message || 'Saved successfully.');
        if (data.temp_password) {
            modal(`Portal account created.<br>Temporary password: <b class='text-teal-500 font-bold underline'>${data.temp_password}</b> <br> Copy now since you won't be able to see it later`);
        }
        closeModal('employee-modal');
        await loadData();
    });

    /* ---------------------------------------------------------------
       View modal
       --------------------------------------------------------------- */
    async function openView(id) {
        const data = await api('get', { query: `&id=${id}` });
        if (!data.ok) { toast(data.error || 'Could not load employee.', true); return; }
        const e = data.employee;
        const rows = [
            ['Staff ID', e.staff_id],
            ['Full Name', e.full_name],
            ['Department', e.department_name],
            ['Role', e.role_title || '—'],
            ['Designation', e.job_title],
            ['Employment Type', employmentLabel(e.employment_type)],
            ['Status', ''],
            ['Primary Phone', e.primary_phone],
            ['WhatsApp', e.whatsapp_phone || '—'],
            ['Email', e.email || '—'],
            ['Date of Appointment', formatDate(e.hire_date)],
            ['NIN Number', e.nin_number || '—'],
        ];
        document.getElementById('view-modal-body').innerHTML = rows.map(([label, val]) => `
            <div class="flex justify-between items-center border-b border-gray-100 pb-2">
                <span class="text-xs font-bold uppercase text-gray-500">${escapeHtml(label)}</span>
                <span class="font-medium text-gray-800 text-right">${label === 'Status' ? statusBadge(e.status) : escapeHtml(val)}</span>
            </div>`).join('');
        document.getElementById('view-edit-btn').onclick = () => { closeModal('view-modal'); openEdit(e.id); };
        openModal('view-modal');
    }

    /* ---------------------------------------------------------------
       Quick add department / role (keeps the picker lists dynamic)
       --------------------------------------------------------------- */
    function openQuickAdd(type) {
        const title = document.getElementById('quickadd-title');
        const fields = document.getElementById('quickadd-fields');
        document.getElementById('quickadd-error').classList.add('hidden');
        document.getElementById('quickadd-form').dataset.type = type;

        if (type === 'department') {
            title.textContent = 'Add Department';
            fields.innerHTML = `
                <div class="form-group"><label class="form-label">Department Name *</label><input type="text" name="name" required class="form-input" placeholder="e.g. Academic - Sciences"></div>
                <div class="form-group"><label class="form-label">Short Code *</label><input type="text" name="code" required class="form-input font-mono" placeholder="e.g. SCI"></div>
                <div class="form-group"><label class="form-label">Description</label><textarea type="text" name="description" class="form-input" placeholder="Brief outline of the department's responsibilities..."></textarea></div>
                <label class="flex items-center gap-2 text-xs font-medium text-gray-600 cursor-pointer">
                    <input type="checkbox" name="is_teaching" checked class="rounded text-primary focus:ring-primary h-4 w-4"> This is a teaching department
                </label>`;
        } else {
            title.textContent = 'Add Role';
            const accessLevels = ["Finance", "Standard teacher access", "Superadmin"]
            const options = departments.map(d => `<option value="${d.id}">${escapeHtml(d.name)}</option>`).join('');
            const sysOptions = accessLevels.map(x => `<option value="${x}">${escapeHtml(x)}</option>`).join('');
            fields.innerHTML = `
                <div class="form-group"><label class="form-label">Department *</label><select name="department_id" required class="form-input"><option value="">Select...</option>${options}</select></div>
                <div class="form-group"><label class="form-label">System access level *</label><select name="access" required class="form-input"><option value="">No System Log in</option>${sysOptions}</select></div>
                <div class="form-group"><label class="form-label">Role Title *</label><input type="text" name="title" required class="form-input" placeholder="e.g. Head of Science"></div>`;
        }
        openModal('quickadd-modal');
    }

    document.getElementById('quickadd-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const type = ev.target.dataset.type;
        const fd = new FormData(ev.target);
        if (type === 'department') fd.set('is_teaching', fd.get('is_teaching') ? '1' : '0');

        const data = await api(type === 'department' ? 'add_department' : 'add_role', { body: fd });
        const errorBox = document.getElementById('quickadd-error');
        if (!data.ok) {
            errorBox.textContent = data.error || 'Could not save.';
            errorBox.classList.remove('hidden');
            return;
        }

        if (type === 'department') departments.push(data.department);
        else roles.push(data.role);

        populateDepartmentFilter();
        if (type === 'department') {
            document.getElementById('f-department_id').value = data.department.id;
            onDepartmentChange();
        } else {
            populateRoleSelect(data.role.department_id, data.role.id);
        }

        toast(type === 'department' ? 'Department added.' : 'Role added.');
        closeModal('quickadd-modal');
    });

    /* ---------------------------------------------------------------
       Wiring
       --------------------------------------------------------------- */
    document.getElementById('search-input').addEventListener('input', debouncedApplyFilters);
    document.getElementById('filter-department').addEventListener('change', applyFilters);
    document.getElementById('filter-employment').addEventListener('change', applyFilters);
    document.getElementById('filter-status').addEventListener('change', applyFilters);

    document.addEventListener('DOMContentLoaded', loadData);
    </script>
</body>
</html>